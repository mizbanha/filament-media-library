@php use Mizbanha\FilamentMediaLibrary\MediaLibrary; use Mizbanha\FilamentMediaLibrary\Livewire\MediaManager; @endphp
<div class="overflow-x-auto rounded-xl ring-1 ring-gray-950/5 dark:ring-white/10">
    <table class="w-full min-w-[44rem] text-sm">
        <thead class="bg-gray-50 text-xs text-gray-500 dark:bg-white/5 dark:text-gray-400">
            <tr>
                <th class="w-10 px-3 py-2"></th>
                <th class="px-3 py-2 text-start font-medium">{{ $t('fields.name') }}</th>
                <th class="px-3 py-2 text-start font-medium">{{ $t('info.type') }}</th>
                <th class="px-3 py-2 text-start font-medium">{{ $t('info.dimensions') }}</th>
                <th class="px-3 py-2 text-start font-medium">{{ $t('info.size') }}</th>
                @if ($searching || $trash)
                    <th class="px-3 py-2 text-start font-medium">{{ $t('info.folder') }}</th>
                @endif
                <th class="px-3 py-2 text-start font-medium">{{ $t('info.uploaded') }}</th>
                <th class="w-20 px-3 py-2"></th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-950/5 dark:divide-white/5">
            @foreach ($items as $media)
                @php
                    $isSelected = in_array((int) $media->id, $selected, true);
                    $thumb = MediaLibrary::thumbnailUrl($media);
                    $kind = MediaLibrary::kind($media);
                @endphp
                <tr
                    wire:key="row-{{ $media->id }}"
                    draggable="{{ $trash ? 'false' : 'true' }}"
                    x-on:dragstart="startItemDrag($event, {{ $media->id }}, $wire.selected)"
                    @class(['transition hover:bg-gray-50 dark:hover:bg-white/5', 'bg-primary-50/60 dark:bg-primary-500/10' => $isSelected, 'opacity-60' => ! $media->is_active])
                >
                    <td class="px-3 py-2">
                        <input type="checkbox" class="rounded text-primary-600" @checked($isSelected) wire:click="toggle({{ $media->id }})" aria-label="{{ $t('select') }}" />
                    </td>
                    <td class="px-3 py-2">
                        <button
                            type="button"
                            class="flex min-w-0 items-center gap-3 text-start"
                            @if ($manage) x-on:click="openDetails({{ $media->id }}, @js($thumb))" @else wire:click="toggle({{ $media->id }})" x-on:dblclick="$wire.pick({{ $media->id }})" @endif
                        >
                            <span class="grid size-10 shrink-0 place-items-center overflow-hidden rounded-lg bg-gray-100 dark:bg-white/5">
                                @if ($thumb)
                                    <img src="{{ $thumb }}" alt="" loading="lazy" class="size-full object-cover" />
                                @else
                                    <x-filament::icon :icon="MediaLibrary::kindIcon($kind)" class="size-5 text-gray-400" />
                                @endif
                            </span>
                            <span class="min-w-0">
                                <span class="block truncate font-medium">{{ MediaLibrary::label($media) }}</span>
                                <span class="block truncate text-xs text-gray-500 dark:text-gray-400">{{ $media->original_filename }}</span>
                            </span>
                        </button>
                    </td>
                    <td class="px-3 py-2 text-xs text-gray-600 dark:text-gray-300"><span dir="ltr">{{ strtoupper((string) $media->extension) }}</span> · {{ $t('kinds.'.($kind === 'vector' ? 'image' : (in_array($kind, ['spreadsheet', 'text'], true) ? 'document' : ($kind === 'other' ? 'other' : $kind)))) }}</td>
                    <td class="px-3 py-2 text-xs text-gray-600 dark:text-gray-300"><span dir="ltr">{{ $media->width ? $media->width.'×'.$media->height : '—' }}</span></td>
                    <td class="px-3 py-2 text-xs text-gray-600 dark:text-gray-300"><span dir="ltr">{{ MediaManager::humanSize($media->size_bytes) }}</span></td>
                    @if ($searching || $trash)
                        <td class="px-3 py-2 text-xs text-gray-600 dark:text-gray-300">{{ $media->library_folder_name ?? $t('root') }}</td>
                    @endif
                    <td class="px-3 py-2 text-xs text-gray-600 dark:text-gray-300">{{ MediaLibrary::formatDate($media->created_at) }}</td>
                    <td class="px-3 py-2">
                        <div class="flex justify-end gap-1">
                            @if ($trash)
                                <x-filament::icon-button size="sm" color="gray" icon="heroicon-m-arrow-uturn-left" wire:click="restoreMedia([{{ $media->id }}])" :label="$t('trash.restore')" />
                            @else
                                <x-filament::icon-button size="sm" color="gray" icon="heroicon-m-information-circle" x-on:click="openDetails({{ $media->id }}, {{ \Illuminate\Support\Js::from($thumb) }})" :label="$t('details')" />
                                <x-filament::icon-button size="sm" color="gray" icon="heroicon-m-arrow-down-tray" wire:click="download({{ $media->id }})" :label="$t('download')" />
                            @endif
                        </div>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
