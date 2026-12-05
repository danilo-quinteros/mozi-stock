<x-layouts::ayuda :grupos="$grupos">
    <header class="ayuda-portada">
        <h1>{{ __('¿En qué te ayudamos?') }}</h1>
        <p class="ayuda-resumen">{{ __('Cada tema explica para qué sirve una pantalla y los pasos para usarla, con capturas de ejemplo. El índice de la izquierda sigue el mismo orden que el menú del sistema.') }}</p>
        <label class="ayuda-buscar-grande">
            <x-icon name="search" />
            <input class="input" type="search" x-model="buscar" placeholder="{{ __('Ej.: venta a crédito, abono, traspaso, cerrar caja…') }}" aria-label="{{ __('Buscar en el manual') }}">
        </label>
    </header>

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
