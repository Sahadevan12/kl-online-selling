<div wire:poll.30s.visible>
    <x-page-header title="Phone reservations" :subtitle="$activeCount.' active · tickets stay held until the reservation expires, then go back to stock'">
        <x-slot name="actions">
            <a href="{{ route('sell.index') }}" wire:navigate class="btn-primary"><x-icon name="plus" class="h-4 w-4" /> New reservation</a>
        </x-slot>
    </x-page-header>

    <div class="mb-4 rounded-xl border border-slate-200 bg-white p-4 text-sm text-slate-600">
        To reserve: pick the tickets on <span class="font-medium">Sell tickets</span>, press Continue, then
        <span class="font-medium">Reserve for phone customer</span>. When the customer comes in, press
        <span class="font-medium">Customer is here · take payment</span> below.
    </div>

    <div class="mb-4 flex flex-col gap-3 sm:flex-row">
        <div class="flex flex-wrap gap-1">
            @foreach (array_merge($statuses, ['all']) as $s)
                @php $value = is_string($s) ? $s : $s->value; @endphp
                <button type="button" wire:click="$set('status', '{{ $value }}')"
                        @class(['rounded-full border px-3 py-1.5 text-sm font-semibold',
                            'border-brand-600 bg-brand-600 text-white' => $status === $value,
                            'border-slate-200 bg-white text-slate-600 hover:border-slate-400' => $status !== $value])>
                    {{ is_string($s) ? 'All' : $s->label() }}
                </button>
            @endforeach
        </div>
        <input type="search" wire:model.live.debounce.300ms="search" placeholder="Customer name or phone" class="form-input sm:ms-auto sm:max-w-xs">
    </div>

    <div class="space-y-3">
        @forelse ($reservations as $r)
            @php $isActive = $r->status === \App\Enums\ReservationStatus::Active; @endphp
            <div wire:key="res-{{ $r->id }}" @class(['card p-4 sm:p-5', 'ring-2 ring-brand-500' => $highlight === $r->id])>
                <div class="flex flex-col gap-4 lg:flex-row lg:items-start">
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="text-base font-semibold text-slate-900">{{ $r->customer->name }}</span>
                            <a href="tel:+91{{ $r->customer->phone }}" class="font-mono text-sm text-brand-700 hover:underline">{{ $r->customer->formattedPhone() }}</a>
                            <x-badge :color="$r->status->color()">{{ $r->status->label() }}</x-badge>
                        </div>
                        <div class="mt-1 text-sm text-slate-500">
                            {{ $r->draw->lottery->name }} · {{ $r->draw->draw_number }} · draw {{ $r->draw->draw_date->format('D d M') }}
                            · taken by {{ $r->creator->name }} {{ $r->created_at->diffForHumans() }}
                        </div>
                        @if ($r->notes)
                            <div class="mt-1 text-sm italic text-slate-500">"{{ $r->notes }}"</div>
                        @endif

                        @if ($isActive && isset($lines[$r->id]))
                            <div class="mt-3 flex flex-wrap gap-2">
                                @foreach ($lines[$r->id] as $line)
                                    <span class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-slate-50 px-2 py-1 text-xs">
                                        <span class="font-mono text-sm font-bold">{{ $line->number }}</span>
                                        <span class="text-slate-500">{{ $line->isSet() ? $line->setTypeName.' · '.$line->seriesLabel() : $line->series[0] }}</span>
                                    </span>
                                @endforeach
                            </div>
                        @elseif ($r->sale)
                            <div class="mt-2 text-sm">Sold as <a href="{{ route('sales.show', $r->converted_sale_id) }}" wire:navigate class="font-mono font-semibold text-brand-700 hover:underline">{{ $r->sale->invoice_no }}</a></div>
                        @endif
                    </div>

                    <div class="flex flex-row items-center justify-between gap-4 lg:flex-col lg:items-end">
                        <div class="text-right">
                            <div class="text-xl font-bold text-slate-900">{{ inr($r->total_amount) }}</div>
                            <div class="text-xs text-slate-500">{{ $r->ticket_count }} ticket(s)</div>
                            @if ($isActive)
                                <div @class(['mt-1 text-xs font-semibold', 'text-red-600' => $r->expires_at->lt(now()->addMinutes(30)), 'text-slate-600' => $r->expires_at->gte(now()->addMinutes(30))])>
                                    Held until {{ $r->expires_at->format('h:i A') }} ({{ $r->expires_at->diffForHumans() }})
                                </div>
                            @endif
                        </div>
                        @if ($isActive)
                            <div class="flex flex-wrap justify-end gap-2">
                                @can('convert', $r)
                                    <a href="{{ route('reservations.convert', $r) }}" wire:navigate class="btn-primary px-3 py-2 text-sm">Customer is here · take payment</a>
                                @endcan
                                <a href="{{ $service->whatsappUrl($r) }}" target="_blank" rel="noopener" class="btn-secondary px-3 py-2 text-sm">WhatsApp</a>
                                @can('cancel', $r)
                                    <button type="button" wire:click="cancel({{ $r->id }})" wire:confirm="Cancel this reservation and put its {{ $r->ticket_count }} ticket(s) back in stock?" class="btn-secondary px-3 py-2 text-sm text-red-600">Cancel</button>
                                @endcan
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        @empty
            <div class="card p-10 text-center text-slate-500">No reservations here.</div>
        @endforelse
    </div>

    <div class="mt-4">{{ $reservations->links() }}</div>
</div>
