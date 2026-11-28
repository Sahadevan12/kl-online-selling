<?php

namespace App\Http\Controllers;

use App\Enums\DrawStatus;
use App\Exceptions\BusinessRuleException;
use App\Http\Requests\CustomerRequest as CustomerRules;
use App\Models\Draw;
use App\Models\SetType;
use App\Models\Ticket;
use App\Services\CustomerRequestService;
use App\Services\SettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * Customer-facing stock link (shared by staff on WhatsApp).
 *
 *  GET  /stock-list/{token}          available numbers by category (Single / Half set / Full set / Bumper)
 *  POST /stock-list/{token}/request  customer sends a request (name + WhatsApp number)
 *
 * Counter-only rule: no payment and no booking here. A request holds
 * nothing; staff reserve it and the customer pays at the shop.
 */
class PublicStockController extends Controller
{
    public function show(Request $request, string $token, SettingsService $settings): View
    {
        $this->guard($token, $settings);

        $draws = $this->sellableDraws();
        $draw = $draws->firstWhere('id', $request->integer('draw')) ?? $draws->first();
        $search = preg_replace('/\D/', '', (string) $request->query('q', ''));

        $types = collect();
        $type = null;
        $cards = null;
        $available = 0;

        if ($draw) {
            $types = SetType::query()->active()->ordered()->forCategory($draw->lottery->category)->get()
                ->filter(fn (SetType $t) => $t->isSingle() || count($t->seriesFor($draw->lottery)) > 1)
                ->values();
            $type = $types->firstWhere('id', $request->integer('type')) ?? $types->first();

            $base = Ticket::query()->where('draw_id', $draw->id)->sellable()->whereNull('reservation_id');
            $available = (clone $base)->count();

            if ($search !== '') {
                strlen($search) >= 6 ? $base->where('number', substr($search, 0, 6)) : $base->where('number', 'like', "%{$search}");
            }

            if ($type?->isSingle()) {
                $cards = $base->orderBy('number')->orderBy('series')->paginate(120, ['series', 'number'])->withQueryString();
            } elseif ($type) {
                $series = $type->seriesFor($draw->lottery);
                // Only numbers where EVERY series of the set is free.
                $cards = $base->whereIn('series', $series)
                    ->selectRaw('number, COUNT(*) AS free')
                    ->groupBy('number')
                    ->havingRaw('COUNT(*) = ?', [count($series)])
                    ->orderBy('number')
                    ->paginate(120)
                    ->withQueryString();
            }
        }

        return view('public.stock', [
            'draws' => $draws,
            'draw' => $draw,
            'types' => $types,
            'type' => $type,
            'typeSeries' => $type && $draw && ! $type->isSingle() ? $type->seriesFor($draw->lottery) : [],
            'cards' => $cards,
            'available' => $available,
            'search' => $search,
            'token' => $token,
            'maxItems' => CustomerRequestService::MAX_ITEMS,
            'shop' => [
                'name' => (string) $settings->get('shop_name'),
                'agency' => (string) $settings->get('agency_number'),
                'address' => (string) $settings->get('address'),
                'phone' => (string) $settings->get('phone'),
                'hours' => (int) $settings->get('reservation_hours'),
            ],
        ]);
    }

    public function submit(Request $request, string $token, SettingsService $settings, CustomerRequestService $requests): RedirectResponse
    {
        $this->guard($token, $settings);

        // Bots fill every field; people don't see this one.
        if (filled($request->input('website'))) {
            return redirect()->route('public.stock', ['token' => $token]);
        }

        $request->merge(['phone' => CustomerRules::normalisePhone((string) $request->input('phone'))]);

        $data = $request->validate([
            'draw' => ['required', 'integer'],
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'phone' => ['required', 'regex:/^[6-9]\d{9}$/'],
            'items' => ['required', 'json'],
        ], [
            'phone.regex' => 'Enter your 10-digit WhatsApp number.',
            'items.required' => 'Select at least one ticket.',
        ]);

        $draw = $this->sellableDraws()->firstWhere('id', (int) $data['draw']);
        if (! $draw) {
            return back()->withErrors(['items' => 'Sales for this draw are closed.'])->withInput();
        }

        $items = json_decode($data['items'], true);

        try {
            $customerRequest = $requests->submit($draw, trim($data['name']), $data['phone'], is_array($items) ? array_values($items) : [], $request->ip());
        } catch (BusinessRuleException $e) {
            return back()->withErrors(['items' => $e->getMessage()])->withInput();
        }

        return redirect()
            ->route('public.stock', ['token' => $token, 'draw' => $draw->id])
            ->with('request_sent', ['id' => $customerRequest->id, 'name' => $customerRequest->name, 'tickets' => $customerRequest->ticket_count, 'draw' => $draw->id]);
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
            ->with('lottery.setSeries')
            ->where('status', DrawStatus::OnSale->value)
            ->where('sale_close_at', '>', now())
            ->orderBy('sale_close_at')
            ->get();
    }
}
