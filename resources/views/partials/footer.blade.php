@unless ($manage)
    <footer class="flex flex-wrap items-center gap-3 border-t border-gray-950/5 bg-gray-50/70 px-4 py-3 sm:px-5 dark:border-white/10 dark:bg-white/2">
        <div class="flex min-w-0 flex-1 items-center gap-3">
            @php $chosen = $this->selectedPreviews; @endphp
            @if ($chosen !== [])
                <div class="flex -space-x-3 rtl:space-x-reverse">
                    @foreach (array_slice($chosen, 0, 5) as $item)
                        @if ($item['thumb'])
                            <img src="{{ $item['thumb'] }}" alt="" class="size-9 rounded-lg object-cover ring-2 ring-white dark:ring-gray-900" wire:key="chip-{{ $item['id'] }}" />
                        @else
                            <span class="grid size-9 place-items-center rounded-lg bg-gray-100 text-[9px] font-bold text-gray-500 ring-2 ring-white dark:bg-gray-800 dark:ring-gray-900" wire:key="chip-{{ $item['id'] }}">{{ $item['ext'] }}</span>
                        @endif
                    @endforeach
                </div>
                <p class="truncate text-sm">
                    <span class="font-semibold">{{ $t('selected_count', ['count' => count($chosen)]) }}</span>
                    @if ($constraints['max'] ?? null) <span class="text-gray-500" dir="ltr">/ {{ $constraints['max'] }}</span> @endif
                    @unless ($multiple)
                        <span class="text-gray-500 dark:text-gray-400">— {{ $chosen[0]['name'] }}</span>
                    @endunless
                </p>
                @if ($multiple)
                    <button type="button" wire:click="clearSelection" class="text-xs text-gray-500 underline-offset-4 hover:underline">{{ $t('clear_selection') }}</button>
                @endif
            @else
                <p class="text-sm text-gray-500 dark:text-gray-400">{{ $multiple ? $t('hint_multiple') : $t('hint_single') }}</p>
            @endif
        </div>
        <x-filament::button color="gray" wire:click="close">{{ $t('cancel') }}</x-filament::button>
        <x-filament::button wire:click="confirm" icon="heroicon-m-check" :disabled="$chosen === []" x-bind:disabled="activeUploads > 0 || {{ $chosen === [] ? 'true' : 'false' }}">
            {{ $multiple && count($chosen) > 1 ? $t('choose_count', ['count' => count($chosen)]) : $t('choose') }}
        </x-filament::button>
    </footer>
@endunless
