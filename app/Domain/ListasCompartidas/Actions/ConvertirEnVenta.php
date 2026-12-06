<?php

namespace App\Domain\ListasCompartidas\Actions;

use App\Domain\Auditoria\Auditor;
use App\Domain\ListasCompartidas\Lineas;
use App\Domain\ListasCompartidas\Listas;
use App\Domain\ListasCompartidas\SocioCyclone;
use App\Domain\Ventas\Actions\GuardarPedido;
use App\Enums\EstadoPedido;
use App\Enums\TipoPrecio;
use App\Models\Empresa;
use App\Models\ListaCompartida;
use App\Models\Pedido;
use App\Models\Sucursal;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * «Convertir en venta» (§ 3.3): con la lista aceptada, Cyclone obtiene una cotización con esas cantidades y precios,
 * que abre en Pedidos para elegir el pago y la caja y confirmar como siempre (ConfirmarVenta). Aquí no se vende ni se
 * cobra nada: solo se guarda la cotización con GuardarPedido.
 *
 * Atómico e idempotente: bloquea la lista y, si ya tiene una cotización que no fue cancelada, devuelve esa.
 */
final class ConvertirEnVenta
{
    public function __construct(
        private readonly GuardarPedido $guardar,
        private readonly Auditor $auditor,
    ) {}

    /**
     * @return array{pedido: Pedido, fuera: list<string>}
     */
    public function ejecutar(User $actor, int $listaId): array
    {
        if (Listas::lado($actor) !== Listas::LADO_CYCLONE) {
            throw new AuthorizationException;
        }

        $cycloneId = (int) $actor->empresa_id;

        return DB::transaction(function () use ($actor, $listaId, $cycloneId): array {
            $lista = Listas::delLado($actor, Listas::LADO_CYCLONE)->whereKey($listaId)->lockForUpdate()->first()
                ?? throw (new ModelNotFoundException)->setModel(ListaCompartida::class);

            if ($lista->estado !== ListaCompartida::ACEPTADA) {
                throw ValidationException::withMessages(['lista' => __('Solo se convierte en venta una lista aceptada por la distribuidora.')]);
            }

            $existente = $lista->pedido_id === null ? null : Pedido::withoutGlobalScopes()->where('empresa_id', $cycloneId)->whereKey($lista->pedido_id)->first();

            if ($existente !== null && $existente->estado !== EstadoPedido::Cancelado) {
                return ['pedido' => $existente, 'fuera' => []];
            }

            $porClave = SocioCyclone::productosCyclone($cycloneId, array_map(fn (array $l): string => (string) $l['clave'], $lista->lineas));
            $lineas = [];
            $acordados = [];
            $fuera = [];

            foreach ($lista->lineas as $linea) {
                $productoId = $porClave[(string) $linea['clave']] ?? null;

                if ($productoId === null || $linea['precio'] === null) {
                    $fuera[] = (string) $linea['nombre'];

                    continue;
                }

                $lineas[] = ['producto_id' => $productoId, 'cantidad' => (string) $linea['cantidad'], 'tipo_precio' => TipoPrecio::Mayorista->value,
                    'descuento_tipo' => 'bs', 'descuento_valor' => '0'];
                $acordados[$productoId.':'.TipoPrecio::Mayorista->value] = (string) $linea['precio'];
            }

            if ($lineas === []) {
                throw ValidationException::withMessages(['lista' => __('Ningún producto de la lista sigue a la venta en Cyclone.')]);
            }

            $distribuidora = Empresa::query()->whereKey($lista->empresa_distribuidora_id)->first(['id', 'nombre', 'nit']);
            $nit = trim((string) $distribuidora?->nit);
            $clienteId = $nit === '' ? null : DB::table('clientes')->where('empresa_id', $cycloneId)->where('documento', $nit)
                ->where('activo', true)->orderBy('id')->value('id');
            $sucursalId = $actor->sucursalActivaId() ?? Sucursal::withoutGlobalScopes()->where('empresa_id', $cycloneId)
                ->where('activa', true)->orderBy('nombre')->value('id');

            $pedido = $this->guardar->ejecutar($actor, null, [
                'sucursal_id' => $sucursalId === null ? null : (int) $sucursalId,
                'cliente_id' => $clienteId === null ? null : (int) $clienteId,
                'vendedor_id' => null,
                'lineas' => $lineas,
                'descuento_global_tipo' => 'bs',
                'descuento_global_valor' => '0',
                'nota' => __('Lista :codigo aceptada por :distribuidora.', ['codigo' => $lista->codigo, 'distribuidora' => (string) $distribuidora?->nombre]),
                'pago_metodo' => 'efectivo',
                'pago_en_cuotas' => false,
                'pago_cuota_inicial' => null,
                'pago_efectivo' => null,
                'pago_electronico' => null,
                'clave' => (string) Str::uuid(),
            ], $acordados);

            $lista->pedido_id = $pedido->id;
            $lista->actualizado_por = $actor->id;
            $lista->save();

            $this->auditor->registrar('lista_compartida.convertida_venta', $lista, $actor, $cycloneId, null, [
                'codigo' => $lista->codigo, 'pedido' => $pedido->codigo(), 'total' => $pedido->total, 'fuera' => count($fuera),
                'total_lista' => Lineas::total($lista->lineas),
            ]);

            return ['pedido' => $pedido, 'fuera' => $fuera];
        });
    }
}
