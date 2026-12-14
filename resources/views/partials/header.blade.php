<header class="flex flex-wrap items-center gap-3 border-b border-gray-950/5 px-4 py-3 sm:px-5 dark:border-white/10">
    {{-- The page already carries the title; the modal needs its own. --}}
    <div @class(['flex items-center gap-3', 'hidden' => $inline])>
        <span class="grid size-10 place-items-center rounded-xl bg-linear-to-br from-primary-400 to-primary-600 text-white shadow-sm shadow-primary-600/30">
            <x-filament::icon icon="heroicon-o-photo" class="size-5" />
        </span>
        <div class="leading-tight">
            <h2 class="text-base font-semibold">{{ $t('title') }}</h2>
            <p class="text-xs text-gray-500 dark:text-gray-400">
                @if ($manage)
                    {{ $t('subtitle_browse') }}
                @elseif ($multiple)
                    {{ $t('subtitle_multiple') }}
                    @if ($constraints['max'] ?? null) <span class="ltr" dir="ltr">({{ $t('max_items', ['max' => $constraints['max']]) }})</span> @endif
                @else
                    {{ $t('subtitle_single') }}
                @endif
            </p>
        </div>
    </div>

    {{-- Library sources (media-library.sources): one switch for several libraries. --}}
    @if (count($sources) > 1)
        <div class="flex max-w-full items-center gap-1 overflow-x-auto rounded-lg bg-gray-100 p-1 text-sm dark:bg-white/5" role="tablist" aria-label="{{ $t('sources.label') }}">
            @foreach ($sources as $item)
                <button type="button" role="tab" wire:key="source-{{ $item['name'] }}"
                    aria-selected="{{ $item['name'] === $currentSource ? 'true' : 'false' }}"
                    @if ($item['name'] !== $currentSource) wire:click="switchSource(@js($item['name']))" @endif
                    @class([
                        'shrink-0 rounded-md px-3 py-1 transition',
                        'bg-white font-medium text-primary-700 shadow-sm dark:bg-gray-800 dark:text-primary-300' => $item['name'] === $currentSource,
                        'text-gray-600 hover:text-gray-900 dark:text-gray-400 dark:hover:text-gray-200' => $item['name'] !== $currentSource,
                    ])>{{ $item['label'] }}</button>
            @endforeach
        </div>
    @elseif ($currentSource !== 'default')
        <span class="rounded-full bg-primary-50 px-2.5 py-0.5 text-xs text-primary-700 dark:bg-primary-500/10 dark:text-primary-300">{{ \Mizbanha\FilamentMediaLibrary\Support\Sources::label($currentSource) }}</span>
    @endif

    <div class="order-last flex w-full items-center gap-2 sm:order-0 sm:ms-auto sm:w-auto">
        <div class="relative flex-1 sm:w-72">
            <x-filament::icon icon="heroicon-m-magnifying-glass" class="pointer-events-none absolute inset-y-0 start-3 my-auto size-4 text-gray-400" />
            <input
                x-ref="search"
                type="search"
                wire:model.live.debounce.350ms="search"
                placeholder="{{ $t('search') }}"
                aria-label="{{ $t('search') }}"
                class="block w-full rounded-lg border-0 bg-gray-50 py-2 ps-9 pe-9 text-sm ring-1 ring-gray-950/10 transition placeholder:text-gray-400 focus:bg-white focus:ring-2 focus:ring-primary-500 dark:bg-white/5 dark:ring-white/10 dark:focus:bg-white/10"
            />
            <kbd class="pointer-events-none absolute inset-y-0 end-2 my-auto hidden h-5 items-center rounded border border-gray-300 px-1.5 text-[10px] text-gray-400 sm:flex dark:border-gray-600">/</kbd>
        </div>

        <select
            wire:model.live="sort"
            aria-label="{{ $t('sort.label') }}"
            class="rounded-lg border-0 bg-gray-50 py-2 ps-3 pe-8 text-sm ring-1 ring-gray-950/10 focus:ring-2 focus:ring-primary-500 dark:bg-white/5 dark:ring-white/10"
        >
            @foreach (['newest', 'oldest', 'updated', 'name', 'largest', 'smallest'] as $option)
                <option value="{{ $option }}">{{ $t("sort.{$option}") }}</option>
            @endforeach
        </select>

        {{-- Grid / list --}}
        <div class="hidden items-center rounded-lg bg-gray-50 p-0.5 ring-1 ring-gray-950/10 sm:flex dark:bg-white/5 dark:ring-white/10" role="group" aria-label="{{ $t('view.label') }}">
            @foreach (['grid' => 'heroicon-m-squares-2x2', 'list' => 'heroicon-m-list-bullet'] as $mode => $icon)
                <button
                    type="button"
                    x-on:click="setView(@js($mode))"
                    aria-pressed="{{ $view === $mode ? 'true' : 'false' }}"
                    title="{{ $t('view.'.$mode) }}"
                    @class([
                        'rounded-md p-1.5 transition',
                        'bg-white text-primary-600 shadow-sm dark:bg-white/10 dark:text-primary-400' => $view === $mode,
                        'text-gray-400 hover:text-gray-700 dark:hover:text-gray-200' => $view !== $mode,
                    ])
                >
                    <x-filament::icon :icon="$icon" class="size-4" />
                </button>
            @endforeach
        </div>
    </div>

    @unless ($inline)
        <x-filament::icon-button icon="heroicon-o-x-mark" color="gray" wire:click="close" :label="$t('close')" />
    @endunless
</header>
