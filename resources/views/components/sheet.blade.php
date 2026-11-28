{{--
    Server-toggled modal for Livewire forms (bottom sheet on phones, dialog on tablets+).
    Usage: @if($showForm) <x-sheet title="..." close="cancel" submit="save"> fields... <x-slot:footer>buttons</x-slot:footer> </x-sheet> @endif
--}}
@props(['title', 'close' => 'cancel', 'submit' => null, 'maxWidth' => 'sm:max-w-lg'])

<div class="fixed inset-0 z-50 flex items-end justify-center bg-slate-900/50 sm:items-center sm:p-4" wire:keydown.escape.window="{{ $close }}">
    <div class="max-h-[95vh] w-full overflow-y-auto rounded-t-2xl bg-white shadow-xl {{ $maxWidth }} sm:rounded-2xl" x-trap.noscroll="true">
        @if ($submit)
            <form wire:submit="{{ $submit }}">
        @endif

        <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4">
            <h3 class="text-lg font-semibold text-slate-900">{{ $title }}</h3>
            <button type="button" wire:click="{{ $close }}" class="rounded p-1 text-slate-400 hover:text-slate-600" aria-label="Close"><x-icon name="x" /></button>
        </div>

        <div class="px-5 py-5">
            {{ $slot }}
        </div>

        @isset($footer)
            <div class="flex flex-wrap justify-end gap-2 border-t border-slate-200 bg-slate-50 px-5 py-4">
                {{ $footer }}
            </div>
        @endisset

        @if ($submit)
            </form>
        @endif
    </div>
</div>
