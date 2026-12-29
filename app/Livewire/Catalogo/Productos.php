<?php

namespace App\Livewire\Catalogo;

use App\Domain\Catalogo\Actions\AsignarPreciosIniciales;
use App\Domain\Catalogo\Actions\CambiarPrecioVariante;
use App\Domain\Catalogo\Actions\GuardarCategoria;
use App\Domain\Catalogo\Actions\GuardarProducto;
use App\Domain\Catalogo\Actions\GuardarUnidadMedida;
use App\Domain\Catalogo\Actions\MarcarProductosConLote;
use App\Domain\Catalogo\Consultas\ListadoProductos;
use App\Domain\CatalogoExterno\Actions\AgregarProductoExterno;
use App\Domain\CatalogoExterno\Actions\SincronizarEmpresa;
use App\Domain\Despachos\Consultas\ReservadoPorDespachar;
use App\Domain\Facturacion\CatalogoEmpresa;
use App\Enums\Capacidad;
use App\Enums\Permiso;
use App\Livewire\Concerns\CorrigeStockNegativo;
use App\Livewire\Concerns\MuestraAvisos;
use App\Livewire\Concerns\UsaSucursalActiva;
use App\Models\CatalogoExternoProducto;
use App\Models\Categoria;
use App\Models\EmpresaProveedorExterno;
use App\Models\Modelo;
use App\Models\OperacionInventario;
use App\Models\Producto;
use App\Models\ProductoVinculoExterno;
use App\Models\ProveedorExterno;
use App\Models\SiatCatalogo;
use App\Models\Sucursal;
use App\Models\UnidadMedida;
use App\Models\User;
use App\Support\Decimal;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use MoziStudios\Siat\Sincronizacion\Catalogo;

#[Title('Productos')]
class Productos extends Component
{
    use CorrigeStockNegativo, MuestraAvisos, UsaSucursalActiva, WithPagination;

    #[Url(as: 'q', except: '')]
    public string $buscar = '';

    #[Url(except: '')]
    public string $categoria = '';

    #[Url(except: '')]
    public string $sucursal = '';

    #[Url(as: 'stock', except: '')]
    public string $filtroStock = '';

    /** Filtro por marca (vacío = todas). */
    #[Url(except: '')]
    public string $marca = '';

    /** «Sin precio» ('sin_precio'): productos con precio consumidor en 0, p. ej. recién agregados de Cyclone. */
    #[Url(except: '')]
    public string $precio = '';

    /** Tallas y colores § 5: '' (todos), 'modelos' o 'sueltos'; solo cuenta con la capacidad «variantes». */
    #[Url(except: '')]
    public string $tipo = '';

    #[Url(as: 'tab', except: 'productos')]
    public string $pestana = 'productos';

    #[Locked]
    public ?int $editandoProductoId = null;

    public string $editandoPrecio = '';

    public bool $formCategoria = false;

    #[Locked]
    public ?int $categoriaId = null;

    public string $categoriaNombre = '';

    public bool $categoriaActiva = true;

    public bool $formUnidad = false;

    #[Locked]
    public ?int $unidadId = null;

    public string $unidadNombre = '';

    public string $unidadAbreviatura = '';

    public string $unidadMedidaSin = '';

    public bool $unidadDecimales = false;

    public bool $unidadActiva = true;

    // Catálogo Cyclone
    /** @var list<string> ids de catalogo_externo_productos marcados (los checkbox envían texto) */
    public array $seleccionadosCyclone = [];

    #[Url(except: '')]
    public string $buscarCyclone = '';

    #[Url(except: '')]
    public string $lineaCyclone = '';

    #[Url(except: 'todos')]
    public string $estadoCyclone = 'todos'; // todos | en_catalogo | disponibles

    public bool $seleccionarTodosCyclone = false;

    #[Locked]
    public ?int $confirmandoDejarVenderId = null;

    /** «Agregar» de un producto de Cyclone: id del catálogo central cuyo formulario (precio y stock inicial) está abierto. */
    #[Locked]
    public ?int $agregandoCycloneId = null;

    #[Locked]
    public string $cycloneNombre = '';

    /** El producto se vende por peso o medida (admite stock con decimales). */
    #[Locked]
    public bool $cycloneMedida = false;

    /** Precio de venta (consumidor), obligatorio y mayor a 0. */
    public string $cyclonePrecio = '';

    /** Stock inicial, obligatorio: 0 si todavía no hay unidades. */
    public string $cycloneStock = '';

    /** Sucursal del stock inicial (solo cuenta con cantidad mayor a 0). */
    public string $cycloneSucursal = '';

    /** Clave de idempotencia del formulario: repetir el envío no repite la entrada de stock. */
    #[Locked]
    public string $cycloneClave = '';

    /**
     * «Agregar marcados»: los productos del catálogo central que se van a agregar, cada uno con su nombre, si se vende
     * por medida y su clave de idempotencia. Precio y stock de cada uno se escriben en $marcadosPrecio y $marcadosStock.
     *
     * @var array<int, array{nombre: string, medida: bool, clave: string}>
     */
    #[Locked]
    public array $marcadosCyclone = [];

    /** @var array<int, string> precio de venta por id del catálogo central */
    public array $marcadosPrecio = [];

