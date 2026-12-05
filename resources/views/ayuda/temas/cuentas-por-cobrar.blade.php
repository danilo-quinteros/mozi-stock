<p>Cuentas por cobrar reúne todo lo que tus clientes te deben: las ventas a crédito y las deudas que registres a mano. Muestra lo pendiente, lo vencido y lo realmente cobrado.</p>
<p><x-ayuda.ruta :pasos="['Ventas y finanzas', 'Cuentas por cobrar']" /></p>
<x-ayuda.captura id="cuentas-por-cobrar" alt="Cuentas por cobrar con sus indicadores y la lista" />

<h2>La lista</h2>
<p>Arriba ves el <b>Total por cobrar</b>, lo <b>Vencido</b>, lo <b>Por vencer</b> y cuántos clientes tienen saldo. Puedes filtrar por estado, buscar por cliente, CI/NIT, concepto o número, por sucursal y por fechas de vencimiento.</p>
<ul>
    <li><x-ayuda.ui>Ver y cobrar</x-ayuda.ui> abre el <x-ayuda.enlace tema="ventas-a-credito">Historial de pagos</x-ayuda.enlace> de la cuenta para registrar un abono.</li>
    <li><x-ayuda.ui>Ver historial</x-ayuda.ui> aparece cuando ya no hay saldo.</li>
</ul>

<h2>Cobrar a un cliente que tiene varias deudas</h2>
<x-ayuda.pasos>
    <x-ayuda.paso titulo="Pulsa «Registrar cobro»">Arriba a la derecha.</x-ayuda.paso>
    <x-ayuda.paso titulo="Elige al cliente">Aparecen todas sus deudas con su saldo y vencimiento.</x-ayuda.paso>
    <x-ayuda.paso titulo="Elige cómo repartir el pago"><b>Automática</b>: paga primero los vencimientos más antiguos. <b>Manual</b>: escribes cuánto aplicar a cada deuda.</x-ayuda.paso>
    <x-ayuda.paso titulo="Completa los datos del cobro y confirma">Método, caja del efectivo, referencia y comprobante. El dinero entra a caja una sola vez, aunque se reparta entre varias deudas.</x-ayuda.paso>
</x-ayuda.pasos>
<x-ayuda.captura id="cobrar-cliente" alt="Registrar cobro repartido entre las deudas de un cliente" />

<h2>Cuenta manual</h2>
<p>Sirve para deudas que no vienen de una venta en MoziStock, por ejemplo el saldo que un cliente ya te debía antes de usar el sistema. Pulsa <x-ayuda.ui>Cuenta manual</x-ayuda.ui>, elige el cliente, el concepto, el importe y, si quieres, el vencimiento.</p>
<x-ayuda.nota tipo="info">Una cuenta manual no es una venta: no mueve stock ni suma al valor vendido. Necesitas el permiso «Crear cuentas por cobrar».</x-ayuda.nota>

<x-ayuda.nota tipo="importante" titulo="Regla de caja">En el reporte diario solo entra el dinero cobrado ese día. Una venta a crédito o una cuenta manual no suman como ingreso hasta que se cobran.</x-ayuda.nota>

<h2>Anular</h2>
<p>Con el permiso «Anular cobros» puedes anular un cobro o una cuenta manual. No se borran: quedan marcados como anulados, dejan de contar en los saldos y el historial conserva quién lo hizo.</p>
