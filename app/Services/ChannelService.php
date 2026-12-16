<?php

namespace App\Services;

use App\Models\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The channel of a client transaction: cash, one bank account or one mobile number.
 *
 *  - Bank / cash: a linked row is written into bank_transactions / daily_cash_records,
 *    so the money is entered once. Credit (client gave money) = money in, Debit = money out.
 *  - Mobile: daily mobile balances stay as they are; the transaction carries Agent/Personal
 *    and the profit = amount × rate ÷ 1,000. Profit is never shown on the client's statement.
 */
class ChannelService
{
    public const MODES = ['agent' => 'Agent', 'personal' => 'Personal'];

    public static function rates(): array
    {
        return [
            'agent' => (float) Config::get('mobile_rate_agent', 0),
            'personal' => (float) Config::get('mobile_rate_personal', 0),
        ];
    }

    /** Everything the channel picker needs. */
    public static function options(int $bizId): array
    {
        $banks = DB::table('bank_accounts')
            ->leftJoin('bank_manages', 'bank_manages.id', '=', 'bank_accounts.bank_manage_id')
            ->where('bank_accounts.business_id', $bizId)
            ->orderBy('bank_manages.bank_name')->orderBy('bank_accounts.account_name')
            ->get(['bank_accounts.id', 'bank_accounts.account_name', 'bank_accounts.account_number', 'bank_manages.bank_name']);
        $mobiles = DB::table('mobile_accounts')->where('business_id', $bizId)
            ->orderBy('provider')->orderBy('number')->get(['id', 'provider', 'number']);

        return compact('banks', 'mobiles');
    }

    /** "cash", "bank:5", "mobile:7" -> [channel, bankId, mobileId] */
    public static function parse(?string $value): array
    {
        $value = (string) $value;
        if ($value === 'cash') {
            return ['cash', null, null];
        }
        if (preg_match('/^(bank|mobile):(\d+)$/', $value, $m)) {
            return $m[1] === 'bank' ? ['bank', (int) $m[2], null] : ['mobile', null, (int) $m[2]];
        }
        return [null, null, null];
    }

    public static function value($txn): string
    {
        return match ($txn->channel ?? null) {
            'cash' => 'cash',
            'bank' => 'bank:'.$txn->bank_account_id,
            'mobile' => 'mobile:'.$txn->mobile_account_id,
            default => '',
        };
    }

    /** Name shown to the client: "Cash", the bank name, or the mobile provider (e.g. bKash). */
    public static function sqlLabel(): string
    {
        return "CASE transactions.channel
                    WHEN 'cash' THEN 'Cash'
                    WHEN 'bank' THEN COALESCE(ch_bm.bank_name, ch_ba.account_name, 'Bank')
                    WHEN 'mobile' THEN COALESCE(NULLIF(ch_ma.provider, ''), 'Mobile banking')
                    ELSE NULL END";
    }

    /** Joins used by lists and reports to name the channel. */
    public static function joinLabels($query)
    {
        return $query
            ->leftJoin('bank_accounts as ch_ba', 'ch_ba.id', '=', 'transactions.bank_account_id')
            ->leftJoin('bank_manages as ch_bm', 'ch_bm.id', '=', 'ch_ba.bank_manage_id')
            ->leftJoin('mobile_accounts as ch_ma', 'ch_ma.id', '=', 'transactions.mobile_account_id');
    }

    /**
     * Write the linked bank/cash row for this transaction (removing any old one first)
     * and work out mobile profit. Returns bank account ids whose balances need rebuilding.
     */
    public static function sync(object $txn, ?string $clientName = null): array
    {
        $touched = self::unlink((int) $txn->id);
        $label = 'Client: '.($clientName ?: '#'.$txn->transaction_client_name).($txn->description ? ' · '.$txn->description : '');
        $type = strtolower((string) $txn->type) === 'credit' ? 'credit' : 'debit';
        $now = now();

        if ($txn->channel === 'bank' && $txn->bank_account_id) {
            [$typeCol, $amtCol] = LedgerService::bankColumns();
            $dateCol = self::bankDateColumn();
            DB::table('bank_transactions')->insert([
                'bank_account_id' => $txn->bank_account_id,
                'business_id' => $txn->business_id,
                $typeCol => ucfirst($type),
                $amtCol => $txn->amount,
                $dateCol => substr((string) $txn->date, 0, 10),
                'description' => mb_substr($label, 0, 255),
                'client_transaction_id' => $txn->id,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $touched[] = (int) $txn->bank_account_id;
        } elseif ($txn->channel === 'cash') {
            DB::table('daily_cash_records')->insert([
                'business_id' => $txn->business_id,
                'date' => substr((string) $txn->date, 0, 10),
                'type' => $type,
                'amount' => $txn->amount,
                'description' => mb_substr($label, 0, 255),
                'reference_no' => 'TXN-'.$txn->id,
                'client_transaction_id' => $txn->id,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        return array_values(array_unique($touched));
    }

    /** Remove linked rows; returns bank account ids to rebuild. */
    public static function unlink(int $txnId): array
    {
        $banks = DB::table('bank_transactions')->where('client_transaction_id', $txnId)->pluck('bank_account_id')->map(fn ($v) => (int) $v)->all();
        DB::table('bank_transactions')->where('client_transaction_id', $txnId)->delete();
        DB::table('daily_cash_records')->where('client_transaction_id', $txnId)->delete();

        return $banks;
    }

    /**
     * Write a linked bank/cash row for any record (an income/expense entry, ...).
     * $linkCol is the column on bank_transactions / daily_cash_records that points back.
     * Returns bank account ids whose balances need rebuilding (old and new).
     */
    public static function linkRow(string $linkCol, int $id, ?string $channel, ?int $bankId, string $type, float $amount, string $date, string $label, int $businessId): array
    {
        $touched = self::unlinkBy($linkCol, $id);
        $type = $type === 'credit' ? 'credit' : 'debit';
        $now = now();
        if ($channel === 'bank' && $bankId) {
            [$typeCol, $amtCol] = LedgerService::bankColumns();
            DB::table('bank_transactions')->insert([
                'bank_account_id' => $bankId, 'business_id' => $businessId,
                $typeCol => ucfirst($type), $amtCol => $amount, self::bankDateColumn() => $date,
                'description' => mb_substr($label, 0, 255), $linkCol => $id,
                'created_at' => $now, 'updated_at' => $now,
            ]);
            $touched[] = $bankId;
        } elseif ($channel === 'cash') {
            DB::table('daily_cash_records')->insert([
                'business_id' => $businessId, 'date' => $date, 'type' => $type, 'amount' => $amount,
                'description' => mb_substr($label, 0, 255), $linkCol => $id,
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        return array_values(array_unique($touched));
    }

    public static function unlinkBy(string $linkCol, int $id): array
    {
        $banks = DB::table('bank_transactions')->where($linkCol, $id)->pluck('bank_account_id')->map(fn ($v) => (int) $v)->all();
        DB::table('bank_transactions')->where($linkCol, $id)->delete();
        DB::table('daily_cash_records')->where($linkCol, $id)->delete();

        return $banks;
    }

    /** Profit for a mobile transaction: amount × rate ÷ 1,000. */
    public static function profit(float $amount, ?float $rate): float
    {
        return round($amount * (float) $rate / 1000, 2);
    }

    public static function bankDateColumn(): string
    {
        foreach (['date', 'txn_date', 'transaction_date', 'trans_date', 'entry_date'] as $c) {
            if (Schema::hasColumn('bank_transactions', $c)) {
                return $c;
            }
        }
        return 'transaction_date';
    }
}
