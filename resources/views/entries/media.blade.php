@php
    $items = $getItems();
    $images = array_values(array_filter($items, fn ($i) => $i['is_image']));
    $others = array_values(array_filter($items, fn ($i) => ! $i['is_image']));
@endphp

<x-dynamic-component :component="$getEntryWrapperView()" :entry="$entry">
    <div class="cf-media-entry space-y-3" x-data="{ open: null, images: @js(array_map(fn ($i) => ['url' => $i['url'], 'name' => $i['name'], 'alt' => $i['alt']], $images)) }" x-on:keydown.escape.window="open = null" x-on:keydown.arrow-right.window="open !== null && (open = (open + 1) % images.length)" x-on:keydown.arrow-left.window="open !== null && (open = (open - 1 + images.length) % images.length)">
        @if ($items === [])
            <p class="text-sm text-gray-400">—</p>
        @endif

        @if ($images !== [])
            <div class="grid gap-3" style="grid-template-columns: repeat({{ min($getGridColumns(), max(1, count($images))) }}, minmax(0, 1fr))">
                @foreach ($images as $item)
                    <figure class="overflow-hidden rounded-xl bg-gray-50 ring-1 ring-gray-950/5 dark:bg-white/5 dark:ring-white/10">
                        <button type="button" class="block w-full" x-on:click="open = {{ $loop->index }}">
                            <img src="{{ $item['thumb'] ?? $item['url'] }}" alt="{{ $item['alt'] }}" loading="lazy" class="aspect-video w-full object-cover transition hover:opacity-90" />
                        </button>
                        @if ($shouldShowDetails())
                            <figcaption class="px-3 py-2 text-xs text-gray-600 dark:text-gray-300">
                                <p class="truncate font-medium text-gray-950 dark:text-white">{{ $item['name'] }}</p>
                                @if ($item['alt'])
                                    <p class="mt-0.5 truncate text-gray-500 dark:text-gray-400">{{ $item['alt'] }}</p>
                                @endif
                            </figcaption>
                        @endif
                    </figure>
                @endforeach
            </div>
        @endif

        @foreach ($others as $item)
            <div class="overflow-hidden rounded-xl ring-1 ring-gray-950/5 dark:ring-white/10">
                @if ($item['kind'] === 'pdf')
                    <iframe src="{{ $item['url'] }}#view=FitH" class="w-full bg-white" style="height: {{ $getPdfHeight() }}px" loading="lazy" title="{{ $item['name'] }}"></iframe>
                @elseif ($item['kind'] === 'video')
                    <video src="{{ $item['url'] }}" @if ($item['thumb']) poster="{{ $item['thumb'] }}" @endif controls preload="metadata" class="max-h-[28rem] w-full bg-black"></video>
                @elseif ($item['kind'] === 'audio')
                    <div class="p-3"><audio src="{{ $item['url'] }}" controls preload="metadata" class="w-full"></audio></div>
                @endif
                <div class="flex items-center gap-3 bg-gray-50 px-3 py-2 dark:bg-white/5">
                    <x-filament::icon :icon="$item['icon']" class="size-5 shrink-0 text-gray-400" />
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-medium text-gray-950 dark:text-white">{{ $item['name'] }}</p>
                        <p class="text-xs text-gray-500 dark:text-gray-400"><span dir="ltr">{{ $item['ext'] }} · {{ $item['size'] }}</span></p>
                    </div>
                    <x-filament::link :href="$item['url']" target="_blank" icon="heroicon-m-arrow-down-tray" size="sm">
                        {{ __('media-library::media-library.download') }}
                    </x-filament::link>
                </div>
            </div>
        @endforeach

        {{-- Lightbox --}}
        <template x-teleport="body">
            <div x-show="open !== null" x-cloak x-transition.opacity class="fixed inset-0 z-50 flex items-center justify-center bg-gray-950/90 p-4" x-on:click.self="open = null">
                <button type="button" class="absolute end-4 top-4 rounded-full bg-white/10 p-2 text-white hover:bg-white/20" x-on:click="open = null">
                    <x-filament::icon icon="heroicon-m-x-mark" class="size-5" />
                </button>
                <template x-if="open !== null">
                    <figure class="flex max-h-full max-w-6xl flex-col items-center gap-3">
                        <img :src="images[open].url" :alt="images[open].alt" class="max-h-[85vh] max-w-full rounded-lg object-contain shadow-2xl" />
                        <figcaption class="text-sm text-white/80" x-text="images[open].name + (images.length > 1 ? ` (${open + 1}/${images.length})` : '')"></figcaption>
                    </figure>
                </template>
                <button type="button" x-show="images.length > 1" class="absolute start-4 top-1/2 -translate-y-1/2 rounded-full bg-white/10 p-3 text-white hover:bg-white/20" x-on:click="open = (open - 1 + images.length) % images.length">
                    <x-filament::icon icon="heroicon-m-chevron-left" class="size-5 rtl:rotate-180" />
                </button>
                <button type="button" x-show="images.length > 1" class="absolute end-4 top-1/2 -translate-y-1/2 rounded-full bg-white/10 p-3 text-white hover:bg-white/20" x-on:click="open = (open + 1) % images.length">
                    <x-filament::icon icon="heroicon-m-chevron-right" class="size-5 rtl:rotate-180" />
                </button>
            </div>
        </template>
    </div>
</x-dynamic-component>
