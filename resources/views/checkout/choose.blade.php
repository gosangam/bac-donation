@extends('layouts.app')
@section('title', 'Donate')

{{-- The front door, and nothing but the giving: one multi-step form, then photos
     of animals recently helped. Everything the donor needs to decide is a step
     away, so the page carries no copy beyond a heading and a line of reassurance.

     The form posts to the same checkout.start the old two-page flow used, so
     validation, identity-proof rules and gateway hand-off are unchanged. A
     rejected submit comes back here with old input and opens at the step that
     holds the first error. --}}
@php
  $org = config('payments.org');
  $taxNote = collect([
    filled($org['registration_80g'] ?? null) ? '80G' : null,
    filled($org['registration_12a'] ?? null) ? '12A' : null,
  ])->filter()->implode(' & ');

  $money = fn (int $minor) => \App\Support\Money::format($minor, $currency);

  // Which step each posted field lives on, so a server-side rejection can
  // reopen the form where the problem is rather than on step one.
  $stepFields = [
    1 => ['kind', 'plan', 'amount', 'currency'],
    2 => ['name', 'email', 'phone'],
    3 => ['address_line1', 'address_line2', 'city', 'state', 'postal_code', 'country', 'id_type', 'id_number'],
    4 => ['purpose', 'dedication_type', 'dedication_name', 'donor_message', 'gateway'],
  ];
  $startStep = 1;
  foreach ($stepFields as $number => $fields) {
    if ($errors->hasAny($fields)) { $startStep = $number; break; }
  }

  // One tab per billing cycle that has a plan: "Every year" appears only once
  // an active yearly plan exists.
  $plansByCycle = $plans->groupBy(fn ($plan) => $plan->givingCycle());
  $tabs = ['one_off' => 'Give once'] + array_filter([
    'monthly' => $plansByCycle->has('monthly') ? 'Every month' : null,
    'yearly' => $plansByCycle->has('yearly') ? 'Every year' : null,
  ]);
  $oldKind = old('kind');
  $kind = ($oldKind === 'plan' && $plans->contains('slug', old('plan'))) ? 'plan' : 'one_off';
  $selectedPlan = $kind === 'plan' ? old('plan') : null;
  // Presets are minor units; old('amount') is too, since that is what is posted.
  $presetAmounts = array_column($presets, 'amount');
  $defaultAmount = $presetAmounts[1] ?? $presetAmounts[0] ?? null;
  $selectedAmount = $oldKind ? (int) old('amount') : $defaultAmount;
  // Titled presets (the contribute page's feeding options) get cards like the
  // monthly plans; bare amounts stay a compact row of buttons.
  $presetsHaveTitles = collect($presets)->contains(fn ($preset) => filled($preset['title']));

  $needsId = $currency === 'INR';
  $dedicationType = old('dedication_type', '');
  $optionalOpen = $dedicationType !== '' || filled(old('purpose')) || filled(old('donor_message'))
    || $errors->hasAny(['purpose', 'dedication_type', 'dedication_name', 'donor_message']);
@endphp

