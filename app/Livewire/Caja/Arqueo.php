<?php

namespace App\Livewire\Caja;

use App\Domain\Caja\CajaOperacion;
use App\Domain\Caja\Consultas\ReporteCaja;
use App\Domain\Reportes\Consultas\Cobros;
use App\Domain\Reportes\Periodo;
use App\Enums\Permiso;
use App\Livewire\Concerns\CorrigeFondoInicial;
use App\Livewire\Concerns\UsaSucursalActiva;
use App\Models\Caja;
use App\Models\Sucursal;
use App\Models\TurnoCaja;
use App\Models\User;
use App\Support\Decimal;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Caja y arqueo (administrador) y Mi caja (vendedor) en la misma ruta.
 *
 * - Administrador: período (día, 7 días o mes que terminan en «fecha»), sucursal y caja; cifras
 *   del período, cajas en este momento, avisos y pestañas de turnos, movimientos, responsables
 *   y días.
 * - Vendedor (decisión del propietario, 01/11/2026): solo su caja asignada, su turno, lo que él
 *   cobró y sus turnos. Los filtros de la URL no se usan en su vista.
 * - Quien supervisa también ve Mi caja con «Ir a la caja» de la barra superior (?vista=mi-caja&caja=ID, decisión del
 *   propietario, 23/12/2026); Caja y arqueo sigue en el menú Reportes.
 */
#[Title('Caja y arqueo')]
class Arqueo extends Component
{
    use CorrigeFondoInicial, UsaSucursalActiva, WithPagination;

    public const PESTANAS = ['turnos', 'movimientos', 'responsables', 'dias'];

    public const VISTA_MI_CAJA = 'mi-caja';

    /** 'mi-caja' muestra Mi caja también a quien supervisa; el resto la ve siempre. */
    #[Url(except: '')]
    public string $vista = '';

    #[Url(except: '')]
    public string $fecha = '';

    /** '' = un día, '7d' = siete días, 'mes' = desde el día 1 del mes de «fecha». */
    #[Url(except: '')]
    public string $periodo = '';

    #[Url(except: '')]
    public string $sucursal = '';

    #[Url(except: '')]
    public string $caja = '';

    #[Url(except: 'turnos')]
    public string $pestana = 'turnos';

    #[Url(except: '')]
    public string $sentido = '';

    #[Url(except: '')]
    public string $medio = '';

    #[Url(except: '')]
    public string $buscar = '';

    public function mount(): void
    {
        $actor = $this->actor();
        // ESPECIFICACION_PERMISOS.md § 6.3: Caja y arqueo con caja.supervisar (acotado a su alcance); Mi caja con caja.operar.
        abort_unless($actor->supervisaCajas() || $actor->tienePermiso(Permiso::CajaOperar), 403);

        if ($actor->supervisaCajas()) {
            $this->authorize('supervisar-cajas');
            $this->aplicarSucursalActiva();
        }

        if ($this->fecha === '') {
            $this->fecha = Periodo::hoy()->desde->format('Y-m-d');
        }
    }

    #[On('turno-modificado')]
    public function refrescar(): void
    {
        // Re-render al abrir o cerrar un turno desde la barra superior.
    }

    public function elegirPeriodo(string $opcion): void
    {
        $hoy = Periodo::hoy()->desde;
        [$this->periodo, $this->fecha] = match ($opcion) {
            'ayer' => ['', $hoy->subDay()->format('Y-m-d')],
            '7d' => ['7d', $hoy->format('Y-m-d')],
            'mes' => ['mes', $hoy->format('Y-m-d')],
            default => ['', $hoy->format('Y-m-d')],
        };
        $this->reiniciarPaginas();
    }

    public function cambiarPestana(string $pestana): void
    {
        $this->pestana = in_array($pestana, self::PESTANAS, true) ? $pestana : 'turnos';
        $this->reiniciarPaginas();
    }

