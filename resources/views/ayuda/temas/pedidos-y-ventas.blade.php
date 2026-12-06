<p>Pedidos y ventas es un solo módulo: armas un pedido con cliente, productos, precios y descuentos, y lo guardas como <b>cotización</b> o lo <b>confirmas como venta</b>. Solo la venta confirmada descuenta stock y registra el cobro.</p>
<p><x-ayuda.ruta :pasos="['Ventas y finanzas', 'Pedidos']" /></p>
<x-ayuda.video id="cotizacion" />

<h2>La lista de pedidos</h2>
<p>Arriba ves cuántas cotizaciones están pendientes, cuántos pedidos se convirtieron en venta y cuántos se cancelaron. Las pestañas filtran la lista:</p>
<ul>
    <li><x-ayuda.ui>Todos</x-ayuda.ui>, <x-ayuda.ui>Cotizaciones</x-ayuda.ui> y <x-ayuda.ui>Ventas</x-ayuda.ui>.</li>
    <li><x-ayuda.ui>A crédito</x-ayuda.ui>: ventas con saldo pendiente y acceso a su <x-ayuda.ui>Historial de pagos</x-ayuda.ui>.</li>
    <li><x-ayuda.ui>Despachos</x-ayuda.ui>: solo si tu empresa usa <x-ayuda.enlace tema="despachos">Despachos</x-ayuda.enlace>.</li>
</ul>
<p>Puedes buscar por número, cliente o CI/NIT, filtrar por estado y descargar la lista con <x-ayuda.ui>Exportar CSV</x-ayuda.ui>.</p>
<x-ayuda.captura id="pedidos-lista" alt="Lista de pedidos y ventas con sus pestañas" />

<h2>Crear un pedido</h2>
<x-ayuda.pasos>
    <x-ayuda.paso titulo="Pulsa «Nuevo pedido»">Para vender rápido en mostrador usa <x-ayuda.ui>Venta rápida</x-ayuda.ui>, que abre el <x-ayuda.enlace tema="punto-de-venta">Punto de venta</x-ayuda.enlace>.</x-ayuda.paso>
    <x-ayuda.paso titulo="Revisa la sucursal y elige el cliente">Busca al cliente por nombre o CI/NIT. Si no existe, regístralo con el botón <x-ayuda.ui>+</x-ayuda.ui> sin salir del pedido. Sin cliente, la venta queda a nombre de <b>Consumidor final</b>.</x-ayuda.paso>
    <x-ayuda.paso titulo="Agrega los productos">Haz clic en el buscador: se abre la lista de tus productos. Marca los que quieras y pulsa <x-ayuda.ui>Agregar marcados a la tabla</x-ayuda.ui>. También puedes escribir el nombre (la lista se filtra) o escanear el código de barras. En cada línea eliges la cantidad, la <b>lista de precio</b> (Consumidor, Minorista o Mayorista) y un descuento en Bs o en %. Si el stock no alcanza, la línea lo avisa.</x-ayuda.paso>
    <x-ayuda.paso titulo="Aplica un descuento global si corresponde">En el <b>Resumen</b>, en Bs o en %, sobre el total. El resumen muestra el subtotal, los descuentos y el <b>Total del pedido</b>.</x-ayuda.paso>
    <x-ayuda.paso titulo="Elige la forma de pago">Efectivo, Electrónico o Mixto y, si es a crédito, activa <x-ayuda.ui>Pago en cuotas</x-ayuda.ui>. Lo explica <x-ayuda.enlace tema="formas-de-pago">Formas de pago</x-ayuda.enlace>.</x-ayuda.paso>
    <x-ayuda.paso titulo="Guarda o confirma"><x-ayuda.ui>Guardar cotización</x-ayuda.ui> lo deja pendiente sin tocar stock ni caja. <x-ayuda.ui>Confirmar venta</x-ayuda.ui> muestra un resumen final; al aceptarlo se descuenta el stock y se registra el cobro.</x-ayuda.paso>
</x-ayuda.pasos>
<x-ayuda.captura id="pedido-editor" alt="Editor de pedido con cliente, productos y forma de pago" />

<x-ayuda.nota tipo="importante" titulo="Para cobrar en efectivo necesitas tu caja abierta">Si eres vendedor, el efectivo que cobras entra al turno de tu caja. Si tu caja está cerrada, ábrela con <x-ayuda.ui>Abrir caja</x-ayuda.ui> en la barra superior antes de confirmar. Lo explica <x-ayuda.enlace tema="mi-caja">Mi caja y turnos</x-ayuda.enlace>.</x-ayuda.nota>

<h2>Trabajar con cotizaciones</h2>
<ul>
    <li>Una cotización guardada se puede abrir y modificar todas las veces que haga falta.</li>
    <li><x-ayuda.ui>Imprimir cotización</x-ayuda.ui> genera un documento para entregar al cliente.</li>
    <li><x-ayuda.ui>Cancelar pedido</x-ayuda.ui> la conserva como registro cancelado: no movió stock ni dinero y ya no se puede modificar.</li>
    <li>Cuando el cliente acepta, ábrela y pulsa <x-ayuda.ui>Confirmar venta</x-ayuda.ui>.</li>
</ul>

<h2>El detalle de una venta</h2>
<p>Al abrir una venta confirmada ves tres cifras separadas: <b>Valor vendido</b>, <b>Cobrado</b> (dinero recibido) y <b>Saldo pendiente</b>. Debajo están los productos, los cobros recibidos y las devoluciones.</p>
<ul>
    <li><x-ayuda.ui>Imprimir</x-ayuda.ui>: comprobante de la venta.</li>
    <li><x-ayuda.ui>Historial de pagos y cobrar</x-ayuda.ui>: si quedó saldo, para registrar abonos. Ver <x-ayuda.enlace tema="ventas-a-credito">Ventas a crédito y abonos</x-ayuda.enlace>.</li>
    <li><x-ayuda.ui>Registrar devolución</x-ayuda.ui>: ver <x-ayuda.enlace tema="devoluciones">Devoluciones</x-ayuda.enlace>.</li>
</ul>
<x-ayuda.captura id="venta-detalle" alt="Detalle de una venta confirmada" />

<h2>Preguntas frecuentes</h2>
<x-ayuda.pregunta titulo="¿Puedo modificar una venta ya confirmada?">No. Una venta confirmada no se reescribe para que los reportes y la caja cuadren siempre. Si el cliente devuelve algo, registra una devolución; si un cobro estuvo mal, anúlalo en el historial de pagos y regístralo de nuevo.</x-ayuda.pregunta>
<x-ayuda.pregunta titulo="Pulsé dos veces «Confirmar venta». ¿Se duplicó?">No. El sistema reconoce el reintento y registra la venta, el cobro y el movimiento de stock una sola vez.</x-ayuda.pregunta>
<x-ayuda.pregunta titulo="¿Por qué una lista de precio aparece deshabilitada?">Porque el producto no tiene precio en esa lista. Cárgalo en <x-ayuda.enlace tema="productos">Productos</x-ayuda.enlace>.</x-ayuda.pregunta>
<x-ayuda.pregunta titulo="¿Puedo registrar la venta a nombre de otro vendedor?">Solo si tu rol tiene el permiso «Elegir el vendedor del pedido». En ese caso aparece el campo <b>Vendedor</b> con los usuarios que venden en esa sucursal.</x-ayuda.pregunta>
