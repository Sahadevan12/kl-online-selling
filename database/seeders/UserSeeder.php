<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Demo accounts. All use the password "password" — change them before going live.
 */
class UserSeeder extends Seeder
{
    public function run(): void
    {
        $accounts = [
            ['name' => 'Shop Owner', 'email' => 'owner@luckydesk.test', 'phone' => '9847000001', 'role' => Role::Owner],
            ['name' => 'Anu Counter', 'email' => 'anu@luckydesk.test', 'phone' => '9847000002', 'role' => Role::Employee],
            ['name' => 'Biju Counter', 'email' => 'biju@luckydesk.test', 'phone' => '9847000003', 'role' => Role::Employee],
        ];

        foreach ($accounts as $account) {
            $user = User::updateOrCreate(
                ['email' => $account['email']],
                [
                    'name' => $account['name'],
                    'phone' => $account['phone'],
                    'password' => 'password',
                    'is_active' => true,
                    'email_verified_at' => now(),
                ],
            );

            $user->syncRoles([$account['role']->value]);
        }
    }
}
