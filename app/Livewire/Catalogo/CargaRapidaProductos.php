<?php

namespace App\Livewire\Catalogo;

use App\Domain\Catalogo\Actions\ConfirmarImportacionProductos;
use App\Domain\Catalogo\Actions\PrepararCargaRapida;
use App\Livewire\Concerns\MuestraAvisos;
use App\Models\ImportacionProducto;
use App\Models\Producto;
use App\Models\Sucursal;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Carga rápida de productos: una tabla con nombre, precio de venta, stock actual y código de barras, para el negocio
 * que no tiene su lista en Excel y quiere vender el mismo día. Un solo botón «Guardar productos»:
 *
 * - si alguna fila tiene errores, se marcan en la tabla y no se guarda nada;
 * - si hay avisos (un nombre repetido, un código que ya existe), se muestran y hay que pulsar de nuevo sin cambiar
 *   nada para guardar;
 * - si no, se guarda en una sola operación.
 *
 * Las reglas y la escritura son las de la importación (PrepararCargaRapida → ConfirmarImportacionProductos).
 */
#[Title('Carga rápida de productos')]
class CargaRapidaProductos extends Component
{
    use MuestraAvisos;

    public const FILAS_INICIALES = 20;

    public const FILAS_MAS = 10;

    /** @var list<array{nombre: string, precio: string, stock: string, codigo: string}> */
    public array $filas = [];

    public string $sucursal_id = '';

    /** Última revisión creada por esta pantalla: se cancela al revisar de nuevo y se confirma al guardar. */
    #[Locked]
    public ?int $importacionId = null;

    /** Huella de lo revisado con avisos: al pulsar de nuevo sin cambios se guarda. */
    #[Locked]
    public ?string $revisado = null;

    /** @var array<int, array{estado: string, errores: list<string>, advertencias: list<string>}> índice de fila => resultado */
    #[Locked]
    public array $observaciones = [];

    /** @var array<string, mixed>|null */
    #[Locked]
    public ?array $resultado = null;

    public function mount(): void
    {
        $this->authorize('create', Producto::class);
        $this->filas = self::vacias(self::FILAS_INICIALES);

        $sucursales = Sucursal::query()->where('activa', true)->pluck('id');
        $propia = $this->actor()->sucursal_id;

        if ($sucursales->count() > 1 && $propia !== null && $sucursales->contains($propia)) {
            $this->sucursal_id = (string) $propia;
        }
    }

    public function agregarFilas(): void
    {
        $faltan = PrepararCargaRapida::MAX_FILAS - count($this->filas);
        $this->filas = [...$this->filas, ...self::vacias(min(self::FILAS_MAS, max(0, $faltan)))];
    }

    public function quitarFila(int $indice): void
    {
        if (! isset($this->filas[$indice])) {
            return;
        }

        array_splice($this->filas, $indice, 1);

        if (count($this->filas) === 0) {
            $this->filas = self::vacias(1);
        }

        $this->observaciones = [];
        $this->revisado = null;
    }

    public function guardar(PrepararCargaRapida $preparar, ConfirmarImportacionProductos $confirmar): void
    {
        if ($this->resultado !== null) {
            return;
        }

        $this->resetErrorBag();
        $huella = hash('sha256', json_encode([$this->filas, $this->sucursal_id], JSON_THROW_ON_ERROR));
        $anterior = $this->importacionId === null ? null : ImportacionProducto::query()->find($this->importacionId);

        // Segunda pulsación sin cambios después de ver los avisos: se guarda lo ya revisado.
        if ($anterior !== null && $this->revisado === $huella && $anterior->estado === ImportacionProducto::REVISION) {
            $this->confirmar($confirmar, $anterior);

            return;
        }

        $importacion = $preparar->crear($this->actor(), $this->filas, $this->sucursal_id === '' ? null : (int) $this->sucursal_id, $this->importacionId);
        $this->importacionId = $importacion->id;
        $this->observaciones = $this->leerObservaciones($importacion);
        $resumen = $importacion->resumen ?? [];

        if (($resumen['errores'] ?? 0) > 0) {
            $this->revisado = null;
            $this->dispatch('carga-rapida-revisada');
            $this->addError('filas', trans_choice('{1} Corrige la fila marcada en rojo y vuelve a guardar. No se guardó nada.|[2,*] Corrige las :n filas marcadas en rojo y vuelve a guardar. No se guardó nada.', $resumen['errores'], ['n' => $resumen['errores']]));

            return;
        }

        if (($resumen['advertencias'] ?? 0) + ($resumen['existentes'] ?? 0) > 0) {
            $this->revisado = $huella;
            $this->dispatch('carga-rapida-revisada');

            return;
        }

        $this->confirmar($confirmar, $importacion);
    }

