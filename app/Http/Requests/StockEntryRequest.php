<?php

namespace App\Http\Requests;

use App\Enums\Permission;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Input checks for the three stock entry methods. Keys match the
 * StockEntry component's properties. Ticket-level validation (series,
 * digits, duplicates, closed draw) is done by StockImportService.
 */
class StockEntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(Permission::ManageStock->value);
    }

    public function rules(): array
    {
        return match ($this->input('method')) {
            'set' => self::setRules(),
            'import' => self::importRules(),
            default => self::rangeRules(),
        };
    }

    /** @return array<string, mixed> */
    public static function rangeRules(): array
    {
        return [
            'rangeSeries' => ['required', 'array', 'min:1'],
            'rangeSeries.*' => ['string', 'max:4'],
            'rangeFrom' => ['required', 'regex:/^\d{6}$/'],
            'rangeTo' => ['required', 'regex:/^\d{6}$/'],
        ];
    }

    /** @return array<string, mixed> */
    public static function setRules(): array
    {
        return [
            'setTypeId' => ['required', 'integer', Rule::exists('set_types', 'id')->where('is_active', true)],
            'setNumbers' => ['required', 'string', 'max:20000'],
        ];
    }

    /** @return array<string, mixed> */
    public static function importRules(): array
    {
        return [
            'upload' => ['required', 'file', 'max:5120', 'mimes:xlsx,xls,csv,txt'],
        ];
    }

    /** @return array<string, string> */
    public static function messagesArray(): array
    {
        return [
            'rangeSeries.required' => 'Select at least one series.',
            'rangeFrom.regex' => 'Enter a 6-digit number.',
            'rangeTo.regex' => 'Enter a 6-digit number.',
            'setNumbers.required' => 'Enter at least one 6-digit number.',
            'upload.mimes' => 'Upload an .xlsx, .xls or .csv file.',
        ];
    }

    public function messages(): array
    {
        return self::messagesArray();
    }
}
