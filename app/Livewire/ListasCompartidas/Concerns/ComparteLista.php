<?php

namespace App\Livewire\ListasCompartidas\Concerns;

use App\Domain\ListasCompartidas\Actions\Compartir;
use App\Domain\ListasCompartidas\SocioCyclone;
use App\Enums\Permiso;
use App\Livewire\Compras\NuevaCompra;
use App\Livewire\Pedidos\Editor;
use App\Livewire\Ventas\Detalle;
use App\Models\Pedido;
use App\Models\User;
use App\Models\Venta;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;

/**
 * Botón «Compartir» de las pantallas anfitrionas (ESPECIFICACION_LISTAS_COMPARTIDAS.md § 3):
 * Nueva compra (distribuidora → Cyclone), cotización guardada y detalle de venta (Cyclone → distribuidora).
 * Solo crea la lista con su código; la pantalla sigue igual y nada se guarda, vende ni cobra.
 * Si no hay empresa marcada como Cyclone, el botón no aparece.
 */
trait ComparteLista
{
    #[Locked]
    public ?string $compartidaCodigo = null;

    #[Locked]
    public int $compartidaProductos = 0;

    /** @var list<string> */
    #[Locked]
    public array $compartidaFuera = [];

    #[Computed]
    public function puedeCompartirLista(): bool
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
            $this instanceof Editor => $this->pedidoId !== null && $actor->tienePermiso(Permiso::VentasVender)
                && SocioCyclone::esCyclone($empresaId) && Pedido::query()->whereKey($this->pedidoId)->first()?->estaPendiente() === true,
            $this instanceof Detalle => $actor->tienePermiso(Permiso::VentasVender) && SocioCyclone::esCyclone($empresaId),
            default => false,
        };
    }

    public function compartirLista(Compartir $accion): void
    {
        /** @var User $actor */
        $actor = Auth::user();

        try {
            $resultado = match (true) {
                $this instanceof NuevaCompra => $accion->desdeCompra($actor, $this->lineas),
                $this instanceof Editor => $accion->desdePedido($actor, Pedido::query()->whereKey($this->pedidoId)->firstOrFail()),
                $this instanceof Detalle => $accion->desdeVenta($actor, Venta::query()->whereKey($this->ventaId)->firstOrFail()),
                default => throw new AuthorizationException,
            };
        } catch (ValidationException $e) {
            $this->avisar((string) collect($e->errors())->flatten()->first(), 'warning');

            return;
        }

        $this->compartidaCodigo = $resultado['lista']->codigo;
        $this->compartidaProductos = count($resultado['lista']->lineas);
        $this->compartidaFuera = $resultado['fuera'];
    }

    public function cerrarCompartida(): void
    {
        $this->reset('compartidaCodigo', 'compartidaProductos', 'compartidaFuera');
    }
}
