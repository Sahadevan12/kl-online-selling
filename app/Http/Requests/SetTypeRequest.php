<?php

namespace App\Http\Requests;

use App\Enums\SetTypeScope;
use App\Models\SetType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SetTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        $setType = $this->route('setType');

        return $setType instanceof SetType
            ? (bool) $this->user()?->can('update', $setType)
            : (bool) $this->user()?->can('create', SetType::class);
    }

    public function rules(): array
    {
        $setType = $this->route('setType');

        return self::rulesFor($setType instanceof SetType ? $setType : null);
    }

    /** @return array<string, mixed> */
    public static function rulesFor(?SetType $setType): array
    {
        return [
            'name' => ['required', 'string', 'max:40', Rule::unique('set_types', 'name')->ignore($setType?->id)],
            'applies_to' => ['required', Rule::enum(SetTypeScope::class)],
            'series_count' => ['nullable', 'integer', 'min:1', 'max:24'],
            'is_active' => ['boolean'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:999'],
        ];
    }
}
