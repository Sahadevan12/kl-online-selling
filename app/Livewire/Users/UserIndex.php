<?php

namespace App\Livewire\Users;

use App\Enums\Role;
use App\Http\Requests\UserRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Staff accounts')]
class UserIndex extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $search = '';

    public bool $showForm = false;

    public ?int $editingId = null;

    public string $name = '';

    public string $email = '';

    public string $phone = '';

    public string $role = 'employee';

    public bool $is_active = true;

    public string $password = '';

    public string $password_confirmation = '';

    public function mount(): void
    {
        $this->authorize('viewAny', User::class);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function create(): void
    {
        $this->authorize('create', User::class);

        $this->resetForm();
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $user = User::findOrFail($id);
        $this->authorize('update', $user);

        $this->resetForm();
        $this->editingId = $user->id;
        $this->name = $user->name;
        $this->email = $user->email;
        $this->phone = (string) $user->phone;
        $this->role = $user->primaryRole()?->value ?? Role::Employee->value;
        $this->is_active = $user->is_active;
        $this->showForm = true;
    }

    public function save(): void
    {
        $user = $this->editingId ? User::findOrFail($this->editingId) : null;

        $this->authorize($user ? 'update' : 'create', $user ?? User::class);

        $data = $this->validate(UserRequest::rulesFor($user), UserRequest::messagesArray());

        if ($user && $user->is(auth()->user())) {
            if ($data['role'] !== $user->primaryRole()?->value || ! $data['is_active']) {
                throw ValidationException::withMessages([
                    'role' => 'You cannot change the role of, or deactivate, your own account.',
                ]);
            }
        }

        DB::transaction(function () use ($user, $data) {
            $attributes = [
                'name' => $data['name'],
                'email' => $data['email'],
                'phone' => $data['phone'] ?: null,
                'is_active' => $data['is_active'],
            ];

            if (! empty($data['password'])) {
                $attributes['password'] = $data['password'];
            }

            if ($user) {
                $user->update($attributes);
                $user->syncRoles([$data['role']]);
                log_activity('user.updated', $user, ['role' => $data['role'], 'is_active' => $data['is_active'], 'password_changed' => ! empty($data['password'])]);
            } else {
                $user = User::create($attributes + ['email_verified_at' => now()]);
                $user->syncRoles([$data['role']]);
                log_activity('user.created', $user, ['role' => $data['role']]);
            }
        });

        $this->showForm = false;
        $this->resetForm();
        $this->dispatch('notify', message: 'Staff account saved.', type: 'success');
    }

    public function toggleActive(int $id): void
    {
        $user = User::findOrFail($id);
        $this->authorize('changeAccess', $user);

        $user->update(['is_active' => ! $user->is_active]);
        log_activity($user->is_active ? 'user.activated' : 'user.deactivated', $user);

        $this->dispatch('notify', message: $user->is_active ? "{$user->name} can sign in again." : "{$user->name} has been deactivated.", type: 'success');
    }

    public function cancel(): void
    {
        $this->showForm = false;
        $this->resetForm();
    }

    protected function resetForm(): void
    {
        $this->reset(['editingId', 'name', 'email', 'phone', 'role', 'is_active', 'password', 'password_confirmation']);
        $this->resetValidation();
    }

    public function render()
    {
        $users = User::query()
            ->with('roles')
            ->when($this->search !== '', function ($query) {
                $term = '%'.$this->search.'%';
                $query->where(fn ($q) => $q->where('name', 'like', $term)->orWhere('email', 'like', $term)->orWhere('phone', 'like', $term));
            })
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->paginate(15);

        return view('livewire.users.user-index', [
            'users' => $users,
            'roles' => Role::cases(),
        ]);
    }
}
