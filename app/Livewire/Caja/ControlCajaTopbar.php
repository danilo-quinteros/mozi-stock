<?php

namespace App\Livewire\Caja;

use App\Domain\Caja\Actions\AbrirTurnoCaja;
use App\Domain\Caja\Actions\CerrarTurnoCaja;
use App\Domain\Caja\CajaOperacion;
use App\Domain\Caja\Consultas\ReporteCaja;
use App\Livewire\Concerns\CorrigeFondoInicial;
use App\Livewire\Concerns\MuestraAvisos;
use App\Models\Caja;
use App\Models\TurnoCaja;
use App\Models\User;
use App\Support\Decimal;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Caja de la barra superior: su popup «ver turno» con «Ir a la caja» (igual para todos los usuarios, decisión del
 * propietario, 23/12/2026) y los modales de apertura y cierre. Caja y arqueo y Mi caja los
 * abren con un evento: el administrador puede abrir cualquier caja activa de su empresa y
 * cerrar cualquier turno abierto de ella (decisión del propietario, 06/11/2026). Las acciones
 * vuelven a validar la caja, el turno y los permisos al confirmar.
 */
class ControlCajaTopbar extends Component
{
    use CorrigeFondoInicial, MuestraAvisos;

    /** Popup de la píldora: el turno abierto de la caja o, si no hay, su estado. */
    public bool $modalTurnoAbierto = false;

    public bool $modalAperturaAbierto = false;

    public bool $modalCierreAbierto = false;

    public string $fondoInicial = '0.00';

    public string $montoCierre = '';

    public string $observacionesCierre = '';

    /** Caja elegida en Caja y arqueo; null = la de la barra. */
    #[Locked]
    public ?int $cajaAperturaId = null;

    /** Turno elegido en Caja y arqueo; null = el de la barra. */
    #[Locked]
    public ?int $turnoCierreId = null;

    #[On('turno-modificado')]
    public function actualizar(): void
    {
        // Re-render reactivo
    }

    /** Clic en la caja de la barra: muestra su turno abierto, o que está cerrada o la usa otra persona. */
    public function verTurno(): void
    {
        $turno = $this->turnoActual();
        $this->mostrarDetalle($turno !== null && $this->turnoVisible($turno->id) ? $turno->id : null);
        $this->modalTurnoAbierto = true;
    }

    public function cerrarDetalleTurno(): void
    {
        $this->modalTurnoAbierto = false;
        $this->mostrarDetalle(null);
    }

    #[On('abrir-apertura-caja')]
    public function abrirModalApertura(?int $cajaId = null): void
    {
        $caja = $this->cajaParaAbrir($cajaId);

        if ($caja === null) {
            $this->avisar($cajaId === null ? __('No tienes una caja asignada en tu sucursal.') : __('Esa caja ya no está disponible.'), 'danger');

            return;
        }

        if ($caja->turnoActivo !== null) {
            $this->avisar(__(':caja ya tiene un turno abierto.', ['caja' => $caja->nombre]), 'danger');

            return;
        }

        $this->cerrarDetalleTurno();
        $this->resetValidation(['fondoInicial', 'caja_nombre']);
        $this->cajaAperturaId = $cajaId === null ? null : $caja->id;
        $this->fondoInicial = '0.00';
        $this->modalAperturaAbierto = true;
    }

    public function cerrarModalApertura(): void
    {
        $this->modalAperturaAbierto = false;
        $this->cajaAperturaId = null;
        $this->resetValidation(['fondoInicial', 'caja_nombre']);
    }

