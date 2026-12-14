{{-- Opens the library to browse and manage files (no route: a modal). --}}
<x-filament::icon-button
    icon="heroicon-o-photo"
    color="gray"
    size="lg"
    :label="__('media-library::media-library.open_library')"
    :tooltip="__('media-library::media-library.open_library')"
    x-data
    x-on:click="window.dispatchEvent(new CustomEvent('cf-media-browse'))"
/>
