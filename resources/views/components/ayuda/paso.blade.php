@props(['titulo' => null])
<li {{ $attributes }}>
    <div>
        @if ($titulo)<b class="ayuda-paso-titulo">{{ $titulo }}</b>@endif
        {{ $slot }}
    </div>
</li>