    public function ejecutarApertura(AbrirTurnoCaja $accion): void
    {
        $caja = $this->cajaParaAbrir($this->cajaAperturaId);

        if ($caja === null) {
            $this->avisar(__('No se encontró una caja activa para abrir turno.'), 'danger');

            return;
        }

        $normalizado = Decimal::normalizar($this->fondoInicial, Decimal::ESCALA_DINERO);

        if ($normalizado === null || Decimal::comparar($normalizado, '0', Decimal::ESCALA_DINERO) < 0) {
            $this->addError('fondoInicial', __('Ingresa un importe de fondo inicial válido.'));

            return;
        }

        try {
            $turno = $accion->ejecutar($this->actor(), $caja, $normalizado);
        } catch (ValidationException $e) {
            // El motivo se muestra en el modal (antes quedaba oculto y el botón «no hacía nada»).
            foreach ($e->errors() as $campo => $mensajes) {
                $this->addError($campo === 'monto_apertura' ? 'fondoInicial' : 'caja_nombre', $mensajes[0]);
            }

            return;
        }

        $this->modalAperturaAbierto = false;
        $this->cajaAperturaId = null;
        $this->dispatch('turno-modificado');
        $this->avisar(__('Turno #:id de :caja abierto con éxito.', ['id' => $turno->id, 'caja' => $caja->nombre]), 'success');
    }

    #[On('abrir-cierre-caja')]
    public function abrirModalCierre(?int $turnoId = null): void
    {
        $turno = $turnoId === null ? $this->turnoActual() : $this->turnoAbierto($turnoId);

        if ($turno === null) {
            $this->avisar(__('No hay un turno abierto para cerrar.'), 'danger');

            return;
        }

        if (! $turno->usuarioPuedeCerrar($this->actor())) {
            $this->avisar(__('No tienes autorización para cerrar este turno.'), 'danger');

            return;
        }

        $this->resetValidation(['montoCierre', 'observacionesCierre']);
        $this->turnoCierreId = $turnoId === null ? null : $turno->id;
        $this->montoCierre = $turno->calcularArqueo()['efectivo_esperado'];
        $this->observacionesCierre = '';
        $this->modalCierreAbierto = true;
    }

    public function cerrarModalCierre(): void
    {
        $this->modalCierreAbierto = false;
        $this->turnoCierreId = null;
        $this->reset('montoCierre', 'observacionesCierre');
        $this->resetValidation(['montoCierre', 'observacionesCierre']);
    }

    public function ejecutarCierre(CerrarTurnoCaja $accion): void
    {
        $turno = $this->turnoCierre();

        if ($turno === null) {
            $this->cerrarModalCierre();
            $this->avisar(__('Ese turno ya no está abierto.'), 'danger');

            return;
        }

        $normalizado = Decimal::normalizar($this->montoCierre, Decimal::ESCALA_DINERO);

        if ($normalizado === null || Decimal::comparar($normalizado, '0', Decimal::ESCALA_DINERO) < 0) {
            $this->addError('montoCierre', __('Ingresa un importe de efectivo contado válido.'));

            return;
        }

        try {
            $turno = $accion->ejecutar($this->actor(), $turno, $normalizado, $this->observacionesCierre);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $campo => $mensajes) {
                $this->addError($campo === 'observaciones' ? 'observacionesCierre' : 'montoCierre', $mensajes[0]);
            }

            return;
        }

        $arqueo = $turno->calcularArqueo($normalizado);
        $this->modalCierreAbierto = false;
        $this->turnoCierreId = null;
        $this->reset('montoCierre', 'observacionesCierre');
        $this->dispatch('turno-modificado');

        $mensajeDiferencia = match ($arqueo['estado_diferencia']) {
            'cuadrada' => __('Caja cuadrada.'),
            'sobrante' => __('Sobrante de :monto.', ['monto' => Decimal::bs($arqueo['diferencia'])]),
            'faltante' => __('Faltante de :monto.', ['monto' => Decimal::bs(ltrim($arqueo['diferencia'], '-'))]),
            default => '',
        };

