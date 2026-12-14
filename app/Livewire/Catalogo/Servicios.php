<?php

namespace App\Livewire\Catalogo;

use App\Domain\Catalogo\Consultas\ListadoProductos;
use App\Enums\Capacidad;
use App\Enums\Permiso;
use App\Livewire\Concerns\MuestraAvisos;
use App\Models\Categoria;
use App\Models\Producto;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Inventario → Servicios (ESPECIFICACION_SERVICIOS.md § 3): los servicios de la empresa con precio, categoría y estado,
 * sin columnas ni filtros de stock. Usa la consulta del catálogo (ListadoProductos) con servicios = true, así que el
 * filtro por empresa y la búsqueda son los mismos. La ruta exige la capacidad Servicios.
 */
#[Title('Servicios')]
class Servicios extends Component
{
    use MuestraAvisos, WithPagination;

    #[Url(as: 'q', except: '')]
    public string $buscar = '';

    #[Url(except: '')]
    public string $categoria = '';

    public function mount(): void
    {
        $this->authorize('capacidad', Capacidad::Servicios);
        $this->authorize('viewAny', Producto::class);

        if (is_string($mensaje = session('aviso'))) {
            $this->avisar($mensaje);
        }
    }

    public function updated(string $propiedad): void
    {
        if (in_array($propiedad, ['buscar', 'categoria'], true)) {
            $this->resetPage();
        }
    }

    public function render(): View
    {
        $actor = $this->actor();
        $categoriaId = ctype_digit($this->categoria) ? (int) $this->categoria : null;

        return view('livewire.catalogo.servicios', [
            // Sin sucursal: un servicio no tiene saldo que mostrar.
            'servicios' => ListadoProductos::consulta((int) $actor->empresa_id, null, $this->buscar, $categoriaId, servicios: true)->paginate(25),
            'categorias' => Categoria::query()->orderBy('nombre')->get(['id', 'nombre']),
            'administra' => $actor->tienePermiso(Permiso::ProductosGestionar),
        ]);
    }

    private function actor(): User
    {
        /** @var User */
        return Auth::user();
    }
}
