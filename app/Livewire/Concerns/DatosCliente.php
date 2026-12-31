<?php

namespace App\Livewire\Concerns;

use App\Models\Cliente;

/**
 * Datos opcionales del cliente que se piden en «Más datos del cliente» (categoría, ciudad, municipio, zona y
 * dirección), iguales en los tres formularios: directorio, ficha y alta rápida de pedidos y POS. Los campos están en
 * livewire/contactos/partials/mas-datos-cliente; GuardarCliente los valida.
 */
trait DatosCliente
{
    public string $clienteCategoria = '';

    public string $clienteCiudad = '';

    public string $clienteMunicipio = '';

    public string $clienteZona = '';

    public string $clienteDireccion = '';

    protected function limpiarDatosCliente(): void
    {
        $this->reset('clienteCategoria', 'clienteCiudad', 'clienteMunicipio', 'clienteZona', 'clienteDireccion');
    }

    protected function cargarDatosCliente(Cliente $cliente): void
    {
        $this->clienteCategoria = (string) $cliente->categoria?->value;
        $this->clienteCiudad = (string) $cliente->ciudad;
        $this->clienteMunicipio = (string) $cliente->municipio;
        $this->clienteZona = (string) $cliente->zona;
        $this->clienteDireccion = (string) $cliente->direccion;
    }

    /**
     * @return array{categoria: string, ciudad: string, municipio: string, zona: string, direccion: string}
     */
    protected function datosCliente(): array
    {
        return [
            'categoria' => $this->clienteCategoria, 'ciudad' => $this->clienteCiudad, 'municipio' => $this->clienteMunicipio,
            'zona' => $this->clienteZona, 'direccion' => $this->clienteDireccion,
        ];
    }
}
