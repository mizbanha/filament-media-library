<div class="mx-auto mt-10 max-w-sm rounded-2xl bg-white p-6 text-center shadow-lg ring-1 ring-gray-950/5 dark:bg-white/5 dark:ring-white/10">
    <span class="mx-auto grid size-14 place-items-center rounded-2xl bg-primary-50 text-primary-600 dark:bg-primary-500/10">
        <x-filament::icon icon="heroicon-o-key" class="size-7" />
    </span>
    <h3 class="mt-4 font-semibold">{{ $t('access.password_title') }}</h3>
    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ $t('access.password_hint') }}</p>
    <form class="mt-4 flex gap-2" x-on:submit.prevent="submitPassword()">
        <x-filament::input.wrapper class="flex-1">
            <x-filament::input type="password" x-model="password" autocomplete="off" x-init="$nextTick(() => $el.focus())" />
        </x-filament::input.wrapper>
        <x-filament::button type="submit" icon="heroicon-m-lock-open">{{ $t('access.unlock') }}</x-filament::button>
    </form>
    <button type="button" wire:click="openFolder(null)" class="mt-3 text-xs text-gray-500 underline-offset-4 hover:underline">{{ $t('root') }}</button>
</div>
