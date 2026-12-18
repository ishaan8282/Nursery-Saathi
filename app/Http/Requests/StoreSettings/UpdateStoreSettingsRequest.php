<?php

namespace App\Http\Requests\StoreSettings;

use App\Models\Nursery;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateStoreSettingsRequest extends FormRequest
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
            'online_orders_enabled' => ['required', 'boolean'],
            'cod_enabled' => ['required', 'boolean'],
            'pickup_enabled' => ['required', 'boolean'],
            'delivery_enabled' => ['required', 'boolean'],
            'delivery_fee' => ['required', 'numeric', 'min:0', 'max:99999.99'],
            'razorpay_enabled' => ['sometimes', 'boolean'],
            'razorpay_key_id' => ['nullable', 'string', 'max:120'],
            'razorpay_key_secret' => ['nullable', 'string', 'max:255'],
            'razorpay_webhook_secret' => ['nullable', 'string', 'max:255'],
            'welcome_discount_enabled' => ['sometimes', 'boolean'],
            'welcome_discount_percent' => ['sometimes', 'numeric', 'min:1', 'max:90'],
            'welcome_discount_max_amount' => ['nullable', 'numeric', 'min:1', 'max:100000'],
            'welcome_discount_min_order' => ['sometimes', 'numeric', 'min:0', 'max:1000000'],
        ];
    }

    /**
     * @return array<int, \Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($this->boolean('online_orders_enabled')) {
                if (! $this->boolean('pickup_enabled') && ! $this->boolean('delivery_enabled')) {
                    $validator->errors()->add('pickup_enabled', 'Online orders chalu rakhne ke liye Self-Pickup ya Home Delivery mein se kam se kam ek option ON rakhein.');
                }

                if (! $this->boolean('cod_enabled') && ! $this->boolean('razorpay_enabled')) {
                    $validator->errors()->add('cod_enabled', 'Kam se kam ek payment method (COD ya Razorpay) ON rakhein.');
                }
            }

            if ($this->boolean('razorpay_enabled')) {
                /** @var Nursery|null $nursery */
                $nursery = $this->user()?->nursery;
                $keyId = trim((string) ($this->input('razorpay_key_id') ?? $nursery?->razorpay_key_id ?? ''));
                $hasSecret = trim((string) $this->input('razorpay_key_secret', '')) !== ''
                    || ($nursery?->razorpay_key_secret !== null && $nursery->razorpay_key_secret !== '');

                if ($keyId === '' || ! $hasSecret) {
                    $validator->errors()->add('razorpay_key_id', 'Razorpay ON karne ke liye Key ID aur Key Secret dono zaroori hain.');
                }
            }
        }];
    }
}
