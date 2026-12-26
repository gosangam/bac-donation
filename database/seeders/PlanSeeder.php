<?php

namespace Database\Seeders;

use App\Models\Plan;
use Illuminate\Database\Seeder;

/**
 * The recurring options on the main website's contribute page. Safe to run on
 * its own (`db:seed --class=PlanSeeder`) and to re-run: plans are matched by
 * slug, and gateway ids are never touched — each has to be created in that
 * gateway's own dashboard and pasted in under Admin → Plans.
 */
class PlanSeeder extends Seeder
{
    /** Whole dollars, as suggested on the website's Donorbox form for overseas donors. */
    private const USD_AMOUNTS = [25, 50, 100, 200, 500, 1000];

    public function run(): void
    {
        $this->seedRupeePlans();
        $this->seedDollarPlans();

        // Earlier seeds offered a yearly plan under "Every month"; retire it.
        Plan::where('slug', 'yearly-12000')->update(['is_active' => false]);
    }

    private function seedRupeePlans(): void
    {
        // Amounts in paise. Names, amounts and descriptions are those of the
        // website's Razorpay subscription buttons.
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
            $this->savePlan($slug, $name, $amount, 'INR', 'monthly', $description, $sort);
        }
    }

    private function seedDollarPlans(): void
    {
        $sort = 11;

        foreach (['monthly' => 'monthly', 'yearly' => 'annually'] as $interval => $adverb) {
            foreach (self::USD_AMOUNTS as $dollars) {
                $this->savePlan(
                    "usd-{$interval}-{$dollars}",
                    'Street Animal Care',
                    $dollars * 100,
                    'USD',
                    $interval,
                    'Contribute $'.number_format($dollars).' '.$adverb,
                    $sort++,
                );
            }
        }
    }

    private function savePlan(
        string $slug,
        string $name,
        int $amount,
        string $currency,
        string $interval,
        string $description,
        int $sort,
    ): void {
        Plan::updateOrCreate(['slug' => $slug], [
            'name' => $name,
            'description' => $description,
            'amount' => $amount,
            'currency' => $currency,
            // Overseas donors have their own USD plans, so a rupee plan must
            // not also carry a dollar price.
            'amount_usd' => null,
            'interval' => $interval,
            'interval_count' => 1,
            'is_active' => true,
            'sort_order' => $sort,
        ]);
    }
}
