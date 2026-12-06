@use('App\Support\Decimal')
@use('App\Domain\ListasCompartidas\Listas')
<div>
    <div class="page-head">
        <div>
            <div class="eyebrow">{{ $cyclone ? __('Gestión comercial') : __('Abastecimiento') }}</div>
            <h1>{{ $titulo }}<span class="accent-text">.</span></h1>
            <p class="lead">{{ $cyclone
                ? __('Listas que tú y tus distribuidoras se envían. No son ventas: cuando la distribuidora acepta, las conviertes en venta.')
                : __('Listas que tú y Cyclone se envían. No son compras: cuando aceptas y recibes los productos, las conviertes en compra.') }}</p>
        </div>
        <div class="page-actions">
            <a class="btn ghost" href="{{ $cyclone ? route('pedidos.index') : route('compras.index') }}"><x-icon name="arrow-left" /> {{ $cyclone ? __('Pedidos') : __('Compras') }}</a>
            @if ($cyclone)
                <a class="btn primary" href="{{ route('pedidos.crear') }}"><x-icon name="plus" /> {{ __('Nuevo pedido') }}</a>
            @else
                <a class="btn primary" href="{{ route('compras.crear') }}"><x-icon name="plus" /> {{ __('Nueva compra') }}</a>
            @endif
        </div>
    </div>

    <section class="card card-pad">
        <div class="tabs" role="tablist">
            <button type="button" role="tab" class="tab {{ $filtro !== 'todas' ? 'active' : '' }}" aria-selected="{{ $filtro !== 'todas' ? 'true' : 'false' }}" wire:click="$set('filtro', 'atender')">{{ __('Por atender') }} ({{ $porAtender }})</button>
            <button type="button" role="tab" class="tab {{ $filtro === 'todas' ? 'active' : '' }}" aria-selected="{{ $filtro === 'todas' ? 'true' : 'false' }}" wire:click="$set('filtro', 'todas')">{{ __('Todas') }}</button>
        </div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>{{ __('Lista') }}</th><th>{{ $cyclone ? __('Distribuidora') : __('Proveedor') }}</th><th>{{ __('Productos') }}</th><th>{{ __('Total') }}</th><th>{{ __('Estado') }}</th><th>{{ __('Actualizada') }}</th><th>{{ __('Acción') }}</th></tr></thead>
                <tbody>
                    @forelse ($listas as $lista)
                        @php($estado = Listas::estado($lista, $cyclone ? Listas::LADO_CYCLONE : Listas::LADO_DISTRIBUIDORA))
                        <tr wire:key="lista-{{ $lista->id }}">
                            <td><b>{{ $lista->codigo }}</b></td>
                            <td>{{ $cyclone ? $lista->empresaDistribuidora->nombre : $lista->empresaCyclone->nombre }}</td>
                            <td>{{ count($lista->lineas) }}</td>
                            <td>{{ Decimal::bs($total($lista)) }}</td>
                            <td><span class="badge {{ $estado['insignia'] }}">{{ $estado['etiqueta'] }}</span></td>
                            <td>{{ $lista->updated_at?->timezone(config('mozistock.business_timezone'))->format('d/m/Y H:i') }}</td>
                            <td><a class="btn sm ghost" href="{{ route('listas-compartidas.ver', $lista->codigo) }}">{{ __('Abrir') }} <x-icon name="arrow" size="sm" /></a></td>
                        </tr>
                    @empty
                        <tr><td colspan="7"><div class="empty">{{ $filtro === 'todas'
                            ? __('Todavía no hay listas.')
                            : __('Nada por atender.') }}</div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($listas->hasPages())
            <div class="table-footer">
                <span>{{ __('Página :currentpage de :lastpage', ['currentpage' => $listas->currentPage(), 'lastpage' => $listas->lastPage()]) }}</span>
                <span class="row">
                    @unless ($listas->onFirstPage())<button class="btn ghost sm" type="button" wire:click="previousPage">{{ __('Anterior') }}</button>@endunless
                    @if ($listas->hasMorePages())<button class="btn ghost sm" type="button" wire:click="nextPage">{{ __('Siguiente') }}</button>@endif
                </span>
            </div>
        @endif
        <div class="divider"></div>
        <div class="notice"><x-icon name="info" /><div><b>{{ __('Una lista no mueve stock ni dinero') }}</b><p>{{ $cyclone
            ? __('Para enviar una, arma un pedido y pulsa «Enviar a distribuidora».')
            : __('Para enviar una, arma una compra y pulsa «Enviar a Cyclone».') }}</p></div></div>
    </section>

    <x-aviso :mensaje="$aviso" :numero="$avisoNumero" />
</div>
