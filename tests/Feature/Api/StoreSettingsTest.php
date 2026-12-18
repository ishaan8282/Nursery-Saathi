<?php

namespace Tests\Feature\Api;

use App\Models\Nursery;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class StoreSettingsTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_manager_can_view_and_update_nursery_store_settings_without_exposing_secrets(): void
    {
        $nursery = Nursery::factory()->create();
        $manager = User::factory()->create(['nursery_id' => $nursery->id]);

        $this->actingAs($manager, 'web')
            ->getJson('/api/store-settings')
            ->assertOk()
            ->assertJsonPath('data.pickup_enabled', true)
            ->assertJsonPath('data.delivery_enabled', true)
            ->assertJsonMissing(['razorpay_key_secret']);

        $this->actingAs($manager, 'web')
            ->patchJson('/api/store-settings', [
                'online_orders_enabled' => true,
                'cod_enabled' => true,
                'pickup_enabled' => true,
                'delivery_enabled' => false,
                'delivery_fee' => 0,
                'razorpay_enabled' => true,
                'razorpay_key_id' => 'rzp_test_123456',
                'razorpay_key_secret' => 'secret_value_abc',
            ])
            ->assertOk()
            ->assertJsonPath('data.delivery_enabled', false)
            ->assertJsonPath('data.razorpay_enabled', true)
            ->assertJsonPath('data.has_razorpay_key_secret', true)
            ->assertJsonMissing(['razorpay_key_secret' => 'secret_value_abc']);

        $freshNursery = $nursery->fresh();
        $this->assertFalse($freshNursery->delivery_enabled);
        $this->assertSame('secret_value_abc', $freshNursery->razorpay_key_secret);
    }

    public function test_manager_cannot_enable_online_orders_without_pickup_or_delivery(): void
    {
        $nursery = Nursery::factory()->create();
        $manager = User::factory()->create(['nursery_id' => $nursery->id]);

        $this->actingAs($manager, 'web')
            ->patchJson('/api/store-settings', [
                'online_orders_enabled' => true,
                'cod_enabled' => true,
                'pickup_enabled' => false,
                'delivery_enabled' => false,
                'delivery_fee' => 50,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['pickup_enabled']);
    }

    public function test_super_admin_cannot_access_manager_store_settings(): void
    {
        $superAdmin = User::factory()->superAdmin()->make();

        $this->actingAs($superAdmin, 'web')
            ->getJson('/api/store-settings')
            ->assertForbidden();
    }
}
