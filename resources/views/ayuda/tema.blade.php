<x-layouts::ayuda :grupos="$grupos" :actual="$tema['slug']" :title="$tema['titulo']">
    {{-- «En esta página» se arma en el navegador con los títulos h2 del tema: no hay que mantener un índice a mano. --}}
    <div class="ayuda-tema" x-data="{
            secciones: [],
            activa: null,
            init() {
                const titulos = [...this.$refs.cuerpo.querySelectorAll(':scope > h2')];
                titulos.forEach((h2, i) => { h2.id ||= this.normal(h2.textContent).replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '') || 'seccion-' + i; });
                this.secciones = titulos.map(h2 => ({ id: h2.id, texto: h2.textContent.trim() }));
                const observador = new IntersectionObserver(entradas => {
                    entradas.forEach(e => { if (e.isIntersecting) this.activa = e.target.id; });
                }, { rootMargin: '0px 0px -70% 0px' });
                titulos.forEach(h2 => observador.observe(h2));
            },
        }">
        <article class="ayuda-articulo">
            <header class="ayuda-encabezado">
                <div class="ayuda-encabezado-grupo">{{ $tema['grupo'] }}</div>
                <h1>{{ $tema['titulo'] }}</h1>
                <p class="ayuda-resumen">{{ $tema['resumen'] }}</p>
                @if ($abrir)
                    <a class="btn soft ayuda-abrir" href="{{ $abrir }}" target="_blank" rel="noopener"><x-icon name="arrow" size="sm" /> {{ __('Abrir esta pantalla') }}</a>
                @endif
            </header>

            <div class="ayuda-cuerpo" x-ref="cuerpo">
                @include($vista)
            </div>

            <nav class="ayuda-paginas" aria-label="{{ __('Más temas') }}">
                @if ($anterior)
                    <a href="{{ route('ayuda.tema', $anterior['slug']) }}"><small><x-icon name="arrow-left" size="sm" /> {{ __('Anterior') }}</small><b>{{ $anterior['titulo'] }}</b></a>
                @else
                    <span></span>
                @endif
                @if ($siguiente)
                    <a class="ayuda-siguiente" href="{{ route('ayuda.tema', $siguiente['slug']) }}"><small>{{ __('Siguiente') }} <x-icon name="arrow" size="sm" /></small><b>{{ $siguiente['titulo'] }}</b></a>
                @endif
            </nav>
        </article>

        <aside class="ayuda-en-pagina" x-cloak x-show="secciones.length > 1" aria-labelledby="en-esta-pagina">
            <div class="ayuda-en-pagina-fijo">
                <h2 id="en-esta-pagina">{{ __('En esta página') }}</h2>
                <ul>
                    <template x-for="seccion in secciones" :key="seccion.id">
                        <li><a :href="'#' + seccion.id" :class="{ activo: activa === seccion.id }" x-text="seccion.texto"></a></li>
                    </template>
                </ul>
            </div>
        </aside>
    </div>
</x-layouts::ayuda>
