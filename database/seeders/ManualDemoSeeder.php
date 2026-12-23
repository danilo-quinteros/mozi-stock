<?php

namespace Database\Seeders;

use App\Domain\Caja\Actions\AbrirTurnoCaja;
use App\Domain\Caja\Actions\CerrarTurnoCaja;
use App\Domain\Catalogo\Actions\GuardarCategoria;
use App\Domain\Catalogo\Actions\GuardarModelo;
use App\Domain\Catalogo\Actions\GuardarServicio;
use App\Domain\CatalogoExterno\Actions\VincularEmpresaProveedor;
use App\Domain\CatalogoExterno\InterpretePresentacion;
use App\Domain\Compras\Actions\GuardarProveedor;
use App\Domain\Compras\Actions\RegistrarCompra;
use App\Domain\Creditos\Actions\DefinirCondicionesCredito;
use App\Domain\Creditos\Actions\RegistrarAbono;
use App\Domain\Creditos\Actions\RegistrarCuentaCobrar;
use App\Domain\CuentasPagar\Actions\RegistrarObligacion;
use App\Domain\Despachos\Actions\DespacharVenta;
use App\Domain\Egresos\Actions\RegistrarEgreso;
use App\Domain\Identidad\Actions\GuardarUsuarioEmpresa;
use App\Domain\Inventario\Actions\RegistrarAjuste;
use App\Domain\Inventario\Actions\RegistrarTraspaso;
use App\Domain\Produccion\Actions\AprobarOrden;
use App\Domain\Produccion\Actions\EmitirOrden;
use App\Domain\Produccion\Actions\FinalizarOrden;
use App\Domain\Produccion\Actions\GuardarMateriaPrima;
use App\Domain\Produccion\Actions\GuardarReceta;
use App\Domain\Tenancy\Actions\AprovisionarEmpresa;
use App\Domain\Tenancy\Actions\GuardarSucursal;
use App\Domain\Tenancy\CapacidadesEmpresa;
use App\Domain\Ventas\Actions\ConfirmarVenta;
use App\Domain\Ventas\Actions\GuardarCliente;
use App\Domain\Ventas\Actions\GuardarPedido;
use App\Domain\Ventas\Actions\RegistrarDevolucion;
use App\Domain\Ventas\Actions\VenderEnPos;
use App\Enums\Rubro;
use App\Enums\TipoCuenta;
use App\Models\AjusteGlobal;
use App\Models\CatalogoExternoProducto;
use App\Models\CategoriaEgreso;
use App\Models\Cliente;
use App\Models\Color;
use App\Models\Empresa;
use App\Models\GrupoTalla;
use App\Models\Pedido;
use App\Models\Plan;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Models\ProveedorExterno;
use App\Models\Rol;
use App\Models\Sucursal;
use App\Models\TurnoCaja;
use App\Models\UnidadMedida;
use App\Models\User;
use App\Models\Venta;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Datos de demostración del manual de usuario (docs/MANUAL_DE_USUARIO.md): empresas ficticias creadas con las
 * mismas acciones del sistema, para que las capturas muestren pantallas reales. Solo se ejecuta con
 * `php artisan manual:demo` sobre una base dedicada (*_manual) o en las pruebas; nunca en la base de trabajo.
 *
 * Personas, empresas y cifras son inventadas. Las fechas son relativas al día en que se genera.
 */
class ManualDemoSeeder extends Seeder
{
    /** Correos de acceso por empresa (el script de capturas los lee de MANUAL_DEMO_*). */
    public const CORREOS = [
        'tienda' => 'demo-tienda@mozistock.test',
        'vendedor' => 'demo-vendedora@mozistock.test',
        'fabrica' => 'demo-fabrica@mozistock.test',
        'ropa' => 'demo-ropa@mozistock.test',
        'distribuidora' => 'demo-distribuidora@mozistock.test',
        'restaurante' => 'demo-restaurante@mozistock.test',
        'nueva' => 'demo-nueva@mozistock.test',
        'cyclone' => 'demo-cyclone@mozistock.test',
        'servicios' => 'demo-servicios@mozistock.test',
    ];

    /** Contraseña de todos los usuarios demo; el comando la genera en cada ejecución y no se guarda. */
    public string $clave = '';

    private CarbonImmutable $hoy;

    public function run(): void
    {
        $this->clave = $this->clave !== '' ? $this->clave : Str::password(24);
        $zona = (string) config('mozistock.business_timezone', 'America/La_Paz');
        $this->hoy = CarbonImmutable::now($zona)->setTime(10, 0);

        try {
            $plan = $this->plan();
            $this->tienda($plan);
            $this->fabrica($plan);
            $this->ropa($plan);
            $this->distribuidora($plan);
            $this->restaurante($plan);
            // Empresa recién creada, con la guía de configuración por hacer (captura de Primeros pasos).
            $this->empresa('Ferretería El Tornillo', Rubro::General, 'nueva', 'Sergio Choque', $plan, 0, guia: false);
            // Distribuidora nueva vinculada al catálogo central de Cyclone (15 productos reales de demostración).
            $this->distribuidoraCyclone($plan);
            // Taller del rubro «Empresas de servicios» (menú Servicios), para el tema y el video de servicios.
            $this->taller($plan);
            // Agente Mozi en modo demostración: respuestas con datos sintéticos, sin llamar a ningún proveedor de IA.
            $ajustes = AjusteGlobal::actual();
            $ajustes->agente_motor = 'demo';
            $ajustes->save();
        } finally {
            Carbon::setTestNow();
            Auth::forgetUser();
        }
    }

    // ── Empresa principal: tienda con dos sucursales y operaciones de las últimas semanas ────────────────