    /** @var array<int, string> stock inicial por id del catálogo central */
    public array $marcadosStock = [];

    /** @var array{producto_id: int, externo_id: string, nombre: string, stock_total: string, unidad: string, sucursales: array<string, string>}|null */
    public ?array $alertaStockIndividual = null;

    public bool $confirmandoDejarVenderBulk = false;

    /** @var array<int, array{producto_id: int, externo_id: string, nombre: string, stock_total: string, unidad: string, sucursales: array<string, string>}> */
    public array $alertaStockBulk = [];

    /** Confirmación de «Marcar con lote y vencimiento» (lotes § 9.2). */
    public bool $confirmandoLotes = false;

    public function marcarConLote(MarcarProductosConLote $accion): void
    {
        $this->confirmandoLotes = false;

        try {
            $marcados = $accion->ejecutar($this->actor(), ctype_digit($this->categoria) ? (int) $this->categoria : null);
        } catch (ValidationException $e) {
            // Productos con stock negativo: primero se regularizan (ControlLotes::iniciar).
            $this->avisar((string) collect($e->errors())->flatten()->first(), 'danger');

            return;
        }

        $this->avisar($marcados === 0
            ? __('No quedaban productos por marcar.')
            : trans_choice(':count producto ahora controla lote y vencimiento. Su stock quedó como «Sin lote (regularización)».|:count productos ahora controlan lote y vencimiento. Su stock quedó como «Sin lote (regularización)».', $marcados));
    }

    public function mount(): void
    {
        $this->authorize('viewAny', Producto::class);
        $this->aplicarSucursalActiva();

        if (is_string($mensaje = session('aviso'))) {
            $this->avisar($mensaje);
        }
    }

    public function updated(string $propiedad): void
    {
        if (in_array($propiedad, ['buscar', 'categoria', 'sucursal', 'filtroStock', 'tipo', 'marca', 'precio'], true)) {
            $this->cancelarEdicionPrecio();
            $this->resetPage();
        }
        if (in_array($propiedad, ['buscarCyclone', 'lineaCyclone', 'estadoCyclone'], true)) {
            $this->resetPage('cyclonePage');
        }
    }

    public function iniciarEdicionPrecio(int $productoId): void
    {
        $actor = $this->actor();
        abort_unless($actor->tienePermiso(Permiso::ProductosGestionar), 403);

        $producto = Producto::query()
            ->where('empresa_id', $actor->empresa_id)
            ->findOrFail($productoId);

        $this->authorize('update', $producto);

        $this->editandoProductoId = $producto->id;
        $this->editandoPrecio = Decimal::simple((string) $producto->precio_consumidor);
        $this->resetValidation('editandoPrecio');
    }

    public function cancelarEdicionPrecio(): void
    {
        $this->editandoProductoId = null;
        $this->editandoPrecio = '';
        $this->resetValidation('editandoPrecio');
    }

    public function guardarPrecio(GuardarProducto $accion, CambiarPrecioVariante $variante): void
    {
        $actor = $this->actor();
        abort_unless($actor->tienePermiso(Permiso::ProductosGestionar), 403);

        if ($this->editandoProductoId === null) {
            return;
        }

        $producto = Producto::query()
            ->where('empresa_id', $actor->empresa_id)
            ->findOrFail($this->editandoProductoId);

        $this->validate([
            'editandoPrecio' => ['required', 'regex:/^\d{1,15}([.,]\d{1,2})?$/'],
        ], [
            'editandoPrecio.required' => __('Ingresa un precio.'),
            'editandoPrecio.regex' => __('Ingresa un precio válido en Bs (por ejemplo 15,00).'),
        ], [
            'editandoPrecio' => __('precio consumidor'),
        ]);

        // Combinación de tallas y colores con la capacidad activa: su precio lo gobierna el modelo, así que pasa por
        // CambiarPrecioVariante (queda con precio propio). Sin la capacidad se edita como un producto suelto.
        if ($producto->modelo_id !== null && Gate::allows('capacidad', Capacidad::Variantes)) {
            $producto = $this->cambiarPrecioVariante($producto, $variante);
        } else {
            $producto = $accion->actualizarPrecioConsumidor($actor, $producto, $this->editandoPrecio);
        }

        $this->editandoProductoId = null;
        $this->editandoPrecio = '';
        $this->avisar(__('Precio consumidor actualizado a :precio.', ['precio' => Decimal::bs($producto->precio_consumidor)]));
    }

    /**
     * Cambia solo el precio consumidor de una combinación y conserva su minorista y mayorista. Si los tres vuelven a
     * coincidir con los del modelo, deja de tener precio propio (sigue los cambios de precio del modelo).
     */
    private function cambiarPrecioVariante(Producto $variante, CambiarPrecioVariante $accion): Producto
    {
        $consumidor = Decimal::normalizar($this->editandoPrecio, Decimal::ESCALA_DINERO);
        $modelo = Modelo::query()->find($variante->modelo_id, ['id', 'precio_consumidor', 'precio_minorista', 'precio_mayorista']);
        $igualAlModelo = $modelo !== null && $consumidor !== null
            && Decimal::comparar($consumidor, (string) $modelo->precio_consumidor, Decimal::ESCALA_DINERO) === 0
            && $variante->precio_minorista === $modelo->precio_minorista
            && $variante->precio_mayorista === $modelo->precio_mayorista;

        return $accion->ejecutar($this->actor(), $variante, $igualAlModelo ? null : [
            'precio_consumidor' => $this->editandoPrecio,
            'precio_minorista' => $variante->precio_minorista,
            'precio_mayorista' => $variante->precio_mayorista,
        ]);
    }

