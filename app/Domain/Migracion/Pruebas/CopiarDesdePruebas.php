<?php

namespace App\Domain\Migracion\Pruebas;

use App\Domain\Auditoria\Auditor;
use App\Domain\Inventario\ControlLotes;
use App\Domain\Migracion\Cyclone\MigrarCyclone;
use App\Domain\Suscripciones\CupoSuscripcion;
use App\Domain\Tenancy\Actions\GuardarSucursal;
use App\Enums\Capacidad;
use App\Enums\Permiso;
use App\Enums\TipoCuenta;
use App\Models\Empresa;
use App\Models\Producto;
use App\Models\Sucursal;
use App\Models\User;
use App\Support\Decimal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use stdClass;

/**
 * Copia en una empresa nueva lo que configuró en el entorno de pruebas (decisión del propietario, 01/01/2027): sucursales
 * con sus cajas, roles, usuarios, proveedores, materias primas y recetas (con el producto que fabrican y sus presentaciones). No copia
 * compras, ventas, caja ni stock: las materias primas entran en cero y conservan su costo.
 *
 * Todo en una transacción y una sola vez por empresa (migracion_origenes), con la fila de la empresa bloqueada: repetir el
 * comando no duplica ni pisa lo que se haya cambiado después.
 *
 * Lo que la empresa ya tiene se reconoce y no se duplica:
 * - sucursal: por nombre; si no, por su id en el sistema anterior de Cyclone («Migrar desde Cyclone») o por código. El
 *   nombre va primero porque el sistema anterior renombró sucursales después de cargarse pruebas;
 * - producto: por ese mismo id, o por código y nombre, o solo por nombre si no tiene código. Toma el nombre, el código y
 *   la unidad de pruebas (la receta se escribió con ellos); sus precios, costo y stock no cambian;
 * - proveedor: por nombre; el que ya existe queda como está;
 * - usuario: por correo; el que ya existe (el administrador creado con la empresa) queda como está.
 *
 * Las contraseñas pasan como están (su hash no depende de APP_KEY). La verificación en dos pasos no: va cifrada con la
 * clave de la otra instalación, así que cada usuario la activa de nuevo.
 *
 * @phpstan-import-type Datos from OrigenPruebas
 */
final class CopiarDesdePruebas
{
    public const SISTEMA = 'pruebas';

    public function __construct(
        private readonly GuardarSucursal $sucursales,
        private readonly ControlLotes $lotes,
        private readonly Auditor $auditor,
    ) {}

    public static function copiada(int $empresaId): bool
    {
        return DB::table('migracion_origenes')->where('empresa_id', $empresaId)->where('sistema', self::SISTEMA)->exists();
    }

