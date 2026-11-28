<div wire:poll.30s.visible>
    @php
        $hour = now()->hour;
        $greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
    @endphp

    <x-page-header :title="$greeting.', '.auth()->user()->name" :subtitle="now()->format('l, d F Y')">
        <x-slot name="actions">
            <x-share-stock-link />
            <a href="{{ route('sell.index') }}" wire:navigate class="btn-primary px-6 py-3 text-base"><x-icon name="ticket" class="h-5 w-5" /> Sell tickets</a>
        </x-slot>
    </x-page-header>

    @if ($myLines->isNotEmpty())
        <a href="{{ route('sell.checkout') }}" wire:navigate class="mb-6 flex items-center gap-3 rounded-xl border border-sky-200 bg-sky-50 p-4 text-sm text-sky-900 hover:bg-sky-100">
            <span class="flex h-9 min-w-9 items-center justify-center rounded-full bg-sky-600 px-2 font-bold text-white">{{ $myLines->sum(fn ($l) => $l->count()) }}</span>
            <span class="flex-1">You have tickets held for a sale in progress. Finish it before the hold runs out.</span>
            <span class="font-semibold">Continue →</span>
        </a>
    @endif

    <x-new-requests-banner :count="$newRequests" />

    @if ($activeReservations)
        <a href="{{ route('reservations.index') }}" wire:navigate class="mb-6 flex items-center gap-3 rounded-xl border border-violet-200 bg-violet-50 p-4 text-sm text-violet-900 hover:bg-violet-100">
            <x-icon name="phone" class="h-5 w-5" />
            <span class="flex-1">{{ $activeReservations }} phone {{ Str::plural('reservation', $activeReservations) }} waiting to be collected.</span>
            <span class="font-semibold">View →</span>
        </a>
    @endif

    <div class="mb-6 grid grid-cols-3 gap-3">
        <div class="card p-4 sm:p-5">
            <div class="text-xs font-semibold uppercase tracking-wide text-slate-500">My sales today</div>
            <div class="mt-1 text-2xl font-bold text-slate-900 sm:text-3xl">{{ $today['sales'] }}</div>
            @if ($cancelledToday)<div class="text-xs text-red-600">{{ $cancelledToday }} cancelled</div>@endif
        </div>
        <div class="card p-4 sm:p-5">
            <div class="text-xs font-semibold uppercase tracking-wide text-slate-500">Tickets</div>
            <div class="mt-1 text-2xl font-bold text-slate-900 sm:text-3xl">{{ number_format($today['tickets']) }}</div>
        </div>
        <div class="card p-4 sm:p-5">
            <div class="text-xs font-semibold uppercase tracking-wide text-slate-500">Amount</div>
            <div class="mt-1 text-2xl font-bold text-brand-700 sm:text-3xl">{{ inr($today['amount'], true, 0) }}</div>
        </div>
    </div>

    <div class="grid gap-6 lg:grid-cols-5">
        <div class="card lg:col-span-3">
            <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4">
                <h3 class="text-base font-semibold text-slate-900">My invoices today</h3>
                <a href="{{ route('sales.mine') }}" wire:navigate class="text-sm font-medium text-brand-700 hover:underline">All my sales</a>
            </div>
            <div class="divide-y divide-slate-100">
                @forelse ($recent as $sale)
                    <div wire:key="r-{{ $sale->id }}" @class(['flex items-center gap-3 px-5 py-3', 'opacity-60' => $sale->isCancelled()])>
                        <div class="min-w-0 flex-1">
                            <a href="{{ route('sales.show', $sale) }}" wire:navigate class="font-mono text-sm font-semibold text-brand-700 hover:underline">{{ $sale->invoice_no }}</a>
                            <div class="truncate text-xs text-slate-500">{{ $sale->created_at->format('h:i A') }} · {{ $sale->customer->name }} · {{ $sale->draw->draw_number }} · {{ $sale->items_count }} tickets</div>
                        </div>
                        <div class="text-right">
                            <div class="font-semibold">{{ inr($sale->total_amount) }}</div>
                            @if ($sale->isCancelled())<x-badge color="red">Cancelled</x-badge>@endif
                        </div>
                        <a href="{{ route('sales.receipt.thermal', $sale) }}?print=1" target="_blank" class="btn-secondary px-3 py-1.5 text-xs">Reprint</a>
                    </div>
                @empty
                    <p class="px-5 py-10 text-center text-sm text-slate-500">No sales yet today.</p>
                @endforelse
            </div>
        </div>

        <div class="card lg:col-span-2">
            <div class="border-b border-slate-200 px-5 py-4">
                <h3 class="text-base font-semibold text-slate-900">On sale now</h3>
            </div>
            <div class="divide-y divide-slate-100">
                @forelse ($onSale as $draw)
                    <a href="{{ route('sell.index', ['lottery' => $draw->lottery_id, 'draw' => $draw->id]) }}" wire:navigate class="flex items-center justify-between gap-3 px-5 py-3 hover:bg-slate-50">
                        <div>
                            <div class="font-medium text-slate-900">{{ $draw->lottery->name }} <span class="font-mono text-sm text-slate-500">{{ $draw->draw_number }}</span></div>
                            <div class="text-xs text-slate-500">Draw {{ $draw->draw_date->format('D d M') }} · {{ inr($draw->face_price, true, 0) }}</div>
                        </div>
                        <div class="text-right text-xs text-slate-500">
                            Closes<br><span class="font-medium text-slate-700">{{ $draw->sale_close_at->diffForHumans() }}</span>
                        </div>
                    </a>
                @empty
                    <p class="px-5 py-10 text-center text-sm text-slate-500">Nothing on sale right now.</p>
                @endforelse
            </div>
        </div>
    </div>
</div>
