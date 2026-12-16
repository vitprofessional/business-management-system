{{-- Corporate letterhead shown only on paper: business identity on the left, report title and period on the right. --}}
@php
    $plSubtitle = trim($__env->yieldContent('printSubtitle'));
    $plTagline = \App\Models\Config::get('site_tagline') ?: \App\Models\Config::get('site_title');
    $plContact = collect([\App\Models\Config::get('contact_mobile'), \App\Models\Config::get('contact_email'), \App\Models\Config::get('address')])->filter()->implode('  ·  ');
@endphp
<div class="cm-print-letterhead" aria-hidden="true">
    <div class="cm-pl-brand">
        @if($cmLogo)<img src="{{ \App\Support\Media::url($cmLogo) }}" alt="">@endif
        <div>
            <div class="cm-pl-name">{{ $businessName }}</div>
            @if($plTagline)<div class="cm-pl-tagline">{{ $plTagline }}</div>@endif
            @if($plContact)<div class="cm-pl-contact">{{ $plContact }}</div>@endif
        </div>
    </div>
    <div class="cm-pl-doc">
        <div class="cm-pl-title">{!! $plTitle !!}</div>
        @if($plSubtitle !== '')<div class="cm-pl-sub">{!! $plSubtitle !!}</div>@endif
        <div class="cm-pl-meta">Printed {{ now()->format('d M Y, h:i A') }}@if($user) · by {{ $user->name }}@endif</div>
    </div>
</div>
