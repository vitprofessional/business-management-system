<?php

namespace App\Services;

use App\Models\Investor;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Investor money and monthly profit, in one place.
 *
 * An investor can have several investments, each with its own start date and yearly %.
 *  capital of an investment = invested - returned (up to a date)
 *  monthly profit           = capital × yearly % ÷ 100 ÷ 12, per investment, for each full month
 *                             counted from its own date (10 Nov -> 10 Dec -> 10 Jan ...).
 *                             A month's profit is due on that date and is listed under the
 *                             calendar month in which it falls.
 *  reserve held             = profit moved to the reserve - profit paid out (per investor)
 */
class InvestorService
{
    public const TYPES = [
        'invest' => 'Investment',
        'withdraw' => 'Capital returned',
        'reserve' => 'Profit to reserve',
        'payout' => 'Profit paid',
    ];

    private static function net($query): float
    {
        return (float) $query->whereIn('type', ['invest', 'withdraw'])
            ->selectRaw("COALESCE(SUM(CASE WHEN type = 'invest' THEN amount ELSE -amount END), 0) as v")
            ->value('v');
    }

    public static function capitalAsOf(int $investorId, ?string $date = null): float
    {
        return self::net(DB::table('investor_entries')->where('investor_id', $investorId)->where('date', '<=', $date ?? now()->toDateString()));
    }

    public static function investmentCapitalAsOf(int $investmentId, ?string $date = null): float
    {
        return self::net(DB::table('investor_entries')->where('investment_id', $investmentId)->where('date', '<=', $date ?? now()->toDateString()));
    }

    public static function reserveHeld(int $investorId): float
    {
        return (float) DB::table('investor_entries')
            ->where('investor_id', $investorId)
            ->whereIn('type', ['reserve', 'payout'])
            ->selectRaw("COALESCE(SUM(CASE WHEN type = 'reserve' THEN amount ELSE -amount END), 0) as v")
            ->value('v');
    }

    public static function totalPaid(int $investorId): float
    {
        return (float) DB::table('investor_entries')->where('investor_id', $investorId)->where('type', 'payout')->sum('amount');
    }

    /** End of the n-th month of an investment (n >= 1): same date n months later (31st -> last day). */
    public static function periodEnd(string $start, int $n): Carbon
    {
        return Carbon::parse($start)->startOfDay()->addMonthsNoOverflow($n);
    }

    /** All investments of an investor with their capital now, monthly profit and next due date. */
    public static function investments(Investor $inv)
    {
        $today = now()->startOfDay();
        return DB::table('investor_investments')->where('investor_id', $inv->id)
            ->orderBy('start_date')->orderBy('id')->get()
            ->map(function ($i) use ($today) {
                $i->invested = (float) DB::table('investor_entries')->where('investment_id', $i->id)->where('type', 'invest')->sum('amount');
                $i->capital = self::investmentCapitalAsOf($i->id);
                $i->monthly_profit = round($i->capital * (float) $i->profit_percent / 1200, 2);
                $i->has_reserve = DB::table('investor_entries')->where('investment_id', $i->id)->where('type', 'reserve')->exists();
                $n = 1;
                while (self::periodEnd($i->start_date, $n)->lt($today)) {
                    $n++;
                }
                $i->next_due = self::periodEnd($i->start_date, $n)->toDateString();
                $i->months_done = $n - 1 + (self::periodEnd($i->start_date, $n)->eq($today) ? 1 : 0);
                return $i;
            });
    }

    /**
     * Profit falling in one calendar month: for each investment, the month (counted from its
     * own date) that completes inside it. Capital is what was held just before that date, so
     * money returned on the completion day still earns the month.
     */
    public static function monthProfit(Investor $inv, string $month): array
    {
        $from = Carbon::createFromFormat('Y-m-d', $month.'-01')->startOfDay();
        $to = $from->copy()->endOfMonth();
        $today = now()->startOfDay();
        $lines = [];
        foreach (DB::table('investor_investments')->where('investor_id', $inv->id)->where('start_date', '<=', $to->toDateString())
                     ->orderBy('start_date')->orderBy('id')->get() as $i) {
            // which month number ends inside [from, to]?
            $start = Carbon::parse($i->start_date)->startOfDay();
            $n = max(1, ($from->year - $start->year) * 12 + $from->month - $start->month);
            $end = self::periodEnd($i->start_date, $n);
            if ($end->lt($from)) {
                $end = self::periodEnd($i->start_date, ++$n);
            }
            if ($end->gt($to)) {
                continue;
            }
            $capital = self::investmentCapitalAsOf($i->id, $end->copy()->subDay()->toDateString());
            if ($capital <= 0) {
                continue;
            }
            $lines[$i->id] = [
                'investment_id' => $i->id,
                'capital' => $capital,
                'percent' => (float) $i->profit_percent,
                'profit' => round($capital * (float) $i->profit_percent / 1200, 2),
                'period_from' => self::periodEnd($i->start_date, $n - 1)->toDateString(),
                'period_to' => $end->toDateString(),
                'number' => $n,
                'due' => $end->lte($today),
            ];
        }
        $capital = array_sum(array_column($lines, 'capital'));
        $profit = round(array_sum(array_column($lines, 'profit')), 2);

        return ['capital' => $capital, 'profit' => $profit, 'lines' => $lines];
    }

