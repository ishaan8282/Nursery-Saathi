<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

class PublicNurseryItemResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $price = (float) $this->price;

        return [
            'id' => $this->id,
            'image_url' => $this->image_url ?? ($this->image_path === null ? null : Storage::disk('public')->url($this->image_path)),
            'variety' => [
                'fruit_type' => $this->variety->fruit_type,
                'name' => $this->variety->name,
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
        ];
    }
}
