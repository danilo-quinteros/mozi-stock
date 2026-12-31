<?php

namespace App\Livewire\Contactos;

use App\Domain\Contactos\Consultas\ListadoClientes;
use App\Domain\Reportes\Periodo;
use App\Livewire\Concerns\MuestraAvisos;
use App\Models\Cliente;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Directorio de clientes (clientes.html V3). Se registran y editan en su propia página (ClienteFormulario); el vendedor
 * solo ve el historial de ventas de su sucursal.
 */
#[Title('Clientes')]
class Clientes extends Component
{
    use MuestraAvisos, WithPagination;

    #[Url(as: 'q', except: '')]
    public string $buscar = '';

    public function mount(): void
    {
        $this->authorize('viewAny', Cliente::class);

        if (is_string($mensaje = session('aviso'))) {
            $this->avisar($mensaje);
        }
    }

    public function updatedBuscar(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        $actor = $this->actor();
        $sucursalId = $actor->sucursalActivaId();
        $clientes = ListadoClientes::consulta((int) $actor->empresa_id, $this->buscar, $sucursalId)->paginate(25);

        return view('livewire.contactos.clientes', [
            'clientes' => $clientes,
            'resumen' => ListadoClientes::resumen((int) $actor->empresa_id, Periodo::mesActual(), $sucursalId),
            'empresa' => $actor->empresa?->nombre,
            // Las filas vienen de la consulta, no son modelos Cliente (la política «update» no las reconoce), y todas son de
            // su empresa: editar exige el mismo permiso que registrar. ClienteFormulario vuelve a autorizar cada cliente.
            'puedeEditar' => $actor->can('create', Cliente::class),
            // «Editar» las lleva para volver a la misma búsqueda y página (RecuerdaListado).
            'parametros' => array_filter(['q' => trim($this->buscar), 'page' => $clientes->currentPage() > 1 ? $clientes->currentPage() : null]),
        ]);
    }

    private function actor(): User
    {
        /** @var User */
        return Auth::user();
    }
}
