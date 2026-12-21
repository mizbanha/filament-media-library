{{--
    Media library UI. One root element, as Livewire requires; the heavy markup
    only exists while the library is open, so the copy mounted on every panel
    page costs nothing until someone opens it. Each part lives in partials/.
--}}
@php
    $t = fn (string $key, array $replace = []) => __('media-library::media-library.'.$key, $replace);

    $cfg = [
        'source' => $currentSource,
        'inline' => $inline,
        'canCreate' => $canCreate,
        'accept' => $accept,
        'maxKb' => $maxKb,
        'upload' => $uploadSettings,
        'uploader' => $uploader,
        'editor' => $editorConfig,
        't' => [
            'badType' => $t('invalid_type'),
            'tooBig' => $t('too_large', ['max' => $maxKb]),
            'failed' => $t('errors.upload_failed'),
            'network' => $t('errors.network'),
            'retrying' => $t('status.retrying'),
            'forbidden' => $t('errors.forbidden'),
            'copied' => $t('flash.copied'),
            'original' => $t('upload_settings.original_short'),
            'keep' => $t('upload_settings.keep_short'),
            's3Cors' => $t('errors.s3_cors'),
            'replacing' => $t('replace.uploading'),
            'imported' => $t('remote.imported'),
            'typeText' => $t('editor.type_text_first'),
        ],
    ];
@endphp

<div
    x-data="cfMediaManager($wire, @js($cfg))"
    @unless ($inline)
        x-on:cf-media-open.window="handleOpen($event.detail)"
        x-on:cf-media-browse.window="$wire.openBrowser()"
    @endunless
    x-on:cf-media-toast.window="$event.detail.source === $wire.$id && toast($event.detail)"
    x-on:keydown.window="onKeydown($event)"
    x-on:paste.window="onPaste($event)"
    @class(['cf-media-manager', 'h-full' => $inline])
    {{-- One layer for the modal and its dialogs, above editors that open it from their own overlays (TinyMCE dialogs and fullscreen: z-index 1300). --}}
    @unless ($inline) style="position: relative; z-index: 1400" @endunless
>
    {{-- Another source has other upload settings and limits: this element is replaced on a switch, and hands them over. --}}
    <span hidden wire:key="cfg-{{ $currentSource }}" x-init="applyConfig(@js($cfg))"></span>

    @if ($inline || $open)
        @php
            $items = $this->items;
            $hasMore = $items->count() > $limit;
            $items = $items->take($limit);
            $folders = $this->folders;
            $crumbs = $this->breadcrumb;
            $detail = $this->detail;
            $currentName = $folderId === null ? $t('root') : (last($crumbs)?->name ?? $t('root'));
            $searching = filled($search);
            $filterCount = $this->activeFilterCount();
            $tags = $tagsEnabled ? $this->allTags : [];
        @endphp

        <div
            @unless ($inline)
                x-trap.noscroll="! editor.open"
                class="fixed inset-0 z-60 flex items-center justify-center p-2 sm:p-6"
                role="dialog"
                aria-modal="true"
                aria-label="{{ $t('title') }}"
            @endunless
            @if ($inline) class="h-full" @endif
        >
            @unless ($inline)
                <div
                    wire:click="close"
                    class="absolute inset-0 bg-gray-950/50 backdrop-blur-sm dark:bg-gray-950/75"
                    x-data
                    x-init="$el.animate([{ opacity: 0 }, { opacity: 1 }], { duration: 160 })"
                ></div>
            @endunless

            <section
                @unless ($inline)
                    x-init="$el.animate([{ opacity: 0, transform: 'translateY(12px) scale(.985)' }, { opacity: 1, transform: 'none' }], { duration: 220, easing: 'cubic-bezier(.2,.8,.2,1)' })"
                @endunless
                @class([
                    'relative flex w-full flex-col overflow-hidden bg-white text-gray-950 dark:bg-gray-900 dark:text-white',
                    'h-[min(92vh,940px)] max-w-[88rem] rounded-2xl shadow-2xl ring-1 ring-gray-950/5 dark:ring-white/10' => ! $inline,
                    'min-h-[75vh] rounded-xl ring-1 ring-gray-950/5 dark:ring-white/10' => $inline,
                ])
                x-on:dragenter.prevent="onDragEnter($event)"
                x-on:dragover.prevent
                x-on:dragleave.prevent="onDragLeave($event)"
                x-on:drop.prevent="onDrop($event)"
            >
                @include('media-library::partials.header')

                <div class="flex min-h-0 flex-1">
                    @include('media-library::partials.sidebar')

                    <main class="relative flex min-w-0 flex-1 flex-col">
                        @include('media-library::partials.toolbar')
                        @include('media-library::partials.filters')
                        @include('media-library::partials.bulk-bar')

                        <div class="min-h-0 flex-1 overflow-y-auto px-4 pb-28 pt-3 sm:px-5" wire:loading.class="opacity-60" wire:target="openFolder,search,sort,filters,moveTo,deleteMedia,deleteSelected,toggleTrash,setView,restoreMedia,forceDeleteMedia">
                            @if ($lockedFolder !== null)
                                @include('media-library::partials.locked')
                            @else
                                @include('media-library::partials.folders')

                                @if ($items->isEmpty())
                                    @include('media-library::partials.empty')
                                @elseif ($view === 'list')
                                    @include('media-library::partials.list')
                                @else
                                    @include('media-library::partials.grid')
                                @endif

                                @if ($hasMore)
                                    <div class="mt-6 flex justify-center" x-data x-intersect.margin.400px="$wire.loadMore()">
                                        <x-filament::button color="gray" wire:click="loadMore" icon="heroicon-m-arrow-down">
                                            {{ $t('load_more') }}
                                        </x-filament::button>
                                    </div>
                                @endif
                            @endif
                        </div>

                        @include('media-library::partials.drop-overlay')
                        @include('media-library::partials.upload-queue')
                    </main>

                    @include('media-library::partials.details')
                </div>

                @include('media-library::partials.editor')
                @include('media-library::partials.dialogs')
                @include('media-library::partials.footer')
            </section>
        </div>
    @endif

    @include('media-library::partials.toasts')
</div>
