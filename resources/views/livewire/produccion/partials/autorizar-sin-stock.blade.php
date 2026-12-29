{{-- Autorización para dejar materiales en negativo (CompletaMateriales). --}}
<label class="producto-opcion autorizar-sin-stock {{ $autorizoSinStock ? 'is-activo' : '' }}">
    <input type="checkbox" wire:model.live="autorizoSinStock" data-test="autorizo-sin-stock">
    <span>
        <b>{{ __('Tengo estos materiales y autorizo el stock negativo') }}</b>
        <small>{{ __('Quedan en negativo hasta que registres la compra o corrijas el conteo. Se guarda quién lo autorizó.') }}</small>
    </span>
</label>
