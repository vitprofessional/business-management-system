@extends('include')
@section('backTitle') Income & Expense @endsection
@section('bodyTitleFrist') Income & Expense @endsection
@section('cmBare') 1 @endsection
@section('bodyContent')
@php
    $money = fn ($v) => \App\Support\Format::money($v);
    $signed = fn ($v) => ((float) $v < 0 ? '−' : '').'৳ '.\App\Support\Format::money(abs((float) $v));
    $editing = (bool) $editRow;
    $fType = old('type', $editRow->type ?? request('type', 'expense'));
    $fCat = (string) old('category_id', $editRow->category_id ?? '');
    $fChannel = old('channel', $editing ? \App\Services\ChannelService::value($editRow) : 'cash');
    $prev = $from->copy()->subMonth()->format('Y-m');
    $next = $from->copy()->addMonth()->format('Y-m');
    $isCurrent = $month === now()->format('Y-m');
    $link = fn (array $q) => route('expenses.index', array_filter(array_merge(['month' => $month, 'type' => $type, 'category' => $categoryId ?: null], $q), fn ($v) => $v !== null && $v !== ''));
    $chLabel = function ($r) {
        return match ($r->channel) {
            'cash' => 'Cash',
            'bank' => trim(($r->bank_name ? $r->bank_name.' · ' : '').($r->account_name ?? 'Bank')),
            'mobile' => trim(($r->provider ?: 'Mobile').' '.($r->number ?? '')),
            default => '—',
        };
    };
@endphp