@section('landing')
  <section>
    <div class="mx-auto max-w-2xl px-4 pb-14 pt-8 sm:px-6 sm:pt-12">
      <div class="text-center">
        <h1 class="text-3xl font-semibold leading-tight tracking-[-0.02em] sm:text-4xl">
          Help the innocent animals of Vrindavan
        </h1>
        <p class="mt-3 text-[15px] text-stone-600">
          Rescue, treatment and food for the animals who have no one else.
        </p>
      </div>

      <div class="mt-6">@include('partials.flash')</div>

      {{-- Its own form, so it cannot be nested inside the donation form. --}}
      <div class="mb-3 mt-6 flex items-center justify-between gap-4">
        @auth
          <a href="{{ route('dashboard') }}" class="text-sm text-stone-600 underline underline-offset-4 hover:text-primary">Your dashboard</a>
        @else
          <span></span>
        @endauth
        <form method="POST" action="{{ route('checkout.currency') }}"
              class="inline-flex rounded-[3px] border border-line bg-white p-1" role="group" aria-label="Giving currency">
          @csrf
          @foreach (\App\Support\Currency::supported() as $code)
            <button name="currency" value="{{ $code }}" @if ($code === $currency) aria-current="true" @endif
                    class="rounded-[2px] px-3.5 py-1.5 text-sm font-semibold transition
                           {{ $code === $currency ? 'bg-primary text-white' : 'text-stone-600 hover:text-primary' }}">
              {{ $code === 'INR' ? '₹ INR' : '$ USD' }}
            </button>
          @endforeach
        </form>
      </div>

      <form id="give-form" method="POST" action="{{ route('checkout.start') }}" novalidate
            class="card overflow-hidden shadow-[0_18px_40px_-28px_rgba(28,25,23,.35)]"
            data-currency="{{ $currency }}" data-start-step="{{ $startStep }}"
            data-restore="{{ $oldKind ? '0' : '1' }}">
        @csrf
        <input type="hidden" name="kind" value="{{ $kind }}">
        <input type="hidden" name="plan" value="{{ $selectedPlan }}">
        <input type="hidden" name="amount" value="{{ $selectedAmount }}">
        <input type="hidden" name="currency" value="{{ $currency }}">

        {{-- Progress --}}
        <div class="border-b border-line bg-stone-50/60 px-5 py-4 sm:px-8">
          <ol class="grid grid-cols-4 gap-2 text-xs font-medium text-stone-400" aria-label="Progress">
            @foreach (['Amount', 'Your details', 'Receipt', 'Pay'] as $index => $label)
              <li data-progress="{{ $index + 1 }}">
                <span class="block h-1 rounded-full bg-line transition-colors" data-progress-bar></span>
                <span class="mt-1.5 block" data-progress-label>{{ $index + 1 }}. {{ $label }}</span>
              </li>
            @endforeach
          </ol>
        </div>

        <div class="px-5 py-6 sm:px-8 sm:py-8">

          {{-- ── 1 · Amount ───────────────────────────────────────────── --}}
          <fieldset data-step="1" class="space-y-5">
            <legend class="text-xl font-semibold" tabindex="-1">How would you like to give?</legend>

            @if (count($tabs) > 1)
              <div @class(['grid gap-1 rounded-[3px] bg-stone-100 p-1', 'grid-cols-2' => count($tabs) === 2, 'grid-cols-3' => count($tabs) === 3])
                   role="group" aria-label="Frequency">
                @foreach ($tabs as $value => $label)
                  <button type="button" data-tab="{{ $value }}"
                          class="rounded-[2px] px-3 py-2.5 text-sm font-semibold transition">{{ $label }}</button>
                @endforeach
              </div>
            @endif

            <div data-panel="one_off" class="space-y-4">
              @if ($presetsHaveTitles)
                <div class="grid gap-3 sm:grid-cols-2">
                  @foreach ($presets as $preset)
                    <button type="button" data-preset="{{ $preset['amount'] }}"
                            class="rounded-[3px] border border-line p-4 text-left transition hover:border-primary">
                      @if ($preset['title'])
                        <span class="block text-sm font-medium text-primary">{{ $preset['title'] }}</span>
                      @endif
                      <span class="mt-1 block text-2xl font-semibold tracking-[-0.02em]">{{ $money($preset['amount']) }}</span>
                      {{-- Several of the contribute page's descriptions just repeat the title. --}}
                      @if ($preset['description'] && $preset['description'] !== $preset['title'])
                        <span class="mt-2 block text-sm leading-snug text-stone-600">{{ $preset['description'] }}</span>
                      @endif
                    </button>
                  @endforeach
                </div>
              @else
                <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                  @foreach ($presets as $preset)
                    <button type="button" data-preset="{{ $preset['amount'] }}"
                            class="rounded-[3px] border border-line px-3 py-3 text-sm font-semibold transition hover:border-primary">
                      {{ $money($preset['amount']) }}
                    </button>
                  @endforeach
                </div>
              @endif
              <div>
                <label for="custom-amount" class="field-label">Or enter an amount</label>
                <div class="relative">
                  <span class="pointer-events-none absolute inset-y-0 left-3 grid place-items-center text-sm text-stone-500">
                    {{ $currency === 'INR' ? '₹' : '$' }}
                  </span>
                  <input id="custom-amount" type="text" inputmode="decimal" autocomplete="off"
                         placeholder="{{ $currency === 'INR' ? '1000' : '25' }}" class="field !pl-7">
                </div>
                <p class="mt-1.5 text-xs text-stone-500">Any contribution will help us sustain the seva.</p>
              </div>
            </div>

            @foreach ($plansByCycle as $cycle => $cyclePlans)
              <div data-panel="{{ $cycle }}" class="grid gap-3 sm:grid-cols-2" hidden>
                @foreach ($cyclePlans as $plan)
                  <button type="button" data-plan="{{ $plan->slug }}" data-plan-cycle="{{ $cycle }}"
                          data-plan-amount="{{ $plan->amountFor($currency) }}"
                          class="rounded-[3px] border border-line p-4 text-left transition hover:border-primary">
                    <span class="block text-sm font-medium text-primary">{{ $plan->name }}</span>
                    <span class="mt-1 block text-2xl font-semibold tracking-[-0.02em]">{{ $plan->amountFormattedIn($currency) }}</span>
                    <span class="block text-xs text-stone-500">{{ strtolower($plan->cadence) }}</span>
                    @if ($plan->description)
                      <span class="mt-2 block text-sm leading-snug text-stone-600">{{ $plan->description }}</span>
                    @endif
                  </button>
                @endforeach
              </div>
            @endforeach

            <p class="min-h-[1.25rem] text-sm text-red-600" data-step-error role="alert">
              @error('amount'){{ $message }}@enderror
              @error('plan'){{ $message }}@enderror
            </p>
          </fieldset>

          {{-- ── 2 · Your details ─────────────────────────────────────── --}}
          <fieldset data-step="2" class="space-y-5" hidden>
            <legend class="text-xl font-semibold" tabindex="-1">Who is giving?</legend>

            @guest
              {{-- Optional by design: nothing here is gated behind an account. --}}
              <div class="flex flex-col gap-2 rounded-[3px] border border-line bg-soft px-4 py-3 text-sm sm:flex-row sm:items-center sm:justify-between">
                <span class="text-stone-700">Donated before? Sign in to fill this in for you.</span>
                <a href="{{ route('login', ['from' => 'give']) }}" class="shrink-0 font-semibold text-primary underline-offset-4 hover:underline">Sign in</a>
              </div>
            @else
              <p class="rounded-[3px] border border-line bg-stone-50 px-4 py-3 text-sm text-stone-600">
                Signed in as <strong class="font-medium text-ink">{{ $user->email }}</strong>
              </p>
            @endguest

            @foreach ([
              ['name', 'Full name', 'text', 'name', $user->name],
              ['email', 'Email', 'email', 'email', $user->email],
              ['phone', 'Phone', 'tel', 'tel', $user->phone],
            ] as [$field, $label, $type, $autocomplete, $value])
              <div>
                <label for="{{ $field }}" class="field-label">{{ $label }}</label>
                <input id="{{ $field }}" type="{{ $type }}" name="{{ $field }}" value="{{ old($field, $value) }}"
                       autocomplete="{{ $autocomplete }}" required
                       @if ($type === 'tel') pattern="{{ \App\Rules\PhoneNumber::BROWSER_PATTERN }}" inputmode="tel" title="Digits only, e.g. +91 98765 43210" @endif class="field">
                @error($field)<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
              </div>
            @endforeach
            <p class="text-xs text-stone-500">
              No account needed. @guest We'll set one up for this email after you give, so your receipts stay in one place.@endguest
            </p>
          </fieldset>

          {{-- ── 3 · Receipt details ──────────────────────────────────── --}}
          <fieldset data-step="3" class="space-y-5" hidden>
            <legend class="text-xl font-semibold" tabindex="-1">Where should we send the receipt?</legend>
            <p class="-mt-2 text-xs text-stone-500">
              These go on your {{ $taxNote ?: 'donation' }} receipt.
              @if ($needsId) Rupee donations also need an identity proof, so the receipt can be reported to the Income Tax Department. @endif
            </p>

            <div>
              <label for="address_line1" class="field-label">Address</label>
              <input id="address_line1" type="text" name="address_line1" value="{{ old('address_line1', $user->address_line1) }}"
                     autocomplete="address-line1" required class="field">
              @error('address_line1')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
            </div>
            <div>
              <label for="address_line2" class="field-label">Address line 2 <span class="text-stone-400">(optional)</span></label>
              <input id="address_line2" type="text" name="address_line2" value="{{ old('address_line2', $user->address_line2) }}"
                     autocomplete="address-line2" class="field">
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
              @foreach ([
                ['city', 'City', $user->city, true, 'address-level2'],
                ['state', 'State', $user->state, false, 'address-level1'],
                ['postal_code', 'PIN / ZIP', $user->postal_code, true, 'postal-code'],
              ] as [$field, $label, $value, $required, $autocomplete])
                <div>
                  <label for="{{ $field }}" class="field-label">{{ $label }}</label>
                  <input id="{{ $field }}" type="text" name="{{ $field }}" value="{{ old($field, $value) }}"
                         autocomplete="{{ $autocomplete }}" @if ($required) required @endif class="field">
                  @error($field)<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                </div>
              @endforeach
              <div>
                <label for="country" class="field-label">Country</label>
                <select id="country" name="country" required autocomplete="country" class="field">
                  @foreach (['IN' => 'India', 'US' => 'United States', 'GB' => 'United Kingdom', 'AE' => 'UAE', 'AU' => 'Australia', 'CA' => 'Canada', 'SG' => 'Singapore'] as $code => $label)
                    <option value="{{ $code }}" @selected(old('country', $user->country ?? 'IN') === $code)>{{ $label }}</option>
                  @endforeach
                </select>
              </div>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
              @include('partials.identity-proof', [
                'type' => old('id_type', $user->id_type),
                'number' => old('id_number', $user->id_number),
                'required' => $needsId,
                'label' => 'Identity proof',
              ])
            </div>
          </fieldset>

          {{-- ── 4 · Pay ──────────────────────────────────────────────── --}}
          <fieldset data-step="4" class="space-y-5" hidden>
            <legend class="text-xl font-semibold" tabindex="-1">Choose how to pay</legend>

            <div class="flex items-center justify-between gap-4 rounded-[3px] bg-primary px-5 py-4 text-white">
              <div>
                <div class="text-xs font-semibold uppercase tracking-wider text-accent" data-summary-kind></div>
                <div class="mt-1 text-2xl font-semibold tracking-[-0.02em]" data-summary-amount></div>
              </div>
              <button type="button" data-goto="1" class="shrink-0 text-sm text-white/80 underline underline-offset-4 hover:text-white">Change</button>
            </div>

            <div data-gateways class="grid gap-3 sm:grid-cols-3">
              @foreach ($gatewayLabels as $key => $label)
                <label data-gateway="{{ $key }}" hidden
                       class="flex cursor-pointer items-center gap-3 rounded-[3px] border border-line bg-white px-4 py-3.5 hover:border-primary has-[:checked]:border-primary has-[:checked]:bg-soft">
                  <input type="radio" name="gateway" value="{{ $key }}" class="accent-primary" disabled
                         @checked(old('gateway') === $key)>
                  <span class="text-sm font-medium text-ink">{{ $label }}</span>
                </label>
              @endforeach
            </div>
            @error('gateway')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
            <p data-no-gateway hidden class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
              No payment method can take this gift right now. Please choose a different option, or write to
              <a href="mailto:{{ $org['email'] }}" class="font-medium underline">{{ $org['email'] }}</a>.
            </p>

            <details class="rounded-[3px] border border-line" @if ($optionalOpen) open @endif data-dedication>
              <summary class="cursor-pointer list-none px-4 py-3 text-sm font-medium text-ink [&::-webkit-details-marker]:hidden">
                Add a dedication or note <span class="text-stone-400">(optional)</span>
              </summary>
              <div class="space-y-4 border-t border-line px-4 py-4">
                <div class="grid gap-2 sm:grid-cols-3">
                  @foreach (['' => 'No dedication'] + \App\Models\Transaction::DEDICATION_TYPES as $value => $label)
                    <label class="flex cursor-pointer items-center gap-2.5 rounded-[3px] border border-line bg-white px-3 py-2.5 text-sm hover:border-primary has-[:checked]:border-primary has-[:checked]:bg-soft">
                      <input type="radio" name="dedication_type" value="{{ $value }}" class="accent-primary"
                             @checked($dedicationType === $value)>
                      {{ $label }}
                    </label>
                  @endforeach
                </div>

                <div data-dedication-name @if ($dedicationType === '') hidden @endif>
                  <label for="dedication_name" class="field-label">
                    <span data-dedication-label>{{ \App\Models\Transaction::DEDICATION_TYPES[$dedicationType] ?? 'Name' }}</span>
                  </label>
                  <input id="dedication_name" type="text" name="dedication_name" value="{{ old('dedication_name') }}"
                         maxlength="255" placeholder="Their full name" class="field"
                         @if ($dedicationType !== '') required @endif>
                  @error('dedication_name')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                  <p class="mt-1 text-xs text-stone-500">Printed on your receipt.</p>
                </div>

                <div>
                  <label for="purpose" class="field-label">Purpose on receipt</label>
                  <input id="purpose" type="text" name="purpose" value="{{ old('purpose') }}" maxlength="120"
                         placeholder="e.g. Dog rescue fund" class="field">
                </div>

                <div>
                  <label for="donor_message" class="field-label">Message to our team</label>
                  <textarea id="donor_message" name="donor_message" rows="2" maxlength="1000" class="field"
                            placeholder="A wish for the animals, or how you'd like the gift used">{{ old('donor_message') }}</textarea>
                  @error('donor_message')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                </div>
              </div>
            </details>
          </fieldset>

          {{-- ── Navigation ───────────────────────────────────────────── --}}
          <div class="mt-8 flex items-center gap-3">
            <button type="button" data-back class="btn-ghost" hidden>Back</button>
            <button type="button" data-next class="btn-primary ml-auto">Continue</button>
            <button type="submit" data-submit class="btn-primary ml-auto" hidden>Donate</button>
          </div>
        </div>

        <p class="border-t border-line bg-stone-50/60 px-5 py-3 text-center text-xs text-stone-500 sm:px-8">
          Secure payment through Razorpay, Stripe or PayPal — your card details never reach us.
          @if ($taxNote) {{ $taxNote }} receipt emailed instantly. @endif
        </p>
      </form>

      @include('partials.rescue-carousel')
    </div>
  </section>

  @push('scripts')
    <script>
      (function () {
        const form = document.getElementById('give-form');
        const steps = [...form.querySelectorAll('[data-step]')];
        const currency = form.dataset.currency;
        const limits = @json($limits);
        const gatewayKeys = @json($gatewayKeys);
        const defaultAmount = @json($defaultAmount);
        const DRAFT = 'give.draft';

        const fields = {
          kind: form.elements.kind, plan: form.elements.plan, amount: form.elements.amount,
        };
        const nextButton = form.querySelector('[data-next]');
        const backButton = form.querySelector('[data-back]');
        const submitButton = form.querySelector('[data-submit]');
        const stepError = form.querySelector('[data-step-error]');
        const custom = document.getElementById('custom-amount');

        const format = (minor) => new Intl.NumberFormat(currency === 'INR' ? 'en-IN' : 'en-US',
          { style: 'currency', currency }).format(minor / limits.divisor);

        let current = 1;
        // Which tab is open: one_off, monthly or yearly. The form posts only
        // kind and plan; the tab is the plan's billing cycle, kept for display.
        let tab = 'one_off';
        const cycleOf = (slug) => form.querySelector(`[data-plan="${slug}"]`)?.dataset.planCycle || null;
        const cycleWords = { monthly: ['Every month', 'monthly'], yearly: ['Every year', 'yearly'] };

        // ── Step 1: what is being given ────────────────────────────────
        const on = 'border-primary ring-1 ring-primary';
        const toggle = (el, active, classes) =>
          classes.split(' ').forEach((c) => el.classList.toggle(c, active));

        function paintAmount() {
          const kind = fields.kind.value;
          const amount = Number(fields.amount.value) || 0;

          form.querySelectorAll('[data-tab]').forEach((b) => {
            const active = b.dataset.tab === tab;
            toggle(b, active, 'bg-white text-primary shadow-sm');
            toggle(b, !active, 'text-stone-600');
          });
          form.querySelectorAll('[data-panel]').forEach((p) => { p.hidden = p.dataset.panel !== tab; });
          form.querySelectorAll('[data-preset]').forEach((b) =>
            toggle(b, kind === 'one_off' && Number(b.dataset.preset) === amount, on));
          form.querySelectorAll('[data-plan]').forEach((b) =>
            toggle(b, kind === 'plan' && b.dataset.plan === fields.plan.value, on));
        }

        function setTab(next) {
          const previous = fields.kind.value;
          tab = next;
          fields.kind.value = next === 'one_off' ? 'one_off' : 'plan';
          if (next !== 'one_off') {
            // Keep the chosen plan if it is on this tab, else take the tab's first.
            const panel = form.querySelector(`[data-panel="${next}"]`);
            const chosen = (fields.plan.value && panel.querySelector(`[data-plan="${fields.plan.value}"]`))
              || panel.querySelector('[data-plan]');
            if (chosen) selectPlan(chosen);
          } else {
            fields.plan.value = '';
            // Leaving a plan, its price must not linger as a "custom" amount.
            if (previous === 'plan') {
              fields.amount.value = defaultAmount || '';
              custom.value = '';
            }
          }
          paintAmount();
        }

        function selectPlan(button) {
          fields.plan.value = button.dataset.plan;
          fields.amount.value = button.dataset.planAmount;
          paintAmount();
        }

        form.querySelectorAll('[data-tab]').forEach((b) =>
          b.addEventListener('click', () => { clearError(); setTab(b.dataset.tab); }));
        form.querySelectorAll('[data-plan]').forEach((b) =>
          b.addEventListener('click', () => { clearError(); selectPlan(b); }));
        form.querySelectorAll('[data-preset]').forEach((b) =>
          b.addEventListener('click', () => {
            clearError();
            fields.amount.value = b.dataset.preset;
            custom.value = '';
            paintAmount();
          }));

        custom.addEventListener('input', () => {
          clearError();
          const value = parseFloat(custom.value.replace(/,/g, ''));
          fields.amount.value = Number.isFinite(value) ? Math.round(value * limits.divisor) : '';
          paintAmount();
        });

        function clearError() { stepError.textContent = ''; }

        // ── Per-step validation ────────────────────────────────────────
        function validAmount() {
          const amount = Number(fields.amount.value);

          if (fields.kind.value === 'plan') {
            if (!fields.plan.value) { stepError.textContent = 'Choose a plan.'; return false; }
            return true;
          }
          if (!amount) { stepError.textContent = 'Choose or enter an amount.'; return false; }
          if (amount < limits.min || amount > limits.max) {
            stepError.textContent = `Please enter an amount between ${format(limits.min)} and ${format(limits.max)}.`;
            return false;
          }
          return true;
        }

        function validStep(number) {
          if (number === 1) return validAmount();
          if (number === 4 && !selectedGateway()) return false;

          for (const input of steps[number - 1].querySelectorAll('input, select, textarea')) {
            if (input.disabled || input.type === 'radio') continue;
            if (!input.checkValidity()) { input.reportValidity(); return false; }
          }
          return true;
        }

        // ── Step 4: which gateways can take this gift ──────────────────
        function paintGateways() {
          const keys = gatewayKeys[fields.kind.value === 'plan' ? `plan:${fields.plan.value}` : 'one_off'] || [];
          let anyChecked = false;

          form.querySelectorAll('[data-gateway]').forEach((label) => {
            const available = keys.includes(label.dataset.gateway);
            const radio = label.querySelector('input');
            label.hidden = !available;
            radio.disabled = !available;   // a disabled radio is not submitted
            if (!available) radio.checked = false;
            anyChecked = anyChecked || radio.checked;
          });

          if (!anyChecked && keys.length) {
            form.querySelector(`[data-gateway="${keys[0]}"] input`).checked = true;
          }
          form.querySelector('[data-no-gateway]').hidden = keys.length > 0;
        }

        function selectedGateway() { return form.querySelector('[name="gateway"]:checked'); }

        function paintSummary() {
          const words = fields.kind.value === 'plan' ? cycleWords[cycleOf(fields.plan.value)] : null;
          const amount = format(Number(fields.amount.value));

          form.querySelector('[data-summary-kind]').textContent = words ? words[0] : 'One-time gift';
          form.querySelector('[data-summary-amount]').textContent = amount;
          submitButton.textContent = words ? `Donate ${amount} ${words[1]}` : `Donate ${amount}`;
        }

        // ── Moving between steps ───────────────────────────────────────
        function show(number, focus) {
          current = number;
          steps.forEach((step, i) => { step.hidden = i + 1 !== number; });

          form.querySelectorAll('[data-progress]').forEach((item) => {
            const n = Number(item.dataset.progress);
            toggle(item.querySelector('[data-progress-bar]'), n <= number, 'bg-primary');
            toggle(item.querySelector('[data-progress-bar]'), n > number, 'bg-line');
            toggle(item.querySelector('[data-progress-label]'), n <= number, 'text-ink');
            toggle(item.querySelector('[data-progress-label]'), n > number, 'text-stone-400');
            item.toggleAttribute('aria-current', n === number);
          });

          backButton.hidden = number === 1;
          nextButton.hidden = number === steps.length;
          submitButton.hidden = number !== steps.length;

          if (number === steps.length) { paintGateways(); paintSummary(); }
          saveDraft();

          if (focus) {
            const first = steps[number - 1].querySelector('input:not([type=hidden]):not(:disabled), select');
            (first || steps[number - 1].querySelector('legend'))?.focus({ preventScroll: true });
            form.scrollIntoView({ behavior: 'smooth', block: 'start' });
          }
        }

        nextButton.addEventListener('click', () => { if (validStep(current)) show(current + 1, true); });
        backButton.addEventListener('click', () => show(current - 1, true));
        form.querySelectorAll('[data-goto]').forEach((b) =>
          b.addEventListener('click', () => show(Number(b.dataset.goto), true)));

        form.addEventListener('submit', (event) => {
          // Enter inside a field advances instead of submitting half a form.
          if (current < steps.length) {
            event.preventDefault();
            nextButton.click();
            return;
          }

          for (let n = 1; n <= steps.length; n++) {
            show(n, false);
            if (!validStep(n)) { event.preventDefault(); return; }
          }

          submitButton.disabled = true;     // a second click must not start a second payment
          submitButton.textContent = 'Taking you to payment…';
        });

        // Back/forward cache can restore this page with the button still disabled.
        window.addEventListener('pageshow', (event) => {
          if (event.persisted) { submitButton.disabled = false; paintSummary(); }
        });

        // ── Dedication ─────────────────────────────────────────────────
        const dedication = form.querySelector('[data-dedication]');
        const nameRow = dedication.querySelector('[data-dedication-name]');
        const nameInput = nameRow.querySelector('input');
        const wording = @json(\App\Models\Transaction::DEDICATION_TYPES);

        dedication.addEventListener('change', (event) => {
          if (event.target.name !== 'dedication_type') return;
          const type = event.target.value;
          nameRow.hidden = type === '';
          nameInput.required = type !== '';
          if (type !== '') {
            dedication.querySelector('[data-dedication-label]').textContent = wording[type];
            nameInput.focus();
          }
        });

        // ── Draft: survive a sign-in detour or an accidental reload ────
        // Only what was chosen on step one, never anything personal.
        function saveDraft() {
          try {
            sessionStorage.setItem(DRAFT, JSON.stringify({
              currency, kind: fields.kind.value, plan: fields.plan.value,
              amount: fields.amount.value, step: Math.min(current, 2),
            }));
          } catch (e) { /* storage blocked: the form still works */ }
        }

        function restoreDraft() {
          try {
            const draft = JSON.parse(sessionStorage.getItem(DRAFT) || 'null');
            if (!draft || draft.currency !== currency || !Number(draft.amount)) return 1;

            if (draft.kind === 'plan' && form.querySelector(`[data-plan="${draft.plan}"]`)) {
              fields.kind.value = 'plan';
              fields.plan.value = draft.plan;
              fields.amount.value = form.querySelector(`[data-plan="${draft.plan}"]`).dataset.planAmount;
            } else if (draft.kind === 'one_off') {
              fields.kind.value = 'one_off';
              fields.amount.value = draft.amount;
              if (!form.querySelector(`[data-preset="${draft.amount}"]`)) {
                custom.value = String(draft.amount / limits.divisor);
              }
            }
            return draft.step || 1;
          } catch (e) { return 1; }
        }

        // ── First paint ────────────────────────────────────────────────
        let start = Number(form.dataset.startStep) || 1;
        if (form.dataset.restore === '1') start = Math.max(start, restoreDraft());

        // A rejected submit brings back the posted amount; show a non-preset one.
        if (fields.kind.value === 'one_off' && Number(fields.amount.value)
            && !form.querySelector(`[data-preset="${fields.amount.value}"]`)) {
          custom.value = String(Number(fields.amount.value) / limits.divisor);
        }

        setTab(fields.kind.value === 'plan' ? (cycleOf(fields.plan.value) || 'one_off') : 'one_off');
        show(start, false);
      })();
    </script>
  @endpush
@endsection
