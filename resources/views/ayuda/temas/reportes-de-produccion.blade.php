<p>Muestra lo producido en un período, su rendimiento, su costo y el consumo de materias primas, para detectar mermas y desvíos.</p>
<p><x-ayuda.ruta :pasos="['Producción', 'Reportes de producción']" /></p>
<x-ayuda.captura id="produccion-reportes" alt="Reportes de producción" />

<h2>Los indicadores</h2>
<ul>
    <li><b>Órdenes finalizadas</b> en el período, por fecha de finalización.</li>
    <li><b>Costo de producción</b>: consumo real por el costo guardado al aprobar.</li>
    <li><b>Órdenes con merma</b>: las que obtuvieron menos de lo planificado.</li>
</ul>

<h2>Los reportes</h2>
<ul>
    <li><b>Rendimiento</b>: lo obtenido sobre lo planificado. 100 % es exacto, menos es merma y más es excedente. Incluye el costo unitario de cada orden.</li>
    <li><b>Teórico contra usado</b>: lo que indicaba la receta escalada frente al consumo real de cada materia prima.</li>
</ul>
<x-ayuda.nota tipo="info">Solo cuentan las órdenes finalizadas en el período. Lo descontado por órdenes aprobadas sin finalizar aparece en <x-ayuda.enlace tema="ajustes-y-traspasos">Ajustes y traspasos</x-ayuda.enlace>, tipo Producción.</x-ayuda.nota>
