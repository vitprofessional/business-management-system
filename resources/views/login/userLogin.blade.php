@extends('login.layout')
@section('title') {{ !empty($setupMode) ? 'First-time setup' : 'Sign in' }} @endsection
@section('content')
    @if(!empty($setupMode))
        @include('login.partials.setup-form', ['heading' => 'Set up your workspace'])
    @else
        <h1>Sign in</h1>
        <p class="cm-auth-lead">Welcome back. Enter your work email and password to continue.</p>
        @include('partials.flash')
        <form method="POST" action="{{ route('auth.login') }}" class="bm-form">
            @csrf
            <div>
                <label class="bm-label" for="email">Email address</label>
                <div class="cm-auth-field"><i class="fa-regular fa-envelope" aria-hidden="true"></i>
                    <input type="email" class="form-control" id="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username" placeholder="name@company.com"></div>
            </div>
            <div>
                <label class="bm-label" for="password">Password</label>
                <div class="cm-auth-field cm-pass"><i class="fa-solid fa-lock" aria-hidden="true"></i>
                    <input type="password" class="form-control" id="password" name="password" required autocomplete="current-password" placeholder="Your password">
                    <button type="button" class="cm-pass-toggle" aria-label="Show password" onclick="var i=document.getElementById('password');i.type=i.type==='password'?'text':'password';this.setAttribute('aria-label',i.type==='password'?'Show password':'Hide password');this.firstElementChild.className='fa-solid '+(i.type==='password'?'fa-eye':'fa-eye-slash');"><i class="fa-solid fa-eye" aria-hidden="true"></i></button></div>
            </div>
            <div class="cm-auth-row">
                <div class="form-check mb-0"><input class="form-check-input" type="checkbox" id="remember" name="remember" value="1"><label class="form-check-label" for="remember">Keep me signed in</label></div>
            </div>
            <button type="submit" class="cm-auth-submit">Sign in <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></button>
        </form>
        <div class="cm-auth-note"><i class="fa-solid fa-circle-info" aria-hidden="true"></i><span>Forgot your password? Ask your administrator to set a new one from Settings &amp; Users.</span></div>
    @endif
@endsection
