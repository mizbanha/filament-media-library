@if ($foldersEnabled && ! $trash && ($folders->isNotEmpty() || ($canCreate && ! $searching)))
    <div class="mb-5 grid grid-cols-[repeat(auto-fill,minmax(12rem,1fr))] gap-3" x-show="creatingFolder || {{ $folders->isNotEmpty() ? 'true' : 'false' }}">
        <template x-if="creatingFolder">
            <form x-on:submit.prevent="submitFolder()" class="flex items-center gap-2 rounded-xl border-2 border-dashed border-primary-400 bg-primary-50/50 p-3 dark:bg-primary-500/5">
                <x-filament::icon icon="heroicon-s-folder-plus" class="size-7 shrink-0 text-primary-500" />
                <input
                    x-ref="newFolder"
                    x-model="folderName"
                    x-on:keydown.escape.stop="creatingFolder = false; folderName = ''"
                    x-on:blur="submitFolder()"
                    maxlength="120"
                    placeholder="{{ $t('folder_name') }}"
                    class="w-full min-w-0 border-0 bg-transparent p-0 text-sm focus:ring-0"
                />
            </form>
        </template>

        @foreach ($folders as $folder)
            <div
                wire:key="folder-{{ $folder->id }}"
                draggable="true"
                x-on:dragstart="startFolderDrag($event, {{ $folder->id }})"
                x-on:dragover.prevent="dropFolder = {{ $folder->id }}"
                x-on:dragleave="dropFolder = undefined"
                x-on:drop.prevent.stop="dropOnFolder($event, {{ $folder->id }})"
                :class="dropFolder === {{ $folder->id }} && 'ring-2! ring-primary-500! scale-[1.02]'"
                class="group relative flex items-center gap-3 rounded-xl bg-white p-3 ring-1 ring-gray-950/5 transition hover:shadow-md hover:ring-primary-300 dark:bg-white/5 dark:ring-white/10 dark:hover:ring-primary-500/50"
            >
                <button type="button" wire:click="openFolder({{ $folder->id }})" class="absolute inset-0 rounded-xl" aria-label="{{ $folder->name }}"></button>
                <span class="relative">
                    <x-filament::icon icon="heroicon-s-folder" class="size-9 shrink-0 text-primary-400 drop-shadow-sm transition group-hover:text-primary-500" />
                    @if ($folder->locked || in_array($folder->rule, ['members', 'private', 'password'], true))
                        <span class="absolute -bottom-0.5 -end-0.5 grid size-4 place-items-center rounded-full bg-white shadow ring-1 ring-gray-950/10 dark:bg-gray-800">
                            <x-filament::icon :icon="$folder->rule === 'password' ? 'heroicon-m-key' : 'heroicon-m-lock-closed'" class="size-2.5 text-gray-500" />
                        </span>
                    @endif
                </span>
                <div class="min-w-0 flex-1">
                    <template x-if="renaming !== {{ $folder->id }}">
                        <p class="truncate text-sm font-medium">{{ $folder->name }}</p>
                    </template>
                    <template x-if="renaming === {{ $folder->id }}">
                        <input
                            x-ref="rename{{ $folder->id }}"
                            x-model="renameValue"
                            x-on:keydown.enter.prevent="submitRename()"
                            x-on:keydown.escape.stop="renaming = null"
                            x-on:blur="submitRename()"
                            class="relative z-10 w-full rounded border-0 bg-gray-50 px-1 py-0 text-sm ring-1 ring-primary-500 dark:bg-gray-800"
                        />
                    </template>
                    <p class="text-xs text-gray-500 dark:text-gray-400">
                        {{ $folder->locked ? $t('access.locked') : $t('folder_counts', ['files' => $folder->media_count, 'folders' => $folder->children_count]) }}
                    </p>
                </div>
                @if ($canCreate && ! $folder->locked)
                    <div class="absolute end-1.5 top-1.5 z-10 flex gap-0.5 rounded-lg bg-white/90 opacity-0 shadow-sm transition group-hover:opacity-100 focus-within:opacity-100 dark:bg-gray-800/90">
                        <button type="button" x-on:click.stop="startRename({{ $folder->id }}, @js($folder->name))" class="rounded-md p-1 text-gray-400 hover:bg-gray-950/5 hover:text-gray-700 dark:hover:bg-white/10" title="{{ $t('rename') }}">
                            <x-filament::icon icon="heroicon-m-pencil-square" class="size-4" />
                        </button>
                        @if ($folderAccess)
                            <button type="button" x-on:click.stop="openAccess({{ $folder->id }}, @js($folder->name))" class="rounded-md p-1 text-gray-400 hover:bg-gray-950/5 hover:text-gray-700 dark:hover:bg-white/10" title="{{ $t('access.title') }}">
                                <x-filament::icon icon="heroicon-m-shield-check" class="size-4" />
                            </button>
                        @endif
                        @if ($canDelete)
                            <button
                                type="button"
                                x-on:click.stop="confirming === 'f{{ $folder->id }}' ? (confirming = null, $wire.deleteFolder({{ $folder->id }})) : confirming = 'f{{ $folder->id }}'"
                                :class="confirming === 'f{{ $folder->id }}' ? 'bg-danger-600 text-white hover:bg-danger-500' : 'text-gray-400 hover:bg-gray-950/5 hover:text-danger-600 dark:hover:bg-white/10'"
                                class="rounded-md p-1"
                                :title="confirming === 'f{{ $folder->id }}' ? @js($t('confirm_delete')) : @js($t('delete'))"
                            >
                                <x-filament::icon icon="heroicon-m-trash" class="size-4" />
                            </button>
                        @endif
                    </div>
                @endif
            </div>
        @endforeach
    </div>
@endif
