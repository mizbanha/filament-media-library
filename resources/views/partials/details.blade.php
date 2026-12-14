@php use Mizbanha\FilamentMediaLibrary\MediaLibrary; use Mizbanha\FilamentMediaLibrary\Livewire\MediaManager; @endphp

{{-- Loading: shown the moment a file is clicked, until ITS details arrive. --}}
<aside x-show="detailWanted !== null" x-cloak class="absolute inset-0 z-40 flex flex-col bg-white sm:static sm:z-auto sm:w-96 sm:shrink-0 sm:border-s sm:border-gray-950/5 dark:bg-gray-900 sm:dark:border-white/10">
    <div class="flex items-center justify-between border-b border-gray-950/5 px-4 py-3 dark:border-white/10">
        <h3 class="flex items-center gap-2 text-sm font-semibold">
            <x-filament::loading-indicator class="size-4 text-primary-600" />
            {{ $t('loading_details') }}
        </h3>
        <x-filament::icon-button icon="heroicon-m-x-mark" color="gray" size="sm" x-on:click="cancelDetails()" :label="$t('close')" />
    </div>
    <div class="space-y-4 p-4">
        <div class="grid h-56 place-items-center overflow-hidden rounded-xl bg-gray-100 ring-1 ring-gray-950/5 dark:bg-white/5 dark:ring-white/10">
            <template x-if="detailPreview"><img :src="detailPreview" alt="" class="max-h-56 object-contain opacity-60" /></template>
        </div>
        <div class="h-8 animate-pulse rounded-lg bg-gray-100 dark:bg-white/5"></div>
        <div class="h-32 animate-pulse rounded-xl bg-gray-100 dark:bg-white/5"></div>
    </div>
</aside>