    private function tienda(Plan $plan): void
    {
        [$empresa, $admin] = $this->empresa('Minimarket Los Andes', Rubro::General, 'tienda', 'Laura Méndez', $plan, 30);
        $matriz = $this->matriz($empresa);

        $this->en(-30, '08:00', function () use ($empresa, $admin, $matriz): void {
            $norte = app(GuardarSucursal::class)->crear($admin, ['nombre' => 'Sucursal Norte', 'codigo' => 'NOR', 'direccion' => 'Av. Banzer, 4.º anillo', 'telefono' => '33445566']);
            $this->norte = $norte;

            $categorias = [];
            foreach (['Abarrotes', 'Bebidas', 'Lácteos', 'Limpieza', 'Snacks'] as $nombre) {
                $categorias[$nombre] = app(GuardarCategoria::class)->crear($admin, $nombre)->id;
            }

            $catalogo = [
                ['Arroz Grano de Oro 1 kg', 'Abarrotes', 'ABA-001', '7771234500011', '12.00', '11.00', '10.00', '20', 'Grano de Oro'],
                ['Aceite Fino 900 ml', 'Abarrotes', 'ABA-002', '7771234500028', '20.00', '18.50', '17.00', '12', 'Fino'],
                ['Azúcar Guabirá 1 kg', 'Abarrotes', 'ABA-003', '7771234500035', '8.50', '8.00', '7.50', '15', 'Guabirá'],
                ['Fideo Lazzaroni 400 g', 'Abarrotes', 'ABA-004', '7771234500042', '6.00', '5.50', '5.00', '15', 'Lazzaroni'],
                ['Coca-Cola 2 L', 'Bebidas', 'BEB-001', '7771234500059', '15.00', '14.00', '13.00', '24', 'Coca-Cola'],
                ['Agua Vital 2 L', 'Bebidas', 'BEB-002', '7771234500066', '8.00', '7.50', '7.00', '24', 'Vital'],
                ['Jugo Del Valle 1 L', 'Bebidas', 'BEB-003', '7771234500073', '11.00', '10.00', '9.50', '10', 'Del Valle'],
                ['Leche PIL 1 L', 'Lácteos', 'LAC-001', '7771234500080', '7.00', '6.50', '6.00', '30', 'PIL'],
                ['Yogurt PIL frutilla 1 L', 'Lácteos', 'LAC-002', '7771234500097', '13.00', '12.00', '11.00', '10', 'PIL'],
                ['Detergente Omo 1 kg', 'Limpieza', 'LIM-001', '7771234500103', '28.00', '26.00', '24.00', '8', 'Omo'],
                ['Lavandina Sapolio 1 L', 'Limpieza', 'LIM-002', '7771234500110', '9.00', '8.50', '8.00', '10', 'Sapolio'],
                ['Papas fritas Pringles 124 g', 'Snacks', 'SNA-001', '7771234500127', '25.00', '23.00', '21.00', '6', 'Pringles'],
            ];
            $unidad = $this->unidad($empresa, 'Unidad');

            foreach ($catalogo as [$nombre, $categoria, $sku, $barras, $consumidor, $minorista, $mayorista, $minimo, $marca]) {
                $producto = new Producto;
                $producto->forceFill([
                    'clase' => 'venta', 'categoria_id' => $categorias[$categoria], 'unidad_medida_id' => $unidad, 'tipo_venta' => 'unidad',
                    'sku' => $sku, 'codigo_barras' => $barras, 'nombre' => $nombre, 'marca' => $marca,
                    'precio_consumidor' => $consumidor, 'precio_minorista' => $minorista, 'precio_mayorista' => $mayorista,
                    'stock_minimo' => $minimo, 'activo' => true, 'controla_stock' => true,
                ])->save();
                $this->productos[$sku] = $producto;
            }

            // Inventario inicial: casi todo con buen stock; algunos quedan bajo el mínimo para las alertas.
            $cantidades = ['ABA-001' => '160', 'ABA-002' => '140', 'ABA-003' => '140', 'ABA-004' => '180', 'BEB-001' => '192', 'BEB-002' => '144',
                'BEB-003' => '14', 'LAC-001' => '240', 'LAC-002' => '18', 'LIM-001' => '80', 'LIM-002' => '12', 'SNA-001' => '24'];
            $this->entrada($admin, $matriz, $cantidades, 'Inventario inicial al empezar con MoziStock');
            $this->entrada($admin, $norte, array_map(fn (string $c): string => (string) intdiv((int) $c, 2), $cantidades), 'Inventario inicial al empezar con MoziStock');

            foreach ([
                ['Carlos Mendoza', '4455667', '70011223', 'carlos.mendoza@correo.test'],
                ['María Fernanda Quispe', '6789012', '76543210', null],
                ['Lucía Vargas', '5566778', '71234567', 'lucia.vargas@correo.test'],
                ['Restaurante El Fogón', '1023456027', '33221100', 'compras@elfogon.test'],
                ['Jorge Antelo', '3344556', '72345678', null],
                ['Tienda Doña Rosa', '7788990', '73456789', null],
            ] as [$nombre, $documento, $telefono, $correo]) {
                $this->clientes[$nombre] = app(GuardarCliente::class)->crear($admin, ['nombre' => $nombre, 'documento' => $documento, 'telefono' => $telefono, 'correo' => $correo]);
            }

            foreach ([
                ['Distribuidora Oriente SRL', '1028374019', 'Santa Cruz', '33112233'],
                ['Embotelladora del Sur', '1092837465', 'Cochabamba', '44556677'],
                ['Química Andina', '1011223344', 'La Paz', '22334455'],
                ['Cooperativa Eléctrica', '1000222333', 'Santa Cruz', '33000000'],
            ] as [$nombre, $documento, $ciudad, $telefono]) {
                $this->proveedores[$nombre] = app(GuardarProveedor::class)->crear($admin, ['nombre' => $nombre, 'documento' => $documento, 'ciudad' => $ciudad, 'telefono' => $telefono]);
            }
        });
        $norte = $this->norte;
        $p = $this->productos;

        // Usuarios: una vendedora en la Casa Matriz y un encargado en la Norte.
        $vendedora = $this->en(-29, '09:00', fn (): User => app(GuardarUsuarioEmpresa::class)->crear($admin, [
            'name' => 'Ana Rojas', 'email' => self::CORREOS['vendedor'], 'tipo' => TipoCuenta::Usuario, 'rol_id' => $this->rol($empresa, Rol::PLANTILLA_VENDEDOR),
            'sucursal_id' => $matriz->id, 'caja_id' => $matriz->cajaPrincipal()?->id, 'password' => $this->clave, 'activo' => true,
        ]));
        $encargado = $this->en(-29, '09:05', fn (): User => app(GuardarUsuarioEmpresa::class)->crear($admin, [
            'name' => 'Beto Paz', 'email' => 'demo-encargado@mozistock.test', 'tipo' => TipoCuenta::Usuario, 'rol_id' => $this->rol($empresa, Rol::PLANTILLA_ENCARGADO),
            'sucursal_id' => $norte->id, 'caja_id' => $norte->cajaPrincipal()?->id, 'password' => $this->clave, 'activo' => true,
        ]));

        // Compras: contado, a crédito y con pago parcial.
        $this->en(-20, '09:30', fn () => $this->compra($admin, $matriz, 'Distribuidora Oriente SRL', 'Factura 1548', [
            'ABA-001' => ['40', '8.50'], 'ABA-002' => ['24', '15.00'], 'ABA-003' => ['30', '6.20'],
        ], ['condicion' => 'contado']));
        $this->en(-12, '11:00', fn () => $this->compra($admin, $matriz, 'Embotelladora del Sur', 'Factura 20931', [
            'BEB-001' => ['48', '11.00'], 'BEB-002' => ['48', '5.50'], 'BEB-003' => ['24', '8.00'],
        ], ['condicion' => 'credito', 'vencimiento' => $this->dia(15)]));
        $this->en(-6, '15:00', fn () => $this->compra($admin, $norte, 'Química Andina', 'Factura 877', [
            'LIM-001' => ['20', '19.00'], 'LIM-002' => ['24', '6.00'],
        ], ['condicion' => 'parcial', 'pagado' => '300', 'vencimiento' => $this->dia(10)]));

        // Egresos y cuentas manuales.
        $this->en(-25, '10:00', fn () => $this->egreso($admin, $matriz, 'Alquiler', 'Alquiler del local de la Casa Matriz', '2500', ['condicion' => 'pagado', 'metodo' => 'electronico']));
        $this->en(-8, '10:00', fn () => $this->egreso($admin, $matriz, 'Servicios básicos', 'Luz del mes', '420', ['condicion' => 'pendiente', 'vencimiento' => $this->dia(7), 'proveedor_id' => $this->proveedores['Cooperativa Eléctrica']->id]));
        $this->en(-2, '17:00', fn () => $this->egreso($admin, $norte, 'Servicios básicos', 'Internet de la Sucursal Norte', '150', ['condicion' => 'pagado', 'metodo' => 'efectivo']));
        $this->en(-15, '09:00', fn () => app(RegistrarCuentaCobrar::class)->ejecutar($admin, [
            'cliente_id' => $this->clientes['Lucía Vargas']->id, 'sucursal_id' => $matriz->id, 'concepto' => 'Saldo anterior a MoziStock',
            'fecha' => $this->dia(-40), 'vencimiento' => $this->dia(-5), 'importe' => '120', 'nota' => null, 'clave' => (string) Str::uuid(),
        ]));
        $this->en(-10, '09:00', fn () => app(RegistrarObligacion::class)->ejecutar($admin, [
            'proveedor_id' => $this->proveedores['Distribuidora Oriente SRL']->id, 'sucursal_id' => $matriz->id,
            'concepto' => 'Saldo pendiente con proveedor antes de MoziStock', 'fecha' => $this->dia(-45), 'vencimiento' => $this->dia(20),
            'importe' => '1500', 'pagado' => '500', 'nota' => null, 'clave' => (string) Str::uuid(),
        ]));

        // Ventas al contado de las últimas dos semanas en las dos sucursales.
        // Solo productos con buen stock: los que empiezan bajo el mínimo quedan así para las alertas del inicio.
        $ciclo = ['ABA-001', 'ABA-002', 'ABA-003', 'ABA-004', 'BEB-001', 'BEB-002', 'LAC-001', 'LIM-001'];
        for ($dia = -14; $dia <= -1; $dia++) {
            foreach ([$matriz, $norte] as $i => $sucursal) {
                $ventasDelDia = 2 + (abs($dia) + $i) % 3;
                for ($n = 0; $n < $ventasDelDia; $n++) {
                    $sku = $ciclo[(abs($dia) * 3 + $n * 5 + $i) % count($ciclo)];
                    $otro = $ciclo[(abs($dia) * 7 + $n * 2 + $i + 3) % count($ciclo)];
                    $hora = sprintf('%02d:%02d', 9 + $n * 2, (abs($dia) * 7) % 60);
                    $metodo = ($n + abs($dia)) % 3 === 0 ? 'electronico' : 'efectivo';
                    $this->en($dia, $hora, fn () => $this->venta($admin, $sucursal, [[$sku, (string) (1 + $n % 3)], [$otro, '1']], ['metodo' => $metodo]));
                }
            }
        }

        // Crédito del ejemplo del manual: Bs 200 con Bs 50 iniciales; abona Bs 30 y luego Bs 120.
        $carlos = $this->clientes['Carlos Mendoza'];
        $credito = $this->en(-3, '09:15', fn (): Venta => $this->venta($admin, $matriz, [['ABA-002', '10']], ['metodo' => 'efectivo', 'en_cuotas' => true, 'cuota_inicial' => '50'], $carlos));
        $this->en(-2, '16:40', fn () => $this->abono($admin, $credito, '30', 'efectivo'));
        $this->en(-1, '11:20', fn () => $this->abono($admin, $credito, '120', 'electronico'));

        // Crédito con plan de cuotas y saldo pendiente (para el historial de pagos).
        $maria = $this->clientes['María Fernanda Quispe'];
        $cuotas = $this->en(-6, '12:00', function () use ($admin, $matriz, $maria): Venta {
            $venta = $this->venta($admin, $matriz, [['LIM-001', '5'], ['ABA-001', '10'], ['BEB-001', '12']], ['metodo' => 'mixto', 'en_cuotas' => true, 'cuota_inicial' => '100', 'efectivo' => '60', 'electronico' => '40'], $maria);
            $saldo = (float) $venta->saldo_pendiente;
            app(DefinirCondicionesCredito::class)->ejecutar($admin, $venta, ['tipo' => 'cuotas', 'cuotas' => [
                ['vencimiento' => $this->dia(4), 'monto' => number_format($saldo / 2, 2, '.', '')],
                ['vencimiento' => $this->dia(25), 'monto' => number_format($saldo - round($saldo / 2, 2), 2, '.', '')],
            ]]);

            return $venta;
        });
        $this->en(-2, '10:30', fn () => $this->abono($admin, $cuotas, '150', 'efectivo'));
        $this->en(-4, '18:00', fn () => $this->venta($admin, $norte, [['BEB-001', '6'], ['SNA-001', '2']], ['metodo' => 'efectivo', 'en_cuotas' => true, 'cuota_inicial' => '0'], $this->clientes['Restaurante El Fogón']));

        // Devolución de una unidad dañada.
        $devuelta = $this->en(-4, '10:00', fn (): Venta => $this->venta($admin, $matriz, [['LAC-002', '3']], ['metodo' => 'efectivo'], $this->clientes['Jorge Antelo']));
        $this->en(-1, '09:40', fn () => app(RegistrarDevolucion::class)->ejecutar($admin, $devuelta->refresh(), [
            'lineas' => [$devuelta->items()->value('id') => ['cantidad' => '1', 'reingresa' => false]], 'motivo' => 'Envase dañado',
            'metodo' => 'efectivo', 'efectivo' => null, 'electronico' => null, 'externo' => true, 'clave' => (string) Str::uuid(),
        ]));

        // Ajustes y traspasos.
        $this->en(-7, '19:00', fn () => app(RegistrarAjuste::class)->ejecutar($admin, [
            'tipo' => 'salida', 'motivo' => 'producto_danado', 'sucursal_id' => $matriz->id, 'nota' => 'Botellas rotas al descargar',
            'lineas' => [$p['BEB-002']->id => '2'], 'clave' => (string) Str::uuid(),
        ]));
        $this->en(-5, '08:30', fn () => app(RegistrarTraspaso::class)->ejecutar($admin, [
            'sucursal_id' => $matriz->id, 'sucursal_destino_id' => $norte->id, 'nota' => 'Reposición de sucursal',
            'lineas' => [$p['LAC-001']->id => '24', $p['ABA-004']->id => '12'], 'clave' => (string) Str::uuid(),
        ]));

        // Cotizaciones pendientes y una cancelada.
        $this->en(-1, '17:30', fn () => $this->pedido($admin, $matriz, [['BEB-001', '24'], ['BEB-002', '24']], $this->clientes['Tienda Doña Rosa'], 'mayorista', 'Entregar el viernes por la tarde'));
        $this->en(0, '08:45', fn () => $this->pedido($admin, $matriz, [['ABA-001', '5'], ['ABA-003', '5'], ['LAC-001', '12']], $this->clientes['Restaurante El Fogón']));

        // Caja: la vendedora cerró ayer con un faltante y hoy tiene su turno abierto con ventas en el POS.
        $this->en(-1, '08:00', function () use ($vendedora, $matriz): void {
            $turno = $this->abrirTurno($vendedora, $matriz, '100');
            $this->en(-1, '10:15', fn () => $this->pos($vendedora, [['BEB-001', '2'], ['SNA-001', '1']], 'efectivo'));
            $this->en(-1, '13:40', fn () => $this->pos($vendedora, [['LAC-001', '4']], 'electronico'));
            $this->en(-1, '18:10', fn () => $this->pos($vendedora, [['ABA-002', '1'], ['ABA-004', '3']], 'efectivo'));
            $this->en(-1, '19:00', function () use ($vendedora, $turno): void {
                Auth::setUser($vendedora);
                app(CerrarTurnoCaja::class)->ejecutar($vendedora, $turno->fresh(), (string) ((float) $this->esperado($turno) - 5), 'Faltaron Bs 5 de cambio');
            });
        });
        $this->en(0, '08:05', fn () => $this->abrirTurno($vendedora, $matriz, '100'));
        $this->en(0, '08:40', fn () => $this->pos($vendedora, [['LAC-001', '2'], ['ABA-001', '1']], 'efectivo'));
        $this->en(0, '09:10', fn () => $this->pos($vendedora, [['BEB-002', '3']], 'electronico'));
        $this->en(0, '09:35', fn () => $this->pos($vendedora, [['LIM-002', '1'], ['SNA-001', '1']], 'efectivo'));
        $this->en(0, '08:30', fn () => $this->abrirTurno($encargado, $norte, '150'));
        $this->en(0, '09:20', fn () => $this->pos($encargado, [['BEB-001', '1'], ['BEB-003', '2']], 'efectivo'));
    }

