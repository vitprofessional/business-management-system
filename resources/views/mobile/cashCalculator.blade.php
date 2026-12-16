@extends('include')
@section('backTitle') Cash in Hand @endsection
@section('bodyTitleFrist') Cash in Hand @endsection
@section('cmBare') 1 @endsection
@section('bodyContent')
@php
    $money = fn ($v) => \App\Support\Format::money($v);
    $editing = isset($editRecord) && $editRecord;
    $d = \Carbon\Carbon::parse($date);
    $isToday = $date === $today;
    $net = $totalCredit - $totalDebit;
    $type = old('type', $editing ? $editRecord->type : 'credit');
    $detailId = (string) old('transaction_detail_id', $editing ? ($editRecord->transaction_detail_id ?? '') : '');
    $actions = '<button type="button" class="bm-btn bm-btn-ghost bm-btn-sm" onclick="window.print()"><i class="fa-solid fa-print" aria-hidden="true"></i> Print</button>'
             .'<a class="bm-btn bm-btn-ghost bm-btn-sm" href="'.route('mobile.index', ['date' => $date]).'"><i class="fa-solid fa-mobile-screen-button" aria-hidden="true"></i> Mobile balances</a>';
@endphp

<div class="bm-page bm-c-attendance">
    @include('partials.page-head', [
        'icon' => 'fa-calculator', 'title' => 'Cash in hand',
        'subtitle' => 'Record cash that comes in and goes out during the day. Today\'s cash in hand (in − out) counts in Capital.',
        'actions' => $actions,
    ])
    @include('partials.flash')

    @section('printTitle', 'Cash in Hand')
    @section('printSubtitle', 'Date: '.$d->format('l, d F Y'))

    <div class="bm-kpis">
        <div class="bm-kpi bm-c-finance"><span class="bm-kpi-icon"><i class="fa-solid fa-arrow-down" aria-hidden="true"></i></span>
            <div class="bm-kpi-body"><span class="bm-kpi-label">Cash in</span><span class="bm-kpi-value">{{ \App\Support\Format::signed($totalCredit) }}</span><span class="bm-kpi-hint">{{ $cashRecords->where('type', 'credit')->count() }} records</span></div></div>
        <div class="bm-kpi bm-c-danger"><span class="bm-kpi-icon"><i class="fa-solid fa-arrow-up" aria-hidden="true"></i></span>
            <div class="bm-kpi-body"><span class="bm-kpi-label">Cash out</span><span class="bm-kpi-value">{{ \App\Support\Format::signed($totalDebit) }}</span><span class="bm-kpi-hint">{{ $cashRecords->where('type', 'debit')->count() }} records</span></div></div>
        <div class="bm-kpi bm-c-attendance bm-kpi-strong"><span class="bm-kpi-icon"><i class="fa-solid fa-sack-dollar" aria-hidden="true"></i></span>
            <div class="bm-kpi-body"><span class="bm-kpi-label">Cash in hand</span><span class="bm-kpi-value">{{ $net < 0 ? '−' : '' }}{{ \App\Support\Format::signed(abs($net)) }}</span><span class="bm-kpi-hint">{{ $isToday ? 'Counts in today\'s Capital' : 'For '.$d->format('d M Y') }}</span></div></div>
        <div class="bm-kpi bm-c-staff"><span class="bm-kpi-icon"><i class="fa-solid fa-mobile-screen-button" aria-hidden="true"></i></span>
            <div class="bm-kpi-body"><span class="bm-kpi-label">Mobile total</span><span class="bm-kpi-value">{{ \App\Support\Format::signed($mobileTotal) }}</span><span class="bm-kpi-hint">{{ $enteredCount }} of {{ $accountCount }} numbers entered this day</span></div></div>
    </div>

    <form method="GET" action="{{ route('mobile.cashCalculator') }}" class="bm-panel cm-day-bar no-print">
        <a class="bm-icon-btn" href="{{ route('mobile.cashCalculator', ['date' => $d->copy()->subDay()->toDateString()]) }}" title="Previous day" aria-label="Previous day"><i class="fa-solid fa-chevron-left" aria-hidden="true"></i></a>
        <label class="bm-label mb-0" for="day">Day</label>
        <input type="date" id="day" name="date" value="{{ $date }}" class="form-control" onchange="this.form.submit()">
        <a class="bm-icon-btn" href="{{ route('mobile.cashCalculator', ['date' => $d->copy()->addDay()->toDateString()]) }}" title="Next day" aria-label="Next day"><i class="fa-solid fa-chevron-right" aria-hidden="true"></i></a>
        @unless($isToday)<a class="bm-pill-link" href="{{ route('mobile.cashCalculator') }}">Back to today</a>@endunless
        <noscript><button class="bm-btn bm-btn-ghost bm-btn-sm">Show</button></noscript>
    </form>

    <div class="bm-layout bm-layout-exp">
        <section class="bm-panel">
            <div class="bm-panel-head bm-c-attendance"><span class="bm-card-icon"><i class="fa-solid fa-list" aria-hidden="true"></i></span><h2>Cash records on {{ $d->format('d M Y') }}</h2></div>
            <div class="bm-panel-body">
                @if($cashRecords->isEmpty())
                    <div class="bm-empty-state"><i class="fa-solid fa-calculator" aria-hidden="true"></i> No cash records for this day yet.</div>
                @else
                <div class="bm-table-wrap">
                    <table class="bm-table" data-no-datatable>
                        <thead><tr><th>Time</th><th>Type</th><th>Description</th><th>Reference</th><th class="bm-num">Amount</th><th class="bm-actions no-print"><span class="visually-hidden">Actions</span></th></tr></thead>
                        <tbody>
                        @foreach($cashRecords as $r)
                            @php $in = $r->type === 'credit'; @endphp
                            <tr @if($editing && $editRecord->id === $r->id) class="cm-row-active" @endif>
                                <td class="text-nowrap text-muted">{{ $r->created_at ? \Carbon\Carbon::parse($r->created_at)->format('h:i A') : '—' }}</td>
                                <td><span class="bm-tag {{ $in ? 'bm-c-finance' : 'bm-c-danger' }}"><i class="fa-solid {{ $in ? 'fa-arrow-down' : 'fa-arrow-up' }}" aria-hidden="true"></i> {{ $in ? 'Cash in' : 'Cash out' }}</span></td>
                                <td>{{ $r->detail_name ?? $r->description ?? '—' }}</td>
                                <td class="text-muted">{{ $r->reference_no ?: '—' }}</td>
                                <td class="bm-num"><strong class="{{ $in ? 'bm-text-credit' : 'bm-text-debit' }}">{{ $in ? '+' : '−' }}{{ \App\Support\Format::signed($r->amount) }}</strong></td>
                                <td class="no-print"><div class="bm-actions">
                                    @if(!empty($r->client_transaction_id))
                                    <a href="{{ route('transactionEdit', ['id' => $r->client_transaction_id]) }}" class="bm-icon-btn" title="Open the client transaction" aria-label="Open the client transaction"><i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i></a>
                                    @elseif(!empty($r->expense_id))
                                    <a href="{{ route('expenses.index', ['edit' => $r->expense_id]) }}" class="bm-icon-btn" title="Open in Income & Expense" aria-label="Open in Income & Expense"><i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i></a>
                                    @else
                                    <a href="{{ route('mobile.cashCalculator', ['date' => $date, 'edit' => $r->id]) }}" class="bm-icon-btn" title="Edit" aria-label="Edit record"><i class="fa-solid fa-pen" aria-hidden="true"></i></a>
                                    <form method="POST" action="{{ route('mobile.cashRecords.delete', $r->id) }}" data-confirm-delete data-confirm-message="Delete this {{ $in ? 'cash in' : 'cash out' }} record of {{ \App\Support\Format::signed($r->amount) }}?">@csrf @method('DELETE')
                                        <button type="submit" class="bm-icon-btn bm-icon-btn-danger" title="Delete" aria-label="Delete record"><i class="fa-solid fa-trash" aria-hidden="true"></i></button></form>
                                    @endif
                                </div></td>
                            </tr>
                        @endforeach
                        </tbody>
                        <tfoot>
                            <tr><th colspan="4">Cash in</th><th class="bm-num bm-text-credit">+{{ \App\Support\Format::signed($totalCredit) }}</th><th class="no-print"></th></tr>
                            <tr><th colspan="4">Cash out</th><th class="bm-num bm-text-debit">−{{ \App\Support\Format::signed($totalDebit) }}</th><th class="no-print"></th></tr>
                            <tr><th colspan="4">Cash in hand</th><th class="bm-num">{{ $net < 0 ? '−' : '' }}{{ \App\Support\Format::signed(abs($net)) }}</th><th class="no-print"></th></tr>
                        </tfoot>
                    </table>
                </div>
                @endif
            </div>
        </section>

        <div class="d-flex flex-column gap-3 no-print">
            <section class="bm-panel">
                <div class="bm-panel-head {{ $editing ? 'bm-c-result' : 'bm-c-finance' }}"><span class="bm-card-icon"><i class="fa-solid {{ $editing ? 'fa-pen' : 'fa-plus' }}" aria-hidden="true"></i></span><h2>{{ $editing ? 'Edit record' : 'Add record' }}</h2></div>
                <form class="bm-panel-body bm-form" method="POST" action="{{ $editing ? route('mobile.cashRecords.update') : route('mobile.cashRecords.add') }}">
                    @csrf
                    @if($editing)<input type="hidden" name="id" value="{{ $editRecord->id }}">@else<input type="hidden" name="date" value="{{ $date }}">@endif
                    <fieldset class="bm-type-toggle">
                        <legend>Type</legend>
                        <div><input class="bm-type-credit" type="radio" name="type" id="typeCredit" value="credit" @checked($type === 'credit') required>
                            <label for="typeCredit"><i class="fa-solid fa-arrow-down" aria-hidden="true"></i><span>Cash in<small>credit · adds</small></span></label></div>
                        <div><input class="bm-type-debit" type="radio" name="type" id="typeDebit" value="debit" @checked($type === 'debit')>
                            <label for="typeDebit"><i class="fa-solid fa-arrow-up" aria-hidden="true"></i><span>Cash out<small>debit · reduces</small></span></label></div>
                    </fieldset>
                    <div><label class="bm-label" for="amount">Amount</label>
                        <div class="bm-money"><span>৳</span><input type="number" step="0.01" min="0.01" inputmode="decimal" id="amount" name="amount" value="{{ old('amount', $editing ? (float) $editRecord->amount : '') }}" required @if(!$editing) autofocus @endif></div></div>
                    <div><label class="bm-label" for="transaction_detail_id">Description <small>optional</small></label>
                        <select class="form-select" id="transaction_detail_id" name="transaction_detail_id" data-detail-select>
                            <option value="">No description</option>
                            @foreach($transactionDetails as $td)<option value="{{ $td->id }}" @selected($detailId === (string) $td->id)>{{ $td->name }}</option>@endforeach
                        </select>
                        <input type="text" class="form-control mt-2" name="new_detail" value="{{ old('new_detail') }}" maxlength="255" placeholder="…or type a new description" aria-label="New description">
                    </div>
                    <div><label class="bm-label" for="reference_no">Reference <small>optional</small></label>
                        <input type="text" class="form-control" id="reference_no" name="reference_no" value="{{ old('reference_no', $editRecord->reference_no ?? '') }}" maxlength="100" placeholder="e.g. receipt or cheque no."></div>
                    @if(!$editing)<p class="bm-help mb-0">Saved for {{ $d->format('d M Y') }}. Pick another day above to record for that day.</p>@endif
                    <div class="d-flex flex-wrap gap-2">
                        <button type="submit" class="bm-btn bm-btn-primary"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> {{ $editing ? 'Save changes' : 'Add record' }}</button>
                        @if($editing)<a href="{{ route('mobile.cashCalculator', ['date' => $date]) }}" class="bm-btn bm-btn-ghost">Cancel</a>@endif
                    </div>
                </form>
            </section>

            <section class="bm-panel" data-calc data-mobile="{{ $mobileTotal }}" data-net="{{ $net }}">
                <div class="bm-panel-head bm-c-academic"><span class="bm-card-icon"><i class="fa-solid fa-scale-balanced" aria-hidden="true"></i></span><h2>Day closing calculator</h2></div>
                <div class="bm-panel-body bm-form">
                    <div><label class="bm-label" for="opening">Opening capital</label>
                        <div class="bm-money"><span>৳</span><input type="number" step="0.01" inputmode="decimal" id="opening" placeholder="0" data-calc-opening></div>
                        <p class="bm-help mb-0">Type the capital you started the day with.</p></div>
                    <dl class="cm-calc">
                        <div><dt>Opening capital</dt><dd data-calc-o>৳ 0</dd></div>
                        <div><dt>+ Mobile total</dt><dd>{{ \App\Support\Format::signed($mobileTotal) }}</dd></div>
                        <div><dt>{{ $net < 0 ? '−' : '+' }} Cash in hand</dt><dd>{{ \App\Support\Format::signed(abs($net)) }}</dd></div>
                        <div class="cm-calc-total"><dt>Closing</dt><dd data-calc-c>{{ \App\Support\Format::signed($mobileTotal + $net) }}</dd></div>
                    </dl>
                </div>
            </section>

            <section class="bm-panel">
                <div class="bm-panel-head bm-c-people"><span class="bm-card-icon"><i class="fa-solid fa-tags" aria-hidden="true"></i></span><h2>Descriptions</h2></div>
                <div class="bm-panel-body">
                    <div class="cm-detail-add">
                        <input type="text" class="form-control" maxlength="255" placeholder="New description, e.g. Shop sale" aria-label="New description" data-detail-new>
                        <button type="button" class="bm-btn bm-btn-ghost bm-btn-sm" data-detail-add><i class="fa-solid fa-plus" aria-hidden="true"></i> Add</button>
                    </div>
                    <p class="bm-help mb-2" data-detail-msg role="status"></p>
                    <ul class="cm-detail-list" data-detail-list>
                        @foreach($transactionDetails as $td)
                            <li data-detail-id="{{ $td->id }}">
                                <span data-detail-name>{{ $td->name }}</span>
                                <small class="text-muted">{{ (int) ($detailUse[$td->id] ?? 0) }} used</small>
                                <button type="button" class="bm-icon-btn" title="Rename" aria-label="Rename {{ $td->name }}" data-detail-rename><i class="fa-solid fa-pen" aria-hidden="true"></i></button>
                                @if(empty($detailUse[$td->id]))<button type="button" class="bm-icon-btn bm-icon-btn-danger" title="Delete" aria-label="Delete {{ $td->name }}" data-detail-delete><i class="fa-solid fa-trash" aria-hidden="true"></i></button>@endif
                            </li>
                        @endforeach
                    </ul>
                    @if($transactionDetails->isEmpty())<p class="bm-empty mb-0" data-detail-empty>No descriptions yet.</p>@endif
                </div>
            </section>
        </div>
    </div>
