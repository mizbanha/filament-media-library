<div
    x-show="settingsOpen"
    x-transition.origin.top
    x-cloak
    class="absolute end-0 top-full z-40 mt-2 w-80 space-y-4 rounded-2xl bg-white p-4 text-sm shadow-2xl ring-1 ring-gray-950/10 dark:bg-gray-800 dark:ring-white/10"
>
    <div>
        <p class="font-semibold">{{ $t('upload_settings.title') }}</p>
        <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">{{ $t('upload_settings.hint') }}</p>
    </div>

    @if ($uploadSettings['canOverride'])
        <label class="flex items-start justify-between gap-3">
            <span>
                <span class="block font-medium">{{ $t('upload_settings.raw') }}</span>
                <span class="text-xs text-gray-500 dark:text-gray-400">{{ $t('upload_settings.raw_hint') }}</span>
            </span>
            <input type="checkbox" class="mt-1 rounded text-primary-600" :checked="options.format === 'original'" x-on:change="setRaw($event.target.checked)" />
        </label>

        <div x-show="options.format !== 'original'" class="space-y-4">
            <label class="flex items-start justify-between gap-3">
                <span>
                    <span class="block font-medium">{{ $t('upload_settings.optimize') }}</span>
                    <span class="text-xs text-gray-500 dark:text-gray-400">{{ $t('upload_settings.optimize_hint') }}</span>
                </span>
                <input type="checkbox" class="mt-1 rounded text-primary-600" x-model="options.optimize" />
            </label>

            <div>
                <p class="mb-1.5 font-medium">{{ $t('upload_settings.format') }}</p>
                <div class="grid grid-cols-3 gap-1.5">
                    @foreach (['keep', ...$uploadSettings['formats']] as $format)
                        <button
                            type="button"
                            x-on:click="options.format = @js($format)"
                            :class="options.format === @js($format) ? 'bg-primary-600 text-white ring-primary-600' : 'ring-gray-950/10 hover:bg-gray-950/5 dark:ring-white/10 dark:hover:bg-white/5'"
                            class="rounded-lg px-2 py-1.5 text-xs font-medium ring-1 transition"
                        >{{ $format === 'keep' ? $t('upload_settings.keep') : strtoupper($format) }}</button>
                    @endforeach
                </div>
            </div>

            <div x-show="! ['png'].includes(options.format)">
                <div class="mb-1.5 flex items-center justify-between">
                    <span class="font-medium">{{ $t('upload_settings.quality') }}</span>
                    <span class="ltr rounded-md bg-gray-100 px-1.5 text-xs tabular-nums dark:bg-white/10" dir="ltr" x-text="options.quality + '%'"></span>
                </div>
                <input type="range" min="40" max="100" step="1" x-model.number="options.quality" class="w-full accent-primary-600" />
            </div>
        </div>
    @endif

    @if ($uploadSettings['canWatermark'])
        <label class="flex items-start justify-between gap-3" x-show="options.format !== 'original'">
            <span>
                <span class="block font-medium">{{ $t('upload_settings.watermark') }}</span>
                <span class="text-xs text-gray-500 dark:text-gray-400">{{ $t('upload_settings.watermark_hint') }}</span>
            </span>
            <input type="checkbox" class="mt-1 rounded text-primary-600" x-model="options.watermark" />
        </label>
    @endif

    <button type="button" x-on:click="resetOptions()" class="text-xs text-gray-500 underline-offset-4 hover:underline">{{ $t('upload_settings.reset') }}</button>
</div>