<div class="bm-page bm-c-result">
    @include('partials.page-head', [
        'icon' => 'fa-receipt', 'title' => 'Income & expense',
        'subtitle' => 'Day-to-day costs of running the business (rent, salary, bills…) and any other income.',
        'actions' => '<button type="button" class="bm-btn bm-btn-ghost bm-btn-sm" onclick="window.print()"><i class="fa-solid fa-print" aria-hidden="true"></i> Print</button>',
    ])

    @include('partials.flash')
    @section('printTitle', 'Income & Expense Statement')
    @section('printSubtitle', 'Month: '.$from->format('F Y'))

    <div class="bm-kpis">
        <div class="bm-kpi bm-c-result"><span class="bm-kpi-icon"><i class="fa-solid fa-arrow-up" aria-hidden="true"></i></span>
            <div class="bm-kpi-body"><span class="bm-kpi-label">Expense · {{ $from->format('M Y') }}</span><span class="bm-kpi-value bm-text-debit">{{ \App\Support\Format::signed($stats['expense']) }}</span><span class="bm-kpi-hint">today {{ \App\Support\Format::signed($stats['todayExpense']) }}</span></div></div>
        <div class="bm-kpi bm-c-finance"><span class="bm-kpi-icon"><i class="fa-solid fa-arrow-down" aria-hidden="true"></i></span>
            <div class="bm-kpi-body"><span class="bm-kpi-label">Other income · {{ $from->format('M Y') }}</span><span class="bm-kpi-value bm-text-credit">{{ \App\Support\Format::signed($stats['income']) }}</span><span class="bm-kpi-hint">today {{ \App\Support\Format::signed($stats['todayIncome']) }}</span></div></div>
        <div class="bm-kpi bm-c-academic bm-kpi-strong"><span class="bm-kpi-icon"><i class="fa-solid fa-equals" aria-hidden="true"></i></span>
            <div class="bm-kpi-body"><span class="bm-kpi-label">Net (income − expense)</span><span class="bm-kpi-value">{{ $signed($stats['income'] - $stats['expense']) }}</span><span class="bm-kpi-hint">{{ $from->format('F Y') }}</span></div></div>
    </div>

    <div class="bm-layout bm-layout-exp">
        <section class="bm-panel">
            <div class="bm-panel-head bm-c-result"><span class="bm-card-icon"><i class="fa-solid fa-list" aria-hidden="true"></i></span><h2>{{ $from->format('F Y') }}</h2>
                <div class="ms-auto d-flex gap-1 no-print">
                    <a class="bm-btn bm-btn-ghost bm-btn-sm" href="{{ $link(['month' => $prev]) }}" aria-label="Previous month"><i class="fa-solid fa-chevron-left" aria-hidden="true"></i></a>
                    @unless($isCurrent)<a class="bm-btn bm-btn-ghost bm-btn-sm" href="{{ $link(['month' => $next]) }}" aria-label="Next month"><i class="fa-solid fa-chevron-right" aria-hidden="true"></i></a>@endunless
                </div>
            </div>
            <div class="bm-panel-body">
                <div class="bm-chip-row mt-0 mb-2 no-print">
                    <a class="bm-pill-link {{ !$type ? 'is-on' : '' }}" href="{{ $link(['type' => null, 'category' => null]) }}">All</a>
                    <a class="bm-pill-link {{ $type === 'expense' ? 'is-on' : '' }}" href="{{ $link(['type' => 'expense', 'category' => null]) }}">Expenses</a>
                    <a class="bm-pill-link {{ $type === 'income' ? 'is-on' : '' }}" href="{{ $link(['type' => 'income', 'category' => null]) }}">Income</a>
                </div>
                @if($rows->isEmpty())
                    <p class="bm-empty mb-0">No entries for this month.</p>
                @else
                <div class="bm-table-wrap">
                    <table class="bm-table" data-no-datatable>
                        <thead><tr><th>Date</th><th>Category</th><th>Note</th><th>Paid from / into</th><th class="bm-num">Amount</th><th class="bm-actions no-print"><span class="visually-hidden">Actions</span></th></tr></thead>
                        <tbody>
                        @foreach($rows as $r)
                            @php($isIncome = $r->type === 'income')
                            <tr @if($editing && $editRow->id === $r->id) class="cm-row-active" @endif>
                                <td class="text-nowrap">{{ \Carbon\Carbon::parse($r->date)->format('d M Y') }}</td>
                                <td><span class="bm-tag {{ $isIncome ? 'bm-c-finance' : 'bm-c-result' }}">{{ $r->category_name ?? ($isIncome ? 'Income' : 'Expense') }}</span></td>
                                <td>{{ $r->description ?: '—' }}</td>
                                <td>{{ $chLabel($r) }}</td>
                                <td class="bm-num"><strong class="{{ $isIncome ? 'bm-text-credit' : 'bm-text-debit' }}">{{ $isIncome ? '+' : '−' }}{{ \App\Support\Format::signed($r->amount) }}</strong></td>
                                <td class="no-print"><div class="bm-actions">
                                    <a href="{{ $link(['edit' => $r->id]) }}" class="bm-icon-btn" title="Edit" aria-label="Edit"><i class="fa-solid fa-pen" aria-hidden="true"></i></a>
                                    <form method="POST" action="{{ route('expenses.delete', $r->id) }}" data-confirm-delete data-confirm-message="Delete this entry of {{ \App\Support\Format::signed($r->amount) }}?">@csrf @method('DELETE')
                                        <button type="submit" class="bm-icon-btn bm-icon-btn-danger" title="Delete" aria-label="Delete"><i class="fa-solid fa-trash" aria-hidden="true"></i></button></form>
                                </div></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                @endif
            </div>
        </section>

        <div class="d-flex flex-column gap-3">
        <section class="bm-panel no-print">
            <div class="bm-panel-head {{ $editing ? 'bm-c-result' : 'bm-c-finance' }}"><span class="bm-card-icon"><i class="fa-solid {{ $editing ? 'fa-pen' : 'fa-plus' }}" aria-hidden="true"></i></span><h2>{{ $editing ? 'Change entry' : 'New entry' }}</h2></div>
            <form class="bm-panel-body bm-form" method="POST" action="{{ route('expenses.save') }}">
                @csrf
                @if($editing)<input type="hidden" name="id" value="{{ $editRow->id }}">@endif
                <fieldset class="bm-type-toggle">
                    <legend>Type</legend>
                    <div>
                        <input class="bm-type-debit" type="radio" name="type" id="typeExpense" value="expense" @checked($fType === 'expense') required data-cm-etype>
                        <label for="typeExpense"><i class="fa-solid fa-arrow-up" aria-hidden="true"></i><span>Expense<small>money out</small></span></label>
                    </div>
                    <div>
                        <input class="bm-type-credit" type="radio" name="type" id="typeIncome" value="income" @checked($fType === 'income') data-cm-etype>
                        <label for="typeIncome"><i class="fa-solid fa-arrow-down" aria-hidden="true"></i><span>Income<small>money in</small></span></label>
                    </div>
                </fieldset>
                <div>
                    <label class="bm-label" for="category_id">Category</label>
                    <select class="form-select" id="category_id" name="category_id" data-cm-ecat>
                        <option value="">No category</option>
                        @foreach($categories as $c)
                            <option value="{{ $c->id }}" data-type="{{ $c->type }}" @selected($fCat === (string) $c->id)>{{ $c->name }}</option>
                        @endforeach
                    </select>
                    <input type="text" class="form-control mt-2" name="new_category" value="{{ old('new_category') }}" maxlength="100" placeholder="…or type a new category, e.g. Office rent" aria-label="New category">
                </div>
                <div class="bm-form-row">
                    <div>
                        <label class="bm-label" for="amount">Amount</label>
                        <div class="bm-money"><span>৳</span><input type="number" step="0.01" min="0.01" inputmode="decimal" id="amount" name="amount" value="{{ old('amount', $editing ? (float) $editRow->amount : '') }}" required></div>
                    </div>
                    <div>
                        <label class="bm-label" for="date">Date</label>
                        <input type="date" class="form-control" id="date" name="date" value="{{ old('date', $editing ? \Carbon\Carbon::parse($editRow->date)->toDateString() : now()->toDateString()) }}" required>
                    </div>
                </div>
                <div>
                    <label class="bm-label" for="channel">Paid from / received into</label>
                    <select class="form-select" id="channel" name="channel">
                        <option value="" @selected($fChannel === '')>Don't change any account</option>
                        <option value="cash" @selected($fChannel === 'cash')>Cash in hand</option>
                        @if($channels['banks']->isNotEmpty())
                        <optgroup label="Bank accounts">
                            @foreach($channels['banks'] as $b)
                                <option value="bank:{{ $b->id }}" @selected($fChannel === 'bank:'.$b->id)>{{ trim(($b->bank_name ? $b->bank_name.' · ' : '').$b->account_name.($b->account_number ? ' ('.$b->account_number.')' : '')) }}</option>
                            @endforeach
                        </optgroup>
                        @endif
                        @if($channels['mobiles']->isNotEmpty())
                        <optgroup label="Mobile banking">
                            @foreach($channels['mobiles'] as $m)
                                <option value="mobile:{{ $m->id }}" @selected($fChannel === 'mobile:'.$m->id)>{{ ($m->provider ?: 'Mobile').' · '.$m->number }}</option>
                            @endforeach
                        </optgroup>
                        @endif
                    </select>
                    <small class="bm-help">Cash and bank: the account changes by itself. Mobile: noted only (mobile balances are entered daily).</small>
                </div>
                <div>
                    <label class="bm-label" for="description">Note <small>optional</small></label>
                    <input type="text" class="form-control" id="description" name="description" value="{{ old('description', $editRow->description ?? '') }}" maxlength="255">
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <button type="submit" class="bm-btn bm-btn-primary"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> {{ $editing ? 'Save changes' : 'Save' }}</button>
                    @if($editing)<a href="{{ $link(['edit' => null]) }}" class="bm-btn bm-btn-ghost">Cancel</a>@endif
                </div>
            </form>
        </section>

        <section class="bm-panel">
            <div class="bm-panel-head bm-c-academic"><span class="bm-card-icon"><i class="fa-solid fa-chart-pie" aria-hidden="true"></i></span><h2>By category · {{ $from->format('M Y') }}</h2></div>
            <div class="bm-panel-body">
                @forelse($byCategory as $c)
                    <div class="cm-kv-row">
                        <span><span class="bm-tag {{ $c->type === 'income' ? 'bm-c-finance' : 'bm-c-result' }}">{{ $c->type === 'income' ? 'Income' : 'Expense' }}</span> {{ $c->category_name ?? 'No category' }} <small class="text-muted">({{ $c->n }})</small></span>
                        <strong class="{{ $c->type === 'income' ? 'bm-text-credit' : 'bm-text-debit' }}">{{ \App\Support\Format::signed($c->total) }}</strong>
                    </div>
                @empty
                    <p class="bm-empty mb-0">Nothing yet.</p>
                @endforelse
                @if($categories->isNotEmpty())
                <details class="mt-3 no-print"><summary class="small">Rename or delete categories</summary>
                    @foreach($categories as $c)
                        <div class="d-flex gap-2 align-items-center mt-2">
                            <form method="POST" action="{{ route('expenses.categories.save') }}" class="d-flex gap-2 flex-grow-1">@csrf
                                <input type="hidden" name="id" value="{{ $c->id }}">
                                <input type="text" name="name" value="{{ $c->name }}" class="form-control form-control-sm" maxlength="100" aria-label="Category name">
                                <button type="submit" class="bm-icon-btn" title="Rename" aria-label="Rename"><i class="fa-solid fa-check" aria-hidden="true"></i></button>
                            </form>
                            <form method="POST" action="{{ route('expenses.categories.delete', $c->id) }}" data-confirm-delete data-confirm-message="Delete category {{ $c->name }}?">@csrf @method('DELETE')
                                <button type="submit" class="bm-icon-btn bm-icon-btn-danger" title="Delete" aria-label="Delete"><i class="fa-solid fa-trash" aria-hidden="true"></i></button></form>
                        </div>
                    @endforeach
                </details>
                @endif
            </div>
        </section>
        </div>
    </div>
</div>

@push('scripts')
<script>
// Only show the categories of the chosen type
(function () {
    var sel = document.querySelector('[data-cm-ecat]');
    if (!sel) { return; }
    function filter() {
        var t = (document.querySelector('[data-cm-etype]:checked') || {}).value;
        Array.prototype.forEach.call(sel.options, function (o) {
            if (!o.dataset.type) { return; }
            o.hidden = o.dataset.type !== t;
            if (o.hidden && o.selected) { sel.value = ''; }
        });
    }
    document.querySelectorAll('[data-cm-etype]').forEach(function (r) { r.addEventListener('change', filter); });
    filter();
})();
</script>
@endpush
@endsection
