@extends('include')
@section('backTitle') Profile @endsection
@section('bodyTitleFrist') Profile @endsection
@section('cmBare') 1 @endsection
@section('bodyContent')
@php
    $avatar = $user->avatar ? \App\Support\Media::url($user->avatar) : null;
    $roleLabel = \App\Http\Controllers\Admin\UserController::ROLES[$user->role] ?? $user->role;
@endphp
<div class="bm-page bm-c-people">
    @include('partials.page-head', ['icon' => 'fa-user', 'title' => 'Your profile', 'subtitle' => 'Your name, sign-in email, password and photo.'])
    @include('partials.flash')

    <div class="bm-layout bm-layout-exp">
        <div class="d-flex flex-column gap-3">
            <section class="bm-panel">
                <div class="bm-panel-head bm-c-people"><span class="bm-card-icon"><i class="fa-solid fa-id-card" aria-hidden="true"></i></span><h2>Details</h2></div>
                <form class="bm-panel-body bm-form" method="POST" action="{{ route('profile.update') }}">
                    @csrf
                    <div class="bm-form-row">
                        <div><label class="bm-label" for="name">Name</label><input type="text" id="name" name="name" class="form-control" value="{{ old('name', $user->name) }}" maxlength="255" required></div>
                        <div><label class="bm-label" for="email">Email (used to sign in)</label><input type="email" id="email" name="email" class="form-control" value="{{ old('email', $user->email) }}" maxlength="255" required></div>
                    </div>
                    <div><button type="submit" class="bm-btn bm-btn-primary"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Save details</button></div>
                </form>
            </section>

            <section class="bm-panel">
                <div class="bm-panel-head bm-c-academic"><span class="bm-card-icon"><i class="fa-solid fa-lock" aria-hidden="true"></i></span><h2>Change password</h2></div>
                <form class="bm-panel-body bm-form" method="POST" action="{{ route('profile.password') }}" autocomplete="off">
                    @csrf
                    <div><label class="bm-label" for="current_password">Current password</label><input type="password" id="current_password" name="current_password" class="form-control" autocomplete="current-password" required></div>
                    <div class="bm-form-row">
                        <div><label class="bm-label" for="password">New password</label><input type="password" id="password" name="password" class="form-control" minlength="8" autocomplete="new-password" required></div>
                        <div><label class="bm-label" for="password_confirmation">Type it again</label><input type="password" id="password_confirmation" name="password_confirmation" class="form-control" minlength="8" autocomplete="new-password" required></div>
                    </div>
                    <p class="bm-help mb-0">At least 8 characters.</p>
                    <div><button type="submit" class="bm-btn bm-btn-primary"><i class="fa-solid fa-key" aria-hidden="true"></i> Change password</button></div>
                </form>
            </section>
        </div>

        <section class="bm-panel">
            <div class="bm-panel-head bm-c-website"><span class="bm-card-icon"><i class="fa-solid fa-camera" aria-hidden="true"></i></span><h2>Photo</h2></div>
            <form class="bm-panel-body bm-form text-center" method="POST" action="{{ route('profile.avatar') }}" enctype="multipart/form-data">
                @csrf
                <div class="cm-avatar-lg mx-auto">@if($avatar)<img src="{{ $avatar }}" alt="Your photo">@else{{ mb_strtoupper(mb_substr(trim($user->name), 0, 1)) }}@endif</div>
                <div><strong>{{ $user->name }}</strong><small class="d-block text-muted">{{ $roleLabel }}</small></div>
                <input type="file" name="avatar" class="form-control" accept="image/jpeg,image/png,image/webp,image/gif" required aria-label="Choose a photo">
                <small class="bm-help">JPG, PNG or WebP, up to 5 MB.</small>
                <div><button type="submit" class="bm-btn bm-btn-ghost"><i class="fa-solid fa-upload" aria-hidden="true"></i> Upload photo</button></div>
            </form>
        </section>
    </div>
</div>
@endsection
