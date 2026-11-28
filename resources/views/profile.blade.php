<x-app-layout title="My profile">
    <x-page-header title="My profile" subtitle="Update your name, email and password. To close an account, ask the owner to deactivate it." />

    <div class="max-w-3xl space-y-6">
        <div class="card p-5 sm:p-8">
            <div class="max-w-xl">
                <livewire:profile.update-profile-information-form />
            </div>
        </div>

        <div class="card p-5 sm:p-8">
            <div class="max-w-xl">
                <livewire:profile.update-password-form />
            </div>
        </div>
    </div>
</x-app-layout>
