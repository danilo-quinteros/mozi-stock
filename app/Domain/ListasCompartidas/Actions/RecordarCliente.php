<?php

namespace App\Domain\ListasCompartidas\Actions;

use App\Domain\Auditoria\Auditor;
use App\Domain\ListasCompartidas\SocioCyclone;
use App\Enums\Permiso;
use App\Models\Cliente;
use App\Models\ListaCompartidaCliente;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/**
 * «Recordar este cliente para {distribuidora}» (§ 5): solo usuarios de Cyclone, con un cliente activo de Cyclone.
 * No modifica la tabla clientes.
 */
final class RecordarCliente
{
    public function __construct(private readonly Auditor $auditor) {}

    public function ejecutar(User $actor, int $distribuidoraId, int $clienteId): ListaCompartidaCliente
    {
        $cycloneId = (int) $actor->empresa_id;

        if (! $actor->tienePermiso(Permiso::VentasVender) || ! SocioCyclone::esCyclone($cycloneId)) {
            throw new AuthorizationException;
        }

        $cliente = Cliente::withoutGlobalScopes()->where('empresa_id', $cycloneId)->whereKey($clienteId)->where('activo', true)->first();

        if ($cliente === null || ! SocioCyclone::esDistribuidora($distribuidoraId)) {
            throw ValidationException::withMessages(['cliente_id' => __('Elige un cliente activo para recordar.')]);
        }

        $enlace = ListaCompartidaCliente::query()->where('empresa_distribuidora_id', $distribuidoraId)->first() ?? new ListaCompartidaCliente;
        $antes = $enlace->exists ? ['cliente_id' => $enlace->cliente_id] : null;
        $enlace->empresa_distribuidora_id = $distribuidoraId;
        $enlace->empresa_id = $cycloneId;
        $enlace->cliente_id = $cliente->id;
        $enlace->creado_por = $actor->id;
        $enlace->save();

        $this->auditor->registrar('lista_compartida.cliente_recordado', $enlace, $actor, $cycloneId, $antes, ['cliente_id' => $cliente->id]);

        return $enlace;
    }
}
