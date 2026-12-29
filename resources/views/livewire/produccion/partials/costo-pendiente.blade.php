{{-- Costo obligatorio de un material (CompletaMateriales). $id, $nombre, $unidad y $propuesto (último costo de compra). --}}
@php($esGratis = (bool) ($gratis[$id] ?? false))
<div class="costo-pendiente" data-test="costo-pendiente-{{ $id }}">
    <label class="field-label" for="costo-{{ $id }}"><x-icon name="status-alert" size="sm" /> {{ __('Sin costo · Costo por :unidad (Bs)', ['unidad' => $unidad]) }}<span class="sr-only"> {{ $nombre }}</span></label>
    <div class="costo-pendiente-campos">
        <input id="costo-{{ $id }}" class="input" type="text" inputmode="decimal" autocomplete="off" placeholder="0,00"
            wire:model.live.debounce.400ms="costos.{{ $id }}" @disabled($esGratis) data-test="costo-{{ $id }}">
        <label class="row"><input type="checkbox" wire:model.live="gratis.{{ $id }}" data-test="gratis-{{ $id }}"><span>{{ __('No tiene costo (es gratis)') }}</span></label>
    </div>
    @if ($propuesto !== null && ! $esGratis)<small class="subtle">{{ __('Es el último costo de compra. Confírmalo o cámbialo.') }}</small>@endif
    @error('costos.'.$id)<p class="auth-error" role="alert">{{ $message }}</p>@enderror
</div>
