<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // is_admin is not mass-assignable by design, so it is set explicitly
        // rather than leaning on Seeder::unguard() doing it invisibly.
        User::updateOrCreate(
            ['email' => 'admin@brajanimalcare.com'],
            [
                'name' => 'BAC Admin',
                'password' => 'password',
                'phone' => '+91 89237 37924',
                'country' => 'IN',
            ]
        )->promoteToAdmin();

        User::updateOrCreate(
            ['email' => 'donor@example.com'],
            [
                'name' => 'Radha Sharma',
                'password' => 'password',
                'phone' => '+91 98765 43210',
                'address_line1' => '21 Parikrama Marg',
                'city' => 'Vrindavan',
                'state' => 'Uttar Pradesh',
                'postal_code' => '281121',
                'country' => 'IN',
            ]
        );

        $this->call(PlanSeeder::class);
    }
}
