{{-- Botón «Compras a Cyclone» / «Ventas a distribuidoras» en el encabezado de Compras y de Pedidos. Sin lado, nada. --}}
@php($accesoListas = \App\Domain\ListasCompartidas\Listas::acceso(auth()->user()))
@if ($accesoListas)
    <a class="btn soft" href="{{ route('listas-compartidas.index') }}" data-acceso-listas>
        <x-icon name="send" /> {{ $accesoListas['titulo'] }}@if ($accesoListas['pendientes'] > 0) <span class="badge warning" style="margin-left:4px">{{ $accesoListas['pendientes'] }}</span>@endif
    </a>
@endif
