<?php

namespace App\Http\Requests\Admin;

use App\Models\Variety;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UpdateVarietyRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $variety = $this->route('variety');
        $normalized = [];

        if (is_string($this->input('fruit_type'))) {
            $normalized['fruit_type'] = mb_strtolower(trim($this->input('fruit_type')));
        }

        if (is_string($this->input('name'))) {
            $normalized['name'] = trim($this->input('name'));
        }

        if ($variety instanceof Variety && (array_key_exists('name', $normalized) || array_key_exists('fruit_type', $normalized))) {
            $normalized['slug'] = Str::slug($normalized['name'] ?? $variety->name);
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
            'fruit_type' => ['sometimes', 'required', 'string', 'alpha_dash:ascii', 'max:80'],
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'slug' => [
                'sometimes',
                'required',
                'string',
                'max:180',
                Rule::unique('varieties', 'slug')
                    ->where('fruit_type', $this->input('fruit_type', $this->route('variety')?->fruit_type))
                    ->ignore($this->route('variety')),
            ],
            'is_active' => ['sometimes', 'required', 'boolean'],
        ];
    }
}
