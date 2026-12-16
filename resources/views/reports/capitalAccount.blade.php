@extends('include')
@section('backTitle') Capital Account @endsection
@section('bodyTitleFrist') Capital Account @endsection
@section('cmBare') 1 @endsection
@section('bodyContent')
@php
    $money = fn ($v) => \App\Support\Format::money($v);
    $sm = $summary;
    $cashToday = config('cashmanager.capital_cash_mode') === 'today';
    $owedTo = $clients->filter(fn ($c) => (float) $c->balance > 0);
    $owedBy = $clients->filter(fn ($c) => (float) $c->balance < 0);
    $canClientReport = \App\Support\ModuleRegistry::canOpen(auth()->user(), 'reports.client');
    $canBankReport = \App\Support\ModuleRegistry::canOpen(auth()->user(), 'reports.bank');
@endphp

<div class="bm-page bm-c-finance">
    @include('partials.page-head', [
        'icon' => 'fa-sack-dollar', 'title' => 'Capital account',
        'subtitle' => 'What the business is worth right now: money you hold minus money you owe clients.',
        'actions' => '<button type="button" class="bm-btn bm-btn-ghost bm-btn-sm" onclick="window.print()"><i class="fa-solid fa-print" aria-hidden="true"></i> Print</button>',
    ])
    @include('partials.flash')

    @section('printTitle', 'Capital Account')
    @section('printSubtitle', 'Position as of '.now()->format('d M Y, h:i A'))

    <div class="bm-kpis">
        <div class="bm-kpi bm-c-finance bm-kpi-strong"><span class="bm-kpi-icon"><i class="fa-solid fa-sack-dollar" aria-hidden="true"></i></span>
            <div class="bm-kpi-body"><span class="bm-kpi-label">Capital</span><span class="bm-kpi-value">{{ $sm['capitalTotal'] < 0 ? '−' : '' }}{{ \App\Support\Format::signed(abs($sm['capitalTotal'])) }}</span><span class="bm-kpi-hint">As of {{ now()->format('d M Y') }}</span></div></div>
        <div class="bm-kpi bm-c-academic"><span class="bm-kpi-icon"><i class="fa-solid fa-building-columns" aria-hidden="true"></i></span>
            <div class="bm-kpi-body"><span class="bm-kpi-label">Bank</span><span class="bm-kpi-value">{{ \App\Support\Format::signed($sm['totalBank']) }}</span><span class="bm-kpi-hint">{{ $bankAccounts->count() }} {{ Str::plural('account', $bankAccounts->count()) }}</span></div></div>
        <div class="bm-kpi bm-c-staff"><span class="bm-kpi-icon"><i class="fa-solid fa-mobile-screen-button" aria-hidden="true"></i></span>
            <div class="bm-kpi-body"><span class="bm-kpi-label">Mobile</span><span class="bm-kpi-value">{{ \App\Support\Format::signed($sm['totalMobileBalance']) }}</span><span class="bm-kpi-hint">{{ $mobile->count() }} {{ Str::plural('number', $mobile->count()) }}</span></div></div>
        <div class="bm-kpi bm-c-attendance"><span class="bm-kpi-icon"><i class="fa-solid fa-calculator" aria-hidden="true"></i></span>
            <div class="bm-kpi-body"><span class="bm-kpi-label">Cash in hand</span><span class="bm-kpi-value">{{ $sm['totalCash'] < 0 ? '−' : '' }}{{ \App\Support\Format::signed(abs($sm['totalCash'])) }}</span><span class="bm-kpi-hint">{{ $cashToday ? 'Today\'s cash records' : 'All cash records' }}</span></div></div>
    </div>

    <div class="bm-layout bm-layout-exp">
        <section class="bm-panel">
            <div class="bm-panel-head bm-c-finance"><span class="bm-card-icon"><i class="fa-solid fa-scale-balanced" aria-hidden="true"></i></span><h2>How Capital is worked out</h2></div>
            <div class="bm-panel-body">
                <table class="bm-table cm-capital-calc" data-no-datatable>
                    <tbody>
                        <tr><td><i class="fa-solid fa-building-columns" aria-hidden="true"></i> Bank balances</td><td class="bm-num">{{ \App\Support\Format::signed($sm['totalBank']) }}</td></tr>
                        <tr><td><i class="fa-solid fa-mobile-screen-button" aria-hidden="true"></i> + Mobile balances <small class="text-muted">(latest entry of each number)</small></td><td class="bm-num">{{ \App\Support\Format::signed($sm['totalMobileBalance']) }}</td></tr>
                        <tr><td><i class="fa-solid fa-calculator" aria-hidden="true"></i> {{ $sm['totalCash'] < 0 ? '−' : '+' }} Cash in hand <small class="text-muted">({{ $cashToday ? 'today: cash in − cash out' : 'all days: cash in − cash out' }})</small></td><td class="bm-num">{{ \App\Support\Format::signed(abs($sm['totalCash'])) }}</td></tr>
                        <tr><td><i class="fa-solid fa-users" aria-hidden="true"></i> {{ $sm['totalClients'] < 0 ? '+' : '−' }} Client balances <small class="text-muted">({{ $sm['totalClients'] < 0 ? 'clients owe you more than you owe them' : 'you owe clients' }})</small></td><td class="bm-num">{{ \App\Support\Format::signed(abs($sm['totalClients'])) }}</td></tr>
                    </tbody>
                    <tfoot><tr><th>Capital</th><th class="bm-num">{{ $sm['capitalTotal'] < 0 ? '−' : '' }}{{ \App\Support\Format::signed(abs($sm['capitalTotal'])) }}</th></tr></tfoot>
                </table>
                <p class="bm-help mt-2 mb-0">A positive client balance is money you owe that client, so it is taken away. A negative one is money the client owes you, so it adds to Capital.</p>
                @if(Route::has('investors.index'))
                <table class="bm-table cm-capital-calc mt-3" data-no-datatable>
                    <tbody>
                        <tr><td><i class="fa-solid fa-sack-dollar" aria-hidden="true"></i> Capital</td><td class="bm-num">{{ $sm['capitalTotal'] < 0 ? '−' : '' }}{{ \App\Support\Format::signed(abs($sm['capitalTotal'])) }}</td></tr>
                        <tr><td><i class="fa-solid fa-hand-holding-dollar" aria-hidden="true"></i> − Investor capital <small class="text-muted">(money investors put in)</small></td><td class="bm-num">{{ \App\Support\Format::signed($sm['investorCapital']) }}</td></tr>
                    </tbody>
                    <tfoot><tr><th>Your own profit / loss</th><th class="bm-num {{ $sm['ownerNet'] < 0 ? 'bm-text-debit' : 'bm-text-credit' }}">{{ $sm['ownerNet'] < 0 ? '−' : '' }}{{ \App\Support\Format::signed(abs($sm['ownerNet'])) }}</th></tr></tfoot>
                </table>
                <p class="bm-help cm-print-keep mt-2 mb-0">Investor profit set aside in the reserve: {{ \App\Support\Format::signed($sm['investorReserve']) }} (kept outside the business until it is paid). Investor profit for {{ now()->format('F') }}: {{ \App\Support\Format::signed($sm['investorMonthProfit']) }}.</p>
                @endif
            </div>
        </section>

        <section class="bm-panel">
            <div class="bm-panel-head bm-c-staff"><span class="bm-card-icon"><i class="fa-solid fa-mobile-screen-button" aria-hidden="true"></i></span><h2>Mobile numbers</h2></div>
            <div class="bm-panel-body">
                @forelse($mobile as $m)
                    <div class="cm-kv-row">
                        <span>@if($m->provider)<span class="bm-tag bm-c-website">{{ $m->provider }}</span> @endif<strong class="bm-mono">{{ $m->number }}</strong>
                            <small class="d-block text-muted">{{ $m->last_date ? 'Balance from '.\Carbon\Carbon::parse($m->last_date)->format('d M Y') : 'No balance entered yet' }}</small></span>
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
            <div class="bm-panel-head bm-c-academic"><span class="bm-card-icon"><i class="fa-solid fa-building-columns" aria-hidden="true"></i></span><h2>Bank accounts</h2></div>
            <div class="bm-panel-body">
                @if($bankAccounts->isEmpty())
                    <p class="bm-empty mb-0">No bank accounts.</p>
                @else
                <div class="bm-table-wrap">
                    <table class="bm-table" data-no-datatable>
                        <thead><tr><th>Account</th><th class="bm-num">Balance</th></tr></thead>
                        <tbody>
                        @foreach($bankAccounts as $b)
                            <tr><td>@if($canBankReport)<a href="{{ route('reports.bankTransaction', ['account_id' => $b->id]) }}"><strong>{{ $b->account_name }}</strong></a>@else<strong>{{ $b->account_name }}</strong>@endif
                                <small class="d-block text-muted">{{ trim(($b->bank_name ?? '').' '.($b->account_number ? '· '.$b->account_number : '')) ?: '—' }}</small></td>
                                <td class="bm-num"><strong class="{{ (float) $b->balance < 0 ? 'bm-text-debit' : '' }}">{{ \App\Support\Format::signed($b->balance ?? 0) }}</strong></td></tr>
                        @endforeach
                        </tbody>
                        <tfoot><tr><th>Total</th><th class="bm-num">{{ \App\Support\Format::signed($sm['totalBank']) }}</th></tr></tfoot>
                    </table>
                </div>
                @endif
            </div>
        </section>

        <section class="bm-panel">
            <div class="bm-panel-head bm-c-result"><span class="bm-card-icon"><i class="fa-solid fa-users" aria-hidden="true"></i></span><h2>Client balances</h2></div>
            <div class="bm-panel-body">
                @if($owedTo->isEmpty() && $owedBy->isEmpty())
                    <p class="bm-empty mb-0">All client balances are settled.</p>
                @else
                <div class="bm-table-wrap">
                    <table class="bm-table" data-no-datatable>
                        <thead><tr><th>Client</th><th class="bm-num">Balance</th></tr></thead>
                        <tbody>
                        @foreach($owedTo->sortByDesc('balance')->concat($owedBy->sortBy('balance')) as $c)
                            <tr><td>@if($canClientReport)<a href="{{ route('reports.clientTransaction', ['client_id' => $c->id]) }}"><strong>{{ $c->client_name }}</strong></a>@else<strong>{{ $c->client_name }}</strong>@endif
                                <small class="d-block text-muted">{{ (float) $c->balance > 0 ? 'you owe the client' : 'the client owes you' }}</small></td>
                                <td class="bm-num"><strong class="{{ (float) $c->balance > 0 ? 'bm-text-debit' : 'bm-text-credit' }}">{{ \App\Support\Format::signed($c->balance) }}</strong></td></tr>
                        @endforeach
                        </tbody>
                        <tfoot>
                            <tr><th>You owe clients</th><th class="bm-num">{{ \App\Support\Format::signed($owedTo->sum('balance')) }}</th></tr>
                            <tr><th>Clients owe you</th><th class="bm-num">{{ \App\Support\Format::signed(abs($owedBy->sum('balance'))) }}</th></tr>
                        </tfoot>
                    </table>
                </div>
                <p class="bm-help mt-2 mb-0">{{ $clients->count() - $owedTo->count() - $owedBy->count() }} settled {{ Str::plural('client', $clients->count() - $owedTo->count() - $owedBy->count()) }} not shown.</p>
                @endif
            </div>
        </section>
    </div>
</div>
@endsection
