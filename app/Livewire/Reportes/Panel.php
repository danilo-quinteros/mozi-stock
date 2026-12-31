<?php

namespace App\Livewire\Reportes;

use App\Domain\Caja\Consultas\ReporteCaja;
use App\Domain\Creditos\Consultas\CuentasPorCobrar;
use App\Domain\CuentasPagar\Consultas\CuentasPorPagar;
use App\Domain\Inventario\Consultas\ReporteVencimientos;
use App\Domain\Reportes\Consultas\Cobros;
use App\Domain\Reportes\Consultas\InventarioSucursales;
use App\Domain\Reportes\Consultas\VentasPeriodo;
use App\Domain\Reportes\Periodo;
use App\Enums\Capacidad;
use App\Enums\Permiso;
use App\Livewire\Concerns\UsaSucursalActiva;
use App\Models\Producto;
use App\Models\Sucursal;
use App\Models\User;
use App\Support\Decimal;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Reportes mínimos (§ 3.11): cobros por fecha real, ventas confirmadas (valor vendido como
 * dato comercial separado, menos las devoluciones del período = venta neta), inventario por
 * sucursal y créditos. Cada pestaña tiene sus propias cifras, y tocar una tarjeta muestra la lista
 * de donde sale su número. El CSV usa la misma consulta y los mismos filtros. El rango de fechas
 * solo vale en Ventas y Cobros: inventario y créditos son a hoy.
 *
 * Rango de fechas: preajustes («Este mes hasta hoy» por defecto) o un rango personalizado. La elección se guarda en
 * una cookie del navegador (un año) y se recupera al volver; el preajuste se recalcula cada día.
 */
#[Title('Reportes generales')]
class Panel extends Component
{
    use UsaSucursalActiva, WithPagination;

    public const PESTANAS = ['ventas', 'cobros', 'inventario', 'creditos'];

    public const COOKIE_RANGO = 'reportes_rango';

    /** La cookie del rango dura un año. */
    public const MINUTOS_COOKIE = 60 * 24 * 365;

    #[Url(except: 'ventas')]
    public string $pestana = 'ventas';

    /** Preajuste elegido (clave de Periodo::PREAJUSTES) o «personalizado». Solo lo cambia el servidor. */
    #[Locked]
    public string $rango = 'mes';

    /** Fechas Y-m-d del rango que se consulta. */
    public string $desde = '';

    public string $hasta = '';

    /** Borrador de la pestaña «Personalizado»: se aplica con «Aplicar». */
    public string $personalDesde = '';

    public string $personalHasta = '';

    #[Url(except: '')]
    public string $sucursal = '';

    #[Url(as: 'q', except: '')]
    public string $buscar = '';

    /** Créditos: clave de CuentasPorCobrar::SALDOS (todos, vencidos, los que vencen en 7 días o saldos por cliente). */
    #[Url(except: 'todos')]
    public string $saldos = 'todos';

    /** Cobros: clave de Cobros::MEDIOS. */
    #[Url(except: 'todos')]
    public string $medio = 'todos';

    /** Ventas: las ventas del período o las devoluciones registradas en él. */
    #[Url(except: 'ventas')]
    public string $vista = 'ventas';

    /** Inventario: clave de InventarioSucursales::VISTAS (todo, reponer pronto o agotados). */
    #[Url(as: 'ver', except: 'todo')]
    public string $existencias = 'todo';

    /** Inventario: clave de InventarioSucursales::TIPOS. Solo se ofrece con Producción activa. */
    #[Url(except: 'productos')]
    public string $tipo = 'productos';

    public function mount(): void
    {
        $this->authorize('ver-reportes');
        $this->aplicarSucursalActiva();
        $this->cargarRango();

        $this->validarFiltros();
    }

