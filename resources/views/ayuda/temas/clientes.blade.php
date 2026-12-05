<p>El directorio de clientes guarda sus datos y su historial: ventas, cobros y saldo pendiente.</p>
<p><x-ayuda.ruta :pasos="['Gestión', 'Clientes']" /></p>
<x-ayuda.captura id="clientes" alt="Directorio de clientes" />

<h2>Registrar un cliente</h2>
<p>Con <x-ayuda.ui>Nuevo cliente</x-ayuda.ui> escribes su nombre, CI/NIT, teléfono y correo. También puedes registrarlo sin salir de un pedido o del POS, con el botón <x-ayuda.ui>+</x-ayuda.ui> junto al buscador de clientes.</p>
<x-ayuda.nota tipo="info">Para vender a crédito el cliente debe estar registrado.</x-ayuda.nota>

<h2>La ficha del cliente</h2>
<p><x-ayuda.ui>Ver ficha</x-ayuda.ui> muestra tres cifras: <b>Valor vendido</b>, <b>Cobrado</b> (pagos realmente recibidos) y <b>Saldo pendiente</b>, más el historial de sus ventas y las cotizaciones pendientes.</p>
<x-ayuda.captura id="cliente-ficha" alt="Ficha de un cliente con ventas y saldo" />

<h2>Desactivar un cliente</h2>
<p>Un cliente inactivo no aparece en pedidos nuevos, pero conserva su historial. Se necesita el permiso «Activar y desactivar clientes».</p>
