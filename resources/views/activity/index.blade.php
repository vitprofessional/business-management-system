@extends('include')
@section('backTitle') Activity Log @endsection
@section('bodyTitleFrist') Activity Log @endsection
@section('cmBare') 1 @endsection
@section('bodyContent')
@php
    $subjects = [
        'transactions' => 'Client transaction',
        'bank_transactions' => 'Bank transaction',
        'daily_cash_records' => 'Cash record',
        'client_creations' => 'Client',
        'bank_accounts' => 'Bank account',
        'expenses' => 'Income / expense',
        'bank_profits' => 'Bank profit',
        'investors' => 'Investor',
        'investor_investments' => 'Investment',
        'investor_entries' => 'Investor money',
    ];
    $actionNames = ['created' => 'Added', 'updated' => 'Changed', 'deleted' => 'Deleted'];
    $tag = ['created' => 'bm-c-finance', 'updated' => 'bm-c-result', 'deleted' => 'bm-c-danger'];
    $icon = ['created' => 'fa-plus', 'updated' => 'fa-pen', 'deleted' => 'fa-trash'];
    $hidden = ['id', 'business_id', 'created_at', 'updated_at', 'txnBalance', 'user_id', 'client_transaction_id', 'expense_id', 'investment_id', 'capital_used', 'percent_used'];
    $labels = [
        'transaction_client_name' => 'Client', 'transaction_source' => 'Source', 'bank_account_id' => 'Account',
        'transaction_detail_id' => 'Description', 'transaction_type' => 'Type', 'transaction_date' => 'Date',
        'reference_no' => 'Reference', 'opening_balance' => 'Opening balance', 'client_name' => 'Name',
        'client_phone' => 'Phone', 'client_email' => 'Email', 'client_regDate' => 'Added on', 'account_name' => 'Account name',
        'account_number' => 'Account number', 'bank_manage_id' => 'Bank', 'entry_date' => 'Opened on',
        'investor_id' => 'Investor', 'category_id' => 'Category', 'mobile_account_id' => 'Mobile number', 'mobile_mode' => 'Mobile type',
        'profit_rate' => 'Rate (৳ per 1,000)', 'profit_percent' => 'Yearly profit', 'is_active' => 'Active', 'start_date' => 'Start date',
    ];
    $valueNames = [
        'channel' => ['cash' => 'Cash', 'bank' => 'Bank', 'mobile' => 'Mobile'],
        'mobile_mode' => ['agent' => 'Agent', 'personal' => 'Personal'],
        'type' => ['invest' => 'Investment', 'withdraw' => 'Capital returned', 'reserve' => 'Moved to reserve', 'payout' => 'Profit paid', 'income' => 'Income', 'expense' => 'Expense', 'credit' => 'Cash in', 'debit' => 'Cash out'],
        'is_active' => ['1' => 'Yes', '0' => 'No'],
    ];
    $show = function ($key, $value) use ($names, $valueNames) {
        if ($value === null || $value === '') { return '—'; }
        if (isset($names[$key][$value])) { return $names[$key][$value]; }
        if (is_scalar($value) && isset($valueNames[$key][(string) (is_bool($value) ? (int) $value : $value)])) { return $valueNames[$key][(string) (is_bool($value) ? (int) $value : $value)]; }
        if (in_array($key, ['amount', 'opening_balance', 'profit'], true) && is_numeric($value)) { return \App\Support\Format::signed($value); }
        if ($key === 'profit_percent' && is_numeric($value)) { return rtrim(rtrim(number_format((float) $value, 3), '0'), '.').'% a year'; }
        if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}( 00:00:00)?$/', $value)) { return \Carbon\Carbon::parse($value)->format('d M Y'); }
        return is_scalar($value) ? (string) $value : json_encode($value);
    };
    $link = fn ($over) => route('activity.index', array_filter(array_merge(request()->only(['subject', 'action', 'user']), $over), fn ($v) => $v !== null && $v !== ''));
