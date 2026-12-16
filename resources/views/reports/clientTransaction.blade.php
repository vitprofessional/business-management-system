@extends('include')
@section('backTitle') Client Statement @endsection
@section('bodyTitleFrist') Client Statement @endsection
@section('cmBare') 1 @endsection
@section('bodyContent')
@php
    $money = fn ($v) => \App\Support\Format::money($v);
    $owe = fn ($v) => $v > 0 ? 'you owe the client' : ($v < 0 ? 'the client owes you' : 'settled');
    $s = $statement;
    $canEdit = \App\Support\ModuleRegistry::canOpen(auth()->user(), 'transactions.create');
    $q = array_merge(['client_id' => $clientId], $rangeQuery);
    $actions = '';
    if ($s) {
        $actions = '<button type="button" class="bm-btn bm-btn-ghost bm-btn-sm" onclick="window.print()"><i class="fa-solid fa-print" aria-hidden="true"></i> Print</button>'
                 .'<a class="bm-btn bm-btn-ghost bm-btn-sm" href="'.route('reports.clientTransaction.export', $q).'"><i class="fa-solid fa-file-csv" aria-hidden="true"></i> CSV</a>'
                 .'<a class="bm-btn bm-btn-ghost bm-btn-sm" href="'.route('reports.clientTransaction.pdf', $q).'"><i class="fa-solid fa-file-pdf" aria-hidden="true"></i> PDF</a>';
    }
@endphp

