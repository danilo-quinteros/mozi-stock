<?php

namespace App\Http\Controllers\ListasCompartidas;

use App\Domain\ListasCompartidas\Codigo;
use App\Domain\ListasCompartidas\SocioCyclone;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Enlace /compartido/{codigo} (§ 3): lleva a Nuevo pedido (Cyclone) o a Nueva compra (distribuidora) con la ventana
 * «Cargar desde código» abierta. No lee la lista: la pantalla la valida con ResolverLista, así el enlace no revela
 * si un código existe.
 */
class AbrirEnlaceController extends Controller
{
    public function __invoke(Request $request, string $codigo): RedirectResponse
    {
        $empresaId = $request->user()?->empresa_id === null ? null : (int) $request->user()->empresa_id;
        $codigo = Codigo::normalizar($codigo) ?? '';

        if (SocioCyclone::esCyclone($empresaId)) {
            return redirect()->route('pedidos.crear', ['lista' => $codigo]);
        }

        if (SocioCyclone::esDistribuidora($empresaId)) {
            return redirect()->route('compras.crear', ['lista' => $codigo]);
        }

        return redirect()->route('dashboard')->with('aviso', __('Código no válido o vencido.'));
    }
}
