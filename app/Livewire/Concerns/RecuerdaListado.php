<?php

namespace App\Livewire\Concerns;

use Livewire\Attributes\Locked;

/**
 * Formularios en página aparte (clientes y usuarios): al guardar o cancelar se vuelve al listado con la misma búsqueda y
 * página, como cuando el formulario se abría encima. El listado las envía en su enlace «Editar» (?q=…&page=…).
 */
trait RecuerdaListado
{
    /** @var array{q?: string, page?: int} */
    #[Locked]
    public array $listado = [];

    protected function recordarListado(): void
    {
        $buscar = request()->query('q');
        $pagina = filter_var(request()->query('page'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 2, 'max_range' => 100000]]);

        if (is_string($buscar) && trim($buscar) !== '') {
            $this->listado['q'] = mb_substr(trim($buscar), 0, 150);
        }

        if (is_int($pagina)) {
            $this->listado['page'] = $pagina;
        }
    }
}
