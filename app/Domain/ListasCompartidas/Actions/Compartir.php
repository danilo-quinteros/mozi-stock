<?php

namespace App\Domain\ListasCompartidas\Actions;

use App\Domain\Auditoria\Auditor;
use App\Domain\ListasCompartidas\Codigo;
use App\Domain\ListasCompartidas\SocioCyclone;
use App\Enums\EstadoPedido;
use App\Enums\Permiso;
use App\Models\Empresa;
use App\Models\ListaCompartida;
use App\Models\ListaCompartidaCliente;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\User;
use App\Models\Venta;
use App\Support\Decimal;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Crea una lista compartida (§ 3). Solo escribe en listas_compartidas y en la auditoría: nunca llama a ventas,
 * compras, stock, caja ni cuentas. El servidor vuelve a leer cada producto con la empresa de quien comparte; del
 * navegador solo se usan ids de producto y cantidades, validados aquí.
 */
final class Compartir
{
    public function __construct(private readonly Auditor $auditor) {}

    /**
     * L1: la distribuidora comparte su compra sin guardar. Solo van los productos enlazados con Cyclone.
     *
     * @param  list<array<string, mixed>>  $lineas  líneas de la pantalla de compra (vienen del navegador: se validan aquí)
     * @return array{lista: ListaCompartida, fuera: list<string>}
     */
    public function desdeCompra(User $actor, array $lineas): array
    {
        $empresaId = (int) $actor->empresa_id;

        if (! $actor->tienePermiso(Permiso::ComprasGestionar) || ! SocioCyclone::esDistribuidora($empresaId)) {
            throw new AuthorizationException;
        }

        // Una línea por producto: en compras el mismo producto puede ir en varias líneas (una por lote).
        $cantidades = [];
        foreach ($lineas as $linea) {
            $id = (int) ($linea['id'] ?? 0);
            $cantidad = Decimal::normalizar((string) ($linea['cantidad'] ?? ''), Decimal::ESCALA_CANTIDAD);

            if ($id > 0 && $cantidad !== null && Decimal::comparar($cantidad, '0') > 0) {
                $cantidades[$id] = Decimal::sumar($cantidades[$id] ?? '0', $cantidad);
            }
        }

        $productos = Producto::withoutGlobalScopes()->with('unidad')->where('empresa_id', $empresaId)
            ->whereIn('id', array_keys($cantidades))->get()->keyBy('id');
        $claves = SocioCyclone::clavesDistribuidora($empresaId, array_keys($cantidades));

        $salida = [];
        $fuera = [];
        foreach ($cantidades as $id => $cantidad) {
            $producto = $productos->get($id);

            if ($producto === null) {
                continue;
            }

            if (! isset($claves[$id])) {
                $fuera[] = $producto->nombre;

                continue;
            }

            $salida[] = ['clave' => $claves[$id], 'nombre' => $producto->nombre, 'cantidad' => Decimal::simple($cantidad), 'precio' => null];
        }

        if ($salida === []) {
            throw ValidationException::withMessages(['lista' => __('Ningún producto de esta compra es de Cyclone. Agrega productos de su catálogo para compartir.')]);
        }

        return ['lista' => $this->crear($actor, ListaCompartida::ORIGEN_COMPRA, null, SocioCyclone::empresaId(), $salida), 'fuera' => $fuera];
    }

    /**
     * L2: Cyclone comparte una cotización guardada (pedido pendiente), con el precio final de cada línea.
     *
     * @return array{lista: ListaCompartida, fuera: list<string>}
     */
    public function desdePedido(User $actor, Pedido $pedido): array
    {
        $this->exigirCyclone($actor, $pedido->empresa_id);

        if ($pedido->estado !== EstadoPedido::Pendiente) {
            throw ValidationException::withMessages(['lista' => __('Solo se comparte una cotización pendiente.')]);
        }

        $items = array_values($pedido->items()->with('producto.unidad')->get()->map(fn ($item): array => [
            'producto_id' => $item->producto_id, 'nombre' => $item->producto->nombre, 'cantidad' => $item->cantidad, 'total' => $item->total,
        ])->all());

        return $this->desdeDocumento($actor, ListaCompartida::ORIGEN_PEDIDO, $pedido->id, $pedido->cliente_id, $items);
    }