    /**
     * Lo que impide copiar, lo que conviene saber antes y cuánto es nuevo. No escribe nada.
     *
     * @param  Datos  $datos
     * @return array{problemas: list<string>, avisos: list<string>, filas: list<array{0: string, 1: int, 2: int}>}
     */
    public function revisar(Empresa $empresa, array $datos): array
    {
        $id = (int) $empresa->id;
        $sucursales = $this->sucursalesExistentes($id, $datos);
        $productos = $this->productosExistentes($id, $datos);
        [$nuevos, $propios, $ajenos] = $this->usuariosPorEstado($id, $datos);
        $materias = array_filter($datos['productos'], fn (stdClass $p): bool => $p->clase === Producto::CLASE_MATERIA_PRIMA);
        $venta = array_filter($datos['productos'], fn (stdClass $p): bool => $p->clase !== Producto::CLASE_MATERIA_PRIMA);
        $yaEsta = fn (array $filas): int => count(array_filter($filas, fn (stdClass $p): bool => isset($productos[(int) $p->id])));
        $conReceta = $this->conReceta($id);
        $recetasYa = count(array_filter($datos['recetas'], fn (stdClass $r): bool => isset($conReceta[$productos[(int) $r->producto_id] ?? 0])));

        $problemas = [];
        $avisos = [];

        if (self::copiada($id)) {
            $problemas[] = 'Esta empresa ya recibió sus datos de pruebas; no se copian otra vez.';
        }

        $cupo = CupoSuscripcion::resumen($id);

        foreach (['sucursales' => count($datos['sucursales']) - count($sucursales), 'usuarios' => count($nuevos)] as $tipo => $suma) {
            if ($cupo[$tipo]['limite'] !== null && $cupo[$tipo]['uso'] + $suma > $cupo[$tipo]['limite']) {
                $problemas[] = 'Quedaría con '.($cupo[$tipo]['uso'] + $suma)." {$tipo} y su plan permite {$cupo[$tipo]['limite']}. Amplía su suscripción en Superadmin.";
            }
        }

        if ($datos['recetas'] !== [] && ! DB::table('empresa_capacidades')->where('empresa_id', $id)->where('capacidad', Capacidad::Produccion->value)->where('activa', true)->exists()) {
            $problemas[] = 'Activa la función «Producción» de la empresa antes de copiar sus recetas.';
        }

        if (! MigrarCyclone::migrada($id)) {
            $avisos[] = 'Si vas a usar «Migrar desde Cyclone», hazlo antes: después de copiar ya no se podrá, porque la empresa tendrá productos.';
        }

        foreach ($ajenos as $usuario) {
            $avisos[] = "El correo {$usuario->email} ya lo usa otra cuenta: ese usuario no se copia.";
        }

        $actuales = DB::table('productos')->where('empresa_id', $id)->whereIn('id', array_values($productos))->get(['id', 'nombre', 'precio_consumidor'])->keyBy('id');

        foreach ($venta as $producto) {
            $actual = $actuales->get($productos[(int) $producto->id] ?? 0);

            if ($actual === null) {
                $avisos[] = "«{$producto->nombre}» no está en el catálogo: se crea con sus precios de pruebas y sin stock.";

                continue;
            }

            if ($actual->nombre !== $producto->nombre) {
                $avisos[] = "«{$actual->nombre}» pasa a llamarse «{$producto->nombre}», como en pruebas.";
            }

            if (Decimal::comparar((string) $actual->precio_consumidor, (string) $producto->precio_consumidor) !== 0) {
                $avisos[] = "«{$producto->nombre}» cuesta {$actual->precio_consumidor} aquí y {$producto->precio_consumidor} en pruebas: queda en {$actual->precio_consumidor}.";
            }
        }

        if (array_filter($datos['usuarios'], fn (stdClass $u): bool => $u->two_factor_confirmed_at !== null) !== []) {
            $avisos[] = 'Quien usaba verificación en dos pasos debe activarla de nuevo.';
        }

        if ($datos['omitidos']['sucursales'] + $datos['omitidos']['usuarios'] > 0) {
            $avisos[] = "No se copian los inactivos: {$datos['omitidos']['sucursales']} sucursales y {$datos['omitidos']['usuarios']} usuarios.";
        }

        return [
            'problemas' => $problemas,
            'avisos' => $avisos,
            'filas' => [
                ['Sucursales', count($datos['sucursales']) - count($sucursales), count($sucursales)],
                ['Usuarios', count($nuevos), count($propios)],
                ['Proveedores', count($this->proveedoresNuevos($id, $datos)), count($datos['proveedores']) - count($this->proveedoresNuevos($id, $datos))],
                ['Materias primas', count($materias) - $yaEsta($materias), $yaEsta($materias)],
                ['Productos fabricados y presentaciones', count($venta) - $yaEsta($venta), $yaEsta($venta)],
                ['Recetas', count($datos['recetas']) - $recetasYa, $recetasYa],
            ],
        ];
    }

