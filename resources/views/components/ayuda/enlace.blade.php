@props(['tema'])
{{-- Enlace a otro tema del manual. Si la empresa no tiene esa función, queda como texto (el tema no existe para ella).
     Sin sesión se ve el manual completo, así que siempre es enlace. --}}
@if (\App\Support\Ayuda\Manual::visible(auth()->user(), $tema))
    <a {{ $attributes->class('link ayuda-enlace') }} href="{{ route('ayuda.tema', $tema) }}">{{ $slot }}</a>
@else
    <span {{ $attributes }}>{{ $slot }}</span>
@endif
