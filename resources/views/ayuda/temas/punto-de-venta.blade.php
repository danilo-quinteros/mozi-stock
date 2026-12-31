<p>El punto de venta (POS) está pensado para el mostrador: buscas o escaneas, cobras y sigues con el siguiente cliente, todo en una sola pantalla. Guarda y confirma la venta en un solo paso, con las mismas reglas de <x-ayuda.enlace tema="pedidos-y-ventas">Pedidos y ventas</x-ayuda.enlace>.</p>
<p><x-ayuda.ruta :pasos="['Ventas y finanzas', 'Pedidos', 'Venta rápida']" /></p>
<x-ayuda.video id="vender-pos" />
<x-ayuda.captura id="pos" alt="Punto de venta con catálogo y venta actual" />

<h2>Vender en el POS</h2>
<x-ayuda.pasos>
    <x-ayuda.paso titulo="Revisa tu caja">Arriba ves la <b>Caja de venta</b> y si está <b>abierta</b> o <b>cerrada</b>. Si está cerrada, pulsa <x-ayuda.ui>Abrir turno</x-ayuda.ui> e indica el fondo inicial (puede ser Bs 0,00). Tu carrito no se pierde.</x-ayuda.paso>
    <x-ayuda.paso titulo="Agrega productos">Tócalos en el catálogo, búscalos por nombre o escanea el código de barras. Si escaneas el mismo producto otra vez, se suma una unidad. Los que ya están en la venta quedan marcados en el catálogo con <b>Agregado</b> y su cantidad. Los botones de arriba filtran el catálogo: <x-ayuda.ui>Stock bajo</x-ayuda.ui>, <x-ayuda.ui>Granel</x-ayuda.ui>, <x-ayuda.ui>Envasado</x-ayuda.ui> y tus categorías. Se pueden combinar; <x-ayuda.ui>Todos</x-ayuda.ui> los quita.</x-ayuda.paso>
    <x-ayuda.paso titulo="Ajusta cantidades y cliente">Con <x-ayuda.ui>+</x-ayuda.ui> y <x-ayuda.ui>−</x-ayuda.ui> cambias la cantidad. Busca al cliente por nombre o CI/NIT; si no lo eliges, la venta es a <b>Consumidor final</b>.</x-ayuda.paso>
    <x-ayuda.paso titulo="Cobra">Elige el método de pago. En efectivo escribe el <b>Efectivo recibido</b> y el POS calcula el <b>Cambio</b>. Para fiar, activa <x-ayuda.ui>Venta a crédito</x-ayuda.ui> e indica la cuota inicial.</x-ayuda.paso>
    <x-ayuda.paso titulo="Confirma">Pulsa <x-ayuda.ui>Confirmar venta</x-ayuda.ui> o <kbd>F4</kbd>. Se descuenta el stock y se registra solo lo cobrado. Puedes imprimir el ticket en rollo desde <b>Última venta</b>.</x-ayuda.paso>
</x-ayuda.pasos>

<x-ayuda.pregunta titulo="¿Cómo sabe el sistema qué es a granel?">Por la ficha del producto. Es <b>a granel</b> si se vende por peso o volumen (kg, L, g, ml) y no tiene contenido. Es <b>envasado</b> si tiene contenido, como «Lavandina 2 L», o si lo obtienes envasando un granel. Lo que se vende por pieza, como una escoba, solo aparece en Todos. Los botones se muestran si vendes al menos un producto a granel.</x-ayuda.pregunta>

<h2>Atajos de teclado</h2>
<div class="table-wrap">
    <table>
        <thead><tr><th>Tecla</th><th>Qué hace</th></tr></thead>
        <tbody>
            <tr><td><kbd>F2</kbd></td><td>Enfoca el buscador para escanear o escribir.</td></tr>
            <tr><td><kbd>Enter</kbd></td><td>Agrega el producto escaneado o buscado.</td></tr>
            <tr><td><kbd>F4</kbd></td><td>Confirma la venta, si está lista.</td></tr>
            <tr><td><kbd>F8</kbd></td><td>Abre otra venta en una pestaña nueva; la actual queda en espera.</td></tr>
            <tr><td><kbd>Esc</kbd></td><td>Limpia la búsqueda.</td></tr>
        </tbody>
    </table>
</div>

<h2 id="vender-sin-stock">Vender sin stock registrado</h2>
<p>A veces el producto está en la tienda, pero su compra todavía no se registró. Si el administrador lo permite en <x-ayuda.enlace tema="mi-empresa">Mi empresa</x-ayuda.enlace> y tu rol tiene el permiso <b>Vender sin stock</b>, puedes agregarlo igual.</p>
<p>Al confirmar aparece un solo aviso para toda la venta con lo que hay, lo que vendes y cómo quedará. Revisa que tienes el producto en la mano y pulsa <x-ayuda.ui>Sí, vender</x-ayuda.ui>. El cobro, la caja y la factura funcionan igual; solo el stock queda en negativo.</p>
<p>Los productos con <b>lote y vencimiento</b> necesitan stock, salvo que el administrador active también su opción. Si en la sucursal hay unidades vencidas, el aviso te lo dice: <b>revisa la fecha del producto antes de entregarlo</b>. El sistema no descuenta las vencidas.</p>
<x-ayuda.nota tipo="info">Para poner al día un stock negativo, ver <x-ayuda.enlace tema="ajustes-y-traspasos">Ajustes y traspasos</x-ayuda.enlace>.</x-ayuda.nota>

<h2>Varias ventas a la vez</h2>
<p>Si un cliente se demora, abre otra venta sin perder la actual: aparecen como pestañas en <b>Ventas abiertas</b>. Cada una conserva sus productos hasta que la confirmes o la canceles.</p>
<x-ayuda.nota tipo="consejo">Un lector de código de barras funciona como un teclado: no necesita configuración. Con el cursor en el buscador (<kbd>F2</kbd>), cada lectura agrega el producto.</x-ayuda.nota>

<h2>Cerrar el turno desde el POS</h2>
<p>Al terminar el día, toca el indicador de tu caja y elige <x-ayuda.ui>Cerrar turno</x-ayuda.ui>. Verás el fondo inicial, los cobros en efectivo y electrónicos y el <b>Efectivo esperado en caja</b>. Escribe lo que contaste y confirma. Más detalles en <x-ayuda.enlace tema="mi-caja">Mi caja y turnos</x-ayuda.enlace>.</p>
