<?php

namespace App\Http\Requests\Catalog;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class StoreVarietyRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $normalized = [];

        if (is_string($this->input('fruit_type'))) {
            $normalized['fruit_type'] = mb_strtolower(trim($this->input('fruit_type')));
        }

        if (is_string($this->input('name'))) {
            $normalized['name'] = trim($this->input('name'));
            $normalized['slug'] = Str::slug($normalized['name']);
        }

        $this->merge($normalized);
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
            'fruit_type' => ['required', 'string', 'alpha_dash:ascii', 'max:80'],
            'name' => ['required', 'string', 'max:150'],
            'slug' => [
                'required',
                'string',
                'max:180',
                Rule::unique('varieties', 'slug')->where('fruit_type', $this->input('fruit_type')),
            ],
        ];
    }
}