    public function nuevaCategoria(): void
    {
        $this->authorize('create', Categoria::class);
        $this->reset('categoriaId', 'categoriaNombre', 'categoriaActiva');
        $this->resetValidation();
        $this->formCategoria = true;
    }

    public function editarCategoria(int $id): void
    {
        $categoria = Categoria::query()->findOrFail($id);
        $this->authorize('update', $categoria);
        $this->resetValidation();
        $this->categoriaId = $categoria->id;
        $this->categoriaNombre = $categoria->nombre;
        $this->categoriaActiva = $categoria->activa;
        $this->formCategoria = true;
    }

    public function guardarCategoria(GuardarCategoria $accion): void
    {
        $this->validate([
            'categoriaNombre' => ['required', 'string', 'max:80',
                Rule::unique('categorias', 'nombre')->where('empresa_id', $this->actor()->empresa_id)->ignore($this->categoriaId)],
        ], [], ['categoriaNombre' => __('nombre')]);

        if ($this->categoriaId === null) {
            $accion->crear($this->actor(), $this->categoriaNombre);
            $this->avisar(__('Categoría creada.'));
        } else {
            $accion->actualizar($this->actor(), Categoria::query()->findOrFail($this->categoriaId), $this->categoriaNombre, $this->categoriaActiva);
            $this->avisar(__('Categoría actualizada.'));
        }

        $this->formCategoria = false;
    }

    public function nuevaUnidad(): void
    {
        $this->authorize('create', UnidadMedida::class);
        $this->reset('unidadId', 'unidadNombre', 'unidadAbreviatura', 'unidadDecimales', 'unidadActiva', 'unidadMedidaSin');
        $this->resetValidation();
        $this->formUnidad = true;
    }

    public function editarUnidad(int $id): void
    {
        $unidad = UnidadMedida::query()->findOrFail($id);
        $this->authorize('update', $unidad);
        $this->resetValidation();
        $this->unidadId = $unidad->id;
        $this->unidadNombre = $unidad->nombre;
        $this->unidadAbreviatura = $unidad->abreviatura;
        $this->unidadDecimales = $unidad->admite_decimales;
        $this->unidadActiva = $unidad->activa;
        $this->unidadMedidaSin = (string) ($unidad->unidad_medida_sin ?? '');
        $this->formUnidad = true;
    }

    public function guardarUnidad(GuardarUnidadMedida $accion): void
    {
        $this->validate([
            'unidadNombre' => ['required', 'string', 'max:60',
                Rule::unique('unidades_medida', 'nombre')->where('empresa_id', $this->actor()->empresa_id)->ignore($this->unidadId)],
            'unidadAbreviatura' => ['required', 'string', 'max:15'],
            'unidadDecimales' => ['boolean'],
            'unidadMedidaSin' => ['nullable', 'integer', 'min:1'],
        ], [], ['unidadNombre' => __('nombre'), 'unidadAbreviatura' => __('abreviatura'), 'unidadMedidaSin' => __('unidad de medida SIN')]);

        $datos = [
            'nombre' => $this->unidadNombre,
            'abreviatura' => $this->unidadAbreviatura,
            'admite_decimales' => $this->unidadDecimales,
            'unidad_medida_sin' => $this->unidadMedidaSin === '' ? null : (int) $this->unidadMedidaSin,
        ];

        if ($this->unidadId === null) {
            $accion->crear($this->actor(), $datos);
            $this->avisar(__('Unidad creada.'));
        } else {
            $accion->actualizar($this->actor(), UnidadMedida::query()->findOrFail($this->unidadId), $datos + ['activa' => $this->unidadActiva]);
            $this->avisar(__('Unidad actualizada.'));
        }

        $this->formUnidad = false;
    }

    public function cerrarFormularios(): void
    {
        $this->formCategoria = false;
        $this->formUnidad = false;
        $this->resetValidation();
    }

    /**
     * @param  list<int|string>  $idsPagina
     */
    public function toggleSeleccionarTodos(array $idsPagina): void
    {
        $strIds = array_map('strval', $idsPagina);
        $seleccionadosActuales = array_map('strval', $this->seleccionadosCyclone);
        $interseccion = array_intersect($strIds, $seleccionadosActuales);
        $todosSeleccionados = count($interseccion) === count($strIds);

        if ($todosSeleccionados) {
            $this->seleccionadosCyclone = array_values(array_diff($seleccionadosActuales, $strIds));
            $this->seleccionarTodosCyclone = false;
        } else {
            $this->seleccionadosCyclone = array_values(array_unique(array_merge($seleccionadosActuales, $strIds)));
            $this->seleccionarTodosCyclone = true;
        }
    }

