{{-- Image editor: rendered in the browser (resources/js/editor.js), saved as a new version. --}}
@php
    $sliders = [
        'exposure' => [-100, 100, 1], 'brightness' => [-100, 100, 1], 'contrast' => [-100, 100, 1], 'gamma' => [0.2, 3, 0.05],
        'saturation' => [-100, 100, 1], 'hue' => [-180, 180, 1], 'warmth' => [-100, 100, 1], 'tint' => [-100, 100, 1],
        'sharpen' => [0, 100, 1], 'blur' => [0, 20, 1], 'vignette' => [0, 100, 1], 'sepia' => [0, 100, 1],
    ];
    $tabs = array_filter([
        'crop' => 'heroicon-m-scissors', 'adjust' => 'heroicon-m-adjustments-horizontal', 'filters' => 'heroicon-m-sparkles',
        'annotate' => 'heroicon-m-pencil', 'watermark' => 'heroicon-m-check-badge', 'resize' => 'heroicon-m-arrows-pointing-out',
        'curations' => $editorConfig['curations'] !== [] ? 'heroicon-m-rectangle-group' : null,
    ]);
    $btn = 'rounded-lg px-2.5 py-1 text-xs ring-1 transition';
    $on = "'bg-primary-600 ring-primary-600 text-white'";
    $off = "'ring-white/15 hover:bg-white/10'";
@endphp
<div
    x-show="editor.open"
    x-cloak
    x-transition.opacity
    x-trap.noscroll="editor.open"
    class="fixed inset-0 z-[70] flex flex-col bg-gray-950 text-white"
    role="dialog"
    aria-label="{{ $t('editor.title') }}"
