<?php

namespace App\Http\Requests;

use App\Enums\Permission;
use Illuminate\Foundation\Http\FormRequest;

/** Customer step of a counter sale. Keys match the Checkout component. */
class CustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(Permission::SellTickets->value);
    }

    public function rules(): array
    {
        return self::rulesArray();
    }

    /** @return array<string, mixed> */
    public static function rulesArray(): array
    {
        return [
            'customerPhone' => ['required', 'regex:/^[6-9]\d{9}$/'],
            'customerName' => ['required', 'string', 'min:2', 'max:100'],
            'customerNotes' => ['nullable', 'string', 'max:500'],
        ];
    }

    /** @return array<string, string> */
    public static function messagesArray(): array
    {
        return [
            'customerPhone.required' => 'Enter the customer\'s mobile number.',
            'customerPhone.regex' => 'Enter a 10-digit Indian mobile number starting with 6, 7, 8 or 9.',
            'customerName.required' => 'Enter the customer\'s name.',
        ];
    }

    public function messages(): array
    {
        return self::messagesArray();
    }

    /** Strip spaces, dashes and a leading +91 / 0. */
    public static function normalisePhone(string $phone): string
    {
        $digits = preg_replace('/\D/', '', $phone);

        if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            $digits = substr($digits, 2);
        } elseif (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            $digits = substr($digits, 1);
        }

        return $digits;
    }
}
