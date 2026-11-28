<div>
    <x-page-header title="Unsold stock" subtitle="Tickets left when each draw's sale closed. Marked automatically by the scheduler.">
        <x-slot name="actions">
            <a href="{{ route('reports.unsold.excel', $filters->query()) }}" class="btn-secondary">Export Excel</a>
            <a href="{{ route('reports.unsold.pdf', $filters->query()) }}" class="btn-secondary">Export PDF</a>
        </x-slot>
    </x-page-header>

    <div class="card mb-6 flex flex-col gap-3 p-4 lg:flex-row lg:items-center">
        <div class="flex flex-wrap items-center gap-2">
            <span class="text-sm text-slate-500">Draw date</span>
            <input type="date" wire:model.live="from" class="form-input w-auto">
            <span class="text-slate-400">to</span>
            <input type="date" wire:model.live="to" class="form-input w-auto">
        </div>
        <select wire:model.live="lotteryId" class="form-input w-auto">
            <option value="">All lotteries</option>
            @foreach ($lotteries as $l)
                <option value="{{ $l->id }}">{{ $l->name }}</option>
            @endforeach
        </select>
        <div class="flex gap-6 lg:ms-auto">
            <div>
                <div class="text-xs font-semibold uppercase text-slate-500">Unsold tickets</div>
                <div class="text-2xl font-bold text-slate-900">{{ number_format($totalCount) }}</div>
            </div>
            <div>
                <div class="text-xs font-semibold uppercase text-slate-500">Face value</div>
                <div class="text-2xl font-bold text-slate-900">{{ inr($totalValue) }}</div>
            </div>
        </div>
    </div>

    <div class="space-y-4">
        @forelse ($groups as $g)
            @php $draw = $g['draw']; @endphp
            <div class="card overflow-hidden" wire:key="u-{{ $draw->id }}">
                <div class="flex flex-col gap-1 border-b border-slate-200 bg-slate-50 px-5 py-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <span class="font-mono text-base font-bold text-slate-900">{{ $draw->draw_number }}</span>
                        <span class="text-slate-600">{{ $draw->lottery->name }}</span>
                        <x-badge :color="$draw->status->color()" class="ms-1">{{ $draw->status->label() }}</x-badge>
                        <div class="text-xs text-slate-500">Draw {{ $draw->draw_date->format('D d M Y') }} · sale closed {{ $draw->sale_close_at->format('d M, h:i A') }} · {{ inr($draw->face_price, true, 0) }} each</div>
                    </div>
                    <div class="text-right">
                        <span class="text-lg font-bold">{{ number_format($g['count']) }}</span>
                        <span class="text-slate-500">tickets · {{ inr($g['value']) }}</span>
                    </div>
                </div>
                <div class="overflow-x-auto">
                    <table class="table-base">
                        <thead>
                            <tr>
                                <th>Series</th>
                                <th class="text-right">Unsold</th>
                                <th class="text-right">Value</th>
                                <th class="w-1/2"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @php $max = max(1, max($g['series'] ?: [0])); @endphp
                            @foreach ($g['series'] as $series => $n)
                                <tr>
                                    <td class="font-mono font-semibold">{{ $series }}</td>
                                    <td class="text-right tabular-nums">{{ number_format($n) }}</td>
                                    <td class="text-right tabular-nums">{{ inr(bcmul((string) $draw->face_price, (string) $n, 2)) }}</td>
                                    <td>
                                        <div class="h-2 overflow-hidden rounded-full bg-slate-100">
                                            <div class="h-full rounded-full bg-[#eb6834]" style="width: {{ round($n / $max * 100, 1) }}%"></div>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @empty
            <div class="card p-10 text-center text-slate-500">No unsold tickets for draws in this period.</div>
        @endforelse
    </div>
</div>
