<div
    x-show="dragDepth > 0"
    x-transition.opacity
    x-cloak
    class="pointer-events-none absolute inset-3 z-20 flex flex-col items-center justify-center rounded-2xl border-2 border-dashed border-primary-500 bg-primary-50/90 text-primary-700 backdrop-blur-sm dark:bg-gray-900/90 dark:text-primary-400"
>
    <x-filament::icon icon="heroicon-o-cloud-arrow-up" class="size-14 animate-bounce" />
    <p class="mt-3 text-base font-semibold">{{ $t('drop_here', ['folder' => $currentName]) }}</p>
    <p class="mt-1 text-xs opacity-80">
        {{ $acceptLabel === null
            ? $t('allowed_any', ['max' => round($maxKb / 1024, 1)])
            : $t('allowed', ['types' => $acceptLabel, 'max' => round($maxKb / 1024, 1)]) }}
    </p>
</div>
