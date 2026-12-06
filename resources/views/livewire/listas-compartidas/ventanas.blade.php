@use('App\Support\Decimal')
{{-- Ventanas del módulo Listas compartidas: código compartido y «Cargar desde código». --}}

@if (method_exists($this, 'compartirLista') && $compartidaCodigo)
    @php($enlace = route('listas-compartidas.abrir', $compartidaCodigo))
    @php($empresaNombre = auth()->user()?->empresa?->nombre)
    @php($textoWhatsapp = __('Lista de :empresa: :n productos. Código :codigo. :enlace', ['empresa' => $empresaNombre, 'n' => $compartidaProductos, 'codigo' => $compartidaCodigo, 'enlace' => $enlace]))
    <x-modal :titulo="__('Lista compartida')" cerrar="cerrarCompartida"
        descripcion="Envía el código o el enlace. Solo copia productos y cantidades: no guarda ni confirma nada aquí. Vence en 30 días.">
        <div x-data="{ copiado: '' }">
            <p style="font-size:1.6rem;font-weight:700;letter-spacing:.08em;margin:4px 0 12px" data-codigo-compartido>{{ $compartidaCodigo }}</p>
            <p class="subtle" style="word-break:break-all;margin:0 0 12px">{{ $enlace }}</p>
            <p class="subtle" style="margin:0 0 12px">{{ trans_choice(':n producto compartido.|:n productos compartidos.', $compartidaProductos, ['n' => $compartidaProductos]) }}</p>
            @if ($compartidaFuera !== [])
                <div class="notice" style="margin-bottom:12px"><x-icon name="info" /><div>
                    <b>{{ trans_choice(':n producto no se incluye|:n productos no se incluyen', count($compartidaFuera), ['n' => count($compartidaFuera)]) }}</b>
                    <p>{{ $this instanceof \App\Livewire\Compras\NuevaCompra ? __('No son de Cyclone:') : __('No están en el catálogo de las distribuidoras:') }} {{ implode(', ', $compartidaFuera) }}</p>
                </div></div>
            @endif
            <div class="modal-actions" style="flex-wrap:wrap">
                <button type="button" class="btn ghost" x-on:click="navigator.clipboard.writeText(@js($compartidaCodigo)); copiado = 'codigo'">
                    <x-icon name="check" x-show="copiado === 'codigo'" /> {{ __('Copiar código') }}
                </button>
                <button type="button" class="btn ghost" x-on:click="navigator.clipboard.writeText(@js($enlace)); copiado = 'enlace'">
                    <x-icon name="check" x-show="copiado === 'enlace'" /> {{ __('Copiar enlace') }}
                </button>
                <a class="btn primary" href="https://wa.me/?text={{ rawurlencode($textoWhatsapp) }}" target="_blank" rel="noopener noreferrer"><x-icon name="send" /> {{ __('Enviar por WhatsApp') }}</a>
            </div>
        </div>
    </x-modal>
@endif

