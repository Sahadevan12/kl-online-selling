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
    @endif
</div>
