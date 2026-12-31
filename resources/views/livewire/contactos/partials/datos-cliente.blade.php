{{-- Todos los datos del cliente, siempre a la vista: son pocos, se consultan seguido y plegados pasarían desapercibidos.
     Lo que falta también se muestra, para saber qué completar con «Editar». --}}
@php
    $telefono = trim((string) $cliente->telefono);
    // Un solo número se puede marcar desde el celular; con texto o varios números queda como texto.
    $marcable = preg_match('/^\+?[\d\s().-]{7,20}$/', $telefono) === 1 ? preg_replace('/[^\d+]/', '', $telefono) : null;
    $enlaceMapa = preg_match('~^https?://\S+$~i', (string) $cliente->direccion) === 1;
    $datos = [
        'CI / NIT' => $cliente->documento,
        'Teléfono' => $telefono,
        'Correo' => $cliente->correo,
        'Categoría' => $cliente->categoria?->etiqueta(),
        'Ciudad' => $cliente->ciudad,
        'Municipio' => $cliente->municipio,
        'Zona' => $cliente->zona,
        'Dirección o ubicación' => $cliente->direccion,
    ];
@endphp
<section class="card card-pad" style="margin-bottom:18px" data-test="datos-cliente">
    <div class="card-head">
        <div class="heading"><span class="heading-icon"><x-icon name="user" /></span>{{ __('Datos del cliente') }}</div>
        @if ($cliente->created_at)<span class="subtle">{{ __('Registrado el :fecha', ['fecha' => $cliente->created_at->timezone(config('mozistock.business_timezone'))->format('d/m/Y')]) }}</span>@endif
    </div>
    <dl class="ficha-datos">
        @foreach ($datos as $etiqueta => $valor)
            <div @class(['ancho' => in_array($etiqueta, ['Correo', 'Dirección o ubicación'], true)])>
                <dt>{{ __($etiqueta) }}</dt>
                @if (blank($valor))
                    <dd class="vacio">{{ __('Sin registrar') }}</dd>
                @elseif ($etiqueta === 'Teléfono' && $marcable)
                    <dd><a class="link" href="tel:{{ $marcable }}">{{ $valor }}</a></dd>
                @elseif ($etiqueta === 'Correo')
                    <dd><a class="link" href="mailto:{{ $valor }}">{{ $valor }}</a></dd>
                @elseif ($etiqueta === 'Dirección o ubicación' && $enlaceMapa)
                    <dd><a class="link" href="{{ $valor }}" target="_blank" rel="noopener noreferrer">{{ __('Abrir ubicación') }} <x-icon name="arrow" size="sm" /></a></dd>
                @else
                    <dd>{{ $valor }}</dd>
                @endif
            </div>
        @endforeach
    </dl>
</section>
