<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ActivityLogController extends Controller
{
    // Change history of money records for the active business
    public function index(Request $request)
    {
        $bizId = $request->session()->get('business_id');
        $logs = DB::table('activity_logs')
            ->leftJoin('users', 'users.id', '=', 'activity_logs.user_id')
            ->where('activity_logs.business_id', $bizId)
            ->when($request->query('action'), fn ($q, $a) => $q->where('activity_logs.action', $a))
            ->when($request->query('subject'), fn ($q, $s) => $q->where('activity_logs.subject', $s))
            ->when($request->query('user'), fn ($q, $u) => $q->where('activity_logs.user_id', (int) $u))
            ->select('activity_logs.*', 'users.name as user_name')
            ->orderByDesc('activity_logs.id')
            ->paginate(50)
            ->withQueryString();

        // names for ids that appear in the changes (client, account, source, description)
        $ids = ['client' => [], 'account' => [], 'source' => [], 'detail' => [], 'investor' => [], 'category' => [], 'mobile' => []];
        foreach ($logs as $log) {
            foreach ([$log->before, $log->after] as $json) {
                $row = $json ? (json_decode($json, true) ?: []) : [];
                if (!empty($row['transaction_client_name'])) { $ids['client'][] = (int) $row['transaction_client_name']; }
                if (!empty($row['bank_account_id'])) { $ids['account'][] = (int) $row['bank_account_id']; }
                if (!empty($row['transaction_source'])) { $ids['source'][] = (int) $row['transaction_source']; }
                if (!empty($row['transaction_detail_id'])) { $ids['detail'][] = (int) $row['transaction_detail_id']; }
                if (!empty($row['investor_id'])) { $ids['investor'][] = (int) $row['investor_id']; }
                if (!empty($row['category_id'])) { $ids['category'][] = (int) $row['category_id']; }
                if (!empty($row['mobile_account_id'])) { $ids['mobile'][] = (int) $row['mobile_account_id']; }
            }
        }
        $names = [
            'transaction_client_name' => DB::table('client_creations')->whereIn('id', array_unique($ids['client']))->pluck('client_name', 'id')->all(),
            'bank_account_id' => DB::table('bank_accounts')->whereIn('id', array_unique($ids['account']))->pluck('account_name', 'id')->all(),
            'transaction_source' => DB::table('sources')->whereIn('id', array_unique($ids['source']))->pluck('source_name', 'id')->all(),
            'transaction_detail_id' => DB::table('transaction_details')->whereIn('id', array_unique($ids['detail']))->pluck('name', 'id')->all(),
            'investor_id' => DB::table('investors')->whereIn('id', array_unique($ids['investor']))->pluck('name', 'id')->all(),
            'category_id' => DB::table('expense_categories')->whereIn('id', array_unique($ids['category']))->pluck('name', 'id')->all(),
            'mobile_account_id' => DB::table('mobile_accounts')->whereIn('id', array_unique($ids['mobile']))->get(['id', 'provider', 'number'])
                ->mapWithKeys(fn ($m) => [$m->id => trim(($m->provider ?? '').' '.$m->number)])->all(),
        ];

        $users = DB::table('activity_logs')
            ->join('users', 'users.id', '=', 'activity_logs.user_id')
            ->where('activity_logs.business_id', $bizId)
            ->distinct()
            ->orderBy('users.name')
            ->pluck('users.name', 'users.id');

        $counts = DB::table('activity_logs')
            ->where('business_id', $bizId)
            ->where('created_at', '>=', now()->subDays(7))
            ->groupBy('action')
            ->selectRaw('action, COUNT(*) as n')
            ->pluck('n', 'action');

        return view('activity.index', compact('logs', 'names', 'users', 'counts'));
    }
}
