@extends('include')
@section('backTitle') {{ $module['label'] }} @endsection
@section('bodyContent')
<div class="bm-home">
    <section class="bm-module-band bm-c-{{ $module['palette'] }}">
        <span class="bm-band-icon"><i class="fa-solid {{ $module['icon'] }}" aria-hidden="true"></i></span>
        <div class="bm-band-copy">
            <h1>{{ $module['label'] }}</h1>
            <p>{{ $module['description'] }}</p>
        </div>
        <a class="bm-back-home" href="{{ route('dashboard') }}"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Back to home</a>
    </section>

    <section class="bm-section" aria-labelledby="menus-title">
        <div class="bm-section-heading bm-c-{{ $module['palette'] }}">
            <span class="bm-section-icon"><i class="fa-solid {{ $module['icon'] }}" aria-hidden="true"></i></span>
            <h2 id="menus-title">Menu</h2>
        </div>
        <nav class="bm-tile-grid bm-tile-grid-quick" aria-label="{{ $module['label'] }} menu">
            @foreach($module['items'] as $item)
                <a class="bm-tile bm-c-{{ $item['palette'] }}" href="{{ route($item['route']) }}">
                    <span class="bm-tile-icon"><i class="fa-solid {{ $item['icon'] }}" aria-hidden="true"></i></span>
                    <span class="bm-tile-name">{{ $item['label'] }}</span>
                    <span class="bm-tile-hint">{{ $item['hint'] }}</span>
                </a>
            @endforeach
        </nav>
    </section>
</div>
@endsection