@if ($detail)
    @php
        $kind = MediaLibrary::kind($detail);
        $url = MediaLibrary::url($detail);
        $poster = MediaLibrary::conversionUrl($detail, 'poster', false);
        $preview = MediaLibrary::conversionUrl($detail, 'medium') ?? $url;
        [$fx, $fy] = MediaLibrary::focalPoint($detail);
        $isTrashed = method_exists($detail, 'trashed') && $detail->trashed();
        $canUpdate = auth()->user()?->can('update', $detail) && ! $isTrashed;
        $versions = $versionsEnabled ? $this->detailVersions : [];
        $audits = $auditEnabled ? $this->detailAudits : [];
        $peek = in_array($kind, ['text', 'spreadsheet', 'archive'], true) ? $this->detailPeek : null;
        $curations = \Mizbanha\FilamentMediaLibrary\Support\Conversions::curations($detail);
        $props = is_array($detail->custom_properties ?? null) ? $detail->custom_properties : (json_decode((string) ($detail->custom_properties ?? ''), true) ?: []);
    @endphp
    <aside
        wire:key="detail-{{ $detail->id }}"
        x-show="detailWanted === null"
        x-init="$el.animate([{ opacity: 0, transform: 'translateX(-16px)' }, { opacity: 1, transform: 'none' }], { duration: 200, easing: 'ease-out' })"
        class="absolute inset-0 z-40 flex flex-col bg-white sm:static sm:z-auto sm:w-96 sm:shrink-0 sm:border-s sm:border-gray-950/5 dark:bg-gray-900 sm:dark:border-white/10"
        aria-label="{{ $t('details') }}"
    >
        <div class="flex items-center justify-between border-b border-gray-950/5 px-4 py-3 dark:border-white/10">
            <h3 class="min-w-0 truncate text-sm font-semibold">{{ MediaLibrary::label($detail) }}</h3>
            <x-filament::icon-button icon="heroicon-m-x-mark" color="gray" size="sm" wire:click="closeDetails" :label="$t('close')" />
        </div>

        @if ($versionsEnabled || $auditEnabled)
            <div class="flex gap-1 border-b border-gray-950/5 px-3 py-1.5 text-xs dark:border-white/10" role="tablist">
                @foreach (array_filter(['info' => true, 'versions' => $versionsEnabled, 'history' => $auditEnabled]) as $tab => $on)
                    <button type="button" role="tab" x-on:click="detailTab = @js($tab)" :aria-selected="detailTab === @js($tab)"
                        :class="detailTab === @js($tab) ? 'bg-primary-50 text-primary-700 dark:bg-primary-500/10 dark:text-primary-400' : 'text-gray-500 hover:bg-gray-950/5 dark:hover:bg-white/5'"
                        class="rounded-lg px-2.5 py-1 font-medium transition">
                        {{ $t('tabs.'.$tab) }}
                        @if ($tab === 'versions' && count($versions)) <span class="ms-0.5 rounded-full bg-gray-200 px-1 text-[10px] dark:bg-white/10">{{ count($versions) }}</span> @endif
                    </button>
                @endforeach
            </div>
        @endif

        <div class="flex-1 overflow-y-auto">
            {{-- ─── Info ─── --}}
            <div x-show="detailTab === 'info'" class="space-y-5 p-4">
                {{-- Preview --}}
                <div class="relative overflow-hidden rounded-xl bg-white bg-[repeating-conic-gradient(var(--gray-100)_0_25%,transparent_0_50%)] bg-size-[16px_16px] ring-1 ring-gray-950/5 dark:bg-gray-950 dark:ring-white/10">
                    @if ($kind === 'image' || $kind === 'vector')
                        <div class="relative mx-auto w-fit">
                            <img
                                src="{{ $preview }}"
                                alt=""
                                class="mx-auto block max-h-60 object-contain {{ $focalEnabled && $canUpdate && $kind === 'image' ? 'cursor-crosshair' : '' }}"
                                @if ($focalEnabled && $canUpdate && $kind === 'image') x-on:click="setFocal($event, {{ $detail->id }})" title="{{ $t('focal.hint') }}" @endif
                            />
                            @if ($focalEnabled && $kind === 'image' && $detail->focal_x !== null)
                                <span class="pointer-events-none absolute size-5 -translate-x-1/2 -translate-y-1/2 rounded-full border-2 border-white bg-primary-500/60 shadow-[0_0_0_2px_rgba(0,0,0,.35)]" style="left: {{ $fx * 100 }}%; top: {{ $fy * 100 }}%"></span>
                            @endif
                        </div>
                    @elseif ($kind === 'video')
                        <video src="{{ $url }}" @if ($poster) poster="{{ $poster }}" @endif controls preload="metadata" class="max-h-60 w-full bg-black">
                            @foreach ($captionsEnabled ? \Mizbanha\FilamentMediaLibrary\Support\Captions::forDisplay($detail) : [] as $track)
                                <track kind="captions" src="{{ $track['url'] }}" srclang="{{ $track['lang'] }}" label="{{ $track['label'] }}" @if ($track['default']) default @endif />
                            @endforeach
                        </video>
                    @elseif ($kind === 'audio')
                        <div class="flex flex-col items-center gap-3 p-6">
                            <x-filament::icon icon="heroicon-o-musical-note" class="size-12 text-primary-500" />
                            <audio src="{{ $url }}" controls preload="metadata" class="w-full"></audio>
                        </div>
                    @elseif ($kind === 'pdf')
                        <button type="button" class="block w-full" x-on:click="openPreview('pdf', @js($url), @js(MediaLibrary::label($detail)))">
                            @if ($poster)
                                <img src="{{ $poster }}" alt="" class="mx-auto max-h-60 object-contain" />
                            @else
                                <span class="flex h-40 flex-col items-center justify-center gap-2 bg-gray-50 text-gray-400 dark:bg-white/5">
                                    <x-filament::icon icon="heroicon-o-document-text" class="size-14" />
                                    <span class="text-xs font-bold">PDF</span>
                                </span>
                            @endif
                            <span class="absolute bottom-2 end-2 rounded-lg bg-gray-950/70 px-2 py-1 text-[11px] text-white">{{ $t('preview.open') }}</span>
                        </button>
                    @elseif ($peek)
                        <pre class="max-h-60 overflow-auto bg-gray-50 p-3 text-[11px] leading-5 text-gray-700 dark:bg-white/5 dark:text-gray-300" dir="ltr">{{ implode("\n", $peek['lines']) }}</pre>
                    @else
                        <span class="flex h-40 flex-col items-center justify-center gap-2 bg-gray-50 text-gray-400 dark:bg-white/5">
                            <x-filament::icon :icon="MediaLibrary::kindIcon($kind)" class="size-14" />
                            <span class="text-xs font-bold">{{ strtoupper((string) $detail->extension) }}</span>
                        </span>
                    @endif
                </div>

                @if ($focalEnabled && $canUpdate && $kind === 'image')
                    <p class="-mt-3 text-[11px] text-gray-500 dark:text-gray-400">{{ $t('focal.hint') }}</p>
                @endif

                {{-- Actions --}}
                @if ($isTrashed)
                    <div class="flex gap-2">
                        <x-filament::button class="flex-1" icon="heroicon-m-arrow-uturn-left" wire:click="restoreMedia([{{ $detail->id }}])">{{ $t('trash.restore') }}</x-filament::button>
                        @if ($canDelete)
                            <x-filament::button color="danger" outlined icon="heroicon-m-trash" x-on:click="confirming === 'fd' ? $wire.forceDeleteMedia([{{ $detail->id }}]) : confirming = 'fd'">
                                <span x-text="confirming === 'fd' ? @js($t('confirm_delete')) : @js($t('trash.delete_forever'))"></span>
                            </x-filament::button>
                        @endif
                    </div>
                @else
                    <div class="grid grid-cols-2 gap-2">
                        @if (MediaLibrary::isEditable($detail) && $canUpdate)
                            <x-filament::button class="col-span-2" color="gray" icon="heroicon-m-pencil-square"
                                x-on:click="openEditor({{ $detail->id }}, {{ \Illuminate\Support\Js::from($url) }}, {{ (int) $detail->width }}, {{ (int) $detail->height }})">
                                {{ $t('editor.open') }}
                            </x-filament::button>
                        @endif
                        <x-filament::button color="gray" size="sm" icon="heroicon-m-arrow-down-tray" wire:click="download({{ $detail->id }})">{{ $t('download') }}</x-filament::button>
                        <x-filament::button color="gray" size="sm" icon="heroicon-m-link" x-on:click="copy({{ \Illuminate\Support\Js::from($url) }})">{{ $t('copy_link') }}</x-filament::button>
                        @if ($canUpdate)
                            <x-filament::button color="gray" size="sm" icon="heroicon-m-arrow-path-rounded-square" x-on:click="$refs.replaceInput.click()">{{ $t('replace.action') }}</x-filament::button>
                            <input type="file" class="hidden" x-ref="replaceInput" x-on:change="replaceWith({{ $detail->id }}, $event.target.files); $event.target.value = ''" />
                        @endif
                        @unless ($manage)
                            <x-filament::button size="sm" icon="heroicon-m-check" wire:click="pick({{ $detail->id }})">{{ $t('choose') }}</x-filament::button>
                        @endunless
                        @foreach ($actions as $action)
                            @continue(! $action['single'])
                            <x-filament::button size="sm" :color="$action['color']" :icon="$action['icon']" x-on:click="runAction({{ \Illuminate\Support\Js::from($action) }}, [{{ $detail->id }}])">{{ $action['label'] }}</x-filament::button>
                        @endforeach
                    </div>
                @endif

                {{-- Facts --}}
                <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-2 rounded-xl bg-gray-50 p-3 text-xs dark:bg-white/5">
                    <dt class="text-gray-500 dark:text-gray-400">{{ $t('info.type') }}</dt>
                    <dd class="ltr text-end" dir="ltr">{{ strtoupper((string) $detail->extension) }} · {{ $detail->mime_type }}</dd>
                    @if ($detail->width)
                        <dt class="text-gray-500 dark:text-gray-400">{{ $t('info.dimensions') }}</dt>
                        <dd class="ltr text-end" dir="ltr">{{ $detail->width }} × {{ $detail->height }} px</dd>
                    @endif
                    @if ($detail->duration ?? null)
                        <dt class="text-gray-500 dark:text-gray-400">{{ $t('info.duration') }}</dt>
                        <dd class="ltr text-end" dir="ltr">{{ gmdate($detail->duration >= 3600 ? 'H:i:s' : 'i:s', (int) $detail->duration) }}</dd>
                    @endif
                    @if (isset($props['pages']))
                        <dt class="text-gray-500 dark:text-gray-400">{{ $t('info.pages') }}</dt>
                        <dd class="text-end">{{ $props['pages'] }}</dd>
                    @endif
                    <dt class="text-gray-500 dark:text-gray-400">{{ $t('info.size') }}</dt>
                    <dd class="ltr text-end" dir="ltr">{{ MediaManager::humanSize($detail->size_bytes) }}</dd>
                    <dt class="text-gray-500 dark:text-gray-400">{{ $t('info.uploaded') }}</dt>
                    <dd class="text-end">{{ MediaLibrary::formatDate($detail->created_at) }}</dd>
                    @if (MediaLibrary::creatorName($detail))
                        <dt class="text-gray-500 dark:text-gray-400">{{ $t('info.uploader') }}</dt>
                        <dd class="truncate text-end">{{ MediaLibrary::creatorName($detail) }}</dd>
                    @endif
                    @if ($foldersEnabled)
                        <dt class="text-gray-500 dark:text-gray-400">{{ $t('info.folder') }}</dt>
                        <dd class="truncate text-end">{{ MediaLibrary::folder($detail)?->name ?? $t('root') }}</dd>
                    @endif
                    @if ($versionsEnabled && (int) ($detail->version ?? 1) > 1)
                        <dt class="text-gray-500 dark:text-gray-400">{{ $t('versions.current') }}</dt>
                        <dd class="text-end">v{{ $detail->version }}</dd>
                    @endif
                    <dt class="text-gray-500 dark:text-gray-400">{{ $t('info.file') }}</dt>
                    <dd class="ltr truncate text-end font-mono text-[10px]" dir="ltr" title="{{ MediaLibrary::path($detail) }}">{{ $detail->filename }}</dd>
                    <dt class="text-gray-500 dark:text-gray-400">{{ $t('info.used_in') }}</dt>
                    <dd class="text-end">
                        @forelse ($this->detailUsage as $usage)
                            <span class="mb-1 inline-block rounded-md bg-warning-100 px-1.5 py-0.5 text-warning-800 dark:bg-warning-500/15 dark:text-warning-300">{{ $usage }}</span>
                        @empty
                            <span class="text-gray-400">{{ $t('info.unused') }}</span>
                        @endforelse
                    </dd>
                    @if ($curations !== [])
                        <dt class="text-gray-500 dark:text-gray-400">{{ $t('curations.title') }}</dt>
                        <dd class="flex flex-wrap justify-end gap-1">
                            @foreach ($curations as $name => $c)
                                <a href="{{ MediaLibrary::conversionUrl($detail, $name) }}" target="_blank" class="rounded-md bg-primary-50 px-1.5 py-0.5 text-primary-700 dark:bg-primary-500/10 dark:text-primary-300" dir="ltr">{{ $name }} {{ $c['width'] ?? '' }}{{ isset($c['height']) ? '×'.$c['height'] : '' }}</a>
                            @endforeach
                        </dd>
                    @endif
                </dl>

                {{-- Captions (video and audio) --}}
                @if ($captionsEnabled && in_array($kind, ['video', 'audio'], true) && ! $isTrashed)
                    @php $tracks = \Mizbanha\FilamentMediaLibrary\Support\Captions::all($detail); @endphp
                    <section class="space-y-2 rounded-xl p-3 ring-1 ring-gray-950/5 dark:ring-white/10">
                        <h4 class="flex items-center gap-1.5 text-xs font-semibold text-gray-700 dark:text-gray-300">
                            <x-filament::icon icon="heroicon-m-chat-bubble-bottom-center-text" class="size-4 text-gray-400" />
                            {{ $t('captions.title') }}
                        </h4>
                        @forelse ($tracks as $track)
                            <div class="flex items-center gap-2 rounded-lg bg-gray-50 px-2 py-1.5 text-xs dark:bg-white/5" wire:key="caption-{{ $track['lang'] }}">
                                <span class="rounded bg-gray-200 px-1.5 font-mono text-[10px] uppercase dark:bg-white/10" dir="ltr">{{ $track['lang'] }}</span>
                                <span class="min-w-0 flex-1 truncate">{{ $track['label'] }}</span>
                                @if ($track['default'])
                                    <span class="rounded-full bg-primary-50 px-2 text-[10px] text-primary-700 dark:bg-primary-500/10 dark:text-primary-300">{{ $t('captions.default') }}</span>
                                @elseif ($canUpdate)
                                    <button type="button" wire:click="defaultCaption({{ \Illuminate\Support\Js::from($track['lang']) }})" class="text-[11px] text-gray-500 hover:text-primary-600">{{ $t('captions.make_default') }}</button>
                                @endif
                                @if ($canUpdate)
                                    <button type="button" wire:click="removeCaption({{ \Illuminate\Support\Js::from($track['lang']) }})" wire:confirm="{{ $t('captions.confirm_remove') }}" class="text-gray-400 hover:text-danger-600" aria-label="{{ $t('captions.remove') }}">
                                        <x-filament::icon icon="heroicon-m-trash" class="size-4" />
                                    </button>
                                @endif
                            </div>
                        @empty
                            <p class="text-[11px] text-gray-500 dark:text-gray-400">{{ $t('captions.empty') }}</p>
                        @endforelse

                        @if ($canUpdate)
                            <form wire:submit="addCaption" class="grid grid-cols-2 gap-2 border-t border-gray-950/5 pt-2 dark:border-white/10">
                                <label class="space-y-1 text-[11px]">
                                    <span class="text-gray-600 dark:text-gray-300">{{ $t('captions.language') }}</span>
                                    <input list="cf-caption-langs" wire:model="captionLang" dir="ltr" placeholder="fa, en, ar" class="block w-full rounded-lg border-0 bg-white py-1 text-xs ring-1 ring-gray-950/10 dark:bg-white/5 dark:ring-white/10" />
                                    <datalist id="cf-caption-langs">
                                        @foreach ($locales as $code => $locale)
                                            <option value="{{ $code }}">{{ $locale['native'] }}</option>
                                        @endforeach
                                    </datalist>
                                </label>
                                <label class="space-y-1 text-[11px]">
                                    <span class="text-gray-600 dark:text-gray-300">{{ $t('captions.label') }}</span>
                                    <input type="text" wire:model="captionLabel" class="block w-full rounded-lg border-0 bg-white py-1 text-xs ring-1 ring-gray-950/10 dark:bg-white/5 dark:ring-white/10" />
                                </label>
                                <input type="file" wire:model="captionUpload" accept=".vtt,.srt,text/vtt" aria-label="{{ $t('captions.file') }}" class="col-span-2 text-[11px] file:me-2 file:rounded-md file:border-0 file:bg-gray-100 file:px-2 file:py-1 dark:file:bg-white/10" />
                                @error('captionLang') <p class="col-span-2 text-[11px] text-danger-600">{{ $message }}</p> @enderror
                                @error('captionUpload') <p class="col-span-2 text-[11px] text-danger-600">{{ $message }}</p> @enderror
                                <x-filament::button type="submit" size="xs" color="gray" icon="heroicon-m-plus" class="col-span-2" wire:target="captionUpload,addCaption" wire:loading.attr="disabled">{{ $t('captions.add') }}</x-filament::button>
                                <p class="col-span-2 text-[10px] text-gray-500 dark:text-gray-400">{{ $t('captions.hint') }}</p>
                            </form>
                        @endif
                    </section>
                @endif

                {{-- Edit --}}
                @unless ($isTrashed)
                    <form wire:submit="saveDetails" class="space-y-3">
                        <div>
                            <label class="mb-1 block text-xs font-medium text-gray-700 dark:text-gray-300">{{ $t('fields.name') }}</label>
                            <x-filament::input.wrapper :valid="! $errors->has('edit.original_filename')">
                                <x-filament::input type="text" wire:model="edit.original_filename" />
                            </x-filament::input.wrapper>
                            @error('edit.original_filename') <p class="mt-1 text-xs text-danger-600">{{ $message }}</p> @enderror
                        </div>

                        <div x-data="{ tab: @js(array_key_first($locales)) }" class="rounded-xl ring-1 ring-gray-950/5 dark:ring-white/10">
                            <div @class(['flex gap-1 border-b border-gray-950/5 p-1 dark:border-white/10', 'hidden' => count($locales) < 2])>
                                @foreach ($locales as $code => $locale)
                                    <button type="button" x-on:click="tab = @js($code)"
                                        :class="tab === @js($code) ? 'bg-primary-50 text-primary-700 dark:bg-primary-500/10 dark:text-primary-400' : 'text-gray-500 hover:bg-gray-950/5 dark:hover:bg-white/5'"
                                        class="flex-1 rounded-lg px-2 py-1 text-xs font-medium transition">{{ $locale['native'] }}</button>
                                @endforeach
                            </div>
                            @foreach ($locales as $code => $locale)
                                <div x-show="tab === @js($code)" class="space-y-3 p-3" @if ($locale['dir'] === 'ltr') dir="ltr" @endif>
                                    @foreach (array_filter(['title', 'alt_text', 'caption', $hasDescription ? 'description' : null, $hasTranscript && in_array($kind, ['video', 'audio'], true) ? 'transcript' : null]) as $field)
                                        <div>
                                            <label class="mb-1 flex items-center gap-1 text-xs font-medium text-gray-700 dark:text-gray-300">
                                                {{ $t("fields.{$field}") }}
                                                @if ($field === 'alt_text' && MediaLibrary::requireAlt() && MediaLibrary::isImage($detail)) <span class="text-danger-600">*</span> @endif
                                            </label>
                                            @if ($field === 'description' || $field === 'transcript')
                                                <textarea wire:model="edit.{{ $field }}.{{ $code }}" rows="{{ $field === 'transcript' ? 6 : 3 }}" class="block w-full rounded-lg border-0 bg-white text-sm ring-1 ring-gray-950/10 focus:ring-2 focus:ring-primary-500 dark:bg-white/5 dark:ring-white/10"></textarea>
                                            @else
                                                <x-filament::input.wrapper :valid="! $errors->has('edit.'.$field.'.'.$code)">
                                                    <x-filament::input type="text" wire:model="edit.{{ $field }}.{{ $code }}" />
                                                </x-filament::input.wrapper>
                                            @endif
                                            @error('edit.'.$field.'.'.$code) <p class="mt-1 text-xs text-danger-600">{{ $message }}</p> @enderror
                                            @if ($field === 'alt_text')
                                                <p class="mt-1 text-[11px] text-gray-500 dark:text-gray-400" dir="{{ MediaLibrary::isRtl() ? 'rtl' : 'ltr' }}">{{ $t('fields.alt_hint') }}</p>
                                            @endif
                                        </div>
                                    @endforeach
                                </div>
                            @endforeach
                        </div>

                        @if ($tagsEnabled)
                            <div>
                                <label class="mb-1 block text-xs font-medium text-gray-700 dark:text-gray-300">{{ $t('tags.title') }}</label>
                                <div class="flex flex-wrap items-center gap-1.5 rounded-lg bg-white p-1.5 ring-1 ring-gray-950/10 dark:bg-white/5 dark:ring-white/10">
                                    <template x-for="tag in ($wire.edit.tags || [])" :key="tag">
                                        <span class="inline-flex items-center gap-1 rounded-md bg-primary-50 px-2 py-0.5 text-xs text-primary-700 dark:bg-primary-500/10 dark:text-primary-300">
                                            <span x-text="tag"></span>
                                            <button type="button" x-on:click="removeTag(tag)" class="hover:text-danger-600" aria-label="{{ $t('tags.remove') }}"><x-filament::icon icon="heroicon-m-x-mark" class="size-3" /></button>
                                        </span>
                                    </template>
                                    <input x-model="tagInput" list="cf-media-tags" x-on:keydown.enter.prevent="addTag()" x-on:keydown.comma.prevent="addTag()" x-on:blur="addTag()"
                                        placeholder="{{ $t('tags.add_placeholder') }}" class="min-w-24 flex-1 border-0 bg-transparent p-0.5 text-xs focus:ring-0" />
                                </div>
                            </div>
                        @endif

                        @if ($licenseEnabled)
                            <details class="rounded-xl bg-gray-50 px-3 py-2 text-xs dark:bg-white/5" @if (filled($edit['license'] ?? null) || filled($edit['credit'] ?? null)) open @endif>
                                <summary class="cursor-pointer font-medium">{{ $t('license.title') }}</summary>
                                <div class="mt-2 space-y-2">
                                    <label class="block space-y-1">
                                        <span class="text-gray-600 dark:text-gray-300">{{ $t('license.credit') }}</span>
                                        <x-filament::input.wrapper><x-filament::input type="text" wire:model="edit.credit" /></x-filament::input.wrapper>
                                    </label>
                                    <div class="grid grid-cols-2 gap-2">
                                        <label class="block space-y-1">
                                            <span class="text-gray-600 dark:text-gray-300">{{ $t('license.type') }}</span>
                                            <select wire:model="edit.license" class="block w-full rounded-lg border-0 bg-white py-1.5 text-xs ring-1 ring-gray-950/10 dark:bg-white/5 dark:ring-white/10">
                                                <option value="">—</option>
                                                @foreach ($licenseTypes as $type)
                                                    <option value="{{ $type }}">{{ trans()->has('media-library::media-library.license.types.'.$type) ? $t('license.types.'.$type) : $type }}</option>
                                                @endforeach
                                            </select>
                                        </label>
                                        <label class="block space-y-1">
                                            <span class="text-gray-600 dark:text-gray-300">{{ $t('license.expires') }}</span>
                                            <input type="date" wire:model="edit.license_expires_at" class="block w-full rounded-lg border-0 bg-white py-1.5 text-xs ring-1 ring-gray-950/10 dark:bg-white/5 dark:ring-white/10" />
                                        </label>
                                    </div>
                                </div>
                            </details>
                        @endif

                        <div class="space-y-2 rounded-xl bg-gray-50 px-3 py-2 text-xs dark:bg-white/5">
                            <label class="flex items-center justify-between gap-3">
                                <span>
                                    <span class="block font-medium">{{ $t('fields.is_active') }}</span>
                                    <span class="text-gray-500 dark:text-gray-400">{{ $t('fields.is_active_hint') }}</span>
                                </span>
                                <x-filament::input.checkbox wire:model="edit.is_active" />
                            </label>
                            @if ($hasVisibility)
                                <label class="flex items-center justify-between gap-3 border-t border-gray-950/5 pt-2 dark:border-white/10">
                                    <span>
                                        <span class="block font-medium">{{ $t('visibility.private') }}</span>
                                        <span class="text-gray-500 dark:text-gray-400">{{ $t('visibility.hint') }}</span>
                                    </span>
                                    <input type="checkbox" class="rounded text-primary-600" :checked="$wire.edit.visibility === 'private'" x-on:change="$wire.edit.visibility = $event.target.checked ? 'private' : 'public'" />
                                </label>
                            @endif
                        </div>

                        <div class="flex gap-2">
                            <x-filament::button type="submit" class="flex-1" icon="heroicon-m-check" :disabled="! $canUpdate">{{ $t('save') }}</x-filament::button>
                            @if ($canDelete)
                                <template x-if="confirming !== 'd{{ $detail->id }}'">
                                    <x-filament::button color="danger" outlined icon="heroicon-m-trash" x-on:click="confirming = 'd{{ $detail->id }}'">{{ $t('delete') }}</x-filament::button>
                                </template>
                                <template x-if="confirming === 'd{{ $detail->id }}'">
                                    <x-filament::button color="danger" icon="heroicon-m-exclamation-triangle" x-on:click="confirming = null; $wire.deleteMedia({{ $detail->id }})">{{ $t('confirm_delete') }}</x-filament::button>
                                </template>
                            @endif
                        </div>
                        @if ($this->detailUsage !== [])
                            <p class="text-[11px] leading-5 text-warning-700 dark:text-warning-400">{{ $t('used_warning') }}</p>
                        @endif
                    </form>
                @endunless
            </div>

            {{-- ─── Versions ─── --}}
            @if ($versionsEnabled)
                <div x-show="detailTab === 'versions'" x-cloak class="space-y-2 p-4">
                    <p class="text-xs text-gray-500 dark:text-gray-400">{{ $t('versions.hint', ['keep' => (int) config('media-library.versions.keep', 10)]) }}</p>
                    @forelse ($versions as $v)
                        <div wire:key="version-{{ $v['id'] }}" class="flex items-center gap-3 rounded-xl bg-gray-50 p-2 dark:bg-white/5">
                            <a href="{{ $v['link'] }}" target="_blank" class="grid size-12 shrink-0 place-items-center overflow-hidden rounded-lg bg-gray-200 dark:bg-white/10">
                                @if ($v['url']) <img src="{{ $v['url'] }}" alt="" class="size-full object-cover" /> @else <x-filament::icon icon="heroicon-o-document" class="size-5 text-gray-400" /> @endif
                            </a>
                            <div class="min-w-0 flex-1 text-xs">
                                <p class="font-medium">v{{ $v['version'] }} · {{ $t('versions.reasons.'.$v['reason']) }}</p>
                                <p class="text-gray-500 dark:text-gray-400">{{ $v['date'] }} · <span dir="ltr">{{ $v['size'] }}@if ($v['dims']) · {{ $v['dims'] }}@endif</span></p>
                            </div>
                            @if ($canUpdate)
                                <x-filament::icon-button size="sm" color="gray" icon="heroicon-m-arrow-uturn-left" wire:click="restoreVersion({{ $v['id'] }})" :label="$t('versions.restore')" :tooltip="$t('versions.restore')" />
                                <x-filament::icon-button size="sm" color="danger" icon="heroicon-m-trash" wire:click="deleteVersion({{ $v['id'] }})" wire:confirm="{{ $t('versions.confirm_delete') }}" :label="$t('delete')" />
                            @endif
                        </div>
                    @empty
                        <p class="rounded-xl bg-gray-50 p-4 text-center text-xs text-gray-500 dark:bg-white/5">{{ $t('versions.none') }}</p>
                    @endforelse
                </div>
            @endif

            {{-- ─── History ─── --}}
            @if ($auditEnabled)
                <div x-show="detailTab === 'history'" x-cloak class="p-4">
                    <ol class="relative space-y-3 border-s border-gray-200 ps-4 dark:border-white/10">
                        @forelse ($audits as $a)
                            <li class="text-xs">
                                <span class="absolute -start-1.5 mt-1 size-3 rounded-full border-2 border-white bg-primary-500 dark:border-gray-900"></span>
                                <p class="font-medium">{{ $a['label'] }}</p>
                                <p class="text-gray-500 dark:text-gray-400">{{ $a['date'] }}@if ($a['user']) · {{ $a['user'] }}@endif</p>
                            </li>
                        @empty
                            <li class="text-xs text-gray-500">{{ $t('audit.none') }}</li>
                        @endforelse
                    </ol>
                </div>
            @endif
        </div>
    </aside>
@endif
