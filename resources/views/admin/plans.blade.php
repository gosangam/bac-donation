@extends('layouts.app')
@section('title', 'Plans')
@section('content')
  <h1 class="text-2xl font-semibold text-slate-900 mb-1">Plans</h1>
  <p class="text-sm text-slate-500 mb-6">
    A plan must also exist inside each gateway you want to offer it through. This app only stores the
    mapping — creating the plan in Razorpay, Stripe or PayPal is done in their dashboards.
  </p>

  <div class="space-y-4 mb-8">
    @forelse ($plans as $plan)
      <details class="bg-white rounded-xl border border-slate-200">
        <summary class="px-4 sm:px-5 py-4 cursor-pointer flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
          <div class="min-w-0">
            <span class="font-semibold text-slate-900">{{ $plan->name }}</span>
            <span class="text-sm text-slate-500 sm:ml-2 block sm:inline">{{ $plan->amount_formatted }} · {{ $plan->cadence }}</span>
          </div>
          {{-- Wraps rather than pushing the row past the viewport on a phone. --}}
          <div class="flex flex-wrap items-center gap-2 text-xs">
            @foreach (['razorpay', 'stripe', 'paypal'] as $g)
              <span class="px-2 py-0.5 rounded {{ $plan->gatewayPlanId($g) ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-400' }}">{{ $g }}</span>
            @endforeach
            @include('partials.status-badge', ['status' => $plan->is_active ? 'active' : 'cancelled'])
          </div>
        </summary>
        <form method="POST" action="{{ route('admin.plans.update', $plan) }}" class="px-4 sm:px-5 pb-5 pt-2 border-t border-slate-100">
          @csrf @method('PUT')
          @include('admin.partials.plan-fields', ['plan' => $plan])
          <button class="mt-4 rounded-lg bg-primary text-white px-4 py-2 text-sm font-medium">Save changes</button>
        </form>
      </details>
    @empty
      <div class="bg-white rounded-xl border border-slate-200 p-8 text-center text-sm text-slate-500">
        No plans yet. Add the first one below.
      </div>
    @endforelse
  </div>

  <section class="bg-white rounded-xl border border-slate-200 p-5">
    <h2 class="font-semibold text-slate-900 mb-4">Add a plan</h2>
    <form method="POST" action="{{ route('admin.plans.store') }}">
      @csrf
      @include('admin.partials.plan-fields', ['plan' => null])
      <button class="mt-4 rounded-lg bg-primary text-white px-4 py-2 text-sm font-medium">Create plan</button>
    </form>
  </section>

  <script>
    // Custom searchable dropdown fed by the gateway's own plan list. The input stays
    // free-text, so an id can still be pasted if the gateway call fails.
    function renderPlanOptions(input, query) {
      const list = input._list;
      const needle = query.trim().toLowerCase();
      const matches = (input._plans || []).filter((plan) =>
        !needle || plan.id.toLowerCase().includes(needle) || plan.label.toLowerCase().includes(needle));

      list.innerHTML = '';
      if (!input._plans?.length) {
        closePlanOptions(input);
        return;
      }
      if (!matches.length) {
        const empty = document.createElement('li');
        empty.className = 'px-3 py-2 text-slate-500';
        empty.textContent = 'No matching plans';
        list.appendChild(empty);
      }
      for (const plan of matches) {
        const item = document.createElement('li');
        item.setAttribute('role', 'option');
        item.className = 'px-3 py-2 cursor-pointer hover:bg-slate-100 border-b border-slate-100 last:border-0';
        item.innerHTML = '<div class="font-medium text-slate-900"></div><div class="font-mono text-slate-500"></div>';
        item.children[0].textContent = plan.label || plan.id;
        item.children[1].textContent = plan.id;
        // mousedown fires before the input's blur, so the pick is not lost.
        item.addEventListener('mousedown', (event) => {
          event.preventDefault();
          input.value = plan.id;
          closePlanOptions(input);
        });
        list.appendChild(item);
      }
      list.classList.remove('hidden');
      input.setAttribute('aria-expanded', 'true');
    }

    function closePlanOptions(input) {
      input._list?.classList.add('hidden');
      input.setAttribute('aria-expanded', 'false');
    }

    document.querySelectorAll('[data-plan-combobox] input').forEach((input) => {
      input._list = input.parentElement.querySelector('ul');
      input.addEventListener('focus', () => input._plans && renderPlanOptions(input, ''));
      input.addEventListener('input', () => input._plans && renderPlanOptions(input, input.value));
      input.addEventListener('blur', () => closePlanOptions(input));
      input.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') closePlanOptions(input);
      });
    });

    document.querySelectorAll('[data-fetch-plans]').forEach((button) => {
      button.addEventListener('click', async () => {
        const gateway = button.dataset.fetchPlans;
        const targetId = button.dataset.target;
        const input = document.getElementById(targetId);
        const list = document.getElementById(targetId + '-options');
        const status = document.querySelector(`[data-plans-status="${targetId}"]`);

        button.disabled = true;
        const original = button.textContent;
        button.textContent = 'Fetching…';
        status.textContent = '';
        status.className = 'text-xs text-slate-500 mt-1';

        try {
          const response = await fetch(`{{ url('admin/gateway-plans') }}/${gateway}`, {
            headers: { Accept: 'application/json' },
          });
          const data = await response.json();

          if (!response.ok) throw new Error(data.error || `HTTP ${response.status}`);

          input._plans = data.plans.map((plan) => {
            const money = plan.amount != null
              ? new Intl.NumberFormat(plan.currency === 'INR' ? 'en-IN' : 'en-US',
                  { style: 'currency', currency: plan.currency }).format(plan.amount / 100)
              : null;
            return { id: plan.id, label: [plan.name, money, plan.cadence].filter(Boolean).join(' · ') };
          });
          input._list = list;
          renderPlanOptions(input, '');

          status.textContent = data.plans.length
            ? `${data.plans.length} plan(s) — search or pick one.`
            : 'No recurring plans exist in that gateway yet.';
          if (data.plans.length) input.focus();
        } catch (error) {
          status.textContent = error.message;
          status.className = 'text-xs text-red-600 mt-1';
        } finally {
          button.disabled = false;
          button.textContent = original;
        }
      });
    });
  </script>
@endsection
