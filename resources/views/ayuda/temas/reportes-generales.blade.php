<p>Reportes generales resume el negocio en un rango de fechas: dinero cobrado, valor vendido, devoluciones, stock y saldos por cobrar. Todo se puede exportar a CSV para abrirlo en Excel.</p>
<p><x-ayuda.ruta :pasos="['Reportes', 'Reportes generales']" /></p>
<x-ayuda.captura id="reportes" alt="Reportes generales con indicadores y tablas" />

<h2>Filtros</h2>
<p>Elige el rango de fechas (con preajustes o personalizado, hasta un año por consulta) y la sucursal.</p>

<h2>Los indicadores</h2>
<div class="table-wrap">
    <table>
        <thead><tr><th>Indicador</th><th>Qué significa</th></tr></thead>
        <tbody>
            <tr><td><b>Cobros reales</b></td><td>Dinero recibido por fecha efectiva del pago: cuotas iniciales y abonos incluidos. No suma el dinero que vuelve al anular una compra, un egreso o un pago a un proveedor: eso solo se ve en caja.</td></tr>
            <tr><td><b>Valor vendido</b></td><td>Ventas confirmadas en el período. Es actividad comercial, no ingreso.</td></tr>
            <tr><td><b>Pendiente por cobrar</b></td><td>Saldo a hoy de créditos y cuentas manuales.</td></tr>
            <tr><td><b>Cotizaciones pendientes</b></td><td>Pedidos sin confirmar. Siempre excluidos de los ingresos.</td></tr>
        </tbody>
    </table>
</div>

<h2>Las pestañas</h2>
<ul>
    <li><x-ayuda.ui>Ventas</x-ayuda.ui>: las ventas del período o sus devoluciones, con el valor vendido, lo devuelto y la venta neta.</li>
    <li><x-ayuda.ui>Cobros</x-ayuda.ui>: cada cobro con su fecha, origen, cliente, sucursal, quién lo recibió y el método.</li>
    <li><x-ayuda.ui>Inventario</x-ayuda.ui>: existencias a hoy por sucursal (no dependen del rango de fechas). Elige <x-ayuda.ui>Reponer pronto</x-ayuda.ui> para ver solo lo que está en o bajo su mínimo, primero lo más urgente. Si tu empresa usa producción, elige también <x-ayuda.ui>Productos</x-ayuda.ui>, <x-ayuda.ui>Materias primas</x-ayuda.ui> o ambos. El CSV sale con los mismos filtros.</li>
    <li><x-ayuda.ui>Créditos</x-ayuda.ui>: saldos por cobrar a hoy, por documento o agrupados por cliente.</li>
</ul>
<x-ayuda.nota tipo="importante" titulo="Vendido ≠ cobrado">Una venta a crédito de Bs 200 con Bs 50 de inicial suma Bs 200 al valor vendido del día, pero solo Bs 50 a los cobros. Cada abono posterior suma a los cobros del día en que se recibe. Ver <x-ayuda.enlace tema="conceptos-clave">Conceptos clave</x-ayuda.enlace>.</x-ayuda.nota>
<x-ayuda.nota tipo="info">Las devoluciones cuentan en la fecha en que se registran, aunque la venta sea de otro período. La venta original no se modifica.</x-ayuda.nota>
