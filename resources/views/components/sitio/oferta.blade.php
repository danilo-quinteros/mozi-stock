{{--
    Oferta de lanzamiento (6 meses gratis, cupos limitados). Solo se muestra si el superadmin publicó
    cupos (PruebaGratis). El número es el que él escribe; sin contadores ni relojes inventados.
    variante: barra (arriba de todo), nota (bajo los botones del inicio) o tarjeta (sobre los planes).
--}}
@props(['variante' => 'tarjeta'])
@if ($sitioPrueba['oferta'])
    @php
        $cupos = trans_choice('Queda :count cupo|Quedan :count cupos', $sitioPrueba['cupos']);
        $meses = $sitioPrueba['meses'].' meses';
        $descuento = \App\Domain\Suscripciones\DescuentoAnual::porcentaje($sitioAjustes->descuento_anual);
    @endphp
    @if ($variante === 'barra')
        <div class="offer-bar" role="region" aria-label="Oferta de lanzamiento">
            <div class="wrap offer-bar-in">
                <x-sitio.i n="gift" />
                <span><b>Oferta de lanzamiento:</b> {{ $meses }} gratis para {{ $sitioPrueba['total'] }} negocios. <b class="offer-cupos">{{ $cupos }}</b></span>
                <x-sitio.prueba class="offer-bar-link">Quiero mi cupo</x-sitio.prueba>
            </div>
        </div>
    @elseif ($variante === 'nota')
        <p class="offer-note"><span class="pulse" aria-hidden="true"></span><span>Oferta de lanzamiento: <b>{{ $meses }} gratis</b> con cualquier plan. <b class="offer-cupos">{{ $cupos }}</b> de {{ $sitioPrueba['total'] }}.</span></p>
    @else
        <div class="offer-card reveal" role="region" aria-label="Oferta de lanzamiento">
            <span class="offer-card-icon" aria-hidden="true"><x-sitio.i n="gift" /></span>
            <div class="offer-card-text">
                <p class="offer-card-title">Oferta de lanzamiento: {{ $meses }} gratis</p>
                <p>Para los primeros {{ $sitioPrueba['total'] }} negocios, con cualquier plan y sin tarjeta. Al terminar eliges si sigues y pagas tu plan{{ $descuento > 0 ? ' mes a mes o anual con '.$descuento.'% de descuento' : '' }}.</p>
            </div>
            <span class="offer-card-cupos">{{ $cupos }}</span>
        </div>
    @endif
@endif
