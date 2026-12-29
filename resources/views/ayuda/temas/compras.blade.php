<p>Una compra registra la mercadería que llega de un proveedor: ingresa el stock a una sucursal y registra lo que pagaste, una sola vez. Lo que no pagues queda en <x-ayuda.enlace tema="cuentas-por-pagar">Cuentas por pagar</x-ayuda.enlace>.</p>
<p><x-ayuda.ruta :pasos="['Inventario', 'Compras']" /></p>
<x-ayuda.video id="compra-stock" />
<x-ayuda.captura id="compras-lista" alt="Historial de compras" />

<h2>Registrar una compra</h2>
<x-ayuda.pasos>
    <x-ayuda.paso titulo="Pulsa «Nueva compra»" />
    <x-ayuda.paso titulo="Datos de la operación">Sucursal donde entra el stock, proveedor y una referencia (número de factura o descripción breve). Si el proveedor no existe, créalo con <x-ayuda.ui>+ Nuevo proveedor</x-ayuda.ui>.</x-ayuda.paso>
    <x-ayuda.paso titulo="Agrega los productos">Busca o escanea cada producto (<kbd>F2</kbd> enfoca el buscador) y escribe la <b>cantidad</b> y el <b>costo unitario</b>. También puedes actualizar su precio de venta. El filtro de stock bajo te muestra lo que conviene reponer.</x-ayuda.paso>
    <x-ayuda.paso titulo="Elige cómo pagas"><b>Contado</b> (pago total ahora), <b>Crédito</b> (pago posterior) o <b>Pago parcial</b>. Si pagas algo ahora, elige Efectivo, Electrónico o Mixto.</x-ayuda.paso>
    <x-ayuda.paso titulo="Revisa y confirma"><x-ayuda.ui>Revisar y confirmar</x-ayuda.ui> muestra el resumen. <x-ayuda.ui>Confirmar compra</x-ayuda.ui> ingresa el stock y registra el pago.</x-ayuda.paso>
</x-ayuda.pasos>
<x-ayuda.captura id="compra-nueva" alt="Formulario de nueva compra con productos" />

<x-ayuda.nota tipo="importante" titulo="Una compra, una salida de dinero">No registres la misma compra otra vez en Egresos ni como entrada en Ajustes: el stock y el pago se contarían dos veces.</x-ayuda.nota>

<h2>Después de confirmar</h2>
<p>La compra no se edita, pero se puede corregir o anular. En su detalle ves los productos, el pago, la entrada de stock que generó y, si quedó saldo, su cuenta por pagar.</p>
<h2>Corregir o anular una compra</h2>
<p>Abre la compra. Los botones aparecen si eres administrador o si tu rol tiene el permiso <b>Corregir y anular compras</b>.</p>
<ul>
    <li><x-ayuda.ui>Corregir</x-ayuda.ui>: si te equivocaste en el precio, el proveedor, la cantidad u otro dato. Se abre la compra ya llenada; cambia lo que estaba mal, escribe qué era y confirma. En un solo paso se registra la corregida, con número nuevo y la fecha de hoy, y se anula la equivocada. Si sales sin confirmar, no cambia nada.</li>
    <li><x-ayuda.ui>Anular</x-ayuda.ui>: si la compra no debió existir, por ejemplo si la registraste dos veces.</li>
</ul>
<p>La compra anulada queda en el historial marcada como «Anulada», pero ya no suma: su stock sale, su deuda se anula y lo pagado vuelve hoy a la caja que elijas. El día de la compra no cambia, así que en la caja de hoy verás la devolución y, si corregiste, el pago nuevo.</p>
<x-ayuda.pregunta titulo="No me deja anular: ya se usó parte.">Parte de esa mercadería ya se vendió, se usó en producción o se traspasó, y no hay stock suficiente para sacarla. Si solo está mal el precio o el proveedor, usa <b>Corregir</b> y deja la misma cantidad: eso sí funciona.</x-ayuda.pregunta>
<x-ayuda.pregunta titulo="Dice que la deuda ya tiene pagos.">Abre la deuda en <x-ayuda.enlace tema="cuentas-por-pagar">Cuentas por pagar</x-ayuda.enlace>, anula sus pagos y vuelve a la compra.</x-ayuda.pregunta>
<x-ayuda.pregunta titulo="¿Qué pasa con el costo de la materia prima?">El costo promedio se vuelve a calcular como si la compra equivocada no hubiera existido. Las órdenes de producción ya aprobadas conservan el costo que tenían.</x-ayuda.pregunta>

<h2>Otras preguntas</h2>
<x-ayuda.pregunta titulo="¿Cómo devuelvo mercadería al proveedor?">Registra una salida en <x-ayuda.enlace tema="ajustes-y-traspasos">Ajustes</x-ayuda.enlace> con el motivo «Devolución a proveedor».</x-ayuda.pregunta>
<x-ayuda.pregunta titulo="Compro productos con lote y vencimiento.">Si el producto controla lotes, cada línea pide el número de lote y el vencimiento. Un lote ya vencido entra al stock, pero bloqueado para la venta.</x-ayuda.pregunta>
