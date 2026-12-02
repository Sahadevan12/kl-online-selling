<div>
    <x-setup-tabs active="draws" />

    <x-page-header title="Draws" subtitle="Each draw is one dated issue of a lottery. Sales stop automatically at the sale close time; leftover stock becomes unsold.">
        <x-slot name="actions">
            <button type="button" wire:click="create" class="btn-primary"><x-icon name="plus" class="h-4 w-4" /> Add draw</button>
        </x-slot>
    </x-page-header>

    <div class="mb-4 flex flex-wrap gap-3">
        <select wire:model.live="lotteryFilter" class="form-input w-auto">
            <option value="">All lotteries</option>
            @foreach ($lotteries as $l)
                <option value="{{ $l->id }}">{{ $l->name }} ({{ $l->code }})</option>
            @endforeach
        </select>
        <select wire:model.live="statusFilter" class="form-input w-auto">
            <option value="open">Upcoming (draft + on sale)</option>
            @foreach ($statuses as $s)
                <option value="{{ $s->value }}">{{ $s->label() }}</option>
            @endforeach
            <option value="all">All</option>
        </select>
    </div>

    <div class="space-y-3">
        @forelse ($draws as $draw)
            @php
                $total = max(1, $draw->tickets_count);
                $soldPct = round($draw->sold_count / $total * 100);
                $heldPct = round($draw->held_count / $total * 100);
            @endphp
            <div wire:key="draw-{{ $draw->id }}" class="card p-4 sm:p-5">
                <div class="flex flex-col gap-3 md:flex-row md:items-start md:justify-between">
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-mono text-base font-bold text-slate-900">{{ $draw->draw_number }}</span>
                            <span class="text-slate-600">{{ $draw->lottery->name }}</span>
                            <x-badge :color="$draw->status->color()">{{ $draw->status->label() }}</x-badge>
                        </div>
                        <div class="mt-1 flex flex-wrap gap-x-4 gap-y-1 text-sm text-slate-500">
                            <span>Draw: <span class="font-medium text-slate-700">{{ $draw->draw_date->format('D, d M Y') }}</span></span>
                            <span>Sale closes: <span class="font-medium text-slate-700">{{ $draw->sale_close_at->format('d M, h:i A') }}</span>
                                @if (! $draw->isFinal() && $draw->sale_close_at->isFuture())
                                    <span class="text-xs">({{ $draw->sale_close_at->diffForHumans() }})</span>
                                @endif
                            </span>
                            <span>Price: <span class="font-medium text-slate-700">{{ inr($draw->face_price) }}</span></span>
                        </div>
                    </div>


                    <div class="flex shrink-0 flex-wrap gap-2 md:justify-end">
                        <a href="{{ route('stock.index', ['draw' => $draw->id]) }}" wire:navigate class="btn-secondary px-3 py-1.5 text-xs">Stock</a>
                        @can('manageStock', $draw)
                            <a href="{{ route('stock.add', $draw) }}" wire:navigate class="btn-secondary px-3 py-1.5 text-xs">Add stock</a>
                        @endcan
                        @can('open', $draw)
                            <button type="button" wire:click="openForSale({{ $draw->id }})" class="btn-primary px-3 py-1.5 text-xs">Open for sale</button>
                        @endcan
                        @can('update', $draw)
                            <x-dropdown align="right" width="48">
                                <x-slot name="trigger">
                                    <button type="button" class="btn-secondary px-3 py-1.5 text-xs">More <x-icon name="chevron-down" class="h-3 w-3" /></button>
                                </x-slot>
                                <x-slot name="content">
                                    <button type="button" wire:click="edit({{ $draw->id }})" class="block w-full px-4 py-2 text-start text-sm text-slate-700 hover:bg-slate-100">Edit draw</button>
                                    <button type="button" wire:click="editCloseTime({{ $draw->id }})" class="block w-full px-4 py-2 text-start text-sm text-slate-700 hover:bg-slate-100">Change sale close time</button>
                                    <button type="button" wire:click="closeNow({{ $draw->id }})" wire:confirm="Close {{ $draw->draw_number }} now? All {{ $draw->available_count + $draw->held_count }} unsold ticket(s) will be marked UNSOLD and no more sales are possible." class="block w-full px-4 py-2 text-start text-sm text-red-600 hover:bg-red-50">Close draw now</button>
                                    @if ($draw->tickets_count === 0)
                                        <button type="button" wire:click="delete({{ $draw->id }})" wire:confirm="Delete draw {{ $draw->draw_number }}?" class="block w-full px-4 py-2 text-start text-sm text-red-600 hover:bg-red-50">Delete draw</button>
                                    @endif
                                </x-slot>
                            </x-dropdown>
                        @endcan
                    </div>
                </div>
                    <div class="mt-4">
                        <div class="mb-1 flex justify-between text-xs text-slate-500">
                            <span>{{ number_format($draw->sold_count) }} sold · {{ number_format($draw->available_count) }} available{{ $draw->held_count ? ' · '.$draw->held_count.' held' : '' }}</span>
                            <span>{{ number_format($draw->tickets_count) }} total</span>
                        </div>
                        <div class="flex h-2 overflow-hidden rounded-full bg-slate-100">
                            <div class="bg-sky-500" style="width: {{ $soldPct }}%"></div>
                            <div class="bg-amber-400" style="width: {{ $heldPct }}%"></div>
                        </div>
                        @if ($draw->unsold_count || $draw->damaged_count)
                            <div class="mt-1 text-xs text-slate-500">{{ $draw->unsold_count }} unsold · {{ $draw->damaged_count }} damaged</div>
                        @endif
                    </div>
            </div>
        @empty
            <div class="card p-10 text-center text-slate-500">No draws match. Add the next draw for a lottery to start entering stock.</div>
        @endforelse
    </div>

    <div class="mt-4">{{ $draws->links() }}</div>

    @if ($showForm)
        <x-sheet :title="$editingId ? 'Edit draw' : 'Add draw'" submit="save">
            <div class="grid gap-4 sm:grid-cols-2">
                <div class="sm:col-span-2">
                    <label class="form-label" for="d_lottery">Lottery</label>
                    <select id="d_lottery" wire:model.live="lottery_id" class="form-input">
                        <option value="">Choose…</option>
                        @foreach ($lotteries as $l)
                            @if ($l->is_active || (string) $l->id === $lottery_id)
                                <option value="{{ $l->id }}">{{ $l->name }} ({{ $l->code }})</option>
                            @endif
                        @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('lottery_id')" class="mt-1" />
                </div>
                <div>
                    <label class="form-label" for="d_number">Draw number</label>
                    <input id="d_number" type="text" wire:model="draw_number" class="form-input font-mono uppercase" placeholder="W-812">
                    <x-input-error :messages="$errors->get('draw_number')" class="mt-1" />
                </div>
                <div>
                    <label class="form-label" for="d_price">Face price (₹)</label>
                    <input id="d_price" type="number" step="0.01" wire:model="face_price" class="form-input">
                    <p class="form-hint">As printed on this draw's tickets.</p>
                    <x-input-error :messages="$errors->get('face_price')" class="mt-1" />
                </div>
                <div>
                    <label class="form-label" for="d_date">Draw date</label>
                    <input id="d_date" type="date" wire:model.live="draw_date" class="form-input">
                    <x-input-error :messages="$errors->get('draw_date')" class="mt-1" />
                </div>
                <div>
                    <label class="form-label" for="d_close">Sale closes at</label>
                    <input id="d_close" type="datetime-local" wire:model="sale_close_at" class="form-input">
                    <x-input-error :messages="$errors->get('sale_close_at')" class="mt-1" />
                </div>
                @unless ($editingId)
                    <label class="flex items-center gap-2 text-sm text-slate-700 sm:col-span-2">
                        <input type="checkbox" wire:model="open_now" class="rounded border-slate-300 text-brand-600 focus:ring-brand-500">
                        Open for sale right away (otherwise it stays a draft)
                    </label>
                @endunless
            </div>
            <x-slot:footer>
                <button type="button" wire:click="cancel" class="btn-secondary">Cancel</button>
                <button type="submit" class="btn-primary" wire:loading.attr="disabled">Save draw</button>
            </x-slot:footer>
        </x-sheet>
    @endif

    @if ($closeTimeDrawId)
        <x-sheet title="Change sale close time" submit="saveCloseTime" maxWidth="sm:max-w-md">
            <label class="form-label" for="d_newclose">Sale closes at</label>
            <input id="d_newclose" type="datetime-local" wire:model="newCloseAt" class="form-input">
            <p class="form-hint">Must be in the future and on or before the draw date.</p>
            <x-input-error :messages="$errors->get('newCloseAt')" class="mt-1" />
            <x-slot:footer>
                <button type="button" wire:click="cancel" class="btn-secondary">Cancel</button>
                <button type="submit" class="btn-primary">Update</button>
            </x-slot:footer>
        </x-sheet>
    @endif
</div>
