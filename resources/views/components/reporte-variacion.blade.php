@use('App\Support\Decimal')
{{-- Comparación con el período anterior: cuánto subió o bajó y cuánto fue antes, con sus fechas. --}}
@props(['variacion'])
<span class="reporte-variacion" data-test="variacion">
    @if ($variacion['porcentaje'] !== null)
        <b @class(['sube' => $variacion['signo'] > 0, 'baja' => $variacion['signo'] < 0])>{{ match (true) {
            $variacion['signo'] === 0 || $variacion['porcentaje'] === '0' => __('Igual que antes'),
            $variacion['signo'] > 0 => __('Subió :n %', ['n' => Decimal::formatear($variacion['porcentaje'])]),
            default => __('Bajó :n %', ['n' => Decimal::formatear($variacion['porcentaje'])]),
        } }}</b>
    @endif
    <span>{{ __('Antes :importe · :periodo', ['importe' => Decimal::bs($variacion['antes']), 'periodo' => $variacion['periodo']]) }}</span>
</span>
