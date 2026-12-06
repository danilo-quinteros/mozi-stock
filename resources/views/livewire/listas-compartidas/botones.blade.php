{{-- Botones del módulo Listas compartidas en la pantalla anfitriona. Sin empresa marcada como Cyclone no aparece nada. --}}
@php($comparte = method_exists($this, 'compartirLista') && $this->puedeCompartirLista)
@php($recibe = method_exists($this, 'cargarLista') && $this->puedeCargarLista)
@if ($comparte || $recibe)
    <div class="row" style="gap:8px;flex-wrap:wrap" data-listas-compartidas>
        @if ($recibe)
            <button class="btn ghost" type="button" wire:click="abrirCargaLista"><x-icon name="download" /> {{ __('Cargar desde código') }}</button>
        @endif
        @if ($comparte)
            <button class="btn ghost" type="button" wire:click="compartirLista" wire:loading.attr="disabled" wire:target="compartirLista">
                <x-icon name="send" /> {{ $this instanceof \App\Livewire\Compras\NuevaCompra ? __('Compartir con Cyclone') : __('Compartir') }}
            </button>
        @endif
    </div>
@endif
