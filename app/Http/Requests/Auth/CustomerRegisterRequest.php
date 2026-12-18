<?php

namespace App\Http\Requests\Auth;

use App\Models\Customer;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class CustomerRegisterRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'min:10', 'max:30', 'regex:/^\+?[0-9]{10,15}$/', 'unique:users,phone'],
            'email' => ['nullable', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:6', 'max:255', 'confirmed'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'phone.regex' => 'Please enter a valid 10–15 digit phone number.',
            'phone.unique' => 'An account with this phone number already exists. Please sign in.',
            'email.unique' => 'An account with this email address already exists.',
            'password.confirmed' => 'Password and confirmation do not match.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $normalized = [];

        if (is_string($this->input('phone'))) {
            $normalized['phone'] = Customer::normalizePhone($this->input('phone'));
        }

        if (is_string($this->input('email'))) {
            $email = mb_strtolower(trim($this->input('email')));
            $normalized['email'] = $email === '' ? null : $email;
        }

        $this->merge($normalized);
    }
}
