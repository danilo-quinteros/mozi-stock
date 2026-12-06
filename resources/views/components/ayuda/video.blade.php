@props(['id', 'leyenda' => true])
{{-- Video del manual (fase 2), generado con `npm run manual:videos` en public/manual/videos. Los subtítulos ya van
     grabados en la imagen, así que se ven también al compartir el archivo. Mientras el video no exista, solo en local
     se ve un aviso para generarlo. Con :leyenda="false" no lleva el pie (la página Videos pone título y descripción). --}}
@php($video = \App\Support\Ayuda\Videos::video($id))
@if ($video)
    <figure {{ $attributes->class('ayuda-video') }} data-video="{{ $id }}">
        <div class="ayuda-video-marco">
            <video controls preload="none" playsinline @if ($video['portada']) poster="{{ $video['portada'] }}" @endif aria-label="{{ $video['titulo'] }}">
                <source src="{{ $video['mp4'] }}" type="video/mp4">
            </video>
        </div>
        @if ($leyenda)
            <figcaption><x-icon name="play" size="sm" /> <b>{{ __('Video') }}: {{ $video['titulo'] }}</b> · {{ \App\Support\Ayuda\Videos::duracion($video['segundos']) }}</figcaption>
        @endif
    </figure>
@elseif (app()->isLocal())
    <figure class="ayuda-captura ayuda-captura-pendiente" data-video="{{ $id }}">
        <div><x-icon name="image" /><b>{{ __('Video pendiente') }}</b><code>{{ $id }}</code><small>npm run manual:videos</small></div>
    </figure>
@endif