@if (method_exists($this, 'cargarLista') && $listaAbierta)
    @php($vista = $this->listaVista)
    <x-modal :titulo="__('Cargar desde código')" cerrar="cerrarCargaLista"
        :descripcion="$this instanceof \App\Livewire\Pedidos\Editor
            ? 'Escribe el código que te envió la distribuidora. Los productos se agregan al pedido con tus precios; nada se vende hasta que confirmes.'
            : 'Escribe el código que te envió Cyclone. Los productos se agregan a la compra con su precio como costo; nada se registra hasta que confirmes.'">
        <form wire:submit="buscarLista" class="row" style="gap:8px;align-items:flex-start;margin-bottom:12px">
            <div class="field" style="flex:1;margin:0">
                <input class="input" type="text" wire:model="listaCodigo" maxlength="40" placeholder="CY-XXXX-XXXX" autocomplete="off" autofocus aria-label="{{ __('Código') }}">
                @error('listaCodigo')<p class="auth-error" role="alert">{{ $message }}</p>@enderror
            </div>
            <button class="btn ghost" type="submit" wire:loading.attr="disabled" wire:target="buscarLista"><x-icon name="search" /> {{ __('Ver lista') }}</button>
        </form>

        @if ($vista)
            <p class="subtle" style="margin:0 0 8px">
                {{ __(':origen · :fecha · :n productos', ['origen' => $vista['origen'], 'fecha' => $vista['fecha']->timezone(config('mozistock.business_timezone'))->format('d/m/Y H:i'), 'n' => count($vista['lineas'])]) }}
            </p>
            @if ($vista['ultima_carga'])
                <div class="notice" style="margin-bottom:10px"><x-icon name="info" /><div><p>{{ __('Ya cargaste esta lista el :fecha. Puedes cargarla igual.', ['fecha' => $vista['ultima_carga']->timezone(config('mozistock.business_timezone'))->format('d/m/Y \a \l\a\s H:i')]) }}</p></div></div>
            @endif
            @if (isset($vista['cliente']))
                <p class="subtle" style="margin:0 0 10px">
                    @if ($vista['cliente'])
                        {{ __('Cliente: :nombre', ['nombre' => $vista['cliente']['nombre']]) }} · {{ $vista['cliente']['recordado'] ? __('recordado') : __('mismo NIT') }}
                    @else
                        {{ __('Elige el cliente en el pedido, como siempre.') }}
                    @endif
                </p>
            @endif
            <div class="table-wrap" style="max-height:320px;overflow:auto">
                <table>
                    <thead><tr>
                        <th>{{ __('Producto') }}</th><th>{{ __('Cantidad') }}</th>
                        @if (isset($vista['cliente']))<th>{{ __('Stock') }}</th>@else<th>{{ __('Costo') }}</th>@endif
                        <th></th>
                    </tr></thead>
                    <tbody>
                        @foreach ($vista['lineas'] as $linea)
                            <tr wire:key="lista-linea-{{ $loop->index }}">
                                <td>{{ $linea['nombre'] }}</td>
                                <td>{{ Decimal::formatear($linea['cantidad']) }}</td>
                                @if (isset($vista['cliente']))
                                    <td>{{ $linea['stock'] === null ? '—' : Decimal::formatear($linea['stock']) }}</td>
                                @else
                                    <td>{{ $linea['costo'] === null ? '—' : Decimal::bs($linea['costo']) }}</td>
                                @endif
                                <td>
                                    @if ($linea['motivo'])
                                        <span class="badge warning">{{ $linea['motivo'] }}</span>
                                    @elseif (($linea['catalogo_id'] ?? null) !== null)
                                        <span class="badge info">{{ __('Se agrega a tu catálogo') }}</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        <div class="modal-actions">
            <button type="button" class="btn ghost" wire:click="cerrarCargaLista">{{ __('Cancelar') }}</button>
            @if ($vista)
                <button type="button" class="btn primary" wire:click="cargarLista" wire:loading.attr="disabled" wire:target="cargarLista">
                    <x-icon name="check" /> {{ $this instanceof \App\Livewire\Pedidos\Editor ? __('Cargar en el pedido') : __('Cargar en la compra') }}
                </button>
            @endif
        </div>
    </x-modal>
@endif

@if (method_exists($this, 'recordarClienteLista') && $listaDistribuidoraId && $cliente_id && $this->listaDistribuidoraNombre)
    <div class="notice" style="margin:14px 0" data-recordar-cliente><x-icon name="info" /><div>
        <p>{{ __('¿Este cliente es :distribuidora? Recuérdalo y las próximas listas lo traerán elegido.', ['distribuidora' => $this->listaDistribuidoraNombre]) }}</p>
        <div class="row" style="gap:8px;margin-top:8px">
            <button type="button" class="btn sm primary" wire:click="recordarClienteLista">{{ __('Recordar este cliente para :distribuidora', ['distribuidora' => $this->listaDistribuidoraNombre]) }}</button>
            <button type="button" class="btn sm ghost" wire:click="olvidarSugerenciaCliente">{{ __('Ahora no') }}</button>
        </div>
    </div></div>
@endif
