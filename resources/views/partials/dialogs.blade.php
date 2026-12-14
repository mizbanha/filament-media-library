{{-- Folder access --}}
@if ($folderAccess)
    <div x-show="access.open" x-cloak x-transition.opacity class="fixed inset-0 z-[70] grid place-items-center bg-gray-950/50 p-4" x-on:click.self="access.open = false">
        <div class="w-full max-w-lg space-y-4 rounded-2xl bg-white p-5 shadow-2xl ring-1 ring-gray-950/10 dark:bg-gray-800 dark:ring-white/10" role="dialog" aria-modal="true">
            <div>
                <h3 class="font-semibold">{{ $t('access.title') }} — <span x-text="access.name"></span></h3>
                <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">{{ $t('access.hint') }}</p>
            </div>
            <div class="grid gap-2 text-sm">
                @foreach (['inherit', 'public', 'members', 'private', 'password'] as $v)
                    <label class="flex cursor-pointer items-start gap-3 rounded-xl p-2.5 ring-1 transition" :class="access.visibility === '{{ $v }}' ? 'ring-primary-500 bg-primary-50/60 dark:bg-primary-500/10' : 'ring-gray-950/10 dark:ring-white/10'">
                        <input type="radio" value="{{ $v }}" x-model="access.visibility" class="mt-1 text-primary-600" />
                        <span>
                            <span class="block font-medium">{{ $t('access.levels.'.$v) }}</span>
                            <span class="text-xs text-gray-500 dark:text-gray-400">{{ $t('access.levels.'.$v.'_hint') }}</span>
                        </span>
                    </label>
                @endforeach
            </div>

            <div x-show="access.visibility === 'password'">
                <x-filament::input.wrapper>
                    <x-filament::input type="password" x-model="access.password" x-bind:placeholder="access.hasPassword ? {{ \Illuminate\Support\Js::from($t('access.password_keep')) }} : {{ \Illuminate\Support\Js::from($t('access.password')) }}" autocomplete="new-password" />
                </x-filament::input.wrapper>
            </div>

            <div x-show="access.visibility === 'members'" class="space-y-2">
                <template x-for="(member, i) in access.members" :key="i">
                    <div class="flex items-center gap-2">
                        <select x-model="member.user_id" class="min-w-0 flex-1 rounded-lg border-0 bg-gray-50 py-1.5 text-sm ring-1 ring-gray-950/10 dark:bg-white/5 dark:ring-white/10">
                            <option value="">{{ $t('access.any_user') }}</option>
                            @foreach ($this->assignableUsers as $user)
                                <option value="{{ $user['id'] }}">{{ $user['name'] }}</option>
                            @endforeach
                        </select>
                        <input x-model="member.role" placeholder="{{ $t('access.role') }}" class="w-28 rounded-lg border-0 bg-gray-50 py-1.5 text-sm ring-1 ring-gray-950/10 dark:bg-white/5 dark:ring-white/10" />
                        <select x-model="member.permission" class="rounded-lg border-0 bg-gray-50 py-1.5 text-sm ring-1 ring-gray-950/10 dark:bg-white/5 dark:ring-white/10">
                            @foreach (['view', 'upload', 'manage'] as $p)
                                <option value="{{ $p }}">{{ $t('access.permissions.'.$p) }}</option>
                            @endforeach
                        </select>
                        <x-filament::icon-button size="sm" color="danger" icon="heroicon-m-x-mark" x-on:click="access.members.splice(i, 1)" :label="$t('delete')" />
                    </div>
                </template>
                <x-filament::button size="xs" color="gray" icon="heroicon-m-plus" x-on:click="access.members.push({ user_id: '', role: '', permission: 'view' })">{{ $t('access.add_member') }}</x-filament::button>
            </div>

            <div class="flex justify-end gap-2">
                <x-filament::button color="gray" x-on:click="access.open = false">{{ $t('cancel') }}</x-filament::button>
                <x-filament::button icon="heroicon-m-check" x-on:click="saveAccess()">{{ $t('save') }}</x-filament::button>
            </div>
        </div>
    </div>
@endif

{{-- Upload from a link --}}
<div x-show="urlImport.open" x-cloak x-transition.opacity class="fixed inset-0 z-[70] grid place-items-center bg-gray-950/50 p-4" x-on:click.self="urlImport.open = false">
    <form class="w-full max-w-md space-y-3 rounded-2xl bg-white p-5 shadow-2xl ring-1 ring-gray-950/10 dark:bg-gray-800 dark:ring-white/10" x-on:submit.prevent="submitUrl()">
        <h3 class="font-semibold">{{ $t('remote.title') }}</h3>
        <p class="text-xs text-gray-500 dark:text-gray-400">{{ $t('remote.hint') }}</p>
        <x-filament::input.wrapper>
            <x-filament::input type="url" x-ref="urlInput" x-model="urlImport.url" placeholder="https://" dir="ltr" required />
        </x-filament::input.wrapper>
        <div class="flex justify-end gap-2">
            <x-filament::button color="gray" x-on:click="urlImport.open = false">{{ $t('cancel') }}</x-filament::button>
            <x-filament::button type="submit" icon="heroicon-m-arrow-down-tray" x-bind:disabled="urlImport.busy">
                <span x-show="! urlImport.busy">{{ $t('remote.fetch') }}</span>
                <span x-show="urlImport.busy">{{ $t('status.processing') }}</span>
            </x-filament::button>
        </div>
    </form>
</div>

{{-- Large preview (PDF) --}}
<div x-show="preview.open" x-cloak x-transition.opacity class="fixed inset-0 z-[70] flex flex-col bg-gray-950/95">
    <div class="flex items-center gap-3 px-4 py-3 text-white">
        <p class="min-w-0 flex-1 truncate text-sm font-medium" x-text="preview.name"></p>
        <a :href="preview.url" target="_blank" class="rounded-lg px-2 py-1 text-xs ring-1 ring-white/20 hover:bg-white/10">{{ $t('preview.new_tab') }}</a>
        <button type="button" x-on:click="preview.open = false" class="rounded-lg p-1.5 hover:bg-white/10" aria-label="{{ $t('close') }}"><x-filament::icon icon="heroicon-m-x-mark" class="size-5" /></button>
    </div>
    <template x-if="preview.open && preview.kind === 'pdf'">
        <iframe :src="preview.url + '#view=FitH'" class="min-h-0 flex-1 bg-white" :title="preview.name"></iframe>
    </template>
</div>
