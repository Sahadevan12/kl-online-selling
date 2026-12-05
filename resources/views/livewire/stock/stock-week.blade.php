<div>
    <x-stock-tabs active="week" />

    <x-page-header title="This week" subtitle="Today first, then the next six days. Tap a lottery to add its tickets: scan them, then take a photo of each." />

    @if ($this->needsSetup)
        <div class="card mb-6 flex flex-col gap-3 p-5 sm:flex-row sm:items-center">
            <div class="flex-1 text-sm text-slate-700">
                <div class="font-semibold text-slate-900">Set up your lotteries first</div>
                @switch(\App\Support\ShopLotteries::mode())
                    @case('weekly') Adds Bhagyathara (Mon) to Samrudhi (Sun), each on its draw day. @break
                    @case('bumper') Adds the six bumpers: Christmas New Year, Summer, Vishu, Monsoon, Thiruvonam and Pooja. @break
                    @default Adds Bhagyathara (Mon) to Samrudhi (Sun) and the six bumpers, each on its draw day.
                @endswitch
            </div>
            <button type="button" wire:click="addKeralaLotteries" class="btn-primary whitespace-nowrap"><x-icon name="sparkles" class="h-4 w-4" /> Add Kerala lotteries</button>
        </div>
    @endif

    <div class="space-y-3">
        @foreach ($this->days as $day)
            <div wire:key="day-{{ $day['date']->toDateString() }}" @class(['card overflow-hidden', 'ring-2 ring-brand-500' => $day['today']])>
                <div class="flex flex-col sm:flex-row">
                    <div @class(['flex shrink-0 items-center gap-3 px-4 py-3 sm:w-44 sm:flex-col sm:items-start sm:justify-center sm:gap-0',
                        'bg-brand-600 text-white' => $day['today'], 'bg-slate-50 text-slate-700' => ! $day['today']])>
                        <div class="text-xs font-bold uppercase tracking-wide {{ $day['today'] ? 'text-brand-100' : 'text-slate-500' }}">{{ $day['today'] ? 'Today' : ($day['date']->isTomorrow() ? 'Tomorrow' : $day['date']->format('l')) }}</div>
                        <div class="text-lg font-bold">{{ $day['date']->format('D, d M') }}</div>
                    </div>

                    <div class="flex-1 divide-y divide-slate-100">
                        @forelse ($day['entries'] as $entry)
                            @php($draw = $entry['draw'])
                            <div class="flex flex-col gap-3 px-4 py-3 sm:flex-row sm:items-center" wire:key="e-{{ $day['date']->toDateString() }}-{{ $entry['lottery']->id }}-{{ $draw?->id }}">
                                <div class="min-w-0 flex-1">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="rounded-md bg-slate-900 px-2 py-0.5 font-mono text-xs font-bold text-accent-300">{{ $entry['lottery']->code }}</span>
                                        <span class="text-base font-semibold text-slate-900">{{ $entry['lottery']->name }}</span>
                                        @if ($entry['lottery']->category === \App\Enums\LotteryCategory::Bumper)<x-badge color="violet">Bumper</x-badge>@endif
                                        @if ($draw)<span class="font-mono text-sm text-slate-500">{{ $draw->draw_number }}</span>@endif
                                    </div>
                                    @if ($draw)
                                        <div class="mt-1 flex flex-wrap gap-x-4 gap-y-1 text-sm text-slate-500">
                                            <span><b class="text-slate-800">{{ number_format($draw->available_count) }}</b> on sale</span>
                                            <span><b class="text-slate-800">{{ number_format($draw->sold_count) }}</b> sold</span>
                                            @if ($draw->photo_missing_count)
                                                <span class="text-amber-700"><x-icon name="camera" class="inline h-4 w-4" /> {{ number_format($draw->photo_missing_count) }} without photo</span>
                                            @elseif ($draw->available_count)
                                                <span class="text-emerald-700">All have photos</span>
                                            @endif
                                        </div>
                                    @elseif ($entry['closed'])
                                        <div class="mt-1 text-sm text-slate-400">Sales closed at 1:00 PM.</div>
                                    @else
                                        <div class="mt-1 text-sm text-slate-500">Not started. Start the draw to add its tickets.</div>
                                    @endif
                                </div>

                                <div class="flex flex-wrap gap-2">
                                    @if ($draw && ! $entry['closed'])
                                        <a href="{{ route('stock.add', ['draw' => $draw->id, 'tab' => 'scan']) }}" wire:navigate class="btn-primary"><x-icon name="hash" class="h-4 w-4" /> Scan tickets</a>
                                        <a href="{{ route('stock.add', ['draw' => $draw->id, 'tab' => 'photo']) }}" wire:navigate class="btn-secondary"><x-icon name="camera" class="h-4 w-4" /> Photos</a>
                                    @elseif ($draw)
                                        <a href="{{ route('stock.index', ['draw' => $draw->id]) }}" wire:navigate class="btn-secondary">View stock</a>
                                    @elseif (! $entry['closed'])
                                        <button type="button" wire:click="startDraw({{ $entry['lottery']->id }}, '{{ $day['date']->toDateString() }}')" class="btn-primary"><x-icon name="plus" class="h-4 w-4" /> Start draw</button>
                                    @endif
                                </div>
                            </div>
                        @empty
                            <div class="px-4 py-4 text-sm text-slate-400">No lottery on this day.</div>
                        @endforelse
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    @if ($this->later->isNotEmpty())
        <h2 class="mb-3 mt-8 text-sm font-semibold uppercase tracking-wide text-slate-500">Later draws</h2>
        <div class="card divide-y divide-slate-100">
            @foreach ($this->later as $draw)
                <div class="flex flex-col gap-2 px-4 py-3 sm:flex-row sm:items-center" wire:key="later-{{ $draw->id }}">
                    <div class="flex-1">
                        <span class="font-semibold text-slate-900">{{ $draw->lottery->name }}</span>
                        <span class="font-mono text-sm text-slate-500">{{ $draw->draw_number }} · {{ $draw->draw_date->format('D, d M') }}</span>
                        <div class="text-sm text-slate-500">{{ number_format($draw->available_count) }} on sale @if ($draw->photo_missing_count)· <span class="text-amber-700">{{ number_format($draw->photo_missing_count) }} without photo</span>@endif</div>
                    </div>
                    <a href="{{ route('stock.add', ['draw' => $draw->id, 'tab' => 'scan']) }}" wire:navigate class="btn-secondary">Add tickets</a>
                </div>
            @endforeach
        </div>
    @endif

    @if ($startLottery)
        <x-sheet :title="'Start '.$startLottery->name" close="cancelStart" submit="createDraw">
            <div class="space-y-4">
                <div class="rounded-lg bg-slate-50 p-3 text-sm text-slate-700">
                    Draw on <b>{{ \Illuminate\Support\Carbon::parse($draw_date)->format('l, d M Y') }}</b>. Sales close at 1:00 PM that day.
                </div>
                <div>
                    <label class="form-label" for="w_number">Draw number (printed on the ticket)</label>
                    <input id="w_number" type="text" wire:model="draw_number" class="form-input font-mono uppercase" placeholder="{{ $startLottery->code }}-31" autofocus>
                    <x-input-error :messages="$errors->get('draw_number')" class="mt-1" />
                    <x-input-error :messages="$errors->get('draw_date')" class="mt-1" />
                    <x-input-error :messages="$errors->get('sale_close_at')" class="mt-1" />
                </div>
                <div>
                    <label class="form-label" for="w_price">Face price (₹)</label>
                    <input id="w_price" type="number" step="0.01" min="1" wire:model="face_price" class="form-input max-w-40">
                    <x-input-error :messages="$errors->get('face_price')" class="mt-1" />
                </div>
            </div>
            <x-slot:footer>
                <button type="button" wire:click="cancelStart" class="btn-secondary">Cancel</button>
                <button type="submit" class="btn-primary" wire:loading.attr="disabled">Start and scan tickets</button>
            </x-slot:footer>
        </x-sheet>
    @endif
</div>
