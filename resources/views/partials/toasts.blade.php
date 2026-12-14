<div class="pointer-events-none fixed inset-x-0 top-4 z-80 flex flex-col items-center gap-2 px-4" aria-live="polite">
    <template x-for="t in toasts" :key="t.id">
        <div
            x-transition:enter="transition duration-200"
            x-transition:enter-start="-translate-y-2 opacity-0"
            class="pointer-events-auto flex max-w-lg items-start gap-2.5 rounded-xl px-4 py-3 text-sm shadow-xl ring-1"
            :class="t.type === 'error'
                ? 'bg-danger-50 text-danger-800 ring-danger-200 dark:bg-danger-950 dark:text-danger-200 dark:ring-danger-800'
                : 'bg-white text-gray-800 ring-gray-950/10 dark:bg-gray-800 dark:text-gray-100 dark:ring-white/10'"
            role="status"
        >
            <span x-show="t.type === 'error'"><x-filament::icon icon="heroicon-s-exclamation-circle" class="size-5 text-danger-500" /></span>
            <span x-show="t.type !== 'error'"><x-filament::icon icon="heroicon-s-check-circle" class="size-5 text-success-500" /></span>
            <p x-text="t.message" class="leading-6"></p>
        </div>
    </template>
</div>
