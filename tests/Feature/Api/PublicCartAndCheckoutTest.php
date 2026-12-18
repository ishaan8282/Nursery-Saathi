<?php

namespace Tests\Feature\Api;

use App\Enums\AccountRole;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\Nursery;
use App\Models\NurseryItem;
use App\Models\NurseryVariety;
use App\Models\Scopes\NurseryScope;
use App\Models\User;
use App\Models\Variety;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class PublicCartAndCheckoutTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_guest_can_add_update_and_remove_items_within_available_stock(): void
    {
        [$nursery, $item] = $this->createSellableNurseryItem(['stock' => 5, 'reserved_stock' => 2, 'price' => 150]);

        $this->postJson("/api/public/nurseries/{$nursery->slug}/cart/items", [
            'nursery_item_id' => $item->id,
            'quantity' => 2,
        ])
            ->assertCreated()
            ->assertJsonPath('data.items_count', 2)
            ->assertJsonPath('data.subtotal', '300.00');

        $this->postJson("/api/public/nurseries/{$nursery->slug}/cart/items", [
            'nursery_item_id' => $item->id,
            'quantity' => 2,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['quantity']);

        $cartResponse = $this->getJson("/api/public/nurseries/{$nursery->slug}/cart")->assertOk();
        $cartItemId = $cartResponse->json('data.items.0.id');

        $this->patchJson("/api/public/nurseries/{$nursery->slug}/cart/items/{$cartItemId}", [
            'quantity' => 3,
        ])
            ->assertOk()
            ->assertJsonPath('data.items_count', 3)
            ->assertJsonPath('data.subtotal', '450.00');

        $this->deleteJson("/api/public/nurseries/{$nursery->slug}/cart/items/{$cartItemId}")
            ->assertOk()
            ->assertJsonPath('data.items_count', 0);
    }

    public function test_guest_can_checkout_without_authentication_and_cannot_use_member_coupons(): void
    {
        [$nursery, $item] = $this->createSellableNurseryItem(
            ['stock' => 10, 'price' => 100],
            ['welcome_discount_enabled' => true, 'welcome_discount_percent' => 20],
        );

        $this->postJson("/api/public/nurseries/{$nursery->slug}/cart/items", [
            'nursery_item_id' => $item->id,
            'quantity' => 2,
        ])->assertCreated();

        $this->postJson("/api/public/nurseries/{$nursery->slug}/checkout", [
            'customer_name' => 'Guest User',
            'customer_phone' => '9876543210',
            'fulfillment_type' => 'pickup',
            'payment_method' => 'cod',
            'coupon_code' => 'ANYCODE',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['coupon_code']);

        $this->postJson("/api/public/nurseries/{$nursery->slug}/checkout", [
            'customer_name' => 'Guest User',
            'customer_phone' => '9876543210',
            'customer_email' => 'guest@example.test',
            'fulfillment_type' => 'pickup',
            'payment_method' => 'cod',
        ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'confirmed')
            ->assertJsonPath('data.discount_amount', '0.00')
            ->assertJsonPath('data.total', '200.00')
            ->assertJsonPath('data.guest_email', 'guest@example.test');
    }

    public function test_guest_cart_merges_on_phone_registration_and_checkout_creates_linked_order(): void
    {
        [$nursery, $item] = $this->createSellableNurseryItem(['stock' => 10, 'reserved_stock' => 1, 'price' => 200]);

        $this->postJson("/api/public/nurseries/{$nursery->slug}/cart/items", [
            'nursery_item_id' => $item->id,
            'quantity' => 4,
        ])->assertCreated();

        $this->postJson('/api/customer/register', [
            'name' => 'Ramesh Thakur',
            'phone' => '98765 43210',
            'email' => '',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ])
            ->assertCreated()
            ->assertJsonPath('data.role', AccountRole::Customer->value)
            ->assertJsonPath('data.phone', '9876543210');

        $this->getJson("/api/public/nurseries/{$nursery->slug}/cart")
            ->assertOk()
            ->assertJsonPath('data.items_count', 4);

        $checkout = $this->postJson("/api/public/nurseries/{$nursery->slug}/checkout", [
            'customer_name' => 'Ramesh Thakur',
            'customer_phone' => '9876543210',
            'fulfillment_type' => 'pickup',
            'payment_method' => 'cod',
        ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'confirmed')
            ->assertJsonPath('data.source', 'online')
            ->assertJsonPath('data.fulfillment_type', 'pickup')
            ->assertJsonPath('data.delivery_fee', '0.00')
            ->assertJsonPath('data.total', '800.00');

        $orderNumber = $checkout->json('data.order_number');
        $this->assertNotNull($orderNumber);

        $refreshedItem = NurseryItem::withoutGlobalScope(NurseryScope::class)->findOrFail($item->id);
        $this->assertSame(5, $refreshedItem->reserved_stock);

        $user = User::query()->where('phone', '9876543210')->firstOrFail();
        $customer = Customer::withoutGlobalScope(NurseryScope::class)
            ->where('nursery_id', $nursery->id)
            ->where('user_id', $user->id)
            ->first();
        $this->assertNotNull($customer);

        $booking = Booking::withoutGlobalScope(NurseryScope::class)->firstOrFail();
        $this->assertSame('online', $booking->source);
        $this->assertSame($customer->id, $booking->customer_id);

        $this->getJson('/api/customer/orders')
            ->assertOk()
            ->assertJsonPath('data.0.order_number', $orderNumber);

        $this->getJson("/api/public/nurseries/{$nursery->slug}/cart")
            ->assertOk()
            ->assertJsonPath('data.items_count', 0);
    }

    public function test_delivery_checkout_adds_delivery_fee_and_requires_address_when_enabled(): void
    {
        [$nursery, $item] = $this->createSellableNurseryItem(
            ['stock' => 10, 'price' => 120],
            ['pickup_enabled' => true, 'delivery_enabled' => true, 'delivery_fee' => '75.00'],
        );
        $customerUser = User::factory()->customer()->create(['phone' => '9811122233']);

        $this->actingAs($customerUser, 'web')
            ->postJson("/api/public/nurseries/{$nursery->slug}/cart/items", [
                'nursery_item_id' => $item->id,
                'quantity' => 2,
            ])
            ->assertCreated();

        $this->actingAs($customerUser, 'web')
            ->postJson("/api/public/nurseries/{$nursery->slug}/checkout", [
                'customer_name' => 'Sita Devi',
                'customer_phone' => '9811122233',
                'fulfillment_type' => 'delivery',
                'payment_method' => 'cod',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['shipping_address']);

        $this->actingAs($customerUser, 'web')
            ->postJson("/api/public/nurseries/{$nursery->slug}/checkout", [
                'customer_name' => 'Sita Devi',
                'customer_phone' => '9811122233',
                'fulfillment_type' => 'delivery',
                'shipping_address' => 'Kotgarh, Shimla 172024',
                'payment_method' => 'cod',
            ])
            ->assertCreated()
            ->assertJsonPath('data.fulfillment_type', 'delivery')
            ->assertJsonPath('data.delivery_fee', '75.00')
            ->assertJsonPath('data.total', '315.00')
            ->assertJsonPath('data.shipping_address', 'Kotgarh, Shimla 172024');
    }

    public function test_pickup_only_nursery_rejects_delivery_checkout(): void
    {
        [$nursery, $item] = $this->createSellableNurseryItem(
            ['stock' => 10, 'price' => 100],
            ['pickup_enabled' => true, 'delivery_enabled' => false],
        );
        $customerUser = User::factory()->customer()->create(['phone' => '9800011122']);

        $this->actingAs($customerUser, 'web')
            ->postJson("/api/public/nurseries/{$nursery->slug}/cart/items", [
                'nursery_item_id' => $item->id,
                'quantity' => 1,
            ])
            ->assertCreated();

        $this->actingAs($customerUser, 'web')
            ->postJson("/api/public/nurseries/{$nursery->slug}/checkout", [
                'customer_name' => 'Mohan Lal',
                'customer_phone' => '9800011122',
                'fulfillment_type' => 'delivery',
                'shipping_address' => 'Shimla',
                'payment_method' => 'cod',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['fulfillment_type']);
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
