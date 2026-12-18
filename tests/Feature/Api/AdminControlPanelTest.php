<?php

namespace Tests\Feature\Api;

use App\Enums\AccountRole;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\Nursery;
use App\Models\NurseryItem;
use App\Models\Scopes\NurseryScope;
use App\Models\User;
use App\Models\Variety;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class AdminControlPanelTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_super_admin_can_view_platform_dashboard_and_global_orders(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $nursery = Nursery::factory()->create();
        $customerUser = User::factory()->customer()->create(['phone' => '9876543210']);
        $customer = Customer::withoutGlobalScope(NurseryScope::class)->create([
            'nursery_id' => $nursery->id,
            'user_id' => $customerUser->id,
            'name' => $customerUser->name,
            'phone' => '9876543210',
        ]);

        Booking::withoutGlobalScope(NurseryScope::class)->create([
            'order_number' => 'ORD-20261218-TEST01',
            'nursery_id' => $nursery->id,
            'customer_id' => $customer->id,
            'booking_date' => now()->toDateString(),
            'status' => 'confirmed',
            'source' => 'online',
            'fulfillment_type' => 'pickup',
            'payment_method' => 'cod',
            'payment_status' => 'unpaid',
            'total' => '500.00',
        ]);

        $this->actingAs($superAdmin, 'web')
            ->getJson('/api/admin/dashboard')
            ->assertOk()
            ->assertJsonPath('data.summary.nurseries_total', 1)
            ->assertJsonPath('data.summary.customers_total', 1)
            ->assertJsonPath('data.summary.online_orders_total', 1);

        $this->actingAs($superAdmin, 'web')
            ->getJson('/api/admin/orders?source=online&search=TEST01')
            ->assertOk()
            ->assertJsonPath('data.0.order_number', 'ORD-20261218-TEST01');
    }

    public function test_super_admin_can_list_create_update_and_suspend_users_but_cannot_suspend_self(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $nursery = Nursery::factory()->create();
        $customer = User::factory()->customer()->create(['name' => 'Kisan Buyer']);

        $this->actingAs($superAdmin, 'web')
            ->getJson('/api/admin/users?role=customer')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Kisan Buyer');

        $created = $this->actingAs($superAdmin, 'web')
            ->postJson('/api/admin/users', [
                'role' => AccountRole::Manager->value,
                'nursery_id' => $nursery->id,
                'name' => 'Second Manager',
                'email' => 'manager2@example.test',
                'password' => 'strongpassword123',
                'password_confirmation' => 'strongpassword123',
            ])
            ->assertCreated()
            ->assertJsonPath('data.role', 'manager')
            ->assertJsonPath('data.nursery_id', $nursery->id);

        $managerId = $created->json('data.id');

        $this->actingAs($superAdmin, 'web')
            ->patchJson("/api/admin/users/{$managerId}", [
                'name' => 'Second Manager',
                'email' => 'manager2@example.test',
                'nursery_id' => $nursery->id,
                'is_active' => false,
            ])
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        $this->actingAs($superAdmin, 'web')
            ->patchJson("/api/admin/users/{$superAdmin->id}", [
                'name' => $superAdmin->name,
                'email' => $superAdmin->email,
                'is_active' => false,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['is_active']);

        $this->assertFalse(User::findOrFail($managerId)->is_active);
        $this->assertTrue($customer->fresh()->is_active);
    }

    public function test_super_admin_can_override_nursery_store_settings_and_moderate_items(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $nursery = Nursery::factory()->create();
        $variety = Variety::factory()->create();
        $item = NurseryItem::factory()->create([
            'nursery_id' => $nursery->id,
            'variety_id' => $variety->id,
            'is_active' => true,
        ]);

        $this->actingAs($superAdmin, 'web')
            ->getJson("/api/admin/nurseries/{$nursery->id}")
            ->assertOk()
            ->assertJsonPath('stats.items_total', 1);

        $this->actingAs($superAdmin, 'web')
            ->patchJson("/api/admin/nurseries/{$nursery->id}", [
                'online_orders_enabled' => false,
                'delivery_enabled' => false,
                'delivery_fee' => 120,
            ])
            ->assertOk()
            ->assertJsonPath('data.online_orders_enabled', false)
            ->assertJsonPath('data.delivery_enabled', false);

        $this->actingAs($superAdmin, 'web')
            ->patchJson("/api/admin/nurseries/{$nursery->id}/items/{$item->id}", [
                'is_active' => false,
            ])
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        $this->assertFalse(NurseryItem::withoutGlobalScope(NurseryScope::class)->findOrFail($item->id)->is_active);
    }
}
