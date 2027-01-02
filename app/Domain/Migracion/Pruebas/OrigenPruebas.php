<?php

namespace App\Domain\Migracion\Pruebas;

use App\Models\Producto;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Lectura (solo SELECT) de una empresa en otra instalación de MoziStock: el entorno de pruebas, en otra base del mismo
 * servidor. Nunca escribe en esa base. Lee solo lo que se copia: sucursales y cajas activas, roles, usuarios activos,
 * materias primas, recetas vigentes, los productos que fabrican, sus presentaciones y los proveedores. Sin ventas, compras, caja ni stock.
 *
 * @phpstan-type Datos array{empresa: stdClass, sucursales: list<stdClass>, cajas: list<stdClass>, roles: list<stdClass>, rol_permisos: list<stdClass>, usuarios: list<stdClass>, usuario_permisos: list<stdClass>, unidades: list<stdClass>, categorias: list<stdClass>, productos: list<stdClass>, recetas: list<stdClass>, receta_items: list<stdClass>, envases: list<stdClass>, minimos: list<stdClass>, proveedores: list<stdClass>, cyclone: list<stdClass>, omitidos: array{sucursales: int, usuarios: int}}
 */
final class OrigenPruebas
{
    public const CONEXION = 'pruebas_origen';

    public function __construct(private readonly ConnectionInterface $db) {}

    /**
     * Conexión a otra base del mismo servidor y con las mismas credenciales que la conexión principal.
     */
    public static function desdeBase(string $base): self
    {
        $principal = config('database.connections.'.config('database.default'));
        config(['database.connections.'.self::CONEXION => array_merge($principal, ['database' => $base, 'url' => null])]);
        DB::purge(self::CONEXION);

        return new self(DB::connection(self::CONEXION));
    }

    /**
     * @return list<array{id: int, nombre: string, usuarios: int, materias: int, recetas: int}>
     */
    public function empresas(): array
    {
        $contar = fn (string $tabla, ?string $campo = null, mixed $valor = null): Collection => $this->db->table($tabla)
            ->when($campo !== null, fn ($q) => $q->where((string) $campo, $valor))->whereNotNull('empresa_id')
            ->groupBy('empresa_id')->selectRaw('empresa_id, COUNT(*) AS n')->pluck('n', 'empresa_id');
        $usuarios = $contar('users', 'activo', 1);
        $materias = $contar('productos', 'clase', Producto::CLASE_MATERIA_PRIMA);
        $recetas = $contar('recetas', 'vigente', 1);

        return array_values($this->db->table('empresas')->orderBy('id')->get(['id', 'nombre'])->map(fn (stdClass $e): array => [
            'id' => (int) $e->id, 'nombre' => (string) $e->nombre, 'usuarios' => (int) ($usuarios[$e->id] ?? 0),
            'materias' => (int) ($materias[$e->id] ?? 0), 'recetas' => (int) ($recetas[$e->id] ?? 0),
        ])->all());
    }

    /**
     * @return Datos|null null si la empresa no existe en esa base
     */
    public function leer(int $empresaId): ?array
    {
        $empresa = $this->db->table('empresas')->where('id', $empresaId)->first(['id', 'nombre']);

        if ($empresa === null) {
            return null;
        }

        $de = fn (string $tabla) => $this->db->table($tabla)->where('empresa_id', $empresaId)->orderBy('id');
        $lista = fn (Collection $filas): array => array_values($filas->all());

        $roles = $de('roles')->get();
        $usuarios = $de('users')->where('activo', 1)->get();
        $recetas = $de('recetas')->where('vigente', 1)->get();
        $fabricados = $recetas->pluck('producto_id')->all();
        $productos = $de('productos')->where(fn ($q) => $q->where('clase', Producto::CLASE_MATERIA_PRIMA)
            ->orWhereIn('id', $fabricados)->orWhereIn('granel_id', $fabricados))->get();

        return [
            'empresa' => $empresa,
            'sucursales' => $lista($de('sucursales')->where('activa', 1)->get()),
            'cajas' => $lista($de('cajas')->where('activa', 1)->get()),
            'roles' => $lista($roles),
            'rol_permisos' => $lista($this->db->table('rol_permisos')->whereIn('rol_id', $roles->pluck('id')->all())->get()),
            'usuarios' => $lista($usuarios),
            'usuario_permisos' => $lista($this->db->table('usuario_permisos')->whereIn('user_id', $usuarios->pluck('id')->all())->get()),
            'unidades' => $lista($de('unidades_medida')->get()),
            'categorias' => $lista($de('categorias')->get()),
            'productos' => $lista($productos),
            'recetas' => $lista($recetas),
            'receta_items' => $lista($de('receta_items')->whereIn('receta_id', $recetas->pluck('id')->all())->get()),
            'envases' => $lista($de('presentacion_envases')->whereIn('presentacion_id', $productos->pluck('id')->all())->get()),
            'minimos' => $lista($de('stock_niveles')->whereIn('producto_id', $productos->pluck('id')->all())->whereNotNull('stock_minimo')
                ->get(['sucursal_id', 'producto_id', 'stock_minimo'])),
            'proveedores' => $lista($de('proveedores')->get()),
            'cyclone' => $lista($de('migracion_origenes')->where('sistema', 'cyclone')->get(['entidad', 'origen_id', 'destino_id'])),
            'omitidos' => [
                'sucursales' => $de('sucursales')->where('activa', 0)->count(),
                'usuarios' => $de('users')->where('activo', 0)->count(),
            ],
        ];
    }
}
