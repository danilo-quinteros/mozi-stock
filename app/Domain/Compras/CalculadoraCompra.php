<?php

namespace App\Domain\Compras;

use App\Support\Decimal;

/**
 * Importes de una compra: subtotal = cantidad × costo unitario, redondeado a céntimos por
 * línea; total = suma de subtotales. El costo unitario admite hasta 6 decimales (materia prima por ml o g).
 * Pantalla y acción usan este mismo cálculo.
 */
final class CalculadoraCompra
{
    /**
     * Costo unitario escrito, 0 o más; null si no es un importe válido o tiene más de 6 decimales.
     */
    public static function costo(string $valor): ?string
    {
        $costo = Decimal::normalizar($valor, Decimal::ESCALA_COSTO);

        return $costo === null || Decimal::comparar($costo, '0', Decimal::ESCALA_COSTO) < 0 ? null : $costo;
    }

    public static function subtotal(string $cantidad, string $costoUnitario): string
    {
        // Con todos los decimales del producto (3 + 6): cortar antes de redondear podría cambiar un céntimo.
        return Decimal::redondear(Decimal::multiplicar($cantidad, $costoUnitario, Decimal::ESCALA_CANTIDAD + Decimal::ESCALA_COSTO));
    }

    /**
     * La línea tiene costo pero suma menos de medio céntimo: se guardaría en Bs 0,00 y el costo promedio la contaría
     * como regalada. Una línea a Bs 0 (bonificación) sí es válida.
     */
    public static function quedaEnCero(string $costoUnitario, string $subtotal): bool
    {
        return Decimal::comparar($costoUnitario, '0', Decimal::ESCALA_COSTO) > 0 && Decimal::comparar($subtotal, '0', 2) === 0;
    }
}
