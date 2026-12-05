@props(['pasos' => []])
{{-- Dónde está la pantalla en el menú: <x-ayuda.ruta :pasos="['Ventas y finanzas', 'Pedidos']" /> --}}
<span {{ $attributes->class('ayuda-ruta') }}>
    @foreach ($pasos as $paso)
        @if (! $loop->first)<x-icon name="chevron-down" size="sm" class="ayuda-ruta-flecha" />@endif
        <span>{{ $paso }}</span>
    @endforeach
</span>
