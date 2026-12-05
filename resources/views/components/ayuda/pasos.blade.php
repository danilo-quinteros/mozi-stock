{{-- Pasos numerados de un procedimiento: <x-ayuda.pasos><x-ayuda.paso titulo="...">...</x-ayuda.paso></x-ayuda.pasos> --}}
<ol {{ $attributes->class('ayuda-pasos') }}>{{ $slot }}</ol>
