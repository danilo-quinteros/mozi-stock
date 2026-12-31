<?php

use Illuminate\Support\Facades\DB;

/*
 * Migración 2026_12_31_100000: deja todas las tablas con la collation de la conexión. La tabla de prueba se crea por una
 * segunda conexión a la misma base: un CREATE o ALTER en la principal confirmaría la transacción de la prueba.
 */

function ucoMigrar(): void
{
    $anterior = DB::getDefaultConnection();
    DB::setDefaultConnection('aparte');

    try {
        (require database_path('migrations/2026_12_31_100000_unificar_collation_de_tablas.php'))->up();
    } finally {
        DB::setDefaultConnection($anterior);
    }
}

/** @return array<string, string|null> collation de la tabla (clave «*») y de cada columna de texto */
function ucoCollations(): array
{
    $tabla = DB::connection('aparte')->selectOne("SELECT TABLE_COLLATION AS actual FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'zz_collation'");
    $columnas = DB::connection('aparte')->select("SELECT COLUMN_NAME AS columna, COLLATION_NAME AS actual FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'zz_collation' AND COLLATION_NAME IS NOT NULL");

    return ['*' => $tabla->actual, ...array_column($columnas, 'actual', 'columna')];
}

beforeEach(function () {
    config(['database.connections.aparte' => config('database.connections.'.DB::getDefaultConnection())]);
    DB::connection('aparte')->statement('DROP TABLE IF EXISTS zz_collation');
    // Como las tablas reales afectadas: CHECK, índice único con texto y columna generada a partir de un texto.
    DB::connection('aparte')->statement("CREATE TABLE zz_collation (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, empresa_id BIGINT UNSIGNED NOT NULL, nombre VARCHAR(100) NULL,
        estado VARCHAR(20) NOT NULL DEFAULT 'abierto', abierto_id BIGINT UNSIGNED GENERATED ALWAYS AS (CASE WHEN estado = 'abierto' THEN empresa_id END) STORED,
        UNIQUE zz_nombre_unique (empresa_id, nombre), CONSTRAINT zz_estado_check CHECK (estado IN ('abierto', 'cerrado'))) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
});

afterEach(function () {
    DB::connection('aparte')->statement('DROP TABLE IF EXISTS zz_collation');
    DB::purge('aparte');
});

test('tables in another collation move to the one of the connection and keep their data', function () {
    $filas = [['empresa_id' => 1, 'nombre' => 'Ñandú café 650 ml', 'estado' => 'abierto'], ['empresa_id' => 2, 'nombre' => null, 'estado' => 'cerrado'], ['empresa_id' => 2, 'nombre' => null, 'estado' => 'abierto']];
    DB::connection('aparte')->table('zz_collation')->insert($filas);

    ucoMigrar();
    // Volver a ejecutarla no cambia nada.
    ucoMigrar();

    expect(ucoCollations())->toBe(['*' => 'utf8mb4_unicode_ci', 'nombre' => 'utf8mb4_unicode_ci', 'estado' => 'utf8mb4_unicode_ci'])
        ->and(DB::connection('aparte')->table('zz_collation')->orderBy('id')->get(['empresa_id', 'nombre', 'estado'])->map(fn (stdClass $f): array => (array) $f)->all())->toBe($filas)
        ->and(DB::connection('aparte')->table('zz_collation')->orderBy('id')->pluck('abierto_id')->all())->toBe([1, null, 2]);
});

test('it changes nothing when a unique value would be repeated in the new collation', function () {
    // «straße» y «strasse» son distintos en general_ci e iguales en unicode_ci.
    DB::connection('aparte')->table('zz_collation')->insert([['empresa_id' => 1, 'nombre' => 'straße'], ['empresa_id' => 1, 'nombre' => 'strasse']]);

    expect(fn () => ucoMigrar())->toThrow(RuntimeException::class, 'zz_collation (empresa_id, nombre)')
        ->and(ucoCollations()['*'])->toBe('utf8mb4_general_ci')
        ->and(DB::connection('aparte')->table('zz_collation')->count())->toBe(2);
});

test('every table of the application uses the collation of the connection', function () {
    DB::connection('aparte')->statement('DROP TABLE zz_collation');

    expect(DB::table('information_schema.TABLES')->where('TABLE_SCHEMA', DB::raw('DATABASE()'))->where('TABLE_COLLATION', '<>', config('database.connections.mysql.collation'))->count())->toBe(0);
});