        $this->avisar(__('Turno de caja #:id cerrado con éxito. :dif', [
            'id' => $turno->id,
            'dif' => $mensajeDiferencia,
        ]), 'success');
    }

    public function render(): View
    {
        $actor = $this->actor();

        if (! $actor->perteneceAEmpresa()) {
            return view('livewire.caja.control-caja-topbar', ['visible' => false]);
        }

        $caja = $this->cajaActual();
        $turno = $caja === null ? null : $this->turnoDe($caja);
        // Quien supervisa cajas puede tener varias abiertas: la barra muestra una y avisa del resto.
        $misTurnos = $actor->supervisaCajas() ? app(CajaOperacion::class)->turnosAbiertosDe($actor) : collect();
        $turnoCierre = $this->modalCierreAbierto ? $this->turnoCierre()?->loadMissing(['caja', 'sucursal:id,nombre', 'usuarioApertura:id,name']) : null;

        return view('livewire.caja.control-caja-topbar', [
            ...($this->modalTurnoAbierto ? $this->datosDetalle() : ['turnoDetalle' => null]),
            'visible' => true,
            'caja' => $caja,
            // «Ir a la caja» abre «Mi caja» para todos. Quien supervisa la ve con la caja de la barra (Arqueo vuelve a
            // validar el id contra su alcance); el resto ve siempre la suya, así que va a la ruta sin parámetros.
            'enlaceCaja' => $caja === null ? null : ($actor->supervisaCajas()
                ? route('caja', ['vista' => Arqueo::VISTA_MI_CAJA, 'caja' => $caja->id])
                : route('caja')),
            'turno' => $turno,
            'otrosTurnos' => $misTurnos->reject(fn (TurnoCaja $t): bool => $t->id === $turno?->id)->values(),
            'misTurnos' => $misTurnos,
            'cajaApertura' => $this->modalAperturaAbierto ? $this->cajaParaAbrir($this->cajaAperturaId)?->loadMissing('sucursal:id,nombre') : null,
            'turnoCierre' => $turnoCierre,
            'arqueoCierre' => $turnoCierre?->calcularArqueo($this->montoCierre),
        ]);
    }

    private function cajaActual(): ?Caja
    {
        return app(CajaOperacion::class)->cajaHabitual($this->actor());
    }

    /**
     * Turnos que muestra el popup: quien supervisa, los de su alcance; quien usa su caja, el que puede operar o uno en
     * el que trabajó. El turno individual de otra persona no muestra sus importes.
     */
    private function turnoVisible(int $turnoId): bool
    {
        $actor = $this->actor();
        $turno = TurnoCaja::withoutGlobalScopes()->where('empresa_id', $actor->empresa_id)->find($turnoId);

        if ($turno === null) {
            return false;
        }

        return $actor->supervisaCajas()
            ? $actor->alcanzaSucursal((int) $turno->sucursal_id)
            : $turno->usuarioPuedeOperar($actor) || ReporteCaja::turnosDeUsuario($actor)->whereKey($turnoId)->exists();
    }

    /**
     * Caja a abrir: la de la barra o, para quien supervisa, una caja activa de su alcance.
     * Quien usa su caja solo abre la suya: otra caja enviada por la solicitud no se acepta.
     */
    private function cajaParaAbrir(?int $cajaId): ?Caja
    {
        $actor = $this->actor();

        if ($cajaId === null) {
            return $this->cajaActual();
        }

        if (! $actor->supervisaCajas()) {
            $propia = $this->cajaActual();

            return $propia?->id === $cajaId ? $propia : null;
        }

        $caja = Caja::withoutGlobalScopes()->where('empresa_id', $actor->empresa_id)->where('activa', true)->find($cajaId);

        return $caja !== null && $actor->alcanzaSucursal((int) $caja->sucursal_id) ? $caja : null;
    }

    private function turnoActual(): ?TurnoCaja
    {
        $caja = $this->cajaActual();

        return $caja === null ? null : $this->turnoDe($caja);
    }

    private function turnoDe(Caja $caja): ?TurnoCaja
    {
        return TurnoCaja::withoutGlobalScopes()
            ->where('empresa_id', $caja->empresa_id)
            ->where('caja_id', $caja->id)
            ->where('estado', 'abierto')
            ->first();
    }

    /** Turno abierto de la empresa del usuario; quién puede cerrarlo lo decide usuarioPuedeCerrar. */
    private function turnoAbierto(int $turnoId): ?TurnoCaja
    {
        return TurnoCaja::withoutGlobalScopes()
            ->where('empresa_id', $this->actor()->empresa_id)
            ->where('estado', 'abierto')
            ->find($turnoId);
    }

    private function turnoCierre(): ?TurnoCaja
    {
        return $this->turnoCierreId === null ? $this->turnoActual() : $this->turnoAbierto($this->turnoCierreId);
    }

    private function actor(): User
    {
        /** @var User */
        return Auth::user();
    }
}
