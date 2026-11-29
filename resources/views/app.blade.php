@php
    // SEO va havola oldindan ko'rinishi (Telegram, WhatsApp, Facebook, X, Google) — App\Support\Seo.
    // Controller withViewData(['meta' => …]) bersa o'sha (landing, /s/{token}), aks holda sahifa komponenti bo'yicha.
    // Crawler JS'ni bajarmaydi: bu teglar faqat birinchi HTML javobida, Inertia ularga tegmaydi (inertia atributi yo'q).
    /** @var array<string, mixed> $seo */
    $seo = isset($meta) && is_array($meta) ? $meta : \App\Support\Seo::forPage(request(), $page ?? []);
    $seoImage = $seo['image'];
@endphp
<!DOCTYPE html>
<html lang="{{ $seo['lang'] }}" class="h-full scroll-smooth">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        <meta name="theme-color" content="#059669" media="(prefers-color-scheme: light)">
        <meta name="theme-color" content="#020617" media="(prefers-color-scheme: dark)">
        <meta name="application-name" content="AvtoPasport">
        <meta name="apple-mobile-web-app-title" content="AvtoPasport">
        <meta name="format-detection" content="telephone=no">

        <title inertia>{{ $seo['title'] }}</title>
        <meta name="description" content="{{ $seo['description'] }}">
        <meta name="robots" content="{{ $seo['robots'] }}">
        @if ($seo['referrer'])
            <meta name="referrer" content="{{ $seo['referrer'] }}">
        @endif
        @if ($seo['canonical'])
            <link rel="canonical" href="{{ $seo['canonical'] }}">
        @endif
        @foreach ($seo['alternates'] as $hreflang => $href)
            <link rel="alternate" hreflang="{{ $hreflang }}" href="{{ $href }}">
        @endforeach

        <meta property="og:type" content="{{ $seo['og_type'] }}">
        <meta property="og:site_name" content="AvtoPasport">
        <meta property="og:locale" content="{{ $seo['og_locale'] }}">
        @foreach ($seo['og_locale_alternate'] as $ogLocale)
            <meta property="og:locale:alternate" content="{{ $ogLocale }}">
        @endforeach
        @if ($seo['url'])
            <meta property="og:url" content="{{ $seo['url'] }}">
        @endif
        <meta property="og:title" content="{{ $seo['og_title'] }}">
        <meta property="og:description" content="{{ $seo['og_description'] }}">
        <meta property="og:image" content="{{ $seoImage['url'] }}">
        @if (str_starts_with($seoImage['url'], 'https://'))
            <meta property="og:image:secure_url" content="{{ $seoImage['url'] }}">
        @endif
        <meta property="og:image:type" content="{{ $seoImage['type'] }}">
        <meta property="og:image:width" content="{{ $seoImage['width'] }}">
        <meta property="og:image:height" content="{{ $seoImage['height'] }}">
        <meta property="og:image:alt" content="{{ $seoImage['alt'] }}">
        <meta name="twitter:card" content="summary_large_image">
        <meta name="twitter:title" content="{{ $seo['og_title'] }}">
        <meta name="twitter:description" content="{{ $seo['og_description'] }}">
        <meta name="twitter:image" content="{{ $seoImage['url'] }}">
        <meta name="twitter:image:alt" content="{{ $seoImage['alt'] }}">
        @foreach ($seo['json_ld'] as $jsonLd)
            <script type="application/ld+json">{!! json_encode($jsonLd, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
        @endforeach

        <link rel="manifest" href="/manifest.webmanifest">
        <link rel="icon" type="image/svg+xml" href="/icon.svg">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">
        <link rel="icon" href="/favicon.ico" sizes="32x32">

        @if (($page['component'] ?? null) === 'Home')
            {{-- Landing LCP rasmi (hero) — JS yuklanishini kutmasdan. Variantlar Components/landing/Photo.tsx bilan bir xil. --}}
            <link rel="preload" as="image" type="image/avif" fetchpriority="high" imagesizes="100vw"
                imagesrcset="/images/landing/hero-workshop-640.avif 640w, /images/landing/hero-workshop-1280.avif 1280w, /images/landing/hero-workshop-1920.avif 1920w, /images/landing/hero-workshop-2560.avif 2560w">
        @endif

        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700&display=swap" rel="stylesheet" />

        {{-- Mavzu (yorug'/qorong'i) — sahifa chizilishidan oldin, miltillash bo'lmasin. --}}
        <script>
            (function () {
                var theme = null;
                try { theme = localStorage.getItem('theme'); } catch (e) {}
                var dark = theme === 'dark' || (theme !== 'light' && window.matchMedia('(prefers-color-scheme: dark)').matches);
                document.documentElement.classList.toggle('dark', dark);
                if (theme) document.documentElement.dataset.theme = theme;
            })();
        </script>

        @routes
        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.tsx', "resources/js/Pages/{$page['component']}.tsx"])
        @inertiaHead
    </head>
    <body class="h-full bg-slate-50 font-sans text-slate-900 antialiased dark:bg-slate-950 dark:text-slate-100">
        @inertia
    </body>
</html>
