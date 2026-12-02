@props(['draw' => null, 'active' => 'view'])
{{-- Stock section: Add tickets (owner) | View stock --}}
@php
    $tabs = [];
    if (auth()->user()?->can(\App\Enums\Permission::ManageStock->value)) {
        $addDraw = $draw && $draw->acceptsStock() ? $draw : \App\Models\Draw::query()->open()->where('sale_close_at', '>', now())->orderBy('sale_close_at')->first();
        $tabs[] = ['Add tickets', $addDraw ? route('stock.add', $addDraw) : route('stock.index'), 'plus', $active === 'add'];
    }
    $tabs[] = ['View stock', route('stock.index', array_filter(['draw' => $draw?->id])), 'archive', $active === 'view'];
@endphp
@if (count($tabs) > 1)
    <x-section-tabs :tabs="$tabs" />
@endif
