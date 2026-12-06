{{-- «Convertir en compra» en Nueva compra (ESPECIFICACION_LISTAS_COMPARTIDAS.md § 3.3): aviso de la lista que se convierte. --}}
@if ($listaCompraCodigo)
    <div class="notice" style="margin-bottom:17px" data-lista-compra><x-icon name="info" /><div>
        <b>{{ __('Compra desde la lista :codigo de Cyclone', ['codigo' => $listaCompraCodigo]) }}</b>
        <p>{{ __('Revisa la sucursal y el pago, y confirma. Al confirmar se registra la compra y suma a tu stock.') }}</p>
        @if ($listaCompraFuera !== [])
            <p>{{ __('Quedaron fuera (no están en tu catálogo):') }} {{ implode(', ', $listaCompraFuera) }}</p>
        @endif
    </div></div>
@endif
