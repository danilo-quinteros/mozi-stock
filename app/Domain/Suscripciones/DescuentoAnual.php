<?php

namespace App\Domain\Suscripciones;

use App\Support\Decimal;

/**
 * Descuento por pago anual (decisión del propietario, 14/12/2026). Al pagar 12 meses se descuenta
 * el porcentaje de Configuración global sobre el precio del plan; los extras (sucursales y paquetes
 * de usuarios) se cobran a precio normal. El mismo cálculo usan el cobro y el sitio web, para que el
 * precio publicado sea el que se cobra. Todo en texto decimal, redondeado una vez a centavos.
 */
final class DescuentoAnual
{
    public const MESES = 12;

    public const MAXIMO = 90;

    /**
     * Porcentaje utilizable: entero entre 0 y el máximo (0 = sin descuento).
     */
    public static function porcentaje(int|string|null $valor): int
    {
        $porcentaje = (int) $valor;

        return $porcentaje >= 1 && $porcentaje <= self::MAXIMO ? $porcentaje : 0;
    }

    /**
     * Importe descontado del plan al pagar $meses meses: solo con 12 meses y porcentaje > 0.
     */
    public static function importe(string $precioPlan, int $meses, int $porcentaje): string
    {
        $porcentaje = self::porcentaje($porcentaje);

        if ($meses !== self::MESES || $porcentaje === 0) {
            return '0.00';
        }

        $bruto = Decimal::multiplicar($precioPlan, (string) (self::MESES * $porcentaje), 6);

        return Decimal::redondear(Decimal::dividir($bruto, '100', 6), Decimal::ESCALA_DINERO);
    }

    /**
     * Importe de una renovación: mensualidad (plan + extras) × meses, menos el descuento anual.
     *
     * @param  array{plan: string, total: string}  $desglose
     * @return array{subtotal: string, porcentaje: int, descuento: string, importe: string}
     */
    public static function renovacion(array $desglose, int $meses, int $porcentaje): array
    {
        $subtotal = Decimal::multiplicar($desglose['total'], (string) $meses, Decimal::ESCALA_DINERO);
        $descuento = self::importe($desglose['plan'], $meses, $porcentaje);

        return [
            'subtotal' => $subtotal,
            'porcentaje' => Decimal::comparar($descuento, '0', 2) > 0 ? self::porcentaje($porcentaje) : 0,
            'descuento' => $descuento,
            'importe' => Decimal::restar($subtotal, $descuento, Decimal::ESCALA_DINERO),
        ];
    }

    /**
     * Precio anual del plan solo (sin extras) y su equivalente mensual, para mostrarlo en el sitio.
     *
     * @return array{anual: string, mensual: string}
     */
    public static function plan(string $precioMensual, int $porcentaje): array
    {
        $anual = Decimal::restar(
            Decimal::multiplicar($precioMensual, (string) self::MESES, Decimal::ESCALA_DINERO),
            self::importe($precioMensual, self::MESES, $porcentaje),
            Decimal::ESCALA_DINERO,
        );

        return ['anual' => $anual, 'mensual' => Decimal::redondear(Decimal::dividir($anual, (string) self::MESES, 6), Decimal::ESCALA_DINERO)];
    }
}
