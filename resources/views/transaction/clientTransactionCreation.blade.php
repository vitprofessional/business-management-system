@extends('include')
@section('backTitle') {{ $txn ? 'Edit Transaction' : 'Add Transaction' }} @endsection
@section('bodyTitleFrist') {{ $txn ? 'Edit Transaction' : 'Add Transaction' }} @endsection
@section('cmBare') 1 @endsection
@section('bodyContent')
@php
    $money = fn ($v) => \App\Support\Format::money($v);
    $editing = (bool) $txn;
    $type = old('type', $txn->type ?? 'Credit');
    $clientId = (int) old('clientId', $selectedClient);
    $txnDate = old('date', $editing && $txn->date ? \Carbon\Carbon::parse($txn->date)->toDateString() : now()->toDateString());
@endphp

<div class="bm-page bm-c-finance">
    @include('partials.page-head', [
        'icon' => $editing ? 'fa-pen-to-square' : 'fa-circle-plus',
        'title' => $editing ? 'Edit transaction #'.$txn->id : 'Add transaction',
        'subtitle' => 'Credit adds to the client\'s balance (you owe them more). Debit reduces it.',
        'actions' => Route::has('transactionList') ? '<a class="bm-btn bm-btn-ghost bm-btn-sm" href="'.route('transactionList').'"><i class="fa-solid fa-list" aria-hidden="true"></i> All transactions</a>' : '',
    ])

    @include('partials.flash')

    <div class="bm-layout bm-layout-main">
        <section class="bm-panel">
            <div class="bm-panel-head {{ $editing ? 'bm-c-result' : 'bm-c-finance' }}">
                <span class="bm-card-icon"><i class="fa-solid {{ $editing ? 'fa-pen' : 'fa-plus' }}" aria-hidden="true"></i></span>
                <h2>{{ $editing ? 'Change this transaction' : 'New transaction' }}</h2>
            </div>
            @if($clients->isEmpty())
                <div class="bm-panel-body">
                    <div class="bm-empty-state"><i class="fa-solid fa-address-book" aria-hidden="true"></i> Add a client first, then you can record transactions.
                        @if(Route::has('clientCreation'))<div class="mt-3"><a class="bm-btn bm-btn-primary bm-btn-sm" href="{{ route('clientCreation') }}"><i class="fa-solid fa-user-plus" aria-hidden="true"></i> Add client</a></div>@endif
                    </div>
                </div>
            @else
            <form class="bm-panel-body bm-form" method="POST" action="{{ route('saveTransaction') }}">
                @csrf
                @if($editing)<input type="hidden" name="itemId" value="{{ $txn->id }}">@endif

                <fieldset class="bm-type-toggle">
                    <legend>Type</legend>
                    <div>
                        <input class="bm-type-credit" type="radio" name="type" id="typeCredit" value="Credit" @checked($type === 'Credit') required>
                        <label for="typeCredit"><i class="fa-solid fa-arrow-down" aria-hidden="true"></i><span>Credit<small>adds to balance</small></span></label>
                    </div>
                    <div>
                        <input class="bm-type-debit" type="radio" name="type" id="typeDebit" value="Debit" @checked($type === 'Debit')>
                        <label for="typeDebit"><i class="fa-solid fa-arrow-up" aria-hidden="true"></i><span>Debit<small>reduces balance</small></span></label>
                    </div>
                </fieldset>

                <div>
                    <label class="bm-label" for="clientId">Client</label>
                    <select class="form-select" id="clientId" name="clientId" required data-cm-client>
                        <option value="" disabled @selected(!$clientId)>Choose a client…</option>
                        @foreach($clients as $c)
                            <option value="{{ $c->id }}" data-balance="{{ (float) $c->balance }}" @selected($clientId === (int) $c->id)>{{ $c->client_name }}{{ $c->client_phone ? ' · '.$c->client_phone : '' }}</option>
                        @endforeach
                    </select>
                    <p class="bm-help mb-0" data-cm-client-balance></p>
                </div>

                <div class="bm-form-row">
                    <div>
                        <label class="bm-label" for="amount">Amount</label>
                        <div class="bm-money"><span>৳</span><input type="number" step="0.01" min="0.01" inputmode="decimal" id="amount" name="amount" value="{{ old('amount', $editing ? (float) $txn->amount : '') }}" placeholder="0" required></div>
                    </div>
                    <div>
                        <label class="bm-label" for="date">Date</label>
                        <input type="date" class="form-control" id="date" name="date" value="{{ $txnDate }}" required>
                    </div>
                </div>

                @php
                    $chValue = old('channel', $editing ? \App\Services\ChannelService::value($txn) : '');
                    $mode = old('mobile_mode', $txn->mobile_mode ?? 'agent');
                @endphp
                <div>
                    <label class="bm-label" for="channel">Channel <small>where the money moved</small></label>
                    <select class="form-select" id="channel" name="channel" data-cm-channel>
                        <option value="" @selected($chValue === '')>No channel (balance adjustment only)</option>
                        <option value="cash" @selected($chValue === 'cash')>Cash in hand</option>
                        @if($channels['banks']->isNotEmpty())
                        <optgroup label="Bank accounts">
                            @foreach($channels['banks'] as $b)
                                <option value="bank:{{ $b->id }}" @selected($chValue === 'bank:'.$b->id)>{{ trim(($b->bank_name ? $b->bank_name.' · ' : '').$b->account_name.($b->account_number ? ' ('.$b->account_number.')' : '')) }}</option>
                            @endforeach
                        </optgroup>
                        @endif
                        @if($channels['mobiles']->isNotEmpty())
                        <optgroup label="Mobile banking">
                            @foreach($channels['mobiles'] as $m)
                                <option value="mobile:{{ $m->id }}" data-mobile="1" @selected($chValue === 'mobile:'.$m->id)>{{ ($m->provider ?: 'Mobile').' · '.$m->number }}</option>
                            @endforeach
                        </optgroup>
                        @endif
                    </select>
                    <p class="bm-help mb-0">Cash and bank: the account balance changes by itself (Credit = money in, Debit = money out). Mobile: profit is worked out from the rate.</p>
                </div>

                <fieldset class="m-0 p-0 border-0" data-cm-mobile-only @if(!str_starts_with($chValue, 'mobile:')) hidden @endif>
                    <legend class="bm-label">Mobile type</legend>
                    <div class="cm-mode-choice">
                        @foreach(\App\Services\ChannelService::MODES as $k => $label)
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="mobile_mode" id="mode_{{ $k }}" value="{{ $k }}" data-rate="{{ $rates[$k] }}" @checked($mode === $k)>
                            <label class="form-check-label" for="mode_{{ $k }}">{{ $label }} <small class="text-muted">(৳ {{ rtrim(rtrim(number_format($rates[$k], 4), '0'), '.') ?: 0 }} / 1,000)</small></label>
                        </div>
                        @endforeach
                        <strong class="bm-text-credit" data-cm-profit></strong>
                    </div>
                    @if(!$rates['agent'] && !$rates['personal'] && Route::has('mobile.providers.index'))
                        <p class="bm-help mb-0">No rates set yet. <a href="{{ route('mobile.providers.index') }}">Set the Agent and Personal rates</a>.</p>
                    @endif
                </fieldset>
                @if($editing && $txn->transaction_source)<input type="hidden" name="sourceId" value="{{ $txn->transaction_source }}">@endif

                <div>
                    <label class="bm-label" for="description">Description <small>optional</small></label>
                    <textarea class="form-control" id="description" name="description" rows="2" maxlength="1000" placeholder="e.g. Cash received, invoice 123">{{ old('description', $txn->description ?? '') }}</textarea>
                </div>

                <div class="d-flex flex-wrap gap-2">
                    <button type="submit" class="bm-btn bm-btn-primary"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> {{ $editing ? 'Save changes' : 'Save transaction' }}</button>
                    <a href="{{ $editing && Route::has('transactionList') ? route('transactionList') : route('dashboard') }}" class="bm-btn bm-btn-ghost">Cancel</a>
                </div>
            </form>
            @endif
        </section>

        <aside class="bm-panel">
            <div class="bm-panel-head bm-c-student">
                <span class="bm-card-icon"><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i></span>
                <h2>Latest entries</h2>
            </div>
            <div class="bm-panel-body">
                @forelse($recent as $r)
                    @php($isCredit = strtolower((string) $r->type) === 'credit')
                    <div class="bm-latest-row">
                        <span class="bm-dot {{ $isCredit ? 'bm-dot-credit' : 'bm-dot-debit' }}" aria-hidden="true"></span>
                        <span class="bm-latest-text">
                            <a href="{{ route('transactionEdit', ['id' => $r->id]) }}" class="text-reset">{{ $r->client_name ?? '—' }}</a>
                            <small>· {{ $r->date ? \Carbon\Carbon::parse($r->date)->format('d M') : '' }}</small>
                        </span>
                        <strong class="{{ $isCredit ? 'bm-text-credit' : 'bm-text-debit' }}">{{ $isCredit ? '+' : '−' }}{{ $money($r->amount) }}</strong>
                    </div>
                @empty
                    <p class="bm-empty">No transactions yet</p>
                @endforelse
            </div>
        </aside>
    </div>
