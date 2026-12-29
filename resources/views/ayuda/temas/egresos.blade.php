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

<h2>Corregir o anular un egreso</h2>
<p>El egreso no se edita, pero se puede corregir o anular. Ábrelo con <x-ayuda.ui>Ver</x-ayuda.ui>. Los botones aparecen si eres administrador o si tu rol tiene el permiso <b>Corregir y anular egresos</b>.</p>
<ul>
    <li><x-ayuda.ui>Corregir</x-ayuda.ui>: si te equivocaste en el monto, la categoría, el proveedor u otro dato. Se abre el egreso ya llenado; cambia lo que estaba mal, escribe qué era y confirma. En un solo paso se registra el corregido, con número nuevo y la fecha de hoy, y se anula el equivocado. Si cierras sin confirmar, no cambia nada.</li>
    <li><x-ayuda.ui>Anular</x-ayuda.ui>: si el egreso no debió existir, por ejemplo si lo registraste dos veces.</li>
</ul>
<p>El egreso anulado queda en la lista marcado como «Anulado», pero ya no suma: su deuda se anula y lo pagado vuelve hoy a la caja que elijas. El día del egreso no cambia en caja, así que en la de hoy verás la devolución y, si corregiste, el pago nuevo.</p>
<x-ayuda.pregunta titulo="Corregí un egreso de otro mes.">El egreso corregido lleva la fecha de hoy, así que cuenta en los gastos de este mes y deja de contar en los del mes anterior.</x-ayuda.pregunta>
<x-ayuda.pregunta titulo="Dice que la deuda ya tiene pagos.">Abre la deuda en <x-ayuda.enlace tema="cuentas-por-pagar">Cuentas por pagar</x-ayuda.enlace>, anula sus pagos y vuelve al egreso.</x-ayuda.pregunta>

<h2>Categorías</h2>
<p>En la sección de categorías creas, renombras o desactivas las tuyas con <x-ayuda.ui>Nueva categoría</x-ayuda.ui>. Una categoría inactiva no se ofrece en egresos nuevos, pero los anteriores la conservan.</p>

<x-ayuda.nota tipo="importante" titulo="Las compras no son egresos">Una compra pagada ya registra su salida de dinero. Si además la cargas como egreso, el gasto se contaría dos veces. Aquí van solo los gastos que no son mercadería.</x-ayuda.nota>
