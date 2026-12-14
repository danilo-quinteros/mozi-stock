<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Ayuda\Manual;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View as Vistas;
use Illuminate\View\View;

/**
 * Centro de ayuda: el manual de usuario por módulo (App\Support\Ayuda\Manual). Solo contenido estático y
 * capturas con datos de demostración; no lee datos de ninguna empresa. Es público: sin sesión se ve el manual
 * completo. Con sesión, un tema de una función que la empresa no tiene responde 404, como el módulo.
 */
class AyudaController extends Controller
{
    public function indice(Request $request): View
    {
        /** @var User|null $usuario */
        $usuario = $request->user();

        return view('ayuda.indice', [
            'grupos' => Manual::agrupados($usuario),
            'tema' => null,
        ]);
    }

    public function tema(Request $request, string $tema): View
    {
        /** @var User|null $usuario */
        $usuario = $request->user();
        $datos = Manual::visible($usuario, $tema);
        $vista = 'ayuda.temas.'.$tema;
        abort_if($datos === null || ! Vistas::exists($vista), 404);

        // Anterior y siguiente en el orden del menú, para leer el manual de corrido.
        $orden = Manual::visibles($usuario);
        $posicion = (int) array_search($tema, array_column($orden, 'slug'), true);

        return view('ayuda.tema', [
            'grupos' => Manual::agrupados($usuario),
            'tema' => $datos,
            'vista' => $vista,
            'abrir' => Manual::pantalla($usuario, $datos),
            'anterior' => $orden[$posicion - 1] ?? null,
            'siguiente' => $orden[$posicion + 1] ?? null,
        ]);
    }
}