</div>

@push('scripts')
<script>
// Show the chosen client's current balance under the select
(function () {
    var sel = document.querySelector('[data-cm-client]');
    var out = document.querySelector('[data-cm-client-balance]');
    if (!sel || !out) { return; }
    function show() {
        var opt = sel.options[sel.selectedIndex];
        if (!opt || !opt.dataset.balance) { out.textContent = ''; return; }
        var b = parseFloat(opt.dataset.balance);
        var txt = '৳ ' + Math.abs(b).toLocaleString('en-US', { maximumFractionDigits: 2 });
        out.textContent = 'Current balance: ' + txt + (b > 0 ? ' (owed to client)' : b < 0 ? ' (owed by client)' : ' (settled)');
    }
    sel.addEventListener('change', show);
    show();
})();

// Show Agent/Personal only for mobile channels, and preview the profit
(function () {
    var ch = document.querySelector('[data-cm-channel]');
    var box = document.querySelector('[data-cm-mobile-only]');
    var out = document.querySelector('[data-cm-profit]');
    var amount = document.getElementById('amount');
    if (!ch || !box) { return; }
    function update() {
        var opt = ch.options[ch.selectedIndex];
        var isMobile = !!(opt && opt.dataset.mobile);
        box.hidden = !isMobile;
        if (!out) { return; }
        var mode = box.querySelector('input[name=mobile_mode]:checked');
        var amt = parseFloat(amount.value || '0');
        var rate = mode ? parseFloat(mode.dataset.rate || '0') : 0;
        out.textContent = isMobile && amt > 0 && rate > 0 ? 'Profit: ৳ ' + (amt * rate / 1000).toLocaleString('en-US', { maximumFractionDigits: 2 }) : '';
    }
    ch.addEventListener('change', update);
    amount.addEventListener('input', update);
    box.querySelectorAll('input[name=mobile_mode]').forEach(function (r) { r.addEventListener('change', update); });
    update();
})();
</script>
@endpush
@endsection
