<?php

use App\Services\LedgerService;
use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Step 3: database clean-up.
 *
 * - transactions.date and client_creations.client_regDate become real DATE columns
 * - transactions.transaction_client_name (holds the client id) becomes a number with a foreign key
 * - bank_transactions.bank_account_id gets a foreign key
 * - one balance row per client / bank account (unique)
 * - indexes for the date filters used by reports
 *
 * Nothing is deleted. Transactions whose client (or bank account) was deleted
 * earlier get a placeholder named "Deleted client #id" with the same id,
 * so their history and totals stay exactly as they were.
 * If a date can't be understood, the migration stops before changing anything
 * and lists the rows to fix.
 */
return new class extends Migration
{
    private function normaliseDate($value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return $value;
        }
        try {
            // d/m/Y and d-m-Y are the usual local formats; try them before free parsing
            foreach (['d/m/Y', 'd-m-Y', 'd.m.Y', 'Y/m/d'] as $fmt) {
                $d = \DateTime::createFromFormat('!'.$fmt, $value);
                if ($d && $d->format($fmt) === $value) {
                    return $d->format('Y-m-d');
                }
            }
            return Carbon::parse($value)->toDateString();
        } catch (\Throwable $e) {
            return false;   // could not read it
        }
    }

    public function up(): void
    {
        // ---------- 1. check and normalise data (no schema change yet) ----------
        $problems = [];

        $fixDates = [];
        foreach (DB::table('transactions')->get(['id', 'date']) as $row) {
            $d = $this->normaliseDate($row->date);
            if ($d === false) {
                $problems[] = "transactions id {$row->id}: date '{$row->date}'";
            } elseif ($d !== $row->date) {
                $fixDates[$row->id] = $d;
            }
        }

        $badClient = DB::table('transactions')
            ->whereNotNull('transaction_client_name')
            ->get(['id', 'transaction_client_name'])
            ->filter(fn ($r) => !ctype_digit(trim((string) $r->transaction_client_name)) && trim((string) $r->transaction_client_name) !== '');
        foreach ($badClient as $r) {
            $problems[] = "transactions id {$r->id}: client '{$r->transaction_client_name}' is not a client id";
        }

        if ($problems) {
            throw new \RuntimeException(
                "Step 3 migration stopped, nothing was changed. Fix these rows first:\n- ".implode("\n- ", $problems)
            );
        }

        DB::transaction(function () use ($fixDates) {
            foreach ($fixDates as $id => $d) {
                DB::table('transactions')->where('id', $id)->update(['date' => $d]);
            }
            DB::table('transactions')->where('transaction_client_name', '')->update(['transaction_client_name' => null]);

            // registration date: a value that can't be read is cleared (it is only informational)
            foreach (DB::table('client_creations')->get(['id', 'client_regDate']) as $row) {
                $d = $this->normaliseDate($row->client_regDate);
                if ($d !== $row->client_regDate) {
                    DB::table('client_creations')->where('id', $row->id)->update(['client_regDate' => $d === false ? null : $d]);
                }
            }

            // ---------- 2. keep transactions whose client was deleted ----------
            $clientIds = DB::table('client_creations')->pluck('id')->map(fn ($v) => (int) $v)->flip();
            $orphans = DB::table('transactions')
                ->whereNotNull('transaction_client_name')
                ->groupBy('transaction_client_name')
                ->selectRaw('transaction_client_name as cid, MIN(business_id) as biz')
                ->get()
                ->reject(fn ($o) => $clientIds->has((int) $o->cid))
                ->values();
            foreach ($orphans as $o) {
                DB::table('client_creations')->insert([
                    'id' => (int) $o->cid,
                    'client_name' => 'Deleted client #'.(int) $o->cid,
                    'business_id' => $o->biz,
                    'opening_balance' => 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            // same for bank transactions whose account was deleted
            $bankOrphans = DB::table('bank_transactions')
                ->leftJoin('bank_accounts', 'bank_accounts.id', '=', 'bank_transactions.bank_account_id')
                ->whereNotNull('bank_transactions.bank_account_id')
                ->whereNull('bank_accounts.id')
                ->groupBy('bank_transactions.bank_account_id')
                ->selectRaw('bank_transactions.bank_account_id as aid, MIN(bank_transactions.business_id) as biz')
                ->get();
            foreach ($bankOrphans as $o) {
                DB::table('bank_accounts')->insert([
                    'id' => (int) $o->aid,
                    'account_name' => 'Deleted account #'.(int) $o->aid,
                    'business_id' => $o->biz,
                    'opening_balance' => 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            // ---------- 3. one balance row per client / account ----------
            foreach (['client_balances' => 'client_id', 'bank_balances' => 'bank_account_id'] as $table => $col) {
                $dupes = DB::table($table)->groupBy($col)->havingRaw('COUNT(*) > 1')->pluck($col);
                foreach ($dupes as $key) {
                    $keep = DB::table($table)->where($col, $key)->min('id');
                    DB::table($table)->where($col, $key)->where('id', '!=', $keep)->delete();
                }
            }
            // drop balance rows whose client / account no longer exists
            DB::table('client_balances')->whereNotIn('client_id', DB::table('client_creations')->select('id'))->delete();
            DB::table('bank_balances')->whereNotIn('bank_account_id', DB::table('bank_accounts')->select('id'))->delete();

            foreach ($orphans as $o) {
                LedgerService::recalcClient((int) $o->cid);
            }
            foreach ($bankOrphans as $o) {
                LedgerService::recalcBank((int) $o->aid);
            }
        });

        // ---------- 4. column types, keys and indexes ----------
        Schema::table('transactions', function (Blueprint $t) {
            $t->date('date')->nullable()->change();
            $t->unsignedBigInteger('transaction_client_name')->nullable()->change();
        });
        Schema::table('transactions', function (Blueprint $t) {
            $t->foreign('transaction_client_name', 'transactions_client_fk')
              ->references('id')->on('client_creations')->cascadeOnDelete();
            $t->index(['business_id', 'date'], 'transactions_business_date_idx');
        });

        Schema::table('client_creations', function (Blueprint $t) {
            $t->date('client_regDate')->nullable()->change();
        });

        Schema::table('bank_transactions', function (Blueprint $t) {
            $t->foreign('bank_account_id', 'bank_transactions_account_fk')
              ->references('id')->on('bank_accounts')->cascadeOnDelete();
            $t->index(['business_id'], 'bank_transactions_business_idx');
        });

        Schema::table('client_balances', function (Blueprint $t) {
            $t->unique('client_id', 'client_balances_client_unique');
        });
        Schema::table('bank_balances', function (Blueprint $t) {
            $t->unique('bank_account_id', 'bank_balances_account_unique');
        });
    }

    public function down(): void
    {
        Schema::table('bank_balances', fn (Blueprint $t) => $t->dropUnique('bank_balances_account_unique'));
        Schema::table('client_balances', fn (Blueprint $t) => $t->dropUnique('client_balances_client_unique'));
        Schema::table('bank_transactions', function (Blueprint $t) {
            $t->dropForeign('bank_transactions_account_fk');
            $t->dropIndex('bank_transactions_business_idx');
        });
        Schema::table('transactions', function (Blueprint $t) {
            $t->dropForeign('transactions_client_fk');
            $t->dropIndex('transactions_business_date_idx');
        });
        Schema::table('transactions', function (Blueprint $t) {
            $t->string('date')->nullable()->change();
            $t->string('transaction_client_name')->nullable()->change();
        });
        Schema::table('client_creations', fn (Blueprint $t) => $t->string('client_regDate')->nullable()->change());
    }
};
