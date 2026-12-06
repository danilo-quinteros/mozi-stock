<x-layouts::ayuda :grupos="$grupos">
    <header class="ayuda-portada">
        <h1>{{ __('¿En qué te ayudamos?') }}</h1>
        <p class="ayuda-resumen">{{ __('Cada tema explica para qué sirve una pantalla y los pasos para usarla, con capturas de ejemplo. El índice de la izquierda sigue el mismo orden que el menú del sistema.') }}</p>
        <label class="ayuda-buscar-grande">
            <x-icon name="search" />
            <input class="input" type="search" x-model="buscar" placeholder="{{ __('Ej.: venta a crédito, abono, traspaso, cerrar caja…') }}" aria-label="{{ __('Buscar en el manual') }}">
        </label>
    </header>

    {{-- Los videos para empezar a vender (Videos::GRUPOS['inicio']), antes que los temas. --}}
    @php
        $paraEmpezar = array_values(array_filter(\App\Support\Ayuda\Videos::todos(), fn ($video) => $video['grupo'] === 'inicio'));
    @endphp
    @if ($paraEmpezar !== [])
        <section class="ayuda-videos-portada" x-show="buscar === ''" aria-labelledby="videos-portada" data-test="ayuda-videos-portada">
            <div class="ayuda-videos-portada-titulo">
                <h2 id="videos-portada"><x-icon name="play" size="sm" /> {{ __('Empieza a vender hoy') }}</h2>
                <a class="link" href="{{ route('ayuda.tema', 'videos') }}">{{ __('Ver todos los videos') }}</a>
            </div>
            <div class="ayuda-videos-mini">
                @foreach ($paraEmpezar as $video)
                    <a class="ayuda-video-mini" href="{{ route('ayuda.tema', 'videos') }}#video-{{ $video['id'] }}">
                        <span class="ayuda-video-mini-portada">
                            @if ($video['portada'])<img src="{{ $video['portada'] }}" alt="" loading="lazy">@endif
                            <span class="ayuda-video-mini-play"><x-icon name="play" /></span>
                            <small>{{ \App\Support\Ayuda\Videos::duracion($video['segundos']) }}</small>
                        </span>
                        <b>{{ $loop->iteration }}. {{ $video['titulo'] }}</b>
                        <span>{{ $video['descripcion'] }}</span>
                    </a>
                @endforeach
            </div>
        </section>
    @endif

    @php
        $destacados = collect($grupos)->flatten(1)->whereIn('slug', ['primeros-pasos', 'conceptos-clave', 'ventas-a-credito'])->values();
    @endphp
    <section class="ayuda-destacados" x-show="buscar === ''" aria-label="{{ __('Empieza aquí') }}">
        @foreach ($destacados as $tema)
            <a class="ayuda-tarjeta ayuda-destacado" href="{{ route('ayuda.tema', $tema['slug']) }}">
                <span class="ayuda-tarjeta-icono"><x-icon :name="$tema['icono']" /></span>
                <b>{{ $tema['titulo'] }}</b>
                <span>{{ $tema['resumen'] }}</span>
            </a>
        @endforeach
    </section>

    <div class="ayuda-modulos">
        @foreach ($grupos as $grupo => $temas)
            <section class="ayuda-modulo" x-show="buscar === '' || @js(array_map(fn ($t) => $t['titulo'].' '.$t['resumen'].' '.$t['palabras'].' '.$grupo, $temas)).some(texto => coincide(texto))">
                <h2><x-icon :name="\App\Support\Ayuda\Manual::GRUPOS[$grupo]" size="sm" /> {{ $grupo }}</h2>
                <ul>
                    @foreach ($temas as $tema)
                        <li x-show="coincide(@js($tema['titulo'].' '.$tema['resumen'].' '.$tema['palabras'].' '.$grupo))">
                            <a href="{{ route('ayuda.tema', $tema['slug']) }}"><b>{{ $tema['titulo'] }}</b><span>{{ $tema['resumen'] }}</span></a>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endforeach
    </div>
</x-layouts::ayuda>
