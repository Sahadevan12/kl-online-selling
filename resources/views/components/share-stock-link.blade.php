{{--
    Staff button: share the customer "available tickets" link on WhatsApp.
    Renders nothing unless the owner has turned the link on in Settings.
    Usage: <x-share-stock-link :draw="$draw" />
--}}
@props(['draw' => null])

@php
    $url = app(\App\Services\SettingsService::class)->publicStockUrl($draw?->id);
@endphp

@if ($url)
    @php
        $draw?->loadMissing('lottery');
        $text = ($draw ? "{$draw->lottery->name} {$draw->draw_number} (draw {$draw->draw_date->format('d M')})" : 'Kerala lottery')
            ." tickets available at ".setting('shop_name').":\n{$url}\n\n"
            .'Buy at the shop only'.(setting('phone') ? ' · call '.setting('phone').' to reserve' : '').'.';
    @endphp
    <div {{ $attributes->merge(['class' => 'inline-flex items-center gap-1']) }} x-data="{ copied: false }">
        <a href="https://wa.me/?text={{ rawurlencode($text) }}" target="_blank" rel="noopener"
           class="btn bg-[#25D366] px-3 py-2 text-sm text-white hover:bg-[#1ebe5b] focus:ring-[#25D366]"
           title="Send the available-tickets list to a customer on WhatsApp">
            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12.04 2a9.9 9.9 0 0 0-8.5 15l-1.4 5 5.1-1.3A9.9 9.9 0 1 0 12.04 2Zm5.8 14.1c-.25.7-1.45 1.33-2 1.38-.53.05-1.03.25-3.45-.72-2.9-1.15-4.76-4.1-4.9-4.3-.14-.2-1.17-1.56-1.17-2.98s.74-2.12 1-2.4c.27-.3.58-.37.78-.37h.56c.18 0 .42-.07.66.5.25.6.84 2.05.91 2.2.07.15.12.32.02.52-.1.2-.15.32-.3.5-.15.17-.31.39-.44.52-.15.15-.3.31-.13.6.17.3.76 1.25 1.63 2.03 1.12 1 2.07 1.31 2.36 1.46.3.15.47.12.64-.07.18-.2.74-.86.94-1.16.2-.3.39-.25.66-.15.27.1 1.72.81 2.01.96.3.15.5.22.57.35.07.12.07.72-.18 1.42Z"/></svg>
            Share stock list
        </a>
        <button type="button" class="btn-secondary px-3 py-2 text-sm"
                x-on:click="navigator.clipboard.writeText(@js($url)); copied = true; setTimeout(() => copied = false, 2000)"
                x-text="copied ? 'Copied' : 'Copy link'"></button>
    </div>
@endif
