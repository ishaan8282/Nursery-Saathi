<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class NurseryResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'phone' => $this->phone,
            'address' => $this->address,
            'is_active' => $this->is_active,
            'online_orders_enabled' => $this->online_orders_enabled,
            'cod_enabled' => $this->cod_enabled,
            'pickup_enabled' => $this->pickup_enabled,
            'delivery_enabled' => $this->delivery_enabled,
            'delivery_fee' => number_format((float) $this->delivery_fee, 2, '.', ''),
            'razorpay_enabled' => $this->razorpay_enabled,
            'razorpay_key_id' => $this->razorpay_key_id,
            'has_razorpay_key_secret' => $this->razorpay_key_secret !== null && $this->razorpay_key_secret !== '',
            'managers_count' => $this->whenCounted('managers'),
            'customers_count' => $this->whenCounted('customers'),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