    /**
     * @param  Datos  $datos
     * @return array{sucursales: int, usuarios: int, proveedores: int, productos: int, recetas: int}
     */
    public function ejecutar(User $actor, Empresa $empresa, array $datos): array
    {
        if ((int) $actor->empresa_id !== (int) $empresa->id || ! $actor->esAdministrador() || ! $actor->activo) {
            throw new RuntimeException('La copia la registra un administrador activo de la misma empresa.');
        }

        return DB::transaction(function () use ($actor, $empresa, $datos): array {
            DB::table('empresas')->where('id', $empresa->id)->lockForUpdate()->first();
            $problemas = $this->revisar($empresa, $datos)['problemas'];

            if ($problemas !== []) {
                throw new RuntimeException(implode(' ', $problemas));
            }

            $id = (int) $empresa->id;
            $ahora = Carbon::now();
            $sucursales = $this->copiarSucursales($actor, $id, $datos);
            $cajas = $this->copiarCajas($id, $datos, $sucursales, $ahora);
            $roles = $this->copiarRoles($id, $datos, $ahora);
            $usuarios = $this->copiarUsuarios($actor, $id, $datos, $sucursales, $cajas, $roles, $ahora);
            $proveedores = array_map(fn (stdClass $p): array => [
                'empresa_id' => $id, 'nombre' => $p->nombre, 'documento' => $p->documento, 'telefono' => $p->telefono, 'correo' => $p->correo,
                'ciudad' => $p->ciudad, 'direccion' => $p->direccion, 'activo' => $p->activo, 'created_at' => $ahora, 'updated_at' => $ahora,
            ], $this->proveedoresNuevos($id, $datos));
            DB::table('proveedores')->insert($proveedores);
            $productos = $this->copiarProductos($actor, $id, $datos, $ahora);
            $this->copiarMinimos($id, $datos, $sucursales, $productos, $ahora);
            $recetas = $this->copiarRecetas($actor, $id, $datos, $productos, $ahora);

            foreach (['sucursal' => $sucursales, 'usuario' => $usuarios, 'producto' => $productos] as $entidad => $ids) {
                $filas = array_map(fn (int $origen, int $destino): array => [
                    'empresa_id' => $id, 'sistema' => self::SISTEMA, 'entidad' => $entidad,
                    'origen_id' => (string) $origen, 'destino_id' => $destino, 'created_at' => $ahora,
                ], array_keys($ids), $ids);

                foreach (array_chunk($filas, 500) as $lote) {
                    DB::table('migracion_origenes')->insert($lote);
                }
            }

            $resultado = ['sucursales' => count($sucursales), 'usuarios' => count($usuarios), 'proveedores' => count($proveedores), 'productos' => count($productos), 'recetas' => $recetas];
            $this->auditor->registrar('empresa.copiada_desde_pruebas', $empresa, $actor, $id, null, $resultado);

            return $resultado;
        });
    }

    /**
     * @param  Datos  $datos
     * @return array<int, int> id en pruebas => id aquí, solo las que ya existen
     */
    private function sucursalesExistentes(int $empresaId, array $datos): array
    {
        $porCyclone = $this->porCyclone($empresaId, $datos, 'sucursal');
        $porCodigo = DB::table('sucursales')->where('empresa_id', $empresaId)->pluck('id', 'codigo')
            ->mapWithKeys(fn ($id, $codigo): array => [mb_strtoupper((string) $codigo) => (int) $id]);
        $porNombre = DB::table('sucursales')->where('empresa_id', $empresaId)->orderByDesc('id')->pluck('id', 'nombre')
            ->mapWithKeys(fn ($id, $nombre): array => [mb_strtolower(trim((string) $nombre)) => (int) $id]);
        $ids = [];

        foreach ($datos['sucursales'] as $sucursal) {
            $destino = $porNombre[mb_strtolower(trim((string) $sucursal->nombre))] ?? null;

            if ($destino !== null && ! in_array($destino, $ids, true)) {
                $ids[(int) $sucursal->id] = $destino;
            }
        }

        foreach ($datos['sucursales'] as $sucursal) {
            if (isset($ids[(int) $sucursal->id])) {
                continue;
            }

            $destino = $porCyclone[(int) $sucursal->id] ?? $porCodigo[mb_strtoupper((string) $sucursal->codigo)] ?? null;

            if ($destino !== null && ! in_array($destino, $ids, true)) {
                $ids[(int) $sucursal->id] = $destino;
            }
        }

        return $ids;
    }

    /**
     * @param  Datos  $datos
     * @return array<int, int> id en pruebas => id aquí, solo los que ya existen
     */
    private function productosExistentes(int $empresaId, array $datos): array
    {
        $porCyclone = $this->porCyclone($empresaId, $datos, 'producto');
        $porCodigo = [];
        $porNombre = [];

        foreach (DB::table('productos')->where('empresa_id', $empresaId)->whereNull('modelo_id')->orderBy('id')->get(['id', 'clase', 'sku', 'nombre', 'contenido']) as $fila) {
            $nombre = $fila->clase.'|'.mb_strtolower(trim((string) $fila->nombre));

            if ($fila->sku !== null) {
                $porCodigo[mb_strtoupper((string) $fila->sku).'|'.$nombre] = (int) $fila->id;
            }

            // Un nombre repetido (por ejemplo, el mismo producto en 1 L y 5 L) no identifica a ninguno.
            $clave = $nombre.'|'.$fila->contenido;
            $porNombre[$clave] = isset($porNombre[$clave]) ? 0 : (int) $fila->id;
        }

        $ids = [];

        foreach ($datos['productos'] as $producto) {
            $nombre = $producto->clase.'|'.mb_strtolower(trim((string) $producto->nombre));
            $destino = $porCyclone[(int) $producto->id]
                ?? ($producto->sku === null ? ($porNombre[$nombre.'|'.$producto->contenido] ?? 0) : ($porCodigo[mb_strtoupper((string) $producto->sku).'|'.$nombre] ?? 0));

            if ($destino !== 0 && ! in_array($destino, $ids, true)) {
                $ids[(int) $producto->id] = $destino;
            }
        }

        return $ids;
    }

