<?php

namespace App\Domain\ListasCompartidas;

use App\Enums\Permiso;
use App\Models\Empresa;
use App\Models\EmpresaProveedorExterno;
use App\Models\ListaCompartida;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Quién ve qué (§ 6.1 y 6.2). Una lista solo la ven sus dos empresas; cualquier otra recibe un 404, también por
 * código. Cyclone actúa con «Crear pedidos y vender»; la distribuidora, con «Compras».
 */
final class Listas
{
    public const LADO_CYCLONE = 'cyclone';

    public const LADO_DISTRIBUIDORA = 'distribuidora';

    /** Lado del usuario en el módulo, o null si no le corresponde ninguno (sin botones ni bandeja). */
    public static function lado(?User $actor): ?string
    {
        $empresaId = $actor?->empresa_id === null ? null : (int) $actor->empresa_id;

        return match (true) {
            $actor === null || $empresaId === null => null,
            SocioCyclone::esCyclone($empresaId) && $actor->tienePermiso(Permiso::VentasVender) => self::LADO_CYCLONE,
            SocioCyclone::esDistribuidora($empresaId) && $actor->tienePermiso(Permiso::ComprasGestionar) => self::LADO_DISTRIBUIDORA,
            default => null,
        };
    }

    /**
     * La lista por código, solo si la empresa del usuario es una de sus dos partes y tiene el permiso de ese lado.
     *
     * @return array{lista: ListaCompartida, lado: string}
     */
    public static function visible(User $actor, string $codigo): array
    {
        $codigo = Codigo::normalizar($codigo);
        $empresaId = (int) $actor->empresa_id;
        $lista = $codigo === null ? null : ListaCompartida::query()->where('codigo', $codigo)->deEmpresa($empresaId)->first();

        if ($lista === null) {
            throw (new ModelNotFoundException)->setModel(ListaCompartida::class);
        }

        $lado = $lista->empresa_cyclone_id === $empresaId ? self::LADO_CYCLONE : self::LADO_DISTRIBUIDORA;

        if (! $actor->tienePermiso($lado === self::LADO_CYCLONE ? Permiso::VentasVender : Permiso::ComprasGestionar)) {
            throw new AuthorizationException;
        }

        return ['lista' => $lista, 'lado' => $lado];
    }

    /**
     * Listas del lado del usuario.
     *
     * @return Builder<ListaCompartida>
     */
    public static function delLado(User $actor, string $lado): Builder
    {
        return ListaCompartida::query()->where($lado === self::LADO_CYCLONE ? 'empresa_cyclone_id' : 'empresa_distribuidora_id', (int) $actor->empresa_id);
    }

    /**
     * Listas que esperan algo de este lado: responder (no vencidas), convertir (aceptadas sin convertir) y, para
     * Cyclone, las rechazadas (corregirlas y reenviarlas, o eliminarlas).
     *
     * @return Builder<ListaCompartida>
     */
    public static function porAtender(User $actor, string $lado): Builder
    {
        $cyclone = $lado === self::LADO_CYCLONE;

        return self::delLado($actor, $lado)->where(fn (Builder $q) => $q
            ->where(fn (Builder $p) => $p->where('estado', $cyclone ? ListaCompartida::PENDIENTE_CYCLONE : ListaCompartida::PENDIENTE_DISTRIBUIDORA)
                ->where('vence_en', '>', now()))
            ->orWhere(fn (Builder $a) => $a->where('estado', ListaCompartida::ACEPTADA)->whereNull($cyclone ? 'pedido_id' : 'compra_id'))
            ->when($cyclone, fn (Builder $r) => $r->orWhere('estado', ListaCompartida::RECHAZADA)));
    }

    /**
     * Entrada del menú principal: título, ruta y número de listas por atender, o null si no corresponde.
     *
     * @return array{titulo: string, corto: string, ruta: string, pendientes: int}|null
     */
    public static function acceso(?User $actor): ?array
    {
        $lado = self::lado($actor);

        if ($actor === null || $lado === null) {
            return null;
        }

        return [
            'titulo' => self::titulo($lado),
            'corto' => Lineas::texto($lado === self::LADO_CYCLONE ? 'Distribuidoras' : 'Cyclone'),
            'ruta' => self::ruta($lado),
            'pendientes' => self::porAtender($actor, $lado)->count(),
        ];
    }

    /** «Ventas a distribuidoras» (Cyclone) o «Compras a Cyclone» (distribuidora). */
    public static function titulo(string $lado): string
    {
        return Lineas::texto($lado === self::LADO_CYCLONE ? 'Ventas a distribuidoras' : 'Compras a Cyclone');
    }

    /**
     * Nombre de la ruta de cada lado: /ventas-a-distribuidoras (Cyclone) o /compras-a-cyclone (distribuidora).
     *
     * @param  'index'|'crear'|'ver'  $pantalla
     */
    public static function ruta(string $lado, string $pantalla = 'index'): string
    {
        return ($lado === self::LADO_CYCLONE ? 'ventas-distribuidoras.' : 'compras-cyclone.').$pantalla;
    }

    /** El lado contrario: la URL que abre la otra empresa (enlace de WhatsApp). */
    public static function otro(string $lado): string
    {
        return $lado === self::LADO_CYCLONE ? self::LADO_DISTRIBUIDORA : self::LADO_CYCLONE;
    }

    /**
     * Estado tal como lo ve cada lado (§ 4). Vencida y Concretada se calculan, no se guardan.
     *
     * @return array{etiqueta: string, insignia: string}
     */
    public static function estado(ListaCompartida $lista, string $lado): array
    {
        $cyclone = $lado === self::LADO_CYCLONE;

        [$etiqueta, $insignia] = match (true) {
            $lista->vencida() => ['Vencida', 'danger'],
            $lista->estado === ListaCompartida::PENDIENTE_CYCLONE => $cyclone ? ['Por revisar', 'warning'] : ['Esperando a Cyclone', 'info'],
            $lista->estado === ListaCompartida::PENDIENTE_DISTRIBUIDORA => $cyclone ? ['Esperando a la distribuidora', 'info'] : ['Por aceptar', 'warning'],
            $lista->estado === ListaCompartida::RECHAZADA => ['Rechazada', 'danger'],
            $lista->concretada() => ['Concretada', 'success'],
            default => ['Aceptada', 'success'],
        };

        return ['etiqueta' => Lineas::texto($etiqueta), 'insignia' => $insignia];
    }

    /**
     * Distribuidoras a las que Cyclone puede enviar una lista: vínculo activo con el catálogo de Cyclone y empresa
     * activa. Solo id y nombre.
     *
     * @return array<int, string> empresa_id => nombre
     */
    public static function distribuidoras(): array
    {
        $proveedorId = SocioCyclone::proveedor()?->id;
        $cycloneId = SocioCyclone::empresaId();

        if ($proveedorId === null || $cycloneId === null) {
            return [];
        }

        $ids = EmpresaProveedorExterno::withoutGlobalScopes()->where('proveedor_externo_id', $proveedorId)
            ->where('activo', true)->where('empresa_id', '!=', $cycloneId)->pluck('empresa_id')->all();

        return Empresa::query()->whereIn('id', $ids)->where('activa', true)->orderBy('nombre')
            ->pluck('nombre', 'id')->map(fn ($n): string => (string) $n)->all();
    }
}
