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
 * Crea la lista desde el formulario de cada lado (§ 3.1 y 3.2). Solo escribe en listas_compartidas y en la auditoría:
 * nunca llama a ventas, compras, stock, caja ni cuentas.
 */
final class EnviarLista
{
    public function __construct(private readonly Auditor $auditor) {}

    /**
     * La distribuidora envía su pedido a Cyclone («Nueva compra» de Compras a Cyclone): queda Por revisar.
     *
     * @param  array<int|string, mixed>  $lineas  [{id, cantidad}] del formulario
     */
    public function deDistribuidora(User $actor, array $lineas): ListaCompartida
    {
        if (Listas::lado($actor) !== Listas::LADO_DISTRIBUIDORA) {
            throw new AuthorizationException;
        }

        $armado = self::exigirSinFuera(Lineas::deDistribuidora((int) $actor->empresa_id, $lineas));

        return $this->crear($actor, (int) SocioCyclone::empresaId(), (int) $actor->empresa_id, ListaCompartida::INICIA_DISTRIBUIDORA,
            ListaCompartida::PENDIENTE_CYCLONE, $armado);
    }

    /**
     * Cyclone envía una lista con precios a una distribuidora («Nueva venta» de Ventas a distribuidoras): queda Por
     * aceptar.
     *
     * @param  array<int|string, mixed>  $lineas  [{id, cantidad, precio}] del formulario
     */
    public function deCyclone(User $actor, int $distribuidoraId, array $lineas): ListaCompartida
    {
        if (Listas::lado($actor) !== Listas::LADO_CYCLONE) {
            throw new AuthorizationException;
        }

        if (! array_key_exists($distribuidoraId, Listas::distribuidoras())) {
            throw ValidationException::withMessages(['distribuidora' => __('Elige una distribuidora.')]);
        }

        $armado = self::exigirSinFuera(Lineas::deCyclone((int) $actor->empresa_id, $lineas));

        return $this->crear($actor, (int) $actor->empresa_id, $distribuidoraId, ListaCompartida::INICIA_CYCLONE,
            ListaCompartida::PENDIENTE_DISTRIBUIDORA, $armado);
    }

    /**
     * Nada se envía a medias: si una línea no sirve, se dice cuál para corregirla o quitarla.
     *
     * @param  array{lineas: list<array{clave: string, nombre: string, cantidad: string, precio: string|null}>, fuera: list<string>}  $armado
     * @return list<array{clave: string, nombre: string, cantidad: string, precio: string|null}>
     */
    private static function exigirSinFuera(array $armado): array
    {
        if ($armado['fuera'] !== []) {
            throw ValidationException::withMessages(['lineas' => __('Corrige o quita: :productos.', ['productos' => implode(', ', $armado['fuera'])])]);
        }

        return $armado['lineas'];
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
