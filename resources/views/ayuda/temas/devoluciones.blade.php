<p>Cuando un cliente devuelve productos, registras una <b>devolución</b> sobre la venta original. La venta no se modifica: la devolución queda aparte, con su fecha, su motivo y su efecto en stock y dinero.</p>
<p><x-ayuda.ruta :pasos="['Ventas y finanzas', 'Pedidos', 'Abrir la venta', 'Registrar devolución']" /></p>

<h2>Registrar una devolución</h2>
<x-ayuda.pasos>
    <x-ayuda.paso titulo="Abre la venta y pulsa «Registrar devolución»">Necesitas el permiso «Registrar devoluciones».</x-ayuda.paso>
    <x-ayuda.paso titulo="Indica cuánto se devuelve de cada producto">Hasta lo vendido menos lo ya devuelto. <x-ayuda.ui>Devolver todo lo disponible</x-ayuda.ui> llena todas las cantidades.</x-ayuda.paso>
    <x-ayuda.paso titulo="Decide si vuelve al stock">La casilla <x-ayuda.ui>Vuelve al stock</x-ayuda.ui> viene marcada. Desmárcala si el producto está dañado y no se puede volver a vender.</x-ayuda.paso>
    <x-ayuda.paso titulo="Revisa el resumen">Cada unidad vale lo que se cobró por ella, con sus descuentos. El resumen muestra cuánto <b>reduce el saldo del crédito</b> y cuánto es el <b>reembolso al cliente</b>.</x-ayuda.paso>
    <x-ayuda.paso titulo="Si hay reembolso, elige cómo pagarlo">Efectivo, Electrónico o Mixto. El reembolso se registra hoy, una sola vez, como salida de dinero.</x-ayuda.paso>
    <x-ayuda.paso titulo="Escribe el motivo y confirma">Pulsa <x-ayuda.ui>Revisar y confirmar</x-ayuda.ui> y luego <x-ayuda.ui>Confirmar devolución</x-ayuda.ui>.</x-ayuda.paso>
</x-ayuda.pasos>
<x-ayuda.captura id="devolucion" alt="Pantalla de devolución de una venta" />

<h2>Cómo se reparte el valor devuelto</h2>
<ul>
    <li>Si la venta tiene <b>saldo pendiente</b>, la devolución lo reduce primero. No se devuelve dinero por esa parte.</li>
    <li>Lo que supera el saldo se <b>reembolsa</b> al cliente.</li>
    <li>En los reportes, la devolución cuenta en la fecha en que se registra, aunque la venta sea de otro mes.</li>
</ul>
<x-ayuda.nota tipo="info">Si la venta todavía estaba <b>Por despachar</b> o <b>En cocina</b>, la mercadería no salió: todo vuelve al stock y, si devuelves todo, la venta queda cancelada.</x-ayuda.nota>