</div>

@push('pageScripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    var fmt = function (v) { return (v < 0 ? '−' : '') + '৳ ' + Math.abs(v).toLocaleString('en-US', { minimumFractionDigits: v % 1 ? 2 : 0, maximumFractionDigits: 2 }); };

    // Day closing calculator: opening + mobile total + cash in hand
    var calc = document.querySelector('[data-calc]');
    if (calc) {
        var base = parseFloat(calc.getAttribute('data-mobile')) + parseFloat(calc.getAttribute('data-net'));
        var input = calc.querySelector('[data-calc-opening]');
        input.addEventListener('input', function () {
            var o = parseFloat(input.value) || 0;
            calc.querySelector('[data-calc-o]').textContent = fmt(o);
            calc.querySelector('[data-calc-c]').textContent = fmt(o + base);
        });
    }

    // Descriptions: add / rename / delete without leaving the page
    var token = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    var list = document.querySelector('[data-detail-list]');
    var msg = document.querySelector('[data-detail-msg]');
    var select = document.querySelector('[data-detail-select]');
    function say(text, bad) { msg.textContent = text; msg.className = 'bm-help mb-2 ' + (bad ? 'text-danger' : 'text-success'); }
    function send(url, method, body) {
        return fetch(url, { method: method, headers: { 'X-CSRF-TOKEN': token, 'Accept': 'application/json', 'Content-Type': 'application/json' }, body: body ? JSON.stringify(body) : null })
            .then(function (r) { return r.json().then(function (j) { if (!r.ok) { throw new Error(j.message || (j.errors && Object.values(j.errors)[0][0]) || 'Something went wrong.'); } return j; }); });
    }
    var addBtn = document.querySelector('[data-detail-add]');
    var addInput = document.querySelector('[data-detail-new]');
    addBtn.addEventListener('click', function () {
        var name = addInput.value.trim();
        if (!name) { addInput.focus(); return; }
        send(@json(route('mobile.createTransactionDetail')), 'POST', { name: name }).then(function (j) {
            var li = document.createElement('li');
            li.setAttribute('data-detail-id', j.id);
            li.innerHTML = '<span data-detail-name></span> <small class="text-muted">0 used</small> '
                + '<button type="button" class="bm-icon-btn" title="Rename" data-detail-rename><i class="fa-solid fa-pen" aria-hidden="true"></i></button> '
                + '<button type="button" class="bm-icon-btn bm-icon-btn-danger" title="Delete" data-detail-delete><i class="fa-solid fa-trash" aria-hidden="true"></i></button>';
            li.querySelector('[data-detail-name]').textContent = j.name;
            list.appendChild(li);
            var opt = new Option(j.name, j.id); select.add(opt);
            var empty = document.querySelector('[data-detail-empty]'); if (empty) { empty.remove(); }
            addInput.value = ''; say(j.message);
        }).catch(function (e) { say(e.message, true); });
    });
    addInput.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); addBtn.click(); } });
    list.addEventListener('click', function (e) {
        var btn = e.target.closest('button'); if (!btn) { return; }
        var li = btn.closest('li'); var id = li.getAttribute('data-detail-id');
        var nameEl = li.querySelector('[data-detail-name]');
        if (btn.hasAttribute('data-detail-rename')) {
            var name = window.prompt('New name', nameEl.textContent);
            if (!name || !name.trim() || name.trim() === nameEl.textContent) { return; }
            send(@json(route('mobile.updateTransactionDetail')), 'POST', { id: id, name: name.trim() }).then(function (j) {
                nameEl.textContent = j.name;
                var opt = select.querySelector('option[value="' + id + '"]'); if (opt) { opt.textContent = j.name; }
                say(j.message);
            }).catch(function (err) { say(err.message, true); });
        } else if (btn.hasAttribute('data-detail-delete')) {
            send(@json(url('mobile-banking/transaction-details')) + '/' + id, 'DELETE').then(function (j) {
                li.remove();
                var opt = select.querySelector('option[value="' + id + '"]'); if (opt) { opt.remove(); }
                say(j.message);
            }).catch(function (err) { say(err.message, true); });
        }
    });
});
</script>
@endpush
@endsection
