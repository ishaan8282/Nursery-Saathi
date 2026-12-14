<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CustomerResource extends JsonResource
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
            'phone' => $this->phone,
            'village_city' => $this->village_city,
            'address' => $this->address,
            'notes' => $this->notes,
            'aadhaar_masked' => $this->maskedAadhaar(),
            'bookings_count' => $this->whenCounted('bookings'),
            'bookings' => BookingResource::collection($this->whenLoaded('bookings')),
        ];
    }
}
