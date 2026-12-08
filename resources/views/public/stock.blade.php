@php
    $catIcons = ['full' => 'squares', 'half' => 'ticket', 'bumper' => 'crown', 'single' => 'ticket'];
    $faceValue = $draw ? (float) $draw->face_price : 0;
    $isSingle = $type?->isSingle();
    $ticketsPerCard = $type ? ($isSingle ? 1 : count($typeSeries)) : 1;
    $waNumber = substr(preg_replace('/\D/', '', $shop['whatsapp'] ?: $shop['phone']), -10);
    $waNumber = strlen($waNumber) === 10 ? $waNumber : '';
    $telNumber = preg_replace('/[^0-9+]/', '', $shop['phone'] ?: $waNumber);
    $shortAddress = trim(\Illuminate\Support\Str::of($shop['address'])->explode(',')->take(-2)->implode(','));
    $waIcon = '<svg class="h-full w-full" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12.04 2a9.9 9.9 0 0 0-8.5 15l-1.4 5 5.1-1.3A9.9 9.9 0 1 0 12.04 2Zm5.8 14.1c-.25.7-1.45 1.33-2 1.38-.53.05-1.03.25-3.45-.72-2.9-1.15-4.76-4.1-4.9-4.3-.14-.2-1.17-1.56-1.17-2.98s.74-2.12 1-2.4c.27-.3.58-.37.78-.37h.56c.18 0 .42-.07.66.5.25.6.84 2.05.91 2.2.07.15.12.32.02.52-.1.2-.15.32-.3.5-.15.17-.31.39-.44.52-.15.15-.3.31-.13.6.17.3.76 1.25 1.63 2.03 1.12 1 2.07 1.31 2.36 1.46.3.15.47.12.64-.07.18-.2.74-.86.94-1.16.2-.3.39-.25.66-.15.27.1 1.72.81 2.01.96.3.15.5.22.57.35.07.12.07.72-.18 1.42Z"/></svg>';
@endphp

