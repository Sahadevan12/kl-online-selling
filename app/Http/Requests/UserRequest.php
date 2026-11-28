<?php

namespace App\Http\Requests;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Create / update a staff account. Used by the Users Livewire screen
 * through UserRequest::rulesFor().
 */
class UserRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->route('user');

        return $user instanceof User
            ? (bool) $this->user()?->can('update', $user)
            : (bool) $this->user()?->can('create', User::class);
    }

    public function rules(): array
    {
        $user = $this->route('user');

        return self::rulesFor($user instanceof User ? $user : null);
    }

    /**
     * @return array<string, mixed>
     */
    public static function rulesFor(?User $user): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user?->id)],
            'phone' => ['nullable', 'regex:/^[6-9]\d{9}$/'],
            'role' => ['required', Rule::enum(Role::class)],
            'is_active' => ['boolean'],
            'password' => [$user ? 'nullable' : 'required', 'string', 'confirmed', Password::defaults()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messagesArray(): array
    {
        return [
            'phone.regex' => 'Enter a 10-digit Indian mobile number (starts with 6-9).',
        ];
    }

    public function messages(): array
    {
        return self::messagesArray();
    }
}
