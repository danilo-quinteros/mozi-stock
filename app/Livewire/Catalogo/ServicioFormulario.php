<?php

namespace App\Livewire\Catalogo;

use App\Domain\Catalogo\Actions\GuardarServicio;
use App\Enums\Capacidad;
use App\Models\Categoria;
use App\Models\Producto;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Formulario reducido de servicio (ESPECIFICACION_SERVICIOS.md § 4): el mismo estilo que el de productos, solo con
 * datos y precios. Toda la regla vive en GuardarServicio y GuardarProducto; el servicio se resuelve con el scope de
 * empresa y solo si es servicio (un producto no se edita por aquí, P4).
 */
#[Title('Servicio')]
class ServicioFormulario extends Component
{
    use WithFileUploads;

    private const PRECIO = 'regex:/^\d{1,15}([.,]\d{1,2})?$/';

    private const REGLAS_IMAGEN = ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'];

    #[Locked]
    public ?int $servicioId = null;

    public string $nombre = '';

    public ?string $sku = '';

    /** «Auto»: el código se genera al guardar (las facturas del SIN necesitan uno). */
    public bool $sku_auto = true;

    public ?string $categoria_id = '';

    public ?string $descripcion = '';

    public string $precio_consumidor = '';

    public ?string $precio_minorista = '';

    public ?string $precio_mayorista = '';

    /** «Más precios»: minorista y mayorista plegados mientras estén vacíos. */
    public bool $masPrecios = false;

    public bool $activo = true;

    /** @var TemporaryUploadedFile|null */
    public $imagen = null;

    public bool $quitarImagen = false;

    public function mount(?Producto $producto = null): void
    {
        $this->authorize('capacidad', Capacidad::Servicios);

        if ($producto === null || ! $producto->exists) {
            $this->authorize('create', Producto::class);

            return;
        }

        $this->authorize('update', $producto);
        abort_unless($producto->es_servicio, 404);
        $this->servicioId = $producto->id;
        $this->nombre = $producto->nombre_base;
        $this->sku = (string) ($producto->sku ?? '');
        $this->sku_auto = $this->sku === '';
        $this->categoria_id = (string) ($producto->categoria_id ?? '');
        $this->descripcion = (string) ($producto->descripcion ?? '');
        $this->precio_consumidor = $producto->precio_consumidor;
        $this->precio_minorista = (string) ($producto->precio_minorista ?? '');
        $this->precio_mayorista = (string) ($producto->precio_mayorista ?? '');
        $this->masPrecios = $this->precio_minorista !== '' || $this->precio_mayorista !== '';
        $this->activo = $producto->activo;
    }

    /** Valida la imagen apenas se sube, antes de intentar mostrar su vista previa. */
    public function updatedImagen(): void
    {
        try {
            $this->validate(['imagen' => self::REGLAS_IMAGEN], ['imagen.max' => __('La imagen no puede superar 10 MB.')]);
            $this->quitarImagen = false;
        } catch (ValidationException $e) {
            $this->imagen = null;

            throw $e;
        }
    }

    public function quitarFoto(): void
    {
        $this->imagen = null;
        $this->quitarImagen = true;
    }

    public function guardar(GuardarServicio $accion): void
    {
        $empresaId = $this->actor()->empresa_id;
        $this->validate([
            'nombre' => ['required', 'string', 'max:150'],
            'sku' => [Rule::excludeIf($this->sku_auto && blank($this->sku)), 'nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9._\-\/]+$/',
                Rule::unique('productos', 'sku')->where('empresa_id', $empresaId)->ignore($this->servicioId)],
            'categoria_id' => ['nullable', Rule::exists('categorias', 'id')->where('empresa_id', $empresaId)],
            'precio_consumidor' => ['required', self::PRECIO],
            'precio_minorista' => ['nullable', self::PRECIO],
            'precio_mayorista' => ['nullable', self::PRECIO],
            'descripcion' => ['nullable', 'string', 'max:2000'],
            'imagen' => self::REGLAS_IMAGEN,
        ], [
            'sku.regex' => __('Usa letras, números, puntos, guiones o barras.'),
            'sku.unique' => __('Ya existe un producto o servicio con ese código en tu empresa.'),
            'precio_consumidor.regex' => __('Ingresa un precio válido (por ejemplo 50,00).'),
            'precio_minorista.regex' => __('Ingresa un precio válido (por ejemplo 45,00).'),
            'precio_mayorista.regex' => __('Ingresa un precio válido (por ejemplo 40,00).'),
            'imagen.max' => __('La imagen no puede superar 10 MB.'),
        ], [
            'nombre' => __('nombre'), 'sku' => __('código'), 'categoria_id' => __('categoría'), 'descripcion' => __('descripción'),
            'precio_consumidor' => __('precio'), 'precio_minorista' => __('precio minorista'), 'precio_mayorista' => __('precio mayorista'),
        ]);

        $datos = [
            'nombre' => $this->nombre, 'sku' => $this->sku_auto ? '' : $this->sku, 'sku_auto' => $this->sku_auto,
            'categoria_id' => $this->categoria_id, 'descripcion' => $this->descripcion,
            'precio_consumidor' => $this->precio_consumidor, 'precio_minorista' => $this->precio_minorista,
            'precio_mayorista' => $this->precio_mayorista,
        ];

        if ($this->servicioId === null) {
            $servicio = $accion->crear($this->actor(), $datos, $this->imagen);
            session()->flash('aviso', __('Servicio :codigo creado.', ['codigo' => $servicio->sku ?: $servicio->nombre]));
        } else {
            // El scope de empresa descarta los de otra empresa; la acción exige que sea servicio.
            $servicio = $accion->actualizar($this->actor(), Producto::query()->findOrFail($this->servicioId),
                $datos + ['activo' => $this->activo], $this->imagen, $this->quitarImagen);
            session()->flash('aviso', __('Servicio :codigo actualizado.', ['codigo' => $servicio->sku ?: $servicio->nombre]));
        }

        $this->redirectRoute('servicios.index', navigate: false);
    }

    public function render(): View
    {
        return view('livewire.catalogo.servicio-formulario', [
            // Activas, más la que ya tiene aunque se haya desactivado (como en el formulario de productos).
            'categorias' => Categoria::query()->where(fn ($q) => $q->where('activa', true)->orWhere('id', (int) $this->categoria_id))->orderBy('nombre')->get(['id', 'nombre']),
            'servicio' => $this->servicioId === null ? null : Producto::query()->find($this->servicioId, ['id', 'imagen_path']),
        ]);
    }

    private function actor(): User
    {
        /** @var User */
        return Auth::user();
    }
}
