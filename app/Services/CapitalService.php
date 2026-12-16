<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * One place for the Capital formula, used by the Capital report and the dashboard.
 *
 * Capital = bank balances + mobile balances (latest entry per number up to today)
 *         + cash in hand (cash calculator records) - client balances.
 * A positive client balance is money owed to the client, so it is subtracted.
 */
class CapitalService
{
    /**
     * Sum of each mobile number's latest balance on or before $date
     * (strictly before it when $before is true). A number with no entry yet counts as 0.
     */
    public static function mobileTotalAsOf(int $bizId, string $date, bool $before = false): float
    {
        $latestPerAccount = DB::table('mobile_entries')
            ->join('mobile_accounts', 'mobile_entries.mobile_account_id', '=', 'mobile_accounts.id')
            ->where('mobile_accounts.business_id', $bizId)
            ->where('mobile_entries.date', $before ? '<' : '<=', $date)
            ->groupBy('mobile_entries.mobile_account_id')
            ->selectRaw('MAX(mobile_entries.date) as d, mobile_entries.mobile_account_id as a');

        return (float) DB::table('mobile_entries')
            ->joinSub($latestPerAccount, 'latest', function ($j) {
                $j->on('mobile_entries.mobile_account_id', '=', 'latest.a')
                  ->on('mobile_entries.date', '=', 'latest.d');
            })
            ->sum('mobile_entries.balance');
    }

    public static function summary(int $bizId): array
    {
        $today = now()->toDateString();

        $totalBank = (float) DB::table('bank_balances')->where('business_id', $bizId)->sum('balance');
        $totalClients = (float) DB::table('client_balances')->where('business_id', $bizId)->sum('balance');

        $totalMobileBalance = self::mobileTotalAsOf($bizId, $today);
        $totalMobileProfit = (float) DB::table('mobile_entries')
            ->join('mobile_accounts', 'mobile_entries.mobile_account_id', '=', 'mobile_accounts.id')
            ->where('mobile_accounts.business_id', $bizId)
            ->where('mobile_entries.date', $today)
            ->sum('mobile_entries.profit');

        $cashQuery = DB::table('daily_cash_records')->where('business_id', $bizId);
        if (config('cashmanager.capital_cash_mode') === 'today') {
            $cashQuery->where('date', $today);
        } else {
            $cashQuery->where('date', '<=', $today);
        }
        $totalCash = (float) $cashQuery
            ->selectRaw("COALESCE(SUM(CASE WHEN LOWER(type) = 'credit' THEN amount ELSE -amount END), 0) as net")
            ->value('net');

        $inv = InvestorService::totals($bizId);
        $capitalTotal = $totalBank + $totalMobileBalance + $totalCash - $totalClients;

        return [
            'totalBank' => $totalBank,
            'totalClients' => $totalClients,
            'totalMobileBalance' => $totalMobileBalance,
            'totalMobileProfit' => $totalMobileProfit,
            'totalCash' => $totalCash,
            'capitalTotal' => $capitalTotal,
            // Investor money is what the business runs on; what is left over is the owner's own profit or loss.
            'investorCapital' => $inv['investorCapital'],
            'investorReserve' => $inv['reserveHeld'],
            'investorMonthProfit' => $inv['monthProfit'],
            'ownerNet' => $capitalTotal - $inv['investorCapital'],
        ];
    }
}
