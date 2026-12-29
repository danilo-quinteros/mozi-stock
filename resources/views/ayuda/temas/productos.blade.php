<p>Productos es el catálogo de tu empresa. Cada producto tiene una ficha única para todas las sucursales (nombre, precios, código) y su stock se lleva por sucursal.</p>
<p><x-ayuda.ruta :pasos="['Inventario', 'Productos']" /></p>
<x-ayuda.captura id="productos-lista" alt="Catálogo de productos con filtros y stock" />

<h2>El catálogo</h2>
<p>Busca por nombre, marca, código o código de barras, y filtra por categoría, marca, stock o precio. La columna de stock muestra la sucursal elegida y la <b>Alerta</b> marca lo que está sin stock, en negativo o en su mínimo.</p>
<x-ayuda.nota tipo="consejo">Para cambiar un precio rápido, haz clic sobre el precio en la tabla, escribe el nuevo y guarda. No hace falta abrir la ficha.</x-ayuda.nota>

<h2>Crear un producto</h2>
<x-ayuda.pasos>
    <x-ayuda.paso titulo="Pulsa «Nuevo producto»">Para cargar muchos de una vez usa la <x-ayuda.enlace tema="carga-rapida">Carga rápida</x-ayuda.enlace> o <x-ayuda.enlace tema="importar-productos">Importar productos</x-ayuda.enlace> desde Excel.</x-ayuda.paso>
    <x-ayuda.paso titulo="Datos del producto">Nombre, <b>unidad de medida</b> (por unidades enteras o por peso o medida, que admite cantidades como 1,5) y, si se vende en envase, el contenido: «Aceite 1 L». Opcionales: categoría, marca, código, código de barras, descripción e imagen (JPG, PNG o WebP).</x-ayuda.paso>
    <x-ayuda.paso titulo="Código">Déjalo en <b>Automático</b> y se genera al guardar con las tres primeras letras del nombre y un número: POLERA → POL-001. El código de barras se escanea o se escribe.</x-ayuda.paso>
    <x-ayuda.paso titulo="Precios de venta"><b>Consumidor</b> (el predeterminado), <b>Minorista</b> y <b>Mayorista</b>. En cada venta se elige una de estas listas.</x-ayuda.paso>
    <x-ayuda.paso titulo="Inventario"><x-ayuda.ui>Controla stock</x-ayuda.ui> viene activo; desactívalo para servicios o platos que no se cuentan. Define la <b>alerta de stock mínimo</b> general y, si quieres, un mínimo propio por sucursal.</x-ayuda.paso>
    <x-ayuda.paso titulo="Stock inicial (opcional)">Con <x-ayuda.ui>Cargar stock inicial</x-ayuda.ui> indicas la sucursal y la cantidad que ya tienes. Se registra como una entrada «Inventario inicial» en el historial; no mueve caja ni crea deudas.</x-ayuda.paso>
    <x-ayuda.paso titulo="Guarda">Con <x-ayuda.ui>Guardar producto</x-ayuda.ui>.</x-ayuda.paso>
</x-ayuda.pasos>
<x-ayuda.captura id="producto-formulario" alt="Formulario de nuevo producto" />

<x-ayuda.nota tipo="importante" titulo="El stock no se escribe en la ficha">Después de crearlo, el stock cambia solo con <x-ayuda.enlace tema="compras">Compras</x-ayuda.enlace>, ventas, devoluciones y <x-ayuda.enlace tema="ajustes-y-traspasos">Ajustes y traspasos</x-ayuda.enlace>. Así cada unidad tiene su historial.</x-ayuda.nota>

<h2>Categorías y unidades</h2>
<p>Desde la pantalla de productos creas y editas tus <b>categorías</b> (<x-ayuda.ui>Nueva categoría</x-ayuda.ui>) y tus <b>unidades de medida</b> (<x-ayuda.ui>Nueva unidad</x-ayuda.ui>), con su abreviatura y si admiten decimales.</p>

<h2>Dejar de vender un producto</h2>
<p>Desmarca <b>Producto activo</b> en la ficha. Un producto inactivo no aparece al vender, comprar ni ajustar, pero conserva su stock y su historial.</p>

<h2>Funciones según tu negocio</h2>
<ul>
    <li><b>Tallas y colores</b>: productos con combinaciones. Ver <x-ayuda.enlace tema="tallas-y-colores">Tallas y colores</x-ayuda.enlace>.</li>
    <li><b>Lote y vencimiento</b>: compras y entradas piden número de lote y fecha; lo vencido no se vende. Ver <x-ayuda.enlace tema="vencimientos">Lotes y vencimientos</x-ayuda.enlace>.</li>
</ul>

<h2>Preguntas frecuentes</h2>
<x-ayuda.pregunta titulo="¿Por qué no puedo dejar de controlar el stock?">Para desactivar «Controla stock», el producto debe tener 0 en todas las sucursales. Primero da de baja el stock con una salida en Ajustes.</x-ayuda.pregunta>
<x-ayuda.pregunta titulo="El inicio avisa «productos sin precio».">Son productos sin precio de consumidor: se venderían a Bs 0,00. Ponles precio desde la tabla o al registrar su compra.</x-ayuda.pregunta>
<x-ayuda.pregunta titulo="¿Puedo exportar el catálogo?">Sí, con <x-ayuda.ui>Exportar CSV</x-ayuda.ui>; se abre en Excel.</x-ayuda.pregunta>
