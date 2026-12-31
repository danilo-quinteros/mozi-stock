<p>Reportes generales tiene cuatro temas arriba: <x-ayuda.ui>Ventas</x-ayuda.ui>, <x-ayuda.ui>Cobros</x-ayuda.ui>, <x-ayuda.ui>Inventario</x-ayuda.ui> y <x-ayuda.ui>Créditos</x-ayuda.ui>. Cada uno muestra solo sus cifras.</p>
<p><x-ayuda.ruta :pasos="['Reportes', 'Reportes generales']" /></p>
<x-ayuda.captura id="reportes" alt="Reportes generales con indicadores y tablas" />

<h2>Cómo usarlo</h2>
<x-ayuda.pasos>
    <x-ayuda.paso>Elige el tema.</x-ayuda.paso>
    <x-ayuda.paso>En Ventas y Cobros, elige el rango de fechas (hasta un año). Inventario y Créditos muestran siempre lo de este momento.</x-ayuda.paso>
    <x-ayuda.paso>Toca una tarjeta para ver su lista. Con <x-ayuda.ui>Exportar CSV</x-ayuda.ui> descargas esa misma lista para abrirla en Excel.</x-ayuda.paso>
</x-ayuda.pasos>

<h2>Qué dice cada tarjeta</h2>
<div class="table-wrap">
    <table>
        <thead><tr><th>Tema</th><th>Tarjeta</th><th>Qué significa</th></tr></thead>
        <tbody>
            <tr><td>Ventas</td><td><b>Venta neta</b></td><td>Lo vendido menos las devoluciones, comparado con el período anterior.</td></tr>
            <tr><td>Ventas</td><td><b>Valor vendido</b></td><td>Ventas confirmadas en el período. No es dinero cobrado.</td></tr>
            <tr><td>Ventas</td><td><b>Devoluciones</b></td><td>Lo devuelto, en la fecha en que se registró la devolución.</td></tr>
            <tr><td>Ventas</td><td><b>Cotizaciones pendientes</b></td><td>Pedidos sin confirmar. Todavía no son ventas.</td></tr>
            <tr><td>Cobros</td><td><b>Total cobrado</b></td><td>Dinero recibido, por fecha del pago. No suma el dinero que vuelve al anular una compra, un egreso o un pago a un proveedor: eso solo se ve en caja.</td></tr>
            <tr><td>Cobros</td><td><b>Efectivo</b> y <b>Electrónico</b></td><td>El total, separado por medio de pago. De un pago mixto, cada tarjeta cuenta su parte.</td></tr>
            <tr><td>Cobros</td><td><b>Cobrado de créditos</b></td><td>Abonos recibidos. Ya están dentro del total.</td></tr>
            <tr><td>Inventario</td><td><b>Reponer pronto</b></td><td>Lo que está en o bajo su mínimo, primero lo más urgente, y cuánto falta para llegar al mínimo.</td></tr>
            <tr><td>Inventario</td><td><b>Sin stock</b></td><td>Lo que se agotó, aunque no tenga un mínimo.</td></tr>
            <tr><td>Inventario</td><td><b>Todo el inventario</b></td><td>Las existencias de cada sucursal.</td></tr>
            <tr><td>Inventario</td><td><b>Lotes por vencer</b></td><td>Solo si tu empresa usa lotes y vencimientos. Abre la pantalla Vencimientos.</td></tr>
            <tr><td>Créditos</td><td><b>Por cobrar</b></td><td>Todos los saldos de créditos y cuentas manuales.</td></tr>
            <tr><td>Créditos</td><td><b>Vencido</b> y <b>Vencen en 7 días</b></td><td>A quién cobrarle ya y a quién recordarle el pago.</td></tr>
            <tr><td>Créditos</td><td><b>Clientes con saldo</b></td><td>Cuánto debe cada cliente en total.</td></tr>
        </tbody>
    </table>
</div>
<p>Si tu empresa usa producción, en Inventario eliges también <x-ayuda.ui>Productos</x-ayuda.ui>, <x-ayuda.ui>Materias primas</x-ayuda.ui> o <x-ayuda.ui>Ambos</x-ayuda.ui>.</p>
<p>Los productos sin <b>Controla stock</b> no aparecen en Inventario.</p>

<h2>La comparación</h2>
<p>«Este mes hasta hoy» se compara con los mismos días del mes anterior; «El mes pasado», con el mes completo previo. «Hoy» muestra lo de ayer sin porcentaje, porque el día todavía no termina.</p>

<h2>Avisos</h2>
<p>En Cobros aparece un aviso si algún cierre de caja del período no cuadró. En Créditos, si debes a proveedores con la fecha vencida. Solo los ve quien tiene permiso para esas pantallas.</p>
<x-ayuda.nota tipo="importante" titulo="Vendido ≠ cobrado">Una venta a crédito de Bs 200 con Bs 50 de inicial suma Bs 200 al valor vendido del día, pero solo Bs 50 a los cobros. Cada abono posterior suma a los cobros del día en que se recibe. Ver <x-ayuda.enlace tema="conceptos-clave">Conceptos clave</x-ayuda.enlace>.</x-ayuda.nota>
<x-ayuda.nota tipo="info">Las devoluciones cuentan en la fecha en que se registran, aunque la venta sea de otro período. La venta original no se modifica.</x-ayuda.nota>
