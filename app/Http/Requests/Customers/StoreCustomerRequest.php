<?php

namespace App\Http\Requests\Customers;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCustomerRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'phone' => [
                'required',
                'string',
                'max:30',
                Rule::unique('customers', 'phone')->where('nursery_id', $this->user()->nursery_id),
            ],
            'village_city' => ['nullable', 'string', 'max:150'],
            'address' => ['nullable', 'string', 'max:10000'],
            'notes' => ['nullable', 'string', 'max:10000'],
            'aadhaar' => ['sometimes', 'nullable', 'digits:12'],
            'aadhaar_hash' => [
                'nullable',
                Rule::unique('customers', 'aadhaar_hash')->where('nursery_id', $this->user()->nursery_id),
            ],
        ];
    }

    protected function prepareForValidation(): void
    {
        $normalized = ['aadhaar_hash' => null];

        if (is_string($this->input('phone'))) {
            $normalized['phone'] = preg_replace('/[\s()-]+/', '', trim($this->input('phone')));
        }

        if (is_string($this->input('aadhaar'))) {
            $aadhaar = preg_replace('/\D+/', '', $this->input('aadhaar'));
            $normalized['aadhaar'] = $aadhaar === '' ? null : $aadhaar;
            $normalized['aadhaar_hash'] = $aadhaar === '' ? null : hash_hmac('sha256', $aadhaar, (string) config('app.key'));
        }

        $this->merge($normalized);
    }
}