    public function desmarcarCyclone(): void
    {
        $this->seleccionadosCyclone = [];
        $this->seleccionarTodosCyclone = false;
    }

    /**
     * «Agregar» abre el formulario con precio de venta y stock inicial (los dos obligatorios). Si el producto se había
     * dejado de vender, propone su precio actual.
     */
    public function abrirAgregarCyclone(int $catalogoExternoId): void
    {
        $actor = $this->actor();
        abort_unless($actor->tienePermiso(Permiso::ProductosGestionar), 403);

        $externo = CatalogoExternoProducto::query()->where('disponible', true)->findOrFail($catalogoExternoId);
        $precioActual = ProductoVinculoExterno::query()
            ->join('productos as p', fn ($j) => $j->on('p.id', '=', 'producto_vinculos_externos.producto_id')->on('p.empresa_id', '=', 'producto_vinculos_externos.empresa_id'))
            ->where('producto_vinculos_externos.proveedor_externo_id', $externo->proveedor_externo_id)
            ->where('producto_vinculos_externos.externo_id', $externo->externo_id)
            ->value('p.precio_consumidor');

        $this->resetValidation(['cyclonePrecio', 'cycloneStock', 'cycloneSucursal']);
        $this->agregandoCycloneId = $externo->id;
        $this->cycloneNombre = $externo->nombre_completo;
        $this->cycloneMedida = $externo->tipo_venta === 'medida';
        $this->cyclonePrecio = $precioActual !== null && Decimal::comparar((string) $precioActual, '0', 2) > 0 ? (string) $precioActual : '';
        $this->cycloneStock = '';
        $sucursal = $actor->sucursalActivaId() ?? Sucursal::query()->where('activa', true)->orderBy('nombre')->value('id');
        $this->cycloneSucursal = $sucursal === null ? '' : (string) $sucursal;
        $this->cycloneClave = (string) Str::uuid();
    }

    public function cancelarAgregarCyclone(): void
    {
        $this->agregandoCycloneId = null;
        $this->resetValidation(['cyclonePrecio', 'cycloneStock', 'cycloneSucursal']);
    }

    public function agregarProductoCyclone(AgregarProductoExterno $accion): void
    {
        if ($this->agregandoCycloneId === null) {
            return;
        }

        $this->resetValidation(['cyclonePrecio', 'cycloneStock', 'cycloneSucursal']);

        try {
            $producto = $accion->agregarConPrecioYStock($this->actor(), $this->agregandoCycloneId, $this->cyclonePrecio,
                $this->cycloneStock, $this->cycloneSucursal === '' ? null : $this->cycloneSucursal, $this->cycloneClave);
        } catch (ValidationException $e) {
            // Los errores del dominio se muestran en los campos del formulario.
            $campos = ['precio' => 'cyclonePrecio', 'stock_inicial' => 'cycloneStock', 'stock_sucursal_id' => 'cycloneSucursal',
                'stock_lote' => 'cycloneStock', 'precio_consumidor' => 'cyclonePrecio', 'catalogo_externo' => 'cyclonePrecio'];
            $mensajes = [];

            foreach ($e->errors() as $clave => $lista) {
                $mensajes[$campos[$clave] ?? 'cycloneStock'] = $lista;
            }

            throw ValidationException::withMessages($mensajes);
        }

        $stock = Decimal::normalizar(trim($this->cycloneStock), Decimal::ESCALA_CANTIDAD) ?? '0';
        $this->agregandoCycloneId = null;
        $this->avisar(Decimal::comparar($stock, '0') > 0
            ? __(':producto agregado a tu catálogo a :precio, con stock inicial de :cantidad.', ['producto' => $producto->nombre,
                'precio' => Decimal::bs((string) $producto->precio_consumidor), 'cantidad' => Decimal::formatear($stock)])
            : __(':producto agregado a tu catálogo a :precio, sin stock por ahora.', ['producto' => $producto->nombre,
                'precio' => Decimal::bs((string) $producto->precio_consumidor)]));
    }

    /** Hasta cuántos productos se agregan juntos con precio y stock (la ventana los lista todos). */
    private const MAX_MARCADOS_CYCLONE = 50;

