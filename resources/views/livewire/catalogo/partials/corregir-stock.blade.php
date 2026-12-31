@use('App\Support\Decimal')
{{-- Ventana «Corregir stock» (CorrigeStockNegativo): Productos y Producción → Materias primas. --}}
@if ($correccion)
    <x-modal titulo="Corregir stock" :descripcion="$correccion['producto']->nombre.' · '.$correccion['sucursal']" cerrar="cerrarCorreccion">
        <form wire:submit="guardarCorreccion" novalidate data-test="corregir-stock">
            <p class="modal-info" style="margin-bottom:14px">{{ __('Stock en el sistema: :saldo :unidad · Cuenta lo que hay y escríbelo: el ajuste se calcula solo.', ['saldo' => Decimal::formatear($corregirSaldo), 'unidad' => $correccion['producto']->unidadStock()]) }}</p>
            @if (Decimal::comparar($correccion['vencidas'], '0') > 0)
                <p class="modal-info" style="margin-bottom:14px" data-test="corregir-vencidas">{{ __('Hay :vencidas en lotes vencidos y faltan :faltan «Sin lote». Cuenta también las vencidas, o primero dales de baja en Ajustes → Salida → Vencido.', ['vencidas' => Decimal::formatear($correccion['vencidas']), 'faltan' => Decimal::formatear($correccion['faltan'])]) }}</p>
            @endif
            <div class="fields">
                <x-campo etiqueta="¿Cuántos hay de verdad?" campo="contado">
                    <input id="contado" class="input" type="text" inputmode="decimal" autocomplete="off" wire:model.live.debounce.300ms="contado" placeholder="0" autofocus>
                </x-campo>
                @if ($correccion['pideLote'])
                    <x-campo etiqueta="N.º de lote" campo="lote">
                        <input id="lote" class="input" type="text" maxlength="40" autocomplete="off" wire:model="loteConteo">
                    </x-campo>
                    <x-campo etiqueta="Vencimiento" campo="vencimiento">
                        <input id="vencimiento" class="input" type="text" inputmode="numeric" placeholder="{{ __('dd/mm/aaaa') }}" autocomplete="off" wire:model="vencimientoConteo">
                    </x-campo>
                @endif
                <x-campo etiqueta="Nota" campo="nota">
                    <input id="nota" class="input" type="text" maxlength="250" wire:model="notaConteo">
                </x-campo>
            </div>
            @foreach (['lineas', 'sucursal_id'] as $campo)
                @error($campo)<p class="auth-error" role="alert" style="margin-top:10px">{{ $message }}</p>@enderror
            @endforeach
            @if ($correccion['ajuste'] !== null)
                <p class="subtle" style="margin-top:12px" role="status">{{ __('Se registrará un ajuste de +:cantidad.', ['cantidad' => Decimal::formatear($correccion['ajuste'])]) }}</p>
            @endif
            <p class="subtle" style="margin-top:12px">{{ __('Si lo que falta es registrar una compra o un traspaso, regístralo en lugar de corregir aquí: el stock se pone al día solo.') }}</p>
            <div class="modal-actions">
                <button type="button" class="btn ghost" wire:click="cerrarCorreccion">{{ __('Cancelar') }}</button>
                <button class="btn primary" type="submit" wire:loading.attr="disabled" wire:target="guardarCorreccion"><x-icon name="check" /> {{ __('Corregir stock') }}</button>
            </div>
        </form>
    </x-modal>
@endif
