@props(['title' => null])
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="description" content="{{ __('web.meta.description') }}">
    <meta name="theme-color" media="(prefers-color-scheme: light)" content="#1e3a2f">
    <meta name="theme-color" media="(prefers-color-scheme: dark)" content="#0b0d13">
    <title>{{ isset($title) ? $title.' · ' : '' }}{{ __('common.brand') }}</title>
    {{-- Tema ilk boyamadan önce uygulanır; koyu temada açık sayfa bir an parlamaz. --}}
    <script nonce="{{ \App\Http\Middleware\WebSecurityHeaders::nonce() }}">(function(){try{var t=localStorage.getItem("theme");if(t==="dark"||(t!=="light"&&matchMedia("(prefers-color-scheme: dark)").matches))document.documentElement.classList.add("dark");}catch(e){}})();</script>
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <link rel="apple-touch-icon" href="{{ asset('pwa/icon-192.png') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen">
    <a href="#icerik" class="sr-only z-50 rounded-[3px] bg-accent px-3 py-2 text-accent-ink focus:not-sr-only focus:fixed focus:top-3 focus:left-3">{{ __('common.skipLink') }}</a>
    {{ $slot }}
</body>
</html>
