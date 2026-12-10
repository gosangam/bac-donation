@extends('layouts.app')
@section('title', 'Complete payment')
@section('content')
  <div class="max-w-lg mx-auto text-center">
    <div class="card p-8 sm:p-10">
      <h1 class="text-2xl font-semibold tracking-[-0.01em] text-ink">Complete your payment</h1>
      <p class="text-sm text-stone-500 mt-2">
        The {{ ucfirst($gateway) }} window should open automatically.
      </p>

      <div class="mt-6 text-left bg-stone-50 rounded-[3px] p-4 text-sm">
        <div class="flex justify-between py-1"><span class="text-stone-500">Amount</span>
          <span class="font-medium">{{ $transaction->amount_formatted }}</span></div>
        <div class="flex justify-between py-1"><span class="text-stone-500">Reference</span>
          <span class="font-mono text-xs">{{ $transaction->reference }}</span></div>
      </div>

      <p id="pay-error" role="alert" hidden
         class="mt-6 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-left text-sm text-red-800"></p>

      <button id="pay" class="btn-primary mt-6 w-full">
        Open payment window
      </button>
      <p class="mt-4 text-xs text-stone-500">
        Closed it by accident? Click above to reopen — you have not been charged.
      </p>
    </div>
  </div>

  <script src="https://checkout.razorpay.com/v1/checkout.js"></script>
  <script>
    // Amount is deliberately absent: it is fixed by the order/subscription that
    // the server already created, so it cannot be tampered with here.
    const options = @json($options);

    options.handler = function (response) {
      // Post back to our return route so the payment is confirmed server-side.
      const form = document.createElement('form');
      form.method = 'POST';
      form.action = @json(route('checkout.return', $transaction));
      const fields = {
        _token: document.querySelector('meta[name="csrf-token"]').content,
        ...response,
      };
      for (const [name, value] of Object.entries(fields)) {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = name;
        input.value = value ?? '';
        form.appendChild(input);
      }
      document.body.appendChild(form);
      form.submit();
    };

    const token = document.querySelector('meta[name="csrf-token"]').content;
    const failedUrl = @json(route('checkout.failed', $transaction));
    let lastError = null;

    // Razorpay lets the donor retry inside its window after a decline, so a
    // failure is recorded without leaving the page. Only closing the window
    // afterwards sends them on to the failure screen.
    function reportFailure(error, redirect) {
      const body = new URLSearchParams({ _token: token });
      for (const key of ['code', 'description', 'reason', 'step', 'source']) {
        if (error && error[key]) body.set(key, String(error[key]).slice(0, 200));
      }

      if (redirect) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = failedUrl;
        for (const [name, value] of body) {
          const input = document.createElement('input');
          input.type = 'hidden';
          input.name = name;
          input.value = value;
          form.appendChild(input);
        }
        document.body.appendChild(form);
        form.submit();
        return;
      }

      // Best effort: a logging call must never get in the donor's way.
      fetch(failedUrl, { method: 'POST', body, redirect: 'manual', keepalive: true }).catch(() => {});
    }

    options.modal = {
      ondismiss: function () {
        if (lastError) {
          reportFailure(lastError, true);
        } else {
          window.location = @json(route('checkout.cancel', $transaction));
        }
      },
    };

    const rzp = new Razorpay(options);
    rzp.on('payment.failed', function (response) {
      lastError = response.error || {};
      reportFailure(lastError, false);

      const message = document.getElementById('pay-error');
      message.textContent = (lastError.description || 'The payment could not be completed.') +
        ' You have not been charged — you can try again.';
      message.hidden = false;
    });

    document.getElementById('pay').onclick = () => rzp.open();
    rzp.open();
  </script>
@endsection
