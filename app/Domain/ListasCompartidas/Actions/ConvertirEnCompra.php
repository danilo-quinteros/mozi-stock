<?php

namespace App\Domain\ListasCompartidas\Actions;

use App\Domain\Auditoria\Auditor;
use App\Domain\CatalogoExterno\Actions\AgregarProductoExterno;
use App\Domain\ListasCompartidas\Lineas;
use App\Domain\ListasCompartidas\Listas;
use App\Domain\ListasCompartidas\SocioCyclone;
use App\Models\CatalogoExternoProducto;
use App\Models\Compra;
use App\Models\ListaCompartida;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;

/**
 * «Convertir en compra» (§ 3.3), en tres pasos:
 *  1. preparar(): un administrador agrega a su catálogo los productos de la lista que todavía no tiene (como
 *     «Agregar a mi catálogo»). No toca stock ni dinero.
 *  2. paraCompra(): Nueva compra se abre llenada con el proveedor Cyclone, las cantidades y los precios como costo.
 *     Solo lee.
 *  3. vincular(): dentro de la misma transacción de RegistrarCompra, la compra queda unida a la lista. Si la lista ya
 *     tiene otra compra, se rechaza y la compra nueva no se registra.
 */
final class ConvertirEnCompra
{
    public function __construct(
        private readonly AgregarProductoExterno $agregar,
        private readonly Auditor $auditor,
    ) {}

    public function preparar(User $actor, int $listaId): ListaCompartida
    {
        $lista = $this->aceptadaSinCompra($actor, $listaId);
        $empresaId = (int) $actor->empresa_id;
        $claves = array_map(fn (array $l): string => (string) $l['clave'], $lista->lineas);
        $faltan = array_values(array_diff($claves, array_keys(SocioCyclone::productosDistribuidora($empresaId, $claves))));

        if ($faltan === [] || ! $actor->can('create', Producto::class)) {
            return $lista;
        }

        $catalogo = CatalogoExternoProducto::query()->where('proveedor_externo_id', SocioCyclone::proveedor()?->id)
            ->where('disponible', true)->whereIn('externo_id', $faltan)->pluck('id');

        foreach ($catalogo as $catalogoId) {
            try {
                $this->agregar->ejecutar($actor, (int) $catalogoId);
            } catch (ValidationException) {
                // Queda fuera de la compra, con aviso.
            }
        }

        return $lista;
    }

    /**
     * Datos para llenar Nueva compra. Un producto que la distribuidora no tiene (o que ya no está activo) queda fuera.
     *
     * @return array{proveedor_id: int|null, lineas: list<array{producto_id: int, cantidad: string, costo: string|null}>, fuera: list<string>}
     */
    public function paraCompra(User $actor, ListaCompartida $lista): array
    {
        $empresaId = (int) $actor->empresa_id;
        $porClave = SocioCyclone::productosDistribuidora($empresaId, array_map(fn (array $l): string => (string) $l['clave'], $lista->lineas));
        $productos = Producto::withoutGlobalScopes()->with('unidad')->where('empresa_id', $empresaId)
            ->whereIn('id', array_values($porClave))->get()->keyBy('id');
        $lineas = [];
        $fuera = [];

        foreach ($lista->lineas as $linea) {
            $producto = $productos->get($porClave[(string) $linea['clave']] ?? 0);

            if ($producto === null || ! Lineas::cantidadValida($producto, (string) $linea['cantidad'])) {
                $fuera[] = (string) $linea['nombre'];

                continue;
            }

            $lineas[] = ['producto_id' => $producto->id, 'cantidad' => (string) $linea['cantidad'], 'costo' => $linea['precio']];
        }

        $documento = trim((string) config('services.'.SocioCyclone::CODIGO_PROVEEDOR.'.proveedor.documento'));

        return [
            'proveedor_id' => $documento === '' ? null : Proveedor::withoutGlobalScopes()->where('empresa_id', $empresaId)
                ->where('documento', $documento)->where('activo', true)->orderBy('id')->value('id'),
            'lineas' => $lineas,
            'fuera' => $fuera,
        ];
    }

    /** Une la compra recién registrada a la lista. Llamar dentro de la transacción de la compra. */
    public function vincular(User $actor, int $listaId, Compra $compra): void
    {
        if (Listas::lado($actor) !== Listas::LADO_DISTRIBUIDORA || $compra->empresa_id !== (int) $actor->empresa_id) {
            throw new AuthorizationException;
        }

        $lista = Listas::delLado($actor, Listas::LADO_DISTRIBUIDORA)->whereKey($listaId)->lockForUpdate()->first()
            ?? throw (new ModelNotFoundException)->setModel(ListaCompartida::class);

        // Repetir la confirmación (misma clave de la compra) no cambia nada.
        if ($lista->compra_id === $compra->id) {
            return;
        }

        $this->exigirAceptadaSinCompra($lista);
        $lista->compra_id = $compra->id;
        $lista->actualizado_por = $actor->id;
        $lista->save();

        $this->auditor->registrar('lista_compartida.convertida_compra', $lista, $actor, (int) $actor->empresa_id, null, [
            'codigo' => $lista->codigo, 'compra' => $compra->codigo(), 'total' => $compra->total, 'total_lista' => Lineas::total($lista->lineas),
        ]);
    }

    /** La lista de esta distribuidora, aceptada y todavía sin compra. */
    public function aceptadaSinCompra(User $actor, int $listaId): ListaCompartida
    {
        if (Listas::lado($actor) !== Listas::LADO_DISTRIBUIDORA) {
            throw new AuthorizationException;
        }

        $lista = Listas::delLado($actor, Listas::LADO_DISTRIBUIDORA)->whereKey($listaId)->first()
            ?? throw (new ModelNotFoundException)->setModel(ListaCompartida::class);
        $this->exigirAceptadaSinCompra($lista);

        return $lista;
    }

    /** Errores en «lineas»: Nueva compra los muestra sobre la tabla de productos. */
    private function exigirAceptadaSinCompra(ListaCompartida $lista): void
    {
        if ($lista->estado !== ListaCompartida::ACEPTADA) {
            throw ValidationException::withMessages(['lineas' => __('Solo se convierte en compra una lista aceptada.')]);
        }

        if ($lista->compra_id !== null) {
            throw ValidationException::withMessages(['lineas' => __('Esta lista ya se convirtió en compra.')]);
        }
    }
}
