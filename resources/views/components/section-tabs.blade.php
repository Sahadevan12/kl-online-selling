@props(['tabs'])
{{-- Tabs joining the pages of one menu section. $tabs: list of [label, url, icon, active] --}}
<nav {{ $attributes->merge(['class' => 'no-scrollbar mb-6 flex gap-1 overflow-x-auto rounded-xl bg-white p-1 shadow-sm ring-1 ring-slate-200']) }} aria-label="Section">
    @foreach ($tabs as [$label, $url, $icon, $active])
        <a href="{{ $url }}" wire:navigate @if ($active) aria-current="page" @endif
           @class(['flex flex-1 items-center justify-center gap-2 whitespace-nowrap rounded-lg px-4 py-2.5 text-sm font-semibold transition sm:flex-none',
               'bg-brand-600 text-white shadow-sm' => $active,
               'text-slate-600 hover:bg-slate-100' => ! $active])>
            <x-icon :name="$icon" class="h-5 w-5" />{{ $label }}
        </a>
    @endforeach
</nav>