    /**
     * Las dos empresas migradas desde el mismo sistema anterior: el id de allá enlaza la de pruebas con la de aquí.
     *
     * @param  Datos  $datos
     * @return array<int, int>
     */
    private function porCyclone(int $empresaId, array $datos, string $entidad): array
    {
        $aqui = DB::table('migracion_origenes')->where('empresa_id', $empresaId)->where('sistema', MigrarCyclone::SISTEMA)
            ->where('entidad', $entidad)->pluck('destino_id', 'origen_id');
        $ids = [];

        foreach ($datos['cyclone'] as $fila) {
            if ($fila->entidad === $entidad && isset($aqui[$fila->origen_id])) {
                $ids[(int) $fila->destino_id] = (int) $aqui[$fila->origen_id];
            }
        }

        return $ids;
    }

    /**
     * @param  Datos  $datos
     * @return array{0: list<stdClass>, 1: list<stdClass>, 2: list<stdClass>} nuevos, ya en la empresa, correo de otra cuenta
     */
    private function usuariosPorEstado(int $empresaId, array $datos): array
    {
        $correos = array_map(fn (stdClass $u): string => mb_strtolower((string) $u->email), $datos['usuarios']);
        $existentes = DB::table('users')->whereIn('email', $correos)->get(['email', 'empresa_id'])
            ->mapWithKeys(fn (stdClass $u): array => [mb_strtolower((string) $u->email) => (int) $u->empresa_id]);
        $grupos = [[], [], []];

        foreach ($datos['usuarios'] as $usuario) {
            $empresa = $existentes[mb_strtolower((string) $usuario->email)] ?? null;
            $grupos[$empresa === null ? 0 : ($empresa === $empresaId ? 1 : 2)][] = $usuario;
        }

        return $grupos;
    }

    /**
     * @param  Datos  $datos
     * @return list<stdClass>
     */
    private function proveedoresNuevos(int $empresaId, array $datos): array
    {
        $existentes = DB::table('proveedores')->where('empresa_id', $empresaId)->pluck('nombre')
            ->mapWithKeys(fn ($nombre): array => [mb_strtolower(trim((string) $nombre)) => true])->all();

        return array_values(array_filter($datos['proveedores'], fn (stdClass $p): bool => ! isset($existentes[mb_strtolower(trim((string) $p->nombre))])));
    }

    /** @return array<int, true> productos de la empresa que ya tienen receta */
    private function conReceta(int $empresaId): array
    {
        return array_fill_keys(DB::table('recetas')->where('empresa_id', $empresaId)->where('vigente', true)->pluck('producto_id')
            ->map(fn ($id): int => (int) $id)->all(), true);
    }

    /**
     * @param  Datos  $datos
     * @return array<int, int>
     */
    private function copiarSucursales(User $actor, int $empresaId, array $datos): array
    {
        $ids = $this->sucursalesExistentes($empresaId, $datos);

        foreach ($datos['sucursales'] as $origen) {
            $campos = ['nombre' => (string) $origen->nombre, 'codigo' => (string) $origen->codigo, 'direccion' => $origen->direccion, 'telefono' => $origen->telefono];

            if (! isset($ids[(int) $origen->id])) {
                $ids[(int) $origen->id] = (int) $this->sucursales->crear($actor, $campos)->id;

                continue;
            }

            // La que ya existe toma el nombre y los datos que la empresa le puso en pruebas; su código no cambia.
            $actual = Sucursal::withoutGlobalScopes()->where('empresa_id', $empresaId)->findOrFail($ids[(int) $origen->id]);
            $this->sucursales->actualizar($actor, $actual, ['codigo' => $actual->codigo] + $campos);
        }

        return $ids;
    }

