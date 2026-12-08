<?php

namespace App\Http\Controllers;

use App\Enums\DrawStatus;
use App\Enums\LotteryCategory;
use App\Exceptions\BusinessRuleException;
use App\Exceptions\TicketsTakenException;
use App\Http\Requests\CustomerRequest as CustomerRules;
use App\Models\Draw;
use App\Models\SetType;
use App\Models\Ticket;
use App\Services\CustomerRequestService;
use App\Services\SettingsService;
use App\Services\TicketPhotoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Customer-facing stock link (shared by staff on WhatsApp).
 *
 *  GET  /stock-list/{token}          categories (Full set / Half set / Single / Bumper),
 *                                    lottery cards, available numbers
 *  POST /stock-list/{token}/request  "Book on WhatsApp": stores a request for staff, holds
 *                                    its tickets and returns a WhatsApp link to the shop
 *  GET  /stock-list/{token}/taken    which of the cards on screen were booked or sold since
 *
 * Counter-only rule: no payment here. A request holds nothing; staff reserve
 * it and the customer pays and collects at the shop.
 */
class PublicStockController extends Controller
{
    public const CATEGORIES = ['full', 'half', 'single', 'bumper'];

    public function show(Request $request, string $token, SettingsService $settings): View
    {
        $this->guard($token, $settings);

        $allDraws = $this->sellableDraws();
        $weekly = $allDraws->filter(fn (Draw $d) => $d->lottery->category === LotteryCategory::Weekly)->values();
        $bumper = $allDraws->filter(fn (Draw $d) => $d->lottery->category === LotteryCategory::Bumper)->values();
        $categories = $this->categories($weekly, $bumper);

        $cat = in_array($request->query('cat'), self::CATEGORIES, true) ? $request->query('cat') : null;
        if (! $cat || ! isset($categories[$cat])) {
            $cat = array_key_first($categories);
        }

        $draws = $cat === 'bumper' ? $bumper : $weekly;
        $draw = $draws->firstWhere('id', $request->integer('draw')) ?? $draws->first();
        $type = $draw ? $this->typeFor($cat, $draw, $request->integer('btype')) : null;
        $bumperTypes = $cat === 'bumper' && $draw ? $this->usableTypes($draw) : collect();

        $search = preg_replace('/\D/', '', (string) $request->query('q', ''));
        $cards = null;
        $typeSeries = [];

        if ($draw && $type) {
            $base = Ticket::query()->where('draw_id', $draw->id)->sellable()->whereNull('reservation_id');

            if ($search !== '') {
                strlen($search) >= 6 ? $base->where('number', substr($search, 0, 6)) : $base->where('number', 'like', "%{$search}");
            }

            if ($type->isSingle()) {
                $cards = $base->orderBy('number')->orderBy('series')->paginate(60, ['series', 'number'])->withQueryString();
            } else {
                $typeSeries = $type->seriesFor($draw->lottery);
                // Only numbers where EVERY series of the set is free.
                $cards = $base->whereIn('series', $typeSeries)
                    ->selectRaw('number, COUNT(*) AS free')
                    ->groupBy('number')
                    ->havingRaw('COUNT(*) = ?', [count($typeSeries)])
                    ->orderBy('number')
                    ->paginate(60)
                    ->withQueryString();
            }
        }

        // Real photos of the tickets on this page (taken once at stock entry).
        $photos = $draw && $cards && $cards->isNotEmpty()
            ? app(TicketPhotoService::class)->urlsFor($draw, $cards->pluck('number')->unique()->values()->all())
            : ['sets' => [], 'singles' => []];

        $prizes = $allDraws->pluck('lottery.first_prize')->filter()->unique()->values();

        return view('public.stock', [
            'token' => $token,
            'categories' => $categories,
            'cat' => $cat,
            'draws' => $draws,
            'draw' => $draw,
            'type' => $type,
            'bumperTypes' => $bumperTypes,
            'typeSeries' => $typeSeries,
            'cards' => $cards,
            'photos' => $photos,
            'search' => $search,
            'heroPrize' => $prizes->first(),
            'maxItems' => CustomerRequestService::MAX_ITEMS,
            'shop' => $this->shop($settings),
        ]);
    }

