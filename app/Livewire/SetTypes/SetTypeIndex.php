<?php

namespace App\Livewire\SetTypes;

use App\Enums\SetTypeScope;
use App\Http\Requests\SetTypeRequest;
use App\Models\SetType;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Set types are deactivated rather than deleted, so past sales keep
 * their labels.
 */
#[Title('Set types')]
class SetTypeIndex extends Component
{
    public bool $showForm = false;

    public ?int $editingId = null;

    public string $name = '';

    public string $applies_to = 'weekly';

    /** '' means "all series" (full set). */
    public string $series_count = '';

    public bool $is_active = true;

    public int|string $sort_order = 0;

    public function mount(): void
    {
        $this->authorize('viewAny', SetType::class);
    }

    public function create(): void
    {
        $this->authorize('create', SetType::class);
        $this->resetForm();
        $this->sort_order = (int) SetType::max('sort_order') + 10;
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $type = SetType::findOrFail($id);
        $this->authorize('update', $type);

        $this->resetForm();
        $this->editingId = $type->id;
        $this->name = $type->name;
        $this->applies_to = $type->applies_to->value;
        $this->series_count = $type->series_count === null ? '' : (string) $type->series_count;
        $this->is_active = $type->is_active;
        $this->sort_order = $type->sort_order;
        $this->showForm = true;
    }

    public function save(): void
    {
        $type = $this->editingId ? SetType::findOrFail($this->editingId) : null;
        $this->authorize($type ? 'update' : 'create', $type ?? SetType::class);

        $input = [
            'name' => trim($this->name),
            'applies_to' => $this->applies_to,
            'series_count' => $this->series_count === '' ? null : $this->series_count,
            'is_active' => $this->is_active,
            'sort_order' => $this->sort_order,
        ];

        $data = validator($input, SetTypeRequest::rulesFor($type))->validate();

        if ($type) {
            $type->update($data);
            log_activity('set_type.updated', $type, ['changes' => $type->getChanges()]);
        } else {
            $type = SetType::create($data);
            log_activity('set_type.created', $type, $data);
        }

        $this->showForm = false;
        $this->resetForm();
        $this->dispatch('notify', message: 'Set type saved.');
    }

    public function toggleActive(int $id): void
    {
        $type = SetType::findOrFail($id);
        $this->authorize('update', $type);

        $type->update(['is_active' => ! $type->is_active]);
        log_activity($type->is_active ? 'set_type.activated' : 'set_type.deactivated', $type);
    }

    public function cancel(): void
    {
        $this->showForm = false;
        $this->resetForm();
    }

    private function resetForm(): void
    {
        $this->reset(['editingId', 'name', 'applies_to', 'series_count', 'is_active', 'sort_order']);
        $this->resetValidation();
    }

    public function render()
    {
        return view('livewire.set-types.set-type-index', [
            'types' => SetType::query()->ordered()->get(),
            'scopes' => SetTypeScope::cases(),
        ]);
    }
}