>
    {{-- Top bar --}}
    <div class="flex flex-wrap items-center gap-2 border-b border-white/10 px-4 py-3">
        <x-filament::icon icon="heroicon-o-pencil-square" class="size-5 text-primary-400" />
        <h3 class="text-sm font-semibold">{{ $t('editor.title') }}</h3>
        <span class="ltr rounded bg-white/10 px-1.5 text-xs text-gray-300" dir="ltr" x-text="cropLabel"></span>
        <div class="ms-2 flex gap-1">
            <button type="button" x-on:click="undo()" :disabled="! editor.history.length" class="rounded-md p-1.5 text-gray-300 hover:bg-white/10 disabled:opacity-30" title="{{ $t('editor.undo') }} (Ctrl+Z)"><x-filament::icon icon="heroicon-m-arrow-uturn-left" class="size-4" /></button>
            <button type="button" x-on:click="redo()" :disabled="! editor.future.length" class="rounded-md p-1.5 text-gray-300 hover:bg-white/10 disabled:opacity-30" title="{{ $t('editor.redo') }} (Ctrl+Y)"><x-filament::icon icon="heroicon-m-arrow-uturn-right" class="size-4" /></button>
        </div>
        <div class="ms-auto flex items-center gap-2">
            <select x-model="editor.format" class="rounded-lg border-0 bg-white/10 py-1 ps-2 pe-7 text-xs text-white ring-1 ring-white/15" aria-label="{{ $t('editor.format') }}">
                <option value="keep" class="text-gray-900">{{ $t('upload_settings.keep') }}</option>
                @foreach ($editorConfig['formats'] as $format)
                    <option value="{{ $format }}" class="text-gray-900">{{ strtoupper($format) }}</option>
                @endforeach
            </select>
            <x-filament::button color="gray" size="sm" x-on:click="closeEditor()" x-bind:disabled="editor.saving">{{ $t('cancel') }}</x-filament::button>
            @if ($canCreate)
                <x-filament::button color="gray" size="sm" icon="heroicon-m-document-duplicate" x-on:click="saveEdit(true)" x-bind:disabled="editor.saving || ! editor.dirty">{{ $t('editor.save_copy') }}</x-filament::button>
            @endif
            <x-filament::button size="sm" icon="heroicon-m-check" x-on:click="saveEdit(false)" x-bind:disabled="editor.saving || ! editor.dirty">
                <span x-show="! editor.saving">{{ $t('editor.save') }}</span>
                <span x-show="editor.saving">{{ $t('editor.saving') }}</span>
            </x-filament::button>
        </div>
    </div>

    <div class="flex min-h-0 flex-1 flex-col md:flex-row">
        {{-- Tabs --}}
        <nav class="flex shrink-0 gap-1 overflow-x-auto border-b border-white/10 p-2 md:w-20 md:flex-col md:border-b-0 md:border-e" role="tablist">
            @foreach ($tabs as $tab => $icon)
                <button type="button" role="tab" x-on:click="editorTab = @js($tab); editor.selected = null; draw()" :aria-selected="editorTab === @js($tab)"
                    :class="editorTab === @js($tab) ? 'bg-white/15 text-white' : 'text-gray-400 hover:bg-white/5 hover:text-white'"
                    class="flex min-w-16 flex-col items-center gap-1 rounded-lg px-2 py-2 text-[10px] transition">
                    <x-filament::icon :icon="$icon" class="size-5" />
                    {{ $t('editor.tabs.'.$tab) }}
                </button>
            @endforeach
        </nav>

        {{-- Stage --}}
        <div class="relative flex min-h-0 flex-1 items-center justify-center overflow-hidden bg-[repeating-conic-gradient(#1f2937_0_25%,#111827_0_50%)] bg-size-[20px_20px] p-6" x-ref="stage">
            <div class="relative" :style="`width:${editor.fw}px;height:${editor.fh}px`">
                <canvas
                    x-ref="canvas"
                    class="block size-full touch-none"
                    :class="editorTab === 'annotate' && (editor.tool === 'select' ? 'cursor-pointer' : 'cursor-crosshair')"
                    x-on:pointerdown.prevent="editorTab === 'annotate' && startDraw($event)"
                ></canvas>

                {{-- Crop box --}}
                <div
                    x-show="['crop', 'curations'].includes(editorTab) || editor.crop.w < 1 || editor.crop.h < 1"
                    class="absolute outline-2 outline-white/90 shadow-[0_0_0_9999px_rgba(3,7,18,.6)]"
                    :class="['crop', 'curations'].includes(editorTab) ? 'cursor-move touch-none' : 'pointer-events-none'"
                    :style="`left:${editor.crop.x * 100}%;top:${editor.crop.y * 100}%;width:${editor.crop.w * 100}%;height:${editor.crop.h * 100}%`"
                    x-on:pointerdown.prevent="['crop', 'curations'].includes(editorTab) && startCrop($event, 'move')"
                >
                    <div x-show="['crop', 'curations'].includes(editorTab)" class="pointer-events-none absolute inset-0 grid grid-cols-3 grid-rows-3">
                        <template x-for="i in 9"><div class="border border-white/15"></div></template>
                    </div>
                    <template x-for="h in ['nw','n','ne','e','se','s','sw','w']" :key="h">
                        <span
                            class="absolute size-3.5 rounded-sm bg-white shadow ring-1 ring-gray-950/30"
                            :class="{
                                'nw': '-left-1.5 -top-1.5 cursor-nwse-resize', 'n': 'left-1/2 -top-1.5 -translate-x-1/2 cursor-ns-resize',
                                'ne': '-right-1.5 -top-1.5 cursor-nesw-resize', 'e': '-right-1.5 top-1/2 -translate-y-1/2 cursor-ew-resize',
                                'se': '-right-1.5 -bottom-1.5 cursor-nwse-resize', 's': 'left-1/2 -bottom-1.5 -translate-x-1/2 cursor-ns-resize',
                                'sw': '-left-1.5 -bottom-1.5 cursor-nesw-resize', 'w': '-left-1.5 top-1/2 -translate-y-1/2 cursor-ew-resize',
                            }[h]"
                            x-show="['crop', 'curations'].includes(editorTab) && (! editor.ratio || h.length === 2)"
                            x-on:pointerdown.prevent.stop="startCrop($event, h)"
                        ></span>
                    </template>
                </div>
            </div>
            <div x-show="! editor.ready" class="absolute inset-0 grid place-items-center">
                <x-filament::loading-indicator class="size-8 text-white/70" />
            </div>
        </div>

        {{-- Controls --}}
        <div class="w-full shrink-0 space-y-5 overflow-y-auto border-t border-white/10 bg-gray-900 p-4 text-sm md:w-80 md:border-s md:border-t-0">
            {{-- Crop & turn --}}
            <div x-show="editorTab === 'crop'" class="space-y-5">
                <div>
                    <p class="mb-2 text-xs font-semibold uppercase tracking-wide text-gray-400">{{ $t('editor.crop') }}</p>
                    <div class="flex flex-wrap gap-1.5">
                        <button type="button" x-on:click="setRatio(null)" :class="editor.ratio === null ? {!! $on !!} : {!! $off !!}" class="{{ $btn }}">{{ $t('editor.free') }}</button>
                        @foreach ($editorConfig['ratios'] as $ratio)
                            <button type="button" x-on:click="setRatio(@js($ratio))" :class="editor.ratio === @js($ratio) ? {!! $on !!} : {!! $off !!}" class="ltr {{ $btn }}" dir="ltr">{{ $ratio }}</button>
                        @endforeach
                    </div>
                </div>
                <div>
                    <p class="mb-2 text-xs font-semibold uppercase tracking-wide text-gray-400">{{ $t('editor.transform') }}</p>
                    <div class="grid grid-cols-4 gap-1.5">
                        <button type="button" x-on:click="rotate(-90)" class="grid place-items-center rounded-lg py-2 ring-1 ring-white/15 transition hover:bg-white/10" title="{{ $t('editor.rotate_left') }}"><x-filament::icon icon="heroicon-m-arrow-uturn-left" class="size-4" /></button>
                        <button type="button" x-on:click="rotate(90)" class="grid place-items-center rounded-lg py-2 ring-1 ring-white/15 transition hover:bg-white/10" title="{{ $t('editor.rotate_right') }}"><x-filament::icon icon="heroicon-m-arrow-uturn-right" class="size-4" /></button>
                        <button type="button" x-on:click="flip('x')" :class="editor.flipX && 'bg-white/15'" class="grid place-items-center rounded-lg py-2 ring-1 ring-white/15 transition hover:bg-white/10" title="{{ $t('editor.flip_x') }}"><x-filament::icon icon="heroicon-m-arrows-right-left" class="size-4" /></button>
                        <button type="button" x-on:click="flip('y')" :class="editor.flipY && 'bg-white/15'" class="grid place-items-center rounded-lg py-2 ring-1 ring-white/15 transition hover:bg-white/10" title="{{ $t('editor.flip_y') }}"><x-filament::icon icon="heroicon-m-arrows-up-down" class="size-4" /></button>
                    </div>
                </div>
                <label class="block">
                    <span class="mb-1 flex items-center justify-between text-xs">
                        <span>{{ $t('editor.straighten') }}</span>
                        <span class="ltr rounded bg-white/10 px-1.5 tabular-nums" dir="ltr" x-text="editor.straighten + '°'"></span>
                    </span>
                    <input type="range" min="-45" max="45" step="0.5" :value="editor.straighten" x-on:pointerdown="before()" x-on:input="editor.straighten = Number($event.target.value); scheduleDraw()" class="w-full accent-primary-500" />
                </label>
            </div>

            {{-- Adjust --}}
            <div x-show="editorTab === 'adjust'" class="space-y-3">
                @foreach ($sliders as $key => [$min, $max, $step])
                    <label class="block">
                        <span class="mb-1 flex items-center justify-between text-xs">
                            <span>{{ $t('editor.'.$key) }}</span>
                            <span class="ltr rounded bg-white/10 px-1.5 tabular-nums" dir="ltr" x-text="editor.adjust.{{ $key }}"></span>
                        </span>
                        <input type="range" min="{{ $min }}" max="{{ $max }}" step="{{ $step }}" :value="editor.adjust.{{ $key }}" x-on:input="setAdjust('{{ $key }}', $event.target.value)" x-on:change="endAdjust()" class="w-full accent-primary-500" />
                    </label>
                @endforeach
                <div class="flex gap-4 text-xs">
                    <label class="inline-flex items-center gap-2"><input type="checkbox" class="rounded text-primary-600" :checked="editor.adjust.grayscale" x-on:change="setAdjust('grayscale', $event.target.checked); endAdjust()" /> {{ $t('editor.grayscale') }}</label>
                    <label class="inline-flex items-center gap-2"><input type="checkbox" class="rounded text-primary-600" :checked="editor.adjust.invert" x-on:change="setAdjust('invert', $event.target.checked); endAdjust()" /> {{ $t('editor.invert') }}</label>
                </div>
            </div>

            {{-- Filters --}}
            <div x-show="editorTab === 'filters'" class="grid grid-cols-3 gap-2">
                <template x-for="name in presetNames()" :key="name">
                    <button type="button" x-on:click="applyPreset(name)" class="space-y-1 rounded-lg p-1 text-center text-[11px] ring-1 transition" :class="editor.preset === name ? 'ring-primary-500 bg-white/10' : 'ring-white/10 hover:bg-white/5'">
                        <img :src="editorTab === 'filters' ? presetThumb(name) : ''" alt="" class="aspect-square w-full rounded-md object-cover" />
                        <span x-text="@js(trans('media-library::media-library.editor.presets'))[name] || name"></span>
                    </button>
                </template>
            </div>

            {{-- Annotate --}}
            <div x-show="editorTab === 'annotate'" class="space-y-4">
                <div class="grid grid-cols-4 gap-1.5">
                    @foreach (['select' => 'heroicon-m-cursor-arrow-rays', 'text' => 'heroicon-m-language', 'rect' => 'heroicon-m-stop', 'ellipse' => 'heroicon-m-ellipsis-horizontal-circle', 'line' => 'heroicon-m-minus', 'arrow' => 'heroicon-m-arrow-up-right', 'pen' => 'heroicon-m-pencil'] as $tool => $icon)
                        <button type="button" x-on:click="editor.tool = '{{ $tool }}'" :class="editor.tool === '{{ $tool }}' ? 'bg-primary-600 ring-primary-600' : 'ring-white/15 hover:bg-white/10'" class="flex flex-col items-center gap-1 rounded-lg py-2 text-[10px] ring-1 transition" title="{{ $t('editor.tools.'.$tool) }}">
                            <x-filament::icon :icon="$icon" class="size-4" />{{ $t('editor.tools.'.$tool) }}
                        </button>
                    @endforeach
                </div>
                <div x-show="editor.tool === 'text'" class="space-y-2">
                    <input x-model="editor.text" placeholder="{{ $t('editor.text_placeholder') }}" class="block w-full rounded-lg border-0 bg-white/10 text-sm text-white ring-1 ring-white/15 placeholder:text-gray-500" />
                    <p class="text-[11px] text-gray-400">{{ $t('editor.text_hint') }}</p>
                    <div class="grid grid-cols-2 gap-2">
                        <select x-model="editor.font" class="rounded-lg border-0 bg-white/10 py-1 text-xs ring-1 ring-white/15">
                            @foreach ($editorConfig['fonts'] as $font)
                                <option value="{{ $font }}" class="text-gray-900" style="font-family: {{ $font }}">{{ $font }}</option>
                            @endforeach
                        </select>
                        <label class="flex items-center gap-2 text-xs"><input type="checkbox" class="rounded" x-model="editor.textBackground" /> {{ $t('editor.text_background') }}</label>
                    </div>
                    <label class="block text-xs">{{ $t('editor.font_size') }} <span dir="ltr" x-text="editor.fontSize"></span>
                        <input type="range" min="12" max="200" x-model.number="editor.fontSize" class="w-full accent-primary-500" />
                    </label>
                </div>
                <div class="flex items-center gap-3 text-xs">
                    <label class="flex items-center gap-2">{{ $t('editor.color') }} <input type="color" x-model="editor.color" x-on:change="updateSelected('color', editor.color)" class="h-7 w-10 rounded border-0 bg-transparent" /></label>
                    <label class="flex items-center gap-2" x-show="['rect', 'ellipse'].includes(editor.tool)"><input type="checkbox" class="rounded" x-model="editor.fill" /> {{ $t('editor.fill') }}</label>
                </div>
                <label class="block text-xs" x-show="! ['text', 'select'].includes(editor.tool)">{{ $t('editor.stroke') }} <span dir="ltr" x-text="editor.strokeWidth"></span>
                    <input type="range" min="1" max="40" x-model.number="editor.strokeWidth" class="w-full accent-primary-500" />
                </label>
                <template x-if="editor.selected !== null">
                    <div class="space-y-2 rounded-lg bg-white/5 p-2 text-xs">
                        <template x-if="editor.annotations[editor.selected]?.type === 'text'">
                            <input :value="editor.annotations[editor.selected].text" x-on:change="updateSelected('text', $event.target.value)" class="block w-full rounded-lg border-0 bg-white/10 text-sm ring-1 ring-white/15" />
                        </template>
                        <button type="button" x-on:click="deleteSelected()" class="inline-flex items-center gap-1 text-danger-400 hover:text-danger-300"><x-filament::icon icon="heroicon-m-trash" class="size-3.5" /> {{ $t('editor.delete_shape') }}</button>
                    </div>
                </template>
                <p class="text-[11px] text-gray-400">{{ $t('editor.annotate_hint') }}</p>
            </div>

            {{-- Watermark --}}
            <div x-show="editorTab === 'watermark'" class="space-y-4 text-xs">
                <label class="flex items-center justify-between"><span class="text-sm">{{ $t('editor.watermark_on') }}</span><input type="checkbox" class="rounded" :checked="editor.watermark.enabled" x-on:change="setWatermark('enabled', $event.target.checked)" /></label>
                <div x-show="editor.watermark.enabled" class="space-y-4">
                    <div class="flex gap-1.5">
                        @if ($editorConfig['watermarks'] !== [])
                            <button type="button" x-on:click="setWatermark('type', 'image')" :class="editor.watermark.type === 'image' ? {!! $on !!} : {!! $off !!}" class="{{ $btn }}">{{ $t('editor.watermark_image') }}</button>
                        @endif
                        <button type="button" x-on:click="setWatermark('type', 'text')" :class="editor.watermark.type === 'text' ? {!! $on !!} : {!! $off !!}" class="{{ $btn }}">{{ $t('editor.watermark_text') }}</button>
                    </div>
                    <div x-show="editor.watermark.type === 'image'" class="grid grid-cols-3 gap-2">
                        @foreach ($editorConfig['watermarks'] as $logo)
                            <button type="button" x-on:click="setWatermark('src', @js($logo['url']))" :class="editor.watermark.src === @js($logo['url']) ? 'ring-primary-500' : 'ring-white/10'" class="rounded-lg bg-[repeating-conic-gradient(#374151_0_25%,#1f2937_0_50%)] bg-size-[10px_10px] p-2 ring-2" title="{{ $logo['label'] }}">
                                <img src="{{ $logo['url'] }}" alt="{{ $logo['label'] }}" class="mx-auto h-8 object-contain" />
                            </button>
                        @endforeach
                    </div>
                    <div x-show="editor.watermark.type === 'text'" class="space-y-2">
                        <input :value="editor.watermark.text" x-on:input="setWatermark('text', $event.target.value)" class="block w-full rounded-lg border-0 bg-white/10 text-sm ring-1 ring-white/15" />
                        <div class="flex items-center gap-2">
                            <select :value="editor.watermark.font" x-on:change="setWatermark('font', $event.target.value)" class="flex-1 rounded-lg border-0 bg-white/10 py-1 text-xs ring-1 ring-white/15">
                                @foreach ($editorConfig['fonts'] as $font)
                                    <option value="{{ $font }}" class="text-gray-900">{{ $font }}</option>
                                @endforeach
                            </select>
                            <input type="color" :value="editor.watermark.color" x-on:input="setWatermark('color', $event.target.value)" class="h-7 w-10 rounded border-0 bg-transparent" />
                        </div>
                    </div>
                    <div>
                        <p class="mb-1.5">{{ $t('editor.position') }}</p>
                        <div class="grid w-28 grid-cols-3 gap-1">
                            @foreach (['top-left', 'top', 'top-right', 'left', 'center', 'right', 'bottom-left', 'bottom', 'bottom-right'] as $pos)
                                <button type="button" x-on:click="setWatermark('position', '{{ $pos }}'); setWatermark('tile', false)" :class="! editor.watermark.tile && editor.watermark.position === '{{ $pos }}' ? 'bg-primary-600' : 'bg-white/10 hover:bg-white/20'" class="aspect-square rounded" aria-label="{{ $pos }}"></button>
                            @endforeach
                        </div>
                        <label class="mt-2 flex items-center gap-2"><input type="checkbox" class="rounded" :checked="editor.watermark.tile" x-on:change="setWatermark('tile', $event.target.checked)" /> {{ $t('editor.tile') }}</label>
                    </div>
                    @foreach (['size' => [3, 80], 'opacity' => [5, 100], 'margin' => [0, 20]] as $key => [$min, $max])
                        <label class="block">{{ $t('editor.wm_'.$key) }} <span dir="ltr" x-text="editor.watermark.{{ $key }} + '%'"></span>
                            <input type="range" min="{{ $min }}" max="{{ $max }}" :value="editor.watermark.{{ $key }}" x-on:input="setWatermark('{{ $key }}', Number($event.target.value))" class="w-full accent-primary-500" />
                        </label>
                    @endforeach
                </div>
            </div>

            {{-- Resize --}}
            <div x-show="editorTab === 'resize'" class="space-y-3 text-xs">
                <p class="text-gray-400">{{ $t('editor.resize_hint') }}</p>
                <div class="flex items-end gap-2">
                    <label class="flex-1 space-y-1"><span>{{ $t('editor.width') }}</span>
                        <input type="number" min="1" max="10000" :value="editor.resize.width" :placeholder="cropPixels()[0]" x-on:change="setResize('width', $event.target.value)" class="block w-full rounded-lg border-0 bg-white/10 text-sm ring-1 ring-white/15" dir="ltr" />
                    </label>
                    <button type="button" x-on:click="editor.resize.lock = ! editor.resize.lock" :class="editor.resize.lock ? 'bg-primary-600' : 'bg-white/10'" class="mb-0.5 rounded-lg p-2" title="{{ $t('editor.lock_ratio') }}"><x-filament::icon icon="heroicon-m-link" class="size-4" /></button>
                    <label class="flex-1 space-y-1"><span>{{ $t('editor.height') }}</span>
                        <input type="number" min="1" max="10000" :value="editor.resize.height" :placeholder="cropPixels()[1]" x-on:change="setResize('height', $event.target.value)" class="block w-full rounded-lg border-0 bg-white/10 text-sm ring-1 ring-white/15" dir="ltr" />
                    </label>
                </div>
                <button type="button" x-on:click="before(); editor.resize = { width: null, height: null, lock: true }" class="text-gray-400 underline-offset-4 hover:underline">{{ $t('editor.original_size') }}</button>
            </div>

            {{-- Curations --}}
            @if ($editorConfig['curations'] !== [])
                <div x-show="editorTab === 'curations'" class="space-y-3 text-xs">
                    <p class="text-gray-400">{{ $t('curations.hint') }}</p>
                    @foreach ($editorConfig['curations'] as $preset)
                        <button type="button" x-on:click="startCuration(@js($preset))" :class="editor.curation === @js($preset['name']) ? 'ring-primary-500 bg-white/10' : 'ring-white/10 hover:bg-white/5'" class="flex w-full items-center justify-between rounded-lg px-3 py-2 ring-1">
                            <span>{{ $preset['label'] }}</span>
                            <span class="ltr text-gray-400" dir="ltr">{{ $preset['width'] }}×{{ $preset['height'] }}</span>
                        </button>
                    @endforeach
                    <x-filament::button class="w-full" icon="heroicon-m-check" x-show="editor.curation" x-on:click="saveCuration()" x-bind:disabled="editor.saving">{{ $t('curations.save') }}</x-filament::button>
                </div>
            @endif

            <div class="space-y-2 border-t border-white/10 pt-4">
                <button type="button" x-on:click="resetEditor()" class="w-full rounded-lg py-2 text-xs ring-1 ring-white/15 transition hover:bg-white/10">{{ $t('editor.reset') }}</button>
                <p class="text-[11px] leading-5 text-gray-400">{{ $t('editor.replace_hint') }}</p>
            </div>
        </div>
    </div>
</div>
