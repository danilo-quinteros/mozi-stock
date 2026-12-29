<p>MoziStock sigue unas pocas reglas en todas sus pantallas. Conocerlas evita la mayoría de las dudas sobre por qué una cifra no es la que esperabas.</p>

<h2>Una cotización no es una venta</h2>
<p>En <x-ayuda.enlace tema="pedidos-y-ventas">Pedidos y ventas</x-ayuda.enlace> primero armas un <b>pedido</b>. Mientras está guardado como cotización:</p>
<ul>
    <li>No descuenta stock.</li>
    <li>No registra cobros ni entra a caja.</li>
    <li>No cuenta como ingreso en los reportes.</li>
</ul>
<p>Solo el botón <x-ayuda.ui>Confirmar venta</x-ayuda.ui> convierte el pedido en venta: en ese momento se descuenta el stock de la sucursal y se registra <b>únicamente lo que el cliente pagó</b>.</p>

<h2>Vendido no es lo mismo que cobrado</h2>
<p>Los reportes separan dos cifras:</p>
<div class="table-wrap">
    <table>
        <thead><tr><th>Cifra</th><th>Qué es</th></tr></thead>
        <tbody>
            <tr><td><b>Valor vendido</b></td><td>El total de las ventas confirmadas. Es actividad comercial, no dinero recibido.</td></tr>
            <tr><td><b>Cobrado</b></td><td>El dinero que realmente entró (efectivo y electrónico), en la fecha en que se recibió.</td></tr>
        </tbody>
    </table>
</div>
<x-ayuda.nota tipo="importante" titulo="Ejemplo con una venta a crédito">
    <p>Vendes Bs 200 a crédito el lunes con una cuota inicial de Bs 50. El martes el cliente abona Bs 30 y el jueves paga los Bs 120 restantes.</p>
    <p>Los cobros aparecen así: <b>lunes Bs 50</b>, <b>martes Bs 30</b> y <b>jueves Bs 120</b>. Nunca Bs 200 el lunes. El valor vendido del lunes sí es Bs 200.</p>
</x-ayuda.nota>

<h2>El stock pertenece a una sucursal</h2>
<p>El producto (nombre, precios, código) es uno solo para toda la empresa, pero su <b>stock</b> se lleva por sucursal. El stock solo cambia con operaciones que quedan en el historial:</p>
<ul>
    <li><b>Ventas confirmadas</b> y <b>devoluciones</b>.</li>
    <li><b>Compras</b> a proveedores.</li>
    <li><b>Entradas, salidas y ajustes</b> en <x-ayuda.enlace tema="ajustes-y-traspasos">Ajustes y traspasos</x-ayuda.enlace>.</li>
    <li><b>Traspasos</b> entre sucursales, que restan en el origen y suman en el destino en una sola operación.</li>
</ul>
<p>Por eso el formulario del producto no tiene un campo para escribir el stock a mano: cada cambio queda registrado con el usuario, la fecha y la sucursal.</p>

<h2>Caja: cada pago se cuenta una sola vez</h2>
<p>Cada cobro y cada pago entra a la caja <b>una sola vez</b>, en la fecha y hora reales. Por eso:</p>
<ul>
    <li>Una compra pagada ya registra su salida de dinero: no la vuelvas a registrar en <x-ayuda.enlace tema="egresos">Egresos</x-ayuda.enlace>.</li>
    <li>Pagar una cuenta por pagar no crea otra compra ni otro egreso.</li>
    <li>Un abono a un crédito suma a los cobros del día en que lo recibes, no del día de la venta.</li>
</ul>
<p>El efectivo se registra en la <b>caja</b> (el cajón) del turno abierto; lo electrónico (QR y transferencias) no va al cajón. Lo explica <x-ayuda.enlace tema="mi-caja">Mi caja y turnos</x-ayuda.enlace>.</p>

<h2>Nada se borra en silencio</h2>
<p>Las ventas, compras, egresos, cobros y movimientos de stock confirmados no se editan ni se eliminan. Para corregir se usa la operación que corresponde: una devolución, una anulación de cobro, corregir o anular una compra o un egreso, o un ajuste. Así el historial siempre explica cada cifra.</p>
