<?php

namespace Tests\Feature\Api;

use App\Models\Booking;
use App\Models\BookingLine;
use App\Models\Customer;
use App\Models\Nursery;
use App\Models\NurseryItem;
use App\Models\Scopes\NurseryScope;
use App\Models\User;
use App\Models\Variety;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CustomerAccountTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_customer_can_view_and_update_profile_and_password(): void
    {
        $customerUser = User::factory()->customer()->create([
            'name' => 'Ramesh',
            'phone' => '9876543210',
            'password' => 'oldpass123',
        ]);

        $this->actingAs($customerUser, 'web')
            ->getJson('/api/customer/profile')
            ->assertOk()
            ->assertJsonPath('data.user.name', 'Ramesh')
            ->assertJsonPath('data.stats.orders_count', 0);

        $this->actingAs($customerUser, 'web')
            ->patchJson('/api/customer/profile', [
                'name' => 'Ramesh Thakur',
                'phone' => '9876543210',
                'email' => 'ramesh@example.test',
                'village_city' => 'Kotgarh',
                'default_address' => 'Kotgarh, Shimla 172024',
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Ramesh Thakur')
            ->assertJsonPath('data.default_address', 'Kotgarh, Shimla 172024');

        $this->actingAs($customerUser, 'web')
            ->patchJson('/api/customer/password', [
                'current_password' => 'wrongpass',
                'password' => 'newpass123',
                'password_confirmation' => 'newpass123',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['current_password']);

        $this->actingAs($customerUser, 'web')
            ->patchJson('/api/customer/password', [
                'current_password' => 'oldpass123',
                'password' => 'newpass123',
                'password_confirmation' => 'newpass123',
            ])
            ->assertOk();

        $this->assertTrue(Hash::check('newpass123', $customerUser->fresh()->password));
    }

    public function test_customer_can_cancel_own_unpaid_confirmed_order_and_release_reserved_stock(): void
    {
        $nursery = Nursery::factory()->create();
        $variety = Variety::factory()->create();
        $item = NurseryItem::factory()->create([
            'nursery_id' => $nursery->id,
            'variety_id' => $variety->id,
            'stock' => 10,
            'reserved_stock' => 4,
        ]);

        $customerUser = User::factory()->customer()->create(['phone' => '9811122233']);
        $customer = Customer::withoutGlobalScope(NurseryScope::class)->create([
            'nursery_id' => $nursery->id,
            'user_id' => $customerUser->id,
            'name' => $customerUser->name,
            'phone' => '9811122233',
        ]);

        $booking = Booking::withoutGlobalScope(NurseryScope::class)->create([
            'order_number' => 'ORD-20261218-CANCEL',
            'nursery_id' => $nursery->id,
            'customer_id' => $customer->id,
            'booking_date' => now()->toDateString(),
            'status' => 'confirmed',
            'source' => 'online',
            'total' => '400.00',
        ]);

        BookingLine::withoutGlobalScope(NurseryScope::class)->create([
            'nursery_id' => $nursery->id,
            'booking_id' => $booking->id,
            'nursery_item_id' => $item->id,
            'item_description' => 'Apple · Test',
            'quantity' => 4,
            'rate' => '100.00',
            'line_total' => '400.00',
        ]);

        $this->actingAs($customerUser, 'web')
            ->postJson("/api/customer/orders/{$booking->id}/cancel")
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        $this->assertSame(0, NurseryItem::withoutGlobalScope(NurseryScope::class)->findOrFail($item->id)->reserved_stock);

        $otherUser = User::factory()->customer()->create(['phone' => '9899988877']);
        $this->actingAs($otherUser, 'web')
            ->postJson("/api/customer/orders/{$booking->id}/cancel")
            ->assertNotFound();
    }
}
