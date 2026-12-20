<?php

namespace App\Http\Controllers;

use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Transaction;
use App\Models\User;
use App\Payments\GatewayManager;
use App\Rules\IdentityNumber;
use App\Rules\PhoneNumber;
use App\Services\PaymentRecorder;
use App\Services\TransactionReconciler;
use App\Support\Currency;
use App\Support\GuestCheckout;
use App\Support\IdentityProof;
use App\Support\Money;
use App\Support\RescueGallery;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CheckoutController extends Controller
{
    public function __construct(private GatewayManager $gateways) {}

    /** The donation page: one multi-step form, with recent rescues beneath it. */
    public function choose(Request $request)
    {
        $currency = Currency::resolve($request);

        // A plan with no price in this currency cannot be bought in it, so
        // showing it would only lead to a dead end. The page has an "Every
        // month" and an "Every year" tab, so a plan on any other cycle stays off it.
        $plans = Plan::where('is_active', true)->orderBy('sort_order')->get()
            ->filter(fn (Plan $plan) => $plan->givingCycle() !== null && $plan->offeredIn($currency))->values();

        // Which gateways can take each choice. The form is one page, so the
        // payment step cannot ask the server once the donor has picked.
        $gatewayKeys = ['one_off' => array_keys($this->gateways->available($currency))];
        foreach ($plans as $plan) {
            $gatewayKeys["plan:{$plan->slug}"] = array_keys($this->gateways->availableForPlan($plan, $currency));
        }

        return view('checkout.choose', [
            'plans' => $plans,
            'presets' => $this->presets($currency),
            'currency' => $currency,
            // A guest has nothing to prefill from; a blank model keeps the view
            // free of null checks on every field.
            'user' => $request->user() ?? new User,
            'gatewayLabels' => collect($this->gateways->all())
                ->map(fn ($gateway) => $gateway->displayName())->all(),
            'gatewayKeys' => $gatewayKeys,
            'limits' => [
                'min' => (int) config('payments.one_off.min'),
                'max' => (int) config('payments.one_off.max'),
                'divisor' => Money::minorUnitDivisor($currency),
            ],
            'rescues' => RescueGallery::recent(),
        ]);
    }

    /**
     * The one-off amounts offered in a currency, each with its title and
     * description where the config gives them, so the view reads one shape.
     *
     * @return list<array{amount: int, title: ?string, description: ?string}>
     */
    private function presets(string $currency): array
    {
        $presets = config("payments.one_off.presets_{$currency}") ?? config('payments.one_off.presets');

        return collect($presets)
            ->map(fn (int|array $preset) => [
                'amount' => (int) (is_array($preset) ? $preset['amount'] : $preset),
                'title' => is_array($preset) ? ($preset['title'] ?? null) : null,
                'description' => is_array($preset) ? ($preset['description'] ?? null) : null,
            ])
            ->values()
            ->all();
    }

    /** Switch the giving currency, then return to wherever the donor was. */
    public function setCurrency(Request $request)
    {
        Currency::remember($request, $request->input('currency'));

        return back();
    }

    /** Step 2 — the donor details form, prefilled from the profile. */
    public function details(Request $request)
    {
        $input = $request->validate([
            'kind' => ['required', Rule::in(['plan', 'one_off'])],
            'plan' => ['required_if:kind,plan', 'nullable', 'exists:plans,slug'],
            'amount' => ['required_if:kind,one_off', 'nullable', 'numeric', 'min:0.01'],
            'currency' => ['nullable', 'string', 'size:3'],
        ]);

        $plan = isset($input['plan']) ? Plan::where('slug', $input['plan'])->firstOrFail() : null;

        // An explicit ?currency= wins so a shared link keeps its price; other-
        // wise fall back to whatever this visitor is giving in.
        $currency = Currency::isSupported($input['currency'] ?? null)
            ? strtoupper($input['currency'])
            : Currency::resolve($request);

        if ($plan) {
            Currency::remember($request, $currency);
        }

        $amount = $plan
            ? $plan->amountFor($currency)
            : Money::toMinor((float) $input['amount'], $currency);

        // A plan with no price in this currency is not for sale in it.
        if ($plan && $amount === null) {
            return redirect()->route('checkout.choose')->with(
                'status', "{$plan->name} isn't available in {$currency}. Here are the plans that are."
            );
        }

        $this->assertAmountWithinLimits($amount, $currency, $plan !== null);

        return view('checkout.details', [
            // A guest has nothing to prefill from; a blank model keeps the view
            // free of null checks on every field.
            'user' => $request->user() ?? new User,
            'plan' => $plan,
            'amount' => $amount,
            'currency' => $currency,
            'kind' => $input['kind'],
            // A gateway with no keys, one that cannot take this currency, or —
            // for a plan — one the plan was never created in, must not be
            // offered: the failure would otherwise happen mid-checkout.
            'gateways' => $plan
                ? $this->gateways->availableForPlan($plan, $currency)
                : $this->gateways->available($currency),
        ]);
    }

    /**
     * Whether this submission must carry an identity proof.
     *
     * Read from the posted currency rather than the resolved one: the currency
     * is validated in the same call, and an invalid value fails there anyway.
     */
    private function needsIdentityProof(Request $request): bool
    {
        return strtoupper((string) $request->input('currency')) === 'INR';
    }

    /** Step 3 — persist the donor details, create the transaction, hand off. */
    public function start(Request $request)
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(['plan', 'one_off'])],
            'plan' => ['required_if:kind,plan', 'nullable', 'exists:plans,slug'],
            'amount' => ['required', 'integer', 'min:1'],
            'currency' => ['required', 'string', 'size:3'],
            'gateway' => ['required', Rule::in(array_keys($this->gateways->all()))],

            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['required', 'string', 'max:20', new PhoneNumber],
            'address_line1' => ['required', 'string', 'max:255'],
            'address_line2' => ['nullable', 'string', 'max:255'],
            'city' => ['required', 'string', 'max:120'],
            'state' => ['nullable', 'string', 'max:120'],
            'postal_code' => ['required', 'string', 'max:20'],
            'country' => ['required', 'string', 'size:2'],
            // Form 10BD reporting needs an identity proof against every Indian
            // donation, so INR cannot be given anonymously. A foreign-currency
            // donation is not reported that way and is not asked for one.
            'id_type' => [
                Rule::requiredIf($this->needsIdentityProof($request)),
                'nullable',
                Rule::in(array_keys(IdentityProof::TYPES)),
            ],
            'id_number' => [
                Rule::requiredIf($this->needsIdentityProof($request)),
                'nullable',
                'string',
                'max:32',
                new IdentityNumber($request->input('id_type')),
            ],
            'purpose' => ['nullable', 'string', 'max:120'],
            'dedication_type' => ['nullable', Rule::in(array_keys(Transaction::DEDICATION_TYPES))],
            'dedication_name' => ['nullable', 'required_with:dedication_type', 'string', 'max:255'],
            'donor_message' => ['nullable', 'string', 'max:1000'],
        ], [
            'dedication_name.required_with' => 'Enter the name of the person this donation is for.',
            'id_type.required' => 'Choose an identity proof — it is required for donations in rupees.',
            'id_number.required' => 'Enter your :attribute so an 80G receipt can be issued.',
        ], [
            'id_type' => 'identity proof',
            'id_number' => 'identity number',
            'dedication_name' => 'name',
            'donor_message' => 'message',
        ]);

        // Stored without the spaces and hyphens donors type.
        $data['id_number'] = filled($data['id_number'] ?? null)
            ? IdentityProof::normalise($data['id_number'])
            : null;

        if (blank($data['id_number'])) {
            $data['id_type'] = null;   // a type with no number records nothing
        }

        $user = $request->user();
        $isGuest = $user === null;
        $plan = isset($data['plan']) ? Plan::where('slug', $data['plan'])->firstOrFail() : null;
        $currency = strtoupper($data['currency']);

        // The amount is re-derived from the plan rather than trusted from the
        // form: a posted amount is user input, and a plan's price is not.
        $amount = $plan ? $plan->amountFor($currency) : (int) $data['amount'];

        if ($plan && $amount === null) {
            throw ValidationException::withMessages([
                'gateway' => "{$plan->name} is not available in {$currency}.",
            ]);
        }

        $this->assertAmountWithinLimits($amount, $currency, $plan !== null);

        $gateway = $this->gateways->get($data['gateway']);

        if (! $gateway->isConfigured()) {
            throw ValidationException::withMessages([
                'gateway' => $gateway->displayName().' is not configured yet.',
            ]);
        }

        if (! in_array($currency, $gateway->supportedCurrencies(), true)) {
            throw ValidationException::withMessages([
                'gateway' => $gateway->displayName()." cannot take {$currency} here.",
            ]);
        }

        // Mirrors availableForPlan(): the form is a hint, this is the check.
        if ($plan && blank($plan->gatewayPlanId($gateway->key()))) {
            throw ValidationException::withMessages([
                'gateway' => "{$plan->name} is not set up in ".$gateway->displayName().' yet.',
            ]);
        }

        // Keep the profile current so the donor is not retyping this next time.
        // A guest has no profile yet — the account is created after payment.
        $user?->update(collect($data)->only([
            'name', 'phone', 'address_line1', 'address_line2',
            'city', 'state', 'postal_code', 'country', 'id_type', 'id_number',
        ])->all());

        $address = collect([
            $data['address_line1'], $data['address_line2'] ?? null, $data['city'],
            $data['state'] ?? null, $data['postal_code'], $data['country'],
        ])->filter()->implode(', ');

        $transaction = Transaction::create([
            // Null for a guest; LinkOrCreateDonorAccount attaches an owner once
            // the payment is confirmed.
            'user_id' => $user?->id,
            'gateway' => $gateway->key(),
            'type' => $plan ? 'subscription' : 'one_off',
            'reference' => Transaction::newReference(),
            'amount' => $amount,
            'currency' => $currency,
            'status' => 'pending',
            // ?? as well as ?:  — validate() omits a key the request never sent,
            // so an optional field cannot be indexed directly.
            'purpose' => ($data['purpose'] ?? null) ?: ($plan?->name ?? 'General Donation'),
            // Snapshotted: the receipt must not change if the profile later does.
            'donor_name' => $data['name'],
            'donor_email' => $data['email'],
            'donor_phone' => $data['phone'],
            'donor_address' => $address,
            'donor_id_type' => $data['id_type'] ?? null,
            'donor_id_number' => $data['id_number'] ?? null,
            // A name with no type honours no one, so it is not kept on its own.
            'dedication_type' => filled($data['dedication_type'] ?? null) ? $data['dedication_type'] : null,
            'dedication_name' => filled($data['dedication_type'] ?? null) ? $data['dedication_name'] : null,
            'donor_message' => ($data['donor_message'] ?? null) ?: null,
        ]);

        try {
            $intent = $plan
                ? $gateway->startSubscription($transaction, $plan)
                : $gateway->startOneOff($transaction);
        } catch (\Throwable $e) {
            report($e);
            Log::error('Checkout: gateway refused to start a payment', [
                'transaction_id' => $transaction->id,
                'reference' => $transaction->reference,
                'gateway' => $gateway->key(),
                'type' => $transaction->type,
                'amount' => $transaction->amount,
                'currency' => $transaction->currency,
                'exception' => $e::class,
                'message' => $e->getMessage(),
            ]);
            $transaction->update(['status' => 'failed']);

            return back()->withInput()->withErrors([
                'gateway' => 'We could not start the payment with '.$gateway->displayName().
                    '. Nothing has been charged. Please try again or pick another method.',
            ]);
        }

        if ($plan) {
            $transaction->subscription()->associate(
                Subscription::create([
                    'user_id' => $user?->id,
                    'plan_id' => $plan->id,
                    'gateway' => $gateway->key(),
                    'gateway_subscription_id' => $transaction->gateway_order_id,
                    'status' => 'pending',
                ])
            )->save();
        }

        if ($isGuest) {
            // Session is what lets this visitor back into their own payment;
            // they have no account to authorise them yet.
            GuestCheckout::remember($request, $transaction);
        }

        if ($intent->mode === 'redirect') {
            return redirect()->away($intent->redirectUrl);
        }

        return view('checkout.inline', [
            'transaction' => $transaction,
            'options' => $intent->inline,
            'gateway' => $gateway->key(),
        ]);
    }

    /** The browser comes back here. The webhook is still the source of truth. */
    public function return(Request $request, Transaction $transaction, PaymentRecorder $recorder)
    {
        abort_unless(GuestCheckout::authorises($request, $transaction), 403);

        if ($transaction->isPaid()) {
            return redirect()->route('checkout.result', $transaction);
        }

        $gateway = $this->gateways->get($transaction->gateway);

        try {
            $confirmed = $gateway->confirmReturn($transaction, $request);
        } catch (\Throwable $e) {
            report($e);
            Log::error('Checkout: could not confirm a payment on return', [
                'transaction_id' => $transaction->id,
                'reference' => $transaction->reference,
                'gateway' => $transaction->gateway,
                'exception' => $e::class,
                'message' => $e->getMessage(),
            ]);
            $confirmed = false;
        }

        if (! $confirmed) {
            // Not necessarily a failure — the webhook may simply not have landed
            // yet, and it is authoritative. The result page says "confirming",
            // not "failed", while the status is still pending.
            Log::info('Checkout: return not yet confirmed; waiting on the webhook', [
                'transaction_id' => $transaction->id,
                'reference' => $transaction->reference,
                'gateway' => $transaction->gateway,
            ]);

            return redirect()->route('checkout.result', $transaction);
        }

        $transaction->refresh();

        if (! $transaction->isPaid()) {
            $transaction->update(['status' => 'paid', 'paid_at' => now()]);
            $transaction->assignReceiptNumber();
        }

        return redirect()->route('checkout.result', $transaction);
    }

    public function cancel(Request $request, Transaction $transaction)
    {
        abort_unless(GuestCheckout::authorises($request, $transaction), 403);

        if (! $transaction->isPaid()) {
            $transaction->update(['status' => 'cancelled']);

            Log::info('Checkout: donor cancelled the payment', [
                'transaction_id' => $transaction->id,
                'reference' => $transaction->reference,
                'gateway' => $transaction->gateway,
            ]);
        }

        return redirect()->route('checkout.result', $transaction);
    }

    /**
     * An inline checkout (Razorpay) reports a declined payment from the browser.
     *
     * The body is the gateway's own error as the donor's browser saw it, so it
     * is only ever logged and shown — it never decides whether money moved. A
     * transaction that is already paid is left alone for exactly that reason.
     */
    public function failed(Request $request, Transaction $transaction)
    {
        abort_unless(GuestCheckout::authorises($request, $transaction), 403);

        $error = $request->validate([
            'code' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:500'],
            'reason' => ['nullable', 'string', 'max:200'],
            'step' => ['nullable', 'string', 'max:100'],
            'source' => ['nullable', 'string', 'max:100'],
        ]);

        if (! $transaction->isPaid()) {
            $transaction->update(['status' => 'failed']);

            Log::warning('Checkout: payment failed at the gateway', [
                'transaction_id' => $transaction->id,
                'reference' => $transaction->reference,
                'gateway' => $transaction->gateway,
                'amount' => $transaction->amount,
                'currency' => $transaction->currency,
                'error' => $error,
            ]);
        }

        // What the gateway said is worth showing the donor ("Your card was
        // declined"), but only for this one page view.
        return redirect()->route('checkout.result', $transaction)
            ->with('payment_error', $error['description'] ?? null);
    }

    /** What happened to the payment: thank-you, still confirming, or didn't go through. */
    public function result(Request $request, Transaction $transaction, TransactionReconciler $reconciler)
    {
        abort_unless(GuestCheckout::authorises($request, $transaction), 403);

        // Asks the gateway about a payment still pending, so a delayed webhook
        // does not leave the donor on "confirming". No-ops once settled.
        $transaction = $reconciler->reconcile($transaction);

        return view('checkout.result', [
            'txn' => $transaction,
            'error' => session('payment_error'),
        ]);
    }

    private function assertAmountWithinLimits(int $amount, string $currency, bool $isPlan): void
    {
        if ($isPlan) {
            return;   // plan prices are ours, not user input
        }

        $min = (int) config('payments.one_off.min');
        $max = (int) config('payments.one_off.max');

        if ($amount < $min || $amount > $max) {
            throw ValidationException::withMessages([
                'amount' => 'Please enter an amount between '.
                    Money::format($min, $currency).' and '.Money::format($max, $currency).'.',
            ]);
        }
    }
}
