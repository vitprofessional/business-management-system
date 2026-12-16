@extends('include')
@section('backTitle') Mobile Banking @endsection
@section('bodyTitleFrist') Mobile Banking @endsection
@section('cmBare') 1 @endsection
@section('bodyContent')
@php
    $money = fn ($v) => \App\Support\Format::money($v);
    $editing = isset($editAccount) && $editAccount;
    $d = \Carbon\Carbon::parse($date);
    $isToday = $d->isToday();
    $canCash = \App\Support\ModuleRegistry::canOpen(auth()->user(), 'mobile.manage');
    $actions = '<a class="bm-btn bm-btn-ghost bm-btn-sm" href="'.route('mobile.cashCalculator', ['date' => $date]).'"><i class="fa-solid fa-calculator" aria-hidden="true"></i> Cash in hand</a>'
             .'<a class="bm-btn bm-btn-ghost bm-btn-sm" href="'.route('mobile.providers.index').'"><i class="fa-solid fa-tower-cell" aria-hidden="true"></i> Providers</a>';
@endphp

<div class="bm-page bm-c-staff">
    @include('partials.page-head', [
        'icon' => 'fa-mobile-screen-button', 'title' => 'Mobile banking',
        'subtitle' => 'Type each number\'s closing balance for the day. The latest balance of every number counts in Capital.',
        'actions' => $actions,
    ])
    @include('partials.flash')

    <div class="bm-kpis">
        <div class="bm-kpi bm-c-staff bm-kpi-strong"><span class="bm-kpi-icon"><i class="fa-solid fa-mobile-screen-button" aria-hidden="true"></i></span>
            <div class="bm-kpi-body"><span class="bm-kpi-label">Mobile total</span><span class="bm-kpi-value">{{ \App\Support\Format::signed($stats['total']) }}</span><span class="bm-kpi-hint">Latest balance of each number, {{ $isToday ? 'today' : $d->format('d M Y') }}</span></div></div>
        <div class="bm-kpi {{ $stats['change'] < 0 ? 'bm-c-danger' : 'bm-c-finance' }}"><span class="bm-kpi-icon"><i class="fa-solid {{ $stats['change'] < 0 ? 'fa-arrow-trend-down' : 'fa-arrow-trend-up' }}" aria-hidden="true"></i></span>
            <div class="bm-kpi-body"><span class="bm-kpi-label">Change from previous</span><span class="bm-kpi-value">{{ $stats['change'] >= 0 ? '+' : '−' }}{{ \App\Support\Format::signed(abs($stats['change'])) }}</span><span class="bm-kpi-hint">Previous total {{ \App\Support\Format::signed($stats['previous']) }}</span></div></div>
        <div class="bm-kpi {{ $stats['count'] && $stats['entered'] < $stats['count'] ? 'bm-c-warn' : 'bm-c-attendance' }}"><span class="bm-kpi-icon"><i class="fa-solid fa-list-check" aria-hidden="true"></i></span>
            <div class="bm-kpi-body"><span class="bm-kpi-label">Entered for this day</span><span class="bm-kpi-value">{{ $stats['entered'] }} / {{ $stats['count'] }}</span><span class="bm-kpi-hint">{{ $stats['count'] - $stats['entered'] > 0 ? ($stats['count'] - $stats['entered']).' still use an older balance' : 'All numbers are up to date' }}</span></div></div>
    </div>

    <form method="GET" action="{{ route('mobile.index') }}" class="bm-panel cm-day-bar">
        <a class="bm-icon-btn" href="{{ route('mobile.index', ['date' => $d->copy()->subDay()->toDateString()]) }}" title="Previous day" aria-label="Previous day"><i class="fa-solid fa-chevron-left" aria-hidden="true"></i></a>
        <label class="bm-label mb-0" for="day">Day</label>
        <input type="date" id="day" name="date" value="{{ $date }}" class="form-control" onchange="this.form.submit()">
        <a class="bm-icon-btn" href="{{ route('mobile.index', ['date' => $d->copy()->addDay()->toDateString()]) }}" title="Next day" aria-label="Next day"><i class="fa-solid fa-chevron-right" aria-hidden="true"></i></a>
        @unless($isToday)<a class="bm-pill-link" href="{{ route('mobile.index') }}">Back to today</a>@endunless
        <noscript><button class="bm-btn bm-btn-ghost bm-btn-sm">Show</button></noscript>
    </form>

    <div class="bm-layout bm-layout-exp">
        <section class="bm-panel">
            <div class="bm-panel-head bm-c-staff"><span class="bm-card-icon"><i class="fa-solid fa-pen-to-square" aria-hidden="true"></i></span><h2>Balances on {{ $d->format('d M Y') }}</h2></div>
            <div class="bm-panel-body">
                @if($accounts->isEmpty())
                    <div class="bm-empty-state"><i class="fa-solid fa-mobile-screen-button" aria-hidden="true"></i> No mobile numbers yet. Add your first number using the form.</div>
                @else
                <form id="bal-form" method="POST" action="{{ route('mobile.store') }}">@csrf<input type="hidden" name="date" value="{{ $date }}"></form>
                <form id="num-bulk-form" method="POST" action="{{ route('mobile.accounts.bulkDelete') }}" data-confirm-delete data-confirm-message="Delete the selected numbers and all their balance history?">@csrf</form>
                <div class="bm-table-wrap">
                    <table class="bm-table cm-bal-table" data-no-datatable>
                        <thead><tr>
                            <th style="width:36px"><input type="checkbox" class="form-check-input" data-cm-all aria-label="Select all"></th>
                            <th>Number</th><th class="bm-num">Previous</th><th class="bm-num" style="min-width:170px">Balance this day</th><th class="bm-num">Change</th><th class="bm-actions"><span class="visually-hidden">Actions</span></th>
                        </tr></thead>
                        <tbody>
                        @foreach($accounts as $a)
                            @php $prev = $a->prev_balance !== null ? (float) $a->prev_balance : null; @endphp
                            <tr data-bal-row data-prev="{{ $prev ?? '' }}" @if($editing && $editAccount->id === $a->id) class="cm-row-active" @endif>
                                <td><input type="checkbox" name="ids[]" value="{{ $a->id }}" class="form-check-input" form="num-bulk-form" data-cm-check aria-label="Select {{ $a->number }}"></td>
                                <td>@if($a->provider)<span class="bm-tag bm-c-website">{{ $a->provider }}</span> @endif<strong class="bm-mono">{{ $a->number }}</strong></td>
                                <td class="bm-num">@if($prev !== null){{ \App\Support\Format::signed($prev) }}<small class="d-block text-muted">{{ \Carbon\Carbon::parse($a->prev_date)->format('d M') }}</small>@else<span class="text-muted">—</span>@endif</td>
                                <td class="bm-num">
                                    <div class="bm-money"><span>৳</span><input type="number" step="0.01" inputmode="decimal" name="balances[{{ $a->id }}]" form="bal-form"
                                        value="{{ old('balances.'.$a->id, $a->day_balance !== null ? (float) $a->day_balance : '') }}" placeholder="{{ $prev !== null ? $money($prev) : '0' }}" aria-label="Balance of {{ $a->number }}" data-bal-input></div>
                                    @if($a->entry_id)<small class="d-block text-muted"><i class="fa-solid fa-check" aria-hidden="true"></i> saved</small>@endif
                                </td>
                                <td class="bm-num" data-bal-diff>—</td>
                                <td><div class="bm-actions">
                                    <a href="{{ route('mobile.index', ['date' => $date, 'edit_account' => $a->id]) }}" class="bm-icon-btn" title="Edit number" aria-label="Edit {{ $a->number }}"><i class="fa-solid fa-pen" aria-hidden="true"></i></a>
                                    @if($a->entry_id)
                                    <button type="submit" form="del-entry-{{ $a->entry_id }}" class="bm-icon-btn" title="Clear this day's balance" aria-label="Clear balance of {{ $a->number }} on this day"><i class="fa-solid fa-eraser" aria-hidden="true"></i></button>
                                    @endif
                                    <button type="submit" form="del-num-{{ $a->id }}" class="bm-icon-btn bm-icon-btn-danger" title="Delete number" aria-label="Delete {{ $a->number }}"><i class="fa-solid fa-trash" aria-hidden="true"></i></button>
                                </div></td>
                            </tr>
                        @endforeach
                        </tbody>
                        <tfoot><tr><th colspan="2">Total (latest of each number)</th><th class="bm-num">{{ \App\Support\Format::signed($stats['previous']) }}</th><th class="bm-num" data-bal-total>{{ \App\Support\Format::signed($stats['total']) }}</th><th class="bm-num" data-bal-total-diff></th><th></th></tr></tfoot>
                    </table>
                </div>
                @foreach($accounts as $a)
                    @if($a->entry_id)
                    <form id="del-entry-{{ $a->entry_id }}" method="POST" action="{{ route('mobile.entries.delete', $a->entry_id) }}" data-confirm-delete data-confirm-message="Clear {{ $a->number }}'s balance for {{ $d->format('d M Y') }}?">@csrf @method('DELETE')</form>
                    @endif
                    <form id="del-num-{{ $a->id }}" method="POST" action="{{ route('mobile.accounts.delete', $a->id) }}" data-confirm-delete data-confirm-message="Delete {{ $a->number }}{{ $a->entry_count ? ' and its '.$a->entry_count.' saved '.Str::plural('balance', $a->entry_count) : '' }}?">@csrf @method('DELETE')</form>
                @endforeach
                @endif
            </div>
            @if($accounts->isNotEmpty())
            <div class="bm-panel-foot">
                <button type="submit" form="bal-form" class="bm-btn bm-btn-primary"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Save balances</button>
                <button type="button" class="bm-btn bm-btn-ghost bm-btn-sm" data-bal-fill title="Put the previous balance in every empty box"><i class="fa-solid fa-clone" aria-hidden="true"></i> Fill empty with previous</button>
                <button type="submit" form="num-bulk-form" class="bm-btn bm-btn-ghost bm-btn-sm cm-btn-danger ms-auto" data-cm-bulk disabled><i class="fa-solid fa-trash" aria-hidden="true"></i> Delete selected numbers</button>
            </div>
            @endif
        </section>

        <div class="d-flex flex-column gap-3">
            <section class="bm-panel">
                <div class="bm-panel-head {{ $editing ? 'bm-c-result' : 'bm-c-finance' }}"><span class="bm-card-icon"><i class="fa-solid {{ $editing ? 'fa-pen' : 'fa-plus' }}" aria-hidden="true"></i></span><h2>{{ $editing ? 'Edit number' : 'Add number' }}</h2></div>
                <form class="bm-panel-body bm-form" method="POST" action="{{ $editing ? route('mobile.accounts.update') : route('mobile.accounts.add') }}">
                    @csrf
                    @if($editing)<input type="hidden" name="id" value="{{ $editAccount->id }}">@endif
                    <div><label class="bm-label" for="provider_id">Provider <small>optional</small></label>
                        <select class="form-select" id="provider_id" name="provider_id">
                            <option value="">No provider</option>
                            @foreach($providers as $p)
                                <option value="{{ $p->id }}" @selected(old('provider_id') ? (string) old('provider_id') === (string) $p->id : ($editing && $editAccount->provider === $p->name))>{{ $p->name }}</option>
                            @endforeach
                        </select>
                        <p class="bm-help mb-0">Not listed? <a href="{{ route('mobile.providers.index') }}">Add a provider</a>.</p>
                    </div>
                    <div><label class="bm-label" for="number">Mobile number</label>
                        <input type="text" class="form-control bm-mono" id="number" name="number" value="{{ old('number', $editAccount->number ?? '') }}" maxlength="30" inputmode="tel" required placeholder="01XXXXXXXXX" @if($editing) autofocus @endif></div>
                    <div class="d-flex flex-wrap gap-2">
                        <button type="submit" class="bm-btn bm-btn-primary"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> {{ $editing ? 'Save changes' : 'Add number' }}</button>
                        @if($editing)<a href="{{ route('mobile.index', ['date' => $date]) }}" class="bm-btn bm-btn-ghost">Cancel</a>@endif
                    </div>
                </form>
            </section>

            <section class="bm-panel">
                <div class="bm-panel-head bm-c-people"><span class="bm-card-icon"><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i></span><h2>Recent days</h2></div>
                <div class="bm-panel-body">
                    @forelse($history as $h)
                        @php $hd = \Carbon\Carbon::parse($h->d)->toDateString(); @endphp
                        <a class="bm-latest-row {{ $hd === $date ? 'cm-row-active' : '' }}" href="{{ route('mobile.index', ['date' => $hd]) }}">
                            <span><strong>{{ \Carbon\Carbon::parse($hd)->format('D, d M Y') }}</strong><small class="d-block text-muted">{{ $h->n }} {{ Str::plural('number', $h->n) }} entered</small></span>
                            <strong>{{ \App\Support\Format::signed($h->total) }}</strong>
                        </a>
                    @empty
                        <p class="bm-empty mb-0">No balances saved yet.</p>
                    @endforelse
                </div>
            </section>
        </div>
    </div>
