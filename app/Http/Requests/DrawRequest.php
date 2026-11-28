<?php

namespace App\Http\Requests;

use App\Models\Draw;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DrawRequest extends FormRequest
{
    public function authorize(): bool
    {
        $draw = $this->route('draw');

        return $draw instanceof Draw
            ? (bool) $this->user()?->can('update', $draw)
            : (bool) $this->user()?->can('create', Draw::class);
    }

    public function rules(): array
    {
        $draw = $this->route('draw');

        return self::rulesFor($draw instanceof Draw ? $draw : null);
    }

    /** @return array<string, mixed> */
    public static function rulesFor(?Draw $draw): array
    {
        return [
            'lottery_id' => ['required', 'integer', Rule::exists('lotteries', 'id')],
            'draw_number' => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9\-\/]+$/', Rule::unique('draws', 'draw_number')->ignore($draw?->id)],
            'draw_date' => ['required', 'date_format:Y-m-d', $draw ? 'date' : 'after_or_equal:today'],
            'sale_close_at' => ['required', 'date'],
            'face_price' => ['required', 'numeric', 'min:1', 'max:99999.99', 'decimal:0,2'],
            'open_now' => ['boolean'],
        ];
    }

    /** @return array<string, string> */
    public static function messagesArray(): array
    {
        return [
            'draw_number.regex' => 'Use letters, digits and dashes only, e.g. W-812.',
            'draw_date.after_or_equal' => 'The draw date can\'t be in the past.',
        ];
    }

    public function messages(): array
    {
        return self::messagesArray();
    }
}
