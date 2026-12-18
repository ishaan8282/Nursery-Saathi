<?php

namespace App\Http\Requests\Public;

use App\Models\Customer;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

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
        return [
            'customer_name' => ['required', 'string', 'max:255'],
            'customer_phone' => ['required', 'string', 'min:10', 'max:30', 'regex:/^\+?[0-9]{10,15}$/'],
            'fulfillment_type' => ['required', 'in:pickup,delivery'],
            'shipping_address' => ['required_if:fulfillment_type,delivery', 'nullable', 'string', 'max:1000'],
            'expected_delivery_date' => ['nullable', 'date', 'after_or_equal:today'],
            'requirement_notes' => ['nullable', 'string', 'max:2000'],
            'payment_method' => ['required', 'in:cod,razorpay'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'customer_phone.regex' => 'Valid 10-15 digit phone number enter karein.',
            'shipping_address.required_if' => 'Home delivery ke liye poora address enter karein.',
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('customer_phone'))) {
            $this->merge([
                'customer_phone' => Customer::normalizePhone($this->input('customer_phone')),
            ]);
        }
    }
}
