<div class="mx-auto max-w-4xl">
    @php
        $shop = $receipt->shop();
        $lines = $receipt->lines();
    @endphp

    @if ($new && ! $sale->isCancelled())
        <div class="mb-6 flex items-center gap-4 rounded-2xl bg-brand-600 p-5 text-white shadow-sm">
            <x-icon name="check-circle" class="h-10 w-10 shrink-0" />
            <div class="flex-1">
                <div class="text-lg font-bold">Sale complete · {{ inr($sale->total_amount) }}</div>
                <div class="text-sm text-brand-100">{{ $sale->ticketCount() }} ticket(s) marked sold. Hand over the tickets and the receipt.</div>
            </div>
            <a href="{{ route('sell.index') }}" wire:navigate class="btn bg-white text-brand-700 hover:bg-brand-50">New sale</a>
        </div>
    @endif

    <x-page-header :title="$sale->invoice_no" :subtitle="$sale->created_at->format('l, d M Y · h:i A').' · sold by '.$sale->seller->name">
        <x-slot name="actions">
            <a href="{{ route('sales.receipt.thermal', $sale) }}?print=1" target="_blank" class="btn-secondary">Print 80mm</a>
            <a href="{{ route('sales.receipt.pdf', $sale) }}" class="btn-secondary">A4 PDF</a>
            <a href="{{ $receipt->whatsappUrl() }}" target="_blank" rel="noopener" class="btn bg-[#25D366] text-white hover:bg-[#1ebe5b] focus:ring-[#25D366]">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12.04 2a9.9 9.9 0 0 0-8.5 15l-1.4 5 5.1-1.3A9.9 9.9 0 1 0 12.04 2Zm5.8 14.1c-.25.7-1.45 1.33-2 1.38-.53.05-1.03.25-3.45-.72-2.9-1.15-4.76-4.1-4.9-4.3-.14-.2-1.17-1.56-1.17-2.98s.74-2.12 1-2.4c.27-.3.58-.37.78-.37h.56c.18 0 .42-.07.66.5.25.6.84 2.05.91 2.2.07.15.12.32.02.52-.1.2-.15.32-.3.5-.15.17-.31.39-.44.52-.15.15-.3.31-.13.6.17.3.76 1.25 1.63 2.03 1.12 1 2.07 1.31 2.36 1.46.3.15.47.12.64-.07.18-.2.74-.86.94-1.16.2-.3.39-.25.66-.15.27.1 1.72.81 2.01.96.3.15.5.22.57.35.07.12.07.72-.18 1.42Z"/></svg>
                WhatsApp
            </a>
            @can('cancel', $sale)
                <button type="button" wire:click="openCancel" class="btn-secondary text-red-600">Cancel sale</button>
            @endcan
        </x-slot>
    </x-page-header>

    @if ($sale->isCancelled())
        <div class="mb-6 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800">
            <div class="font-semibold">Cancelled {{ $sale->cancelled_at?->format('d M Y, h:i A') }} by {{ $sale->canceller?->name ?? 'unknown' }}</div>
            <div>Reason: {{ $sale->cancel_reason }}</div>
            <div class="mt-1 text-xs">The tickets went back into stock. Any refund is handled at the counter.</div>
        </div>
    @endif

    <div @class(['card overflow-hidden', 'opacity-75' => $sale->isCancelled()])>
        <div class="flex flex-col gap-4 border-b border-slate-200 bg-slate-50 p-6 sm:flex-row sm:justify-between">
            <div>
                <div class="text-lg font-bold text-slate-900">{{ $shop['name'] }}</div>
                @if ($shop['agency'])<div class="text-sm text-slate-600">Agency No. {{ $shop['agency'] }}</div>@endif
                @if ($shop['address'])<div class="text-sm text-slate-500">{{ $shop['address'] }}</div>@endif
                @if ($shop['phone'])<div class="text-sm text-slate-500">Ph: {{ $shop['phone'] }}</div>@endif
            </div>
            <div class="text-sm sm:text-right">
                <div class="font-semibold text-slate-900">{{ $sale->draw->lottery->name }} · {{ $sale->draw->draw_number }}</div>
                <div class="text-slate-500">Draw date {{ $sale->draw->draw_date->format('d M Y') }}</div>
                <div class="mt-2 text-slate-700">{{ $sale->customer->name }}</div>
                <div class="text-slate-500">{{ $sale->customer->formattedPhone() }}</div>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="table-base">
                <thead>
                    <tr>
                        <th>Item</th>
                        <th>Number</th>
                        <th>Series</th>
                        <th class="text-right">Qty</th>
                        <th class="text-right">Amount</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($lines as $line)
                        <tr>
                            <td><x-badge :color="$line['is_set'] ? 'violet' : 'blue'">{{ $line['set_type'] }}</x-badge></td>
                            <td class="font-mono text-base font-bold tracking-wider">{{ $line['number'] }}</td>
                            <td class="whitespace-normal font-mono text-xs text-slate-600">{{ implode(' ', $line['series']) }}</td>
                            <td class="text-right">{{ $line['count'] }} × {{ inr($line['unit_price'], true, 0) }}</td>
                            <td class="text-right font-semibold">{{ inr($line['amount']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot class="bg-slate-50">
                    <tr>
                        <td colspan="3" class="text-slate-600">{{ $receipt->paymentSummary() }}</td>
                        <td class="text-right font-medium">{{ $sale->ticketCount() }}</td>
                        <td class="text-right text-lg font-bold text-slate-900">{{ inr($sale->total_amount) }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>

        @if ($shop['footer'])
            <div class="border-t border-slate-200 px-6 py-4 text-xs text-slate-500">{{ $shop['footer'] }}</div>
        @endif
    </div>

    <div class="mt-6 flex flex-wrap gap-3">
        <a href="{{ route('sell.index') }}" wire:navigate class="btn-primary">New sale</a>
        @if (Route::has('sales.mine'))
            <a href="{{ route('sales.mine') }}" wire:navigate class="btn-secondary">My sales</a>
        @endif
    </div>

    @if ($showCancel)
        <x-sheet title="Cancel {{ $sale->invoice_no }}" close="$set('showCancel', false)" submit="cancelSale" maxWidth="sm:max-w-md">
            <p class="mb-4 text-sm text-slate-600">
                All {{ $sale->ticketCount() }} ticket(s) go back to available stock. Collect the paper tickets back from the customer and return {{ inr($sale->total_amount) }} at the counter.
            </p>
            <label class="form-label" for="cancelReason">Reason</label>
            <input id="cancelReason" type="text" wire:model="cancelReason" class="form-input" placeholder="Customer changed mind / wrong tickets">
            <x-input-error :messages="$errors->get('cancelReason')" class="mt-1" />
            <x-slot:footer>
                <button type="button" wire:click="$set('showCancel', false)" class="btn-secondary">Keep sale</button>
                <button type="submit" class="btn-danger">Cancel sale</button>
            </x-slot:footer>
        </x-sheet>
    @endif
</div>
