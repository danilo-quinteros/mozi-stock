<?php

namespace App\Domain\ListasCompartidas\Actions;

use App\Domain\Auditoria\Auditor;
use App\Models\ListaCompartida;
use App\Models\ListaCompartidaCarga;
use App\Models\User;

/**
 * Deja constancia de que una empresa cargó una lista en su pantalla: sirve para el aviso «Ya cargaste esta lista»
 * y para la auditoría (sin datos personales). No toca ventas, compras, stock ni dinero.
 */
final class RegistrarCarga
{
    public function __construct(private readonly Auditor $auditor) {}

    public function ejecutar(User $actor, ListaCompartida $lista, string $pantalla, int $productos): void
    {
        $carga = new ListaCompartidaCarga;
        $carga->lista_id = $lista->id;
        $carga->empresa_id = (int) $actor->empresa_id;
        $carga->user_id = $actor->id;
        $carga->pantalla = $pantalla;
        $carga->save();

        $this->auditor->registrar('lista_compartida.cargada', $carga, $actor, (int) $actor->empresa_id, null, [
            'codigo' => $lista->codigo, 'pantalla' => $pantalla, 'productos' => $productos,
        ]);
    }
}
