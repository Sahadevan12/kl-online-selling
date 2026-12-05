<?php

namespace App\Http\Requests;

use App\Enums\Permission;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validation for the shop settings page. The Livewire component reuses
 * these rules via UpdateSettingsRequest::rulesArray().
 */
class UpdateSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(Permission::ManageSettings->value);
    }

    public function rules(): array
    {
        return self::rulesArray();
    }

    /**
     * @return array<string, mixed>
     */
    public static function rulesArray(): array
    {
        return [
            'shop_name' => ['required', 'string', 'max:120'],
            'agency_number' => ['nullable', 'string', 'max:40'],
            'address' => ['nullable', 'string', 'max:500'],
            'phone' => ['nullable', 'string', 'regex:/^[0-9+\-\s]{6,20}$/'],
            'upi_id' => ['nullable', 'string', 'max:100', 'regex:/^[a-zA-Z0-9.\-_]{2,256}@[a-zA-Z][a-zA-Z0-9]{1,63}$/'],
            'upi_payee_name' => ['nullable', 'string', 'max:60'],
            'hold_minutes' => ['required', 'integer', 'min:1', 'max:60'],
            'reservation_hours' => ['required', 'integer', 'min:1', 'max:72'],
            'receipt_footer' => ['nullable', 'string', 'max:500'],
            'public_stock_enabled' => ['boolean'],
            'shop_whatsapp' => ['nullable', 'regex:/^[6-9]\d{9}$/'],
            'shop_email' => ['nullable', 'email', 'max:120'],
            'shop_website' => ['nullable', 'url', 'max:200'],
            'about_text' => ['nullable', 'string', 'max:400'],
            'sells' => ['required', 'in:all,weekly,bumper'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messagesArray(): array
    {
        return [
            'upi_id.regex' => 'Enter a valid UPI ID, e.g. shopname@okaxis.',
            'phone.regex' => 'Enter a valid phone number.',
            'shop_whatsapp.regex' => 'Enter the shop\'s 10-digit WhatsApp number.',
            'shop_website.url' => 'Enter the full address, e.g. https://www.example.in',
        ];
    }

    public function messages(): array
    {
        return self::messagesArray();
    }
}
