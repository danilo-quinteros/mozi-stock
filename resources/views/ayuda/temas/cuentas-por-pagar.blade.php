<p>Cuentas por pagar reúne lo que tu empresa debe a proveedores y acreedores: compras y egresos que no pagaste completos, y obligaciones que registres a mano.</p>
<p><x-ayuda.ruta :pasos="['Ventas y finanzas', 'Cuentas por pagar']" /></p>
<x-ayuda.video id="compra-credito" />
<x-ayuda.captura id="cuentas-por-pagar" alt="Cuentas por pagar con indicadores y lista" />

<h2>De dónde salen las cuentas</h2>
<ul>
    <li><b>Compras</b> a crédito o con pago parcial: el saldo se crea solo al confirmar la <x-ayuda.enlace tema="compras">compra</x-ayuda.enlace>.</li>
    <li><b>Egresos</b> pendientes o con pago parcial: ver <x-ayuda.enlace tema="egresos">Egresos</x-ayuda.enlace>.</li>
    <li><b>Obligaciones manuales</b>: con <x-ayuda.ui>Nueva obligación</x-ayuda.ui>, por ejemplo una deuda con un proveedor anterior a MoziStock.</li>
</ul>

<h2>Pagar una cuenta</h2>
<x-ayuda.pasos>
    <x-ayuda.paso titulo="Pulsa «Ver y pagar»">En la fila de la cuenta.</x-ayuda.paso>
    <x-ayuda.paso titulo="Escribe lo que pagas ahora">Solo ese importe; no puede superar el saldo.</x-ayuda.paso>
    <x-ayuda.paso titulo="Elige el método y la caja">Si pagas en efectivo, sale del cajón de la caja que elijas.</x-ayuda.paso>
    <x-ayuda.paso titulo="Confirma">El pago queda con su fecha real, una sola vez, y el saldo baja.</x-ayuda.paso>
</x-ayuda.pasos>
<x-ayuda.nota tipo="importante" titulo="Una deuda no es una salida de dinero">Caja y reportes cuentan solo lo pagado, en la fecha de cada pago. Pagar una cuenta no crea otro egreso ni otra compra: no los registres de nuevo.</x-ayuda.nota>

<h2>El detalle de la cuenta</h2>
<p>Muestra el importe del documento, el total pagado, el saldo, los datos de origen, el respaldo adjunto, todos los pagos con su comprobante y el historial de cambios.</p>
<x-ayuda.nota tipo="info">Para usar esta pantalla se necesita el permiso «Cuentas por pagar».</x-ayuda.nota>
