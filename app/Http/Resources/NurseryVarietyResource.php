<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class NurseryVarietyResource extends JsonResource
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
            'is_active' => $this->nursery_is_active === null ? null : (bool) $this->nursery_is_active,
            'items_count' => (int) $this->nursery_items_count,
        ];
    }
}
