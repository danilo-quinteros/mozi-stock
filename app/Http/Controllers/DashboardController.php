<?php

namespace App\Http\Controllers;

use App\Domain\Catalogo\Consultas\ListadoProductos;
use App\Domain\Creditos\Consultas\CuentasPorCobrar;
use App\Domain\Inventario\Consultas\ReporteVencimientos;
use App\Domain\Inventario\Consultas\StockNegativo;
use App\Domain\Reportes\Consultas\Cobros;
use App\Domain\Reportes\Consultas\PanelInicio;
use App\Domain\Reportes\Consultas\VentasPeriodo;
use App\Domain\Reportes\Periodo;
use App\Domain\Tenancy\GuiaConfiguracion;
use App\Enums\Capacidad;
use App\Enums\EstadoPagoSaas;
use App\Enums\Permiso;
use App\Models\OperacionInventario;
use App\Models\PagoSaas;
use App\Models\Producto;
use App\Models\Sucursal;
use App\Models\Suscripcion;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Inicio de la empresa. Mientras el administrador no termina la guía de configuración solo se
 * muestra la guía. Después, un panel corto por rol (index.html): el administrador ve su empresa
 * o la sucursal fijada en el menú; el vendedor, su propia actividad y su sucursal asignada.
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request): View|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->esSuperadmin() && config('mozistock.deployment_mode') === 'saas') {
            return redirect()->route('admin.panel');
        }

        if (! $user->perteneceAEmpresa()) {
            return view('sin-empresa');
        }

        // Se calcula completa (no solo pendiente()) para que al terminar el último paso el panel aparezca en la misma visita.
        // Si solo falta la facturación SIAT, el panel se muestra igual, con la guía resumida encima.
        $guia = GuiaConfiguracion::para($user);

        if ($guia !== null && ! $guia['soloSiat']) {
            return view('dashboard', ['empresa' => $user->empresa, 'guiaPendiente' => true]);
        }

        // Aviso de vencimiento en el panel (§ 8.5), solo para administradores y en modo saas.
        $suscripcion = $user->esAdministrador() && config('mozistock.deployment_mode') === 'saas' ? Suscripcion::query()->first() : null;

        return view('dashboard', [
            'empresa' => $user->empresa,
            'guiaPendiente' => false,
            'guiaSiat' => $guia !== null,
            'suscripcion' => $suscripcion,
            'comprobanteEnRevision' => $suscripcion !== null && PagoSaas::query()->where('estado', EstadoPagoSaas::Pendiente)->exists(),
            // Panel de administración con reportes.ver, acotado a su alcance (ESPECIFICACION_PERMISOS.md § 10 y P7).
            'panel' => $user->tienePermiso(Permiso::ReportesVer) ? $this->administrador($user) : $this->vendedor($user),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function administrador(User $user): array
    {
        $empresaId = (int) $user->empresa_id;
        $sucursalId = $user->sucursalActivaId();
        $hoy = Periodo::hoy();

        return [
            'sucursal' => $sucursalId === null ? null : Sucursal::query()->whereKey($sucursalId)->value('nombre'),
            'cobros' => Cobros::resumen($empresaId, $hoy, $sucursalId)['cobrado'],
            'ventas' => VentasPeriodo::totales($empresaId, $hoy, $sucursalId),
            'porCobrar' => CuentasPorCobrar::resumen($empresaId, $sucursalId),
            'negativos' => $this->negativos($user, $sucursalId),
            'materiasNegativas' => $this->materiasNegativas($user, $sucursalId),
            // Productos activos con precio 0 (p. ej. recién agregados de Cyclone): se avisan para no venderlos gratis.
            'sinPrecio' => ListadoProductos::contarSinPrecio($empresaId),
            'serie' => PanelInicio::cobrosPorDia($empresaId, $sucursalId),
            'ultimas' => PanelInicio::ultimasVentas($empresaId, $sucursalId),
            'reponer' => PanelInicio::reponer($empresaId, $sucursalId),
            // Las materias primas, aparte y solo para el administrador: a una sucursal no le sirven (null = no se muestran).
            'reponerMaterias' => $user->esAdministrador() && Gate::forUser($user)->allows('usar-produccion')
                ? PanelInicio::reponer($empresaId, $sucursalId, Producto::CLASE_MATERIA_PRIMA) : null,
            'masVendidos' => PanelInicio::masVendidos($empresaId, $sucursalId),
            // Lotes y vencimientos § 4: una consulta, solo con la capacidad (y la Policy del reporte).
            'lotes' => Gate::forUser($user)->allows('analizar-lotes')
                ? ReporteVencimientos::resumen($empresaId, $sucursalId) : null,
        ];
    }

    /**
     * Todo usuario con rol tiene sucursal (users_usuario_rol_check); quien trabaja en todas ve la que eligió.
     *
     * @return array<string, mixed>
     */
    private function vendedor(User $user): array
    {
        $empresaId = (int) $user->empresa_id;
        $sucursalId = (int) ($user->sucursalActivaId() ?? $user->sucursal_id);

        return [
            'sucursal' => Sucursal::query()->whereKey($sucursalId)->value('nombre'),
            'actividad' => PanelInicio::actividadDeHoy($empresaId, $sucursalId, $user->id),
            'pedidos' => PanelInicio::pedidosPendientes($empresaId, $sucursalId),
            'negativos' => $this->negativos($user, $sucursalId),
            'materiasNegativas' => $this->materiasNegativas($user, $sucursalId),
            'serie' => PanelInicio::ventasPorDia($empresaId, $sucursalId, $user->id),
            'ultimas' => PanelInicio::ultimasVentas($empresaId, $sucursalId, $user->id),
            'reponer' => PanelInicio::reponer($empresaId, $sucursalId),
            'masVendidos' => PanelInicio::masVendidos($empresaId, $sucursalId),
        ];
    }

    /**
     * Aviso de stock negativo, solo para quien puede corregirlo (permiso «Registrar ajustes»), en su sucursal.
     *
     * @return list<array{sucursal_id: int, sucursal: string, productos: int}>
     */
    private function negativos(User $user, ?int $sucursalId): array
    {
        return $user->can('create', OperacionInventario::class) ? StockNegativo::porSucursal((int) $user->empresa_id, $sucursalId) : [];
    }

    /**
     * Lo mismo con las materias primas usadas sin stock registrado, para quien gestiona Producción (el gate exige la
     * capacidad: las demás empresas no hacen esta consulta).
     *
     * @return list<array{sucursal_id: int, sucursal: string, productos: int}>
     */
    private function materiasNegativas(User $user, ?int $sucursalId): array
    {
        return Gate::forUser($user)->allows('usar-produccion')
            ? StockNegativo::porSucursal((int) $user->empresa_id, $sucursalId, Producto::CLASE_MATERIA_PRIMA) : [];
    }
}
