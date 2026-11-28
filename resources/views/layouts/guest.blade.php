<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>Sign in · {{ config('app.name', 'LuckyDesk') }}</title>

        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600,700&display=swap" rel="stylesheet" />

        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans text-slate-900 antialiased">
        <div class="flex min-h-screen flex-col items-center justify-center bg-gradient-to-br from-slate-900 via-slate-800 to-brand-900 px-4 py-10">
            <div class="mb-6 flex flex-col items-center text-center">
                <x-application-logo class="h-16 w-16 text-accent-400" />
                <div class="mt-3 text-2xl font-bold text-white">LuckyDesk</div>
                <div class="text-sm text-slate-300">{{ setting('shop_name') }}</div>
            </div>

            <div class="w-full max-w-md rounded-2xl bg-white px-6 py-6 shadow-xl sm:px-8">
                {{ $slot }}
            </div>

            <p class="mt-6 max-w-md text-center text-xs text-slate-400">
                Staff sign-in for the shop counter. Tickets are sold in person at the shop only.
            </p>
        </div>
    </body>
</html>