    /**
     * «Agregar marcados» abre la misma ventana que «Agregar», con una fila por producto: precio de venta y stock
     * inicial, los dos obligatorios. Los que ya están en el catálogo de la empresa no se repiten.
     */
    public function agregarMarcados(): void
    {
        $actor = $this->actor();
        abort_unless($actor->tienePermiso(Permiso::ProductosGestionar), 403);

        $ids = array_values(array_unique(array_map('intval', $this->seleccionadosCyclone)));

        if ($ids === []) {
            return;
        }

        if (count($ids) > self::MAX_MARCADOS_CYCLONE) {
            $this->avisar(__('Marca hasta :max productos por vez.', ['max' => self::MAX_MARCADOS_CYCLONE]));

            return;
        }

        $empresaId = (int) $actor->empresa_id;
        $externos = CatalogoExternoProducto::query()->where('disponible', true)->whereIn('id', $ids)->orderBy('nombre_limpio')->get();
        // Producto local de cada uno (activo = ya está en el catálogo; inactivo = se dejó de vender y se reactiva).
        $locales = DB::table('producto_vinculos_externos')
            ->join('productos as p', fn ($j) => $j->on('p.id', '=', 'producto_vinculos_externos.producto_id')->on('p.empresa_id', '=', 'producto_vinculos_externos.empresa_id'))
            ->where('producto_vinculos_externos.empresa_id', $empresaId)
            ->whereIn('producto_vinculos_externos.externo_id', $externos->pluck('externo_id')->all())
            ->whereIn('producto_vinculos_externos.proveedor_externo_id', $externos->pluck('proveedor_externo_id')->unique()->all())
            ->get(['producto_vinculos_externos.externo_id', 'p.activo', 'p.precio_consumidor'])
            ->keyBy('externo_id');

        $this->marcadosCyclone = $this->marcadosPrecio = $this->marcadosStock = [];
        $yaEstan = 0;

        foreach ($externos as $externo) {
            $local = $locales->get($externo->externo_id);

            if ($local !== null && (bool) $local->activo) {
                $yaEstan++;

                continue;
            }

            $precio = $local === null ? null : (string) $local->precio_consumidor;
            $this->marcadosCyclone[$externo->id] = ['nombre' => $externo->nombre_completo, 'medida' => $externo->tipo_venta === 'medida', 'clave' => (string) Str::uuid()];
            $this->marcadosPrecio[$externo->id] = $precio !== null && Decimal::comparar($precio, '0', 2) > 0 ? $precio : '';
            $this->marcadosStock[$externo->id] = '';
        }

        if ($this->marcadosCyclone === []) {
            $this->avisar($yaEstan > 0 ? __('Los productos marcados ya están en tu catálogo.') : __('Esos productos ya no están disponibles en el catálogo de Cyclone.'));

            return;
        }

        $this->resetValidation();
        $sucursal = $actor->sucursalActivaId() ?? Sucursal::query()->where('activa', true)->orderBy('nombre')->value('id');
        $this->cycloneSucursal = $sucursal === null ? '' : (string) $sucursal;
    }

    public function cancelarAgregarMarcados(): void
    {
        $this->marcadosCyclone = $this->marcadosPrecio = $this->marcadosStock = [];
        $this->resetValidation();
    }

    /**
     * Agrega todos los marcados con su precio y stock inicial en una sola transacción: o entran todos o ninguno.
     * Cada producto usa la misma acción que «Agregar» (permiso, precio con auditoría, entrada «Inventario inicial»
     * idempotente por su clave), así un doble clic no repite el stock.
     */
    public function confirmarAgregarMarcados(AgregarProductoExterno $accion): void
    {
        if ($this->marcadosCyclone === []) {
            return;
        }

        $this->resetValidation();
        $errores = [];

        // Primero se revisan todas las filas, para mostrar todos los errores juntos.
        foreach (array_keys($this->marcadosCyclone) as $id) {
            $precio = trim((string) ($this->marcadosPrecio[$id] ?? ''));
            $stock = trim((string) ($this->marcadosStock[$id] ?? ''));

            if (AsignarPreciosIniciales::precio($precio) === null) {
                $errores["marcadosPrecio.{$id}"] = $precio === '' ? __('Escribe el precio.') : __('Mayor a 0, hasta 2 decimales.');
            }

            $cantidad = $stock === '' ? null : Decimal::normalizar($stock, Decimal::ESCALA_CANTIDAD);

            if ($stock === '') {
                $errores["marcadosStock.{$id}"] = __('Escribe el stock (0 si no tienes).');
            } elseif ($cantidad === null || Decimal::comparar($cantidad, '0') < 0) {
                $errores["marcadosStock.{$id}"] = __('Debe ser 0 o más.');
            }
        }

        if ($errores !== []) {
            throw ValidationException::withMessages($errores);
        }

        $actor = $this->actor();
        $sucursal = $this->cycloneSucursal === '' ? null : $this->cycloneSucursal;

        DB::transaction(function () use ($accion, $actor, $sucursal): void {
            foreach ($this->marcadosCyclone as $id => $marcado) {
                try {
                    $accion->agregarConPrecioYStock($actor, (int) $id, (string) $this->marcadosPrecio[$id], (string) $this->marcadosStock[$id], $sucursal, $marcado['clave']);
                } catch (ValidationException $e) {
                    // El error del dominio se muestra en la fila de ese producto (o en la sucursal); no queda nada a medias.
                    $mensajes = [];

                    foreach ($e->errors() as $clave => $lista) {
                        $campo = match ($clave) {
                            'stock_sucursal_id' => 'cycloneSucursal',
                            'stock_inicial', 'stock_lote' => "marcadosStock.{$id}",
                            default => "marcadosPrecio.{$id}",
                        };
                        $mensajes[$campo] = $lista;
                    }

                    throw ValidationException::withMessages($mensajes);
                }
            }
        });

        $total = count($this->marcadosCyclone);
        $this->cancelarAgregarMarcados();
        $this->desmarcarCyclone();
        $this->avisar(trans_choice(':count producto agregado a tu catálogo, con su precio y stock inicial.|:count productos agregados a tu catálogo, con su precio y stock inicial.', $total));
    }

