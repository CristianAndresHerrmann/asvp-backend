<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title inertia>{{ config('app.name', 'ASVP') }}</title>
    @viteReactRefresh
    @vite(['src/app.tsx'])
    @inertiaHead
</head>
<body class="antialiased bg-slate-950 text-slate-100">
    @inertia
</body>
</html>
