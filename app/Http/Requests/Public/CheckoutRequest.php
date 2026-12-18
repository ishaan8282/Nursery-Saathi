<?php

namespace App\Http\Requests\Public;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CheckoutRequest extends FormRequest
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
        $user = $this->user();
        $creatingAccount = ! $user instanceof User && $this->boolean('create_account');

        return [
            'customer_name' => ['required', 'string', 'max:255'],
            'customer_phone' => [
                'required',
                'string',
                'min:10',
                'max:30',
                'regex:/^\+?[0-9]{10,15}$/',
                ...($creatingAccount ? [Rule::unique('users', 'phone')] : []),
            ],
            'customer_email' => [
                'nullable',
                'email',
                'max:255',
                ...($creatingAccount ? [Rule::unique('users', 'email')] : []),
            ],
            'fulfillment_type' => ['required', 'in:pickup,delivery'],
            'shipping_address' => ['required_if:fulfillment_type,delivery', 'nullable', 'string', 'max:1000'],
            'expected_delivery_date' => ['nullable', 'date', 'after_or_equal:today'],
            'requirement_notes' => ['nullable', 'string', 'max:2000'],
            'payment_method' => ['required', 'in:cod,razorpay'],
            'coupon_code' => ['nullable', 'string', 'max:40'],
            'create_account' => ['sometimes', 'boolean'],
            'password' => $creatingAccount
                ? ['required', 'string', 'min:6', 'max:255', 'confirmed']
                : ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'customer_phone.regex' => 'Valid 10-15 digit phone number enter karein.',
            'customer_phone.unique' => 'Is phone number se account pehle se bana hai. Sign in karein ya Guest Checkout use karein.',
            'customer_email.unique' => 'Is email se account pehle se bana hai. Sign in karein ya Guest Checkout use karein.',
            'shipping_address.required_if' => 'Home delivery ke liye poora address enter karein.',
            'password.required' => 'Account banane ke liye kam se kam 6 characters ka password set karein.',
            'password.confirmed' => 'Password aur confirm password match nahi kar rahe.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $normalized = [];

        if (is_string($this->input('customer_phone'))) {
            $normalized['customer_phone'] = Customer::normalizePhone($this->input('customer_phone'));
        }

        if (is_string($this->input('customer_email'))) {
            $email = mb_strtolower(trim($this->input('customer_email')));
            $normalized['customer_email'] = $email === '' ? null : $email;
        }

        if (is_string($this->input('coupon_code'))) {
            $code = strtoupper(trim($this->input('coupon_code')));
            $normalized['coupon_code'] = $code === '' ? null : $code;
        }

        $this->merge($normalized);
    }
}
