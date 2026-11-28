<?php

use App\Livewire\Actions\Logout;
use Livewire\Volt\Component;

/*
 * Top-bar user menu (profile + logout). The sidebar lives in
 * layouts/partials/sidebar.blade.php.
 */
new class extends Component
{
    public function logout(Logout $logout): void
    {
        $logout();

        $this->redirect('/', navigate: true);
    }
}; ?>

<div class="relative">
    <x-dropdown align="right" width="48">
        <x-slot name="trigger">
            <button class="flex items-center gap-2 rounded-lg px-2 py-1.5 text-sm hover:bg-slate-100 focus:outline-none focus:ring-2 focus:ring-brand-500">
                <span class="flex h-8 w-8 items-center justify-center rounded-full bg-brand-100 text-sm font-bold text-brand-700">
                    {{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}
                </span>
                <span class="hidden text-left sm:block">
                    <span class="block max-w-[10rem] truncate font-medium text-slate-800"
                          x-data="{{ json_encode(['name' => auth()->user()->name]) }}"
                          x-text="name"
                          x-on:profile-updated.window="name = $event.detail.name"></span>
                    <span class="block text-xs text-slate-500">{{ auth()->user()->primaryRole()?->label() }}</span>
                </span>
                <x-icon name="chevron-down" class="h-4 w-4 text-slate-400" />
            </button>
        </x-slot>

        <x-slot name="content">
            <div class="border-b border-slate-100 px-4 py-2 text-xs text-slate-500 sm:hidden">
                {{ auth()->user()->name }} · {{ auth()->user()->primaryRole()?->label() }}
            </div>
            <x-dropdown-link :href="route('profile')" wire:navigate>
                {{ __('My profile') }}
            </x-dropdown-link>

            <button wire:click="logout" class="w-full text-start">
                <x-dropdown-link>
                    {{ __('Log out') }}
                </x-dropdown-link>
            </button>
        </x-slot>
    </x-dropdown>
</div>
