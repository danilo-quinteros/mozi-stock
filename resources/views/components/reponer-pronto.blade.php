@use('App\Support\Decimal')
@use('App\Domain\Catalogo\Consultas\ListadoProductos')
{{-- Tarjeta «Reponer pronto» del Resumen: lo más urgente de una clase (productos o materias primas). El administrador de
     una empresa con producción ve dos, y $subtitulo las distingue. $enlace: null si no hay más que ver. --}}
@props(['id', 'filas', 'enlace' => null, 'subtitulo' => null, 'conSucursal' => false, 'icono' => 'box', 'vacio'])
<section {{ $attributes->class(['card', 'card-pad', 'inicio-lista']) }} aria-labelledby="{{ $id }}">
    <div class="card-head">
        <div>
            <div class="heading" id="{{ $id }}"><span class="heading-icon"><x-icon :name="$icono" /></span>{{ __('Reponer pronto') }}</div>
            @if ($subtitulo)<p class="subtle inicio-sub">{{ $subtitulo }}</p>@endif
        </div>
        @if ($enlace)<a class="link small" href="{{ $enlace }}">{{ __('Ver todo') }} <x-icon name="arrow" size="sm" /></a>@endif
    </div>
    @forelse ($filas as $producto)
        @php($alerta = ListadoProductos::alerta((string) $producto->stock, (string) $producto->minimo))
        <div class="list-line">
            <span class="grow"><b class="inicio-nombre">{{ $producto->nombre }}</b><small>{{ __('Mínimo :minimo', ['minimo' => Decimal::formatear((string) $producto->minimo)]) }}@if ($conSucursal) · {{ $producto->sucursal }}@endif</small></span>
            <span class="badge {{ $alerta === 'sin_stock' ? 'danger' : 'warning' }}">{{ $alerta === 'sin_stock' ? __('Sin stock') : __('Quedan :cantidad', ['cantidad' => Decimal::formatear((string) $producto->stock).' '.$producto->abreviatura]) }}</span>
        </div>
    @empty
        <div class="inicio-ok"><x-icon name="check" /><div><b>{{ __('Todo en orden') }}</b><p>{{ $vacio }}</p></div></div>
    @endforelse
</section>
