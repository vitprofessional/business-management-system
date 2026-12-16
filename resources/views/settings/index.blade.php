@extends('include')
@section('backTitle') Settings @endsection
@section('bodyTitleFrist') Settings @endsection
@section('cmBare') 1 @endsection
@section('bodyContent')
@php $sidebarLogo = \App\Models\Config::get('sidebar_logo_path'); @endphp
<div class="bm-page bm-c-people">
    @include('partials.page-head', [
        'icon' => 'fa-gear', 'title' => 'Settings',
        'subtitle' => 'Name, logo and contact details for '.(session('business_name') ?: 'this business').'. Each business has its own settings.',
    ])
    @include('partials.flash')

    <form method="POST" action="{{ route('settings.update') }}" enctype="multipart/form-data" class="bm-layout">
        @csrf
        <section class="bm-panel">
            <div class="bm-panel-head bm-c-people"><span class="bm-card-icon"><i class="fa-solid fa-signature" aria-hidden="true"></i></span><h2>Name & contact</h2></div>
            <div class="bm-panel-body bm-form">
                <div><label class="bm-label" for="site_name">App name <small>shown under the business name in the top bar</small></label>
                    <input type="text" id="site_name" name="site_name" class="form-control" value="{{ old('site_name', $config['site_name'] ?? '') }}" maxlength="255" placeholder="Cash Manager"></div>
                <div><label class="bm-label" for="site_title">Browser tab title <small>optional</small></label>
                    <input type="text" id="site_title" name="site_title" class="form-control" value="{{ old('site_title', $config['site_title'] ?? '') }}" maxlength="255"></div>
                <div><label class="bm-label" for="site_tagline">Tagline <small>optional</small></label>
                    <input type="text" id="site_tagline" name="site_tagline" class="form-control" value="{{ old('site_tagline', $config['site_tagline'] ?? '') }}" maxlength="255"></div>
                <div class="bm-form-row">
                    <div><label class="bm-label" for="contact_mobile">Mobile</label>
                        <input type="text" id="contact_mobile" name="contact_mobile" class="form-control" value="{{ old('contact_mobile', $config['contact_mobile'] ?? '') }}" maxlength="30" inputmode="tel" placeholder="01XXXXXXXXX"></div>
                    <div><label class="bm-label" for="contact_email">Email</label>
                        <input type="email" id="contact_email" name="contact_email" class="form-control" value="{{ old('contact_email', $config['contact_email'] ?? '') }}" maxlength="255"></div>
                </div>
            </div>
        </section>

        <section class="bm-panel">
            <div class="bm-panel-head bm-c-website"><span class="bm-card-icon"><i class="fa-solid fa-image" aria-hidden="true"></i></span><h2>Logos</h2></div>
            <div class="bm-panel-body bm-form">
                <div class="cm-logo-field">
                    <div class="cm-logo-preview cm-logo-dark">@if($sidebarLogo)<img src="{{ \App\Support\Media::url($sidebarLogo) }}" alt="Top bar logo">@else<i class="fa-solid fa-sack-dollar" aria-hidden="true"></i>@endif</div>
                    <div class="flex-grow-1"><label class="bm-label" for="sidebar_logo">Top bar logo <small>square, up to 5 MB</small></label>
                        <input type="file" id="sidebar_logo" name="sidebar_logo" class="form-control" accept="image/*">
                        @if($sidebarLogo)<div class="form-check mt-1"><input class="form-check-input" type="checkbox" name="remove_sidebar_logo" value="1" id="rmSide"><label class="form-check-label" for="rmSide">Remove this logo</label></div>@endif
                    </div>
                </div>
                <div class="cm-logo-field">
                    <div class="cm-logo-preview">@if(!empty($config['logo_path']))<img src="{{ \App\Support\Media::url($config['logo_path']) }}" alt="Main logo">@else<i class="fa-regular fa-image" aria-hidden="true"></i>@endif</div>
                    <div class="flex-grow-1"><label class="bm-label" for="logo">Main logo <small>used when there is no top bar logo</small></label>
                        <input type="file" id="logo" name="logo" class="form-control" accept="image/*">
                        @if(!empty($config['logo_path']))<div class="form-check mt-1"><input class="form-check-input" type="checkbox" name="remove_logo" value="1" id="rmLogo"><label class="form-check-label" for="rmLogo">Remove this logo</label></div>@endif
                    </div>
                </div>
            </div>
            <div class="bm-panel-foot">
                <button type="submit" class="bm-btn bm-btn-primary"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Save settings</button>
            </div>
        </section>
    </form>
</div>
@endsection
