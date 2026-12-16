{{-- Page header: icon, title, subtitle and optional action buttons (pass $actions as HTML via @slot-less include) --}}
<header class="bm-page-head">
    <span class="bm-head-icon"><i class="fa-solid {{ $icon }}" aria-hidden="true"></i></span>
    <div class="bm-head-copy">
        <h1>{{ $title }}</h1>
        @if(!empty($subtitle))<p>{{ $subtitle }}</p>@endif
    </div>
    @if(!empty($actions))
        <div class="bm-head-actions">{!! $actions !!}</div>
    @endif
</header>