</div>

@push('pageScripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    var rows = Array.prototype.slice.call(document.querySelectorAll('[data-bal-row]'));
    if (!rows.length) { return; }
    var fmt = function (v) { return Math.abs(v).toLocaleString('en-US', { minimumFractionDigits: v % 1 ? 2 : 0, maximumFractionDigits: 2 }); };
    function refresh() {
        var total = 0, prevTotal = 0;
        rows.forEach(function (r) {
            var input = r.querySelector('[data-bal-input]');
            var cell = r.querySelector('[data-bal-diff]');
            var prev = r.getAttribute('data-prev') === '' ? null : parseFloat(r.getAttribute('data-prev'));
            var val = input.value === '' ? null : parseFloat(input.value);
            var now = val !== null ? val : (prev || 0);
            total += now; prevTotal += prev || 0;
            if (val === null || prev === null) { cell.textContent = '—'; cell.className = 'bm-num'; return; }
            var diff = val - prev;
            cell.textContent = (diff >= 0 ? '+' : '−') + '৳ ' + fmt(diff);
            cell.className = 'bm-num ' + (diff < 0 ? 'bm-text-debit' : 'bm-text-credit');
        });
        var t = document.querySelector('[data-bal-total]');
        var td = document.querySelector('[data-bal-total-diff]');
        if (t) { t.textContent = '৳ ' + fmt(total); }
        if (td) { var d = total - prevTotal; td.textContent = (d >= 0 ? '+' : '−') + '৳ ' + fmt(d); td.className = 'bm-num ' + (d < 0 ? 'bm-text-debit' : 'bm-text-credit'); }
    }
    rows.forEach(function (r) { r.querySelector('[data-bal-input]').addEventListener('input', refresh); });
    var fill = document.querySelector('[data-bal-fill]');
    if (fill) {
        fill.addEventListener('click', function () {
            rows.forEach(function (r) {
                var input = r.querySelector('[data-bal-input]');
                if (input.value === '' && r.getAttribute('data-prev') !== '') { input.value = r.getAttribute('data-prev'); }
            });
            refresh();
        });
    }
    refresh();
});
</script>
@endpush
@endsection