    public function solicitarDejarVender(int $catalogoExternoId, SincronizarEmpresa $sincronizador): void
    {
        $actor = $this->actor();
        abort_unless($actor->tienePermiso(Permiso::ProductosGestionar), 403);

        $ext = CatalogoExternoProducto::query()->findOrFail($catalogoExternoId);
        $proveedor = ProveedorExterno::query()->where('codigo', 'cyclone')->firstOrFail();

        $detalles = $sincronizador->obtenerDetalleStock($actor->empresa, $proveedor, [$ext->externo_id]);

        if (! empty($detalles)) {
            $this->confirmandoDejarVenderId = $catalogoExternoId;
            $this->alertaStockIndividual = $detalles[0];
        } else {
            $sincronizador->dejarDeVender($actor->empresa, $proveedor, [$ext->externo_id], $actor);
            $this->avisar(__('Producto retirado de tu catálogo.'));
        }
    }

    public function cancelarDejarVender(): void
    {
        $this->confirmandoDejarVenderId = null;
        $this->alertaStockIndividual = null;
    }

    public function confirmarDejarVender(SincronizarEmpresa $sincronizador): void
    {
        $actor = $this->actor();
        abort_unless($actor->tienePermiso(Permiso::ProductosGestionar), 403);

        if ($this->confirmandoDejarVenderId === null) {
            return;
        }

        $ext = CatalogoExternoProducto::query()->findOrFail($this->confirmandoDejarVenderId);
        $proveedor = ProveedorExterno::query()->where('codigo', 'cyclone')->firstOrFail();

        $sincronizador->dejarDeVender($actor->empresa, $proveedor, [$ext->externo_id], $actor);

        $this->confirmandoDejarVenderId = null;
        $this->alertaStockIndividual = null;
        $this->avisar(__('Producto retirado de la venta activa. Sus existencias e historial se conservaron.'));
    }

    public function solicitarDejarVenderMarcados(SincronizarEmpresa $sincronizador): void
    {
        $actor = $this->actor();
        abort_unless($actor->tienePermiso(Permiso::ProductosGestionar), 403);

        if (empty($this->seleccionadosCyclone)) {
            return;
        }

        $externoIds = CatalogoExternoProducto::query()
            ->whereIn('id', $this->seleccionadosCyclone)
            ->pluck('externo_id')
            ->all();

        if (empty($externoIds)) {
            return;
        }

        $proveedor = ProveedorExterno::query()->where('codigo', 'cyclone')->firstOrFail();
        $detalles = $sincronizador->obtenerDetalleStock($actor->empresa, $proveedor, $externoIds);

        if (! empty($detalles)) {
            $this->confirmandoDejarVenderBulk = true;
            $this->alertaStockBulk = $detalles;
        } else {
            $res = $sincronizador->dejarDeVender($actor->empresa, $proveedor, $externoIds, $actor);
            $this->desmarcarCyclone();
            $this->avisar(__(':total productos retirados de tu catálogo.', ['total' => $res['total']]));
        }
    }

    public function cancelarDejarVenderBulk(): void
    {
        $this->confirmandoDejarVenderBulk = false;
        $this->alertaStockBulk = [];
    }

    public function confirmarDejarVenderBulk(SincronizarEmpresa $sincronizador): void
    {
        $actor = $this->actor();
        abort_unless($actor->tienePermiso(Permiso::ProductosGestionar), 403);

        if (empty($this->seleccionadosCyclone)) {
            return;
        }

        $externoIds = CatalogoExternoProducto::query()
            ->whereIn('id', $this->seleccionadosCyclone)
            ->pluck('externo_id')
            ->all();

        if (empty($externoIds)) {
            return;
        }

        $proveedor = ProveedorExterno::query()->where('codigo', 'cyclone')->firstOrFail();
        $res = $sincronizador->dejarDeVender($actor->empresa, $proveedor, $externoIds, $actor);

        $this->confirmandoDejarVenderBulk = false;
        $this->alertaStockBulk = [];
        $this->desmarcarCyclone();

        $this->avisar(__(':total productos retirados de tu catálogo (:desactivados con inventario conservado, :eliminados eliminados).', [
            'total' => $res['total'],
            'desactivados' => $res['desactivados'],
            'eliminados' => $res['eliminados'],
        ]));
    }

    public function sincronizarCyclone(SincronizarEmpresa $sincronizador): void
    {
        $actor = $this->actor();
        abort_unless($actor->tienePermiso(Permiso::ProductosGestionar), 403);

        $proveedor = ProveedorExterno::query()->where('codigo', 'cyclone')->firstOrFail();
        $res = $sincronizador->ejecutar($actor->empresa, $proveedor, $actor, soloActualizarVinculados: true);

        $this->avisar(__('Sincronización con Cyclone: :creados nuevos, :act actualizados, :sin sin cambios.', [
            'creados' => $res['creados'],
            'act' => $res['actualizados'],
            'sin' => $res['sin_cambios'],
        ]));
    }

