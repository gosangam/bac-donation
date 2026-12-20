<!doctype html>
<html lang="en" class="h-full">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <title>@yield('title', 'Dashboard') · {{ config('payments.org.name') }}</title>
  @include('partials.theme-head')
</head>
<body class="min-h-full bg-white font-serif text-ink antialiased">
<div class="min-h-screen flex flex-col">
  @guest
  <nav class="relative z-40 bg-primary font-nav text-white">
    <div class="mx-auto flex h-[84px] max-w-6xl items-center justify-between gap-4 px-4 sm:px-6">
      <a href="{{ route('checkout.choose') }}" class="flex min-w-0 items-center">
        @include('partials.brand')
      </a>
      <div class="flex shrink-0 items-center gap-4 text-sm sm:gap-6">
        <a href="{{ route('login') }}" class="whitespace-nowrap font-semibold uppercase tracking-wide">
          <span class="hidden sm:inline">My donations</span>
          <span class="sm:hidden">Sign in</span>
        </a>
        @unless (request()->routeIs('checkout.choose'))
          <a href="{{ route('checkout.choose') }}" class="btn-secondary !px-4 !py-2.5">Donate</a>
        @endunless
      </div>
    </div>
  </nav>
  @endguest

  @auth
  {{-- Solid, not blurred: backdrop-filter would make this nav the containing
       block for the fixed mobile drawer inside it, trapping the drawer here. --}}
  <nav class="relative z-40 bg-primary font-nav text-white">
    <div class="max-w-6xl mx-auto px-4 sm:px-6">
      <div class="flex items-center gap-3 sm:gap-6 h-16 sm:h-[72px]">
        <a href="{{ route(auth()->user()->is_admin ? 'admin.index' : 'dashboard') }}"
           class="flex items-center shrink-0 min-w-0">
          @include('partials.brand')
        </a>

        {{-- Inline on desktop; on mobile the links move to their own row below so
             the current page is not pushed off the edge. --}}
        <div class="hidden sm:flex items-center gap-1 text-sm overflow-x-auto">
          @include('partials.nav-links')
        </div>

        <div class="ml-auto flex items-center gap-3 shrink-0">
          @include('partials.profile-menu')

          @include('partials.mobile-nav')
        </div>
      </div>
    </div>
  </nav>
  @endauth

  {{-- A page that defines 'landing' lays out its own full-width sections and
       places the flash messages itself; everything else gets the container. --}}
  @hasSection('landing')
    <main class="flex-1">@yield('landing')</main>
  @else
    <main class="w-full max-w-6xl mx-auto flex-1 px-4 sm:px-6 py-10">
      @include('partials.flash')
      @yield('content')
    </main>
  @endif

  @unless (request()->routeIs('admin.*'))
    @include('partials.footer')
  @endunless
</div>

{{-- Partials that need behaviour push it here, so their script lands once and
     after the markup it drives. --}}
@stack('scripts')
</body>
</html>
