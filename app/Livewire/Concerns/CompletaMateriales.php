<?php

namespace App\Livewire\Concerns;

use App\Domain\Produccion\ProduccionSinStock;
use App\Models\User;
use App\Support\Decimal;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;

/**
 * Lo que producción puede necesitar antes de descontar: autorizar los materiales que quedarán en negativo y completar
 * los que no tienen costo. Lo usan aprobar una orden, registrar lo producido y envasar.
 *
 * La lista de materiales sin stock la calcula y la fija el servidor (Locked) y es lo único que se autoriza: si mientras
 * tanto falta otro, la acción rechaza todo, la lista se actualiza y hay que volver a autorizar. Aquí solo se muestra y
 * se recoge; validan ProduccionSinStock y CostosPendientes.
 */
trait CompletaMateriales
{
    /** @var list<int> materiales que se muestran como «quedará en negativo» */
    #[Locked]
    public array $materialesSinStock = [];

    /** «Tengo estos materiales y autorizo el stock negativo». */
    public bool $autorizoSinStock = false;

    /** @var array<int|string, mixed> producto_id => costo escrito */
    public array $costos = [];

    /** @var array<int|string, mixed> producto_id => marcado «No tiene costo» */
    public array $gratis = [];

    /**
     * Datos para AprobarOrden, FinalizarOrden y RegistrarEnvasado.
     *
     * @return array{sin_stock: list<int>, costos: array<int|string, mixed>, gratis: list<int|string>}
     */
    protected function datosMateriales(): array
    {
        return [
            'sin_stock' => $this->autorizoSinStock ? $this->materialesSinStock : [],
            'costos' => $this->costos,
            'gratis' => array_keys(array_filter($this->gratis)),
        ];
    }

    /**
     * Si los materiales que faltan se pueden autorizar. Fija la lista que se está mostrando; si aparece uno nuevo, la
     * autorización anterior ya no vale. Se llama al dibujar la pantalla.
     *
     * @param  array<int, array{disponible: string, falta: string, hay: string, quedara: string}>  $faltantes  producto_id => faltante
     */
    protected function permiteSinStock(array $faltantes): bool
    {
        /** @var User $actor */
        $actor = Auth::user();
        $permitido = $faltantes !== [] && app(ProduccionSinStock::class)->permitida($actor);
        $ids = $permitido ? array_keys($faltantes) : [];

        if (array_diff($ids, $this->materialesSinStock) !== []) {
            $this->autorizoSinStock = false;
        }

        $this->materialesSinStock = $ids;

        return $permitido;
    }

    /**
     * Propone el último costo pagado en una compra; quien aprueba lo confirma o lo cambia.
     *
     * @param  array<int, string|null>  $pendientes  resultado de CostosPendientes::de()
     */
    protected function proponerCostos(array $pendientes): void
    {
        foreach ($pendientes as $id => $propuesto) {
            $this->costos[$id] ??= $propuesto ?? '';
        }
    }

    /**
     * Si cada material sin costo ya tiene uno escrito o está marcado como gratis (para habilitar el botón).
     *
     * @param  array<int, string|null>  $pendientes
     */
    protected function costosCompletos(array $pendientes): bool
    {
        foreach (array_keys($pendientes) as $id) {
            $texto = is_scalar($this->costos[$id] ?? null) ? trim((string) $this->costos[$id]) : '';
            $costo = Decimal::normalizar($texto, 6);

            if (! ($this->gratis[$id] ?? false) && ($costo === null || Decimal::comparar($costo, '0', 6) <= 0)) {
                return false;
            }
        }

        return true;
    }

    protected function olvidarMateriales(): void
    {
        $this->reset('materialesSinStock', 'autorizoSinStock', 'costos', 'gratis');
    }
}