    public function render(): View
    {
        $actor = $this->actor();
        $empresaId = (int) $actor->empresa_id;
        $empresaSiat = (bool) $actor->empresa?->siat_habilitado;
        $sucursal = ListadoProductos::sucursalParaVista($actor, $this->sucursal);
        $categoriaId = ctype_digit($this->categoria) ? (int) $this->categoria : null;

        $unidadesSin = collect();
        if ($empresaSiat) {
            $unidadesSin = CatalogoEmpresa::opciones($empresaId, Catalogo::UnidadesMedida);
            if ($unidadesSin->isEmpty()) {
                $unidadesSin = SiatCatalogo::withoutGlobalScopes()
                    ->where('catalogo', Catalogo::UnidadesMedida->name)
                    ->orderByRaw('CAST(codigo AS UNSIGNED)')
                    ->get(['id', 'codigo', 'descripcion']);
            }
        }

        $esRevendedoraCyclone = EmpresaProveedorExterno::query()
            ->where('empresa_id', $empresaId)
            ->where('activo', true)
            ->whereHas('proveedor', fn ($q) => $q->where('codigo', 'cyclone'))
            ->exists();

        if ($this->pestana === 'cyclone' && ! $esRevendedoraCyclone) {
            $this->pestana = 'productos';
        }

        $productosCyclone = collect();
        $lineasCyclone = collect();

        if ($esRevendedoraCyclone) {
            $proveedorCyclone = ProveedorExterno::query()->where('codigo', 'cyclone')->first();
            if ($proveedorCyclone) {
                $lineasCyclone = CatalogoExternoProducto::query()
                    ->where('proveedor_externo_id', $proveedorCyclone->id)
                    ->whereNotNull('linea_nombre')
                    ->where('linea_nombre', '!=', '')
                    ->distinct()
                    ->orderBy('linea_nombre')
                    ->pluck('linea_nombre');

                if ($this->pestana === 'cyclone') {
                    $queryCyclone = CatalogoExternoProducto::query()
                        ->where('catalogo_externo_productos.proveedor_externo_id', $proveedorCyclone->id)
                        ->where('catalogo_externo_productos.disponible', true)
                        ->leftJoin('producto_vinculos_externos as pve', function ($join) use ($empresaId, $proveedorCyclone): void {
                            $join->on('pve.externo_id', '=', 'catalogo_externo_productos.externo_id')
                                ->where('pve.empresa_id', '=', $empresaId)
                                ->where('pve.proveedor_externo_id', '=', $proveedorCyclone->id);
                        })
                        ->leftJoin('productos as p', function ($join) use ($empresaId): void {
                            $join->on('p.id', '=', 'pve.producto_id')
                                ->where('p.empresa_id', '=', $empresaId);
                        })
                        ->select('catalogo_externo_productos.*')
                        ->selectRaw('p.id as local_producto_id')
                        ->selectRaw('CASE WHEN p.id IS NOT NULL AND p.activo = 1 THEN 1 ELSE 0 END as en_catalogo');

                    if (filled($this->buscarCyclone)) {
                        $t = trim($this->buscarCyclone);
                        $patron = '%'.addcslashes($t, '\\%_').'%';
                        $queryCyclone->where(function ($q) use ($patron): void {
                            $q->where('catalogo_externo_productos.nombre_limpio', 'like', $patron)
                                ->orWhere('catalogo_externo_productos.codigo', 'like', $patron)
                                ->orWhere('catalogo_externo_productos.descripcion', 'like', $patron)
                                ->orWhere('catalogo_externo_productos.linea_nombre', 'like', $patron);
                        });
                    }

                    if (filled($this->lineaCyclone)) {
                        $queryCyclone->where('catalogo_externo_productos.linea_nombre', $this->lineaCyclone);
                    }

                    if ($this->estadoCyclone === 'en_catalogo') {
                        $queryCyclone->whereNotNull('p.id')->where('p.activo', true);
                    } elseif ($this->estadoCyclone === 'disponibles') {
                        $queryCyclone->where(fn ($q) => $q->whereNull('p.id')->orWhere('p.activo', false));
                    }

                    $productosCyclone = $queryCyclone->orderBy('catalogo_externo_productos.nombre_limpio')
                        ->paginate(25, ['*'], 'cyclonePage');
                }
            }
        }

        $filtroStockValido = in_array($this->filtroStock, ListadoProductos::FILTROS_STOCK, true) ? $this->filtroStock : null;
        $sinPrecio = $this->precio === 'sin_precio';
        // Tallas y colores § 5: con la capacidad, cada modelo es una entrada con sus combinaciones; sin ella, la lista
        // plana de siempre (las variantes se ven como productos sueltos con su nombre completo).
        $agrupado = Gate::allows('capacidad', Capacidad::Variantes);
        $sueltos = collect();
        $variantes = collect();
        $modelos = collect();
        $resumenModelos = [];

        if ($agrupado) {
            $productos = ListadoProductos::entradas($empresaId, $sucursal?->id, $this->buscar, $categoriaId, $filtroStockValido,
                in_array($this->tipo, ListadoProductos::TIPOS, true) ? $this->tipo : null, marca: $this->marca, sinPrecio: $sinPrecio, servicios: false);
            $entradas = collect($productos->items());
            $sueltoIds = array_values($entradas->where('tipo', 'producto')->pluck('entrada_id')->map(fn ($id): int => (int) $id)->all());
            $modeloIds = array_values($entradas->where('tipo', 'modelo')->pluck('entrada_id')->map(fn ($id): int => (int) $id)->all());
            // Una consulta para los sueltos de la página, una para las combinaciones que cumplen los filtros (en el orden
            // de sus tallas y colores), una para los modelos y una para sus totales.
            $sueltos = $sueltoIds === [] ? collect() : ListadoProductos::consulta($empresaId, $sucursal?->id)
                ->whereIn('productos.id', $sueltoIds)->get()->keyBy('id');
            $variantes = $modeloIds === [] ? collect() : ListadoProductos::consulta($empresaId, $sucursal?->id, $this->buscar, $categoriaId, $filtroStockValido, 'modelos', $this->marca, sinPrecio: $sinPrecio)
                ->whereIn('productos.modelo_id', $modeloIds)
                ->leftJoin('tallas as tv', fn (JoinClause $j) => $j->on('tv.id', '=', 'productos.talla_id')->on('tv.empresa_id', '=', 'productos.empresa_id'))
                ->leftJoin('colores as cv', fn (JoinClause $j) => $j->on('cv.id', '=', 'productos.color_id')->on('cv.empresa_id', '=', 'productos.empresa_id'))
                ->reorder()->orderByDesc('productos.activo')->orderByRaw('COALESCE(tv.orden, 0)')->orderBy('tv.id')->orderBy('cv.nombre')
                ->get()->groupBy('modelo_id');
            $modelos = $modeloIds === [] ? collect() : Modelo::query()->with(['categoria:id,nombre', 'unidad:id,abreviatura'])
                ->whereIn('id', $modeloIds)->get()->keyBy('id');
            $resumenModelos = ListadoProductos::resumenModelos($empresaId, $sucursal?->id, $modeloIds);
            $idsPagina = array_merge($sueltoIds, array_values($variantes->flatten(1)->map(fn (Producto $p): int => $p->id)->all()));
        } else {
            // Servicios § 2: los servicios se listan en su propia pantalla.
            $productos = ListadoProductos::consulta($empresaId, $sucursal?->id, $this->buscar, $categoriaId, $filtroStockValido, marca: $this->marca, sinPrecio: $sinPrecio, servicios: false)->paginate(25);
            $idsPagina = array_values(array_map(fn (Producto $p): int => $p->id, $productos->items()));
        }

        // Despachos § 5.4: unidades vendidas Por despachar que siguen en el almacén (una consulta, solo esta página).
        $reservados = $sucursal !== null && $idsPagina !== [] && Gate::allows('capacidad', Capacidad::Despachos)
            ? (ReservadoPorDespachar::cantidades($empresaId, $sucursal->id, $idsPagina)[$sucursal->id] ?? [])
            : [];

        // Lotes § 9.2: cuántos productos con stock aún no se llevan por lote (con el filtro de categoría).
        $sinLote = $actor->tienePermiso(Permiso::ProductosGestionar) && Gate::allows('capacidad', Capacidad::LotesVencimientos)
            ? app(MarcarProductosConLote::class)->pendientes($empresaId, $categoriaId) : 0;

        return view('livewire.catalogo.productos', [
            'productos' => $productos,
            'agrupado' => $agrupado,
            'conVariantes' => $agrupado && $actor->tienePermiso(Permiso::ProductosGestionar),
            'sueltos' => $sueltos,
            'variantes' => $variantes,
            'modelos' => $modelos,
            'resumenModelos' => $resumenModelos,
            'sinLote' => $sinLote,
            'categoriaFiltro' => $categoriaId === null ? null : Categoria::query()->whereKey($categoriaId)->value('nombre'),
            'reservados' => $reservados,
            'sucursalVista' => $sucursal,
            'corrigeStock' => $sucursal !== null && $actor->can('create', OperacionInventario::class),
            'correccion' => $this->correccionAbierta(),
            'sucursales' => $actor->veTodasLasSucursales() ? Sucursal::query()->where('activa', true)->orderBy('nombre')->get(['id', 'nombre']) : collect(),
            'categorias' => Categoria::query()->withCount('productos')->orderBy('nombre')->get(),
            // Marcas usadas en la empresa (scope; índice empresa_id, marca) para el filtro.
            'marcas' => Producto::query()->whereNotNull('marca')->distinct()->orderBy('marca')->limit(300)->pluck('marca'),
            'unidades' => UnidadMedida::query()->orderBy('nombre')->get(),
            'totalProductos' => Producto::query()->where('activo', true)->where('es_servicio', false)->count(),
            'alertas' => $sucursal === null ? 0 : ListadoProductos::contarAlertas($empresaId, $sucursal->id),
            // «administra» = gestiona productos y precios (productos.gestionar); lo usan también las filas parciales.
            'administra' => $actor->tienePermiso(Permiso::ProductosGestionar),
            'eligeSucursal' => $actor->veTodasLasSucursales(),
            'verMovimientos' => $actor->can('viewAny', OperacionInventario::class),
            'empresaSiat' => $empresaSiat,
            'unidadesSin' => $unidadesSin,
            'esRevendedoraCyclone' => $esRevendedoraCyclone,
            'productosCyclone' => $productosCyclone,
            'lineasCyclone' => $lineasCyclone,
        ]);
    }

    private function actor(): User
    {
        /** @var User */
        return Auth::user();
    }
}
