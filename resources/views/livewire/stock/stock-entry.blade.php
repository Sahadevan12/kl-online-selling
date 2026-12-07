<div>
    <x-stock-tabs :draw="$draw" active="add" />

    <x-page-header title="Add tickets" :subtitle="inr($draw->face_price).' per ticket · sale closes '.$draw->sale_close_at->format('d M, h:i A')">
        <x-slot name="actions">
            <label class="sr-only" for="switch-draw">Draw</label>
            <select id="switch-draw" class="form-input w-full font-semibold sm:w-80" onchange="Livewire.navigate(this.value)">
                @foreach ($drawOptions as $option)
                    <option value="{{ route('stock.add', ['draw' => $option->id, 'tab' => $tab]) }}" @selected($option->id === $draw->id)>{{ $option->lottery->name }} · {{ $option->draw_number }} · {{ $option->draw_date->format('d M') }}</option>
                @endforeach
            </select>
        </x-slot>
    </x-page-header>

    <div class="mb-6 grid grid-cols-2 gap-3 sm:grid-cols-5">
        <div class="card p-4"><div class="text-xs uppercase text-slate-500">In stock</div><div class="text-2xl font-bold">{{ number_format($counts->tickets_count) }}</div></div>
        <div class="card p-4"><div class="text-xs uppercase text-slate-500">Available</div><div class="text-2xl font-bold text-brand-700">{{ number_format($counts->available_count) }}</div></div>
        <div class="card p-4"><div class="text-xs uppercase text-slate-500">Sold</div><div class="text-2xl font-bold text-sky-700">{{ number_format($counts->sold_count) }}</div></div>
        <a href="{{ route('stock.add', ['draw' => $draw->id, 'tab' => 'photo']) }}" wire:navigate class="card p-4 hover:ring-2 hover:ring-amber-300"><div class="text-xs uppercase text-slate-500">Photo missing</div><div @class(['text-2xl font-bold', 'text-amber-600' => $withoutPhoto, 'text-slate-400' => ! $withoutPhoto])>{{ number_format($withoutPhoto) }}</div></a>
        <div class="card p-4"><div class="text-xs uppercase text-slate-500">Sale closes</div><div class="text-base font-semibold">{{ $draw->sale_close_at->format('d M, h:i A') }}</div></div>
    </div>

    @unless ($draw->acceptsStock())
        <div class="card flex items-start gap-3 border-amber-200 bg-amber-50 p-5 text-amber-900">
            <x-icon name="warning" class="h-6 w-6 text-amber-500" />
            <div>
                <div class="font-semibold">This draw is closed for stock changes.</div>
                <div class="text-sm">Sales closed {{ $draw->sale_close_at->format('d M Y, h:i A') }} ({{ $draw->status->label() }}). Pick an upcoming draw instead.</div>
            </div>
        </div>
    @else
        <div class="grid gap-6 xl:grid-cols-5">
            {{-- Entry forms --}}
            <div @class(['card min-w-0', 'xl:col-span-3' => $tab !== 'photo', 'xl:col-span-5' => $tab === 'photo'])>
                <div class="no-scrollbar flex overflow-x-auto border-b border-slate-200 px-2" role="tablist">
                    @foreach (['single' => ['Single', 'ticket'], 'set' => ['Full set', 'squares'], 'range' => ['Range', 'pencil'], 'scan' => ['Scan', 'hash'], 'photo' => ['Photos', 'camera'], 'import' => ['Excel', 'clipboard']] as $key => [$label, $icon])
                        <button type="button" role="tab" wire:click="$set('tab', '{{ $key }}')" aria-selected="{{ $tab === $key ? 'true' : 'false' }}"
                                @class([
                                    '-mb-px flex shrink-0 items-center justify-center gap-1.5 whitespace-nowrap border-b-2 px-3 py-3 text-sm font-semibold transition sm:px-4',
                                    'border-brand-600 text-brand-700' => $tab === $key,
                                    'border-transparent text-slate-500 hover:text-slate-700' => $tab !== $key,
                                ])><x-icon :name="$icon" class="h-4 w-4" />{{ $label }}</button>
                    @endforeach
                </div>

                <div class="p-5">
                    @if ($tab === 'single')
                        @php($sample = $draw->series()[0] ?? 'KA')
                        <div wire:key="panel-single" wire:ignore x-data="singleEntry(@js($draw->series()), {{ (float) $draw->face_price }})" x-on:stock-saved.window="clear()" class="space-y-4">
                            <div>
                                <label class="form-label" for="single-number">Ticket</label>
                                <div class="flex gap-2">
                                    <input id="single-number" x-ref="number" type="text" autocomplete="off" autocapitalize="characters" maxlength="40"
                                           x-model="number" x-on:keydown.enter.prevent="add()"
                                           class="form-input h-14 min-w-0 flex-1 font-mono text-lg uppercase tracking-wider" placeholder="{{ $sample }} 991991">
                                    <button type="button" x-on:click="running ? stop() : start()" x-bind:disabled="starting"
                                            :class="running ? 'border-brand-500 bg-brand-100' : 'border-brand-200 bg-white hover:bg-brand-50'"
                                            class="flex h-14 w-14 shrink-0 items-center justify-center rounded-xl border text-brand-800 transition" aria-label="Scan tickets" title="Scan tickets"><x-icon name="scan" class="h-6 w-6" /></button>
                                    <button type="button" x-on:click="add()" class="btn-primary h-14 px-5"><x-icon name="plus" class="h-5 w-5" /><span class="hidden sm:inline">Add</span></button>
                                </div>
                                <p class="form-hint">Type the series and number like {{ $sample }} 123456 and press Add, or tap <x-icon name="scan" class="inline h-4 w-4" /> and scan tickets one after another. A barcode gun works in this box too.</p>
                            </div>
                            <div x-show="running || starting" x-cloak class="relative overflow-hidden rounded-xl bg-slate-900">
                                <video x-ref="video" playsinline muted class="aspect-[4/3] w-full object-cover"></video>
                                <div class="pointer-events-none absolute inset-x-[12%] top-1/2 h-1/3 -translate-y-1/2 rounded-xl border-2 border-white/80 shadow-[0_0_0_9999px_rgba(0,0,0,.35)]"></div>
                                <p class="absolute inset-x-0 bottom-2 text-center text-xs font-semibold text-white" x-text="'Scan each ticket. It is added by itself.'"></p>
                                <button type="button" x-on:click="stop()" class="absolute right-2 top-2 rounded-full bg-white/20 p-1.5 text-white" aria-label="Stop camera"><x-icon name="x" class="h-5 w-5" /></button>
                            </div>
                            <p x-show="error" x-cloak x-text="error" class="rounded-lg bg-red-50 p-3 text-sm text-red-700"></p>
                            <p x-show="notice" x-cloak x-text="notice" class="rounded-lg bg-slate-50 px-3 py-2 text-sm text-slate-700"></p>

                            <div>
                                <div class="mb-2 flex items-center justify-between">
                                    <span class="form-label mb-0">Added: <span x-text="codes.length"></span> ticket(s) · <span x-text="money(codes.length)"></span></span>
                                    <button type="button" x-show="codes.length" x-on:click="clear()" class="text-xs font-semibold text-red-600 hover:underline">Clear list</button>
                                </div>
                                <div class="flex max-h-56 flex-wrap gap-1.5 overflow-y-auto">
                                    <template x-for="code in codes" :key="code">
                                        <span class="inline-flex items-center gap-1 rounded-lg bg-brand-50 py-1 pl-2.5 pr-1 font-mono text-sm font-semibold text-brand-800">
                                            <span x-text="code"></span>
                                            <button type="button" x-on:click="remove(code)" class="rounded p-0.5 text-brand-600 hover:bg-brand-100" aria-label="Remove"><x-icon name="x" class="h-3.5 w-3.5" /></button>
                                        </span>
                                    </template>
                                    <p x-show="!codes.length" class="text-sm text-slate-400">No tickets yet.</p>
                                </div>
                            </div>

                            <button type="button" x-on:click="stop(); $wire.previewSingles(codes)" x-bind:disabled="!codes.length" class="btn-primary">
                                Preview <span x-text="codes.length"></span> ticket(s)
                            </button>
                        </div>
                    @elseif ($tab === 'scan')
                        <div wire:key="panel-scan" wire:ignore x-data="ticketScanner(@js($draw->series()))" x-on:stock-saved.window="clear()" class="space-y-4">
                            <div x-show="running || starting" x-cloak class="relative overflow-hidden rounded-xl bg-slate-900">
                                <video x-ref="video" playsinline muted class="aspect-[4/3] w-full object-cover"></video>
                                <div class="pointer-events-none absolute inset-x-[12%] top-1/2 h-1/3 -translate-y-1/2 rounded-xl border-2 border-white/80 shadow-[0_0_0_9999px_rgba(0,0,0,.35)]"></div>
                                <p class="absolute inset-x-0 bottom-2 text-center text-xs font-semibold text-white">Hold the ticket's barcode or QR code inside the box</p>
                            </div>

                            <div class="flex flex-wrap items-center gap-2">
                                <button type="button" x-show="!running" x-on:click="start()" x-bind:disabled="starting" class="btn-primary">
                                    <x-icon name="search" class="h-5 w-5" /> <span x-text="starting ? 'Opening camera…' : 'Scan with camera'"></span>
                                </button>
                                <button type="button" x-show="running" x-cloak x-on:click="stop()" class="btn-secondary">Stop camera</button>
                                <span class="text-xs text-slate-500">Each ticket beeps once when it's read.</span>
                            </div>
                            <p x-show="error" x-cloak x-text="error" class="rounded-lg bg-red-50 p-3 text-sm text-red-700"></p>

                            <div>
                                <label class="form-label" for="scan-input">Barcode gun, or type a ticket</label>
                                <input id="scan-input" type="text" x-model="manual" x-on:keydown.enter.prevent="addManual()" autocomplete="off"
                                       class="form-input font-mono tracking-wider" placeholder="Scan here with a barcode gun, or type WA 123456 and press Enter">
                                <p class="form-hint">Series ({{ implode(', ', $draw->series()) }}) and the 6-digit number. A barcode gun types into this box by itself.</p>
                            </div>
                            <p x-show="notice" x-cloak x-text="notice" class="rounded-lg bg-slate-50 px-3 py-2 text-sm text-slate-700"></p>

                            <div>
                                <div class="mb-2 flex items-center justify-between">
                                    <span class="form-label mb-0">Scanned: <span x-text="codes.length"></span> ticket(s)</span>
                                    <button type="button" x-show="codes.length" x-on:click="clear()" class="text-xs font-semibold text-red-600 hover:underline">Clear list</button>
                                </div>
                                <div class="flex max-h-56 flex-wrap gap-1.5 overflow-y-auto">
                                    <template x-for="code in codes" :key="code">
                                        <span class="inline-flex items-center gap-1 rounded-lg bg-brand-50 py-1 pl-2.5 pr-1 font-mono text-sm font-semibold text-brand-800">
                                            <span x-text="code"></span>
                                            <button type="button" x-on:click="remove(code)" class="rounded p-0.5 text-brand-600 hover:bg-brand-100" aria-label="Remove"><x-icon name="x" class="h-3.5 w-3.5" /></button>
                                        </span>
                                    </template>
                                    <p x-show="!codes.length" class="text-sm text-slate-400">Nothing scanned yet.</p>
                                </div>
                            </div>

                            <template x-if="unread.length">
                                <div class="rounded-lg border border-amber-200 bg-amber-50 p-3 text-xs text-amber-900">
                                    <div class="font-semibold">Couldn't read a series and number from these codes:</div>
                                    <ul class="mt-1 list-disc space-y-0.5 pl-4 font-mono"><template x-for="u in unread" :key="u"><li x-text="u"></li></template></ul>
                                    <div class="mt-1">Send this text to your software support so the scanner can learn this ticket format.</div>
                                </div>
                            </template>

                            <div x-data="{ as: 'single', setType: @js($setTypeId) }" class="space-y-3 rounded-xl border border-slate-200 p-3">
                                <div class="text-sm font-semibold text-slate-700">Add each scanned ticket as</div>
                                <div class="grid grid-cols-2 gap-2 rounded-xl bg-slate-100 p-1">
                                    <button type="button" x-on:click="as = 'single'" :class="as === 'single' ? 'bg-white text-brand-700 shadow-sm' : 'text-slate-500'" class="rounded-lg px-3 py-2 text-sm font-semibold">Single ticket</button>
                                    <button type="button" x-on:click="as = 'set'" :class="as === 'set' ? 'bg-white text-brand-700 shadow-sm' : 'text-slate-500'" class="rounded-lg px-3 py-2 text-sm font-semibold">Full set</button>
                                </div>
                                <div x-show="as === 'set'" x-cloak>
                                    <select x-model="setType" class="form-input" aria-label="Set type">
                                        @foreach ($this->setTypes as $type)
                                            <option value="{{ $type->id }}">{{ $type->name }} ({{ $type->sizeLabel() }})</option>
                                        @endforeach
                                    </select>
                                    <p class="form-hint">Each scanned number is added in every series of the set.</p>
                                </div>
                                <button type="button" x-on:click="$wire.previewScan(codes, as, Number(setType))" x-bind:disabled="!codes.length" class="btn-primary w-full sm:w-auto">
                                    Preview <span x-text="codes.length"></span> <span x-text="as === 'set' ? 'number(s) as full sets' : 'ticket(s)'"></span>
                                </button>
                            </div>
                        </div>
                    @elseif ($tab === 'photo')
                        {{-- One tap per ticket: camera opens, photo saves by itself --}}
                        <div wire:key="panel-photo" x-data="ticketPhoto()" class="mb-8">
                            <div class="mb-3 flex items-center gap-3 rounded-lg bg-brand-50 p-3 text-sm text-brand-900">
                                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-brand-600 text-white"><x-icon name="camera" class="h-5 w-5" /></span>
                                <span>Tap <b>Photo</b> next to a ticket and take its picture. It saves by itself and customers see it when they book that ticket.</span>
                            </div>

                            <div class="mb-3 flex flex-wrap items-center gap-2">
                                <input type="text" inputmode="numeric" maxlength="6" wire:model.live.debounce.400ms="photoSearch" class="form-input max-w-48 font-mono" placeholder="Find number" aria-label="Find a ticket number">
                                @if ($photoBatch)
                                    <span class="rounded-full bg-amber-100 px-3 py-1 text-xs font-semibold text-amber-900">Just scanned</span>
                                    <button type="button" wire:click="showAllPhotos" class="text-sm font-semibold text-brand-700 hover:underline">Show all tickets</button>
                                @endif
                                <span x-show="busy" x-cloak class="text-sm font-semibold text-brand-700">Uploading <span x-text="progress"></span>%…</span>
                                <span x-show="error" x-cloak x-text="error" class="text-sm text-red-600"></span>
                            </div>

                            @if ($this->photoList->isEmpty())
                                <p class="rounded-lg bg-slate-50 p-4 text-sm text-slate-500">No tickets in stock{{ $photoSearch !== '' ? ' match '.$photoSearch : '' }}. Scan or type the tickets in first.</p>
                            @else
                                <div class="grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                                    @foreach ($this->photoList as $t)
                                        <div wire:key="pt-{{ $t->id }}" @class(['flex items-center gap-3 rounded-xl border p-2', 'border-amber-200 bg-amber-50/40' => ! $t->photo_id, 'border-slate-200' => $t->photo_id])>
                                            @if ($t->photo)
                                                <a href="{{ $t->photo->url() }}" target="_blank" rel="noopener" class="shrink-0"><img src="{{ $t->photo->url() }}" alt="Photo of {{ $t->series }} {{ $t->number }}" class="h-12 w-16 rounded-lg object-cover ring-1 ring-slate-200" loading="lazy"></a>
                                            @else
                                                <span class="flex h-12 w-16 shrink-0 items-center justify-center rounded-lg bg-white text-amber-500 ring-1 ring-amber-200"><x-icon name="camera" class="h-5 w-5" /></span>
                                            @endif
                                            <div class="min-w-0 flex-1 font-mono">
                                                <div class="text-base font-bold text-slate-900">{{ $t->series }} {{ $t->number }}</div>
                                                <div class="font-sans text-xs {{ $t->photo_id ? 'text-emerald-700' : 'text-amber-700' }}">{{ $t->photo_id ? 'Photo added' : 'No photo yet' }}</div>
                                            </div>
                                            <label @class(['cursor-pointer px-3 py-2 text-sm', 'btn-primary' => ! $t->photo_id, 'btn-secondary' => $t->photo_id]) x-bind:class="busy && 'pointer-events-none opacity-50'">
                                                <input type="file" accept="image/*" capture="environment" class="sr-only" x-on:change="pickFor($event, {{ $t->id }})">
                                                {{ $t->photo_id ? 'Retake' : 'Photo' }}
                                            </label>
                                        </div>
                                    @endforeach
                                </div>
                                @if ($this->photoList->count() >= 120)
                                    <p class="mt-2 text-xs text-slate-500">Showing the first 120. Type a number to find others.</p>
                                @endif
                            @endif
                        </div>

                        <details class="rounded-xl border border-slate-200 p-4" @if ($photoNumber !== '') open @endif>
                            <summary class="cursor-pointer text-sm font-semibold text-slate-700">One photo for several tickets of the same number</summary>
                        <div class="mt-4 grid gap-6 lg:grid-cols-5">
                            <div class="space-y-4 lg:col-span-3">
                                <div class="rounded-lg bg-brand-50 p-3 text-sm text-brand-900">
                                    Lay out the tickets of one number side by side and photograph them together.
                                    Customers see it on the link, and it disappears by itself when the tickets are sold.
                                </div>
                                <div>
                                    <label class="form-label" for="photoNumber">Ticket number in the photo</label>
                                    <input id="photoNumber" type="text" inputmode="numeric" maxlength="6" wire:model.live.debounce.400ms="photoNumber" class="form-input max-w-xs font-mono text-lg tracking-widest" placeholder="123456">
                                    <x-input-error :messages="$errors->get('photoNumber')" class="mt-1" />
                                </div>

                                @if (strlen($photoNumber) === 6)
                                    @if ($this->photoTickets->isEmpty())
                                        <div class="rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">No ticket {{ $photoNumber }} is on sale for this draw. Add the stock first (Scan, Sets or Range).</div>
                                    @else
                                        <div>
                                            <span class="form-label">Series in the photo</span>
                                            <div class="grid grid-cols-4 gap-2 sm:grid-cols-6">
                                                @foreach ($this->photoTickets as $t)
                                                    <label class="relative flex cursor-pointer items-center justify-center rounded-lg border border-slate-200 py-2 font-mono text-sm font-semibold text-slate-700 has-[:checked]:border-brand-500 has-[:checked]:bg-brand-600 has-[:checked]:text-white" wire:key="ps-{{ $t->id }}">
                                                        <input type="checkbox" value="{{ $t->series }}" wire:model="photoSeries" class="sr-only">
                                                        {{ $t->series }}
                                                        @if ($t->photo_id)<span class="absolute -right-1 -top-1 h-2.5 w-2.5 rounded-full bg-emerald-500 ring-2 ring-white" title="Has a photo"></span>@endif
                                                    </label>
                                                @endforeach
                                            </div>
                                            <p class="form-hint">Untick any series that is not in the photo. A green dot means it already has a photo (a new one replaces it).</p>
                                            <x-input-error :messages="$errors->get('photoSeries')" class="mt-1" />
                                        </div>

                                        <div x-data="ticketPhoto()" class="space-y-3">
                                            <div class="flex flex-wrap gap-2">
                                                <label class="btn-primary cursor-pointer">
                                                    <input type="file" accept="image/*" capture="environment" class="sr-only" x-on:change="pick($event)">
                                                    Take photo
                                                </label>
                                                <label class="btn-secondary cursor-pointer">
                                                    <input type="file" accept="image/*" class="sr-only" x-on:change="pick($event)">
                                                    Choose from gallery
                                                </label>
                                            </div>
                                            <p x-show="busy" x-cloak class="text-sm text-slate-500">Uploading… <span x-text="progress"></span>%</p>
                                            <p x-show="error" x-cloak x-text="error" class="text-sm text-red-600"></p>

                                            @if ($photo)
                                                <div class="overflow-hidden rounded-xl border border-slate-200">
                                                    <img src="{{ $photo->temporaryUrl() }}" alt="New photo" class="max-h-80 w-full bg-slate-100 object-contain">
                                                </div>
                                                <button type="button" wire:click="savePhoto" wire:loading.attr="disabled" wire:target="savePhoto" class="btn-primary w-full sm:w-auto">
                                                    <span wire:loading.remove wire:target="savePhoto">Save photo for {{ $photoNumber }} ({{ count($photoSeries) }} ticket(s))</span>
                                                    <span wire:loading wire:target="savePhoto">Saving…</span>
                                                </button>
                                            @endif
                                            <x-input-error :messages="$errors->get('photo')" />
                                        </div>

                                        @php($current = $this->photoTickets->pluck('photo')->filter()->unique('id'))
                                        @if ($current->isNotEmpty())
                                            <div>
                                                <span class="form-label">Photos customers see now</span>
                                                <div class="flex flex-wrap gap-3">
                                                    @foreach ($current as $ph)
                                                        <div class="w-40" wire:key="ph-{{ $ph->id }}">
                                                            <a href="{{ $ph->url() }}" target="_blank" rel="noopener"><img src="{{ $ph->url() }}" alt="Ticket photo" class="h-28 w-40 rounded-lg object-cover ring-1 ring-slate-200"></a>
                                                            <div class="mt-1 text-xs text-slate-500">{{ $this->photoTickets->where('photo_id', $ph->id)->pluck('series')->implode(', ') }}</div>
                                                            <button type="button" wire:click="removePhoto({{ $ph->id }})" wire:confirm="Remove this photo?" class="text-xs font-semibold text-red-600 hover:underline">Remove</button>
                                                        </div>
                                                    @endforeach
                                                </div>
                                            </div>
                                        @endif
                                    @endif
                                @endif
                            </div>

                            <div class="lg:col-span-2">
                                <div class="form-label">Numbers on sale without a photo</div>
                                @if ($this->numbersWithoutPhoto->isEmpty())
                                    <p class="rounded-lg bg-emerald-50 p-3 text-sm text-emerald-800">Every ticket on sale has a photo.</p>
                                @else
                                    <div class="grid grid-cols-3 gap-2">
                                        @foreach ($this->numbersWithoutPhoto as $row)
                                            <button type="button" wire:click="choosePhotoNumber('{{ $row->number }}')" wire:key="np-{{ $row->number }}"
                                                    @class(['rounded-lg border px-2 py-1.5 text-center transition', 'border-brand-500 bg-brand-50' => $row->number === $photoNumber, 'border-slate-200 hover:border-brand-300' => $row->number !== $photoNumber])>
                                                <div class="font-mono text-sm font-semibold">{{ $row->number }}</div>
                                                <div class="text-[11px] text-slate-500">{{ $row->tickets }} ticket(s)</div>
                                            </button>
                                        @endforeach
                                    </div>
                                    <p class="form-hint mt-2">{{ number_format($withoutPhoto) }} ticket(s) on sale have no photo. Tap a number to photograph it.</p>
                                @endif
                            </div>
                        </div>
                        </details>
                    @elseif ($tab === 'range')
                        <p class="mb-4 text-sm text-slate-500">Pick the series, then the first and last number, e.g. WA 123400 to 123499. Tap <b>Select all</b> to use the same range in every series.</p>
                        <form wire:submit="previewRange" class="space-y-5">
                            <div>
                                <div class="flex items-center justify-between">
                                    <span class="form-label">Series</span>
                                    <button type="button" wire:click="toggleAllSeries" class="text-xs font-semibold text-brand-700 hover:underline">
                                        {{ count($rangeSeries) === count($draw->series()) ? 'Clear all' : 'Select all' }}
                                    </button>
                                </div>
                                <div class="grid grid-cols-4 gap-2 sm:grid-cols-6">
                                    @foreach ($draw->series() as $s)
                                        <label class="flex cursor-pointer items-center justify-center rounded-lg border border-slate-200 py-2.5 font-mono text-sm font-semibold text-slate-700 has-[:checked]:border-brand-500 has-[:checked]:bg-brand-600 has-[:checked]:text-white">
                                            <input type="checkbox" value="{{ $s }}" wire:model.live="rangeSeries" class="sr-only">
                                            {{ $s }}
                                        </label>
                                    @endforeach
                                </div>
                                <x-input-error :messages="$errors->get('rangeSeries')" class="mt-1" />
                            </div>
                            <div class="grid grid-cols-2 gap-4">
                                <div>
                                    <label class="form-label" for="rangeFrom">From number</label>
                                    <input id="rangeFrom" type="text" inputmode="numeric" maxlength="6" wire:model.live.debounce.400ms="rangeFrom" class="form-input font-mono text-lg tracking-widest" placeholder="000000">
                                    <x-input-error :messages="$errors->get('rangeFrom')" class="mt-1" />
                                </div>
                                <div>
                                    <label class="form-label" for="rangeTo">To number</label>
                                    <input id="rangeTo" type="text" inputmode="numeric" maxlength="6" wire:model.live.debounce.400ms="rangeTo" class="form-input font-mono text-lg tracking-widest" placeholder="000099">
                                    <x-input-error :messages="$errors->get('rangeTo')" class="mt-1" />
                                </div>
                            </div>
                            @if (preg_match('/^\d{6}$/', $rangeFrom) && preg_match('/^\d{6}$/', $rangeTo) && (int) $rangeTo >= (int) $rangeFrom && $rangeSeries)
                                <p class="text-sm text-slate-600">
                                    {{ number_format((int) $rangeTo - (int) $rangeFrom + 1) }} number(s) × {{ count($rangeSeries) }} series =
                                    <span class="font-semibold">{{ number_format(((int) $rangeTo - (int) $rangeFrom + 1) * count($rangeSeries)) }} tickets</span>
                                </p>
                            @endif
                            <button type="submit" class="btn-primary" wire:loading.attr="disabled">Preview</button>
                        </form>
                    @elseif ($tab === 'set')
                        @php($sample = $draw->series()[0] ?? 'KA')
                        <div wire:key="panel-set" x-data="fullSetEntry(@js($draw->series()), @js($this->setTypes->mapWithKeys(fn ($t) => [$t->id => count($t->seriesFor($draw->lottery))])))"
                             x-on:stock-saved.window="first = ''; last = ''; notice = ''" class="space-y-5">
                            <p class="text-sm text-slate-500">Type or scan the first and last ticket. Every number from first to last is added in every series of the set. For one number, leave Last ticket empty.</p>
                            <div wire:ignore class="space-y-4">
                                <div class="grid gap-4 sm:grid-cols-2">
                                    @foreach (['first' => ['First ticket', '991991'], 'last' => ['Last ticket', '991999']] as $field => [$label, $num])
                                        <div>
                                            <label class="form-label" for="set-{{ $field }}">{{ $label }}</label>
                                            <div class="flex gap-2">
                                                <input id="set-{{ $field }}" x-ref="{{ $field }}" type="text" autocomplete="off" autocapitalize="characters" maxlength="40" x-model="{{ $field }}"
                                                       x-on:keydown.enter.prevent="{{ $field === 'first' ? '$refs.last.focus()' : 'preview()' }}"
                                                       class="form-input h-14 min-w-0 flex-1 font-mono text-lg uppercase tracking-wider" placeholder="{{ $sample }} {{ $num }}">
                                                <button type="button" x-on:click="scanInto('{{ $field }}')" x-bind:disabled="starting"
                                            :class="running && target === '{{ $field }}' ? 'border-brand-500 bg-brand-100' : 'border-brand-200 bg-white hover:bg-brand-50'"
                                            class="flex h-14 w-14 shrink-0 items-center justify-center rounded-xl border text-brand-800 transition" aria-label="Scan {{ strtolower($label) }}" title="Scan {{ strtolower($label) }}"><x-icon name="scan" class="h-6 w-6" /></button>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            <div x-show="running || starting" x-cloak class="relative overflow-hidden rounded-xl bg-slate-900">
                                <video x-ref="video" playsinline muted class="aspect-[4/3] w-full object-cover"></video>
                                <div class="pointer-events-none absolute inset-x-[12%] top-1/2 h-1/3 -translate-y-1/2 rounded-xl border-2 border-white/80 shadow-[0_0_0_9999px_rgba(0,0,0,.35)]"></div>
                                <p class="absolute inset-x-0 bottom-2 text-center text-xs font-semibold text-white" x-text="target === 'first' ? 'Scan the FIRST ticket' : 'Scan the LAST ticket'"></p>
                                <button type="button" x-on:click="stop()" class="absolute right-2 top-2 rounded-full bg-white/20 p-1.5 text-white" aria-label="Stop camera"><x-icon name="x" class="h-5 w-5" /></button>
                            </div>
                            <p x-show="error" x-cloak x-text="error" class="rounded-lg bg-red-50 p-3 text-sm text-red-700"></p>
                            <p x-show="notice" x-cloak x-text="notice" class="rounded-lg bg-slate-50 px-3 py-2 text-sm text-slate-700"></p>

                                <p x-show="count()" x-cloak x-text="summary()" class="text-sm font-semibold text-slate-700"></p>
                            </div>

                            <div>
                                <label class="form-label" for="setTypeId">Set type</label>
                                <select id="setTypeId" wire:model.live="setTypeId" class="form-input">
                                    @foreach ($this->setTypes as $type)
                                        <option value="{{ $type->id }}">{{ $type->name }} ({{ $type->sizeLabel() }})</option>
                                    @endforeach
                                </select>
                                @if ($this->selectedSetSeries)
                                    <div class="mt-2 flex flex-wrap gap-1">
                                        @foreach ($this->selectedSetSeries as $s)
                                            <span class="rounded bg-brand-50 px-1.5 py-0.5 font-mono text-xs font-semibold text-brand-700">{{ $s }}</span>
                                        @endforeach
                                    </div>
                                @endif
                            </div>

                            <button type="button" x-on:click="preview()" class="btn-primary" wire:loading.attr="disabled">Preview</button>
                        </div>
                    @else
                        <form wire:submit="previewImport" class="space-y-5">
                            <div class="rounded-lg bg-slate-50 p-4 text-sm text-slate-600">
                                Two columns with headings <span class="font-mono font-semibold">series</span> and <span class="font-mono font-semibold">number</span>, one row per ticket.
                                Keep the number column as text so leading zeros stay.
                                <div class="mt-2 flex flex-wrap gap-3">
                                    <a href="{{ route('stock.template', ['draw' => $draw->id]) }}" class="font-semibold text-brand-700 hover:underline">Download .xlsx template</a>
                                    <a href="{{ route('stock.template', ['draw' => $draw->id, 'format' => 'csv']) }}" class="font-semibold text-brand-700 hover:underline">Download .csv template</a>
                                </div>
                            </div>
                            <div>
                                <label class="form-label" for="upload">File</label>
                                <input id="upload" type="file" wire:model="upload" accept=".xlsx,.xls,.csv" class="block w-full text-sm text-slate-600 file:mr-4 file:rounded-lg file:border-0 file:bg-brand-50 file:px-4 file:py-2 file:text-sm file:font-semibold file:text-brand-700 hover:file:bg-brand-100">
                                <div wire:loading wire:target="upload" class="mt-1 text-xs text-slate-500">Uploading…</div>
                                <x-input-error :messages="$errors->get('upload')" class="mt-1" />
                            </div>
                            <button type="submit" class="btn-primary" wire:loading.attr="disabled" wire:target="upload,previewImport">Preview</button>
                        </form>
                    @endif
                </div>
            </div>

            {{-- Preview --}}
            <div @class(['xl:col-span-2', 'hidden' => $tab === 'photo'])>
                <div class="card sticky top-20 p-5">
                    <h3 class="text-base font-semibold text-slate-900">Preview</h3>

                    <div wire:loading wire:target="previewRange,previewSet,previewSetRange,previewImport,previewScan,previewSingles" class="py-6 text-sm text-slate-500">Checking tickets…</div>

                    <div wire:loading.remove wire:target="previewRange,previewSet,previewSetRange,previewImport,previewScan,previewSingles">
                        @if ($preview === [] && $lastSaved)
                            <div class="mt-3 rounded-xl border border-emerald-200 bg-emerald-50 p-4">
                                <div class="flex items-center gap-2 font-semibold text-emerald-800"><x-icon name="check-circle" class="h-5 w-5" /> Saved</div>
                                <dl class="mt-3 grid grid-cols-3 gap-2 text-center">
                                    <div class="rounded-lg bg-white p-2"><dt class="text-[11px] uppercase text-slate-500">Added</dt><dd class="text-xl font-bold text-slate-900">{{ number_format($lastSaved['added']) }}</dd></div>
                                    <div class="rounded-lg bg-white p-2"><dt class="text-[11px] uppercase text-slate-500">Duplicates skipped</dt><dd class="text-xl font-bold {{ $lastSaved['skipped'] ? 'text-red-700' : 'text-slate-400' }}">{{ number_format($lastSaved['skipped']) }}</dd></div>
                                    <div class="rounded-lg bg-white p-2"><dt class="text-[11px] uppercase text-slate-500">Total</dt><dd class="text-xl font-bold text-brand-700">{{ $lastSaved['value'] }}</dd></div>
                                </dl>
                                <div class="mt-3 flex flex-wrap gap-2">
                                    <button type="button" wire:click="photographLast" class="btn-primary"><x-icon name="camera" class="h-4 w-4" /> Take photos of these</button>
                                    <button type="button" wire:click="$set('lastSaved', [])" class="btn-secondary">Add more</button>
                                </div>
                            </div>
                        @elseif ($preview === [])
                            <p class="py-6 text-sm text-slate-500">Fill in the form and press Preview. Nothing is saved until you confirm.</p>
                        @elseif ($preview['blocking_error'])
                            <div class="mt-3 rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-800">{{ $preview['blocking_error'] }}</div>
                        @else
                            <div class="mt-3 grid grid-cols-2 gap-3">
                                <div class="rounded-lg bg-brand-50 p-3">
                                    <div class="text-xs font-medium uppercase text-brand-700">Will be added</div>
                                    <div class="text-2xl font-bold text-brand-800">{{ number_format($preview['valid_count']) }}</div>
                                    <div class="text-xs text-brand-700">{{ inr($preview['valid_count'] * $draw->face_price) }}</div>
                                </div>
                                <div @class(['rounded-lg p-3', 'bg-red-50' => $preview['error_count'], 'bg-slate-50' => ! $preview['error_count']])>
                                    <div class="text-xs font-medium uppercase {{ $preview['error_count'] ? 'text-red-700' : 'text-slate-500' }}">Skipped</div>
                                    <div class="text-2xl font-bold {{ $preview['error_count'] ? 'text-red-700' : 'text-slate-400' }}">{{ number_format($preview['error_count']) }}</div>
                                </div>
                            </div>

                            @if ($preview['sample'])
                                <div class="mt-4 text-xs font-semibold uppercase text-slate-500">Tickets</div>
                                <p class="mt-1 font-mono text-sm leading-relaxed text-slate-700">
                                    {{ collect($preview['sample'])->map(fn ($r) => $r['series'].' '.$r['number'])->implode(', ') }}@if ($preview['valid_count'] > count($preview['sample'])), … and {{ number_format($preview['valid_count'] - count($preview['sample'])) }} more @endif
                                </p>
                            @endif

                            @foreach ($preview['warnings'] as $warning)
                                <div class="mt-3 rounded-lg border border-amber-200 bg-amber-50 p-3 text-xs text-amber-900">{{ $warning }}</div>
                            @endforeach

                            @if ($preview['by_series'])
                                <div class="mt-4 text-xs font-semibold uppercase text-slate-500">By series</div>
                                <div class="mt-1 flex flex-wrap gap-1.5">
                                    @foreach ($preview['by_series'] as $s => $n)
                                        <span class="rounded bg-slate-100 px-2 py-0.5 font-mono text-xs">{{ $s }} × {{ $n }}</span>
                                    @endforeach
                                </div>
                            @endif

                            @if ($preview['reasons'])
                                <div class="mt-4 text-xs font-semibold uppercase text-slate-500">Why rows were skipped</div>
                                <ul class="mt-1 space-y-1 text-sm">
                                    @foreach ($preview['reasons'] as $reason => $n)
                                        <li class="flex justify-between"><span class="text-slate-600">{{ $reason }}</span><span class="font-semibold text-red-700">{{ $n }}</span></li>
                                    @endforeach
                                </ul>
                                <div class="mt-3 max-h-56 overflow-y-auto rounded-lg border border-slate-200">
                                    <table class="w-full text-xs">
                                        <thead class="sticky top-0 bg-slate-50 text-left text-slate-500"><tr><th class="px-2 py-1">Row</th><th class="px-2 py-1">Series</th><th class="px-2 py-1">Number</th><th class="px-2 py-1">Problem</th></tr></thead>
                                        <tbody class="divide-y divide-slate-100">
                                            @foreach ($preview['errors'] as $error)
                                                <tr><td class="px-2 py-1 text-slate-400">{{ $error['row'] ?? '—' }}</td><td class="px-2 py-1 font-mono">{{ $error['series'] }}</td><td class="px-2 py-1 font-mono">{{ $error['number'] }}</td><td class="px-2 py-1 text-red-700">{{ $error['reason'] }}</td></tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                                @if ($preview['error_count'] > count($preview['errors']))
                                    <p class="form-hint">Showing the first {{ count($preview['errors']) }} of {{ number_format($preview['error_count']) }}.</p>
                                @endif
                            @endif

                            <div class="mt-5 flex flex-wrap gap-2">
                                @if ($previewToken)
                                    <button type="button" wire:click="confirm" wire:loading.attr="disabled" class="btn-primary flex-1">
                                        Confirm: add {{ number_format($preview['valid_count']) }} tickets
                                    </button>
                                @endif
                                <button type="button" wire:click="discardPreview" class="btn-secondary">Discard</button>
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    @endunless

    {{-- Recent entries --}}
    <div class="card mt-6">
        <div class="border-b border-slate-200 px-5 py-4">
            <h3 class="text-base font-semibold text-slate-900">Recent stock entries for this draw</h3>
            <p class="text-sm text-slate-500">Undo removes the entry's tickets that are still unsold; sold or held tickets are kept.</p>
        </div>
        <div class="overflow-x-auto">
            <table class="table-base">
                <thead><tr><th>When</th><th>By</th><th>Method</th><th class="text-right">Added</th><th class="text-right">Still in stock</th><th></th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($batches as $batch)
                        <tr wire:key="batch-{{ $batch->id }}">
                            <td>{{ $batch->created_at->format('d M, h:i A') }}</td>
                            <td>{{ $batch->user?->name ?? 'System' }}</td>
                            <td>
                                {{ $batch->method->label() }}
                                @if (isset($batch->meta['set_type']))<span class="text-slate-500">· {{ $batch->meta['set_type'] }}</span>@endif
                                @if (isset($batch->meta['from']))<span class="font-mono text-xs text-slate-500">· {{ $batch->meta['from'] }}–{{ $batch->meta['to'] }}</span>@endif
                                @if (isset($batch->meta['undone_at']))<x-badge color="amber">Undone</x-badge>@endif
                            </td>
                            <td class="text-right tabular-nums">{{ number_format($batch->ticket_count) }}</td>
                            <td class="text-right tabular-nums">{{ number_format($batch->tickets_count) }}</td>
                            <td class="text-right">
                                @if ($batch->tickets_count > 0 && $draw->acceptsStock())
                                    <button type="button" wire:click="undoBatch({{ $batch->id }})" wire:confirm="Remove the unsold tickets added by this entry?" class="btn-secondary px-3 py-1 text-xs text-red-600">Undo</button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-8 text-center text-slate-500">No stock entered for this draw yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
