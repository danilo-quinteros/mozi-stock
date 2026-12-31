@use('App\Support\Decimal')
@use('App\Enums\TipoPrecio')
@use('App\Enums\ModoFacturacion')
@use('App\Domain\Catalogo\Consultas\ListadoProductos')
@assets
@vite(['resources/css/pos.css', 'resources/js/pos.js'])
@endassets
@php
    // Color estable por producto para la miniatura sin imagen.
    $tonos = ['#e58b43', '#73c596', '#5cadd0', '#d0a35e', '#c56b42', '#9a86d6'];
    $tono = fn ($producto) => $tonos[$producto->id % count($tonos)];
    $iniciales = fn ($producto) => mb_strtoupper(mb_substr($producto->nombre, 0, 2));
    $articulos = array_reduce($filas, fn (string $suma, array $fila) => Decimal::sumar($suma, $fila['cantidad'] ?? '0'), '0');
    $mensajes = array_values(array_unique(array_merge($erroresVivos, $errors->all())));
    $listo = $filas !== [] && $erroresVivos === [] && $pago !== null;
    $pestanaActiva = collect($pestanas)->firstWhere('id', $ventaActiva);
    $etiquetaVenta = fn (array $p) => __('Venta :numero', ['numero' => $p['numero']]);
@endphp
<div class="pos" data-pos x-data="{ atajos: false }"
    @pos-producto-agregado.window="window.sonarTrin?.()"
    @venta-finalizada.window="window.sonarTrinTrin?.(); $nextTick(() => { window.scrollTo({ top: 0, behavior: 'smooth' }); document.getElementById('contenido')?.scrollTo({ top: 0, behavior: 'smooth' }); })">
    <div class="pos-head">
        <div>
            <div class="eyebrow">{{ __('Vender es más fácil con MoziStock') }}</div>
            <h1>{{ __('Punto de venta') }} <span class="accent-text">POS</span></h1>
            <p class="lead">{{ __('Encuentra tus productos, cobra y sigue vendiendo. Todo en una sola pantalla.') }}</p>
        </div>
        <div class="pos-head-right">
            @if ($cajaActual)
                {{-- Quien supervisa cajas elige con qué caja vende; puede tener varias abiertas a la vez. --}}
                @php
                    $eligeCaja = $cajasDisponibles->count() > 1;
                @endphp
                @if ($eligeCaja)
                    <label class="pos-pill pos-branch" title="{{ __('Caja con la que vendes') }}">
                        <x-icon name="pos" size="sm" />
                        <select wire:model.live="pos_caja_id" aria-label="{{ __('Caja de venta') }}">
                            @foreach ($cajasDisponibles as $opcion)
                                <option value="{{ $opcion->id }}">{{ $opcion->nombre }} · {{ $opcion->turnoActivo ? __('abierta') : __('cerrada') }}</option>
                            @endforeach
                        </select>
                    </label>
                @endif
                @if ($turnoActual)
                    <button type="button" class="pos-pill" wire:click="abrirModalCierre" title="{{ __('Turno activo. Clic para arquear y cerrar.') }}">
                        <span style="display:inline-block;width:8px;height:8px;border-radius:50%;background:#22c55e;margin-right:4px"></span>
                        @unless ($eligeCaja)<span>{{ $cajaActual->nombre }}</span>@endunless
                        <small style="opacity:0.75;margin-left:4px">#{{ $turnoActual->id }} ({{ $turnoActual->usuarioApertura->name }})</small>
                        <span class="badge soft sm" style="margin-left:6px;font-size:11px">{{ __('Cerrar turno') }}</span>
                    </button>
                @else
                    <button type="button" class="pos-pill" wire:click="iniciarAperturaTurno" title="{{ __('Sin turno. Clic para abrir turno.') }}">
                        <span style="display:inline-block;width:8px;height:8px;border-radius:50%;background:#eab308;margin-right:4px"></span>
                        @unless ($eligeCaja)<span>{{ $cajaActual->nombre }}</span>@endunless
                        <small style="color:#eab308;margin-left:4px">{{ __('Abrir turno') }}</small>
                    </button>
                @endif
            @endif
            <button type="button" class="pos-pill" @click="atajos = true"><x-icon name="info" size="sm" /> {{ __('Atajos') }}</button>
            <label class="pos-pill pos-branch">
                <x-icon name="store" size="sm" />
                @if ($eligeSucursal && $sucursales->count() > 1)
                    <select wire:model.live="sucursal_id" aria-label="{{ __('Sucursal de venta') }}">
                        @foreach ($sucursales as $opcion)
                            <option value="{{ $opcion->id }}">{{ $opcion->nombre }}</option>
                        @endforeach
                    </select>
                @else
                    <span>{{ $sucursales->first()->nombre ?? __('Sin sucursal') }}</span>
                @endif
            </label>
        </div>
    </div>
    @error('sucursal_id')<div class="notice" style="margin-bottom:16px" role="alert"><x-icon name="status-alert" /><div><p>{{ $message }}</p></div></div>@enderror

    @if ($ultimaVenta)
        @php
            $facturaValida = $ultimaVenta->factura?->estado === \App\Enums\EstadoFactura::Validada;
            $urlImprimirRollo = $facturaValida
                ? route('facturas.imprimir', ['factura' => $ultimaVenta->factura, 'formato' => 'rollo', 'autoprint' => 1])
                : route('pedidos.imprimir', ['pedido' => $ultimaVenta->pedido_id, 'formato' => 'rollo', 'autoprint' => 1]);
        @endphp
        <div class="pos-last" role="status">
            <x-icon name="status-ok" />
            <span>{{ __('Última venta :codigo · :total', ['codigo' => $ultimaVenta->codigo(), 'total' => Decimal::bs($ultimaVenta->total)]) }}@if (Decimal::comparar($ultimaVenta->saldo_pendiente, '0', 2) > 0) · {{ __('saldo a crédito :saldo', ['saldo' => Decimal::bs($ultimaVenta->saldo_pendiente)]) }}@endif</span>
            <div style="display:inline-flex; align-items:center; gap:8px;">
                <button type="button" class="btn soft sm" onclick="window.imprimirTicketDirecto('{{ $urlImprimirRollo }}')" title="{{ __('Imprimir ticket en rollo') }}">
                    <x-icon name="print" size="sm" /> {{ __('Imprimir') }}
                </button>
                <a class="btn ghost sm" href="{{ route('ventas.ver', $ultimaVenta) }}" target="_blank" rel="noopener">{{ __('Ver venta') }}</a>
            </div>
        </div>
    @endif

    <div class="pos-layout">
        <div class="pos-products">
            <section class="card" aria-labelledby="pos-catalogo">
                <div class="pos-toolbar">
                    <div class="pos-toolbar-head">
                        <div><div class="pos-title" id="pos-catalogo">{{ __('Catálogo de productos') }}</div><div class="pos-sub">{{ __('Selecciona o escanea para agregar a la venta') }}</div></div>
                        <span class="pos-count">{{ trans_choice(':count producto|:count productos', $totalProductos) }}</span>
                    </div>
                    {{-- Escáner: Enter agrega por código de barras o SKU; las lecturas van en cola (ver inventario/partials/buscador). --}}
                    <div class="pos-search"
                        x-data="{
                            texto: @js($busqueda),
                            cola: [],
                            ocupado: false,
                            agregar(forzado = null) {
                                const valor = (forzado ?? this.texto).trim();
                                if (valor === '') return;
                                this.texto = '';
                                this.cola.push(valor);
                                this.procesar();
                                this.$nextTick(() => this.$refs.buscador?.focus());
                            },
                            async procesar() {
                                if (this.ocupado) return;
                                this.ocupado = true;
                                while (this.cola.length > 0) {
                                    const valor = this.cola.shift();
                                    const agregado = await $wire.agregarDesdeBuscador(valor);
                                    if (! agregado && this.texto === '') this.texto = valor;
                                }
                                this.ocupado = false;
                                this.$nextTick(() => this.$refs.buscador?.focus());
                            },
                            limpiar() {
                                this.texto = '';
                                $wire.set('busqueda', '');
                                this.$nextTick(() => this.$refs.buscador?.focus());
                            },
                        }"
                        @mozistock-scan.window="agregar($event.detail.codigo)">
                        <label class="pos-searchbox">
                            <x-icon name="search" />
                            <input x-ref="buscador" data-pos-buscar type="search" autocomplete="off" spellcheck="false" autofocus
                                placeholder="{{ __('Buscar por producto, código de barras...') }}" aria-label="{{ __('Buscar o escanear producto') }}"
                                x-model="texto" @input.debounce.250ms="$wire.set('busqueda', texto)"
                                @keydown.enter.prevent="agregar()" @keydown.escape.prevent="limpiar()">
                            <span class="pos-kbd">F2</span>
                        </label>
                    </div>
                    @if ($mensajeCaptura)<p class="pos-capture" role="status">{{ $mensajeCaptura }}</p>@endif
                    @php
                        $sinFiltros = $categoria === null && ! $stockBajo && $presentacion === null;
                    @endphp
                    <div class="pos-categories" role="group" aria-label="{{ __('Filtros del catálogo') }}">
                        <button type="button" class="pos-category {{ $sinFiltros ? 'active' : '' }}" aria-pressed="{{ $sinFiltros ? 'true' : 'false' }}" wire:click="filtrarCategoria">{{ __('Todos') }}</button>
                        @if ($sucursal_id !== null)
                            <button type="button" class="pos-category {{ $stockBajo ? 'active' : '' }}" aria-pressed="{{ $stockBajo ? 'true' : 'false' }}" wire:click="alternarStockBajo" data-test="pos-stock-bajo">{{ __('Stock bajo') }}</button>
                        @endif
                        @if ($vendeAGranel)
                            @foreach ([ListadoProductos::A_GRANEL => __('Granel'), ListadoProductos::ENVASADO => __('Envasado')] as $valor => $texto)
                                <button type="button" class="pos-category {{ $presentacion === $valor ? 'active' : '' }}" aria-pressed="{{ $presentacion === $valor ? 'true' : 'false' }}" wire:key="pos-presentacion-{{ $valor }}" wire:click="filtrarPresentacion('{{ $valor }}')" data-test="pos-{{ $valor }}">{{ $texto }}</button>
                            @endforeach
                        @endif
                        @if ($categorias->isNotEmpty())<span class="pos-category-sep" aria-hidden="true"></span>@endif
                        @foreach ($categorias as $opcion)
                            <button type="button" class="pos-category {{ $categoria === (string) $opcion->id ? 'active' : '' }}" aria-pressed="{{ $categoria === (string) $opcion->id ? 'true' : 'false' }}" wire:key="pos-categoria-{{ $opcion->id }}" wire:click="filtrarCategoria({{ $opcion->id }})">{{ $opcion->nombre }}</button>
                        @endforeach
                    </div>
                </div>
                <div class="pos-grid" aria-live="polite" wire:loading.class="is-loading" wire:target="busqueda,filtrarCategoria,alternarStockBajo,filtrarPresentacion,sucursal_id,verMas">
                    @forelse ($productos as $producto)
                        @if ($producto instanceof \App\Models\Modelo)
                            {{-- Tallas y colores (V2): el modelo abre el selector con el stock de cada combinación. --}}
                            @php
                                $resumen = $resumenModelos[$producto->id] ?? ['variantes' => 0, 'stock' => '0', 'sin_control' => 0];
                                $alerta = $resumen['sin_control'] >= $resumen['variantes'] ? 'sin_control'
                                    : ($resumen['sin_control'] === 0 && Decimal::comparar($resumen['stock'], '0') <= 0 ? 'sin_stock' : 'normal');
                                $agregado = $enVenta['modelos'][$producto->id] ?? null;
                            @endphp
                            <button type="button" @class(['pos-product', 'en-venta' => $agregado !== null]) wire:key="pos-modelo-{{ $producto->id }}" wire:click="abrirSelector({{ $producto->id }})"
                                @disabled($alerta === 'sin_stock' && ! $sinStockPermitido($producto)) aria-label="{{ __('Elegir combinación de :producto', ['producto' => $producto->nombre]) }}{{ $agregado === null ? '' : '. '.__('Agregado: :cantidad', ['cantidad' => Decimal::formatear($agregado)]) }}" data-test="pos-modelo-{{ $producto->id }}">
                                <span class="pos-stock {{ $alerta }}"><i></i> {{ match ($alerta) {
                                    'sin_stock' => __('Sin stock'),
                                    'sin_control' => __('Sin control'),
                                    default => __(':cantidad disp.', ['cantidad' => Decimal::formatear($resumen['stock'])]),
                                } }}</span>
                                <span class="pos-visual" style="--tono:{{ $tono($producto) }}">
                                    @if ($producto->imagen_path)
                                        <img src="{{ route('productos.modelos.imagen', $producto) }}" alt="" loading="lazy">
                                    @else
                                        <span class="pos-initials">{{ $iniciales($producto) }}</span>
                                    @endif
                                    @if ($agregado !== null)
                                        <span class="pos-marca" data-test="pos-agregado-modelo-{{ $producto->id }}"><x-icon name="check" size="sm" /> {{ __('Agregado: :cantidad', ['cantidad' => Decimal::formatear($agregado)]) }}</span>
                                    @endif
                                </span>
                                <span class="pos-name">{{ $producto->nombre }}</span>
                                <span class="pos-sku">{{ $producto->categoria->nombre ?? __('Sin categoría') }} · <span class="pos-combinaciones">{{ trans_choice(':count combinación|:count combinaciones', $resumen['variantes']) }}</span></span>
                                <span class="pos-bottom">
                                    <span class="pos-price"><small>Bs </small>{{ Decimal::formatear($producto->precio_consumidor, 2, 2) }}</span>
                                    <span class="pos-add"><x-icon name="plus" size="sm" /></span>
                                </span>
                            </button>
                            @continue
                        @endif
                        @php
                            $alerta = ListadoProductos::alerta((string) $producto->stock, (string) $producto->minimo, $producto->controla_stock);
                            // Ya está en la venta activa: la tarjeta se marca con la cantidad agregada.
                            $agregado = $enVenta['productos'][$producto->id] ?? null;
                        @endphp
                        <button type="button" @class(['pos-product', 'en-venta' => $agregado !== null]) wire:key="pos-producto-{{ $producto->id }}" wire:click="agregarProducto({{ $producto->id }})"
                            @disabled($alerta === 'sin_stock' && ! $sinStockPermitido($producto)) aria-label="{{ __('Agregar :producto', ['producto' => $producto->nombre]) }}{{ $agregado === null ? '' : '. '.__('Agregado: :cantidad', ['cantidad' => Decimal::formatear($agregado)]) }}">
                            <span class="pos-stock {{ $alerta }}"><i></i> {{ match ($alerta) {
                                'sin_stock' => __('Sin stock'),
                                'sin_control' => $producto->es_servicio ? __('Servicio') : __('Sin control'),
                                default => __(':cantidad disp.', ['cantidad' => Decimal::formatear($producto->stock)]),
                            } }}</span>
                            <span class="pos-visual" style="--tono:{{ $tono($producto) }}">
                                @if ($producto->imagen_path)
                                    <img src="{{ route('productos.imagen', $producto) }}" alt="" loading="lazy">
                                @else
                                    <span class="pos-initials">{{ $iniciales($producto) }}</span>
                                @endif
                                @if ($agregado !== null)
                                    <span class="pos-marca" data-test="pos-agregado-{{ $producto->id }}"><x-icon name="check" size="sm" /> {{ __('Agregado: :cantidad', ['cantidad' => Decimal::formatear($agregado)]) }}</span>
                                @endif
                            </span>
                            <span class="pos-name">{{ $producto->nombre }}</span>
                            <span class="pos-sku">@if ($producto->marca){{ $producto->marca }} · @endif{{ $producto->categoria->nombre ?? __('Sin categoría') }} · {{ $producto->sku }}</span>
                            <span class="pos-bottom">
                                <span class="pos-price"><small>Bs </small>{{ Decimal::formatear($producto->precio_consumidor, 2, 2) }}</span>
                                <span class="pos-add"><x-icon name="plus" size="sm" /></span>
                            </span>
                        </button>
                    @empty
                        <div class="pos-empty"><x-icon name="search" /><b>{{ __('No encontramos productos') }}</b><span>{{ $sinFiltros ? __('Prueba con otro nombre o código.') : __('Prueba con otro nombre o quita los filtros con «Todos».') }}</span></div>
                    @endforelse
                </div>
                @if ($productos->count() < $totalProductos)
                    <div class="pos-more"><button type="button" class="btn ghost sm" wire:click="verMas">{{ __('Ver más productos') }}</button></div>
                @endif
            </section>
            <div class="pos-tip"><x-icon name="info" size="sm" /><span>{!! __('<b>Consejo:</b> usa un lector de código de barras o presiona <b>F2</b> para buscar. Si escaneas el mismo producto, se suma al carrito.') !!}</span></div>
        </div>

        <section class="card pos-checkout" aria-labelledby="pos-venta">
            <div class="pos-check-head">
                <div>
                    <div class="pos-title" id="pos-venta">{{ __('Venta actual') }}</div>
                    <div class="pos-receipt">{{ __('El número se asigna al confirmar') }} <span style="color:var(--border)">·</span> <span class="ok">{{ $pestanaActiva ? __('Venta :numero', ['numero' => $pestanaActiva['numero']]) : __('Nueva venta') }}</span></div>
                </div>
                <button type="button" class="pos-clear" wire:click="vaciar" @disabled($filas === [])><x-icon name="trash" size="sm" /> {{ __('Vaciar') }}</button>
            </div>

            <div class="pos-client">
                <span class="pos-client-icon"><x-icon name="user" /></span>
                <div class="pos-client-body">
                    <label class="pos-client-label" for="pos-cliente">{{ __('CLIENTE') }}</label>
                    @if ($cliente)
                        <b>{{ $cliente->nombre }}</b>
                        @if ($cliente->documento)<small>{{ __('CI/NIT :documento', ['documento' => $cliente->documento]) }}</small>@endif
                    @else
                        <input id="pos-cliente" type="search" autocomplete="off" placeholder="{{ __('Buscar por nombre o CI/NIT (Consumidor final)...') }}" wire:model.live.debounce.300ms="buscarCliente">
                    @endif
                </div>
                @if ($cliente)
                    <button type="button" class="icon-action" wire:click="quitarCliente" aria-label="{{ __('Quitar cliente') }}" title="{{ __('Quitar cliente') }}"><x-icon name="x" size="sm" /></button>
                @else
                    <button type="button" class="icon-action" wire:click="nuevoCliente" aria-label="{{ __('Registrar cliente') }}" title="{{ __('Registrar cliente') }}"><x-icon name="plus" size="sm" /></button>
                @endif
                @if (! $cliente && $clientesEncontrados->isNotEmpty())
                    <div class="search-results open" role="listbox">
                        @foreach ($clientesEncontrados as $opcion)
                            <button type="button" class="search-result" wire:key="pos-cliente-{{ $opcion->id }}" wire:click="seleccionarCliente({{ $opcion->id }})">
                                <span><b>{{ $opcion->nombre }}</b><small>{{ $opcion->documento ? __('CI/NIT :documento', ['documento' => $opcion->documento]) : __('Sin documento') }}</small></span>
                            </button>
                        @endforeach
                    </div>
                @elseif (! $cliente && mb_strlen(trim($buscarCliente)) >= 2)
                    <div class="search-results open" role="status" data-test="sin-clientes">
                        <div class="search-result search-result-vacio"><span><b>{{ __('Cliente no encontrado') }}</b><small>{{ __('Revisa el nombre o el CI/NIT, o regístralo con +.') }}</small></span></div>
                    </div>
                @endif
            </div>
            @error('cliente_id')<p class="auth-error pos-client-error" role="alert">{{ $message }}</p>@enderror

            <div class="pos-cart-head"><b>{{ __('Productos agregados') }}</b><span class="pos-cart-count">{{ __(':cantidad artículos', ['cantidad' => Decimal::formatear($articulos)]) }}</span></div>
            <div class="pos-items" aria-live="polite">
                @forelse ($filas as $fila)
                    @php
                        $i = $fila['indice'];
                        $producto = $fila['producto'];
                        $neto = $calculo['por_indice'][$i]['total'] ?? null;
                        $falta = $fila['cantidad'] !== null && $fila['stock'] !== null && Decimal::comparar($fila['stock'], $fila['cantidad']) < 0;
                    @endphp
                    <div class="pos-item" wire:key="pos-linea-{{ $i }}-{{ $producto->id }}">
                        <span class="pos-item-img" style="--tono:{{ $tono($producto) }}">
                            @if ($producto->tieneFoto())
                                <img src="{{ route('productos.imagen', $producto) }}" alt="" loading="lazy">
                            @else
                                <span>{{ $iniciales($producto) }}</span>
                            @endif
                        </span>
                        <div class="pos-item-info">
                            <div class="pos-item-name"><b>{{ $producto->nombre }}</b><strong>{{ $neto === null ? '—' : Decimal::bs($neto) }}</strong></div>
                            <div class="pos-item-unit">@if ($producto->marca){{ $producto->marca }} · @endif{{ $fila['precio'] === null ? __('Sin precio en esta lista') : __(':precio c/u', ['precio' => Decimal::bs($fila['precio'])]) }} · {{ $producto->unidadStock() }}</div>
                            <div class="pos-item-mini">
                                <select class="pos-tiny" aria-label="{{ __('Lista de precio de :producto', ['producto' => $producto->nombre]) }}" wire:model.live="lineas.{{ $i }}.tipo_precio">
                                    @foreach (TipoPrecio::cases() as $tipo)
                                        <option value="{{ $tipo->value }}" @disabled($producto->{$tipo->columna()} === null)>{{ $tipo->etiqueta() }}</option>
                                    @endforeach
                                </select>
                                <div class="pos-qty">
                                    <button type="button" wire:click="sumar({{ $i }}, -1)" aria-label="{{ __('Disminuir cantidad de :producto', ['producto' => $producto->nombre]) }}">−</button>
                                    <input type="text" inputmode="decimal" aria-label="{{ __('Cantidad de :producto', ['producto' => $producto->nombre]) }}" wire:model.live.debounce.400ms="lineas.{{ $i }}.cantidad">
                                    <button type="button" wire:click="sumar({{ $i }}, 1)" aria-label="{{ __('Aumentar cantidad de :producto', ['producto' => $producto->nombre]) }}">+</button>
                                </div>
                            </div>
                            @if ($falta)<span class="pos-item-warn">{{ __('Stock disponible: :cantidad', ['cantidad' => Decimal::formatear($fila['stock'])]) }}</span>@endif
                        </div>
                    </div>
                @empty
                    <div class="pos-cart-empty"><x-icon name="cart" /><b>{{ __('Tu venta está vacía') }}</b><span>{{ __('Selecciona productos del catálogo para empezar.') }}</span></div>
                @endforelse
            </div>

            <div class="pos-below">
                <div class="pos-line"><span>{{ __('Subtotal') }}</span><strong>{{ Decimal::bs($calculo['subtotal'] ?? '0') }}</strong></div>
                <div class="pos-discount">
                    <span>{{ __('Descuento global') }}</span>
                    <div class="pos-discount-controls">
                        <select aria-label="{{ __('Tipo de descuento global') }}" wire:model.live="descuento_global_tipo">
                            <option value="bs">{{ __('Bs') }}</option>
                            <option value="pct">%</option>
                        </select>
                        <input type="text" inputmode="decimal" aria-label="{{ __('Valor del descuento global') }}" wire:model.live.debounce.400ms="descuento_global_valor">
                    </div>
                </div>
                @if ($calculo && Decimal::comparar($calculo['descuento_global'], '0', 2) > 0)
                    <div class="pos-line"><span>{{ __('Descuento') }}</span><strong>− {{ Decimal::bs($calculo['descuento_global']) }}</strong></div>
                @endif
                <div class="pos-grand"><span>{{ __('Total de la venta') }}</span><strong>{{ Decimal::bs($calculo['total'] ?? '0') }}</strong></div>

                <div class="pos-pay-title"><strong>{{ __('Método de pago') }}</strong><span>{{ __('Cobro rápido') }}</span></div>
                <div class="pos-methods" role="group" aria-label="{{ __('Método de pago') }}">
                    @foreach (['efectivo' => ['Efectivo', 'cash'], 'electronico' => ['Electrónico', 'credit'], 'mixto' => ['Mixto', 'swap']] as $clave => [$titulo, $icono])
                        <button type="button" class="pos-method {{ $pago_metodo === $clave ? 'active' : '' }}" aria-pressed="{{ $pago_metodo === $clave ? 'true' : 'false' }}" wire:click="elegirMetodo('{{ $clave }}')"><x-icon :name="$icono" />{{ __($titulo) }}</button>
                    @endforeach
                </div>

                <div class="pos-toggle">
                    <div class="pos-toggle-copy"><x-icon name="history" size="sm" /><div><b>{{ __('Venta a crédito') }}</b><small>{{ __('Registrar cuota inicial y saldo pendiente') }}</small></div></div>
                    <button type="button" class="switch" role="switch" aria-checked="{{ $pago_en_cuotas ? 'true' : 'false' }}" aria-label="{{ __('Venta a crédito') }}" wire:click="alternarCredito"></button>
                </div>
                @if ($pago_en_cuotas)
                    <div class="pos-fields" style="margin-top:0">
                        <div class="pos-field">
                            <label for="pago_cuota_inicial">{{ __('Cuota inicial (Bs)') }}</label>
                            <input id="pago_cuota_inicial" type="text" inputmode="decimal" wire:model.live.debounce.400ms="pago_cuota_inicial">
                        </div>
                        <div class="pos-field"><span>{{ __('Saldo pendiente') }}</span><div class="pos-figure orange">{{ $saldo === null ? '—' : Decimal::bs($saldo) }}</div></div>
                        <div class="pos-field" style="grid-column:1/-1">
                            <label for="pago_vencimiento">{{ __('Vencimiento del saldo (opcional)') }}</label>
                            <input id="pago_vencimiento" type="date" wire:model="pago_vencimiento" min="{{ now()->timezone(config('mozistock.business_timezone'))->format('Y-m-d') }}">
                        </div>
                    </div>
                @endif

                @if ($pago_metodo === 'mixto')
                    <div class="pos-fields">
                        <div class="pos-field">
                            <label for="pago_efectivo">{{ __('Monto efectivo (Bs)') }}</label>
                            <input id="pago_efectivo" type="text" inputmode="decimal" wire:model.live.debounce.400ms="pago_efectivo">
                        </div>
                        <div class="pos-field">
                            <label for="pago_electronico">{{ __('Monto electrónico (Bs)') }}</label>
                            <input id="pago_electronico" type="text" inputmode="decimal" wire:model.live.debounce.400ms="pago_electronico">
                        </div>
                    </div>
                @elseif ($pago_metodo === 'efectivo')
                    <div class="pos-fields">
                        <div class="pos-field">
                            <label for="recibido">{{ __('Efectivo recibido (Bs)') }}</label>
                            <input id="recibido" type="text" inputmode="decimal" placeholder="{{ $pago ? Decimal::formatear($pago['monto'], 2, 2) : '' }}" wire:model.live.debounce.400ms="recibido">
                        </div>
                        <div class="pos-field"><span>{{ __('Cambio') }}</span><div class="pos-figure green">{{ $cambio === null ? '—' : Decimal::bs($cambio) }}</div></div>
                    </div>
                @else
                    <div class="pos-fields">
                        <div class="pos-field" style="grid-column:1/-1"><span>{{ __('Monto del cobro electrónico') }}</span><div class="pos-figure">{{ $pago ? Decimal::bs($pago['monto']) : '—' }}</div></div>
                    </div>
                @endif

                @if ($flujoEntrega !== null)
                    <div class="pos-entrega">
                        @if ($flujoEntrega === \App\Enums\Capacidad::Cocina)
                            <div class="pos-field pos-mesa">
                                <label for="nombreMesa">{{ __('Nombre o mesa') }}</label>
                                <input id="nombreMesa" type="text" maxlength="40" autocomplete="off" placeholder="{{ __('Ej.: Juan, Mesa 4') }}" wire:model="nombreMesa" data-nombre-mesa>
                            </div>
                        @endif
                        @include('livewire.despachos.casilla-entregado')
                    </div>
                @endif

                @if ($mensajes !== [])
                    <div class="pos-status error" role="alert">@foreach ($mensajes as $mensaje){{ $mensaje }}@if (! $loop->last)<br>@endif @endforeach</div>
                @elseif ($pago !== null)
                    <div class="pos-status ok">{{ $saldo !== null && Decimal::comparar($saldo, '0', 2) > 0 ? __('Saldo pendiente del crédito: :saldo.', ['saldo' => Decimal::bs($saldo)]) : __('Cobro listo para confirmar.') }}</div>
                @else
                    <div class="pos-status">{{ __('Agrega productos para comenzar la venta.') }}</div>
                @endif

                @if ($flujoEntrega !== null)
                    <div class="pos-entrega-resultado">@include('livewire.despachos.estado-resultante')</div>
                @endif

                {{-- Facturación SIAT: solo muestra el check si la empresa tiene SIAT habilitado y modo manual --}}
                @if ($fiscal && $fiscal['modo'] === ModoFacturacion::Manual)
                    <div class="pos-factura-check" style="margin-bottom:12px;">
                        <label class="row" style="cursor:pointer; display:inline-flex; align-items:center; gap:8px; font-weight:600; margin:0; user-select:none;">
                            <input type="checkbox" wire:model.live="emitirFactura" data-test="pos-check-factura">
                            <span>{{ __('Emitir factura SIAT') }}</span>
                        </label>
                    </div>
                @endif

                <button type="button" class="pos-complete" data-pos-confirmar wire:click="confirmar" wire:loading.attr="disabled" wire:target="confirmar" @disabled(! $listo)>
                    <x-icon name="check" /> {{ __('Confirmar venta') }} <span>F4</span>
                </button>
                <p class="pos-note">{!! __('Al confirmar se descuenta el stock de la sucursal y se registran <strong>únicamente los pagos recibidos</strong>.') !!}</p>
            </div>
        </section>
    </div>

    {{-- Ventas abiertas: cada pestaña es una venta independiente (productos, cliente y cobro) hasta confirmarla o
         cancelarla. Cambiar de pestaña no toca stock ni caja; solo «Confirmar venta» lo hace. --}}
    <nav class="pos-tabs" aria-label="{{ __('Ventas abiertas') }}" data-test="pos-ventas">
        <div class="pos-tabs-list" role="tablist">
            @foreach ($pestanas as $p)
                @php
                    $activa = $p['id'] === $ventaActiva;
                    $conProductos = Decimal::comparar($p['articulos'], '0') > 0;
                @endphp
                <div class="pos-tab {{ $activa ? 'active' : '' }}" wire:key="pos-venta-{{ $p['id'] }}">
                    <button type="button" class="pos-tab-main" role="tab" aria-selected="{{ $activa ? 'true' : 'false' }}"
                        wire:click="cambiarVenta('{{ $p['id'] }}')" title="{{ $etiquetaVenta($p) }}{{ $p['cliente'] ? ' · '.$p['cliente'] : '' }}">
                        <span class="pos-tab-dot {{ $conProductos ? 'busy' : '' }}" aria-hidden="true"></span>
                        <span class="pos-tab-text">
                            <b>{{ $etiquetaVenta($p) }}</b>
                            <small>{{ $p['cliente'] ? $p['cliente'].' · ' : '' }}{{ $conProductos
                                ? __(':cantidad art.', ['cantidad' => Decimal::formatear($p['articulos'])]).($p['total'] !== null ? ' · '.Decimal::bs($p['total']) : '')
                                : __('Vacía') }}</small>
                        </span>
                    </button>
                    @if (count($pestanas) > 1 || $conProductos)
                        <button type="button" class="pos-tab-close" wire:click="cerrarVenta('{{ $p['id'] }}')"
                            @if ($conProductos) wire:confirm="{{ __('¿Cancelar :venta? Se quitarán sus productos.', ['venta' => $etiquetaVenta($p)]) }}" @endif
                            aria-label="{{ __('Cancelar :venta', ['venta' => $etiquetaVenta($p)]) }}" title="{{ __('Cancelar venta') }}"><x-icon name="x" size="sm" /></button>
                    @endif
                </div>
            @endforeach
        </div>
        <button type="button" class="pos-tab-new" data-pos-nueva wire:click="nuevaVenta" @disabled(count($pestanas) >= \App\Livewire\Ventas\Pos::MAX_VENTAS)
            title="{{ __('Atender a otro cliente sin perder esta venta') }}">
            <x-icon name="plus" size="sm" /> {{ __('Nueva venta') }} <span class="pos-kbd">F8</span>
        </button>
    </nav>

    @include('livewire.catalogo.partials.selector-variante')

    @if ($formCliente)
        <x-modal titulo="Registrar cliente" descripcion="Datos mínimos para identificarlo. Obligatorio en ventas a crédito." cerrar="$set('formCliente', false)">
            <form wire:submit="crearCliente">
                <div class="fields">
                    <x-campo etiqueta="Nombre o razón social" campo="clienteNombre" style="grid-column:1/-1">
                        <input id="clienteNombre" class="input" type="text" maxlength="150" wire:model="clienteNombre" required autofocus>
                    </x-campo>
                    <x-campo etiqueta="CI / NIT" campo="clienteDocumento">
                        <input id="clienteDocumento" class="input" type="text" maxlength="30" wire:model="clienteDocumento">
                    </x-campo>
                    <x-campo etiqueta="Teléfono" campo="clienteTelefono">
                        <input id="clienteTelefono" class="input" type="tel" maxlength="40" wire:model="clienteTelefono">
                    </x-campo>
                </div>
                @include('livewire.contactos.partials.mas-datos-cliente')
                <div class="modal-actions">
                    <button type="button" class="btn ghost" wire:click="$set('formCliente', false)">{{ __('Cancelar') }}</button>
                    <button class="btn primary" type="submit" wire:loading.attr="disabled"><x-icon name="check" /> {{ __('Registrar') }}</button>
                </div>
            </form>
        </x-modal>
    @endif

    @if ($modalAperturaAbierto)
        <x-modal titulo="Apertura de turno requerida" cerrar="cerrarModalApertura"
            descripcion="Toda venta POS requiere un turno abierto. Ingresa el fondo inicial para continuar.">
            <form wire:submit="abrirTurno">
                @if ($misOtrosTurnos->isNotEmpty())
                    <div class="notice caja-alerta" style="margin-bottom:14px" role="status"><x-icon name="info" /><div>
                        <b>{{ trans_choice('Sigues con 1 caja abierta|Sigues con :count cajas abiertas', $misOtrosTurnos->count()) }}</b>
                        <p>{{ $misOtrosTurnos->map(fn ($t) => __(':caja · :sucursal · turno #:id', ['caja' => $t->caja->nombre, 'sucursal' => $t->sucursal->nombre, 'id' => $t->id]))->join(', ') }}. {{ __('No se cierra: esta venta y las siguientes quedan en :caja.', ['caja' => $cajaActual?->nombre]) }}</p>
                    </div></div>
                @endif
                <div class="fields">
                    <x-campo etiqueta="Caja" campo="pos_caja_id">
                        <input id="pos_caja_id" class="input" type="text" value="{{ $cajaActual?->nombre }} ({{ $cajaActual?->modalidad === 'compartida' ? __('Compartida') : __('Individual') }})" disabled>
                    </x-campo>
                    <x-campo etiqueta="Fondo inicial (Bs)" campo="fondoInicial">
                        <input id="fondoInicial" class="input" type="number" step="0.01" min="0" wire:model="fondoInicial" required autofocus>
                    </x-campo>
                </div>
                <p class="subtle" style="margin-top:8px">{{ __('Puedes registrar Bs 0,00 si no necesitas fondo inicial. Tu carrito permanecerá intacto.') }}</p>
                <div class="modal-actions">
                    <button type="button" class="btn ghost" wire:click="cerrarModalApertura">{{ __('Cancelar') }}</button>
                    <button class="btn primary" type="submit" wire:loading.attr="disabled" wire:target="abrirTurno"><x-icon name="check" /> {{ __('Abrir turno y continuar') }}</button>
                </div>
            </form>
        </x-modal>
    @endif

    @if ($productosPrecioCero !== [])
        {{-- Productos sin precio (Bs 0,00): se confirma antes de cobrar para no regalarlos por olvido. --}}
        <x-modal titulo="Productos sin precio" cerrar="$set('productosPrecioCero', [])"
            descripcion="Estos productos se venderán a Bs 0,00. Ponles precio en Productos o confirma si de verdad van sin costo.">
            <div class="notice" style="margin-bottom:16px" data-test="pos-precio-cero"><x-icon name="tag" /><div>
                <b>{{ trans_choice(':count producto a Bs 0,00|:count productos a Bs 0,00', count($productosPrecioCero)) }}</b>
                <p>{{ implode(', ', $productosPrecioCero) }}</p>
            </div></div>
            <div class="modal-actions" style="flex-wrap:wrap">
                <button type="button" class="btn ghost" wire:click="$set('productosPrecioCero', [])">{{ __('Revisar la venta') }}</button>
                <button type="button" class="btn primary" wire:click="confirmar(true)" wire:loading.attr="disabled" wire:target="confirmar">{{ __('Vender igual') }}</button>
            </div>
        </x-modal>
    @endif

    @if ($productosSinStock !== [])
        {{-- Venta sin stock registrado: un solo aviso por venta, con todos los productos que quedarían en negativo. --}}
        <x-modal titulo="Vender sin stock" cerrar="cerrarAvisoSinStock">
            @include('livewire.ventas.partials.sin-stock', ['faltantes' => $productosSinStock])
            <div class="modal-actions" style="flex-wrap:wrap">
                <button type="button" class="btn ghost" wire:click="cerrarAvisoSinStock">{{ __('Cancelar') }}</button>
                <button type="button" class="btn primary" wire:click="confirmar(true, true)" wire:loading.attr="disabled" wire:target="confirmar">{{ __('Sí, vender') }}</button>
            </div>
        </x-modal>
    @endif

    @if ($modalTurnoAnteriorAbierto)
        <x-modal titulo="Turno abierto de un día anterior" cerrar="$set('modalTurnoAnteriorAbierto', false)"
            descripcion="Esta caja tiene un turno abierto desde una fecha anterior. ¿Deseas continuarlo o cerrarlo para abrir uno nuevo?">
            <div class="notice" style="margin-bottom:16px"><x-icon name="info" /><div><b>{{ __('Turno abierto el :fecha por :usuario', ['fecha' => $turnoActual?->fecha_apertura?->copy()->timezone(config('mozistock.business_timezone'))->format('d/m/Y H:i'), 'usuario' => $turnoActual?->usuarioApertura?->name]) }}</b><p>{{ __('Elige cómo deseas proceder hoy.') }}</p></div></div>
            <div class="fields" style="margin-bottom:16px">
                <x-campo etiqueta="Fondo inicial (solo si abres uno nuevo)" campo="fondoInicial">
                    <input id="fondoInicial" class="input" type="number" step="0.01" min="0" wire:model="fondoInicial">
                </x-campo>
            </div>
            @error('turnoAnterior')<p class="auth-error" role="alert" style="margin:-6px 0 14px">{{ $message }}</p>@enderror
            <div class="modal-actions" style="flex-wrap:wrap">
                <button type="button" class="btn ghost" wire:click="$set('modalTurnoAnteriorAbierto', false)">{{ __('Cancelar') }}</button>
                <button type="button" class="btn soft" wire:click="continuarTurnoAnterior" wire:loading.attr="disabled">{{ __('Continuar turno anterior') }}</button>
                <button type="button" class="btn primary" wire:click="cerrarYCrearNuevoTurno" wire:loading.attr="disabled">{{ __('Cerrar anterior y abrir nuevo') }}</button>
            </div>
        </x-modal>
    @endif

    @if ($modalCierreAbierto && $turnoActual && $arqueoCierre)
        <x-modal :titulo="__('Cierre de turno y arqueo · :caja', ['caja' => $cajaActual?->nombre])" cerrar="cerrarModalCierre"
            descripcion="Revisa el dinero esperado y registra el efectivo físico contado al finalizar tu sesión.">
            <form wire:submit="cerrarTurnoActual">
                <div class="grid two" style="margin-bottom:14px;gap:12px">
                    <article class="card card-pad" style="background:var(--input)">
                        <div class="stat-label">{{ __('Fondo inicial') }}</div>
                        <div class="stat-value" style="font-size:18px">{{ \App\Support\Decimal::bs($arqueoCierre['monto_apertura']) }}</div>
                        <div class="stat-foot">{{ __('Registrado en la apertura') }}</div>
                    </article>
                    <article class="card card-pad" style="background:var(--input)">
                        <div class="stat-label">{{ __('Cobros en efectivo') }}</div>
                        <div class="stat-value" style="font-size:18px;color:#22c55e">+{{ \App\Support\Decimal::bs($arqueoCierre['ingresos_efectivo']) }}</div>
                        <div class="stat-foot">{{ __('Ventas en efectivo del turno') }}</div>
                    </article>
                </div>

                <div class="card card-pad" style="background:var(--input);margin-bottom:16px">
                    <div class="row between" style="margin-bottom:6px">
                        <span class="subtle">{{ __('Cobros electrónicos (QR / Transf.)') }}</span>
                        <b>{{ \App\Support\Decimal::bs($arqueoCierre['ingresos_electronico']) }}</b>
                    </div>
                    <div class="row between" style="margin-bottom:6px">
                        <span class="subtle">{{ __('Total ventas cobradas') }}</span>
                        <b>{{ \App\Support\Decimal::bs($arqueoCierre['total_ventas_cobradas']) }} ({{ $arqueoCierre['cantidad_ventas'] }} {{ $arqueoCierre['cantidad_ventas'] === 1 ? __('venta') : __('ventas') }})</b>
                    </div>
                    <div class="divider"></div>
                    <div class="row between" style="font-size:16px;margin-top:8px">
                        <b>{{ __('Efectivo esperado en caja') }}</b>
                        <b style="color:var(--accent)">{{ \App\Support\Decimal::bs($arqueoCierre['efectivo_esperado']) }}</b>
                    </div>
                </div>

                <div class="fields" style="margin-bottom:14px">
                    <x-campo etiqueta="Efectivo contado físico (Bs)" campo="montoCierre">
                        <input id="montoCierre" class="input" type="number" step="0.01" min="0" wire:model.live="montoCierre" required autofocus>
                    </x-campo>
                    <x-campo etiqueta="Observación (obligatoria si hay diferencia)" campo="observacionesCierre">
                        <input id="observacionesCierre" class="input" type="text" wire:model="observacionesCierre" placeholder="{{ __('Motivo del faltante o sobrante') }}">
                    </x-campo>
                </div>

                @if ($arqueoCierre['diferencia'] !== null)
                    <div style="margin-bottom:16px">
                        @if ($arqueoCierre['estado_diferencia'] === 'cuadrada')
                            <div class="badge success" style="padding:8px 12px;font-size:14px;display:flex;align-items:center;gap:6px">
                                <x-icon name="check" size="sm" /> {{ __('Caja cuadrada: el efectivo contado coincide con el esperado.') }}
                            </div>
                        @elseif ($arqueoCierre['estado_diferencia'] === 'sobrante')
                            <div class="badge warning" style="padding:8px 12px;font-size:14px;display:flex;align-items:center;gap:6px">
                                <x-icon name="info" size="sm" /> {{ __('Sobrante en caja de :monto', ['monto' => \App\Support\Decimal::bs($arqueoCierre['diferencia'])]) }}
                            </div>
                        @elseif ($arqueoCierre['estado_diferencia'] === 'faltante')
                            <div class="badge danger" style="padding:8px 12px;font-size:14px;display:flex;align-items:center;gap:6px">
                                <x-icon name="alert-triangle" size="sm" /> {{ __('Faltante en caja de :monto', ['monto' => \App\Support\Decimal::bs(ltrim($arqueoCierre['diferencia'], '-'))]) }}
                            </div>
                        @endif
                    </div>
                @endif

                <div class="modal-actions">
                    <button type="button" class="btn ghost" wire:click="cerrarModalCierre">{{ __('Cancelar') }}</button>
                    <button class="btn primary" type="submit" wire:loading.attr="disabled"><x-icon name="check" /> {{ __('Confirmar cierre de turno') }}</button>
                </div>
            </form>
        </x-modal>
    @endif

    <div class="modal-backdrop" :class="{ open: atajos }" @click.self="atajos = false" @keydown.escape.window="atajos = false">
        <div class="modal" role="dialog" aria-modal="true" aria-labelledby="pos-atajos" style="width:min(430px,100%)">
            <div class="modal-head">
                <div><h2 id="pos-atajos">{{ __('Atajos de venta') }}</h2><p>{{ __('Trabaja más rápido con el teclado y el lector de códigos.') }}</p></div>
                <button type="button" class="icon-action" @click="atajos = false" aria-label="{{ __('Cerrar') }}"><x-icon name="x" size="sm" /></button>
            </div>
            <div class="pos-shortcut"><span>{{ __('Buscar o escanear producto') }}</span><kbd>F2</kbd></div>
            <div class="pos-shortcut"><span>{{ __('Agregar el producto escaneado') }}</span><kbd>Enter</kbd></div>
            <div class="pos-shortcut"><span>{{ __('Confirmar venta') }}</span><kbd>F4</kbd></div>
            <div class="pos-shortcut"><span>{{ __('Abrir otra venta (pestaña nueva)') }}</span><kbd>F8</kbd></div>
            <div class="pos-shortcut"><span>{{ __('Limpiar la búsqueda') }}</span><kbd>Esc</kbd></div>
            <div class="modal-actions"><button type="button" class="btn primary" @click="atajos = false">{{ __('Entendido') }}</button></div>
        </div>
    </div>

    <x-aviso :mensaje="$aviso" :numero="$avisoNumero" :tipo="$avisoTipo" />
</div>
