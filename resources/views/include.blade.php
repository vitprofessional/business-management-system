<!doctype html>
<html lang="en" dir="ltr" data-bs-theme="light">
    <head>
        <meta charset="utf-8" />
        @php
            $user = auth()->user();
            $businesses = $user ? ($user->businesses ?? collect()) : collect();
            $currentBizId = session('business_id');
            $businessName = optional($businesses->firstWhere('id', $currentBizId))->name
                ?? optional($businesses->first())->name
                ?? config('app.name');

            $sectionTitle = trim((string) $__env->yieldContent('backTitle'));
            $routeTitle = \Illuminate\Support\Facades\Route::currentRouteName();
            if ($routeTitle) {
                $routeTitle = str_replace(['.', '-'], [' ', ' '], $routeTitle);
                $routeTitle = preg_replace('/(?<!^)([A-Z])/', ' $1', $routeTitle);
                $routeTitle = trim(preg_replace('/\s+/', ' ', $routeTitle));
                $routeTitle = ucwords($routeTitle);
            }
            $pageTitle = trim(
                ($businessName ? $businessName.' | ' : '') .
                ($routeTitle ?: ($sectionTitle ?: 'Dashboard'))
            );
        @endphp
        <title>{{ $pageTitle }}</title>
        <meta name="viewport" content="width=device-width, initial-scale=1" />
        <meta name="csrf-token" content="{{ csrf_token() }}" />
        <link rel="shortcut icon" href="{{ asset('/public/projectFile/home') }}/assets/images/favicon.ico" />
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800&family=Hind+Siliguri:wght@400;500;600;700&display=swap" rel="stylesheet">

        {{-- Bootstrap 5.3 + icons (Font Awesome 6, iconoir, line-awesome) are local, so the app works offline --}}
        <link href="{{ asset('/public/projectFile/home') }}/assets/css/bootstrap.min.css" rel="stylesheet" />
        <link href="{{ asset('/public/projectFile/home') }}/assets/css/icons.min.css" rel="stylesheet" />
        <link href="{{ asset('/public/projectFile/home') }}/assets/css/app.min.css" rel="stylesheet" />
        <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/simple-datatables@9.0.0/dist/style.css" />
        <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css" />
        {{-- Same icon-tile theme as Bank Manager --}}
        <link rel="stylesheet" href="{{ asset('public/css/calculas.css') }}?v={{ @filemtime(public_path('css/calculas.css')) }}">
        <link rel="stylesheet" href="{{ asset('public/css/bm-modern.css') }}?v={{ @filemtime(public_path('css/bm-modern.css')) }}">
        <link rel="stylesheet" href="{{ asset('public/css/cm-app.css') }}?v={{ @filemtime(public_path('css/cm-app.css')) }}">
        @stack('styles')
    </head>
    <body class="calculas-app bm-modern">
        @php
            $cmModules = $user ? \App\Support\ModuleRegistry::modules($user) : [];
            $cmLocation = $user ? \App\Support\ModuleRegistry::locate(\Illuminate\Support\Facades\Route::currentRouteName(), $user) : null;
            $cmIsHome = request()->routeIs('dashboard');
            $cmLogo = \App\Models\Config::get('sidebar_logo_path') ?: \App\Models\Config::get('logo_path');
            $cmInitial = mb_strtoupper(mb_substr(trim($user->name ?? 'U'), 0, 1));
            $cmAvatar = ($user && $user->avatar)
                ? \App\Support\Media::url($user->avatar)
                : null;
            $cmRole = $user ? (\App\Http\Controllers\Admin\UserController::ROLES[$user->role] ?? 'User') : '';
        @endphp
        <a class="bm-skip-link" href="#main-content">Skip to content</a>

        <header class="bm-topbar noprint d-print-none">
            <div class="bm-topbar-inner">
                <a class="bm-brand" href="{{ route('dashboard') }}">
                    @if($cmLogo)
                        <img src="{{ \App\Support\Media::url($cmLogo) }}" alt="" width="40" height="40">
                    @else
                        <span class="bm-brand-mark"><i class="fa-solid fa-sack-dollar" aria-hidden="true"></i></span>
                    @endif
                    <span class="bm-brand-copy">
                        <span class="bm-brand-name">{{ $businessName }}</span>
                        <span class="bm-brand-sub">{{ (\App\Models\Config::get('site_name') ?: 'Cash Manager') }}</span>
                    </span>
                </a>

                @auth
                <div class="bm-menu-search" data-bm-search>
                    <label for="bmMenuSearch" class="visually-hidden">Search menu</label>
                    <i class="fa-solid fa-magnifying-glass bm-search-icon" aria-hidden="true"></i>
                    <input id="bmMenuSearch" type="search" placeholder="Search menu (Ctrl+K)" autocomplete="off" aria-controls="bmMenuResults" aria-expanded="false">
                    <nav id="bmMenuResults" class="bm-menu-results" aria-label="Menu search results" hidden>
                        @foreach($cmModules as $cmMod)
                            @foreach($cmMod['items'] as $cmItem)
                                <a href="{{ route($cmItem['route']) }}" data-search-text="{{ $cmMod['label'] }} {{ $cmItem['label'] }} {{ $cmItem['hint'] }}">
                                    <span class="bm-result-icon bm-c-{{ $cmItem['palette'] }}"><i class="fa-solid {{ $cmItem['icon'] }}" aria-hidden="true"></i></span>
                                    <span><strong>{{ $cmItem['label'] }}</strong><small>{{ $cmMod['label'] }} · {{ $cmItem['hint'] }}</small></span>
                                </a>
                            @endforeach
                        @endforeach
                        <p data-bm-search-empty hidden>No menu found</p>
                    </nav>
                </div>

                <div class="bm-topbar-actions">
                    @if($businesses->count() > 1)
                        @include('partials.business-switcher')
                    @endif
                    <div class="dropdown">
                        <button type="button" class="bm-user-pill" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Open account menu">
                            @if($cmAvatar)
                                <img src="{{ $cmAvatar }}" alt="" class="bm-user-avatar" style="object-fit:cover">
                            @else
                                <span class="bm-user-avatar" aria-hidden="true">{{ $cmInitial }}</span>
                            @endif
                            <span class="bm-user-copy">
                                <span class="bm-user-name">{{ $user->name }}</span>
                                <span class="bm-user-role">{{ $cmRole }}</span>
                            </span>
                            <i class="fa-solid fa-chevron-down bm-user-chevron" aria-hidden="true"></i>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end bm-account-dropdown">
                            <li><a class="dropdown-item" href="{{ route('profile.show') }}"><i class="fa-solid fa-id-badge" aria-hidden="true"></i> Profile & password</a></li>
                            <li><a class="dropdown-item" href="{{ route('business.index') }}"><i class="fa-solid fa-store" aria-hidden="true"></i> Businesses</a></li>
                            @if(\App\Support\ModuleRegistry::canOpen($user, 'settings.manage') && Route::has('settings.index'))
                                <li><a class="dropdown-item" href="{{ route('settings.index') }}"><i class="fa-solid fa-sliders" aria-hidden="true"></i> Settings</a></li>
                            @endif
                            @if(\App\Support\ModuleRegistry::canOpen($user, 'activity.view') && Route::has('activity.index'))
                                <li><a class="dropdown-item" href="{{ route('activity.index') }}"><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i> Activity log</a></li>
                            @endif
                            <li><hr class="dropdown-divider"></li>
                            <li>
                                <form method="POST" action="{{ route('auth.logout') }}">
                                    @csrf
                                    <button class="dropdown-item text-danger" type="submit"><i class="fa-solid fa-right-from-bracket" aria-hidden="true"></i> Log out</button>
                                </form>
                            </li>
                        </ul>
                    </div>
                </div>
                @endauth
            </div>
        </header>

        <div class="bm-context-strip noprint d-print-none">
            <div class="bm-context-inner cm-context-inner">
                @if($cmIsHome)
                    <h1 class="bm-greeting">
                        {{ \App\Support\Format::greeting() }}, {{ $user->name ?? '' }}
                        <span>· {{ \App\Support\Format::date() }}</span>
                    </h1>
                @else
                    <nav class="bm-breadcrumb" aria-label="Breadcrumb">
                        <a href="{{ route('dashboard') }}" class="bm-bc-home"><i class="fa-solid fa-house" aria-hidden="true"></i><span class="visually-hidden">Home</span></a>
                        @if($cmLocation)
                            <span class="bm-bc-sep" aria-hidden="true"><i class="fa-solid fa-chevron-right"></i></span>
                            <a href="{{ route('module', $cmLocation['module']['slug']) }}">{{ $cmLocation['module']['label'] }}</a>
                            <span class="bm-bc-sep" aria-hidden="true"><i class="fa-solid fa-chevron-right"></i></span>
                            @php
                                $cmCrumb = trim($__env->yieldContent('crumb'));
                                $cmItemLabel = $cmLocation['item']['label'];
                                if ($cmCrumb === '' && preg_match('/edit/i', (string) \Illuminate\Support\Facades\Route::currentRouteName())) {
                                    $cmItemLabel = preg_replace('/^Add /', 'Edit ', $cmItemLabel);
                                }
                            @endphp
                            @if($cmCrumb !== '')
                                <a href="{{ route($cmLocation['item']['route']) }}">{{ $cmItemLabel }}</a>
                                <span class="bm-bc-sep" aria-hidden="true"><i class="fa-solid fa-chevron-right"></i></span>
                                <span aria-current="page">{!! $cmCrumb !!}</span>
                            @else
                                <span aria-current="page">{{ $cmItemLabel }}</span>
                            @endif
                        @elseif(isset($module) && is_array($module) && request()->routeIs('module'))
                            <span class="bm-bc-sep" aria-hidden="true"><i class="fa-solid fa-chevron-right"></i></span>
                            <span aria-current="page">{{ $module['label'] }}</span>
                        @else
                            <span class="bm-bc-sep" aria-hidden="true"><i class="fa-solid fa-chevron-right"></i></span>
                            <span aria-current="page">{{ trim($__env->yieldContent('bodyTitleFrist')) ?: trim($__env->yieldContent('backTitle')) }}</span>
                        @endif
                    </nav>
                @endif
            </div>
        </div>

        <main class="bm-main app-content" id="main-content" tabindex="-1">
            @hasSection('cmBare')
            @else
                @php $cmPageTitle = trim($__env->yieldContent('bodyTitleFrist')); @endphp
                @if($cmPageTitle !== '' && !$cmIsHome && !request()->routeIs('module'))
                    <header class="bm-page-head cm-page-head bm-c-{{ $cmLocation['item']['palette'] ?? 'system' }}">
                        <span class="bm-head-icon"><i class="fa-solid {{ $cmLocation['item']['icon'] ?? 'fa-file-lines' }}" aria-hidden="true"></i></span>
                        <div class="bm-head-copy">
                            <h1>{{ $cmLocation['item']['label'] ?? $cmPageTitle }}</h1>
                            <p>{{ $cmLocation['item']['hint'] ?? trim($__env->yieldContent('bodyTitleEnd')) }}</p>
                        </div>
                    </header>
                @endif
            @endif
            @php
                $plTitle = trim($__env->yieldContent('printTitle'));
                if ($plTitle === '') {
                    $plTitle = e($cmLocation['item']['label'] ?? (trim($__env->yieldContent('bodyTitleFrist')) ?: 'Report'));
                }
            @endphp
            @include('partials.print-letterhead')
            <div class="row justify-content-center cm-content">
                @yield('bodyContent')
            </div>
            @include('partials.print-signoff')
            @php
                $cmPrintFoot = html_entity_decode(strip_tags($businessName.'  ·  '.$plTitle), ENT_QUOTES, 'UTF-8');
                $cmPrintFoot = addcslashes(str_replace(["\r", "\n", '<', '>'], ' ', $cmPrintFoot), '"\\');
            @endphp
            <style>@page { @bottom-left { content: "{!! $cmPrintFoot !!}"; } }</style>
        </main>

        <footer class="bm-footer noprint d-print-none">
            <div class="bm-footer-inner">
                <span>© {{ date('Y') }} Virtual IT Professional</span>
                <span>{{ (\App\Models\Config::get('site_name') ?: 'Cash Manager') }} — Business cash manager</span>
            </div>
        </footer>

        <!-- Global delete confirmation modal -->
        <div class="modal fade" id="confirmDeleteModal" tabindex="-1" aria-labelledby="confirmDeleteLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="confirmDeleteLabel">Confirm deletion</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <p class="mb-0" data-confirm-message>Are you sure you want to delete this record?</p>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="button" class="btn btn-danger" data-confirm-yes>Delete</button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Javascript  -->
        <!-- vendor js -->

        <script src="{{asset('/public/projectFile/home')}}/assets/libs/bootstrap/js/bootstrap.bundle.min.js"></script>
        <script src="https://cdn.jsdelivr.net/npm/simple-datatables@9.0.0/dist/umd/simple-datatables.js"></script>

        <!-- Centralized delete confirmation for all DELETE forms -->
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                var modalEl = document.getElementById('confirmDeleteModal');
                if (!modalEl || !window.bootstrap) return;

                var modal = new bootstrap.Modal(modalEl);
                var messageEl = modalEl.querySelector('[data-confirm-message]');
                var confirmBtn = modalEl.querySelector('[data-confirm-yes]');
                var pendingForm = null;
                var pendingAction = null;

                document.addEventListener('submit', function(e) {
                    var form = e.target;
                    if (!(form instanceof HTMLFormElement)) return;

                    var action = form.getAttribute('action') || '';
                    var isBulkDelete = /\/bulk-delete(?:$|\?)/.test(action);
                    var methodInput = Array.from(form.elements || []).find(function(el) {
                        return el.name === '_method';
                    });
                    var isDeleteMethod = !isBulkDelete && methodInput && methodInput.value && methodInput.value.toUpperCase() === 'DELETE';
                    var hasExplicitFlag = form.dataset.confirmDelete !== undefined;
                    if (!isDeleteMethod && !hasExplicitFlag) return;

                    if (form.dataset.confirming === 'yes') return; // already confirmed

                    e.preventDefault();
                    pendingForm = form;
                    pendingAction = function() {
                        var formToSubmit = pendingForm;
                        pendingForm = null;
                        pendingAction = null;
                        var submitAction = formToSubmit.getAttribute('action') || '';
                        if (/\/bulk-delete(?:$|\?)/.test(submitAction)) {
                            Array.from(formToSubmit.elements || []).forEach(function(el) {
                                if (el.name === '_method') el.disabled = true;
                            });
                            formToSubmit.setAttribute('method', 'POST');
                        }
                        delete formToSubmit.dataset.confirming;
                        formToSubmit.submit();
                    };
                    form.dataset.confirming = 'yes';
                    var customMsg = form.dataset.confirmMessage;
                    if (customMsg && messageEl) messageEl.textContent = customMsg;
                    else if (messageEl) messageEl.textContent = 'Are you sure you want to delete this record?';
                    modal.show();
                });

                document.addEventListener('click', function(e) {
                    var trigger = e.target.closest('[data-confirm-delete]');
                    if (!trigger) return;
                    if (trigger.tagName === 'FORM') return; // submit handler covers forms
                    e.preventDefault();
                    var customMsg = trigger.dataset.confirmMessage;
                    if (customMsg && messageEl) messageEl.textContent = customMsg;
                    else if (messageEl) messageEl.textContent = 'Are you sure you want to delete this record?';
                    pendingForm = null;
                    pendingAction = function() {
                        pendingAction = null;
                        var href = trigger.getAttribute('href');
                        if (href) window.location.href = href;
                    };
                    modal.show();
                });

                if (confirmBtn) {
                    confirmBtn.addEventListener('click', function() {
                        modal.hide();
                        if (pendingAction) {
                            var action = pendingAction;
                            pendingAction = null;
                            action();
                        } else if (pendingForm) {
                            var formToSubmit = pendingForm;
                            pendingForm = null;
                            delete formToSubmit.dataset.confirming;
                            formToSubmit.submit();
                        }
                    });
                }

                modalEl.addEventListener('hidden.bs.modal', function() {
                    if (pendingForm) {
                        delete pendingForm.dataset.confirming;
                        pendingForm = null;
                    }
                    pendingAction = null;
                });

                // Handle cancel/close buttons to properly dismiss modal
                var dismissButtons = modalEl.querySelectorAll('[data-bs-dismiss="modal"]');
                dismissButtons.forEach(function(btn) {
                    btn.addEventListener('click', function(e) {
                        e.preventDefault();
                        modal.hide();
                    });
                });
            });
        </script>

        <!-- Auto-enable simple data tables on every table (unless opted-out) -->
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                if (!window.simpleDatatables || !window.simpleDatatables.DataTable) return;
                var tables = document.querySelectorAll('table.table:not([data-no-datatable])');
                tables.forEach(function(tbl) {
                    if (tbl.dataset.datatableInit === 'yes') return;
                    tbl.dataset.datatableInit = 'yes';
                    try {
                        new simpleDatatables.DataTable(tbl, {
                            perPage: 10,
                            perPageSelect: [10, 25, 50, 100],
                            searchable: true,
                            labels: {
                                placeholder: 'Search...',
                                perPage: 'rows per page',
                                noRows: 'No matching records',
                                info: 'Showing {start} to {end} of {rows} entries'
                            }
                        });
                    } catch (err) {
                        console.error('DataTable init failed:', err);
                    }
                });
            });
        </script>

        <!-- Auto-dismiss alerts after a few seconds -->
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                var AUTO_DISMISS_MS = 6000;
                var alerts = document.querySelectorAll('.alert');
                alerts.forEach(function(el) {
                    setTimeout(function() {
                        try {
                            if (window.bootstrap && window.bootstrap.Alert) {
                                var inst = window.bootstrap.Alert.getOrCreateInstance(el);
                                inst.close();
                            } else {
                                // Fallback: fade then remove
                                el.classList.add('fade');
                                el.classList.remove('show');
                                setTimeout(function(){
                                    if (el && el.parentNode) el.parentNode.removeChild(el);
                                }, 400);
                            }
                        } catch (e) {
                            el.style.display = 'none';
                        }
                    }, AUTO_DISMISS_MS);
                });
            });
        </script>

        <script>
            // Menu search (Ctrl+K), same as Bank Manager
            (function () {
                var box = document.querySelector('[data-bm-search]');
                if (!box) { return; }
                var input = box.querySelector('input');
                var results = box.querySelector('.bm-menu-results');
                var links = Array.prototype.slice.call(results.querySelectorAll('a'));
                var empty = results.querySelector('[data-bm-search-empty]');
                var active = -1;
                function visible() { return links.filter(function (a) { return !a.hidden; }); }
                function setActive(i) {
                    var list = visible();
                    links.forEach(function (a) { a.classList.remove('is-active'); });
                    if (!list.length) { active = -1; return; }
                    active = (i + list.length) % list.length;
                    list[active].classList.add('is-active');
                    list[active].scrollIntoView({ block: 'nearest' });
                }
                function filter() {
                    var q = input.value.trim().toLowerCase();
                    links.forEach(function (a) { a.hidden = q !== '' && a.getAttribute('data-search-text').toLowerCase().indexOf(q) === -1; });
                    empty.hidden = visible().length > 0;
                    results.hidden = false;
                    input.setAttribute('aria-expanded', 'true');
                    setActive(0);
                }
                function close() { results.hidden = true; input.setAttribute('aria-expanded', 'false'); }
                input.addEventListener('focus', filter);
                input.addEventListener('input', filter);
                input.addEventListener('keydown', function (e) {
                    if (e.key === 'ArrowDown') { e.preventDefault(); setActive(active + 1); }
                    else if (e.key === 'ArrowUp') { e.preventDefault(); setActive(active - 1); }
                    else if (e.key === 'Enter') { var list = visible(); if (list[active]) { e.preventDefault(); window.location = list[active].href; } }
                    else if (e.key === 'Escape') { close(); input.blur(); }
                });
                document.addEventListener('click', function (e) { if (!box.contains(e.target)) { close(); } });
                document.addEventListener('keydown', function (e) {
                    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') { e.preventDefault(); input.focus(); input.select(); }
                });
            })();
        </script>
        <script src="{{ asset('/public/projectFile/home') }}/assets/libs/apexcharts/apexcharts.min.js"></script>
        <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
        <script src="{{ asset('public/js/cm-app.js') }}?v={{ @filemtime(public_path('js/cm-app.js')) }}"></script>
        @stack('pageScripts')
        <script src="{{ asset('/public/projectFile/home') }}/assets/js/DynamicSelect.js"></script>
        @stack('scripts')
    </body>
</html>
