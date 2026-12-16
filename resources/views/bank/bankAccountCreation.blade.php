@extends('include')
@section('backTitle') Bank Accounts @endsection
@section('bodyTitleFrist') Bank Accounts @endsection
@section('cmBare') 1 @endsection
@section('bodyContent')
@php
    $money = fn ($v) => \App\Support\Format::money($v);
    $editing = isset($editAccount);
    $total = (float) $accounts->sum('balance');
    $canTxn = \App\Support\ModuleRegistry::canOpen(auth()->user(), 'bank.transactions.create');
    $canReport = \App\Support\ModuleRegistry::canOpen(auth()->user(), 'reports.bank');
    $canBanks = \App\Support\ModuleRegistry::canOpen(auth()->user(), 'bank.manage');
@endphp
<div class="bm-page bm-c-academic">
    @include('partials.page-head', [
        'icon' => 'fa-wallet', 'title' => 'Bank accounts',
        'subtitle' => 'Your accounts and their balances (opening balance + deposits − withdrawals).',
        'actions' => $canTxn ? '<a class="bm-btn bm-btn-primary bm-btn-sm" href="'.route('bankTransactionCreation').'"><i class="fa-solid fa-money-bill-transfer" aria-hidden="true"></i> Add bank transaction</a>' : '',
    ])
    @include('partials.flash')

    <div class="bm-kpis">
        <div class="bm-kpi bm-c-academic bm-kpi-strong"><span class="bm-kpi-icon"><i class="fa-solid fa-building-columns" aria-hidden="true"></i></span>
            <div class="bm-kpi-body"><span class="bm-kpi-label">Total bank balance</span><span class="bm-kpi-value">{{ \App\Support\Format::signed($total) }}</span><span class="bm-kpi-hint">{{ $accounts->count() }} {{ Str::plural('account', $accounts->count()) }}</span></div></div>
        @foreach($accounts->sortByDesc('balance')->take(2) as $top)
        <div class="bm-kpi bm-c-student"><span class="bm-kpi-icon"><i class="fa-solid fa-wallet" aria-hidden="true"></i></span>
            <div class="bm-kpi-body"><span class="bm-kpi-label">{{ $top->account_name }}</span><span class="bm-kpi-value">{{ \App\Support\Format::signed($top->balance) }}</span><span class="bm-kpi-hint">{{ $top->bank_name ?: 'No bank set' }}</span></div></div>
        @endforeach
    </div>

    <div class="bm-layout bm-layout-exp">
        <section class="bm-panel">
            <div class="bm-panel-head bm-c-academic"><span class="bm-card-icon"><i class="fa-solid fa-list" aria-hidden="true"></i></span><h2>All accounts</h2></div>
            <div class="bm-panel-body">
                @if($accounts->isEmpty())
                    <div class="bm-empty-state"><i class="fa-solid fa-wallet" aria-hidden="true"></i> No bank accounts yet. Add your first account using the form.</div>
                @else
                <div class="cm-list-tools" data-cm-filter>
                    <div class="cm-search"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i><input type="search" class="form-control" placeholder="Search account, number or bank" data-cm-search aria-label="Search accounts"></div>
                </div>
                <form id="acc-bulk-form" method="POST" action="{{ route('bankAccounts.bulkDelete') }}" data-confirm-delete data-confirm-message="Delete the selected accounts? Accounts with transactions are kept.">@csrf</form>
                <div class="bm-table-wrap">
                    <table class="bm-table" data-no-datatable>
                        <thead><tr><th style="width:36px"><input type="checkbox" class="form-check-input" data-cm-all aria-label="Select all"></th><th>Account</th><th>Bank</th><th class="bm-num">Balance</th><th>Last transaction</th><th class="bm-actions"><span class="visually-hidden">Actions</span></th></tr></thead>
                        <tbody>
                        @foreach($accounts as $a)
                            <tr data-cm-row data-cm-kind="all" data-cm-text="{{ Str::lower($a->account_name.' '.$a->account_number.' '.$a->bank_name.' '.$a->branch_name) }}" @if($editing && $editAccount->id === $a->id) class="cm-row-active" @endif>
                                <td><input type="checkbox" name="ids[]" value="{{ $a->id }}" class="form-check-input" form="acc-bulk-form" data-cm-check aria-label="Select {{ $a->account_name }}"></td>
                                <td><strong>{{ $a->account_name }}</strong>@if($a->account_number)<small class="d-block text-muted bm-mono">{{ $a->account_number }}</small>@endif</td>
                                <td>{{ $a->bank_name ?: '—' }}@if($a->branch_name)<small class="d-block text-muted">{{ $a->branch_name }}</small>@endif</td>
                                <td class="bm-num"><strong class="{{ $a->balance < 0 ? 'bm-text-debit' : '' }}">{{ \App\Support\Format::signed($a->balance) }}</strong></td>
                                <td class="text-nowrap">{{ $a->last_date ? \Carbon\Carbon::parse($a->last_date)->format('d M Y') : '—' }}@if($a->txn_count)<small class="d-block text-muted">{{ $a->txn_count }} {{ Str::plural('transaction', $a->txn_count) }}</small>@endif</td>
                                <td><div class="bm-actions">
                                    @if($canTxn)<a href="{{ route('bankTransactionCreation', ['account' => $a->id]) }}" class="bm-icon-btn" title="Add transaction" aria-label="Add transaction to {{ $a->account_name }}"><i class="fa-solid fa-plus" aria-hidden="true"></i></a>@endif
                                    @if($canReport && Route::has('reports.bankTransaction'))<a href="{{ route('reports.bankTransaction', ['account_id' => $a->id]) }}" class="bm-icon-btn" title="Statement" aria-label="Statement for {{ $a->account_name }}"><i class="fa-solid fa-file-invoice" aria-hidden="true"></i></a>@endif
                                    <a href="{{ route('bankAccountEdit', ['id' => $a->id]) }}" class="bm-icon-btn" title="Edit" aria-label="Edit {{ $a->account_name }}"><i class="fa-solid fa-pen" aria-hidden="true"></i></a>
                                    @if(!$a->txn_count)
                                    <form method="POST" action="{{ route('deleteBankAccount', ['id' => $a->id]) }}" data-confirm-delete data-confirm-message="Delete account {{ $a->account_name }}?">@csrf @method('DELETE')
                                        <button type="submit" class="bm-icon-btn bm-icon-btn-danger" title="Delete" aria-label="Delete {{ $a->account_name }}"><i class="fa-solid fa-trash" aria-hidden="true"></i></button></form>
                                    @endif
                                </div></td>
                            </tr>
                        @endforeach
                        </tbody>
                        <tfoot><tr><th colspan="3">Total</th><th class="bm-num">{{ \App\Support\Format::signed($total) }}</th><th colspan="2"></th></tr></tfoot>
                    </table>
                </div>
                <p class="bm-empty" data-cm-none hidden>No account matches this search.</p>
                @endif
            </div>
            @if($accounts->isNotEmpty())
            <div class="bm-panel-foot">
                <button type="submit" form="acc-bulk-form" class="bm-btn bm-btn-ghost bm-btn-sm cm-btn-danger" data-cm-bulk disabled><i class="fa-solid fa-trash" aria-hidden="true"></i> Delete selected</button>
                <span class="text-muted small">Accounts with transactions can't be deleted.</span>
            </div>
            @endif
        </section>

        <section class="bm-panel">
            <div class="bm-panel-head {{ $editing ? 'bm-c-result' : 'bm-c-finance' }}"><span class="bm-card-icon"><i class="fa-solid {{ $editing ? 'fa-pen' : 'fa-plus' }}" aria-hidden="true"></i></span><h2>{{ $editing ? 'Edit account' : 'Add account' }}</h2></div>
            <form class="bm-panel-body bm-form" method="POST" action="{{ $editing ? route('updateBankAccount') : route('saveBankAccount') }}">
                @csrf
                @if($editing)<input type="hidden" name="id" value="{{ $editAccount->id }}">@endif
                <div><label class="bm-label" for="account_name">Account name</label>
                    <input type="text" class="form-control" id="account_name" name="account_name" value="{{ old('account_name', $editAccount->account_name ?? '') }}" maxlength="255" required autofocus placeholder="e.g. DBBL current"></div>
                <div><label class="bm-label" for="accountNumber">Account number <small>optional</small></label>
                    <input type="text" class="form-control" id="accountNumber" name="accountNumber" value="{{ old('accountNumber', $editAccount->account_number ?? '') }}" maxlength="255" inputmode="numeric"></div>
                <div><label class="bm-label" for="bankManageId">Bank <small>optional</small></label>
                    <select class="form-select" id="bankManageId" name="bankManageId">
                        <option value="">No bank</option>
                        @foreach($banks as $b)<option value="{{ $b->id }}" @selected((string) old('bankManageId', $editAccount->bank_manage_id ?? '') === (string) $b->id)>{{ $b->bank_name }}{{ $b->branch_name ? ' · '.$b->branch_name : '' }}</option>@endforeach
                    </select>
                    @if($canBanks)<p class="bm-help mb-0">Bank not listed? <a href="{{ route('bankManageView') }}">Add it in Bank names</a>.</p>@endif
                </div>
                <div class="bm-form-row">
                    <div><label class="bm-label" for="currentBalance">Opening balance</label>
                        <div class="bm-money"><span>৳</span><input type="number" step="0.01" inputmode="decimal" id="currentBalance" name="currentBalance" value="{{ old('currentBalance', $editing ? (float) $editAccount->opening_balance : 0) }}"></div></div>
                    <div><label class="bm-label" for="entryDate">Opened on</label>
                        <input type="date" class="form-control" id="entryDate" name="entryDate" value="{{ old('entryDate', $editing && $editAccount->entry_date ? \Carbon\Carbon::parse($editAccount->entry_date)->toDateString() : now()->toDateString()) }}"></div>
                </div>
                @if($editing)<p class="bm-help mb-0">Current balance: <strong>{{ \App\Support\Format::signed($editBalance) }}</strong> (opening balance + transactions).</p>@endif
                <div class="d-flex flex-wrap gap-2">
                    <button type="submit" class="bm-btn bm-btn-primary"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> {{ $editing ? 'Save changes' : 'Add account' }}</button>
                    @if($editing)<a href="{{ route('bankAccountCreationView') }}" class="bm-btn bm-btn-ghost">Cancel</a>@endif
                </div>
            </form>
        </section>
    </div>
</div>
@endsection
