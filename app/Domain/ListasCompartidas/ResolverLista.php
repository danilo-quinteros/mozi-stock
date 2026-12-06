<?php

namespace App\Domain\ListasCompartidas;

use App\Enums\Permiso;
use App\Models\ListaCompartida;
use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Encuentra la lista que un usuario quiere cargar (§ 7). El código no da acceso por sí solo: hay que estar en la
 * empresa que es la otra parte y, si la lista tiene destino, ser esa empresa. Cualquier otro caso responde igual
 * que un código inexistente, para no revelar si existe.
 *
 * Pantalla «pedido»: Cyclone carga la compra que le compartió una distribuidora (L1).
 * Pantalla «compra»: una distribuidora carga la cotización o venta que le compartió Cyclone (L2).
 */
final class ResolverLista
{
    public const PANTALLA_PEDIDO = 'pedido';

    public const PANTALLA_COMPRA = 'compra';

    public const INTENTOS_POR_MINUTO = 10;

    /** Lo que escribe el usuario: cuenta para el límite de intentos. */
    public function buscar(User $actor, string $texto, string $pantalla): ListaCompartida
    {
        $llave = 'listas-compartidas:'.$actor->id;

        if (RateLimiter::tooManyAttempts($llave, self::INTENTOS_POR_MINUTO)) {
            throw ValidationException::withMessages(['listaCodigo' => __('Demasiados intentos. Espera un minuto y vuelve a probar.')]);
        }

        RateLimiter::hit($llave, 60);

        $codigo = Codigo::normalizar($texto);
        $lista = $codigo === null ? null : ListaCompartida::query()->where('codigo', $codigo)->first();

        return $this->validar($actor, $lista, $pantalla);
    }

    /** La lista ya elegida en la ventana, al confirmar la carga: se vuelve a comprobar todo. */
    public function verificar(User $actor, ?int $listaId, string $pantalla): ListaCompartida
    {
        return $this->validar($actor, $listaId === null ? null : ListaCompartida::query()->find($listaId), $pantalla);
    }

    private function validar(User $actor, ?ListaCompartida $lista, string $pantalla): ListaCompartida
    {
        $empresaId = $actor->empresa_id === null ? null : (int) $actor->empresa_id;
        $valida = $lista !== null && ! $lista->vencida() && $empresaId !== null
            && ($lista->empresa_destino_id === null || $lista->empresa_destino_id === $empresaId);

        if ($valida && $pantalla === self::PANTALLA_PEDIDO) {
            $valida = $lista->origen_tipo === ListaCompartida::ORIGEN_COMPRA
                && $actor->tienePermiso(Permiso::VentasVender)
                && SocioCyclone::esCyclone($empresaId)
                && SocioCyclone::esDistribuidora($lista->empresa_origen_id);
        } elseif ($valida && $pantalla === self::PANTALLA_COMPRA) {
            $valida = in_array($lista->origen_tipo, [ListaCompartida::ORIGEN_PEDIDO, ListaCompartida::ORIGEN_VENTA], true)
                && $actor->tienePermiso(Permiso::ComprasGestionar)
                && SocioCyclone::esDistribuidora($empresaId)
                && SocioCyclone::esCyclone($lista->empresa_origen_id);
        } else {
            $valida = false;
        }

        if (! $valida) {
            throw ValidationException::withMessages(['listaCodigo' => __('Código no válido o vencido.')]);
        }

        return $lista;
    }
}