    public function updated(string $propiedad): void
    {
        if ($propiedad === 'fecha') {
            $this->periodo = '';
        }

        if ($propiedad === 'sucursal') {
            $this->caja = '';
        }

        // Lo de fuera de caja no tiene turnos: se muestran sus movimientos.
        if ($propiedad === 'caja' && $this->caja === 'externo' && $this->pestana === 'turnos') {
            $this->pestana = 'movimientos';
        }

        $this->reiniciarPaginas();
    }

    public function verDetalleTurno(int $turnoId): void
    {
        abort_unless($this->turnoVisible($turnoId), 403);
        $this->mostrarDetalle($turnoId);
    }

    public function cerrarDetalleTurno(): void
    {
        $this->mostrarDetalle(null);
    }

    /** «Modificar» junto al fondo inicial de Mi caja: abre el turno con el importe listo para corregir. */
    public function modificarFondo(int $turnoId): void
    {
        $this->verDetalleTurno($turnoId);
        $this->editarFondo();
    }

    /**
     * «Cerrar caja» de Mi caja: el cierre lo hace el control de la barra superior. Quien supervisa envía el turno que
     * está viendo, porque su barra puede mostrar otra caja.
     */
    public function cerrarMiCaja(): void
    {
        $actor = $this->actor();
        $turno = $actor->supervisaCajas() ? $this->miCaja($actor)?->turnoActivo : null;

        if ($turno !== null) {
            $this->dispatch('abrir-cierre-caja', turnoId: $turno->id)->to(ControlCajaTopbar::class);

            return;
        }

        $this->dispatch('abrir-cierre-caja')->to(ControlCajaTopbar::class);
    }

    /**
     * «Abrir caja» en Cajas en este momento (quien supervisa cajas): cualquier caja activa de su alcance,
     * aunque ya tenga otra abierta. La barra superior muestra el modal y valida al confirmar.
     */
    public function abrirCaja(int $cajaId): void
    {
        abort_unless($this->actor()->supervisaCajas(), 403);
        $this->dispatch('abrir-apertura-caja', cajaId: $cajaId)->to(ControlCajaTopbar::class);
    }

    /** «Cerrar caja» en Cajas en este momento: quien supervisa cierra cualquier turno de su alcance. */
    public function cerrarTurno(int $turnoId): void
    {
        abort_unless($this->actor()->supervisaCajas(), 403);
        $this->dispatch('abrir-cierre-caja', turnoId: $turnoId)->to(ControlCajaTopbar::class);
    }

    public function render(): View
    {
        $actor = $this->actor();
        $comunes = $this->datosDetalle();

        return $actor->supervisaCajas() && $this->vista !== self::VISTA_MI_CAJA
            ? view('livewire.caja.arqueo', [...$comunes, ...$this->datosAdministrador($actor)])
            : view('livewire.caja.mi-caja', [...$comunes, ...$this->datosMiCaja($actor)])->title(__('Mi caja'));
    }

