<p>Es la primera pantalla después de entrar. Muestra cómo va el día de un vistazo, con accesos a lo más usado.</p>
<p><x-ayuda.ruta :pasos="['Inicio', 'Resumen']" /></p>
<x-ayuda.captura id="inicio-resumen" alt="Pantalla de inicio con los indicadores del día" />

<h2>Qué muestra</h2>
<p>Lo que ves depende de tu rol:</p>
<ul>
    <li><b>Administrador:</b> la empresa completa o la sucursal elegida en el menú. Ve <b>Cobrado hoy</b> (efectivo y electrónico), <b>Valor vendido hoy</b>, <b>Por cobrar a hoy</b> con lo vencido y los productos con <b>Stock bajo</b>.</li>
    <li><b>Vendedor:</b> su propia actividad en su sucursal: <b>Tus ventas hoy</b>, <b>Cobrado por ti hoy</b> y los pedidos pendientes.</li>
</ul>
<p>Debajo aparecen los gráficos de los últimos 7 días, las últimas ventas, los productos para <b>Reponer pronto</b> y los <b>Más vendidos</b> de los últimos 30 días.</p>
<p><b>Reponer pronto</b> y <b>Stock bajo</b> cuentan los productos en o bajo su mínimo que la sucursal maneja: los que tienen existencias, un mínimo propio o algún movimiento allí. Un producto que esa sucursal nunca tuvo no aparece. Si tu empresa usa producción, el administrador ve además una tarjeta aparte con las <x-ayuda.enlace tema="materias-primas">materias primas</x-ayuda.enlace>.</p>
<x-ayuda.nota tipo="info">El gráfico de cobros usa la fecha real en que se recibió cada pago (abonos incluidos). El de valor vendido usa la fecha de confirmación de cada venta. Lee <x-ayuda.enlace tema="conceptos-clave">Conceptos clave</x-ayuda.enlace> para entender la diferencia.</x-ayuda.nota>

<h2>Avisos del inicio</h2>
<ul>
    <li><b>Lotes vencidos o por vencer</b> (si tu empresa usa lotes): enlazan a <x-ayuda.enlace tema="vencimientos">Vencimientos</x-ayuda.enlace>.</li>
    <li><b>Productos sin precio</b>: se venderían a Bs 0,00. Ponles precio en <x-ayuda.enlace tema="productos">Productos</x-ayuda.enlace>.</li>
    <li><b>Suscripción por vencer</b> (solo el administrador): enlaza a <x-ayuda.enlace tema="suscripcion">Mi suscripción</x-ayuda.enlace>.</li>
</ul>
