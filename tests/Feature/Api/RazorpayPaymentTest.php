<?php

namespace Tests\Feature\Api;

use App\Models\Booking;
use App\Models\BookingPayment;
use App\Models\Customer;
use App\Models\Nursery;
use App\Models\NurseryItem;
use App\Models\NurseryVariety;
use App\Models\Scopes\NurseryScope;
use App\Models\User;
use App\Models\Variety;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RazorpayPaymentTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_razorpay_checkout_verify_and_idempotent_webhook_flow(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'api.razorpay.com/v1/orders' => Http::response([
                'id' => 'order_RzpTest123',
                'amount' => 30000,
                'currency' => 'INR',
            ]),
        ]);

        $nursery = Nursery::factory()->create([
            'razorpay_enabled' => true,
            'razorpay_key_id' => 'rzp_test_nursery1',
            'razorpay_key_secret' => 'rzp_secret_nursery1',
            'razorpay_webhook_secret' => 'whsec_nursery1',
        ]);
        $variety = Variety::factory()->create(['is_active' => true]);
        NurseryVariety::withoutGlobalScope(NurseryScope::class)->create([
            'nursery_id' => $nursery->id,
            'variety_id' => $variety->id,
            'is_active' => true,
        ]);
        $item = NurseryItem::factory()->create([
            'nursery_id' => $nursery->id,
            'variety_id' => $variety->id,
            'price' => 150,
            'stock' => 10,
            'reserved_stock' => 0,
            'is_active' => true,
        ]);

        $customerUser = User::factory()->customer()->create(['phone' => '9876543210']);

        $this->actingAs($customerUser, 'web')
            ->postJson("/api/public/nurseries/{$nursery->slug}/cart/items", [
                'nursery_item_id' => $item->id,
                'quantity' => 2,
            ])
            ->assertCreated();

        $checkout = $this->actingAs($customerUser, 'web')
            ->postJson("/api/public/nurseries/{$nursery->slug}/checkout", [
                'customer_name' => 'Ramesh',
                'customer_phone' => '9876543210',
                'fulfillment_type' => 'pickup',
                'payment_method' => 'razorpay',
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending_payment')
            ->assertJsonPath('data.payment_status', 'pending')
            ->assertJsonPath('razorpay.order_id', 'order_RzpTest123')
            ->assertJsonPath('razorpay.amount_paise', 30000);

        $bookingId = $checkout->json('data.id');
        $this->assertSame(2, NurseryItem::withoutGlobalScope(NurseryScope::class)->findOrFail($item->id)->reserved_stock);

        $this->actingAs($customerUser, 'web')
            ->postJson("/api/public/nurseries/{$nursery->slug}/payments/razorpay/verify", [
                'booking_id' => $bookingId,
                'razorpay_order_id' => 'order_RzpTest123',
                'razorpay_payment_id' => 'pay_RzpTest999',
                'razorpay_signature' => 'invalid_sig',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['razorpay_signature']);

        $validSig = hash_hmac('sha256', 'order_RzpTest123|pay_RzpTest999', 'rzp_secret_nursery1');

        $this->actingAs($customerUser, 'web')
            ->postJson("/api/public/nurseries/{$nursery->slug}/payments/razorpay/verify", [
                'booking_id' => $bookingId,
                'razorpay_order_id' => 'order_RzpTest123',
                'razorpay_payment_id' => 'pay_RzpTest999',
                'razorpay_signature' => $validSig,
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'confirmed')
            ->assertJsonPath('data.payment_status', 'paid')
            ->assertJsonPath('data.paid', '300.00');

        // Webhook with same payment_id should be idempotent (no duplicate BookingPayment)
        $webhookBody = json_encode([
            'event' => 'payment.captured',
            'payload' => [
                'payment' => [
                    'entity' => [
                        'id' => 'pay_RzpTest999',
                        'order_id' => 'order_RzpTest123',
                    ],
                ],
            ],
        ], JSON_THROW_ON_ERROR);
        $webhookSig = hash_hmac('sha256', $webhookBody, 'whsec_nursery1');

        $this->call('POST', "/api/webhooks/razorpay/{$nursery->id}", [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_RAZORPAY_SIGNATURE' => $webhookSig,
        ], $webhookBody)->assertOk();

        $this->assertSame(1, BookingPayment::withoutGlobalScope(NurseryScope::class)->where('booking_id', $bookingId)->count());
    }

    public function test_expire_unpaid_orders_command_cancels_expired_orders_and_releases_stock(): void
    {
        $nursery = Nursery::factory()->create();
        $variety = Variety::factory()->create();
        $item = NurseryItem::factory()->create([
            'nursery_id' => $nursery->id,
            'variety_id' => $variety->id,
            'stock' => 10,
            'reserved_stock' => 3,
        ]);

        $booking = Booking::withoutGlobalScope(NurseryScope::class)->create([
            'order_number' => 'ORD-20261218-EXP01',
            'nursery_id' => $nursery->id,
            'customer_id' => Customer::withoutGlobalScope(NurseryScope::class)->create([
                'nursery_id' => $nursery->id,
                'name' => 'Test Buyer',
                'phone' => '9876543210',
            ])->id,
            'booking_date' => now()->toDateString(),
            'status' => 'pending_payment',
            'source' => 'online',
            'payment_method' => 'razorpay',
            'payment_status' => 'pending',
            'expires_at' => now()->subMinute(),
            'total' => '300.00',
        ]);

        $booking->lines()->withoutGlobalScope(NurseryScope::class)->create([
            'nursery_id' => $nursery->id,
            'booking_id' => $booking->id,
            'nursery_item_id' => $item->id,
            'item_description' => 'Apple · Test',
            'quantity' => 3,
            'rate' => '100.00',
            'line_total' => '300.00',
        ]);

        $this->artisan('orders:expire-unpaid')->assertSuccessful();

        $this->assertSame('cancelled', $booking->fresh()->status);
        $this->assertSame('failed', $booking->fresh()->payment_status);
        $this->assertSame(0, NurseryItem::withoutGlobalScope(NurseryScope::class)->findOrFail($item->id)->reserved_stock);
    }
}
