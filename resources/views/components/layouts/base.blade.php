@props(['title', 'area'])
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <title>{{ $title }} · seatpay</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link rel="preload" href="{{ asset('fonts/alfa-slab-one-400.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="{{ asset('fonts/courier-prime-400.woff2') }}" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css', "resources/css/{$area}.css", 'resources/js/app.js'])
</head>
<body>
    <x-ui.connection />
    {{ $slot }}
</body>
</html>
