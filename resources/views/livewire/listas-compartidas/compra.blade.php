@use('App\Support\Decimal')
@use('App\Domain\ListasCompartidas\Lineas')
{{-- Listas con Cyclone en Nueva compra (ESPECIFICACION_LISTAS_COMPARTIDAS.md § 3.1 y § 3.3). $parte: aviso, boton o modal. --}}
@if ($parte === 'aviso' && $listaCompraCodigo)
    <div class="notice" style="margin-bottom:17px" data-lista-compra><x-icon name="info" /><div>
        <b>{{ __('Compra desde la lista :codigo de Cyclone', ['codigo' => $listaCompraCodigo]) }}</b>
        <p>{{ __('Revisa la sucursal y el pago, y confirma. Al confirmar se registra la compra y suma a tu stock.') }}</p>
        @if ($listaCompraFuera !== [])
            <p>{{ __('Quedaron fuera (no están en tu catálogo):') }} {{ implode(', ', $listaCompraFuera) }}</p>
        @endif
    </div></div>
@endif

@if ($parte === 'boton' && $this->puedeEnviarACyclone)
    <button class="btn ghost" type="button" wire:click="revisarEnvioCyclone" @disabled($lineas === []) data-enviar-cyclone>
        <x-icon name="send" /> {{ __('Enviar a Cyclone') }}
    </button>
@endif

@if ($parte === 'modal' && $enviandoCyclone)
    @php($desglose = $this->desgloseCyclone)
    <x-modal titulo="Enviar a Cyclone" cerrar="$set('enviandoCyclone', false)"
        descripcion="Cyclone verá esta lista, puede ajustar cantidades y precios, y te la devuelve para que la aceptes.">
        <div class="notice" style="margin-bottom:12px" data-aviso-no-compra><x-icon name="shield" /><div>
            <b>{{ __('Esto no se guarda como compra') }}</b>
            <p>{{ __('No suma a tu stock ni registra pagos. Cuando la aceptes y recibas los productos, la conviertes en compra desde «Compras a Cyclone».') }}</p>
        </div></div>
        @if ($desglose['lineas'] === [])
            <div class="notice" role="alert"><x-icon name="info" /><div><p>{{ __('Ningún producto de esta compra es de Cyclone. Agrega productos de su catálogo para enviar.') }}</p></div></div>
        @else
            <div class="table-wrap" style="max-height:300px">
                <table>
                    <thead><tr><th>{{ __('Producto') }}</th><th>{{ __('Cantidad') }}</th><th>{{ __('Costo') }}</th><th>{{ __('Subtotal') }}</th></tr></thead>
                    <tbody>
                        @foreach ($desglose['lineas'] as $linea)
                            <tr wire:key="enviar-cyclone-{{ $linea['clave'] }}">
                                <td>{{ $linea['nombre'] }}</td>
                                <td>{{ Decimal::formatear($linea['cantidad']) }}</td>
                                <td>{{ $linea['precio'] === null ? '—' : Decimal::bs($linea['precio']) }}</td>
                                <td>{{ $linea['precio'] === null ? '—' : Decimal::bs(Lineas::subtotal($linea['cantidad'], $linea['precio'])) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="subtle" style="margin:10px 0 0">{{ __('Total estimado: :total. Los precios finales los pone Cyclone.', ['total' => Decimal::bs($desglose['total'])]) }}</p>
        @endif
        @if ($desglose['fuera'] !== [])
            <div class="notice" style="margin-top:12px"><x-icon name="info" /><div>
                <b>{{ trans_choice(':n producto no se envía|:n productos no se envían', count($desglose['fuera']), ['n' => count($desglose['fuera'])]) }}</b>
                <p>{{ __('No son de Cyclone:') }} {{ implode(', ', $desglose['fuera']) }}</p>
            </div></div>
        @endif
        <div class="modal-actions">
            <button type="button" class="btn ghost" wire:click="$set('enviandoCyclone', false)">{{ __('Volver a editar') }}</button>
            @if ($desglose['lineas'] !== [])
                <button type="button" class="btn primary" wire:click="enviarACyclone" wire:loading.attr="disabled" wire:target="enviarACyclone"><x-icon name="send" /> {{ __('Enviar a Cyclone') }}</button>
            @endif
        </div>
    </x-modal>
@endif
