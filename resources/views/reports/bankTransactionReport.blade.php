@extends('include')
@section('backTitle') Bank Statement @endsection
@section('bodyTitleFrist') Bank Statement @endsection
@section('cmBare') 1 @endsection
@section('bodyContent')
@php
    $money = fn ($v) => \App\Support\Format::money($v);
    $s = $statement;
    $canEdit = \App\Support\ModuleRegistry::canOpen(auth()->user(), 'bank.transactions.create');
    $q = array_merge(['account_id' => $accountId], $rangeQuery);
    $actions = '';
    if ($s) {
        $actions = '<button type="button" class="bm-btn bm-btn-ghost bm-btn-sm" onclick="window.print()"><i class="fa-solid fa-print" aria-hidden="true"></i> Print</button>'
                 .'<a class="bm-btn bm-btn-ghost bm-btn-sm" href="'.route('reports.bankTransaction.export', $q).'"><i class="fa-solid fa-file-csv" aria-hidden="true"></i> CSV</a>'
                 .'<a class="bm-btn bm-btn-ghost bm-btn-sm" href="'.route('reports.bankTransaction.pdf', $q).'"><i class="fa-solid fa-file-pdf" aria-hidden="true"></i> PDF</a>';
    }
    $acc = $s['account'] ?? null;
@endphp

