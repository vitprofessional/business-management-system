@extends('include')
@section('backTitle') Clients @endsection
@section('bodyTitleFrist') Clients @endsection
@section('cmBare') 1 @endsection
@section('bodyContent')
@php
    $money = fn ($v) => \App\Support\Format::money($v);
    $editing = isset($editClient);
    $canTxn = \App\Support\ModuleRegistry::canOpen(auth()->user(), 'transactions.create');
    $canReport = \App\Support\ModuleRegistry::canOpen(auth()->user(), 'reports.client');
@endphp

<div class="bm-page bm-c-academic">
    @include('partials.page-head', [
        'icon' => 'fa-address-book', 'title' => 'Clients',
        'subtitle' => 'Everyone you trade with, and how much is owed each way.',
        'actions' => $editing ? '<a class="bm-btn bm-btn-ghost bm-btn-sm" href="'.route('clientCreation').'"><i class="fa-solid fa-plus" aria-hidden="true"></i> New client</a>' : '',
    ])

    @include('partials.flash')

    <div class="bm-kpis">
        <div class="bm-kpi bm-c-academic"><span class="bm-kpi-icon"><i class="fa-solid fa-users" aria-hidden="true"></i></span>
            <div class="bm-kpi-body"><span class="bm-kpi-label">Clients</span><span class="bm-kpi-value">{{ number_format($stats['count']) }}</span><span class="bm-kpi-hint">in this business</span></div></div>
        <div class="bm-kpi bm-c-result"><span class="bm-kpi-icon"><i class="fa-solid fa-arrow-up" aria-hidden="true"></i></span>
            <div class="bm-kpi-body"><span class="bm-kpi-label">Owed to clients</span><span class="bm-kpi-value bm-text-debit">{{ \App\Support\Format::signed($stats['weOwe']) }}</span><span class="bm-kpi-hint">{{ $stats['weOweCount'] }} {{ Str::plural('client', $stats['weOweCount']) }} · positive balance</span></div></div>
        <div class="bm-kpi bm-c-student"><span class="bm-kpi-icon"><i class="fa-solid fa-arrow-down" aria-hidden="true"></i></span>
            <div class="bm-kpi-body"><span class="bm-kpi-label">Owed by clients</span><span class="bm-kpi-value bm-text-credit">{{ \App\Support\Format::signed($stats['theyOwe']) }}</span><span class="bm-kpi-hint">{{ $stats['theyOweCount'] }} {{ Str::plural('client', $stats['theyOweCount']) }} · negative balance</span></div></div>
    </div>

    <div class="bm-layout bm-layout-exp">
        {{-- List --}}
        <section class="bm-panel">
            <div class="bm-panel-head bm-c-academic">
                <span class="bm-card-icon"><i class="fa-solid fa-list" aria-hidden="true"></i></span>
                <h2>Client list</h2>
            </div>
            <div class="bm-panel-body">
                <div class="cm-list-tools" data-cm-filter>
                    <div class="cm-search"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                        <input type="search" class="form-control" placeholder="Search name, phone or email" data-cm-search aria-label="Search clients"></div>
                    <div class="bm-chip-row mt-0">
                        <button type="button" class="bm-pill-link is-on" data-cm-chip="all">All</button>
                        <button type="button" class="bm-pill-link" data-cm-chip="pos">Owed to clients</button>
                        <button type="button" class="bm-pill-link" data-cm-chip="neg">Owed by clients</button>
                        <button type="button" class="bm-pill-link" data-cm-chip="zero">Settled</button>
                    </div>
                </div>

                @if($clients->isEmpty())
                    <div class="bm-empty-state"><i class="fa-solid fa-address-book" aria-hidden="true"></i> No clients yet. Add your first client using the form.</div>
                @else
                <form id="client-bulk-form" method="POST" action="{{ route('clients.bulkDelete') }}" data-confirm-delete data-confirm-message="Delete the selected clients? Clients with transactions are kept.">@csrf</form>
                <div class="bm-table-wrap">
                    <table class="bm-table" data-no-datatable data-cm-table>
                        <thead><tr>
                            <th style="width:36px"><input type="checkbox" class="form-check-input" data-cm-all aria-label="Select all"></th>
                            <th>Client</th><th>Phone</th><th class="bm-num">Balance</th><th>Last transaction</th><th class="bm-actions"><span class="visually-hidden">Actions</span></th>
                        </tr></thead>
                        <tbody>
                        @foreach($clients as $c)
                            @php($bal = (float) $c->balance)
                            <tr data-cm-row data-cm-kind="{{ $bal > 0 ? 'pos' : ($bal < 0 ? 'neg' : 'zero') }}" data-cm-text="{{ Str::lower($c->client_name.' '.$c->client_phone.' '.$c->client_email) }}" @if($editing && $editClient->id === $c->id) class="cm-row-active" @endif>
                                <td><input type="checkbox" name="ids[]" value="{{ $c->id }}" class="form-check-input" form="client-bulk-form" data-cm-check aria-label="Select {{ $c->client_name }}"></td>
                                <td><strong>{{ $c->client_name }}</strong>@if($c->client_email)<small class="d-block text-muted">{{ $c->client_email }}</small>@endif</td>
                                <td class="bm-mono">{{ $c->client_phone ?: '—' }}</td>
                                <td class="bm-num">
                                    <strong class="{{ $bal > 0 ? 'bm-text-debit' : ($bal < 0 ? 'bm-text-credit' : '') }}">{{ \App\Support\Format::signed(abs($bal)) }}</strong>
                                    <small class="d-block text-muted">{{ $bal > 0 ? 'owed to client' : ($bal < 0 ? 'owed by client' : 'settled') }}</small>
                                </td>
                                <td class="text-nowrap">{{ $c->last_date ? \Carbon\Carbon::parse($c->last_date)->format('d M Y') : '—' }}@if($c->txn_count)<small class="d-block text-muted">{{ $c->txn_count }} {{ Str::plural('transaction', $c->txn_count) }}</small>@endif</td>
                                <td>
                                    <div class="bm-actions">
                                        @if($canTxn && Route::has('transactionCreation'))<a href="{{ route('transactionCreation', ['client' => $c->id]) }}" class="bm-icon-btn" title="Add transaction" aria-label="Add transaction for {{ $c->client_name }}"><i class="fa-solid fa-plus" aria-hidden="true"></i></a>@endif
                                        @if($canReport && Route::has('reports.clientTransaction'))<a href="{{ route('reports.clientTransaction', ['client_id' => $c->id]) }}" class="bm-icon-btn" title="Statement" aria-label="Statement for {{ $c->client_name }}"><i class="fa-solid fa-file-invoice" aria-hidden="true"></i></a>@endif
                                        <a href="{{ route('clientEdit', ['id' => $c->id]) }}" class="bm-icon-btn" title="Edit" aria-label="Edit {{ $c->client_name }}"><i class="fa-solid fa-pen" aria-hidden="true"></i></a>
                                        @if(!$c->txn_count)
                                        <form method="POST" action="{{ route('deleteClient', ['id' => $c->id]) }}" data-confirm-delete data-confirm-message="Delete {{ $c->client_name }}?">@csrf @method('DELETE')
                                            <button type="submit" class="bm-icon-btn bm-icon-btn-danger" title="Delete" aria-label="Delete {{ $c->client_name }}"><i class="fa-solid fa-trash" aria-hidden="true"></i></button></form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="bm-empty" data-cm-none hidden>No client matches this search.</p>
                @endif
            </div>
            @if($clients->isNotEmpty())
            <div class="bm-panel-foot">
                <button type="submit" form="client-bulk-form" class="bm-btn bm-btn-ghost bm-btn-sm cm-btn-danger" data-cm-bulk disabled><i class="fa-solid fa-trash" aria-hidden="true"></i> Delete selected</button>
                <span class="text-muted small">Clients with transactions can't be deleted.</span>
            </div>
            @endif
        </section>

        {{-- Add / edit form --}}
        <section class="bm-panel" id="client-form">
            <div class="bm-panel-head {{ $editing ? 'bm-c-result' : 'bm-c-finance' }}">
                <span class="bm-card-icon"><i class="fa-solid {{ $editing ? 'fa-pen' : 'fa-user-plus' }}" aria-hidden="true"></i></span>
                <h2>{{ $editing ? 'Edit client' : 'Add client' }}</h2>
            </div>
            <form class="bm-panel-body bm-form" method="POST" action="{{ $editing ? route('updateClient') : route('saveClient') }}">
                @csrf
                @if($editing)<input type="hidden" name="itemId" value="{{ $editClient->id }}">@endif
                <div>
                    <label class="bm-label" for="fullName">Full name</label>
                    <input type="text" class="form-control" id="fullName" name="fullName" value="{{ old('fullName', $editClient->client_name ?? '') }}" required maxlength="255" @if(!$editing) autofocus @endif>
                </div>
                <div class="bm-form-row">
                    <div>
                        <label class="bm-label" for="mobileNo">Mobile <small>optional</small></label>
                        <input type="tel" class="form-control" id="mobileNo" name="mobileNo" value="{{ old('mobileNo', $editClient->client_phone ?? '') }}" maxlength="50" placeholder="01XXXXXXXXX">
                    </div>
                    <div>
                        <label class="bm-label" for="email">Email <small>optional</small></label>
                        <input type="email" class="form-control" id="email" name="email" value="{{ old('email', $editClient->client_email ?? '') }}" maxlength="255">
                    </div>
                </div>
                <div class="bm-form-row">
                    <div>
                        <label class="bm-label" for="clientOpBalance">Opening balance</label>
                        <div class="bm-money"><span>৳</span><input type="number" step="0.01" inputmode="decimal" id="clientOpBalance" name="clientOpBalance" value="{{ old('clientOpBalance', $editing ? (float) $editClient->opening_balance : 0) }}" required></div>
                    </div>
                    <div>
                        <label class="bm-label" for="registerDate">Registered on</label>
                        <input type="date" class="form-control" id="registerDate" name="registerDate" value="{{ old('registerDate', $editing && $editClient->client_regDate ? \Carbon\Carbon::parse($editClient->client_regDate)->toDateString() : now()->toDateString()) }}" required>
                    </div>
                </div>
                <p class="bm-help mb-0">Positive opening balance = you owe the client. Negative = the client owes you.
                    @if($editing)<br>Current balance: <strong>{{ \App\Support\Format::signed($editBalance) }}</strong> (opening balance + transactions).@endif</p>
                <div class="d-flex flex-wrap gap-2">
                    <button type="submit" class="bm-btn bm-btn-primary"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> {{ $editing ? 'Save changes' : 'Add client' }}</button>
                    @if($editing)<a href="{{ route('clientCreation') }}" class="bm-btn bm-btn-ghost">Cancel</a>@endif
                </div>
            </form>
        </section>
    </div>
</div>
@endsection
