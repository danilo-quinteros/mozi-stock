<?php

namespace App\Domain\Mantenimiento;

use App\Domain\Auditoria\Auditor;
use App\Enums\TipoCuenta;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use stdClass;

/**
 * Deja la instalación sin empresas (decisión del propietario, 01/01/2027: producción empieza de cero con Cyclone).
 *
 * - Borra todas las empresas con sus datos, usuarios, sesiones y auditoría. Quedan los superadministradores (con su
 *   contraseña, verificación en dos pasos y passkeys) y la configuración general: planes, ajustes, sitio web y catálogo
 *   de proveedores externos.
 * - Las tablas van en listas escritas a mano, no por patrón: una tabla que no está en ninguna (por ejemplo, de otro
 *   sistema en la misma base) no se toca, y una prueba exige que toda tabla de MoziStock esté en una de ellas.
 * - Una sola transacción. Casi todas las claves foráneas son RESTRICT, así que se apagan en esta conexión mientras se
 *   borra y antes de confirmar se comprueba que no quedó ninguna fila.
 * - Los archivos se borran después de confirmar la base, solo en las carpetas que guardan datos de empresas.
 *
 * No se puede deshacer: lo llama únicamente el comando mozistock:vaciar-empresas, con la confirmación escrita.
 */
final class VaciarEmpresas
{
    /** Tablas que quedan vacías. */
    public const VACIAR = [
        'agente_artefactos', 'agente_conversaciones', 'agente_datasets', 'agente_mensajes', 'auditoria', 'avisos_suscripcion',
        'cache', 'cache_locks', 'cajas', 'cambios_plan', 'categorias', 'categorias_egreso', 'clientes', 'cobro_aplicaciones',
        'cobros', 'colores', 'compra_items', 'compras', 'cuentas_cobrar', 'cuentas_pagar', 'devolucion_items', 'devoluciones',
        'egresos', 'empresa_capacidades', 'empresa_proveedor_externo', 'empresas', 'envasado_consumos', 'envasado_items',
        'envasados', 'eventos_entrega', 'failed_jobs', 'grupos_talla', 'importacion_producto_filas', 'importaciones_productos',
        'job_batches', 'jobs', 'listas_compartidas', 'lotes', 'migracion_origenes', 'modelos', 'movimientos_caja',
        'movimientos_stock', 'movimientos_stock_lotes', 'numeradores', 'operaciones_inventario', 'orden_produccion_items',
        'ordenes_produccion', 'pagos_cuenta_pagar', 'pagos_saas', 'pagos_venta', 'password_reset_tokens', 'pedido_items',
        'pedidos', 'presentacion_envases', 'producto_vinculos_externos', 'productos', 'proveedor_externo_empresas',
        'proveedores', 'receta_items', 'recetas', 'rol_permisos', 'roles', 'sessions', 'siat_catalogos', 'siat_configuraciones',
        'siat_cufd', 'siat_cuis', 'siat_facturas', 'siat_puntos_venta', 'siat_sincronizaciones', 'siat_sucursales',
        'stock_lotes', 'stock_niveles', 'sucursales', 'suscripciones', 'tallas', 'turno_usuarios', 'turnos_caja',
        'unidades_medida', 'usuario_permisos', 'venta_cuotas', 'venta_items', 'ventas',
    ];

    /** Configuración general de MoziStock: no se toca. */
    public const CONSERVAR = ['ajustes_globales', 'catalogo_externo_productos', 'migrations', 'paginas_web', 'planes', 'proveedores_externos'];

    /** Solo quedan las filas de los superadministradores. */
    public const SOLO_SUPERADMIN = ['users', 'passkeys'];

    /** Carpetas privadas con archivos de empresas. Las demás (QR de MoziStudios, sitio web, catálogo central) quedan. */
    public const CARPETAS = ['empresas', 'certificados', 'migraciones', 'livewire-tmp'];

    public function __construct(private readonly Auditor $auditor) {}

    /**
     * Lo que se borraría, sin escribir nada.
     *
     * @return array{base: string, empresas: list<array{id: int, nombre: string, creada: string, usuarios: int, ventas: int}>, superadmins: list<string>, usuarios: int, facturas: int, ajenas: list<string>, archivos: int, problemas: list<string>}
     */
    public function revisar(): array
    {
        $usuarios = DB::table('users')->whereNotNull('empresa_id')->groupBy('empresa_id')->selectRaw('empresa_id, COUNT(*) AS n')->pluck('n', 'empresa_id');
        $ventas = DB::table('ventas')->groupBy('empresa_id')->selectRaw('empresa_id, COUNT(*) AS n')->pluck('n', 'empresa_id');
        $superadmins = DB::table('users')->where('tipo', TipoCuenta::Superadmin->value)->orderBy('id')->get(['email', 'activo']);
        $ajenas = array_values(array_diff($this->tablas(), self::VACIAR, self::CONSERVAR, self::SOLO_SUPERADMIN));
        $problemas = [];

        if ($superadmins->where('activo', 1)->isEmpty()) {
            $problemas[] = 'No hay un superadministrador activo: nadie podría entrar después. Créalo con mozistock:superadmin.';
        }

        foreach ($this->enlazadas($ajenas) as $tabla) {
            $problemas[] = "La tabla {$tabla} no es de las conocidas y apunta a datos que se borrarían.";
        }

        return [
            'base' => DB::connection()->getDatabaseName(),
            'empresas' => array_values(DB::table('empresas')->orderBy('id')->get(['id', 'nombre', 'created_at'])->map(fn (stdClass $e): array => [
                'id' => (int) $e->id, 'nombre' => (string) $e->nombre, 'creada' => substr((string) $e->created_at, 0, 10),
                'usuarios' => (int) ($usuarios[$e->id] ?? 0), 'ventas' => (int) ($ventas[$e->id] ?? 0),
            ])->all()),
            'superadmins' => array_values($superadmins->map(fn (stdClass $u): string => (string) $u->email)->all()),
            'usuarios' => $this->usuariosQueSalen()->count(),
            'facturas' => DB::table('siat_facturas')->count(),
            'ajenas' => $ajenas,
            'archivos' => array_sum(array_map(fn (string $c): int => count(Storage::disk('local')->allFiles($c)), self::CARPETAS)),
            'problemas' => $problemas,
        ];
    }

