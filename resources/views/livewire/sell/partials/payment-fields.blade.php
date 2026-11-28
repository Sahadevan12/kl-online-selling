{{-- Method tabs + fields for components using App\Livewire\Concerns\TakesPayment. --}}
<div class="flex border-b border-slate-200 px-2">
    @foreach ($this->methods as $key => $m)
        <button type="button" wire:click="$set('method', '{{ $key }}')"
                @class([
                    '-mb-px border-b-2 px-5 py-3 text-sm font-semibold',
                    'border-brand-600 text-brand-700' => $method === $key,
                    'border-transparent text-slate-500 hover:text-slate-800' => $method !== $key,
                ])>{{ $m->label() }}</button>
    @endforeach
    @unless (isset($this->methods['upi_manual']))
        <span class="self-center px-3 text-xs text-slate-400">UPI needs a UPI ID in Settings</span>
    @endunless
</div>
<x-input-error :messages="$errors->get('method')" class="px-6 pt-3" />

<div class="p-6 pb-0">
    @if ($method === 'cash')
        @php
            $t = (float) $this->total;
            $quick = collect([$t, ceil($t / 100) * 100, ceil($t / 500) * 500, ceil($t / 2000) * 2000])->unique()->sort()->values()->take(4);
        @endphp
        <label class="form-label" for="cashReceived">Cash received</label>
        <input id="cashReceived" type="number" step="0.01" min="0" inputmode="decimal"
               wire:model.live.debounce.300ms="cashReceived"
               class="form-input max-w-xs font-mono text-2xl" placeholder="{{ number_format($t, 2, '.', '') }}">
        <x-input-error :messages="$errors->get('cashReceived')" class="mt-1" />

        <div class="mt-3 flex flex-wrap gap-2">
            @foreach ($quick as $value)
                <button type="button" wire:click="setCash('{{ number_format($value, 2, '.', '') }}')" class="btn-secondary px-3 py-1.5 text-sm">
                    {{ $loop->first ? 'Exact '.inr($value, true, 0) : inr($value, true, 0) }}
                </button>
            @endforeach
        </div>

        @if ($this->change !== null)
            @php $positive = bccomp($this->change, '0', 2) >= 0; @endphp
            <div @class(['mt-5 rounded-xl p-4', 'bg-brand-50 text-brand-900' => $positive, 'bg-red-50 text-red-800' => ! $positive])>
                <div class="text-sm font-medium">{{ $positive ? 'Change to give back' : 'Still to collect' }}</div>
                <div class="text-3xl font-bold">{{ inr(ltrim($this->change, '-')) }}</div>
            </div>
        @endif
    @elseif ($method === 'upi_manual')
        <div class="grid gap-6 xl:grid-cols-[auto_minmax(0,1fr)]">
            <div class="mx-auto rounded-2xl border border-slate-200 bg-white p-3 shadow-sm">
                {!! $this->upiQr !!}
            </div>
            <div>
                <ol class="space-y-2 text-sm text-slate-600">
                    <li><span class="font-semibold text-slate-800">1.</span> Customer scans the QR with any UPI app. The amount <span class="font-semibold">{{ inr($this->total) }}</span> is filled in.</li>
                    <li><span class="font-semibold text-slate-800">2.</span> Check the money arrived in the shop's UPI app ({{ setting('upi_id') }}).</li>
                    <li><span class="font-semibold text-slate-800">3.</span> Type the 12-digit UTR / reference number below.</li>
                </ol>
                <label class="form-label mt-5" for="utr">UTR / reference number</label>
                <input id="utr" type="text" inputmode="numeric" maxlength="12" wire:model="utr"
                       class="form-input max-w-xs font-mono text-xl tracking-widest" placeholder="123456789012">
                <x-input-error :messages="$errors->get('utr')" class="mt-1" />
            </div>
        </div>
    @elseif ($method === 'upi_gateway')
        @php
            $gw = $this->gateway;
            $stale = $gw && bccomp((string) $gw->amount, $this->total, 2) !== 0;
        @endphp

        @if (! $gw || $stale || in_array($gw->status, [\App\Enums\GatewayPaymentStatus::Cancelled, \App\Enums\GatewayPaymentStatus::Expired, \App\Enums\GatewayPaymentStatus::Failed], true))
            <div class="rounded-xl border border-dashed border-slate-300 p-6 text-center">
                @if ($stale)
                    <p class="mb-3 text-sm text-amber-700">The bill changed since the last QR ({{ inr($gw->amount) }}). Show a new one.</p>
                @elseif ($gw)
                    <p class="mb-3 text-sm text-slate-600">The last gateway QR is {{ strtolower($gw->status->label()) }}.</p>
                @endif
                <button type="button" wire:click="startGateway" wire:loading.attr="disabled" wire:target="startGateway" class="btn-primary">
                    <span wire:loading.remove wire:target="startGateway">Show gateway QR for {{ inr($this->total) }}</span>
                    <span wire:loading wire:target="startGateway">Contacting gateway…</span>
                </button>
                <p class="form-hint mt-3">The customer scans the QR on this screen. The gateway reports when it sees the money; you still confirm the sale.</p>
            </div>
        @else
            <div class="grid gap-5 xl:grid-cols-[minmax(0,1fr)_16rem]">
                <div class="overflow-hidden rounded-xl border border-slate-200 bg-white">
                    @if ($gw->checkout_url)
                        <iframe src="{{ $gw->checkout_url }}" title="UPI gateway checkout" class="h-[480px] w-full" referrerpolicy="no-referrer"></iframe>
                        <div class="border-t border-slate-200 px-3 py-2 text-right text-xs">
                            <a href="{{ $gw->checkout_url }}" target="_blank" rel="noopener" class="font-medium text-brand-700 hover:underline">Open checkout in a new tab</a>
                        </div>
                    @else
                        <p class="p-6 text-sm text-slate-500">The gateway did not return a checkout page.</p>
                    @endif
                </div>

                <div @if (! $gw->status->isFinal() && ! $gw->status->allowsCompletion()) wire:poll.4s="refreshGateway" @endif class="space-y-3">
                    <div class="rounded-xl border border-slate-200 p-4">
                        <div class="text-xs font-semibold uppercase text-slate-500">Gateway status</div>
                        <div class="mt-1"><x-badge :color="$gw->status->color()">{{ $gw->status->label() }}</x-badge></div>
                        <dl class="mt-3 space-y-1 text-sm">
                            <div class="flex justify-between"><dt class="text-slate-500">Amount</dt><dd class="font-semibold">{{ inr($gw->amount) }}</dd></div>
                            <div class="flex justify-between"><dt class="text-slate-500">UTR</dt><dd class="font-mono">{{ $gw->utr ?? '—' }}</dd></div>
                            <div class="flex justify-between"><dt class="text-slate-500">Checks</dt><dd>{{ ['None yet', 'Bank SMS', 'SMS + email'][$gw->verification_level] ?? $gw->verification_level }}</dd></div>
                            <div class="flex justify-between"><dt class="text-slate-500">Order</dt><dd class="font-mono text-xs">{{ $gw->order_id }}</dd></div>
                        </dl>
                    </div>

                    @if ($gw->status->allowsCompletion())
                        <div class="rounded-xl bg-brand-50 p-4 text-sm text-brand-900">
                            The gateway saw {{ inr($gw->amount) }}{{ $gw->utr ? ' (UTR '.$gw->utr.')' : '' }}.
                            Check it, then press <span class="font-semibold">Payment received</span>.
                        </div>
                    @elseif ($gw->status === \App\Enums\GatewayPaymentStatus::Mismatch)
                        <div class="rounded-xl bg-red-50 p-4 text-sm text-red-800">
                            The gateway saw a different amount. Do not complete this sale; settle it manually.
                        </div>
                    @else
                        <div class="flex items-center gap-2 text-sm text-slate-500">
                            <span class="h-2 w-2 animate-pulse rounded-full bg-amber-500"></span> Waiting for the customer to pay…
                        </div>
                    @endif

                    <button type="button" wire:click="cancelGateway" class="text-xs font-medium text-slate-500 hover:text-red-600 hover:underline">Close this QR</button>
                </div>
            </div>
        @endif
        <x-input-error :messages="$errors->get('gatewayPaymentId')" class="mt-2" />
    @endif
</div>
