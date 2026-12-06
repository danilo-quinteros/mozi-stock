<?php

namespace App\Domain\ListasCompartidas\Actions;

use App\Domain\Auditoria\Auditor;
use App\Domain\ListasCompartidas\Codigo;
use App\Domain\ListasCompartidas\Lineas;
use App\Domain\ListasCompartidas\Listas;
use App\Domain\ListasCompartidas\SocioCyclone;
use App\Models\Empresa;
use App\Models\ListaCompartida;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Crea la lista (§ 3.1 y 3.2). Solo escribe en listas_compartidas y en la auditoría: nunca llama a ventas, compras,
 * stock, caja ni cuentas. La pantalla de origen (compra o pedido) no se guarda.
 */
final class EnviarLista
{
    public function __construct(private readonly Auditor $auditor) {}

    /**
     * La distribuidora envía su compra sin guardar: queda Por revisar para Cyclone.
     *
     * @param  list<array<string, mixed>>  $lineasCompra
     */
    public function desdeCompra(User $actor, array $lineasCompra): ListaCompartida
    {
        if (Listas::lado($actor) !== Listas::LADO_DISTRIBUIDORA) {
            throw new AuthorizationException;
        }

        $armado = Lineas::desdeCompra((int) $actor->empresa_id, $lineasCompra);

        if ($armado['lineas'] === []) {
            throw ValidationException::withMessages(['lista' => __('Ningún producto de esta compra es de Cyclone. Agrega productos de su catálogo para enviar.')]);
        }

        return $this->crear($actor, (int) SocioCyclone::empresaId(), (int) $actor->empresa_id, ListaCompartida::INICIA_DISTRIBUIDORA,
            ListaCompartida::PENDIENTE_CYCLONE, $armado['lineas']);
    }

    /**
     * Cyclone envía su pedido sin guardar a una distribuidora: queda Por aceptar, con el precio de cada línea.
     *
     * @param  list<array<string, mixed>>  $lineasPedido
     */
    public function desdePedido(User $actor, array $lineasPedido, ?int $pedidoId, int $distribuidoraId): ListaCompartida
    {
        if (Listas::lado($actor) !== Listas::LADO_CYCLONE) {
            throw new AuthorizationException;
        }

        if (! array_key_exists($distribuidoraId, Listas::distribuidoras())) {
            throw ValidationException::withMessages(['distribuidora' => __('Elige una distribuidora.')]);
        }

        $armado = Lineas::desdePedido((int) $actor->empresa_id, $lineasPedido, $pedidoId);

        if ($armado['lineas'] === []) {
            throw ValidationException::withMessages(['lista' => __('Ningún producto de este pedido se puede enviar a una distribuidora.')]);
        }

        return $this->crear($actor, (int) $actor->empresa_id, $distribuidoraId, ListaCompartida::INICIA_CYCLONE,
            ListaCompartida::PENDIENTE_DISTRIBUIDORA, $armado['lineas']);
    }

    /**
     * @param  list<array{clave: string, nombre: string, cantidad: string, precio: string|null}>  $lineas
     */
    private function crear(User $actor, int $cycloneId, int $distribuidoraId, string $iniciadaPor, string $estado, array $lineas): ListaCompartida
    {
        Lineas::exigirTamano($lineas);

        return DB::transaction(function () use ($actor, $cycloneId, $distribuidoraId, $iniciadaPor, $estado, $lineas): ListaCompartida {
            for ($intento = 0; ; $intento++) {
                $lista = new ListaCompartida;
                $lista->codigo = Codigo::generar();
                $lista->empresa_cyclone_id = $cycloneId;
                $lista->empresa_distribuidora_id = $distribuidoraId;
                $lista->iniciada_por = $iniciadaPor;
                $lista->estado = $estado;
                $lista->version = 1;
                $lista->lineas = $lineas;
                $lista->vence_en = now()->addDays(ListaCompartida::DIAS_VIGENCIA)->toImmutable();
                $lista->creado_por = $actor->id;
                $lista->actualizado_por = $actor->id;

                try {
                    // Un código repetido (31^8 combinaciones) se reintenta con otro.
                    DB::transaction(fn () => $lista->save());
                    break;
                } catch (UniqueConstraintViolationException $e) {
                    if ($intento >= 3) {
                        throw $e;
                    }
                }
            }

            $this->auditor->registrar('lista_compartida.enviada', $lista, $actor, (int) $actor->empresa_id, null, [
                'codigo' => $lista->codigo, 'estado' => $estado, 'productos' => count($lineas), 'total' => Lineas::total($lineas),
                'para' => Empresa::query()->whereKey($iniciadaPor === ListaCompartida::INICIA_CYCLONE ? $distribuidoraId : $cycloneId)->value('nombre'),
            ]);

            return $lista;
        });
    }
}
