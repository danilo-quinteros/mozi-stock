@use('App\Support\Decimal')
{{-- Aviso «Vas a vender sin stock registrado» (POS y Pedidos y ventas). $faltantes: la lista de AvisaSinStock. --}}
<div class="notice caja-alerta sin-stock-aviso" role="alert" data-test="aviso-sin-stock"><x-icon name="status-alert" /><div>
    <b>{{ __('Vas a vender sin stock registrado') }}</b>
    <ul class="sin-stock-lista">
        @foreach ($faltantes as $falta)
            <li wire:key="sin-stock-{{ $falta['id'] }}">
                <b>{{ $falta['nombre'] }}</b>
                <span>{{ __('hay :hay · vendes :vendes · quedará en :quedara', [
                    'hay' => Decimal::formatear($falta['hay']), 'vendes' => Decimal::formatear($falta['vendes']), 'quedara' => Decimal::formatear($falta['quedara']),
                ]) }}</span>
            </li>
        @endforeach
    </ul>
    <p>{{ __('Confirma que tienes el producto en la mano. El stock queda en negativo hasta que se registre la compra o se corrija el conteo.') }}</p>
</div></div>
