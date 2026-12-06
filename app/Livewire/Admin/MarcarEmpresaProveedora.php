<?php

namespace App\Livewire\Admin;

use App\Domain\CatalogoExterno\Actions\DescargarCatalogoCentral;
use App\Domain\ListasCompartidas\Actions\MarcarEmpresaProveedora as Marcar;
use App\Domain\ListasCompartidas\SocioCyclone;
use App\Models\Empresa;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Throwable;

/**
 * Ventana «Marcar como Cyclone» de Superadmin › Empresas (ESPECIFICACION_LISTAS_COMPARTIDAS.md § 4.1).
 * Se abre con el evento `marcar-cyclone` desde la fila de la empresa.
 */
class MarcarEmpresaProveedora extends Component
{
    #[Locked]
    public ?int $empresaId = null;

    /** Tras marcar, la ventana ofrece «Actualizar el catálogo ahora». */
    #[Locked]
    public bool $recienMarcada = false;

    public ?string $resultado = null;

    #[On('marcar-cyclone')]
    public function abrir(int $empresa): void
    {
        $modelo = Empresa::query()->findOrFail($empresa);
        $this->authorize('marcarComoProveedora', $modelo);

        $this->empresaId = $modelo->id;
        $this->recienMarcada = false;
        $this->resultado = null;
        $this->resetValidation();
    }

    public function marcar(Marcar $accion): void
    {
        $empresa = $this->empresa();
        $proveedor = SocioCyclone::proveedor();

        if ($proveedor === null) {
            $this->addError('empresa', __('No existe el proveedor Cyclone. Descarga primero su catálogo.'));

            return;
        }

        $accion->marcar($this->actor(), $empresa, $proveedor);
        $this->recienMarcada = true;
        $this->dispatch('proveedora-cambiada');
    }

    public function desmarcar(Marcar $accion): void
    {
        $empresa = $this->empresa();
        $proveedor = SocioCyclone::proveedor();

        if ($proveedor !== null && SocioCyclone::empresaId() === $empresa->id) {
            $accion->desmarcar($this->actor(), $proveedor);
        }

        $this->cerrar();
        $this->dispatch('proveedora-cambiada');
    }

    public function actualizarCatalogo(DescargarCatalogoCentral $descargador): void
    {
        $empresa = $this->empresa();
        $proveedor = SocioCyclone::proveedor();

        if ($proveedor === null || SocioCyclone::empresaId() !== $empresa->id) {
            return;
        }

        try {
            $res = $descargador->ejecutar($proveedor);
            $this->resultado = __('Catálogo actualizado: :procesados productos, :nuevos nuevos, :actualizados actualizados y :descontinuados no disponibles.', $res);
        } catch (Throwable $e) {
            report($e);
            $this->resultado = __('No se pudo actualizar el catálogo. Inténtalo otra vez con «Descargar catálogo Cyclone».');
        }
    }

    public function cerrar(): void
    {
        $this->reset('empresaId', 'recienMarcada', 'resultado');
        $this->resetValidation();
    }

    public function render(): View
    {
        $empresa = $this->empresaId === null ? null : Empresa::query()->find($this->empresaId);

        return view('livewire.admin.marcar-empresa-proveedora', [
            'empresa' => $empresa,
            'esCyclone' => $empresa !== null && SocioCyclone::empresaId() === $empresa->id,
        ]);
    }

    private function empresa(): Empresa
    {
        $empresa = Empresa::query()->findOrFail($this->empresaId);
        $this->authorize('marcarComoProveedora', $empresa);

        return $empresa;
    }

    private function actor(): User
    {
        /** @var User */
        return Auth::user();
    }
}
