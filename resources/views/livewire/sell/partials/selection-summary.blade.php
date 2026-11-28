{{-- Shared by the picker's sidebar and its mobile bottom sheet. Expects $lines, $total, $ticketCount. --}}
@php $soonest = $lines->min(fn ($l) => $l->expiresAt); @endphp

<div class="flex items-center justify-between border-b border-slate-200 px-4 py-3">
    <div>
        <h3 class="text-base font-semibold text-slate-900">Selection</h3>
        <p class="text-xs text-slate-500">{{ $ticketCount }} ticket(s) · price fixed at face value</p>
    </div>
    @if ($soonest)
        @php $secondsLeft = max(0, (int) now()->diffInSeconds($soonest, false)); @endphp
        <div wire:key="countdown-{{ $soonest->timestamp }}"
             x-data="{
                left: {{ $secondsLeft }}, fired: false,
                get label() { const m = Math.floor(this.left / 60), s = this.left % 60; return m + ':' + String(s).padStart(2, '0') },
                init() { this.end = Date.now() + this.left * 1000; this.timer = setInterval(() => {
                    this.left = Math.max(0, Math.round((this.end - Date.now()) / 1000));
                    if (this.left === 0 && ! this.fired) { this.fired = true; $wire.$refresh() }
                }, 1000) },
                destroy() { clearInterval(this.timer) }
             }"
             class="rounded-lg px-2.5 py-1 text-right"
             :class="left < 120 ? 'bg-red-50 text-red-700' : 'bg-slate-100 text-slate-600'"
             title="Held tickets go back to stock when the timer runs out">
            <div class="text-[10px] font-medium uppercase">Held for</div>
            <div class="font-mono text-sm font-bold tabular-nums" x-text="label"></div>
        </div>
    @endif
</div>

<div class="min-h-0 flex-1 overflow-y-auto">
    @forelse ($lines as $line)
        <div wire:key="line-{{ $line->group }}" class="flex items-start gap-3 border-b border-slate-100 px-4 py-3">
            <div class="min-w-0 flex-1">
                <div class="flex items-center gap-2">
                    <span class="font-mono text-base font-bold tracking-wider text-slate-900">{{ $line->number }}</span>
                    <x-badge :color="$line->isSet() ? 'violet' : 'blue'">{{ $line->setTypeName }}</x-badge>
                </div>
                <div class="mt-0.5 truncate font-mono text-xs text-slate-500" title="{{ implode(', ', $line->series) }}">{{ $line->seriesLabel() }}</div>
            </div>
            <div class="text-right">
                <div class="text-sm font-semibold text-slate-900">{{ inr($line->amount()) }}</div>
                <div class="text-xs text-slate-500">{{ $line->count() }} × {{ inr($line->unitPrice, true, 0) }}</div>
            </div>
            <button type="button" wire:click="releaseLine('{{ $line->group }}')" class="rounded p-1 text-slate-400 hover:bg-red-50 hover:text-red-600" aria-label="Remove">
                <x-icon name="x" class="h-4 w-4" />
            </button>
        </div>
    @empty
        <div class="px-4 py-10 text-center text-sm text-slate-500">
            Tap a green card to add it.<br>Tap a blue card to remove it.
        </div>
    @endforelse
</div>

<div class="border-t border-slate-200 p-4">
    <div class="mb-3 flex items-baseline justify-between">
        <span class="text-sm text-slate-600">Total</span>
        <span class="text-2xl font-bold text-slate-900">{{ inr($total) }}</span>
    </div>
    <div class="flex gap-2">
        <button type="button" wire:click="clearSelection" wire:confirm="Release all selected tickets?" @disabled($lines->isEmpty()) class="btn-secondary">Clear</button>
        @if ($showContinue ?? true)
            <button type="button" wire:click="proceed" @disabled($lines->isEmpty()) class="btn-primary flex-1">Continue</button>
        @endif
    </div>
</div>
