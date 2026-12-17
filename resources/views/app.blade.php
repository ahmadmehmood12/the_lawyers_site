@php($locale = app()->getLocale())
@php($siteName = \App\Models\Setting::get('site_name') ?: config('app.name'))
@php($favicon = \App\Models\Setting::get('site_favicon_path'))
@php($palette = \App\Services\Branding\BrandPalette::current())
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', $locale) }}" dir="{{ $locale === 'ur' ? 'rtl' : 'ltr' }}"
      class="{{ (auth()->user()?->theme ?? 'system') === 'dark' ? 'dark' : '' }}"
      data-theme-preference="{{ auth()->user()?->theme ?? 'system' }}"
      data-site-theme="{{ $palette->preset }}"
      style="{{ $palette->inlineStyle() }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        @if ($favicon)
            <link rel="icon" href="{{ \App\Support\PublicFile::url($favicon) }}">
        @else
            {{-- Munsifi icons (branding/favicon); an icon uploaded in Admin, Settings, Branding replaces them. --}}
            <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="48x48">
            <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
        @endif
        <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
        <link rel="manifest" href="{{ asset('site.webmanifest') }}">
        <meta name="application-name" content="{{ $siteName }}">
        <meta name="theme-color" content="{{ $palette->primaryScale()[900] }}">
        <script>
            (function () {
                // Light by default; dark only after the person picks it with the theme button.
                var stored = null;
                try { stored = localStorage.getItem('theme'); } catch (e) {}
                var pref = document.documentElement.dataset.themePreference || stored || 'light';
                if (pref === 'dark') {
                    document.documentElement.classList.add('dark');
                }
            })();
        </script>
        @routes
        @fonts
        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.tsx'])
        {!! \App\Support\Typography::headTags($locale) !!}
        <x-inertia::head>
            <title>{{ $siteName }}</title>
        </x-inertia::head>
    </head>
    <body class="font-sans antialiased">
        <x-inertia::app />
    </body>
</html>
