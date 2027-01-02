<?php

namespace App\Console\Commands;

use App\Domain\Migracion\Pruebas\CopiarDesdePruebas;
use App\Domain\Migracion\Pruebas\OrigenPruebas;
use App\Enums\TipoCuenta;
use App\Models\Empresa;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Copia a una empresa nueva las sucursales, usuarios, proveedores, materias primas y recetas que configuró en el entorno de pruebas
 * (otra base del mismo servidor). Sin --ejecutar solo muestra la vista previa. Sin --empresa-origen lista las empresas
 * de esa base.
 */
class CopiarDesdePruebasCommand extends Command
{
    protected $signature = 'mozistock:copiar-de-pruebas
        {empresa : ID de la empresa que recibe los datos en esta instalación}
        {--origen= : Nombre de la base de datos del entorno de pruebas}
        {--empresa-origen= : ID de la empresa en la base de pruebas; sin él se listan}
        {--usuario= : Correo del administrador que registra la copia (por defecto, el primero)}
        {--ejecutar : Guarda los datos; sin esta opción solo muestra la vista previa}';

    protected $description = 'Copia sucursales, usuarios, proveedores, materias primas y recetas desde el entorno de pruebas';

    public function handle(CopiarDesdePruebas $copiador): int
    {
        $empresa = Empresa::query()->find((int) $this->argument('empresa'));

        if ($empresa === null) {
            return $this->fallo('No existe esa empresa en esta instalación.');
        }

        $base = trim((string) $this->option('origen'));
        $origenId = (int) $this->option('empresa-origen');

        if ($base === '') {
            return $this->fallo('Indica la base de pruebas con --origen=nombre_de_la_base.');
        }

        if ($base === DB::connection()->getDatabaseName() && $origenId === (int) $empresa->id) {
            return $this->fallo('El origen y el destino son la misma empresa.');
        }

        try {
            $origen = OrigenPruebas::desdeBase($base);

            if ($origenId === 0) {
                $this->info("Empresas en {$base}:");
                $this->table(['ID', 'Empresa', 'Usuarios activos', 'Materias primas', 'Recetas'], array_map(array_values(...), $origen->empresas()));
                $this->line('Repite el comando con --empresa-origen=ID.');

                return self::SUCCESS;
            }

            $datos = $origen->leer($origenId);
        } catch (QueryException $e) {
            return $this->fallo("No se puede leer la base {$base}: {$e->getPrevious()?->getMessage()}");
        }

        if ($datos === null) {
            return $this->fallo("No existe la empresa {$origenId} en {$base}.");
        }

        $revision = $copiador->revisar($empresa, $datos);
        $this->info("De «{$datos['empresa']->nombre}» ({$base}) a «{$empresa->nombre}» (".DB::connection()->getDatabaseName().')');
        $this->table(['Dato', 'Nuevos', 'Ya están'], $revision['filas']);

        foreach ($revision['avisos'] as $aviso) {
            $this->line("  - {$aviso}");
        }

        if ($revision['problemas'] !== []) {
            return $this->fallo('No se puede copiar: '.implode(' ', $revision['problemas']));
        }

        if (! $this->option('ejecutar')) {
            $this->info('Vista previa: no se guardó nada. Para copiar, repite el comando con --ejecutar.');

            return self::SUCCESS;
        }

        $actor = User::query()->where('empresa_id', $empresa->id)->where('tipo', TipoCuenta::Administrador)->where('activo', true)
            ->when(filled($this->option('usuario')), fn ($q) => $q->where('email', mb_strtolower((string) $this->option('usuario'))))
            ->orderBy('id')->first();

        if ($actor === null) {
            return $this->fallo('La empresa no tiene un administrador activo con ese correo.');
        }

        try {
            $resultado = $copiador->ejecutar($actor, $empresa, $datos);
        } catch (Throwable $e) {
            return $this->fallo('No se guardó nada: '.$e->getMessage());
        }

        $this->info("Listo: {$resultado['sucursales']} sucursales, {$resultado['usuarios']} usuarios, {$resultado['proveedores']} proveedores, {$resultado['productos']} materias primas y productos, {$resultado['recetas']} recetas.");

        return self::SUCCESS;
    }

    private function fallo(string $mensaje): int
    {
        $this->error($mensaje);

        return self::FAILURE;
    }
}
