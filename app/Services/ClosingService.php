<?php

namespace App\Services;

use App\Models\Investor;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * End-of-day picture of the business for one date: every balance as it stood that day,
 * who owes what, capital, investor money, and the day's / month's profit and costs.
 */
class ClosingService
{
    /** Balances as of the end of $date. */
    public static function balances(int $bizId, string $date): array
    {
        [$typeCol, $amtCol] = LedgerService::bankColumns();
        $dateCol = ChannelService::bankDateColumn();

        $net = DB::table('bank_transactions')->where('business_id', $bizId)->where($dateCol, '<=', $date)
            ->groupBy('bank_account_id')
            ->selectRaw("bank_account_id, SUM(CASE WHEN LOWER({$typeCol}) = 'credit' THEN {$amtCol} ELSE -{$amtCol} END) as net")
            ->pluck('net', 'bank_account_id');
        $banks = DB::table('bank_accounts')
            ->leftJoin('bank_manages', 'bank_manages.id', '=', 'bank_accounts.bank_manage_id')
            ->where('bank_accounts.business_id', $bizId)
            ->orderBy('bank_manages.bank_name')->orderBy('bank_accounts.account_name')
            ->get(['bank_accounts.id', 'bank_accounts.account_name', 'bank_accounts.account_number', 'bank_accounts.opening_balance', 'bank_manages.bank_name'])
            ->map(function ($b) use ($net) {
                $b->balance = (float) $b->opening_balance + (float) ($net[$b->id] ?? 0);
                return $b;
            });

        $mobiles = DB::table('mobile_accounts as a')->where('a.business_id', $bizId)
            ->select('a.id', 'a.provider', 'a.number')
            ->selectRaw('(select e.balance from mobile_entries e where e.mobile_account_id = a.id and e.date <= ? order by e.date desc, e.id desc limit 1) as balance', [$date])
            ->selectRaw('(select max(e.date) from mobile_entries e where e.mobile_account_id = a.id and e.date <= ?) as last_date', [$date])
            ->orderBy('a.provider')->orderBy('a.number')->get();

        $cashQ = DB::table('daily_cash_records')->where('business_id', $bizId);
        config('cashmanager.capital_cash_mode') === 'today' ? $cashQ->where('date', $date) : $cashQ->where('date', '<=', $date);
        $cash = (float) $cashQ->selectRaw("COALESCE(SUM(CASE WHEN LOWER(type) = 'credit' THEN amount ELSE -amount END), 0) as v")->value('v');

        $clientNet = DB::table('transactions')->where('business_id', $bizId)->where('date', '<=', $date)
            ->whereNotNull('transaction_client_name')->groupBy('transaction_client_name')
            ->selectRaw("transaction_client_name as cid, SUM(CASE WHEN LOWER(type) = 'credit' THEN amount ELSE -amount END) as net")
            ->pluck('net', 'cid');
        $clients = DB::table('client_creations')->where('business_id', $bizId)->orderBy('client_name')
            ->get(['id', 'client_name', 'client_phone', 'opening_balance'])
            ->map(function ($c) use ($clientNet) {
                $c->balance = round((float) $c->opening_balance + (float) ($clientNet[$c->id] ?? 0), 2);
                return $c;
            });

        $totalBank = (float) $banks->sum('balance');
        $totalMobile = (float) $mobiles->sum(fn ($m) => (float) $m->balance);
        $weOwe = (float) $clients->where('balance', '>', 0)->sum('balance');
        $theyOwe = (float) -$clients->where('balance', '<', 0)->sum('balance');

        return [
            'banks' => $banks, 'mobiles' => $mobiles, 'clients' => $clients,
            'totalBank' => $totalBank, 'totalMobile' => $totalMobile, 'cash' => $cash,
            'weOwe' => $weOwe, 'theyOwe' => $theyOwe,
            'capital' => $totalBank + $totalMobile + $cash - $weOwe + $theyOwe,
        ];
    }

