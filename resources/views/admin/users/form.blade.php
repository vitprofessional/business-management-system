@extends('include')
@section('backTitle') {{ $user ? 'Edit user' : 'Add user' }} @endsection
@section('bodyTitleFrist') {{ $user ? 'Edit user' : 'Add user' }} @endsection
@section('cmBare') 1 @endsection
@section('bodyContent')
@php
    $editing = (bool) $user;
    $allPerms = config('permissions');
    $myPerms = auth()->user()->isSuperAdmin() ? array_keys($allPerms) : (auth()->user()->permissions ?? []);
    $chosenPerms = old('permissions', $user->permissions ?? []);
    $chosenBiz = array_map('intval', old('businesses', $userBusinessIds ?? []));
    $role = old('role', $user->role ?? 'cashier');
@endphp
<div class="bm-page bm-c-people">
    @include('partials.page-head', [
        'icon' => $editing ? 'fa-user-pen' : 'fa-user-plus', 'title' => $editing ? 'Edit '.$user->name : 'Add user',
        'subtitle' => 'Super Admins can do everything. For other roles, tick the areas they may open.',
        'actions' => '<a class="bm-btn bm-btn-ghost bm-btn-sm" href="'.route('admin.users.index').'"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> All users</a>',
    ])
    @include('partials.flash')

    <form method="POST" action="{{ $editing ? route('admin.users.update', $user) : route('admin.users.store') }}" class="bm-layout bm-layout-wide2" autocomplete="off">
        @csrf
        @if($editing) @method('PUT') @endif
        <div class="d-flex flex-column gap-3">
            <section class="bm-panel">
                <div class="bm-panel-head bm-c-people"><span class="bm-card-icon"><i class="fa-solid fa-id-card" aria-hidden="true"></i></span><h2>Account</h2></div>
                <div class="bm-panel-body bm-form">
                    <div><label class="bm-label" for="name">Name</label><input class="form-control" id="name" name="name" value="{{ old('name', $user->name ?? '') }}" maxlength="255" required></div>
                    <div><label class="bm-label" for="email">Email (used to sign in)</label><input type="email" class="form-control" id="email" name="email" value="{{ old('email', $user->email ?? '') }}" maxlength="255" required></div>
                    <div><label class="bm-label" for="role">Role</label>
                        <select class="form-select" id="role" name="role" required data-role-select>
                            @foreach($roles as $k => $l)<option value="{{ $k }}" @selected($role === $k)>{{ $l }}</option>@endforeach
                        </select></div>
                    <div class="bm-form-row">
                        <div><label class="bm-label" for="password">Password @if($editing)<small>leave empty to keep</small>@endif</label><input type="password" class="form-control" id="password" name="password" minlength="8" autocomplete="new-password" @unless($editing) required @endunless></div>
                        <div><label class="bm-label" for="password_confirmation">Confirm password</label><input type="password" class="form-control" id="password_confirmation" name="password_confirmation" minlength="8" autocomplete="new-password" @unless($editing) required @endunless></div>
                    </div>
                    <p class="bm-help mb-0">At least 8 characters.</p>
                </div>
            </section>

            <section class="bm-panel">
                <div class="bm-panel-head bm-c-website"><span class="bm-card-icon"><i class="fa-solid fa-store" aria-hidden="true"></i></span><h2>Businesses</h2></div>
                <div class="bm-panel-body bm-form">
                    @forelse($businesses as $b)
                        <div class="form-check"><input class="form-check-input" type="checkbox" name="businesses[]" value="{{ $b->id }}" id="biz_{{ $b->id }}" @checked(in_array((int) $b->id, $chosenBiz, true))>
                            <label class="form-check-label" for="biz_{{ $b->id }}">{{ $b->name }}</label></div>
                    @empty
                        <p class="bm-empty mb-0">You have no businesses to share.</p>
                    @endforelse
                    <div class="form-check mt-2"><input class="form-check-input" type="checkbox" id="needNewBiz" name="need_new_business" value="1" @checked(old('need_new_business', $user->need_new_business ?? false))>
                        <label class="form-check-label" for="needNewBiz">Ask this user to create their own business at first sign-in</label></div>
                    <p class="bm-help mb-0">The user can only open the businesses ticked here.</p>
                </div>
            </section>
        </div>

        <section class="bm-panel" data-perm-panel>
            <div class="bm-panel-head bm-c-academic"><span class="bm-card-icon"><i class="fa-solid fa-key" aria-hidden="true"></i></span><h2>What they can do</h2></div>
            <div class="bm-panel-body">
                <p class="bm-help" data-perm-super @if($role !== 'superAdmin') hidden @endif><i class="fa-solid fa-circle-info" aria-hidden="true"></i> A Super Admin can open everything, so these ticks are ignored.</p>
                <div class="d-flex gap-2 mb-2">
                    <button type="button" class="bm-btn bm-btn-ghost bm-btn-sm" data-perm-all>Tick all</button>
                    <button type="button" class="bm-btn bm-btn-ghost bm-btn-sm" data-perm-none>Clear</button>
                </div>
                <div class="cm-perm-grid">
                    @foreach($allPerms as $key => $label)
                        @php $allowed = in_array($key, $myPerms, true); @endphp
                        <label class="cm-perm {{ $allowed ? '' : 'is-off' }}" for="perm_{{ Str::slug($key) }}">
                            <input class="form-check-input" type="checkbox" name="permissions[]" value="{{ $key }}" id="perm_{{ Str::slug($key) }}" @checked(in_array($key, $chosenPerms, true)) @disabled(!$allowed)>
                            <span>{{ $label }}</span>
                        </label>
                    @endforeach
                </div>
            </div>
            <div class="bm-panel-foot">
                <button type="submit" class="bm-btn bm-btn-primary"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> {{ $editing ? 'Save changes' : 'Create user' }}</button>
                <a href="{{ route('admin.users.index') }}" class="bm-btn bm-btn-ghost">Cancel</a>
            </div>
        </section>
    </form>
</div>
@push('pageScripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    var panel = document.querySelector('[data-perm-panel]');
    var boxes = panel.querySelectorAll('input[name="permissions[]"]:not([disabled])');
    panel.querySelector('[data-perm-all]').addEventListener('click', function () { boxes.forEach(function (b) { b.checked = true; }); });
    panel.querySelector('[data-perm-none]').addEventListener('click', function () { boxes.forEach(function (b) { b.checked = false; }); });
    var role = document.querySelector('[data-role-select]');
    role.addEventListener('change', function () { panel.querySelector('[data-perm-super]').hidden = role.value !== 'superAdmin'; });
});
</script>
@endpush
@endsection
