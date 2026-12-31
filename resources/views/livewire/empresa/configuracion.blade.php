<div>
    @if ($embebido)
        @include('livewire.empresa.partials.formulario-empresa')
        <div class="modal-actions">
            <button class="btn primary" type="submit" form="datos-empresa" wire:loading.attr="disabled" wire:target="guardar"><x-icon name="check" /> {{ __('Guardar cambios') }}</button>
        </div>
    @else
    <div class="page-head">
        <div>
            <div class="eyebrow">{{ __('Mi empresa') }}</div>
            <h1>{{ __('Configuración') }}<span class="accent-text">.</span></h1>
            <p class="lead">{{ __('Datos del negocio y preferencias generales.') }}</p>
        </div>
        <div class="page-actions">
            <button class="btn primary" type="submit" form="datos-empresa" wire:loading.attr="disabled" wire:target="guardar"><x-icon name="check" /> {{ __('Guardar cambios') }}</button>
        </div>
    </div>

    <x-empresa-nav />

    <div class="wide-left">
        <div class="stack">
            <section class="card card-pad">
                <div class="card-head"><div class="heading"><span class="heading-icon"><x-icon name="store" /></span>{{ __('Datos del negocio') }}</div></div>
                @include('livewire.empresa.partials.formulario-empresa')
            </section>
            @can('cambiarFunciones', $empresa)
                <livewire:empresa.funciones-negocio />
                <section class="card card-pad" data-test="ventas-sin-stock">
                    <div class="card-head"><div class="heading"><span class="heading-icon"><x-icon name="cart" /></span>{{ __('Ventas sin stock') }}</div></div>
                    <div class="list-line">
                        <div class="grow"><b id="vender-sin-stock">{{ __('Permitir vender sin stock registrado') }}</b>
                            <p class="subtle" style="margin:5px 0 0">{{ __('Para cuando el producto está en la tienda pero todavía no se registró. Antes de cobrar se pide confirmar y el stock queda en negativo hasta que registres la compra o corrijas el conteo.') }}</p>
                            <p class="subtle" style="margin:5px 0 0">{{ __('Al activarla, todos los usuarios quedan con el permiso «Vender sin stock», también los que crees después.') }}</p>
                        </div>
                        <button type="button" class="switch" role="switch" aria-checked="{{ $empresa->vender_sin_stock ? 'true' : 'false' }}" aria-labelledby="vender-sin-stock"
                            wire:click="cambiarVenderSinStock({{ $empresa->vender_sin_stock ? 'false' : 'true' }})" wire:loading.attr="disabled" wire:target="cambiarVenderSinStock"></button>
                    </div>
                    @if ($empresa->tieneCapacidad(\App\Enums\Capacidad::LotesVencimientos))
                        {{-- Depende de la anterior: sin ella se muestra apagada y no se puede tocar. --}}
                        <div class="list-line" data-test="ventas-sin-stock-lotes">
                            <div class="grow"><b id="vender-sin-stock-lotes">{{ __('También los productos con lote y vencimiento') }}</b>
                                <p class="subtle" style="margin:5px 0 0">{{ __('Lo que falte queda «Sin lote». Si hay unidades vencidas en la sucursal, el sistema avisa pero deja vender: quien vende revisa la fecha del producto.') }}</p>
                                <p class="subtle" style="margin:5px 0 0">{{ __('No se sabrá de qué lote salieron esas unidades. No la actives si necesitas saberlo, por ejemplo en una farmacia.') }}</p>
                                @unless ($empresa->vender_sin_stock)<p class="subtle" style="margin:5px 0 0"><b>{{ __('Primero activa «Permitir vender sin stock registrado».') }}</b></p>@endunless
                            </div>
                            <button type="button" class="switch" role="switch" aria-checked="{{ $empresa->vender_sin_stock_lotes ? 'true' : 'false' }}" aria-labelledby="vender-sin-stock-lotes"
                                @disabled(! $empresa->vender_sin_stock) @if (! $empresa->vender_sin_stock) style="opacity:.45" @endif
                                wire:click="cambiarVenderSinStockLotes({{ $empresa->vender_sin_stock_lotes ? 'false' : 'true' }})" wire:loading.attr="disabled" wire:target="cambiarVenderSinStock,cambiarVenderSinStockLotes"></button>
                        </div>
                    @endif
                </section>
                @if ($empresa->tieneCapacidad(\App\Enums\Capacidad::Produccion))
                    <section class="card card-pad" data-test="produccion-sin-stock">
                        <div class="card-head"><div class="heading"><span class="heading-icon"><x-icon name="box" /></span>{{ __('Producción') }}</div></div>
                        <div class="list-line">
                            <div class="grow"><b id="producir-sin-stock">{{ __('Permitir producir sin stock registrado') }}</b>
                                <p class="subtle" style="margin:5px 0 0">{{ __('Para cuando la materia prima está en el almacén pero todavía no se registró. Al aprobar una orden o envasar se pide autorizar y el material queda en negativo hasta que registres la compra o corrijas el conteo.') }}</p>
                                <p class="subtle" style="margin:5px 0 0">{{ __('Al activarla, pueden autorizarlo todos los usuarios con el permiso «Producción», sin marcar nada más. El granel que se envasa y los lotes vencidos siguen bloqueados.') }}</p>
                            </div>
                            <button type="button" class="switch" role="switch" aria-checked="{{ $empresa->producir_sin_stock ? 'true' : 'false' }}" aria-labelledby="producir-sin-stock"
                                wire:click="cambiarProducirSinStock({{ $empresa->producir_sin_stock ? 'false' : 'true' }})" wire:loading.attr="disabled" wire:target="cambiarProducirSinStock"></button>
                        </div>
                    </section>
                @endif
            @endcan
            <section class="card card-pad">
                <div class="card-head"><div class="heading"><span class="heading-icon"><x-icon name="settings" /></span>{{ __('Preferencias de interfaz') }}</div></div>
                <div class="list-line">
                    <div><b>{{ __('Modo claro u oscuro') }}</b><p class="subtle" style="margin:5px 0 0">{{ __('Se recuerda en este navegador.') }}</p></div>
                    <button class="btn soft sm" type="button" data-theme-toggle>{{ __('Cambiar tema') }}</button>
                </div>
            </section>
        </div>
        <div class="stack">
            <section class="card card-pad">
                <div class="card-head"><div class="heading"><span class="heading-icon"><x-icon name="info" /></span>{{ __('Acerca del sistema') }}</div></div>
                <div class="list-line"><span class="subtle">{{ __('Empresa') }}</span><b>{{ $empresa->identificador() }}</b></div>
                <div class="list-line"><span class="subtle">{{ __('Producto') }}</span><b>{{ __('MoziStock') }}</b></div>
                <div class="list-line"><span class="subtle">{{ __('Desarrollador') }}</span><b>{{ __('MoziStudios') }}</b></div>
            </section>
            <section class="card card-pad">
                <div class="card-head"><div class="heading"><span class="heading-icon"><x-icon name="receipt" /></span>{{ __('Facturación electrónica') }}</div></div>
                @if ($empresa->siat_habilitado)
                    <div class="notice"><x-icon name="status-ok" /><div><b>{{ __('SIAT Bolivia · Habilitada') }}</b><p>{{ __('Carga el NIT, el token delegado, las sucursales, los puntos de venta y los catálogos del SIN. La pestaña «Facturas» muestra qué falta para emitir.') }}</p></div></div>
                    <a class="btn soft sm" href="{{ route('facturacion') }}" wire:navigate style="margin-top:14px"><x-icon name="receipt" size="sm" /> {{ __('Abrir facturación') }}</a>
                @else
                    <div class="notice"><x-icon name="info" /><div><b>{{ __('SIAT Bolivia · No habilitada') }}</b><p>{{ __('MoziStudios habilita la facturación de cada empresa cuando cuenta con su autorización del SIN.') }}</p></div></div>
                    @can('cambiarPlan', \App\Models\Suscripcion::class)
                        <a class="btn soft sm" href="{{ route('suscripcion', ['planes' => 1]) }}" style="margin-top:14px"><x-icon name="subscription" size="sm" /> {{ __('Cambiar de plan') }}</a>
                    @endcan
                @endif
            </section>
        </div>
    </div>

    @endif

    <x-aviso :mensaje="$aviso" :numero="$avisoNumero" />
</div>
