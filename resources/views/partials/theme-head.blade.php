{{-- The design system, shared by both layouts. Tailwind runs from the Play CDN
     (there is no build step), so the palette and the few component classes
     live here once rather than being repeated across every view.

     Palette: the main website's red (#f20d0d) as the primary and its
     yellow as the accent, on a white
     ground with near-black ink. `soft` is a pale tint of the yellow for
     highlighted bands and the current nav item; `blush` a pale tint of the red
     that some sections fade down from, so the page is not one flat white. --}}
{{-- Served from public/, not the logo URL: a favicon should not depend on
     another site staying up. --}}
<link rel="icon" href="{{ asset('favicon.ico') }}" sizes="32x32">
<link rel="icon" type="image/png" href="{{ asset('favicon-32x32.png') }}" sizes="32x32">
<link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
{{-- Type matches the main website: proxima-nova in the header, adobe-garamond-pro
     for everything else. Both are Adobe Fonts, which serve only to the domains
     listed in a kit, so the kit id is configuration. Without one, EB Garamond
     and Montserrat stand in as the closest free faces. --}}
@if ($adobeFontsKit = config('payments.org.adobe_fonts_kit'))
  <link rel="preconnect" href="https://use.typekit.net" crossorigin>
  <link rel="stylesheet" href="https://use.typekit.net/{{ $adobeFontsKit }}.css">
@endif
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=EB+Garamond:wght@400;500;600;700&family=Montserrat:wght@400;500;600;700&display=swap" rel="stylesheet">
<script src="https://cdn.tailwindcss.com"></script>
<script>
  tailwind.config = {
    theme: {
      extend: {
        fontFamily: {
          serif: ['adobe-garamond-pro', '"EB Garamond"', 'Garamond', 'ui-serif', 'Georgia', 'serif'],
          nav: ['proxima-nova', 'Montserrat', 'ui-sans-serif', 'system-ui', 'sans-serif'],
        },
        colors: {
          ink: '#1C1917',
          primary: { DEFAULT: '#F20D0D', dark: '#C90A0A' },
          accent: { DEFAULT: '#FDEE00', dark: '#EBDB00' },
          soft: '#FFF9D1',
          blush: '#FFE9E7',
          line: '#ECE7E2',
        },
      },
    },
  }
</script>
<style>
  /* The hidden attribute must win over a utility's display (flex, grid…), or
     "hidden" buttons and panels stay on screen. */
  [hidden] { display: none !important; }
</style>
<style type="text/tailwindcss">
  @layer components {
    .btn-primary { @apply inline-flex items-center justify-center gap-2 rounded-[3px] bg-primary px-5 py-3 text-sm font-semibold uppercase tracking-wide text-white transition hover:bg-primary-dark focus:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 focus-visible:ring-offset-white disabled:cursor-not-allowed disabled:opacity-40; }
    .btn-secondary { @apply inline-flex items-center justify-center gap-2 rounded-[3px] bg-accent px-5 py-3 text-sm font-semibold uppercase tracking-wide text-ink transition hover:bg-accent-dark focus:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2; }
    .btn-ghost { @apply inline-flex items-center justify-center gap-2 rounded-[3px] border border-line bg-white px-4 py-2.5 text-sm font-semibold text-ink transition hover:border-primary hover:text-primary; }
    .eyebrow { @apply inline-flex items-center gap-2.5 text-[15px] font-medium text-ink before:block before:h-2.5 before:w-2.5 before:bg-primary before:content-['']; }
    .card { @apply rounded-md border border-line bg-white; }
    .field { @apply w-full rounded-[3px] border border-line bg-white px-3 py-2.5 text-sm text-ink placeholder:text-stone-400 focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20; }
    .field-label { @apply mb-1.5 block text-sm font-medium text-ink; }
  }
</style>
