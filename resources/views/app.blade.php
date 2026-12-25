<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ $theme ?? 'default' }}" @class(['dark' => ($appearance ?? 'system') == 'dark'])>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <script>
            (function () {
                const validThemes = ['default', 'noc-emerald', 'midnight-telemetry'];
                try {
                    const storedTheme = localStorage.getItem('theme');
                    if (storedTheme && validThemes.includes(storedTheme)) {
                        document.documentElement.dataset.theme = storedTheme;
                    }

                    const appearance = localStorage.getItem('appearance') || '{{ $appearance ?? 'system' }}';
                    const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
                    const isDark = appearance === 'dark' || (appearance === 'system' && prefersDark);
                    document.documentElement.classList.toggle('dark', isDark);
                    document.documentElement.style.colorScheme = isDark ? 'dark' : 'light';
                } catch (_) {
                    // Ignore storage errors in restricted contexts
                }
            })();
        </script>

        <link rel="icon" href="/favicon.ico" sizes="any">
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">

        @fonts

        @vite(['resources/css/app.css', 'resources/js/app.ts'])
        <x-inertia::head>
            <title>{{ config('app.name', 'Laravel') }}</title>
        </x-inertia::head>
    </head>
    <body class="font-sans antialiased">
        <x-inertia::app />
    </body>
</html>
