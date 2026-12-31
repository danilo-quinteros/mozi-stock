{{-- Tarjeta de cifra de Reportes generales. Con $activa (true o false) es un botón que muestra la lista de donde sale el
     número; con $href, un enlace a otra pantalla; sin ninguno de los dos, solo informa. El pie va en el slot. --}}
@props(['etiqueta', 'valor', 'activa' => null, 'href' => null, 'peligro' => false])
@php($tag = $activa !== null ? 'button' : ($href !== null ? 'a' : 'article'))
<{{ $tag }} {{ $attributes->class(['card stat reporte-tarjeta', 'quick-entry' => $tag !== 'article', 'activa' => $activa === true]) }}
    @if ($tag === 'button') type="button" aria-pressed="{{ $activa ? 'true' : 'false' }}" @elseif ($tag === 'a') href="{{ $href }}" @endif>
    <span class="row between"><span class="stat-label">{{ $etiqueta }}</span>@if ($tag !== 'article')<x-icon :name="$activa ? 'check' : 'arrow'" size="sm" />@endif</span>
    <span @class(['stat-value', 'danger-text' => $peligro])>{{ $valor }}</span>
    <span class="stat-foot">{{ $slot }}</span>
</{{ $tag }}>
