<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full scroll-smooth">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        <meta name="theme-color" content="#059669" media="(prefers-color-scheme: light)">
        <meta name="theme-color" content="#020617" media="(prefers-color-scheme: dark)">
        @php
            // Ijtimoiy tarmoq (Telegram/WhatsApp/X) oldindan ko'rinishi — global. Shaxsiy ma'lumot YO'Q: /s/{token} sahifalarida ham shu umumiy matn.
            $siteUrl = rtrim((string) config('app.url'), '/');
            $isShare = request()->is('s/*');
            $metaTitle = 'AvtoPasport — mashina tarixi so‘zda emas, ustaxona yozuvida';
            $metaDescription = 'Ustaxonalar VIN bo‘yicha qayd etgan va tasdiqlagan, o‘zgartirib bo‘lmaydigan xizmat tarixi: probeg grafigi, ishonch bali, ta’mirlar. Sotayotganda xaridorga bitta havola yuborasiz.';
        @endphp
        <title inertia>{{ $metaTitle }}</title>
        <meta name="description" content="{{ $metaDescription }}">
        @unless ($isShare)
            {{-- Xaridor havolasida (/s/{token}) token URL'da — canonical/og:url qo'yilmaydi, sahifa noindex. --}}
            <link rel="canonical" href="{{ $siteUrl.(request()->path() === '/' ? '/' : '/'.request()->path()) }}">
            <meta property="og:url" content="{{ $siteUrl.(request()->path() === '/' ? '/' : '/'.request()->path()) }}">
        @endunless
        <meta property="og:type" content="website">
        <meta property="og:site_name" content="AvtoPasport">
        <meta property="og:locale" content="uz_UZ">
        <meta property="og:title" content="{{ $metaTitle }}">
        <meta property="og:description" content="{{ $metaDescription }}">
        <meta property="og:image" content="{{ $siteUrl }}/images/og/avtopasport-og.jpg">
        <meta property="og:image:type" content="image/jpeg">
        <meta property="og:image:width" content="1200">
        <meta property="og:image:height" content="630">
        <meta property="og:image:alt" content="Ustaxona: kapoti ochiq mashina. Yozuv: Mashina tarixi — so‘zda emas, ustaxona yozuvida. AvtoPasport">
        <meta name="twitter:card" content="summary_large_image">
        <meta name="twitter:title" content="{{ $metaTitle }}">
        <meta name="twitter:description" content="{{ $metaDescription }}">
        <meta name="twitter:image" content="{{ $siteUrl }}/images/og/avtopasport-og.jpg">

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