    // ── Fábrica: materias primas, receta, órdenes y lotes ─────────────────────────────────────────────────

    private function fabrica(Plan $plan): void
    {
        [$empresa, $admin] = $this->empresa('Laboratorio Limpio', Rubro::Fabrica, 'fabrica', 'Raúl Torrico', $plan, 20);
        $matriz = $this->matriz($empresa);

        $this->en(-20, '08:00', function () use ($empresa, $admin, $matriz): void {
            $litro = $this->unidad($empresa, 'Litro');
            $kg = $this->unidad($empresa, 'Kilogramo');
            $und = $this->unidad($empresa, 'Unidad');
            $proveedor = app(GuardarProveedor::class)->crear($admin, ['nombre' => 'Químicos del Oriente', 'ciudad' => 'Santa Cruz', 'telefono' => '33998877']);
            $suavizante = new Producto;
            $suavizante->forceFill(['clase' => 'venta', 'unidad_medida_id' => $litro, 'tipo_venta' => 'medida', 'sku' => 'SUA-001', 'nombre' => 'Suavizante floral a granel',
                'precio_consumidor' => '12.00', 'stock_minimo' => '50', 'activo' => true, 'controla_stock' => true, 'controla_vencimiento' => true])->save();

            $materia = fn (int $unidad, string $nombre, bool $lote, string $minimo, ?string $maximo): Producto => app(GuardarMateriaPrima::class)->crear($admin, [
                'nombre' => $nombre, 'unidad_medida_id' => $unidad, 'controla_vencimiento' => $lote, 'stock_minimo' => $minimo, 'stock_maximo' => $maximo,
            ]);
            $agua = $materia($litro, 'Agua desmineralizada', false, '200', '1000');
            $fragancia = $materia($kg, 'Fragancia floral', true, '5', '20');
            $base = $materia($kg, 'Base suavizante catiónica', true, '20', '80');
            $botella = $materia($und, 'Botella PET 1 L', false, '100', '500');
            // Presentación que se envasa desde el granel: 1 L de suavizante + 1 botella por unidad.
            $presentacion = new Producto;
            $presentacion->forceFill(['clase' => 'venta', 'unidad_medida_id' => $und, 'tipo_venta' => 'unidad', 'sku' => 'SUA-1L', 'nombre' => 'Suavizante floral 1 L',
                'precio_consumidor' => '18.00', 'stock_minimo' => '24', 'activo' => true, 'controla_stock' => true, 'controla_vencimiento' => true,
                'granel_id' => $suavizante->id, 'granel_por_unidad' => '1'])->save();
            DB::table('presentacion_envases')->insert(['empresa_id' => $empresa->id, 'presentacion_id' => $presentacion->id, 'producto_id' => $botella->id, 'orden' => 1, 'cantidad' => '1']);

            app(GuardarReceta::class)->ejecutar($admin, [
                'producto_id' => $suavizante->id, 'cantidad_base' => '100', 'nota' => 'Mezclar la base con el agua tibia y agregar la fragancia al final.', 'version' => null,
                'lineas' => [
                    ['producto_id' => $agua->id, 'cantidad' => '92'],
                    ['producto_id' => $base->id, 'cantidad' => '6'],
                    ['producto_id' => $fragancia->id, 'cantidad' => '2'],
                ],
            ]);

            app(RegistrarCompra::class)->ejecutar($admin, [
                'sucursal_id' => $matriz->id, 'proveedor_id' => $proveedor->id, 'referencia' => 'Factura 3321', 'metodo' => 'efectivo',
                'efectivo' => null, 'electronico' => null, 'externo' => true, 'clave' => (string) Str::uuid(),
                'lineas' => [
                    ['producto_id' => $agua->id, 'cantidad' => '600', 'costo' => '0.40'],
                    ['producto_id' => $fragancia->id, 'cantidad' => '4', 'costo' => '95', 'lote' => 'FR-2311', 'vencimiento' => $this->hoy->addDays(20)->format('d/m/Y')],
                    ['producto_id' => $fragancia->id, 'cantidad' => '6', 'costo' => '98', 'lote' => 'FR-2402', 'vencimiento' => $this->hoy->addMonths(14)->format('d/m/Y')],
                    ['producto_id' => $base->id, 'cantidad' => '40', 'costo' => '22', 'lote' => 'BS-118', 'vencimiento' => $this->hoy->addMonths(10)->format('d/m/Y')],
                    ['producto_id' => $botella->id, 'cantidad' => '300', 'costo' => '1.20'],
                ],
            ]);
            $this->productos['SUA-001'] = $suavizante;
        });

        $suavizante = $this->productos['SUA-001'];
        // Orden finalizada hoy temprano: así aparece en los reportes de producción del período por defecto (este mes).
        $this->en(0, '07:00', function () use ($admin, $matriz, $suavizante): void {
            $orden = app(EmitirOrden::class)->emitir($admin, ['producto_id' => $suavizante->id, 'sucursal_id' => $matriz->id, 'cantidad' => '200',
                'fecha_programada' => $this->dia(0), 'nota' => 'Pedido del mayorista', 'clave' => (string) Str::uuid()]);
            app(AprobarOrden::class)->ejecutar($admin, $orden);
            $teoricas = $orden->items()->get()->mapWithKeys(fn ($i): array => [$i->producto_id => (string) $i->cantidad_teorica])->all();
            app(FinalizarOrden::class)->ejecutar($admin, $orden->fresh(), ['cantidad_obtenida' => '196', 'consumos' => $teoricas, 'vencimiento' => $this->hoy->addMonths(12)->format('Y-m-d')]);
        });
        $this->en(-1, '09:00', fn () => app(EmitirOrden::class)->emitir($admin, ['producto_id' => $suavizante->id, 'sucursal_id' => $matriz->id, 'cantidad' => '100',
            'fecha_programada' => $this->dia(2), 'nota' => null, 'clave' => (string) Str::uuid()]));
    }

