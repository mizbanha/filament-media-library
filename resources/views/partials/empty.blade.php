<div class="flex flex-col items-center justify-center rounded-2xl border-2 border-dashed border-gray-200 px-6 py-16 text-center dark:border-white/10">
    <div class="relative mb-4">
        <div class="absolute inset-0 -z-10 scale-150 rounded-full bg-primary-500/10 blur-2xl"></div>
        <span class="grid size-16 place-items-center rounded-2xl bg-white shadow-lg ring-1 ring-gray-950/5 dark:bg-gray-800 dark:ring-white/10">
            <x-filament::icon :icon="$trash ? 'heroicon-o-trash' : ($searching || $filterCount ? 'heroicon-o-magnifying-glass' : 'heroicon-o-cloud-arrow-up')" class="size-8 text-primary-500" />
        </span>
    </div>
    <h3 class="text-base font-semibold">
        {{ $trash ? $t('trash.empty_state') : ($searching || $filterCount ? $t('empty_search') : $t('empty_folder')) }}
    </h3>
    @if ($filterCount && ! $trash)
        <button type="button" wire:click="resetFilters" class="mt-2 text-sm text-primary-600 underline-offset-4 hover:underline">{{ $t('filters.reset') }}</button>
    @elseif (! $searching && ! $trash && $canCreate)
        <p class="mt-1 max-w-sm text-sm text-gray-500 dark:text-gray-400">{{ $t('empty_hint') }}</p>
        <x-filament::button class="mt-4" icon="heroicon-m-arrow-up-tray" x-on:click="$refs.file.click()">{{ $t('upload') }}</x-filament::button>
    @endif
</div>
