<?php

namespace App\Http\Requests\Coupons;

use App\Models\Coupon;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SaveCouponRequest extends FormRequest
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
        $nurseryId = $this->user()?->nursery_id;
        /** @var Coupon|null $coupon */
        $coupon = $this->route('coupon');

        return [
            'code' => [
                'required',
                'string',
                'min:3',
                'max:40',
                'regex:/^[A-Z0-9_-]+$/',
                Rule::unique('coupons', 'code')
                    ->where('nursery_id', $nurseryId)
                    ->ignore($coupon?->id),
            ],
            'title' => ['nullable', 'string', 'max:120'],
            'discount_type' => ['required', 'in:percent,fixed'],
            'discount_value' => ['required', 'numeric', 'min:1', 'max:100000'],
            'max_discount_amount' => ['nullable', 'numeric', 'min:1', 'max:100000'],
            'min_order_amount' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'usage_limit' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'per_user_limit' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'starts_at' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<int, \Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($this->input('discount_type') === 'percent' && (float) $this->input('discount_value') > 90) {
                $validator->errors()->add('discount_value', 'Percent coupon discount 90% se zyada nahi ho sakta.');
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.regex' => 'Coupon code mein sirf capital letters, numbers, - aur _ use karein (e.g. SAVE15).',
            'code.unique' => 'Yeh coupon code aapki nursery mein pehle se bana hai.',
            'expires_at.after_or_equal' => 'Expiry date start date ke baad honi chahiye.',
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('code'))) {
            $this->merge([
                'code' => Coupon::normalizeCode($this->input('code')),
            ]);
        }
    }
}