    // ── Tienda de ropa: tallas, colores y un modelo ───────────────────────────────────────────────────────

    private function ropa(Plan $plan): void
    {
        [$empresa, $admin] = $this->empresa('Moda Urbana', Rubro::Ropa, 'ropa', 'Sofía Arce', $plan, 15);
        $matriz = $this->matriz($empresa);

        $this->en(-15, '09:00', function () use ($empresa, $admin, $matriz): void {
            $grupo = GrupoTalla::query()->where('nombre', 'Letras')->firstOrFail();
            $tallas = $grupo->tallas()->where('activa', true)->orderBy('orden')->limit(4)->pluck('id')->all();
            $colores = Color::query()->where('activo', true)->orderBy('id')->limit(3)->pluck('id')->all();
            $categoria = app(GuardarCategoria::class)->crear($admin, 'Poleras')->id;

            $modelo = app(GuardarModelo::class)->crear($admin, [
                'nombre' => 'Polera Básica', 'categoria_id' => $categoria, 'unidad_medida_id' => $this->unidad($empresa, 'Unidad'), 'sku_base' => 'POL001',
                'precio_consumidor' => '79.00', 'precio_minorista' => '72.00', 'precio_mayorista' => '65.00', 'stock_minimo' => '3',
                'grupo_talla_id' => $grupo->id, 'tallas' => $tallas, 'colores' => $colores,
            ]);
            $lineas = [];
            foreach (Producto::query()->where('modelo_id', $modelo->id)->orderBy('id')->get() as $i => $variante) {
                $lineas[$variante->id] = (string) (2 + ($i * 3) % 9);
            }
            $this->entradaIds($admin, $matriz, $lineas, 'Inventario inicial de la temporada');
        });
    }

