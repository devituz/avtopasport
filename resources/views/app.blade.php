<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full scroll-smooth">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        <meta name="theme-color" content="#059669" media="(prefers-color-scheme: light)">
        <meta name="theme-color" content="#020617" media="(prefers-color-scheme: dark)">
        <meta name="description" content="AvtoPasport — avtomobilning ustaxonalar tasdiqlagan, o'zgartirib bo'lmaydigan xizmat tarixi.">

        <link rel="manifest" href="/manifest.webmanifest">
        <link rel="icon" type="image/svg+xml" href="/icon.svg">
        <link rel="apple-touch-icon" href="/icon.svg">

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