<div class="bm-page bm-c-academic">
    @include('partials.page-head', [
        'icon' => 'fa-building-columns', 'title' => $acc ? $acc->account_name : 'Bank statement',
        'subtitle' => $acc ? 'Statement · '.$range['label'].($acc->bank_name ? ' · '.$acc->bank_name : '').($acc->account_number ? ' · '.$acc->account_number : '') : 'Pick an account for a full statement, or see every account\'s totals for a period.',
        'actions' => $actions,
    ])
    @include('partials.flash')

    @include('partials.report-range', [
        'route' => 'reports.bankTransaction', 'range' => $range,
        'pickName' => 'account_id', 'pickLabel' => 'Account', 'pickAll' => 'All accounts (summary)', 'pickValue' => $accountId,
        'pickOptions' => $accounts->mapWithKeys(fn ($a) => [$a->id => $a->account_name.($a->account_number ? ' · '.$a->account_number : '')])->all(),
    ])

    @section('printTitle', $acc ? 'Bank Statement' : 'Bank Accounts Summary')
    @section('printSubtitle', ($acc ? trim($acc->account_name.($acc->bank_name ? ' · '.$acc->bank_name : '').($acc->account_number ? ' · A/C '.$acc->account_number : '')).' · ' : 'All accounts · ').'Period: '.$range['label'])

    @if($s)
        <div class="bm-kpis">
            <div class="bm-kpi bm-c-people"><span class="bm-kpi-icon"><i class="fa-solid fa-flag" aria-hidden="true"></i></span>
                <div class="bm-kpi-body"><span class="bm-kpi-label">Opening balance</span><span class="bm-kpi-value">{{ \App\Support\Format::signed($s['openingBalance']) }}</span><span class="bm-kpi-hint">{{ $range['from'] ? 'Before '.\Carbon\Carbon::parse($range['from'])->format('d M Y') : 'When the account was added' }}</span></div></div>
            <div class="bm-kpi bm-c-finance"><span class="bm-kpi-icon"><i class="fa-solid fa-arrow-down" aria-hidden="true"></i></span>
                <div class="bm-kpi-body"><span class="bm-kpi-label">Deposits</span><span class="bm-kpi-value">{{ \App\Support\Format::signed($s['totalCredit']) }}</span><span class="bm-kpi-hint">{{ collect($s['rows'])->where('credit', '>', 0)->count() }} entries</span></div></div>
            <div class="bm-kpi bm-c-danger"><span class="bm-kpi-icon"><i class="fa-solid fa-arrow-up" aria-hidden="true"></i></span>
                <div class="bm-kpi-body"><span class="bm-kpi-label">Withdrawals</span><span class="bm-kpi-value">{{ \App\Support\Format::signed($s['totalDebit']) }}</span><span class="bm-kpi-hint">{{ collect($s['rows'])->where('debit', '>', 0)->count() }} entries</span></div></div>
            <div class="bm-kpi bm-c-academic bm-kpi-strong"><span class="bm-kpi-icon"><i class="fa-solid fa-wallet" aria-hidden="true"></i></span>
                <div class="bm-kpi-body"><span class="bm-kpi-label">Closing balance</span><span class="bm-kpi-value">{{ \App\Support\Format::signed($s['closingBalance']) }}</span><span class="bm-kpi-hint">{{ $range['to'] ? 'On '.\Carbon\Carbon::parse($range['to'])->format('d M Y') : 'Now' }}</span></div></div>
        </div>

        <section class="bm-panel">
            <div class="bm-panel-head bm-c-academic"><span class="bm-card-icon"><i class="fa-solid fa-list" aria-hidden="true"></i></span><h2>Transactions · {{ $range['label'] }}</h2></div>
            <div class="bm-panel-body">
                <div class="bm-table-wrap">
                    <table class="bm-table" data-no-datatable>
                        <thead><tr><th>Date</th><th>Description</th><th class="bm-num">Withdrawal</th><th class="bm-num">Deposit</th><th class="bm-num">Balance</th>@if($canEdit)<th class="bm-actions no-print"><span class="visually-hidden">Actions</span></th>@endif</tr></thead>
                        <tbody>
                            <tr class="cm-row-muted"><td colspan="4"><strong>Opening balance</strong></td><td class="bm-num"><strong>{{ \App\Support\Format::signed($s['openingBalance']) }}</strong></td>@if($canEdit)<td class="no-print"></td>@endif</tr>
                            @forelse($s['rows'] as $r)
                                <tr>
                                    <td class="text-nowrap">{{ $r['date'] ? \Carbon\Carbon::parse($r['date'])->format('d M Y') : '—' }}</td>
                                    <td>{{ $r['description'] ?: '—' }}</td>
                                    <td class="bm-num">@if($r['debit'])<span class="bm-text-debit">{{ \App\Support\Format::signed($r['debit']) }}</span>@endif</td>
                                    <td class="bm-num">@if($r['credit'])<span class="bm-text-credit">{{ \App\Support\Format::signed($r['credit']) }}</span>@endif</td>
                                    <td class="bm-num"><strong class="{{ $r['balance'] < 0 ? 'bm-text-debit' : '' }}">{{ \App\Support\Format::signed($r['balance']) }}</strong></td>
                                    @if($canEdit)<td class="no-print"><div class="bm-actions"><a class="bm-icon-btn" href="{{ route('bankTransactionCreation', ['id' => $r['id']]) }}" title="Edit" aria-label="Edit transaction"><i class="fa-solid fa-pen" aria-hidden="true"></i></a></div></td>@endif
                                </tr>
                            @empty
                                <tr><td colspan="{{ $canEdit ? 6 : 5 }}"><p class="bm-empty mb-0">No transactions in this period.</p></td></tr>
                            @endforelse
                        </tbody>
                        <tfoot>
                            <tr><th colspan="2">Totals</th><th class="bm-num bm-text-debit">{{ \App\Support\Format::signed($s['totalDebit']) }}</th><th class="bm-num bm-text-credit">{{ \App\Support\Format::signed($s['totalCredit']) }}</th><th></th>@if($canEdit)<th class="no-print"></th>@endif</tr>
                            <tr><th colspan="4">Closing balance</th><th class="bm-num">{{ \App\Support\Format::signed($s['closingBalance']) }}</th>@if($canEdit)<th class="no-print"></th>@endif</tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </section>
    @else
        @php
            $sumCredit = $summary->sum('credit');
            $sumDebit = $summary->sum('debit');
            $sumClosing = $summary->sum('closing');
        @endphp
        <div class="bm-kpis">
            <div class="bm-kpi bm-c-finance"><span class="bm-kpi-icon"><i class="fa-solid fa-arrow-down" aria-hidden="true"></i></span>
                <div class="bm-kpi-body"><span class="bm-kpi-label">Total deposits</span><span class="bm-kpi-value">{{ \App\Support\Format::signed($sumCredit) }}</span><span class="bm-kpi-hint">{{ $range['label'] }}</span></div></div>
            <div class="bm-kpi bm-c-danger"><span class="bm-kpi-icon"><i class="fa-solid fa-arrow-up" aria-hidden="true"></i></span>
                <div class="bm-kpi-body"><span class="bm-kpi-label">Total withdrawals</span><span class="bm-kpi-value">{{ \App\Support\Format::signed($sumDebit) }}</span><span class="bm-kpi-hint">{{ $summary->sum('n') }} transactions</span></div></div>
            <div class="bm-kpi bm-c-academic bm-kpi-strong"><span class="bm-kpi-icon"><i class="fa-solid fa-building-columns" aria-hidden="true"></i></span>
                <div class="bm-kpi-body"><span class="bm-kpi-label">Closing balance, all accounts</span><span class="bm-kpi-value">{{ \App\Support\Format::signed($sumClosing) }}</span><span class="bm-kpi-hint">{{ $summary->count() }} {{ Str::plural('account', $summary->count()) }}</span></div></div>
        </div>

        <section class="bm-panel">
            <div class="bm-panel-head bm-c-academic"><span class="bm-card-icon"><i class="fa-solid fa-table-list" aria-hidden="true"></i></span><h2>All accounts · {{ $range['label'] }}</h2></div>
            <div class="bm-panel-body">
                @if($summary->isEmpty())
                    <div class="bm-empty-state"><i class="fa-solid fa-wallet" aria-hidden="true"></i> No bank accounts yet.</div>
                @else
                <div class="bm-table-wrap">
                    <table class="bm-table" data-no-datatable>
                        <thead><tr><th>Account</th><th class="bm-num">Opening</th><th class="bm-num">Deposits</th><th class="bm-num">Withdrawals</th><th class="bm-num">Closing</th><th class="bm-actions no-print"><span class="visually-hidden">Statement</span></th></tr></thead>
                        <tbody>
                        @foreach($summary as $a)
                            <tr>
                                <td><strong>{{ $a->account_name }}</strong><small class="d-block text-muted">{{ trim(($a->bank_name ?? '').' '.($a->account_number ? '· '.$a->account_number : '')) ?: '—' }}</small></td>
                                <td class="bm-num">{{ \App\Support\Format::signed($a->opening) }}</td>
                                <td class="bm-num">@if($a->credit)<span class="bm-text-credit">{{ \App\Support\Format::signed($a->credit) }}</span>@else<span class="text-muted">—</span>@endif</td>
                                <td class="bm-num">@if($a->debit)<span class="bm-text-debit">{{ \App\Support\Format::signed($a->debit) }}</span>@else<span class="text-muted">—</span>@endif</td>
                                <td class="bm-num"><strong>{{ \App\Support\Format::signed($a->closing) }}</strong></td>
                                <td class="no-print"><div class="bm-actions"><a class="bm-icon-btn" href="{{ route('reports.bankTransaction', array_merge(['account_id' => $a->id], $rangeQuery)) }}" title="Statement" aria-label="Statement for {{ $a->account_name }}"><i class="fa-solid fa-file-invoice" aria-hidden="true"></i></a></div></td>
                            </tr>
                        @endforeach
                        </tbody>
                        <tfoot><tr><th>Total</th><th class="bm-num">{{ \App\Support\Format::signed($summary->sum('opening')) }}</th><th class="bm-num">{{ \App\Support\Format::signed($sumCredit) }}</th><th class="bm-num">{{ \App\Support\Format::signed($sumDebit) }}</th><th class="bm-num">{{ \App\Support\Format::signed($sumClosing) }}</th><th class="no-print"></th></tr></tfoot>
                    </table>
                </div>
                @endif
            </div>
        </section>
    @endif
</div>
@endsection