    // ── Distribuidora: ventas por despachar, despachadas y entregadas ──────────────────────────────────────

    private function distribuidora(Plan $plan): void
    {
        [$empresa, $admin] = $this->empresa('Distribuidora del Valle', Rubro::Distribuidora, 'distribuidora', 'Marco Céspedes', $plan, 12);
        $matriz = $this->matriz($empresa);

        $this->en(-12, '09:00', function () use ($empresa, $admin, $matriz): void {
            $unidad = $this->unidad($empresa, 'Unidad');
            foreach ([['Gaseosa 2 L (pack 6)', 'GAS-006', '78.00'], ['Agua 600 ml (pack 12)', 'AGU-012', '42.00'], ['Galletas surtidas (caja 24)', 'GAL-024', '96.00']] as [$nombre, $sku, $precio]) {
                $producto = new Producto;
                $producto->forceFill(['clase' => 'venta', 'unidad_medida_id' => $unidad, 'tipo_venta' => 'unidad', 'sku' => $sku, 'nombre' => $nombre,
                    'precio_consumidor' => $precio, 'precio_mayorista' => $precio, 'stock_minimo' => '10', 'activo' => true, 'controla_stock' => true])->save();
                $this->productos[$sku] = $producto;
            }
            $this->entrada($admin, $matriz, ['GAS-006' => '200', 'AGU-012' => '150', 'GAL-024' => '80'], 'Inventario inicial');
            foreach (['Abarrotes San Juan', 'Minimarket El Trébol', 'Kiosco La Plaza'] as $nombre) {
                $this->clientes[$nombre] = app(GuardarCliente::class)->crear($admin, ['nombre' => $nombre]);
            }
        });

        $v1 = $this->en(-1, '09:00', fn (): Venta => $this->venta($admin, $matriz, [['GAS-006', '10'], ['AGU-012', '5']], ['metodo' => 'efectivo'], $this->clientes['Abarrotes San Juan']));
        $this->en(-1, '15:00', fn () => app(DespacharVenta::class)->ejecutar($admin, $v1, 'Pedro Gutiérrez (chofer)'));
        $this->en(0, '08:20', fn () => $this->venta($admin, $matriz, [['GAL-024', '4']], ['metodo' => 'electronico'], $this->clientes['Minimarket El Trébol']));
        $this->en(0, '09:10', fn () => $this->venta($admin, $matriz, [['GAS-006', '6'], ['GAL-024', '2']], ['metodo' => 'efectivo', 'en_cuotas' => true, 'cuota_inicial' => '100'], $this->clientes['Kiosco La Plaza']));
    }

