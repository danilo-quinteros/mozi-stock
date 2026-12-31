<?php

namespace App\Livewire\Contactos;

use App\Domain\Ventas\Actions\GuardarCliente;
use App\Livewire\Concerns\DatosCliente;
use App\Livewire\Concerns\RecuerdaListado;
use App\Models\Cliente;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Crear y editar un cliente en página aparte, por la cantidad de datos. En pedidos y POS el alta rápida sigue en una
 * ventana encima de la venta (EligeCliente), para no salir de ella. Un cliente de otra empresa responde 404 por el
 * EmpresaScope del enlace de ruta; GuardarCliente vuelve a autorizar y valida todo.
 */
class ClienteFormulario extends Component
{
    use DatosCliente, RecuerdaListado;

    #[Locked]
    public ?int $clienteId = null;

    /** Se abrió desde la ficha: al terminar se vuelve a ella y no al directorio. */
    #[Locked]
    public bool $desdeFicha = false;

    public string $clienteNombre = '';

    public string $clienteDocumento = '';

    public string $clienteTelefono = '';

    public string $clienteCorreo = '';

    public function mount(?Cliente $cliente = null): void
    {
        $this->recordarListado();

        if ($cliente === null || ! $cliente->exists) {
            $this->authorize('create', Cliente::class);

            return;
        }

        $this->authorize('update', $cliente);
        $this->desdeFicha = request()->query('desde') === 'ficha';
        $this->clienteId = $cliente->id;
        $this->clienteNombre = $cliente->nombre;
        $this->clienteDocumento = (string) $cliente->documento;
        $this->clienteTelefono = (string) $cliente->telefono;
        $this->clienteCorreo = (string) $cliente->correo;
        $this->cargarDatosCliente($cliente);
    }

    public function guardar(GuardarCliente $accion): void
    {
        $this->resetValidation();
        $datos = [
            'nombre' => $this->clienteNombre, 'documento' => $this->clienteDocumento,
            'telefono' => $this->clienteTelefono, 'correo' => $this->clienteCorreo,
        ] + $this->datosCliente();

        if ($this->clienteId === null) {
            $cliente = $accion->crear($this->actor(), $datos);
            // Un segundo envío antes de salir de la página actualiza este cliente, no registra otro igual.
            $this->clienteId = $cliente->id;
            session()->flash('aviso', __('Cliente :nombre registrado.', ['nombre' => $cliente->nombre]));
        } else {
            $cliente = $accion->actualizar($this->actor(), Cliente::query()->findOrFail($this->clienteId), $datos);
            session()->flash('aviso', __('Datos de :nombre actualizados.', ['nombre' => $cliente->nombre]));
        }

        $this->redirect($this->destino(), navigate: false);
    }

    public function render(): View
    {
        return view('livewire.contactos.cliente-formulario', ['volver' => $this->destino()])
            ->title($this->clienteId === null ? __('Nuevo cliente') : __('Editar cliente'));
    }

    private function destino(): string
    {
        return $this->desdeFicha ? route('clientes.ver', $this->clienteId) : route('clientes.index', $this->listado);
    }

    private function actor(): User
    {
        /** @var User */
        return Auth::user();
    }
}
