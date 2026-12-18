<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BookingResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $paid = (float) ($this->payments_sum_amount ?? 0);
        $refunded = (float) ($this->refunds_sum_amount ?? 0);

        return [
            'id' => $this->id,
            'order_number' => $this->order_number,
            'booking_date' => $this->booking_date?->toDateString(),
            'expected_delivery_date' => $this->expected_delivery_date?->toDateString(),
            'delivered_at' => $this->delivered_at?->toISOString(),
            'requirement_notes' => $this->requirement_notes,
            'status' => $this->status,
            'source' => $this->source ?? 'manual',
            'fulfillment_type' => $this->fulfillment_type,
            'delivery_fee' => $this->delivery_fee ?? '0.00',
            'subtotal' => (float) ($this->subtotal ?? 0) > 0 ? $this->subtotal : $this->total,
            'discount_amount' => $this->discount_amount ?? '0.00',
            'discount_type' => $this->discount_type,
            'coupon_code' => $this->coupon_code,
            'shipping_address' => $this->shipping_address,
            'guest_email' => $this->guest_email,
            'payment_method' => $this->payment_method,
            'payment_status' => $this->payment_status ?? 'unpaid',
            'gateway_order_id' => $this->gateway_order_id,
            'expires_at' => $this->expires_at?->toISOString(),
            'total' => $this->total,
            'paid' => number_format($paid, 2, '.', ''),
            'refunded' => number_format($refunded, 2, '.', ''),
            'due' => number_format(max(0, (float) $this->total - $paid), 2, '.', ''),
            'customer' => $this->whenLoaded('customer', fn (): array => [
                'id' => $this->customer->id,
                'name' => $this->customer->name,
                'phone' => $this->customer->phone,
            ]),
            'nursery' => $this->whenLoaded('nursery', fn (): array => [
                'id' => $this->nursery->id,
                'name' => $this->nursery->name,
                'slug' => $this->nursery->slug,
                'phone' => $this->nursery->phone,
                'address' => $this->nursery->address ?? null,
            ]),
            'lines' => $this->whenLoaded('lines', fn (): array => $this->lines->map(fn ($line): array => [
                'id' => $line->id,
                'item_description' => $line->item_description,
                'quantity' => $line->quantity,
                'rate' => $line->rate,
                'line_total' => $line->line_total,
            ])->all()),
            'payments' => $this->whenLoaded('payments', fn (): array => $this->payments->map(fn ($payment): array => [
                'id' => $payment->id,
                'amount' => $payment->amount,
                'paid_at' => $payment->paid_at?->toDateString(),
                'method' => $payment->method,
                'reference' => $payment->reference,
                'notes' => $payment->notes,
            ])->all()),
        ];
    }
}
