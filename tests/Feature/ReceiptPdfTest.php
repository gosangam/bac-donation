<?php

namespace Tests\Feature;

use App\Models\Transaction;
use App\Services\ReceiptRenderer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ReceiptPdfTest extends TestCase
{
    use RefreshDatabase;

    private function paidTransaction(array $overrides = []): Transaction
    {
        return Transaction::create(array_merge([
            'user_id' => null,
            'gateway' => 'razorpay', 'type' => 'one_off',
            'reference' => Transaction::newReference(),
            'receipt_no' => 'BAC/2026-27/00002',
            'amount' => 75000, 'currency' => 'INR', 'status' => 'paid',
            'paid_at' => now(),
            'purpose' => 'Cow Feed Fund',
            'donor_name' => 'Radha Sharma', 'donor_email' => 'radha@example.com',
            'donor_phone' => '+91 98765 43210',
            'donor_address' => '21 Parikrama Marg, Vrindavan',
        ], $overrides));
    }

    /** The whole point: no Gotenberg, no n8n, no container to start. */
    public function test_a_pdf_renders_in_process(): void
    {
        Http::fake();   // any outbound call would be a failure of the design

        $pdf = app(ReceiptRenderer::class)->pdf($this->paidTransaction());

        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertGreaterThan(5000, strlen($pdf));
    }

    /** A logo that cannot be fetched must not cost the donor their receipt. */
    public function test_an_unreachable_logo_does_not_break_the_receipt(): void
    {
        Cache::flush();
        Http::fake(['*' => Http::response('', 500)]);

        $renderer = app(ReceiptRenderer::class);

        $this->assertNull($renderer->logoDataUri());
        $this->assertStringStartsWith('%PDF-', $renderer->pdf($this->paidTransaction()));
    }

    public function test_a_fetched_logo_is_embedded_as_a_data_uri(): void
    {
        Cache::flush();
        // A one-pixel PNG is enough: this asserts the encoding, not the image.
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
        Http::fake(['*' => Http::response($png, 200, ['Content-Type' => 'image/png'])]);

        $uri = app(ReceiptRenderer::class)->logoDataUri();

        $this->assertStringStartsWith('data:image/png;base64,', $uri);
        $this->assertStringContainsString(base64_encode($png), $uri);
    }

    /** Content-Type often arrives as "image/jpeg; charset=binary". */
    public function test_a_charset_suffixed_content_type_is_trimmed(): void
    {
        Cache::flush();
        Http::fake(['*' => Http::response('bytes', 200, ['Content-Type' => 'image/jpeg; charset=binary'])]);

        $this->assertStringStartsWith(
            'data:image/jpeg;base64,',
            app(ReceiptRenderer::class)->logoDataUri()
        );
    }

    /**
     * The PDF core fonts have no U+20B9 and print it as "?", which would make
     * the amount on every Indian receipt unreadable.
     */
    public function test_the_template_uses_a_font_that_has_the_rupee_sign(): void
    {
        $html = app(ReceiptRenderer::class)->html($this->paidTransaction());

        $this->assertStringContainsString('₹750.00', $html);
        $this->assertStringContainsString("'DejaVu Sans'", $html);
        $this->assertStringNotContainsString('font:14px/1.5 Helvetica', $html);
    }

    public function test_the_header_puts_contact_under_the_address_and_registrations_on_the_right(): void
    {
        config([
            'payments.org.pan' => 'AAETB1234C',
            'payments.org.registration_80g' => 'AAETB1234CF20241',
            'payments.org.registration_12a' => 'AAETB1234CE20242',
            'payments.org.darpan_id' => 'UP/2024/0412345',
        ]);

        $html = app(ReceiptRenderer::class)->html($this->paidTransaction());
        $header = substr($html, 0, strpos($html, 'Donation Receipt'));
        [$left, $right] = explode('width:56%', $header, 2);

        $this->assertLessThan(strpos($left, config('payments.org.receipt_phone')), strpos($left, config('payments.org.address')));
        $this->assertStringContainsString(config('payments.org.email'), $left);
        foreach (['PAN' => 'AAETB1234C', '80G Registration' => 'AAETB1234CF20241',
            '12A Registration' => 'AAETB1234CE20242', 'NGO DARPAN ID' => 'UP/2024/0412345'] as $label => $id) {
            $this->assertStringContainsString($label, $right);
            $this->assertStringContainsString($id, $right);
        }
        $this->assertStringNotContainsString(config('payments.org.receipt_phone'), $right);
    }

    public function test_the_receipt_prints_its_own_phone_not_the_footers(): void
    {
        config(['payments.org.phone' => '+91 89237 37924', 'payments.org.receipt_phone' => '+91 72170 15360']);

        $html = app(ReceiptRenderer::class)->html($this->paidTransaction());

        $this->assertStringContainsString('+91 72170 15360', $html);
        $this->assertStringNotContainsString('+91 89237 37924', $html);
    }

    public function test_an_unset_registration_is_left_out_rather_than_printed_blank(): void
    {
        config(['payments.org.registration_12a' => '', 'payments.org.darpan_id' => '']);

        $html = app(ReceiptRenderer::class)->html($this->paidTransaction());

        $this->assertStringNotContainsString('12A Registration', $html);
        $this->assertStringNotContainsString('NGO DARPAN ID', $html);
    }

    public function test_a_dollar_receipt_renders(): void
    {
        Http::fake();

        $txn = $this->paidTransaction(['amount' => 1200, 'currency' => 'USD', 'gateway' => 'paypal']);

        $this->assertStringContainsString('$12.00', app(ReceiptRenderer::class)->html($txn));
        $this->assertStringStartsWith('%PDF-', app(ReceiptRenderer::class)->pdf($txn));
    }

    public function test_the_filename_is_built_from_the_receipt_number(): void
    {
        $this->assertSame(
            'Receipt-BAC-2026-27-00002.pdf',
            app(ReceiptRenderer::class)->filename($this->paidTransaction())
        );
    }
}
