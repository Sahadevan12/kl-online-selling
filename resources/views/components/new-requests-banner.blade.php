@props(['count' => 0])

@if ($count > 0)
    <a href="{{ route('requests.index') }}" wire:navigate
       class="mb-6 flex items-center gap-3 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900 hover:bg-amber-100">
        <span class="flex h-8 min-w-8 items-center justify-center rounded-full bg-amber-500 px-2 font-bold text-white">{{ $count }}</span>
        <span class="flex-1">New {{ Str::plural('request', $count) }} from customers on the stock link. Reserve or decline them.</span>
        <span class="font-semibold">Open →</span>
    </a>
@endif