    /** Un valor inventado desde el navegador vuelve al primero: la vista solo sabe pintar los conocidos. */
    private function validarFiltros(): void
    {
        $this->pestana = in_array($this->pestana, self::PESTANAS, true) ? $this->pestana : 'ventas';
        $this->vista = $this->vista === 'devoluciones' ? 'devoluciones' : 'ventas';
        $this->medio = in_array($this->medio, Cobros::MEDIOS, true) ? $this->medio : 'todos';
        $this->existencias = in_array($this->existencias, InventarioSucursales::VISTAS, true) ? $this->existencias : 'todo';
        $this->tipo = array_key_exists($this->tipo, InventarioSucursales::TIPOS) ? $this->tipo : 'productos';
        $this->saldos = in_array($this->saldos, CuentasPorCobrar::SALDOS, true) ? $this->saldos : 'todos';
    }

    public function updated(string $propiedad): void
    {
        // Fechas puestas directamente: es un rango personalizado.
        if (in_array($propiedad, ['desde', 'hasta'], true)) {
            $this->usarPeriodo('personalizado', Periodo::rango($this->desde, $this->hasta));
            $this->guardarRango();
        }

        $this->validarFiltros();

        // Lo buscado en una pestaña (un producto) no sirve en otra (un cliente): sin esto se abriría vacía.
        if ($propiedad === 'pestana') {
            $this->buscar = '';
        }

        if (! str_starts_with($propiedad, 'personal')) {
            $this->resetPage();
        }
    }

    /** Preajuste del selector: se aplica al tocarlo y se guarda en la cookie. */
    public function elegirRango(string $clave): void
    {
        $periodo = Periodo::preajuste($clave);

        if ($periodo === null) {
            return;
        }

        $this->usarPeriodo($clave, $periodo);
        $this->guardarRango();
        $this->resetPage();
    }

    /** «Aplicar» de la pestaña Personalizado: fechas válidas, en cualquier orden, de hasta un año. */
    public function aplicarPersonalizado(): void
    {
        $this->validate([
            'personalDesde' => ['required', 'date_format:Y-m-d'],
            'personalHasta' => ['required', 'date_format:Y-m-d'],
        ], [
            'personalDesde.required' => __('Elige la fecha de inicio.'),
            'personalHasta.required' => __('Elige la fecha de fin.'),
            'personalDesde.date_format' => __('Fecha no válida.'),
            'personalHasta.date_format' => __('Fecha no válida.'),
        ]);

        $inicio = CarbonImmutable::createFromFormat('!Y-m-d', $this->personalDesde, Periodo::zona());
        $fin = CarbonImmutable::createFromFormat('!Y-m-d', $this->personalHasta, Periodo::zona());

        if ($inicio === null || $fin === null) {
            throw ValidationException::withMessages(['personalDesde' => __('Fecha no válida.')]);
        }

        if (abs($inicio->diffInDays($fin)) > Periodo::MAX_DIAS) {
            throw ValidationException::withMessages(['personalHasta' => __('Elige un rango de hasta un año.')]);
        }

        $this->usarPeriodo('personalizado', Periodo::rango($this->personalDesde, $this->personalHasta));
        $this->guardarRango();
        $this->resetPage();
        $this->dispatch('rango-aplicado');
    }

