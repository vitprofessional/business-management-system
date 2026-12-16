@extends('include')
@section('backTitle') Bank Transactions @endsection
@section('bodyTitleFrist') Bank Transactions @endsection
@section('cmBare') 1 @endsection
@section('bodyContent')
@php
    $money = fn ($v) => \App\Support\Format::money($v);
    $f = $filters;
    $q = request()->except('page');
    $link = fn (array $o) => route('bankTransactionList', array_filter(array_merge($q, $o), fn ($x) => $x !== null && $x !== ''));
    $canCreate = \App\Support\ModuleRegistry::canOpen(auth()->user(), 'bank.transactions.create');
    $rangeLabel = ['today' => 'Today', 'week' => 'Last 7 days', 'month' => 'This month', 'all' => 'All time'][$f['range']]
        ?? (($f['from'] ? \Carbon\Carbon::parse($f['from'])->format('d M Y') : 'Start').' – '.($f['to'] ? \Carbon\Carbon::parse($f['to'])->format('d M Y') : 'today'));
@endphp
<div class="bm-page bm-c-academic">
    @include('partials.page-head', [
        'icon' => 'fa-list-check', 'title' => 'Bank transactions',
        'subtitle' => 'Deposits and withdrawals on your bank accounts.',
        'actions' => ($canCreate ? '<a class="bm-btn bm-btn-primary bm-btn-sm" href="'.route('bankTransactionCreation').'"><i class="fa-solid fa-plus" aria-hidden="true"></i> Add bank transaction</a>' : '')
            .'<button type="button" class="bm-btn bm-btn-ghost bm-btn-sm" onclick="window.print()"><i class="fa-solid fa-print" aria-hidden="true"></i> Print</button>',
    ])
    @include('partials.flash')
    @section('printTitle', 'Bank Transactions')
    @section('printSubtitle', 'Period: '.$rangeLabel.($f['accountId'] ? ' · '.optional($accounts->firstWhere('id', $f['accountId']))->account_name : '').($f['type'] === 'Credit' ? ' · Deposits only' : ($f['type'] === 'Debit' ? ' · Withdrawals only' : '')).(method_exists($txns, 'hasPages') && $txns->hasPages() ? ' · Page '.$txns->currentPage().' of '.$txns->lastPage() : ''))

    <div class="bm-kpis">
        <div class="bm-kpi bm-c-student"><span class="bm-kpi-icon"><i class="fa-solid fa-arrow-down" aria-hidden="true"></i></span>
            <div class="bm-kpi-body"><span class="bm-kpi-label">Deposits</span><span class="bm-kpi-value bm-text-credit">{{ \App\Support\Format::signed($credit) }}</span><span class="bm-kpi-hint">{{ $rangeLabel }}</span></div></div>
        <div class="bm-kpi bm-c-result"><span class="bm-kpi-icon"><i class="fa-solid fa-arrow-up" aria-hidden="true"></i></span>
            <div class="bm-kpi-body"><span class="bm-kpi-label">Withdrawals</span><span class="bm-kpi-value bm-text-debit">{{ \App\Support\Format::signed($debit) }}</span><span class="bm-kpi-hint">{{ $rangeLabel }}</span></div></div>
        <div class="bm-kpi bm-c-finance bm-kpi-strong"><span class="bm-kpi-icon"><i class="fa-solid fa-equals" aria-hidden="true"></i></span>
            <div class="bm-kpi-body"><span class="bm-kpi-label">Net change</span><span class="bm-kpi-value">{{ \App\Support\Format::signed($credit - $debit) }}</span><span class="bm-kpi-hint">{{ number_format($count) }} {{ Str::plural('transaction', $count) }}</span></div></div>
    </div>

    <section class="bm-panel bm-no-print">
        <div class="bm-panel-head bm-c-academic"><span class="bm-card-icon"><i class="fa-solid fa-filter" aria-hidden="true"></i></span><h2>Filter</h2></div>
        <form class="bm-panel-body" method="GET" action="{{ route('bankTransactionList') }}">
            <input type="hidden" name="range" value="custom">
            <div class="bm-audit-filter">
                <div><label class="bm-label" for="f-from">From</label><input type="date" id="f-from" name="from" value="{{ $f['from'] }}" class="form-control"></div>
                <div><label class="bm-label" for="f-to">To</label><input type="date" id="f-to" name="to" value="{{ $f['to'] }}" class="form-control"></div>
                <div><label class="bm-label" for="f-acc">Account</label>
                    <select id="f-acc" name="account" class="form-select"><option value="">All accounts</option>
                        @foreach($accounts as $a)<option value="{{ $a->id }}" @selected($f['accountId'] === (int) $a->id)>{{ $a->account_name }}</option>@endforeach</select></div>
                <div><label class="bm-label" for="f-type">Type</label>
                    <select id="f-type" name="type" class="form-select"><option value="">Deposits &amp; withdrawals</option>
                        <option value="Credit" @selected($f['type'] === 'Credit')>Deposits</option><option value="Debit" @selected($f['type'] === 'Debit')>Withdrawals</option></select></div>
                <div class="d-flex gap-2 align-items-end"><button type="submit" class="bm-btn bm-btn-primary"><i class="fa-solid fa-filter" aria-hidden="true"></i> Show</button>
                    <a href="{{ route('bankTransactionList') }}" class="bm-btn bm-btn-ghost" title="Clear filters" aria-label="Clear filters"><i class="fa-solid fa-rotate-left" aria-hidden="true"></i></a></div>
            </div>
            <div class="bm-chip-row"><span>Quick:</span>
                @foreach(['today' => 'Today', 'week' => 'Last 7 days', 'month' => 'This month', 'all' => 'All time'] as $k => $l)
                    <a class="bm-pill-link {{ $f['range'] === $k ? 'is-on' : '' }}" href="{{ $link(['range' => $k, 'from' => null, 'to' => null]) }}">{{ $l }}</a>
                @endforeach
            </div>
        </form>
    </section>

    <section class="bm-panel">
        <div class="bm-panel-head bm-c-academic"><span class="bm-card-icon"><i class="fa-solid fa-list" aria-hidden="true"></i></span><h2>{{ $rangeLabel }}</h2></div>
        <div class="bm-panel-body">
            @if($txns->isEmpty())
                <div class="bm-empty-state"><i class="fa-solid fa-building-columns" aria-hidden="true"></i> No bank transactions for this filter.</div>
            @else
            <form id="btx-bulk-form" method="POST" action="{{ route('bankTransactions.bulkDelete') }}" data-confirm-delete data-confirm-message="Delete the selected bank transactions? Account balances will be recalculated.">@csrf</form>
            <div class="bm-table-wrap">
                <table class="bm-table" data-no-datatable>
                    <thead><tr>
                        @if($canCreate)<th class="bm-no-print" style="width:36px"><input type="checkbox" class="form-check-input" data-cm-all aria-label="Select all"></th>@endif
                        <th>Date</th><th>Account</th><th>Description</th><th class="bm-num">Deposit</th><th class="bm-num">Withdrawal</th>
                        @if($canCreate)<th class="bm-actions bm-no-print"><span class="visually-hidden">Actions</span></th>@endif
                    </tr></thead>
                    <tbody>
                    @foreach($txns as $t)
                        @php($isCredit = strtolower((string) $t->t) === 'credit')
                        <tr>
                            @if($canCreate)<td class="bm-no-print">@unless($t->client_transaction_id || $t->expense_id)<input type="checkbox" name="ids[]" value="{{ $t->id }}" class="form-check-input" form="btx-bulk-form" data-cm-check aria-label="Select transaction {{ $t->id }}">@endunless</td>@endif
                            <td class="text-nowrap">{{ $t->d ? \Carbon\Carbon::parse($t->d)->format('d M Y') : '—' }}</td>
                            <td><a href="{{ $link(['account' => $t->bank_account_id, 'page' => null]) }}" class="text-reset fw-semibold">{{ $t->account_name ?? '—' }}</a>
                                @if($t->bank_name || $t->account_number)<small class="d-block text-muted">{{ trim(($t->bank_name ?? '').' '.($t->account_number ?? '')) }}</small>@endif</td>
                            <td>{{ Str::limit($t->description, 60) ?: '—' }}@if($t->client_transaction_id) <span class="bm-tag bm-c-student" title="Entered from a client transaction">client</span>@elseif($t->expense_id) <span class="bm-tag bm-c-result" title="Entered from Income & Expense">income/expense</span>@endif</td>
                            <td class="bm-num bm-text-credit">{{ $isCredit ? $money($t->a) : '' }}</td>
                            <td class="bm-num bm-text-debit">{{ $isCredit ? '' : $money($t->a) }}</td>
                            @if($canCreate)
                            <td class="bm-no-print"><div class="bm-actions">
                                @if($t->client_transaction_id)
                                <a href="{{ route('transactionEdit', ['id' => $t->client_transaction_id]) }}" class="bm-icon-btn" title="Open the client transaction" aria-label="Open the client transaction"><i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i></a>
                                @elseif($t->expense_id)
                                <a href="{{ route('expenses.index', ['edit' => $t->expense_id]) }}" class="bm-icon-btn" title="Open in Income & Expense" aria-label="Open in Income & Expense"><i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i></a>
                                @else
                                <a href="{{ route('bankTransactionCreation', ['id' => $t->id]) }}" class="bm-icon-btn" title="Edit" aria-label="Edit transaction {{ $t->id }}"><i class="fa-solid fa-pen" aria-hidden="true"></i></a>
                                <form method="POST" action="{{ route('deleteBankTransaction', ['id' => $t->id]) }}" data-confirm-delete data-confirm-message="Delete this bank transaction? The account balance will be recalculated.">@csrf @method('DELETE')
                                    <button type="submit" class="bm-icon-btn bm-icon-btn-danger" title="Delete" aria-label="Delete transaction {{ $t->id }}"><i class="fa-solid fa-trash" aria-hidden="true"></i></button></form>
                                @endif
                            </div></td>
                            @endif
                        </tr>
                    @endforeach
                    </tbody>
                    <tfoot><tr><th colspan="{{ $canCreate ? 4 : 3 }}">Total for this filter ({{ number_format($count) }})</th>
                        <th class="bm-num bm-text-credit">{{ $money($credit) }}</th><th class="bm-num bm-text-debit">{{ $money($debit) }}</th>@if($canCreate)<th></th>@endif</tr></tfoot>
                </table>
            </div>
            @if($txns->hasPages())<div class="bm-pager mt-3 bm-no-print">{{ $txns->links('pagination::bootstrap-5') }}</div>@endif
            @endif
        </div>
        @if($canCreate && $txns->isNotEmpty())
        <div class="bm-panel-foot bm-no-print"><button type="submit" form="btx-bulk-form" class="bm-btn bm-btn-ghost bm-btn-sm cm-btn-danger" data-cm-bulk disabled><i class="fa-solid fa-trash" aria-hidden="true"></i> Delete selected</button></div>
        @endif
    </section>
</div>
@endsection
