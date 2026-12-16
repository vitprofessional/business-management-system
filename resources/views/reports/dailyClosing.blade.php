@extends('include')
@section('backTitle') Daily Closing @endsection
@section('bodyTitleFrist') Daily Closing @endsection
@section('cmBare') 1 @endsection
@section('bodyContent')
@php
    $money = fn ($v) => \App\Support\Format::money($v);
    $signed = fn ($v) => ((float) $v < 0 ? '−' : '').'৳ '.\App\Support\Format::money(abs((float) $v));
    $b = $balances;
    $isToday = $date->isToday();
    $user = auth()->user();
    $can = fn ($p) => \App\Support\ModuleRegistry::canOpen($user, $p);
    $owedTo = $b['clients']->filter(fn ($c) => $c->balance > 0)->sortByDesc('balance');
    $owedBy = $b['clients']->filter(fn ($c) => $c->balance < 0)->sortBy('balance');
@endphp

<div class="bm-page bm-c-finance">
    @include('partials.page-head', [
        'icon' => 'fa-clipboard-check', 'title' => 'Daily closing',
        'subtitle' => $date->format('l, j F Y').($isToday ? ' · today' : ''),
        'actions' => '<button type="button" class="bm-btn bm-btn-ghost bm-btn-sm" onclick="window.print()"><i class="fa-solid fa-print" aria-hidden="true"></i> Print</button>',
    ])
    @include('partials.flash')

    <form method="GET" action="{{ route('closing.index') }}" class="bm-panel cm-day-bar no-print">
        <a class="bm-icon-btn" href="{{ route('closing.index', ['date' => $date->copy()->subDay()->toDateString()]) }}" title="Previous day" aria-label="Previous day"><i class="fa-solid fa-chevron-left" aria-hidden="true"></i></a>
        <label class="bm-label mb-0" for="day">Day</label>
        <input type="date" id="day" name="date" value="{{ $date->toDateString() }}" max="{{ now()->toDateString() }}" class="form-control" onchange="this.form.submit()">
        @unless($isToday)
            <a class="bm-icon-btn" href="{{ route('closing.index', ['date' => $date->copy()->addDay()->toDateString()]) }}" title="Next day" aria-label="Next day"><i class="fa-solid fa-chevron-right" aria-hidden="true"></i></a>
            <a class="bm-pill-link" href="{{ route('closing.index') }}">Back to today</a>
        @endunless
        <noscript><button class="bm-btn bm-btn-ghost bm-btn-sm">Show</button></noscript>
        <div class="cm-day-todo">
            @if($missing)
                <span class="cm-day-todo-label"><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i> Still to enter:</span>
                @foreach($missing as $m)
                    @if(Route::has($m['route']))<a class="cm-todo-chip" href="{{ route($m['route'], $m['params']) }}">{{ $m['label'] }}</a>@else<span class="cm-todo-chip">{{ $m['label'] }}</span>@endif
                @endforeach
            @else
                <span class="cm-todo-done"><i class="fa-solid fa-circle-check" aria-hidden="true"></i> Every entry for this day is in</span>
            @endif
        </div>
    </form>

    @section('printTitle', 'Daily Closing Report')
    @section('printSubtitle', 'Closing date: '.$date->format('l, d F Y'))


    <div class="bm-kpis">
        <div class="bm-kpi bm-c-finance bm-kpi-strong"><span class="bm-kpi-icon"><i class="fa-solid fa-sack-dollar" aria-hidden="true"></i></span>
            <div class="bm-kpi-body"><span class="bm-kpi-label">Total capital</span><span class="bm-kpi-value">{{ $signed($b['capital']) }}</span>
                <span class="bm-kpi-hint {{ $change < 0 ? 'bm-text-debit' : 'bm-text-credit' }}">{{ $change < 0 ? '▼' : '▲' }} {{ $signed($change) }} vs previous day</span></div></div>
        <div class="bm-kpi bm-c-result"><span class="bm-kpi-icon"><i class="fa-solid fa-coins" aria-hidden="true"></i></span>
            <div class="bm-kpi-body"><span class="bm-kpi-label">Day's net profit</span><span class="bm-kpi-value {{ $day['net'] < 0 ? 'bm-text-debit' : 'bm-text-credit' }}">{{ $signed($day['net']) }}</span><span class="bm-kpi-hint">month so far {{ $signed($month['net']) }}</span></div></div>
        <div class="bm-kpi bm-c-academic"><span class="bm-kpi-icon"><i class="fa-solid fa-hand-holding-dollar" aria-hidden="true"></i></span>
            <div class="bm-kpi-body"><span class="bm-kpi-label">Investor capital</span><span class="bm-kpi-value">{{ \App\Support\Format::signed($investors['capital']) }}</span><span class="bm-kpi-hint">your own: {{ $signed($ownerNet) }}</span></div></div>
    </div>

    <div class="bm-layout cm-two-col">
        <section class="bm-panel">
            <div class="bm-panel-head bm-c-finance"><span class="bm-card-icon"><i class="fa-solid fa-scale-balanced" aria-hidden="true"></i></span><h2>Where the money is</h2></div>
            <div class="bm-panel-body">
                <table class="bm-table cm-capital-calc" data-no-datatable>
                    <tbody>
                        <tr><td><i class="fa-solid fa-building-columns" aria-hidden="true"></i> Bank capital <small class="text-muted">({{ $b['banks']->count() }} {{ Str::plural('account', $b['banks']->count()) }})</small></td><td class="bm-num">{{ $signed($b['totalBank']) }}</td></tr>
                        <tr><td><i class="fa-solid fa-mobile-screen-button" aria-hidden="true"></i> + Mobile banking capital <small class="text-muted">({{ $b['mobiles']->count() }} {{ Str::plural('number', $b['mobiles']->count()) }})</small></td><td class="bm-num">{{ $signed($b['totalMobile']) }}</td></tr>
                        <tr><td><i class="fa-solid fa-calculator" aria-hidden="true"></i> + Cash in hand</td><td class="bm-num">{{ $signed($b['cash']) }}</td></tr>
                        <tr><td><i class="fa-solid fa-arrow-down" aria-hidden="true"></i> + Clients owe you</td><td class="bm-num bm-text-credit">{{ \App\Support\Format::signed($b['theyOwe']) }}</td></tr>
                        <tr><td><i class="fa-solid fa-arrow-up" aria-hidden="true"></i> − You owe clients</td><td class="bm-num bm-text-debit">{{ \App\Support\Format::signed($b['weOwe']) }}</td></tr>
                    </tbody>
                    <tfoot>
                        <tr><th>Total capital</th><th class="bm-num">{{ $signed($b['capital']) }}</th></tr>
                        <tr><td>− Investor capital</td><td class="bm-num">{{ \App\Support\Format::signed($investors['capital']) }}</td></tr>
                        <tr><th>Your own profit / loss</th><th class="bm-num {{ $ownerNet < 0 ? 'bm-text-debit' : 'bm-text-credit' }}">{{ $signed($ownerNet) }}</th></tr>
                    </tfoot>
                </table>
                <p class="bm-help cm-print-keep mt-2 mb-0">Previous day's capital: {{ $signed($previousCapital) }}. Mobile balances use the latest entry on or before this day.</p>
            </div>
        </section>

        <section class="bm-panel">
            <div class="bm-panel-head bm-c-result"><span class="bm-card-icon"><i class="fa-solid fa-chart-line" aria-hidden="true"></i></span><h2>Profit, income & expense</h2></div>
            <div class="bm-panel-body">
                <div class="bm-table-wrap">
                <table class="bm-table" data-no-datatable>
                    <thead><tr><th></th><th class="bm-num">{{ $isToday ? 'Today' : $date->format('d M') }}</th><th class="bm-num">{{ $date->format('M') }} so far</th></tr></thead>
                    <tbody>
                        <tr><td>Mobile banking profit <small class="d-block text-muted">volume {{ \App\Support\Format::signed($day['mobileVolume']) }} today</small></td><td class="bm-num">{{ $signed($day['mobileProfit']) }}</td><td class="bm-num">{{ $signed($month['mobileProfit']) }}</td></tr>
                        <tr><td>Bank channel profit</td><td class="bm-num">{{ $signed($day['bankProfit']) }}</td><td class="bm-num">{{ $signed($month['bankProfit']) }}</td></tr>
                        <tr><td>+ Other income</td><td class="bm-num bm-text-credit">{{ \App\Support\Format::signed($day['income']) }}</td><td class="bm-num bm-text-credit">{{ \App\Support\Format::signed($month['income']) }}</td></tr>
                        <tr><td>− Expenses</td><td class="bm-num bm-text-debit">{{ \App\Support\Format::signed($day['expense']) }}</td><td class="bm-num bm-text-debit">{{ \App\Support\Format::signed($month['expense']) }}</td></tr>
                    </tbody>
                    <tfoot>
                        <tr><th>Net profit</th><th class="bm-num">{{ $signed($day['net']) }}</th><th class="bm-num">{{ $signed($month['net']) }}</th></tr>
                        <tr><td>− Investors' profit due in {{ $date->format('F') }}</td><td class="bm-num">{{ $investors['dueToday'] ? '৳ '.$money($investors['dueToday']) : '—' }}</td><td class="bm-num">{{ \App\Support\Format::signed($investors['monthProfit']) }}</td></tr>
                        <tr><th>After investors</th><th></th><th class="bm-num {{ $monthAfterInvestors < 0 ? 'bm-text-debit' : 'bm-text-credit' }}">{{ $signed($monthAfterInvestors) }}</th></tr>
                    </tfoot>
                </table>
                </div>
                <p class="bm-help cm-print-keep mt-2 mb-0">Investor profit kept in the reserve (not paid yet): {{ \App\Support\Format::signed($investors['reserve']) }}.</p>
            </div>
        </section>
    </div>

    <div class="bm-layout cm-two-col">
        <section class="bm-panel">
            <div class="bm-panel-head bm-c-academic"><span class="bm-card-icon"><i class="fa-solid fa-building-columns" aria-hidden="true"></i></span><h2>Bank accounts</h2></div>
            <div class="bm-panel-body">
                @forelse($b['banks'] as $a)
                    <div class="cm-kv-row"><span><strong>{{ $a->account_name }}</strong> <small class="text-muted">{{ trim(($a->bank_name ?? '').' '.($a->account_number ?? '')) }}</small></span><strong>{{ $signed($a->balance) }}</strong></div>
                @empty
                    <p class="bm-empty mb-0">No bank accounts.</p>
                @endforelse
            </div>
        </section>
        <section class="bm-panel">
            <div class="bm-panel-head bm-c-staff"><span class="bm-card-icon"><i class="fa-solid fa-mobile-screen-button" aria-hidden="true"></i></span><h2>Mobile numbers</h2></div>
            <div class="bm-panel-body">
                @forelse($b['mobiles'] as $m)
                    <div class="cm-kv-row">
                        <span>@if($m->provider)<span class="bm-tag bm-c-website">{{ $m->provider }}</span> @endif<strong class="bm-mono">{{ $m->number }}</strong>
                            <small class="d-block {{ $m->last_date === $date->toDateString() ? 'text-muted' : 'bm-text-debit' }}">{{ $m->last_date ? ($m->last_date === $date->toDateString() ? 'entered this day' : 'last entered '.\Carbon\Carbon::parse($m->last_date)->format('d M')) : 'never entered' }}</small></span>
                        <strong>{{ \App\Support\Format::signed($m->balance ?? 0) }}</strong>
                    </div>
                @empty
                    <p class="bm-empty mb-0">No mobile numbers.</p>
                @endforelse
            </div>
        </section>
    </div>

    <div class="bm-layout cm-two-col">
        <section class="bm-panel">
            <div class="bm-panel-head bm-c-student"><span class="bm-card-icon"><i class="fa-solid fa-arrow-down" aria-hidden="true"></i></span><h2>Clients who owe you · {{ \App\Support\Format::signed($b['theyOwe']) }}</h2></div>
            <div class="bm-panel-body">
                @forelse($owedBy as $c)
                    <div class="cm-kv-row"><span>{{ $c->client_name }} @if($c->client_phone)<small class="text-muted">{{ $c->client_phone }}</small>@endif</span><strong class="bm-text-credit">{{ \App\Support\Format::signed(abs($c->balance)) }}</strong></div>
                @empty
                    <p class="bm-empty mb-0">Nobody owes you.</p>
                @endforelse
            </div>
        </section>
        <section class="bm-panel">
            <div class="bm-panel-head bm-c-result"><span class="bm-card-icon"><i class="fa-solid fa-arrow-up" aria-hidden="true"></i></span><h2>Clients you owe · {{ \App\Support\Format::signed($b['weOwe']) }}</h2></div>
            <div class="bm-panel-body">
                @forelse($owedTo as $c)
                    <div class="cm-kv-row"><span>{{ $c->client_name }} @if($c->client_phone)<small class="text-muted">{{ $c->client_phone }}</small>@endif</span><strong class="bm-text-debit">{{ \App\Support\Format::signed($c->balance) }}</strong></div>
                @empty
                    <p class="bm-empty mb-0">You owe nobody.</p>
                @endforelse
            </div>
        </section>
    </div>
</div>
@endsection
