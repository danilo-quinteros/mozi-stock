@props(['titulo'])
{{-- Pregunta frecuente desplegable. --}}
<details {{ $attributes->class('ayuda-pregunta') }}>
    <summary>{{ $titulo }}<x-icon name="chevron-down" size="sm" /></summary>
    <div>{{ $slot }}</div>
</details>
