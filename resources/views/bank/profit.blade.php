@extends('include')
@section('backTitle') Bank Profit @endsection
@section('bodyTitleFrist') Bank Profit @endsection
@section('cmBare') 1 @endsection
@section('bodyContent')
@php
    $money = fn ($v) => \App\Support\Format::money($v);
    $signed = fn ($v) => ((float) $v < 0 ? '−' : '').'৳ '.\App\Support\Format::money(abs((float) $v));
    $editing = (bool) $editRow;
    $prev = $from->copy()->subMonth()->format('Y-m');
    $next = $from->copy()->addMonth()->format('Y-m');
    $isCurrent = $month === now()->format('Y-m');
@endphp

<div class="bm-page bm-c-academic">
    @include('partials.page-head', [
        'icon' => 'fa-coins', 'title' => 'Bank profit',
        'subtitle' => 'The day\'s profit from the bank channel. Rates differ per deal, so type in the day\'s total.',
    ])

    @include('partials.flash')

    <div class="bm-kpis">
        <div class="bm-kpi bm-c-academic bm-kpi-strong"><span class="bm-kpi-icon"><i class="fa-solid fa-calendar-day" aria-hidden="true"></i></span>
            <div class="bm-kpi-body"><span class="bm-kpi-label">Today</span><span class="bm-kpi-value">{{ $signed($stats['today']) }}</span><span class="bm-kpi-hint">{{ $today ? 'entered' : 'not entered yet' }}</span></div></div>
        <div class="bm-kpi bm-c-finance"><span class="bm-kpi-icon"><i class="fa-solid fa-calendar" aria-hidden="true"></i></span>
            <div class="bm-kpi-body"><span class="bm-kpi-label">{{ $from->format('F Y') }}</span><span class="bm-kpi-value">{{ $signed($stats['month']) }}</span><span class="bm-kpi-hint">{{ $stats['days'] }} {{ Str::plural('day', $stats['days']) }} entered</span></div></div>
        <div class="bm-kpi bm-c-result"><span class="bm-kpi-icon"><i class="fa-solid fa-chart-line" aria-hidden="true"></i></span>
            <div class="bm-kpi-body"><span class="bm-kpi-label">This year</span><span class="bm-kpi-value">{{ $signed($stats['year']) }}</span><span class="bm-kpi-hint">since 1 Jan {{ now()->year }}</span></div></div>
    </div>

    <div class="bm-layout bm-layout-exp">
        <section class="bm-panel">
            <div class="bm-panel-head bm-c-academic"><span class="bm-card-icon"><i class="fa-solid fa-list" aria-hidden="true"></i></span><h2>{{ $from->format('F Y') }}</h2>
                <div class="ms-auto d-flex gap-1">
                    <a class="bm-btn bm-btn-ghost bm-btn-sm" href="{{ route('bankProfit.index', ['month' => $prev]) }}" aria-label="Previous month"><i class="fa-solid fa-chevron-left" aria-hidden="true"></i></a>
                    @unless($isCurrent)<a class="bm-btn bm-btn-ghost bm-btn-sm" href="{{ route('bankProfit.index', ['month' => $next]) }}" aria-label="Next month"><i class="fa-solid fa-chevron-right" aria-hidden="true"></i></a>@endunless
                </div>
            </div>
            <div class="bm-panel-body">
                @if($rows->isEmpty())
                    <p class="bm-empty mb-0">No bank profit entered for this month.</p>
                @else
                <div class="bm-table-wrap">
                    <table class="bm-table" data-no-datatable>
                        <thead><tr><th>Date</th><th>Note</th><th class="bm-num">Profit</th><th class="bm-actions"><span class="visually-hidden">Actions</span></th></tr></thead>
                        <tbody>
                        @foreach($rows as $r)
                            <tr @if($editing && $editRow->id === $r->id) class="cm-row-active" @endif>
                                <td class="text-nowrap">{{ \Carbon\Carbon::parse($r->date)->format('D, d M Y') }}</td>
                                <td>{{ $r->note ?: '—' }}</td>
                                <td class="bm-num {{ $r->amount < 0 ? 'bm-text-debit' : 'bm-text-credit' }}"><strong>{{ $signed($r->amount) }}</strong></td>
                                <td><div class="bm-actions">
                                    <a href="{{ route('bankProfit.index', ['month' => $month, 'edit' => $r->id]) }}" class="bm-icon-btn" title="Edit" aria-label="Edit"><i class="fa-solid fa-pen" aria-hidden="true"></i></a>
                                    <form method="POST" action="{{ route('bankProfit.delete', $r->id) }}" data-confirm-delete data-confirm-message="Delete the bank profit for {{ \Carbon\Carbon::parse($r->date)->format('d M Y') }}?">@csrf @method('DELETE')
                                        <button type="submit" class="bm-icon-btn bm-icon-btn-danger" title="Delete" aria-label="Delete"><i class="fa-solid fa-trash" aria-hidden="true"></i></button></form>
                                </div></td>
                            </tr>
                        @endforeach
                        </tbody>
                        <tfoot><tr><th colspan="2">Total</th><th class="bm-num">{{ $signed($stats['month']) }}</th><th></th></tr></tfoot>
                    </table>
                </div>
                @endif
            </div>
        </section>

        <section class="bm-panel">
            <div class="bm-panel-head {{ $editing ? 'bm-c-result' : 'bm-c-finance' }}"><span class="bm-card-icon"><i class="fa-solid {{ $editing ? 'fa-pen' : 'fa-plus' }}" aria-hidden="true"></i></span><h2>{{ $editing ? 'Change entry' : 'Enter the day\'s profit' }}</h2></div>
            <form class="bm-panel-body bm-form" method="POST" action="{{ route('bankProfit.save') }}">
                @csrf
                <div>
                    <label class="bm-label" for="date">Date</label>
                    <input type="date" class="form-control" id="date" name="date" value="{{ old('date', $editing ? \Carbon\Carbon::parse($editRow->date)->toDateString() : now()->toDateString()) }}" max="{{ now()->toDateString() }}" required>
                </div>
                <div>
                    <label class="bm-label" for="amount">Profit (৳)</label>
                    <div class="bm-money"><span>৳</span><input type="number" step="0.01" inputmode="decimal" id="amount" name="amount" value="{{ old('amount', $editing ? (float) $editRow->amount : '') }}" placeholder="0" required autofocus></div>
                    <small class="bm-help">Use a minus sign for a loss. Saving again for the same date replaces that day's amount.</small>
                </div>
                <div>
                    <label class="bm-label" for="note">Note <small>optional</small></label>
                    <input type="text" class="form-control" id="note" name="note" value="{{ old('note', $editRow->note ?? '') }}" maxlength="255">
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <button type="submit" class="bm-btn bm-btn-primary"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Save</button>
                    @if($editing)<a href="{{ route('bankProfit.index', ['month' => $month]) }}" class="bm-btn bm-btn-ghost">Cancel</a>@endif
                </div>
            </form>
        </section>
    </div>
</div>
@endsection