<x-layouts.public :title="$shop['name'].' · Lottery booking'">
<div class="min-h-screen bg-[#f4f1fb] pb-24 lg:pb-10">
    {{-- ================= Header ================= --}}
    <header class="rounded-b-[2rem] bg-gradient-to-br from-[#8b3dff] via-[#6d28d9] to-[#4c1d95] pb-24 text-white">
        <div class="mx-auto flex max-w-xl items-center gap-3 px-4 pt-4 lg:max-w-6xl">
            <div class="flex h-12 w-12 shrink-0 items-center justify-center overflow-hidden rounded-2xl bg-white p-1 shadow-md">
                @if ($shop['logo'])
                    <img src="{{ $shop['logo'] }}" alt="" class="h-full w-full object-contain">
                @else
                    {{-- Four-leaf clover --}}
                    <svg viewBox="0 0 48 48" class="h-full w-full" aria-hidden="true">
                        <g fill="#22c55e">
                            <path d="M24 22c-7-1-12-5-12-10a5 5 0 0 1 9-3 5 5 0 0 1 3 1 5 5 0 0 1 3-1 5 5 0 0 1 9 3c0 5-5 9-12 10Z" transform="rotate(0 24 24)"/>
                            <path d="M24 22c-7-1-12-5-12-10a5 5 0 0 1 9-3 5 5 0 0 1 3 1 5 5 0 0 1 3-1 5 5 0 0 1 9 3c0 5-5 9-12 10Z" transform="rotate(90 24 24)"/>
                            <path d="M24 22c-7-1-12-5-12-10a5 5 0 0 1 9-3 5 5 0 0 1 3 1 5 5 0 0 1 3-1 5 5 0 0 1 9 3c0 5-5 9-12 10Z" transform="rotate(180 24 24)"/>
                            <path d="M24 22c-7-1-12-5-12-10a5 5 0 0 1 9-3 5 5 0 0 1 3 1 5 5 0 0 1 3-1 5 5 0 0 1 9 3c0 5-5 9-12 10Z" transform="rotate(270 24 24)"/>
                        </g>
                        <circle cx="24" cy="24" r="3" fill="#15803d"/>
                    </svg>
                @endif
            </div>

            <div class="min-w-0 flex-1">
                <h1 class="line-clamp-2 text-[17px] font-extrabold leading-tight sm:text-xl">{{ $shop['name'] }}</h1>
                <p class="flex items-center gap-1 whitespace-nowrap text-[11px] text-violet-100 sm:text-sm">Authorised Lottery Booking <x-icon name="check-circle" class="h-3.5 w-3.5 text-emerald-300" /></p>
            </div>

            <nav class="hidden items-center gap-1 lg:flex">
                @foreach (['home' => ['home', 'Home'], 'bookings' => ['clipboard', 'My Bookings'], 'support' => ['headset', 'Support']] as $tab => [$icon, $label])
                    <button type="button" data-go="{{ $tab }}" data-navtop="{{ $tab }}" class="flex items-center gap-2 rounded-xl px-4 py-2 text-sm font-semibold text-violet-100 transition hover:bg-white/10">
                        <x-icon :name="$icon" class="h-5 w-5" />{{ $label }}
                    </button>
                @endforeach
            </nav>

        </div>
    </header>

    <div class="mx-auto -mt-20 max-w-xl px-4 lg:max-w-6xl">
        {{-- ================= Banner ================= --}}
        @if ($shop['banner'])
            <img src="{{ $shop['banner'] }}" alt="{{ $shop['name'] }}" class="aspect-[20/7] w-full rounded-2xl object-cover shadow-xl ring-1 ring-black/5">
        @else
            <div class="relative aspect-[20/7] overflow-hidden rounded-2xl bg-gradient-to-r from-[#2e1065] to-[#5b21b6] p-5 text-white shadow-xl">
                <div class="relative z-10 max-w-[62%]">
                    <div class="text-xl font-extrabold leading-tight sm:text-2xl">Your Trusted</div>
                    <div class="text-xl font-extrabold leading-tight text-amber-300 sm:text-2xl">Kerala Lottery Partner</div>
                    <div class="mt-2 text-xs text-violet-100 sm:text-sm">Genuine tickets · Printed price</div>
                </div>
                <div class="absolute -right-2 top-1/2 h-24 w-40 -translate-y-1/2 -rotate-6 rounded-xl bg-gradient-to-br from-amber-200 via-orange-300 to-rose-300 p-3 shadow-2xl">
                    <div class="text-[9px] font-bold uppercase tracking-wide text-rose-900/80">Kerala State Lottery</div>
                    <div class="text-xl font-black text-red-600">{{ $heroPrize ?: 'Win big' }}</div>
                    <div class="mt-2 h-3 w-28 rounded-sm bg-[repeating-linear-gradient(90deg,#1f2937_0_2px,transparent_2px_4px)] opacity-60"></div>
                </div>
            </div>
        @endif

        {{-- ================= Contact chips ================= --}}
        <div class="mt-4 grid grid-cols-3 gap-2">
            @if ($shop['address'])
                <a href="https://www.google.com/maps/search/?api=1&query={{ urlencode($shop['address']) }}" target="_blank" rel="noopener" class="flex items-center gap-2 rounded-2xl bg-white px-2.5 py-2.5 shadow-sm">
                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-violet-100 text-violet-700"><x-icon name="map-pin" class="h-4 w-4" /></span>
                    <span class="line-clamp-2 text-[11px] font-semibold leading-tight text-slate-700 sm:text-xs">{{ $shortAddress ?: $shop['address'] }}</span>
                </a>
            @endif
            @if ($telNumber)
                <a href="tel:{{ $telNumber }}" class="flex items-center gap-2 rounded-2xl bg-white px-2.5 py-2.5 shadow-sm">
                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-violet-100 text-violet-700"><x-icon name="phone" class="h-4 w-4" /></span>
                    <span class="text-[11px] font-semibold leading-tight text-slate-700 sm:text-xs">{{ $shop['phone'] ?: '+91 '.$waNumber }}</span>
                </a>
            @endif
            @if ($waNumber)
                <a href="https://wa.me/91{{ $waNumber }}" target="_blank" rel="noopener" class="flex items-center gap-2 rounded-2xl bg-white px-2.5 py-2.5 shadow-sm">
                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-[#25D366] p-1.5 text-white">{!! $waIcon !!}</span>
                    <span class="text-[11px] font-semibold leading-tight text-slate-700 sm:text-xs">WhatsApp Booking</span>
                </a>
            @endif
        </div>

        {{-- ======================================================= HOME ======================================================= --}}
        <div data-tab="home">
            @if ($sent = session('request_sent'))
                <div class="mt-4 rounded-2xl border border-emerald-200 bg-emerald-50 p-4 text-emerald-900">
                    <div class="flex items-center gap-2 font-bold"><x-icon name="check-circle" class="h-6 w-6" /> Booking request sent</div>
                    <p class="mt-1 text-sm">Thank you {{ $sent['name'] }}. The shop will confirm your {{ $sent['tickets'] }} ticket(s) on WhatsApp and keep them for up to {{ $shop['hours'] }} hours. Pay and collect at the shop.</p>
                    <div class="mt-3 flex flex-wrap gap-2">
                        @if (! empty($sent['whatsapp']))
                            <a href="{{ $sent['whatsapp'] }}" class="inline-flex items-center gap-2 rounded-xl bg-[#25D366] px-4 py-2 text-sm font-semibold text-white"><span class="h-4 w-4">{!! $waIcon !!}</span> Open WhatsApp</a>
                        @endif
                        <button type="button" data-go="bookings" class="rounded-xl border border-emerald-300 px-4 py-2 text-sm font-semibold">My Bookings</button>
                    </div>
                </div>
            @endif

            <div class="flex flex-col lg:grid lg:grid-cols-[minmax(0,1fr)_380px] lg:items-start lg:gap-x-6">
                {{-- Left (PC): categories, lottery, numbers --}}
                <div class="contents lg:block lg:min-w-0">
            @if ($categories === [])
                <div class="mt-4 rounded-2xl bg-white p-10 text-center text-slate-500 shadow-sm">No draws are on sale right now. Please check again later.</div>
            @else
                {{-- Category --}}
                <section class="mt-5">
                    <h2 class="mb-3 flex items-center gap-2 text-base font-bold text-slate-900"><x-icon name="ticket" class="h-5 w-5 text-violet-700" /> Select Ticket Category</h2>
                    <div class="grid grid-cols-4 gap-2">
                        @foreach ($categories as $key => $c)
                            <a href="{{ route('public.stock', ['token' => $token, 'cat' => $key]) }}"
                               @class(['relative flex flex-col items-center rounded-2xl px-1 py-3 text-center shadow-sm transition',
                                   'bg-gradient-to-b from-[#7c3aed] to-[#5b21b6] text-white shadow-violet-300' => $cat === $key,
                                   'bg-white text-slate-800 ring-1 ring-slate-200 hover:ring-violet-300' => $cat !== $key])>
                                <span @class(['flex h-9 w-9 items-center justify-center rounded-full',
                                    'bg-white/20' => $cat === $key,
                                    'bg-amber-100 text-amber-500' => $cat !== $key && $key === 'bumper',
                                    'bg-violet-100 text-violet-700' => $cat !== $key && $key !== 'bumper'])>
                                    <x-icon :name="$catIcons[$key]" class="h-5 w-5" />
                                </span>
                                <span class="mt-1.5 text-[13px] font-bold leading-tight sm:text-sm">{{ $c['label'] }}</span>
                                <span @class(['text-xs font-semibold sm:text-sm', 'text-violet-100' => $cat === $key, 'text-violet-700' => $cat !== $key])>{{ $c['price'] }}</span>
                                @if ($cat === $key)
                                    <span class="absolute -right-1 -top-1 flex h-5 w-5 items-center justify-center rounded-full bg-white text-violet-700 shadow"><x-icon name="check-circle" class="h-5 w-5" /></span>
                                @endif
                            </a>
                        @endforeach
                    </div>

                    @if ($draw && isset($categories[$cat]))
                        <p class="mt-2 text-xs text-slate-500">{{ $categories[$cat]['hint'] }} <span class="font-semibold text-violet-700">{{ inr($faceValue * $ticketsPerCard, true, 0) }}{{ $isSingle ? '' : ' / set' }}</span> (printed price)</p>
                    @endif

                    @if ($cat === 'bumper' && $bumperTypes->count() > 1)
                        <div class="mt-3 flex gap-2">
                            @foreach ($bumperTypes as $bt)
                                <a href="{{ route('public.stock', ['token' => $token, 'cat' => 'bumper', 'draw' => $draw?->id, 'btype' => $bt->id]) }}"
                                   @class(['rounded-full px-4 py-1.5 text-sm font-semibold',
                                       'bg-violet-700 text-white' => $type?->id === $bt->id,
                                       'bg-white text-slate-600 ring-1 ring-slate-200' => $type?->id !== $bt->id])>{{ $bt->name }}</a>
                            @endforeach
                        </div>
                    @endif
                </section>

                {{-- Lottery --}}
                <section class="mt-5">
                    <h2 class="mb-2 text-sm font-bold text-slate-700">Lottery</h2>
                    <div class="no-scrollbar -mx-4 flex gap-2 overflow-x-auto px-4 pb-1">
                        @foreach ($draws as $d)
                            <a href="{{ route('public.stock', ['token' => $token, 'cat' => $cat, 'draw' => $d->id]) }}"
                               @class(['relative shrink-0 rounded-2xl px-3.5 py-2.5 shadow-sm transition',
                                   'bg-violet-50 ring-2 ring-violet-600' => $d->id === $draw?->id,
                                   'bg-white ring-1 ring-slate-200' => $d->id !== $draw?->id])>
                                <div class="text-sm font-bold text-slate-900">{{ $d->lottery->name }} <span class="font-medium text-slate-500">{{ $d->draw_number }}</span></div>
                                <div class="text-xs text-slate-600">
                                    {{ $d->draw_date->format('D, d M') }}
                                    @if ($d->lottery->first_prize)<span class="font-semibold text-rose-600"> · {{ $d->lottery->first_prize }}</span>@endif
                                </div>
                            </a>
                        @endforeach
                    </div>
                    @if ($draw)
                        <p class="mt-1.5 text-xs text-slate-500">Sales close {{ $draw->sale_close_at->format('h:i A, d M') }} · {{ inr($faceValue, true, 0) }} per ticket</p>
                    @endif
                </section>

                {{-- Numbers --}}
                @if ($draw && $type)
                    <section class="mt-5 rounded-2xl bg-white p-4 shadow-sm">
                        <div class="mb-3 flex items-center justify-between gap-2">
                            <h2 class="flex items-center gap-2 text-base font-bold text-slate-900">
                                <span class="flex h-7 w-7 items-center justify-center rounded-full bg-violet-700 text-white"><x-icon name="hash" class="h-4 w-4" /></span>
                                Choose Your Number
                            </h2>
                            <span class="whitespace-nowrap rounded-full bg-violet-100 px-3 py-1 text-sm font-semibold text-violet-700">Selected: <span id="selected-count">0</span></span>
                        </div>

                        <form method="GET" action="{{ route('public.stock', ['token' => $token]) }}" class="mb-3 flex gap-2">
                            <input type="hidden" name="cat" value="{{ $cat }}">
                            <input type="hidden" name="draw" value="{{ $draw->id }}">
                            @if ($cat === 'bumper')<input type="hidden" name="btype" value="{{ $type->id }}">@endif
                            <div class="relative flex-1">
                                <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                                <input type="search" name="q" value="{{ $search }}" inputmode="numeric" maxlength="6"
                                       placeholder="Lucky number or last digits" class="w-full rounded-xl border-slate-200 bg-slate-50 py-2 pl-9 font-mono text-sm tracking-wider focus:border-violet-500 focus:ring-violet-500">
                            </div>
                            <button type="submit" class="rounded-xl bg-violet-100 px-4 text-sm font-semibold text-violet-700">Search</button>
                        </form>

                        @if ($photos['sets'] || $photos['singles'])
                            <p class="mb-3 flex items-center gap-2 rounded-xl bg-amber-50 px-3 py-2 text-xs text-amber-900">
                                <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-amber-400 text-white"><x-icon name="camera" class="h-3.5 w-3.5" /></span>
                                Tap the camera to see the real photo of that ticket.
                            </p>
                        @endif

                        <p id="taken-notice" class="mb-3 hidden rounded-xl bg-red-50 px-3 py-2 text-sm text-red-700"></p>

                        @if (! $cards || $cards->isEmpty())
                            <div class="rounded-xl bg-slate-50 p-8 text-center text-sm text-slate-500">
                                {{ $search !== '' ? 'Nothing available ending with '.$search.'.' : 'All '.strtolower($type->name).'s for this draw are sold.' }}
                            </div>
                        @else
                            <div class="grid grid-cols-3 gap-2 sm:grid-cols-4 lg:grid-cols-5 xl:grid-cols-6">
                                @foreach ($cards as $c)
                                    @php
                                        $key = $type->id.':'.$c->number.($isSingle ? ':'.$c->series : '');
                                        $label = $isSingle ? $c->series.' '.$c->number : $type->name.' '.$c->number;
                                        $photoUrl = $isSingle ? ($photos['singles'][$c->series.'|'.$c->number] ?? '') : ($photos['sets'][$c->number] ?? '');
                                    @endphp
                                    <button type="button"
                                            class="ticket-card relative rounded-xl border border-slate-200 bg-white px-1 py-2.5 text-center transition hover:border-violet-400"
                                            data-key="{{ $key }}" data-type="{{ $type->id }}" data-number="{{ $c->number }}"
                                            data-series="{{ $isSingle ? $c->series : '' }}" data-tickets="{{ $ticketsPerCard }}" data-label="{{ $label }}" data-photo="{{ $photoUrl }}">
                                        <div class="num font-mono text-base font-bold tracking-wider text-slate-900 sm:text-lg">{{ $c->number }}</div>
                                        <div class="sub text-[10px] text-slate-500">{{ $isSingle ? 'Series '.$c->series : $ticketsPerCard.' tickets' }}</div>
                                        <span class="check absolute -right-1.5 -top-1.5 hidden h-5 w-5 items-center justify-center rounded-full bg-white text-violet-700 shadow"><x-icon name="check-circle" class="h-5 w-5" /></span>
                                        @if ($photoUrl)
                                            <span class="photo-btn absolute -left-1.5 -top-1.5 flex h-6 w-6 items-center justify-center rounded-full bg-amber-400 text-white shadow ring-2 ring-white" role="button" aria-label="See the ticket photo" title="See the ticket photo"><x-icon name="camera" class="h-3.5 w-3.5" /></span>
                                        @endif
                                    </button>
                                @endforeach
                            </div>
                            @if ($cards->hasPages())
                                <div class="mt-4">{{ $cards->links() }}</div>
                            @endif
                        @endif
                    </section>

                    @endif
                @endif
                </div>

                {{-- Right (PC, sticky): about, selection, book --}}
                <div class="contents lg:sticky lg:top-4 lg:block">
            {{-- About us --}}
            @if ($shop['about'])
                <section class="order-first mt-4 flex items-center gap-3 overflow-hidden rounded-2xl bg-white p-4 shadow-sm">
                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-violet-100 text-violet-700"><x-icon name="info" class="h-6 w-6" /></span>
                    <div class="min-w-0 flex-1">
                        <h2 class="font-bold text-slate-900">About Us</h2>
                        <p class="mt-0.5 text-xs leading-relaxed text-slate-600 sm:text-sm">{{ $shop['about'] }}</p>
                    </div>
                    {{-- Kerala houseboat --}}
                    <svg viewBox="0 0 120 80" class="h-16 w-24 shrink-0 sm:h-20 sm:w-28" aria-hidden="true">
                        <path d="M0 64c10-4 20-4 30 0s20 4 30 0 20-4 30 0 20 4 30 0v16H0Z" fill="#c4b5fd" opacity=".55"/>
                        <path d="M86 50c2-14 4-26 2-38" stroke="#92400e" stroke-width="3" fill="none" stroke-linecap="round"/>
                        <g fill="#16a34a">
                            <path d="M88 12c-8-6-18-6-24 0 8-2 16-1 24 0Z"/><path d="M88 12c6-8 16-10 24-6-8 0-16 2-24 6Z"/>
                            <path d="M88 12c-4 4-6 12-4 18 1-7 2-13 4-18Z"/><path d="M88 12c5 3 9 10 9 17-2-6-5-12-9-17Z"/>
                        </g>
                        <path d="M12 56c18 10 60 12 82 0l-4-6H18Z" fill="#78350f"/>
                        <path d="M22 50c2-12 14-18 32-18s32 6 34 18Z" fill="#d97706"/>
                        <path d="M34 50V40M46 50V35M58 50V34M70 50V37M80 50V42" stroke="#92400e" stroke-width="1.4"/>
                        <path d="M22 50h66" stroke="#78350f" stroke-width="2"/>
                    </svg>
                </section>
            @endif

                @if ($categories !== [])
                    @if ($draw && $type)
                    {{-- Your selection --}}
                    <section id="selection-card" class="mt-4 rounded-2xl bg-white p-4 shadow-sm">
                        <div class="mb-3 flex items-center justify-between">
                            <h2 class="flex items-center gap-2 text-base font-bold text-slate-900"><x-icon name="cart" class="h-5 w-5 text-violet-700" /> Your Selection</h2>
                            <button type="button" id="clear-selection" class="flex items-center gap-1 text-xs font-semibold text-slate-500"><x-icon name="refresh" class="h-4 w-4" /> Clear</button>
                        </div>
                        <dl class="space-y-2 text-sm">
                            <div class="flex justify-between gap-4"><dt class="text-slate-500">Numbers</dt><dd id="selected-numbers" class="text-right font-mono font-semibold text-slate-800">none</dd></div>
                            <div class="flex justify-between gap-4"><dt class="text-slate-500">Quantity</dt><dd id="selected-qty" class="font-semibold text-slate-800">0 tickets</dd></div>
                            <div class="flex items-center justify-between gap-4 border-t border-dashed border-slate-200 pt-2"><dt class="font-semibold text-slate-700">Total Amount</dt><dd id="selected-total" class="text-xl font-extrabold text-violet-700">₹0</dd></div>
                        </dl>
                        <div id="selected-photos-wrap" class="mt-3 hidden">
                            <div class="mb-1.5 text-xs font-semibold text-slate-500">Photos of your tickets</div>
                            <div id="selected-photos" class="no-scrollbar flex gap-2 overflow-x-auto"></div>
                        </div>
                    </section>

                    <button type="button" id="open-book" disabled
                            class="mt-4 flex w-full items-center justify-center gap-2 rounded-2xl bg-gradient-to-r from-[#22c55e] to-[#16a34a] py-4 text-base font-bold text-white shadow-lg shadow-emerald-200 disabled:opacity-50">
                        <span class="h-6 w-6">{!! $waIcon !!}</span> Book Now on WhatsApp
                    </button>
                    <p class="mt-2 text-center text-xs text-slate-500">Pay and collect at the shop. No online payment.</p>
                @endif

                <p class="mt-6 rounded-xl bg-violet-50 p-3 text-xs leading-relaxed text-violet-900">
                    <span class="font-semibold">Pay and collect at the shop only.</span> Kerala State Lottery tickets are sold in person at the printed price.
                    "Book" keeps the numbers for you straight away and sends your request to the shop; it confirms on WhatsApp and keeps the tickets for you for a few hours. There is no online payment.
                </p>
                <p class="mt-3 text-center text-[11px] text-slate-400">Updated {{ now()->format('h:i A, d M') }}. Numbers can sell at the counter at any time.</p>
                @endif
                </div>
            </div>
        </div>

        {{-- ======================================================= MY BOOKINGS ======================================================= --}}
        <div data-tab="bookings" class="hidden lg:mx-auto lg:max-w-3xl">
            <section class="mt-4 rounded-2xl bg-white p-4 shadow-sm">
                <div class="flex items-center justify-between">
                    <h2 class="flex items-center gap-2 text-base font-bold text-slate-900"><x-icon name="clipboard" class="h-5 w-5 text-violet-700" /> My Bookings</h2>
                    <button type="button" id="bookings-refresh" class="flex items-center gap-1 text-xs font-semibold text-violet-700"><x-icon name="refresh" class="h-4 w-4" /> Refresh</button>
                </div>
                <p class="mt-1 text-xs text-slate-500">Bookings sent from this phone.</p>
                <div id="booked-now" class="mt-3 hidden rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-900"></div>
                <div id="bookings-list" class="mt-3 space-y-3">
                    <p class="py-6 text-center text-sm text-slate-400">Loading…</p>
                </div>
            </section>
        </div>

        {{-- ======================================================= SUPPORT ======================================================= --}}
        <div data-tab="support" class="hidden lg:mx-auto lg:max-w-3xl">
            <section class="mt-4 grid grid-cols-2 gap-3">
                @if ($telNumber)
                    <a href="tel:{{ $telNumber }}" class="flex flex-col items-center gap-2 rounded-2xl bg-white p-4 text-center shadow-sm">
                        <span class="flex h-11 w-11 items-center justify-center rounded-full bg-violet-100 text-violet-700"><x-icon name="phone" class="h-5 w-5" /></span>
                        <span class="text-sm font-bold text-slate-900">Call the shop</span>
                        <span class="text-xs text-slate-500">{{ $shop['phone'] ?: '+91 '.$waNumber }}</span>
                    </a>
                @endif
                @if ($waNumber)
                    <a href="https://wa.me/91{{ $waNumber }}" target="_blank" rel="noopener" class="flex flex-col items-center gap-2 rounded-2xl bg-white p-4 text-center shadow-sm">
                        <span class="flex h-11 w-11 items-center justify-center rounded-full bg-[#25D366] p-2.5 text-white">{!! $waIcon !!}</span>
                        <span class="text-sm font-bold text-slate-900">Chat on WhatsApp</span>
                        <span class="text-xs text-slate-500">+91 {{ $waNumber }}</span>
                    </a>
                @endif
            </section>

            <section class="mt-4 space-y-3 rounded-2xl bg-white p-4 text-sm shadow-sm">
                <h2 class="flex items-center gap-2 text-base font-bold text-slate-900"><x-icon name="store" class="h-5 w-5 text-violet-700" /> Visit us</h2>
                @if ($shop['address'])<div class="flex gap-2 text-slate-700"><x-icon name="map-pin" class="mt-0.5 h-4 w-4 text-violet-600" />{{ $shop['address'] }}</div>@endif
                @if ($shop['email'])<a href="mailto:{{ $shop['email'] }}" class="flex gap-2 text-slate-700"><x-icon name="mail" class="mt-0.5 h-4 w-4 text-violet-600" />{{ $shop['email'] }}</a>@endif
                @if ($shop['website'])<a href="{{ $shop['website'] }}" target="_blank" rel="noopener" class="flex gap-2 text-slate-700"><x-icon name="globe" class="mt-0.5 h-4 w-4 text-violet-600" />{{ preg_replace('#^https?://#', '', $shop['website']) }}</a>@endif
                @if ($shop['agency'])<div class="flex gap-2 text-slate-700"><x-icon name="check-circle" class="mt-0.5 h-4 w-4 text-emerald-600" />Authorised agent · Agency No. {{ $shop['agency'] }}</div>@endif
            </section>

            <section class="mt-4 rounded-2xl bg-white p-4 shadow-sm">
                <h2 class="mb-3 flex items-center gap-2 text-base font-bold text-slate-900"><x-icon name="info" class="h-5 w-5 text-violet-700" /> How booking works</h2>
                <ol class="space-y-3 text-sm text-slate-700">
                    @foreach (['Pick a category and your numbers.', 'Tap "Book Now on WhatsApp" and send the message.', 'The shop confirms and keeps the tickets for up to '.$shop['hours'].' hours.', 'Pay the printed price and collect your tickets at the shop.'] as $i => $step)
                        <li class="flex gap-3"><span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-violet-700 text-xs font-bold text-white">{{ $i + 1 }}</span>{{ $step }}</li>
                    @endforeach
                </ol>
            </section>
        </div>
    </div>

    {{-- ================= Floating book bar (while the selection card is off screen) ================= --}}
    @if ($draw && $type)
        <div id="float-book" class="fixed inset-x-0 bottom-[68px] z-30 hidden px-4 lg:!hidden">
            <button type="button" data-scroll-book class="mx-auto flex w-full max-w-xl items-center justify-between rounded-2xl bg-violet-800 px-4 py-3 text-white shadow-xl">
                <span class="text-sm"><span id="float-count">0</span> selected · <span id="float-total" class="font-bold">₹0</span></span>
                <span class="flex items-center gap-1 text-sm font-bold">Book <x-icon name="chevron-down" class="h-4 w-4 -rotate-90" /></span>
            </button>
        </div>
    @endif

    {{-- ================= Bottom navigation ================= --}}
    <nav class="fixed inset-x-0 bottom-0 z-30 border-t lg:hidden border-slate-200 bg-white/95 pb-[env(safe-area-inset-bottom)] backdrop-blur">
        <div class="mx-auto grid max-w-xl grid-cols-3">
            @foreach (['home' => ['home', 'Home'], 'bookings' => ['clipboard', 'My Bookings'], 'support' => ['headset', 'Support']] as $tab => [$icon, $label])
                <button type="button" data-go="{{ $tab }}" data-nav="{{ $tab }}" class="flex flex-col items-center gap-0.5 py-2 text-[11px] font-semibold text-slate-400">
                    <x-icon :name="$icon" class="h-6 w-6" />{{ $label }}
                </button>
            @endforeach
        </div>
    </nav>

    {{-- ================= Ticket photo viewer ================= --}}
    <div id="photo-view" class="fixed inset-0 z-[60] hidden flex-col items-center justify-center bg-slate-950/90 p-4" role="dialog" aria-modal="true" aria-label="Ticket photo">
        <button type="button" id="photo-close" class="absolute right-3 top-3 rounded-full bg-white/15 p-2 text-white" aria-label="Close"><x-icon name="x" class="h-6 w-6" /></button>
        <img id="photo-img" src="" alt="Ticket photo" class="max-h-[78vh] max-w-full rounded-xl object-contain shadow-2xl">
        <div id="photo-caption" class="mt-3 font-mono text-lg font-bold text-white"></div>
        <div class="mt-1 text-xs text-slate-300">Real photo of the ticket at the shop. Pay and collect at the shop.</div>
    </div>

    {{-- ================= Booking sheet ================= --}}
    @if ($draw && $type)
        <div id="book-sheet" class="fixed inset-0 z-50 hidden items-end justify-center bg-slate-900/50 sm:items-center">
            <form id="book-form" method="POST" action="{{ route('public.stock.request', ['token' => $token]) }}" class="w-full max-w-md rounded-t-3xl bg-white p-5 shadow-2xl sm:rounded-3xl">
                @csrf
                <div class="mb-1 flex items-center justify-between">
                    <h3 class="text-lg font-bold text-slate-900">Your details</h3>
                    <button type="button" id="close-book" class="rounded p-1 text-slate-400" aria-label="Close"><x-icon name="x" /></button>
                </div>
                <p class="mb-4 text-sm text-slate-500">The shop confirms on WhatsApp. Pay and collect at the shop.</p>

                <div id="book-list" class="mb-4 max-h-32 space-y-1 overflow-y-auto text-sm"></div>

                <label class="form-label" for="bk-name">Your name</label>
                <input id="bk-name" name="name" type="text" required maxlength="100" autocomplete="name" class="form-input mb-3 rounded-xl">
                <label class="form-label" for="bk-phone">WhatsApp number</label>
                <div class="mb-1 flex">
                    <span class="inline-flex items-center rounded-l-xl border border-r-0 border-slate-300 bg-slate-50 px-3 text-sm text-slate-500">+91</span>
                    <input id="bk-phone" name="phone" type="tel" inputmode="numeric" required maxlength="14" autocomplete="tel-national" class="form-input rounded-l-none rounded-r-xl font-mono" placeholder="98765 43210">
                </div>
                <div aria-hidden="true" style="position:absolute;left:-9999px;top:-9999px;"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
                <input type="hidden" name="draw" value="{{ $draw->id }}">
                <input type="hidden" name="items" id="items-input">

                <p id="book-error" class="mt-2 hidden rounded-lg bg-red-50 p-2 text-sm text-red-700"></p>

                <button type="submit" id="book-submit" class="mt-4 flex w-full items-center justify-center gap-2 rounded-xl bg-[#25D366] py-3.5 text-base font-bold text-white disabled:opacity-60">
                    Send booking on WhatsApp
                </button>
                <p class="mt-2 text-center text-[11px] text-slate-400">The shop may contact you on this number about this booking.</p>
            </form>
        </div>
    @endif
</div>

<script>
    (() => {
        const $ = (id) => document.getElementById(id);
        const token = @js($token);
        const bookingsKey = 'ld-bk-' + token;
        const fmt = new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR', maximumFractionDigits: 0 });
        const el = (tag, cls, text) => { const n = document.createElement(tag); if (cls) n.className = cls; if (text !== undefined) n.textContent = text; return n; };

        /* ---------- Ticket photo viewer ---------- */
        function openPhoto(url, caption) {
            if (!url) return;
            $('photo-img').src = url;
            $('photo-caption').textContent = caption || '';
            $('photo-view').classList.remove('hidden');
            $('photo-view').classList.add('flex');
        }
        function closePhoto() {
            $('photo-view').classList.add('hidden');
            $('photo-view').classList.remove('flex');
            $('photo-img').src = '';
        }
        $('photo-close').addEventListener('click', closePhoto);
        $('photo-view').addEventListener('click', (e) => { if (e.target.id === 'photo-view') closePhoto(); });
        document.addEventListener('keydown', (e) => { if (e.key === 'Escape') closePhoto(); });
        const thumb = (url, caption, size) => {
            const b = el('button', 'shrink-0 overflow-hidden rounded-lg ring-1 ring-slate-200');
            b.type = 'button';
            const img = el('img', size + ' object-cover');
            img.src = url; img.alt = caption || 'Ticket photo'; img.loading = 'lazy';
            b.append(img);
            b.addEventListener('click', () => openPhoto(url, caption));
            return b;
        };

        /* ---------- Tabs (bottom nav, header buttons, side menu) ---------- */
        const tabs = ['home', 'bookings', 'support'];
        function show(tab, scroll = true) {
            if (!tabs.includes(tab)) tab = 'home';
            document.querySelectorAll('[data-tab]').forEach((el) => el.classList.toggle('hidden', el.dataset.tab !== tab));
            document.querySelectorAll('[data-navtop]').forEach((el) => {
                el.classList.toggle('bg-white/20', el.dataset.navtop === tab);
                el.classList.toggle('text-white', el.dataset.navtop === tab);
                el.classList.toggle('text-violet-100', el.dataset.navtop !== tab);
            });
            document.querySelectorAll('[data-nav]').forEach((el) => {
                el.classList.toggle('text-violet-700', el.dataset.nav === tab);
                el.classList.toggle('text-slate-400', el.dataset.nav !== tab);
            });
            if (history.replaceState) history.replaceState(null, '', tab === 'home' ? location.pathname + location.search : '#' + tab);
            if (tab === 'bookings') loadBookings();
            if (scroll && tab !== 'home') window.scrollTo({ top: 0, behavior: 'smooth' });
            updateFloat();
        }
        document.querySelectorAll('[data-go]').forEach((el) => el.addEventListener('click', () => show(el.dataset.go)));

        /* ---------- My Bookings ---------- */
        const readBookings = () => { try { return JSON.parse(localStorage.getItem(bookingsKey) || '[]'); } catch (e) { return []; } };
        const badge = { waiting: 'bg-amber-100 text-amber-800', reserved: 'bg-emerald-100 text-emerald-800', done: 'bg-violet-100 text-violet-800', closed: 'bg-slate-100 text-slate-600' };

        async function loadBookings() {
            const list = $('bookings-list');
            const mine = readBookings();
            if (!mine.length) {
                list.replaceChildren(el('p', 'py-6 text-center text-sm text-slate-500', 'No bookings from this phone yet. Pick your numbers on Home and tap "Book Now on WhatsApp".'));
                return;
            }
            try {
                const r = mine.map((b) => b.id + ':' + b.key).join(',');
                const res = await fetch(@js(route('public.stock.bookings', ['token' => $token])) + '?r=' + encodeURIComponent(r), { headers: { 'Accept': 'application/json' } });
                const data = await res.json();
                if (!data.bookings.length) { list.replaceChildren(el('p', 'py-6 text-center text-sm text-slate-500', 'No bookings found.')); return; }
                list.replaceChildren(...data.bookings.map((b) => {
                    const card = el('div', 'rounded-xl border border-slate-200 p-3');
                    const top = el('div', 'flex items-start justify-between gap-2');
                    const title = el('div');
                    title.append(el('div', 'font-semibold text-slate-900', b.lottery), el('div', 'text-xs text-slate-500', 'Request #' + b.id + ' · draw ' + b.draw_date));
                    top.append(title, el('span', 'whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-bold ' + (badge[b.state] || badge.closed), b.label));
                    card.append(top,
                        el('div', 'mt-2 font-mono text-sm text-slate-800', b.items.join(', ')),
                        el('div', 'mt-1 flex justify-between text-sm', ''),
                        el('p', 'mt-2 text-xs text-slate-600', b.note));
                    const row = card.children[2];
                    row.append(el('span', 'text-slate-500', b.tickets + ' ticket(s) · ' + b.created), el('span', 'font-bold text-violet-700', b.total));
                    if (b.photos && b.photos.length) {
                        const strip = el('div', 'no-scrollbar mt-2 flex gap-2 overflow-x-auto');
                        b.photos.forEach((url) => strip.append(thumb(url, b.items.join(', '), 'h-16 w-24')));
                        card.append(strip);
                    }
                    return card;
                }));
            } catch (e) {
                list.replaceChildren(el('p', 'py-6 text-center text-sm text-red-600', 'Could not load. Check your connection and tap Refresh.'));
            }
        }
        $('bookings-refresh').addEventListener('click', loadBookings);
        document.addEventListener('visibilitychange', () => {
            if (!document.hidden && !document.querySelector('[data-tab="bookings"]').classList.contains('hidden')) loadBookings();
        });

        /* ---------- Number selection and booking ---------- */
        const form = $('book-form');
        let sel = [];
        function updateFloat() {
            const bar = $('float-book');
            if (!bar) return;
            const card = $('selection-card');
            const onHome = !document.querySelector('[data-tab="home"]').classList.contains('hidden');
            const rect = card.getBoundingClientRect();
            const cardVisible = rect.top < window.innerHeight && rect.bottom > 0;
            bar.classList.toggle('hidden', !(onHome && sel.length && !cardVisible));
        }

        if (form) {
            const price = {{ $faceValue }};
            const max = {{ $maxItems }};
            const storeKey = 'ld-sel-' + token + '-{{ $draw?->id }}';
            try { sel = JSON.parse(localStorage.getItem(storeKey) || '[]'); } catch (e) { sel = []; }
            @if (session('request_sent'))
                sel = [];
            @endif
            const save = () => localStorage.setItem(storeKey, JSON.stringify(sel));
            const has = (key) => sel.some((s) => s.key === key);

            const takenKeys = new Set();
            const drawId = {{ (int) $draw?->id }};
            const takenUrl = @js(route('public.stock.taken', ['token' => $token]));

            /* Cards booked by someone else (or by this phone): grey them out and drop them from the selection. */
            function markTaken(keys, byMe = false) {
                const lost = [];
                keys.forEach((k) => {
                    takenKeys.add(k);
                    const s = sel.find((x) => x.key === k);
                    if (s) lost.push(s.label);
                });
                if (!keys.length) return;
                sel = sel.filter((s) => !takenKeys.has(s.key));
                save(); render();
                if (lost.length && !byMe) {
                    $('taken-notice').textContent = 'Just booked by someone else: ' + lost.join(', ') + '. Removed from your selection, please pick another number.';
                    $('taken-notice').classList.remove('hidden');
                }
            }

            let checking = false;
            async function refreshTaken() {
                if (checking || document.hidden) return;
                const keys = [...new Set([...document.querySelectorAll('.ticket-card')].map((c) => c.dataset.key).concat(sel.map((s) => s.key)))]
                    .filter((k) => !takenKeys.has(k)).slice(0, 100);
                if (!keys.length) return;
                checking = true;
                try {
                    const res = await fetch(takenUrl + '?draw=' + drawId + '&k=' + encodeURIComponent(keys.join(',')), { headers: { 'Accept': 'application/json' } });
                    if (res.ok) { const data = await res.json(); markTaken(data.taken || []); }
                } catch (e) { /* offline: try again next time */ }
                checking = false;
            }
            setInterval(refreshTaken, 15000);
            document.addEventListener('visibilitychange', () => { if (!document.hidden) refreshTaken(); });
            window.addEventListener('pageshow', (e) => { if (e.persisted) refreshTaken(); });

            function render() {
                document.querySelectorAll('.ticket-card').forEach((card) => {
                    const gone = takenKeys.has(card.dataset.key);
                    card.disabled = gone;
                    card.classList.toggle('opacity-40', gone);
                    card.classList.toggle('pointer-events-none', gone);
                    card.querySelector('.sub').textContent = gone ? 'Booked' : card.dataset.subText;
                    const on = has(card.dataset.key);
                    card.classList.toggle('bg-violet-700', on);
                    card.classList.toggle('border-violet-700', on);
                    card.classList.toggle('shadow-md', on);
                    card.classList.toggle('bg-white', !on);
                    card.querySelector('.num').classList.toggle('text-white', on);
                    card.querySelector('.num').classList.toggle('text-slate-900', !on);
                    card.querySelector('.sub').classList.toggle('text-violet-100', on);
                    card.querySelector('.sub').classList.toggle('text-slate-500', !on);
                    card.querySelector('.check').classList.toggle('hidden', !on);
                    card.querySelector('.check').classList.toggle('flex', on);
                });
                const tickets = sel.reduce((n, s) => n + s.tickets, 0);
                $('selected-count').textContent = sel.length;
                $('selected-numbers').textContent = sel.length ? sel.map((s) => (s.series ? s.series + ' ' : '') + s.number).join(', ') : 'none';
                $('selected-qty').textContent = tickets + (tickets === 1 ? ' ticket' : ' tickets');
                $('selected-total').textContent = fmt.format(tickets * price);
                $('float-count').textContent = sel.length;
                $('float-total').textContent = fmt.format(tickets * price);
                $('open-book').disabled = sel.length === 0;
                $('items-input').value = JSON.stringify(sel.map((s) => ({ set_type_id: s.type, number: s.number, series: s.series || null })));
                $('book-list').replaceChildren(...sel.map((s) => {
                    const row = el('div', 'flex items-center gap-2 rounded-lg bg-violet-50 px-3 py-1.5 font-mono');
                    if (s.photo) row.append(thumb(s.photo, s.label, 'h-8 w-12'));
                    row.append(el('span', 'flex-1', s.label), el('span', 'font-sans font-semibold', fmt.format(s.tickets * price)));
                    return row;
                }));
                const withPhoto = sel.filter((s) => s.photo);
                $('selected-photos-wrap').classList.toggle('hidden', !withPhoto.length);
                $('selected-photos').replaceChildren(...withPhoto.map((s) => {
                    const t = thumb(s.photo, s.label, 'h-16 w-24');
                    t.title = s.label;
                    return t;
                }));
                updateFloat();
            }

            document.querySelectorAll('.ticket-card').forEach((card) => { card.dataset.subText = card.querySelector('.sub').textContent; });
            document.querySelectorAll('.ticket-card').forEach((card) => card.addEventListener('click', (e) => {
                if (e.target.closest('.photo-btn')) { openPhoto(card.dataset.photo, card.dataset.label); return; }
                const key = card.dataset.key;
                if (takenKeys.has(key)) return;
                if (has(key)) { sel = sel.filter((s) => s.key !== key); }
                else {
                    if (sel.length >= max) { alert('You can book up to ' + max + ' items at a time.'); return; }
                    sel.push({ key, type: Number(card.dataset.type), number: card.dataset.number, series: card.dataset.series, tickets: Number(card.dataset.tickets), label: card.dataset.label, photo: card.dataset.photo || '' });
                }
                save(); render();
            }));

            $('clear-selection').addEventListener('click', () => { sel = []; save(); render(); });
            $('open-book').addEventListener('click', () => { $('book-sheet').classList.remove('hidden'); $('book-sheet').classList.add('flex'); $('bk-name').focus(); });
            $('close-book').addEventListener('click', () => { $('book-sheet').classList.add('hidden'); $('book-sheet').classList.remove('flex'); });
            document.querySelector('[data-scroll-book]').addEventListener('click', () => $('selection-card').scrollIntoView({ behavior: 'smooth', block: 'center' }));
            window.addEventListener('scroll', updateFloat, { passive: true });

            form.addEventListener('submit', async (e) => {
                e.preventDefault();
                const btn = $('book-submit');
                btn.disabled = true; btn.textContent = 'Sending…';
                $('book-error').classList.add('hidden');
                try {
                    const res = await fetch(form.action, {
                        method: 'POST',
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                        body: new FormData(form),
                    });
                    const data = await res.json();
                    if (data.taken && data.taken.length) { markTaken(data.taken, true); }
                    if (!res.ok || !data.ok) { throw new Error(data.message || 'Could not send. Please try again.'); }

                    // Booked: these numbers are now kept for this customer. Update the page at once (no refresh needed).
                    const booked = sel.map((s) => s.label);
                    markTaken(sel.map((s) => s.key), true);
                    sel = []; save(); render();
                    if (data.request && data.key) {
                        localStorage.setItem(bookingsKey, JSON.stringify([{ id: data.request, key: data.key }, ...readBookings()].slice(0, 20)));
                    }
                    $('book-sheet').classList.add('hidden'); $('book-sheet').classList.remove('flex');
                    btn.disabled = false; btn.textContent = 'Send booking on WhatsApp';
                    $('booked-now').textContent = 'Booked: ' + booked.join(', ') + '. These numbers are kept for you. The shop will confirm on WhatsApp.';
                    $('booked-now').classList.remove('hidden');
                    show('bookings');
                    if (data.whatsapp) { setTimeout(() => { window.location.href = data.whatsapp; }, 600); }
                } catch (err) {
                    $('book-error').textContent = err.message;
                    $('book-error').classList.remove('hidden');
                    btn.disabled = false; btn.textContent = 'Send booking on WhatsApp';
                }
            });

            save(); render();
        }

        window.addEventListener('hashchange', () => show(location.hash.slice(1) || 'home'));
        show(location.hash.slice(1) || 'home', false);
    })();
</script>
</x-layouts.public>
