@extends('include')
@section('backTitle') Sources @endsection
@section('bodyTitleFrist') Sources @endsection
@section('cmBare') 1 @endsection
@section('bodyContent')
@php
    $money = fn ($v) => \App\Support\Format::money($v);
    $editing = isset($editSource);
@endphp

<div class="bm-page bm-c-teacher">
    @include('partials.page-head', [
        'icon' => 'fa-tags', 'title' => 'Sources',
        'subtitle' => 'Labels you can attach to a client transaction, e.g. Shop, bKash agent, Bank deposit.',
    ])

    @include('partials.flash')

    <div class="bm-layout bm-layout-exp">
        <section class="bm-panel">
            <div class="bm-panel-head bm-c-teacher"><span class="bm-card-icon"><i class="fa-solid fa-list" aria-hidden="true"></i></span><h2>All sources</h2></div>
            <div class="bm-panel-body">
                @if($sources->isEmpty())
                    <div class="bm-empty-state"><i class="fa-solid fa-tags" aria-hidden="true"></i> No sources yet. Sources are optional, add one if you want to group transactions.</div>
                @else
                <div class="cm-list-tools" data-cm-filter>
                    <div class="cm-search"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                        <input type="search" class="form-control" placeholder="Search sources" data-cm-search aria-label="Search sources"></div>
                </div>
                <form id="source-bulk-form" method="POST" action="{{ route('sources.bulkDelete') }}" data-confirm-delete data-confirm-message="Delete the selected sources? Sources used by transactions are kept.">@csrf</form>
                <div class="bm-table-wrap">
                    <table class="bm-table" data-no-datatable>
                        <thead><tr>
                            <th style="width:36px"><input type="checkbox" class="form-check-input" data-cm-all aria-label="Select all"></th>
                            <th>Source</th><th class="bm-num">Transactions</th><th class="bm-num">Total amount</th><th class="bm-actions"><span class="visually-hidden">Actions</span></th>
                        </tr></thead>
                        <tbody>
                        @foreach($sources as $s)
                            <tr data-cm-row data-cm-kind="all" data-cm-text="{{ Str::lower($s->source_name) }}" @if($editing && $editSource->id === $s->id) class="cm-row-active" @endif>
                                <td><input type="checkbox" name="ids[]" value="{{ $s->id }}" class="form-check-input" form="source-bulk-form" data-cm-check aria-label="Select {{ $s->source_name }}"></td>
                                <td><span class="bm-tag bm-c-teacher">{{ $s->source_name }}</span></td>
                                <td class="bm-num">{{ number_format($s->txn_count) }}</td>
                                <td class="bm-num">{{ \App\Support\Format::signed($s->txn_total) }}</td>
                                <td><div class="bm-actions">
                                    @if($s->txn_count && Route::has('transactionList'))<a href="{{ route('transactionList', ['range' => 'all']) }}" class="bm-icon-btn" title="Transactions" aria-label="Transactions"><i class="fa-solid fa-right-left" aria-hidden="true"></i></a>@endif
                                    <a href="{{ route('sourceEdit', ['id' => $s->id]) }}" class="bm-icon-btn" title="Rename" aria-label="Rename {{ $s->source_name }}"><i class="fa-solid fa-pen" aria-hidden="true"></i></a>
                                    @if(!$s->txn_count)
                                    <form method="POST" action="{{ route('deleteSource', ['id' => $s->id]) }}" data-confirm-delete data-confirm-message="Delete source {{ $s->source_name }}?">@csrf @method('DELETE')
                                        <button type="submit" class="bm-icon-btn bm-icon-btn-danger" title="Delete" aria-label="Delete {{ $s->source_name }}"><i class="fa-solid fa-trash" aria-hidden="true"></i></button></form>
                                    @endif
                                </div></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="bm-empty" data-cm-none hidden>No source matches this search.</p>
                @endif
            </div>
            @if($sources->isNotEmpty())
            <div class="bm-panel-foot">
                <button type="submit" form="source-bulk-form" class="bm-btn bm-btn-ghost bm-btn-sm cm-btn-danger" data-cm-bulk disabled><i class="fa-solid fa-trash" aria-hidden="true"></i> Delete selected</button>
                <span class="text-muted small">Sources used by transactions can't be deleted, only renamed.</span>
            </div>
            @endif
        </section>

        <section class="bm-panel">
            <div class="bm-panel-head {{ $editing ? 'bm-c-result' : 'bm-c-finance' }}"><span class="bm-card-icon"><i class="fa-solid {{ $editing ? 'fa-pen' : 'fa-plus' }}" aria-hidden="true"></i></span><h2>{{ $editing ? 'Rename source' : 'Add source' }}</h2></div>
            <form class="bm-panel-body bm-form" method="POST" action="{{ $editing ? route('updateSource') : route('saveSource') }}">
                @csrf
                @if($editing)<input type="hidden" name="itemId" value="{{ $editSource->id }}">@endif
                <div>
                    <label class="bm-label" for="sourceName">Source name</label>
                    <input type="text" class="form-control" id="sourceName" name="sourceName" value="{{ old('sourceName', $editSource->source_name ?? '') }}" maxlength="255" required autofocus>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <button type="submit" class="bm-btn bm-btn-primary"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> {{ $editing ? 'Save' : 'Add source' }}</button>
                    @if($editing)<a href="{{ route('sourceView') }}" class="bm-btn bm-btn-ghost">Cancel</a>@endif
                </div>
            </form>
        </section>
    </div>
</div>
@endsection
