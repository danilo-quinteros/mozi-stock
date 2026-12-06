@use('App\Support\Decimal')
@use('App\Models\ListaCompartida')
<div>
    <div class="page-head">
        <div>
            <div class="eyebrow">{{ $cyclone ? __('Ventas a distribuidoras') : __('Compras a Cyclone') }}</div>
            <h1>{{ __('Lista :codigo', ['codigo' => $lista->codigo]) }}<span class="accent-text">.</span></h1>
            <p class="lead">
                {{ $cyclone ? __('Distribuidora: :nombre', ['nombre' => $otra]) : __('Con :nombre', ['nombre' => $otra]) }}
                · {{ $lista->iniciada_por === ListaCompartida::INICIA_CYCLONE ? __('la envió Cyclone') : __('la envió la distribuidora') }}
                · {{ __('actualizada el :fecha', ['fecha' => $lista->updated_at?->timezone(config('mozistock.business_timezone'))->format('d/m/Y H:i')]) }}
            </p>
        </div>
        <div class="page-actions">
            <a class="btn ghost" href="{{ route('listas-compartidas.index') }}"><x-icon name="arrow-left" /> {{ $cyclone ? __('Ventas a distribuidoras') : __('Compras a Cyclone') }}</a>
            @if ($lista->pendiente() && ! $lista->vencida())
                <a class="btn ghost" href="https://wa.me/?text={{ rawurlencode($whatsapp) }}" target="_blank" rel="noopener noreferrer"><x-icon name="send" /> {{ __('Avisar por WhatsApp') }}</a>
            @endif
            <span class="badge {{ $estado['insignia'] }}" data-estado-lista>{{ $estado['etiqueta'] }}</span>
        </div>
    </div>

    @if ($cambio)
        <div class="notice" role="alert" data-lista-cambio><x-icon name="info" /><div>
            <b>{{ __('Cyclone cambió esta lista') }}</b>
            <p>{{ __('Lo que estabas viendo ya no es la versión actual. Revisa la lista nueva antes de responder.') }}</p>
            <div class="row" style="margin-top:8px"><button type="button" class="btn sm primary" wire:click="verNueva">{{ __('Ver la lista nueva') }}</button></div>
        </div></div>
    @else
        @if ($lista->vencida())
            <div class="notice" style="margin-bottom:17px"><x-icon name="info" /><div><b>{{ __('Lista vencida') }}</b><p>{{ __('Pasaron :dias días sin cambios. Se conserva como registro; para seguir, envía una nueva.', ['dias' => ListaCompartida::DIAS_VIGENCIA]) }}</p></div></div>
        @elseif ($lista->estado === ListaCompartida::PENDIENTE_CYCLONE && ! $cyclone)
            <div class="notice" style="margin-bottom:17px"><x-icon name="info" /><div><b>{{ __('Esperando a Cyclone') }}</b><p>{{ __('Cyclone revisa la lista y puede ajustar cantidades y precios. Te llegará para aceptarla.') }}</p></div></div>
        @elseif ($lista->estado === ListaCompartida::PENDIENTE_DISTRIBUIDORA && $cyclone)
            <div class="notice" style="margin-bottom:17px"><x-icon name="info" /><div><b>{{ __('Esperando a la distribuidora') }}</b><p>{{ __('Mientras no la acepte, puedes cambiarla y volver a enviarla.') }}</p></div></div>
        @elseif ($rechazada)
            <div class="notice" style="margin-bottom:17px" data-motivo-rechazo><x-icon name="info" /><div>
                <b>{{ __('Lista rechazada') }}</b>
                @if ($lista->motivo_rechazo)
                    <p>{{ __('Motivo: :motivo', ['motivo' => $lista->motivo_rechazo]) }}</p>
                @endif
                <p>{{ $cyclone
                    ? __('Corrígela y reenvíala a la distribuidora, o elimínala. No movió stock ni dinero.')
                    : __('Cyclone puede corregirla y volver a enviártela. No movió stock ni dinero.') }}</p>
                @if ($cyclone)
                    <div class="row" style="margin-top:8px"><button type="button" class="btn sm ghost" wire:click="$set('confirmandoEliminar', true)">{{ __('Eliminar la lista') }}</button></div>
                @endif
            </div></div>
        @endif

        <section class="card card-pad">
            <div class="card-head"><div class="heading"><span class="heading-icon"><x-icon name="store" /></span>{{ __('Productos') }}</div><span class="subtle">{{ __('Versión :version', ['version' => $lista->version]) }}</span></div>
            @if ($editable)
                <div class="table-wrap">
                    <table>
                        <thead><tr><th>{{ __('Producto') }}</th><th>{{ __('Cantidad') }}</th><th>{{ __('Precio (Bs)') }}</th><th></th></tr></thead>
                        <tbody>
                            @foreach ($lineas as $indice => $linea)
                                <tr wire:key="editar-{{ $linea['clave'] }}">
                                    <td>{{ $linea['nombre'] }}</td>
                                    <td>
                                        <input class="input" style="max-width:110px" type="text" inputmode="decimal" wire:model.blur="lineas.{{ $indice }}.cantidad" aria-label="{{ __('Cantidad') }}">
                                        @error("lineas.$indice.cantidad")<p class="auth-error" role="alert">{{ $message }}</p>@enderror
                                    </td>
                                    <td>
                                        <input class="input" style="max-width:120px" type="text" inputmode="decimal" placeholder="0,00" wire:model.blur="lineas.{{ $indice }}.precio" aria-label="{{ __('Precio') }}">
                                        @error("lineas.$indice.precio")<p class="auth-error" role="alert">{{ $message }}</p>@enderror
                                    </td>
                                    <td><button type="button" class="icon-btn" wire:click="quitarLinea({{ $indice }})" aria-label="{{ __('Quitar') }}" title="{{ __('Quitar') }}"><x-icon name="x" size="sm" /></button></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="subtle" style="margin:12px 0 0"><b>{{ __('Total: :total', ['total' => Decimal::bs($edicionTotal)]) }}</b></p>
                @error('lineas')<p class="auth-error" role="alert">{{ $message }}</p>@enderror
                <div class="modal-actions" style="justify-content:flex-start;margin-top:16px">
                    <button type="button" class="btn primary" wire:click="$set('confirmando', true)" @disabled($lineas === [])><x-icon name="send" /> {{ match ($lista->estado) { ListaCompartida::PENDIENTE_CYCLONE => __('Enviar a revisión'), ListaCompartida::RECHAZADA => __('Reenviar a la distribuidora'), default => __('Guardar y reenviar') } }}</button>
                </div>
            @else
                <div class="table-wrap">
                    <table>
                        <thead><tr><th>{{ __('Producto') }}</th><th>{{ __('Cantidad') }}</th><th>{{ __('Precio') }}</th><th>{{ __('Subtotal') }}</th></tr></thead>
                        <tbody>
                            @foreach ($filas as $fila)
                                <tr wire:key="fila-{{ $fila['clave'] }}">
                                    <td>{{ $fila['nombre'] }}</td>
                                    <td>{{ Decimal::formatear($fila['cantidad']) }}</td>
                                    <td>{{ $fila['precio'] === null ? '—' : Decimal::bs($fila['precio']) }}</td>
                                    <td>{{ $fila['subtotal'] === null ? '—' : Decimal::bs($fila['subtotal']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="subtle" style="margin:12px 0 0" data-total-lista><b>{{ __('Total: :total', ['total' => Decimal::bs($total)]) }}</b></p>
            @endif
        </section>

        @if ($responde)
            <section class="card card-pad" style="margin-top:18px">
                <div class="notice" style="margin-bottom:14px"><x-icon name="shield" /><div>
                    <b>{{ __('¿Estás de acuerdo con la lista?') }}</b>
                    <p>{{ __('Si la aceptas, queda cerrada: Cyclone la convierte en venta y tú, cuando recibas los productos, la conviertes en compra. No puedes cambiarla; si algo no está bien, recházala o habla con Cyclone.') }}</p>
                </div></div>
                <div class="row" style="gap:8px;flex-wrap:wrap">
                    <button type="button" class="btn primary" wire:click="$set('confirmando', true)"><x-icon name="check" /> {{ __('Aceptar') }}</button>
                    <button type="button" class="btn ghost" wire:click="$set('confirmandoRechazo', true)">{{ __('Rechazar') }}</button>
                </div>
            </section>
        @endif

        @if ($convierte)
            <section class="card card-pad" style="margin-top:18px" data-convertir>
                @if ($cyclone)
                    @if ($pedido)
                        <p style="margin:0 0 10px">{{ $pedido->estado === \App\Enums\EstadoPedido::Vendido ? __('Ya es una venta.') : __('Ya tiene la cotización :codigo: confirma la venta desde allí.', ['codigo' => $pedido->codigo()]) }}</p>
                        <a class="btn primary" href="{{ route('pedidos.editar', $pedido->id) }}">{{ $pedido->estado === \App\Enums\EstadoPedido::Vendido ? __('Ver la venta') : __('Abrir la cotización') }} <x-icon name="arrow" size="sm" /></a>
                    @else
                        <div class="notice" style="margin-bottom:14px"><x-icon name="check" /><div>
                            <b>{{ __(':nombre aceptó la lista', ['nombre' => $otra]) }}</b>
                            <p>{{ __('Conviértela en venta: se abre una cotización con estas cantidades y precios; eliges el pago y la caja y confirmas como siempre.') }}</p>
                        </div></div>
                        <button type="button" class="btn primary" wire:click="convertirEnVenta" wire:loading.attr="disabled" wire:target="convertirEnVenta"><x-icon name="check" /> {{ __('Convertir en venta') }}</button>
                    @endif
                @else
                    @if ($compra)
                        <p style="margin:0 0 10px">{{ __('Ya es la compra :codigo.', ['codigo' => $compra->codigo()]) }}</p>
                        <a class="btn primary" href="{{ route('compras.ver', $compra->id) }}">{{ __('Ver la compra') }} <x-icon name="arrow" size="sm" /></a>
                    @else
                        <div class="notice" style="margin-bottom:14px"><x-icon name="info" /><div>
                            <b>{{ __('¿Recibiste los productos?') }}</b>
                            <p>{{ __('Si ya los recibiste y estás de acuerdo, conviértela en compra: se abre Nueva compra con Cyclone, estas cantidades y precios; al confirmar, se registra y suma a tu stock.') }}</p>
                        </div></div>
                        <button type="button" class="btn primary" wire:click="convertirEnCompra" wire:loading.attr="disabled" wire:target="convertirEnCompra"><x-icon name="check" /> {{ __('Convertir en compra') }}</button>
                    @endif
                @endif
            </section>
        @endif
    @endif

    @if ($confirmando && ! $cambio && $editable)
        <x-modal titulo="Enviar a la distribuidora" cerrar="$set('confirmando', false)" descripcion="Revisa cantidades y precios antes de enviar.">
            <p style="margin:0 0 10px">{{ __(':n productos · total :total', ['n' => count($lineas), 'total' => Decimal::bs($edicionTotal)]) }}</p>
            <div class="notice"><x-icon name="info" /><div><p>{{ __('Esto no es una venta ni mueve stock. Si :nombre acepta la lista, podrás convertirla en venta.', ['nombre' => $otra]) }}</p></div></div>
            <div class="modal-actions">
                <button type="button" class="btn ghost" wire:click="$set('confirmando', false)">{{ __('Volver') }}</button>
                <button type="button" class="btn primary" wire:click="enviar" wire:loading.attr="disabled" wire:target="enviar"><x-icon name="send" /> {{ __('Enviar') }}</button>
            </div>
        </x-modal>
    @endif

    @if ($confirmando && ! $cambio && $responde)
        <x-modal titulo="Aceptar la lista" cerrar="$set('confirmando', false)" descripcion="Después de aceptar, nadie puede cambiarla.">
            <p style="margin:0 0 10px">{{ __(':n productos · total :total', ['n' => count($filas), 'total' => Decimal::bs($total)]) }}</p>
            <div class="notice"><x-icon name="info" /><div><p>{{ __('Aceptar no registra la compra ni mueve tu stock. Cuando recibas los productos, la conviertes en compra.') }}</p></div></div>
            <div class="modal-actions">
                <button type="button" class="btn ghost" wire:click="$set('confirmando', false)">{{ __('Volver') }}</button>
                <button type="button" class="btn primary" wire:click="aceptar" wire:loading.attr="disabled" wire:target="aceptar"><x-icon name="check" /> {{ __('Aceptar') }}</button>
            </div>
        </x-modal>
    @endif

    @if ($confirmandoRechazo && ! $cambio && $responde)
        <x-modal titulo="Rechazar la lista" cerrar="$set('confirmandoRechazo', false)" descripcion="Cyclone verá el motivo y podrá corregir la lista y volver a enviártela.">
            <x-campo etiqueta="Motivo del rechazo" campo="motivo">
                <textarea id="motivo" class="input" rows="4" maxlength="500" wire:model="motivoRechazo" placeholder="{{ __('Ej. Faltan 2 cajas de shampoo; el precio de la esponja no es el acordado.') }}" autofocus></textarea>
            </x-campo>
            <div class="modal-actions">
                <button type="button" class="btn ghost" wire:click="$set('confirmandoRechazo', false)">{{ __('Volver') }}</button>
                <button type="button" class="btn danger" wire:click="rechazar" wire:loading.attr="disabled" wire:target="rechazar">{{ __('Rechazar') }}</button>
            </div>
        </x-modal>
    @endif

    @if ($confirmandoEliminar && $cyclone && $rechazada)
        <x-modal titulo="Eliminar la lista" cerrar="$set('confirmandoEliminar', false)" descripcion="La lista desaparece para las dos empresas. No se puede deshacer.">
            <div class="modal-actions">
                <button type="button" class="btn ghost" wire:click="$set('confirmandoEliminar', false)">{{ __('Volver') }}</button>
                <button type="button" class="btn danger" wire:click="eliminar" wire:loading.attr="disabled" wire:target="eliminar">{{ __('Eliminar') }}</button>
            </div>
        </x-modal>
    @endif

    <x-aviso :mensaje="$aviso" :numero="$avisoNumero" />
</div>
