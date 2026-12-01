<div wire:poll.5s.visible class="pb-28 xl:pb-0">
    @php
        $draw = $this->draw;
        $setType = $this->setType;
        $isSet = $setType && ! $setType->isSingle();
    @endphp

    @if ($this->lotteries->isEmpty())
        <div class="card p-10 text-center">
            <x-icon name="ticket" class="mx-auto h-10 w-10 text-slate-300" />
            <h2 class="mt-3 text-lg font-semibold text-slate-900">No draws are on sale right now</h2>
            <p class="mt-1 text-sm text-slate-500">The owner opens draws for sale on the Draws screen. Sales stop automatically at each draw's close time.</p>
        </div>
    @else
        <div class="xl:grid xl:grid-cols-[minmax(0,1fr)_21rem] xl:gap-6">
            <div class="min-w-0">
                @if ($otherDrawSelection)
                    <div class="mb-4 flex flex-col gap-3 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900 sm:flex-row sm:items-center">
                        <x-icon name="warning" class="h-5 w-5 text-amber-500" />
                        <div class="flex-1">You have {{ $ticketCount }} ticket(s) selected in another draw. One sale covers one draw.</div>
                        <div class="flex gap-2">
                            <button type="button" wire:click="selectDraw({{ $lines->first()->drawId }})" class="btn-secondary px-3 py-1.5 text-xs">Go to that draw</button>
                            <button type="button" wire:click="clearSelection" class="btn-secondary px-3 py-1.5 text-xs text-red-600">Clear it</button>
                        </div>
                    </div>
                @endif

                {{-- 1. Lottery --}}
                <div class="no-scrollbar mb-3 flex gap-2 overflow-x-auto pb-1">
                    @foreach ($this->lotteries as $lottery)
                        <button type="button" wire:click="$set('lotteryId', {{ $lottery->id }})" wire:key="lot-{{ $lottery->id }}"
                                @class([
                                    'shrink-0 rounded-xl border px-4 py-2.5 text-left transition',
                                    'border-brand-600 bg-brand-600 text-white shadow-sm' => $lotteryId === $lottery->id,
                                    'border-slate-200 bg-white text-slate-700 hover:border-brand-300' => $lotteryId !== $lottery->id,
                                ])>
                            <div class="text-sm font-semibold">{{ $lottery->name }}</div>
                            <div @class(['text-xs', 'text-brand-100' => $lotteryId === $lottery->id, 'text-slate-500' => $lotteryId !== $lottery->id])>{{ $lottery->category->label() }}</div>
                        </button>
                    @endforeach
                </div>

                {{-- 2. Draw date chips --}}
                <div class="no-scrollbar mb-4 flex gap-2 overflow-x-auto pb-1">
                    @foreach ($this->draws as $d)
                        <button type="button" wire:click="selectDraw({{ $d->id }})" wire:key="draw-{{ $d->id }}"
                                @class([
                                    'shrink-0 rounded-full border px-4 py-1.5 text-sm transition',
                                    'border-slate-900 bg-slate-900 text-white' => $drawId === $d->id,
                                    'border-slate-200 bg-white text-slate-600 hover:border-slate-400' => $drawId !== $d->id,
                                ])>
                            <span class="font-semibold">{{ $d->draw_date->format('D d M') }}</span>
                            <span class="opacity-70">· {{ $d->draw_number }}</span>
                        </button>
                    @endforeach
                </div>

                @if ($draw)
                    <x-share-stock-link :draw="$draw" class="mb-4" />

                    {{-- 3. Set type tabs --}}
                    <div class="card mb-4 overflow-hidden">
                        <div class="no-scrollbar flex overflow-x-auto border-b border-slate-200">
                            @foreach ($this->setTypes as $type)
                                <button type="button" wire:click="selectSetType({{ $type->id }})" wire:key="type-{{ $type->id }}"
                                        @class([
                                            '-mb-px shrink-0 border-b-2 px-5 py-3 text-sm font-semibold transition',
                                            'border-brand-600 text-brand-700' => $setTypeId === $type->id,
                                            'border-transparent text-slate-500 hover:text-slate-800' => $setTypeId !== $type->id,
                                        ])>
                                    {{ $type->name }}
                                    <span class="ms-1 text-xs font-normal text-slate-400">{{ $type->isSingle() ? '1' : count($type->seriesFor($draw->lottery)) }}×{{ inr($draw->face_price, true, 0) }}</span>
                                </button>
                            @endforeach
                        </div>

                        {{-- Barcode gun --}}
                        <div class="flex items-center gap-2 px-3 pt-3">
                            <x-icon name="hash" class="h-5 w-5 shrink-0 text-slate-400" />
                            <input type="text" autocomplete="off" aria-label="Scan a ticket"
                                   x-on:keydown.enter.prevent="$wire.scan($event.target.value); $event.target.value = ''"
                                   placeholder="Scan a ticket with the barcode gun, or type series + number and press Enter"
                                   class="form-input font-mono text-sm">
                        </div>

                        {{-- Filters --}}
                        <div class="flex flex-col gap-2 p-3 sm:flex-row sm:flex-wrap sm:items-center">
                            <div class="flex flex-1 gap-2">
                                <div class="relative min-w-0 flex-1">
                                    <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                                    <input type="search" inputmode="numeric" wire:model.live.debounce.300ms="search"
                                           placeholder="Full number or last digits" class="form-input pl-9 font-mono tracking-wider">
                                </div>
                                <select wire:model.live="match" class="form-input w-32 shrink-0">
                                    <option value="ends">Ends with</option>
                                    <option value="contains">Contains</option>
                                </select>
                            </div>
                            <div class="flex flex-wrap items-center gap-3">
                                @unless ($isSet)
                                    <select wire:model.live="series" class="form-input w-32">
                                        <option value="">All series</option>
                                        @foreach ($draw->series() as $s)
                                            <option value="{{ $s }}">{{ $s }}</option>
                                        @endforeach
                                    </select>
                                @else
                                    <label class="flex items-center gap-2 text-sm text-slate-600">
                                        <input type="checkbox" wire:model.live="completeOnly" class="rounded border-slate-300 text-brand-600 focus:ring-brand-500">
                                        Complete sets only
                                    </label>
                                @endunless
                                <label class="flex items-center gap-2 text-sm text-slate-600">
                                    <input type="checkbox" wire:model.live="hideSold" class="rounded border-slate-300 text-brand-600 focus:ring-brand-500">
                                    Hide sold
                                </label>
                            </div>
                        </div>

                        @if ($isSet)
                            <div class="flex flex-wrap items-center gap-1 border-t border-slate-100 bg-slate-50 px-3 py-2 text-xs text-slate-500">
                                <span class="me-1">{{ $setType->name }} =</span>
                                @foreach ($this->setSeries as $s)
                                    <span class="rounded bg-white px-1.5 py-0.5 font-mono font-semibold text-slate-700 ring-1 ring-slate-200">{{ $s }}</span>
                                @endforeach
                                <span class="ms-1">· selectable only when every series is free</span>
                            </div>
                        @endif
                    </div>

                    {{-- Legend --}}
                    <div class="mb-3 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-slate-600">
                        <span class="flex items-center gap-1.5"><span class="h-3 w-3 rounded border border-brand-400 bg-brand-100"></span>Available</span>
                        <span class="flex items-center gap-1.5"><span class="h-3 w-3 rounded bg-sky-600"></span>Selected by me</span>
                        <span class="flex items-center gap-1.5"><span class="h-3 w-3 rounded border border-amber-300 bg-amber-200"></span>Held by another counter / reserved</span>
                        <span class="flex items-center gap-1.5"><span class="h-3 w-3 rounded bg-slate-200"></span>Sold</span>
                        @if ($isSet)
                            <span class="flex items-center gap-1.5"><span class="h-3 w-3 rounded border border-dashed border-slate-300 bg-white"></span>Incomplete set</span>
                        @endif
                        <span class="ms-auto text-slate-400">Showing {{ number_format(count($grid['cards'])) }} of {{ number_format($grid['total']) }}</span>
                    </div>

                    {{-- Grid --}}
                    @if ($grid['cards'] === [])
                        <div class="card p-10 text-center text-sm text-slate-500">No tickets match.</div>
                    @else
                        <div class="grid grid-cols-[repeat(auto-fill,minmax(6.75rem,1fr))] gap-2">
                            @foreach ($grid['cards'] as $card)
                                @php
                                    $classes = [
                                        'available' => 'border-brand-300 bg-brand-50 text-brand-900 hover:border-brand-500 hover:bg-brand-100 active:scale-[.97]',
                                        'mine' => 'border-sky-700 bg-sky-600 text-white shadow-md ring-2 ring-sky-300 active:scale-[.97]',
                                        'held' => 'cursor-not-allowed border-amber-300 bg-amber-100 text-amber-900',
                                        'sold' => 'cursor-not-allowed border-slate-200 bg-slate-100 text-slate-400',
                                        'partial' => 'cursor-not-allowed border-dashed border-slate-300 bg-white text-slate-400',
                                    ][$card['state']];
                                    $clickable = in_array($card['state'], ['available', 'mine'], true);
                                @endphp

                                @if ($isSet)
                                    <button type="button" wire:key="set-{{ $card['number'] }}-{{ $card['state'] }}"
                                            @if ($clickable) wire:click="toggleSet('{{ $card['number'] }}')" @else disabled @endif
                                            class="rounded-xl border px-2 py-3 text-center transition {{ $classes }}"
                                            title="{{ $card['free'] }} of {{ $card['size'] }} series free">
                                        <div class="font-mono text-lg font-bold tracking-wider">{{ $card['number'] }}</div>
                                        <div class="mt-0.5 text-[11px] font-medium {{ $card['state'] === 'mine' ? 'text-sky-100' : '' }}">
                                            @if ($card['state'] === 'mine')
                                                Selected · {{ $card['size'] }}/{{ $card['size'] }}
                                            @elseif ($card['state'] === 'sold')
                                                Sold
                                            @else
                                                {{ $card['free'] }}/{{ $card['size'] }} series free
                                            @endif
                                        </div>
                                    </button>
                                @else
                                    <button type="button" wire:key="t-{{ $card['id'] }}-{{ $card['state'] }}"
                                            @if ($clickable) wire:click="toggleTicket({{ $card['id'] }})" @else disabled @endif
                                            class="rounded-xl border px-2 py-2.5 text-center transition {{ $classes }}"
                                            @if ($card['holder']) title="Held by {{ $card['holder'] }}" @endif>
                                        <div class="text-[11px] font-bold tracking-wide {{ $card['state'] === 'mine' ? 'text-sky-100' : 'opacity-70' }}">{{ $card['series'] }}</div>
                                        <div @class(['font-mono text-lg font-bold tracking-wider', 'line-through' => $card['state'] === 'sold'])>{{ $card['number'] }}</div>
                                        @if ($card['holder'])
                                            <div class="truncate text-[10px]">{{ $card['holder'] }}</div>
                                        @endif
                                    </button>
                                @endif
                            @endforeach
                        </div>

                        @if (count($grid['cards']) < $grid['total'])
                            <div class="mt-4 text-center">
                                <button type="button" wire:click="loadMore" class="btn-secondary">
                                    <span wire:loading.remove wire:target="loadMore">Load more</span>
                                    <span wire:loading wire:target="loadMore">Loading…</span>
                                </button>
                            </div>
                        @endif
                    @endif
                @endif
            </div>

            {{-- Summary: sticky sidebar on large screens --}}
            <aside class="hidden xl:block">
                <div class="card sticky top-20 flex max-h-[calc(100vh-6rem)] flex-col">
                    @include('livewire.sell.partials.selection-summary')
                </div>
            </aside>
        </div>

        {{-- Summary: bottom bar on phones / tablets --}}
        <div x-data="{ open: false }" class="fixed inset-x-0 bottom-0 z-30 lg:left-64 xl:hidden">
            <div x-cloak x-show="open" x-transition.opacity class="fixed inset-0 bg-slate-900/40" x-on:click="open = false"></div>
            <div class="relative rounded-t-2xl border-t border-slate-200 bg-white shadow-[0_-8px_24px_rgba(15,23,42,.12)]">
                <div x-cloak x-show="open" x-transition class="flex max-h-[65vh] flex-col">
                    @include('livewire.sell.partials.selection-summary')
                </div>
                <div x-show="! open" class="flex items-center gap-3 px-4 py-3">
                    <button type="button" x-on:click="open = true" class="flex flex-1 items-center gap-3 text-left">
                        <span class="flex h-10 min-w-10 items-center justify-center rounded-full bg-sky-600 px-2 text-sm font-bold text-white">{{ $ticketCount }}</span>
                        <span>
                            <span class="block text-lg font-bold text-slate-900">{{ inr($total) }}</span>
                            <span class="block text-xs text-slate-500">{{ $lines->count() }} item(s) · tap to review</span>
                        </span>
                    </button>
                    <button type="button" wire:click="proceed" @disabled($lines->isEmpty()) class="btn-primary px-6 py-3">Continue</button>
                </div>
            </div>
        </div>
    @endif
</div>
