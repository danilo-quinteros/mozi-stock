<?php

namespace App\Livewire\Empresa;

use App\Domain\Identidad\Actions\EliminarRol;
use App\Domain\Identidad\Actions\GuardarRol;
use App\Domain\Suscripciones\CupoSuscripcion;
use App\Enums\Permiso;
use App\Enums\TipoCuenta;
use App\Livewire\Concerns\MuestraAvisos;
use App\Models\Rol;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Gestión → Usuarios (ESPECIFICACION_PERMISOS.md § 8): pestañas Usuarios y Roles. Solo el administrador
 * de la empresa (UserPolicy y RolPolicy); las acciones de dominio vuelven a autorizar y validar todo. Los usuarios se crean
 * y editan en su propia página (UsuarioFormulario).
 */
#[Title('Usuarios')]
class Usuarios extends Component
{
    use MuestraAvisos, WithPagination;

    #[Url(as: 'q', except: '')]
    public string $buscar = '';

    #[Url(except: 'usuarios')]
    public string $pestana = 'usuarios';

    public function mount(): void
    {
        $this->authorize('viewAny', User::class);

        if (is_string($mensaje = session('aviso'))) {
            $this->avisar($mensaje);
        }

        if (! in_array($this->pestana, ['usuarios', 'roles'], true)) {
            $this->pestana = 'usuarios';
        }
    }

    public function updatedBuscar(): void
    {
        $this->resetPage();
    }

    /** Copia del rol para partir de ella (§ 6.5); se abre su formulario. */
    public function duplicarRol(int $id, GuardarRol $accion): void
    {
        $copia = $accion->duplicar($this->actor(), $this->rolDeEmpresa($id));
        session()->flash('aviso', __('Rol «:nombre» creado. Ajusta su nombre y sus permisos.', ['nombre' => $copia->nombre]));
        $this->redirectRoute('usuarios.roles.editar', ['rol' => $copia->id], navigate: false);
    }

    public function eliminarRol(int $id, EliminarRol $accion): void
    {
        $rol = $this->rolDeEmpresa($id);
        $accion->ejecutar($this->actor(), $rol);
        $this->avisar(__('Rol «:nombre» eliminado.', ['nombre' => $rol->nombre]));
    }

    public function render(): View
    {
        $actor = $this->actor();
        $empresaId = (int) $actor->empresa_id;
        $conteo = User::query()
            ->where('empresa_id', $empresaId)
            ->where('activo', true)
            ->selectRaw('count(*) as activos')
            ->selectRaw('sum(case when tipo = ? then 1 else 0 end) as administradores', [TipoCuenta::Administrador->value])
            ->selectRaw('sum(case when tipo = ? then 1 else 0 end) as con_rol', [TipoCuenta::Usuario->value])
            ->toBase()
            ->first();

        $roles = Rol::query()
            ->where('empresa_id', $empresaId)
            // «Vender sin stock» ya no se asigna: lo que quedó guardado de antes no cuenta.
            ->withCount(['usuarios', 'permisos' => fn ($q) => $q->where('permiso', '<>', Permiso::VentasSinStock->value)])
            ->orderBy('nombre')
            ->get();
        $usuarios = $this->pestana !== 'usuarios' ? null : User::query()
            ->where('empresa_id', $empresaId)
            ->with(['sucursal:id,nombre', 'caja:id,nombre', 'rol:id,nombre',
                'permisosExtra' => fn ($q) => $q->select(['user_id', 'permiso'])->where('permiso', '<>', Permiso::VentasSinStock->value)])
            ->buscar(trim($this->buscar))
            ->orderByDesc('activo')
            ->orderBy('name')
            ->paginate(25);

        return view('livewire.empresa.usuarios', [
            'usuarios' => $usuarios,
            // «Editar» las lleva para volver a la misma búsqueda y página (RecuerdaListado).
            'parametros' => array_filter(['q' => trim($this->buscar), 'page' => $usuarios !== null && $usuarios->currentPage() > 1 ? $usuarios->currentPage() : null]),
            'conteo' => $conteo,
            'roles' => $roles,
            'administradores' => (int) $conteo->administradores,
            'cupo' => CupoSuscripcion::resumen($empresaId)['usuarios'],
        ]);
    }

    /** Solo roles de la empresa del administrador; cualquier otro ID responde 404. */
    private function rolDeEmpresa(int $id): Rol
    {
        return Rol::query()->where('empresa_id', $this->actor()->empresa_id)->findOrFail($id);
    }

    private function actor(): User
    {
        /** @var User */
        return Auth::user();
    }
}
