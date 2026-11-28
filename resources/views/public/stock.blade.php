<x-layouts.public :title="'Available tickets · '.$shop['name']">
    <div class="mx-auto max-w-3xl px-4 pb-40">
        {{-- Shop header --}}
        <header class="py-6 text-center">
            <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-xl bg-slate-900">
                <x-application-logo class="h-8 w-8 text-accent-400" />
            </div>
            <h1 class="mt-3 text-xl font-bold text-slate-900">{{ $shop['name'] }}</h1>
            @if ($shop['agency'])<div class="text-sm text-slate-600">Authorised Kerala State Lottery agent · {{ $shop['agency'] }}</div>@endif
            @if ($shop['address'])<div class="text-sm text-slate-500">{{ $shop['address'] }}</div>@endif
            @if ($shop['phone'])
                <a href="tel:{{ preg_replace('/[^0-9+]/', '', $shop['phone']) }}" class="btn-secondary mt-4">
                    <x-icon name="phone" class="h-4 w-4" /> Call {{ $shop['phone'] }}
                </a>
            @endif
        </header>

        @if ($sent = session('request_sent'))
            <div id="request-sent" data-draw="{{ $sent['draw'] }}" class="mb-5 rounded-xl border border-brand-200 bg-brand-50 p-5 text-brand-900">
                <div class="flex items-center gap-2 text-lg font-bold"><x-icon name="check-circle" class="h-6 w-6" /> Request sent</div>
                <p class="mt-1 text-sm">
                    Thank you {{ $sent['name'] }}. The shop has your request for {{ $sent['tickets'] }} ticket(s) and will confirm on WhatsApp.
                    Once confirmed, the tickets are kept for you for up to {{ $shop['hours'] }} hours. Pay and collect them at the shop.
                </p>
            </div>
        @endif

        <div class="mb-5 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
            <span class="font-semibold">How it works:</span>
            tap the numbers you like and send a request with your name and WhatsApp number. The shop confirms on WhatsApp.
            <span class="font-semibold">Payment and collection at the shop only</span>, at the printed price. There is no online payment.
        </div>

        @if (! $draw)
            <div class="card p-10 text-center text-slate-500">No draws are on sale right now. Please check again later.</div>
        @else
            {{-- Draw chips --}}
            <div class="no-scrollbar mb-4 flex gap-2 overflow-x-auto pb-1">
                @foreach ($draws as $d)
                    <a href="{{ route('public.stock', ['token' => $token, 'draw' => $d->id]) }}"
                       @class(['shrink-0 rounded-xl border px-4 py-2 text-left',
                           'border-brand-600 bg-brand-600 text-white' => $d->id === $draw->id,
                           'border-slate-200 bg-white text-slate-700' => $d->id !== $draw->id])>
                        <div class="text-sm font-semibold">{{ $d->lottery->name }}</div>
                        <div @class(['text-xs', 'text-brand-100' => $d->id === $draw->id, 'text-slate-500' => $d->id !== $draw->id])>{{ $d->draw_number }} · {{ $d->draw_date->format('D d M') }}</div>
                    </a>
                @endforeach
            </div>

            <div class="card mb-4 overflow-hidden">
                <div class="flex flex-wrap items-baseline justify-between gap-2 p-4">
                    <div>
                        <div class="text-lg font-bold text-slate-900">{{ $draw->lottery->name }} {{ $draw->draw_number }}</div>
                        <div class="text-sm text-slate-500">Draw {{ $draw->draw_date->format('l, d M Y') }} · {{ inr($draw->face_price, true, 0) }} per ticket</div>
                    </div>
                    <div class="text-sm sm:text-right">
                        <div class="font-semibold text-slate-900">{{ number_format($available) }} tickets available</div>
                        <div class="text-slate-500">Sales close {{ $draw->sale_close_at->format('h:i A, d M') }}</div>
                    </div>
                </div>

                {{-- Category tabs --}}
                <div class="no-scrollbar flex overflow-x-auto border-y border-slate-200 px-2">
                    @foreach ($types as $t)
                        @php $count = $t->isSingle() ? 1 : count($t->seriesFor($draw->lottery)); @endphp
                        <a href="{{ route('public.stock', array_filter(['token' => $token, 'draw' => $draw->id, 'type' => $t->id, 'q' => $search ?: null])) }}"
                           @class(['-mb-px shrink-0 border-b-2 px-4 py-3 text-sm font-semibold',
                               'border-brand-600 text-brand-700' => $type?->id === $t->id,
                               'border-transparent text-slate-500' => $type?->id !== $t->id])>
                            {{ $t->name }}
                            <span class="ms-1 text-xs font-normal text-slate-400">{{ inr($count * (float) $draw->face_price, true, 0) }}</span>
                        </a>
                    @endforeach
                </div>

                <form method="GET" action="{{ route('public.stock', ['token' => $token]) }}" class="flex gap-2 p-4">
                    <input type="hidden" name="draw" value="{{ $draw->id }}">
                    <input type="hidden" name="type" value="{{ $type?->id }}">
                    <input type="search" name="q" value="{{ $search }}" inputmode="numeric" maxlength="6"
                           placeholder="Your lucky number or last digits" class="form-input font-mono tracking-wider">
                    <button type="submit" class="btn-secondary">Search</button>
                </form>
                @if ($typeSeries)
                    <p class="-mt-2 px-4 pb-3 text-xs text-slate-500">{{ $type->name }} = the same number in {{ implode(', ', $typeSeries) }}.</p>
                @endif
            </div>

            {{-- Cards --}}
            @if (! $cards || $cards->isEmpty())
                <div class="card p-8 text-center text-slate-500">
                    {{ $search !== '' ? 'Nothing available ending with '.$search.' in '.$type?->name.'.' : 'Nothing left in '.$type?->name.' for this draw.' }}
                </div>
            @else
                <div class="grid grid-cols-2 gap-2 sm:grid-cols-3" id="cards">
                    @foreach ($cards as $c)
                        @php
                            $isSingle = $type->isSingle();
                            $tickets = $isSingle ? 1 : count($typeSeries);
                            $key = $type->id.':'.$c->number.($isSingle ? ':'.$c->series : '');
                            $label = $isSingle ? $c->series.' '.$c->number : $type->name.' '.$c->number;
                        @endphp
                        <button type="button" class="ticket-card rounded-xl border border-brand-200 bg-white p-3 text-left transition hover:border-brand-400"
                                data-key="{{ $key }}" data-type="{{ $type->id }}" data-number="{{ $c->number }}"
                                data-series="{{ $isSingle ? $c->series : '' }}" data-tickets="{{ $tickets }}" data-label="{{ $label }}">
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-mono text-lg font-bold tracking-wider text-slate-900">{{ $c->number }}</span>
                                <span class="check hidden h-6 w-6 items-center justify-center rounded-full bg-sky-600 text-white"><x-icon name="check-circle" class="h-4 w-4" /></span>
                            </div>
                            <div class="mt-1 text-xs text-slate-500">
                                {{ $isSingle ? 'Series '.$c->series : $type->name.' · '.$tickets.' tickets' }}
                                · {{ inr($tickets * (float) $draw->face_price, true, 0) }}
                            </div>
                        </button>
                    @endforeach
                </div>

                @if ($cards->hasPages())
                    <div class="mt-4">{{ $cards->links() }}</div>
                @endif
            @endif

            {{-- Request form --}}
            <form id="request" method="POST" action="{{ route('public.stock.request', ['token' => $token]) }}" class="card mt-8 p-5">
                @csrf
                <h2 class="text-lg font-bold text-slate-900">Send a request to the shop</h2>
                <p class="mb-4 text-sm text-slate-500">Nothing is booked or paid now. The shop confirms on WhatsApp; you pay and collect at the counter.</p>

                <div id="selected-list" class="mb-4 space-y-2"></div>
                <p id="selected-empty" class="mb-4 rounded-lg bg-slate-50 p-3 text-sm text-slate-500">Tap tickets above to add them (up to {{ $maxItems }} items).</p>

                @if ($errors->any())
                    <div class="mb-4 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800">
                        @foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach
                    </div>
                @endif

                <div class="grid gap-3 sm:grid-cols-2">
                    <div>
                        <label class="form-label" for="name">Your name</label>
                        <input id="name" name="name" type="text" required maxlength="100" value="{{ old('name') }}" class="form-input" autocomplete="name">
                    </div>
                    <div>
                        <label class="form-label" for="phone">WhatsApp number</label>
                        <div class="flex">
                            <span class="inline-flex items-center rounded-l-lg border border-r-0 border-slate-300 bg-slate-50 px-3 text-sm text-slate-500">+91</span>
                            <input id="phone" name="phone" type="tel" inputmode="numeric" required maxlength="14" value="{{ old('phone') }}" class="form-input rounded-l-none font-mono" autocomplete="tel-national" placeholder="98470 12345">
                        </div>
                    </div>
                </div>
                <div aria-hidden="true" style="position:absolute;left:-9999px;top:-9999px;">
                    <label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label>
                </div>
                <input type="hidden" name="draw" value="{{ $draw->id }}">
                <input type="hidden" name="items" id="items-input" value="{{ old('items') }}">

                <button type="submit" id="submit-request" class="btn-primary mt-5 w-full py-3 text-base">Send request</button>
                <p class="mt-2 text-center text-xs text-slate-400">By sending, you agree the shop may contact you on this WhatsApp number about this request.</p>
            </form>

            {{-- Sticky selection bar --}}
            <div id="selection-bar" class="fixed inset-x-0 bottom-0 z-30 hidden border-t border-slate-200 bg-white/95 px-4 py-3 backdrop-blur">
                <div class="mx-auto flex max-w-3xl items-center gap-3">
                    <span id="bar-count" class="flex h-10 min-w-10 items-center justify-center rounded-full bg-sky-600 px-2 text-sm font-bold text-white">0</span>
                    <div class="flex-1">
                        <div id="bar-total" class="text-lg font-bold text-slate-900">₹0</div>
                        <div class="text-xs text-slate-500">pay at the shop</div>
                    </div>
                    <a href="#request" class="btn-primary px-5 py-3">Next: your details</a>
                </div>
            </div>

            <script>
                (() => {
                    const price = {{ (float) $draw->face_price }};
                    const max = {{ $maxItems }};
                    const storeKey = 'ld-sel-{{ $token }}-{{ $draw->id }}';
                    const fmt = new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR', maximumFractionDigits: 0 });
                    const sent = document.getElementById('request-sent');
                    let sel = [];
                    try { sel = JSON.parse(localStorage.getItem(storeKey) || '[]'); } catch (e) { sel = []; }
                    if (sent && sent.dataset.draw === '{{ $draw->id }}') { sel = []; }

                    const save = () => localStorage.setItem(storeKey, JSON.stringify(sel));
                    const has = (key) => sel.some((s) => s.key === key);

                    function render() {
                        document.querySelectorAll('.ticket-card').forEach((card) => {
                            const on = has(card.dataset.key);
                            card.classList.toggle('ring-2', on);
                            card.classList.toggle('ring-sky-500', on);
                            card.classList.toggle('bg-sky-50', on);
                            card.querySelector('.check').classList.toggle('hidden', !on);
                            card.querySelector('.check').classList.toggle('flex', on);
                        });

                        const tickets = sel.reduce((n, s) => n + s.tickets, 0);
                        document.getElementById('bar-count').textContent = sel.length;
                        document.getElementById('bar-total').textContent = fmt.format(tickets * price) + ' · ' + tickets + ' ticket(s)';
                        document.getElementById('selection-bar').classList.toggle('hidden', sel.length === 0);
                        document.getElementById('selected-empty').classList.toggle('hidden', sel.length > 0);
                        document.getElementById('submit-request').disabled = sel.length === 0;

                        const list = document.getElementById('selected-list');
                        list.replaceChildren(...sel.map((s) => {
                            const row = document.createElement('div');
                            row.className = 'flex items-center justify-between rounded-lg border border-slate-200 px-3 py-2 text-sm';
                            const label = document.createElement('span');
                            label.className = 'font-mono font-semibold';
                            label.textContent = s.label + '  ·  ' + fmt.format(s.tickets * price);
                            const remove = document.createElement('button');
                            remove.type = 'button';
                            remove.className = 'text-xs font-medium text-red-600';
                            remove.textContent = 'Remove';
                            remove.addEventListener('click', () => { sel = sel.filter((x) => x.key !== s.key); save(); render(); });
                            row.append(label, remove);
                            return row;
                        }));

                        document.getElementById('items-input').value = JSON.stringify(sel.map((s) => ({ set_type_id: s.type, number: s.number, series: s.series || null })));
                    }

                    document.querySelectorAll('.ticket-card').forEach((card) => card.addEventListener('click', () => {
                        const key = card.dataset.key;
                        if (has(key)) {
                            sel = sel.filter((s) => s.key !== key);
                        } else {
                            if (sel.length >= max) { alert('You can request up to ' + max + ' items at a time.'); return; }
                            sel.push({ key, type: Number(card.dataset.type), number: card.dataset.number, series: card.dataset.series, tickets: Number(card.dataset.tickets), label: card.dataset.label });
                        }
                        save(); render();
                    }));

                    save(); render();
                })();
            </script>
        @endif

        <p class="mt-6 text-center text-xs text-slate-400">Updated {{ now()->format('h:i A, d M') }}. Numbers can sell at the counter at any time; the shop confirms what is still available.</p>
    </div>
</x-layouts.public>