    // ── Restaurante: pedidos en cocina ─────────────────────────────────────────────────────────────────────

    private function restaurante(Plan $plan): void
    {
        [$empresa, $admin] = $this->empresa('Café La Esquina', Rubro::Restaurante, 'restaurante', 'Daniela Rivero', $plan, 10);
        $matriz = $this->matriz($empresa);

        $this->en(-10, '09:00', function () use ($empresa): void {
            $unidad = $this->unidad($empresa, 'Unidad');
            foreach ([['Salteña de pollo', 'SAL-001', '9.00'], ['Café americano', 'CAF-001', '12.00'], ['Jugo de naranja', 'JUG-001', '14.00'], ['Sándwich de pollo', 'SAN-001', '22.00']] as [$nombre, $sku, $precio]) {
                $producto = new Producto;
                $producto->forceFill(['clase' => 'venta', 'unidad_medida_id' => $unidad, 'tipo_venta' => 'unidad', 'sku' => $sku, 'nombre' => $nombre,
                    'precio_consumidor' => $precio, 'stock_minimo' => '0', 'activo' => true, 'controla_stock' => false])->save();
                $this->productos[$sku] = $producto;
            }
        });

        $this->en(0, '09:25', fn () => $this->venta($admin, $matriz, [['CAF-001', '2'], ['SAL-001', '2']], ['metodo' => 'efectivo'], null, 'Mesa 4'));
        $this->en(0, '09:40', fn () => $this->venta($admin, $matriz, [['SAN-001', '1'], ['JUG-001', '1']], ['metodo' => 'electronico'], null, 'Juan, para llevar'));
        $this->en(0, '09:52', fn () => $this->venta($admin, $matriz, [['CAF-001', '1']], ['metodo' => 'efectivo'], null, 'Mesa 2'));
    }

    // ── Taller mecánico: empresa de servicios (sin stock) ──────────────────────────────────────────────────

    private function taller(Plan $plan): void
    {
        [, $admin] = $this->empresa('Taller Mecánico El Pistón', Rubro::Servicios, 'servicios', 'Rodrigo Vargas', $plan, 6);

        $this->en(-6, '09:00', function () use ($admin): void {
            foreach ([['Cambio de aceite (mano de obra)', '50.00'], ['Alineado y balanceado', '120.00'], ['Diagnóstico computarizado', '150.00']] as [$nombre, $precio]) {
                app(GuardarServicio::class)->crear($admin, ['nombre' => $nombre, 'sku_auto' => true, 'precio_consumidor' => $precio]);
            }
        });
    }

    // ── Distribuidora nueva vinculada a Cyclone (catálogo central real de 15 productos) ────────────────────

    private function distribuidoraCyclone(Plan $plan): void
    {
        [$empresa] = $this->empresa('Distribuidora Brillo Sur', Rubro::General, 'cyclone', 'Andrea Morales', $plan, 0, guia: false);

        $proveedor = ProveedorExterno::query()->firstOrCreate(
            ['codigo' => 'cyclone'],
            ['nombre' => 'Cyclone', 'driver' => 'cyclone', 'base_url' => config('services.cyclone.base_url'), 'activo' => true],
        );

        $catalogo = [
            ['66', '0AMFL1', 'Ambientador Líquido Floral', '1L', '28', 'Automotriz', 'Ambientador líquido que purifica, desodoriza y refresca el ambiente con su agradable aroma.'],
            ['12', '0CECR025', 'Cera Automotiva en Crema', '250gr', '17', 'Automotriz', 'Da excelente brillo y protege contra los rayos UV y condiciones atmosféricas adversas.'],
            ['51', '0DEMO09', 'Desengrasante Industrial para Motores', '900ml', '34', 'Automotriz', 'Detergente ideal para la limpieza de motores, maquinaria agrícola e industrial.'],
            ['89', '0DELI1', 'Desinfectante líquido', '1L', '28', 'Hogar', 'Desinfectante líquido de uso diario para superficies del hogar y trabajo.'],
            ['27', '0ESAC09', 'Espuma Activa', '900gr', '17', 'Automotriz', 'Producto ideado para máquinas de espuma en lavaderos de auto, hidrolavadoras o lavado manual.'],
            ['78', '0JACO0350', 'Jabón Líquido Coco', '350ml', '34', 'Hogar', 'Jabón líquido elaborado para eliminar la suciedad y las bacterias con aroma a coco.'],
            ['86', '0VA065', 'Lava Vajilla', '650 ml', '34', 'Hogar', 'Detergente elaborado para eliminar manchas y restos de comida de las vajillas.'],
            ['80', '1LIFL1', 'Limpia Piso Floral', '1L', '28', 'Hogar', 'Detergente elaborado para quitar la suciedad y manchas del piso con aroma floral.'],
            ['82', '0LILA1', 'Limpia Piso Lavanda', '1L', '28', 'Hogar', 'Detergente elaborado para quitar la suciedad y manchas del piso con aroma a lavanda.'],
            ['52', '0LITA5', 'Limpia Tapiz', '4.5L', '28', 'Automotriz', 'Potente detergente que elimina suciedad y manchas en asientos de tela, cuero, techos o alfombras.'],
            ['14', '0LIVI5', 'Limpia Vidrios', '5L', '28', 'Automotriz', 'Detergente ideado para dejar los cristales del vehículo y del hogar relucientes.'],
            ['31', '0RELL09', 'Renovador de Llantas', '900ml', '34', 'Automotriz', 'Abrillantador de goma y plásticos externos que protege y lubrica para evitar resecamiento.'],
            ['17', '0SHCE09', 'Shampoo con Cera', '900ml', '34', 'Automotriz', 'Shampoo ideal para limpiezas difíciles en motos, autos o camiones con brillo protector.'],
            ['22', '0SHDE09', 'Shampoo con Desengrasante', '900ml', '34', 'Automotriz', 'Potente shampoo desengrasante especial para eliminar las manchas y suciedad más pesadas.'],
            ['35', '0SIEX09', 'Silicona Gel Extra Brillo Chicle', '900ml', '34', 'Automotriz', 'Otorga brillo duradero y protege contra los rayos UV en cuero, vinilo, plásticos y madera.'],
        ];

        $disco = Storage::disk('local');

        foreach ($catalogo as [$externoId, $codigo, $nombre, $presentacion, $unidadSiat, $linea, $descripcion]) {
            $info = InterpretePresentacion::interpretar($presentacion, $nombre, $descripcion, $unidadSiat);
            $fotoLocal = "catalogo_central/1/{$externoId}.png";
            $fotoCache = $disco->exists($fotoLocal) ? $fotoLocal : null;
            $hash = hash('sha256', json_encode([
                'codigo' => $codigo,
                'nombre' => $info['nombre_limpio'],
                'contenido' => $info['contenido'],
                'unidad' => $info['unidad_abreviatura'],
                'unidad_siat' => $unidadSiat,
                'tipo_venta' => $info['tipo_venta'],
                'descripcion' => $descripcion,
                'linea' => $linea,
                'foto_url' => null,
                'activo' => true,
            ], JSON_THROW_ON_ERROR));

            CatalogoExternoProducto::query()->updateOrCreate(
                ['proveedor_externo_id' => $proveedor->id, 'externo_id' => $externoId],
                [
                    'codigo' => $codigo,
                    'nombre_original' => $nombre,
                    'nombre_limpio' => $info['nombre_limpio'],
                    'contenido' => $info['contenido'],
                    'unidad_sugerida' => $info['unidad_abreviatura'],
                    'unidad_siat_sugerida' => $unidadSiat,
                    'tipo_venta' => $info['tipo_venta'],
                    'descripcion' => $descripcion,
                    'linea_nombre' => $linea,
                    'foto_url' => null,
                    'foto_cache_path' => $fotoCache,
                    'activo_origen' => true,
                    'disponible' => true,
                    'hash' => $hash,
                    'origen_updated_at' => $this->hoy,
                ],
            );
        }

        $superadmin = $this->superadmin();
        Auth::setUser($superadmin);
        app(VincularEmpresaProveedor::class)->ejecutar($superadmin, $empresa, $proveedor, true);
        Auth::forgetUser();
    }

