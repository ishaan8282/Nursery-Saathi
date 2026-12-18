<?php

namespace App\Http\Requests\Admin;

use App\Enums\AccountRole;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var User|null $targetUser */
        $targetUser = $this->route('user');
        $isCustomer = $targetUser?->isCustomer() ?? false;
        $isManager = $targetUser?->isManager() ?? false;

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                $isCustomer ? 'nullable' : 'required',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($targetUser),
            ],
            'phone' => [
                $isCustomer ? 'required' : 'nullable',
                'string',
                'min:10',
                'max:30',
                'regex:/^\+?[0-9]{10,15}$/',
                Rule::unique('users', 'phone')->ignore($targetUser),
            ],
            'nursery_id' => [
                $isManager ? 'required' : 'nullable',
                'integer',
                Rule::exists('nurseries', 'id')->whereNull('deleted_at'),
            ],
            'is_active' => ['required', 'boolean'],
            'password' => ['nullable', 'string', 'min:'.($isCustomer ? 6 : 12), 'confirmed'],
            'password_confirmation' => ['required_with:password', 'nullable', 'string'],
        ];
    }

    protected function prepareForValidation(): void
    {
        /** @var User|null $targetUser */
        $targetUser = $this->route('user');
        $normalized = [];

        if (is_string($this->input('email'))) {
            $email = mb_strtolower(trim($this->input('email')));
            $normalized['email'] = $email === '' ? null : $email;
        }

        if (is_string($this->input('phone'))) {
            $phone = Customer::normalizePhone($this->input('phone'));
            $normalized['phone'] = $phone === '' ? null : $phone;
        }

        if ($targetUser !== null && $targetUser->role !== AccountRole::Manager) {
            $normalized['nursery_id'] = null;
        }

        $this->merge($normalized);
    }
}
