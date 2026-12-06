<?php

namespace App\Livewire\ListasCompartidas\Concerns;

use App\Domain\CatalogoExterno\Actions\AgregarProductoExterno;
use App\Domain\ListasCompartidas\Actions\RecordarCliente;
use App\Domain\ListasCompartidas\Actions\RegistrarCarga;
use App\Domain\ListasCompartidas\PrepararCarga;
use App\Domain\ListasCompartidas\ResolverLista;
use App\Domain\ListasCompartidas\SocioCyclone;
use App\Enums\Permiso;
use App\Livewire\Compras\NuevaCompra;
use App\Livewire\Pedidos\Editor;
use App\Models\Empresa;
use App\Models\Pedido;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;

/**
 * «Cargar desde código» de las pantallas anfitrionas (§ 3): Nuevo pedido de Cyclone (L1) y Nueva compra de una
 * distribuidora (L2). La ventana muestra la lista antes de cargar; al cargar, cada producto se agrega con
 * agregarCantidad(), igual que el escáner. La pantalla no se guarda: la empresa revisa y confirma como siempre.
 * El servidor vuelve a validar y a traducir la lista en cada paso (ResolverLista y PrepararCarga).
 */
trait RecibeListaCompartida
{
    public bool $listaAbierta = false;

    public string $listaCodigo = '';

    #[Locked]
    public ?int $listaId = null;

    /** Tras cargar en un pedido sin cliente recordado: ofrecer «Recordar este cliente para …». */
    #[Locked]
    public ?int $listaDistribuidoraId = null;

    /** El enlace /compartido/{codigo} llega con ?lista=…: la ventana se abre con el código ya buscado. */
    public function mountRecibeListaCompartida(): void
    {
        $codigo = request()->query('lista');

        if (! is_string($codigo) || $codigo === '' || ! $this->puedeCargarLista()) {
            return;
        }

        $this->listaAbierta = true;
        $this->listaCodigo = mb_substr($codigo, 0, 40);

        try {
            $this->buscarLista(app(ResolverLista::class));
        } catch (ValidationException $e) {
            $this->addError('listaCodigo', (string) collect($e->errors())->flatten()->first());
        }
    }

    #[Computed]
    public function puedeCargarLista(): bool
    {
        /** @var User|null $actor */
        $actor = Auth::user();
        $empresaId = $actor?->empresa_id === null ? null : (int) $actor->empresa_id;

        if ($actor === null || SocioCyclone::empresaId() === null) {
            return false;
        }

        return match (true) {
            $this instanceof NuevaCompra => ! $this->soloMateriaPrima && $actor->tienePermiso(Permiso::ComprasGestionar)
                && SocioCyclone::esDistribuidora($empresaId),
            $this instanceof Editor => ($this->pedidoId === null || Pedido::query()->whereKey($this->pedidoId)->first()?->estaPendiente() === true)
                && $actor->tienePermiso(Permiso::VentasVender) && SocioCyclone::esCyclone($empresaId),
            default => false,
        };
    }

    public function abrirCargaLista(): void
    {
        $this->reset('listaCodigo', 'listaId');
        $this->resetValidation('listaCodigo');
        $this->listaAbierta = $this->puedeCargarLista();
    }

    public function cerrarCargaLista(): void
    {
        $this->reset('listaAbierta', 'listaCodigo', 'listaId');
        $this->resetValidation('listaCodigo');
    }

    public function buscarLista(ResolverLista $resolver): void
    {
        $this->listaId = null;
        $this->resetValidation('listaCodigo');
        $this->listaId = $resolver->buscar($this->actorLista(), $this->listaCodigo, $this->pantallaLista())->id;
    }

    /**
     * Vista previa de la lista elegida, traducida a los productos de esta empresa.
     *
     * @return array<string, mixed>|null
     */
    #[Computed]
    public function listaVista(): ?array
    {
        if ($this->listaId === null) {
            return null;
        }

        try {
            $actor = $this->actorLista();
            $lista = app(ResolverLista::class)->verificar($actor, $this->listaId, $this->pantallaLista());
        } catch (ValidationException) {
            return null;
        }

        $preparar = app(PrepararCarga::class);

        return ['codigo' => $lista->codigo] + ($this instanceof Editor
            ? $preparar->paraPedido($actor, $lista, $this->sucursal_id === null ? null : (int) $this->sucursal_id)
            : $preparar->paraCompra($actor, $lista));
    }