    public function nuevaCarga(): void
    {
        $this->reset('importacionId', 'revisado', 'observaciones', 'resultado');
        $this->filas = self::vacias(self::FILAS_INICIALES);
    }

    public function render(): View
    {
        $importacion = $this->importacionId === null ? null : ImportacionProducto::query()->find($this->importacionId, ['id', 'resumen']);

        return view('livewire.catalogo.carga-rapida-productos', [
            'sucursales' => Sucursal::query()->where('activa', true)->orderBy('nombre')->get(['id', 'nombre']),
            'conAvisos' => $this->revisado !== null,
            'resumen' => $importacion->resumen ?? [],
            'puedeVender' => Gate::allows('permiso', 'ventas.vender'),
            'guardados' => $this->resultado === null || $importacion === null ? [] : $this->guardados($importacion),
        ]);
    }

    /**
     * Lo que se guardó, para verlo en el resultado: las filas que crearon producto, en el orden de la pantalla, con el
     * nombre, el precio y el stock inicial ya validados. Una consulta (como máximo MAX_FILAS filas).
     *
     * @return list<array{nombre: string, precio: string|null, stock: string|null}>
     */
    private function guardados(ImportacionProducto $importacion): array
    {
        $guardados = [];

        foreach ($importacion->filas()->whereNotNull('producto_id')->orderBy('fila')->get(['fila', 'normalizado']) as $fila) {
            $datos = $fila->normalizado ?? [];
            $guardados[] = [
                'nombre' => (string) ($datos['nombre'] ?? ''),
                'precio' => isset($datos['precio_consumidor']) ? (string) $datos['precio_consumidor'] : null,
                'stock' => isset($datos['stock']) ? (string) $datos['stock'] : null,
            ];
        }

        return $guardados;
    }

    private function confirmar(ConfirmarImportacionProductos $confirmar, ImportacionProducto $importacion): void
    {
        try {
            $resultado = $confirmar->ejecutar($this->actor(), $importacion, false, (string) ($importacion->resumen['firma'] ?? ''));
        } catch (ValidationException $e) {
            // El catálogo cambió mientras tanto: se muestra el resultado actualizado y hay que volver a guardar.
            $this->observaciones = $this->leerObservaciones($importacion->refresh());
            $this->revisado = null;
            $this->dispatch('carga-rapida-revisada');
            $this->addError('filas', collect($e->errors())->flatten()->first() ?? __('Revisa las filas y vuelve a guardar.'));

            return;
        }

        $this->resultado = $resultado;
        $this->observaciones = [];
        $this->revisado = null;
        $creados = (int) ($resultado['creados'] ?? 0);
        $this->avisar(trans_choice('{1} Se guardó 1 producto.|[2,*] Se guardaron :total productos.', $creados, ['total' => $creados]));
    }

    /**
     * @return array<int, array{estado: string, errores: list<string>, advertencias: list<string>}>
     */
    private function leerObservaciones(ImportacionProducto $importacion): array
    {
        $observaciones = [];

        foreach ($importacion->filas()->orderBy('fila')->get(['fila', 'estado', 'errores', 'advertencias']) as $fila) {
            $observaciones[$fila->fila - 1] = [
                'estado' => (string) $fila->estado,
                'errores' => $fila->errores ?? [],
                'advertencias' => $fila->advertencias ?? [],
            ];
        }

        return $observaciones;
    }

    /**
     * @return list<array{nombre: string, precio: string, stock: string, codigo: string}>
     */
    private static function vacias(int $cantidad): array
    {
        return array_fill(0, $cantidad, ['nombre' => '', 'precio' => '', 'stock' => '', 'codigo' => '']);
    }

    private function actor(): User
    {
        /** @var User */
        return Auth::user();
    }
}
