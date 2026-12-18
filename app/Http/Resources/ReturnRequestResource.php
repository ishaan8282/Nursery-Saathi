<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ReturnRequestResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'return_number' => $this->return_number,
            'status' => $this->status,
            'reason' => $this->reason,
            'customer_notes' => $this->customer_notes,
            'manager_notes' => $this->manager_notes,
            'requested_refund_amount' => $this->requested_refund_amount,
            'refunded_amount' => $this->refunded_amount,
            'approved_at' => $this->approved_at?->toISOString(),
            'received_at' => $this->received_at?->toISOString(),
            'refunded_at' => $this->refunded_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
            'nursery' => $this->whenLoaded('booking', fn (): ?array => $this->booking?->nursery ? [
                'id' => $this->booking->nursery->id,
                'name' => $this->booking->nursery->name,
                'slug' => $this->booking->nursery->slug,
                'phone' => $this->booking->nursery->phone,
            ] : null),
            'booking' => $this->whenLoaded('booking', fn (): array => [
                'id' => $this->booking->id,
                'order_number' => $this->booking->order_number,
                'total' => $this->booking->total,
                'payment_method' => $this->booking->payment_method,
                'payment_status' => $this->booking->payment_status,
                'paid' => number_format((float) ($this->booking->payments_sum_amount ?? 0), 2, '.', ''),
                'refunded' => number_format((float) ($this->booking->refunds_sum_amount ?? 0), 2, '.', ''),
            ]),
            'customer' => $this->whenLoaded('customer', fn (): array => [
                'id' => $this->customer->id,
                'name' => $this->customer->name,
                'phone' => $this->customer->phone,
            ]),
            'items' => $this->whenLoaded('items', fn (): array => $this->items->map(fn ($item): array => [
                'id' => $item->id,
                'booking_line_id' => $item->booking_line_id,
                'item_description' => $item->bookingLine?->item_description ?? 'Item',
                'ordered_quantity' => $item->bookingLine?->quantity ?? 0,
                'quantity' => $item->quantity,
                'restocked_qty' => $item->restocked_qty,
                'damaged_qty' => $item->damaged_qty,
                'line_refund_amount' => $item->line_refund_amount,
            ])->all()),
        ];
    }
}
