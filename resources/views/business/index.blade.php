@extends('include')
@section('backTitle') Businesses @endsection
@section('bodyTitleFrist') Businesses @endsection
@section('cmBare') 1 @endsection
@section('bodyContent')
@php $editing = isset($editBusiness) && $editBusiness; @endphp
<div class="bm-page bm-c-website">
    @include('partials.page-head', [
        'icon' => 'fa-store', 'title' => 'Businesses',
        'subtitle' => 'Each business keeps its own clients, bank accounts, mobile numbers and cash. Switch between them any time.',
    ])
    @include('partials.flash')

    @if($businesses->isEmpty())
        <div class="alert alert-warning mb-0"><i class="fa-solid fa-circle-info" aria-hidden="true"></i> <span>Create your first business to start.</span></div>
    @endif

    <div class="bm-layout bm-layout-exp">
        <section class="bm-panel">
            <div class="bm-panel-head bm-c-website"><span class="bm-card-icon"><i class="fa-solid fa-list" aria-hidden="true"></i></span><h2>Your businesses</h2></div>
            <div class="bm-panel-body">
                @forelse($businesses as $b)
                    @php $isCurrent = $b->id === $currentId; $owner = $b->my_role === 'owner'; @endphp
                    <div class="cm-biz {{ $isCurrent ? 'is-current' : '' }} {{ $editing && $editBusiness->id === $b->id ? 'cm-row-active' : '' }}">
                        <span class="cm-biz-icon"><i class="fa-solid fa-store" aria-hidden="true"></i></span>
                        <div class="cm-biz-main">
                            <strong>{{ $b->name }}</strong>
                            @if($isCurrent)<span class="bm-tag bm-c-attendance">Open now</span>@endif
                            <span class="bm-tag {{ $owner ? 'bm-c-result' : 'bm-c-people' }}">{{ $owner ? 'Owner' : 'Member' }}</span>
                            <small class="d-block text-muted">{{ $b->clients }} clients · {{ $b->txns }} transactions · {{ $b->accounts }} bank accounts · {{ $b->members }} {{ Str::plural('user', $b->members) }}</small>
                        </div>
                        <div class="bm-actions">
                            @unless($isCurrent)
                            <form method="POST" action="{{ route('business.switch') }}">@csrf<input type="hidden" name="business_id" value="{{ $b->id }}">
                                <button type="submit" class="bm-btn bm-btn-ghost bm-btn-sm"><i class="fa-solid fa-right-to-bracket" aria-hidden="true"></i> Open</button></form>
                            @endunless
                            @if($owner)
                            <a href="{{ route('business.index', ['edit' => $b->id]) }}" class="bm-icon-btn" title="Rename" aria-label="Rename {{ $b->name }}"><i class="fa-solid fa-pen" aria-hidden="true"></i></a>
                            <a href="{{ route('business.index', ['delete' => $b->id]) }}#delete" class="bm-icon-btn bm-icon-btn-danger" title="Delete" aria-label="Delete {{ $b->name }}"><i class="fa-solid fa-trash" aria-hidden="true"></i></a>
                            @endif
                        </div>
                    </div>
                @empty
                    <p class="bm-empty mb-0">No businesses yet.</p>
                @endforelse
            </div>
        </section>

        <div class="d-flex flex-column gap-3">
            <section class="bm-panel">
                <div class="bm-panel-head {{ $editing ? 'bm-c-result' : 'bm-c-finance' }}"><span class="bm-card-icon"><i class="fa-solid {{ $editing ? 'fa-pen' : 'fa-plus' }}" aria-hidden="true"></i></span><h2>{{ $editing ? 'Rename business' : 'New business' }}</h2></div>
                <form class="bm-panel-body bm-form" method="POST" action="{{ $editing ? route('business.update') : route('business.store') }}">
                    @csrf
                    @if($editing) @method('PATCH')<input type="hidden" name="business_id" value="{{ $editBusiness->id }}"> @endif
                    <div><label class="bm-label" for="bizName">Business name</label>
                        <input type="text" class="form-control" id="bizName" name="name" value="{{ old('name', $editBusiness->name ?? '') }}" maxlength="255" required @if($editing || $businesses->isEmpty()) autofocus @endif placeholder="e.g. Bhai Bhai Telecom"></div>
                    @unless($editing)<p class="bm-help mb-0">The new business opens straight away and starts empty.</p>@endunless
                    <div class="d-flex flex-wrap gap-2">
                        <button type="submit" class="bm-btn bm-btn-primary"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> {{ $editing ? 'Save' : 'Create business' }}</button>
                        @if($editing)<a href="{{ route('business.index') }}" class="bm-btn bm-btn-ghost">Cancel</a>@endif
                    </div>
                </form>
            </section>

            @if(isset($deleteBusiness) && $deleteBusiness && $deleteBusiness->my_role === 'owner')
            <section class="bm-panel cm-danger-panel" id="delete">
                <div class="bm-panel-head bm-c-danger"><span class="bm-card-icon"><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i></span><h2>Delete {{ $deleteBusiness->name }}</h2></div>
                <form class="bm-panel-body bm-form" method="POST" action="{{ route('business.destroy') }}">
                    @csrf @method('DELETE')
                    <input type="hidden" name="business_id" value="{{ $deleteBusiness->id }}">
                    <p class="mb-0">This permanently deletes the business with its <strong>{{ $deleteBusiness->clients }} clients</strong>, <strong>{{ $deleteBusiness->txns }} transactions</strong>, bank accounts, mobile numbers, cash records and settings. It cannot be undone.</p>
                    <div><label class="bm-label" for="confirm_name"><span>Type <strong>{{ $deleteBusiness->name }}</strong> to confirm</span></label>
                        <input type="text" class="form-control" id="confirm_name" name="confirm_name" autocomplete="off" required></div>
                    <div class="d-flex flex-wrap gap-2">
                        <button type="submit" class="bm-btn cm-btn-danger-solid"><i class="fa-solid fa-trash" aria-hidden="true"></i> Delete forever</button>
                        <a href="{{ route('business.index') }}" class="bm-btn bm-btn-ghost">Cancel</a>
                    </div>
                </form>
            </section>
            @endif
        </div>
    </div>
</div>
@endsection
