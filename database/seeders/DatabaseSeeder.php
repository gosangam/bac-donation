<?php

namespace Database\Seeders;

use App\Models\Plan;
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

        // Amounts in paise. Names, amounts and descriptions are the monthly
        // options on the main website's contribute page. Gateway ids are
        // intentionally blank — each has to be created in that gateway's own
        // dashboard and pasted in under Admin → Plans.
        $plans = [
            ['monthly-500', 'Monthly Seva', 50000, 'Contribute ₹500 monthly', 1],
            ['monthly-1000', 'Monthly Seva', 100000, 'Contribute ₹1,000 monthly', 2],
            ['monthly-2000', 'Monthly Seva', 200000, 'Contribute ₹2,000 monthly', 3],
            ['monthly-3000', 'Monthly Seva', 300000, 'Contribute ₹3,000 monthly', 4],
            ['monthly-3500', 'Monthly Seva', 350000, 'Contribute ₹3,500 monthly', 5],
            ['monthly-2500', 'One Day of Treatments', 250000, 'Contribute ₹2,500 monthly', 6],
            ['monthly-17500', 'One Week of Treatments', 1750000, 'Contribute ₹17,500 monthly', 7],
        ];

        foreach ($plans as [$slug, $name, $amount, $description, $sort]) {
            Plan::updateOrCreate(['slug' => $slug], [
                'name' => $name,
                'description' => $description,
                'amount' => $amount,
                'currency' => 'INR',
                'interval' => 'monthly',
                'interval_count' => 1,
                'is_active' => true,
                'sort_order' => $sort,
            ]);
        }

        // Earlier seeds offered a yearly plan under "Every month"; retire it.
        Plan::where('slug', 'yearly-12000')->update(['is_active' => false]);
    }
}
