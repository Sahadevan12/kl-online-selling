<div wire:poll.15s.visible class="mx-auto max-w-6xl">
    <x-page-header title="Checkout" :subtitle="$draw ? $draw->label().' · '.inr($draw->face_price).' per ticket' : null">
        <x-slot name="actions">
            <a href="{{ route('sell.index') }}" wire:navigate class="btn-secondary">Back to tickets</a>
        </x-slot>
    </x-page-header>

    {{-- Steps --}}
    @php $stepIndex = ['review' => 0, 'customer' => 1, 'payment' => 2][$step]; @endphp
    <ol class="mb-6 grid grid-cols-4 gap-2 text-center text-xs font-semibold">
        @foreach (['Tickets', 'Customer', 'Payment', 'Receipt'] as $i => $label)
            <li @class([
                'rounded-lg px-2 py-2',
                'bg-brand-600 text-white' => $i === $stepIndex,
                'bg-brand-50 text-brand-700 ring-1 ring-brand-200' => $i < $stepIndex,
                'bg-white text-slate-400 ring-1 ring-slate-200' => $i > $stepIndex,
            ])>{{ $i + 1 }}. {{ $label }}</li>
        @endforeach
    </ol>

    @if ($lines->isEmpty())
        <div class="card p-10 text-center">
            <x-icon name="clock" class="mx-auto h-10 w-10 text-slate-300" />
            <p class="mt-3 text-slate-700">The hold expired and the tickets went back to stock.</p>
            <a href="{{ route('sell.index') }}" wire:navigate class="btn-primary mt-4">Pick tickets again</a>
        </div>
    @else
        <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_22rem]">
            <div class="min-w-0">
                {{-- STEP 1: review --}}
                @if ($step === 'review')
                    <div class="card p-6">
                        <h3 class="text-lg font-semibold text-slate-900">Check the tickets with the customer</h3>
                        <p class="mt-1 text-sm text-slate-500">{{ $ticketCount }} ticket(s), {{ inr($total) }}. Price is the printed face value and can't be changed.</p>

                        <div class="mt-5 flex flex-wrap gap-3">
                            <button type="button" wire:click="toCustomer('sale')" class="btn-primary px-6 py-3 text-base">Next: customer details</button>
                            <a href="{{ route('sell.index') }}" wire:navigate class="btn-secondary px-6 py-3 text-base">Add more tickets</a>
                        </div>

                        @if ($this->canReserve)
                            <div class="mt-6 flex flex-col gap-3 rounded-xl border border-dashed border-slate-300 p-4 sm:flex-row sm:items-center">
                                <x-icon name="phone" class="h-6 w-6 text-slate-400" />
                                <div class="flex-1 text-sm text-slate-600">
                                    Customer ordering by phone? Reserve these tickets for {{ setting('reservation_hours') }} hours
                                    (never past the sale close). They pay and collect at the shop.
                                </div>
                                <button type="button" wire:click="toCustomer('reserve')" class="btn-secondary whitespace-nowrap">Reserve for phone customer</button>
                            </div>
                        @endif
                    </div>
                @endif

                {{-- STEP 2: customer --}}
                @if ($step === 'customer')
                    <form wire:submit="{{ $mode === 'reserve' ? 'reserve' : 'toPayment' }}" class="card p-6">
                        <h3 class="text-lg font-semibold text-slate-900">{{ $mode === 'reserve' ? 'Reserve for a phone customer' : 'Customer' }}</h3>
                        <p class="mb-5 mt-1 text-sm text-slate-500">Enter the mobile number first. Returning customers are filled in automatically.</p>

                        <div class="grid gap-4 sm:grid-cols-2">
                            <div>
                                <label class="form-label" for="customerPhone">Mobile number</label>
                                <div class="flex">
                                    <span class="inline-flex items-center rounded-l-lg border border-r-0 border-slate-300 bg-slate-50 px-3 text-sm text-slate-500">+91</span>
                                    <input id="customerPhone" type="tel" inputmode="numeric" maxlength="14" autocomplete="off" autofocus
                                           wire:model.live.debounce.400ms="customerPhone"
                                           class="form-input rounded-l-none font-mono text-lg tracking-wider" placeholder="98470 12345">
                                </div>
                                @if ($returningCustomer)
                                    <p class="mt-1 flex items-center gap-1 text-xs font-medium text-brand-700"><x-icon name="check-circle" class="h-4 w-4" /> Returning customer</p>
                                @endif
                                <x-input-error :messages="$errors->get('customerPhone')" class="mt-1" />
                            </div>
                            <div>
                                <label class="form-label" for="customerName">Name</label>
                                <input id="customerName" type="text" wire:model="customerName" class="form-input text-lg" autocomplete="off">
                                <x-input-error :messages="$errors->get('customerName')" class="mt-1" />
                            </div>
                            <div class="sm:col-span-2">
                                <label class="form-label" for="customerNotes">Notes <span class="font-normal text-slate-400">(optional)</span></label>
                                <input id="customerNotes" type="text" wire:model="customerNotes" class="form-input" placeholder="e.g. prefers full sets">
                                <x-input-error :messages="$errors->get('customerNotes')" class="mt-1" />
                            </div>
                        </div>

                        <div class="mt-6 flex flex-wrap gap-3">
                            @if ($mode === 'reserve')
                                <button type="submit" class="btn-primary px-6 py-3 text-base" wire:loading.attr="disabled">
                                    Reserve {{ $ticketCount }} ticket(s) · {{ inr($total) }}
                                </button>
                            @else
                                <button type="submit" class="btn-primary px-6 py-3 text-base">Next: payment</button>
                            @endif
                            <button type="button" wire:click="back" class="btn-secondary px-6 py-3 text-base">Back</button>
                        </div>
                    </form>
                @endif

                {{-- STEP 3: payment --}}
                @if ($step === 'payment')
                    <div class="card overflow-hidden">
                        <div class="border-b border-slate-200 bg-slate-50 px-6 py-4">
                            <div class="text-sm text-slate-500">Amount to collect from {{ $customerName }} ({{ $customerPhone }})</div>
                            <div class="text-4xl font-bold tracking-tight text-slate-900">{{ inr($total) }}</div>
                        </div>

                        <form wire:submit="complete">
                            @include('livewire.sell.partials.payment-fields')

                            <div class="mx-6 mb-6 mt-6 flex flex-wrap items-center gap-3 border-t border-slate-100 pt-5">
                                <button type="submit" class="btn-primary px-6 py-3 text-base" wire:loading.attr="disabled" wire:target="complete">
                                    <span wire:loading.remove wire:target="complete">Payment received · complete sale</span>
                                    <span wire:loading wire:target="complete">Saving…</span>
                                </button>
                                <button type="button" wire:click="back" class="btn-secondary px-5 py-3">Back</button>
                                <button type="button" wire:click="abandon" wire:confirm="Cancel this sale and release all tickets?" class="ms-auto text-sm font-medium text-red-600 hover:underline">Customer didn't pay · release tickets</button>
                            </div>
                        </form>
                    </div>
                @endif
            </div>

            <aside>
                <div class="card lg:sticky lg:top-20 flex flex-col">
                    @include('livewire.sell.partials.selection-summary', ['showContinue' => false])
                </div>
            </aside>
        </div>
    @endif
</div>
