{{-- Shared shell for sign-in / first-time setup pages --}}
@php
    $cmName = (\App\Models\Config::get('site_name') ?: 'Cash Manager');
    $cmTagline = \App\Models\Config::get('site_tagline') ?: 'Business cash management';
    $cmLogoUrl = \App\Support\Media::url(\App\Models\Config::get('logo_path') ?: \App\Models\Config::get('sidebar_logo_path'));
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') · {{ $cmName }}</title>
    <link rel="shortcut icon" href="{{ asset('public/projectFile/home/assets/images/favicon.ico') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700&family=Hind+Siliguri:wght@400;600&display=swap" rel="stylesheet">
    <link href="{{ asset('public/projectFile/home/assets/css/bootstrap.min.css') }}" rel="stylesheet">
    <link href="{{ asset('public/projectFile/home/assets/css/icons.min.css') }}" rel="stylesheet">
    <link href="{{ asset('public/css/bm-modern.css') }}?v={{ @filemtime(public_path('css/bm-modern.css')) }}" rel="stylesheet">
    <link href="{{ asset('public/css/cm-app.css') }}?v={{ @filemtime(public_path('css/cm-app.css')) }}" rel="stylesheet">
</head>
<body class="bm-modern cm-auth-body">
    @php
        $cmBrand = function ($extra = '') use ($cmName, $cmTagline, $cmLogoUrl) {
            return '<div class="cm-auth-brand '.$extra.'"><span class="cm-auth-logo">'
                .($cmLogoUrl ? '<img src="'.e($cmLogoUrl).'" alt="">' : '<i class="fa-solid fa-sack-dollar" aria-hidden="true"></i>')
                .'</span><span class="cm-auth-brand-name">'.e($cmName).'<span class="cm-auth-brand-sub">'.e($cmTagline).'</span></span></div>';
        };
    @endphp
    <main class="cm-auth">
        <section class="cm-auth-side" aria-hidden="true">
            {!! $cmBrand() !!}
            <div class="cm-auth-pitch">
                <span class="cm-auth-kicker">Finance workspace</span>
                <h2>Every taka of your business, accounted for.</h2>
                <p>Client balances, bank and mobile accounts, investors and the day's closing, kept in one clear set of books.</p>
                <ul class="cm-auth-points">
                    <li><i class="fa-solid fa-scale-balanced"></i><span>Live capital<small>Bank, mobile and cash in hand, minus what you owe</small></span></li>
                    <li><i class="fa-solid fa-users"></i><span>Client statements<small>Who owes whom, with print-ready reports</small></span></li>
                    <li><i class="fa-solid fa-clipboard-check"></i><span>Daily closing<small>The whole day on one page</small></span></li>
                </ul>
            </div>
            <div class="cm-auth-legal"><span>© {{ date('Y') }} {{ $cmName }}</span><span><i class="fa-solid fa-lock"></i> Private, staff-only access</span></div>
        </section>
        <section class="cm-auth-main">
            <div class="cm-auth-card">
                {!! $cmBrand('cm-auth-mobile-brand') !!}
                @yield('content')
            </div>
        </section>
    </main>
</body>
</html>
