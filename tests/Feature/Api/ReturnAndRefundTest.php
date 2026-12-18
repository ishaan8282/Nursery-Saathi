<?php

namespace Tests\Feature\Api;

use App\Models\Booking;
use App\Models\BookingLine;
use App\Models\BookingPayment;
use App\Models\Customer;
use App\Models\Nursery;
use App\Models\NurseryItem;
use App\Models\Scopes\NurseryScope;
use App\Models\User;
use App\Models\Variety;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ReturnAndRefundTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_customer_return_and_manager_restock_plus_razorpay_refund_flow(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'api.razorpay.com/v1/payments/pay_Captured01/refund' => Http::response([
                'id' => 'rfnd_Test123',
                'amount' => 30000,
                'status' => 'processed',
            ]),
        ]);

        $nursery = Nursery::factory()->create([
            'razorpay_enabled' => true,
            'razorpay_key_id' => 'rzp_test_nursery1',
            'razorpay_key_secret' => 'rzp_secret_nursery1',
        ]);
        $manager = User::factory()->create(['nursery_id' => $nursery->id]);
        $otherNursery = Nursery::factory()->create();
        $otherManager = User::factory()->create(['nursery_id' => $otherNursery->id]);

        $variety = Variety::factory()->create();
        $item = NurseryItem::factory()->create([
            'nursery_id' => $nursery->id,
            'variety_id' => $variety->id,
            'price' => 100,
            'stock' => 10,
            'reserved_stock' => 0,
        ]);

        $customerUser = User::factory()->customer()->create(['phone' => '9876543210']);
        $customer = Customer::withoutGlobalScope(NurseryScope::class)->create([
            'nursery_id' => $nursery->id,
            'user_id' => $customerUser->id,
            'name' => $customerUser->name,
            'phone' => '9876543210',
        ]);

        $booking = Booking::withoutGlobalScope(NurseryScope::class)->create([
            'order_number' => 'ORD-20261218-RET01',
            'nursery_id' => $nursery->id,
            'customer_id' => $customer->id,
            'booking_date' => now()->toDateString(),
            'delivered_at' => now(),
            'status' => 'delivered',
            'source' => 'online',
            'payment_method' => 'razorpay',
            'payment_status' => 'paid',
            'gateway_order_id' => 'order_Rzp01',
            'total' => '500.00',
        ]);

        $line = BookingLine::withoutGlobalScope(NurseryScope::class)->create([
            'nursery_id' => $nursery->id,
            'booking_id' => $booking->id,
            'nursery_item_id' => $item->id,
            'item_description' => 'Apple · Test',
            'quantity' => 5,
            'rate' => '100.00',
            'line_total' => '500.00',
        ]);

        BookingPayment::withoutGlobalScope(NurseryScope::class)->create([
            'nursery_id' => $nursery->id,
            'booking_id' => $booking->id,
            'type' => 'payment',
            'status' => 'captured',
            'amount' => '500.00',
            'paid_at' => now()->toDateString(),
            'method' => 'upi',
            'gateway' => 'razorpay',
            'gateway_order_id' => 'order_Rzp01',
            'gateway_payment_id' => 'pay_Captured01',
        ]);

        $this->actingAs($customerUser, 'web')
            ->postJson("/api/customer/orders/{$booking->id}/returns", [
                'reason' => 'damaged_in_transit',
                'items' => [['booking_line_id' => $line->id, 'quantity' => 6]],
            ])
            ->assertUnprocessable();

        $created = $this->actingAs($customerUser, 'web')
            ->postJson("/api/customer/orders/{$booking->id}/returns", [
                'reason' => 'damaged_in_transit',
                'customer_notes' => '3 plants damaged',
                'items' => [['booking_line_id' => $line->id, 'quantity' => 3]],
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'requested')
            ->assertJsonPath('data.requested_refund_amount', '300.00');

        $returnId = $created->json('data.id');
        $returnItemId = $created->json('data.items.0.id');

        // Cross-tenant isolation: another nursery's manager gets 404
        $this->actingAs($otherManager, 'web')
            ->patchJson("/api/returns/{$returnId}/review", ['action' => 'approve'])
            ->assertNotFound();

        $this->actingAs($manager, 'web')
            ->patchJson("/api/returns/{$returnId}/review", ['action' => 'approve'])
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');

        $this->actingAs($manager, 'web')
            ->postJson("/api/returns/{$returnId}/receive", [
                'items' => [[
                    'return_request_item_id' => $returnItemId,
                    'restocked_qty' => 2,
                    'damaged_qty' => 1,
                ]],
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'received');

        $this->assertSame(12, NurseryItem::withoutGlobalScope(NurseryScope::class)->findOrFail($item->id)->stock);

        $this->actingAs($manager, 'web')
            ->postJson("/api/returns/{$returnId}/refund", [
                'amount' => 300,
                'method' => 'razorpay',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'refunded')
            ->assertJsonPath('data.refunded_amount', '300.00');

        $this->assertSame('partially_refunded', $booking->fresh()->payment_status);
        $this->assertSame(1, BookingPayment::withoutGlobalScope(NurseryScope::class)->where('type', 'refund')->count());
    }

    public function test_customer_cancelling_paid_razorpay_order_triggers_full_refund_and_releases_stock(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'api.razorpay.com/v1/payments/pay_PreDel01/refund' => Http::response([
                'id' => 'rfnd_CancelFull01',
                'amount' => 25000,
                'status' => 'processed',
            ]),
        ]);

        $nursery = Nursery::factory()->create([
            'razorpay_enabled' => true,
            'razorpay_key_id' => 'rzp_test_nursery1',
            'razorpay_key_secret' => 'rzp_secret_nursery1',
        ]);
        $variety = Variety::factory()->create();
        $item = NurseryItem::factory()->create([
            'nursery_id' => $nursery->id,
            'variety_id' => $variety->id,
            'stock' => 10,
            'reserved_stock' => 2,
        ]);

        $customerUser = User::factory()->customer()->create(['phone' => '9811122233']);
        $customer = Customer::withoutGlobalScope(NurseryScope::class)->create([
            'nursery_id' => $nursery->id,
            'user_id' => $customerUser->id,
            'name' => $customerUser->name,
            'phone' => '9811122233',
        ]);

        $booking = Booking::withoutGlobalScope(NurseryScope::class)->create([
            'order_number' => 'ORD-20261218-CAN01',
            'nursery_id' => $nursery->id,
            'customer_id' => $customer->id,
            'booking_date' => now()->toDateString(),
            'status' => 'confirmed',
            'source' => 'online',
            'payment_method' => 'razorpay',
            'payment_status' => 'paid',
            'gateway_order_id' => 'order_RzpPre01',
            'total' => '250.00',
        ]);

        BookingLine::withoutGlobalScope(NurseryScope::class)->create([
            'nursery_id' => $nursery->id,
            'booking_id' => $booking->id,
            'nursery_item_id' => $item->id,
            'item_description' => 'Apple · Test',
            'quantity' => 2,
            'rate' => '125.00',
            'line_total' => '250.00',
        ]);

        BookingPayment::withoutGlobalScope(NurseryScope::class)->create([
            'nursery_id' => $nursery->id,
            'booking_id' => $booking->id,
            'type' => 'payment',
            'status' => 'captured',
            'amount' => '250.00',
            'paid_at' => now()->toDateString(),
            'method' => 'upi',
            'gateway' => 'razorpay',
            'gateway_order_id' => 'order_RzpPre01',
            'gateway_payment_id' => 'pay_PreDel01',
        ]);

        $this->actingAs($customerUser, 'web')
            ->postJson("/api/customer/orders/{$booking->id}/cancel")
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.payment_status', 'refunded')
            ->assertJsonPath('data.refunded', '250.00');

        $this->assertSame(0, NurseryItem::withoutGlobalScope(NurseryScope::class)->findOrFail($item->id)->reserved_stock);
    }
}
