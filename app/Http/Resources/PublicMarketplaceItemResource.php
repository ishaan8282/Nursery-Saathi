<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

class PublicMarketplaceItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $price = (float) $this->price;

        return [
            'id' => $this->id,
            'image_url' => $this->image_url ?? ($this->image_path === null ? null : Storage::disk('public')->url($this->image_path)),
            'variety' => [
                'id' => $this->variety->id,
                'fruit_type' => $this->variety->fruit_type,
                'name' => $this->variety->name,
            ],
            'nursery' => [
                'id' => $this->nursery->id,
                'name' => $this->nursery->name,
                'slug' => $this->nursery->slug,
                'phone' => $this->nursery->phone,
                'address' => $this->nursery->address,
                'online_orders_enabled' => $this->nursery->online_orders_enabled,
                'cod_enabled' => $this->nursery->cod_enabled,
                'pickup_enabled' => $this->nursery->pickup_enabled,
                'delivery_enabled' => $this->nursery->delivery_enabled,
                'delivery_fee' => number_format((float) $this->nursery->delivery_fee, 2, '.', ''),
                'razorpay_enabled' => $this->nursery->razorpay_enabled && $this->nursery->razorpay_key_id !== null && $this->nursery->razorpay_key_secret !== null,
            ],
            'type' => $this->type,
            'age_label' => $this->type === 'plant'
                ? ($this->age_from === $this->age_to ? "{$this->age_from} year" : "{$this->age_from}-{$this->age_to} years")
                : null,
            'unit' => $this->type === 'plant' ? 'plant' : 'stick',
            'price' => $this->price,
            'available_stock' => $this->availableStock(),
            'pieces_per_bundle' => $this->pieces_per_bundle,
            'bundle_price' => $this->pieces_per_bundle === null
                ? null
                : number_format($price * $this->pieces_per_bundle, 2, '.', ''),
            'available_months' => $this->available_months,
            'comparison' => [
                'sellers_count' => (int) ($this->comparison_sellers_count ?? 1),
                'min_price' => number_format((float) ($this->comparison_min_price ?? $this->price), 2, '.', ''),
            ],
        ];
    }
}
