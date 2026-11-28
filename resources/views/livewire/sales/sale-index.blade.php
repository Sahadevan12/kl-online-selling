<div>
    <x-page-header :title="$all ? 'All sales' : 'My sales'" :subtitle="$all ? 'Every counter sale. Open a sale to reprint, share or cancel it.' : 'Your own sales and receipts. Open one to reprint or share it.'">
        <x-slot name="actions">
            @can(\App\Enums\Permission::SellTickets->value)
                <a href="{{ route('sell.index') }}" wire:navigate class="btn-primary"><x-icon name="ticket" class="h-4 w-4" /> New sale</a>
            @endcan
        </x-slot>
    </x-page-header>

    <div class="mb-4 grid grid-cols-3 gap-3">
        <div class="card p-4">
            <div class="text-xs font-medium uppercase text-slate-500">Sales</div>
            <div class="text-2xl font-bold text-slate-900">{{ number_format($totals->sales) }}</div>
        </div>
        <div class="card p-4">
            <div class="text-xs font-medium uppercase text-slate-500">Tickets</div>
            <div class="text-2xl font-bold text-slate-900">{{ number_format($ticketTotal) }}</div>
        </div>
        <div class="card p-4">
            <div class="text-xs font-medium uppercase text-slate-500">Amount</div>
            <div class="text-2xl font-bold text-brand-700">{{ inr($totals->amount) }}</div>
        </div>
    </div>

    <div class="card">
        <div class="flex flex-col gap-3 border-b border-slate-200 p-4 xl:flex-row xl:items-center">
            <div class="flex flex-wrap gap-1">
                @foreach (['today' => 'Today', 'yesterday' => 'Yesterday', 'week' => 'This week', 'month' => 'This month'] as $key => $label)
                    <button type="button" wire:click="setRange('{{ $key }}')" class="rounded-full border border-slate-200 px-3 py-1 text-xs font-semibold text-slate-600 hover:border-brand-400 hover:text-brand-700">{{ $label }}</button>
                @endforeach
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <input type="date" wire:model.live="from" class="form-input w-auto">
                <span class="text-slate-400">to</span>
                <input type="date" wire:model.live="to" class="form-input w-auto">
            </div>
            <div class="flex flex-1 flex-wrap gap-2">
                <input type="search" wire:model.live.debounce.300ms="search" placeholder="Invoice, customer, phone or ticket no." class="form-input min-w-0 flex-1">
                @if ($all)
                    <select wire:model.live="seller" class="form-input w-auto">
                        <option value="">All staff</option>
                        @foreach ($sellers as $s)
                            <option value="{{ $s->id }}">{{ $s->name }}</option>
                        @endforeach
                    </select>
                @endif
                <select wire:model.live="status" class="form-input w-auto">
                    <option value="">Any status</option>
                    @foreach ($statuses as $s)
                        <option value="{{ $s->value }}">{{ $s->label() }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="table-base">
                <thead>
                    <tr>
                        <th>Invoice</th>
                        <th>Time</th>
                        <th>Customer</th>
                        <th class="hidden xl:table-cell">Draw</th>
                        @if ($all)<th class="hidden lg:table-cell">Sold by</th>@endif
                        <th class="text-right">Tickets</th>
                        <th class="text-right">Amount</th>
                        <th>Paid by</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($sales as $sale)
                        <tr wire:key="sale-{{ $sale->id }}" @class(['text-slate-400 line-through decoration-red-400' => $sale->isCancelled()])>
                            <td class="font-mono font-semibold">
                                <a href="{{ route('sales.show', $sale) }}" wire:navigate class="text-brand-700 hover:underline">{{ $sale->invoice_no }}</a>
                            </td>
                            <td>{{ $sale->created_at->format('d M, h:i A') }}</td>
                            <td>
                                <div>{{ $sale->customer->name }}</div>
                                <div class="text-xs text-slate-500">{{ $sale->customer->phone }}</div>
                            </td>
                            <td class="hidden xl:table-cell">{{ $sale->draw->lottery->name }} · {{ $sale->draw->draw_number }}</td>
                            @if ($all)<td class="hidden lg:table-cell">{{ $sale->seller->name }}</td>@endif
                            <td class="text-right">{{ $sale->items_count }}</td>
                            <td class="text-right font-semibold">{{ inr($sale->total_amount) }}</td>
                            <td>
                                @if ($sale->isCancelled())
                                    <x-badge color="red">Cancelled</x-badge>
                                @else
                                    <x-badge>{{ $sale->payment_method->label() }}</x-badge>
                                @endif
                            </td>
                            <td class="text-right">
                                <a href="{{ route('sales.receipt.thermal', $sale) }}?print=1" target="_blank" class="text-xs font-semibold text-slate-600 hover:text-brand-700">Reprint</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="py-10 text-center text-slate-500">No sales in this period.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($sales->hasPages())
            <div class="border-t border-slate-200 p-4">{{ $sales->links() }}</div>
        @endif
    </div>
</div>
