@props(['grupos' => [], 'actual' => null, 'title' => 'Centro de ayuda'])
{{-- Centro de ayuda. A propósito NO usa el marco del sistema (menú con tarjetas, píldora de caja, selector de empresa):
     tiene barra propia con «Volver al sistema», un índice de texto con los mismos grupos que el menú y una columna de
     lectura, para que el cliente no confunda el manual con la aplicación. El buscador filtra el índice y la portada
     sin ir al servidor. --}}
<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="dark" class="dark">
<head>@include('partials.head', ['title' => $title === 'Centro de ayuda' ? 'Centro de ayuda' : $title.' · Ayuda'])</head>
<body class="ayuda">
<a href="#contenido" class="btn primary skip-link">{{ __('Saltar al contenido') }}</a>
<div class="ayuda-pagina" x-data="{
        indiceAbierto: false,
        buscar: '',
        normal(texto) { return texto.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase(); },
        coincide(texto) {
            const palabras = this.normal(this.buscar).split(/\s+/).filter(Boolean);
            const destino = this.normal(texto);
            return palabras.every(palabra => destino.includes(palabra));
        },
    }"
    @keydown.escape.window="indiceAbierto = false">
    <header class="ayuda-barra">
        <button type="button" class="top-icon ayuda-barra-menu" aria-label="{{ __('Temas del manual') }}" aria-controls="ayuda-indice" :aria-expanded="indiceAbierto" @click="indiceAbierto = !indiceAbierto"><x-icon name="menu" /></button>
        <a class="ayuda-marca" href="{{ route('ayuda') }}">
            <span class="ayuda-marca-icono"><x-icon name="book" /></span>
            <span class="ayuda-marca-texto"><b>{{ __('Centro de ayuda') }}</b><small>{{ __('Manual de MoziStock') }}</small></span>
        </a>
        <label class="ayuda-barra-buscar">
            <x-icon name="search" size="sm" />
            <input class="input" type="search" x-model="buscar" placeholder="{{ __('Buscar en el manual…') }}" aria-label="{{ __('Buscar en el manual') }}" data-test="ayuda-buscar"
                @if ($actual !== null) @input="if (window.matchMedia('(max-width: 900px)').matches) indiceAbierto = buscar !== ''" @endif>
        </label>
        <div class="ayuda-barra-acciones">
            <button type="button" class="top-icon theme-toggle" data-theme-toggle data-label-light="{{ __('Modo claro') }}" data-label-dark="{{ __('Modo oscuro') }}" aria-label="{{ __('Cambiar modo claro u oscuro') }}"><x-icon name="sun" /><span>{{ __('Cambiar tema') }}</span></button>
            {{-- El manual es público: con sesión, «Volver al sistema»; sin sesión, «Iniciar sesión». --}}
            @auth
                <a class="btn soft ayuda-volver" href="{{ route('dashboard') }}" data-test="ayuda-volver"><x-icon name="arrow-left" size="sm" /> <span>{{ __('Volver al sistema') }}</span></a>
            @else
                <a class="btn soft ayuda-volver" href="{{ route('login') }}" data-test="ayuda-entrar"><x-icon name="user" size="sm" /> <span>{{ __('Iniciar sesión') }}</span></a>
            @endauth
        </div>
    </header>

    <div class="ayuda-marco">
        <div class="ayuda-velo" x-cloak x-show="indiceAbierto" x-transition.opacity @click="indiceAbierto = false"></div>
        <aside class="ayuda-indice" id="ayuda-indice" :class="{ abierto: indiceAbierto }">
            <nav aria-label="{{ __('Temas del manual') }}">
                <a class="ayuda-indice-inicio {{ $actual === null ? 'activo' : '' }}" href="{{ route('ayuda') }}" x-show="buscar === ''" @if ($actual === null) aria-current="page" @endif><x-icon name="book" size="sm" /> {{ __('Inicio del manual') }}</a>
                @foreach ($grupos as $grupo => $temas)
                    @php($textos = array_map(fn (array $tema): string => $tema['titulo'].' '.$tema['resumen'].' '.$tema['palabras'].' '.$grupo, $temas))
                    <section class="ayuda-indice-grupo" x-show="buscar === '' || @js($textos).some(texto => coincide(texto))">
                        <h2><x-icon :name="\App\Support\Ayuda\Manual::GRUPOS[$grupo]" size="sm" /> {{ $grupo }}</h2>
                        <ul>
                            @foreach ($temas as $indice => $tema)
                                @php($activo = $tema['slug'] === $actual)
                                <li x-show="coincide(@js($textos[$indice]))"><a class="{{ $activo ? 'activo' : '' }}" href="{{ route('ayuda.tema', $tema['slug']) }}" @if ($activo) aria-current="page" @endif>{{ $tema['titulo'] }}</a></li>
                            @endforeach
                        </ul>
                    </section>
                @endforeach
                <p class="ayuda-sin-resultados" x-cloak x-show="buscar !== '' && ! @js(collect($grupos)->flatMap(fn ($temas, $grupo) => array_map(fn ($tema) => $tema['titulo'].' '.$tema['resumen'].' '.$tema['palabras'].' '.$grupo, $temas))->values()).some(texto => coincide(texto))">{{ __('Ningún tema coincide. Prueba con otra palabra.') }}</p>
            </nav>
        </aside>
        <main class="ayuda-principal" id="contenido" tabindex="-1">{{ $slot }}</main>
    </div>
</div>
@livewireScripts
</body>
</html>
