<p>Con <b>Lotes y vencimientos</b>, el stock de los productos marcados se lleva por lote con su fecha de vencimiento. Las ventas descuentan primero del lote que vence antes y lo vencido no se vende.</p>
<p><x-ayuda.ruta :pasos="['Inventario', 'Vencimientos']" /></p>
<x-ayuda.captura id="vencimientos" alt="Pantalla de vencimientos con lotes por sucursal" />

<h2>Qué muestra</h2>
<ul>
    <li><b>Vencidos con stock</b>: unidades bloqueadas para la venta.</li>
    <li><b>Vencen en 30 días</b>: conviene venderlos primero.</li>
    <li><b>Sin fecha · por regularizar</b>: stock anterior al control por lote.</li>
</ul>
<p>La tabla lista cada lote con stock por sucursal. Al tocar un lote ves su <b>trazabilidad</b>: cada compra, venta, ajuste o traspaso que lo movió.</p>

<h2>Cómo entra y sale un lote</h2>
<x-ayuda.pasos>
    <x-ayuda.paso titulo="Marca el producto">En su ficha, activa <x-ayuda.ui>Controla lote y vencimiento</x-ayuda.ui>.</x-ayuda.paso>
    <x-ayuda.paso titulo="Al comprar o hacer una entrada">Cada línea pide el <b>N.º de lote</b> y el <b>vencimiento</b> (dd/mm/aaaa o mm/aaaa).</x-ayuda.paso>
    <x-ayuda.paso titulo="Al vender">El sistema descuenta solo del lote que vence primero.</x-ayuda.paso>
    <x-ayuda.paso titulo="Lo vencido">Se da de baja en Ajustes con <b>Salida → Vencido</b>.</x-ayuda.paso>
</x-ayuda.pasos>

<h2>Vender sin stock registrado</h2>
<p>Un producto con lote necesita stock para venderse. Si tu empresa lo permite en <x-ayuda.enlace tema="mi-empresa">Mi empresa</x-ayuda.enlace>, se puede vender igual y lo que falta queda <b>Sin lote</b>, en negativo, hasta que registres la compra o corrijas el conteo. Ver <x-ayuda.enlace tema="ajustes-y-traspasos">Ajustes y traspasos</x-ayuda.enlace>.</p>

<h2>Regularizar el stock sin fecha</h2>
<p>Al activar el control por lote en un producto que ya tenía stock, ese stock queda como <b>Sin lote (regularización)</b>. Con <x-ayuda.ui>Regularizar</x-ayuda.ui> indicas sus lotes reales después de un conteo. El total no cambia.</p>
<x-ayuda.nota tipo="info">Vencido significa que la fecha ya pasó: el mismo día del vencimiento todavía se vende.</x-ayuda.nota>
