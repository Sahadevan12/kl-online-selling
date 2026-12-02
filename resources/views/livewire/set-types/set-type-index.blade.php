<div>
    <x-setup-tabs active="set-types" />

    <x-page-header title="Set types" subtitle="A set is the same 6-digit number across several series. Choose which series make up a partial set on each lottery's edit screen.">
        <x-slot name="actions">
            <button type="button" wire:click="create" class="btn-primary"><x-icon name="plus" class="h-4 w-4" /> Add set type</button>
        </x-slot>
    </x-page-header>

    <div class="card overflow-x-auto">
        <table class="table-base">
            <thead>
                <tr>
                    <th>Name</th>
                    <th>Size</th>
                    <th>Used for</th>
                    <th>Status</th>
                    <th class="text-right">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach ($types as $type)
                    <tr wire:key="type-{{ $type->id }}" @class(['opacity-60' => ! $type->is_active])>
                        <td class="font-medium text-slate-900">{{ $type->name }}</td>
                        <td>{{ $type->sizeLabel() }}</td>
                        <td>{{ $type->applies_to->label() }}</td>
                        <td>
                            @if ($type->is_active)
                                <x-badge color="green">Active</x-badge>
                            @else
                                <x-badge>Inactive</x-badge>
                            @endif
                        </td>
                        <td class="text-right">
                            <div class="inline-flex gap-2">
                                <button type="button" wire:click="edit({{ $type->id }})" class="btn-secondary px-3 py-1.5 text-xs">Edit</button>
                                <button type="button" wire:click="toggleActive({{ $type->id }})" class="btn-secondary px-3 py-1.5 text-xs">{{ $type->is_active ? 'Deactivate' : 'Activate' }}</button>
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    @if ($showForm)
        <x-sheet :title="$editingId ? 'Edit set type' : 'Add set type'" submit="save" maxWidth="sm:max-w-md">
            <div class="grid gap-4">
                <div>
                    <label class="form-label" for="st_name">Name</label>
                    <input id="st_name" type="text" wire:model="name" class="form-input" placeholder="Half set">
                    <x-input-error :messages="$errors->get('name')" class="mt-1" />
                </div>
                <div>
                    <label class="form-label" for="st_scope">Used for</label>
                    <select id="st_scope" wire:model="applies_to" class="form-input">
                        @foreach ($scopes as $scope)
                            <option value="{{ $scope->value }}">{{ $scope->label() }}</option>
                        @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('applies_to')" class="mt-1" />
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="form-label" for="st_count">Number of series</label>
                        <input id="st_count" type="number" min="1" max="24" wire:model="series_count" class="form-input" placeholder="All">
                        <p class="form-hint">Leave empty for a full set (every series). 1 = single ticket.</p>
                        <x-input-error :messages="$errors->get('series_count')" class="mt-1" />
                    </div>
                    <div>
                        <label class="form-label" for="st_sort">Order on sell screen</label>
                        <input id="st_sort" type="number" min="0" wire:model="sort_order" class="form-input">
                        <x-input-error :messages="$errors->get('sort_order')" class="mt-1" />
                    </div>
                </div>
                <label class="flex items-center gap-2 text-sm text-slate-700">
                    <input type="checkbox" wire:model="is_active" class="rounded border-slate-300 text-brand-600 focus:ring-brand-500">
                    Active
                </label>
            </div>
            <x-slot:footer>
                <button type="button" wire:click="cancel" class="btn-secondary">Cancel</button>
                <button type="submit" class="btn-primary">Save</button>
            </x-slot:footer>
        </x-sheet>
    @endif
</div>
