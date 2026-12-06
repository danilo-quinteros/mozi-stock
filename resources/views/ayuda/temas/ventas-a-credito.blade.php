<p>Una venta a crédito se entrega hoy y se cobra en partes. MoziStock guarda cada pago en su fecha real, así el reporte de cobros de cada día muestra solo el dinero que entró ese día.</p>
<p><x-ayuda.ruta :pasos="['Ventas y finanzas', 'Cuentas por cobrar', 'Ver historial']" /></p>
<x-ayuda.video id="venta-credito" />

<h2>1. Vender a crédito</h2>
<x-ayuda.pasos>
    <x-ayuda.paso titulo="Arma la venta">En <x-ayuda.enlace tema="pedidos-y-ventas">Pedidos y ventas</x-ayuda.enlace> o en el <x-ayuda.enlace tema="punto-de-venta">Punto de venta</x-ayuda.enlace>, con el cliente identificado.</x-ayuda.paso>
    <x-ayuda.paso titulo="Activa el crédito y escribe la cuota inicial">Puede ser Bs 0. Si es mixta, efectivo + electrónico deben sumar la cuota inicial.</x-ayuda.paso>
    <x-ayuda.paso titulo="Confirma la venta">Se descuenta el stock, se registra la cuota inicial como cobro de hoy y el resto queda como <b>saldo pendiente</b>.</x-ayuda.paso>
</x-ayuda.pasos>

<h2>2. Dónde se cobran los abonos</h2>
<p>Cada venta a crédito tiene su pantalla <b>Historial de pagos</b>. Llegas a ella de tres formas:</p>
<ul>
    <li>Desde <x-ayuda.enlace tema="cuentas-por-cobrar">Cuentas por cobrar</x-ayuda.enlace>: botón <x-ayuda.ui>Ver y cobrar</x-ayuda.ui> de la venta.</li>
    <li>Desde Pedidos, pestaña <x-ayuda.ui>A crédito</x-ayuda.ui>: enlace <x-ayuda.ui>Historial de pagos</x-ayuda.ui>.</li>
    <li>Desde el detalle de la venta: <x-ayuda.ui>Historial de pagos y cobrar</x-ayuda.ui>.</li>
</ul>
<x-ayuda.captura id="credito-historial" alt="Historial de pagos de una venta a crédito" />
<p>Arriba ves el <b>Total de venta</b>, el <b>Total cobrado</b> (cuota inicial más abonos) y el <b>Saldo pendiente</b>. La tabla lista cada pago con su fecha, su método y su comprobante.</p>

<h2>3. Registrar un abono</h2>
<x-ayuda.pasos>
    <x-ayuda.paso titulo="Escribe el importe recibido">Solo lo que el cliente te entregó ahora. No puede ser mayor que el saldo pendiente.</x-ayuda.paso>
    <x-ayuda.paso titulo="Elige el método">Efectivo, Electrónico o Mixto (efectivo + electrónico deben sumar el importe).</x-ayuda.paso>
    <x-ayuda.paso titulo="Revisa la caja del efectivo">El efectivo entra al turno de tu caja abierta. Si tu caja está cerrada, ábrela antes en la barra superior.</x-ayuda.paso>
    <x-ayuda.paso titulo="Agrega referencia o comprobante (opcional)">Número de transferencia, recibo o una foto del comprobante.</x-ayuda.paso>
    <x-ayuda.paso titulo="Confirma">El abono queda con la fecha y hora reales, cuenta en los cobros de hoy y el saldo baja al momento.</x-ayuda.paso>
</x-ayuda.pasos>
<x-ayuda.captura id="credito-registrar-cobro" alt="Formulario para registrar un abono" />

<x-ayuda.nota tipo="importante" titulo="Ejemplo: Bs 200 a crédito">
    <p>Lunes: venta de Bs 200 con cuota inicial de Bs 50. Martes: abono de Bs 30. Jueves: abono de Bs 120.</p>
    <p>Reporte de cobros: <b>lunes Bs 50 · martes Bs 30 · jueves Bs 120</b>. El saldo queda en Bs 0 y la venta figura como pagada.</p>
</x-ayuda.nota>

<h2>4. Condiciones del crédito: vencimiento o cuotas</h2>
<p>En la tarjeta <b>Condiciones del crédito</b>, el botón <x-ayuda.ui>Definir</x-ayuda.ui> permite elegir:</p>
<ul>
    <li><b>Sin vencimiento</b>: nunca figura como vencida.</li>
    <li><b>Fecha única de vencimiento</b>.</li>
    <li><b>Plan de cuotas</b>: <x-ayuda.ui>Generar cuotas</x-ayuda.ui> las reparte; puedes ajustar fechas e importes, pero deben sumar exactamente el saldo pendiente.</li>
</ul>
<p>Con plan de cuotas, al registrar un abono eliges cómo se aplica: <b>Automática</b> (cuotas más antiguas primero) o <b>Manual</b> (indicas cuánto va a cada cuota).</p>
<x-ayuda.nota tipo="info">Las condiciones no cambian el total vendido ni lo cobrado: solo ordenan el saldo.</x-ayuda.nota>

<h2>Preguntas frecuentes</h2>
<x-ayuda.pregunta titulo="Registré un abono por error. ¿Cómo lo corrijo?">Con el permiso «Anular cobros», usa <x-ayuda.ui>Anular cobro</x-ayuda.ui> en la fila del pago. El cobro queda marcado como anulado (no se borra) y el saldo vuelve a subir. Después registra el importe correcto.</x-ayuda.pregunta>
<x-ayuda.pregunta titulo="El cliente pagó varias deudas con un solo pago. ¿Lo registro venta por venta?">No hace falta. En Cuentas por cobrar usa <x-ayuda.ui>Registrar cobro</x-ayuda.ui>: eliges al cliente y el pago se reparte entre sus deudas. Ver <x-ayuda.enlace tema="cuentas-por-cobrar">Cuentas por cobrar</x-ayuda.enlace>.</x-ayuda.pregunta>
<x-ayuda.pregunta titulo="El cliente devolvió productos de una venta a crédito.">La devolución reduce primero el saldo pendiente; solo lo que supere el saldo se reembolsa. Ver <x-ayuda.enlace tema="devoluciones">Devoluciones</x-ayuda.enlace>.</x-ayuda.pregunta>
<x-ayuda.pregunta titulo="Me sale «Tu rol no permite registrar abonos».">Tu rol no tiene el permiso «Registrar abonos». Pídeselo al administrador.</x-ayuda.pregunta>
<x-ayuda.pregunta titulo="¿Puedo imprimir el estado de cuenta?">Sí. <x-ayuda.ui>Imprimir con desglose</x-ayuda.ui> genera el detalle de la venta con todos sus pagos.</x-ayuda.pregunta>