    private function superadmin(): User
    {
        $usuario = User::query()->where('email', 'demo-superadmin@mozistock.test')->first();
        if ($usuario !== null) {
            return $usuario;
        }

        $usuario = new User;
        $usuario->forceFill([
            'name' => 'Superadmin Demo',
            'email' => 'demo-superadmin@mozistock.test',
            'password' => Hash::make($this->clave),
            'tipo' => TipoCuenta::Superadmin,
            'activo' => true,
            'email_verified_at' => $this->hoy,
        ])->save();

        return $usuario;
    }

    // ── Ayudas ─────────────────────────────────────────────────────────────────────────────────────────────

    /** @var array<string, Producto> */
    private array $productos = [];

    /** @var array<string, Cliente> */
    private array $clientes = [];

    /** @var array<string, Proveedor> */
    private array $proveedores = [];

    private Sucursal $norte;

    /**
     * @return array{0: Empresa, 1: User}
     */
    private function empresa(string $nombre, Rubro $rubro, string $clave, string $administrador, Plan $plan, int $diasAtras, bool $guia = true): array
    {
        $this->productos = [];
        $this->clientes = [];

        return $this->en(-$diasAtras - 1, '08:00', function () use ($nombre, $rubro, $clave, $administrador, $plan, $guia): array {
            Auth::forgetUser();
            [$empresa, $admin] = app(AprovisionarEmpresa::class)->ejecutar(null, [
                'nombre' => $nombre, 'rubro' => $rubro, 'razon_social' => $nombre.' SRL', 'nit' => '10'.random_int(10000000, 99999999),
                'telefono' => '7'.random_int(1000000, 9999999), 'email' => 'contacto@'.Str::slug($nombre).'.test',
            ], ['name' => $administrador, 'email' => self::CORREOS[$clave], 'password' => $this->clave], true);
            $empresa->forceFill(['siat_habilitado' => $plan->siat_habilitado, 'guia_completada_en' => $guia ? now() : null])->save();
            app(CapacidadesEmpresa::class)->olvidar($empresa->id);

            $dia = 28;
            DB::table('suscripciones')->insert([
                'empresa_id' => $empresa->id, 'plan_id' => $plan->id, 'precio_mensual' => $plan->precio_mensual, 'dia_vencimiento' => $dia,
                'vencimiento' => $this->hoy->day($dia)->addMonth()->format('Y-m-d'), 'created_at' => now(), 'updated_at' => now(),
            ]);
            Auth::setUser($admin);

            return [$empresa, $admin];
        });
    }

    private function plan(): Plan
    {
        return Plan::query()->firstOrCreate(['codigo' => 'manual-demo'], [
            'titulo' => 'Plan Negocio', 'descripcion' => 'Plan de demostración del manual', 'precio_mensual' => '450.00',
            'siat_habilitado' => true, 'agente_ia' => true, 'activo' => true, 'orden' => 1, 'sucursales_incluidas' => 3,
            'usuarios_incluidos' => 5, 'precio_sucursal_extra' => '100.00', 'precio_paquete_usuarios' => '80.00', 'usuarios_por_paquete' => 3,
        ]);
    }

    private function matriz(Empresa $empresa): Sucursal
    {
        return Sucursal::query()->where('empresa_id', $empresa->id)->orderBy('id')->firstOrFail();
    }

    private function unidad(Empresa $empresa, string $nombre): int
    {
        return (int) UnidadMedida::query()->where('empresa_id', $empresa->id)->where('nombre', $nombre)->value('id');
    }

    private function rol(Empresa $empresa, string $plantilla): int
    {
        return (int) DB::table('roles')->where('empresa_id', $empresa->id)->where('plantilla', $plantilla)->value('id');
    }

    /** Fecha (Y-m-d) relativa a hoy. */
    private function dia(int $dias): string
    {
        return $this->hoy->addDays($dias)->format('Y-m-d');
    }

    /**
     * Ejecuta $hacer como si fuera el día relativo $dia a la hora indicada (hora del negocio) y vuelve a hoy.
     */
    private function en(int $dia, string $hora, Closure $hacer): mixed
    {
        [$h, $m] = array_map('intval', explode(':', $hora));
        $anterior = Carbon::getTestNow();
        Carbon::setTestNow($this->hoy->addDays($dia)->setTime($h, $m));

        try {
            return $hacer();
        } finally {
            Carbon::setTestNow($anterior);
        }
    }

    /**
     * @param  array<string, string>  $cantidades  sku => cantidad
     */
    private function entrada(User $admin, Sucursal $sucursal, array $cantidades, string $nota): void
    {
        $lineas = [];
        foreach ($cantidades as $sku => $cantidad) {
            $lineas[$this->productos[$sku]->id] = $cantidad;
        }

        $this->entradaIds($admin, $sucursal, $lineas, $nota);
    }

