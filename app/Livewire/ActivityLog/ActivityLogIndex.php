<?php

namespace App\Livewire\ActivityLog;

use App\Enums\Permission;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Owner: who did what, filterable by user, action and date. */
#[Title('Activity log')]
class ActivityLogIndex extends Component
{
    use WithPagination;

    #[Url(as: 'user', except: '')]
    public string $userId = '';

    #[Url(except: '')]
    public string $action = '';

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    public function mount(): void
    {
        $this->authorize(Permission::ViewActivityLog->value);
        $this->from = $this->from ?: today()->subDays(6)->toDateString();
        $this->to = $this->to ?: today()->toDateString();
    }

    public function updated(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset(['userId', 'action']);
        $this->from = today()->subDays(6)->toDateString();
        $this->to = today()->toDateString();
        $this->resetPage();
    }

    public function render()
    {
        $from = rescue(fn () => Carbon::parse($this->from)->startOfDay(), today()->subDays(6), false);
        $to = rescue(fn () => Carbon::parse($this->to)->endOfDay(), today()->endOfDay(), false);

        $logs = ActivityLog::query()
            ->with('user:id,name')
            ->whereBetween('created_at', [$from, $to])
            ->when($this->userId === 'system', fn (Builder $q) => $q->whereNull('user_id'))
            ->when($this->userId !== '' && $this->userId !== 'system', fn (Builder $q) => $q->where('user_id', $this->userId))
            ->when($this->action !== '', fn (Builder $q) => str_ends_with($this->action, '.*')
                ? $q->where('action', 'like', substr($this->action, 0, -1).'%')
                : $q->where('action', $this->action))
            ->latest('created_at')->latest('id')
            ->paginate(50);

        $actions = ActivityLog::query()->distinct()->orderBy('action')->pluck('action');

        return view('livewire.activity-log.activity-log-index', [
            'logs' => $logs,
            'users' => User::query()->orderBy('name')->get(['id', 'name']),
            'actionGroups' => $actions->groupBy(fn ($a) => explode('.', $a)[0]),
        ]);
    }
}
