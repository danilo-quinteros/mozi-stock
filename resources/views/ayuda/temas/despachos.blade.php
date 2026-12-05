<p>Despachos sirve a empresas que venden y entregan después desde el almacén, como las distribuidoras. Cada venta pasa por tres estados de entrega: <b>Por despachar</b>, <b>Despachado</b> y <b>Entregado</b>.</p>
<p><x-ayuda.ruta :pasos="['Despachos']" /> o la pestaña <x-ayuda.ui>Despachos</x-ayuda.ui> de Pedidos.</p>
<x-ayuda.captura id="despachos" alt="Pestaña Despachos con ventas por despachar" />

<h2>Cómo funciona</h2>
<x-ayuda.pasos>
    <x-ayuda.paso titulo="Al confirmar la venta">Si el cliente se lleva todo en ese momento, marca la casilla <x-ayuda.ui>Entregado</x-ayuda.ui>. Si no, la venta queda <b>Por despachar</b>: el stock ya se descontó y la mercadería queda reservada en el almacén.</x-ayuda.paso>
    <x-ayuda.paso titulo="Despachar">El almacén autoriza la salida con <x-ayuda.ui>Despachar</x-ayuda.ui> e indica quién se lleva la mercadería. Si el cliente retira en el almacén, <x-ayuda.ui>Despachar y entregar</x-ayuda.ui> hace los dos pasos juntos.</x-ayuda.paso>
    <x-ayuda.paso titulo="Entregar">Cuando el cliente recibe, <x-ayuda.ui>Marcar entregado</x-ayuda.ui> con el nombre de quien recibe.</x-ayuda.paso>
</x-ayuda.pasos>

<x-ayuda.nota tipo="importante" titulo="La entrega no mueve stock ni dinero">El stock se descontó al confirmar la venta. Si el cliente paga al recibir, registra el abono aparte en el <x-ayuda.enlace tema="ventas-a-credito">Historial de pagos</x-ayuda.enlace>.</x-ayuda.nota>

<h2>Filtros y exportación</h2>
<p>Puedes filtrar por estado de entrega, buscar por cliente o CI/NIT, por sucursal y por fechas, y descargar la lista con <x-ayuda.ui>Exportar CSV</x-ayuda.ui>.</p>

<h2>Corregir una entrega</h2>
<p>Con el permiso «Corregir entregas», en el detalle de la venta puedes <x-ayuda.ui>Deshacer entrega</x-ayuda.ui> o <x-ayuda.ui>Deshacer despacho</x-ayuda.ui>, explicando el motivo. Cada cambio queda en el <b>Historial de entrega</b> con tu nombre.</p>
<x-ayuda.nota tipo="info">Para despachar se necesita el permiso «Autorizar despachos». La función se activa en <x-ayuda.enlace tema="mi-empresa">Mi empresa</x-ayuda.enlace> y no puede usarse junto con Pedidos en cocina.</x-ayuda.nota>
