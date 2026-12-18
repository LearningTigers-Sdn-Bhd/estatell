<!DOCTYPE html>
@php($themePackage = $page['props']['themePackage'] ?? null)
@php($publicPages = ['landing', 'services/show', 'for/show', 'legal/terms', 'legal/privacy', 'contact', 'blog/index', 'blog/category', 'blog/show'])
@php($isPublicPage = in_array($page['component'], $publicPages, true))
@php($gtmContainerId = $isPublicPage ? config('services.google_tag_manager.container_id') : null)
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @class(['dark' => ($appearance ?? 'system') == 'dark']) @if ($themePackage) data-base="{{ $themePackage['baseColor'] }}" data-theme="{{ $themePackage['themeColor'] }}" @if ($themePackage['highContrast']) data-contrast="high" @endif @endif>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        @unless ($isPublicPage)
            <meta name="robots" content="noindex">
        @endunless

        {{-- Google Tag Manager, on the public pages only. See docs/deployment/production_environment.md#search-visibility --}}
        @if ($gtmContainerId)
            <script>(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':
            new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],
            j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src=
            'https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);
            })(window,document,'script','dataLayer',@js($gtmContainerId));
            {{-- Leaving the public pages reloads in full, so GTM never runs on a staff page. --}}
            document.addEventListener('inertia:navigate', function (event) {
                if (!@js($publicPages).includes(event.detail.page.component)) { window.location.reload(); }
            });</script>
        @endif

        {{-- Inline script to detect system dark mode preference and apply it immediately --}}
        <script>
            (function() {
                const appearance = '{{ $appearance ?? "system" }}';

                if (appearance === 'system') {
                    const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;

                    if (prefersDark) {
                        document.documentElement.classList.add('dark');
                    }
                }
            })();
        </script>

        {{-- Inline style to set the HTML background color based on our theme in app.css --}}
        <style>
            html {
                background-color: oklch(1 0 0);
            }

            html.dark {
                background-color: oklch(0.145 0 0);
            }
        </style>

        @if ($page['component'] === 'landing')
            <noscript><style>[data-welcome-screen] { display: none; }</style></noscript>
        @endif

        <link rel="icon" href="/favicon.ico" sizes="any">
        <link rel="icon" href="/icon.png" type="image/png">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">

        @fonts

        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
        <x-inertia::head>
            <title>{{ config('app.name', 'Laravel') }}</title>
        </x-inertia::head>
    </head>
    <body class="font-sans antialiased">
        @if ($gtmContainerId)
            <noscript><iframe src="https://www.googletagmanager.com/ns.html?id={{ urlencode($gtmContainerId) }}" height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>
        @endif
        <x-inertia::app />
    </body>
</html>
