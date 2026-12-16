@extends('include')
@section('backTitle') Home @endsection
@section('bodyContent')
@php
    $money = fn ($v) => \App\Support\Format::money($v);
    $bn = fn ($v) => number_format((int) $v);
@endphp

@if(session()->has('success'))
    <div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> <span>{{ session()->get('success') }}</span></div>
@endif
@if(session()->has('error'))
    <div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> <span>{{ session()->get('error') }}</span></div>
@endif

<div class="bm-home">
    {{-- Quick access --}}
    @if(!empty($quickAccess))
    <section class="bm-section" aria-labelledby="quick-title">
        <div class="bm-section-heading bm-c-student">
            <span class="bm-section-icon"><i class="fa-solid fa-bolt" aria-hidden="true"></i></span>
            <h2 id="quick-title">Quick access</h2>
        </div>
        <nav class="bm-tile-grid bm-tile-grid-quick" aria-label="Quick access" @if(count($quickAccess) <= 10) style="--cols: {{ count($quickAccess) }}; --half: {{ (int) ceil(count($quickAccess) / 2) }}" @endif>
            @foreach($quickAccess as $item)
                <a class="bm-tile bm-c-{{ $item['palette'] }}" href="{{ route($item['route']) }}">
                    <span class="bm-tile-icon"><i class="fa-solid {{ $item['icon'] }}" aria-hidden="true"></i></span>
                    <span class="bm-tile-name">{{ $item['label'] }}</span>
                    <span class="bm-tile-hint">{{ $item['hint'] }}</span>
                </a>
            @endforeach
        </nav>
    </section>
    @endif

    {{-- Modules --}}
    <section class="bm-section" aria-labelledby="modules-title">
        <div class="bm-section-heading bm-c-academic">
            <span class="bm-section-icon"><i class="fa-solid fa-layer-group" aria-hidden="true"></i></span>
            <h2 id="modules-title">Modules</h2>
        </div>
        <div class="bm-tile-grid bm-tile-grid-modules" @if(count($modules) <= 8) style="--cols: {{ count($modules) }}; --half: {{ (int) ceil(count($modules) / 2) }}" @endif>
            @foreach($modules as $module)
                <a class="bm-tile bm-tile-module bm-c-{{ $module['palette'] }}" href="{{ route('module', $module['slug']) }}">
                    <span class="bm-tile-icon bm-tile-icon-solid"><i class="fa-solid {{ $module['icon'] }}" aria-hidden="true"></i></span>
                    <span class="bm-tile-name">{{ $module['label'] }}</span>
                    <span class="bm-count">{{ count($module['items']) }} {{ count($module['items']) === 1 ? 'menu' : 'menus' }}</span>
                </a>
            @endforeach
        </div>
    </section>

    @if(!$stats)
        <div class="bm-banner bm-c-result">
            <i class="fa-solid fa-store" aria-hidden="true"></i>
            <div><strong>No business selected</strong><a href="{{ route('business.index') }}">Select or create a business</a> to see its figures here.</div>
        </div>
    @else
    {{-- Summary --}}
    <section class="bm-section" aria-labelledby="overview-title">
        <h2 class="bm-subheading" id="overview-title">Today's summary <small>this business</small></h2>
        <div class="bm-overview">
            @if($canMoney)
            <div class="bm-stat bm-c-finance">
                <span class="bm-stat-icon"><i class="fa-solid fa-scale-balanced" aria-hidden="true"></i></span>
                <span class="bm-stat-label">Total capital</span>
                <span class="bm-stat-value">{{ \App\Support\Format::signed($stats['capitalTotal']) }}</span>
                <span class="bm-stat-hint">Bank + mobile + cash − client payables</span>
            </div>
            <div class="bm-stat bm-c-academic">
                <span class="bm-stat-icon"><i class="fa-solid fa-building-columns" aria-hidden="true"></i></span>
                <span class="bm-stat-label">Bank balance</span>
                <span class="bm-stat-value">{{ \App\Support\Format::signed($stats['totalBank']) }}</span>
                <span class="bm-stat-hint">All accounts</span>
            </div>
            <div class="bm-stat bm-c-staff">
                <span class="bm-stat-icon"><i class="fa-solid fa-mobile-screen-button" aria-hidden="true"></i></span>
                <span class="bm-stat-label">Mobile balance</span>
                <span class="bm-stat-value">{{ \App\Support\Format::signed($stats['totalMobileBalance']) }}</span>
                <span class="bm-stat-hint">Today's profit {{ \App\Support\Format::signed($stats['totalMobileProfit']) }}</span>
            </div>
            <div class="bm-stat bm-c-attendance">
                <span class="bm-stat-icon"><i class="fa-solid fa-wallet" aria-hidden="true"></i></span>
                <span class="bm-stat-label">Cash in hand</span>
                <span class="bm-stat-value">{{ \App\Support\Format::signed($stats['totalCash']) }}</span>
                <span class="bm-stat-hint">{{ config('cashmanager.capital_cash_mode') === 'today' ? 'Today\'s records' : 'All records up to today' }}</span>
            </div>
            @endif
            <div class="bm-stat bm-c-result">
                <span class="bm-stat-icon"><i class="fa-solid fa-arrow-up" aria-hidden="true"></i></span>
                <span class="bm-stat-label">Owed to clients</span>
                <span class="bm-stat-value bm-text-debit">{{ \App\Support\Format::signed($stats['weOwe']) }}</span>
                <span class="bm-stat-hint">{{ $bn($stats['weOweCount']) }} {{ \Illuminate\Support\Str::plural('client', $stats['weOweCount']) }}</span>
            </div>
            <div class="bm-stat bm-c-student">
                <span class="bm-stat-icon"><i class="fa-solid fa-arrow-down" aria-hidden="true"></i></span>
                <span class="bm-stat-label">Owed by clients</span>
                <span class="bm-stat-value bm-text-credit">{{ \App\Support\Format::signed($stats['theyOwe']) }}</span>
                <span class="bm-stat-hint">{{ $bn($stats['theyOweCount']) }} {{ \Illuminate\Support\Str::plural('client', $stats['theyOweCount']) }}</span>
            </div>
        </div>
    </section>

    {{-- At a glance --}}
    <section class="bm-section" aria-labelledby="glance-title">
        <h2 class="bm-subheading" id="glance-title">At a glance</h2>
        <div class="bm-glance">
            @if($canTxns)
            <div class="bm-card bm-glance-main bm-c-finance">
                <div class="bm-card-head">
                    <span class="bm-card-icon"><i class="fa-solid fa-chart-column" aria-hidden="true"></i></span>
                    <h3>Credit &amp; debit, last 14 days</h3>
                    @if(Route::has('reports.clientTransaction') && \App\Support\ModuleRegistry::canOpen(auth()->user(), 'reports.client'))<a href="{{ route('reports.clientTransaction') }}">Report</a>@endif
                </div>
                <div class="bm-legend">
                    <span><i class="bm-swatch bm-swatch-credit"></i>Credit</span>
                    <span><i class="bm-swatch bm-swatch-debit"></i>Debit</span>
                    <span class="ms-auto">Today: credit {{ \App\Support\Format::signed($stats['todayCredit']) }} · debit {{ \App\Support\Format::signed($stats['todayDebit']) }} · {{ $bn($stats['todayCount']) }} {{ \Illuminate\Support\Str::plural('transaction', $stats['todayCount']) }}</span>
                </div>
                @if(collect($daily)->sum(fn ($d) => $d['credit'] + $d['debit']) > 0)
                    <div class="bm-bars" role="img" aria-label="Daily credit and debit chart">
                        @foreach($daily as $row)
                            <div class="bm-bar-group" title="{{ $row['date'] }} — credit {{ $money($row['credit']) }}, debit {{ $money($row['debit']) }}">
                                <div class="bm-bar-pair">
                                    <span class="bm-bar bm-bar-credit" style="height: {{ max($row['creditPct'], $row['credit'] > 0 ? 3 : 0) }}%"></span>
                                    <span class="bm-bar bm-bar-debit" style="height: {{ max($row['debitPct'], $row['debit'] > 0 ? 3 : 0) }}%"></span>
                                </div>
                                <span class="bm-bar-label">{{ $row['label'] }}</span>
                            </div>
                        @endforeach
                    </div>
                @else
                    <p class="bm-empty">No transactions in the last 14 days</p>
                @endif
            </div>
            @endif

            <div class="bm-card bm-glance-side bm-c-result">
                <div class="bm-card-head">
                    <span class="bm-card-icon"><i class="fa-solid fa-bell" aria-hidden="true"></i></span>
                    <h3>Needs attention</h3>
                </div>
                @if(!empty($attention))
                    <ul class="bm-list">
                        @foreach($attention as $item)
                            <li class="bm-c-{{ $item['palette'] }}">
                                <a href="{{ route($item['route']) }}">
                                    <span class="bm-list-icon"><i class="fa-solid {{ $item['icon'] }}" aria-hidden="true"></i></span>
                                    <span class="bm-list-text">{{ $item['label'] }}</span>
                                    @if($item['count'] !== null)<strong class="bm-list-count">{{ $bn($item['count']) }}</strong>@endif
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @else
                    <p class="bm-empty"><i class="fa-solid fa-circle-check" aria-hidden="true"></i> All good</p>
                @endif

                @if($canTxns)
                <div class="bm-latest">
                    <h4>Latest transactions</h4>
                    @forelse($latest as $txn)
                        @php($isCredit = strtolower((string) $txn->type) === 'credit')
                        <div class="bm-latest-row">
                            <span class="bm-dot {{ $isCredit ? 'bm-dot-credit' : 'bm-dot-debit' }}" aria-hidden="true"></span>
                            <span class="bm-latest-text">
                                {{ $txn->client_name ?: ($isCredit ? 'Credit' : 'Debit') }}
                                <small>· {{ $txn->date ? \Carbon\Carbon::parse($txn->date)->format('d M') : '' }}</small>
                            </span>
                            <strong class="{{ $isCredit ? 'bm-text-credit' : 'bm-text-debit' }}">{{ $money($txn->amount) }}</strong>
                        </div>
                    @empty
                        <p class="bm-empty">No transactions yet</p>
                    @endforelse
                </div>
                @endif
            </div>
        </div>
    </section>
    @endif
</div>
@endsection
