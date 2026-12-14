<?php

namespace App\Http\Requests\Items;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateNurseryItemRequest extends FormRequest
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
            'price' => ['sometimes', 'required', 'numeric', 'min:0.01', 'max:99999999.99'],
            'stock' => ['sometimes', 'required', 'integer', 'min:0', 'max:1000000000'],
            'pieces_per_bundle' => [
                'sometimes',
                'nullable',
                'integer',
                'min:1',
                'max:10000',
                Rule::prohibitedIf(fn (): bool => $this->route('item')?->type === 'plant'),
            ],
            'available_months' => [
                'sometimes',
                'nullable',
                'array',
                'max:12',
                Rule::prohibitedIf(fn (): bool => $this->route('item')?->type === 'plant'),
            ],
            'available_months.*' => ['integer', 'between:1,12', 'distinct'],
            'is_active' => ['sometimes', 'required', 'boolean'],
        ];
    }

    /**
     * @return array<int, \Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $item = $this->route('item');

            if ($item !== null && $this->filled('stock') && $this->integer('stock') < $item->reserved_stock) {
                $validator->errors()->add('stock', 'Stock reserved bookings se kam nahi ho sakta.');
            }
        }];
    }
}
