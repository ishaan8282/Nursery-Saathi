<?php

namespace App\Http\Requests\Returns;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreCustomerReturnRequest extends FormRequest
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
            'reason' => ['required', 'in:damaged_in_transit,wrong_variety,quality_issue,other'],
            'customer_notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.booking_line_id' => ['required', 'integer', 'min:1'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:100000'],
        ];
    }

    /**
     * @return array<int, \Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $lineIds = collect($this->input('items', []))->pluck('booking_line_id');

            if ($lineIds->count() !== $lineIds->unique()->count()) {
                $validator->errors()->add('items', 'Ek return request mein same item ek hi baar add karein.');
            }
        }];
    }
}
