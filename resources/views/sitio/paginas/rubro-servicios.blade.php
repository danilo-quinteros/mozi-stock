<x-sitio.rubro :pagina="$pagina" :seo="$seo" :esquema="$esquema"
    etiqueta="Rubro · Empresas de servicios"
    titulo="Sistema para empresas de servicios en <span class='hl'>Bolivia</span>"
    lead="Registra tus servicios en segundos, cobra al contado, con QR o a crédito, y factura con el SIAT. Si también vendes repuestos o materiales, los manejas con su stock en el mismo sistema."
    :puntos="['Servicios sin inventario', 'Servicios y productos en una venta', 'Créditos y abonos']"
    :dolores="[
        ['Cobro a cuenta y pierdo el saldo', 'Cada venta a crédito tiene su historial de pagos. Registras cada abono el día que te pagan y ves al instante cuánto falta.'],
        ['Cobro la mano de obra y los repuestos juntos', 'En una misma venta agregas el servicio y los repuestos. Solo los repuestos descuentan stock; el servicio se cobra sin inventario.'],
        ['No sé cuánto entró hoy', 'La caja y los reportes de cobros muestran lo que realmente cobraste cada día, en efectivo y electrónico, separado de lo vendido a crédito.'],
        ['Me piden factura', 'Emite la factura en línea con el SIAT desde la venta confirmada, con el NIT de tu cliente.'],
    ]"
    :funciones="[
        ['briefcase', 'Servicios en un formulario simple', 'Nombre, precio y categoría. Sin stock, sin código de barras ni datos que no usas.'],
        ['doc', 'Presupuestos', 'Prepara un pedido para tu cliente. No cobra ni descuenta stock hasta que lo confirmas como venta.'],
        ['wallet', 'Créditos y abonos', 'Vende a crédito con cuota inicial y registra cada abono el día que se cobra.'],
        ['cash', 'Caja por turno', 'Abre y cierra caja con arqueo. Efectivo y QR por separado.'],
        ['box', 'Repuestos y materiales', 'Si también vendes productos, llevan su stock por sucursal como en cualquier tienda.'],
        ['receipt', 'Factura SIAT', 'Factura tus servicios en línea desde la venta cuando el cliente la pide.'],
    ]"
    :modulos="['punto-de-venta', 'creditos', 'caja', 'reportes', 'multisucursal', 'facturacion']"
    :preguntas="[
        ['¿Necesito cargar stock de mis servicios?', 'No. Un servicio se registra solo con su nombre y precio, y se vende sin inventario. Nunca aparece en compras, ajustes ni traspasos.'],
        ['¿Puedo vender servicios y productos en la misma venta?', 'Sí. Agregas la mano de obra y los repuestos en la misma venta; solo los productos descuentan stock de la sucursal.'],
        ['¿Puedo facturar mis servicios?', 'Sí. Con el plan Inventario + SIAT emites la factura en línea desde la venta, con la actividad económica de tu servicio.'],
        ['¿Puedo dar crédito a mis clientes?', 'Sí. Vendes con cuota inicial o sin ella y registras cada abono el día que se cobra. El saldo de cada cliente queda siempre a la vista.'],
    ]"
    cierre="Ordena tu negocio de servicios desde hoy">
    <x-slot:visual>
        <div class="visual-card">
            <div class="visual-title">Venta · Taller El Pistón<small>Servicio y repuestos</small></div>
            <div class="demo">
                <div class="demo-row"><span><b>Cambio de aceite</b><small>Servicio</small></span><strong>Bs 50,00</strong></div>
                <div class="demo-row"><span><b>Aceite 20W-50 × 4 L</b><small>Con stock</small></span><strong>Bs 180,00</strong></div>
                <div class="demo-row"><span><b>Filtro de aceite</b><small>Con stock</small></span><strong>Bs 30,00</strong></div>
                <div class="demo-foot"><span>A crédito · inicial Bs 100</span><b class="accent">Bs 260,00</b></div>
            </div>
        </div>
    </x-slot:visual>
</x-sitio.rubro>
