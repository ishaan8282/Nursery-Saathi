<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class VarietyResource extends JsonResource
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
            'fruit_type' => $this->fruit_type,
            'name' => $this->name,
            'is_active' => $this->is_active,
            'nursery_is_active' => array_key_exists('nursery_is_active', $this->resource->getAttributes())
                ? ($this->nursery_is_active === null ? true : (bool) $this->nursery_is_active)
                : null,
        ];
    }
}
