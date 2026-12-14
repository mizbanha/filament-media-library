@php
    $statePath = $getStatePath();
    $multiple = $isMultiple();
    $disabled = $isDisabled();
    $items = $getPreviewItems();
    $target = $getId() ?: $statePath;
@endphp

<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    {{-- The key follows the server's state: when it changes from the server
         side (reset, another field), the previews are rebuilt from it. --}}
    <div
        wire:key="cf-media-field-{{ $target }}-{{ md5(json_encode($getState())) }}"
        x-data="cfMediaPickerField({
            state: $wire.{{ $applyStateBindingModifiers("\$entangle('{$statePath}')") }},
            items: @js($items),
            target: @js($target),
            multiple: @js($multiple),
            disabled: @js($disabled),
            constraints: @js($getConstraints()),
        })"
        x-on:cf-media-picked.window="picked($event.detail)"
        x-on:dragover.prevent="over = ! @js($disabled)"
        x-on:dragleave.prevent="over = false"
        x-on:drop.prevent="drop($event)"
        class="cf-media-field"
    >
        {{-- ── Single ── --}}
        @unless ($multiple)
            <template x-if="items.length">
                {{-- Stacked, so it reads well in a half-width column too. --}}
                <div
                    class="group relative overflow-hidden rounded-xl bg-white ring-1 ring-gray-950/10 transition dark:bg-white/5 dark:ring-white/20"
                    :class="over && 'ring-2 ring-primary-500'"
                >
                    <button
                        type="button"
                        x-on:click="open()"
                        @disabled($disabled)
                        class="relative block w-full overflow-hidden bg-white bg-[repeating-conic-gradient(var(--gray-100)_0_25%,transparent_0_50%)] bg-size-[14px_14px]"
                    >
                        <img x-show="items[0].is_image !== false" :src="items[0].is_image !== false ? (items[0].thumb || items[0].url) : ''" alt="" class="aspect-video w-full object-contain transition duration-300 group-hover:scale-[1.03]" />
                        <span x-show="items[0].is_image === false" class="flex aspect-video w-full flex-col items-center justify-center gap-2 text-gray-400">
                            <x-filament::icon icon="heroicon-o-document" class="size-12" />
                            <span class="text-xs font-semibold tracking-wide" x-text="items[0].ext"></span>
                        </span>
                        @unless ($disabled)
                            <span class="absolute inset-0 grid place-items-center bg-gray-950/0 opacity-0 transition group-hover:bg-gray-950/40 group-hover:opacity-100">
                                <span class="inline-flex items-center gap-1.5 rounded-full bg-white/95 px-3 py-1.5 text-xs font-medium text-gray-900 shadow-lg">
                                    <x-filament::icon icon="heroicon-m-photo" class="size-4 text-primary-600" />
                                    {{ __('media-library::media-library.field.change') }}
                                </span>
                            </span>
                        @endunless
                    </button>
                    <div class="flex items-center gap-2 border-t border-gray-950/5 px-3 py-2 dark:border-white/10">
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-medium text-gray-950 dark:text-white" x-text="items[0].name"></p>
                            <p class="ltr text-start text-[11px] text-gray-500 dark:text-gray-400" dir="ltr" x-show="items[0].width" x-text="`${items[0].width} × ${items[0].height}`"></p>
                        </div>
                        @unless ($disabled)
                            <x-filament::icon-button
                                icon="heroicon-m-arrows-right-left"
                                color="gray"
                                size="sm"
                                x-on:click="open()"
                                :label="__('media-library::media-library.field.change')"
                                :tooltip="__('media-library::media-library.field.change')"
                            />
                            <x-filament::icon-button
                                icon="heroicon-m-trash"
                                color="danger"
                                size="sm"
                                x-on:click="remove(items[0].id)"
                                :label="__('media-library::media-library.field.remove')"
                                :tooltip="__('media-library::media-library.field.remove')"
                            />
                        @endunless
                    </div>
                </div>
            </template>

            <template x-if="! items.length">
                <button
                    type="button"
                    x-on:click="open()"
                    @disabled($disabled)
                    class="group flex w-full items-center gap-4 rounded-xl border-2 border-dashed border-gray-300 bg-gray-50/50 p-4 text-start transition hover:border-primary-400 hover:bg-primary-50/40 disabled:cursor-not-allowed disabled:opacity-60 dark:border-white/15 dark:bg-white/2 dark:hover:border-primary-500/60 dark:hover:bg-primary-500/5"
                    :class="over && 'border-primary-500! bg-primary-50! dark:bg-primary-500/10!'"
                >
                    <span class="grid size-12 shrink-0 place-items-center rounded-xl bg-white text-gray-400 shadow-sm ring-1 ring-gray-950/5 transition group-hover:scale-105 group-hover:text-primary-500 dark:bg-gray-800 dark:ring-white/10">
                        <x-filament::icon icon="heroicon-o-photo" class="size-6" />
                    </span>
                    <span class="min-w-0">
                        <span class="block text-sm font-medium text-gray-700 group-hover:text-primary-700 dark:text-gray-200 dark:group-hover:text-primary-400">
                            {{ __('media-library::media-library.field.choose') }}
                        </span>
                        <span class="block text-xs text-gray-500 dark:text-gray-400">{{ __('media-library::media-library.field.or_drop') }}</span>
                    </span>
                </button>
            </template>
        @endunless

        {{-- ── Multiple ── --}}
        @if ($multiple)
            <div
                class="grid grid-cols-3 gap-2 rounded-xl p-1 transition sm:grid-cols-4 lg:grid-cols-6"
                :class="over && 'ring-2 ring-primary-500 bg-primary-50/40 dark:bg-primary-500/5'"
            >
                <template x-for="(item, index) in items" :key="item.id">
                    <div
                        class="group relative aspect-square overflow-hidden rounded-lg bg-gray-100 ring-1 ring-gray-950/10 dark:bg-white/5 dark:ring-white/10"
                        @if (! $disabled && $isReorderable())
                            draggable="true"
                            x-on:dragstart="startSort(index)"
                            x-on:dragover.prevent.stop
                            x-on:drop.prevent.stop="sortDrop(index)"
                        @endif
                    >
                        <img x-show="item.thumb" :src="item.thumb || ''" :alt="item.name" class="size-full object-cover" />
                        <span x-show="! item.thumb" class="flex size-full flex-col items-center justify-center gap-1 text-gray-400">
                            <x-filament::icon icon="heroicon-o-document" class="size-8" />
                            <span class="text-[10px] font-semibold" x-text="item.ext"></span>
                        </span>
                        <span class="absolute start-1.5 top-1.5 grid size-5 place-items-center rounded-full bg-gray-950/60 text-[10px] font-bold text-white" x-text="index + 1"></span>
                        @unless ($disabled)
                            <button
                                type="button"
                                x-on:click="remove(item.id)"
                                class="absolute end-1.5 top-1.5 grid size-6 place-items-center rounded-full bg-white/90 text-gray-600 opacity-0 shadow ring-1 ring-gray-950/10 transition hover:text-danger-600 group-hover:opacity-100 dark:bg-gray-900/90 dark:text-gray-300"
                                title="{{ __('media-library::media-library.field.remove') }}"
                            >
                                <x-filament::icon icon="heroicon-m-x-mark" class="size-3.5" />
                            </button>
                        @endunless
                    </div>
                </template>

                @unless ($disabled)
                    <button
                        type="button"
                        x-show="! full"
                        x-on:click="open()"
                        class="group grid aspect-square place-items-center rounded-lg border-2 border-dashed border-gray-300 text-gray-400 transition hover:border-primary-400 hover:bg-primary-50/40 hover:text-primary-600 dark:border-white/15 dark:hover:border-primary-500/60 dark:hover:bg-primary-500/5"
                    >
                        <span class="flex flex-col items-center gap-1 text-xs">
                            <x-filament::icon icon="heroicon-o-plus" class="size-6 transition group-hover:scale-110" />
                            <span x-text="items.length ? @js(__('media-library::media-library.field.add_more')) : @js(__('media-library::media-library.field.choose'))"></span>
                        </span>
                    </button>
                @endunless
            </div>
            <p x-show="items.length > 1" class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ __('media-library::media-library.field.reorder_hint') }}</p>
        @endif
    </div>
</x-dynamic-component>
