@php $tree = $this->folderTree; @endphp
@if ($foldersEnabled || $trashEnabled)
    <aside class="hidden w-60 shrink-0 flex-col border-e border-gray-950/5 bg-gray-50/60 md:flex dark:border-white/10 dark:bg-white/2">
        @if ($foldersEnabled)
            <div class="flex items-center justify-between px-4 pb-1 pt-4">
                <span class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">{{ $t('folders') }}</span>
                @if ($canCreate)
                    <button
                        type="button"
                        x-on:click="creatingFolder = true; $nextTick(() => $refs.newFolder?.focus())"
                        class="rounded-md p-1 text-gray-400 transition hover:bg-gray-950/5 hover:text-primary-600 dark:hover:bg-white/5"
                        title="{{ $t('new_folder') }}"
                    >
                        <x-filament::icon icon="heroicon-m-folder-plus" class="size-4" />
                    </button>
                @endif
            </div>

            <nav
                class="flex-1 space-y-0.5 overflow-y-auto px-2 pb-4 text-sm"
                role="tree"
                aria-label="{{ $t('folders') }}"
                x-data="cfMediaTree(@js($tree))"
                x-on:keydown="keydown($event)"
                wire:key="tree-{{ md5(json_encode($tree)) }}"
            >
                <button
                    type="button"
                    role="treeitem"
                    data-tree-item
                    data-id=""
                    wire:click="openFolder(null)"
                    x-on:dragover.prevent="dropFolder = null"
                    x-on:dragleave="dropFolder = undefined"
                    x-on:drop.prevent.stop="dropOnFolder($event, null)"
                    :class="dropFolder === null && 'ring-2 ring-primary-500 bg-primary-50 dark:bg-primary-500/10'"
                    @class([
                        'flex w-full items-center gap-2 rounded-lg px-2.5 py-2 text-start transition focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500',
                        'bg-white font-medium text-primary-700 shadow-sm ring-1 ring-gray-950/5 dark:bg-white/10 dark:text-primary-400 dark:ring-white/10' => $folderId === null && ! $searching && ! $trash,
                        'text-gray-700 hover:bg-gray-950/5 dark:text-gray-300 dark:hover:bg-white/5' => ! ($folderId === null && ! $searching && ! $trash),
                    ])
                >
                    <x-filament::icon icon="heroicon-o-home" class="size-4 shrink-0" />
                    <span class="truncate">{{ $t('root') }}</span>
                </button>

                @foreach ($tree as $node)
                    @php $active = $folderId === $node['id'] && ! $searching && ! $trash; @endphp
                    <div
                        x-show="isVisible(@js($node))"
                        wire:key="tree-{{ $node['id'] }}"
                        class="group/node relative flex items-center"
                        style="padding-inline-start: {{ $node['depth'] * 0.85 }}rem"
                    >
                        @if ($node['children'])
                            <button type="button" tabindex="-1" x-on:click="toggle({{ $node['id'] }})" class="absolute z-10 grid size-5 place-items-center rounded text-gray-400 hover:bg-gray-950/5 dark:hover:bg-white/10" style="inset-inline-start: {{ $node['depth'] * 0.85 }}rem" aria-label="{{ $t('tree.toggle') }}">
                                <x-filament::icon icon="heroicon-m-chevron-down" class="size-3.5 transition" x-bind:class="collapsed[{{ $node['id'] }}] && '-rotate-90 rtl:rotate-90'" />
                            </button>
                        @endif
                        <button
                            type="button"
                            role="treeitem"
                            data-tree-item
                            data-id="{{ $node['id'] }}"
                            @if ($node['children']) x-bind:aria-expanded="! collapsed[{{ $node['id'] }}]" @endif
                            aria-selected="{{ $active ? 'true' : 'false' }}"
                            wire:click="openFolder({{ $node['id'] }})"
                            x-on:dragover.prevent="dropFolder = {{ $node['id'] }}"
                            x-on:dragleave="dropFolder = undefined"
                            x-on:drop.prevent.stop="dropOnFolder($event, {{ $node['id'] }})"
                            :class="dropFolder === {{ $node['id'] }} && 'ring-2 ring-primary-500 bg-primary-50 dark:bg-primary-500/10'"
                            @class([
                                'flex min-w-0 flex-1 items-center gap-2 rounded-lg py-1.5 ps-6 pe-2.5 text-start transition focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500',
                                'bg-white font-medium text-primary-700 shadow-sm ring-1 ring-gray-950/5 dark:bg-white/10 dark:text-primary-400 dark:ring-white/10' => $active,
                                'text-gray-700 hover:bg-gray-950/5 dark:text-gray-300 dark:hover:bg-white/5' => ! $active,
                            ])
                        >
                            <x-filament::icon :icon="$active ? 'heroicon-s-folder-open' : 'heroicon-s-folder'" class="size-4 shrink-0 text-primary-500" />
                            <span class="truncate">{{ $node['name'] }}</span>
                            @if (in_array($node['rule'], ['members', 'private', 'password'], true))
                                <x-filament::icon :icon="$node['rule'] === 'password' ? 'heroicon-m-key' : 'heroicon-m-lock-closed'" class="ms-auto size-3 shrink-0 text-gray-400" />
                            @endif
                        </button>
                    </div>
                @endforeach
            </nav>
        @else
            <div class="flex-1"></div>
        @endif

        @if ($trashEnabled)
            <div class="border-t border-gray-950/5 p-2 dark:border-white/10">
                <button
                    type="button"
                    wire:click="toggleTrash"
                    @class([
                        'flex w-full items-center gap-2 rounded-lg px-2.5 py-2 text-start text-sm transition',
                        'bg-danger-50 font-medium text-danger-700 ring-1 ring-danger-200 dark:bg-danger-500/10 dark:text-danger-400 dark:ring-danger-500/30' => $trash,
                        'text-gray-700 hover:bg-gray-950/5 dark:text-gray-300 dark:hover:bg-white/5' => ! $trash,
                    ])
                >
                    <x-filament::icon icon="heroicon-o-trash" class="size-4 shrink-0" />
                    <span class="flex-1 truncate">{{ $t('trash.title') }}</span>
                    @if ($this->trashCount > 0)
                        <span class="rounded-full bg-gray-200 px-1.5 text-[10px] font-semibold text-gray-700 dark:bg-white/10 dark:text-gray-300">{{ $this->trashCount }}</span>
                    @endif
                </button>
            </div>
        @endif

        <p class="border-t border-gray-950/5 px-4 py-3 text-[11px] leading-5 text-gray-500 dark:border-white/10 dark:text-gray-400">
            {{ $t('drag_hint') }}
        </p>
    </aside>
@endif
