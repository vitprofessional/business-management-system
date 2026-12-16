@extends('include')
@section('backTitle') Investors @endsection
@section('bodyTitleFrist') Investors @endsection
@section('cmBare') 1 @endsection
@section('bodyContent')
@php
    $money = fn ($v) => \App\Support\Format::money($v);
    $editing = (bool) $editInvestor;
    $monthLabel = \Carbon\Carbon::createFromFormat('Y-m-d', $month.'-01')->format('F Y');
    $pending = $investors->filter(fn ($i) => $i->is_active && $i->month_profit > 0 && !in_array($i->id, $reservedThisMonth, true));
    $lastMonth = now()->subMonthNoOverflow()->format('Y-m');
@endphp

<div class="bm-page bm-c-finance">
    @include('partials.page-head', [
        'icon' => 'fa-hand-holding-dollar', 'title' => 'Investors',
        'subtitle' => 'People whose money runs the business, their monthly profit and the profit reserve.',
        'actions' => $editing ? '<a class="bm-btn bm-btn-ghost bm-btn-sm" href="'.route('investors.index').'"><i class="fa-solid fa-plus" aria-hidden="true"></i> New investor</a>' : '',
    ])

    @include('partials.flash')

    <div class="bm-kpis">
        <div class="bm-kpi bm-c-finance bm-kpi-strong"><span class="bm-kpi-icon"><i class="fa-solid fa-sack-dollar" aria-hidden="true"></i></span>
            <div class="bm-kpi-body"><span class="bm-kpi-label">Investor capital</span><span class="bm-kpi-value">{{ \App\Support\Format::signed($totals['investorCapital']) }}</span><span class="bm-kpi-hint">{{ $investors->where('is_active', true)->count() }} active {{ Str::plural('investor', $investors->where('is_active', true)->count()) }}</span></div></div>
        <div class="bm-kpi bm-c-result"><span class="bm-kpi-icon"><i class="fa-solid fa-percent" aria-hidden="true"></i></span>
            <div class="bm-kpi-body"><span class="bm-kpi-label">Profit for {{ $monthLabel }}</span><span class="bm-kpi-value">{{ \App\Support\Format::signed($totals['monthProfit']) }}</span><span class="bm-kpi-hint">capital × yearly % ÷ 12</span></div></div>
        <div class="bm-kpi bm-c-academic"><span class="bm-kpi-icon"><i class="fa-solid fa-vault" aria-hidden="true"></i></span>
            <div class="bm-kpi-body"><span class="bm-kpi-label">Profit reserve</span><span class="bm-kpi-value">{{ \App\Support\Format::signed($totals['reserveHeld']) }}</span><span class="bm-kpi-hint">set aside, not paid yet</span></div></div>
    </div>

    <div class="bm-layout bm-layout-exp">
        <section class="bm-panel">
            <div class="bm-panel-head bm-c-finance"><span class="bm-card-icon"><i class="fa-solid fa-list" aria-hidden="true"></i></span><h2>All investors</h2></div>
            <div class="bm-panel-body">
                @if($investors->isEmpty())
                    <div class="bm-empty-state"><i class="fa-solid fa-hand-holding-dollar" aria-hidden="true"></i> No investors yet. Add the first one using the form.</div>
                @else
                <div class="bm-table-wrap">
                    <table class="bm-table" data-no-datatable>
                        <thead><tr>
                            <th>Investor</th><th class="bm-num">Capital</th><th class="bm-num">Investments</th><th class="bm-num">This month</th><th class="bm-num">In reserve</th><th class="bm-actions"><span class="visually-hidden">Actions</span></th>
                        </tr></thead>
                        <tbody>
                        @foreach($investors as $inv)
                            <tr @if($editing && $editInvestor->id === $inv->id) class="cm-row-active" @endif>
                                <td><a href="{{ route('investors.show', $inv->id) }}"><strong>{{ $inv->name }}</strong></a>
                                    @if(!$inv->is_active) <span class="bm-tag bm-c-system">Inactive</span>@endif
                                    @if($inv->phone)<small class="d-block text-muted">{{ $inv->phone }}</small>@endif</td>
                                <td class="bm-num">{{ \App\Support\Format::signed($inv->capital) }}</td>
                                <td class="bm-num">{{ $inv->investment_count }} <small class="d-block text-muted">{{ $inv->pct_label }} a year</small></td>
                                <td class="bm-num">{{ \App\Support\Format::signed($inv->month_profit) }}
                                    @if(in_array($inv->id, $reservedThisMonth, true))<small class="d-block bm-text-credit">set aside</small>@endif</td>
                                <td class="bm-num">{{ \App\Support\Format::signed($inv->reserve_held) }}</td>
                                <td><div class="bm-actions">
                                    <a href="{{ route('investors.show', $inv->id) }}" class="bm-icon-btn" title="Open" aria-label="Open {{ $inv->name }}"><i class="fa-solid fa-folder-open" aria-hidden="true"></i></a>
                                    <a href="{{ route('investors.index', ['edit' => $inv->id]) }}" class="bm-icon-btn" title="Edit" aria-label="Edit {{ $inv->name }}"><i class="fa-solid fa-pen" aria-hidden="true"></i></a>
                                </div></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                @endif
            </div>
            @if($investors->isNotEmpty())
            <div class="bm-panel-foot d-flex flex-wrap gap-2 align-items-center">
                <form method="POST" action="{{ route('investors.reserveAll') }}" class="d-flex flex-wrap gap-2 align-items-center">@csrf
                    <label class="visually-hidden" for="reserve-month">Month</label>
                    <input type="month" id="reserve-month" name="month" class="form-control form-control-sm" style="width:auto" value="{{ $pending->isNotEmpty() ? $month : $lastMonth }}" max="{{ $month }}" required>
                    <button type="submit" class="bm-btn bm-btn-primary bm-btn-sm"><i class="fa-solid fa-vault" aria-hidden="true"></i> Move that month's profit to reserve</button>
                </form>
                <span class="text-muted small">For every active investor. Months already done are skipped.</span>
            </div>
            @endif
        </section>

        <section class="bm-panel">
            <div class="bm-panel-head {{ $editing ? 'bm-c-result' : 'bm-c-finance' }}"><span class="bm-card-icon"><i class="fa-solid {{ $editing ? 'fa-pen' : 'fa-plus' }}" aria-hidden="true"></i></span><h2>{{ $editing ? 'Edit investor' : 'Add investor' }}</h2></div>
            <form class="bm-panel-body bm-form" method="POST" action="{{ $editing ? route('investors.update', $editInvestor->id) : route('investors.store') }}">
                @csrf
                @include('investors.partials.profile-fields', ['inv' => $editInvestor])
                @unless($editing)
                <div>
                    <label class="bm-label" for="amount">First investment</label>
                    <div class="bm-money"><span>৳</span><input type="number" step="0.01" min="0" inputmode="decimal" id="amount" name="amount" value="{{ old('amount') }}" placeholder="0"></div>
                    <small class="bm-help">Saved on the start date. Every later investment is added separately on the investor's page, with its own date and %.</small>
                </div>
                @endunless
                <div class="d-flex flex-wrap gap-2">
                    <button type="submit" class="bm-btn bm-btn-primary"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> {{ $editing ? 'Save' : 'Add investor' }}</button>
                    @if($editing)<a href="{{ route('investors.index') }}" class="bm-btn bm-btn-ghost">Cancel</a>@endif
                </div>
            </form>
        </section>
    </div>
</div>
@endsection
