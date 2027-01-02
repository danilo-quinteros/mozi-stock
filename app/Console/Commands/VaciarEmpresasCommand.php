<?php

namespace App\Console\Commands;

use App\Domain\Mantenimiento\VaciarEmpresas;
use Illuminate\Console\Command;
use Throwable;

/**
 * Borra todas las empresas con sus datos y deja solo los superadministradores y la configuración general. Sin --ejecutar
 * solo muestra qué se borraría. Con --ejecutar pide escribir el nombre de la base de datos: en el hosting, producción y
 * pruebas se distinguen por ese nombre.
 */
class VaciarEmpresasCommand extends Command
{
    protected $signature = 'mozistock:vaciar-empresas
        {--ejecutar : Borra de verdad; sin esta opción solo muestra la vista previa}';

    protected $description = 'Borra todas las empresas y sus datos; quedan el superadministrador y la configuración general';

    public function handle(VaciarEmpresas $vaciar): int
    {
        $revision = $vaciar->revisar();

        $this->info("Base de datos: {$revision['base']}   Sitio: ".config('app.url'));
        $this->table(['ID', 'Empresa', 'Creada', 'Usuarios', 'Ventas'], array_map(array_values(...), $revision['empresas']));
        $this->line('Se borran: '.count($revision['empresas'])." empresas, {$revision['usuarios']} usuarios y {$revision['archivos']} archivos privados.");
        $this->line('Quedan: '.implode(', ', $revision['superadmins']).' (superadministrador), planes, ajustes generales, sitio web y catálogo de proveedores.');

        if ($revision['facturas'] > 0) {
            $this->warn("Hay {$revision['facturas']} facturas SIAT registradas. Si alguna es real, guarda el respaldo: es un documento fiscal.");
        }

        if ($revision['ajenas'] !== []) {
            $this->line('Tablas que no son de MoziStock y no se tocan: '.implode(', ', $revision['ajenas']).'.');
        }

        foreach ($revision['problemas'] as $problema) {
            $this->error($problema);
        }

        if ($revision['problemas'] !== []) {
            return self::FAILURE;
        }

        if (! $this->option('ejecutar')) {
            $this->info('Vista previa: no se borró nada. Para borrar, repite el comando con --ejecutar.');

            return self::SUCCESS;
        }

        $this->warn('Esto no se puede deshacer. Solo se recupera con un respaldo de la base y de storage/app/private.');

        if ($this->ask('Escribe el nombre de la base de datos para confirmar') !== $revision['base']) {
            $this->error('El nombre no coincide: no se borró nada.');

            return self::FAILURE;
        }

        try {
            $resultado = $vaciar->ejecutar();
        } catch (Throwable $e) {
            $this->error('No se borró nada: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info("Listo: {$resultado['empresas']} empresas y {$resultado['usuarios']} usuarios borrados ({$resultado['filas']} registros). Vuelve a iniciar sesión.");

        return self::SUCCESS;
    }
}