    /** Profit and costs between two dates (inclusive). */
    public static function profitAndLoss(int $bizId, string $from, string $to): array
    {
        $between = fn ($q, $col = 'date') => $q->where('business_id', $bizId)->whereBetween($col, [$from, $to]);
        $mobileProfit = (float) $between(DB::table('transactions'))->where('channel', 'mobile')->sum('profit');
        $bankProfit = (float) $between(DB::table('bank_profits'))->sum('amount');
        $income = (float) $between(DB::table('expenses'))->where('type', 'income')->sum('amount');
        $expense = (float) $between(DB::table('expenses'))->where('type', 'expense')->sum('amount');
        $mobileVolume = (float) $between(DB::table('transactions'))->where('channel', 'mobile')->sum('amount');

        return compact('mobileProfit', 'bankProfit', 'income', 'expense', 'mobileVolume') + [
            'net' => $mobileProfit + $bankProfit + $income - $expense,
        ];
    }

    /** Investor capital as of a date, and investor profit falling due in that date's month. */
    public static function investors(int $bizId, string $date): array
    {
        $capital = (float) DB::table('investor_entries')->where('business_id', $bizId)->where('date', '<=', $date)
            ->whereIn('type', ['invest', 'withdraw'])
            ->selectRaw("COALESCE(SUM(CASE WHEN type = 'invest' THEN amount ELSE -amount END), 0) as v")->value('v');
        $reserve = (float) DB::table('investor_entries')->where('business_id', $bizId)->where('date', '<=', $date)
            ->whereIn('type', ['reserve', 'payout'])
            ->selectRaw("COALESCE(SUM(CASE WHEN type = 'reserve' THEN amount ELSE -amount END), 0) as v")->value('v');

        $month = substr($date, 0, 7);
        $monthProfit = 0.0;
        $dueToday = 0.0;
        foreach (Investor::withoutGlobalScope('business')->where('business_id', $bizId)->get() as $inv) {
            foreach (InvestorService::monthProfit($inv, $month)['lines'] as $l) {
                $monthProfit += $l['profit'];
                if ($l['period_to'] === $date) {
                    $dueToday += $l['profit'];
                }
            }
        }

        return ['capital' => $capital, 'reserve' => $reserve, 'monthProfit' => round($monthProfit, 2), 'dueToday' => round($dueToday, 2)];
    }

    /** Everything the daily closing page shows. */
    public static function snapshot(int $bizId, string $date): array
    {
        $d = Carbon::parse($date);
        $prev = $d->copy()->subDay()->toDateString();
        $balances = self::balances($bizId, $d->toDateString());
        $previous = self::balances($bizId, $prev);
        $investors = self::investors($bizId, $d->toDateString());
        $day = self::profitAndLoss($bizId, $d->toDateString(), $d->toDateString());
        $month = self::profitAndLoss($bizId, $d->copy()->startOfMonth()->toDateString(), $d->toDateString());

        // what is still missing for the day
        $missing = [];
        $accounts = DB::table('mobile_accounts')->where('business_id', $bizId)->count();
        $entered = DB::table('mobile_entries')->join('mobile_accounts', 'mobile_accounts.id', '=', 'mobile_entries.mobile_account_id')
            ->where('mobile_accounts.business_id', $bizId)->where('mobile_entries.date', $d->toDateString())
            ->distinct()->count('mobile_entries.mobile_account_id');
        if ($accounts > $entered) {
            $missing[] = ['label' => ($accounts - $entered).' mobile '.($accounts - $entered === 1 ? 'balance' : 'balances'), 'route' => 'mobile.index', 'params' => ['date' => $d->toDateString()]];
        }
        if (!DB::table('bank_profits')->where('business_id', $bizId)->where('date', $d->toDateString())->exists()) {
            $missing[] = ['label' => 'Bank profit', 'route' => 'bankProfit.index', 'params' => []];
        }
        if (!DB::table('daily_cash_records')->where('business_id', $bizId)->where('date', $d->toDateString())->exists()) {
            $missing[] = ['label' => 'Cash in hand', 'route' => 'mobile.cashCalculator', 'params' => ['date' => $d->toDateString()]];
        }

        return [
            'date' => $d,
            'balances' => $balances,
            'previousCapital' => $previous['capital'],
            'change' => $balances['capital'] - $previous['capital'],
            'investors' => $investors,
            'ownerNet' => $balances['capital'] - $investors['capital'],
            'day' => $day,
            'month' => $month,
            // the month's result after the investors' share of profit
            'monthAfterInvestors' => $month['net'] - $investors['monthProfit'],
            'missing' => $missing,
        ];
    }
}
