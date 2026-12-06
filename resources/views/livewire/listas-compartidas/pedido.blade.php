@use('App\Support\Decimal')
@use('App\Domain\ListasCompartidas\Lineas')
{{-- «Enviar a distribuidora» en el editor de pedidos de Cyclone (ESPECIFICACION_LISTAS_COMPARTIDAS.md § 3.2). $parte: boton o modal. --}}
@if ($parte === 'boton' && $this->puedeEnviarADistribuidora)
    <button class="btn ghost" type="button" wire:click="revisarEnvioDistribuidora" @disabled($filas === []) data-enviar-distribuidora>
        <x-icon name="send" /> {{ __('Enviar a distribuidora') }}
    </button>
@endif

@if ($parte === 'modal' && $enviandoDistribuidora)
    @php($desglose = $this->desgloseDistribuidora)
    <x-modal titulo="Enviar a distribuidora" cerrar="$set('enviandoDistribuidora', false)"
        descripcion="La distribuidora ve la lista y la acepta o la rechaza; no puede cambiarla.">
        <div class="notice" style="margin-bottom:12px" data-aviso-no-venta><x-icon name="shield" /><div>
            <b>{{ __('Esto no es una venta') }}</b>
            <p>{{ __('No se guarda como pedido, no mueve stock ni caja. La lista queda en «Ventas a distribuidoras»: si la distribuidora la acepta, la conviertes en venta.') }}</p>
        </div></div>
        <x-campo etiqueta="Distribuidora" campo="listaDistribuidora">
            <select id="listaDistribuidora" class="select" wire:model="listaDistribuidora">
                <option value="">{{ __('Elige la distribuidora') }}</option>
                @foreach ($this->distribuidorasLista as $id => $nombre)
                    <option value="{{ $id }}">{{ $nombre }}</option>
                @endforeach
            </select>
        </x-campo>
        @if ($desglose['error'] !== null)
            <div class="notice" role="alert"><x-icon name="info" /><div><p>{{ $desglose['error'] }}</p></div></div>
        @elseif ($desglose['lineas'] === [])
            <div class="notice" role="alert"><x-icon name="info" /><div><p>{{ __('Ningún producto de este pedido se puede enviar a una distribuidora.') }}</p></div></div>
        @else
            <div class="table-wrap" style="max-height:300px;margin-top:12px">
                <table>
                    <thead><tr><th>{{ __('Producto') }}</th><th>{{ __('Cantidad') }}</th><th>{{ __('Precio') }}</th><th>{{ __('Subtotal') }}</th></tr></thead>
                    <tbody>
                        @foreach ($desglose['lineas'] as $linea)
                            <tr wire:key="enviar-distribuidora-{{ $linea['clave'] }}">
                                <td>{{ $linea['nombre'] }}</td>
                                <td>{{ Decimal::formatear($linea['cantidad']) }}</td>
                                <td>{{ Decimal::bs($linea['precio']) }}</td>
                                <td>{{ Decimal::bs(Lineas::subtotal($linea['cantidad'], (string) $linea['precio'])) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="subtle" style="margin:10px 0 0"><b>{{ __('Total: :total', ['total' => Decimal::bs($desglose['total'])]) }}</b></p>
            @if ($this->listaSinDescuentoGlobal)
                <p class="subtle" style="margin:6px 0 0">{{ __('El descuento global del pedido no se incluye en la lista.') }}</p>
            @endif
        @endif
        @if ($desglose['fuera'] !== [])
            <div class="notice" style="margin-top:12px"><x-icon name="info" /><div>
                <b>{{ trans_choice(':n producto no se envía|:n productos no se envían', count($desglose['fuera']), ['n' => count($desglose['fuera'])]) }}</b>
                <p>{{ implode(', ', $desglose['fuera']) }}</p>
            </div></div>
        @endif
        <div class="modal-actions">
            <button type="button" class="btn ghost" wire:click="$set('enviandoDistribuidora', false)">{{ __('Volver') }}</button>
            @if ($desglose['lineas'] !== [])
                <button type="button" class="btn primary" wire:click="enviarADistribuidora" wire:loading.attr="disabled" wire:target="enviarADistribuidora"><x-icon name="send" /> {{ __('Enviar a la distribuidora') }}</button>
            @endif
        </div>
    </x-modal>
@endif
