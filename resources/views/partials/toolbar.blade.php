<div class="flex flex-wrap items-center gap-2 px-4 pt-3 sm:px-5">
    <nav class="flex min-w-48 flex-1 items-center gap-1 overflow-hidden text-sm" aria-label="{{ $t('breadcrumb') }}">
        @if ($trash)
            <span class="inline-flex items-center gap-1.5 rounded-full bg-danger-50 px-3 py-1 text-danger-700 dark:bg-danger-500/10 dark:text-danger-400">
                <x-filament::icon icon="heroicon-m-trash" class="size-3.5" />
                {{ $t('trash.heading', ['count' => $this->totalInView, 'days' => (int) config('media-library.trash.days', 30)]) }}
            </span>
            <button type="button" wire:click="toggleTrash" class="text-xs text-gray-500 underline-offset-4 hover:underline">{{ $t('trash.back') }}</button>
        @elseif ($searching)
            <span class="inline-flex items-center gap-1.5 rounded-full bg-primary-50 px-3 py-1 text-primary-700 dark:bg-primary-500/10 dark:text-primary-400">
                <x-filament::icon icon="heroicon-m-magnifying-glass" class="size-3.5" />
                {{ $t('search_results', ['term' => $search, 'count' => $this->totalInView]) }}
            </span>
            <button type="button" wire:click="$set('search', '')" class="text-xs text-gray-500 underline-offset-4 hover:underline">{{ $t('clear_search') }}</button>
        @elseif (! $foldersEnabled)
            <span class="text-xs text-gray-400">{{ $t('count_files', ['count' => $this->totalInView]) }}</span>
        @else
            <button type="button" wire:click="openFolder(null)" class="shrink-0 whitespace-nowrap rounded-md px-1.5 py-0.5 text-gray-500 transition hover:bg-gray-950/5 hover:text-gray-900 dark:hover:bg-white/5 dark:hover:text-white">{{ $t('root') }}</button>
            @foreach ($crumbs as $crumb)
                <x-filament::icon icon="heroicon-m-chevron-left" class="size-3.5 shrink-0 text-gray-400 rtl:block ltr:hidden" />
                <x-filament::icon icon="heroicon-m-chevron-right" class="size-3.5 shrink-0 text-gray-400 rtl:hidden" />
                <button
                    type="button"
                    wire:key="crumb-{{ $crumb->id }}"
                    wire:click="openFolder({{ $crumb->id }})"
                    @class(['truncate rounded-md px-1.5 py-0.5 transition hover:bg-gray-950/5 dark:hover:bg-white/5', 'font-semibold text-gray-950 dark:text-white' => $loop->last, 'text-gray-500' => ! $loop->last])
                >{{ $crumb->name }}</button>
            @endforeach
            <span class="ms-2 shrink-0 whitespace-nowrap text-xs text-gray-400">{{ $t('count_files', ['count' => $this->totalInView]) }}</span>
        @endif
    </nav>

    <x-filament::button
        color="gray"
        size="sm"
        icon="heroicon-m-funnel"
        x-on:click="filtersOpen = ! filtersOpen"
        x-bind:aria-expanded="filtersOpen"
        :badge="$filterCount ?: null"
    >
        {{ $t('filters.title') }}
    </x-filament::button>

    @if ($trash)
        @if ($canDelete && $this->totalInView > 0)
            <template x-if="confirming !== 'empty-trash'">
                <x-filament::button color="danger" outlined size="sm" icon="heroicon-m-trash" x-on:click="confirming = 'empty-trash'">{{ $t('trash.empty') }}</x-filament::button>
            </template>
            <template x-if="confirming === 'empty-trash'">
                <x-filament::button color="danger" size="sm" icon="heroicon-m-exclamation-triangle" x-on:click="confirming = null; $wire.emptyTrash()">{{ $t('trash.confirm_empty') }}</x-filament::button>
            </template>
        @endif
    @elseif ($canCreate)
        @if ($foldersEnabled)
            <x-filament::button color="gray" size="sm" icon="heroicon-m-folder-plus" x-on:click="creatingFolder = true; $nextTick(() => $refs.newFolder?.focus())" :disabled="$searching">
                {{ $t('new_folder') }}
            </x-filament::button>
        @endif

        @if ($uploader['fromUrl'])
            <x-filament::icon-button color="gray" icon="heroicon-m-link" :label="$t('remote.title')" :tooltip="$t('remote.title')" x-on:click="urlImport.open = true; $nextTick(() => $refs.urlInput?.focus())" />
        @endif

        {{-- Upload, with this batch's settings next to it --}}
        <div class="relative flex items-center gap-2" x-on:click.outside="settingsOpen = false" x-on:keydown.escape.stop="settingsOpen = false">
            @if ($uploadSettings['canOverride'] || $uploadSettings['canWatermark'])
                <x-filament::button color="gray" size="sm" icon="heroicon-m-adjustments-horizontal" x-on:click="settingsOpen = ! settingsOpen" x-bind:aria-expanded="settingsOpen" :tooltip="$t('upload_settings.title')">
                    <span class="ltr" dir="ltr" x-text="settingsSummary"></span>
                </x-filament::button>
            @endif

            <x-filament::button size="sm" icon="heroicon-m-arrow-up-tray" x-on:click="$refs.file.click()">
                {{ $t('upload') }}
            </x-filament::button>

            @if ($uploadSettings['canOverride'] || $uploadSettings['canWatermark'])
                @include('media-library::partials.upload-settings')
            @endif
        </div>
        <input x-ref="file" type="file" class="hidden" accept="{{ $accept }}" multiple x-on:change="enqueue($event.target.files); $event.target.value = ''" />
    @endif
</div>
