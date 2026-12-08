<div wire:poll.15s.visible>
    <x-page-header title="Customer requests" :subtitle="$newCount.' new · sent by customers from the shared stock link. Their tickets are kept for them until you Reserve or Decline.'">
        <x-slot name="actions">
            <x-share-stock-link />
            <a href="{{ route('reservations.index') }}" wire:navigate class="btn-secondary">Reservations</a>
        </x-slot>
    </x-page-header>

    @if ($replyUrl)
        <div class="mb-4 flex flex-col gap-3 rounded-xl border border-brand-200 bg-brand-50 p-4 text-sm text-brand-900 sm:flex-row sm:items-center">
            <x-icon name="check-circle" class="h-5 w-5" />
            <div class="flex-1">{{ $replyLabel }}</div>
            <a href="{{ $replyUrl }}" target="_blank" rel="noopener" class="btn bg-[#25D366] px-4 py-2 text-white hover:bg-[#1ebe5b]">Send on WhatsApp</a>
            <button type="button" wire:click="dismissReply" class="text-xs text-brand-700 hover:underline">Close</button>
        </div>
    @endif

    <div class="mb-4 flex flex-wrap gap-1">
        @foreach (array_merge($statuses, ['all']) as $s)
            @php $value = is_string($s) ? $s : $s->value; @endphp
            <button type="button" wire:click="$set('status', '{{ $value }}')"
                    @class(['rounded-full border px-3 py-1.5 text-sm font-semibold',
                        'border-brand-600 bg-brand-600 text-white' => $status === $value,
                        'border-slate-200 bg-white text-slate-600 hover:border-slate-400' => $status !== $value])>
                {{ is_string($s) ? 'All' : $s->label() }}
            </button>
        @endforeach
    </div>

    <div class="space-y-3">
        @forelse ($requests as $r)
            @php
                $isNew = $r->status === \App\Enums\CustomerRequestStatus::New;
                $taken = $availability[$r->id] ?? [];
            @endphp
            <div wire:key="req-{{ $r->id }}" class="card p-4 sm:p-5">
                <div class="flex flex-col gap-4 lg:flex-row lg:items-start">
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="text-base font-semibold text-slate-900">{{ $r->name }}</span>
                            <a href="https://wa.me/91{{ $r->phone }}" target="_blank" rel="noopener" class="font-mono text-sm text-brand-700 hover:underline">{{ $r->formattedPhone() }}</a>
                            <x-badge :color="$r->status->color()">{{ $r->status->label() }}</x-badge>
                        </div>
                        <div class="mt-1 text-sm text-slate-500">
                            {{ $r->draw->lottery->name }} · {{ $r->draw->draw_number }} · draw {{ $r->draw->draw_date->format('D d M') }}
                            · sent {{ $r->created_at->diffForHumans() }}
                            @if ($r->handler) · {{ strtolower($r->status->label()) }} by {{ $r->handler->name }} @endif
                        </div>

                        <div class="mt-3 flex flex-wrap gap-2">
                            @foreach ($r->items as $line)
                                @php
                                    $label = $line['tickets'] === 1 ? $line['series'][0].' '.$line['number'] : $line['set_type'].' '.$line['number'];
                                    $gone = in_array($label, $taken, true);
                                @endphp
                                <span @class(['inline-flex items-center gap-1.5 rounded-lg border px-2 py-1 text-xs',
                                    'border-slate-200 bg-slate-50' => ! $gone,
                                    'border-red-200 bg-red-50 text-red-700 line-through' => $gone])>
                                    <span class="font-mono text-sm font-bold">{{ $line['number'] }}</span>
                                    <span class="{{ $gone ? '' : 'text-slate-500' }}">{{ $line['tickets'] === 1 ? $line['series'][0] : $line['set_type'].' · '.$line['tickets'] }}</span>
                                </span>
                            @endforeach
                        </div>
                        @php($photos = $r->photoUrls())
                        @if ($photos)
                            <div class="mt-3 flex gap-2 overflow-x-auto">
                                @foreach ($photos as $url)
                                    <a href="{{ $url }}" target="_blank" rel="noopener" class="shrink-0" title="Open the ticket photo">
                                        <img src="{{ $url }}" alt="Ticket photo" loading="lazy" class="h-16 w-24 rounded-lg object-cover ring-1 ring-slate-200">
                                    </a>
                                @endforeach
                            </div>
                        @endif
                        @if ($isNew && $taken)
                            <p class="mt-2 text-xs text-red-600">Already taken: {{ implode(', ', $taken) }}. Decline, or reserve after the customer picks again.</p>
                        @endif
                        @if ($r->staff_note)
                            <p class="mt-2 text-sm italic text-slate-500">"{{ $r->staff_note }}"</p>
                        @endif
                    </div>

                    <div class="flex flex-row items-center justify-between gap-4 lg:flex-col lg:items-end">
                        <div class="text-right">
                            <div class="text-xl font-bold text-slate-900">{{ inr($r->total_amount) }}</div>
                            <div class="text-xs text-slate-500">{{ $r->ticket_count }} ticket(s) · pay at shop</div>
                        </div>
                        @if ($isNew)
                            <div class="flex flex-wrap justify-end gap-2">
                                <button type="button" wire:click="reserve({{ $r->id }})" wire:loading.attr="disabled" @disabled($taken) class="btn-primary px-3 py-2 text-sm">Reserve</button>
                                <button type="button" wire:click="openDecline({{ $r->id }})" class="btn-secondary px-3 py-2 text-sm text-red-600">Decline</button>
                            </div>
                        @elseif ($r->reservation)
                            <a href="{{ route('reservations.index', ['status' => 'all', 'highlight' => $r->reservation_id]) }}" wire:navigate class="text-sm font-medium text-brand-700 hover:underline">Reservation #{{ $r->reservation_id }} ({{ strtolower($r->reservation->status->label()) }})</a>
                        @endif
                    </div>
                </div>
            </div>
        @empty
            <div class="card p-10 text-center text-slate-500">No requests here. Share the stock list with customers on WhatsApp to receive requests.</div>
        @endforelse
    </div>

    <div class="mt-4">{{ $requests->links() }}</div>

    @if ($declineId)
        <x-sheet title="Decline request" close="$set('declineId', null)" submit="decline" maxWidth="sm:max-w-md">
            <label class="form-label" for="declineNote">Reason for the customer (optional)</label>
            <input id="declineNote" type="text" wire:model="declineNote" class="form-input" placeholder="Those numbers were just sold">
            <x-input-error :messages="$errors->get('declineNote')" class="mt-1" />
            <x-slot:footer>
                <button type="button" wire:click="$set('declineId', null)" class="btn-secondary">Back</button>
                <button type="submit" class="btn-danger">Decline</button>
            </x-slot:footer>
        </x-sheet>
    @endif
</div>
