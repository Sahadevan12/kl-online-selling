<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ isset($title) && $title ? $title.' · ' : '' }}{{ config('app.name', 'LuckyDesk') }}</title>

        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600,700&display=swap" rel="stylesheet" />

        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @stack('head')
    </head>
    <body class="h-full bg-slate-100 font-sans text-slate-800 antialiased">
        <div x-data="{ sidebarOpen: false }"
             x-on:toggle-sidebar.window="sidebarOpen = ! sidebarOpen"
             x-on:keydown.escape.window="sidebarOpen = false"
             class="min-h-full lg:flex">

            {{-- Mobile / tablet overlay --}}
            <div x-cloak x-show="sidebarOpen" x-transition.opacity
                 class="fixed inset-0 z-30 bg-slate-900/50 lg:hidden"
                 x-on:click="sidebarOpen = false"></div>

            {{-- Sidebar --}}
            <aside :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full'"
                   class="fixed inset-y-0 left-0 z-40 flex w-64 -translate-x-full flex-col bg-slate-900 text-slate-300 transition-transform duration-200 lg:sticky lg:top-0 lg:h-screen lg:shrink-0 lg:translate-x-0">
                @include('layouts.partials.sidebar')
            </aside>

            {{-- Main column --}}
            <div class="flex min-w-0 flex-1 flex-col">
                <header class="sticky top-0 z-20 flex h-16 items-center gap-3 border-b border-slate-200 bg-white/95 px-4 backdrop-blur sm:px-6">
                    <button type="button" x-on:click="$dispatch('toggle-sidebar')"
                            class="-ms-1 rounded-lg p-2 text-slate-500 hover:bg-slate-100 hover:text-slate-700 lg:hidden"
                            aria-label="Open menu">
                        <x-icon name="bars" class="h-6 w-6" />
                    </button>

                    <div class="min-w-0 flex-1">
                        @isset($header)
                            {{ $header }}
                        @else
                            <h1 class="truncate text-lg font-semibold text-slate-900">{{ $title ?? 'LuckyDesk' }}</h1>
                        @endisset
                    </div>

                    <div x-data="{
                            now: '',
                            tick() { this.now = new Date().toLocaleString('en-IN', { timeZone: 'Asia/Kolkata', weekday: 'short', day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: true }) },
                            init() { this.tick(); this.timer = setInterval(() => this.tick(), 1000) },
                            destroy() { clearInterval(this.timer) }
                         }"
                         class="hidden items-center gap-1.5 rounded-lg bg-slate-100 px-3 py-1.5 text-xs font-medium tabular-nums text-slate-600 md:flex"
                         title="Indian Standard Time">
                        <x-icon name="clock" class="h-4 w-4" />
                        <span x-text="now"></span>
                    </div>

                    <livewire:layout.navigation />
                </header>

                <main class="flex-1 px-4 py-6 sm:px-6 lg:px-8">
                    {{ $slot }}
                </main>
            </div>
        </div>

        <x-toast />
        @stack('scripts')
    </body>
</html>
