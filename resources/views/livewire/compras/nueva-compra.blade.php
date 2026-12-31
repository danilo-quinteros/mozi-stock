@use('App\Support\Decimal')
@use('App\Domain\Inventario\DatosLote')
@use('App\Models\Producto')
<div>
    <div class="page-head">
        <div>
            @if ($equivocada)
                <div class="eyebrow">{{ __('Corregir compra') }}</div>
                <h1>{{ __('Corregir :codigo', ['codigo' => $equivocada->codigo()]) }}<span class="accent-text">.</span></h1>
                <p class="lead">{{ __('Cambia lo que estaba mal y confirma. Hasta que confirmes, no cambia nada.') }}</p>
            @elseif ($soloMateriaPrima)
                <div class="eyebrow">{{ __('Producción') }}</div>
                <h1>{{ __('Ingreso de materia prima') }}<span class="accent-text">.</span></h1>
                <p class="lead">{{ __('Es una compra: elige el proveedor, añade las materias primas con su costo, lote y vencimiento, y confírmala.') }}</p>
            @else
                <div class="eyebrow">{{ __('Abastecimiento') }}</div>
                <h1>{{ __('Nueva compra') }}<span class="accent-text">.</span></h1>
                <p class="lead">{{ __('Selecciona el proveedor, añade productos y confirma la compra.') }}</p>
            @endif
        </div>
    </div>
    @include('livewire.listas-compartidas.compra')
    @if ($equivocada)
        <div class="notice" style="margin-bottom:17px" data-test="corrige"><x-icon name="info" /><div><b>{{ __(':codigo se anula y la reemplaza esta', ['codigo' => $equivocada->codigo()]) }}</b><p>{{ __('Al confirmar, la compra corregida se registra con un número nuevo y la fecha de hoy. Nunca cuentan las dos.') }}</p></div></div>
    @endif

    @if ($sucursales->isEmpty())
        <div class="notice" style="margin-bottom:17px"><x-icon name="info" /><div><b>{{ __('Primero registra una sucursal') }}</b><p>{{ __('El stock comprado siempre ingresa a una sucursal.') }} <a class="link" href="{{ route('sucursales.index') }}">{{ __('Ir a Sucursales') }} <x-icon name="arrow" size="sm" /></a></p></div></div>
    @endif

    <section class="card card-pad rapid-header">
        <div class="card-head"><div class="heading">{{ __('Datos de la operación') }}</div></div>
        <div class="rapid-form-fields">
            <x-campo etiqueta="Proveedor" campo="proveedor_id">
                <select id="proveedor_id" class="select" wire:model="proveedor_id">
                    <option value="">{{ __('Selecciona el proveedor') }}</option>
                    @foreach ($proveedores as $proveedor)
                        <option value="{{ $proveedor->id }}">{{ $proveedor->nombre }}</option>
                    @endforeach
                </select>
                @include('livewire.partials.proveedor-rapido', ['parte' => 'ayuda'])
            </x-campo>
            <x-campo etiqueta="Sucursal" campo="sucursal_id">
                <select id="sucursal_id" class="select" wire:model.live="sucursal_id">
                    @foreach ($sucursales as $sucursal)
                        <option value="{{ $sucursal->id }}">{{ $sucursal->nombre }}</option>
                    @endforeach
                </select>
            </x-campo>
            <x-campo etiqueta="Referencia / nota (opcional)" campo="referencia" class="rapid-note-field">
                <input id="referencia" class="input" type="text" maxlength="150" wire:model.blur="referencia" placeholder="{{ __('Ej. Factura, descripción breve') }}">
            </x-campo>
            @if ($equivocada)
                <x-campo etiqueta="¿Qué estaba mal?" campo="motivo" class="rapid-note-field">
                    <input id="motivo" class="input" type="text" maxlength="200" wire:model.blur="motivo" placeholder="{{ __('Ej. El precio del azúcar') }}" required>
                </x-campo>
            @endif
        </div>
    </section>

    <div class="rapid-layout">
        @include('livewire.inventario.partials.captura', ['sugerencias' => $this->sugerencias, 'modo' => 'compra'])
        <aside class="rapid-aside">
            <section class="card card-pad summary-sticky">
                <div class="heading">{{ __('Resumen') }}</div>
                <p class="subtle" style="margin-top:10px">{{ __('Productos comprados ·') }} <b>{{ count($filas) }}</b></p>
                <div class="summary-count"><span>{{ __('Unidades') }}</span><b>{{ Decimal::formatear($unidades) }}</b></div>
                <div class="summary-money"><span>{{ __('Total de la compra') }}</span><b>{{ Decimal::bs($total) }}</b></div>
                <div class="divider"></div>
                <x-campo etiqueta="Condición de pago" campo="condicion">
                    <select id="condicion" class="select" wire:model.live="condicion">
                        <option value="contado">{{ __('Contado · pago total ahora') }}</option>
                        <option value="credito">{{ __('Crédito · pago posterior') }}</option>
                        <option value="parcial">{{ __('Pago parcial') }}</option>
                    </select>
                </x-campo>
                @if ($condicion === 'parcial')
                    <x-campo etiqueta="Pagado ahora (Bs)" campo="pagado">
                        <input id="pagado" class="input" type="text" inputmode="decimal" placeholder="0,00" wire:model.live.debounce.400ms="pagado">
                    </x-campo>
                @endif
                @if ($condicion !== 'contado')
                    <x-campo etiqueta="Vencimiento del saldo" campo="vencimiento">
                        <input id="vencimiento" class="input" type="date" wire:model="vencimiento" required>
                    </x-campo>
                    <div class="summary-count"><span>{{ __('Saldo a cuentas por pagar') }}</span><b>{{ Decimal::bs(Decimal::restar($total, $aPagar, 2)) }}</b></div>
                @endif
                @if ($condicion !== 'credito')
                <x-campo etiqueta="Medio de pago" campo="metodo">
                    <select id="metodo" class="select" wire:model.live="metodo">
                        <option value="efectivo">{{ __('Efectivo') }}</option>
                        <option value="electronico">{{ __('Electrónico') }}</option>
                        <option value="mixto">{{ __('Mixto') }}</option>
                    </select>
                </x-campo>
                @if ($metodo === 'mixto')
                    <div class="mix-fields">
                        <x-campo etiqueta="Efectivo (Bs)" campo="efectivo">
                            <input id="efectivo" class="input" type="text" inputmode="decimal" placeholder="0,00" wire:model.live.debounce.400ms="efectivo">
                        </x-campo>
                        <x-campo etiqueta="Electrónico (Bs)" campo="electronico">
                            <input id="electronico" class="input" type="text" inputmode="decimal" placeholder="0,00" wire:model.live.debounce.400ms="electronico">
                        </x-campo>
                    </div>
                    <p @class(['subtle', 'danger-text' => Decimal::comparar($mixto, $aPagar, 2) !== 0])>{{ __('Suma :mixto de :total', ['mixto' => Decimal::bs($mixto), 'total' => Decimal::bs($aPagar)]) }}</p>
                @endif
                @include('livewire.partials.caja')
                @endif
                @if ($equivocada && Decimal::comparar($equivocada->pagado, '0', 2) > 0)
                    {{-- Lo pagado por la equivocada vuelve, aunque la corregida sea a crédito o electrónica. --}}
                    @if (Decimal::comparar($equivocada->monto_efectivo, '0', 2) > 0 && ($condicion === 'credito' || $metodo === 'electronico'))
                        @include('livewire.partials.caja', ['metodo' => 'efectivo'])
                    @endif
                    <div class="summary-count" data-test="vuelve"><span>{{ __('Vuelve lo pagado por :codigo', ['codigo' => $equivocada->codigo()]) }}</span><b>{{ Decimal::bs($equivocada->pagado) }}</b></div>
                @endif
                <p class="subtle">{{ __('La compra actualiza stock y registra una sola salida por lo pagado ahora. Un saldo pendiente va a Cuentas por pagar; no dupliques el egreso.') }}</p>
                <div class="rapid-final-actions">
                    <button class="btn primary" type="button" wire:click="revisar" @disabled($sucursales->isEmpty())>{{ __('Revisar y confirmar') }} <x-icon name="arrow" size="sm" /></button>
                    <a class="btn ghost" href="{{ $equivocada ? route('compras.ver', $equivocada) : route('compras.index', $this->parametrosCompras()) }}">{{ __('Volver sin guardar') }}</a>
                </div>
            </section>
        </aside>
    </div>

    @if ($confirmando)
        <x-modal :titulo="$equivocada ? __('Confirmar corrección') : 'Confirmar compra'"
            :descripcion="$equivocada
                ? __('Se registra la compra corregida y :codigo queda anulada, en una sola operación: su stock, su pago y su deuda se reemplazan por los de esta.', ['codigo' => $equivocada->codigo()])
                : 'Al confirmar se ingresa el stock en la sucursal, se registra lo pagado ahora y el saldo pasa a Cuentas por pagar, en una sola operación.'"
            cerrar="$set('confirmando', false)">
            <div class="confirm-grid">
                <div><span class="subtle">{{ __('Sucursal') }}</span><b>{{ $sucursales->firstWhere('id', (int) $sucursal_id)?->nombre }}</b></div>
                <div><span class="subtle">{{ __('Proveedor') }}</span><b>{{ $proveedores->firstWhere('id', (int) $proveedor_id)?->nombre }}</b></div>
                <div><span class="subtle">{{ __('Productos') }}</span><b>{{ count($filas) }}</b></div>
                <div><span class="subtle">{{ __('Total') }}</span><b>{{ Decimal::bs($total) }}</b></div>
                <div><span class="subtle">{{ __('Pagado ahora') }}</span><b>{{ Decimal::bs($aPagar) }}</b></div>
                @if ($equivocada)
                    <div><span class="subtle">{{ __('Vuelve lo pagado por :codigo', ['codigo' => $equivocada->codigo()]) }}</span><b>{{ Decimal::bs($equivocada->pagado) }}</b></div>
                @endif
            </div>
            <div class="table-wrap" style="max-height:260px">
                <table>
                    <thead><tr><th>{{ __('Producto') }}</th><th>{{ __('Cantidad') }}</th><th>{{ __('Costo') }}</th><th>{{ __('Subtotal') }}</th></tr></thead>
                    <tbody>
                        @foreach ($filas as $fila)
                            <tr wire:key="confirmar-{{ $fila['clave'] }}">
                                <td>{{ Producto::descripcionConMarca($fila['producto']->nombre, $fila['producto']->marca) }}@if ($fila['lote'])<small class="lote-resumen">{{ __('Lote :lote · vence :fecha', ['lote' => $fila['numeroLote'] === '' ? '—' : $fila['numeroLote'], 'fecha' => DatosLote::formatear($fila['vence'])]) }}</small>@endif
                                    @if (isset($sinPrecio[$fila['producto']->id]) && ($precioVenta = \App\Domain\Catalogo\Actions\AsignarPreciosIniciales::precio($lineas[$fila['indice']]['precio'] ?? '')) !== null)<small class="lote-resumen" data-test="confirmar-precio">{{ __('Precio de venta: :precio', ['precio' => Decimal::bs($precioVenta)]) }}</small>@endif</td>
                                <td>{{ $fila['cantidad'] === null ? '—' : Decimal::formatear($fila['cantidad']) }}</td>
                                <td>{{ $fila['costo'] === null ? '—' : Decimal::bsCosto($fila['costo']) }}</td>
                                <td>{{ $fila['subtotal'] === null ? '—' : Decimal::bs($fila['subtotal']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($vencidos !== [])
                <div class="notice" role="alert" data-test="lotes-vencidos"><x-icon name="info" /><div><b>{{ __('Lotes ya vencidos') }}</b><p>{{ __('Se ingresarán al stock, pero quedarán bloqueados para la venta desde el primer momento:') }} {{ implode('; ', $vencidos) }}.</p></div></div>
            @endif
            @if ($avisoCaja !== null)
                @include('livewire.partials.caja-negativa')
            @endif
            @if ($sobreMaximo !== [])
                <div class="notice" role="alert" data-test="sobre-maximo"><x-icon name="info" /><div><b>{{ __('Sobre el stock máximo') }}</b><p>{{ __('La compra se puede confirmar igual:') }} {{ implode('; ', $sobreMaximo) }}.</p></div></div>
            @endif
            @unless ($valido)
                <div class="notice" role="alert"><x-icon name="info" /><div><b>{{ __('Revisa la tabla') }}</b><p>{{ __('Hay productos con cantidad o costo inválido; el servidor rechazará la compra.') }}</p></div></div>
            @endunless
            <div class="modal-actions">
                <button type="button" class="btn ghost" wire:click="$set('confirmando', false)">{{ __('Volver a editar') }}</button>
                <button type="button" class="btn primary" wire:click="confirmar" wire:loading.attr="disabled" wire:target="confirmar"><x-icon name="check" /> {{ $equivocada ? __('Corregir compra') : __('Confirmar compra') }}</button>
            </div>
        </x-modal>
    @endif

    @include('livewire.partials.proveedor-rapido', ['parte' => 'modal'])

    <x-aviso :mensaje="$aviso" :numero="$avisoNumero" />
</div>
