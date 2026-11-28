<div wire:poll.30s.visible>
    @php
        $hour = now()->hour;
        $greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
        $diff = bcsub($today['amount'], $yesterday['amount'], 2);
    @endphp

    <x-page-header :title="$greeting.', '.auth()->user()->name" :subtitle="now()->format('l, d F Y').' · '.setting('shop_name')">
        <x-slot name="actions">
            <x-share-stock-link />
            <a href="{{ route('sell.index') }}" wire:navigate class="btn-primary"><x-icon name="ticket" class="h-4 w-4" /> Sell tickets</a>
        </x-slot>
    </x-page-header>

    <x-new-requests-banner :count="$newRequests" />

    @if ($checklist)
        <div class="mb-6 flex flex-col gap-2 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900 sm:flex-row sm:items-center">
            <x-icon name="warning" class="h-5 w-5 text-amber-500" />
            <div class="flex-1">
                Finish shop setup for complete receipts and UPI QR:
                {{ collect($checklist)->where('done', false)->pluck('label')->implode(', ') }}.
            </div>
            <a href="{{ route('settings.edit') }}" wire:navigate class="btn-secondary px-3 py-1.5 text-xs">Open settings</a>
        </div>
    @endif

    {{-- Headline tiles --}}
    <div class="mb-6 grid grid-cols-2 gap-3 xl:grid-cols-4">
        <div class="card p-4 sm:p-5">
            <div class="text-xs font-semibold uppercase tracking-wide text-slate-500">Today's sales</div>
            <div class="mt-1 text-2xl font-bold text-slate-900 sm:text-3xl">{{ inr($today['amount']) }}</div>
            <div class="mt-1 text-xs text-slate-500">
                {{ $today['sales'] }} {{ Str::plural('sale', $today['sales']) }} ·
                <span @class(['font-medium', 'text-brand-700' => bccomp($diff, '0', 2) > 0, 'text-red-600' => bccomp($diff, '0', 2) < 0])>
                    {{ bccomp($diff, '0', 2) >= 0 ? '+' : '−' }}{{ inr(ltrim($diff, '-'), true, 0) }}
                </span> vs yesterday
            </div>
        </div>
        <div class="card p-4 sm:p-5">
            <div class="text-xs font-semibold uppercase tracking-wide text-slate-500">Tickets sold today</div>
            <div class="mt-1 text-2xl font-bold text-slate-900 sm:text-3xl">{{ number_format($today['tickets']) }}</div>
            <div class="mt-1 text-xs text-slate-500">{{ number_format($yesterday['tickets']) }} yesterday</div>
        </div>
        <a href="{{ route('stock.index') }}" wire:navigate class="card p-4 transition hover:border-brand-300 sm:p-5">
            <div class="text-xs font-semibold uppercase tracking-wide text-slate-500">Available stock</div>
            <div class="mt-1 text-2xl font-bold text-slate-900 sm:text-3xl">{{ number_format($stock['available']) }}</div>
            <div class="mt-1 text-xs text-slate-500">{{ inr($stock['available_value']) }} in draws on sale</div>
        </a>
        <div class="card p-4 sm:p-5">
            <div class="text-xs font-semibold uppercase tracking-wide text-slate-500">Held at counters now</div>
            <div class="mt-1 text-2xl font-bold text-slate-900 sm:text-3xl">{{ number_format($stock['held']) }}</div>
            <div class="mt-1 text-xs text-slate-500">
                {{ inr($stock['held_value']) }}
                @if ($stock['reserved'])
                    · incl. <a href="{{ route('reservations.index') }}" wire:navigate class="font-medium text-brand-700 hover:underline">{{ $stock['reserved'] }} reserved</a>
                @else
                    being sold
                @endif
            </div>
        </div>
    </div>

    {{-- Charts --}}
    <div class="mb-6 grid gap-6 xl:grid-cols-2">
        <div class="card p-5">
            <div class="mb-3 flex items-baseline justify-between">
                <h3 class="text-base font-semibold text-slate-900">Sales, last 7 days</h3>
                <span class="text-xs text-slate-500">{{ inr(collect($daily)->sum('amount'), true, 0) }} total</span>
            </div>
            <div wire:ignore class="h-64" x-data="luckyChart('dailySales', @js($daily))">
                <canvas x-ref="canvas" role="img" aria-label="Bar chart of sales in rupees for each of the last 7 days"></canvas>
            </div>
            <details class="mt-3 text-sm">
                <summary class="cursor-pointer text-xs font-medium text-slate-500 hover:text-slate-700">Show as table</summary>
                <table class="mt-2 w-full text-sm">
                    <thead class="text-left text-xs text-slate-500"><tr><th class="py-1">Day</th><th class="py-1 text-right">Sales</th><th class="py-1 text-right">Tickets</th><th class="py-1 text-right">Amount</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($daily as $d)
                            <tr><td class="py-1">{{ $d['label'] }}</td><td class="py-1 text-right">{{ $d['sales'] }}</td><td class="py-1 text-right">{{ $d['tickets'] }}</td><td class="py-1 text-right">{{ inr($d['amount']) }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </details>
        </div>

        <div class="card p-5">
            <div class="mb-3 flex items-baseline justify-between">
                <h3 class="text-base font-semibold text-slate-900">Sold vs unsold by draw</h3>
                <span class="text-xs text-slate-500">tickets, recent draws</span>
            </div>
            @if ($soldUnsold)
                <div wire:ignore class="h-64" x-data="luckyChart('soldUnsold', @js($soldUnsold))">
                    <canvas x-ref="canvas" role="img" aria-label="Stacked bar chart of sold, unsold and still-on-sale tickets for recent draws"></canvas>
                </div>
                <details class="mt-3 text-sm">
                    <summary class="cursor-pointer text-xs font-medium text-slate-500 hover:text-slate-700">Show as table</summary>
                    <table class="mt-2 w-full text-sm">
                        <thead class="text-left text-xs text-slate-500"><tr><th class="py-1">Draw</th><th class="py-1 text-right">Sold</th><th class="py-1 text-right">Unsold</th><th class="py-1 text-right">Still on sale</th></tr></thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($soldUnsold as $d)
                                <tr><td class="py-1">{{ $d['draw_number'] }} · {{ $d['date'] }}</td><td class="py-1 text-right">{{ $d['sold'] }}</td><td class="py-1 text-right">{{ $d['unsold'] }}</td><td class="py-1 text-right">{{ $d['open'] }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </details>
            @else
                <p class="py-16 text-center text-sm text-slate-500">No stock entered yet.</p>
            @endif
        </div>
    </div>

    {{-- Open draws --}}
    <div class="card mb-6">
        <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4">
            <h3 class="text-base font-semibold text-slate-900">Draws in play</h3>
            <a href="{{ route('draws.index') }}" wire:navigate class="text-sm font-medium text-brand-700 hover:underline">All draws</a>
        </div>
        <div class="overflow-x-auto">
            <table class="table-base">
                <thead>
                    <tr>
                        <th>Draw</th>
                        <th>Sale closes</th>
                        <th class="text-right">Total</th>
                        <th class="text-right">Sold</th>
                        <th class="text-right">Available</th>
                        <th class="text-right">Held</th>
                        <th class="text-right">Unsold</th>
                        <th class="w-40">Sold %</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($draws as $row)
                        @php $draw = $row['draw']; @endphp
                        <tr wire:key="open-{{ $draw->id }}">
                            <td>
                                <a href="{{ route('stock.index', ['draw' => $draw->id]) }}" wire:navigate class="font-mono font-semibold text-brand-700 hover:underline">{{ $draw->draw_number }}</a>
                                <div class="text-xs text-slate-500">{{ $draw->lottery->name }} · {{ $draw->draw_date->format('D d M') }}
                                    @if ($draw->status === \App\Enums\DrawStatus::Draft)<x-badge class="ms-1">Draft</x-badge>@endif
                                </div>
                            </td>
                            <td>
                                <div>{{ $draw->sale_close_at->format('d M, h:i A') }}</div>
                                <div class="text-xs text-slate-500">{{ $draw->sale_close_at->diffForHumans() }}</div>
                            </td>
                            @foreach (['total', 'sold', 'available', 'held', 'unsold'] as $col)
                                <td class="text-right tabular-nums">
                                    <div @class(['font-semibold' => $col === 'sold'])>{{ number_format($row[$col]) }}</div>
                                    <div class="text-xs text-slate-500">{{ inr($row[$col.'_value'], true, 0) }}</div>
                                </td>
                            @endforeach
                            <td>
                                <div class="flex items-center gap-2">
                                    <div class="flex h-2 flex-1 overflow-hidden rounded-full bg-slate-100" title="{{ $row['sold'] }} sold, {{ $row['held'] }} held of {{ $row['total'] }}">
                                        <div class="bg-[#2a78d6]" style="width: {{ $row['sold_pct'] }}%"></div>
                                        @if ($row['total'])
                                            <div class="bg-amber-400" style="width: {{ round($row['held'] / $row['total'] * 100, 1) }}%"></div>
                                        @endif
                                    </div>
                                    <span class="w-12 text-right text-xs tabular-nums text-slate-600">{{ $row['sold_pct'] }}%</span>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="py-8 text-center text-slate-500">No draws are open. Add one on the Draws screen.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="grid gap-6 xl:grid-cols-2">
        {{-- Unsold --}}
        <div class="card">
            <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4">
                <div>
                    <h3 class="text-base font-semibold text-slate-900">Unsold stock</h3>
                    <p class="text-xs text-slate-500">Marked automatically when a draw's sale closes</p>
                </div>
                <a href="{{ route('reports.unsold') }}" wire:navigate class="text-sm font-medium text-brand-700 hover:underline">Full report & export</a>
            </div>
            <div class="divide-y divide-slate-100">
                @forelse ($unsold as $u)
                    <div class="px-5 py-3">
                        <div class="flex items-baseline justify-between gap-3">
                            <div>
                                <span class="font-mono font-semibold text-slate-900">{{ $u['draw']->draw_number }}</span>
                                <span class="text-sm text-slate-500">{{ $u['draw']->lottery->name }} · {{ $u['draw']->draw_date->format('d M') }}</span>
                            </div>
                            <div class="text-right">
                                <span class="font-semibold text-slate-900">{{ number_format($u['count']) }}</span>
                                <span class="text-sm text-slate-500">· {{ inr($u['value']) }}</span>
                            </div>
                        </div>
                        <div class="mt-1.5 flex flex-wrap gap-1">
                            @foreach ($u['series'] as $s => $n)
                                <span class="rounded bg-slate-100 px-1.5 py-0.5 font-mono text-[11px] text-slate-600">{{ $s }} {{ $n }}</span>
                            @endforeach
                        </div>
                    </div>
                @empty
                    <p class="px-5 py-8 text-center text-sm text-slate-500">No unsold tickets in the last two weeks.</p>
                @endforelse
            </div>
        </div>

        {{-- Staff performance (own component with date filter) --}}
        <livewire:reports.staff-performance :embedded="true" />
    </div>
</div>
