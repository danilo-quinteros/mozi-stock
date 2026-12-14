@use('App\Support\Decimal')
{{-- Inventario → Servicios (ESPECIFICACION_SERVICIOS.md § 3): como el catálogo de productos, sin stock. --}}
<div>
    <div class="page-head">
        <div>
            <div class="eyebrow">{{ __('Catálogo') }}</div>
            <h1>{{ __('Servicios') }}<span class="accent-text">.</span></h1>
            <p class="lead">{{ __('Lo que cobras por tu trabajo. Se venden como cualquier producto, sin stock.') }}</p>
        </div>
        @if ($administra)
            <div class="page-actions">
                <a class="btn ghost" href="{{ route('productos.carga-rapida') }}" data-test="boton-carga-rapida"><x-icon name="table" /> {{ __('Carga rápida') }}</a>
                <a class="btn primary" href="{{ route('servicios.crear') }}" data-test="nuevo-servicio"><x-icon name="plus" /> {{ __('Nuevo servicio') }}</a>
            </div>
        @endif
    </div>

    <section class="card card-pad">
        <div class="card-head"><div class="heading"><span class="heading-icon"><x-icon name="tool" /></span>{{ __('Catálogo de servicios') }}</div></div>
        <div class="tool-row">
            <div class="search">
                <x-icon name="search" />
                <input class="input" type="search" wire:model.live.debounce.350ms="buscar" placeholder="{{ __('Buscar por nombre o código...') }}" aria-label="{{ __('Buscar servicios') }}">
            </div>
            <select class="select" wire:model.live="categoria" aria-label="{{ __('Filtrar por categoría') }}">
                <option value="">{{ __('Todas las categorías') }}</option>
                @foreach ($categorias as $opcion)
                    <option value="{{ $opcion->id }}">{{ $opcion->nombre }}</option>
                @endforeach
            </select>
        </div>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>{{ __('Servicio') }}</th><th>{{ __('Categoría') }}</th><th>{{ __('Precio') }}</th><th>{{ __('Minorista') }}</th><th>{{ __('Mayorista') }}</th><th>{{ __('Estado') }}</th>
                        @if ($administra)<th><span class="sr-only">{{ __('Acción') }}</span></th>@endif
                    </tr>
                </thead>
                <tbody>
                    @forelse ($servicios as $servicio)
                        <tr wire:key="servicio-{{ $servicio->id }}" @if (! $servicio->activo) style="opacity:.6" @endif data-test="servicio-{{ $servicio->id }}">
                            <td data-label="{{ __('Servicio') }}">
                                <div class="item-name">
                                    <span class="token" style="overflow:hidden">
                                        @if ($servicio->imagen_path)
                                            <img src="{{ route('productos.imagen', $servicio) }}" alt="" loading="lazy" style="width:100%;height:100%;object-fit:cover">
                                        @else
                                            <x-icon name="tool" size="sm" />
                                        @endif
                                    </span>
                                    <span>
                                        <b>{{ $servicio->nombre }}</b>
                                        <small>{{ $servicio->sku ?? '—' }}@if ($servicio->descripcion) · {{ \Illuminate\Support\Str::limit($servicio->descripcion, 70) }}@endif</small>
                                    </span>
                                </div>
                            </td>
                            <td data-label="{{ __('Categoría') }}">{{ $servicio->categoria->nombre ?? '—' }}</td>
                            <td data-label="{{ __('Precio') }}"><b>{{ Decimal::bs($servicio->precio_consumidor) }}</b></td>
                            <td data-label="{{ __('Minorista') }}">{{ $servicio->precio_minorista === null ? '—' : Decimal::bs($servicio->precio_minorista) }}</td>
                            <td data-label="{{ __('Mayorista') }}">{{ $servicio->precio_mayorista === null ? '—' : Decimal::bs($servicio->precio_mayorista) }}</td>
                            <td data-label="{{ __('Estado') }}">
                                @if ($servicio->activo)
                                    <span class="badge success">{{ __('Activo') }}</span>
                                @else
                                    <span class="badge">{{ __('Inactivo') }}</span>
                                @endif
                            </td>
                            @if ($administra)
                                <td data-label="{{ __('Acción') }}"><a class="btn ghost sm" href="{{ route('servicios.editar', $servicio) }}" data-test="editar-servicio-{{ $servicio->id }}"><x-icon name="edit" size="sm" /> {{ __('Editar') }}</a></td>
                            @endif
                        </tr>
                    @empty
                        <tr><td colspan="{{ $administra ? 7 : 6 }}"><div class="empty">
                            @if (trim($buscar) === '' && $categoria === '')
                                {{ __('Todavía no hay servicios. Crea el primero con «Nuevo servicio».') }}
                            @else
                                {{ __('No hay servicios que coincidan con la búsqueda.') }}
                            @endif
                        </div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($servicios->hasPages())
            <div class="table-footer">
                <span>{{ __('Página :currentpage de :lastpage', ['currentpage' => $servicios->currentPage(), 'lastpage' => $servicios->lastPage()]) }}</span>
                <span class="row">
                    @unless ($servicios->onFirstPage())<button class="btn ghost sm" type="button" wire:click="previousPage">{{ __('Anterior') }}</button>@endunless
                    @if ($servicios->hasMorePages())<button class="btn ghost sm" type="button" wire:click="nextPage">{{ __('Siguiente') }}</button>@endif
                </span>
            </div>
        @endif
    </section>

    <x-aviso :mensaje="$aviso" :numero="$avisoNumero" />
</div>
