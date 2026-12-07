<div>
    @php $draw = $this->draw; @endphp

    <x-stock-tabs :draw="$draw" active="view" />

    <x-page-header title="Stock" :subtitle="$draw ? $draw->label() : 'Choose a draw'">
        <x-slot name="actions">
            <select wire:model.live="drawId" class="form-input w-full sm:w-80">
                @foreach ($drawOptions as $option)
                    <option value="{{ $option->id }}">{{ $option->lottery->name }} · {{ $option->draw_number }} · {{ $option->draw_date->format('d M') }} ({{ $option->status->label() }})</option>
                @endforeach
            </select>
            @if ($draw && ! $draw->isFinal())
                <x-share-stock-link :draw="$draw" />
            @endif
        </x-slot>
    </x-page-header>

    @if (! $draw)
        <div class="card p-10 text-center text-slate-500">No draws yet. The owner adds lotteries and draws first.</div>
    @else
        {{-- Summary --}}
        <div class="mb-6 grid grid-cols-2 gap-3 sm:grid-cols-4 lg:grid-cols-7">
            @php
                $cards = [
                    ['Total', $draw->tickets_count, 'text-slate-900', ''],
                    ['Available', $draw->available_count, 'text-brand-700', 'available'],
                    ['Held', $draw->held_count, 'text-amber-600', 'held'],
                    ['Sold', $draw->sold_count, 'text-sky-700', 'sold'],
                    ['Unsold', $draw->unsold_count, 'text-slate-600', 'unsold'],
                    ['Damaged', $draw->damaged_count, 'text-red-600', 'damaged'],
                ];
            @endphp
            @foreach ($cards as [$label, $count, $color, $filter])
                <button type="button" wire:click="$set('status', '{{ $filter }}')"
                        @class(['card p-4 text-left transition hover:border-brand-300', 'ring-2 ring-brand-500' => $status === $filter])>
                    <div class="text-xs font-medium uppercase tracking-wide text-slate-500">{{ $label }}</div>
                    <div class="mt-1 text-2xl font-bold {{ $color }}">{{ number_format($count) }}</div>
                    <div class="text-xs text-slate-500">{{ inr($count * $draw->face_price) }}</div>
                </button>
            @endforeach
            @if ($this->canManage && $draw->acceptsStock())
                <a href="{{ route('stock.add', ['draw' => $draw->id, 'tab' => 'photo']) }}" wire:navigate class="card p-4 text-left transition hover:border-amber-300">
                    <div class="flex items-center gap-1 text-xs font-medium uppercase tracking-wide text-slate-500"><x-icon name="camera" class="h-3.5 w-3.5" /> Photo missing</div>
                    <div @class(['mt-1 text-2xl font-bold', 'text-amber-600' => $withoutPhoto, 'text-slate-400' => ! $withoutPhoto])>{{ number_format($withoutPhoto) }}</div>
                    <div class="text-xs text-slate-500">{{ $withoutPhoto ? 'Add photos' : 'All on sale have photos' }}</div>
                </a>
            @endif
        </div>

        @unless ($draw->acceptsStock())
            <div class="mb-4 flex items-start gap-3 rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
                <x-icon name="warning" class="h-5 w-5 text-amber-500" />
                <div>Sales for this draw closed {{ $draw->sale_close_at->format('d M Y, h:i A') }}. Stock is read-only.</div>
            </div>
        @endunless

        {{-- Per-series matrix --}}
        <div class="card mb-6 overflow-x-auto">
            <table class="table-base">
                <thead>
                    <tr>
                        <th>Series</th>
                        @foreach ($statuses as $s)
                            <th class="text-right">{{ $s->label() }}</th>
                        @endforeach
                        <th class="text-right">Total</th>
                        <th class="text-right">On-sale value</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($draw->series() as $s)
                        @php $row = $matrix[$s] ?? []; @endphp
                        <tr wire:key="series-{{ $s }}" @class(['bg-brand-50/60' => $series === $s])>
                            <td>
                                <button type="button" wire:click="$set('series', '{{ $series === $s ? '' : $s }}')" class="font-mono font-semibold text-brand-700 hover:underline">{{ $s }}</button>
                            </td>
                            @foreach ($statuses as $st)
                                <td class="text-right tabular-nums {{ ($row[$st->value] ?? 0) ? '' : 'text-slate-300' }}">{{ number_format($row[$st->value] ?? 0) }}</td>
                            @endforeach
                            <td class="text-right font-semibold tabular-nums">{{ number_format(array_sum($row)) }}</td>
                            <td class="text-right tabular-nums text-brand-700">{{ inr(($row[\App\Enums\TicketStatus::Available->value] ?? 0) * $draw->face_price) }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot class="border-t-2 border-slate-200 font-semibold">
                    <tr>
                        <td>All</td>
                        @foreach ($statuses as $st)
                            <td class="text-right tabular-nums">{{ number_format(collect($matrix)->sum(fn ($r) => $r[$st->value] ?? 0)) }}</td>
                        @endforeach
                        <td class="text-right tabular-nums">{{ number_format(collect($matrix)->sum(fn ($r) => array_sum($r))) }}</td>
                        <td class="text-right tabular-nums text-brand-700">{{ inr(collect($matrix)->sum(fn ($r) => $r[\App\Enums\TicketStatus::Available->value] ?? 0) * $draw->face_price) }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>

        {{-- Ticket list --}}
        <div class="card">
            <div class="flex flex-col gap-3 border-b border-slate-200 p-4 lg:flex-row lg:items-center">
                <div class="flex flex-1 gap-2">
                    <div class="relative flex-1">
                        <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                        <input type="search" inputmode="numeric" wire:model.live.debounce.300ms="search" placeholder="Number, last 4 digits…" class="form-input pl-9">
                    </div>
                    <select wire:model.live="match" class="form-input w-36">
                        <option value="ends">Ends with</option>
                        <option value="contains">Contains</option>
                    </select>
                </div>
                <div class="flex gap-2">
                    <select wire:model.live="series" class="form-input w-32">
                        <option value="">All series</option>
                        @foreach ($draw->series() as $s)
                            <option value="{{ $s }}">{{ $s }}</option>
                        @endforeach
                    </select>
                    <select wire:model.live="status" class="form-input w-40">
                        <option value="">All statuses</option>
                        @foreach ($statuses as $s)
                            <option value="{{ $s->value }}">{{ $s->label() }}</option>
                        @endforeach
                    </select>
                    @if ($search !== '' || $series !== '' || $status !== '')
                        <button type="button" wire:click="clearFilters" class="btn-secondary px-3">Clear</button>
                    @endif
                </div>
            </div>

            @if ($this->canManage)
                <div class="flex flex-wrap items-center gap-2 border-b border-slate-200 bg-slate-50 px-4 py-2 text-sm">
                    <span class="text-slate-600">{{ count($selected) }} selected</span>
                    <button type="button" wire:click="selectPage" class="font-medium text-brand-700 hover:underline">Select this page</button>
                    @if ($selected)
                        <button type="button" wire:click="clearSelection" class="text-slate-500 hover:underline">Clear</button>
                        <span class="mx-1 hidden h-4 w-px bg-slate-300 sm:block"></span>
                        <button type="button" wire:click="openDamage" class="btn-secondary px-3 py-1 text-xs">Mark damaged / missing</button>
                        <button type="button" wire:click="restore" class="btn-secondary px-3 py-1 text-xs">Restore damaged</button>
                        <button type="button" wire:click="remove" wire:confirm="Delete the selected tickets from stock? Only available or damaged tickets that were never sold are removed." class="btn-secondary px-3 py-1 text-xs text-red-600">Remove (entered by mistake)</button>
                    @endif
                </div>
            @endif

            <div class="overflow-x-auto">
                <table class="table-base">
                    <thead>
                        <tr>
                            @if ($this->canManage)<th class="w-10"></th>@endif
                            <th>Series</th>
                            <th>Number</th>
                            <th>Status</th>
                            <th class="hidden md:table-cell">Note</th>
                            @if ($this->canManage)<th class="text-right">Delete</th>@endif
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($tickets as $ticket)
                            <tr wire:key="t-{{ $ticket->id }}">
                                @if ($this->canManage)
                                    <td><input type="checkbox" value="{{ $ticket->id }}" wire:model.live="selected" class="rounded border-slate-300 text-brand-600 focus:ring-brand-500"></td>
                                @endif
                                <td class="font-mono font-semibold">{{ $ticket->series }}</td>
                                <td class="font-mono text-base tracking-wider">{{ $ticket->number }}</td>
                                <td><x-badge :color="$ticket->status->color()">{{ $ticket->status->label() }}</x-badge></td>
                                <td class="hidden text-slate-500 md:table-cell">
                                    @if ($ticket->status === \App\Enums\TicketStatus::Held && $ticket->holder)
                                        Held by {{ $ticket->holder->name }} until {{ $ticket->hold_expires_at?->format('h:i A') }}
                                    @else
                                        {{ $ticket->note }}
                                    @endif
                                </td>
                                @if ($this->canManage)
                                    <td class="whitespace-nowrap text-right">
                                        @if (in_array($ticket->status, [\App\Enums\TicketStatus::Available, \App\Enums\TicketStatus::Damaged], true))
                                            <button type="button" wire:click="removeTicket({{ $ticket->id }})" wire:confirm="Delete {{ $ticket->series }} {{ $ticket->number }} from stock?" class="text-xs font-semibold text-red-600 hover:underline">Ticket</button>
                                            <span class="text-slate-300">·</span>
                                            <button type="button" wire:click="removeSet('{{ $ticket->number }}')" wire:confirm="Delete every unsold ticket of number {{ $ticket->number }} (the whole set) from stock?" class="text-xs font-semibold text-red-600 hover:underline">Whole set</button>
                                        @endif
                                    </td>
                                @endif
                            </tr>
                        @empty
                            <tr><td colspan="6" class="py-10 text-center text-slate-500">No tickets match.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($tickets->hasPages())
                <div class="border-t border-slate-200 p-4">{{ $tickets->links() }}</div>
            @endif
        </div>
    @endif

    @if ($showDamage)
        <x-sheet title="Mark damaged / missing" close="$set('showDamage', false)" submit="markDamaged" maxWidth="sm:max-w-md">
            <p class="mb-3 text-sm text-slate-600">{{ count($selected) }} ticket(s) selected. Only available tickets are changed; they won't be sellable until restored.</p>
            <label class="form-label" for="damageReason">Reason</label>
            <input id="damageReason" type="text" wire:model="damageReason" class="form-input" placeholder="Torn / missing from bundle / water damage">
            <x-input-error :messages="$errors->get('damageReason')" class="mt-1" />
            <x-slot:footer>
                <button type="button" wire:click="$set('showDamage', false)" class="btn-secondary">Cancel</button>
                <button type="submit" class="btn-danger">Mark damaged</button>
            </x-slot:footer>
        </x-sheet>
    @endif
</div>
