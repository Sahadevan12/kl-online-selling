{{--
    Toast notifications. From Livewire:  $this->dispatch('notify', message: 'Saved', type: 'success');
    From a redirect:                     ->with('success', 'Saved')  /  ->with('error', '...')
--}}
@php
    $initial = collect([
        session('success') ? ['type' => 'success', 'message' => session('success')] : null,
        session('error') ? ['type' => 'error', 'message' => session('error')] : null,
    ])->filter()->values();
@endphp

<div x-data="{
        toasts: [],
        add(detail) {
            const id = Date.now() + Math.random();
            this.toasts.push({ id, type: detail.type ?? 'success', message: detail.message });
            setTimeout(() => this.remove(id), detail.type === 'error' ? 7000 : 4000);
        },
        remove(id) { this.toasts = this.toasts.filter(t => t.id !== id) },
        init() { {{ Js::from($initial) }}.forEach(t => this.add(t)) }
     }"
     x-on:notify.window="add($event.detail)"
     class="pointer-events-none fixed inset-x-0 bottom-4 z-50 flex flex-col items-center gap-2 px-4 sm:inset-x-auto sm:right-4 sm:items-end">
    <template x-for="toast in toasts" :key="toast.id">
        <div x-transition
             class="pointer-events-auto flex w-full max-w-sm items-start gap-3 rounded-xl px-4 py-3 text-sm font-medium shadow-lg ring-1"
             :class="{
                'bg-white text-slate-800 ring-brand-200': toast.type === 'success',
                'bg-red-50 text-red-800 ring-red-200': toast.type === 'error',
                'bg-amber-50 text-amber-900 ring-amber-200': toast.type === 'warning',
             }">
            <span class="mt-0.5 h-2.5 w-2.5 shrink-0 rounded-full"
                  :class="{ 'bg-brand-500': toast.type === 'success', 'bg-red-500': toast.type === 'error', 'bg-amber-500': toast.type === 'warning' }"></span>
            <span class="flex-1" x-text="toast.message"></span>
            <button type="button" class="text-slate-400 hover:text-slate-600" x-on:click="remove(toast.id)" aria-label="Dismiss">&times;</button>
        </div>
    </template>
</div>
