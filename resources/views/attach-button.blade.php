{{--
    "Add images from library" on a configured relation manager. The target is
    encrypted server-side; the library attaches the chosen files itself, then
    this table refreshes.
--}}
<div
    x-data="{ target: @js($target) }"
    x-on:cf-media-attached.window="$event.detail.target === target && $wire.$refresh()"
>
    <x-filament::button
        size="sm"
        icon="heroicon-m-photo"
        x-on:click="window.dispatchEvent(new CustomEvent('cf-media-open', { detail: { target, multiple: true, selected: [] } }))"
    >
        {{ __('media-library::media-library.add_from_library') }}
    </x-filament::button>
</div>