    /**
     * L2: Cyclone comparte una venta confirmada (solo lectura de la venta).
     *
     * @return array{lista: ListaCompartida, fuera: list<string>}
     */
    public function desdeVenta(User $actor, Venta $venta): array
    {
        $this->exigirCyclone($actor, $venta->empresa_id);

        $items = array_values($venta->items()->get()->map(fn ($item): array => [
            'producto_id' => $item->producto_id, 'nombre' => $item->descripcion, 'cantidad' => $item->cantidad, 'total' => $item->total,
        ])->all());

        return $this->desdeDocumento($actor, ListaCompartida::ORIGEN_VENTA, $venta->id, $venta->cliente_id, $items);
    }

    /**
     * Precio unitario final de la línea: su total (con el descuento de la línea, sin el descuento global del
     * pedido) entre la cantidad, a céntimos.
     *
     * @param  list<array{producto_id: int, nombre: string, cantidad: string, total: string}>  $items
     * @return array{lista: ListaCompartida, fuera: list<string>}
     */
    private function desdeDocumento(User $actor, string $tipo, int $origenId, ?int $clienteId, array $items): array
    {
        $cycloneId = (int) $actor->empresa_id;
        $claves = SocioCyclone::clavesCyclone($cycloneId, array_values(array_unique(array_column($items, 'producto_id'))));

        $salida = [];
        $fuera = [];
        foreach ($items as $item) {
            $clave = $claves[$item['producto_id']] ?? null;

            if ($clave === null) {
                $fuera[] = $item['nombre'];

                continue;
            }

            $precio = Decimal::redondear(Decimal::dividir((string) $item['total'], (string) $item['cantidad'], 6), Decimal::ESCALA_DINERO);
            $salida[] = ['clave' => $clave, 'nombre' => $item['nombre'], 'cantidad' => Decimal::simple((string) $item['cantidad']), 'precio' => $precio];
        }

        if ($salida === []) {
            throw ValidationException::withMessages(['lista' => __('Ningún producto de este documento está en el catálogo de las distribuidoras.')]);
        }

        // Si el cliente está enlazado a una distribuidora activa, solo ella puede cargar la lista.
        $destino = $clienteId === null ? null : ListaCompartidaCliente::query()
            ->where('empresa_id', $cycloneId)->where('cliente_id', $clienteId)->value('empresa_distribuidora_id');
        $destino = $destino !== null && SocioCyclone::esDistribuidora((int) $destino) ? (int) $destino : null;

        return ['lista' => $this->crear($actor, $tipo, $origenId, $destino, $salida), 'fuera' => $fuera];
    }

    private function exigirCyclone(User $actor, int $empresaDocumento): void
    {
        if (! $actor->tienePermiso(Permiso::VentasVender) || (int) $actor->empresa_id !== $empresaDocumento
            || ! SocioCyclone::esCyclone((int) $actor->empresa_id)) {
            throw new AuthorizationException;
        }
    }

    /**
     * @param  list<array{clave: string, nombre: string, cantidad: string, precio: string|null}>  $lineas
     */
    private function crear(User $actor, string $tipo, ?int $origenId, ?int $destinoId, array $lineas): ListaCompartida
    {
        if (count($lineas) > ListaCompartida::MAX_LINEAS) {
            throw ValidationException::withMessages(['lista' => __('Una lista compartida admite hasta :max productos.', ['max' => ListaCompartida::MAX_LINEAS])]);
        }

        return DB::transaction(function () use ($actor, $tipo, $origenId, $destinoId, $lineas): ListaCompartida {
            for ($intento = 0; ; $intento++) {
                $lista = new ListaCompartida;
                $lista->codigo = Codigo::generar();
                $lista->empresa_origen_id = (int) $actor->empresa_id;
                $lista->empresa_destino_id = $destinoId;
                $lista->origen_tipo = $tipo;
                $lista->origen_id = $origenId;
                $lista->lineas = $lineas;
                $lista->creado_por = $actor->id;
                $lista->vence_en = now()->addDays(ListaCompartida::DIAS_VIGENCIA);

                try {
                    // Un código repetido (31^8 combinaciones) se reintenta con otro.
                    DB::transaction(fn () => $lista->save());
                    break;
                } catch (UniqueConstraintViolationException $e) {
                    if ($intento >= 3) {
                        throw $e;
                    }
                }
            }

            $this->auditor->registrar('lista_compartida.creada', $lista, $actor, (int) $actor->empresa_id, null, [
                'codigo' => $lista->codigo, 'origen_tipo' => $tipo, 'origen_id' => $origenId, 'productos' => count($lineas),
                'destino' => $destinoId === null ? null : Empresa::query()->whereKey($destinoId)->value('nombre'),
            ]);

            return $lista;
        });
    }
}