    /** Every month from the first investment to this month, newest first, with profit and reserve status. */
    public static function months(Investor $inv): array
    {
        $first = DB::table('investor_investments')->where('investor_id', $inv->id)->min('start_date');
        if (!$first) {
            return [];
        }
        $reserves = DB::table('investor_entries')->where('investor_id', $inv->id)->where('type', 'reserve')->get();

        $rows = [];
        $m = Carbon::parse($first)->startOfMonth();
        $last = now()->startOfMonth();
        while ($m->lte($last)) {
            $key = $m->format('Y-m');
            $done = $reserves->where('month', $key);
            $legacy = $done->whereNull('investment_id')->isNotEmpty();
            $calc = self::monthProfit($inv, $key);
            $doneIds = $done->pluck('investment_id')->filter()->map(fn ($v) => (int) $v)->all();
            $open = $legacy ? [] : array_filter($calc['lines'], fn ($l) => $l['profit'] > 0 && !in_array($l['investment_id'], $doneIds, true));
            $pending = array_filter($open, fn ($l) => $l['due']);
            $upcoming = array_filter($open, fn ($l) => !$l['due']);
            $reservedAmount = (float) $done->sum('amount');
            $rows[] = [
                'month' => $key,
                'label' => $m->format('F Y'),
                'running' => $key === now()->format('Y-m'),
                'capital' => $calc['capital'],
                'lines' => $calc['lines'],
                'done_ids' => $doneIds,
                // a reserved part keeps its saved amount; the rest is worked out now
                'profit' => round($reservedAmount + array_sum(array_column($open, 'profit')), 2),
                'reserved' => $reservedAmount,
                'pending' => round(array_sum(array_column($pending, 'profit')), 2),
                'upcoming' => round(array_sum(array_column($upcoming, 'profit')), 2),
                'reserved_on' => $done->max('date'),
            ];
            $m->addMonth();
        }

        return array_reverse($rows);
    }

    /** Move the profit that is due (its month completed) in a calendar month to the reserve. Returns the amount, or null. */
    public static function reserveMonth(Investor $inv, string $month): ?float
    {
        $legacy = DB::table('investor_entries')->where('investor_id', $inv->id)->where('type', 'reserve')
            ->where('month', $month)->whereNull('investment_id')->exists();
        if ($legacy) {
            return null;
        }
        $moved = 0.0;

        foreach (self::monthProfit($inv, $month)['lines'] as $line) {
            if ($line['profit'] <= 0 || !$line['due']) {
                continue;
            }
            $exists = DB::table('investor_entries')->where('investment_id', $line['investment_id'])
                ->where('type', 'reserve')->where('month', $month)->exists();
            if ($exists) {
                continue;
            }
            $id = DB::table('investor_entries')->insertGetId([
                'business_id' => $inv->business_id,
                'investor_id' => $inv->id,
                'investment_id' => $line['investment_id'],
                'date' => $line['period_to'],
                'type' => 'reserve',
                'amount' => $line['profit'],
                'month' => $month,
                'capital_used' => $line['capital'],
                'percent_used' => $line['percent'],
                'description' => 'Profit, month '.$line['number'].': '.Carbon::parse($line['period_from'])->format('d M Y').' – '.Carbon::parse($line['period_to'])->format('d M Y')
                    .' ('.self::pct($line['percent']).'% a year ÷ 12)',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            ActivityLog::record('created', 'investor_entries', $id, null, ActivityLog::row('investor_entries', $id));
            $moved += $line['profit'];
        }

        return $moved > 0 ? round($moved, 2) : null;
    }

    public static function pct($v): string
    {
        return rtrim(rtrim(number_format((float) $v, 3), '0'), '.') ?: '0';
    }

    /** Totals for the investor list, the capital report and the dashboard. */
    public static function totals(int $bizId): array
    {
        $capital = self::net(DB::table('investor_entries')->where('business_id', $bizId)->where('date', '<=', now()->toDateString()));
        $reserve = (float) DB::table('investor_entries')->where('business_id', $bizId)
            ->whereIn('type', ['reserve', 'payout'])
            ->selectRaw("COALESCE(SUM(CASE WHEN type = 'reserve' THEN amount ELSE -amount END), 0) as v")->value('v');

        $month = now()->format('Y-m');
        $monthProfit = 0.0;
        foreach (Investor::withoutGlobalScope('business')->where('business_id', $bizId)->where('is_active', true)->get() as $inv) {
            $monthProfit += self::monthProfit($inv, $month)['profit'];
        }

        return ['investorCapital' => $capital, 'reserveHeld' => $reserve, 'monthProfit' => round($monthProfit, 2)];
    }
}
