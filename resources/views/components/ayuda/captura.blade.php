@props(['id', 'alt', 'pie' => null])
{{-- Captura de pantalla del manual, dentro de un marco de ventana con la etiqueta «Captura de ejemplo». Los archivos los genera `npm run manual:capturas` (scripts/manual) con datos de
     demostración: public/manual/capturas/{id}-oscuro.png y {id}-claro.png. Se muestra la del tema activo; con un clic se
     amplía. Mientras no exista, solo en local se ve un aviso para generarla. --}}
@php
    $versiones = [];
    foreach (['oscuro', 'claro'] as $tema) {
        $ruta = "manual/capturas/{$id}-{$tema}.png";
        if (is_file(public_path($ruta))) {
            $medidas = @getimagesize(public_path($ruta)) ?: [null, null];
            $versiones[$tema] = ['src' => asset($ruta).'?v='.filemtime(public_path($ruta)), 'ancho' => $medidas[0], 'alto' => $medidas[1]];
        }
    }
    // Con las dos versiones cada una se ve en su tema; con una sola, se ve siempre.
    $clase = fn (string $tema): string => count($versiones) === 2 ? 'solo-'.$tema : '';
@endphp
@if ($versiones !== [])
    <figure {{ $attributes->class('ayuda-captura') }} x-data="{ ampliada: false }" data-captura="{{ $id }}">
        <button type="button" class="ayuda-captura-marco" @click="ampliada = true" aria-label="{{ __('Ampliar captura: :texto', ['texto' => $alt]) }}">
            {{-- Marco de ventana: deja claro que es una imagen de ejemplo y no la pantalla real. --}}
            <span class="ayuda-ventana" aria-hidden="true">
                <span class="ayuda-ventana-puntos"><i></i><i></i><i></i></span>
                <span class="ayuda-ventana-titulo">{{ $alt }}</span>
                <span class="ayuda-ventana-etiqueta">{{ __('Captura de ejemplo') }}</span>
            </span>
            @foreach ($versiones as $tema => $imagen)
                <img class="{{ $clase($tema) }}" src="{{ $imagen['src'] }}" alt="{{ $alt }}" width="{{ $imagen['ancho'] }}" height="{{ $imagen['alto'] }}" loading="lazy" decoding="async">
            @endforeach
            <span class="ayuda-captura-zoom"><x-icon name="maximize" size="sm" /></span>
        </button>
        @if ($pie)<figcaption>{{ $pie }}</figcaption>@endif
        <template x-teleport="body">
            <div class="ayuda-lightbox" x-show="ampliada" x-cloak x-transition.opacity @click="ampliada = false" @keydown.escape.window="ampliada = false" role="dialog" aria-label="{{ $alt }}">
                @foreach ($versiones as $tema => $imagen)
                    <img class="{{ $clase($tema) }}" src="{{ $imagen['src'] }}" alt="{{ $alt }}">
                @endforeach
                <button type="button" class="top-icon ayuda-lightbox-cerrar" aria-label="{{ __('Cerrar') }}"><x-icon name="x" /></button>
            </div>
        </template>
    </figure>
@elseif (app()->isLocal())
    <figure class="ayuda-captura ayuda-captura-pendiente" data-captura="{{ $id }}">
        <div><x-icon name="image" /><b>{{ __('Captura pendiente') }}</b><code>{{ $id }}</code><small>npm run manual:capturas</small></div>
        @if ($pie)<figcaption>{{ $pie }}</figcaption>@endif
    </figure>
@endif
