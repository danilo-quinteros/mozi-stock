<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Unifica la collation de todas las tablas de la base (31/12/2026). En el servidor, 26 tablas quedaron en
 * utf8mb4_0900_ai_ci desde la instalación y las demás en utf8mb4_unicode_ci: juntar textos de unas y otras
 * (MAX(COALESCE(…)), UNION, LIKE) falla con «Illegal mix of collations» (error 1267).
 *
 * - Solo se tocan las tablas que no coinciden con la collation de la conexión, la misma con la que Laravel crea las
 *   nuevas. Donde ya están todas iguales no hace nada, y se puede volver a ejecutar.
 * - Cambia cómo se comparan y ordenan los textos, no su contenido. Cada tabla se reconstruye y no admite escrituras
 *   mientras tanto.
 * - Antes de tocar nada comprueba los índices únicos: dos valores distintos para una collation pueden ser iguales para
 *   otra, y un corte a la mitad dejaría las tablas más mezcladas que antes.
 * - Un JSON guardado como LONGTEXT utf8mb4_bin (bases traídas de MariaDB) en esas tablas también pasa a la collation
 *   común; nunca se compara como texto.
 */
return new class extends Migration
{
    public function up(): void
    {
        $collation = (string) DB::connection()->getConfig('collation');

        if (! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true) || preg_match('/^utf8mb4_[a-z0-9_]+$/', $collation) !== 1) {
            return;
        }

        $tablas = $this->tablasDistintas($collation);
        $repetidos = array_merge(...array_map(fn (string $tabla): array => $this->unicosRepetidos($tabla, $collation), $tablas));

        if ($repetidos !== []) {
            throw new RuntimeException("No se cambió ninguna tabla. Con {$collation} habría valores repetidos en: ".implode('; ', $repetidos).'.');
        }

        foreach ($tablas as $tabla) {
            DB::statement("ALTER TABLE `{$tabla}` CONVERT TO CHARACTER SET utf8mb4 COLLATE {$collation}");
        }
    }

    public function down(): void
    {
        // Nada que deshacer: la mezcla anterior era un error y no cambia ningún dato.
    }

    /**
     * Tablas cuya collation por defecto, o la de alguna columna de texto, no es la esperada. Las columnas utf8mb4_bin
     * son JSON y no cuentan.
     *
     * @return list<string>
     */
    private function tablasDistintas(string $collation): array
    {
        $porDefecto = array_column(DB::select(
            "SELECT TABLE_NAME AS tabla, TABLE_COLLATION AS actual FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE' ORDER BY TABLE_NAME",
        ), 'actual', 'tabla');
        $conColumnas = array_column(DB::select(
            "SELECT DISTINCT TABLE_NAME AS tabla FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND COLLATION_NAME NOT IN (?, 'utf8mb4_bin')",
            [$collation],
        ), 'tabla');

        return array_values(array_filter(array_keys($porDefecto),
            fn (string $tabla): bool => $porDefecto[$tabla] !== $collation || in_array($tabla, $conColumnas, true)));
    }

    /**
     * Índices únicos de la tabla que tendrían valores repetidos con la collation nueva, como «productos (empresa_id, sku)».
     *
     * @return list<string>
     */
    private function unicosRepetidos(string $tabla, string $collation): array
    {
        $textos = array_column(DB::select(
            'SELECT COLUMN_NAME AS columna FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLLATION_NAME IS NOT NULL', [$tabla],
        ), 'columna');
        $indices = [];

        foreach (DB::select(
            'SELECT INDEX_NAME AS indice, COLUMN_NAME AS columna FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND NON_UNIQUE = 0 ORDER BY INDEX_NAME, SEQ_IN_INDEX',
            [$tabla],
        ) as $fila) {
            $indices[$fila->indice][] = $fila->columna;
        }

        $repetidos = [];

        foreach ($indices as $columnas) {
            // Un índice sin textos no depende de la collation.
            if (array_intersect($columnas, $textos) === []) {
                continue;
            }

            $grupo = implode(', ', array_map(fn (string $columna): string => in_array($columna, $textos, true)
                ? "CONVERT(`{$columna}` USING utf8mb4) COLLATE {$collation}" : "`{$columna}`", $columnas));
            // Los NULL no chocan en un índice único.
            $sinNulos = implode(' AND ', array_map(fn (string $columna): string => "`{$columna}` IS NOT NULL", $columnas));

            if (DB::select("SELECT COUNT(*) AS veces FROM `{$tabla}` WHERE {$sinNulos} GROUP BY {$grupo} HAVING COUNT(*) > 1 LIMIT 1") !== []) {
                $repetidos[] = $tabla.' ('.implode(', ', $columnas).')';
            }
        }

        return $repetidos;
    }
};
