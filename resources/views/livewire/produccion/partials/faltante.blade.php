@use('App\Support\Decimal')
{{-- Material que no alcanza. $falta: fila de DisponibilidadMaterias; $negativo: si se puede autorizar el stock negativo. --}}
<small class="danger-text" style="display:block;margin-top:3px">{{ $negativo
    ? __('Hay :hay → quedará en :quedara', ['hay' => Decimal::formatear($falta['hay']), 'quedara' => Decimal::formatear($falta['quedara'])])
    : __('Disponible :disponible · faltan :falta', ['disponible' => Decimal::formatear($falta['disponible']), 'falta' => Decimal::formatear($falta['falta'])]) }}</small>
