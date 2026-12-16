@extends('include')
@section('backTitle') {{ $edit ? 'Edit Bank Transaction' : 'Add Bank Transaction' }} @endsection
@section('bodyTitleFrist') {{ $edit ? 'Edit Bank Transaction' : 'Add Bank Transaction' }} @endsection
@section('cmBare') 1 @endsection
@section('bodyContent')
@php
    $money = fn ($v) => \App\Support\Format::money($v);
    $editing = (bool) $edit;
    $type = old('type', $edit->type ?? 'Credit');
    $accId = (int) old('bank_account_id', $selectedAccount);
@endphp
<div class="bm-page bm-c-finance">
    @include('partials.page-head', [
        'icon' => $editing ? 'fa-pen-to-square' : 'fa-money-bill-transfer',
        'title' => $editing ? 'Edit bank transaction #'.$edit->id : 'Add bank transaction',
        'subtitle' => 'Deposit (credit) increases the account balance. Withdrawal (debit) reduces it.',
        'actions' => Route::has('bankTransactionList') ? '<a class="bm-btn bm-btn-ghost bm-btn-sm" href="'.route('bankTransactionList').'"><i class="fa-solid fa-list" aria-hidden="true"></i> All bank transactions</a>' : '',
    ])
    @include('partials.flash')

    <div class="bm-layout bm-layout-main">
        <section class="bm-panel">
            <div class="bm-panel-head {{ $editing ? 'bm-c-result' : 'bm-c-finance' }}"><span class="bm-card-icon"><i class="fa-solid {{ $editing ? 'fa-pen' : 'fa-plus' }}" aria-hidden="true"></i></span><h2>{{ $editing ? 'Change this transaction' : 'New bank transaction' }}</h2></div>
            @if($accounts->isEmpty())
                <div class="bm-panel-body"><div class="bm-empty-state"><i class="fa-solid fa-wallet" aria-hidden="true"></i> Add a bank account first.
                    @if(Route::has('bankAccountCreationView'))<div class="mt-3"><a class="bm-btn bm-btn-primary bm-btn-sm" href="{{ route('bankAccountCreationView') }}"><i class="fa-solid fa-plus" aria-hidden="true"></i> Add bank account</a></div>@endif
                </div></div>
            @else
            <form class="bm-panel-body bm-form" method="POST" action="{{ route('saveBankTransaction') }}">
                @csrf
                @if($editing)<input type="hidden" name="itemId" value="{{ $edit->id }}">@endif
                <fieldset class="bm-type-toggle">
                    <legend>Type</legend>
                    <div><input class="bm-type-credit" type="radio" name="type" id="typeCredit" value="Credit" @checked(strtolower($type) === 'credit') required>
                        <label for="typeCredit"><i class="fa-solid fa-arrow-down" aria-hidden="true"></i><span>Deposit<small>credit · adds</small></span></label></div>
                    <div><input class="bm-type-debit" type="radio" name="type" id="typeDebit" value="Debit" @checked(strtolower($type) !== 'credit')>
                        <label for="typeDebit"><i class="fa-solid fa-arrow-up" aria-hidden="true"></i><span>Withdrawal<small>debit · reduces</small></span></label></div>
                </fieldset>
                <div>
                    <label class="bm-label" for="bank_account_id">Account</label>
                    <select class="form-select" id="bank_account_id" name="bank_account_id" required data-cm-client>
                        <option value="" disabled @selected(!$accId)>Choose an account…</option>
                        @foreach($accounts as $a)
                            <option value="{{ $a->id }}" data-balance="{{ (float) $a->balance }}" @selected($accId === (int) $a->id)>{{ $a->account_name }}{{ $a->account_number ? ' · '.$a->account_number : '' }}{{ $a->bank_name ? ' ('.$a->bank_name.')' : '' }}</option>
                        @endforeach
                    </select>
                    <p class="bm-help mb-0" data-cm-client-balance></p>
                </div>
                <div class="bm-form-row">
                    <div><label class="bm-label" for="amount">Amount</label>
                        <div class="bm-money"><span>৳</span><input type="number" step="0.01" min="0.01" inputmode="decimal" id="amount" name="amount" value="{{ old('amount', $editing ? $edit->amount : '') }}" placeholder="0" required></div></div>
                    <div><label class="bm-label" for="date">Date</label>
                        <input type="date" class="form-control" id="date" name="date" value="{{ old('date', $editing && $edit->date ? \Carbon\Carbon::parse($edit->date)->toDateString() : now()->toDateString()) }}" required></div>
                </div>
                <div><label class="bm-label" for="description">Description <small>optional</small></label>
                    <input type="text" class="form-control" id="description" name="description" value="{{ old('description', $edit->description ?? '') }}" maxlength="255" placeholder="e.g. Cheque 004512, cash deposit"></div>
                <div class="d-flex flex-wrap gap-2">
                    <button type="submit" class="bm-btn bm-btn-primary"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> {{ $editing ? 'Save changes' : 'Save transaction' }}</button>
                    <a href="{{ $editing ? route('bankTransactionList') : route('dashboard') }}" class="bm-btn bm-btn-ghost">Cancel</a>
                </div>
            </form>
            @endif
        </section>

        <aside class="bm-panel">
            <div class="bm-panel-head bm-c-academic"><span class="bm-card-icon"><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i></span><h2>Latest entries</h2></div>
            <div class="bm-panel-body">
                @forelse($recent as $r)
                    @php($isCredit = strtolower((string) $r->t) === 'credit')
                    <div class="bm-latest-row">
                        <span class="bm-dot {{ $isCredit ? 'bm-dot-credit' : 'bm-dot-debit' }}" aria-hidden="true"></span>
                        <span class="bm-latest-text"><a href="{{ route('bankTransactionCreation', ['id' => $r->id]) }}" class="text-reset">{{ $r->account_name ?? '—' }}</a>
                            <small>· {{ $r->d ? \Carbon\Carbon::parse($r->d)->format('d M') : '' }}</small></span>
                        <strong class="{{ $isCredit ? 'bm-text-credit' : 'bm-text-debit' }}">{{ $isCredit ? '+' : '−' }}{{ $money($r->a) }}</strong>
                    </div>
                @empty
                    <p class="bm-empty">No bank transactions yet</p>
                @endforelse
            </div>
        </aside>
    </div>
</div>
@push('scripts')
<script>
(function () {
    var sel = document.querySelector('[data-cm-client]'), out = document.querySelector('[data-cm-client-balance]');
    if (!sel || !out) { return; }
    function show() {
        var opt = sel.options[sel.selectedIndex];
        if (!opt || opt.dataset.balance === undefined) { out.textContent = ''; return; }
        out.textContent = 'Current balance: ৳ ' + parseFloat(opt.dataset.balance).toLocaleString('en-US', { maximumFractionDigits: 2 });
    }
    sel.addEventListener('change', show); show();
})();
</script>
@endpush
@endsection
