<div wire:poll.30s.visible class="mx-auto max-w-5xl">
    @php $r = $this->reservation; @endphp

    <x-page-header title="Collect reservation" :subtitle="$r->customer->name.' · '.$r->customer->formattedPhone().' · '.$r->draw->label()">
        <x-slot name="actions">
            <a href="{{ route('reservations.index') }}" wire:navigate class="btn-secondary">Back to reservations</a>
        </x-slot>
    </x-page-header>

    @if (! $r->isActive() || $this->lines->isEmpty())
        <div class="card p-10 text-center">
            <p class="text-slate-700">This reservation is {{ strtolower($r->status->label()) }} and can't be collected.</p>
            <a href="{{ route('sell.index') }}" wire:navigate class="btn-primary mt-4">Sell tickets instead</a>
        </div>
    @else
        <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_22rem]">
            <div class="card overflow-hidden">
                <div class="border-b border-slate-200 bg-slate-50 px-6 py-4">
                    <div class="text-sm text-slate-500">Amount to collect from {{ $r->customer->name }}</div>
                    <div class="text-4xl font-bold tracking-tight text-slate-900">{{ inr($this->total) }}</div>
                    <div class="mt-1 text-xs text-slate-500">Reserved by {{ $r->creator->name }} · held until {{ $r->expires_at->format('h:i A, d M') }}</div>
                </div>

                <form wire:submit="complete">
                    @include('livewire.sell.partials.payment-fields')

                    <div class="mx-6 mb-6 mt-6 flex flex-wrap items-center gap-3 border-t border-slate-100 pt-5">
                        <button type="submit" class="btn-primary px-6 py-3 text-base" wire:loading.attr="disabled" wire:target="complete">
                            <span wire:loading.remove wire:target="complete">Payment received · complete sale</span>
                            <span wire:loading wire:target="complete">Saving…</span>
                        </button>
                    </div>
                </form>
            </div>

            <aside class="card self-start">
                <div class="border-b border-slate-200 px-4 py-3">
                    <h3 class="text-base font-semibold text-slate-900">Reserved tickets</h3>
                    <p class="text-xs text-slate-500">{{ $this->lines->sum(fn ($l) => $l->count()) }} ticket(s) · face value</p>
                </div>
                @foreach ($this->lines as $line)
                    <div class="flex items-start gap-3 border-b border-slate-100 px-4 py-3">
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center gap-2">
                                <span class="font-mono text-base font-bold tracking-wider">{{ $line->number }}</span>
                                <x-badge :color="$line->isSet() ? 'violet' : 'blue'">{{ $line->setTypeName }}</x-badge>
                            </div>
                            <div class="font-mono text-xs text-slate-500">{{ $line->seriesLabel() }}</div>
                        </div>
                        <div class="text-sm font-semibold">{{ inr($line->amount()) }}</div>
                    </div>
                @endforeach
                <div class="flex items-baseline justify-between p-4">
                    <span class="text-sm text-slate-600">Total</span>
                    <span class="text-2xl font-bold">{{ inr($this->total) }}</span>
                </div>
            </aside>
        </div>
    @endif
</div>
