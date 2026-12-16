@extends('login.layout')
@section('title') First-time setup @endsection
@section('content')
    @include('login.partials.setup-form', ['heading' => 'Create the admin account'])
    <div class="cm-auth-note"><i class="fa-solid fa-circle-info" aria-hidden="true"></i><span>Already set up? <a href="{{ route('login') }}">Sign in</a></span></div>
@endsection
