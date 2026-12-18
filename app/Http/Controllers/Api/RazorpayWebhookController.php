<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Nursery;
use App\Models\Scopes\NurseryScope;
use App\Services\RazorpayGatewayService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RazorpayWebhookController extends Controller
{
    public function __construct(public RazorpayGatewayService $razorpayGateway) {}

    public function handle(Request $request, Nursery $nursery): JsonResponse
    {
        $rawBody = $request->getContent();
        $signature = (string) $request->header('X-Razorpay-Signature', '');

        if (! $this->razorpayGateway->verifyWebhookSignature($nursery, $rawBody, $signature)) {
            return response()->json(['message' => 'Invalid webhook signature.'], 400);
        }

        $payload = json_decode($rawBody, true);

        if (! is_array($payload)) {
            return response()->json(['message' => 'Invalid payload.'], 400);
        }

        $event = (string) ($payload['event'] ?? '');

        if (! in_array($event, ['payment.captured', 'order.paid'], true)) {
            return response()->json(['status' => 'ignored']);
        }

        $paymentEntity = $payload['payload']['payment']['entity'] ?? null;

        if (! is_array($paymentEntity)) {
            return response()->json(['status' => 'ignored']);
        }

        $gatewayOrderId = (string) ($paymentEntity['order_id'] ?? '');
        $gatewayPaymentId = (string) ($paymentEntity['id'] ?? '');

        if ($gatewayOrderId === '' || $gatewayPaymentId === '') {
            return response()->json(['status' => 'ignored']);
        }

        $booking = Booking::withoutGlobalScope(NurseryScope::class)
            ->where('nursery_id', $nursery->id)
            ->where('gateway_order_id', $gatewayOrderId)
            ->first();

        if (! $booking instanceof Booking) {
            return response()->json(['status' => 'order_not_found']);
        }

        $this->razorpayGateway->recordCapturedPayment(
            $booking,
            $gatewayOrderId,
            $gatewayPaymentId,
            $payload,
            "Razorpay webhook ({$event})",
        );

        return response()->json(['status' => 'ok']);
    }
}
