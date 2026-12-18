<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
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
            'email' => $this->email,
            'phone' => $this->phone,
            'village_city' => $this->village_city,
            'default_address' => $this->default_address,
            'role' => $this->role->value,
            'nursery_id' => $this->nursery_id,
            'is_active' => $this->is_active,
            'customer_profiles_count' => $this->whenCounted('customerProfiles'),
            'created_at' => $this->created_at?->toISOString(),
            'nursery' => $this->whenLoaded('nursery', fn (): ?array => $this->nursery === null ? null : [
                'id' => $this->nursery->id,
                'name' => $this->nursery->name,
                'slug' => $this->nursery->slug,
            ]),
        ];
    }
}
