<p>Caja y arqueo es la vista del dinero real para quien supervisa: cuánto entró, cuánto salió y cuánto efectivo debe haber en cada caja, con todos los turnos y cierres.</p>
<p><x-ayuda.ruta :pasos="['Reportes', 'Caja y arqueo']" /></p>
<x-ayuda.captura id="caja-arqueo" alt="Caja y arqueo con entradas, salidas y cajas" />

<h2>Filtros</h2>
<p>Elige el período (Hoy, Ayer, 7 días, Este mes o una fecha), la sucursal y la caja. <b>Fuera de caja</b> muestra lo que no pasó por ningún cajón.</p>

<h2>Qué muestra</h2>
<ul>
    <li><b>Entró</b> y <b>Salió</b>, en efectivo y electrónico, y el <b>Neto de caja</b> (entradas − salidas; no es ganancia).</li>
    <li><b>Cajas en este momento</b>: el efectivo que debería haber en cada cajón ahora, con <x-ayuda.ui>Abrir caja</x-ayuda.ui> y <x-ayuda.ui>Cerrar caja</x-ayuda.ui>.</li>
    <li>Pestañas <b>Turnos y cierres</b>, <b>Movimientos</b>, <b>Por responsable</b> y <b>Por día y sucursal</b>.</li>
</ul>
<x-ayuda.nota tipo="info">Efectivo esperado = fondo inicial + cobros en efectivo − salidas en efectivo. Lo electrónico no va al cajón.</x-ayuda.nota>

<h2>Revisar un cierre</h2>
<p>En Turnos y cierres, <x-ayuda.ui>Ver</x-ayuda.ui> abre el arqueo del turno: quién abrió y cerró, el fondo, los cobros, lo esperado, lo contado y la diferencia con su motivo. Se puede imprimir.</p>
<p>Arriba aparecen avisos cuando una caja <b>sigue abierta desde un día anterior</b> o cuando un cierre tuvo <b>faltante</b> o <b>sobrante</b>.</p>

<h2>Corregir el fondo inicial</h2>
<p>El administrador y el encargado pueden corregir el fondo inicial de un turno <b>abierto</b>: en <x-ayuda.ui>Ver turno</x-ayuda.ui>, pulsa <x-ayuda.ui>Modificar</x-ayuda.ui> junto al fondo, escribe el importe y guarda. El detalle del turno muestra quién lo cambió, cuándo y los dos importes. Un turno cerrado ya no se modifica.</p>

<h2>Efectivo fuera de caja</h2>
<p>Quien supervisa cajas puede registrar un cobro o un pago en efectivo <b>fuera de caja</b>, por ejemplo dinero que recibió el dueño directamente. Ese dinero cuenta en los reportes, pero no entra ni sale del arqueo de ninguna caja.</p>
<x-ayuda.nota tipo="consejo">Cada pago aparece una sola vez, en la fecha y hora en que se recibió o pagó. <x-ayuda.ui>Exportar</x-ayuda.ui> descarga los movimientos del período.</x-ayuda.nota>