    public function cargarLista(ResolverLista $resolver, PrepararCarga $preparar, RegistrarCarga $registrar, AgregarProductoExterno $agregarExterno): void
    {
        $actor = $this->actorLista();
        $listaId = $this->listaId;
        // Se cierra antes de cargar: un doble clic encuentra la ventana vacía y no carga dos veces.
        $this->reset('listaAbierta', 'listaCodigo', 'listaId');

        try {
            $lista = $resolver->verificar($actor, $listaId, $this->pantallaLista());
        } catch (ValidationException $e) {
            $this->avisar((string) collect($e->errors())->flatten()->first(), 'warning');

            return;
        }

        $cargados = 0;
        $fuera = 0;

        if ($this instanceof Editor) {
            $datos = $preparar->paraPedido($actor, $lista, $this->sucursal_id === null ? null : (int) $this->sucursal_id);

            foreach ($datos['lineas'] as $linea) {
                if ($linea['producto_id'] === null) {
                    $fuera++;

                    continue;
                }

                $this->agregarCantidad($linea['producto_id'], $linea['cantidad']);
                $cargados++;
            }

            if ($this->cliente_id === null && $datos['cliente'] !== null) {
                $this->cliente_id = $datos['cliente']['id'];
            }

            $this->listaDistribuidoraId = ($datos['cliente']['recordado'] ?? false) ? null : $datos['distribuidora_id'];
        } else {
            $datos = $preparar->paraCompra($actor, $lista);

            foreach ($datos['lineas'] as $linea) {
                $productoId = $linea['producto_id'];

                if ($productoId === null && $linea['catalogo_id'] !== null) {
                    try {
                        $productoId = $agregarExterno->ejecutar($actor, $linea['catalogo_id'])->id;
                    } catch (ValidationException) {
                        $productoId = null;
                    }
                }

                if ($productoId === null) {
                    $fuera++;

                    continue;
                }

                $this->agregarCantidad($productoId, $linea['cantidad'], $linea['costo']);
                $cargados++;
            }

            if ($datos['proveedor_id'] !== null) {
                $this->proveedor_id = (string) $datos['proveedor_id'];
            }
        }

        if ($cargados === 0) {
            $this->avisar(__('Ningún producto de la lista se pudo cargar.'), 'warning');

            return;
        }

        $registrar->ejecutar($actor, $lista, $this->pantallaLista(), $cargados);
        $this->avisar($fuera === 0
            ? __('Lista :codigo cargada: :n productos. Revisa y confirma como siempre.', ['codigo' => $lista->codigo, 'n' => $cargados])
            : __('Lista :codigo cargada: :n productos; :fuera quedaron fuera.', ['codigo' => $lista->codigo, 'n' => $cargados, 'fuera' => $fuera]));
    }

    /** Nombre de la distribuidora de la última lista cargada, para «Recordar este cliente para …». */
    #[Computed]
    public function listaDistribuidoraNombre(): ?string
    {
        return $this->listaDistribuidoraId === null ? null
            : Empresa::query()->whereKey($this->listaDistribuidoraId)->value('nombre');
    }

    public function recordarClienteLista(RecordarCliente $accion): void
    {
        if (! $this instanceof Editor || $this->listaDistribuidoraId === null || $this->cliente_id === null) {
            return;
        }

        $accion->ejecutar($this->actorLista(), $this->listaDistribuidoraId, (int) $this->cliente_id);
        $this->listaDistribuidoraId = null;
        $this->avisar(__('Cliente recordado: las próximas listas de esta distribuidora lo traerán elegido.'));
    }

    public function olvidarSugerenciaCliente(): void
    {
        $this->listaDistribuidoraId = null;
    }

    private function pantallaLista(): string
    {
        return $this instanceof Editor ? ResolverLista::PANTALLA_PEDIDO : ResolverLista::PANTALLA_COMPRA;
    }

    private function actorLista(): User
    {
        /** @var User */
        return Auth::user();
    }
}