    /**
     * @param  Datos  $datos
     * @param  array<int, int>  $sucursales
     * @return array<int, int>
     */
    private function copiarCajas(int $empresaId, array $datos, array $sucursales, Carbon $ahora): array
    {
        $existentes = DB::table('cajas')->where('empresa_id', $empresaId)->get(['id', 'sucursal_id', 'nombre', 'es_principal']);
        $ids = [];

        foreach ($datos['cajas'] as $caja) {
            $sucursal = $sucursales[(int) $caja->sucursal_id] ?? null;

            if ($sucursal === null) {
                continue;
            }

            $campos = ['nombre' => $caja->nombre, 'codigo' => $caja->codigo, 'modalidad' => $caja->modalidad, 'updated_at' => $ahora];
            $actual = $existentes->first(fn (stdClass $c): bool => (int) $c->sucursal_id === $sucursal
                && ($caja->es_principal ? (bool) $c->es_principal : ! $c->es_principal && mb_strtolower((string) $c->nombre) === mb_strtolower((string) $caja->nombre)));

            if ($actual !== null) {
                DB::table('cajas')->where('id', $actual->id)->update($campos);
                $ids[(int) $caja->id] = (int) $actual->id;
            } else {
                $ids[(int) $caja->id] = (int) DB::table('cajas')->insertGetId($campos + [
                    'empresa_id' => $empresaId, 'sucursal_id' => $sucursal, 'activa' => true, 'es_principal' => false, 'created_at' => $ahora,
                ]);
            }
        }

        return $ids;
    }

    /**
     * Los roles por defecto de la empresa nueva toman los permisos que tenían en pruebas; los demás se crean.
     *
     * @param  Datos  $datos
     * @return array<int, int>
     */
    private function copiarRoles(int $empresaId, array $datos, Carbon $ahora): array
    {
        $existentes = DB::table('roles')->where('empresa_id', $empresaId)->get(['id', 'nombre', 'plantilla']);
        $ids = [];

        foreach ($datos['roles'] as $rol) {
            $porNombre = $existentes->first(fn (stdClass $r): bool => mb_strtolower((string) $r->nombre) === mb_strtolower((string) $rol->nombre));
            $actual = ($rol->plantilla === null ? null : $existentes->firstWhere('plantilla', $rol->plantilla)) ?? $porNombre;

            if ($actual === null) {
                $id = (int) DB::table('roles')->insertGetId([
                    'empresa_id' => $empresaId, 'nombre' => $rol->nombre, 'descripcion' => $rol->descripcion, 'plantilla' => $rol->plantilla,
                    'created_at' => $ahora, 'updated_at' => $ahora,
                ]);
            } else {
                $id = (int) $actual->id;
                DB::table('roles')->where('id', $id)->update(['descripcion' => $rol->descripcion, 'updated_at' => $ahora]
                    + ($porNombre === null ? ['nombre' => $rol->nombre] : []));
                DB::table('rol_permisos')->where('rol_id', $id)->delete();
            }

            $claves = array_map(fn (stdClass $p): string => (string) $p->permiso, array_filter($datos['rol_permisos'], fn (stdClass $p): bool => (int) $p->rol_id === (int) $rol->id));
            DB::table('rol_permisos')->insert($this->permisos($claves, ['rol_id' => $id]));
            $ids[(int) $rol->id] = $id;
        }

        return $ids;
    }

    /**
     * @param  array<int, string>  $claves
     * @param  array<string, mixed>  $fila
     * @return list<array<string, mixed>>
     */
    private function permisos(array $claves, array $fila): array
    {
        return array_map(fn (Permiso $p): array => $fila + ['permiso' => $p->value], Permiso::conRequeridos(Permiso::desdeClaves($claves)));
    }

