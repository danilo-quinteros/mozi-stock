<?php

namespace App\Domain\Suscripciones;

use App\Models\AjusteGlobal;
use Carbon\CarbonImmutable;

/**
 * Duración de la prueba gratis del registro público. Normal: config('mozistock.prueba_gratis_dias').
 * Oferta de lanzamiento (decisión del propietario, 14/12/2026): mientras el superadmin publique
 * cupos (> 0), quien se registra recibe 6 meses gratis con cualquier plan. Los cupos solo los cambia
 * el superadmin a mano; con 0 la oferta termina. El sitio y el registro leen lo mismo de aquí.
 */
final class PruebaGratis
{
    public const OFERTA_MESES = 6;

    /** Negocios a los que se ofrece; los cupos publicados no pueden superarlo. */
    public const OFERTA_TOTAL = 20;

    public static function cupos(AjusteGlobal $ajustes): int
    {
        return max(0, min(self::OFERTA_TOTAL, (int) $ajustes->oferta_cupos));
    }

    public static function ofertaActiva(AjusteGlobal $ajustes): bool
    {
        return config('mozistock.deployment_mode') === 'saas' && self::cupos($ajustes) > 0;
    }

    /**
     * Último día gratis para quien se registra hoy.
     */
    public static function fin(AjusteGlobal $ajustes, CarbonImmutable $hoy): CarbonImmutable
    {
        return self::ofertaActiva($ajustes)
            ? $hoy->addMonthsNoOverflow(self::OFERTA_MESES)
            : $hoy->addDays((int) config('mozistock.prueba_gratis_dias'));
    }

    /**
     * Lo que dura la prueba, para los textos: «6 meses» o «15 días».
     */
    public static function texto(AjusteGlobal $ajustes): string
    {
        return self::ofertaActiva($ajustes) ? self::OFERTA_MESES.' meses' : config('mozistock.prueba_gratis_dias').' días';
    }

    /**
     * Todo lo que necesitan las vistas del sitio y del registro.
     *
     * @return array{oferta: bool, cupos: int, total: int, meses: int, texto: string}
     */
    public static function resumen(AjusteGlobal $ajustes): array
    {
        return [
            'oferta' => self::ofertaActiva($ajustes),
            'cupos' => self::cupos($ajustes),
            'total' => self::OFERTA_TOTAL,
            'meses' => self::OFERTA_MESES,
            'texto' => self::texto($ajustes),
        ];
    }
}
