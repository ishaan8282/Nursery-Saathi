<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreNurseryRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $input = [];

        if (is_string($this->input('slug'))) {
            $input['slug'] = mb_strtolower(trim($this->input('slug')));
        }

        if (is_string($this->input('manager.email'))) {
            $input['manager'] = array_merge((array) $this->input('manager'), [
                'email' => mb_strtolower(trim($this->input('manager.email'))),
            ]);
        }

        if ($input !== []) {
            $this->merge($input);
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
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'alpha_dash:ascii', 'max:100', 'unique:nurseries,slug'],
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:10000'],
            'manager' => ['required', 'array:name,email,password,password_confirmation'],
            'manager.name' => ['required', 'string', 'max:255'],
            'manager.email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'manager.password' => ['required', 'string', 'min:12', 'confirmed'],
            'manager.password_confirmation' => ['required', 'string'],
        ];
    }
}
