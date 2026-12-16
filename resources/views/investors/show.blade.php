@extends('include')
@section('backTitle') {{ $inv->name }} · Investor @endsection
@section('bodyTitleFrist') Investors @endsection
@section('cmBare') 1 @endsection
@section('crumb', $inv->name)
@section('bodyContent')
@php
    $money = fn ($v) => \App\Support\Format::money($v);
    $pct = fn ($v) => \App\Services\InvestorService::pct($v);
    $types = \App\Services\InvestorService::TYPES;
    $typeTag = ['invest' => 'bm-c-finance', 'withdraw' => 'bm-c-result', 'reserve' => 'bm-c-academic', 'payout' => 'bm-c-staff'];
    $current = $months[0] ?? null;
    $activeInvestments = $investments->filter(fn ($i) => $i->capital > 0);
    $invLabel = fn ($i) => \Carbon\Carbon::parse($i->start_date)->format('d M Y').' · ৳ '.$money($i->invested).' · '.$pct($i->profit_percent).'%';
    $invById = $investments->keyBy('id');
    $editInvestment = request()->filled('investment') ? $invById->get((int) request('investment')) : null;
@endphp

<div class="bm-page bm-c-finance">
    @include('partials.page-head', [
        'icon' => 'fa-user-tie', 'title' => $inv->name,
        'subtitle' => trim(($inv->phone ? $inv->phone.' · ' : '').$investments->count().' '.Str::plural('investment', $investments->count()).' · since '.$inv->start_date->format('d M Y').($inv->is_active ? '' : ' · inactive')),
        'actions' => '<a class="bm-btn bm-btn-ghost bm-btn-sm" href="'.route('investors.index').'"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> All investors</a>'
            .' <a class="bm-btn bm-btn-ghost bm-btn-sm" href="'.route('investors.show', ['id' => $inv->id, 'edit' => 1]).'"><i class="fa-solid fa-pen" aria-hidden="true"></i> Edit</a>'
            .' <button type="button" class="bm-btn bm-btn-ghost bm-btn-sm" onclick="window.print()"><i class="fa-solid fa-print" aria-hidden="true"></i> Print</button>',
    ])

    @include('partials.flash')
    @section('printTitle', 'Investor Statement')
    @section('printSubtitle', $inv->name.($inv->phone ? ' ('.$inv->phone.')' : '').' · Investor since '.$inv->start_date->format('d M Y'))

    <div class="bm-kpis">
        <div class="bm-kpi bm-c-finance bm-kpi-strong"><span class="bm-kpi-icon"><i class="fa-solid fa-sack-dollar" aria-hidden="true"></i></span>
            <div class="bm-kpi-body"><span class="bm-kpi-label">Capital</span><span class="bm-kpi-value">{{ \App\Support\Format::signed($capital) }}</span><span class="bm-kpi-hint">{{ $activeInvestments->count() }} running {{ Str::plural('investment', $activeInvestments->count()) }}</span></div></div>
        <div class="bm-kpi bm-c-result"><span class="bm-kpi-icon"><i class="fa-solid fa-percent" aria-hidden="true"></i></span>
            <div class="bm-kpi-body"><span class="bm-kpi-label">Monthly profit</span><span class="bm-kpi-value">{{ \App\Support\Format::signed($investments->sum('monthly_profit')) }}</span><span class="bm-kpi-hint">sum of every investment</span></div></div>
        <div class="bm-kpi bm-c-academic"><span class="bm-kpi-icon"><i class="fa-solid fa-vault" aria-hidden="true"></i></span>
            <div class="bm-kpi-body"><span class="bm-kpi-label">In reserve (to pay)</span><span class="bm-kpi-value">{{ \App\Support\Format::signed($reserveHeld) }}</span><span class="bm-kpi-hint">set aside, not paid yet</span></div></div>
        <div class="bm-kpi bm-c-staff"><span class="bm-kpi-icon"><i class="fa-solid fa-hand-holding-dollar" aria-hidden="true"></i></span>
            <div class="bm-kpi-body"><span class="bm-kpi-label">Profit paid</span><span class="bm-kpi-value">{{ \App\Support\Format::signed($totalPaid) }}</span><span class="bm-kpi-hint">all time</span></div></div>
    </div>

    <div class="bm-layout bm-layout-exp">
        <section class="bm-panel">
            <div class="bm-panel-head bm-c-finance"><span class="bm-card-icon"><i class="fa-solid fa-layer-group" aria-hidden="true"></i></span><h2>Investments</h2></div>
            <div class="bm-panel-body">
                @if($investments->isEmpty())
                    <p class="bm-empty mb-0">No investments yet. Add the first one with the form.</p>
                @else
                <div class="bm-table-wrap">
                    <table class="bm-table" data-no-datatable>
                        <thead><tr><th>Date</th><th class="bm-num">Invested</th><th class="bm-num">Capital now</th><th class="bm-num">Yearly %</th><th class="bm-num">Monthly profit</th><th>Next profit</th><th class="bm-actions"><span class="visually-hidden">Actions</span></th></tr></thead>
                        <tbody>
                        @foreach($investments as $i)
                            <tr @if($editInvestment && $editInvestment->id === $i->id) class="cm-row-active" @endif>
                                <td class="text-nowrap">{{ \Carbon\Carbon::parse($i->start_date)->format('d M Y') }}
                                    @if($i->note)<small class="d-block text-muted">{{ $i->note }}</small>@endif
                                    @if($i->capital <= 0)<span class="bm-tag bm-c-system">Returned</span>@endif</td>
                                <td class="bm-num">{{ \App\Support\Format::signed($i->invested) }}</td>
                                <td class="bm-num">{{ \App\Support\Format::signed($i->capital) }}</td>
                                <td class="bm-num">{{ $pct($i->profit_percent) }}%</td>
                                <td class="bm-num"><strong>{{ \App\Support\Format::signed($i->monthly_profit) }}</strong></td>
                                <td class="text-nowrap">@if($i->capital > 0){{ \Carbon\Carbon::parse($i->next_due)->format('d M Y') }}<small class="d-block text-muted">{{ $i->months_done }} {{ Str::plural('month', $i->months_done) }} done</small>@else — @endif</td>
                                <td><div class="bm-actions">
                                    <a href="{{ route('investors.show', ['id' => $inv->id, 'investment' => $i->id]) }}" class="bm-icon-btn" title="Change % or note" aria-label="Change investment"><i class="fa-solid fa-pen" aria-hidden="true"></i></a>
                                    @unless($i->has_reserve)
                                    <form method="POST" action="{{ route('investors.investments.delete', $i->id) }}" data-confirm-delete data-confirm-message="Delete this investment of {{ \App\Support\Format::signed($i->invested) }} and its records?">@csrf @method('DELETE')
                                        <button type="submit" class="bm-icon-btn bm-icon-btn-danger" title="Delete" aria-label="Delete investment"><i class="fa-solid fa-trash" aria-hidden="true"></i></button></form>
                                    @endunless
                                </div></td>
                            </tr>
                        @endforeach
                        </tbody>
                        <tfoot><tr><th>Total</th><th class="bm-num">{{ \App\Support\Format::signed($investments->sum('invested')) }}</th><th class="bm-num">{{ \App\Support\Format::signed($capital) }}</th><th></th><th class="bm-num">{{ \App\Support\Format::signed($investments->sum('monthly_profit')) }}</th><th></th><th></th></tr></tfoot>
                    </table>
                </div>
                <p class="bm-help mt-2 mb-0">Each investment earns its own profit: capital × its yearly % ÷ 12 for every full month counted from its own date (given on 10 Nov → first month done on 10 Dec).</p>
                @endif
            </div>
        </section>

        <section class="bm-panel">
            @if($editing)
                <div class="bm-panel-head bm-c-result"><span class="bm-card-icon"><i class="fa-solid fa-pen" aria-hidden="true"></i></span><h2>Edit investor</h2></div>
                <form class="bm-panel-body bm-form" method="POST" action="{{ route('investors.update', $inv->id) }}">
                    @csrf
                    @include('investors.partials.profile-fields', ['inv' => $inv])
                    <div class="d-flex flex-wrap gap-2">
                        <button type="submit" class="bm-btn bm-btn-primary"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Save</button>
                        <a href="{{ route('investors.show', $inv->id) }}" class="bm-btn bm-btn-ghost">Cancel</a>
                    </div>
                </form>
                @if($entries->isEmpty())
                <form method="POST" action="{{ route('investors.destroy', $inv->id) }}" class="bm-panel-foot" data-confirm-delete data-confirm-message="Delete investor {{ $inv->name }}?">@csrf @method('DELETE')
                    <button type="submit" class="bm-btn bm-btn-ghost bm-btn-sm cm-btn-danger"><i class="fa-solid fa-trash" aria-hidden="true"></i> Delete investor</button>
                </form>
                @endif
            @elseif($editInvestment)
                <div class="bm-panel-head bm-c-result"><span class="bm-card-icon"><i class="fa-solid fa-pen" aria-hidden="true"></i></span><h2>Investment of {{ \Carbon\Carbon::parse($editInvestment->start_date)->format('d M Y') }}</h2></div>
                <form class="bm-panel-body bm-form" method="POST" action="{{ route('investors.investments.update', $editInvestment->id) }}">
                    @csrf
                    <div>
                        <label class="bm-label" for="profit_percent">Yearly profit (%)</label>
                        <input type="number" step="0.001" min="0" max="100" class="form-control" id="profit_percent" name="profit_percent" value="{{ old('profit_percent', $pct($editInvestment->profit_percent)) }}" required>
                        <small class="bm-help">Months already moved to the reserve keep their amount.</small>
                    </div>
                    <div>
                        <label class="bm-label" for="note">Note <small>optional</small></label>
                        <input type="text" class="form-control" id="note" name="note" value="{{ old('note', $editInvestment->note) }}" maxlength="255">
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        <button type="submit" class="bm-btn bm-btn-primary"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Save</button>
                        <a href="{{ route('investors.show', $inv->id) }}" class="bm-btn bm-btn-ghost">Cancel</a>
                    </div>
                </form>
            @else
                <div class="bm-panel-head bm-c-finance"><span class="bm-card-icon"><i class="fa-solid fa-plus" aria-hidden="true"></i></span><h2>New investment</h2></div>
                <form class="bm-panel-body bm-form" method="POST" action="{{ route('investors.investments.add', $inv->id) }}">
                    @csrf
                    <div class="bm-form-row">
                        <div>
                            <label class="bm-label" for="inv_amount">Amount</label>
                            <div class="bm-money"><span>৳</span><input type="number" step="0.01" min="0.01" inputmode="decimal" id="inv_amount" name="amount" value="{{ old('amount') }}" placeholder="0" required></div>
                        </div>
                        <div>
                            <label class="bm-label" for="inv_pct">Yearly %</label>
                            <input type="number" step="0.001" min="0" max="100" class="form-control" id="inv_pct" name="profit_percent" value="{{ old('profit_percent', $pct($inv->profit_percent)) }}" required>
                        </div>
                    </div>
                    <div class="bm-form-row">
                        <div>
                            <label class="bm-label" for="inv_date">Date</label>
                            <input type="date" class="form-control" id="inv_date" name="date" value="{{ old('date', now()->toDateString()) }}" required>
                        </div>
                        <div>
                            <label class="bm-label" for="inv_note">Note <small>optional</small></label>
                            <input type="text" class="form-control" id="inv_note" name="note" value="{{ old('note') }}" maxlength="255">
                        </div>
                    </div>
                    <p class="bm-help mb-0">Kept separately from earlier investments, with its own %.</p>
                    <button type="submit" class="bm-btn bm-btn-primary"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Add investment</button>
                </form>

                <div class="bm-panel-head bm-c-staff"><span class="bm-card-icon"><i class="fa-solid fa-right-from-bracket" aria-hidden="true"></i></span><h2>Return capital / pay profit</h2></div>
                <form class="bm-panel-body bm-form" method="POST" action="{{ route('investors.entries.add', $inv->id) }}">
                    @csrf
                    <div>
                        <label class="bm-label" for="type">What happened</label>
                        <select class="form-select" id="type" name="type" required>
                            <option value="payout" @selected(old('type', 'payout') === 'payout')>Profit paid from reserve ({{ \App\Support\Format::signed($reserveHeld) }} in reserve)</option>
                            <option value="withdraw" @selected(old('type') === 'withdraw')>Capital returned</option>
                        </select>
                    </div>
                    <div>
                        <label class="bm-label" for="investment_id">From investment <small>for capital returned</small></label>
                        <select class="form-select" id="investment_id" name="investment_id">
                            <option value="">—</option>
                            @foreach($activeInvestments as $i)
                                <option value="{{ $i->id }}" @selected((string) old('investment_id') === (string) $i->id)>{{ $invLabel($i) }} (now {{ \App\Support\Format::signed($i->capital) }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="bm-form-row">
                        <div>
                            <label class="bm-label" for="amount">Amount</label>
                            <div class="bm-money"><span>৳</span><input type="number" step="0.01" min="0.01" inputmode="decimal" id="amount" name="amount" value="{{ old('amount') }}" placeholder="0" required></div>
                        </div>
                        <div>
                            <label class="bm-label" for="date">Date</label>
                            <input type="date" class="form-control" id="date" name="date" value="{{ old('date', now()->toDateString()) }}" required>
                        </div>
                    </div>
                    <div>
                        <label class="bm-label" for="description">Note <small>optional</small></label>
                        <input type="text" class="form-control" id="description" name="description" value="{{ old('description') }}" maxlength="255">
                    </div>
                    <button type="submit" class="bm-btn bm-btn-primary"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Save</button>
                </form>
            @endif
        </section>
    </div>

    <section class="bm-panel">
        <div class="bm-panel-head bm-c-result"><span class="bm-card-icon"><i class="fa-solid fa-calendar-days" aria-hidden="true"></i></span><h2>Monthly profit</h2></div>
        <div class="bm-panel-body">
            @if(empty($months))
                <p class="bm-empty mb-0">No investments yet.</p>
            @else
            <div class="bm-table-wrap">
                <table class="bm-table" data-no-datatable>
                    <thead><tr><th>Month</th><th class="bm-num">Capital</th><th>From investments</th><th class="bm-num">Profit</th><th>Reserve</th></tr></thead>
                    <tbody>
                    @foreach($months as $m)
                        <tr>
                            <td class="text-nowrap">{{ $m['label'] }} @if($m['running'])<small class="text-muted">(running)</small>@endif</td>
                            <td class="bm-num">{{ \App\Support\Format::signed($m['capital']) }}</td>
                            <td><small class="text-muted">
                                @foreach($m['lines'] as $l)
                                    @php($src = $invById->get($l['investment_id']))
                                    <span class="d-block">{{ \Carbon\Carbon::parse($l['period_from'])->format('d M') }} – {{ \Carbon\Carbon::parse($l['period_to'])->format('d M') }}: {{ \App\Support\Format::signed($l['capital']) }} × {{ $pct($l['percent']) }}% ÷ 12 = {{ \App\Support\Format::signed($l['profit']) }}@if(!$l['due'] && !in_array($l['investment_id'], $m['done_ids'], true)) <em>(due {{ \Carbon\Carbon::parse($l['period_to'])->format('d M') }})</em>@endif</span>
                                @endforeach
                            </small></td>
                            <td class="bm-num"><strong>{{ \App\Support\Format::signed($m['profit']) }}</strong></td>
                            <td>
                                @if($m['reserved'] > 0 && $m['pending'] <= 0)
                                    <span class="bm-tag bm-c-finance"><i class="fa-solid fa-check" aria-hidden="true"></i> {{ \App\Support\Format::signed($m['reserved']) }} set aside</span>
                                    @if($m['upcoming'] > 0)<small class="d-block text-muted">{{ \App\Support\Format::signed($m['upcoming']) }} not due yet</small>@endif
                                @elseif($m['pending'] > 0)
                                    @if($m['reserved'] > 0)<small class="d-block text-muted">{{ \App\Support\Format::signed($m['reserved']) }} already set aside</small>@endif
                                    <form method="POST" action="{{ route('investors.reserve', $inv->id) }}" class="d-inline">@csrf
                                        <input type="hidden" name="month" value="{{ $m['month'] }}">
                                        <button type="submit" class="bm-btn bm-btn-ghost bm-btn-sm"><i class="fa-solid fa-vault" aria-hidden="true"></i> Move {{ \App\Support\Format::signed($m['pending']) }} to reserve</button>
                                    </form>
                                    @if($m['upcoming'] > 0)<small class="d-block text-muted">{{ \App\Support\Format::signed($m['upcoming']) }} not due yet</small>@endif
                                @elseif($m['upcoming'] > 0)
                                    <span class="text-muted small">{{ \App\Support\Format::signed($m['upcoming']) }} not due yet</span>
                                @else
                                    <span class="text-muted small">No profit</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <p class="bm-help mt-2 mb-0">A month's profit is listed under the calendar month in which that month completes, and can be moved to the reserve from that date. Pay from the reserve every 3 months.</p>
            @endif
        </div>
    </section>

    <section class="bm-panel">
        <div class="bm-panel-head bm-c-academic"><span class="bm-card-icon"><i class="fa-solid fa-book" aria-hidden="true"></i></span><h2>Statement</h2></div>
        <div class="bm-panel-body">
            @if($entries->isEmpty())
                <p class="bm-empty mb-0">No money records yet.</p>
            @else
            <div class="bm-table-wrap">
                <table class="bm-table" data-no-datatable>
                    <thead><tr><th>Date</th><th>Type</th><th>Investment</th><th>Note</th><th class="bm-num">Amount</th><th class="bm-actions"><span class="visually-hidden">Actions</span></th></tr></thead>
                    <tbody>
                    @foreach($entries as $e)
                        @php($src = $e->investment_id ? $invById->get($e->investment_id) : null)
                        <tr>
                            <td class="text-nowrap">{{ \Carbon\Carbon::parse($e->date)->format('d M Y') }}</td>
                            <td><span class="bm-tag {{ $typeTag[$e->type] ?? '' }}">{{ $types[$e->type] ?? $e->type }}</span></td>
                            <td class="text-nowrap">{{ $src ? \Carbon\Carbon::parse($src->start_date)->format('d M Y').' · '.$pct($src->profit_percent).'%' : '—' }}</td>
                            <td>{{ $e->description }}</td>
                            <td class="bm-num {{ in_array($e->type, ['invest', 'reserve'], true) ? 'bm-text-credit' : 'bm-text-debit' }}">{{ \App\Support\Format::signed($e->amount) }}</td>
                            <td><div class="bm-actions">
                                @unless($e->type === 'invest' && $e->investment_id)
                                <form method="POST" action="{{ route('investors.entries.delete', $e->id) }}" data-confirm-delete data-confirm-message="Delete this record?">@csrf @method('DELETE')
                                    <button type="submit" class="bm-icon-btn bm-icon-btn-danger" title="Delete" aria-label="Delete record"><i class="fa-solid fa-trash" aria-hidden="true"></i></button></form>
                                @endunless
                            </div></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @endif
        </div>
    </section>
</div>
@endsection
