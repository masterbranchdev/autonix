{{-- Titular con revelado por máscara, palabra por palabra. [[texto]] marca el fragmento con el color de acento. --}}
@props(['tag' => 'h2', 'text', 'delay' => 0])
@php
    $partes = preg_split('/(\[\[.*?\]\])/u', (string) $text, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
    $i = 0;
@endphp
<{{ $tag }} {{ $attributes->merge(['data-mask' => '']) }} aria-label="{{ preg_replace('/\[\[|\]\]/', '', (string) $text) }}" style="--d: {{ $delay }}ms">
    @foreach ($partes as $parte)
        @php
            $acento = str_starts_with($parte, '[[');
            $limpio = $acento ? substr($parte, 2, -2) : $parte;
        @endphp
        @foreach (preg_split('/\s+/u', trim($limpio), -1, PREG_SPLIT_NO_EMPTY) as $palabra)
            <span class="sx-w{{ $acento ? ' sx-w--acc' : '' }}" aria-hidden="true"><span style="--i: {{ $i++ }}">{{ $palabra }}</span></span>
        @endforeach
    @endforeach
</{{ $tag }}>
