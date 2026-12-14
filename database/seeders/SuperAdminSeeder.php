<?php

namespace Database\Seeders;

use App\Enums\AccountRole;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class SuperAdminSeeder extends Seeder
{
    public function run(): void
    {
        $email = config('app.super_admin_email');

        if (! $email) {
            return;
        }

        $password = config('app.super_admin_password');

        if (! $password) {
            throw new RuntimeException('Set SUPER_ADMIN_PASSWORD before creating the first super admin.');
        }

        $existingUser = User::withTrashed()->where('email', $email)->first();

        if ($existingUser) {
            if (! $existingUser->isSuperAdmin()) {
                throw new RuntimeException('SUPER_ADMIN_EMAIL is already assigned to a non-admin user.');
            }

            return;
        }

        User::create([
            'name' => config('app.super_admin_name', 'Super Admin'),
            'email' => $email,
            'password' => $password,
            'role' => AccountRole::SuperAdmin,
            'is_active' => true,
        ]);
    }
}
