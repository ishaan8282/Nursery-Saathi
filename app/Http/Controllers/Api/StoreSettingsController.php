<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreSettings\UpdateStoreSettingsRequest;
use App\Models\Nursery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StoreSettingsController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        /** @var Nursery $nursery */
        $nursery = $request->user()->nursery;

        return response()->json([
            'data' => $this->serialize($nursery),
        ]);
    }

    public function update(UpdateStoreSettingsRequest $request): JsonResponse
    {
        /** @var Nursery $nursery */
        $nursery = $request->user()->nursery;
        $data = $request->validated();

        $updates = [
            'online_orders_enabled' => (bool) $data['online_orders_enabled'],
            'cod_enabled' => (bool) $data['cod_enabled'],
            'pickup_enabled' => (bool) $data['pickup_enabled'],
            'delivery_enabled' => (bool) $data['delivery_enabled'],
            'delivery_fee' => number_format((float) $data['delivery_fee'], 2, '.', ''),
            'razorpay_enabled' => (bool) ($data['razorpay_enabled'] ?? $nursery->razorpay_enabled),
        ];

        if (array_key_exists('razorpay_key_id', $data)) {
            $keyId = trim((string) ($data['razorpay_key_id'] ?? ''));
            $updates['razorpay_key_id'] = $keyId === '' ? null : $keyId;
        }

        if (array_key_exists('razorpay_key_secret', $data) && trim((string) $data['razorpay_key_secret']) !== '') {
            $updates['razorpay_key_secret'] = trim((string) $data['razorpay_key_secret']);
        }

        if (array_key_exists('razorpay_webhook_secret', $data) && trim((string) $data['razorpay_webhook_secret']) !== '') {
            $updates['razorpay_webhook_secret'] = trim((string) $data['razorpay_webhook_secret']);
        }

        $nursery->update($updates);

        return response()->json([
            'data' => $this->serialize($nursery->fresh()),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function serialize(Nursery $nursery): array
    {
        return [
            'online_orders_enabled' => $nursery->online_orders_enabled,
            'cod_enabled' => $nursery->cod_enabled,
            'pickup_enabled' => $nursery->pickup_enabled,
            'delivery_enabled' => $nursery->delivery_enabled,
            'delivery_fee' => number_format((float) $nursery->delivery_fee, 2, '.', ''),
            'razorpay_enabled' => $nursery->razorpay_enabled,
            'razorpay_key_id' => $nursery->razorpay_key_id,
            'has_razorpay_key_secret' => $nursery->razorpay_key_secret !== null && $nursery->razorpay_key_secret !== '',
            'has_razorpay_webhook_secret' => $nursery->razorpay_webhook_secret !== null && $nursery->razorpay_webhook_secret !== '',
            'webhook_url' => route('api.webhooks.razorpay', ['nursery' => $nursery->id]),
        ];
    }
}
