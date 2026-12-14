@php
    [$width, $height] = $dimensions();
    $placeholderUrl = $placeholderUrl();
    $srcset = $srcset();
    $resolvedAlt = $alt ?? $altText();
@endphp
@if ($figure) <figure {{ $attributes->only('class') }}> @endif
<img
    src="{{ $src() }}"
    @if ($srcset) srcset="{{ $srcset }}" sizes="{{ $sizes }}" @endif
    alt="{{ $resolvedAlt }}"
    @if ($width) width="{{ $width }}" @endif
    @if ($height) height="{{ $height }}" @endif
    @if ($lazy) loading="lazy" decoding="async" @else fetchpriority="high" @endif
    @if ($placeholderUrl) style="background: url('{{ $placeholderUrl }}') center / cover no-repeat" onload="this.style.background=''" @endif
    {{ $figure ? $attributes->except('class') : $attributes }}
/>
@if ($figure)
    @if ($caption()) <figcaption>{{ $caption() }}</figcaption> @endif
</figure>
@endif
