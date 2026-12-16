<?php

use App\Services\LedgerService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Step 2: store the opening balance separately.
 * Existing data is kept: opening = saved current balance - effect of all transactions,
 * so every current balance stays exactly the same after this runs.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('client_creations', 'opening_balance')) {
            Schema::table('client_creations', function (Blueprint $table) {
                $table->decimal('opening_balance', 15, 2)->default(0)->after('client_phone');
            });
        }
        if (!Schema::hasColumn('bank_accounts', 'opening_balance')) {
            Schema::table('bank_accounts', function (Blueprint $table) {
                $table->decimal('opening_balance', 15, 2)->default(0)->after('account_number');
            });
        }

        // Clients
        foreach (DB::table('client_creations')->pluck('id') as $clientId) {
            $saved = DB::table('client_balances')->where('client_id', $clientId)->orderBy('id')->value('balance');
            $net = DB::table('transactions')->where('transaction_client_name', $clientId)
                ->selectRaw("COALESCE(SUM(CASE WHEN LOWER(type) = 'credit' THEN amount ELSE -amount END), 0) as net")
                ->value('net');
            $opening = $saved === null ? 0 : (float) $saved - (float) $net;
            DB::table('client_creations')->where('id', $clientId)->update(['opening_balance' => $opening]);
        }

        // Bank accounts
        [$typeCol, $amtCol] = LedgerService::bankColumns();
        foreach (DB::table('bank_accounts')->pluck('id') as $accountId) {
            $saved = DB::table('bank_balances')->where('bank_account_id', $accountId)->orderBy('id')->value('balance');
            $net = DB::table('bank_transactions')->where('bank_account_id', $accountId)
                ->selectRaw("COALESCE(SUM(CASE WHEN LOWER({$typeCol}) = 'credit' THEN {$amtCol} ELSE -{$amtCol} END), 0) as net")
                ->value('net');
            $opening = $saved === null ? 0 : (float) $saved - (float) $net;
            DB::table('bank_accounts')->where('id', $accountId)->update(['opening_balance' => $opening]);
        }
    }

    public function down(): void
    {
        Schema::table('client_creations', function (Blueprint $table) {
            $table->dropColumn('opening_balance');
        });
        Schema::table('bank_accounts', function (Blueprint $table) {
            $table->dropColumn('opening_balance');
        });
    }
};
