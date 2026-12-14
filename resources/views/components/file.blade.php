@php $kind = $kind(); @endphp
@if ($player && $kind === 'video')
    <video src="{{ $url() }}" @if ($poster()) poster="{{ $poster() }}" @endif controls preload="metadata" {{ $attributes }}>
        @foreach ($captions() as $track)
            <track kind="captions" src="{{ $track['url'] }}" srclang="{{ $track['lang'] }}" label="{{ $track['label'] }}" @if ($track['default']) default @endif />
        @endforeach
    </video>
@elseif ($player && $kind === 'audio')
    <audio src="{{ $url() }}" controls preload="metadata" {{ $attributes }}></audio>
@elseif ($player && $kind === 'pdf')
    <iframe src="{{ $url() }}#view=FitH" title="{{ $name() }}" loading="lazy" {{ $attributes->merge(['style' => 'width:100%;height:600px;border:0']) }}></iframe>
@endif
@if ($player && $transcript && in_array($kind, ['video', 'audio'], true) && ($text = $transcriptText()))
    <details class="media-library-transcript">
        <summary>{{ __('media-library::media-library.fields.transcript') }}</summary>
        <div style="white-space: pre-line">{{ $text }}</div>
    </details>
@endif
@if (! $player || ! in_array($kind, ['video', 'audio', 'pdf'], true))
    <a href="{{ $url() }}" download {{ $attributes }}>
        {{ $slot->isEmpty() ? $name() : $slot }}
        <small dir="ltr">({{ strtoupper((string) $record->extension) }}, {{ $size() }})</small>
    </a>
@endif
