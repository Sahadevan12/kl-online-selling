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

        {{-- What this shop sells --}}
        <section class="card p-5 sm:p-6">
            <h3 class="text-base font-semibold text-slate-900">What this shop sells</h3>
            <p class="mb-5 text-sm text-slate-500">Only these lotteries show on the stock, sell, draw and customer pages. Past sales are kept.</p>

            <div class="grid gap-3 sm:grid-cols-3">
                @foreach (\App\Support\ShopLotteries::OPTIONS as $value => $label)
                    <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-slate-200 p-4 has-[:checked]:border-brand-500 has-[:checked]:bg-brand-50">
                        <input type="radio" name="sells" value="{{ $value }}" wire:model="sells" class="mt-0.5 border-slate-300 text-brand-600 focus:ring-brand-500">
                        <span>
                            <span class="block font-semibold text-slate-900">{{ $label }}</span>
                            <span class="block text-xs text-slate-500">{{ ['all' => 'Every Kerala lottery', 'weekly' => 'Bhagyathara to Samrudhi, Monday to Sunday', 'bumper' => 'Christmas, Summer, Vishu, Monsoon, Onam, Pooja'][$value] }}</span>
                        </span>
                    </label>
                @endforeach
            </div>
            <x-input-error :messages="$errors->get('sells')" class="mt-2" />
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

        {{-- Customer page details --}}
        <section class="card p-5 sm:p-6">
            <h3 class="text-base font-semibold text-slate-900">Customer page</h3>
            <p class="mb-5 text-sm text-slate-500">Shown at the top of the link customers open from WhatsApp.</p>

            <div class="mb-5 flex flex-wrap items-center gap-4">
                <div class="flex h-20 w-20 items-center justify-center overflow-hidden rounded-2xl border border-slate-200 bg-white">
                    @if ($logo)
                        <img src="{{ $logo->temporaryUrl() }}" alt="New logo" class="h-full w-full object-contain">
                    @elseif ($logo_path)
                        <img src="{{ asset($logo_path) }}" alt="Shop logo" class="h-full w-full object-contain">
                    @else
                        <x-application-logo class="h-10 w-10 text-slate-300" />
                    @endif
                </div>
                <div class="space-y-2">
                    <input type="file" wire:model="logo" accept="image/png,image/jpeg,image/webp" class="block text-sm text-slate-600 file:mr-3 file:rounded-lg file:border-0 file:bg-brand-50 file:px-3 file:py-1.5 file:text-sm file:font-semibold file:text-brand-700">
                    <div class="flex gap-2">
                        @if ($logo)
                            <button type="button" wire:click="saveLogo" class="btn-primary px-3 py-1.5 text-xs">Save logo</button>
                        @endif
                        @if ($logo_path)
                            <button type="button" wire:click="removeLogo" wire:confirm="Remove the logo?" class="btn-secondary px-3 py-1.5 text-xs text-red-600">Remove</button>
                        @endif
                    </div>
                    <p class="form-hint">Square PNG/JPG, up to 1 MB.</p>
                    <x-input-error :messages="$errors->get('logo')" />
                </div>
            </div>

            <div class="mb-6 rounded-xl border border-slate-200 p-4">
                <div class="form-label">Banner (top of the customer page)</div>
                <div class="mb-3 aspect-[20/7] w-full max-w-lg overflow-hidden rounded-xl bg-slate-100">
                    @if ($banner)
                        <img src="{{ $banner->temporaryUrl() }}" alt="New banner" class="h-full w-full object-cover">
                    @elseif ($banner_path)
                        <img src="{{ asset($banner_path) }}" alt="Banner" class="h-full w-full object-cover">
                    @else
                        <div class="flex h-full items-center justify-center text-sm text-slate-400">No banner yet: a built-in design is shown</div>
                    @endif
                </div>
                <input type="file" wire:model="banner" accept="image/png,image/jpeg,image/webp" class="block text-sm text-slate-600 file:mr-3 file:rounded-lg file:border-0 file:bg-brand-50 file:px-3 file:py-1.5 file:text-sm file:font-semibold file:text-brand-700">
                <div class="mt-2 flex gap-2">
                    @if ($banner)
                        <button type="button" wire:click="saveBanner" class="btn-primary px-3 py-1.5 text-xs">Save banner</button>
                    @endif
                    @if ($banner_path)
                        <button type="button" wire:click="removeBanner" wire:confirm="Remove the banner?" class="btn-secondary px-3 py-1.5 text-xs text-red-600">Remove</button>
                    @endif
                </div>
                <p class="form-hint mt-1">Wide image, about 2000 × 700 px, up to 3 MB. Tickets are sold only at the shop, so avoid wording like "buy online".</p>
                <x-input-error :messages="$errors->get('banner')" />
            </div>

            <div class="grid gap-5 sm:grid-cols-2">
                <div>
                    <label class="form-label" for="shop_whatsapp">Shop WhatsApp number</label>
                    <div class="flex">
                        <span class="inline-flex items-center rounded-l-lg border border-r-0 border-slate-300 bg-slate-50 px-3 text-sm text-slate-500">+91</span>
                        <input id="shop_whatsapp" type="tel" inputmode="numeric" maxlength="10" wire:model="shop_whatsapp" class="form-input rounded-l-none font-mono" placeholder="9876543210">
                    </div>
                    <p class="form-hint">Customers' "Book on WhatsApp" messages go to this number.</p>
                    <x-input-error :messages="$errors->get('shop_whatsapp')" class="mt-1" />
                </div>
                <div>
                    <label class="form-label" for="shop_email">Email</label>
                    <input id="shop_email" type="email" wire:model="shop_email" class="form-input" placeholder="shop@example.com">
                    <x-input-error :messages="$errors->get('shop_email')" class="mt-1" />
                </div>
                <div class="sm:col-span-2">
                    <label class="form-label" for="shop_website">Website</label>
                    <input id="shop_website" type="url" wire:model="shop_website" class="form-input" placeholder="https://www.example.in">
                    <x-input-error :messages="$errors->get('shop_website')" class="mt-1" />
                </div>
                <div class="sm:col-span-2">
                    <label class="form-label" for="about_text">About us</label>
                    <textarea id="about_text" rows="2" wire:model="about_text" class="form-input"></textarea>
                    <x-input-error :messages="$errors->get('about_text')" class="mt-1" />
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