    public function render(): View
    {
        /** @var User $actor */
        $actor = Auth::user();
        $empresaId = (int) $actor->empresa_id;
        $periodo = Periodo::rango($this->desde, $this->hasta);
        $sucursalId = $this->sucursalFiltro();

        $preajustes = [];

        foreach (Periodo::PREAJUSTES as $clave => $etiqueta) {
            $preajustes[$clave] = ['etiqueta' => __($etiqueta), 'texto' => self::textoRango(Periodo::preajuste($clave) ?? $periodo)];
        }

        // Cada pestaña calcula solo sus cifras y su lista.
        $datos = match ($this->pestana) {
            'cobros' => $this->datosCobros($actor, $empresaId, $periodo, $sucursalId),
            'inventario' => $this->datosInventario($actor, $empresaId, $sucursalId),
            'creditos' => $this->datosCreditos($actor, $empresaId, $sucursalId),
            default => $this->datosVentas($actor, $empresaId, $periodo, $sucursalId),
        };

        return view('livewire.reportes.panel', $datos + [
            'periodo' => $periodo,
            'preajustes' => $preajustes,
            'etiquetaRango' => $preajustes[$this->rango]['etiqueta'] ?? __('Personalizado'),
            'textoRango' => self::textoRango($periodo),
            'hoy' => Periodo::hoy()->desde->format('Y-m-d'),
            'sucursales' => Sucursal::query()->orderBy('nombre')->get(['id', 'nombre']),
            'conSucursal' => $sucursalId === null,
            'filtrosCsv' => array_filter(['pestana' => $this->pestana, 'desde' => $periodo->desde->format('Y-m-d'),
                'hasta' => $periodo->hasta->format('Y-m-d'), 'sucursal' => $this->sucursal, 'q' => trim($this->buscar)] + $datos['filtrosVista']),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function datosVentas(User $actor, int $empresaId, Periodo $periodo, ?int $sucursalId): array
    {
        $anterior = $periodo->anterior($this->rango);
        $ventas = VentasPeriodo::totales($empresaId, $periodo, $sucursalId);

        return [
            'ventas' => $ventas,
            'variacion' => $this->variacion($ventas['venta_neta'], VentasPeriodo::totales($empresaId, $anterior, $sucursalId)['venta_neta'], $anterior),
            'cotizaciones' => VentasPeriodo::pendientes($empresaId, $sucursalId)['cotizaciones'],
            'verPedidos' => $actor->tienePermiso(Permiso::VentasVer),
            'filas' => ($this->vista === 'devoluciones'
                ? VentasPeriodo::devoluciones($empresaId, $periodo, $sucursalId, $this->buscar)
                : VentasPeriodo::consulta($empresaId, $periodo, $sucursalId, $this->buscar))->paginate(25),
            'filtrosVista' => ['vista' => $this->vista === 'devoluciones' ? 'devoluciones' : null],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function datosCobros(User $actor, int $empresaId, Periodo $periodo, ?int $sucursalId): array
    {
        $anterior = $periodo->anterior($this->rango);
        $cobros = Cobros::resumen($empresaId, $periodo, $sucursalId)['cobrado'];

        return [
            'cobros' => $cobros,
            'variacion' => $this->variacion($cobros['total'], Cobros::resumen($empresaId, $anterior, $sucursalId)['cobrado']['total'], $anterior),
            'deCreditos' => Cobros::deCreditos($empresaId, $periodo, $sucursalId),
            // Solo quien supervisa cajas ve si los cierres del período no cuadraron.
            'cierres' => $actor->tienePermiso(Permiso::CajaSupervisar) ? ReporteCaja::diferencias($empresaId, $periodo, $sucursalId, null) : null,
            'filas' => Cobros::reporte($empresaId, $periodo, $sucursalId, $this->medio, $this->buscar)->paginate(25),
            'filtrosVista' => ['medio' => $this->medio !== 'todos' ? $this->medio : null],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function datosInventario(User $actor, int $empresaId, ?int $sucursalId): array
    {
        $conMaterias = (bool) $actor->empresa?->tieneCapacidad(Capacidad::Produccion);
        $clase = InventarioSucursales::clase($this->tipo, $conMaterias);

        return [
            'conMaterias' => $conMaterias,
            'clase' => $clase,
            'inventario' => InventarioSucursales::resumen($empresaId, $sucursalId, $clase),
            'lotes' => Gate::forUser($actor)->allows('analizar-lotes') ? ReporteVencimientos::resumen($empresaId, $sucursalId) : null,
            'filas' => InventarioSucursales::consulta($empresaId, $sucursalId, $this->buscar, $this->existencias, $clase)->paginate(25),
            'filtrosVista' => ['ver' => $this->existencias !== 'todo' ? $this->existencias : null,
                'tipo' => $clase !== Producto::CLASE_VENTA ? $this->tipo : null],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function datosCreditos(User $actor, int $empresaId, ?int $sucursalId): array
    {
        return [
            'creditos' => CuentasPorCobrar::resumen($empresaId, $sucursalId),
            'vencenSemana' => CuentasPorCobrar::reporte($empresaId, 'semana', $sucursalId)->count(),
            // La otra cara: lo que la empresa debe y ya venció, solo para quien gestiona cuentas por pagar.
            'deudaVencida' => $actor->tienePermiso(Permiso::CuentasPagarGestionar) ? CuentasPorPagar::resumen($empresaId, $sucursalId)['vencido'] : '0.00',
            'filas' => CuentasPorCobrar::reporte($empresaId, $this->saldos, $sucursalId, $this->buscar)->paginate(25),
            'filtrosVista' => ['saldos' => $this->saldos !== 'todos' ? $this->saldos : null],
        ];
    }

    /**
     * Comparación con el período anterior. Sin porcentaje si alguno de los dos es negativo, si antes no hubo nada o si es «Hoy»:
     * un día a medias contra uno completo siempre parecería una caída.
     *
     * @return array{signo: int, porcentaje: string|null, antes: string, periodo: string}
     */
    private function variacion(string $actual, string $antes, Periodo $anterior): array
    {
        $signo = Decimal::comparar($actual, $antes, Decimal::ESCALA_DINERO);
        $diferencia = $signo < 0 ? Decimal::restar($antes, $actual, Decimal::ESCALA_DINERO) : Decimal::restar($actual, $antes, Decimal::ESCALA_DINERO);
        $comparable = $this->rango !== 'hoy' && Decimal::comparar($antes, '0', Decimal::ESCALA_DINERO) > 0 && Decimal::comparar($actual, '0', Decimal::ESCALA_DINERO) >= 0;

        return [
            'signo' => $signo,
            'porcentaje' => $comparable ? Decimal::redondear(Decimal::dividir(Decimal::multiplicar($diferencia, '100', 2), $antes, 4), 0) : null,
            'antes' => $antes,
            'periodo' => self::textoRango($anterior),
        ];
    }

    /**
     * Rango guardado en la cookie: una clave de preajuste o «personalizado|Y-m-d|Y-m-d». Lo que no se reconoce vuelve
     * al predeterminado, «Este mes hasta hoy»; las fechas pasan por Periodo::rango (ordena y limita a un año).
     */
    private function cargarRango(): void
    {
        $guardado = request()->cookie(self::COOKIE_RANGO);
        $guardado = is_string($guardado) ? $guardado : '';

        if (str_starts_with($guardado, 'personalizado|')) {
            [, $desde, $hasta] = array_pad(explode('|', $guardado, 3), 3, '');
            $this->usarPeriodo('personalizado', Periodo::rango($desde, $hasta));

            return;
        }

        $clave = array_key_exists($guardado, Periodo::PREAJUSTES) ? $guardado : 'mes';
        $this->usarPeriodo($clave, Periodo::preajuste($clave) ?? Periodo::mesActual());
    }

    private function usarPeriodo(string $rango, Periodo $periodo): void
    {
        $this->rango = $rango;
        $this->desde = $this->personalDesde = $periodo->desde->format('Y-m-d');
        $this->hasta = $this->personalHasta = $periodo->hasta->format('Y-m-d');
    }

    private function guardarRango(): void
    {
        $valor = $this->rango === 'personalizado' ? "personalizado|{$this->desde}|{$this->hasta}" : $this->rango;
        Cookie::queue(self::COOKIE_RANGO, $valor, self::MINUTOS_COOKIE);
    }

    /**
     * «18 nov 2026», «1 – 18 nov 2026», «1 oct – 18 nov 2026» o «15 dic 2025 – 3 ene 2026».
     */
    private static function textoRango(Periodo $periodo): string
    {
        $mes = fn (CarbonImmutable $fecha): string => rtrim($fecha->settings(['locale' => app()->getLocale()])->translatedFormat('M'), '.');
        [$desde, $hasta] = [$periodo->desde, $periodo->hasta];
        $fin = $hasta->day.' '.$mes($hasta).' '.$hasta->year;

        return match (true) {
            $periodo->esUnDia() => $fin,
            $desde->isSameMonth($hasta) => $desde->day.' – '.$fin,
            $desde->isSameYear($hasta) => $desde->day.' '.$mes($desde).' – '.$fin,
            default => $desde->day.' '.$mes($desde).' '.$desde->year.' – '.$fin,
        };
    }
}
