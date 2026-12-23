<p>Para talleres, peluquerías, consultorios, técnicos y todo negocio que cobra por su trabajo. Un servicio se vende y se cobra igual que un producto, pero <b>no lleva stock</b>: nunca se agota y no pasa por compras ni ajustes.</p>
<p><x-ayuda.ruta :pasos="['Inventario', 'Servicios']" /></p>
<x-ayuda.video id="vende-servicios" />

<x-ayuda.nota titulo="¿No ves Servicios en el menú?">Aparece con la función <b>Servicios</b>. El tipo de negocio «Empresas de servicios» ya la trae. Otro negocio (por ejemplo, un taller que también vende repuestos) la enciende en <x-ayuda.enlace tema="mi-empresa">Mi empresa</x-ayuda.enlace>, en <b>Funciones del negocio</b>.</x-ayuda.nota>

<h2>Crear un servicio</h2>
<x-ayuda.pasos>
    <x-ayuda.paso titulo="Abre el formulario">En Servicios, pulsa <x-ayuda.ui>Nuevo servicio</x-ayuda.ui>.</x-ayuda.paso>
    <x-ayuda.paso titulo="Escribe el nombre y el precio">Son lo único obligatorio. El nombre es como lo buscarás al vender, por ejemplo «Lavado de motor».</x-ayuda.paso>
    <x-ayuda.paso titulo="Lo demás es opcional">Categoría, descripción de lo que incluye e imagen. El código se genera solo (<b>Auto</b>). Si vendes a otros precios, abre <x-ayuda.ui>Más precios</x-ayuda.ui> para el minorista y el mayorista.</x-ayuda.paso>
    <x-ayuda.paso titulo="Guarda">Pulsa <x-ayuda.ui>Guardar servicio</x-ayuda.ui>. Ya está en la lista y se puede vender.</x-ayuda.paso>
</x-ayuda.pasos>
<x-ayuda.captura id="servicio-formulario" alt="Formulario de servicio: nombre, categoría, código, descripción y precio" />

<p>¿Tienes muchos? En Servicios pulsa <x-ayuda.ui>Carga rápida</x-ayuda.ui>: en la pestaña <b>Servicios</b> escribes uno debajo de otro, solo con su nombre y precio (como en la <x-ayuda.enlace tema="carga-rapida">carga rápida de productos</x-ayuda.enlace>).</p>

<h2>La lista de servicios</h2>
<p>Muestra cada servicio con su código, categoría, precio y estado. Busca por nombre o código y pulsa <x-ayuda.ui>Editar</x-ayuda.ui> para cambiar el precio o desactivarlo: los inactivos no aparecen al vender. Los servicios no se mezclan con la lista de <x-ayuda.enlace tema="productos">Productos</x-ayuda.enlace>.</p>
<x-ayuda.captura id="servicios-lista" alt="Lista de servicios con código, categoría, precio y estado" />

<h2>Venderlo y cobrarlo</h2>
<p>Igual que un producto, en el <x-ayuda.enlace tema="punto-de-venta">punto de venta</x-ayuda.enlace> o en <x-ayuda.enlace tema="pedidos-y-ventas">Pedidos y ventas</x-ayuda.enlace>. Donde un producto muestra su stock, el servicio dice <b>Servicio</b>. Se cobra con cualquier <x-ayuda.enlace tema="formas-de-pago">forma de pago</x-ayuda.enlace>, también <x-ayuda.enlace tema="ventas-a-credito">a crédito</x-ayuda.enlace>, y una misma venta puede llevar servicios y productos (por ejemplo, el cambio de aceite y el aceite).</p>

<x-ayuda.nota tipo="importante" titulo="Un servicio no mueve stock">Al venderlo, el dinero entra a tu caja como en cualquier venta, pero no se descuenta nada del inventario. Por eso no aparece en <x-ayuda.enlace tema="compras">Compras</x-ayuda.enlace>, <x-ayuda.enlace tema="ajustes-y-traspasos">Ajustes y traspasos</x-ayuda.enlace> ni en las alertas de stock bajo.</x-ayuda.nota>

<h2>Preguntas frecuentes</h2>
<x-ayuda.pregunta titulo="¿Puedo devolver un servicio?">Sí, con una <x-ayuda.enlace tema="devoluciones">devolución</x-ayuda.enlace>: baja el saldo o reembolsa el dinero. No hay stock que reponer.</x-ayuda.pregunta>
<x-ayuda.pregunta titulo="¿Se puede facturar?">Sí, como cualquier venta. Para la <x-ayuda.enlace tema="facturacion-siat">factura SIAT</x-ayuda.enlace>, el servicio usa la unidad «Servicio» del SIN y necesita su código, por eso el código se genera solo.</x-ayuda.pregunta>
<x-ayuda.pregunta titulo="¿Qué pasa si apago la función Servicios?">El menú Servicios desaparece, pero no se borra nada: los servicios se siguen vendiendo. Para editarlos, vuelve a encender la función.</x-ayuda.pregunta>
<x-ayuda.pregunta titulo="¿Puedo convertir un producto en servicio?">No. Un producto se edita en Productos y un servicio en Servicios. Si cargaste un servicio como producto, desactiva el producto y crea el servicio.</x-ayuda.pregunta>
