@use('App\Support\Decimal')
{{-- Formulario resumido de una lista (ESPECIFICACION_LISTAS_COMPARTIDAS.md § 3.1 y § 3.2): productos y enviar. --}}
<div>
    <div class="page-head">
        <div>
            <div class="eyebrow">{{ $cyclone ? __('Ventas a distribuidoras') : __('Compras a Cyclone') }}</div>
            <h1>{{ $titulo }}<span class="accent-text">.</span></h1>
            <p class="lead">{{ $cyclone
                ? __('Carga los productos con su precio y elige la distribuidora. Ella la acepta o la rechaza.')
                : __('Carga los productos que necesitas. Cyclone pone los precios y te la devuelve para que la aceptes.') }}</p>
        </div>
    </div>

    @if ($cyclone)
        <section class="card card-pad rapid-header">
            <div class="rapid-form-fields">
                <x-campo etiqueta="Distribuidora" campo="distribuidora">
                    <select id="distribuidora" class="select" wire:model="distribuidora">
                        <option value="">{{ __('Elige la distribuidora') }}</option>
                        @foreach ($distribuidoras as $id => $nombre)
                            <option value="{{ $id }}">{{ $nombre }}</option>
                        @endforeach
                    </select>
                </x-campo>
            </div>
        </section>
    @endif

    <div class="rapid-layout">
        @if ($cyclone)
            @include('livewire.inventario.partials.captura', ['sugerencias' => $this->sugerencias, 'modo' => 'compra',
                'etiquetaCosto' => 'Precio unitario', 'avisoSubtotal' => 'Revisa cantidad y precio'])
        @else
            @include('livewire.inventario.partials.captura', ['sugerencias' => $this->sugerencias, 'modo' => 'cantidad'])
        @endif
        <aside class="rapid-aside">
            <section class="card card-pad summary-sticky">
                <div class="heading">{{ __('Resumen') }}</div>
                <div class="summary-count"><span>{{ __('Productos') }}</span><b>{{ count($filas) }}</b></div>
                @if ($cyclone)
                    <div class="summary-count"><span>{{ __('Total') }}</span><b data-total-lista>{{ Decimal::bs($total) }}</b></div>
                @endif
                <div class="divider"></div>
                <div class="notice mini-note" data-aviso-sin-efectos>{{ $cyclone
                    ? __('No es una venta: no mueve stock ni caja. Si la distribuidora la acepta, la conviertes en venta.')
                    : __('No es una compra: no suma a tu stock ni registra pagos. Cuando la aceptes y recibas los productos, la conviertes en compra.') }}</div>
                <div class="rapid-final-actions">
                    <button class="btn primary" type="button" wire:click="enviar" wire:loading.attr="disabled" wire:target="enviar" @disabled($filas === [])>
                        <x-icon name="send" /> {{ $cyclone ? __('Enviar a la distribuidora') : __('Enviar a Cyclone') }}
                    </button>
                    <a class="btn ghost" href="{{ route($bandeja) }}">{{ __('Cancelar') }}</a>
                </div>
            </section>
        </aside>
    </div>
</div>
