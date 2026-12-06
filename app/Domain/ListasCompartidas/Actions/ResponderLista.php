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
 * Lo que cada parte hace con una lista (§ 3 y § 4):
 *  - Cyclone la revisa: cambia cantidades y precios y la envía a la distribuidora. También una rechazada, para
 *    corregirla y reenviarla, o la elimina.
 *  - La distribuidora la acepta o la rechaza con un motivo.
 * Cada acción bloquea la fila y comprueba estado, vencimiento y versión (§ 3.4). Nada mueve stock ni dinero: solo se
 * escribe la lista y la auditoría.
 */
final class ResponderLista
{
    /** Clave del error cuando la lista cambió desde que se abrió: la pantalla ofrece «Ver la lista nueva». */
    public const ERROR_VERSION = 'version';

    public const MAX_MOTIVO = 500;

    public function __construct(private readonly Auditor $auditor) {}

    /**
     * Cyclone envía la lista a la distribuidora: la primera vez, de nuevo mientras no la acepte, o corregida después
     * de un rechazo. La versión sube solo si cambian las líneas de una lista que la distribuidora ya vio (§ 3.4).
     *
     * @param  array<int|string, mixed>  $lineas  [{clave, cantidad, precio}]
     */
    public function revisar(User $actor, int $listaId, int $version, array $lineas): ListaCompartida
    {
        return $this->conLista($actor, $listaId, $version, Listas::LADO_CYCLONE, function (ListaCompartida $lista) use ($actor, $lineas): void {
            $antes = ['estado' => $lista->estado, 'version' => $lista->version, 'total' => Lineas::total($lista->lineas), 'motivo_rechazo' => $lista->motivo_rechazo];
            $nuevas = Lineas::revisadas($lista, $lineas);

            // La versión cuenta los cambios que la distribuidora no vio: la primera revisión de una lista suya (Por
            // revisar, todavía sin precios de Cyclone) no la sube; reenviar sin cambios, tampoco.
            if ($nuevas !== $lista->lineas) {
                $lista->version += $lista->estado === ListaCompartida::PENDIENTE_CYCLONE ? 0 : 1;
                $lista->lineas = $nuevas;
            }

            $lista->estado = ListaCompartida::PENDIENTE_DISTRIBUIDORA;
            $lista->respondida_por = null;
            $lista->respondida_en = null;
            $lista->motivo_rechazo = null;
            $lista->vence_en = now()->addDays(ListaCompartida::DIAS_VIGENCIA)->toImmutable();
            $lista->actualizado_por = $actor->id;
            $lista->save();

            $this->auditor->registrar('lista_compartida.revisada', $lista, $actor, (int) $actor->empresa_id, $antes,
                ['estado' => $lista->estado, 'version' => $lista->version, 'total' => Lineas::total($lista->lineas), 'productos' => count($lista->lineas)]);
        }, permitirRechazada: true);
    }

    public function aceptar(User $actor, int $listaId, int $version): ListaCompartida
    {
        return $this->responder($actor, $listaId, $version, ListaCompartida::ACEPTADA, null);
    }

    /** El motivo es obligatorio: Cyclone lo ve para corregir la lista. */
    public function rechazar(User $actor, int $listaId, int $version, string $motivo): ListaCompartida
    {
        $motivo = trim(preg_replace('/\s+/u', ' ', $motivo) ?? '');

        if ($motivo === '') {
            throw ValidationException::withMessages(['motivo' => __('Escribe el motivo del rechazo.')]);
        }

        if (mb_strlen($motivo) > self::MAX_MOTIVO) {
            throw ValidationException::withMessages(['motivo' => __('Hasta :maximo caracteres.', ['maximo' => self::MAX_MOTIVO])]);
        }

        return $this->responder($actor, $listaId, $version, ListaCompartida::RECHAZADA, $motivo);
    }

    /**
     * Cyclone elimina una lista rechazada. Una lista aceptada o pendiente no se elimina. La auditoría guarda el código,
     * el motivo y el total.
     */
    public function eliminar(User $actor, int $listaId): void
    {
        if (Listas::lado($actor) !== Listas::LADO_CYCLONE) {
            throw new AuthorizationException;
        }

        DB::transaction(function () use ($actor, $listaId): void {
            $lista = Listas::delLado($actor, Listas::LADO_CYCLONE)->whereKey($listaId)->lockForUpdate()->first()
                ?? throw (new ModelNotFoundException)->setModel(ListaCompartida::class);

            if ($lista->estado !== ListaCompartida::RECHAZADA) {
                throw ValidationException::withMessages(['lista' => __('Solo se elimina una lista rechazada.')]);
            }

            $this->auditor->registrar('lista_compartida.eliminada', $lista, $actor, (int) $actor->empresa_id, [
                'codigo' => $lista->codigo, 'version' => $lista->version, 'total' => Lineas::total($lista->lineas),
                'productos' => count($lista->lineas), 'motivo_rechazo' => $lista->motivo_rechazo,
            ], null);
            $lista->delete();
        });
    }

    private function responder(User $actor, int $listaId, int $version, string $estado, ?string $motivo): ListaCompartida
    {
        return $this->conLista($actor, $listaId, $version, Listas::LADO_DISTRIBUIDORA, function (ListaCompartida $lista) use ($actor, $estado, $motivo): void {
            if ($lista->estado !== ListaCompartida::PENDIENTE_DISTRIBUIDORA) {
                throw ValidationException::withMessages(['lista' => __('Esta lista todavía la está revisando Cyclone.')]);
            }

            $lista->estado = $estado;
            $lista->respondida_por = $actor->id;
            $lista->respondida_en = now()->toImmutable();
            $lista->motivo_rechazo = $motivo;
            $lista->actualizado_por = $actor->id;
            $lista->save();

            $this->auditor->registrar($estado === ListaCompartida::ACEPTADA ? 'lista_compartida.aceptada' : 'lista_compartida.rechazada',
                $lista, $actor, (int) $actor->empresa_id, ['estado' => ListaCompartida::PENDIENTE_DISTRIBUIDORA],
                ['estado' => $estado, 'version' => $lista->version, 'total' => Lineas::total($lista->lineas), 'motivo' => $motivo]);
        });
    }

    /**
     * Bloquea la lista y comprueba que el usuario sea de ese lado, que siga pendiente (o rechazada, si se permite),
     * sin vencer y en la versión vista.
     *
     * @param  Closure(ListaCompartida): void  $cambio
     */
    private function conLista(User $actor, int $listaId, int $version, string $lado, Closure $cambio, bool $permitirRechazada = false): ListaCompartida
    {
        if (Listas::lado($actor) !== $lado) {
            throw new AuthorizationException;
        }

        return DB::transaction(function () use ($actor, $listaId, $version, $lado, $cambio, $permitirRechazada): ListaCompartida {
            $lista = Listas::delLado($actor, $lado)->whereKey($listaId)->lockForUpdate()->first()
                ?? throw (new ModelNotFoundException)->setModel(ListaCompartida::class);
            $rechazada = $lista->estado === ListaCompartida::RECHAZADA;

            if (! $lista->pendiente() && ! ($rechazada && $permitirRechazada)) {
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
