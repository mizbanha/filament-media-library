@php use Mizbanha\FilamentMediaLibrary\MediaLibrary; use Mizbanha\FilamentMediaLibrary\Livewire\MediaManager; @endphp
<div class="grid grid-cols-[repeat(auto-fill,minmax(9.5rem,1fr))] gap-3">
    @foreach ($items as $media)
        @php
            $position = array_search((int) $media->id, $selected, true);
            $isSelected = $position !== false;
            $kind = MediaLibrary::kind($media);
            $thumb = MediaLibrary::thumbnailUrl($media);
            $noAlt = MediaLibrary::isImage($media) && trim((string) $media->alt_text) === '';
        @endphp
        <figure
            wire:key="media-{{ $media->id }}"
            draggable="{{ $trash ? 'false' : 'true' }}"
            x-on:dragstart="startItemDrag($event, {{ $media->id }}, $wire.selected)"
            :class="detailWanted === {{ $media->id }} && 'ring-2! ring-primary-500!'"
            @class([
                'group relative overflow-hidden rounded-xl bg-white transition duration-200 dark:bg-white/5',
                'ring-2 ring-primary-500 shadow-lg shadow-primary-500/10' => $isSelected,
                'ring-1 ring-gray-950/5 hover:-translate-y-0.5 hover:shadow-lg dark:ring-white/10' => ! $isSelected,
                'opacity-60' => ! $media->is_active,
            ])
        >
            <button
                type="button"
                @if ($manage)
                    x-on:click="openDetails({{ $media->id }}, @js($thumb))"
                @else
                    wire:click="toggle({{ $media->id }})"
                    x-on:dblclick="$wire.pick({{ $media->id }})"
                @endif
                class="block w-full text-start focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500"
                aria-label="{{ MediaLibrary::label($media) }}"
            >
                <div class="relative aspect-square overflow-hidden bg-white bg-[repeating-conic-gradient(var(--gray-100)_0_25%,transparent_0_50%)] bg-size-[16px_16px] dark:bg-gray-900">
                    @if ($thumb)
                        <img
                            src="{{ $thumb }}"
                            alt="{{ $media->alt_text }}"
                            loading="lazy"
                            decoding="async"
                            @class(['size-full object-cover transition duration-300 group-hover:scale-[1.04]', 'scale-[.92] rounded-lg' => $isSelected])
                        />
                        @if (in_array($kind, ['video', 'pdf'], true))
                            <span class="absolute bottom-1.5 end-1.5 grid size-6 place-items-center rounded-md bg-gray-950/70 text-white">
                                <x-filament::icon :icon="$kind === 'video' ? 'heroicon-s-play' : 'heroicon-s-document-text'" class="size-3.5" />
                            </span>
                        @endif
                    @else
                        <span class="flex size-full flex-col items-center justify-center gap-2 bg-gray-50 text-gray-400 dark:bg-white/5">
                            <x-filament::icon :icon="MediaLibrary::kindIcon($kind)" class="size-12" />
                            <span class="rounded-md bg-gray-200 px-2 py-0.5 text-[11px] font-bold tracking-wide text-gray-600 dark:bg-white/10 dark:text-gray-300">{{ strtoupper((string) $media->extension) }}</span>
                        </span>
                    @endif
                    <span x-show="detailWanted === {{ $media->id }}" x-cloak class="absolute inset-0 grid place-items-center bg-white/60 backdrop-blur-[1px] dark:bg-gray-900/60">
                        <x-filament::loading-indicator class="size-7 text-primary-600" />
                    </span>
                </div>
                <figcaption class="px-2.5 py-2">
                    <p class="truncate text-xs font-medium" title="{{ $media->original_filename }}">{{ MediaLibrary::label($media) }}</p>
                    <p class="mt-0.5 flex items-center gap-1.5 whitespace-nowrap text-[11px] text-gray-500 dark:text-gray-400">
                        @if ($media->width)
                            <span class="ltr" dir="ltr">{{ $media->width }}×{{ $media->height }}</span>
                            <span class="text-gray-300 dark:text-gray-600">•</span>
                        @endif
                        <span class="ltr" dir="ltr">{{ MediaManager::humanSize($media->size_bytes) }}</span>
                        @if (($searching || $trash) && $media->library_folder_name)
                            <span class="ms-auto inline-flex min-w-0 max-w-[45%] items-center gap-0.5 overflow-hidden text-primary-600 dark:text-primary-400">
                                <x-filament::icon icon="heroicon-s-folder" class="size-3 shrink-0" /><span class="truncate">{{ $media->library_folder_name }}</span>
                            </span>
                        @endif
                    </p>
                </figcaption>
            </button>

            {{-- Selection badge --}}
            <button
                type="button"
                wire:click="toggle({{ $media->id }})"
                @class([
                    'absolute start-2 top-2 grid size-6 place-items-center rounded-full text-[11px] font-bold transition',
                    'bg-primary-600 text-white shadow-md' => $isSelected,
                    'bg-white/90 text-transparent ring-1 ring-gray-950/20 backdrop-blur group-hover:text-gray-400 dark:bg-gray-900/80 dark:ring-white/20' => ! $isSelected,
                    'opacity-0 group-hover:opacity-100' => ! $isSelected && ! $manage,
                ])
                aria-label="{{ $t('select') }}"
                aria-pressed="{{ $isSelected ? 'true' : 'false' }}"
            >
                @if ($isSelected && $multiple && ! $manage)
                    {{ $position + 1 }}
                @else
                    <x-filament::icon icon="heroicon-m-check" class="size-3.5" />
                @endif
            </button>

            {{-- Quick actions --}}
            <div class="absolute end-2 top-2 flex gap-1 opacity-0 transition group-hover:opacity-100 focus-within:opacity-100">
                @if ($trash)
                    <button type="button" wire:click="restoreMedia([{{ $media->id }}])" class="grid size-7 place-items-center rounded-lg bg-white/90 text-gray-600 shadow-sm ring-1 ring-gray-950/10 backdrop-blur transition hover:text-primary-600 dark:bg-gray-900/80 dark:text-gray-300 dark:ring-white/10" title="{{ $t('trash.restore') }}">
                        <x-filament::icon icon="heroicon-m-arrow-uturn-left" class="size-4" />
                    </button>
                @else
                    <button type="button" x-on:click="openDetails({{ $media->id }}, @js($thumb))" class="grid size-7 place-items-center rounded-lg bg-white/90 text-gray-600 shadow-sm ring-1 ring-gray-950/10 backdrop-blur transition hover:text-primary-600 dark:bg-gray-900/80 dark:text-gray-300 dark:ring-white/10" title="{{ $t('details') }}">
                        <x-filament::icon icon="heroicon-m-information-circle" class="size-4" />
                    </button>
                    <button type="button" wire:click="download({{ $media->id }})" class="grid size-7 place-items-center rounded-lg bg-white/90 text-gray-600 shadow-sm ring-1 ring-gray-950/10 backdrop-blur transition hover:text-primary-600 dark:bg-gray-900/80 dark:text-gray-300 dark:ring-white/10" title="{{ $t('download') }}">
                        <x-filament::icon icon="heroicon-m-arrow-down-tray" class="size-4" />
                    </button>
                @endif
            </div>

            <div class="absolute bottom-14 start-2 flex flex-wrap gap-1">
                @unless ($media->is_active)
                    <span class="rounded-md bg-gray-900/80 px-1.5 py-0.5 text-[10px] text-white">{{ $t('inactive') }}</span>
                @endunless
                @if ($noAlt)
                    <span class="inline-flex items-center gap-0.5 rounded-md bg-warning-500/90 px-1.5 py-0.5 text-[10px] font-medium text-white" title="{{ $t('fields.alt_missing') }}">
                        <x-filament::icon icon="heroicon-m-eye-slash" class="size-3" /> ALT
                    </span>
                @endif
                @if ($hasVisibility && $media->visibility === 'private')
                    <span class="grid size-5 place-items-center rounded-md bg-gray-900/80 text-white" title="{{ $t('visibility.private') }}">
                        <x-filament::icon icon="heroicon-m-lock-closed" class="size-3" />
                    </span>
                @endif
            </div>
        </figure>
    @endforeach
</div>
