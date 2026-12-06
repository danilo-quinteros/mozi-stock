<?php

namespace App\Domain\ListasCompartidas\Actions;

use App\Domain\Auditoria\Auditor;
use App\Domain\ListasCompartidas\Lineas;
use App\Domain\ListasCompartidas\Listas;
use App\Models\ListaCompartida;
use App\Models\User;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Lo que cada parte hace con una lista pendiente (§ 3 y § 4): Cyclone la revisa (cambia cantidades y precios y la
 * envía a la distribuidora) y la distribuidora la acepta o la rechaza. Cada acción bloquea la fila, comprueba estado,
 * vencimiento y versión (§ 3.4), y no mueve stock ni dinero: solo escribe la lista y la auditoría.
 */
final class ResponderLista
{
    /** Clave del error cuando la lista cambió desde que se abrió: la pantalla ofrece «Ver la lista nueva». */
    public const ERROR_VERSION = 'version';

    public function __construct(private readonly Auditor $auditor) {}

    /**
     * Cyclone envía la lista a la distribuidora (la primera vez o de nuevo, mientras no la acepte).
     *
     * @param  list<array<string, mixed>>  $lineas  [{clave, cantidad, precio}]
     */
    public function revisar(User $actor, int $listaId, int $version, array $lineas): ListaCompartida
    {
        return $this->conLista($actor, $listaId, $version, Listas::LADO_CYCLONE, function (ListaCompartida $lista) use ($actor, $lineas): void {
            $antes = ['estado' => $lista->estado, 'version' => $lista->version, 'total' => Lineas::total($lista->lineas)];
            $lista->lineas = Lineas::revisadas($lista, $lineas);
            $lista->estado = ListaCompartida::PENDIENTE_DISTRIBUIDORA;
            $lista->version++;
            $lista->vence_en = now()->addDays(ListaCompartida::DIAS_VIGENCIA)->toImmutable();
            $lista->actualizado_por = $actor->id;
            $lista->save();

            $this->auditor->registrar('lista_compartida.revisada', $lista, $actor, (int) $actor->empresa_id, $antes,
                ['estado' => $lista->estado, 'version' => $lista->version, 'total' => Lineas::total($lista->lineas), 'productos' => count($lista->lineas)]);
        });
    }

    public function aceptar(User $actor, int $listaId, int $version): ListaCompartida
    {
        return $this->responder($actor, $listaId, $version, ListaCompartida::ACEPTADA, 'lista_compartida.aceptada');
    }

    public function rechazar(User $actor, int $listaId, int $version): ListaCompartida
    {
        return $this->responder($actor, $listaId, $version, ListaCompartida::RECHAZADA, 'lista_compartida.rechazada');
    }

    private function responder(User $actor, int $listaId, int $version, string $estado, string $accion): ListaCompartida
    {
        return $this->conLista($actor, $listaId, $version, Listas::LADO_DISTRIBUIDORA, function (ListaCompartida $lista) use ($actor, $estado, $accion): void {
            if ($lista->estado !== ListaCompartida::PENDIENTE_DISTRIBUIDORA) {
                throw ValidationException::withMessages(['lista' => __('Esta lista todavía la está revisando Cyclone.')]);
            }

            $lista->estado = $estado;
            $lista->respondida_por = $actor->id;
            $lista->respondida_en = now()->toImmutable();
            $lista->actualizado_por = $actor->id;
            $lista->save();

            $this->auditor->registrar($accion, $lista, $actor, (int) $actor->empresa_id, ['estado' => ListaCompartida::PENDIENTE_DISTRIBUIDORA],
                ['estado' => $estado, 'version' => $lista->version, 'total' => Lineas::total($lista->lineas)]);
        });
    }

    /**
     * Bloquea la lista y comprueba que el usuario sea de ese lado, que siga pendiente, sin vencer y en la versión vista.
     *
     * @param  Closure(ListaCompartida): void  $cambio
     */
    private function conLista(User $actor, int $listaId, int $version, string $lado, Closure $cambio): ListaCompartida
    {
        if (Listas::lado($actor) !== $lado) {
            throw new AuthorizationException;
        }

        return DB::transaction(function () use ($actor, $listaId, $version, $lado, $cambio): ListaCompartida {
            $lista = Listas::delLado($actor, $lado)->whereKey($listaId)->lockForUpdate()->first()
                ?? throw (new ModelNotFoundException)->setModel(ListaCompartida::class);

            if (! $lista->pendiente()) {
                throw ValidationException::withMessages(['lista' => $lista->estado === ListaCompartida::ACEPTADA
                    ? __('Esta lista ya fue aceptada y no puede cambiarse.')
                    : __('Esta lista fue rechazada y no puede cambiarse.')]);
            }

            if ($lista->vencida()) {
                throw ValidationException::withMessages(['lista' => __('Esta lista venció. Envía una nueva.')]);
            }

            if ($lista->version !== $version) {
                throw ValidationException::withMessages([self::ERROR_VERSION => __('Cyclone cambió esta lista mientras la veías.')]);
            }

            $cambio($lista);

            return $lista;
        });
    }
}
