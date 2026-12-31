@use('App\Support\Decimal')
@use('App\Domain\Catalogo\Consultas\ListadoProductos')
@use('App\Models\Producto')
@use('Illuminate\Support\Carbon')
<div>
    <div class="page-head">
        <div>
            <div class="eyebrow">{{ __('Análisis') }}</div>
            <h1>{{ __('Reportes generales') }}<span class="accent-text">.</span></h1>
            <p class="lead">{{ __('Elige un tema y toca una tarjeta para ver su lista.') }}</p>
        </div>
    </div>

    {{-- Primero el tema: cada pestaña tiene sus propias cifras. --}}
    <div class="reporte-temas" role="tablist" aria-label="{{ __('Temas de los reportes') }}">
        @foreach (['ventas' => ['Ventas', 'cart'], 'cobros' => ['Cobros', 'wallet'], 'inventario' => ['Inventario', 'box'], 'creditos' => ['Créditos', 'credit']] as $clave => [$etiqueta, $icono])
            <button type="button" role="tab" @class(['reporte-tema', 'active' => $pestana === $clave]) aria-selected="{{ $pestana === $clave ? 'true' : 'false' }}"
                wire:click="$set('pestana', '{{ $clave }}')"><x-icon :name="$icono" /> <span>{{ __($etiqueta) }}</span></button>
        @endforeach
    </div>

    <section class="card reporte-filtros" aria-label="{{ __('Filtros') }}">
        <div class="fields reportes-filtros">
            @if (in_array($pestana, ['ventas', 'cobros'], true))
            {{-- Rango de fechas: preajustes (se aplican al tocarlos) o un rango personalizado con «Aplicar». La elección
                 se guarda en una cookie (Panel::COOKIE_RANGO). Sin «Comparar con». --}}
            <div class="field rango" wire:key="rango" x-data="{ abierto: false, pestana: @js($rango === 'personalizado' ? 'personalizado' : 'preajustes') }"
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
            @else
                {{-- Inventario y créditos no dependen del rango: son los saldos de este momento. --}}
                <div class="field" wire:key="a-hoy">
                    <span class="field-label">{{ __('Fecha') }}</span>
                    <div class="rango-boton rango-fijo"><span class="rango-boton-icono"><x-icon name="calendar" /></span>
                        <span class="rango-boton-texto"><b>{{ __('Hoy') }}</b><small>{{ $pestana === 'inventario' ? __('Existencias de este momento') : __('Saldos de este momento') }}</small></span></div>
                </div>
            @endif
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

    <div class="grid four reporte-tarjetas" wire:key="tarjetas-{{ $pestana }}">
        @if ($pestana === 'ventas')
            <x-reporte-tarjeta :etiqueta="__('Venta neta')" :valor="Decimal::bs($ventas['venta_neta'])" class="principal" data-test="tarjeta-neta">
                <x-reporte-variacion :variacion="$variacion" />
            </x-reporte-tarjeta>
            <x-reporte-tarjeta :etiqueta="__('Valor vendido')" :valor="Decimal::bs($ventas['valor_vendido'])" :activa="$vista === 'ventas'" wire:click="$set('vista', 'ventas')" data-test="tarjeta-ventas">
                {{ trans_choice(':n venta|:n ventas', $ventas['cantidad'], ['n' => $ventas['cantidad']]) }}
            </x-reporte-tarjeta>
            <x-reporte-tarjeta :etiqueta="__('Devoluciones')" :valor="Decimal::bs($ventas['devoluciones'])" :activa="$vista === 'devoluciones'" :peligro="$ventas['cantidad_devoluciones'] > 0"
                wire:click="$set('vista', 'devoluciones')" data-test="tarjeta-devoluciones">
                {{ trans_choice(':n devolución|:n devoluciones', $ventas['cantidad_devoluciones'], ['n' => $ventas['cantidad_devoluciones']]) }}
            </x-reporte-tarjeta>
            <x-reporte-tarjeta :etiqueta="__('Cotizaciones pendientes')" :valor="$cotizaciones" :href="$verPedidos ? route('pedidos.index', ['pestana' => 'cotizaciones']) : null" data-test="tarjeta-cotizaciones">
                {{ __('A hoy · todavía no son ventas') }}
            </x-reporte-tarjeta>
        @elseif ($pestana === 'cobros')
            <x-reporte-tarjeta :etiqueta="__('Total cobrado')" :valor="Decimal::bs($cobros['total'])" class="principal" :activa="$medio === 'todos'" wire:click="$set('medio', 'todos')" data-test="tarjeta-cobrado">
                <x-reporte-variacion :variacion="$variacion" />
            </x-reporte-tarjeta>
            <x-reporte-tarjeta :etiqueta="__('Efectivo')" :valor="Decimal::bs($cobros['efectivo'])" :activa="$medio === 'efectivo'" wire:click="$set('medio', 'efectivo')" data-test="tarjeta-efectivo">
                {{ __('Billetes y monedas') }}
            </x-reporte-tarjeta>
            <x-reporte-tarjeta :etiqueta="__('Electrónico')" :valor="Decimal::bs($cobros['electronico'])" :activa="$medio === 'electronico'" wire:click="$set('medio', 'electronico')" data-test="tarjeta-electronico">
                {{ __('QR, tarjeta y transferencia') }}
            </x-reporte-tarjeta>
            <x-reporte-tarjeta :etiqueta="__('Cobrado de créditos')" :valor="Decimal::bs($deCreditos)" :activa="$medio === 'creditos'" wire:click="$set('medio', 'creditos')" data-test="tarjeta-creditos">
                {{ __('Abonos, ya incluidos en el total') }}
            </x-reporte-tarjeta>
        @elseif ($pestana === 'inventario')
            <x-reporte-tarjeta :etiqueta="__('Reponer pronto')" :valor="Decimal::formatear($inventario['reponer'])" :peligro="$inventario['reponer'] > 0" :activa="$existencias === 'reponer'" wire:click="$set('existencias', 'reponer')" data-test="tarjeta-reponer">
                {{ __('En o bajo su mínimo') }}
            </x-reporte-tarjeta>
            <x-reporte-tarjeta :etiqueta="__('Sin stock')" :valor="Decimal::formatear($inventario['agotados'])" :peligro="$inventario['agotados'] > 0" :activa="$existencias === 'agotados'" wire:click="$set('existencias', 'agotados')" data-test="tarjeta-agotados">
                {{ __('Se agotaron') }}
            </x-reporte-tarjeta>
            <x-reporte-tarjeta :etiqueta="__('Todo el inventario')" :valor="Decimal::formatear($inventario['todo'])" :activa="$existencias === 'todo'" wire:click="$set('existencias', 'todo')" data-test="tarjeta-todo">
                {{ $conSucursal ? __('Contando cada sucursal') : __('En esta sucursal') }}
            </x-reporte-tarjeta>
            @if ($lotes !== null)
                <x-reporte-tarjeta :etiqueta="__('Lotes por vencer')" :valor="Decimal::formatear($lotes['proximos'])" :href="route('inventario.vencimientos', ['estado' => $lotes['vencidos'] > 0 ? 'vencidos' : '30'])" data-test="tarjeta-lotes">
                    @if ($lotes['vencidos'] > 0)<b class="danger-text">{{ trans_choice(':count lote vencido con stock|:count lotes vencidos con stock', $lotes['vencidos']) }}</b>@else{{ __('En los próximos 30 días') }}@endif
                </x-reporte-tarjeta>
            @endif
        @else
            <x-reporte-tarjeta :etiqueta="__('Por cobrar')" :valor="Decimal::bs($creditos['pendiente'])" class="principal" :activa="$saldos === 'todos'" wire:click="$set('saldos', 'todos')" data-test="tarjeta-por-cobrar">
                {{ __('Todos los saldos') }}
            </x-reporte-tarjeta>
            <x-reporte-tarjeta :etiqueta="__('Vencido')" :valor="Decimal::bs($creditos['vencido'])" :peligro="Decimal::comparar($creditos['vencido'], '0', 2) > 0" :activa="$saldos === 'vencidos'" wire:click="$set('saldos', 'vencidos')" data-test="tarjeta-vencido">
                {{ __('Pasó la fecha de pago') }}
            </x-reporte-tarjeta>
            <x-reporte-tarjeta :etiqueta="__('Vencen en 7 días')" :valor="$vencenSemana" :activa="$saldos === 'semana'" wire:click="$set('saldos', 'semana')" data-test="tarjeta-semana">
                {{ __('Para recordar el pago') }}
            </x-reporte-tarjeta>
            <x-reporte-tarjeta :etiqueta="__('Clientes con saldo')" :valor="$creditos['clientes']" :activa="$saldos === 'clientes'" wire:click="$set('saldos', 'clientes')" data-test="tarjeta-clientes">
                {{ __('Cuánto debe cada uno') }}
            </x-reporte-tarjeta>
        @endif
    </div>

    {{-- Avisos: solo aparecen cuando hay algo que revisar. --}}
    @if ($pestana === 'cobros' && $cierres !== null && $cierres['faltantes'] + $cierres['sobrantes'] > 0)
        <div class="notice reporte-aviso" data-test="aviso-cierres"><x-icon name="status-alert" /><div>
            <b>{{ trans_choice(':n cierre de caja no cuadró|:n cierres de caja no cuadraron', $cierres['faltantes'] + $cierres['sobrantes'], ['n' => $cierres['faltantes'] + $cierres['sobrantes']]) }}</b>
            <p>{{ __('Con faltante: :faltantes · con sobrante: :sobrantes · diferencia total :total.', ['faltantes' => $cierres['faltantes'], 'sobrantes' => $cierres['sobrantes'], 'total' => Decimal::bs($cierres['total'])]) }}</p>
        </div><a class="btn soft sm" href="{{ route('caja', array_filter(['sucursal' => $sucursal]) + match (true) { in_array($rango, ['mes', 'mes_pasado'], true) => ['periodo' => 'mes', 'fecha' => $periodo->hasta->format('Y-m-d')], $periodo->esUnDia() => ['fecha' => $periodo->hasta->format('Y-m-d')], default => [] }) }}">{{ __('Ver caja y arqueo') }} <x-icon name="arrow" size="sm" /></a></div>
    @elseif ($pestana === 'creditos' && Decimal::comparar($deudaVencida, '0', 2) > 0)
        <div class="notice reporte-aviso" data-test="aviso-deuda"><x-icon name="status-alert" /><div>
            <b>{{ __('Debes :importe a proveedores con la fecha vencida', ['importe' => Decimal::bs($deudaVencida)]) }}</b>
            <p>{{ __('No se resta de lo que te deben: es otra cuenta.') }}</p>
        </div><a class="btn soft sm" href="{{ route('cuentas-pagar.index', array_filter(['estado' => 'vencidas', 'sucursal' => $sucursal])) }}">{{ __('Ver cuentas por pagar') }} <x-icon name="arrow" size="sm" /></a></div>
    @endif

    @php([$titulo, $ayuda] = match (true) {
        $pestana === 'ventas' && $vista === 'devoluciones' => [__('Devoluciones del período'), __('Cuentan el día en que se registran, aunque la venta sea de otro período.')],
        $pestana === 'ventas' => [__('Ventas del período'), __('Vendido ≠ cobrado: aquí está lo vendido; el dinero recibido está en Cobros.')],
        $pestana === 'cobros' && $medio === 'efectivo' => [__('Cobros en efectivo'), __('En los pagos mixtos, solo la parte en efectivo.')],
        $pestana === 'cobros' && $medio === 'electronico' => [__('Cobros electrónicos'), __('En los pagos mixtos, solo la parte electrónica.')],
        $pestana === 'cobros' && $medio === 'creditos' => [__('Abonos de créditos'), __('Pagos de ventas a crédito y cuentas por cobrar, el día en que se recibieron.')],
        $pestana === 'cobros' => [__('Todos los cobros'), __('Dinero recibido, el día en que entró. Cada pago figura una sola vez.')],
        $pestana === 'inventario' && $existencias === 'reponer' => [__('Reponer pronto'), __('Primero lo más urgente. Cada sucursal muestra solo lo que maneja.')],
        $pestana === 'inventario' && $existencias === 'agotados' => [__('Sin stock'), __('Lo que se agotó en las sucursales que lo manejan, tenga o no un mínimo.')],
        $pestana === 'inventario' => [__('Todo el inventario'), __('Lo que hay ahora en cada sucursal.')],
        $saldos === 'vencidos' => [__('Saldos vencidos'), __('Primero lo que venció hace más tiempo.')],
        $saldos === 'semana' => [__('Vencen en 7 días'), __('Desde hoy, primero lo que vence antes.')],
        $saldos === 'clientes' => [__('Clientes con saldo'), __('Primero quien debe más.')],
        default => [__('Saldos por cobrar'), __('Ventas a crédito y cuentas por cobrar con saldo, primero lo que vence antes.')],
    })
    <section class="card card-pad reporte-lista" aria-labelledby="reporte-titulo">
        <div class="card-head">
            <div><h2 class="heading" id="reporte-titulo">{{ $titulo }}</h2><p class="subtle">{{ $ayuda }}</p></div>
            <a class="btn soft sm" href="{{ route('reportes.exportar', $filtrosCsv) }}" data-test="exportar"><x-icon name="download" size="sm" /> {{ __('Exportar CSV') }}</a>
        </div>
        <div class="tool-row">
            <div class="search">
                <x-icon name="search" />
                <input class="input" type="search" wire:model.live.debounce.350ms="buscar" aria-label="{{ __('Buscar en el reporte') }}"
                    placeholder="{{ match (true) { $pestana === 'inventario' => __('Buscar producto o código...'), $pestana === 'ventas' && $vista === 'devoluciones' => __('Buscar devolución, venta, cliente o motivo...'), $pestana === 'creditos' => __('Buscar cliente, CI/NIT o número...'), default => __('Buscar venta, cliente o usuario...') } }}">
            </div>
            @if ($pestana === 'inventario' && $conMaterias)
                <div class="reporte-opciones" role="group" aria-label="{{ __('Productos o materias primas') }}" data-test="reporte-tipo">
                    @foreach (['productos' => 'Productos', 'materias' => 'Materias primas', 'ambos' => 'Ambos'] as $clave => $etiqueta)
                        <button type="button" @class(['active' => $tipo === $clave]) aria-pressed="{{ $tipo === $clave ? 'true' : 'false' }}" wire:click="$set('tipo', '{{ $clave }}')">{{ __($etiqueta) }}</button>
                    @endforeach
                </div>
            @endif
        </div>

        <div class="table-wrap" wire:loading.class="cargando" wire:target="pestana,vista,medio,existencias,tipo,saldos,sucursal,buscar,elegirRango">
            <table @class(['reporte-tabla-stock' => $pestana === 'inventario'])>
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
                    <thead><tr><th>{{ __('Producto') }}</th><th>{{ __('Existencias') }}</th><th class="solo-ancho">{{ __('Mínimo') }}</th><th>{{ $existencias === 'todo' ? __('Estado') : __('Faltan') }}</th></tr></thead>
                    <tbody>
                        @forelse ($filas as $fila)
                            @php([$stock, $minimo] = [(string) $fila->stock, (string) $fila->minimo])
                            @php($alerta = ListadoProductos::alerta($stock, $minimo))
                            @php($falta = Decimal::restar($minimo, $stock))
                            <tr wire:key="r-inv-{{ $fila->id }}-{{ $fila->sucursal_id }}">
                                <td><b>{{ $fila->nombre }}</b><small>{{ implode(' · ', array_filter([$fila->sku, $conSucursal ? $fila->sucursal : null, $clase === null && $fila->clase === Producto::CLASE_MATERIA_PRIMA ? __('Materia prima') : null])) }}</small></td>
                                <td><b @class(['danger-text' => $alerta === 'sin_stock'])>{{ Decimal::formatear($stock) }}</b> {{ $fila->abreviatura }}
                                    @if ($existencias !== 'todo' && Decimal::comparar($minimo, '0') > 0)
                                        {{-- Cuánto queda del mínimo, solo para dibujar la barra. --}}
                                        <span class="progress reporte-barra" aria-hidden="true"><span style="width:{{ max(0, min(100, (int) Decimal::dividir(Decimal::multiplicar($stock, '100'), $minimo, 0))) }}%"></span></span>
                                    @endif
                                </td>
                                <td class="solo-ancho">{{ Decimal::formatear($minimo) }}</td>
                                <td>
                                    @if ($existencias === 'todo')
                                        <span @class(['badge', 'info' => $alerta === 'normal', 'danger' => $alerta === 'sin_stock', 'warning' => $alerta === 'bajo'])>{{ ListadoProductos::etiquetaAlerta($stock, $minimo) }}</span>
                                    @elseif (Decimal::comparar($minimo, '0') <= 0)
                                        <span class="subtle">{{ __('Sin mínimo') }}</span>
                                    @elseif (Decimal::comparar($falta, '0') > 0)
                                        <b>{{ Decimal::formatear($falta) }}</b> {{ $fila->abreviatura }}
                                    @else
                                        <span class="subtle">{{ __('Justo en el mínimo') }}</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4"><div class="empty">{{ match (true) {
                                trim($buscar) !== '' || $existencias === 'todo' => __('Sin productos para mostrar.'),
                                $existencias === 'reponer' => __('Nada por reponer: todo está sobre su mínimo.'),
                                default => __('Nada agotado: todo lo que manejas tiene stock.'),
                            } }}</div></td></tr>
                        @endforelse
                    </tbody>
                @elseif ($saldos === 'clientes')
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
                    <thead><tr><th>{{ __('Documento') }}</th><th>{{ __('Cliente') }}</th><th>{{ __('Vencimiento') }}</th><th>{{ __('Importe') }}</th><th>{{ __('Cobrado') }}</th><th>{{ __('Saldo') }}</th></tr></thead>
                    <tbody>
                        @forelse ($filas as $fila)
                            @php($vence = $fila->vencimiento ? Carbon::parse($fila->vencimiento) : null)
                            @php($dias = $vence === null ? null : (int) Carbon::parse($hoy)->diffInDays($vence, false))
                            <tr wire:key="r-cred-{{ $fila->tipo }}-{{ $fila->id }}">
                                <td><a class="link" href="{{ $fila->tipo === 'venta' ? route('creditos.historial', $fila->id) : route('creditos.cuenta', $fila->id) }}">{{ $fila->tipo === 'venta' ? 'V-' : 'CXC-' }}{{ str_pad((string) $fila->numero, 5, '0', STR_PAD_LEFT) }}</a><small>{{ Carbon::parse($fila->fecha)->format('d/m/Y') }}@if ($conSucursal) · {{ $fila->sucursal }}@endif</small>@if ($fila->concepto)<small>{{ $fila->concepto }}</small>@endif</td>
                                <td>{{ $fila->cliente ?? __('Sin cliente') }}</td>
                                <td>{{ $vence?->format('d/m/Y') ?? '—' }}@if ($dias !== null)<small @class(['danger-text' => $dias < 0])>{{ match (true) {
                                    $dias < 0 => trans_choice('hace :n día|hace :n días', abs($dias), ['n' => abs($dias)]),
                                    $dias === 0 => __('hoy'),
                                    default => trans_choice('en :n día|en :n días', $dias, ['n' => $dias]),
                                } }}</small>@endif</td>
                                <td>{{ Decimal::bs((string) $fila->importe) }}</td>
                                <td>{{ Decimal::bs((string) $fila->cobrado) }}</td>
                                <td><b class="accent-text">{{ Decimal::bs((string) $fila->saldo) }}</b>@if (Decimal::comparar((string) $fila->vencido, '0', 2) > 0 && Decimal::comparar((string) $fila->vencido, (string) $fila->saldo, 2) !== 0)<small class="danger-text">{{ __('Vencido :importe', ['importe' => Decimal::bs((string) $fila->vencido)]) }}</small>@endif</td>
                            </tr>
                        @empty
                            <tr><td colspan="6"><div class="empty">{{ match (true) {
                                trim($buscar) !== '' => __('Sin resultados para lo que buscas.'),
                                $saldos === 'vencidos' => __('Nadie tiene pagos vencidos.'),
                                $saldos === 'semana' => __('Ningún pago vence en los próximos 7 días.'),
                                default => __('No hay saldos pendientes.'),
                            } }}</div></td></tr>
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
