@extends('include')
@section('backTitle') Users @endsection
@section('bodyTitleFrist') Users @endsection
@section('cmBare') 1 @endsection
@section('bodyContent')
@php $me = auth()->user(); @endphp
<div class="bm-page bm-c-people">
    @include('partials.page-head', [
        'icon' => 'fa-user-shield', 'title' => 'Users & access',
        'subtitle' => 'Who can sign in, which businesses they can open and what they are allowed to do.',
        'actions' => '<a class="bm-btn bm-btn-primary bm-btn-sm" href="'.route('admin.users.create').'"><i class="fa-solid fa-user-plus" aria-hidden="true"></i> Add user</a>',
    ])
    @include('partials.flash')

    <section class="bm-panel">
        <div class="bm-panel-head bm-c-people"><span class="bm-card-icon"><i class="fa-solid fa-users" aria-hidden="true"></i></span><h2>All users</h2></div>
        <div class="bm-panel-body">
            <div class="cm-list-tools" data-cm-filter>
                <div class="cm-search"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i><input type="search" class="form-control" placeholder="Search name or email" data-cm-search aria-label="Search users"></div>
                <div class="bm-chip-row m-0">
                    <button type="button" class="bm-pill-link is-on" data-cm-chip="all">All</button>
                    @foreach($roles as $k => $l)<button type="button" class="bm-pill-link" data-cm-chip="{{ $k }}">{{ $l }}</button>@endforeach
                </div>
            </div>
            <div class="bm-table-wrap">
                <table class="bm-table" data-no-datatable>
                    <thead><tr><th>User</th><th>Role</th><th>Businesses</th><th>Access</th><th class="bm-actions"><span class="visually-hidden">Actions</span></th></tr></thead>
                    <tbody>
                    @foreach($users as $u)
                        @php $perms = count($u->permissions ?? []); @endphp
                        <tr data-cm-row data-cm-kind="{{ $u->role }}" data-cm-text="{{ Str::lower($u->name.' '.$u->email) }}">
                            <td><strong>{{ $u->name }}</strong>@if($u->id === $me->id) <span class="bm-tag bm-c-attendance">You</span>@endif<small class="d-block text-muted">{{ $u->email }}</small></td>
                            <td><span class="bm-tag {{ $u->isSuperAdmin() ? 'bm-c-danger' : ($u->role === 'general admin' ? 'bm-c-academic' : 'bm-c-people') }}">{{ $roles[$u->role] ?? $u->role }}</span></td>
                            <td>@forelse($u->businesses as $b)<span class="bm-tag bm-c-website me-1">{{ $b->name }}</span>@empty<span class="text-muted">{{ $u->need_new_business ? 'Will create own' : 'None' }}</span>@endforelse</td>
                            <td>{{ $u->isSuperAdmin() ? 'Everything' : $perms.' of '.count(config('permissions')).' areas' }}</td>
                            <td><div class="bm-actions">
                                @if($me->isSuperAdmin() || (!$u->isSuperAdmin() && (int) $u->created_by === (int) $me->id))
                                <a href="{{ route('admin.users.edit', $u) }}" class="bm-icon-btn" title="Edit" aria-label="Edit {{ $u->name }}"><i class="fa-solid fa-pen" aria-hidden="true"></i></a>
                                @if($u->id !== $me->id)
                                <form method="POST" action="{{ route('admin.users.destroy', $u) }}" data-confirm-delete data-confirm-message="Delete user {{ $u->name }}? They will no longer be able to sign in.">@csrf @method('DELETE')
                                    <button type="submit" class="bm-icon-btn bm-icon-btn-danger" title="Delete" aria-label="Delete {{ $u->name }}"><i class="fa-solid fa-trash" aria-hidden="true"></i></button></form>
                                @endif
                                @endif
                            </div></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <p class="bm-empty" data-cm-none hidden>No user matches.</p>
        </div>
    </section>
</div>
@endsection
