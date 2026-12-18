<?php

namespace App\Http\Requests\Admin;

use App\Enums\AccountRole;
use App\Models\Customer;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreUserRequest extends FormRequest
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
        return [
            'role' => ['required', Rule::in([AccountRole::SuperAdmin->value, AccountRole::Manager->value])],
            'nursery_id' => [
                'nullable',
                'integer',
                Rule::requiredIf(fn (): bool => $this->input('role') === AccountRole::Manager->value),
                Rule::exists('nurseries', 'id')->whereNull('deleted_at'),
            ],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'min:10', 'max:30', 'regex:/^\+?[0-9]{10,15}$/', 'unique:users,phone'],
            'password' => ['required', 'string', 'min:12', 'confirmed'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $normalized = [];

        if (is_string($this->input('email'))) {
            $email = mb_strtolower(trim($this->input('email')));
            $normalized['email'] = $email === '' ? null : $email;
        }

        if (is_string($this->input('phone'))) {
            $phone = Customer::normalizePhone($this->input('phone'));
            $normalized['phone'] = $phone === '' ? null : $phone;
        }

        if ($this->input('role') === AccountRole::SuperAdmin->value) {
            $normalized['nursery_id'] = null;
        }

        $this->merge($normalized);
    }
}
