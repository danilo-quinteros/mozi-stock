<?php

namespace App\Enums;

/**
 * Categoría comercial del cliente (pedido del propietario, 31/12/2026). Es informativa: no cambia la lista de precios,
 * que se elige por línea en cada venta.
 */
enum CategoriaCliente: string
{
    case SocioComercial = 'socio_comercial';
    case Distribuidor = 'distribuidor';
    case Mayorista = 'mayorista';
    case Empresarial = 'empresarial';
    case ConsumidorFinal = 'consumidor_final';

    public function etiqueta(): string
    {
        return match ($this) {
            self::SocioComercial => __('Socio comercial'),
            self::Distribuidor => __('Distribuidor'),
            self::Mayorista => __('Mayorista'),
            self::Empresarial => __('Empresarial / Negocios'),
            self::ConsumidorFinal => __('Consumidor final'),
        };
    }

    /** Etiqueta de un valor leído directamente de la base; vacío o desconocido devuelve null. */
    public static function etiquetaDe(?string $valor): ?string
    {
        return $valor === null ? null : self::tryFrom($valor)?->etiqueta();
    }
}