@endphp
<div class="bm-page bm-c-people">
    @include('partials.page-head', ['actions' => '',
        'icon' => 'fa-clock-rotate-left', 'title' => 'Activity log',
        'subtitle' => 'Who added, changed or deleted which money record, and when. Deleted records keep their old values here so they can be typed back in.',
    ])
    @include('partials.flash')

    <div class="bm-kpis">
        @foreach($actionNames as $k => $l)
        <div class="bm-kpi {{ $tag[$k] }}"><span class="bm-kpi-icon"><i class="fa-solid {{ $icon[$k] }}" aria-hidden="true"></i></span>
            <div class="bm-kpi-body"><span class="bm-kpi-label">{{ $l }}</span><span class="bm-kpi-value">{{ (int) ($counts[$k] ?? 0) }}</span><span class="bm-kpi-hint">Last 7 days</span></div></div>
        @endforeach
    </div>

    <section class="bm-panel">
        <div class="bm-panel-head bm-c-people"><span class="bm-card-icon"><i class="fa-solid fa-list" aria-hidden="true"></i></span><h2>Changes</h2></div>
        <div class="bm-panel-body">
            <div class="bm-chip-row"><span>Record:</span>
                <a class="bm-pill-link {{ !request('subject') ? 'is-on' : '' }}" href="{{ $link(['subject' => null]) }}">All</a>
                @foreach($subjects as $k => $l)<a class="bm-pill-link {{ request('subject') === $k ? 'is-on' : '' }}" href="{{ $link(['subject' => $k]) }}">{{ $l }}</a>@endforeach
            </div>
            <div class="bm-chip-row"><span>Action:</span>
                <a class="bm-pill-link {{ !request('action') ? 'is-on' : '' }}" href="{{ $link(['action' => null]) }}">All</a>
                @foreach($actionNames as $k => $l)<a class="bm-pill-link {{ request('action') === $k ? 'is-on' : '' }}" href="{{ $link(['action' => $k]) }}">{{ $l }}</a>@endforeach
                @if($users->count() > 1)
                    <span class="ms-3">User:</span>
                    <a class="bm-pill-link {{ !request('user') ? 'is-on' : '' }}" href="{{ $link(['user' => null]) }}">Everyone</a>
                    @foreach($users as $id => $n)<a class="bm-pill-link {{ (string) request('user') === (string) $id ? 'is-on' : '' }}" href="{{ $link(['user' => $id]) }}">{{ $n }}</a>@endforeach
                @endif
            </div>

            @if($logs->isEmpty())
                <div class="bm-empty-state mt-3"><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i> Nothing recorded yet for this filter.</div>
            @else
            <div class="bm-table-wrap mt-3">
                <table class="bm-table" data-no-datatable>
                    <thead><tr><th>When</th><th>Who</th><th>What</th><th>Details</th></tr></thead>
                    <tbody>
                    @foreach($logs as $log)
                        @php
                            $before = $log->before ? (json_decode($log->before, true) ?: []) : [];
                            $after = $log->after ? (json_decode($log->after, true) ?: []) : [];
                            $keys = array_diff(array_unique(array_merge(array_keys($before), array_keys($after))), $hidden);
                        @endphp
                        <tr>
                            <td class="text-nowrap">{{ \Carbon\Carbon::parse($log->created_at)->timezone('Asia/Dhaka')->format('d M Y') }}<small class="d-block text-muted">{{ \Carbon\Carbon::parse($log->created_at)->timezone('Asia/Dhaka')->format('h:i A') }}</small></td>
                            <td>{{ $log->user_name ?? '—' }}</td>
                            <td><span class="bm-tag {{ $tag[$log->action] ?? 'bm-c-people' }}"><i class="fa-solid {{ $icon[$log->action] ?? 'fa-circle' }}" aria-hidden="true"></i> {{ $actionNames[$log->action] ?? $log->action }}</span>
                                <small class="d-block text-muted">{{ $subjects[$log->subject] ?? $log->subject }} #{{ $log->subject_id }}</small></td>
                            <td class="cm-log-changes">
                                @foreach($keys as $k)
                                    @php $b = $before[$k] ?? null; $a = $after[$k] ?? null; @endphp
                                    @if($log->action === 'updated' && $b == $a) @continue @endif
                                    @if($log->action !== 'updated' && ($a ?? $b) === null) @continue @endif
                                    <div><span class="cm-log-key">{{ $labels[$k] ?? ucfirst(str_replace('_', ' ', $k)) }}</span>
                                        @if($log->action === 'updated')
                                            <span class="cm-log-old">{{ $show($k, $b) }}</span> <i class="fa-solid fa-arrow-right text-muted" aria-hidden="true"></i> <span class="cm-log-new">{{ $show($k, $a) }}</span>
                                        @else
                                            <span>{{ $show($k, $a ?? $b) }}</span>
                                        @endif
                                    </div>
                                @endforeach
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="bm-pager">{{ $logs->links('pagination::bootstrap-5') }}</div>
            @endif
        </div>
    </section>
</div>
@endsection
