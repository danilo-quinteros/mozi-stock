<p>El envasado pasa un producto elaborado a granel (por ejemplo 100 L de detergente) a sus presentaciones (botellas de 1 L, bidones de 5 L). Descuenta el granel y los envases y hace entrar las unidades con el mismo lote del granel.</p>
<p><x-ayuda.ruta :pasos="['Producción', 'Envasado']" /></p>

<h2>Antes de envasar: configura las presentaciones</h2>
<p>En la ficha de cada presentación, sección <b>Producto obtenido mediante envasado</b>, elige el producto de origen (el granel), cuánto lleva cada envase y sus <b>materiales de envasado</b> (botella, tapa, etiqueta…).</p>

<h2>Registrar un envasado</h2>
<x-ayuda.pasos>
    <x-ayuda.paso titulo="Pulsa «Nuevo envasado»" />
    <x-ayuda.paso titulo="Elige el granel y su lote">Los lotes vencidos no se envasan.</x-ayuda.paso>
    <x-ayuda.paso titulo="Escribe las unidades buenas de cada presentación">Deja vacías las que no se envasan. El sistema calcula el granel y los materiales necesarios.</x-ayuda.paso>
    <x-ayuda.paso titulo="Ajusta lo que se usó">Si se usó más (derrames, envases dañados), escribe lo usado: la diferencia es la merma y su costo se reparte entre las presentaciones.</x-ayuda.paso>
    <x-ayuda.paso titulo="Pulsa «Registrar envasado»">Si no alcanza el stock de algún material, no se registra nada. Si tu empresa permite producir sin stock, puedes autorizar que los <b>envases</b> queden en negativo; el granel siempre necesita stock. Si falta el costo del granel o de un envase, se pide ahí mismo.</x-ayuda.paso>
</x-ayuda.pasos>
<x-ayuda.captura id="envasado" alt="Formulario de nuevo envasado" />
