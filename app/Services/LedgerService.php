<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The one place that works out balances.
 *
 * Rule: current balance = opening balance + every transaction's effect.
 *   Credit = +amount, Debit = -amount.
 *   Client: a positive balance means the client is owed money by us.
 *
 * client_balances / bank_balances are only a saved copy of that result,
 * rebuilt from scratch after every change, so they can never drift.
 */
class LedgerService
{
    public static function effect(?string $type, $amount): float
    {
        return strtolower((string) $type) === 'credit' ? (float) $amount : -(float) $amount;
    }

    /**
     * Rebuild one client's running balances (txnBalance) and saved balance.
     * Returns the new current balance, or null when the client does not exist.
     */
    public static function recalcClient(int $clientId): ?float
    {
        $client = DB::table('client_creations')->where('id', $clientId)->first();
        if (!$client) {
            return null;
        }

        $running = (float) ($client->opening_balance ?? 0);

        $txns = DB::table('transactions')
            ->where('transaction_client_name', $clientId)
            ->orderBy('date')
            ->orderBy('id')
            ->get(['id', 'type', 'amount']);

        foreach ($txns as $txn) {
            $running += self::effect($txn->type, $txn->amount);
            DB::table('transactions')->where('id', $txn->id)->update(['txnBalance' => $running]);
        }

        self::saveBalance('client_balances', 'client_id', $clientId, $client->business_id, $running);

        return $running;
    }

    /**
     * Rebuild one bank account's saved balance. Returns it, or null if missing.
     */
    public static function recalcBank(int $accountId): ?float
    {
        $account = DB::table('bank_accounts')->where('id', $accountId)->first();
        if (!$account) {
            return null;
        }

        [$typeCol, $amtCol] = self::bankColumns();

        $txns = DB::table('bank_transactions')
            ->where('bank_account_id', $accountId)
            ->get([$typeCol.' as t', $amtCol.' as a']);

        $balance = (float) ($account->opening_balance ?? 0);
        foreach ($txns as $txn) {
            $balance += self::effect($txn->t, $txn->a);
        }

        self::saveBalance('bank_balances', 'bank_account_id', $accountId, $account->business_id, $balance);

        return $balance;
    }

    /** Remove the saved balance row when a client or account is deleted. */
    public static function forget(string $table, string $keyCol, array $ids): void
    {
        if ($ids) {
            DB::table($table)->whereIn($keyCol, $ids)->delete();
        }
    }

    /** bank_transactions has used different column names over time. */
    public static function bankColumns(): array
    {
        $pick = function (array $candidates, string $fallback) {
            foreach ($candidates as $c) {
                if (Schema::hasColumn('bank_transactions', $c)) {
                    return $c;
                }
            }
            return $fallback;
        };

        return [
            $pick(['type', 'transaction_type', 'txn_type', 'payment_type', 'tran_type', 'txnType', 'trx_type'], 'type'),
            $pick(['amount', 'txn_amount', 'transaction_amount', 'credit_amount', 'debit_amount', 'amount_paid'], 'amount'),
        ];
    }

    private static function saveBalance(string $table, string $keyCol, int $id, $businessId, float $balance): void
    {
        $now = now();
        // one row per client/account; drop stray duplicates from older code
        $rows = DB::table($table)->where($keyCol, $id)->orderBy('id')->pluck('id');
        if ($rows->count() > 1) {
            DB::table($table)->whereIn('id', $rows->slice(1))->delete();
        }

        if ($rows->isNotEmpty()) {
            DB::table($table)->where('id', $rows->first())->update([
                'balance' => $balance,
                'business_id' => $businessId,
                'updated_at' => $now,
            ]);
        } else {
            DB::table($table)->insert([
                $keyCol => $id,
                'business_id' => $businessId,
                'balance' => $balance,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }
}
