@props(['draw' => null, 'active' => 'view'])
{{-- Stock section: This week (owner) | Add tickets (owner, on a draw) | View stock --}}
@php
    $tabs = [];
    if (auth()->user()?->can(\App\Enums\Permission::ManageStock->value)) {
        $tabs[] = ['This week', route('stock.week'), 'calendar', $active === 'week'];
        if ($draw && $draw->acceptsStock()) {
            $tabs[] = ['Add tickets', route('stock.add', $draw), 'plus', $active === 'add'];
        }
    }
    $tabs[] = ['View stock', route('stock.index', array_filter(['draw' => $draw?->id])), 'archive', $active === 'view'];
@endphp
@if (count($tabs) > 1)
    <x-section-tabs :tabs="$tabs" />
@endif
