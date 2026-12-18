<?php

namespace Tests\Feature;

use App\Enums\AccountRole;
use App\Models\Booking;
use App\Models\Coupon;
use App\Models\Nursery;
use App\Models\NurseryItem;
use App\Models\NurseryVariety;
use App\Models\Scopes\NurseryScope;
use App\Models\User;
use App\Models\Variety;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GuestCheckoutAndDiscountsTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_manager_can_configure_welcome_discount_and_manage_coupons(): void
    {
        $nursery = Nursery::factory()->create();
        $manager = User::factory()->create(['nursery_id' => $nursery->id]);

        $this->actingAs($manager, 'web')
            ->patchJson('/api/store-settings', [
                'online_orders_enabled' => true,
                'cod_enabled' => true,
                'pickup_enabled' => true,
                'delivery_enabled' => true,
                'delivery_fee' => 50,
                'welcome_discount_enabled' => true,
                'welcome_discount_percent' => 20,
                'welcome_discount_max_amount' => 150,
                'welcome_discount_min_order' => 200,
            ])
            ->assertOk()
            ->assertJsonPath('data.welcome_discount_enabled', true)
            ->assertJsonPath('data.welcome_discount_percent', '20.00')
            ->assertJsonPath('data.welcome_discount_max_amount', '150.00');

        $created = $this->actingAs($manager, 'web')
            ->postJson('/api/coupons', [
                'code' => 'apple15',
                'title' => 'Apple Season Sale',
                'discount_type' => 'percent',
                'discount_value' => 15,
                'max_discount_amount' => 300,
                'min_order_amount' => 500,
                'usage_limit' => 50,
                'per_user_limit' => 1,
                'is_active' => true,
            ])
            ->assertCreated()
            ->assertJsonPath('data.code', 'APPLE15');

        $couponId = $created->json('data.id');

        $this->actingAs($manager, 'web')
            ->getJson('/api/coupons')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->actingAs($manager, 'web')
            ->deleteJson("/api/coupons/{$couponId}")
            ->assertNoContent();
    }

    public function test_inline_account_creation_on_checkout_unlocks_welcome_discount_once(): void
    {
        [$nursery, $item] = $this->createSellableNurseryItem(
            ['stock' => 20, 'price' => 500],
            [
                'welcome_discount_enabled' => true,
                'welcome_discount_percent' => 20,
                'welcome_discount_max_amount' => 150,
                'welcome_discount_min_order' => 200,
            ],
        );

        $this->postJson("/api/public/nurseries/{$nursery->slug}/cart/items", [
            'nursery_item_id' => $item->id,
            'quantity' => 2,
        ])->assertCreated();

        // Preview as guest without creating account -> no discount
        $this->postJson("/api/public/nurseries/{$nursery->slug}/checkout/preview", [
            'fulfillment_type' => 'pickup',
            'create_account' => false,
        ])
            ->assertOk()
            ->assertJsonPath('data.discount_amount', '0.00')
            ->assertJsonPath('data.total', '1000.00');

        // Preview while opting into inline account creation -> 20% of 1000 capped at 150 -> 850
        $this->postJson("/api/public/nurseries/{$nursery->slug}/checkout/preview", [
            'fulfillment_type' => 'pickup',
            'create_account' => true,
        ])
            ->assertOk()
            ->assertJsonPath('data.discount_type', 'welcome')
            ->assertJsonPath('data.discount_amount', '150.00')
            ->assertJsonPath('data.total', '850.00');

        $checkout = $this->postJson("/api/public/nurseries/{$nursery->slug}/checkout", [
            'customer_name' => 'Kiran Verma',
            'customer_phone' => '9812345678',
            'customer_email' => 'kiran@example.test',
            'fulfillment_type' => 'pickup',
            'payment_method' => 'cod',
            'create_account' => true,
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ])
            ->assertCreated()
            ->assertJsonPath('data.discount_type', 'welcome')
            ->assertJsonPath('data.discount_amount', '150.00')
            ->assertJsonPath('data.total', '850.00')
            ->assertJsonPath('user.role', AccountRole::Customer->value);

        $this->assertNotNull($checkout->json('user.id'));

        // Second order as same customer should NOT receive Welcome Discount again
        $this->postJson("/api/public/nurseries/{$nursery->slug}/cart/items", [
            'nursery_item_id' => $item->id,
            'quantity' => 1,
        ])->assertCreated();

        $this->postJson("/api/public/nurseries/{$nursery->slug}/checkout", [
            'customer_name' => 'Kiran Verma',
            'customer_phone' => '9812345678',
            'fulfillment_type' => 'pickup',
            'payment_method' => 'cod',
        ])
            ->assertCreated()
            ->assertJsonPath('data.discount_amount', '0.00')
            ->assertJsonPath('data.total', '500.00');
    }

    public function test_signed_in_customer_can_apply_coupon_and_cancellation_releases_usage(): void
    {
        [$nursery, $item] = $this->createSellableNurseryItem(['stock' => 10, 'price' => 250]);
        $coupon = Coupon::withoutGlobalScope(NurseryScope::class)->create([
            'nursery_id' => $nursery->id,
            'code' => 'SAVE100',
            'title' => 'Flat ₹100 Off',
            'discount_type' => 'fixed',
            'discount_value' => 100,
            'min_order_amount' => 400,
            'usage_limit' => 5,
            'per_user_limit' => 1,
            'is_active' => true,
        ]);

        $user = User::factory()->customer()->create(['phone' => '9800099988']);

        $this->actingAs($user, 'web')
            ->postJson("/api/public/nurseries/{$nursery->slug}/cart/items", [
                'nursery_item_id' => $item->id,
                'quantity' => 2,
            ])
            ->assertCreated();

        $order = $this->actingAs($user, 'web')
            ->postJson("/api/public/nurseries/{$nursery->slug}/checkout", [
                'customer_name' => $user->name,
                'customer_phone' => $user->phone,
                'fulfillment_type' => 'pickup',
                'payment_method' => 'cod',
                'coupon_code' => 'save100',
            ])
            ->assertCreated()
            ->assertJsonPath('data.discount_type', 'coupon')
            ->assertJsonPath('data.coupon_code', 'SAVE100')
            ->assertJsonPath('data.discount_amount', '100.00')
            ->assertJsonPath('data.total', '400.00');

        $this->assertSame(1, $coupon->fresh()->used_count);

        // Cancelling the order releases coupon usage count
        $bookingId = $order->json('data.id');
        $this->actingAs($user, 'web')
            ->postJson("/api/customer/orders/{$bookingId}/cancel")
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        $this->assertSame(0, $coupon->fresh()->used_count);
    }

    public function test_guest_can_complete_razorpay_checkout_in_same_session(): void
    {
        [$nursery, $item] = $this->createSellableNurseryItem(
            ['stock' => 10, 'price' => 300],
            [
                'razorpay_enabled' => true,
                'razorpay_key_id' => 'rzp_test_guest',
                'razorpay_key_secret' => 'guest_secret_123',
            ],
        );

        Http::fake([
            'https://api.razorpay.com/v1/orders' => Http::response(['id' => 'order_guest_123'], 200),
        ]);

        $this->postJson("/api/public/nurseries/{$nursery->slug}/cart/items", [
            'nursery_item_id' => $item->id,
            'quantity' => 1,
        ])->assertCreated();

        $checkout = $this->postJson("/api/public/nurseries/{$nursery->slug}/checkout", [
            'customer_name' => 'Guest Razorpay Buyer',
            'customer_phone' => '9876501234',
            'fulfillment_type' => 'pickup',
            'payment_method' => 'razorpay',
        ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending_payment');

        $bookingId = $checkout->json('data.id');
        $signature = hash_hmac('sha256', 'order_guest_123|pay_guest_999', 'guest_secret_123');

        $this->postJson("/api/public/nurseries/{$nursery->slug}/payments/razorpay/verify", [
            'booking_id' => $bookingId,
            'razorpay_order_id' => 'order_guest_123',
            'razorpay_payment_id' => 'pay_guest_999',
            'razorpay_signature' => $signature,
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 'confirmed')
            ->assertJsonPath('data.payment_status', 'paid');

        $this->assertSame('paid', Booking::withoutGlobalScope(NurseryScope::class)->findOrFail($bookingId)->payment_status);
    }

    /**
     * @param  array<string, mixed>  $itemAttributes
     * @param  array<string, mixed>  $nurseryAttributes
     * @return array{0: Nursery, 1: NurseryItem}
     */
    private function createSellableNurseryItem(array $itemAttributes = [], array $nurseryAttributes = []): array
    {
        $nursery = Nursery::factory()->create($nurseryAttributes);
        $variety = Variety::factory()->create(['is_active' => true]);

        NurseryVariety::withoutGlobalScope(NurseryScope::class)->create([
            'nursery_id' => $nursery->id,
            'variety_id' => $variety->id,
            'is_active' => true,
        ]);

        $item = NurseryItem::factory()->create([
            'nursery_id' => $nursery->id,
            'variety_id' => $variety->id,
            'is_active' => true,
            ...$itemAttributes,
        ]);

        return [$nursery, $item];
    }
}