    /**
     * @return array<string, mixed>
     */
    private function datosAdministrador(User $actor): array
    {
        $empresaId = (int) $actor->empresa_id;
        $periodo = $this->periodoElegido();
        $sucursales = Sucursal::query()->where('empresa_id', $empresaId)->where('activa', true)
            ->when(! $actor->veTodasLasSucursales(), fn ($q) => $q->whereKey($actor->sucursal_id))
            ->orderBy('nombre')->get(['id', 'nombre']);
        $sucursalId = $actor->acotarSucursal(ctype_digit($this->sucursal) ? $sucursales->firstWhere('id', (int) $this->sucursal)?->id : null);
        $cajas = Caja::query()->where('empresa_id', $empresaId)->where('activa', true)
            ->when($sucursalId !== null, fn ($q) => $q->where('sucursal_id', $sucursalId))
            ->with('sucursal:id,nombre')
            ->orderBy('sucursal_id')->orderByDesc('es_principal')->orderBy('nombre')
            ->get(['id', 'sucursal_id', 'nombre']);
        $cajaId = $this->caja === 'externo' ? ReporteCaja::FUERA_DE_CAJA
            : (ctype_digit($this->caja) ? $cajas->firstWhere('id', (int) $this->caja)?->id : null);
        $pestana = in_array($this->pestana, self::PESTANAS, true) ? $this->pestana : 'turnos';

        $datos = [
            'periodoActual' => $periodo,
            'sucursales' => $sucursales,
            'cajas' => $cajas,
            'resumen' => Cobros::resumen($empresaId, $periodo, $sucursalId, '', $cajaId),
            'diferencias' => ReporteCaja::diferencias($empresaId, $periodo, $sucursalId, $cajaId),
            'avisos' => ReporteCaja::avisos($empresaId, $periodo, $sucursalId, $cajaId),
            'cajasAhora' => ReporteCaja::cajasAhora($empresaId, $sucursalId, $cajaId),
            'pestanaActiva' => $pestana,
        ];

        return $datos + match ($pestana) {
            'movimientos' => [
                'movimientos' => ReporteCaja::movimientos($empresaId, $periodo, $sucursalId, $cajaId,
                    $this->sentido, $this->medio, $this->buscar)->paginate(25, pageName: 'movimientos'),
            ],
            'responsables' => ['responsables' => ReporteCaja::porResponsable($empresaId, $periodo, $sucursalId, $cajaId)],
            'dias' => $this->datosPorDia($empresaId, $periodo, $sucursalId, $cajaId),
            default => $this->datosTurnos($empresaId, $periodo, $sucursalId, $cajaId),
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function datosTurnos(int $empresaId, Periodo $periodo, ?int $sucursalId, ?int $cajaId): array
    {
        $turnos = ReporteCaja::turnos($empresaId, $periodo, $sucursalId, $cajaId)->paginate(15, pageName: 'turnos');
        $abiertos = array_values($turnos->getCollection()->filter(fn (TurnoCaja $t) => $t->estaAbierto())->map(fn (TurnoCaja $t): int => $t->id)->all());

        return ['turnos' => $turnos, 'totalesTurnos' => ReporteCaja::totalesTurnos($empresaId, $abiertos)];
    }

    /**
     * Un día se muestra con sus seis días anteriores; 7 días o un mes, tal cual.
     *
     * @return array<string, mixed>
     */
    private function datosPorDia(int $empresaId, Periodo $periodo, ?int $sucursalId, ?int $cajaId): array
    {
        $rango = $periodo->esUnDia() ? Periodo::rango($periodo->desde->subDays(6)->format('Y-m-d'), $periodo->hasta->format('Y-m-d')) : $periodo;
        $dias = ReporteCaja::porDia($empresaId, $rango, $sucursalId, $cajaId);
        $maximo = array_reduce($dias, fn (string $max, array $d) => Decimal::comparar($d['entradas'], $max, 2) > 0 ? $d['entradas'] : $max, '0');
        $barras = array_map(fn (array $d) => [
            'etiqueta' => $d['fecha']->format('d'),
            'titulo' => $d['fecha']->format('d/m').' · '.Decimal::bs($d['entradas']),
            'alto' => Decimal::comparar($maximo, '0', 2) > 0 ? (int) Decimal::dividir(Decimal::multiplicar($d['entradas'], '100', 2), $maximo, 0) : 0,
        ], array_reverse($dias));
        $porSucursal = array_values(array_filter(Cobros::porSucursal($empresaId, $periodo),
            fn (\stdClass $s) => $sucursalId === null || (int) $s->id === $sucursalId));

        return ['dias' => $dias, 'barras' => $barras, 'rangoDias' => $rango, 'porSucursal' => $porSucursal,
            'totalEntradas' => array_reduce($porSucursal, fn (string $t, \stdClass $s) => Decimal::sumar($t, (string) $s->total, 2), '0.00')];
    }

    /**
     * Caja de la vista Mi caja. Quien usa su caja: solo la asignada, sin mirar la URL. Quien supervisa: la pedida, si está
     * activa y en su alcance (y en la sucursal fija del menú), o la que muestra la barra superior.
     */
    private function miCaja(User $actor): ?Caja
    {
        if (! $actor->supervisaCajas()) {
            return $actor->caja_id === null ? null : Caja::query()->where('empresa_id', (int) $actor->empresa_id)
                ->where('sucursal_id', $actor->sucursal_id)->with('sucursal:id,nombre')->find($actor->caja_id);
        }

        $pedida = ! ctype_digit($this->caja) ? null : Caja::query()->where('empresa_id', (int) $actor->empresa_id)
            ->where('activa', true)
            ->when($this->sucursalFija, fn ($q) => $q->where('sucursal_id', (int) $this->sucursal))
            ->with('sucursal:id,nombre')->find((int) $this->caja);

        return $pedida !== null && $actor->alcanzaSucursal((int) $pedida->sucursal_id)
            ? $pedida
            : app(CajaOperacion::class)->cajaHabitual($actor)?->loadMissing('sucursal:id,nombre');
    }

    /**
     * @return array<string, mixed>
     */
    private function datosMiCaja(User $actor): array
    {
        $empresaId = (int) $actor->empresa_id;
        $caja = $this->miCaja($actor);
        $turno = $caja?->turnoActivo?->load(['usuarioApertura:id,name', 'participantes.usuario:id,name']);
        // Quien supervisa ve también el turno individual de otra persona (como en Caja y arqueo); el resto, solo el que opera.
        $operable = $turno !== null && ($actor->supervisaCajas() || $turno->usuarioPuedeOperar($actor));
        $totales = $operable ? ReporteCaja::totalesTurnos($empresaId, [$turno->id])[$turno->id] : null;
        $mios = $operable ? ReporteCaja::totalesTurnos($empresaId, [$turno->id], $actor->id)[$turno->id] : null;
        $misTurnos = ReporteCaja::turnosDeUsuario($actor)->where('estado', 'cerrado')
            ->with('caja:id,nombre')->orderByDesc('fecha_apertura')->limit(8)->get();

        return [
            'miCaja' => $caja,
            'turno' => $turno,
            'operable' => $operable,
            'corrigeFondo' => $turno !== null && $turno->usuarioPuedeCorregirFondo($actor),
            'totales' => $totales,
            'mios' => $mios,
            'esperado' => $operable ? ReporteCaja::esperado($turno, $totales) : null,
            'misMovimientos' => $operable ? ReporteCaja::movimientos($empresaId, usuarioId: $actor->id, turnoId: $turno->id)->paginate(25, pageName: 'cobros') : null,
            'misTurnos' => $misTurnos,
            'cobradoPorMi' => ReporteCaja::totalesTurnos($empresaId, array_values($misTurnos->map(fn (TurnoCaja $t): int => $t->id)->all()), $actor->id),
        ];
    }

    private function periodoElegido(): Periodo
    {
        $dia = Periodo::dia($this->fecha);

        return match ($this->periodo) {
            '7d' => Periodo::rango($dia->desde->subDays(6)->format('Y-m-d'), $dia->desde->format('Y-m-d')),
            'mes' => Periodo::rango($dia->desde->startOfMonth()->format('Y-m-d'), $dia->desde->format('Y-m-d')),
            default => $dia,
        };
    }

    /**
     * Quien supervisa cajas: turnos de su alcance (de una sola sucursal si la tiene fija). Quien usa su
     * caja: solo los turnos que abrió, en los que participó o en los que registró dinero.
     */
    private function turnoVisible(int $turnoId): bool
    {
        $actor = $this->actor();

        if ($actor->supervisaCajas()) {
            $sucursalId = $actor->acotarSucursal($this->sucursalFija ? (int) $this->sucursal : null);

            return TurnoCaja::withoutGlobalScopes()->where('empresa_id', $actor->empresa_id)->whereKey($turnoId)
                ->when($sucursalId !== null, fn ($q) => $q->where('sucursal_id', $sucursalId))
                ->exists();
        }

        return ReporteCaja::turnosDeUsuario($actor)->whereKey($turnoId)->exists();
    }

    private function reiniciarPaginas(): void
    {
        foreach (['turnos', 'movimientos', 'cobros'] as $pagina) {
            $this->resetPage($pagina);
        }
    }

    private function actor(): User
    {
        /** @var User */
        return Auth::user();
    }
}
