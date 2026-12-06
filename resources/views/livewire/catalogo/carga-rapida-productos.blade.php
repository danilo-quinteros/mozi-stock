@use('App\Models\ImportacionProductoFila')
@use('App\Domain\Catalogo\Actions\PrepararCargaRapida')
{{-- Carga rápida de productos (CargaRapidaProductos). Enter baja a la misma casilla de la fila siguiente y, en la
     última fila, agrega más: así se escribe una lista larga sin el mouse y el lector de códigos de barras funciona. --}}
<div class="carga-rapida" x-on:carga-rapida-revisada.window="$nextTick(() => $root.querySelector('.carga-rapida-error, .carga-rapida-aviso, .carga-rapida-existente')?.scrollIntoView({ block: 'center', behavior: 'smooth' }))">
    <div class="page-head">
        <div>
            <div class="eyebrow">{{ __('Catálogo') }}</div>
            <h1>{{ __('Carga rápida') }}<span class="accent-text">.</span></h1>
            <p class="lead">{{ __('Escribe tus productos uno debajo de otro. Solo el nombre y el precio son obligatorios.') }}</p>
        </div>
        <div class="page-actions">
            <a class="btn ghost" href="{{ route('productos.index') }}"><x-icon name="arrow-left" size="sm" /> {{ __('Volver a productos') }}</a>
            <a class="btn ghost" href="{{ route('productos.importar') }}"><x-icon name="upload" size="sm" /> {{ __('Importar desde Excel') }}</a>
        </div>
    </div>

    @if ($resultado !== null)
        <section class="card card-pad" data-test="carga-rapida-resultado">
            <div class="card-head"><div class="heading"><span class="heading-icon"><x-icon name="check" /></span>{{ __('Productos guardados') }}</div></div>
            <div class="confirm-grid">
                <div><span class="subtle">{{ __('Productos creados') }}</span><b>{{ $resultado['creados'] ?? 0 }}</b></div>
                <div><span class="subtle">{{ __('Con stock inicial') }}</span><b>{{ $resultado['stock']['productos'] ?? 0 }}</b></div>
                <div><span class="subtle">{{ __('Omitidos (ya existían)') }}</span><b>{{ $resultado['omitidas_existentes'] ?? 0 }}</b></div>
            </div>
            @if ($guardados !== [])
                <div class="table-wrap carga-rapida-guardados" data-test="carga-rapida-guardados"><table>
                    <thead><tr><th>{{ __('Producto') }}</th><th>{{ __('Precio consumidor') }}</th><th>{{ __('Stock inicial') }}</th></tr></thead>
                    <tbody>
                        @foreach ($guardados as $guardado)
                            <tr>
                                <td><b>{{ $guardado['nombre'] }}</b></td>
                                <td>{{ $guardado['precio'] === null ? '—' : \App\Support\Decimal::bs($guardado['precio']) }}</td>
                                <td>{{ $guardado['stock'] === null ? __('Sin stock') : \App\Support\Decimal::formatear($guardado['stock']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table></div>
            @endif
            @if (! empty($resultado['stock']))
                <div class="notice"><x-icon name="box" /><div>
                    <b>{{ __('Stock inicial cargado en :sucursal', ['sucursal' => $resultado['stock']['sucursal']]) }}</b>
                    <p>{{ __('Quedó como «Inventario inicial» (:codigos) en Ajustes y traspasos. No es una compra: no toca la caja ni las cuentas por pagar.', ['codigos' => implode(', ', $resultado['stock']['operaciones'])]) }}</p>
                </div></div>
            @endif
            <div class="modal-actions">
                <button type="button" class="btn ghost" wire:click="nuevaCarga"><x-icon name="plus" size="sm" /> {{ __('Cargar más productos') }}</button>
                <a class="btn ghost" href="{{ route('productos.index') }}">{{ __('Ver productos') }}</a>
                @if ($puedeVender)
                    <a class="btn primary" href="{{ route('pos') }}" data-test="carga-rapida-vender"><x-icon name="cart" size="sm" /> {{ __('Ir a vender') }}</a>
                @endif
            </div>
        </section>
    @else
        <div class="rapid-layout">
            <section class="card card-pad">
                @if ($sucursales->count() > 1)
                    <label class="field carga-rapida-sucursal">
                        <span>{{ __('Sucursal del stock') }}</span>
                        <select class="input" wire:model="sucursal_id">
                            <option value="">{{ __('Elige la sucursal') }}</option>
                            @foreach ($sucursales as $sucursal)
                                <option value="{{ $sucursal->id }}">{{ $sucursal->nombre }}</option>
                            @endforeach
                        </select>
                        <small class="subtle">{{ __('El stock actual que escribas se carga en esta sucursal.') }}</small>
                        @error('sucursal_id')<small class="danger-text" role="alert">{{ $message }}</small>@enderror
                    </label>
                @endif

                <div class="table-wrap carga-rapida-tabla" x-data="{
                        bajar(casilla) {
                            const fila = Number(casilla.dataset.fila) + 1;
                            const buscar = () => this.$root.querySelector(`[data-fila='${fila}'][data-col='${casilla.dataset.col}']`);
                            if (buscar()) { buscar().focus(); return; }
                            $wire.agregarFilas().then(() => this.$nextTick(() => buscar()?.focus()));
                        },
                    }">
                    <table>
                        <thead><tr>
                            <th class="carga-rapida-num">#</th>
                            <th>{{ __('Nombre del producto') }} <span class="danger-text">*</span></th>
                            <th>{{ __('Precio consumidor (Bs)') }} <span class="danger-text">*</span></th>
                            <th>{{ __('Stock actual') }}</th>
                            <th>{{ __('Código de barras') }}</th>
                            <th aria-label="{{ __('Quitar') }}"></th>
                        </tr></thead>
                        <tbody>
                            @foreach ($filas as $i => $fila)
                                @php
                                    $obs = $observaciones[$i] ?? null;
                                    $clase = match ($obs['estado'] ?? null) {
                                        ImportacionProductoFila::ERROR => 'carga-rapida-error',
                                        ImportacionProductoFila::EXISTENTE => 'carga-rapida-existente',
                                        default => ($obs['advertencias'] ?? []) !== [] ? 'carga-rapida-aviso' : '',
                                    };
                                @endphp
                                <tr class="{{ $clase }}" wire:key="fila-{{ $i }}" data-test="carga-rapida-fila">
                                    <td class="carga-rapida-num" data-label="#">{{ $i + 1 }}</td>
                                    <td data-label="{{ __('Nombre del producto') }}"><input class="input" type="text" wire:model="filas.{{ $i }}.nombre" data-fila="{{ $i }}" data-col="0" @keydown.enter.prevent="bajar($event.target)" maxlength="150" autocomplete="off" aria-label="{{ __('Nombre del producto, fila :n', ['n' => $i + 1]) }}" @if ($i === 0) placeholder="{{ __('Ej.: Coca-Cola 2 L') }}" @endif></td>
                                    <td data-label="{{ __('Precio consumidor (Bs)') }}"><input class="input" type="text" inputmode="decimal" wire:model="filas.{{ $i }}.precio" data-fila="{{ $i }}" data-col="1" @keydown.enter.prevent="bajar($event.target)" autocomplete="off" aria-label="{{ __('Precio consumidor, fila :n', ['n' => $i + 1]) }}" @if ($i === 0) placeholder="13,50" @endif></td>
                                    <td data-label="{{ __('Stock actual') }}"><input class="input" type="text" inputmode="decimal" wire:model="filas.{{ $i }}.stock" data-fila="{{ $i }}" data-col="2" @keydown.enter.prevent="bajar($event.target)" autocomplete="off" aria-label="{{ __('Stock actual, fila :n', ['n' => $i + 1]) }}" @if ($i === 0) placeholder="{{ __('Opcional') }}" @endif></td>
                                    <td data-label="{{ __('Código de barras') }}"><input class="input" type="text" wire:model="filas.{{ $i }}.codigo" data-fila="{{ $i }}" data-col="3" @keydown.enter.prevent="bajar($event.target)" maxlength="64" autocomplete="off" aria-label="{{ __('Código de barras, fila :n', ['n' => $i + 1]) }}" @if ($i === 0) placeholder="{{ __('Opcional') }}" @endif></td>
                                    <td class="carga-rapida-quitar"><button type="button" class="icon-btn" wire:click="quitarFila({{ $i }})" title="{{ __('Quitar fila') }}" aria-label="{{ __('Quitar fila :n', ['n' => $i + 1]) }}"><x-icon name="x" size="sm" /></button></td>
                                </tr>
                                @if ($obs !== null && ($obs['errores'] !== [] || $obs['advertencias'] !== []))
                                    <tr class="carga-rapida-mensajes {{ $clase }}" wire:key="mensajes-{{ $i }}">
                                        <td></td>
                                        <td colspan="5" class="import-mensajes">
                                            @foreach ($obs['errores'] as $mensaje)<span class="danger-text">{{ $mensaje }}</span>@endforeach
                                            @foreach ($obs['advertencias'] as $mensaje)<span class="subtle">{{ $mensaje }}</span>@endforeach
                                        </td>
                                    </tr>
                                @endif
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if (count($filas) < PrepararCargaRapida::MAX_FILAS)
                    <button type="button" class="btn ghost sm carga-rapida-mas" wire:click="agregarFilas"><x-icon name="plus" size="sm" /> {{ __('Agregar filas') }}</button>
                @endif

                @error('filas')
                    <div class="notice import-alert" role="alert"><x-icon name="info" /><div><b>{{ $message }}</b></div></div>
                @enderror
                @if ($conAvisos)
                    <div class="notice import-alert" role="status" data-test="carga-rapida-avisos"><x-icon name="info" /><div>
                        <b>{{ __('Revisa los avisos de las filas marcadas') }}</b>
                        <p>
                            {{ __('Si está todo bien, pulsa «Guardar productos» otra vez.') }}
                            @if (($resumen['existentes'] ?? 0) > 0)
                                {{ trans_choice('{1} 1 fila tiene un código de barras que ya existe y no se guardará.|[2,*] :n filas tienen un código de barras que ya existe y no se guardarán.', $resumen['existentes'], ['n' => $resumen['existentes']]) }}
                            @endif
                        </p>
                    </div></div>
                @endif

                <div class="modal-actions">
                    <button type="button" class="btn primary" wire:click="guardar" wire:loading.attr="disabled" wire:target="guardar" data-test="carga-rapida-guardar">
                        <x-icon name="check" size="sm" /> {{ __('Guardar productos') }}
                    </button>
                </div>
            </section>

            <aside class="rapid-aside">
                <section class="card card-pad">
                    <div class="heading">{{ __('Qué escribir') }}</div>
                    <ul class="product-guide" style="margin-top:12px">
                        <li><b>{{ __('Precio consumidor:') }}</b> {{ __('lo que cobras al cliente, por ejemplo 13,50.') }}</li>
                        <li><b>{{ __('Stock actual:') }}</b> {{ __('lo que tienes hoy. Déjalo vacío si lo vas a cargar con una compra: así también queda el costo.') }}</li>
                        <li><b>{{ __('Código de barras:') }}</b> {{ __('opcional. Con lector, haz clic en la casilla y escanea.') }}</li>
                        <li>{{ __('Categoría, precios por mayor y stock mínimo los agregas después, editando el producto.') }}</li>
                        <li>{{ __('Enter pasa a la fila de abajo. Las filas vacías no se guardan.') }}</li>
                    </ul>
                </section>
            </aside>
        </div>
    @endif

    <x-aviso :mensaje="$aviso" :numero="$avisoNumero" />
</div>
