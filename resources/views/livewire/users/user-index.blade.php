<div>
    <x-page-header title="Staff accounts" subtitle="Only the owner can add staff. Deactivated staff are signed out immediately.">
        <x-slot name="actions">
            <button type="button" wire:click="create" class="btn-primary">
                <x-icon name="plus" class="h-4 w-4" /> Add staff
            </button>
        </x-slot>
    </x-page-header>

    <div class="card">
        <div class="border-b border-slate-200 p-4">
            <div class="relative max-w-sm">
                <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                <input type="search" wire:model.live.debounce.300ms="search" placeholder="Search name, email or phone" class="form-input pl-9">
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="table-base">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Role</th>
                        <th class="hidden lg:table-cell">Phone</th>
                        <th class="hidden xl:table-cell">Last sign-in</th>
                        <th>Status</th>
                        <th class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 bg-white">
                    @forelse ($users as $user)
                        @php $role = $user->primaryRole(); @endphp
                        <tr wire:key="user-{{ $user->id }}" @class(['opacity-60' => ! $user->is_active])>
                            <td>
                                <div class="font-medium text-slate-900">{{ $user->name }}</div>
                                <div class="text-xs text-slate-500">{{ $user->email }}</div>
                            </td>
                            <td>
                                <x-badge :color="$role === \App\Enums\Role::Owner ? 'violet' : 'blue'">{{ $role?->label() ?? '—' }}</x-badge>
                            </td>
                            <td class="hidden lg:table-cell">{{ $user->phone ?? '—' }}</td>
                            <td class="hidden xl:table-cell text-slate-500">{{ $user->last_login_at?->format('d M Y, h:i A') ?? 'Never' }}</td>
                            <td>
                                @if ($user->is_active)
                                    <x-badge color="green">Active</x-badge>
                                @else
                                    <x-badge color="red">Deactivated</x-badge>
                                @endif
                            </td>
                            <td class="text-right">
                                <div class="inline-flex gap-2">
                                    <button type="button" wire:click="edit({{ $user->id }})" class="btn-secondary px-3 py-1.5 text-xs">Edit</button>
                                    @can('changeAccess', $user)
                                        <button type="button"
                                                wire:click="toggleActive({{ $user->id }})"
                                                wire:confirm="{{ $user->is_active ? "Deactivate {$user->name}? They will be signed out." : "Re-activate {$user->name}?" }}"
                                                class="btn-secondary px-3 py-1.5 text-xs {{ $user->is_active ? 'text-red-600' : 'text-brand-700' }}">
                                            {{ $user->is_active ? 'Deactivate' : 'Activate' }}
                                        </button>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-10 text-center text-slate-500">No staff found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($users->hasPages())
            <div class="border-t border-slate-200 p-4">{{ $users->links() }}</div>
        @endif
    </div>

    {{-- Create / edit drawer --}}
    @if ($showForm)
        <div class="fixed inset-0 z-50 flex items-end justify-center bg-slate-900/50 p-0 sm:items-center sm:p-4" wire:keydown.escape.window="cancel">
            <div class="max-h-[95vh] w-full overflow-y-auto rounded-t-2xl bg-white shadow-xl sm:max-w-lg sm:rounded-2xl" x-trap.noscroll="true">
                <form wire:submit="save">
                    <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4">
                        <h3 class="text-lg font-semibold text-slate-900">{{ $editingId ? 'Edit staff account' : 'Add staff account' }}</h3>
                        <button type="button" wire:click="cancel" class="rounded p-1 text-slate-400 hover:text-slate-600" aria-label="Close"><x-icon name="x" /></button>
                    </div>

                    <div class="grid gap-4 px-5 py-5 sm:grid-cols-2">
                        <div class="sm:col-span-2">
                            <label class="form-label" for="u_name">Full name</label>
                            <input id="u_name" type="text" wire:model="name" class="form-input" autofocus>
                            <x-input-error :messages="$errors->get('name')" class="mt-1" />
                        </div>
                        <div class="sm:col-span-2">
                            <label class="form-label" for="u_email">Email (used to sign in)</label>
                            <input id="u_email" type="email" wire:model="email" class="form-input">
                            <x-input-error :messages="$errors->get('email')" class="mt-1" />
                        </div>
                        <div>
                            <label class="form-label" for="u_phone">Mobile</label>
                            <input id="u_phone" type="tel" inputmode="numeric" maxlength="10" wire:model="phone" class="form-input" placeholder="98XXXXXXXX">
                            <x-input-error :messages="$errors->get('phone')" class="mt-1" />
                        </div>
                        <div>
                            <label class="form-label" for="u_role">Role</label>
                            <select id="u_role" wire:model="role" class="form-input">
                                @foreach ($roles as $r)
                                    <option value="{{ $r->value }}">{{ $r->label() }}</option>
                                @endforeach
                            </select>
                            <x-input-error :messages="$errors->get('role')" class="mt-1" />
                        </div>
                        <div>
                            <label class="form-label" for="u_password">{{ $editingId ? 'New password (optional)' : 'Password' }}</label>
                            <input id="u_password" type="password" wire:model="password" class="form-input" autocomplete="new-password">
                            <x-input-error :messages="$errors->get('password')" class="mt-1" />
                        </div>
                        <div>
                            <label class="form-label" for="u_password_confirmation">Confirm password</label>
                            <input id="u_password_confirmation" type="password" wire:model="password_confirmation" class="form-input" autocomplete="new-password">
                        </div>
                        <label class="flex items-center gap-2 text-sm text-slate-700 sm:col-span-2">
                            <input type="checkbox" wire:model="is_active" class="rounded border-slate-300 text-brand-600 focus:ring-brand-500">
                            Account is active (can sign in)
                        </label>
                    </div>

                    <div class="flex justify-end gap-2 border-t border-slate-200 bg-slate-50 px-5 py-4">
                        <button type="button" wire:click="cancel" class="btn-secondary">Cancel</button>
                        <button type="submit" class="btn-primary" wire:loading.attr="disabled">Save</button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
