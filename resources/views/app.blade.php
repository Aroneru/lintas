<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @class(['dark' => ($appearance ?? 'system') == 'dark'])>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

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
                background-color: #ffffff;
            }

            html.dark {
                background-color: #0e1a1d;
            }
        </style>

        <link rel="icon" href="/favicon.ico" sizes="any">
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">

        {{-- The largest picture of the page. Asked for before the scripts, which
             would otherwise take every connection a browser opens to a server --}}
        @isset($preloadImage)
            <link rel="preload" as="image" href="{{ $preloadImage }}" fetchpriority="high">
        @endisset

        {{-- Saves time when the map asks for its first tiles --}}
        @isset($tileServer)
            <link rel="preconnect" href="{{ $tileServer }}">
        @endisset

        @fonts

        @viteReactRefresh
        {{-- Also what a page only asks for later, so the browser can download everything at once --}}
        @vite(['resources/css/app.css', 'resources/js/i18n/'.app()->getLocale().'.ts', 'resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx", ...$extraScripts ?? []])
        <x-inertia::head>
            <title>{{ config('app.name') }}</title>
        </x-inertia::head>
    </head>
    <body class="font-sans antialiased">
        <x-inertia::app />
    </body>
</html>
