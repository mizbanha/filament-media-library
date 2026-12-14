@php
    $items = $getItems();
    $size = $getSize();
    $limit = $getLimit();
    $shown = array_slice($items, 0, $limit);
    $more = count($items) - count($shown);
    $round = $isCircular() ? 'rounded-full' : 'rounded-lg';
@endphp

<div class="cf-media-column flex items-center gap-2 px-3 py-2" x-data="{ hover: null }">
    @if ($items === [])
        <span class="text-sm text-gray-400">—</span>
    @else
        <div @class(['flex items-center', '-space-x-2 rtl:space-x-reverse' => $isStacked(), 'gap-1.5' => ! $isStacked()])>
            @foreach ($shown as $item)
                <a
                    href="{{ $item['url'] }}"
                    target="_blank"
                    rel="noopener"
                    x-on:click.stop
                    x-on:mouseenter="hover = {{ $loop->index }}"
                    x-on:mouseleave="hover = null"
                    title="{{ $item['name'] }}"
                    @class(['relative block shrink-0 overflow-hidden bg-gray-100 ring-2 ring-white dark:bg-white/5 dark:ring-gray-900', $round])
                    style="width: {{ $size }}px; height: {{ $size }}px"
                >
                    @if ($item['thumb'])
                        <img src="{{ $item['thumb'] }}" alt="{{ $item['alt'] }}" loading="lazy" class="size-full object-cover" />
                    @else
                        <span class="flex size-full flex-col items-center justify-center text-gray-400">
                            <x-filament::icon :icon="$item['icon']" class="size-4" />
                            <span class="text-[8px] font-bold leading-none">{{ $item['ext'] }}</span>
                        </span>
                    @endif

                    @if ($item['thumb'])
                        <span
                            x-show="hover === {{ $loop->index }}"
                            x-cloak
                            x-transition.opacity
                            class="pointer-events-none fixed z-50 mt-2 hidden rounded-xl bg-white p-1 shadow-2xl ring-1 ring-gray-950/10 sm:block dark:bg-gray-800 dark:ring-white/10"
                            x-init="$watch('hover', v => { if (v === {{ $loop->index }}) { const r = $el.parentElement.getBoundingClientRect(); $el.style.top = (r.bottom + 4) + 'px'; $el.style.left = Math.max(8, r.left) + 'px' } })"
                        >
                            <img src="{{ $item['thumb'] }}" alt="" class="max-h-56 max-w-56 rounded-lg object-contain" />
                        </span>
                    @endif
                </a>
            @endforeach

            @if ($more > 0)
                <span @class(['relative grid shrink-0 place-items-center bg-gray-100 text-xs font-semibold text-gray-600 ring-2 ring-white dark:bg-gray-800 dark:text-gray-300 dark:ring-gray-900', $round]) style="width: {{ $size }}px; height: {{ $size }}px">+{{ $more }}</span>
            @endif
        </div>

        @if ($shouldShowName() && count($items) === 1)
            <div class="min-w-0">
                <p class="truncate text-sm font-medium text-gray-950 dark:text-white">{{ $items[0]['name'] }}</p>
                <p class="text-xs text-gray-500 dark:text-gray-400"><span dir="ltr">{{ $items[0]['ext'] }} · {{ $items[0]['size'] }}</span></p>
            </div>
        @endif
    @endif
</div>
