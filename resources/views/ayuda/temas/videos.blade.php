@use('App\Support\Ayuda\Videos')
<p>Cada video dura alrededor de un minuto y muestra la pantalla real, con voz y subtítulos. Empieza por los tres primeros, en orden: con ellos ya puedes vender el mismo día.</p>

@foreach (Videos::agrupados() as $grupo => $videos)
    <h2>{{ __($grupo) }}</h2>
    <div class="ayuda-videos">
        @foreach ($videos as $video)
            <article class="ayuda-video-tarjeta" id="video-{{ $video['id'] }}" data-test="ayuda-video-tarjeta">
                <x-ayuda.video :id="$video['id']" :leyenda="false" />
                <div class="ayuda-video-texto">
                    <h3><span class="ayuda-video-numero">{{ $loop->iteration }}</span> {{ $video['titulo'] }} <small>{{ Videos::duracion($video['segundos']) }}</small></h3>
                    <p>{{ $video['descripcion'] }}</p>
                    @if ($video['tema'])
                        <x-ayuda.enlace :tema="$video['tema']">{{ __('Leer el tema paso a paso') }}</x-ayuda.enlace>
                    @endif
                </div>
            </article>
        @endforeach
    </div>
@endforeach