    /**
     * @param  array<int, string>  $lineas  producto_id => cantidad
     */
    private function entradaIds(User $admin, Sucursal $sucursal, array $lineas, string $nota): void
    {
        Auth::setUser($admin);
        app(RegistrarAjuste::class)->ejecutar($admin, [
            'tipo' => 'entrada', 'motivo' => 'inventario_inicial', 'sucursal_id' => $sucursal->id, 'nota' => $nota,
            'lineas' => $lineas, 'clave' => (string) Str::uuid(),
        ]);
    }

    /**
     * @param  array<string, array{0: string, 1: string}>  $lineas  sku => [cantidad, costo]
     * @param  array<string, mixed>  $condicion
     */
    private function compra(User $admin, Sucursal $sucursal, string $proveedor, string $referencia, array $lineas, array $condicion): void
    {
        Auth::setUser($admin);
        $pagaAlgo = ($condicion['condicion'] ?? 'contado') !== 'credito';
        app(RegistrarCompra::class)->ejecutar($admin, $condicion + [
            'sucursal_id' => $sucursal->id, 'proveedor_id' => $this->proveedores[$proveedor]->id, 'referencia' => $referencia,
            'lineas' => collect($lineas)->mapWithKeys(fn (array $l, string $sku): array => [$this->productos[$sku]->id => ['cantidad' => $l[0], 'costo' => $l[1]]])->all(),
            'metodo' => $pagaAlgo ? 'efectivo' : null, 'efectivo' => null, 'electronico' => null, 'externo' => true, 'clave' => (string) Str::uuid(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function egreso(User $admin, Sucursal $sucursal, string $categoria, string $descripcion, string $monto, array $extra): void
    {
        Auth::setUser($admin);
        $categoriaId = CategoriaEgreso::query()->where('nombre', $categoria)->value('id')
            ?? CategoriaEgreso::query()->orderBy('id')->value('id');
        app(RegistrarEgreso::class)->ejecutar($admin, $extra + [
            'sucursal_id' => $sucursal->id, 'categoria_id' => $categoriaId, 'descripcion' => $descripcion, 'proveedor_id' => null,
            'monto' => $monto, 'metodo' => 'efectivo', 'externo' => true, 'clave' => (string) Str::uuid(),
        ]);
    }

    /**
     * Guarda un pedido pendiente (cotización).
     *
     * @param  list<array{0: string, 1: string}>  $lineas  [sku, cantidad]
     * @param  array<string, mixed>  $pago
     */
    private function pedido(User $actor, Sucursal $sucursal, array $lineas, ?Cliente $cliente = null, string $precio = 'consumidor', ?string $nota = null, array $pago = []): Pedido
    {
        Auth::setUser($actor);

        return app(GuardarPedido::class)->ejecutar($actor, null, [
            'sucursal_id' => $sucursal->id, 'cliente_id' => $cliente?->id, 'vendedor_id' => null,
            'lineas' => array_map(fn (array $l): array => ['producto_id' => $this->productos[$l[0]]->id, 'cantidad' => $l[1], 'tipo_precio' => $precio, 'descuento_tipo' => 'bs', 'descuento_valor' => '0'], $lineas),
            'descuento_global_tipo' => 'bs', 'descuento_global_valor' => '0', 'nota' => $nota,
            'pago_metodo' => $pago['metodo'] ?? null, 'pago_en_cuotas' => $pago['en_cuotas'] ?? false, 'pago_cuota_inicial' => $pago['cuota_inicial'] ?? null,
            'pago_efectivo' => $pago['efectivo'] ?? null, 'pago_electronico' => $pago['electronico'] ?? null, 'clave' => (string) Str::uuid(),
        ]);
    }

    /**
     * Venta confirmada del administrador (efectivo fuera de caja).
     *
     * @param  list<array{0: string, 1: string}>  $lineas
     * @param  array<string, mixed>  $pago
     */
    private function venta(User $actor, Sucursal $sucursal, array $lineas, array $pago, ?Cliente $cliente = null, ?string $mesa = null): Venta
    {
        $pedido = $this->pedido($actor, $sucursal, $lineas, $cliente, 'consumidor', null, $pago);

        return app(ConfirmarVenta::class)->ejecutar($actor, $pedido, $pago + [
            'metodo' => null, 'en_cuotas' => false, 'cuota_inicial' => null, 'efectivo' => null, 'electronico' => null,
            'clave' => (string) Str::uuid(), 'externo' => true,
        ], nombreMesa: $mesa);
    }

    private function abono(User $actor, Venta $venta, string $monto, string $metodo): void
    {
        Auth::setUser($actor);
        app(RegistrarAbono::class)->ejecutar($actor, $venta->refresh(), [
            'sucursal_id' => $venta->sucursal_id, 'metodo' => $metodo, 'monto' => $monto, 'efectivo' => null, 'electronico' => null,
            'nota' => null, 'externo' => true, 'clave' => (string) Str::uuid(),
        ]);
    }

    private function abrirTurno(User $usuario, Sucursal $sucursal, string $fondo): TurnoCaja
    {
        Auth::setUser($usuario);

        return app(AbrirTurnoCaja::class)->ejecutar($usuario, $sucursal->cajaPrincipal(), $fondo);
    }

    /**
     * @param  list<array{0: string, 1: string}>  $lineas
     */
    private function pos(User $vendedor, array $lineas, string $metodo): Venta
    {
        Auth::setUser($vendedor);

        return app(VenderEnPos::class)->ejecutar($vendedor, [
            'sucursal_id' => $vendedor->sucursal_id, 'cliente_id' => null,
            'lineas' => array_map(fn (array $l): array => ['producto_id' => $this->productos[$l[0]]->id, 'cantidad' => $l[1], 'tipo_precio' => 'consumidor', 'descuento_tipo' => 'bs', 'descuento_valor' => '0'], $lineas),
            'descuento_global_tipo' => 'bs', 'descuento_global_valor' => '0', 'clave' => (string) Str::uuid(),
        ], ['metodo' => $metodo, 'en_cuotas' => false, 'cuota_inicial' => null, 'efectivo' => null, 'electronico' => null, 'clave' => (string) Str::uuid()]);
    }

    /** Efectivo esperado del turno, con el mismo cálculo que usa el arqueo real. */
    private function esperado(TurnoCaja $turno): string
    {
        return (string) $turno->refresh()->calcularArqueo(null)['efectivo_esperado'];
    }
}
