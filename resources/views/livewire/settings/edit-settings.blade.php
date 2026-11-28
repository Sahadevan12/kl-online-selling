<div class="mx-auto max-w-4xl">
    <x-page-header title="Shop settings" subtitle="Shown on receipts and used for the counter rules." />

    <form wire:submit="save" class="space-y-6">
        {{-- Shop details --}}
        <section class="card p-5 sm:p-6">
            <h3 class="text-base font-semibold text-slate-900">Shop details</h3>
            <p class="mb-5 text-sm text-slate-500">Printed at the top of every receipt.</p>

            <div class="grid gap-5 sm:grid-cols-2">
                <div class="sm:col-span-2">
                    <label class="form-label" for="shop_name">Shop name</label>
                    <input id="shop_name" type="text" wire:model="shop_name" class="form-input">
                    <x-input-error :messages="$errors->get('shop_name')" class="mt-1" />
                </div>
                <div>
                    <label class="form-label" for="agency_number">Agency number</label>
                    <input id="agency_number" type="text" wire:model="agency_number" class="form-input" placeholder="e.g. K-12345">
                    <x-input-error :messages="$errors->get('agency_number')" class="mt-1" />
                </div>
                <div>
                    <label class="form-label" for="phone">Shop phone</label>
                    <input id="phone" type="tel" wire:model="phone" class="form-input" placeholder="0471 2XXXXXX">
                    <x-input-error :messages="$errors->get('phone')" class="mt-1" />
                </div>
                <div class="sm:col-span-2">
                    <label class="form-label" for="address">Address</label>
                    <textarea id="address" rows="2" wire:model="address" class="form-input"></textarea>
                    <x-input-error :messages="$errors->get('address')" class="mt-1" />
                </div>
            </div>
        </section>

        {{-- UPI --}}
        <section class="card p-5 sm:p-6">
            <h3 class="text-base font-semibold text-slate-900">UPI payments at the counter</h3>
            <p class="mb-5 text-sm text-slate-500">Used to show a QR code for the exact bill amount. The customer scans it at the counter; staff confirm with the UTR number.</p>

            <div class="grid gap-5 sm:grid-cols-2">
                <div>
                    <label class="form-label" for="upi_id">UPI ID (VPA)</label>
                    <input id="upi_id" type="text" wire:model="upi_id" class="form-input" placeholder="shopname@okaxis">
                    <x-input-error :messages="$errors->get('upi_id')" class="mt-1" />
                </div>
                <div>
                    <label class="form-label" for="upi_payee_name">Payee name</label>
                    <input id="upi_payee_name" type="text" wire:model="upi_payee_name" class="form-input" placeholder="As registered with the bank">
                    <x-input-error :messages="$errors->get('upi_payee_name')" class="mt-1" />
                </div>
            </div>
        </section>

        {{-- Counter rules --}}
        <section class="card p-5 sm:p-6">
            <h3 class="text-base font-semibold text-slate-900">Counter rules</h3>
            <p class="mb-5 text-sm text-slate-500">How long tickets stay held for one staff member before they go back to stock.</p>

            <div class="grid gap-5 sm:grid-cols-2">
                <div>
                    <label class="form-label" for="hold_minutes">Hold time while selling (minutes)</label>
                    <input id="hold_minutes" type="number" min="1" max="60" wire:model="hold_minutes" class="form-input">
                    <p class="form-hint">Tickets picked on the sell screen are released after this long.</p>
                    <x-input-error :messages="$errors->get('hold_minutes')" class="mt-1" />
                </div>
                <div>
                    <label class="form-label" for="reservation_hours">Phone reservation time (hours)</label>
                    <input id="reservation_hours" type="number" min="1" max="72" wire:model="reservation_hours" class="form-input">
                    <p class="form-hint">Reserved tickets are released if the customer doesn't come in by then.</p>
                    <x-input-error :messages="$errors->get('reservation_hours')" class="mt-1" />
                </div>
            </div>

            <div class="mt-5 flex items-start gap-3 rounded-lg bg-slate-50 p-4 text-sm text-slate-600">
                <x-icon name="warning" class="mt-0.5 h-5 w-5 text-amber-500" />
                <div>
                    Selling price is always the printed face value of the lottery and can't be changed at the counter.
                    Sales stop automatically at each draw's sale close time.
                </div>
            </div>
        </section>

        {{-- Customer stock link --}}
        <section class="card p-5 sm:p-6">
            <h3 class="text-base font-semibold text-slate-900">Customer link: available tickets</h3>
            <p class="mb-5 text-sm text-slate-500">
                A view-only page with the numbers still in stock, for staff to share on WhatsApp.
                Customers can't buy or book on it; they come to the shop (or call to reserve).
            </p>

            <label class="flex items-center gap-2 text-sm text-slate-700">
                <input type="checkbox" wire:model="public_stock_enabled" class="rounded border-slate-300 text-brand-600 focus:ring-brand-500">
                Turn on the customer link
            </label>

            @if ($publicStockUrl)
                <div class="mt-4 rounded-lg bg-slate-50 p-4" x-data="{ copied: false }">
                    <div class="text-xs font-semibold uppercase text-slate-500">Link</div>
                    <div class="mt-1 break-all font-mono text-sm text-slate-800">{{ $publicStockUrl }}</div>
                    <div class="mt-3 flex flex-wrap gap-2">
                        <a href="{{ $publicStockUrl }}" target="_blank" rel="noopener" class="btn-secondary px-3 py-1.5 text-xs">Open</a>
                        <button type="button" class="btn-secondary px-3 py-1.5 text-xs"
                                x-on:click="navigator.clipboard.writeText(@js($publicStockUrl)); copied = true; setTimeout(() => copied = false, 2000)"
                                x-text="copied ? 'Copied' : 'Copy link'"></button>
                        <button type="button" wire:click="regeneratePublicStockLink" wire:confirm="Make a new link? Links already sent to customers will stop working." class="btn-secondary px-3 py-1.5 text-xs text-red-600">Reset link</button>
                    </div>
                    <p class="form-hint mt-2">Customers must be able to reach this address. On the shop's local network only, it works only for phones on the same Wi-Fi.</p>
                </div>
            @elseif ($public_stock_enabled)
                <p class="form-hint mt-3">Save settings to create the link.</p>
            @endif
        </section>

        {{-- Receipt --}}
        <section class="card p-5 sm:p-6">
            <h3 class="text-base font-semibold text-slate-900">Receipt</h3>
            <div class="mt-4">
                <label class="form-label" for="receipt_footer">Footer text</label>
                <textarea id="receipt_footer" rows="3" wire:model="receipt_footer" class="form-input"></textarea>
                <x-input-error :messages="$errors->get('receipt_footer')" class="mt-1" />
            </div>
        </section>

        <div class="sticky bottom-0 -mx-4 flex justify-end border-t border-slate-200 bg-slate-100/95 px-4 py-3 backdrop-blur sm:mx-0 sm:rounded-xl sm:border">
            <button type="submit" class="btn-primary" wire:loading.attr="disabled">
                <span wire:loading.remove wire:target="save">Save settings</span>
                <span wire:loading wire:target="save">Saving…</span>
            </button>
        </div>
    </form>
</div>
