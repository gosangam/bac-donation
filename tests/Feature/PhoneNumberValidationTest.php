<?php

namespace Tests\Feature;

use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PhoneNumberValidationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();

        Http::fake(['api.razorpay.com/v1/orders' => Http::response(['id' => 'order_TEST1'])]);

        config([
            'payments.razorpay.key_id' => 'rzp_test_x',
            'payments.razorpay.key_secret' => 'secret',
        ]);
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'kind' => 'one_off', 'amount' => 50000, 'currency' => 'INR', 'gateway' => 'razorpay',
            'name' => 'Radha Sharma', 'email' => 'radha@example.com', 'phone' => '+91 98765 43210',
            'address_line1' => '21 Parikrama Marg', 'city' => 'Vrindavan',
            'postal_code' => '281121', 'country' => 'IN',
            'id_type' => 'pan', 'id_number' => 'ABCDE1234F',
        ], $overrides);
    }

    public static function invalidPhones(): array
    {
        return [
            'letters only' => ['abcdefghij'],
            'digits mixed with letters' => ['98765abc10'],
            'too few digits' => ['12345'],
            'too many digits' => ['+91 98765 43210 98765'],
            'plus in the middle' => ['98765+43210'],
        ];
    }

    #[DataProvider('invalidPhones')]
    public function test_checkout_rejects_a_phone_that_is_not_a_number(string $phone): void
    {
        $this->post('/give/start', $this->payload(['phone' => $phone]))
            ->assertSessionHasErrors('phone');

        $this->assertSame(0, Transaction::count());
    }

    public static function validPhones(): array
    {
        return [
            'indian with country code' => ['+91 98765 43210'],
            'indian without country code' => ['9876543210'],
            'us with punctuation' => ['+1 (212) 555-0100'],
            'uk with dots' => ['+44 20.7946.0958'],
        ];
    }

    #[DataProvider('validPhones')]
    public function test_checkout_accepts_numbers_written_the_usual_ways(string $phone): void
    {
        $this->post('/give/start', $this->payload(['phone' => $phone]))
            ->assertSessionHasNoErrors();

        $this->assertSame($phone, Transaction::sole()->donor_phone);
    }

    public function test_the_profile_rejects_a_phone_with_letters(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->from(route('profile'))
            ->put(route('profile.update'), [
                'name' => 'Radha Sharma', 'phone' => 'call me',
                'address_line1' => '21 Parikrama Marg', 'city' => 'Vrindavan',
                'postal_code' => '281121', 'country' => 'IN',
            ])
            ->assertSessionHasErrors('phone');
    }

    public function test_the_phone_field_carries_a_browser_pattern(): void
    {
        $this->get('/')->assertOk()->assertSee('inputmode="tel"', false);
    }
}
