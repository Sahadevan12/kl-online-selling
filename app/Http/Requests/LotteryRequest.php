<?php

namespace App\Http\Requests;

use App\Enums\LotteryCategory;
use App\Models\Lottery;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class LotteryRequest extends FormRequest
{
    public function authorize(): bool
    {
        $lottery = $this->route('lottery');

        return $lottery instanceof Lottery
            ? (bool) $this->user()?->can('update', $lottery)
            : (bool) $this->user()?->can('create', Lottery::class);
    }

    public function rules(): array
    {
        $lottery = $this->route('lottery');

        return self::rulesFor($lottery instanceof Lottery ? $lottery : null);
    }

    /**
     * Keys match the LotteryIndex component (series is the parsed list).
     *
     * @return array<string, mixed>
     */
    public static function rulesFor(?Lottery $lottery): array
    {
        return [
            'name' => ['required', 'string', 'max:80'],
            'code' => ['required', 'regex:/^[A-Za-z]{1,4}$/', Rule::unique('lotteries', 'code')->ignore($lottery?->id)],
            'category' => ['required', Rule::enum(LotteryCategory::class)],
            'draw_day' => ['nullable', 'integer', 'between:0,6'],
            'draw_month' => ['nullable', 'integer', 'between:1,12'],
            'face_price' => ['required', 'numeric', 'min:1', 'max:99999.99', 'decimal:0,2'],
            'first_prize' => ['nullable', 'string', 'max:40'],
            'series' => ['required', 'array', 'min:1', 'max:24'],
            'series.*' => ['required', 'string', 'regex:/^[A-Z]{1,4}$/', 'distinct'],
            'is_active' => ['boolean'],
        ];
    }

    /** @return array<string, string> */
    public static function messagesArray(): array
    {
        return [
            'code.regex' => 'Use 1-4 letters, e.g. W or KR.',
            'series.required' => 'Enter at least one series.',
            'series.*.regex' => 'Series names are 1-4 capital letters (e.g. WA).',
            'series.*.distinct' => 'Series :input is listed twice.',
        ];
    }

    public function messages(): array
    {
        return self::messagesArray();
    }
}
