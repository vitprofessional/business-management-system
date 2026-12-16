@extends('include')
@section('backTitle') Bank Names @endsection
@section('bodyTitleFrist') Bank Names @endsection
@section('cmBare') 1 @endsection
@section('bodyContent')
@php($editing = isset($editBank))
<div class="bm-page bm-c-people">
    @include('partials.page-head', [
        'icon' => 'fa-building', 'title' => 'Bank names',
        'subtitle' => 'The banks and branches your accounts belong to.',
        'actions' => Route::has('bankAccountCreationView') ? '<a class="bm-btn bm-btn-ghost bm-btn-sm" href="'.route('bankAccountCreationView').'"><i class="fa-solid fa-wallet" aria-hidden="true"></i> Bank accounts</a>' : '',
    ])
    @include('partials.flash')

    <div class="bm-layout bm-layout-exp">
        <section class="bm-panel">
            <div class="bm-panel-head bm-c-people"><span class="bm-card-icon"><i class="fa-solid fa-list" aria-hidden="true"></i></span><h2>All banks</h2></div>
            <div class="bm-panel-body">
                @if($banks->isEmpty())
                    <div class="bm-empty-state"><i class="fa-solid fa-building-columns" aria-hidden="true"></i> No banks yet. Add the banks you use, then create accounts under them.</div>
                @else
                <div class="cm-list-tools" data-cm-filter>
                    <div class="cm-search"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i><input type="search" class="form-control" placeholder="Search bank, branch or routing no." data-cm-search aria-label="Search banks"></div>
                </div>
                <form id="bank-bulk-form" method="POST" action="{{ route('bankManages.bulkDelete') }}" data-confirm-delete data-confirm-message="Delete the selected banks? Banks with accounts are kept.">@csrf</form>
                <div class="bm-table-wrap">
                    <table class="bm-table" data-no-datatable>
                        <thead><tr><th style="width:36px"><input type="checkbox" class="form-check-input" data-cm-all aria-label="Select all"></th><th>Bank</th><th>Branch</th><th>Routing no.</th><th class="bm-num">Accounts</th><th class="bm-actions"><span class="visually-hidden">Actions</span></th></tr></thead>
                        <tbody>
                        @foreach($banks as $b)
                            <tr data-cm-row data-cm-kind="all" data-cm-text="{{ Str::lower($b->bank_name.' '.$b->branch_name.' '.$b->routing_number) }}" @if($editing && $editBank->id === $b->id) class="cm-row-active" @endif>
                                <td><input type="checkbox" name="ids[]" value="{{ $b->id }}" class="form-check-input" form="bank-bulk-form" data-cm-check aria-label="Select {{ $b->bank_name }}"></td>
                                <td><strong>{{ $b->bank_name }}</strong></td>
                                <td>{{ $b->branch_name ?: '—' }}</td>
                                <td class="bm-mono">{{ $b->routing_number ?: '—' }}</td>
                                <td class="bm-num">{{ $b->account_count }}</td>
                                <td><div class="bm-actions">
                                    <a href="{{ route('bankManageEdit', ['id' => $b->id]) }}" class="bm-icon-btn" title="Edit" aria-label="Edit {{ $b->bank_name }}"><i class="fa-solid fa-pen" aria-hidden="true"></i></a>
                                    @if(!$b->account_count)
                                    <form method="POST" action="{{ route('deleteBankManage', ['id' => $b->id]) }}" data-confirm-delete data-confirm-message="Delete {{ $b->bank_name }}?">@csrf @method('DELETE')
                                        <button type="submit" class="bm-icon-btn bm-icon-btn-danger" title="Delete" aria-label="Delete {{ $b->bank_name }}"><i class="fa-solid fa-trash" aria-hidden="true"></i></button></form>
                                    @endif
                                </div></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="bm-empty" data-cm-none hidden>No bank matches this search.</p>
                @endif
            </div>
            @if($banks->isNotEmpty())
            <div class="bm-panel-foot">
                <button type="submit" form="bank-bulk-form" class="bm-btn bm-btn-ghost bm-btn-sm cm-btn-danger" data-cm-bulk disabled><i class="fa-solid fa-trash" aria-hidden="true"></i> Delete selected</button>
                <span class="text-muted small">Banks that have accounts can't be deleted.</span>
            </div>
            @endif
        </section>

        <section class="bm-panel">
            <div class="bm-panel-head {{ $editing ? 'bm-c-result' : 'bm-c-finance' }}"><span class="bm-card-icon"><i class="fa-solid {{ $editing ? 'fa-pen' : 'fa-plus' }}" aria-hidden="true"></i></span><h2>{{ $editing ? 'Edit bank' : 'Add bank' }}</h2></div>
            <form class="bm-panel-body bm-form" method="POST" action="{{ $editing ? route('updateBankManage') : route('saveBankManage') }}">
                @csrf
                @if($editing)<input type="hidden" name="itemId" value="{{ $editBank->id }}">@endif
                <div><label class="bm-label" for="bankName">Bank name</label>
                    <input type="text" class="form-control" id="bankName" name="bankName" value="{{ old('bankName', $editBank->bank_name ?? '') }}" maxlength="255" required autofocus placeholder="e.g. Dutch-Bangla Bank"></div>
                <div><label class="bm-label" for="branchName">Branch <small>optional</small></label>
                    <input type="text" class="form-control" id="branchName" name="branchName" value="{{ old('branchName', $editBank->branch_name ?? '') }}" maxlength="255"></div>
                <div><label class="bm-label" for="routingNumber">Routing number <small>optional</small></label>
                    <input type="text" class="form-control" id="routingNumber" name="routingNumber" value="{{ old('routingNumber', $editBank->routing_number ?? '') }}" maxlength="50" inputmode="numeric"></div>
                <div class="d-flex flex-wrap gap-2">
                    <button type="submit" class="bm-btn bm-btn-primary"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> {{ $editing ? 'Save' : 'Add bank' }}</button>
                    @if($editing)<a href="{{ route('bankManageView') }}" class="bm-btn bm-btn-ghost">Cancel</a>@endif
                </div>
            </form>
        </section>
    </div>
</div>
@endsection
