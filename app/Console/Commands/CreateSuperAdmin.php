<?php

namespace App\Console\Commands;

use App\Enums\AccountRole;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

#[Signature('app:create-super-admin')]
#[Description('Create the first super admin account')]
class CreateSuperAdmin extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        if (User::query()->where('role', AccountRole::SuperAdmin->value)->exists()) {
            $this->error('A super admin account already exists. Ask an existing admin to create user accounts.');

            return self::FAILURE;
        }

        $name = trim((string) $this->ask('Your name'));
        $email = trim((string) $this->ask('Your email'));
        $password = (string) $this->secret('Choose a password (at least 12 characters)');
        $passwordConfirmation = (string) $this->secret('Repeat password');

        $validator = Validator::make(
            ['name' => $name, 'email' => $email, 'password' => $password],
            [
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'email', 'max:255', 'unique:users,email'],
                'password' => ['required', 'string', 'min:12'],
            ],
        );

        if ($validator->fails() || ! hash_equals($password, $passwordConfirmation)) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            if (! hash_equals($password, $passwordConfirmation)) {
                $this->error('The passwords do not match.');
            }

            return self::FAILURE;
        }

        User::create([
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'role' => AccountRole::SuperAdmin,
            'is_active' => true,
        ]);

        $this->info('Super admin created. You can now sign in.');

        return self::SUCCESS;
    }
}
