@props(['active'])
{{-- Lottery setup section: Draws | Lotteries | Set types --}}
<x-section-tabs :tabs="[
    ['Draws', route('draws.index'), 'calendar', $active === 'draws'],
    ['Lotteries', route('lotteries.index'), 'sparkles', $active === 'lotteries'],
    ['Set types', route('set-types.index'), 'squares', $active === 'set-types'],
]" />
