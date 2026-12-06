<?php

namespace App\Livewire\ListasCompartidas\Concerns;

use App\Domain\ListasCompartidas\Actions\ConvertirEnCompra;
use App\Domain\ListasCompartidas\Actions\EnviarLista;
use App\Domain\ListasCompartidas\Lineas;
use App\Domain\ListasCompartidas\Listas;
use App\Models\Compra;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;

/**
 * Nueva compra de una distribuidora (ESPECIFICACION_LISTAS_COMPARTIDAS.md § 3.1 y § 3.3):
 *  - «Enviar a Cyclone»: muestra el desglose y crea la lista. La compra no se guarda.
 *  - «Convertir en compra»: con ?lista=CÓDIGO de una lista aceptada, la pantalla se abre llenada; al confirmar, la
 *    compra queda unida a la lista dentro de la misma transacción (vincularListaCompra).
 * Sin empresa marcada como Cyclone no aparece nada.
 */
trait ListaEnCompra
{
    public bool $enviandoCyclone = false;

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

    #[Computed]
    public function puedeEnviarACyclone(): bool
    {
        return ! $this->soloMateriaPrima && $this->listaCompraId === null
            && Listas::lado($this->actorListaCompra()) === Listas::LADO_DISTRIBUIDORA;
    }

    /**
     * Lo que se enviaría: las mismas líneas que arma el servidor al enviar.
     *
     * @return array{lineas: list<array{clave: string, nombre: string, cantidad: string, precio: string|null}>, fuera: list<string>, total: string}
     */
    #[Computed]
    public function desgloseCyclone(): array
    {
        $armado = Lineas::desdeCompra((int) $this->actorListaCompra()->empresa_id, $this->lineas);

        return $armado + ['total' => Lineas::total($armado['lineas'])];
    }

    public function revisarEnvioCyclone(): void
    {
        if (! $this->puedeEnviarACyclone()) {
            return;
        }

        if ($this->lineas === []) {
            $this->addError('lineas', __('Agrega al menos un producto.'));

            return;
        }

        $this->enviandoCyclone = true;
    }

    public function enviarACyclone(EnviarLista $accion): void
    {
        // Se cierra antes de enviar: un doble clic encuentra la ventana cerrada y no crea dos listas.
        if (! $this->enviandoCyclone) {
            return;
        }

        $this->enviandoCyclone = false;

        try {
            $lista = $accion->desdeCompra($this->actorListaCompra(), $this->lineas);
        } catch (ValidationException $e) {
            $this->avisar((string) collect($e->errors())->flatten()->first(), 'warning');

            return;
        }

        session()->flash('aviso', __('Lista :codigo enviada a Cyclone. No se registró ninguna compra.', ['codigo' => $lista->codigo]));
        $this->redirectRoute('listas-compartidas.ver', $lista->codigo, navigate: false);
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