    /**
     * @param  Datos  $datos
     * @param  array<int, int>  $sucursales
     * @param  array<int, int>  $cajas
     * @param  array<int, int>  $roles
     * @return array<int, int>
     */
    private function copiarUsuarios(User $actor, int $empresaId, array $datos, array $sucursales, array $cajas, array $roles, Carbon $ahora): array
    {
        $ids = [];

        foreach ($this->usuariosPorEstado($empresaId, $datos)[0] as $usuario) {
            $conRol = $usuario->tipo === TipoCuenta::Usuario->value;
            $sucursal = $usuario->sucursal_id === null ? null : ($sucursales[(int) $usuario->sucursal_id] ?? null);

            if ($conRol && ($sucursal === null || ! isset($roles[(int) $usuario->rol_id]))) {
                throw new RuntimeException("{$usuario->name} está en una sucursal inactiva o sin rol en pruebas. Corrígelo allá y repite.");
            }

            // Su caja estaba inactiva: queda con la principal de su sucursal.
            $caja = $sucursal === null || $usuario->caja_id === null ? null : ($cajas[(int) $usuario->caja_id]
                ?? (int) DB::table('cajas')->where('empresa_id', $empresaId)->where('sucursal_id', $sucursal)->where('es_principal', true)->value('id'));

            // Directo a la tabla: el modelo volvería a cifrar la contraseña, que ya viene como hash.
            $id = (int) DB::table('users')->insertGetId([
                'empresa_id' => $empresaId, 'sucursal_id' => $sucursal, 'caja_id' => $caja, 'tipo' => $usuario->tipo,
                'rol_id' => $conRol ? $roles[(int) $usuario->rol_id] : null, 'activo' => true, 'idioma' => $usuario->idioma,
                'name' => $usuario->name, 'email' => mb_strtolower((string) $usuario->email), 'password' => $usuario->password,
                'email_verified_at' => $usuario->email_verified_at ?? $ahora, 'created_at' => $ahora, 'updated_at' => $ahora,
            ]);
            $extras = array_map(fn (stdClass $p): string => (string) $p->permiso, array_filter($datos['usuario_permisos'], fn (stdClass $p): bool => (int) $p->user_id === (int) $usuario->id));

            if ($conRol) {
                DB::table('usuario_permisos')->insert($this->permisos($extras, ['user_id' => $id, 'otorgado_por' => $actor->id, 'created_at' => $ahora]));
            }

            $this->auditor->registrar('usuario.creado', User::query()->findOrFail($id), $actor, $empresaId,
                despues: ['name' => $usuario->name, 'email' => $usuario->email, 'tipo' => $usuario->tipo, 'origen' => self::SISTEMA]);
            $ids[(int) $usuario->id] = $id;
        }

        return $ids;
    }

    /**
     * @param  Datos  $datos
     * @return array<int, int>
     */
    private function copiarProductos(User $actor, int $empresaId, array $datos, Carbon $ahora): array
    {
        $unidades = $this->unidades($empresaId, $datos, $ahora);
        $categorias = $this->categorias($empresaId, $datos, $ahora);
        $ids = $this->productosExistentes($empresaId, $datos);
        $ocupados = DB::table('productos')->where('empresa_id', $empresaId)->get(['sku', 'codigo_barras']);
        $skus = $ocupados->pluck('sku')->filter()->mapWithKeys(fn ($s): array => [mb_strtoupper((string) $s) => true])->all();
        $barras = $ocupados->pluck('codigo_barras')->filter()->mapWithKeys(fn ($s): array => [mb_strtoupper((string) $s) => true])->all();
        $conLote = [];

        foreach ($datos['productos'] as $producto) {
            // Cómo se mide el producto en su receta viene de pruebas, también si ya estaba en el catálogo.
            $medida = [
                'unidad_medida_id' => $unidades[(int) $producto->unidad_medida_id], 'tipo_venta' => $producto->tipo_venta,
                'controla_stock' => $producto->controla_stock, 'activo' => $producto->activo, 'updated_at' => $ahora,
            ];
            $actual = $ids[(int) $producto->id] ?? null;

            if ($actual !== null) {
                $fila = DB::table('productos')->where('id', $actual)->lockForUpdate()->first(['controla_vencimiento', 'sku']);
                $codigo = $producto->sku === null ? null : mb_strtoupper((string) $producto->sku);
                DB::table('productos')->where('id', $actual)->update($medida + ['nombre' => $producto->nombre]
                    + ($codigo === null || isset($skus[$codigo]) ? [] : ['sku' => $producto->sku]));

                if ($codigo !== null && ! isset($skus[$codigo])) {
                    unset($skus[mb_strtoupper((string) $fila?->sku)]);
                    $skus[$codigo] = true;
                }

                if ($producto->controla_vencimiento && ! $fila?->controla_vencimiento) {
                    $conLote[] = $actual;
                }

                continue;
            }

            // Un código que aquí ya es de otro producto no se repite: la ficha entra sin él.
            $sku = $producto->sku === null || isset($skus[mb_strtoupper((string) $producto->sku)]) ? null : $producto->sku;
            $barra = $producto->codigo_barras === null || isset($barras[mb_strtoupper((string) $producto->codigo_barras)]) ? null : $producto->codigo_barras;
            $skus += $sku === null ? [] : [mb_strtoupper((string) $sku) => true];
            $barras += $barra === null ? [] : [mb_strtoupper((string) $barra) => true];

            $ids[(int) $producto->id] = (int) DB::table('productos')->insertGetId($medida + [
                'empresa_id' => $empresaId, 'clase' => $producto->clase, 'es_servicio' => false,
                'categoria_id' => $producto->categoria_id === null ? null : ($categorias[(int) $producto->categoria_id] ?? null),
                'sku' => $sku, 'codigo_barras' => $barra, 'nombre' => $producto->nombre, 'marca' => $producto->marca, 'contenido' => $producto->contenido,
                'descripcion' => $producto->descripcion, 'observacion' => $producto->observacion,
                'precio_consumidor' => $producto->precio_consumidor, 'precio_minorista' => $producto->precio_minorista, 'precio_mayorista' => $producto->precio_mayorista,
                'costo_promedio' => $producto->costo_promedio, 'sin_costo' => $producto->sin_costo,
                'stock_minimo' => $producto->stock_minimo, 'stock_maximo' => $producto->stock_maximo,
                'controla_vencimiento' => $producto->controla_vencimiento, 'created_at' => $ahora,
            ]);
        }

        if ($conLote !== []) {
            DB::table('productos')->where('empresa_id', $empresaId)->whereIn('id', $conLote)->update(['controla_vencimiento' => true]);
            $this->lotes->iniciar($actor, $empresaId, $conLote, 'Control de lotes copiado del entorno de pruebas: su stock pasa al lote de regularización.', dejarNegativos: true);
        }

        $this->presentaciones($empresaId, $datos, $ids);

        return $ids;
    }

