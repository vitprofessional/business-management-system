{{-- Business switcher in the top bar: shows the open business and lists the others --}}
@php
    $cmBizList = auth()->user()->businesses;
    $cmBizId = session('business_id') ?: optional($cmBizList->first())->id;
    $cmBizNow = $cmBizList->firstWhere('id', $cmBizId) ?? $cmBizList->first();
    $cmBizInitial = fn ($n) => mb_strtoupper(mb_substr(trim((string) $n), 0, 1));
@endphp
<div class="dropdown cm-bizswitch">
    <button type="button" class="cm-biz-pill" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Switch business, now {{ $cmBizNow->name ?? '' }}">
        <span class="cm-biz-mark" aria-hidden="true"><i class="fa-solid fa-store"></i></span>
        <span class="cm-biz-copy">
            <span class="cm-biz-kicker">Business</span>
            <span class="cm-biz-name">{{ $cmBizNow->name ?? '' }}</span>
        </span>
        <i class="fa-solid fa-chevron-down cm-biz-chevron" aria-hidden="true"></i>
    </button>
    <div class="dropdown-menu dropdown-menu-end cm-biz-menu">
        <div class="cm-biz-menu-head">Switch business</div>
        @foreach($cmBizList as $biz)
            @php($isNow = (int) $biz->id === (int) $cmBizId)
            <form method="POST" action="{{ route('business.switch') }}">
                @csrf
                <input type="hidden" name="business_id" value="{{ $biz->id }}">
                <button type="submit" class="cm-biz-option {{ $isNow ? 'is-current' : '' }}" @if($isNow) aria-current="true" disabled @endif>
                    <span class="cm-biz-initial" aria-hidden="true">{{ $cmBizInitial($biz->name) }}</span>
                    <span class="cm-biz-option-name">{{ $biz->name }}</span>
                    @if($isNow)<i class="fa-solid fa-check cm-biz-check" aria-hidden="true"></i><span class="visually-hidden">(open now)</span>@endif
                </button>
            </form>
        @endforeach
        @if(Route::has('business.index'))
            <div class="cm-biz-menu-foot"><a href="{{ route('business.index') }}"><i class="fa-solid fa-gear" aria-hidden="true"></i> Manage businesses</a></div>
        @endif
    </div>
</div>
