{{-- Mustaqil xato sahifasi: Vite'siz, inline CSS. Filament panellari (/admin, /workshop) va Inertia'siz so'rovlarda ko'rinadi. --}}
@php
    // Panel/Inertia'siz xato: til middleware'dan oldin aniqlanmagan bo'lishi mumkin.
    \App\Http\Middleware\SetLocale::applyFromRequest(request());
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title') · @yield('code') — AvtoPasport</title>
    <link rel="icon" type="image/svg+xml" href="/icon.svg">
    <script>
        (function () {
            var theme = null;
            try { theme = localStorage.getItem('theme'); } catch (e) {}
            var dark = theme === 'dark' || (theme !== 'light' && window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches);
            if (dark) document.documentElement.classList.add('dark');
        })();
    </script>
    <style>
        :root { --bg: #f8fafc; --card: #ffffff; --ring: #e2e8f0; --text: #0f172a; --muted: #475569; --soft: #64748b; --icon-bg: #f1f5f9; --btn2-bg: #ffffff; --btn2-hover: #f8fafc; }
        html.dark { --bg: #020617; --card: #0f172a; --ring: #1e293b; --text: #f1f5f9; --muted: #94a3b8; --soft: #94a3b8; --icon-bg: #0f172a; --btn2-bg: #0f172a; --btn2-hover: #1e293b; color-scheme: dark; }
        * { box-sizing: border-box; }
        html, body { height: 100%; margin: 0; }
        body { background: var(--bg); color: var(--text); font-family: Inter, ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; -webkit-font-smoothing: antialiased; display: flex; flex-direction: column; min-height: 100dvh; }
        header { border-bottom: 1px solid var(--ring); background: var(--card); padding-top: env(safe-area-inset-top); }
        .bar { max-width: 48rem; margin: 0 auto; height: 4rem; padding: 0 1rem; display: flex; align-items: center; }
        .logo { display: inline-flex; align-items: center; gap: .5rem; font-weight: 600; font-size: 1.125rem; letter-spacing: -.01em; color: var(--text); text-decoration: none; border-radius: .75rem; }
        .logo svg { width: 2rem; height: 2rem; }
        main { flex: 1; display: flex; align-items: center; justify-content: center; padding: 3rem 1rem; }
        .box { max-width: 28rem; text-align: center; }
        .icon { width: 4rem; height: 4rem; margin: 0 auto; display: grid; place-items: center; border-radius: 1.5rem; background: var(--icon-bg); color: var(--soft); box-shadow: inset 0 0 0 1px var(--ring); }
        .icon svg { width: 1.75rem; height: 1.75rem; }
        .code { margin: 1.5rem 0 0; font-size: .875rem; font-weight: 500; color: var(--soft); font-variant-numeric: tabular-nums; }
        h1 { margin: .25rem 0 0; font-size: 1.5rem; line-height: 2rem; font-weight: 600; letter-spacing: -.02em; }
        .text { margin: .75rem 0 0; color: var(--muted); line-height: 1.6; }
        .actions { margin-top: 2rem; display: flex; flex-direction: column; gap: .5rem; }
        @media (min-width: 640px) { .actions { flex-direction: row; justify-content: center; } }
        .btn { display: inline-flex; align-items: center; justify-content: center; min-height: 2.75rem; padding: 0 1rem; border-radius: .75rem; font-size: .875rem; font-weight: 500; text-decoration: none; cursor: pointer; border: 0; font-family: inherit; }
        .btn-primary { background: #059669; color: #fff; }
        .btn-primary:hover { background: #047857; }
        html.dark .btn-primary { background: #10b981; color: #022c22; }
        .btn-secondary { background: var(--btn2-bg); color: var(--text); box-shadow: inset 0 0 0 1px var(--ring); }
        .btn-secondary:hover { background: var(--btn2-hover); }
        .btn:focus-visible, .logo:focus-visible { outline: 2px solid #10b981; outline-offset: 2px; }
        footer { border-top: 1px solid var(--ring); padding: 1.25rem 1rem calc(1.25rem + env(safe-area-inset-bottom)); text-align: center; font-size: .875rem; color: var(--soft); }
    </style>
</head>
<body>
    <header>
        <div class="bar">
            <a class="logo" href="/" aria-label="{{ __('AvtoPasport bosh sahifa') }}">
                <svg viewBox="0 0 512 512" aria-hidden="true">
                    <path d="M256 34c58 34 122 52 178 58 13 1 22 12 22 25v128c0 118-80 200-188 240a36 36 0 0 1-24 0C136 445 56 363 56 245V117c0-13 9-24 22-25 56-6 120-24 178-58z" fill="#fff" stroke="#059669" stroke-width="30" stroke-linejoin="round"/>
                      <path d="M124.8 269.4A138 138 0 0 1 387.2 269.4" fill="none" stroke="#059669" stroke-width="30" stroke-linecap="round"/>
                      <g fill="none" stroke="#059669" stroke-width="22" stroke-linecap="round"><path d="M181.5 269.0L162.5 258.0"/><path d="M213.0 237.5L202.0 218.5"/><path d="M256.0 226.0L256.0 204.0"/><path d="M299.0 237.5L310.0 218.5"/><path d="M330.5 269.0L349.5 258.0"/></g>
                      <path d="M190 318l52 50 104-122" fill="none" stroke="#0f172a" stroke-width="40" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
                AvtoPasport
            </a>
        </div>
    </header>
    <main>
        <div class="box" data-error-page="@yield('code')">
            <div class="icon">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="12" cy="12" r="10"/><path d="M12 8v4"/><path d="M12 16h.01"/>
                </svg>
            </div>
            <p class="code">@yield('code')</p>
            <h1>@yield('title')</h1>
            <p class="text">@yield('message')</p>
            <div class="actions">
                @php
                    // Panel ichida bo'lsa — o'sha panelga, aks holda bosh sahifaga.
                    $panelHome = request()->is('admin', 'admin/*') ? '/admin' : (request()->is('workshop', 'workshop/*') ? '/workshop' : null);
                    // 403 da panelga qaytish yana 403 beradi — bosh sahifa/garaj taklif qilinadi.
                    if (trim($__env->yieldContent('code')) === '403') {
                        $panelHome = null;
                    }
                @endphp
                @if ($panelHome !== null)
                    <a class="btn btn-primary" href="{{ $panelHome }}">{{ __('Panelga qaytish') }}</a>
                    <a class="btn btn-secondary" href="{{ app()->getLocale() === 'ru' ? '/ru' : '/' }}">{{ __('Bosh sahifa') }}</a>
                @else
                    <a class="btn btn-primary" href="{{ app()->getLocale() === 'ru' ? '/ru' : '/' }}">{{ __('Bosh sahifa') }}</a>
                    @hasSection('retry')
                        <button type="button" class="btn btn-secondary" onclick="window.location.reload()">{{ __('Sahifani yangilash') }}</button>
                    @else
                        <a class="btn btn-secondary" href="/garage">{{ __('Garajga qaytish') }}</a>
                    @endif
                @endif
            </div>
        </div>
    </main>
    <footer>{{ __('Avtomobil xizmat tarixining raqamli pasporti') }} · © {{ date('Y') }}</footer>
</body>
</html>
