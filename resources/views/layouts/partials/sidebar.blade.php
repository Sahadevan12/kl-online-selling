@php
    $groups = \App\Support\Navigation::groups(auth()->user());
@endphp

<div class="flex h-16 shrink-0 items-center gap-3 border-b border-white/10 px-5">
    <x-application-logo class="h-9 w-9 text-accent-400" />
    <div class="min-w-0">
        <div class="text-base font-bold leading-tight text-white">LuckyDesk</div>
        <div class="truncate text-xs text-slate-400" title="{{ setting('shop_name') }}">{{ setting('shop_name') }}</div>
    </div>
    <button type="button" x-on:click="sidebarOpen = false" class="ms-auto rounded p-1 text-slate-400 hover:text-white lg:hidden" aria-label="Close menu">
        <x-icon name="x" class="h-5 w-5" />
    </button>
</div>

<nav class="flex-1 space-y-6 overflow-y-auto px-3 py-5">
    @foreach ($groups as $group)
        <div>
            <div class="px-3 pb-2 text-[11px] font-semibold uppercase tracking-wider text-slate-500">{{ $group['label'] }}</div>
            <ul class="space-y-1">
                @foreach ($group['items'] as $item)
                    @php $active = request()->routeIs($item['active']); @endphp
                    <li>
                        <a href="{{ route($item['route']) }}" wire:navigate
                           @class([
                               'group flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition',
                               'bg-brand-600 text-white shadow-sm' => $active,
                               'text-slate-300 hover:bg-white/5 hover:text-white' => ! $active,
                           ])>
                            <x-icon :name="$item['icon']" @class(['h-5 w-5', 'text-white' => $active, 'text-slate-400 group-hover:text-white' => ! $active]) />
                            {{ $item['label'] }}
                        </a>
                    </li>
                @endforeach
            </ul>
        </div>
    @endforeach
</nav>

<div class="shrink-0 border-t border-white/10 px-5 py-4 text-xs text-slate-500">
    @if (setting('agency_number'))
        Agency No. <span class="font-semibold text-slate-300">{{ setting('agency_number') }}</span><br>
    @endif
    Counter sales only · Kerala
</div>
