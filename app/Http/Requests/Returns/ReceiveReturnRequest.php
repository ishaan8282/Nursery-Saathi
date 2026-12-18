<?php

namespace App\Http\Requests\Returns;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ReceiveReturnRequest extends FormRequest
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
            'manager_notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.return_request_item_id' => ['required', 'integer', 'min:1'],
            'items.*.restocked_qty' => ['required', 'integer', 'min:0', 'max:100000'],
            'items.*.damaged_qty' => ['required', 'integer', 'min:0', 'max:100000'],
        ];
    }
}