<div class="bm-page bm-c-result">
    @include('partials.page-head', [
        'icon' => 'fa-file-invoice', 'title' => $s ? ($s['client']->client_name ?? 'Client statement') : 'Client statement',
        'subtitle' => $s ? 'Statement · '.$range['label'].($s['client']->client_phone ? ' · '.$s['client']->client_phone : '') : 'Pick a client for a full statement, or see every client\'s totals for a period.',
        'actions' => $actions,
    ])
    @include('partials.flash')

    @include('partials.report-range', [
        'route' => 'reports.clientTransaction', 'range' => $range,
        'pickName' => 'client_id', 'pickLabel' => 'Client', 'pickAll' => 'All clients (summary)', 'pickValue' => $clientId,
        'pickOptions' => $clients->mapWithKeys(fn ($c) => [$c->id => $c->client_name.($c->client_phone ? ' · '.$c->client_phone : '')])->all(),
    ])

    @section('printTitle', $s ? 'Client Statement' : 'Client Summary')
    @section('printSubtitle', ($s ? ($s['client']->client_name ?? '').($s['client']->client_phone ? ' ('.$s['client']->client_phone.')' : '').' · ' : 'All clients · ').'Period: '.$range['label'])

    @if($s)
        <div class="bm-kpis">
            <div class="bm-kpi bm-c-people"><span class="bm-kpi-icon"><i class="fa-solid fa-flag" aria-hidden="true"></i></span>
                <div class="bm-kpi-body"><span class="bm-kpi-label">Opening balance</span><span class="bm-kpi-value">{{ \App\Support\Format::signed($s['openingBalance']) }}</span><span class="bm-kpi-hint">{{ $range['from'] ? 'Before '.\Carbon\Carbon::parse($range['from'])->format('d M Y') : 'Set when the client was added' }}</span></div></div>
            <div class="bm-kpi bm-c-finance"><span class="bm-kpi-icon"><i class="fa-solid fa-arrow-down" aria-hidden="true"></i></span>
                <div class="bm-kpi-body"><span class="bm-kpi-label">Credit</span><span class="bm-kpi-value">{{ \App\Support\Format::signed($s['totalCredit']) }}</span><span class="bm-kpi-hint">{{ collect($s['rows'])->where('credit', '>', 0)->count() }} entries</span></div></div>
            <div class="bm-kpi bm-c-danger"><span class="bm-kpi-icon"><i class="fa-solid fa-arrow-up" aria-hidden="true"></i></span>
                <div class="bm-kpi-body"><span class="bm-kpi-label">Debit</span><span class="bm-kpi-value">{{ \App\Support\Format::signed($s['totalDebit']) }}</span><span class="bm-kpi-hint">{{ collect($s['rows'])->where('debit', '>', 0)->count() }} entries</span></div></div>
            <div class="bm-kpi bm-c-result bm-kpi-strong"><span class="bm-kpi-icon"><i class="fa-solid fa-scale-balanced" aria-hidden="true"></i></span>
                <div class="bm-kpi-body"><span class="bm-kpi-label">Closing balance</span><span class="bm-kpi-value">{{ \App\Support\Format::signed($s['closingBalance']) }}</span><span class="bm-kpi-hint">{{ ucfirst($owe($s['closingBalance'])) }}</span></div></div>
        </div>

        <section class="bm-panel">
            <div class="bm-panel-head bm-c-result"><span class="bm-card-icon"><i class="fa-solid fa-list" aria-hidden="true"></i></span><h2>Transactions · {{ $range['label'] }}</h2></div>
            <div class="bm-panel-body">
                <div class="bm-table-wrap">
                    <table class="bm-table" data-no-datatable>
                        <thead><tr><th>Date</th><th>Description</th><th>Channel</th><th class="bm-num">Debit</th><th class="bm-num">Credit</th><th class="bm-num">Balance</th>@if($canEdit)<th class="bm-actions no-print"><span class="visually-hidden">Actions</span></th>@endif</tr></thead>
                        <tbody>
                            <tr class="cm-row-muted"><td colspan="5"><strong>Opening balance</strong></td><td class="bm-num"><strong>{{ \App\Support\Format::signed($s['openingBalance']) }}</strong></td>@if($canEdit)<td class="no-print"></td>@endif</tr>
                            @forelse($s['rows'] as $r)
                                <tr>
                                    <td class="text-nowrap">{{ \Carbon\Carbon::parse($r['date'])->format('d M Y') }}</td>
                                    <td>{{ $r['description'] ?: '—' }}</td>
                                    <td>@if($r['source'])<span class="bm-tag bm-c-teacher">{{ $r['source'] }}</span>@else<span class="text-muted">—</span>@endif</td>
                                    <td class="bm-num">@if($r['debit'])<span class="bm-text-debit">{{ \App\Support\Format::signed($r['debit']) }}</span>@endif</td>
                                    <td class="bm-num">@if($r['credit'])<span class="bm-text-credit">{{ \App\Support\Format::signed($r['credit']) }}</span>@endif</td>
                                    <td class="bm-num"><strong>{{ \App\Support\Format::signed($r['balance']) }}</strong></td>
                                    @if($canEdit)<td class="no-print"><div class="bm-actions"><a class="bm-icon-btn" href="{{ route('transactionEdit', ['id' => $r['id']]) }}" title="Edit" aria-label="Edit transaction"><i class="fa-solid fa-pen" aria-hidden="true"></i></a></div></td>@endif
                                </tr>
                            @empty
                                <tr><td colspan="{{ $canEdit ? 7 : 6 }}"><p class="bm-empty mb-0">No transactions in this period.</p></td></tr>
                            @endforelse
                        </tbody>
                        <tfoot>
                            <tr><th colspan="3">Totals</th><th class="bm-num bm-text-debit">{{ \App\Support\Format::signed($s['totalDebit']) }}</th><th class="bm-num bm-text-credit">{{ \App\Support\Format::signed($s['totalCredit']) }}</th><th></th>@if($canEdit)<th class="no-print"></th>@endif</tr>
                            <tr><th colspan="5">Closing balance <small class="text-muted fw-normal">({{ $owe($s['closingBalance']) }})</small></th><th class="bm-num">{{ \App\Support\Format::signed($s['closingBalance']) }}</th>@if($canEdit)<th class="no-print"></th>@endif</tr>
                        </tfoot>
                    </table>
                </div>
                <p class="bm-help mt-2 mb-0">Credit adds to the balance, debit reduces it. A positive balance means you owe the client.</p>
            </div>
        </section>
    @else
        @php
            $active = $summary->filter(fn ($c) => $c->n > 0);
            $sumCredit = $summary->sum('credit');
            $sumDebit = $summary->sum('debit');
            $sumClosing = $summary->sum('closing');
        @endphp
        <div class="bm-kpis">
            <div class="bm-kpi bm-c-student"><span class="bm-kpi-icon"><i class="fa-solid fa-users" aria-hidden="true"></i></span>
                <div class="bm-kpi-body"><span class="bm-kpi-label">Clients with activity</span><span class="bm-kpi-value">{{ $active->count() }} / {{ $summary->count() }}</span><span class="bm-kpi-hint">{{ $range['label'] }}</span></div></div>
            <div class="bm-kpi bm-c-finance"><span class="bm-kpi-icon"><i class="fa-solid fa-arrow-down" aria-hidden="true"></i></span>
                <div class="bm-kpi-body"><span class="bm-kpi-label">Total credit</span><span class="bm-kpi-value">{{ \App\Support\Format::signed($sumCredit) }}</span><span class="bm-kpi-hint">{{ $active->sum('n') }} transactions</span></div></div>
            <div class="bm-kpi bm-c-danger"><span class="bm-kpi-icon"><i class="fa-solid fa-arrow-up" aria-hidden="true"></i></span>
                <div class="bm-kpi-body"><span class="bm-kpi-label">Total debit</span><span class="bm-kpi-value">{{ \App\Support\Format::signed($sumDebit) }}</span><span class="bm-kpi-hint">In this period</span></div></div>
            <div class="bm-kpi bm-c-result bm-kpi-strong"><span class="bm-kpi-icon"><i class="fa-solid fa-scale-balanced" aria-hidden="true"></i></span>
                <div class="bm-kpi-body"><span class="bm-kpi-label">Net closing balance</span><span class="bm-kpi-value">{{ \App\Support\Format::signed($sumClosing) }}</span><span class="bm-kpi-hint">{{ ucfirst(str_replace('the client', 'clients', $owe($sumClosing))) }}</span></div></div>
        </div>

        <section class="bm-panel">
            <div class="bm-panel-head bm-c-result"><span class="bm-card-icon"><i class="fa-solid fa-table-list" aria-hidden="true"></i></span><h2>All clients · {{ $range['label'] }}</h2></div>
            <div class="bm-panel-body">
                @if($summary->isEmpty())
                    <div class="bm-empty-state"><i class="fa-solid fa-users" aria-hidden="true"></i> No clients yet.</div>
                @else
                <div class="cm-list-tools no-print" data-cm-filter>
                    <div class="cm-search"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i><input type="search" class="form-control" placeholder="Search client" data-cm-search aria-label="Search clients"></div>
                    <div class="bm-chip-row m-0">
                        <button type="button" class="bm-pill-link is-on" data-cm-chip="all">All</button>
                        <button type="button" class="bm-pill-link" data-cm-chip="active">With activity</button>
                    </div>
                </div>
                <div class="bm-table-wrap">
                    <table class="bm-table" data-no-datatable>
                        <thead><tr><th>Client</th><th class="bm-num">Opening</th><th class="bm-num">Credit</th><th class="bm-num">Debit</th><th class="bm-num">Closing</th><th class="bm-actions no-print"><span class="visually-hidden">Statement</span></th></tr></thead>
                        <tbody>
                        @foreach($summary as $c)
                            <tr data-cm-row data-cm-kind="{{ $c->n ? 'active' : 'idle' }}" data-cm-text="{{ Str::lower($c->client_name.' '.$c->client_phone) }}">
                                <td><strong>{{ $c->client_name }}</strong>@if($c->client_phone)<small class="d-block text-muted">{{ $c->client_phone }}</small>@endif</td>
                                <td class="bm-num">{{ \App\Support\Format::signed($c->opening) }}</td>
                                <td class="bm-num">@if($c->credit)<span class="bm-text-credit">{{ \App\Support\Format::signed($c->credit) }}</span>@else<span class="text-muted">—</span>@endif</td>
                                <td class="bm-num">@if($c->debit)<span class="bm-text-debit">{{ \App\Support\Format::signed($c->debit) }}</span>@else<span class="text-muted">—</span>@endif</td>
                                <td class="bm-num"><strong>{{ \App\Support\Format::signed($c->closing) }}</strong><small class="d-block text-muted">{{ $owe($c->closing) }}</small></td>
                                <td class="no-print"><div class="bm-actions"><a class="bm-icon-btn" href="{{ route('reports.clientTransaction', array_merge(['client_id' => $c->id], $rangeQuery)) }}" title="Statement" aria-label="Statement for {{ $c->client_name }}"><i class="fa-solid fa-file-invoice" aria-hidden="true"></i></a></div></td>
                            </tr>
                        @endforeach
                        </tbody>
                        <tfoot><tr><th>Total</th><th class="bm-num">{{ \App\Support\Format::signed($summary->sum('opening')) }}</th><th class="bm-num">{{ \App\Support\Format::signed($sumCredit) }}</th><th class="bm-num">{{ \App\Support\Format::signed($sumDebit) }}</th><th class="bm-num">{{ \App\Support\Format::signed($sumClosing) }}</th><th class="no-print"></th></tr></tfoot>
                    </table>
                </div>
                <p class="bm-empty" data-cm-none hidden>No client matches.</p>
                @endif
            </div>
        </section>
    @endif
</div>
@endsection
