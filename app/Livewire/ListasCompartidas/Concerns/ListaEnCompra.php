<?php

namespace App\Livewire\ListasCompartidas\Concerns;

use App\Domain\ListasCompartidas\Actions\ConvertirEnCompra;
use App\Domain\ListasCompartidas\Listas;
use App\Models\Compra;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

/**
 * «Convertir en compra» en Nueva compra (ESPECIFICACION_LISTAS_COMPARTIDAS.md § 3.3): con ?lista=CÓDIGO de una lista
 * aceptada, la pantalla se abre llenada; al confirmar, la compra queda unida a la lista dentro de la misma transacción
 * (vincularListaCompra). Las listas se crean en «Compras a Cyclone», no aquí. Sin empresa marcada como Cyclone no
 * aparece nada.
 */
trait ListaEnCompra
{
    /** Lista aceptada que esta compra convierte. */
    #[Locked]
    public ?int $listaCompraId = null;

    #[Locked]
    public ?string $listaCompraCodigo = null;

    /** @var list<string> */
    #[Locked]
    public array $listaCompraFuera = [];

    public function mountListaEnCompra(): void
    {
        $codigo = request()->query('lista');

        if (! is_string($codigo) || $codigo === '' || $this->soloMateriaPrima) {
            return;
        }

        $actor = $this->actorListaCompra();
        $convertir = app(ConvertirEnCompra::class);

        try {
            $visible = Listas::visible($actor, $codigo);
            $lista = $convertir->aceptadaSinCompra($actor, $visible['lista']->id);
        } catch (ModelNotFoundException|AuthorizationException) {
            return;
        } catch (ValidationException $e) {
            $this->avisar((string) collect($e->errors())->flatten()->first(), 'warning');

            return;
        }

        $datos = $convertir->paraCompra($actor, $lista);

        if ($datos['lineas'] === []) {
            $this->avisar(__('Ningún producto de la lista está en tu catálogo. Pide al administrador que los agregue.'), 'warning');

            return;
        }

        foreach ($datos['lineas'] as $linea) {
            $this->agregarCantidad($linea['producto_id'], $linea['cantidad'], $linea['costo']);
        }

        if ($datos['proveedor_id'] !== null) {
            $this->proveedor_id = (string) $datos['proveedor_id'];
        }

        $this->referencia = __('Lista :codigo de Cyclone', ['codigo' => $lista->codigo]);
        $this->listaCompraId = $lista->id;
        $this->listaCompraCodigo = $lista->codigo;
        $this->listaCompraFuera = $datos['fuera'];
    }

    /** Llamado dentro de la transacción de la compra: si viene de una lista, la une a ella. */
    protected function vincularListaCompra(User $actor, Compra $compra): void
    {
        if ($this->listaCompraId !== null) {
            app(ConvertirEnCompra::class)->vincular($actor, $this->listaCompraId, $compra);
        }
    }

    private function actorListaCompra(): User
    {
        /** @var User */
        return Auth::user();
    }
}
