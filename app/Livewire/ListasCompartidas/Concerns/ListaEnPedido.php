<?php

namespace App\Livewire\ListasCompartidas\Concerns;

use App\Domain\ListasCompartidas\Actions\EnviarLista;
use App\Domain\ListasCompartidas\Lineas;
use App\Domain\ListasCompartidas\Listas;
use App\Models\Cliente;
use App\Models\Empresa;
use App\Models\Pedido;
use App\Models\User;
use App\Support\Decimal;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;

/**
 * «Enviar a distribuidora» en el editor de pedidos de Cyclone (ESPECIFICACION_LISTAS_COMPARTIDAS.md § 3.2): muestra el
 * desglose con los precios finales y crea la lista. El pedido no se guarda ni se vende.
 * Sin empresa marcada como Cyclone no aparece nada.
 */
trait ListaEnPedido
{
    public bool $enviandoDistribuidora = false;

    public string $listaDistribuidora = '';

    #[Computed]
    public function puedeEnviarADistribuidora(): bool
    {
        if (Listas::lado($this->actorListaPedido()) !== Listas::LADO_CYCLONE) {
            return false;
        }

        return $this->pedidoId === null || Pedido::query()->whereKey($this->pedidoId)->first()?->estaPendiente() === true;
    }

    /** @return array<int, string> */
    #[Computed]
    public function distribuidorasLista(): array
    {
        return Listas::distribuidoras();
    }

    /**
     * Lo que se enviaría: las mismas líneas que arma el servidor al enviar.
     *
     * @return array{lineas: list<array{clave: string, nombre: string, cantidad: string, precio: string|null}>, fuera: list<string>, total: string, error: string|null}
     */
    #[Computed]
    public function desgloseDistribuidora(): array
    {
        try {
            $armado = Lineas::desdePedido((int) $this->actorListaPedido()->empresa_id, $this->lineas, $this->pedidoId);
        } catch (ValidationException $e) {
            return ['lineas' => [], 'fuera' => [], 'total' => '0.00', 'error' => (string) collect($e->errors())->flatten()->first()];
        }

        return $armado + ['total' => Lineas::total($armado['lineas']), 'error' => null];
    }

    /** El pedido tiene descuento global: no se reparte en la lista. */
    #[Computed]
    public function listaSinDescuentoGlobal(): bool
    {
        $valor = Decimal::normalizar(blank($this->descuento_global_valor) ? '0' : $this->descuento_global_valor, Decimal::ESCALA_DINERO);

        return $valor !== null && Decimal::comparar($valor, '0', Decimal::ESCALA_DINERO) > 0;
    }

    public function revisarEnvioDistribuidora(): void
    {
        if (! $this->puedeEnviarADistribuidora() || $this->lineas === []) {
            return;
        }

        $distribuidoras = Listas::distribuidoras();

        if (! array_key_exists((int) $this->listaDistribuidora, $distribuidoras)) {
            $this->listaDistribuidora = '';
        }

        // Propuesta: la distribuidora con el mismo NIT que el cliente del pedido.
        if ($this->listaDistribuidora === '' && $this->cliente_id !== null) {
            $documento = trim((string) Cliente::query()->whereKey($this->cliente_id)->value('documento'));
            $propuesta = $documento === '' ? null : Empresa::query()->whereIn('id', array_keys($distribuidoras))
                ->where('nit', $documento)->value('id');
            $this->listaDistribuidora = $propuesta === null ? '' : (string) $propuesta;
        }

        $this->resetValidation('listaDistribuidora');
        $this->enviandoDistribuidora = true;
    }

    public function enviarADistribuidora(EnviarLista $accion): void
    {
        // Un doble clic encuentra la ventana cerrada y no crea dos listas.
        if (! $this->enviandoDistribuidora) {
            return;
        }

        if ($this->listaDistribuidora === '') {
            $this->addError('listaDistribuidora', __('Elige la distribuidora.'));

            return;
        }

        $this->enviandoDistribuidora = false;

        try {
            $lista = $accion->desdePedido($this->actorListaPedido(), $this->lineas, $this->pedidoId, (int) $this->listaDistribuidora);
        } catch (ValidationException $e) {
            $this->avisar((string) collect($e->errors())->flatten()->first(), 'warning');

            return;
        }

        session()->flash('aviso', __('Lista :codigo enviada. No se registró ninguna venta.', ['codigo' => $lista->codigo]));
        $this->redirectRoute('listas-compartidas.ver', $lista->codigo, navigate: false);
    }

    private function actorListaPedido(): User
    {
        /** @var User */
        return Auth::user();
    }
}
