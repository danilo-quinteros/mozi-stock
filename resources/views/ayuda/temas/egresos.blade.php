<p>Egresos registra los gastos operativos del negocio que no son compras de mercadería: alquiler, sueldos, servicios, internet, transporte y similares.</p>
<p><x-ayuda.ruta :pasos="['Ventas y finanzas', 'Egresos']" /></p>
<x-ayuda.captura id="egresos" alt="Pantalla de egresos con la lista y las categorías" />

<h2>Registrar un egreso</h2>
<x-ayuda.pasos>
    <x-ayuda.paso titulo="Pulsa «Nuevo egreso»" />
    <x-ayuda.paso titulo="Elige la categoría y describe el gasto">Por ejemplo, categoría «Servicios», descripción «Internet de octubre». El proveedor es opcional.</x-ayuda.paso>
    <x-ayuda.paso titulo="Indica cómo se pagó"><b>Pagado ahora</b>, <b>Pago parcial</b> o <b>Pendiente de pago</b>. Lo que no pagues ahora va a <x-ayuda.enlace tema="cuentas-por-pagar">Cuentas por pagar</x-ayuda.enlace>.</x-ayuda.paso>
    <x-ayuda.paso titulo="Elige el medio y confirma">Efectivo, Electrónico o Mixto. El efectivo sale del cajón de la caja elegida.</x-ayuda.paso>
</x-ayuda.pasos>

<h2>Categorías</h2>
<p>En la sección de categorías creas, renombras o desactivas las tuyas con <x-ayuda.ui>Nueva categoría</x-ayuda.ui>. Una categoría inactiva no se ofrece en egresos nuevos, pero los anteriores la conservan.</p>

<x-ayuda.nota tipo="importante" titulo="Las compras no son egresos">Una compra pagada ya registra su salida de dinero. Si además la cargas como egreso, el gasto se contaría dos veces. Aquí van solo los gastos que no son mercadería.</x-ayuda.nota>
