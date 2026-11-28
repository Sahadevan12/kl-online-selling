<div>
    <x-page-header title="Activity log" subtitle="Every stock change, sale, cancellation, reservation and setting change, with who did it." />

    <div class="card mb-4 flex flex-col gap-3 p-4 lg:flex-row lg:flex-wrap lg:items-center">
        <select wire:model.live="userId" class="form-input w-auto">
            <option value="">Everyone</option>
            <option value="system">System (scheduler)</option>
            @foreach ($users as $u)
                <option value="{{ $u->id }}">{{ $u->name }}</option>
            @endforeach
        </select>
        <select wire:model.live="action" class="form-input w-auto">
            <option value="">All actions</option>
            @foreach ($actionGroups as $group => $actions)
                <optgroup label="{{ ucfirst($group) }}">
                    <option value="{{ $group }}.*">All {{ $group }} actions</option>
                    @foreach ($actions as $a)
                        <option value="{{ $a }}">{{ ucfirst(str_replace(['.', '_'], ' ', $a)) }}</option>
                    @endforeach
                </optgroup>
            @endforeach
        </select>
        <div class="flex flex-wrap items-center gap-2">
            <input type="date" wire:model.live="from" class="form-input w-auto">
            <span class="text-slate-400">to</span>
            <input type="date" wire:model.live="to" class="form-input w-auto">
        </div>
        <button type="button" wire:click="clearFilters" class="btn-secondary lg:ms-auto">Reset</button>
    </div>

    <div class="card overflow-x-auto">
        <table class="table-base">
            <thead>
                <tr>
                    <th>When</th>
                    <th>Who</th>
                    <th>Action</th>
                    <th>Details</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($logs as $log)
                    <tr wire:key="log-{{ $log->id }}" class="align-top">
                        <td class="text-slate-600">
                            <div>{{ $log->created_at->format('d M, h:i:s A') }}</div>
                            @if ($log->ip_address)<div class="text-xs text-slate-400">{{ $log->ip_address }}</div>@endif
                        </td>
                        <td>{{ $log->user?->name ?? 'System' }}</td>
                        <td>
                            <x-badge :color="$log->color()">{{ $log->label() }}</x-badge>
                            @if ($url = $log->subjectUrl())
                                <a href="{{ $url }}" wire:navigate class="ms-1 text-xs font-medium text-brand-700 hover:underline">{{ $log->subject_type }} #{{ $log->subject_id }}</a>
                            @elseif ($log->subject_type)
                                <span class="ms-1 text-xs text-slate-500">{{ $log->subject_type }} #{{ $log->subject_id }}</span>
                            @endif
                        </td>
                        <td class="whitespace-normal">
                            <div class="flex flex-wrap gap-x-3 gap-y-0.5 text-xs text-slate-600">
                                @foreach ($log->metaSummary() as $key => $value)
                                    <span><span class="text-slate-400">{{ $key }}:</span> {{ Str::limit($value, 60) }}</span>
                                @endforeach
                            </div>
                            @if ($log->meta)
                                <details class="mt-1">
                                    <summary class="cursor-pointer text-xs text-slate-400 hover:text-slate-600">All details</summary>
                                    <pre class="mt-1 max-h-48 max-w-xl overflow-auto rounded bg-slate-50 p-2 text-[11px] text-slate-700">{{ json_encode($log->meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
                                </details>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="py-10 text-center text-slate-500">Nothing logged for these filters.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">{{ $logs->links() }}</div>
</div>
