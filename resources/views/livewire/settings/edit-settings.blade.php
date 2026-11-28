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
