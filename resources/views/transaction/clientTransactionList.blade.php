@extends('include')
@section('backTitle') Transactions @endsection
@section('bodyTitleFrist') Transactions @endsection
@section('cmBare') 1 @endsection
@section('bodyContent')
@php
    $money = fn ($v) => \App\Support\Format::money($v);
    $f = $filters;
    $q = request()->except('page');
    $link = fn (array $o) => route('transactionList', array_filter(array_merge($q, $o), fn ($x) => $x !== null && $x !== ''));
    $canCreate = \App\Support\ModuleRegistry::canOpen(auth()->user(), 'transactions.create');
    $rangeLabel = ['today' => 'Today', 'week' => 'Last 7 days', 'month' => 'This month', 'all' => 'All time'][$f['range']]
        ?? (($f['from'] ? \Carbon\Carbon::parse($f['from'])->format('d M Y') : 'Start').' – '.($f['to'] ? \Carbon\Carbon::parse($f['to'])->format('d M Y') : 'today'));
@endphp

<div class="bm-page bm-c-student">
    @include('partials.page-head', [
        'icon' => 'fa-right-left', 'title' => 'Transactions',
        'subtitle' => 'Client credits and debits. Filter by date, client or type.',
        'actions' => ($canCreate ? '<a class="bm-btn bm-btn-primary bm-btn-sm" href="'.route('transactionCreation').'"><i class="fa-solid fa-plus" aria-hidden="true"></i> Add transaction</a>' : '')
            .'<button type="button" class="bm-btn bm-btn-ghost bm-btn-sm" onclick="window.print()"><i class="fa-solid fa-print" aria-hidden="true"></i> Print</button>',
    ])

    @include('partials.flash')
    @section('printTitle', 'Client Transactions')
    @section('printSubtitle', 'Period: '.$rangeLabel.($f['clientId'] ? ' · '.optional($clients->firstWhere('id', $f['clientId']))->client_name : '').($f['type'] === 'Credit' ? ' · Credit only' : ($f['type'] === 'Debit' ? ' · Debit only' : '')).(method_exists($transactions, 'hasPages') && $transactions->hasPages() ? ' · Page '.$transactions->currentPage().' of '.$transactions->lastPage() : ''))

    <div class="bm-kpis">
        <div class="bm-kpi bm-c-student"><span class="bm-kpi-icon"><i class="fa-solid fa-arrow-down" aria-hidden="true"></i></span>
            <div class="bm-kpi-body"><span class="bm-kpi-label">Credit</span><span class="bm-kpi-value bm-text-credit">{{ \App\Support\Format::signed($credit) }}</span><span class="bm-kpi-hint">{{ $rangeLabel }}</span></div></div>
        <div class="bm-kpi bm-c-result"><span class="bm-kpi-icon"><i class="fa-solid fa-arrow-up" aria-hidden="true"></i></span>
            <div class="bm-kpi-body"><span class="bm-kpi-label">Debit</span><span class="bm-kpi-value bm-text-debit">{{ \App\Support\Format::signed($debit) }}</span><span class="bm-kpi-hint">{{ $rangeLabel }}</span></div></div>
        <div class="bm-kpi bm-c-finance bm-kpi-strong"><span class="bm-kpi-icon"><i class="fa-solid fa-equals" aria-hidden="true"></i></span>
            <div class="bm-kpi-body"><span class="bm-kpi-label">Net (credit − debit)</span><span class="bm-kpi-value">{{ \App\Support\Format::signed($credit - $debit) }}</span><span class="bm-kpi-hint">{{ number_format($count) }} {{ Str::plural('transaction', $count) }}</span></div></div>
        @if($profit)
        <div class="bm-kpi bm-c-staff"><span class="bm-kpi-icon"><i class="fa-solid fa-coins" aria-hidden="true"></i></span>
            <div class="bm-kpi-body"><span class="bm-kpi-label">Mobile profit</span><span class="bm-kpi-value bm-text-credit">{{ \App\Support\Format::signed($profit) }}</span><span class="bm-kpi-hint">{{ $rangeLabel }} · not shown to clients</span></div></div>
        @endif
    </div>

    <section class="bm-panel bm-no-print">
        <div class="bm-panel-head bm-c-student"><span class="bm-card-icon"><i class="fa-solid fa-filter" aria-hidden="true"></i></span><h2>Filter</h2></div>
        <form class="bm-panel-body" method="GET" action="{{ route('transactionList') }}">
            <input type="hidden" name="range" value="custom">
            <div class="bm-audit-filter">
                <div><label class="bm-label" for="f-from">From</label><input type="date" id="f-from" name="from" value="{{ $f['from'] }}" class="form-control"></div>
                <div><label class="bm-label" for="f-to">To</label><input type="date" id="f-to" name="to" value="{{ $f['to'] }}" class="form-control"></div>
                <div><label class="bm-label" for="f-client">Client</label>
                    <select id="f-client" name="client" class="form-select"><option value="">All clients</option>
                        @foreach($clients as $c)<option value="{{ $c->id }}" @selected($f['clientId'] === (int) $c->id)>{{ $c->client_name }}</option>@endforeach
                    </select></div>
                <div><label class="bm-label" for="f-type">Type</label>
                    <select id="f-type" name="type" class="form-select"><option value="">Credit &amp; debit</option>
                        <option value="Credit" @selected($f['type'] === 'Credit')>Credit</option><option value="Debit" @selected($f['type'] === 'Debit')>Debit</option>
                    </select></div>
                <div class="d-flex gap-2 align-items-end"><button type="submit" class="bm-btn bm-btn-primary"><i class="fa-solid fa-filter" aria-hidden="true"></i> Show</button>
                    <a href="{{ route('transactionList') }}" class="bm-btn bm-btn-ghost" title="Clear filters" aria-label="Clear filters"><i class="fa-solid fa-rotate-left" aria-hidden="true"></i></a></div>
            </div>
            <div class="bm-chip-row">
                <span>Quick:</span>
                @foreach(['today' => 'Today', 'week' => 'Last 7 days', 'month' => 'This month', 'all' => 'All time'] as $k => $l)
                    <a class="bm-pill-link {{ $f['range'] === $k ? 'is-on' : '' }}" href="{{ $link(['range' => $k, 'from' => null, 'to' => null]) }}">{{ $l }}</a>
                @endforeach
            </div>
        </form>
    </section>

    <section class="bm-panel">
        <div class="bm-panel-head bm-c-student"><span class="bm-card-icon"><i class="fa-solid fa-list" aria-hidden="true"></i></span><h2>{{ $rangeLabel }}</h2></div>
        <div class="bm-panel-body">
            @if($transactions->isEmpty())
                <div class="bm-empty-state"><i class="fa-solid fa-right-left" aria-hidden="true"></i> No transactions for this filter.
                    @if($canCreate)<div class="mt-3"><a class="bm-btn bm-btn-primary bm-btn-sm" href="{{ route('transactionCreation') }}"><i class="fa-solid fa-plus" aria-hidden="true"></i> Add transaction</a></div>@endif
                </div>
            @else
            <form id="txn-bulk-form" method="POST" action="{{ route('transactions.bulkDelete') }}" data-confirm-delete data-confirm-message="Delete the selected transactions? Client balances will be recalculated.">@csrf</form>
            <div class="bm-table-wrap">
                <table class="bm-table" data-no-datatable>
                    <thead><tr>
                        @if($canCreate)<th class="bm-no-print" style="width:36px"><input type="checkbox" class="form-check-input" data-cm-all aria-label="Select all"></th>@endif
                        <th>Date</th><th>Client</th><th>Channel</th><th>Description</th><th class="bm-num">Credit</th><th class="bm-num">Debit</th><th class="bm-num">Balance after</th>
                        @if($canCreate)<th class="bm-actions bm-no-print"><span class="visually-hidden">Actions</span></th>@endif
                    </tr></thead>
                    <tbody>
                    @foreach($transactions as $t)
                        @php($isCredit = strtolower((string) $t->type) === 'credit')
                        <tr>
                            @if($canCreate)<td class="bm-no-print"><input type="checkbox" name="ids[]" value="{{ $t->id }}" class="form-check-input" form="txn-bulk-form" data-cm-check aria-label="Select transaction {{ $t->id }}"></td>@endif
                            <td class="text-nowrap">{{ $t->date ? \Carbon\Carbon::parse($t->date)->format('d M Y') : '—' }}</td>
                            <td><a href="{{ $link(['client' => $t->transaction_client_name, 'page' => null]) }}" class="text-reset fw-semibold">{{ $t->client_name ?? '—' }}</a></td>
                            <td>@if($t->channel_label){{ $t->channel_label }}@if($t->channel === 'mobile') <small class="text-muted">{{ $t->mobile_number }}</small><small class="d-block text-muted">{{ ucfirst($t->mobile_mode ?? 'agent') }}@if((float) $t->profit) · profit {{ \App\Support\Format::signed($t->profit) }}@endif</small>@endif
                                @else{{ $t->source_name ?: '—' }}@endif</td>
                            <td>{{ Str::limit($t->description, 50) ?: '—' }}</td>
                            <td class="bm-num bm-text-credit">{{ $isCredit ? $money($t->amount) : '' }}</td>
                            <td class="bm-num bm-text-debit">{{ $isCredit ? '' : $money($t->amount) }}</td>
                            <td class="bm-num">{{ $t->txnBalance !== null ? $money($t->txnBalance) : '—' }}</td>
                            @if($canCreate)
                            <td class="bm-no-print"><div class="bm-actions">
                                <a href="{{ route('transactionEdit', ['id' => $t->id]) }}" class="bm-icon-btn" title="Edit" aria-label="Edit transaction {{ $t->id }}"><i class="fa-solid fa-pen" aria-hidden="true"></i></a>
                                <form method="POST" action="{{ route('deleteTransaction', ['id' => $t->id]) }}" data-confirm-delete data-confirm-message="Delete this transaction? The client's balance will be recalculated.">@csrf @method('DELETE')
                                    <button type="submit" class="bm-icon-btn bm-icon-btn-danger" title="Delete" aria-label="Delete transaction {{ $t->id }}"><i class="fa-solid fa-trash" aria-hidden="true"></i></button></form>
                            </div></td>
                            @endif
                        </tr>
                    @endforeach
                    </tbody>
                    <tfoot><tr>
                        <th colspan="{{ $canCreate ? 5 : 4 }}">Total for this filter ({{ number_format($count) }})</th>
                        <th class="bm-num bm-text-credit">{{ $money($credit) }}</th><th class="bm-num bm-text-debit">{{ $money($debit) }}</th><th colspan="{{ $canCreate ? 2 : 1 }}"></th>
                    </tr></tfoot>
                </table>
            </div>
            @if($transactions->hasPages())<div class="bm-pager mt-3 bm-no-print">{{ $transactions->links('pagination::bootstrap-5') }}</div>@endif
            @endif
        </div>
        @if($canCreate && $transactions->isNotEmpty())
        <div class="bm-panel-foot bm-no-print">
            <button type="submit" form="txn-bulk-form" class="bm-btn bm-btn-ghost bm-btn-sm cm-btn-danger" data-cm-bulk disabled><i class="fa-solid fa-trash" aria-hidden="true"></i> Delete selected</button>
        </div>
        @endif
    </section>
</div>
@endsection
