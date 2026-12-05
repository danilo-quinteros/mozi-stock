<p>Una receta dice qué materias primas lleva un producto que fabricas, para una <b>cantidad base</b>. Las órdenes de producción la escalan: para la mitad de la cantidad base se usa la mitad de cada materia prima.</p>
<p><x-ayuda.ruta :pasos="['Producción', 'Recetas']" /></p>

<h2>Crear una receta</h2>
<x-ayuda.pasos>
    <x-ayuda.paso titulo="Pulsa «Nueva receta»" />
    <x-ayuda.paso titulo="Elige el producto fabricado">Debe existir en <x-ayuda.enlace tema="productos">Productos</x-ayuda.enlace>, estar activo y controlar stock.</x-ayuda.paso>
    <x-ayuda.paso titulo="Escribe la cantidad base">Por ejemplo, 100 L o 20 kg.</x-ayuda.paso>
    <x-ayuda.paso titulo="Agrega las materias primas">Busca o escanea cada una (<kbd>F2</kbd>) y escribe cuánto lleva la cantidad base. Puedes anotar el procedimiento, tiempos y cuidados.</x-ayuda.paso>
    <x-ayuda.paso titulo="Guarda la receta" />
</x-ayuda.pasos>
<x-ayuda.captura id="receta-detalle" alt="Detalle de una receta con sus materias primas" />

<h2>Versiones</h2>
<p>Cada vez que editas una receta se guarda una <b>versión nueva</b>. La anterior queda en el historial y las órdenes ya emitidas conservan los ingredientes de su versión. Una receta desactivada no permite emitir órdenes nuevas hasta que la actives.</p>
