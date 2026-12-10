{{-- Recent rescues: a swipeable strip of photos. Native scroll-snap does the
     movement, so touch, trackpad and keyboard work without a library; the script
     only adds the arrows and a gentle auto-advance that stops on any interaction
     and never runs for visitors who ask for reduced motion.

     Expects: $rescues — [{url, caption}, ...]. Renders nothing when empty. --}}
@if (count($rescues))
  <section class="mt-10" aria-label="Animals we've helped recently" data-rescue-carousel>
    <div class="mb-3 flex items-end justify-between gap-4">
      <h2 class="text-base font-semibold text-ink">Helped recently</h2>
      @if (count($rescues) > 1)
        <div class="flex gap-2">
          <button type="button" data-carousel-prev aria-label="Previous photo"
                  class="grid h-9 w-9 place-items-center rounded-[3px] border border-line bg-white hover:border-primary hover:text-primary">
            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>
          </button>
          <button type="button" data-carousel-next aria-label="Next photo"
                  class="grid h-9 w-9 place-items-center rounded-[3px] border border-line bg-white hover:border-primary hover:text-primary">
            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
          </button>
        </div>
      @endif
    </div>

    <ul data-carousel-track tabindex="0"
        class="flex snap-x snap-mandatory gap-3 overflow-x-auto scroll-smooth pb-2 [-ms-overflow-style:none] [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
      @foreach ($rescues as $rescue)
        <li class="relative aspect-[4/3] w-[78%] shrink-0 snap-start overflow-hidden rounded-md bg-stone-100 sm:w-[46%] md:w-[31%]">
          <img src="{{ $rescue['url'] }}" alt="{{ $rescue['caption'] }}" loading="lazy" decoding="async"
               class="h-full w-full object-cover">
          <p class="absolute inset-x-0 bottom-0 bg-gradient-to-t from-black/70 to-transparent px-3 pb-2.5 pt-8 text-sm font-medium text-white">
            {{ $rescue['caption'] }}
          </p>
        </li>
      @endforeach
    </ul>
  </section>

  @push('scripts')
    <script>
      (function () {
        const root = document.querySelector('[data-rescue-carousel]');
        const track = root && root.querySelector('[data-carousel-track]');
        if (!track) return;

        const step = (direction) => {
          const slide = track.firstElementChild;
          const width = slide.getBoundingClientRect().width + 12;
          const atEnd = track.scrollLeft + track.clientWidth >= track.scrollWidth - 4;

          if (direction > 0 && atEnd) {
            track.scrollTo({ left: 0 });
          } else if (direction < 0 && track.scrollLeft <= 4) {
            track.scrollTo({ left: track.scrollWidth });
          } else {
            track.scrollBy({ left: direction * width });
          }
        };

        root.querySelector('[data-carousel-prev]')?.addEventListener('click', () => { stop(); step(-1); });
        root.querySelector('[data-carousel-next]')?.addEventListener('click', () => { stop(); step(1); });

        let timer = null;
        const stop = () => { clearInterval(timer); timer = null; };
        const start = () => {
          if (timer || track.children.length < 2) return;
          timer = setInterval(() => step(1), 5000);
        };

        if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
          start();
          ['pointerdown', 'focusin', 'wheel', 'touchstart'].forEach((e) =>
            root.addEventListener(e, stop, { passive: true }));
          root.addEventListener('mouseenter', stop);
          document.addEventListener('visibilitychange', () => document.hidden && stop());
        }

        track.addEventListener('keydown', (event) => {
          if (event.key === 'ArrowRight') { event.preventDefault(); stop(); step(1); }
          if (event.key === 'ArrowLeft') { event.preventDefault(); stop(); step(-1); }
        });
      })();
    </script>
  @endpush
@endif
