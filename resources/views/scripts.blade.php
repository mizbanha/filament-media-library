{{--
    The library's browser half, inline (the panel has no JS build of its own):
    uploader, editor, manager and the picker field. Rendered once per panel page
    (BODY_END hook) BEFORE the manager component, so every function exists by
    the time Alpine initialises an x-data that calls it.
--}}
<script data-media-library>
@foreach (['uploader', 'editor', 'manager', 'field'] as $part)
{!! file_get_contents(\Mizbanha\FilamentMediaLibrary\MediaLibrary::resourcePath('js/'.$part.'.js')) !!}
@endforeach
</script>
