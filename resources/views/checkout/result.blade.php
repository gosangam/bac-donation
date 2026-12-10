@extends('layouts.app')

{{-- Where every checkout ends — whichever gateway, whichever way it went.
     Three outcomes, each with its own words, because "something went wrong"
     is the least useful thing to tell someone who may have just paid:

       paid                  thank-you, receipt, what happens next
       pending               still confirming; the page re-checks by itself
       failed / cancelled    nothing taken (or what to do if it was), try again

     Expects: $txn, and $error — the gateway's own message, if it gave one. --}}
@php
  $org = config('payments.org');
  $state = match (true) {
    $txn->isPaid() => 'success',
    in_array($txn->status, ['failed', 'cancelled'], true) => 'failure',
    default => 'pending',
  };
  $cancelled = $txn->status === 'cancelled';
  $monthly = $txn->type === 'subscription';
@endphp
@section('title', ['success' => 'Thank you', 'pending' => 'Confirming payment', 'failure' => 'Payment unsuccessful'][$state])

@section('content')
  <div class="mx-auto max-w-lg py-4 sm:py-10">
    <div class="card overflow-hidden text-center shadow-[0_18px_40px_-28px_rgba(28,25,23,.35)]">
      <div class="px-6 pb-6 pt-9 sm:px-10">

        @if ($state === 'success')
          <span class="mx-auto grid h-14 w-14 place-items-center rounded-full bg-emerald-100 text-emerald-700">
            <svg class="h-7 w-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg>
          </span>
          <h1 class="mt-5 text-2xl font-semibold tracking-[-0.01em]">Thank you, {{ \Illuminate\Support\Str::of($txn->donor_name)->before(' ') }}</h1>
          <p class="mt-2 text-[15px] leading-relaxed text-stone-600">
            Your {{ $monthly ? 'monthly gift' : 'gift' }} of <strong class="text-ink">{{ $txn->amount_formatted }}</strong>
            has reached the animals of Vrindavan.
            @if ($monthly) It will renew automatically each month; you can cancel any time from your dashboard. @endif
          </p>
        @elseif ($state === 'pending')
          <span class="mx-auto grid h-14 w-14 place-items-center rounded-full bg-amber-100 text-amber-700">
            <svg class="h-7 w-7 animate-spin" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M12 3a9 9 0 1 0 9 9" /></svg>
          </span>
          <h1 class="mt-5 text-2xl font-semibold tracking-[-0.01em]">Confirming your payment…</h1>
          <p class="mt-2 text-[15px] leading-relaxed text-stone-600">
            {{ $txn->gateway_label }} hasn't confirmed this payment yet. That is usually a matter of seconds.
            This page updates by itself — there's no need to pay again.
          </p>
          @if ($txn->gateway_sync_error)
            <p class="mt-3 text-sm text-amber-700">We couldn't reach {{ $txn->gateway_label }} just now, so this may be out of date.</p>
          @endif
        @else
          <span class="mx-auto grid h-14 w-14 place-items-center rounded-full bg-red-100 text-primary">
            <svg class="h-7 w-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>
          </span>
          <h1 class="mt-5 text-2xl font-semibold tracking-[-0.01em]">
            {{ $cancelled ? 'Payment cancelled' : "Your payment didn't go through" }}
          </h1>
          <p class="mt-2 text-[15px] leading-relaxed text-stone-600">
            @if ($cancelled)
              You closed the payment before it finished, so nothing has been charged.
            @else
              {{ $error ?: 'The payment could not be completed.' }}
              If your bank shows a debit, it is reversed by the payment provider — normally within 5–7 working days.
            @endif
          </p>
        @endif

        <dl class="mt-7 space-y-2.5 rounded-[3px] bg-stone-50 p-4 text-left text-sm">
          @foreach (array_filter([
            'Amount' => $txn->amount_formatted,
            'Receipt no.' => $state === 'success' ? $txn->receipt_no : null,
            'Reference' => $txn->reference,
          ]) as $label => $value)
            <div class="flex justify-between gap-6">
              <dt class="text-stone-500">{{ $label }}</dt>
              <dd class="break-all text-right {{ $label === 'Reference' ? 'font-mono text-xs' : 'font-medium text-ink' }}">{{ $value }}</dd>
            </div>
          @endforeach
        </dl>

        @if ($state === 'success')
          <p class="mt-5 text-sm leading-relaxed text-stone-600">
            Your receipt is on its way to <strong class="text-ink">{{ $txn->donor_email }}</strong>.
            @guest
              We're also setting up an account for that address — watch for an email to choose a password.
            @endguest
          </p>
        @endif
      </div>

      <div class="flex flex-col gap-3 border-t border-line bg-stone-50/60 px-6 py-5 sm:flex-row sm:justify-center sm:px-10">
        @if ($state === 'success')
          <a href="{{ route('transactions.receipt', $txn) }}" class="btn-primary">Download receipt</a>
          <a href="{{ route('checkout.choose') }}" class="btn-ghost">Give again</a>
        @elseif ($state === 'pending')
          <a href="{{ route('checkout.result', $txn) }}" class="btn-primary">Check now</a>
        @else
          <a href="{{ route('checkout.choose') }}" class="btn-primary">Try again</a>
          <a href="mailto:{{ $org['email'] }}?subject={{ rawurlencode('Donation '.$txn->reference) }}" class="btn-ghost">Contact us</a>
        @endif
      </div>
    </div>

    @if ($state === 'failure')
      <p class="mt-4 text-center text-xs text-stone-500">
        Need a hand? Write to <a href="mailto:{{ $org['email'] }}" class="underline">{{ $org['email'] }}</a>
        and quote <span class="font-mono">{{ $txn->reference }}</span>.
      </p>
    @endif
  </div>

  @push('scripts')
    <script>
      (function () {
        const state = @json($state);

        // The gift is made: the draft amount on the form must not greet them next time.
        if (state === 'success') {
          try { sessionStorage.removeItem('give.draft'); } catch (e) {}
        }

        // Webhooks can lag; re-check a few times, then stop and leave the button.
        if (state === 'pending') {
          const key = 'give.poll.' + @json($txn->reference);
          const tries = Number(sessionStorage.getItem(key) || 0);

          if (tries < 10) {
            sessionStorage.setItem(key, String(tries + 1));
            setTimeout(() => window.location.reload(), 6000);
          }
        }
      })();
    </script>
  @endpush
@endsection
