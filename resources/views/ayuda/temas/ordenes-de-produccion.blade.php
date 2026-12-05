<p>Una orden de producción registra la fabricación de un producto: descuenta las materias primas y hace entrar el producto terminado al stock con su lote y su costo.</p>
<p><x-ayuda.ruta :pasos="['Producción', 'Órdenes']" /></p>

<h2>El ciclo de una orden</h2>
<x-ayuda.pasos>
    <x-ayuda.paso titulo="Emitir">Con <x-ayuda.ui>Nueva orden</x-ayuda.ui> eliges el producto (con receta activa), la cantidad, la sucursal y la fecha. Ves las materias primas necesarias y si alcanzan. <b>Emitir no mueve stock.</b></x-ayuda.paso>
    <x-ayuda.paso titulo="Aprobar"><x-ayuda.ui>Aprobar</x-ayuda.ui> descuenta las materias primas del almacén. Si no alcanza el stock de alguna, no se descuenta nada. Las que tienen lote se toman del que vence primero, sin usar lotes vencidos.</x-ayuda.paso>
    <x-ayuda.paso titulo="Registrar lo producido">Con <x-ayuda.ui>Registrar lo producido</x-ayuda.ui> escribes la cantidad obtenida, el vencimiento del lote y el consumo real. Si se usó menos, la diferencia vuelve al almacén; si se usó más, se descuenta lo extra.</x-ayuda.paso>
    <x-ayuda.paso titulo="Finalizar">El producto entra al stock con su lote y su costo unitario. La orden muestra la merma o el excedente respecto de lo planificado.</x-ayuda.paso>
</x-ayuda.pasos>
<x-ayuda.captura id="orden-detalle" alt="Detalle de una orden de producción" />

<h2>Anular una orden</h2>
<p><x-ayuda.ui>Anular</x-ayuda.ui> pide un motivo. Si la orden estaba aprobada, las materias primas descontadas vuelven al almacén, a los mismos lotes. La orden no se borra: queda en el historial con tu nombre, la fecha y el motivo.</p>
