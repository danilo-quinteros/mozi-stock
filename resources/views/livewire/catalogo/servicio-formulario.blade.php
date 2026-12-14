{{-- Formulario de servicio (ESPECIFICACION_SERVICIOS.md § 4): el de productos recortado a datos y precio. Sin marca,
     código de barras, unidad, stock, lotes, presentación ni tallas y colores. --}}
<div>
    <div class="page-head">
        <div>
            <div class="eyebrow">{{ __('Catálogo') }}</div>
            <h1>{{ $servicioId ? __('Editar servicio') : __('Nuevo servicio') }}<span class="accent-text">.</span></h1>
            <p class="lead">{{ __('Un servicio se vende como cualquier producto, pero no lleva stock.') }}</p>
        </div>
    </div>

    <form wire:submit="guardar">
        <div class="stack" style="max-width:860px">
            {{-- 1. Datos del servicio --}}
            <section class="card card-pad" data-test="servicio-datos">
                <div class="card-head"><div><div class="heading">{{ __('Datos del servicio') }}</div><p class="subtle" style="margin:9px 0 0">{{ __('Cómo se llama y cómo lo encuentras al vender.') }}</p></div></div>
                <div class="product-details">
                    <div class="product-upload">
                        <label class="upload-box" for="imagen">
                            @if ($imagen && $imagen->isPreviewable())
                                <img src="{{ $imagen->temporaryUrl() }}" alt="{{ __('Vista previa de la imagen') }}" class="upload-preview-img">
                            @elseif ($servicio?->imagen_path && ! $quitarImagen)
                                <img src="{{ route('productos.imagen', $servicio) }}" alt="{{ __('Imagen actual del servicio') }}" class="upload-preview-img">
                            @else
                                <x-icon name="image" size="lg" style="width:32px;height:32px;color:var(--brand-bright)" />
                            @endif
                            <b>{{ __('Imagen (opcional)') }}</b>
                            <small wire:loading.remove wire:target="imagen">{{ __('Haz clic para elegir una imagen') }}</small>
                            <small wire:loading wire:target="imagen">{{ __('Subiendo…') }}</small>
                            <small>{{ __('JPG, PNG o WebP · máx. 10 MB') }}</small>
                        </label>
                        <input id="imagen" type="file" accept="image/png,image/jpeg,image/webp" wire:model="imagen" hidden>
                        @error('imagen')<p class="auth-error" role="alert">{{ $message }}</p>@enderror
                        @if ($imagen || ($servicio?->imagen_path && ! $quitarImagen))
                            <button class="btn ghost sm" type="button" wire:click="quitarFoto">{{ __('Quitar imagen') }}</button>
                        @endif
                    </div>
                    <div class="fields">
                        <x-campo etiqueta="Nombre del servicio *" campo="nombre" class="producto-campo-ancho">
                            <input id="nombre" class="input" type="text" maxlength="150" wire:model="nombre" placeholder="{{ __('Ej. Cambio de aceite, Corte de cabello') }}" required autofocus data-test="servicio-nombre">
                        </x-campo>
                        <x-campo etiqueta="Categoría" campo="categoria_id">
                            <select id="categoria_id" class="select" wire:model="categoria_id">
                                <option value="">{{ __('Sin categoría') }}</option>
                                @foreach ($categorias as $opcion)
                                    <option value="{{ $opcion->id }}">{{ $opcion->nombre }}</option>
                                @endforeach
                            </select>
                        </x-campo>
                        <x-campo etiqueta="Código" campo="sku">
                            <div class="sku-campo">
                                <input id="sku" class="input" type="text" maxlength="40" wire:model="sku" aria-describedby="sku-ayuda"
                                    placeholder="{{ $sku_auto ? __('Automático') : __('Ej. SER-001') }}" @disabled($sku_auto)
                                    x-bind:disabled="$wire.sku_auto"
                                    x-bind:placeholder="$wire.sku_auto ? @js(__('Automático')) : @js(__('Ej. SER-001'))">
                                <label class="toggle-etiqueta" title="{{ __('Generar el código al guardar') }}">
                                    <input type="checkbox" class="toggle" wire:model.live="sku_auto" data-test="servicio-sku-auto">
                                    <span>{{ __('Auto') }}</span>
                                </label>
                            </div>
                            <small class="subtle sku-ayuda" id="sku-ayuda">{{ __('Las facturas del SIN necesitan un código por servicio.') }}</small>
                        </x-campo>
                        <x-campo etiqueta="Descripción (opcional)" campo="descripcion" class="producto-campo-ancho">
                            <textarea id="descripcion" class="textarea" maxlength="2000" wire:model="descripcion" placeholder="{{ __('Qué incluye el servicio') }}"></textarea>
                        </x-campo>
                    </div>
                </div>
                @if ($servicioId)
                    <label class="row" style="margin-top:16px"><input type="checkbox" class="toggle" wire:model="activo" data-test="servicio-activo"><span>{{ __('Servicio activo (los inactivos no aparecen al vender)') }}</span></label>
                @endif
            </section>

            {{-- 2. Precio --}}
            <section class="card card-pad" data-test="servicio-precios">
                <div class="card-head"><div><div class="heading">{{ __('Precio') }}</div><p class="subtle" style="margin:9px 0 0">{{ __('Lo que cobras por el servicio. En pedidos puedes elegir otro precio si lo cargas abajo.') }}</p></div></div>
                <div class="fields three product-prices-grid">
                    <x-campo etiqueta="Precio (Bs) *" campo="precio_consumidor">
                        <input id="precio_consumidor" class="input" type="text" inputmode="decimal" wire:model="precio_consumidor" placeholder="0,00" required data-test="servicio-precio">
                    </x-campo>
                    @if ($masPrecios)
                        <x-campo etiqueta="Minorista (Bs)" campo="precio_minorista">
                            <input id="precio_minorista" class="input" type="text" inputmode="decimal" wire:model="precio_minorista" placeholder="0,00">
                        </x-campo>
                        <x-campo etiqueta="Mayorista (Bs)" campo="precio_mayorista">
                            <input id="precio_mayorista" class="input" type="text" inputmode="decimal" wire:model="precio_mayorista" placeholder="0,00">
                        </x-campo>
                    @endif
                </div>
                @unless ($masPrecios)
                    <button class="link" type="button" wire:click="$set('masPrecios', true)" data-test="servicio-mas-precios">{{ __('Más precios (minorista y mayorista)') }}</button>
                @endunless
            </section>

            <div class="product-form-actions producto-form-final">
                <a class="btn ghost" href="{{ route('servicios.index') }}">{{ __('Cancelar') }}</a>
                <button class="btn primary" type="submit" wire:loading.attr="disabled" wire:target="guardar,imagen" data-test="guardar-servicio">
                    <x-icon name="check" /> {{ __('Guardar servicio') }}
                </button>
            </div>
        </div>
    </form>
</div>
