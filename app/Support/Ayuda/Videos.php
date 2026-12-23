<?php

namespace App\Support\Ayuda;

use App\Models\User;

/**
 * Videos del manual (fase 2). Los genera `npm run manual:videos` (scripts/manual/videos.mjs) en public/manual/videos:
 * {id}.mp4, {id}.jpg (portada), {id}.vtt (subtítulos, también grabados en la imagen) e indice.json con el título, la
 * descripción, el tema del manual, el grupo, el orden y la duración de cada uno. Solo cuenta un video cuyo MP4 existe.
 *
 * @phpstan-type Video array{id: string, titulo: string, descripcion: string, tema: string|null, grupo: string, orden: int, segundos: int, mp4: string, portada: string|null}
 */
final class Videos
{
    public const CARPETA = 'manual/videos';

    /**
     * Grupos de la página Videos, en orden. Un grupo desconocido en el índice cuenta como «despues».
     *
     * @var array<string, string>
     */
    public const GRUPOS = [
        'inicio' => 'Empieza a vender hoy',
        'despues' => 'Cuando ya vendes',
        'servicios' => 'Empresas de servicios',
        'cyclone' => 'Distribuidores de Cyclone',
    ];

    /** @var array<string, Video>|null */
    private static ?array $cache = null;

    /**
     * @return array<string, Video>
     */
    public static function todos(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }

        $ruta = public_path(self::CARPETA.'/indice.json');
        $indice = is_file($ruta) ? json_decode((string) file_get_contents($ruta), true) : null;
        $videos = [];

        foreach (is_array($indice) ? $indice : [] as $id => $datos) {
            $mp4 = self::CARPETA."/{$id}.mp4";

            if (! is_string($id) || ! is_array($datos) || ! is_file(public_path($mp4))) {
                continue;
            }

            $portada = self::CARPETA."/{$id}.jpg";
            $grupo = (string) ($datos['grupo'] ?? '');
            $videos[$id] = [
                'id' => $id,
                'titulo' => (string) ($datos['titulo'] ?? $id),
                'descripcion' => (string) ($datos['descripcion'] ?? ''),
                'tema' => isset($datos['tema']) && is_string($datos['tema']) ? $datos['tema'] : null,
                'grupo' => array_key_exists($grupo, self::GRUPOS) ? $grupo : 'despues',
                'orden' => (int) ($datos['orden'] ?? PHP_INT_MAX),
                'segundos' => (int) ($datos['segundos'] ?? 0),
                'mp4' => asset($mp4).'?v='.filemtime(public_path($mp4)),
                'portada' => is_file(public_path($portada)) ? asset($portada).'?v='.filemtime(public_path($portada)) : null,
            ];
        }

        uasort($videos, fn (array $a, array $b): int => $a['orden'] <=> $b['orden']);

        return self::$cache = $videos;
    }

    /**
     * Videos que ve el usuario: el de un tema que no existe para él (una función que su empresa no tiene, como
     * Servicios) no aparece. Sin sesión, todos.
     *
     * @return array<string, Video>
     */
    public static function visibles(?User $usuario): array
    {
        return array_filter(self::todos(), fn (array $video): bool => $video['tema'] === null || Manual::visible($usuario, $video['tema']) !== null);
    }

    /**
     * Videos por grupo (título del grupo => videos), sin grupos vacíos. Con usuario, solo los que ve (visibles()).
     *
     * @return array<string, list<Video>>
     */
    public static function agrupados(?User $usuario = null, bool $filtrar = false): array
    {
        $grupos = [];
        $videos = $filtrar ? self::visibles($usuario) : self::todos();

        foreach (self::GRUPOS as $clave => $titulo) {
            $lista = array_values(array_filter($videos, fn (array $video): bool => $video['grupo'] === $clave));

            if ($lista !== []) {
                $grupos[$titulo] = $lista;
            }
        }

        return $grupos;
    }

    /**
     * @return Video|null
     */
    public static function video(string $id): ?array
    {
        return self::todos()[$id] ?? null;
    }

    /** Duración como «1:05». */
    public static function duracion(int $segundos): string
    {
        return intdiv($segundos, 60).':'.str_pad((string) ($segundos % 60), 2, '0', STR_PAD_LEFT);
    }

    /** Para las pruebas: vuelve a leer el índice. */
    public static function olvidar(): void
    {
        self::$cache = null;
    }
}