    public function submit(Request $request, string $token, SettingsService $settings, CustomerRequestService $requests): RedirectResponse|JsonResponse
    {
        $this->guard($token, $settings);

        // Bots fill every field; people don't see this one.
        if (filled($request->input('website'))) {
            return $request->expectsJson()
                ? response()->json(['ok' => true])
                : redirect()->route('public.stock', ['token' => $token]);
        }

        $request->merge(['phone' => CustomerRules::normalisePhone((string) $request->input('phone'))]);

        try {
            $data = $request->validate([
                'draw' => ['required', 'integer'],
                'name' => ['required', 'string', 'min:2', 'max:100'],
                'phone' => ['required', 'regex:/^[6-9]\d{9}$/'],
                'items' => ['required', 'json'],
            ], [
                'phone.regex' => 'Enter your 10-digit WhatsApp number.',
                'items.required' => 'Select at least one ticket.',
            ]);
        } catch (ValidationException $e) {
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => collect($e->errors())->flatten()->first()], 422);
            }
            throw $e;
        }

        $draw = $this->sellableDraws()->firstWhere('id', (int) $data['draw']);

        try {
            if (! $draw) {
                throw new BusinessRuleException('Sales for this draw are closed.');
            }
            $items = json_decode($data['items'], true);
            $customerRequest = $requests->submit($draw, trim($data['name']), $data['phone'], is_array($items) ? array_values($items) : [], $request->ip());
        } catch (BusinessRuleException $e) {
            return $request->expectsJson()
                ? response()->json(['ok' => false, 'message' => $e->getMessage(), 'taken' => $e instanceof TicketsTakenException ? $e->keys : []], 422)
                : back()->withErrors(['items' => $e->getMessage()])->withInput();
        }

        $whatsapp = $this->shopWhatsappUrl($customerRequest, $draw, $settings);
        $sent = ['id' => $customerRequest->id, 'name' => $customerRequest->name, 'tickets' => $customerRequest->ticket_count, 'draw' => $draw->id, 'whatsapp' => $whatsapp];

        if ($request->expectsJson()) {
            session()->flash('request_sent', $sent);

            return response()->json(['ok' => true, 'whatsapp' => $whatsapp, 'request' => $customerRequest->id, 'key' => $customerRequest->lookup_key, 'tickets' => $customerRequest->ticket_count]);
        }

        return redirect()
            ->route('public.stock', ['token' => $token, 'draw' => $draw->id])
            ->with('request_sent', $sent);
    }

    /**
     * Live check for the customer page: of the cards it shows (keys
     * "type:number" or "type:number:series"), which are no longer free.
     */
    public function taken(Request $request, string $token, SettingsService $settings): JsonResponse
    {
        $this->guard($token, $settings);

        $keys = collect(explode(',', (string) $request->query('k', '')))
            ->filter(fn ($k) => preg_match('/^\d+:\d{6}(:[A-Z]{1,3})?$/', $k))
            ->unique()
            ->take(100)
            ->values();

        $draw = $this->sellableDraws()->firstWhere('id', $request->integer('draw'));
        if (! $draw) {
            return response()->json(['closed' => true, 'taken' => $keys]);
        }
        if ($keys->isEmpty()) {
            return response()->json(['taken' => []]);
        }

        $types = $this->usableTypes($draw)->keyBy('id');
        $free = Ticket::query()
            ->where('draw_id', $draw->id)
            ->whereIn('number', $keys->map(fn ($k) => explode(':', $k)[1])->unique()->values())
            ->sellable()
            ->whereNull('reservation_id')
            ->get(['series', 'number'])
            ->mapWithKeys(fn (Ticket $t) => [$t->series.'|'.$t->number => true]);

        $taken = $keys->reject(function (string $key) use ($types, $draw, $free) {
            [$typeId, $number, $series] = array_pad(explode(':', $key), 3, null);
            $type = $types->get((int) $typeId);
            if (! $type) {
                return true; // unknown type: leave the card alone
            }
            $list = $type->isSingle() ? [$series] : $type->seriesFor($draw->lottery);

            return collect($list)->every(fn ($s) => $s && $free->has($s.'|'.$number));
        })->values();

        return response()->json(['taken' => $taken]);
    }

    /**
     * "My Bookings": status of the requests this phone made. The page sends
     * id:key pairs it kept in localStorage; a wrong key returns nothing.
     */
    public function bookings(Request $request, string $token, SettingsService $settings): JsonResponse
    {
        $this->guard($token, $settings);

        $pairs = collect(explode(',', (string) $request->query('r', '')))
            ->map(fn ($p) => explode(':', $p, 2))
            ->filter(fn ($p) => count($p) === 2 && ctype_digit($p[0]) && preg_match('/^[a-z0-9]{24}$/', $p[1]))
            ->mapWithKeys(fn ($p) => [(int) $p[0] => $p[1]])
            ->take(20);

        $found = $pairs->isEmpty() ? collect() : \App\Models\CustomerRequest::query()
            ->with(['draw.lottery', 'reservation'])
            ->whereIn('id', $pairs->keys())
            ->latest('id')
            ->get()
            ->filter(fn ($r) => $r->lookup_key && hash_equals($r->lookup_key, $pairs[$r->id]));

        return response()->json(['bookings' => $found->map->publicStatus()->values()]);
    }

    /** WhatsApp message from the customer to the shop with the booking details. */
    private function shopWhatsappUrl($customerRequest, Draw $draw, SettingsService $settings): ?string
    {
        $number = $settings->get('shop_whatsapp') ?: preg_replace('/\D/', '', (string) $settings->get('phone'));
        $number = substr(preg_replace('/\D/', '', (string) $number), -10);
        if (strlen($number) !== 10) {
            return null;
        }

        $lines = collect($customerRequest->items)->map(fn ($l) => '• '.($l['tickets'] === 1 ? "{$l['series'][0]} {$l['number']}" : "{$l['set_type']} {$l['number']} ({$l['tickets']} tickets)"))->implode("\n");

        $text = "Hi, I'd like to book these tickets (request #{$customerRequest->id}):\n"
            ."{$draw->lottery->name} {$draw->draw_number} · draw {$draw->draw_date->format('d M')}\n"
            .$lines."\n"
            .'Total: '.inr($customerRequest->total_amount).' ('.$customerRequest->ticket_count." tickets)\n"
            ."Name: {$customerRequest->name}\n"
            ."I'll pay and collect at the shop.";

        return 'https://wa.me/91'.$number.'?text='.rawurlencode($text);
    }

    /**
     * Category cards with a starting price (face value × tickets in the set).
     *
     * @return array<string, array{label: string, price: string, hint: string}>
     */
    private function categories(Collection $weekly, Collection $bumper): array
    {
        $cards = [];

        if ($weekly->isNotEmpty()) {
            $sample = $weekly->sortBy(fn (Draw $d) => (float) $d->face_price)->first();
            foreach (['full' => 'Full Set', 'half' => 'Half Set', 'single' => 'Single'] as $key => $label) {
                $type = $this->typeFor($key, $sample);
                if (! $type) {
                    continue;
                }
                $count = $type->isSingle() ? 1 : count($type->seriesFor($sample->lottery));
                $cards[$key] = [
                    'label' => $label,
                    'price' => inr(bcmul((string) $sample->face_price, (string) $count, 2), true, 0),
                    'hint' => $type->isSingle()
                        ? 'One ticket in one series.'
                        : ($type->isFullSet() ? 'The same number in every series ('.$count.' tickets).' : 'The same number in '.$count.' series.'),
                ];
            }
        }

        if ($bumper->isNotEmpty()) {
            $min = $bumper->min(fn (Draw $d) => (float) $d->face_price);
            $cards['bumper'] = [
                'label' => 'Bumper',
                'price' => inr($min, true, 0).($bumper->count() > 1 || $bumper->contains(fn (Draw $d) => (float) $d->face_price > $min) ? '+' : ''),
                'hint' => 'Big-prize bumper draws. Single tickets or full sets.',
            ];
        }

        // Keep the order of the design: Full set, Half set, Bumper, Single.
        return collect(['full', 'half', 'bumper', 'single'])->filter(fn ($k) => isset($cards[$k]))->mapWithKeys(fn ($k) => [$k => $cards[$k]])->all();
    }

    /** The set type a category means for a draw (bumper: btype chooses single or set). */
    private function typeFor(string $cat, Draw $draw, int $bumperTypeId = 0): ?SetType
    {
        $types = $this->usableTypes($draw);

        return match ($cat) {
            'single' => $types->first(fn (SetType $t) => $t->isSingle()),
            'half' => $types->first(fn (SetType $t) => $t->isPartialSet()),
            'full' => $types->first(fn (SetType $t) => $t->isFullSet()),
            'bumper' => $types->firstWhere('id', $bumperTypeId) ?? $types->first(),
            default => null,
        };
    }

    /** @return Collection<int, SetType> */
    private function usableTypes(Draw $draw): Collection
    {
        return SetType::query()->active()->ordered()->forCategory($draw->lottery->category)->get()
            ->filter(fn (SetType $t) => $t->isSingle() || count($t->seriesFor($draw->lottery)) > 1)
            ->values();
    }

    /** @return array<string, string> */
    private function shop(SettingsService $settings): array
    {
        return [
            'name' => (string) $settings->get('shop_name'),
            'agency' => (string) $settings->get('agency_number'),
            'address' => (string) $settings->get('address'),
            'phone' => (string) $settings->get('phone'),
            'whatsapp' => (string) $settings->get('shop_whatsapp'),
            'email' => (string) $settings->get('shop_email'),
            'website' => (string) $settings->get('shop_website'),
            'about' => (string) $settings->get('about_text'),
            'logo' => $settings->get('logo_path') ? asset($settings->get('logo_path')) : '',
            'banner' => $settings->get('banner_path') ? asset($settings->get('banner_path')) : '',
            'hours' => (string) $settings->get('reservation_hours'),
        ];
    }

    private function guard(string $token, SettingsService $settings): void
    {
        $secret = (string) $settings->get('public_stock_token');

        abort_unless($settings->get('public_stock_enabled') && $secret !== '' && hash_equals($secret, $token), 404);
    }

    /** @return Collection<int, Draw> */
    private function sellableDraws(): Collection
    {
        return Draw::query()
            ->soldHere()
            ->with('lottery.setSeries')
            ->where('status', DrawStatus::OnSale->value)
            ->where('sale_close_at', '>', now())
            ->orderBy('sale_close_at')
            ->get();
    }
}
