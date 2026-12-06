<?php

namespace App\Livewire\ListasCompartidas;

use App\Domain\ListasCompartidas\Lineas;
use App\Domain\ListasCompartidas\Listas;
use App\Livewire\Concerns\MuestraAvisos;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * «Compras a Cyclone» (distribuidora) o «Ventas a distribuidoras» (Cyclone): las listas de la empresa, primero las que
 * esperan algo de ella (ESPECIFICACION_LISTAS_COMPARTIDAS.md § 2). Solo lectura; cada lista se atiende en su página.
 */
class Bandeja extends Component
{
    use MuestraAvisos, WithPagination;

    #[Locked]
    public string $lado;

    #[Url(as: 'ver')]
    public string $filtro = 'atender';

    public function mount(): void
    {
        $this->lado = Listas::lado($this->actor()) ?? abort(403);

        if (is_string($mensaje = session('aviso'))) {
            $this->avisar($mensaje);
        }
    }

    public function updatedFiltro(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        $actor = $this->actor();
        $consulta = $this->filtro === 'todas' ? Listas::delLado($actor, $this->lado) : Listas::porAtender($actor, $this->lado);
        $titulo = $this->lado === Listas::LADO_CYCLONE ? __('Ventas a distribuidoras') : __('Compras a Cyclone');

        return view('livewire.listas-compartidas.bandeja', [
            'titulo' => $titulo,
            'cyclone' => $this->lado === Listas::LADO_CYCLONE,
            'porAtender' => Listas::porAtender($actor, $this->lado)->count(),
            'listas' => $consulta->with(['empresaCyclone:id,nombre', 'empresaDistribuidora:id,nombre', 'pedido:id,estado'])
                ->orderByDesc('updated_at')->orderByDesc('id')->paginate(25),
            'total' => fn ($lista): string => Lineas::total($lista->lineas),
        ])->title($titulo);
    }

    private function actor(): User
    {
        /** @var User */
        return Auth::user();
    }
}
