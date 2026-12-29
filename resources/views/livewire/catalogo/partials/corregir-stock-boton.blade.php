{{-- Solo en filas con stock negativo y para quien registra ajustes. Abre «Corregir stock» (CorrigeStockNegativo). --}}
<button type="button" class="link small corregir-stock" wire:click="corregirStock({{ $producto->id }}, {{ $sucursalVista->id }})" data-test="corregir-stock-{{ $producto->id }}">{{ __('Corregir') }}<span class="sr-only"> {{ $producto->nombre }}</span></button>
