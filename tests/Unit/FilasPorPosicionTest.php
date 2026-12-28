<?php

/*
 * Filas editables enlazadas por posición (wire:model="lineas.{{ $indice }}.cantidad"). Al quitar una fila las siguientes
 * cambian de posición y Livewire 4 no suelta el enlace anterior del campo: si la fila se conserva (wire:key solo con el
 * id), el campo queda enlazado a las dos posiciones, muestra la cantidad de otra fila, la pisa al escribir y agrega una
 * línea sin id al guardar (error del 28/12/2026 al editar recetas). Por eso el wire:key de la fila lleva la posición:
 * al cambiar, la fila se crea de nuevo con un solo enlace.
 */

test('las filas enlazadas por posición llevan esa posición en su wire:key', function () {
    // Sus filas no se quitan ni cambian de orden mientras se muestran.
    $permitidos = ['livewire/catalogo/importar-productos.blade.php'];
    $raiz = dirname(__DIR__, 2).'/resources/views';
    $posicion = '\$i|\$indice|\$index|\$loop->index|\$fila\[\'indice\'\]';
    $patron = '/wire:key="(?<clave>[^"]*)"|wire:model[a-z0-9.]*="[^"]*\{\{\s*(?<posicion>'.$posicion.')\s*\}\}[^"]*"/';
    $revisados = 0;
    $malos = [];

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($raiz, FilesystemIterator::SKIP_DOTS)) as $archivo) {
        $ruta = str_replace('\\', '/', substr($archivo->getPathname(), strlen($raiz) + 1));

        if (! str_ends_with($ruta, '.blade.php') || in_array($ruta, $permitidos, true)) {
            continue;
        }

        preg_match_all($patron, (string) file_get_contents($archivo->getPathname()), $hallazgos, PREG_SET_ORDER);
        $clave = '';

        foreach ($hallazgos as $hallazgo) {
            if (! isset($hallazgo['posicion'])) {
                $clave = $hallazgo['clave'];

                continue;
            }

            $revisados++;

            if (! str_contains($clave, $hallazgo['posicion'])) {
                $malos[] = "{$ruta}: {$hallazgo[0]} con wire:key=\"{$clave}\"";
            }
        }
    }

    expect($malos)->toBe([])->and($revisados)->toBeGreaterThan(20);
});
