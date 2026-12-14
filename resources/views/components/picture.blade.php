@php
    [$width, $height] = $dimensions();
    $placeholderUrl = $placeholderUrl();
    $resolvedAlt = $alt ?? $altText();
@endphp
@if ($figure) <figure {{ $attributes->only('class') }}> @endif
<picture>
    @foreach ($sources() as $type => $set)
        <source type="{{ $type }}" srcset="{{ $set }}" sizes="{{ $sizes }}" />
    @endforeach
    <img
        src="{{ $src() }}"
        alt="{{ $resolvedAlt }}"
        @if ($width) width="{{ $width }}" @endif
        @if ($height) height="{{ $height }}" @endif
        @if ($lazy) loading="lazy" decoding="async" @else fetchpriority="high" @endif
        @if ($placeholderUrl) style="background: url('{{ $placeholderUrl }}') center / cover no-repeat" onload="this.style.background=''" @endif
        {{ $figure ? $attributes->except('class') : $attributes }}
    />
</picture>
@if ($figure)
    @if ($caption()) <figcaption>{{ $caption() }}</figcaption> @endif
</figure>
@endif
