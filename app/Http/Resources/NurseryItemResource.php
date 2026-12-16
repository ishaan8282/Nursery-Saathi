<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

class NurseryItemResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $price = (float) $this->price;
        $piecesPerBundle = $this->pieces_per_bundle;

        return [
            'id' => $this->id,
            'variety' => $this->whenLoaded('variety', fn (): VarietyResource => new VarietyResource($this->variety)),
            'type' => $this->type,
            'age_from' => $this->age_from,
            'age_to' => $this->age_to,
            'age_label' => $this->type === 'plant'
                ? ($this->age_from === $this->age_to ? "{$this->age_from} year" : "{$this->age_from}-{$this->age_to} years")
                : null,
            'unit' => $this->type === 'plant' ? 'plant' : 'stick',
            'price' => $this->price,
            'pieces_per_bundle' => $piecesPerBundle,
            'bundle_price' => $piecesPerBundle === null ? null : number_format($price * $piecesPerBundle, 2, '.', ''),
            'stock' => $this->stock,
            'reserved_stock' => $this->reserved_stock,
            'available_stock' => max(0, $this->stock - $this->reserved_stock),
            'available_months' => $this->available_months,
            'image_url' => $this->image_url ?? ($this->image_path === null ? null : Storage::disk('public')->url($this->image_path)),
            'is_active' => $this->is_active,
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
