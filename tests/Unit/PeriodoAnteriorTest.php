<?php

use App\Domain\Reportes\Periodo;
use Tests\TestCase;

uses(TestCase::class);

/*
 * Con qué tramo se compara cada rango de Reportes generales («Antes Bs … · fechas»).
 */

function anteriorDe(string $rango, string $desde, string $hasta): string
{
    $anterior = Periodo::rango($desde, $hasta)->anterior($rango);

    return $anterior->desde->format('Y-m-d').' '.$anterior->hasta->format('Y-m-d');
}

test('a running period compares with the same days of the previous one, also at month ends', function () {
    expect(anteriorDe('mes', '2026-10-01', '2026-10-20'))->toBe('2026-09-01 2026-09-20')
        ->and(anteriorDe('mes', '2026-03-01', '2026-03-31'))->toBe('2026-02-01 2026-02-28')
        ->and(anteriorDe('trimestre', '2026-10-01', '2026-12-31'))->toBe('2026-07-01 2026-09-30')
        ->and(anteriorDe('anio', '2028-01-01', '2028-02-29'))->toBe('2027-01-01 2027-02-28')
        ->and(anteriorDe('semana', '2026-10-19', '2026-10-21'))->toBe('2026-10-12 2026-10-14');
});

test('a finished period compares with the whole previous one', function () {
    expect(anteriorDe('mes_pasado', '2026-02-01', '2026-02-28'))->toBe('2026-01-01 2026-01-31')
        ->and(anteriorDe('trimestre_pasado', '2026-07-01', '2026-09-30'))->toBe('2026-04-01 2026-06-30')
        ->and(anteriorDe('anio_pasado', '2025-01-01', '2025-12-31'))->toBe('2024-01-01 2024-12-31')
        ->and(anteriorDe('semana_pasada', '2026-10-12', '2026-10-18'))->toBe('2026-10-05 2026-10-11');
});

test('one day or a custom range compares with the days right before it', function () {
    expect(anteriorDe('ayer', '2026-10-19', '2026-10-19'))->toBe('2026-10-18 2026-10-18')
        ->and(anteriorDe('personalizado', '2026-10-10', '2026-10-19'))->toBe('2026-09-30 2026-10-09')
        ->and(anteriorDe('inventado', '2026-10-01', '2026-10-01'))->toBe('2026-09-30 2026-09-30');
});
