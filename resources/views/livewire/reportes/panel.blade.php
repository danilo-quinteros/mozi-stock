@use('App\Support\Decimal')
@use('App\Domain\Catalogo\Consultas\ListadoProductos')
<div>
    <div class="page-head">
        <div>
            <div class="eyebrow">{{ __('Análisis') }}</div>
            <h1>{{ __('Reportes generales') }}<span class="accent-text">.</span></h1>
            <p class="lead">{{ __('Indicadores claros, filtros y exportaciones CSV.') }}</p>
        </div>
        <div class="page-actions">
            <a class="btn soft" href="{{ route('reportes.exportar', $filtrosCsv) }}"><x-icon name="download" /> {{ __('Exportar CSV') }}</a>
        </div>
    </div>

    <section class="card card-pad">
        <div class="card-head"><div class="heading"><span class="heading-icon"><x-icon name="search" /></span>{{ __('Filtros generales') }}</div></div>
        <div class="fields reportes-filtros">
            {{-- Rango de fechas: preajustes (se aplican al tocarlos) o un rango personalizado con «Aplicar». La elección
                 se guarda en una cookie (Panel::COOKIE_RANGO). Sin «Comparar con». --}}
            <div class="field rango" x-data="{ abierto: false, pestana: @js($rango === 'personalizado' ? 'personalizado' : 'preajustes') }"
                @click.outside="abierto = false" @keydown.escape="abierto = false" @rango-aplicado.window="abierto = false">
                <span class="field-label" id="rango-etiqueta">{{ __('Rango de fechas') }}</span>
                <button type="button" class="rango-boton" :class="{ 'abierto': abierto }" @click="abierto = ! abierto" data-test="rango-boton"
                    aria-haspopup="dialog" aria-controls="rango-panel" :aria-expanded="abierto ? 'true' : 'false'" aria-labelledby="rango-etiqueta rango-actual">
                    <span class="rango-boton-icono"><x-icon name="calendar" /></span>
                    <span class="rango-boton-texto" id="rango-actual"><b>{{ $etiquetaRango }}</b><small>{{ $textoRango }}</small></span>
                    <x-icon name="chevron-down" class="rango-chevron" />
                </button>

                <div class="rango-panel" id="rango-panel" role="dialog" aria-label="{{ __('Selecciona un rango de fechas') }}" data-test="rango-panel"
                    x-show="abierto" x-transition.opacity.duration.120ms x-cloak>
                    <div class="rango-pestanas" role="tablist">
                        <button type="button" role="tab" class="rango-pestana" :class="{ 'active': pestana === 'preajustes' }"
                            :aria-selected="pestana === 'preajustes' ? 'true' : 'false'" @click="pestana = 'preajustes'">{{ __('Preajustes') }}</button>
                        <button type="button" role="tab" class="rango-pestana" :class="{ 'active': pestana === 'personalizado' }"
                            :aria-selected="pestana === 'personalizado' ? 'true' : 'false'" @click="pestana = 'personalizado'">{{ __('Personalizado') }}</button>
                    </div>

                    <div class="rango-opciones" role="tabpanel" x-show="pestana === 'preajustes'">
                        @foreach ($preajustes as $clave => $opcion)
                            <button type="button" wire:key="rango-{{ $clave }}" @class(['rango-opcion', 'active' => $rango === $clave])
                                wire:click="elegirRango('{{ $clave }}')" @click="abierto = false" aria-pressed="{{ $rango === $clave ? 'true' : 'false' }}">
                                <span class="rango-opcion-nombre">{{ $opcion['etiqueta'] }}</span>
                                <small>{{ $opcion['texto'] }}</small>
                                @if ($rango === $clave)<x-icon name="check" size="sm" class="rango-opcion-check" />@endif
                            </button>
                        @endforeach
                    </div>

                    <div class="rango-personalizado" role="tabpanel" x-show="pestana === 'personalizado'">
                        <div class="fields">
                            <div class="field">
                                <label class="field-label" for="rango-desde">{{ __('Desde') }}</label>
                                <input id="rango-desde" class="input" type="date" wire:model="personalDesde" max="{{ $hoy }}">
                                @error('personalDesde')<small class="danger-text">{{ $message }}</small>@enderror
                            </div>
                            <div class="field">
                                <label class="field-label" for="rango-hasta">{{ __('Hasta') }}</label>
                                <input id="rango-hasta" class="input" type="date" wire:model="personalHasta" max="{{ $hoy }}">
                                @error('personalHasta')<small class="danger-text">{{ $message }}</small>@enderror
                            </div>
                        </div>
                        <p class="rango-nota">{{ __('Hasta un año por consulta.') }}</p>
                        <div class="rango-acciones">
                            <button type="button" class="btn ghost sm" @click="abierto = false">{{ __('Cancelar') }}</button>
                            <button type="button" class="btn primary sm" wire:click="aplicarPersonalizado" wire:loading.attr="disabled" wire:target="aplicarPersonalizado">
                                <x-icon name="check" size="sm" /> {{ __('Aplicar') }}
                            </button>
                        </div>
                    </div>
                </div>
            </div>
            <div class="field">
                <label class="field-label" for="sucursal">{{ __('Sucursal') }}</label>
                <select id="sucursal" class="select" wire:model.live="sucursal" @disabled($sucursalFija)>
                    <option value="">{{ __('Todas las sucursales') }}</option>
                    @foreach ($sucursales as $opcion)
                        <option value="{{ $opcion->id }}">{{ $opcion->nombre }}</option>
                    @endforeach
                </select>
            </div>
        </div>
    </section>

    <div class="grid four" style="margin:18px 0">
        <article class="card stat"><span class="stat-label">{{ __('Cobros reales') }}</span><div class="stat-value">{{ Decimal::bs($cobros['total']) }}</div><div class="stat-foot">{{ __('Por fecha efectiva del pago') }}</div></article>
        <article class="card stat"><span class="stat-label">{{ __('Valor vendido') }}</span><div class="stat-value">{{ Decimal::bs($ventas['valor_vendido']) }}</div><div class="stat-foot">{{ $ventas['cantidad_devoluciones'] > 0 ? __(':ventas ventas · venta neta :neta', ['ventas' => $ventas['cantidad'], 'neta' => Decimal::bs($ventas['venta_neta'])]) : __(':ventas ventas · métrica comercial separada', ['ventas' => $ventas['cantidad']]) }}</div></article>
        <article class="card stat"><span class="stat-label">{{ __('Pendiente por cobrar') }}</span><div class="stat-value">{{ Decimal::bs($pendientes['pendiente']) }}</div><div class="stat-foot">{{ __('A hoy · no se trata como ingreso') }}</div></article>
        <article class="card stat"><span class="stat-label">{{ __('Cotizaciones pendientes') }}</span><div class="stat-value">{{ $pendientes['cotizaciones'] }}</div><div class="stat-foot">{{ __('Siempre excluidas de ingresos') }}</div></article>
    </div>

    <section class="card card-pad">
        <div class="card-head"><div class="heading"><span class="heading-icon"><x-icon name="store" /></span>{{ __('Reportes por categoría') }}</div><span class="subtle">{{ $periodo->desde->format('d/m/Y') }}{{ $periodo->esUnDia() ? '' : ' al '.$periodo->hasta->format('d/m/Y') }}</span></div>
        <div class="tabs" role="tablist">
            @foreach (['ventas' => 'Ventas', 'cobros' => 'Cobros', 'inventario' => 'Inventario', 'creditos' => 'Créditos'] as $clave => $etiqueta)
                <button type="button" role="tab" class="tab {{ $pestana === $clave ? 'active' : '' }}" aria-selected="{{ $pestana === $clave ? 'true' : 'false' }}" wire:click="$set('pestana', '{{ $clave }}')">{{ __($etiqueta) }}</button>
            @endforeach
        </div>

        @if ($pestana === 'cobros')
            <div class="notice"><x-icon name="info" /><div><b>{{ __('Cobros e ingresos') }}</b><p>{{ __('Incluye cuotas iniciales y abonos según la fecha de recepción. Una operación figura una sola vez. Efectivo :cobros · Electrónico :cobros2.', ['cobros' => Decimal::bs($cobros['efectivo']), 'cobros2' => Decimal::bs($cobros['electronico'])]) }}</p></div></div>
        @elseif ($pestana === 'ventas')
            <div class="notice"><x-icon name="info" /><div><b>{{ __('Vendido ≠ cobrado') }}</b><p>{{ __('El valor de venta se muestra como dato comercial; no se suma a ingresos ni a caja. Las ventas cuentan en la fecha de confirmación y las devoluciones en la fecha en que se registran, aunque la venta sea de otro período. La venta original no se modifica.') }}</p></div></div>
            <div class="ventas-neto" aria-label="{{ __('Venta neta del período') }}">
                <div><span>{{ __('Valor vendido') }}</span><b>{{ Decimal::bs($ventas['valor_vendido']) }}</b><small>{{ trans_choice(':n venta|:n ventas', $ventas['cantidad'], ['n' => $ventas['cantidad']]) }}</small></div>
                <span class="ventas-neto-op" aria-hidden="true">−</span>
                <div><span>{{ __('Devoluciones del período') }}</span><b @class(['danger-text' => $ventas['cantidad_devoluciones'] > 0])>{{ Decimal::bs($ventas['devoluciones']) }}</b><small>{{ trans_choice(':n devolución|:n devoluciones', $ventas['cantidad_devoluciones'], ['n' => $ventas['cantidad_devoluciones']]) }}</small></div>
                <span class="ventas-neto-op" aria-hidden="true">=</span>
                <div class="ventas-neto-total"><span>{{ __('Venta neta') }}</span><b>{{ Decimal::bs($ventas['venta_neta']) }}</b><small>{{ __('Actividad comercial, no es ingreso') }}</small></div>
            </div>
        @elseif ($pestana === 'inventario')
            <div class="notice"><x-icon name="info" /><div>
                @if ($reponer)
                    <b>{{ __('Reponer pronto') }}</b><p>{{ __('Lo que está hoy en o bajo su mínimo, primero lo más urgente. Cada sucursal muestra solo lo que maneja: lo que nunca tuvo no aparece.') }}</p>
                @else
                    <b>{{ __('Stock actual por sucursal') }}</b><p>{{ __('Existencias a hoy (no dependen del rango de fechas). Las alertas usan el mínimo de cada sucursal o el general del producto.') }}</p>
                @endif
            </div></div>
        @else
            <div class="notice"><x-icon name="info" /><div><b>{{ __('Saldos por cobrar a hoy') }}</b><p>{{ __('Los abonos cuentan como cobros en el día en que se recibieron, no en la fecha de la venta.') }}</p></div></div>
        @endif
        <div style="height:16px"></div>
        <div class="tool-row">
            <div class="search">
                <x-icon name="search" />
                <input class="input" type="search" wire:model.live.debounce.350ms="buscar" aria-label="{{ __('Buscar en el reporte') }}"
                    placeholder="{{ match (true) { $pestana === 'inventario' => __('Buscar producto o código...'), $pestana === 'ventas' && $vista === 'devoluciones' => __('Buscar devolución, venta, cliente o motivo...'), default => __('Buscar venta, cliente o usuario...') } }}">
            </div>
            @if ($pestana === 'ventas')
                <select class="select" wire:model.live="vista" aria-label="{{ __('Ver ventas o devoluciones') }}" style="max-width:220px">
                    <option value="ventas">{{ __('Ventas del período') }}</option>
                    <option value="devoluciones">{{ __('Devoluciones del período') }}</option>
                </select>
            @elseif ($pestana === 'inventario')
                <select class="select" wire:model.live="existencias" aria-label="{{ __('Ver todo el inventario o lo que hay que reponer') }}" style="max-width:190px">
                    <option value="todo">{{ __('Todo el inventario') }}</option>
                    <option value="reponer">{{ __('Reponer pronto') }}</option>
                </select>
                @if ($conMaterias)
                    <select class="select" wire:model.live="tipo" aria-label="{{ __('Productos o materias primas') }}" style="max-width:240px" data-test="reporte-tipo">
                        <option value="productos">{{ __('Productos') }}</option>
                        <option value="materias">{{ __('Materias primas') }}</option>
                        <option value="ambos">{{ __('Productos y materias primas') }}</option>
                    </select>
                @endif
            @elseif ($pestana === 'creditos')
                <select class="select" wire:model.live="agrupar" aria-label="{{ __('Agrupar saldos') }}" style="max-width:200px">
                    <option value="documento">{{ __('Por documento') }}</option>
                    <option value="cliente">{{ __('Por cliente') }}</option>
                </select>
            @endif
            <a class="btn ghost sm" href="{{ route('reportes.exportar', $filtrosCsv) }}"><x-icon name="download" size="sm" /> {{ __('Exportar CSV') }}</a>
        </div>

        <div class="table-wrap">
            <table>
                @if ($pestana === 'cobros')
                    <thead><tr><th>{{ __('Fecha de cobro') }}</th><th>{{ __('Origen') }}</th><th>{{ __('Cliente') }}</th><th>{{ __('Sucursal / recibió') }}</th><th>{{ __('Vendedor') }}</th><th>{{ __('Efectivo') }}</th><th>{{ __('Electrónico') }}</th><th>{{ __('Cobrado') }}</th></tr></thead>
                    <tbody>
                        @forelse ($filas as $fila)
                            <tr wire:key="r-cobro-{{ $fila->origen }}-{{ $fila->id }}">
                                <td>{{ \Illuminate\Support\Carbon::parse($fila->fecha_cobro, 'UTC')->timezone(config('mozistock.business_timezone'))->format('d/m/Y H:i') }}</td>
                                <td>{{ \App\Domain\Reportes\Consultas\Cobros::concepto($fila) }} · {{ \App\Domain\Reportes\Consultas\Cobros::referencia($fila) }}</td>
                                <td>{{ $fila->cliente ?? __('Consumidor final') }}</td>
                                <td>{{ $fila->sucursal }}<small style="display:block;color:var(--faint);margin-top:4px">{{ $fila->recibido_por }}</small></td>
                                <td>{{ $fila->vendedor }}</td>
                                <td>{{ Decimal::bs((string) $fila->efectivo) }}</td>
                                <td>{{ Decimal::bs((string) $fila->electronico) }}</td>
                                <td><b>{{ Decimal::bs((string) $fila->total) }}</b></td>
                            </tr>
                        @empty
                            <tr><td colspan="8"><div class="empty">{{ __('Sin cobros en el período.') }}</div></td></tr>
                        @endforelse
                    </tbody>
                @elseif ($pestana === 'ventas' && $vista === 'devoluciones')
                    <thead><tr><th>{{ __('Fecha devolución') }}</th><th>{{ __('Devolución') }}</th><th>{{ __('Venta') }}</th><th>{{ __('Cliente') }}</th><th>{{ __('Registró') }}</th><th>{{ __('Valor devuelto') }}</th><th>{{ __('Deuda reducida') }}</th><th>{{ __('Reembolso') }}</th></tr></thead>
                    <tbody>
                        @forelse ($filas as $fila)
                            <tr wire:key="r-dev-{{ $fila->id }}">
                                <td>{{ \Illuminate\Support\Carbon::parse($fila->fecha, 'UTC')->timezone(config('mozistock.business_timezone'))->format('d/m/Y H:i') }}</td>
                                <td><b>DEV-{{ str_pad((string) $fila->numero, 5, '0', STR_PAD_LEFT) }}</b><small>{{ $fila->sucursal }}</small></td>
                                <td><a class="link" href="{{ route('ventas.ver', $fila->venta_id) }}">V-{{ str_pad((string) $fila->venta_numero, 5, '0', STR_PAD_LEFT) }}</a><small>{{ __('Vendida el :fecha', ['fecha' => \Illuminate\Support\Carbon::parse($fila->venta_fecha, 'UTC')->timezone(config('mozistock.business_timezone'))->format('d/m/Y')]) }}</small></td>
                                <td>{{ $fila->cliente ?? __('Consumidor final') }}</td>
                                <td>{{ $fila->usuario }}<small>{{ \Illuminate\Support\Str::limit($fila->motivo, 60) }}</small></td>
                                <td><b>{{ Decimal::bs((string) $fila->importe) }}</b></td>
                                <td>{{ Decimal::bs((string) $fila->deuda_reducida) }}</td>
                                <td>{{ Decimal::bs((string) $fila->reembolso) }}@if ($fila->reembolso_metodo)<small>{{ \App\Enums\MetodoPago::tryFrom($fila->reembolso_metodo)?->etiqueta() }}</small>@endif</td>
                            </tr>
                        @empty
                            <tr><td colspan="8"><div class="empty">{{ __('Sin devoluciones en el período.') }}</div></td></tr>
                        @endforelse
                    </tbody>
                @elseif ($pestana === 'ventas')
                    <thead><tr><th>{{ __('Fecha venta') }}</th><th>{{ __('Venta') }}</th><th>{{ __('Cliente') }}</th><th>{{ __('Vendedor') }}</th><th>{{ __('Valor vendido') }}</th><th>{{ __('Cobrado a hoy') }}</th><th>{{ __('Saldo pendiente') }}</th></tr></thead>
                    <tbody>
                        @forelse ($filas as $fila)
                            <tr wire:key="r-venta-{{ $fila->id }}">
                                <td>{{ \Illuminate\Support\Carbon::parse($fila->fecha, 'UTC')->timezone(config('mozistock.business_timezone'))->format('d/m/Y') }}</td>
                                <td><a class="link" href="{{ route('ventas.ver', $fila->id) }}">V-{{ str_pad((string) $fila->numero, 5, '0', STR_PAD_LEFT) }}</a><small style="display:block;color:var(--faint);margin-top:4px">{{ $fila->sucursal }}</small></td>
                                <td>{{ $fila->cliente ?? __('Consumidor final') }}</td>
                                <td>{{ $fila->vendedor }}</td>
                                <td>{{ Decimal::bs((string) $fila->total) }}@if (Decimal::comparar((string) $fila->devuelto, '0', 2) > 0)<small class="danger-text">{{ __('Devuelto a hoy :importe', ['importe' => Decimal::bs((string) $fila->devuelto)]) }}</small>@endif</td>
                                <td>{{ Decimal::bs((string) $fila->cobrado) }}</td>
                                <td>{{ Decimal::bs((string) $fila->saldo_pendiente) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="7"><div class="empty">{{ __('Sin ventas confirmadas en el período.') }}</div></td></tr>
                        @endforelse
                    </tbody>
                @elseif ($pestana === 'inventario')
                    <thead><tr><th>{{ __('Producto') }}</th><th>{{ __('Sucursal') }}</th><th>{{ __('Existencias') }}</th><th>{{ __('Mínimo') }}</th><th>{{ __('Estado') }}</th></tr></thead>
                    <tbody>
                        @forelse ($filas as $fila)
                            @php($alerta = ListadoProductos::alerta((string) $fila->stock, (string) $fila->minimo))
                            <tr wire:key="r-inv-{{ $fila->id }}-{{ $loop->index }}">
                                <td><b>{{ $fila->nombre }}</b><small style="display:block;color:var(--faint);margin-top:4px">{{ $fila->sku }}@if ($clase === null && $fila->clase === \App\Models\Producto::CLASE_MATERIA_PRIMA) · {{ __('Materia prima') }}@endif</small></td>
                                <td>{{ $fila->sucursal }}</td>
                                <td>{{ Decimal::formatear((string) $fila->stock) }} {{ $fila->abreviatura }}</td>
                                <td>{{ Decimal::formatear((string) $fila->minimo) }}</td>
                                <td><span class="badge {{ $alerta === 'normal' ? 'info' : 'danger' }}">{{ ListadoProductos::etiquetaAlerta((string) $fila->stock, (string) $fila->minimo) }}</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="5"><div class="empty">{{ $reponer && trim($buscar) === '' ? __('Nada por reponer: todo está sobre su mínimo.') : __('Sin productos para mostrar.') }}</div></td></tr>
                        @endforelse
                    </tbody>
                @elseif ($agrupar === 'cliente')
                    <thead><tr><th>{{ __('Cliente') }}</th><th>{{ __('Cuentas') }}</th><th>{{ __('Importe') }}</th><th>{{ __('Cobrado') }}</th><th>{{ __('Vencido') }}</th><th>{{ __('Saldo') }}</th></tr></thead>
                    <tbody>
                        @forelse ($filas as $fila)
                            <tr wire:key="r-cli-{{ $fila->cliente_id ?? 'sin' }}">
                                <td><a class="link" href="{{ route('creditos.index', ['q' => $fila->cliente]) }}">{{ $fila->cliente ?? __('Sin cliente') }}</a>@if ($fila->documento_cliente)<small style="display:block;color:var(--faint);margin-top:4px">{{ $fila->documento_cliente }}</small>@endif</td>
                                <td>{{ $fila->cuentas }}</td>
                                <td>{{ Decimal::bs((string) $fila->importe) }}</td>
                                <td>{{ Decimal::bs((string) $fila->cobrado) }}</td>
                                <td>{{ Decimal::bs((string) $fila->vencido) }}</td>
                                <td><b class="accent-text">{{ Decimal::bs((string) $fila->saldo) }}</b></td>
                            </tr>
                        @empty
                            <tr><td colspan="6"><div class="empty">{{ __('No hay saldos pendientes.') }}</div></td></tr>
                        @endforelse
                    </tbody>
                @else
                    <thead><tr><th>{{ __('Documento') }}</th><th>{{ __('Fecha') }}</th><th>{{ __('Vencimiento') }}</th><th>{{ __('Cliente') }}</th><th>{{ __('Sucursal') }}</th><th>{{ __('Importe') }}</th><th>{{ __('Cobrado') }}</th><th>{{ __('Saldo') }}</th></tr></thead>
                    <tbody>
                        @forelse ($filas as $fila)
                            <tr wire:key="r-cred-{{ $fila->tipo }}-{{ $fila->id }}">
                                <td><a class="link" href="{{ $fila->tipo === 'venta' ? route('creditos.historial', $fila->id) : route('creditos.cuenta', $fila->id) }}">{{ $fila->tipo === 'venta' ? 'V-' : 'CXC-' }}{{ str_pad((string) $fila->numero, 5, '0', STR_PAD_LEFT) }}</a>@if ($fila->concepto)<small style="display:block;color:var(--faint);margin-top:4px">{{ $fila->concepto }}</small>@endif</td>
                                <td>{{ \Illuminate\Support\Carbon::parse($fila->fecha)->format('d/m/Y') }}</td>
                                <td>{{ $fila->vencimiento ? \Illuminate\Support\Carbon::parse($fila->vencimiento)->format('d/m/Y') : '—' }}</td>
                                <td>{{ $fila->cliente ?? __('Sin cliente') }}</td>
                                <td>{{ $fila->sucursal }}</td>
                                <td>{{ Decimal::bs((string) $fila->importe) }}</td>
                                <td>{{ Decimal::bs((string) $fila->cobrado) }}</td>
                                <td><b class="accent-text">{{ Decimal::bs((string) $fila->saldo) }}</b></td>
                            </tr>
                        @empty
                            <tr><td colspan="8"><div class="empty">{{ __('No hay saldos pendientes.') }}</div></td></tr>
                        @endforelse
                    </tbody>
                @endif
            </table>
        </div>
        @if ($filas->hasPages())
            <div class="table-footer">
                <span>{{ __('Página :currentpage de :lastpage', ['currentpage' => $filas->currentPage(), 'lastpage' => $filas->lastPage()]) }}</span>
                <span class="row">
                    @unless ($filas->onFirstPage())<button class="btn ghost sm" type="button" wire:click="previousPage">{{ __('Anterior') }}</button>@endunless
                    @if ($filas->hasMorePages())<button class="btn ghost sm" type="button" wire:click="nextPage">{{ __('Siguiente') }}</button>@endif
                </span>
            </div>
        @endif
    </section>
</div>
