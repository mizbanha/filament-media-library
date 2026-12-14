@php
    $kinds = ['image', 'video', 'audio', 'pdf', 'document', 'archive'];
    $selectClass = 'block w-full rounded-lg border-0 bg-gray-50 py-1.5 ps-3 pe-8 text-sm ring-1 ring-gray-950/10 focus:ring-2 focus:ring-primary-500 dark:bg-white/5 dark:ring-white/10';
    $tagNames = collect($tags)->pluck('label', 'id')->all();
@endphp

{{-- Panel --}}
<div x-show="filtersOpen" x-collapse x-cloak class="mx-4 mt-3 rounded-xl bg-gray-50 p-3 ring-1 ring-gray-950/5 sm:mx-5 dark:bg-white/5 dark:ring-white/10">
    <div class="grid grid-cols-[repeat(auto-fill,minmax(11rem,1fr))] gap-3 text-xs">
        <label class="space-y-1">
            <span class="font-medium text-gray-600 dark:text-gray-300">{{ $t('filters.kind') }}</span>
            <select wire:model.live="filters.kind" class="{{ $selectClass }}">
                <option value="">{{ $t('filters.any') }}</option>
                @foreach ($kinds as $kind)
                    <option value="{{ $kind }}">{{ $t('kinds.'.$kind) }}</option>
                @endforeach
            </select>
        </label>

        @if ($tags !== [])
            <label class="space-y-1">
                <span class="font-medium text-gray-600 dark:text-gray-300">{{ $t('filters.tag') }}</span>
                <select x-on:change="if ($event.target.value) { $wire.set('filters.tags', [...new Set([...($wire.filters.tags || []), Number($event.target.value)])]); $event.target.value = '' }" class="{{ $selectClass }}">
                    <option value="">{{ $t('filters.add_tag') }}</option>
                    @foreach ($tags as $tag)
                        <option value="{{ $tag['id'] }}">{{ $tag['label'] }}</option>
                    @endforeach
                </select>
            </label>
        @endif

        <label class="space-y-1">
            <span class="font-medium text-gray-600 dark:text-gray-300">{{ $t('filters.from') }}</span>
            <input type="date" wire:model.live="filters.from" class="{{ $selectClass }} pe-3" />
        </label>
        <label class="space-y-1">
            <span class="font-medium text-gray-600 dark:text-gray-300">{{ $t('filters.to') }}</span>
            <input type="date" wire:model.live="filters.to" class="{{ $selectClass }} pe-3" />
        </label>

        <label class="space-y-1">
            <span class="font-medium text-gray-600 dark:text-gray-300">{{ $t('filters.size') }}</span>
            <select wire:model.live="filters.size" class="{{ $selectClass }}">
                <option value="">{{ $t('filters.any') }}</option>
                @foreach (['small', 'medium', 'large'] as $size)
                    <option value="{{ $size }}">{{ $t('filters.sizes.'.$size) }}</option>
                @endforeach
            </select>
        </label>

        <label class="space-y-1">
            <span class="font-medium text-gray-600 dark:text-gray-300">{{ $t('filters.orientation') }}</span>
            <select wire:model.live="filters.orientation" class="{{ $selectClass }}">
                <option value="">{{ $t('filters.any') }}</option>
                @foreach (['landscape', 'portrait', 'square'] as $o)
                    <option value="{{ $o }}">{{ $t('filters.orientations.'.$o) }}</option>
                @endforeach
            </select>
        </label>

        @if ($this->uploaders !== [])
            <label class="space-y-1">
                <span class="font-medium text-gray-600 dark:text-gray-300">{{ $t('filters.uploader') }}</span>
                <select wire:model.live="filters.uploader" class="{{ $selectClass }}">
                    <option value="">{{ $t('filters.anyone') }}</option>
                    @foreach ($this->uploaders as $id => $name)
                        <option value="{{ $id }}">{{ $name }}</option>
                    @endforeach
                </select>
            </label>
        @endif

        @if ($licenseEnabled)
            <label class="space-y-1">
                <span class="font-medium text-gray-600 dark:text-gray-300">{{ $t('filters.license') }}</span>
                <select wire:model.live="filters.license" class="{{ $selectClass }}">
                    <option value="">{{ $t('filters.any') }}</option>
                    <option value="expiring">{{ $t('filters.license_expiring') }}</option>
                    <option value="expired">{{ $t('filters.license_expired') }}</option>
                </select>
            </label>
        @endif
    </div>

    <div class="mt-3 flex flex-wrap items-center gap-x-5 gap-y-2 text-xs">
        @foreach (['missing_alt', 'unused', 'duplicates'] as $flag)
            <label class="inline-flex items-center gap-2">
                <input type="checkbox" wire:model.live="filters.{{ $flag }}" class="rounded text-primary-600" />
                {{ $t('filters.'.$flag) }}
            </label>
        @endforeach
        @if ($filterCount > 0)
            <button type="button" wire:click="resetFilters" class="ms-auto text-gray-500 underline-offset-4 hover:underline">{{ $t('filters.reset') }}</button>
        @endif
    </div>
</div>

{{-- Active filters as chips --}}
@if ($filterCount > 0)
    <div class="mx-4 mt-2 flex flex-wrap gap-1.5 sm:mx-5">
        @foreach ($filters as $key => $value)
            @continue(in_array($value, [null, '', false, []], true))
            @if ($key === 'tags')
                @foreach ((array) $value as $tagId)
                    <button type="button" wire:click="removeFilter('tags', {{ (int) $tagId }})" class="inline-flex items-center gap-1 rounded-full bg-primary-50 px-2.5 py-0.5 text-xs text-primary-700 ring-1 ring-primary-200 hover:bg-primary-100 dark:bg-primary-500/10 dark:text-primary-300 dark:ring-primary-500/30">
                        # {{ $tagNames[$tagId] ?? $tagId }} <x-filament::icon icon="heroicon-m-x-mark" class="size-3" />
                    </button>
                @endforeach
            @else
                <button type="button" wire:click="removeFilter('{{ $key }}')" class="inline-flex items-center gap-1 rounded-full bg-primary-50 px-2.5 py-0.5 text-xs text-primary-700 ring-1 ring-primary-200 hover:bg-primary-100 dark:bg-primary-500/10 dark:text-primary-300 dark:ring-primary-500/30">
                    {{ $t('filters.'.$key) }}@if (! is_bool($value)):
                        <span>{{ match ($key) {
                            'kind' => $t('kinds.'.$value),
                            'size' => $t('filters.sizes.'.$value),
                            'orientation' => $t('filters.orientations.'.$value),
                            'license' => $t('filters.license_'.$value),
                            'uploader' => $this->uploaders[$value] ?? $value,
                            default => $value,
                        } }}</span>
                    @endif
                    <x-filament::icon icon="heroicon-m-x-mark" class="size-3" />
                </button>
            @endif
        @endforeach
    </div>
@endif
