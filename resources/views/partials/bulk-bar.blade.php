@if ($manage && count($selected) > 0)
    <div class="mx-4 mt-3 flex flex-wrap items-center gap-2 rounded-xl bg-primary-50 px-3 py-2 text-sm ring-1 ring-primary-200 sm:mx-5 dark:bg-primary-500/10 dark:ring-primary-500/30">
        <span class="font-medium text-primary-800 dark:text-primary-300">{{ $t('selected_count', ['count' => count($selected)]) }}</span>
        <button type="button" wire:click="selectAll" class="text-xs text-primary-700 underline-offset-4 hover:underline dark:text-primary-300">{{ $t('select_all') }}</button>

        <span class="ms-auto"></span>

        @if ($trash)
            <x-filament::button size="sm" color="gray" icon="heroicon-m-arrow-uturn-left" wire:click="restoreMedia">{{ $t('trash.restore') }}</x-filament::button>
            @if ($canDelete)
                <template x-if="confirming !== 'force'">
                    <x-filament::button size="sm" color="danger" outlined icon="heroicon-m-trash" x-on:click="confirming = 'force'">{{ $t('trash.delete_forever') }}</x-filament::button>
                </template>
                <template x-if="confirming === 'force'">
                    <x-filament::button size="sm" color="danger" icon="heroicon-m-exclamation-triangle" x-on:click="confirming = null; $wire.forceDeleteMedia()">{{ $t('confirm_delete') }}</x-filament::button>
                </template>
            @endif
        @else
            @if ($tagsEnabled)
                <form class="flex items-center gap-1" x-on:submit.prevent="$wire.bulkTag(bulkTagInput); bulkTagInput = ''">
                    <input x-model="bulkTagInput" list="cf-media-tags" placeholder="{{ $t('tags.add_placeholder') }}" class="w-32 rounded-lg border-0 bg-white py-1.5 px-2.5 text-xs ring-1 ring-gray-950/10 dark:bg-gray-900 dark:ring-white/10" />
                    <x-filament::icon-button type="submit" size="sm" color="gray" icon="heroicon-m-tag" :label="$t('tags.add')" :tooltip="$t('tags.add')" />
                    <x-filament::icon-button size="sm" color="gray" icon="heroicon-m-minus-circle" :label="$t('tags.remove')" :tooltip="$t('tags.remove')" x-on:click="$wire.bulkTag(bulkTagInput, true); bulkTagInput = ''" />
                </form>
            @endif

            @if ($foldersEnabled)
                <select
                    x-on:change="if ($event.target.value !== '') { $wire.moveTo($event.target.value === 'root' ? null : Number($event.target.value)); $event.target.value = '' }"
                    class="rounded-lg border-0 bg-white py-1.5 ps-3 pe-8 text-sm ring-1 ring-gray-950/10 dark:bg-gray-900 dark:ring-white/10"
                    aria-label="{{ $t('move_to') }}"
                >
                    <option value="">{{ $t('move_to') }}</option>
                    <option value="root">{{ $t('root') }}</option>
                    @foreach ($this->folderTree as $node)
                        <option value="{{ $node['id'] }}">{{ str_repeat('— ', $node['depth']) }}{{ $node['name'] }}</option>
                    @endforeach
                </select>
            @endif

            @foreach ($actions as $action)
                @continue(! $action['bulk'])
                <x-filament::button size="sm" :color="$action['color']" :icon="$action['icon']" x-on:click="runAction({{ \Illuminate\Support\Js::from($action) }}, null)">{{ $action['label'] }}</x-filament::button>
            @endforeach

            @if ($canDelete)
                <template x-if="confirming !== 'bulk'">
                    <x-filament::button size="sm" color="danger" outlined icon="heroicon-m-trash" x-on:click="confirming = 'bulk'">{{ $t('delete') }}</x-filament::button>
                </template>
                <template x-if="confirming === 'bulk'">
                    <x-filament::button size="sm" color="danger" icon="heroicon-m-exclamation-triangle" x-on:click="confirming = null; $wire.deleteSelected()">{{ $t('confirm_delete') }}</x-filament::button>
                </template>
            @endif
        @endif

        <x-filament::button size="sm" color="gray" wire:click="clearSelection">{{ $t('clear_selection') }}</x-filament::button>
    </div>
@endif

@if ($tagsEnabled)
    <datalist id="cf-media-tags">
        @foreach ($tags as $tag)
            <option value="{{ $tag['label'] }}"></option>
        @endforeach
    </datalist>
@endif
