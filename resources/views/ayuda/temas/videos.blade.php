@use('App\Support\Ayuda\Videos')
@php
    // Solo los videos de temas que el lector tiene (Videos::visibles). Lo que el reproductor necesita de cada uno,
    // para abrirlo en el diálogo sin recargar la página.
    $lista = array_values(array_map(fn (array $video) => [
        'id' => $video['id'],
        'titulo' => $video['titulo'],
        'descripcion' => $video['descripcion'],
        'mp4' => $video['mp4'],
        'portada' => $video['portada'],
    ], Videos::visibles(auth()->user())));
@endphp
<p>Cada video dura alrededor de un minuto y muestra la pantalla real, con voz y subtítulos. Empieza por los tres primeros, en orden: con ellos ya puedes vender el mismo día.</p>

{{-- Tarjetas pequeñas como en la portada del manual; al pulsar una, el video se abre en grande en un diálogo.
     Un enlace con #video-{id} (desde la portada) abre ese video directamente. --}}
<div x-data="{
        lista: @js($lista),
        actual: null,
        abrir(id) {
            this.actual = this.lista.find(video => video.id === id) ?? null;
            if (! this.actual) return;
            history.replaceState(null, '', '#video-' + id);
            this.$refs.dialogo.showModal();
            this.$nextTick(() => this.$refs.reproductor.play().catch(() => {}));
        },
        cerrar() {
            this.$refs.reproductor.pause();
            history.replaceState(null, '', location.pathname);
        },
    }" x-init="location.hash.startsWith('#video-') && abrir(location.hash.slice(7))" @hashchange.window="location.hash.startsWith('#video-') && abrir(location.hash.slice(7))">
    @foreach (Videos::agrupados(auth()->user(), filtrar: true) as $grupo => $videos)
        <h2>{{ __($grupo) }}</h2>
        <div class="ayuda-videos-mini ayuda-videos-lista">
            @foreach ($videos as $video)
                <article class="ayuda-video-mini" id="video-{{ $video['id'] }}" data-test="ayuda-video-tarjeta">
                    <button type="button" class="ayuda-video-mini-abrir" @click="abrir(@js($video['id']))" aria-haspopup="dialog">
                        <span class="ayuda-video-mini-portada">
                            @if ($video['portada'])<img src="{{ $video['portada'] }}" alt="" loading="lazy">@endif
                            <span class="ayuda-video-mini-play"><x-icon name="play" /></span>
                            <small>{{ Videos::duracion($video['segundos']) }}</small>
                        </span>
                        <b>{{ $loop->iteration }}. {{ $video['titulo'] }}</b>
                    </button>
                    <span>{{ $video['descripcion'] }}</span>
                    @if ($video['tema'])
                        <span class="ayuda-video-mini-tema"><x-ayuda.enlace :tema="$video['tema']">{{ __('Leer el tema paso a paso') }}</x-ayuda.enlace></span>
                    @endif
                </article>
            @endforeach
        </div>
    @endforeach

    <dialog class="ayuda-video-dialogo" x-ref="dialogo" @close="cerrar()" @click.self="$el.close()" aria-labelledby="ayuda-video-dialogo-titulo" data-test="ayuda-video-dialogo">
        <div class="ayuda-video-dialogo-cuerpo">
            <header>
                <b id="ayuda-video-dialogo-titulo" x-text="actual?.titulo"></b>
                <button type="button" class="btn ghost sm" @click="$refs.dialogo.close()" aria-label="{{ __('Cerrar') }}"><x-icon name="x" size="sm" /></button>
            </header>
            <div class="ayuda-video-marco">
                <video x-ref="reproductor" controls playsinline preload="none" :src="actual?.mp4" :poster="actual?.portada" :aria-label="actual?.titulo"></video>
            </div>
            <p x-text="actual?.descripcion"></p>
        </div>
    </dialog>
</div>
