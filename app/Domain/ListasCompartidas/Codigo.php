<?php

namespace App\Domain\ListasCompartidas;

/**
 * Código de una lista compartida: «CY-XXXX-XXXX», aleatorio criptográfico y sin letras confusas (0/O, 1/I/L).
 */
final class Codigo
{
    public const ALFABETO = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public const PREFIJO = 'CY';

    public static function generar(): string
    {
        $max = strlen(self::ALFABETO) - 1;
        $letras = '';

        for ($i = 0; $i < 8; $i++) {
            $letras .= self::ALFABETO[random_int(0, $max)];
        }

        return self::PREFIJO.'-'.substr($letras, 0, 4).'-'.substr($letras, 4);
    }

    /**
     * Acepta lo que escribe o pega el usuario («cy 7f3k 92qd», «CY7F3K92QD», el enlace completo) y lo devuelve como
     * «CY-7F3K-92QD», o null si no tiene la forma de un código.
     */
    public static function normalizar(string $texto): ?string
    {
        if (str_contains($texto, '/')) {
            $texto = (string) last(explode('/', rtrim($texto, '/')));
        }

        $limpio = (string) preg_replace('/[^A-Z0-9]/', '', mb_strtoupper(trim($texto)));

        if (str_starts_with($limpio, self::PREFIJO) && strlen($limpio) === 10) {
            $limpio = substr($limpio, 2);
        }

        if (strlen($limpio) !== 8 || strspn($limpio, self::ALFABETO) !== 8) {
            return null;
        }

        return self::PREFIJO.'-'.substr($limpio, 0, 4).'-'.substr($limpio, 4);
    }
}
