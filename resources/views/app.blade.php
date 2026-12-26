<!DOCTYPE html>
@php($appearance = App\Support\Appearance::of(request()))
<html lang="{{ app()->getLocale() }}" data-mantine-color-scheme="{{ App\Support\Appearance::scheme($appearance['mode']) }}" data-mode="{{ $appearance['mode'] }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex">
    <link rel="icon" href="/icons/favicon.png" type="image/png" sizes="96x96">
    <link rel="manifest" href="/manifest.webmanifest?lang={{ app()->getLocale() }}">
    <link rel="apple-touch-icon" href="/icons/apple-touch-icon.png">
    <meta name="theme-color" content="#17603a">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="{{ __('Agamir Alo') }}">
    @viteReactRefresh
    @vite('resources/js/app.tsx')
    <x-inertia::head />
</head>
<body>
    <x-inertia::app />
</body>
</html>