    /**
     * @param  Datos  $datos
     * @param  array<int, int>  $ids
     */
    private function presentaciones(int $empresaId, array $datos, array $ids): void
    {
        foreach ($datos['productos'] as $producto) {
            if ($producto->granel_id === null || ! isset($ids[(int) $producto->granel_id])) {
                continue;
            }

            $id = $ids[(int) $producto->id];
            DB::table('productos')->where('id', $id)->update(['granel_id' => $ids[(int) $producto->granel_id], 'granel_por_unidad' => $producto->granel_por_unidad]);
            DB::table('presentacion_envases')->where('empresa_id', $empresaId)->where('presentacion_id', $id)->delete();
            DB::table('presentacion_envases')->insert(array_values(array_map(fn (stdClass $e): array => [
                'empresa_id' => $empresaId, 'presentacion_id' => $id, 'producto_id' => $ids[(int) $e->producto_id], 'orden' => $e->orden, 'cantidad' => $e->cantidad,
            ], array_filter($datos['envases'], fn (stdClass $e): bool => (int) $e->presentacion_id === (int) $producto->id))));
        }
    }

    /**
     * @param  Datos  $datos
     * @return array<int, int> solo las unidades que usan los productos copiados
     */
    private function unidades(int $empresaId, array $datos, Carbon $ahora): array
    {
        $existentes = DB::table('unidades_medida')->where('empresa_id', $empresaId)->get(['id', 'nombre', 'abreviatura', 'admite_decimales']);
        $usadas = array_flip(array_map(fn (stdClass $p): int => (int) $p->unidad_medida_id, $datos['productos']));
        $igual = fn (mixed $a, mixed $b): bool => mb_strtolower((string) $a) === mb_strtolower((string) $b);
        $ids = [];

        foreach ($datos['unidades'] as $unidad) {
            if (! isset($usadas[(int) $unidad->id])) {
                continue;
            }

            $actual = $existentes->first(fn (stdClass $u): bool => $igual($u->abreviatura, $unidad->abreviatura))
                ?? $existentes->first(fn (stdClass $u): bool => $igual($u->nombre, $unidad->nombre));

            if ($actual === null) {
                $ids[(int) $unidad->id] = (int) DB::table('unidades_medida')->insertGetId([
                    'empresa_id' => $empresaId, 'nombre' => $unidad->nombre, 'abreviatura' => $unidad->abreviatura, 'unidad_medida_sin' => $unidad->unidad_medida_sin,
                    'admite_decimales' => $unidad->admite_decimales, 'activa' => true, 'created_at' => $ahora, 'updated_at' => $ahora,
                ]);

                continue;
            }

            // En pruebas se le permitieron decimales (por ejemplo, ml): las cantidades de las recetas los necesitan.
            if ($unidad->admite_decimales && ! $actual->admite_decimales) {
                DB::table('unidades_medida')->where('id', $actual->id)->update(['admite_decimales' => true, 'updated_at' => $ahora]);
            }

            $ids[(int) $unidad->id] = (int) $actual->id;
        }

        return $ids;
    }

