{{-- First-time setup: main admin account + first business --}}
<div class="cm-auth-steps"><span>1 · Admin account</span><span>2 · First business</span></div>
<h1>{{ $heading }}</h1>
<p class="cm-auth-lead">Create the main administrator account and your first business. This is only asked once.</p>
@include('partials.flash')
<form method="POST" action="{{ route('auth.register.post') }}" class="bm-form">
    @csrf
    <div>
        <label class="bm-label" for="name">Full name</label>
        <div class="cm-auth-field"><i class="fa-regular fa-user" aria-hidden="true"></i>
            <input type="text" class="form-control" id="name" name="name" value="{{ old('name') }}" required autofocus autocomplete="name"></div>
    </div>
    <div>
        <label class="bm-label" for="email">Email address <small>used to sign in</small></label>
        <div class="cm-auth-field"><i class="fa-regular fa-envelope" aria-hidden="true"></i>
            <input type="email" class="form-control" id="email" name="email" value="{{ old('email') }}" required autocomplete="username" placeholder="name@company.com"></div>
    </div>
    <div class="bm-form-row">
        <div>
            <label class="bm-label" for="password">Password</label>
            <div class="cm-auth-field"><i class="fa-solid fa-lock" aria-hidden="true"></i>
                <input type="password" class="form-control" id="password" name="password" minlength="8" required autocomplete="new-password" placeholder="8+ characters"></div>
        </div>
        <div>
            <label class="bm-label" for="password_confirmation">Confirm password</label>
            <div class="cm-auth-field"><i class="fa-solid fa-lock" aria-hidden="true"></i>
                <input type="password" class="form-control" id="password_confirmation" name="password_confirmation" minlength="8" required autocomplete="new-password"></div>
        </div>
    </div>
    <div>
        <label class="bm-label" for="business_name">Business name</label>
        <div class="cm-auth-field"><i class="fa-solid fa-store" aria-hidden="true"></i>
            <input type="text" class="form-control" id="business_name" name="business_name" value="{{ old('business_name') }}" required placeholder="e.g. Rahman Money Exchange"></div>
    </div>
    <button type="submit" class="cm-auth-submit">Create workspace <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></button>
</form>
