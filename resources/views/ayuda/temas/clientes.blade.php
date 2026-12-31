<p>El directorio de clientes guarda sus datos y su historial: ventas, cobros y saldo pendiente.</p>
<p><x-ayuda.ruta :pasos="['Gestión', 'Clientes']" /></p>
<x-ayuda.captura id="clientes" alt="Directorio de clientes" />

<h2>Registrar un cliente</h2>
<p>Con <x-ayuda.ui>Nuevo cliente</x-ayuda.ui> escribes su nombre, CI/NIT, teléfono y correo. También puedes registrarlo sin salir de un pedido o del POS, con el botón <x-ayuda.ui>+</x-ayuda.ui> junto al buscador de clientes.</p>
<p>Abre <x-ayuda.ui>Más datos del cliente</x-ayuda.ui> para anotar su <b>categoría</b> (socio comercial, distribuidor, mayorista, empresarial o consumidor final) y dónde está: ciudad, municipio, zona y dirección. Todo es opcional y puedes completarlo después desde su ficha. La categoría es solo informativa: no cambia los precios.</p>
<x-ayuda.nota tipo="info">Para vender a crédito el cliente debe estar registrado.</x-ayuda.nota>

<h2>La ficha del cliente</h2>
<p><x-ayuda.ui>Ver ficha</x-ayuda.ui> muestra tres cifras: <b>Valor vendido</b>, <b>Cobrado</b> (pagos realmente recibidos) y <b>Saldo pendiente</b>, más el historial de sus ventas y las cotizaciones pendientes.</p>
<x-ayuda.captura id="cliente-ficha" alt="Ficha de un cliente con ventas y saldo" />

<h2>Desactivar un cliente</h2>
<p>Un cliente inactivo no aparece en pedidos nuevos, pero conserva su historial. Se necesita el permiso «Activar y desactivar clientes».</p>