    /**
     * @return array{filas: int, empresas: int, usuarios: int}
     */
    public function ejecutar(): array
    {
        $problemas = $this->revisar()['problemas'];

        if ($problemas !== []) {
            throw new RuntimeException(implode(' ', $problemas));
        }

        $tablas = array_values(array_intersect(self::VACIAR, $this->tablas()));
        DB::statement('SET FOREIGN_KEY_CHECKS=0');

        try {
            $resultado = DB::transaction(fn (): array => $this->borrar($tablas));
        } finally {
            DB::statement('SET FOREIGN_KEY_CHECKS=1');
        }

        // Numeración desde 1. ALTER TABLE confirma cualquier transacción abierta: solo fuera de una.
        if (DB::transactionLevel() === 0) {
            foreach ($tablas as $tabla) {
                if (DB::getSchemaBuilder()->hasColumn($tabla, 'id') && ! in_array($tabla, ['sessions', 'job_batches'], true)) {
                    DB::statement("ALTER TABLE `{$tabla}` AUTO_INCREMENT = 1");
                }
            }
        }

        foreach (self::CARPETAS as $carpeta) {
            Storage::disk('local')->deleteDirectory($carpeta);
        }

        // La numeración empieza de nuevo: nada guardado con el id de una empresa anterior puede quedar para la nueva.
        Cache::flush();

        return $resultado;
    }

    /**
     * @param  list<string>  $tablas
     * @return array{filas: int, empresas: int, usuarios: int}
     */
    private function borrar(array $tablas): array
    {
        $empresas = DB::table('empresas')->lockForUpdate()->count();
        $filas = 0;

        foreach ($tablas as $tabla) {
            $filas += DB::table($tabla)->delete();
        }

        $superadmins = DB::table('users')->where('tipo', TipoCuenta::Superadmin->value)->pluck('id')->all();
        DB::table('passkeys')->whereNotIn('user_id', $superadmins)->delete();
        $usuarios = $this->usuariosQueSalen()->delete();

        foreach ($tablas as $tabla) {
            if (DB::table($tabla)->exists()) {
                throw new RuntimeException("La tabla {$tabla} recibió datos mientras se vaciaba. No se borró nada: pon el sistema en mantenimiento y repite.");
            }
        }

        $resultado = ['filas' => $filas + $usuarios, 'empresas' => $empresas, 'usuarios' => $usuarios];
        $actor = User::query()->where('tipo', TipoCuenta::Superadmin)->where('activo', true)->orderBy('id')->firstOrFail();
        $this->auditor->registrar('sistema.empresas_vaciadas', $actor, $actor, null, null, $resultado);

        return $resultado;
    }

    /** Todos menos los superadministradores, también las cuentas sin tipo (registros que no terminaron). */
    private function usuariosQueSalen(): Builder
    {
        return DB::table('users')->where(fn ($q) => $q->whereNull('tipo')->orWhere('tipo', '<>', TipoCuenta::Superadmin->value));
    }

    /** @return list<string> */
    private function tablas(): array
    {
        return array_values(array_map(fn (stdClass $t): string => (string) $t->nombre, DB::select(
            "SELECT TABLE_NAME AS nombre FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE' ORDER BY TABLE_NAME",
        )));
    }

    /**
     * Tablas ajenas con una clave foránea hacia lo que se borra: vaciar las dejaría apuntando a nada.
     *
     * @param  list<string>  $ajenas
     * @return list<string>
     */
    private function enlazadas(array $ajenas): array
    {
        if ($ajenas === []) {
            return [];
        }

        return array_values(DB::table('information_schema.REFERENTIAL_CONSTRAINTS')->where('CONSTRAINT_SCHEMA', DB::connection()->getDatabaseName())
            ->whereIn('TABLE_NAME', $ajenas)->whereIn('REFERENCED_TABLE_NAME', [...self::VACIAR, ...self::SOLO_SUPERADMIN])
            ->distinct()->pluck('TABLE_NAME')->map(fn ($t): string => (string) $t)->all());
    }
}
