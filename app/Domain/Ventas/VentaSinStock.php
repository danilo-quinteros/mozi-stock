<?php

namespace App\Domain\Ventas;

use App\Domain\Identidad\PermisosUsuario;
use App\Domain\Inventario\LibroLotes;
use App\Enums\Permiso;
use App\Models\Producto;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Venta sin stock registrado (decisión del propietario, 29/12/2026): el producto está en la mano, pero el sistema
 * todavía no lo sabe. Hacen falta dos cosas: el interruptor de la empresa, que vale para todos los usuarios que venden
 * (31/12/2026), y que quien vende confirme el aviso con esos productos. Las pantallas preguntan aquí qué mostrar;
 * ConfirmarVenta vuelve a preguntar dentro de la transacción.
 *
 * Los productos que se llevan por lote necesitan además su propia casilla (31/12/2026): sale primero lo vigente y lo que
 * falta queda en «Sin lote», bajo cero, hasta el próximo ingreso o conteo (LibroLotes). Lo vencido registrado nunca se
 * descuenta: si lo hay, el aviso lo dice para que quien vende revise la fecha.
 */
final class VentaSinStock
{
    public function __construct(private readonly LibroLotes $lotes, private readonly PermisosUsuario $permisos) {}

    /** Si la empresa lo permite y el usuario puede vender. Lee el interruptor de la base, no de la sesión. */
    public function permitida(User $actor): bool
    {
        return $actor->tienePermiso(Permiso::VentasVender) && $this->permisos->vendeSinStock((int) $actor->empresa_id);
    }

    /** Si además la empresa lo permite con los productos que se llevan por lote. */
    public function permitidaConLotes(User $actor): bool
    {
        return $this->permitida($actor)
            && (bool) DB::table('empresas')->where('id', $actor->empresa_id)->value('vender_sin_stock_lotes');
    }

    /**
     * Si el producto admite quedar en negativo: controla stock y no se lleva por lote, o la empresa también lo permite
     * con lotes ($conLotes, de permitidaConLotes).
     */
    public function admite(Producto $producto, bool $conLotes): bool
    {
        return $producto->controla_stock
            && ($conLotes || ! ($producto->controla_vencimiento && $this->lotes->activo((int) $producto->empresa_id)));
    }
}
