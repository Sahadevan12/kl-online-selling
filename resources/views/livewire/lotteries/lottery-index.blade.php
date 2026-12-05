<div>
    <x-setup-tabs active="lotteries" />

    <x-page-header title="Lotteries" subtitle="Kerala State lotteries this shop stocks. The face price is copied to each new draw and is the only selling price.">
        <x-slot name="actions">
            @if ($missingCount)
                <button type="button" wire:click="addKeralaLotteries" wire:confirm="Add {{ $missingCount }} Kerala lotteries (weekly and bumper) that are not in your list yet?" class="btn-secondary whitespace-nowrap"><x-icon name="sparkles" class="h-4 w-4" /> Add Kerala lotteries ({{ $missingCount }})</button>
            @endif
            <button type="button" wire:click="create" class="btn-primary whitespace-nowrap"><x-icon name="plus" class="h-4 w-4" /> Add lottery</button>
        </x-slot>
    </x-page-header>

    @unless (\App\Support\ShopLotteries::sellsAll())
        <p class="mb-4 rounded-lg bg-slate-50 px-4 py-2 text-sm text-slate-600">Showing {{ strtolower(\App\Support\ShopLotteries::OPTIONS[\App\Support\ShopLotteries::mode()]) }} lotteries. Change this in <a href="{{ route('settings.edit') }}" wire:navigate class="font-semibold text-brand-700 hover:underline">Settings</a>.</p>
    @endunless

    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        @forelse ($lotteries as $lottery)
            <div wire:key="lottery-{{ $lottery->id }}" @class(['card flex flex-col p-5', 'opacity-60' => ! $lottery->is_active])>
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <div class="flex items-center gap-2">
                            <span class="rounded-md bg-slate-900 px-2 py-0.5 font-mono text-xs font-bold text-accent-300">{{ $lottery->code }}</span>
                            <h3 class="truncate text-base font-semibold text-slate-900">{{ $lottery->name }}</h3>
                        </div>
                        <div class="mt-1 flex flex-wrap items-center gap-2 text-sm text-slate-500">
                            <x-badge :color="$lottery->category === \App\Enums\LotteryCategory::Bumper ? 'violet' : 'blue'">{{ $lottery->category->label() }}</x-badge>
                            @if ($lottery->scheduleLabel())<span class="font-medium text-slate-700">{{ $lottery->scheduleLabel() }}</span>@endif
                            @unless ($lottery->is_active)<x-badge color="red">Inactive</x-badge>@endunless
                            <span>{{ $lottery->draws_count }} {{ Str::plural('draw', $lottery->draws_count) }}</span>
                        </div>
                    </div>
                    <div class="text-right">
                        <div class="text-xl font-bold text-slate-900">{{ inr($lottery->face_price) }}</div>
                        <div class="text-xs text-slate-500">face price</div>
                    </div>
                </div>

                <div class="mt-4 flex flex-wrap gap-1">
                    @foreach ($lottery->series as $s)
                        <span class="rounded bg-slate-100 px-1.5 py-0.5 font-mono text-xs text-slate-600">{{ $s }}</span>
                    @endforeach
                </div>

                <div class="mt-auto flex gap-2 pt-5">
                    <button type="button" wire:click="edit({{ $lottery->id }})" class="btn-secondary px-3 py-1.5 text-xs">Edit</button>
                    <button type="button" wire:click="toggleActive({{ $lottery->id }})" class="btn-secondary px-3 py-1.5 text-xs">{{ $lottery->is_active ? 'Deactivate' : 'Activate' }}</button>
                    @if ($lottery->draws_count === 0)
                        <button type="button" wire:click="delete({{ $lottery->id }})" wire:confirm="Delete {{ $lottery->name }}?" class="btn-secondary ms-auto px-3 py-1.5 text-xs text-red-600">Delete</button>
                    @endif
                </div>
            </div>
        @empty
            <div class="card col-span-full p-10 text-center text-slate-500">No lotteries yet. Add the lotteries your agency stocks.</div>
        @endforelse
    </div>

    @if ($showForm)
        <x-sheet :title="$editingId ? 'Edit lottery' : 'Add lottery'" submit="save" maxWidth="sm:max-w-2xl">
            <div class="grid gap-4 sm:grid-cols-6">
                <div class="sm:col-span-4">
                    <label class="form-label" for="l_name">Name</label>
                    <input id="l_name" type="text" wire:model="name" class="form-input" placeholder="Bhagyathara">
                    <x-input-error :messages="$errors->get('name')" class="mt-1" />
                </div>
                <div class="sm:col-span-2">
                    <label class="form-label" for="l_code">Code</label>
                    <input id="l_code" type="text" wire:model="code" maxlength="4" class="form-input font-mono uppercase" placeholder="BT">
                    <x-input-error :messages="$errors->get('code')" class="mt-1" />
                </div>
                <div class="sm:col-span-3">
                    <label class="form-label" for="l_category">Category</label>
                    <select id="l_category" wire:model.live="category" class="form-input">
                        @foreach ($categories as $c)
                            <option value="{{ $c->value }}">{{ $c->label() }}</option>
                        @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('category')" class="mt-1" />
                </div>
                <div class="sm:col-span-3">
                    @if ($category === 'bumper')
                        <label class="form-label" for="l_month">Draw month</label>
                        <select id="l_month" wire:model="draw_month" class="form-input">
                            <option value="">Not set</option>
                            @foreach (range(1, 12) as $m)
                                <option value="{{ $m }}">{{ date('F', mktime(0, 0, 0, $m, 1)) }}</option>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('draw_month')" class="mt-1" />
                    @else
                        <label class="form-label" for="l_day">Draw day</label>
                        <select id="l_day" wire:model="draw_day" class="form-input">
                            <option value="">Not set</option>
                            @foreach (\App\Models\Lottery::DAYS as $d => $dayName)
                                <option value="{{ $d }}">{{ $dayName }}</option>
                            @endforeach
                        </select>
                        <p class="form-hint">New draws get the next date on this day.</p>
                        <x-input-error :messages="$errors->get('draw_day')" class="mt-1" />
                    @endif
                </div>
                <div class="sm:col-span-3">
                    <label class="form-label" for="l_price">Face price (₹)</label>
                    <input id="l_price" type="number" step="0.01" min="1" wire:model="face_price" class="form-input">
                    <p class="form-hint">The printed price. New draws copy it.</p>
                    <x-input-error :messages="$errors->get('face_price')" class="mt-1" />
                </div>
                <div class="sm:col-span-3">
                    <label class="form-label" for="l_prize">First prize <span class="font-normal text-slate-400">(optional, shown to customers)</span></label>
                    <input id="l_prize" type="text" maxlength="40" wire:model="first_prize" class="form-input" placeholder="₹1 Crore">
                    <x-input-error :messages="$errors->get('first_prize')" class="mt-1" />
                </div>

                <div class="sm:col-span-6">
                    <div class="flex items-end justify-between gap-2">
                        <label class="form-label" for="l_series">Series</label>
                        <button type="button" wire:click="generateSeries" class="mb-1 text-xs font-semibold text-brand-700 hover:underline">Generate from code</button>
                    </div>
                    <textarea id="l_series" rows="2" wire:model.live.debounce.400ms="seriesText" class="form-input font-mono uppercase" placeholder="BA, BB, BC, BD, BE, BF, BG, BH, BJ, BK, BL, BM"></textarea>
                    <p class="form-hint">{{ count($this->parsedSeries) }} series. Separate with commas or spaces.</p>
                    <x-input-error :messages="$errors->get('series')" class="mt-1" />
                    <x-input-error :messages="$errors->get('seriesText')" class="mt-1" />
                    @foreach ($errors->get('series.*') as $messages)
                        <x-input-error :messages="$messages" class="mt-1" />
                    @endforeach
                </div>

                @foreach ($this->partialSetTypes as $type)
                    @if (count($this->parsedSeries) >= $type->series_count)
                        <div class="rounded-lg border border-slate-200 bg-slate-50 p-4 sm:col-span-6" wire:key="partial-{{ $type->id }}">
                            <div class="text-sm font-medium text-slate-700">{{ $type->name }} uses these {{ $type->series_count }} series</div>
                            <p class="form-hint mb-3">Leave all unticked to use the first {{ $type->series_count }}.</p>
                            <div class="flex flex-wrap gap-2">
                                @foreach ($this->parsedSeries as $s)
                                    <label class="inline-flex cursor-pointer items-center gap-1.5 rounded-md border border-slate-200 bg-white px-2 py-1 font-mono text-xs has-[:checked]:border-brand-500 has-[:checked]:bg-brand-50">
                                        <input type="checkbox" value="{{ $s }}" wire:model="partialSeries.{{ $type->id }}" class="rounded border-slate-300 text-brand-600 focus:ring-brand-500">
                                        {{ $s }}
                                    </label>
                                @endforeach
                            </div>
                            <x-input-error :messages="$errors->get('partialSeries.'.$type->id)" class="mt-2" />
                        </div>
                    @endif
                @endforeach

                <label class="flex items-center gap-2 text-sm text-slate-700 sm:col-span-6">
                    <input type="checkbox" wire:model="is_active" class="rounded border-slate-300 text-brand-600 focus:ring-brand-500">
                    Active (new draws can be added)
                </label>
            </div>

            <x-slot:footer>
                <button type="button" wire:click="cancel" class="btn-secondary">Cancel</button>
                <button type="submit" class="btn-primary" wire:loading.attr="disabled">Save lottery</button>
            </x-slot:footer>
        </x-sheet>
    @endif
</div>
