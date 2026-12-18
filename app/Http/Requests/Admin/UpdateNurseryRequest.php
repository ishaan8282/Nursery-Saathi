<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateNurseryRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('slug'))) {
            $this->merge(['slug' => mb_strtolower(trim($this->input('slug')))]);
        }
    }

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
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'slug' => ['sometimes', 'required', 'alpha_dash:ascii', 'max:100', 'unique:nurseries,slug,'.$this->route('nursery')?->id],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'address' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'is_active' => ['sometimes', 'required', 'boolean'],
            'online_orders_enabled' => ['sometimes', 'required', 'boolean'],
            'cod_enabled' => ['sometimes', 'required', 'boolean'],
            'pickup_enabled' => ['sometimes', 'required', 'boolean'],
            'delivery_enabled' => ['sometimes', 'required', 'boolean'],
            'delivery_fee' => ['sometimes', 'required', 'numeric', 'min:0', 'max:99999.99'],
            'razorpay_enabled' => ['sometimes', 'required', 'boolean'],
        ];
    }
}
