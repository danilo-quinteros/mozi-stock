@props(['tipo' => 'info', 'titulo' => null])
{{-- Aviso dentro de un tema. tipo: info (dato útil), consejo (atajo o buena práctica), importante (regla que no conviene saltar). --}}
@php($icono = ['info' => 'info', 'consejo' => 'sparkles', 'importante' => 'status-alert'][$tipo] ?? 'info')
<aside {{ $attributes->class(['notice ayuda-nota', 'ayuda-nota-'.$tipo]) }}>
    <x-icon :name="$icono" />
    <div>
        @if ($titulo)<b>{{ $titulo }}</b>@endif
        <div class="ayuda-nota-texto">{{ $slot }}</div>
    </div>
</aside>
