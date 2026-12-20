<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\Transaction;
use App\Models\User;
use App\Support\RescueGallery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class DonationPageTest extends TestCase
{
    use RefreshDatabase;

    private function transaction(array $overrides = []): Transaction
    {
        return Transaction::create(array_merge([
            'user_id' => null, 'gateway' => 'razorpay', 'type' => 'one_off',
            'reference' => Transaction::newReference(),
            'amount' => 50000, 'currency' => 'INR', 'status' => 'pending',
            'purpose' => 'General Donation',
            'donor_name' => 'Radha Sharma', 'donor_email' => 'radha@example.com',
        ], $overrides));
    }

    /** Session that makes this visitor the guest who started the payment. */
    private function asOwner(Transaction $transaction): static
    {
        return $this->withSession(['guest_transactions' => [$transaction->id]]);
    }

    // ── The form ────────────────────────────────────────────────────────────

    public function test_a_guest_is_offered_an_optional_sign_in_on_the_details_step(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee(e(route('login', ['from' => 'give'])), false)
            ->assertSee('Donated before?');
    }

    public function test_a_signed_in_donor_is_not_asked_to_sign_in_and_is_prefilled(): void
    {
        $donor = User::factory()->create(['name' => 'Meera Das', 'email' => 'meera@example.com']);

        $this->actingAs($donor)->get('/')
            ->assertOk()
            ->assertDontSee('Donated before?')
            ->assertSee('Signed in as')
            ->assertSee('value="Meera Das"', false);
    }

    public function test_the_sign_in_link_returns_the_donor_to_the_form_afterwards(): void
    {
        $this->get(route('login', ['from' => 'give']))
            ->assertOk()
            ->assertSessionHas('url.intended', route('checkout.choose'));
    }

    public function test_a_plain_sign_in_visit_does_not_redirect_to_the_form(): void
    {
        $this->get(route('login'))->assertOk()->assertSessionMissing('url.intended');
    }

    public function test_monthly_plans_appear_only_when_priced_in_the_chosen_currency(): void
    {
        Plan::create([
            'name' => 'Monthly Seva', 'slug' => 'monthly-seva', 'amount' => 50000, 'currency' => 'INR',
            'interval' => 'monthly', 'interval_count' => 1, 'is_active' => true,
        ]);

        $this->get('/')->assertSee('data-plan="monthly-seva"', false);
        $this->withSession(['give.currency' => 'USD'])->get('/')
            ->assertDontSee('data-plan="monthly-seva"', false);
    }

    public function test_the_footer_shows_the_emergency_number_and_both_offices(): void
    {
        config([
            'payments.org.phone' => '+91 89237 37924',
            'payments.org.receipt_phone' => '+91 72170 15360',
            'payments.org.address' => 'Shanti Kutir, Radharaman Ji, Vrindavan',
            'payments.org.work_address' => 'Bhakti Dhama, Raman Reiti, Vrindavan',
        ]);

        $this->get('/')
            ->assertOk()
            ->assertSeeInOrder(['Emergency', '+91 89237 37924'])
            ->assertDontSee('+91 72170 15360')
            ->assertSeeInOrder(['Work office', 'Bhakti Dhama, Raman Reiti, Vrindavan'])
            ->assertSeeInOrder(['Registered office', 'Shanti Kutir, Radharaman Ji, Vrindavan']);
    }

    private function plan(string $slug, string $interval, bool $active = true): Plan
    {
        return Plan::create([
            'name' => ucfirst($interval).' plan', 'slug' => $slug, 'amount' => 50000, 'currency' => 'INR',
            'interval' => $interval, 'interval_count' => 1, 'is_active' => $active,
        ]);
    }

    public function test_a_yearly_plan_gets_its_own_tab_apart_from_the_monthly_ones(): void
    {
        $this->plan('monthly-500', 'monthly');
        $this->plan('yearly-12000', 'yearly');

        $page = $this->get('/')->assertOk()
            ->assertSee('data-tab="monthly"', false)
            ->assertSee('data-tab="yearly"', false)
            ->assertSee('Every year');

        $html = $page->getContent();
        $this->assertStringContainsString('data-plan="yearly-12000" data-plan-cycle="yearly"', $html);
        $this->assertStringContainsString('data-plan="monthly-500" data-plan-cycle="monthly"', $html);

        // Each plan sits in its own cycle's panel.
        $monthlyPanel = substr($html, strpos($html, 'data-panel="monthly"'), strpos($html, 'data-panel="yearly"') - strpos($html, 'data-panel="monthly"'));
        $this->assertStringNotContainsString('yearly-12000', $monthlyPanel);
    }

    public function test_there_is_no_yearly_tab_without_an_active_yearly_plan(): void
    {
        $this->plan('monthly-500', 'monthly');
        $this->plan('yearly-12000', 'yearly', active: false);

        $this->get('/')->assertOk()
            ->assertSee('data-tab="monthly"', false)
            ->assertDontSee('data-tab="yearly"', false);
    }

    public function test_a_plan_on_a_cycle_with_no_tab_is_left_off(): void
    {
        $this->plan('weekly-100', 'weekly');

        $this->get('/')->assertOk()->assertDontSee('data-plan="weekly-100"', false);
    }

    public function test_titled_one_off_amounts_show_their_title_and_description(): void
    {
        config(['payments.one_off.presets' => [
            ['amount' => 250000, 'title' => 'Milk for Dogs', 'description' => 'Milk for Dogs'],
            ['amount' => 750000, 'title' => 'Dogs and Monkeys', 'description' => 'Paneer for Dogs and fruits for Monkeys'],
        ]]);

        $this->get('/')
            ->assertOk()
            ->assertSee('data-preset="250000"', false)
            ->assertSee('Milk for Dogs')
            ->assertSee('Dogs and Monkeys')
            ->assertSee('Paneer for Dogs and fruits for Monkeys')
            // The second preset is the one chosen when the page opens.
            ->assertSee('name="amount" value="750000"', false);
    }

    public function test_the_second_step_is_called_your_details(): void
    {
        $this->get('/')->assertOk()->assertSee('2. Your details');
    }

    public function test_a_rejected_submit_reopens_the_form_at_the_step_with_the_error(): void
    {
        $this->from('/')->post(route('checkout.start'), [
            'kind' => 'one_off', 'amount' => 50000, 'currency' => 'INR', 'gateway' => 'razorpay',
            'name' => 'Radha', 'email' => 'not-an-email', 'phone' => '1',
        ])->assertRedirect('/');

        $this->followingRedirects()->from('/')->post(route('checkout.start'), [
            'kind' => 'one_off', 'amount' => 50000, 'currency' => 'INR', 'gateway' => 'razorpay',
            'name' => 'Radha', 'email' => 'not-an-email', 'phone' => '1',
        ])->assertSee('data-start-step="2"', false);
    }

    // ── The carousel ────────────────────────────────────────────────────────

    public function test_recent_rescue_photos_fill_the_carousel_with_captions(): void
    {
        $directory = storage_path('framework/testing/public');
        File::ensureDirectoryExists($directory.'/'.RescueGallery::DIRECTORY);
        File::put($directory.'/'.RescueGallery::DIRECTORY.'/monkey-freed-from-wire.jpg', 'x');
        File::put($directory.'/'.RescueGallery::DIRECTORY.'/notes.txt', 'not an image');
        $this->app->usePublicPath($directory);

        try {
            $this->get('/')
                ->assertSee('data-rescue-carousel', false)
                ->assertSee('Monkey freed from wire')
                ->assertDontSee('notes');
        } finally {
            File::deleteDirectory($directory);
        }
    }

    public function test_with_no_photos_the_carousel_is_left_out(): void
    {
        $directory = storage_path('framework/testing/empty-public');
        File::ensureDirectoryExists($directory);
        $this->app->usePublicPath($directory);

        try {
            $this->get('/')->assertOk()->assertDontSee('data-rescue-carousel', false);
        } finally {
            File::deleteDirectory($directory);
        }
    }

    // ── The result screen ───────────────────────────────────────────────────

    public function test_a_paid_donation_shows_the_thank_you_screen(): void
    {
        $txn = $this->transaction(['status' => 'paid', 'paid_at' => now(), 'receipt_no' => 'BAC/2026-27/0001']);

        $this->asOwner($txn)->get(route('checkout.result', $txn))
            ->assertOk()
            ->assertSee('Thank you, Radha')
            ->assertSee('radha@example.com')
            ->assertSee(route('transactions.receipt', $txn), false);
    }

    public function test_a_pending_donation_says_it_is_confirming_not_failed(): void
    {
        $txn = $this->transaction();

        $this->asOwner($txn)->get(route('checkout.result', $txn))
            ->assertOk()
            ->assertSee('Confirming your payment')
            ->assertDontSee("didn't go through");
    }

    public function test_a_failed_donation_says_so_and_offers_another_try(): void
    {
        $txn = $this->transaction(['status' => 'failed']);

        $this->asOwner($txn)->withSession(['payment_error' => 'Your card was declined.'])
            ->get(route('checkout.result', $txn))
            ->assertOk()
            ->assertSee("Your payment didn't go through")
            ->assertSee('Your card was declined.')
            ->assertSee($txn->reference)
            ->assertSee('Try again');
    }

    public function test_a_cancelled_donation_says_nothing_was_charged(): void
    {
        $txn = $this->transaction(['status' => 'cancelled']);

        $this->asOwner($txn)->get(route('checkout.result', $txn))
            ->assertOk()
            ->assertSee('Payment cancelled')
            ->assertSee('nothing has been charged');
    }

    public function test_someone_else_cannot_open_the_result_of_a_donation(): void
    {
        $txn = $this->transaction(['status' => 'paid', 'paid_at' => now()]);

        $this->get(route('checkout.result', $txn))->assertForbidden();
        $this->post(route('checkout.failed', $txn))->assertForbidden();
    }

    public function test_cancelling_marks_the_donation_cancelled_and_lands_on_the_result(): void
    {
        $txn = $this->transaction();

        $this->asOwner($txn)->get(route('checkout.cancel', $txn))
            ->assertRedirect(route('checkout.result', $txn));

        $this->assertSame('cancelled', $txn->fresh()->status);
    }

    // ── Failure handling and logging ────────────────────────────────────────

    public function test_a_reported_gateway_failure_is_logged_and_shown(): void
    {
        Log::spy();
        $txn = $this->transaction();

        $this->asOwner($txn)->post(route('checkout.failed', $txn), [
            'code' => 'BAD_REQUEST_ERROR', 'description' => 'Your card was declined.',
            'reason' => 'payment_failed', 'step' => 'payment_authorization', 'source' => 'bank',
        ])->assertRedirect(route('checkout.result', $txn))
            ->assertSessionHas('payment_error', 'Your card was declined.');

        $this->assertSame('failed', $txn->fresh()->status);

        Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context) => $message === 'Checkout: payment failed at the gateway'
            && $context['reference'] === $txn->reference
            && $context['gateway'] === 'razorpay'
            && $context['error']['code'] === 'BAD_REQUEST_ERROR');
    }

    public function test_a_failure_report_never_overrides_a_payment_that_succeeded(): void
    {
        Log::spy();
        $txn = $this->transaction(['status' => 'paid', 'paid_at' => now()]);

        $this->asOwner($txn)->post(route('checkout.failed', $txn), ['description' => 'late retry'])
            ->assertRedirect(route('checkout.result', $txn));

        $this->assertSame('paid', $txn->fresh()->status);
        Log::shouldNotHaveReceived('warning');
    }

    public function test_an_oversized_failure_report_is_rejected(): void
    {
        $txn = $this->transaction();

        $this->asOwner($txn)->post(route('checkout.failed', $txn), ['description' => str_repeat('x', 501)])
            ->assertSessionHasErrors('description');

        $this->assertSame('pending', $txn->fresh()->status);
    }
}
