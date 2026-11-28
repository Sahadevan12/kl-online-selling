<?php

namespace App\Services;

use App\Enums\DrawStatus;
use App\Enums\TicketStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Draw;
use App\Models\Lottery;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class DrawService
{
    public function __construct(private readonly ActivityLogger $logger) {}

    /**
     * @param  array{lottery_id: int, draw_number: string, draw_date: string, sale_close_at: string, face_price: numeric-string|float, open_now?: bool}  $data
     */
    public function create(array $data, User $by): Draw
    {
        $lottery = Lottery::findOrFail($data['lottery_id']);

        if (! $lottery->is_active) {
            throw new BusinessRuleException("{$lottery->name} is inactive. Activate it before adding draws.");
        }

        $closeAt = Carbon::parse($data['sale_close_at']);
        $this->assertCloseTime($closeAt, Carbon::parse($data['draw_date']));

        $draw = Draw::create([
            'lottery_id' => $lottery->id,
            'draw_number' => strtoupper(trim($data['draw_number'])),
            'draw_date' => $data['draw_date'],
            'sale_close_at' => $closeAt,
            'face_price' => $data['face_price'],
            'status' => ! empty($data['open_now']) ? DrawStatus::OnSale : DrawStatus::Draft,
        ]);

        $this->logger->log('draw.created', $draw, ['draw_number' => $draw->draw_number, 'face_price' => $draw->face_price], $by);

        return $draw;
    }

    /**
     * @param  array{lottery_id: int, draw_number: string, draw_date: string, sale_close_at: string, face_price: numeric-string|float}  $data
     */
    public function update(Draw $draw, array $data, User $by): Draw
    {
        return DB::transaction(function () use ($draw, $data, $by) {
            $draw = Draw::query()->whereKey($draw->id)->lockForUpdate()->firstOrFail();

            if ($draw->isFinal()) {
                throw new BusinessRuleException("Draw {$draw->draw_number} is {$draw->status->label()} and can't be edited.");
            }

            $hasStock = $draw->tickets()->exists();
            if ((int) $data['lottery_id'] !== $draw->lottery_id && $hasStock) {
                throw new BusinessRuleException('This draw already has stock, so its lottery can\'t be changed.');
            }

            $priceChanged = bccomp((string) $data['face_price'], (string) $draw->face_price, 2) !== 0;
            if ($priceChanged && $draw->tickets()->where('status', TicketStatus::Sold->value)->exists()) {
                throw new BusinessRuleException('Tickets of this draw have already been sold, so the face price can\'t be changed.');
            }

            $closeAt = Carbon::parse($data['sale_close_at']);
            if (! $closeAt->equalTo($draw->sale_close_at) || $data['draw_date'] !== $draw->draw_date->toDateString()) {
                $this->assertCloseTime($closeAt, Carbon::parse($data['draw_date']));
            }

            $before = $draw->only(['lottery_id', 'draw_number', 'face_price']) + ['draw_date' => $draw->draw_date->toDateString(), 'sale_close_at' => $draw->sale_close_at->toDateTimeString()];

            $draw->update([
                'lottery_id' => $data['lottery_id'],
                'draw_number' => strtoupper(trim($data['draw_number'])),
                'draw_date' => $data['draw_date'],
                'sale_close_at' => $closeAt,
                'face_price' => $data['face_price'],
            ]);

            $this->logger->log('draw.updated', $draw, ['before' => $before, 'after' => [
                'lottery_id' => $draw->lottery_id,
                'draw_number' => $draw->draw_number,
                'face_price' => $draw->face_price,
                'draw_date' => $draw->draw_date->toDateString(),
                'sale_close_at' => $draw->sale_close_at->toDateTimeString(),
            ]], $by);

            return $draw;
        });
    }

    public function openForSale(Draw $draw, User $by): Draw
    {
        if ($draw->status !== DrawStatus::Draft) {
            throw new BusinessRuleException("Only draft draws can be opened. {$draw->draw_number} is {$draw->status->label()}.");
        }

        if (! $draw->sale_close_at->isFuture()) {
            throw new BusinessRuleException('The sale close time has already passed. Change it before opening the draw.');
        }

        $draw->update(['status' => DrawStatus::OnSale]);
        $this->logger->log('draw.opened', $draw, [], $by);

        return $draw;
    }

    public function changeSaleClose(Draw $draw, CarbonInterface $closeAt, User $by): Draw
    {
        if ($draw->isFinal()) {
            throw new BusinessRuleException("Draw {$draw->draw_number} is already {$draw->status->label()}.");
        }

        $this->assertCloseTime($closeAt, $draw->draw_date);

        $old = $draw->sale_close_at->toDateTimeString();
        $draw->update(['sale_close_at' => $closeAt]);

        $this->logger->log('draw.close_time_changed', $draw, ['from' => $old, 'to' => $draw->sale_close_at->toDateTimeString()], $by);

        return $draw;
    }

    public function delete(Draw $draw, User $by): void
    {
        if ($draw->tickets()->exists()) {
            throw new BusinessRuleException('This draw has stock. Remove its tickets first, or just close the draw.');
        }

        $this->logger->log('draw.deleted', null, ['draw_number' => $draw->draw_number], $by);
        $draw->delete();
    }

    /** Suggest the next draw number for a lottery: "W-812" → "W-813". */
    public function suggestNextNumber(Lottery $lottery): string
    {
        $last = Draw::query()->where('lottery_id', $lottery->id)->latest('draw_date')->latest('id')->value('draw_number');

        if ($last && preg_match('/^(.*?)(\d+)$/', $last, $m)) {
            return $m[1].str_pad((string) ((int) $m[2] + 1), strlen($m[2]), '0', STR_PAD_LEFT);
        }

        return $lottery->code.'-';
    }

    private function assertCloseTime(CarbonInterface $closeAt, CarbonInterface $drawDate): void
    {
        if (! $closeAt->isFuture()) {
            throw new BusinessRuleException('Sale close time must be in the future.');
        }

        if ($closeAt->greaterThan($drawDate->copy()->endOfDay())) {
            throw new BusinessRuleException('Sales must close on or before the draw date.');
        }
    }
}
