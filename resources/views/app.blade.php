<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ config('app.name', 'Secretos') }}</title>
    <link rel="icon" href="{{ asset('secretos_ojo_candado.ico') }}" sizes="any">
    <link rel="apple-touch-icon" href="{{ asset('img/icon-192.png') }}">
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <meta name="theme-color" content="#10b981">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="Secretos">
    <meta name="registro-abierto" content="{{ config('secretos.registro_abierto') ? '1' : '0' }}">
    @if (config('demo.enabled'))
    <meta name="demo-email" content="{{ config('demo.email') }}">
    <meta name="demo-password" content="{{ config('demo.password') }}">
    @endif
    @vite(['resources/css/app.css', 'resources/js/app.ts'])
</head>
<body class="antialiased">
    <div id="app"></div>
</body>
</html>
