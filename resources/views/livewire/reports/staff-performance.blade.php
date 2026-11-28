<div>
    @unless ($embedded)
        <x-page-header title="Staff performance" subtitle="Completed sales per staff member. Cancelled sales are counted separately and not included in the amount." />
    @endunless

    <div class="card">
        <div class="flex flex-col gap-3 border-b border-slate-200 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h3 class="text-base font-semibold text-slate-900">Staff performance</h3>
                <p class="text-xs text-slate-500">{{ $rangeLabel }}</p>
            </div>
            <div class="flex flex-wrap items-center gap-1">
                @foreach (['today' => 'Today', '7d' => '7 days', '30d' => '30 days', 'month' => 'This month'] as $key => $label)
                    <button type="button" wire:click="setRange('{{ $key }}')" class="rounded-full border border-slate-200 px-3 py-1 text-xs font-semibold text-slate-600 hover:border-brand-400 hover:text-brand-700">{{ $label }}</button>
                @endforeach
            </div>
        </div>

        @unless ($embedded)
            <div class="flex flex-wrap items-center gap-2 border-b border-slate-200 px-5 py-3">
                <input type="date" wire:model.live="from" class="form-input w-auto">
                <span class="text-slate-400">to</span>
                <input type="date" wire:model.live="to" class="form-input w-auto">
            </div>
        @endunless

        <div class="overflow-x-auto">
            <table class="table-base">
                <thead>
                    <tr>
                        <th>Staff</th>
                        <th class="text-right">Sales</th>
                        <th class="text-right">Tickets</th>
                        <th class="text-right">Amount</th>
                        <th class="w-32">Share</th>
                        <th class="text-right">Cancelled</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($rows as $row)
                        <tr wire:key="perf-{{ $row['user']->id }}">
                            <td>
                                <div class="font-medium text-slate-900">{{ $row['user']->name }}</div>
                                <div class="text-xs text-slate-500">{{ $row['user']->primaryRole()?->label() }}{{ $row['user']->is_active ? '' : ' · inactive' }}</div>
                            </td>
                            <td class="text-right tabular-nums">{{ number_format($row['sales']) }}</td>
                            <td class="text-right tabular-nums">{{ number_format($row['tickets']) }}</td>
                            <td class="text-right font-semibold tabular-nums">{{ inr($row['amount']) }}</td>
                            <td>
                                <div class="flex items-center gap-2">
                                    <div class="h-2 flex-1 overflow-hidden rounded-full bg-slate-100">
                                        <div class="h-full rounded-full bg-[#2a78d6]" style="width: {{ $row['share'] }}%"></div>
                                    </div>
                                    <span class="w-10 text-right text-xs tabular-nums text-slate-600">{{ $row['share'] }}%</span>
                                </div>
                            </td>
                            <td class="text-right tabular-nums {{ $row['cancelled'] ? 'text-red-600' : 'text-slate-400' }}">{{ $row['cancelled'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-8 text-center text-slate-500">No staff yet.</td></tr>
                    @endforelse
                </tbody>
                <tfoot class="bg-slate-50 font-semibold">
                    <tr>
                        <td>Total</td>
                        <td class="text-right tabular-nums">{{ number_format($totals['sales']) }}</td>
                        <td class="text-right tabular-nums">{{ number_format($totals['tickets']) }}</td>
                        <td class="text-right tabular-nums">{{ inr($totals['amount']) }}</td>
                        <td></td>
                        <td class="text-right tabular-nums">{{ $totals['cancelled'] }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
</div>
