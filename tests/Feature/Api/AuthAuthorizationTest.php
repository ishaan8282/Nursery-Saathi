<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Tests\TestCase;

class AuthAuthorizationTest extends TestCase
{
    public function test_logout_invalidates_the_session_and_protected_api_requests_return_401(): void
    {
        $user = new class extends User
        {
            public function save(array $options = []): bool
            {
                return true;
            }
        };
        $user->forceFill([
            'id' => 1,
            'name' => 'Test Admin',
            'email' => 'admin@example.test',
            'role' => 'super_admin',
            'is_active' => true,
        ]);

        $this->actingAs($user, 'web')
            ->postJson('/api/logout')
            ->assertNoContent();

        $this->assertGuest('web');
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/me')->assertUnauthorized();
    }

    public function test_manager_cannot_access_super_admin_routes_or_apis(): void
    {
        $manager = User::factory()->make(['nursery_id' => null]);

        $this->actingAs($manager, 'web')
            ->get('/app/admin/nurseries')
            ->assertForbidden();

        $this->getJson('/api/admin/nurseries')->assertForbidden();
    }

    public function test_super_admin_cannot_access_manager_routes_or_apis(): void
    {
        $superAdmin = User::factory()->superAdmin()->make();

        $this->actingAs($superAdmin, 'web')
            ->get('/app/manager/stock')
            ->assertForbidden();

        $this->getJson('/api/items')->assertForbidden();
        $this->getJson('/api/customer/profile')->assertForbidden();
    }

    public function test_guests_are_redirected_away_from_role_specific_pages(): void
    {
        $this->get('/app/admin/nurseries')->assertRedirect(route('login'));
        $this->get('/app/manager/stock')->assertRedirect(route('login'));
    }

    public function test_customer_cannot_access_admin_or_manager_routes_or_apis(): void
    {
        $customer = User::factory()->customer()->make();

        $this->actingAs($customer, 'web')
            ->get('/app/admin/nurseries')
            ->assertForbidden();

        $this->get('/app/manager/stock')->assertForbidden();
        $this->getJson('/api/admin/nurseries')->assertForbidden();
        $this->getJson('/api/admin/dashboard')->assertForbidden();
        $this->getJson('/api/admin/users')->assertForbidden();
        $this->getJson('/api/admin/orders')->assertForbidden();
        $this->getJson('/api/items')->assertForbidden();
        $this->getJson('/api/bookings')->assertForbidden();
        $this->getJson('/api/me')->assertOk()->assertJsonPath('data.role', 'customer');
    }
}
