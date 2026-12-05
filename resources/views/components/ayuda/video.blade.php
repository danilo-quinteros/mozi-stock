@props(['id' => null, 'titulo' => ''])
{{-- Video tutorial del tema (fase 2 del manual). Sin id todavía no hay video y no se muestra nada. --}}
@if ($id)
    <figure {{ $attributes->class('ayuda-video') }}>
        <div class="ayuda-video-marco">
            <iframe src="https://www.youtube-nocookie.com/embed/{{ $id }}?rel=0" title="{{ $titulo }}" loading="lazy"
                allow="accelerometer; encrypted-media; gyroscope; picture-in-picture; fullscreen" allowfullscreen></iframe>
        </div>
        @if ($titulo)<figcaption>{{ $titulo }}</figcaption>@endif
    </figure>
@endif
