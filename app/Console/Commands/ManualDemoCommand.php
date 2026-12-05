<?php

namespace App\Console\Commands;

use Database\Seeders\ManualDemoSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use PDO;

/**
 * Recrea la base de datos de demostración del manual de usuario (docs/MANUAL_DE_USUARIO.md).
 * Solo funciona sobre una base cuyo nombre termina en «_manual» y nunca en producción: borra
 * todas sus tablas en cada ejecución. La contraseña de los usuarios demo llega por la variable
 * MANUAL_DEMO_CLAVE (el script de capturas la genera al azar) y no se guarda en ningún archivo.
 */
class ManualDemoCommand extends Command
{
    protected $signature = 'mozistock:manual-demo
        {--referencias= : Archivo JSON donde guardar los ids que usa el script de capturas}';

    protected $description = 'Recrea la base de demostración del manual (solo bases *_manual, nunca en producción)';

    public function handle(): int
    {
        $conexion = (string) config('database.default');
        $config = (array) config("database.connections.{$conexion}");
        $base = (string) ($config['database'] ?? '');
        $clave = (string) getenv('MANUAL_DEMO_CLAVE');

        if (app()->environment('production') || ! str_ends_with($base, '_manual') || ($config['driver'] ?? '') !== 'mysql') {
            $this->error('Solo se ejecuta fuera de producción, en MySQL y con DB_DATABASE terminado en «_manual» (por ejemplo mozistock_manual).');

            return self::FAILURE;
        }

        if (strlen($clave) < 16) {
            $this->error('Define MANUAL_DEMO_CLAVE con al menos 16 caracteres (el script de capturas la genera).');

            return self::FAILURE;
        }

        // La base puede no existir todavía: se crea con una conexión sin base elegida.
        $pdo = new PDO(sprintf('mysql:host=%s;port=%s', $config['host'], $config['port']), (string) $config['username'], (string) $config['password']);
        $pdo->exec(sprintf('CREATE DATABASE IF NOT EXISTS `%s` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci', str_replace('`', '', $base)));
        DB::purge($conexion);

        $this->components->info("Recreando {$base}…");
        $this->components->task('Migraciones', fn () => $this->callSilently('migrate:fresh', ['--force' => true]) === self::SUCCESS);

        $seeder = app(ManualDemoSeeder::class);
        $seeder->clave = $clave;
        $this->components->task('Datos de demostración', fn () => $seeder->run());

        if (($archivo = $this->option('referencias')) !== null) {
            file_put_contents((string) $archivo, json_encode($this->referencias(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        }

        return self::SUCCESS;
    }

    /**
     * Ids de las pantallas de detalle que el manifiesto de capturas abre con {nombre}.
     *
     * @return array<string, mixed>
     */
    private function referencias(): array
    {
        $empresa = fn (string $nombre) => DB::table('empresas')->where('nombre', $nombre)->value('id');
        $tienda = $empresa('Minimarket Los Andes');
        $fabrica = $empresa('Laboratorio Limpio');
        $cliente = fn (string $nombre) => DB::table('clientes')->where('empresa_id', $tienda)->where('nombre', $nombre)->value('id');
        $maria = $cliente('María Fernanda Quispe');

        return [
            'correos' => ManualDemoSeeder::CORREOS,
            'venta_contado' => DB::table('ventas')->where('empresa_id', $tienda)->whereNull('cliente_id')->max('id'),
            'venta_credito' => DB::table('ventas')->where('cliente_id', $maria)->where('saldo_pendiente', '>', 0)->min('id'),
            'venta_devolucion' => DB::table('ventas')->where('cliente_id', $cliente('Jorge Antelo'))->max('id'),
            'pedido_pendiente' => DB::table('pedidos')->where('empresa_id', $tienda)->where('estado', 'pendiente')->min('id'),
            'cliente' => $maria,
            'rol_vendedor' => DB::table('roles')->where('empresa_id', $tienda)->where('plantilla', 'vendedor')->value('id'),
            'modelo' => DB::table('modelos')->where('empresa_id', $empresa('Moda Urbana'))->value('id'),
            'receta' => DB::table('productos')->where('empresa_id', $fabrica)->where('sku', 'SUA-001')->value('id'),
            'orden' => DB::table('ordenes_produccion')->where('empresa_id', $fabrica)->where('estado', 'finalizada')->value('id'),
        ];
    }
}
