<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\BookingPayment;
use App\Models\Customer;
use App\Models\Nursery;
use App\Models\Scopes\NurseryScope;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class RazorpayGatewayService
{
    /**
     * @return array<string, mixed>
     */
    public function createOrder(Nursery $nursery, Booking $booking): array
    {
        if (! $nursery->razorpay_enabled || ! $nursery->razorpay_key_id || ! $nursery->razorpay_key_secret) {
            throw ValidationException::withMessages([
                'payment_method' => 'Razorpay is not configured for this nursery.',
            ]);
        }

        $amountPaise = (int) round((float) $booking->total * 100);

        $response = Http::withBasicAuth($nursery->razorpay_key_id, $nursery->razorpay_key_secret)
            ->acceptJson()
            ->timeout(15)
            ->post('https://api.razorpay.com/v1/orders', [
                'amount' => $amountPaise,
                'currency' => 'INR',
                'receipt' => $booking->order_number ?? "BOOKING-{$booking->id}",
                'notes' => [
                    'booking_id' => (string) $booking->id,
                    'nursery_id' => (string) $nursery->id,
                    'order_number' => (string) ($booking->order_number ?? ''),
                ],
            ]);

        if ($response->failed()) {
            throw ValidationException::withMessages([
                'payment_method' => 'Could not create Razorpay payment order. Please try again shortly or choose Cash on Delivery.',
            ]);
        }

        $payload = $response->json();

        if (! is_array($payload) || empty($payload['id'])) {
            throw ValidationException::withMessages([
                'payment_method' => 'Received an invalid order response from Razorpay.',
            ]);
        }

        return $payload;
    }

    public function verifyCheckoutSignature(
        Nursery $nursery,
        string $razorpayOrderId,
        string $razorpayPaymentId,
        string $signature,
    ): bool {
        $secret = (string) ($nursery->razorpay_key_secret ?? '');

        if ($secret === '' || $signature === '') {
            return false;
        }

        $expected = hash_hmac('sha256', $razorpayOrderId.'|'.$razorpayPaymentId, $secret);

        return hash_equals($expected, $signature);
    }

    public function verifyWebhookSignature(Nursery $nursery, string $rawBody, string $signature): bool
    {
        $secret = (string) ($nursery->razorpay_webhook_secret ?? '');

        if ($secret === '' || $signature === '') {
            return false;
        }

        $expected = hash_hmac('sha256', $rawBody, $secret);

        return hash_equals($expected, $signature);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function recordCapturedPayment(
        Booking $booking,
        string $gatewayOrderId,
        string $gatewayPaymentId,
        array $payload = [],
        string $notes = 'Online Razorpay payment',
    ): BookingPayment {
        return DB::transaction(function () use ($booking, $gatewayOrderId, $gatewayPaymentId, $payload, $notes): BookingPayment {
            $lockedBooking = Booking::withoutGlobalScope(NurseryScope::class)
                ->whereKey($booking->id)
                ->lockForUpdate()
                ->firstOrFail();

            $existing = BookingPayment::withoutGlobalScope(NurseryScope::class)
                ->where('gateway_payment_id', $gatewayPaymentId)
                ->first();

            if ($existing instanceof BookingPayment) {
                return $existing;
            }

            $isLateAfterCancel = $lockedBooking->status === 'cancelled';

            $payment = BookingPayment::withoutGlobalScope(NurseryScope::class)->create([
                'nursery_id' => $lockedBooking->nursery_id,
                'booking_id' => $lockedBooking->id,
                'received_by_user_id' => null,
                'type' => 'payment',
                'status' => 'captured',
                'amount' => $lockedBooking->total,
                'paid_at' => now()->toDateString(),
                'method' => 'upi',
                'gateway' => 'razorpay',
                'gateway_order_id' => $gatewayOrderId,
                'gateway_payment_id' => $gatewayPaymentId,
                'reference' => $gatewayPaymentId,
                'notes' => $isLateAfterCancel ? 'Late payment captured after order expiry/cancellation — refund check needed.' : $notes,
                'gateway_payload' => $payload,
            ]);

            $updates = [
                'payment_status' => 'paid',
                'gateway_order_id' => $gatewayOrderId,
                'expires_at' => null,
            ];

            if (in_array($lockedBooking->status, ['new', 'pending_payment'], true)) {
                $updates['status'] = 'confirmed';
            }

            $lockedBooking->update($updates);

            return $payment;
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function checkoutPayload(Nursery $nursery, Booking $booking, Customer $customer): array
    {
        return [
            'key_id' => $nursery->razorpay_key_id,
            'order_id' => $booking->gateway_order_id,
            'amount_paise' => (int) round((float) $booking->total * 100),
            'currency' => 'INR',
            'name' => $nursery->name,
            'description' => 'Order '.($booking->order_number ?? "#{$booking->id}"),
            'prefill' => [
                'name' => $customer->name,
                'contact' => $customer->phone,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function refundPayment(Nursery $nursery, BookingPayment $capturedPayment, float $amount, ?string $notes = null): array
    {
        if (! $nursery->razorpay_key_id || ! $nursery->razorpay_key_secret) {
            throw ValidationException::withMessages([
                'method' => 'Razorpay API keys are not configured for this nursery.',
            ]);
        }

        $amountPaise = (int) round($amount * 100);

        $response = Http::withBasicAuth($nursery->razorpay_key_id, $nursery->razorpay_key_secret)
            ->acceptJson()
            ->timeout(15)
            ->post("https://api.razorpay.com/v1/payments/{$capturedPayment->gateway_payment_id}/refund", [
                'amount' => $amountPaise,
                'notes' => [
                    'booking_id' => (string) $capturedPayment->booking_id,
                    'reason' => $notes ?? 'Nursery order refund',
                ],
            ]);

        if ($response->failed()) {
            $gatewayMessage = $response->json('error.description');

            throw ValidationException::withMessages([
                'amount' => is_string($gatewayMessage) && $gatewayMessage !== ''
                    ? "Razorpay refund fail hua: {$gatewayMessage}"
                    : 'Could not process the Razorpay refund. Please try again shortly.',
            ]);
        }

        $payload = $response->json();

        if (! is_array($payload) || empty($payload['id'])) {
            throw ValidationException::withMessages([
                'amount' => 'Received an invalid refund response from Razorpay.',
            ]);
        }

        return $payload;
    }

    public function issueRefund(
        Booking $booking,
        float $amount,
        string $method,
        ?int $processedByUserId = null,
        ?string $reference = null,
        ?string $notes = null,
    ): BookingPayment {
        return DB::transaction(function () use ($booking, $amount, $method, $processedByUserId, $reference, $notes): BookingPayment {
            $lockedBooking = Booking::withoutGlobalScope(NurseryScope::class)
                ->with('nursery')
                ->whereKey($booking->id)
                ->lockForUpdate()
                ->firstOrFail();

            $paidCents = (int) round((float) $lockedBooking->payments()
                ->withoutGlobalScope(NurseryScope::class)
                ->sum('amount') * 100);
            $refundedCents = (int) round((float) $lockedBooking->refunds()
                ->withoutGlobalScope(NurseryScope::class)
                ->sum('amount') * 100);
            $remainingCents = max(0, $paidCents - $refundedCents);
            $amountCents = (int) round($amount * 100);

            if ($amountCents < 1) {
                throw ValidationException::withMessages([
                    'amount' => 'Refund amount must be greater than zero.',
                ]);
            }

            if ($amountCents > $remainingCents) {
                throw ValidationException::withMessages([
                    'amount' => 'Refund amount cannot exceed the remaining paid balance.',
                ]);
            }

            $gateway = 'manual';
            $gatewayOrderId = null;
            $gatewayRefundId = null;
            $gatewayPayload = null;
            $refundReference = $reference;

            if ($method === 'razorpay') {
                $capturedPayment = $lockedBooking->payments()
                    ->withoutGlobalScope(NurseryScope::class)
                    ->where('gateway', 'razorpay')
                    ->whereNotNull('gateway_payment_id')
                    ->latest('id')
                    ->first();

                if (! $capturedPayment instanceof BookingPayment || ! $lockedBooking->nursery instanceof Nursery) {
                    throw ValidationException::withMessages([
                        'method' => 'No online Razorpay payment was found for this order.',
                    ]);
                }

                $gatewayPayload = $this->refundPayment($lockedBooking->nursery, $capturedPayment, $amount, $notes);
                $gateway = 'razorpay';
                $gatewayOrderId = $capturedPayment->gateway_order_id;
                $gatewayRefundId = (string) $gatewayPayload['id'];
                $refundReference = $gatewayRefundId;
            }

            $refund = BookingPayment::withoutGlobalScope(NurseryScope::class)->create([
                'nursery_id' => $lockedBooking->nursery_id,
                'booking_id' => $lockedBooking->id,
                'received_by_user_id' => $processedByUserId,
                'type' => 'refund',
                'status' => 'refunded',
                'amount' => number_format($amountCents / 100, 2, '.', ''),
                'paid_at' => now()->toDateString(),
                'method' => $method === 'razorpay' ? 'upi' : $method,
                'gateway' => $gateway,
                'gateway_order_id' => $gatewayOrderId,
                'gateway_payment_id' => null,
                'gateway_refund_id' => $gatewayRefundId,
                'reference' => $refundReference,
                'notes' => $notes ?? 'Order refund',
                'gateway_payload' => $gatewayPayload,
            ]);

            $newRefundedCents = $refundedCents + $amountCents;
            $lockedBooking->update([
                'payment_status' => $newRefundedCents >= $paidCents ? 'refunded' : 'partially_refunded',
            ]);

            return $refund;
        });
    }
}
