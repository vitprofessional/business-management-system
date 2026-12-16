<?php

namespace App\Http\Controllers;

use App\Models\transaction;
use App\Services\CapitalService;
use App\Support\ModuleRegistry;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    /** Home: quick tiles, module tiles and today's summary (Bank Manager layout). */
    public function index()
    {
        $user = auth()->user();
        $bizId = (int) session('business_id');

        $quickAccess = ModuleRegistry::quickAccess($user);
        $modules = ModuleRegistry::modules($user);
        $canMoney = ModuleRegistry::canOpen($user, 'reports.capital');
        $canTxns = ModuleRegistry::canOpen($user, 'transactions.view|transactions.create');

        $stats = null;
        $daily = [];
        $latest = collect();
        $attention = [];

        if ($bizId) {
            $today = now()->toDateString();

            // Positive client balance = we owe the client; negative = the client owes us.
            $stats = [
                'weOwe' => (float) DB::table('client_balances')->where('business_id', $bizId)->where('balance', '>', 0)->sum('balance'),
                'theyOwe' => (float) -DB::table('client_balances')->where('business_id', $bizId)->where('balance', '<', 0)->sum('balance'),
                'theyOweCount' => DB::table('client_balances')->where('business_id', $bizId)->where('balance', '<', 0)->count(),
                'weOweCount' => DB::table('client_balances')->where('business_id', $bizId)->where('balance', '>', 0)->count(),
            ];
            if ($canMoney) {
                $stats += CapitalService::summary($bizId);
            }

            if ($canTxns) {
                // Last 14 days of client credits/debits for the bar chart
                $from = now()->subDays(13)->toDateString();
                $rows = transaction::query()
                    ->whereBetween('date', [$from, $today])
                    ->selectRaw("date, SUM(CASE WHEN LOWER(type) = 'credit' THEN amount ELSE 0 END) as credit, SUM(CASE WHEN LOWER(type) = 'debit' THEN amount ELSE 0 END) as debit, COUNT(*) as n")
                    ->groupBy('date')->get()
                    ->keyBy(fn ($r) => substr((string) $r->date, 0, 10));
                $max = max(1, (float) $rows->max('credit'), (float) $rows->max('debit'));
                for ($d = now()->subDays(13)->startOfDay(); $d->lte(now()); $d->addDay()) {
                    $r = $rows->get($d->toDateString());
                    $credit = (float) ($r->credit ?? 0);
                    $debit = (float) ($r->debit ?? 0);
                    $daily[] = [
                        'label' => $d->format('d'),
                        'date' => $d->format('D, j M Y'),
                        'credit' => $credit, 'debit' => $debit,
                        'creditPct' => round($credit / $max * 100), 'debitPct' => round($debit / $max * 100),
                    ];
                }
                $stats['todayCredit'] = (float) ($rows->get($today)->credit ?? 0);
                $stats['todayDebit'] = (float) ($rows->get($today)->debit ?? 0);
                $stats['todayCount'] = (int) ($rows->get($today)->n ?? 0);

                $latest = transaction::query()
                    ->leftJoin('client_creations', 'client_creations.id', '=', 'transactions.transaction_client_name')
                    ->select('transactions.*', 'client_creations.client_name')
                    ->orderByDesc('transactions.date')->orderByDesc('transactions.id')
                    ->limit(6)->get();
            }

            // Things to look at today
            if ($stats['theyOweCount'] > 0 && ModuleRegistry::canOpen($user, 'clients.manage')) {
                $attention[] = ['label' => 'Clients who owe you money', 'count' => $stats['theyOweCount'], 'icon' => 'fa-hand-holding-dollar', 'palette' => 'result', 'route' => 'clientCreation'];
            }
            if (ModuleRegistry::canOpen($user, 'mobile.manage')) {
                if (!DB::table('daily_cash_records')->where('business_id', $bizId)->where('date', $today)->exists()) {
                    $attention[] = ['label' => 'No cash-in-hand entry today', 'count' => null, 'icon' => 'fa-calculator', 'palette' => 'attendance', 'route' => 'mobile.cashCalculator'];
                }
                $accounts = DB::table('mobile_accounts')->where('business_id', $bizId)->count();
                $doneToday = DB::table('mobile_entries')
                    ->join('mobile_accounts', 'mobile_entries.mobile_account_id', '=', 'mobile_accounts.id')
                    ->where('mobile_accounts.business_id', $bizId)->where('mobile_entries.date', $today)
                    ->distinct()->count('mobile_entries.mobile_account_id');
                if ($accounts > $doneToday) {
                    $attention[] = ['label' => 'Mobile balances not entered today', 'count' => $accounts - $doneToday, 'icon' => 'fa-mobile-screen-button', 'palette' => 'staff', 'route' => 'mobile.index'];
                }
            }
        }

        return view('dashboard', compact('quickAccess', 'modules', 'stats', 'daily', 'latest', 'attention', 'canMoney', 'canTxns'));
    }

    /** A module's own tile page. */
    public function module(string $slug)
    {
        $module = ModuleRegistry::find($slug, auth()->user());
        abort_if(!$module, 404);

        return view('module', compact('module'));
    }
}
