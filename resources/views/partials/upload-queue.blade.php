<div
    x-show="queue.length"
    x-transition
    x-cloak
    {{-- Pinned to the screen on the library page, where the grid can be far
         taller than the window and a panel at its foot would sit out of sight. --}}
    @class([
        'z-30 sm:inset-x-auto sm:w-[26rem]',
        'absolute inset-x-3 bottom-3 sm:end-4' => ! $inline,
        'fixed inset-x-3 bottom-4 sm:end-6' => $inline,
    ])
>
    <div class="overflow-hidden rounded-2xl bg-white shadow-2xl ring-1 ring-gray-950/10 dark:bg-gray-800 dark:ring-white/10" x-data="{ collapsed: false }">
        <div class="flex items-center gap-3 px-4 py-3">
            <div class="relative size-9 shrink-0">
                <svg viewBox="0 0 36 36" class="size-9 -rotate-90">
                    <circle cx="18" cy="18" r="15.5" fill="none" stroke-width="3" class="stroke-gray-200 dark:stroke-white/10" />
                    <circle cx="18" cy="18" r="15.5" fill="none" stroke-width="3" stroke-linecap="round" class="stroke-primary-500 transition-[stroke-dashoffset] duration-300" stroke-dasharray="97.4" :stroke-dashoffset="97.4 - (97.4 * overall / 100)" />
                </svg>
                <span class="absolute inset-0 grid place-items-center text-[10px] font-bold ltr" dir="ltr" x-text="overall + '%'"></span>
            </div>
            <div class="min-w-0 flex-1">
                <p class="text-sm font-semibold" x-text="activeUploads ? @js($t('uploading')) : (queue.some(i => ['error', 'duplicate', 'paused'].includes(i.status)) ? @js($t('uploads_attention')) : @js($t('uploads_finished')))"></p>
                <p class="text-xs text-gray-500 dark:text-gray-400" dir="ltr">
                    <span x-text="queue.filter(i => i.status === 'done').length"></span> / <span x-text="queue.length"></span>
                </p>
            </div>
            <button type="button" x-on:click="collapsed = ! collapsed" class="rounded-md p-1 text-gray-400 hover:bg-gray-950/5 dark:hover:bg-white/10" aria-label="{{ $t('queue.toggle') }}">
                <x-filament::icon icon="heroicon-m-chevron-down" class="size-4 transition" x-bind:class="collapsed && 'rotate-180'" />
            </button>
            <button type="button" x-show="! activeUploads" x-on:click="clearFinished()" class="rounded-md p-1 text-gray-400 hover:bg-gray-950/5 dark:hover:bg-white/10" title="{{ $t('close') }}">
                <x-filament::icon icon="heroicon-m-x-mark" class="size-4" />
            </button>
        </div>

        <ul x-show="! collapsed" x-collapse class="max-h-72 space-y-1 overflow-y-auto border-t border-gray-950/5 p-2 dark:border-white/10">
            <template x-for="item in queue" :key="item.key">
                <li class="rounded-xl p-2 transition" :class="{ 'bg-danger-50 dark:bg-danger-500/10': item.status === 'error', 'bg-warning-50 dark:bg-warning-500/10': item.status === 'duplicate' }">
                    <div class="flex items-center gap-3">
                        <div class="relative size-11 shrink-0 overflow-hidden rounded-lg bg-gray-100 dark:bg-white/5">
                            <img x-show="item.preview" :src="item.preview" class="size-full object-cover" alt="" />
                            <x-filament::icon x-show="! item.preview" icon="heroicon-o-document" class="absolute inset-0 m-auto size-5 text-gray-400" />
                            <div x-show="item.status === 'done'" class="absolute inset-0 grid place-items-center bg-success-600/70 text-white">
                                <x-filament::icon icon="heroicon-m-check" class="size-5" />
                            </div>
                        </div>
                        <div class="min-w-0 flex-1">
                            <div class="flex items-baseline justify-between gap-2">
                                <p class="truncate text-xs font-medium" x-text="item.name"></p>
                                <span class="shrink-0 text-[11px] text-gray-500 ltr" dir="ltr" x-text="humanSize(item.size)"></span>
                            </div>
                            <div x-show="! ['error', 'duplicate'].includes(item.status)" class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-gray-100 dark:bg-white/10">
                                <div
                                    class="h-full rounded-full bg-linear-to-l from-primary-400 to-primary-600 transition-[width] duration-200"
                                    :class="{ 'animate-pulse': item.status === 'processing', 'opacity-50': item.status === 'paused' }"
                                    :style="`width: ${item.status === 'waiting' ? 0 : item.progress}%`"
                                ></div>
                            </div>
                            <p class="mt-1 text-[11px]" :class="['error'].includes(item.status) ? 'text-danger-600 dark:text-danger-400' : (item.status === 'duplicate' ? 'text-warning-700 dark:text-warning-400' : 'text-gray-500 dark:text-gray-400')">
                                <span x-show="item.status === 'waiting'">{{ $t('status.waiting') }}</span>
                                <span x-show="item.status === 'uploading'"><span class="ltr" dir="ltr" x-text="item.progress + '%'"></span> <span x-show="item.error" x-text="'· ' + item.error"></span></span>
                                <span x-show="item.status === 'paused'">{{ $t('status.paused') }}</span>
                                <span x-show="item.status === 'processing'">{{ $t('status.processing') }}</span>
                                <span x-show="item.status === 'done'">{{ $t('status.done') }}</span>
                                <span x-show="['error', 'duplicate'].includes(item.status)" x-text="item.error"></span>
                            </p>
                        </div>
                        <div class="flex shrink-0 gap-0.5">
                            <button type="button" x-show="item.status === 'uploading'" x-on:click="pause(item)" class="rounded-md p-1 text-gray-400 hover:bg-gray-950/5 hover:text-gray-700 dark:hover:bg-white/10" title="{{ $t('queue.pause') }}"><x-filament::icon icon="heroicon-m-pause" class="size-4" /></button>
                            <button type="button" x-show="item.status === 'paused'" x-on:click="resume(item)" class="rounded-md p-1 text-gray-400 hover:bg-gray-950/5 hover:text-primary-600 dark:hover:bg-white/10" title="{{ $t('queue.resume') }}"><x-filament::icon icon="heroicon-m-play" class="size-4" /></button>
                            <button type="button" x-show="item.status === 'error' && item.file.size <= {{ $maxKb * 1024 }}" x-on:click="retry(item)" class="rounded-md p-1 text-gray-400 hover:bg-gray-950/5 hover:text-primary-600 dark:hover:bg-white/10" title="{{ $t('queue.retry') }}"><x-filament::icon icon="heroicon-m-arrow-path" class="size-4" /></button>
                            <button type="button" x-show="! ['done', 'processing'].includes(item.status)" x-on:click="cancel(item)" class="rounded-md p-1 text-gray-400 hover:bg-gray-950/5 hover:text-danger-600 dark:hover:bg-white/10" title="{{ $t('queue.cancel') }}"><x-filament::icon icon="heroicon-m-x-mark" class="size-4" /></button>
                        </div>
                    </div>
                    <div x-show="item.status === 'duplicate'" class="mt-2 flex gap-2 ps-14">
                        <x-filament::button size="xs" icon="heroicon-m-check" x-on:click="useExisting(item)">{{ $t('duplicate_use') }}</x-filament::button>
                        <x-filament::button size="xs" color="gray" x-show="item.held" x-on:click="uploadAnyway(item)">{{ $t('duplicate_upload') }}</x-filament::button>
                    </div>
                </li>
            </template>
        </ul>
    </div>
</div>