    /**
     * @param  Datos  $datos
     * @return array<int, int> solo las categorías que usan los productos copiados
     */
    private function categorias(int $empresaId, array $datos, Carbon $ahora): array
    {
        $existentes = DB::table('categorias')->where('empresa_id', $empresaId)->pluck('id', 'nombre')
            ->mapWithKeys(fn ($id, $nombre): array => [mb_strtolower((string) $nombre) => (int) $id])->all();
        $usadas = array_flip(array_map(fn (stdClass $p): int => (int) $p->categoria_id, $datos['productos']));
        $ids = [];

        foreach ($datos['categorias'] as $categoria) {
            if (isset($usadas[(int) $categoria->id])) {
                $ids[(int) $categoria->id] = $existentes[mb_strtolower((string) $categoria->nombre)] ?? (int) DB::table('categorias')->insertGetId([
                    'empresa_id' => $empresaId, 'nombre' => $categoria->nombre, 'activa' => $categoria->activa, 'created_at' => $ahora, 'updated_at' => $ahora,
                ]);
            }
        }

        return $ids;
    }

    /**
     * Stock mínimo por sucursal. No mueve stock: la fila nueva nace en cero y en la existente solo cambia el mínimo.
     *
     * @param  Datos  $datos
     * @param  array<int, int>  $sucursales
     * @param  array<int, int>  $productos
     */
    private function copiarMinimos(int $empresaId, array $datos, array $sucursales, array $productos, Carbon $ahora): void
    {
        $filas = [];

        foreach ($datos['minimos'] as $minimo) {
            if (isset($sucursales[(int) $minimo->sucursal_id], $productos[(int) $minimo->producto_id])) {
                $filas[] = [
                    'empresa_id' => $empresaId, 'sucursal_id' => $sucursales[(int) $minimo->sucursal_id], 'producto_id' => $productos[(int) $minimo->producto_id],
                    'cantidad' => '0', 'stock_minimo' => $minimo->stock_minimo, 'created_at' => $ahora, 'updated_at' => $ahora,
                ];
            }
        }

        foreach (array_chunk($filas, 500) as $lote) {
            DB::table('stock_niveles')->upsert($lote, ['empresa_id', 'sucursal_id', 'producto_id'], ['stock_minimo', 'updated_at']);
        }
    }

    /**
     * La versión vigente de cada receta, que aquí empieza como versión 1. Una receta que la empresa ya tenga no se toca.
     *
     * @param  Datos  $datos
     * @param  array<int, int>  $productos
     */
    private function copiarRecetas(User $actor, int $empresaId, array $datos, array $productos, Carbon $ahora): int
    {
        $conReceta = $this->conReceta($empresaId);
        $copiadas = 0;

        foreach ($datos['recetas'] as $receta) {
            $producto = $productos[(int) $receta->producto_id];

            if (isset($conReceta[$producto])) {
                continue;
            }

            $id = (int) DB::table('recetas')->insertGetId([
                'empresa_id' => $empresaId, 'producto_id' => $producto, 'version' => 1, 'cantidad_base' => $receta->cantidad_base, 'nota' => $receta->nota,
                'vigente' => true, 'activa' => $receta->activa, 'usuario_id' => $actor->id, 'created_at' => $ahora, 'updated_at' => $ahora,
            ]);
            DB::table('receta_items')->insert(array_values(array_map(fn (stdClass $i): array => [
                'empresa_id' => $empresaId, 'receta_id' => $id, 'producto_id' => $productos[(int) $i->producto_id], 'orden' => $i->orden, 'cantidad' => $i->cantidad,
            ], array_filter($datos['receta_items'], fn (stdClass $i): bool => (int) $i->receta_id === (int) $receta->id))));
            $copiadas++;
        }

        return $copiadas;
    }
}
