<?php

namespace Tests\Feature;

use App\Models\Plan;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlanSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_overseas_donors_are_offered_only_the_dollar_plans(): void
    {
        $this->seed(PlanSeeder::class);

        $plans = $this->withHeader('CF-IPCountry', 'US')->get('/')->assertOk()->viewData('plans');

        $amounts = [2500, 5000, 10000, 20000, 50000, 100000];
        $this->assertSame(['USD'], $plans->pluck('currency')->unique()->values()->all());
        $this->assertSame($amounts, $plans->where('interval', 'monthly')->pluck('amount')->values()->all());
        $this->assertSame($amounts, $plans->where('interval', 'yearly')->pluck('amount')->values()->all());
    }

    public function test_indian_donors_are_offered_only_the_rupee_plans(): void
    {
        $this->seed(PlanSeeder::class);

        $plans = $this->withHeader('CF-IPCountry', 'IN')->get('/')->assertOk()->viewData('plans');

        $this->assertSame(
            [50000, 100000, 200000, 300000, 350000, 250000, 1750000],
            $plans->pluck('amount')->all(),
        );
        $this->assertSame(['INR'], $plans->pluck('currency')->unique()->values()->all());
    }

    public function test_reseeding_clears_an_old_dollar_price_but_keeps_gateway_ids(): void
    {
        $this->seed(PlanSeeder::class);
        $plan = Plan::where('slug', 'monthly-500')->firstOrFail();
        $plan->update(['amount_usd' => 600, 'gateway_plan_ids' => ['razorpay' => 'plan_x']]);

        $this->seed(PlanSeeder::class);

        $plan->refresh();
        $this->assertNull($plan->amount_usd);
        $this->assertSame('plan_x', $plan->gatewayPlanId('razorpay'));
        $this->assertSame(19, Plan::count());
    }
}
