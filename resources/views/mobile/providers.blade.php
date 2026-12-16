@extends('include')
@section('backTitle') Mobile Providers @endsection
@section('bodyTitleFrist') Mobile Providers @endsection
@section('cmBare') 1 @endsection
@section('bodyContent')
@php $editing = isset($editProvider) && $editProvider; @endphp

<div class="bm-page bm-c-website">
    @include('partials.page-head', [
        'icon' => 'fa-tower-cell', 'title' => 'Mobile providers',
        'subtitle' => 'Mobile banking services you use, e.g. bKash, Nagad, Rocket.',
        'actions' => '<a class="bm-btn bm-btn-ghost bm-btn-sm" href="'.route('mobile.index').'"><i class="fa-solid fa-mobile-screen-button" aria-hidden="true"></i> Mobile banking</a>',
    ])
    @include('partials.flash')

    <div class="bm-layout bm-layout-exp">
        <section class="bm-panel">
            <div class="bm-panel-head bm-c-website"><span class="bm-card-icon"><i class="fa-solid fa-list" aria-hidden="true"></i></span><h2>All providers</h2></div>
            <div class="bm-panel-body">
                @if($providers->isEmpty())
                    <div class="bm-empty-state"><i class="fa-solid fa-tower-cell" aria-hidden="true"></i> No providers yet. Add bKash, Nagad or any service you use.</div>
                @else
                <form id="prov-bulk-form" method="POST" action="{{ route('mobile.providers.bulkDelete') }}" data-confirm-delete data-confirm-message="Delete the selected providers? Providers used by numbers are kept.">@csrf</form>
                <div class="bm-table-wrap">
                    <table class="bm-table" data-no-datatable>
                        <thead><tr>
                            <th style="width:36px"><input type="checkbox" class="form-check-input" data-cm-all aria-label="Select all"></th>
                            <th>Provider</th><th class="bm-num">Numbers</th><th class="bm-actions"><span class="visually-hidden">Actions</span></th>
                        </tr></thead>
                        <tbody>
                        @foreach($providers as $p)
                            <tr @if($editing && $editProvider->id === $p->id) class="cm-row-active" @endif>
                                <td><input type="checkbox" name="ids[]" value="{{ $p->id }}" class="form-check-input" form="prov-bulk-form" data-cm-check aria-label="Select {{ $p->name }}"></td>
                                <td><span class="bm-tag bm-c-website">{{ $p->name }}</span></td>
                                <td class="bm-num">{{ $p->number_count }}</td>
                                <td><div class="bm-actions">
                                    <a href="{{ route('mobile.providers.index', ['edit' => $p->id]) }}" class="bm-icon-btn" title="Rename" aria-label="Rename {{ $p->name }}"><i class="fa-solid fa-pen" aria-hidden="true"></i></a>
                                    @if(!$p->number_count)
                                    <form method="POST" action="{{ route('mobile.providers.delete', $p->id) }}" data-confirm-delete data-confirm-message="Delete provider {{ $p->name }}?">@csrf @method('DELETE')
                                        <button type="submit" class="bm-icon-btn bm-icon-btn-danger" title="Delete" aria-label="Delete {{ $p->name }}"><i class="fa-solid fa-trash" aria-hidden="true"></i></button></form>
                                    @endif
                                </div></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                @endif
            </div>
            @if($providers->isNotEmpty())
            <div class="bm-panel-foot">
                <button type="submit" form="prov-bulk-form" class="bm-btn bm-btn-ghost bm-btn-sm cm-btn-danger" data-cm-bulk disabled><i class="fa-solid fa-trash" aria-hidden="true"></i> Delete selected</button>
                <span class="text-muted small">Providers used by numbers can't be deleted. Renaming updates those numbers too.</span>
            </div>
            @endif
        </section>

        <section class="bm-panel">
            <div class="bm-panel-head {{ $editing ? 'bm-c-result' : 'bm-c-finance' }}"><span class="bm-card-icon"><i class="fa-solid {{ $editing ? 'fa-pen' : 'fa-plus' }}" aria-hidden="true"></i></span><h2>{{ $editing ? 'Rename provider' : 'Add provider' }}</h2></div>
            <form class="bm-panel-body bm-form" method="POST" action="{{ $editing ? route('mobile.providers.update') : route('mobile.providers.store') }}">
                @csrf
                @if($editing)<input type="hidden" name="id" value="{{ $editProvider->id }}">@endif
                <div>
                    <label class="bm-label" for="name">Provider name</label>
                    <input type="text" class="form-control" id="name" name="name" value="{{ old('name', $editProvider->name ?? '') }}" maxlength="50" required autofocus placeholder="e.g. bKash">
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <button type="submit" class="bm-btn bm-btn-primary"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> {{ $editing ? 'Save' : 'Add provider' }}</button>
                    @if($editing)<a href="{{ route('mobile.providers.index') }}" class="bm-btn bm-btn-ghost">Cancel</a>@endif
                </div>
            </form>
            <div class="bm-panel-head bm-c-staff"><span class="bm-card-icon"><i class="fa-solid fa-coins" aria-hidden="true"></i></span><h2>Profit rates</h2></div>
            <form class="bm-panel-body bm-form" method="POST" action="{{ route('mobile.rates.update') }}">
                @csrf
                <div class="bm-form-row">
                    <div>
                        <label class="bm-label" for="rate_agent">Agent (৳ per 1,000)</label>
                        <input type="number" step="0.0001" min="0" class="form-control" id="rate_agent" name="rate_agent" value="{{ old('rate_agent', $rates['agent']) }}" required>
                    </div>
                    <div>
                        <label class="bm-label" for="rate_personal">Personal (৳ per 1,000)</label>
                        <input type="number" step="0.0001" min="0" class="form-control" id="rate_personal" name="rate_personal" value="{{ old('rate_personal', $rates['personal']) }}" required>
                    </div>
                </div>
                <p class="bm-help mb-0">Same for every provider. A mobile client transaction is Agent unless you pick Personal. Profit = amount × rate ÷ 1,000.</p>
                <button type="submit" class="bm-btn bm-btn-primary"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Save rates</button>
            </form>
        </section>
    </div>
</div>
@endsection
