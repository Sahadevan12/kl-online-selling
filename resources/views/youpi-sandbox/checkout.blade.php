<x-layouts.public title="YouPI sandbox checkout">
    <div class="mx-auto max-w-md px-4 py-5">
        <div class="mb-3 rounded-lg border border-violet-200 bg-violet-50 px-3 py-2 text-center text-xs font-semibold text-violet-800">
            SANDBOX · test only · no real money
        </div>

        <div class="card p-5 text-center">
            <div class="text-sm text-slate-500">Pay {{ setting('shop_name') }}</div>
            <div class="mt-1 text-3xl font-bold text-slate-900">{{ inr($session->amount) }}</div>
            <div class="mx-auto mt-4 inline-block rounded-xl border border-slate-200 bg-white p-2">
                {!! SimpleSoftwareIO\QrCode\Facades\QrCode::format('svg')->size(170)->margin(1)->generate($upi) !!}
            </div>
            <div class="mt-2 font-mono text-xs text-slate-400">{{ $session->order_id }}</div>
            <div class="mt-3">
                <x-badge :color="$session->status->color()">{{ $session->status->label() }}</x-badge>
                @if ($session->utr)<span class="ms-1 font-mono text-xs text-slate-500">UTR {{ $session->utr }}</span>@endif
            </div>
        </div>

        @if (session('sandbox_result'))
            <div class="mt-3 rounded-lg bg-slate-900 px-3 py-2 text-xs text-white">{{ session('sandbox_result') }}</div>
        @endif

        <div class="card mt-3 p-4">
            <div class="mb-2 text-xs font-semibold uppercase text-slate-500">Pretend the customer…</div>
            <div class="grid grid-cols-2 gap-2">
                @foreach ([
                    'OBSERVED_SUCCESS' => ['Paid (bank SMS seen)', 'btn-primary'],
                    'WRONG_AMOUNT' => ['Paid wrong amount', 'btn-secondary'],
                    'FAILED' => ['Payment failed', 'btn-secondary'],
                    'EXPIRED' => ['QR expired', 'btn-secondary'],
                    'RECONCILED' => ['Later: reconciled', 'btn-secondary'],
                ] as $event => [$label, $class])
                    <form method="POST" action="{{ route('youpi.sandbox.simulate', $session->payment_id) }}">
                        @csrf
                        <input type="hidden" name="event" value="{{ $event }}">
                        <button type="submit" class="{{ $class }} w-full px-2 py-2 text-xs">{{ $label }}</button>
                    </form>
                @endforeach
            </div>
            <p class="mt-3 text-[11px] leading-relaxed text-slate-500">
                Each button sends a signed webhook to LuckyDesk, the same way the real YouPI does.
                The counter screen updates within a few seconds.
            </p>
        </div>
    </div>
</x-layouts.public>
