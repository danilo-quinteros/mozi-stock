<p>Para ropa, calzado o cualquier producto que se vende en varias tallas o colores. Un <b>modelo</b> (por ejemplo «Polera Básica») agrupa sus <b>combinaciones</b> (M Negro, L Azul…). Cada combinación es un producto con su propio stock, SKU y código de barras.</p>
<p><x-ayuda.ruta :pasos="['Inventario', 'Productos']" /> y las listas en <x-ayuda.ruta :pasos="['Mi empresa', 'Tallas y colores']" /></p>

<h2>1. Prepara tus listas de tallas y colores</h2>
<p>En <b>Tallas y colores</b> creas grupos de tallas (Letras, Calzado, Pantalón…) y colores con un código corto. <x-ayuda.ui>Cargar lista sugerida</x-ayuda.ui> crea una base que puedes editar. El código del color forma el SKU sugerido: POL001-M-NEG.</p>
<x-ayuda.captura id="tallas-colores" alt="Listas de grupos de tallas y colores" />

<h2>2. Crea el modelo</h2>
<x-ayuda.pasos>
    <x-ayuda.paso titulo="Crea un producto nuevo y activa «Este producto tiene tallas y colores»">Los datos y precios que escribas son los del modelo.</x-ayuda.paso>
    <x-ayuda.paso titulo="Elige el grupo de tallas y los colores">Marca solo las tallas y colores que manejas. Sin tallas o sin colores también vale.</x-ayuda.paso>
    <x-ayuda.paso titulo="Revisa la cuadrícula de combinaciones">Cada celda será un producto. Revisa el SKU sugerido, agrega el código de barras si lo tienes, escribe el stock inicial (vacío = sin stock) o desmarca la combinación que no exista.</x-ayuda.paso>
    <x-ayuda.paso titulo="Guarda" />
</x-ayuda.pasos>

<h2>El detalle del modelo</h2>
<p>Muestra el stock por talla y color en cada sucursal y la tabla de combinaciones con su precio. Las combinaciones sin precio propio usan el del modelo y cambian con él; con <x-ayuda.ui>Cambiar precio</x-ayuda.ui> le das un precio propio a una sola.</p>
<x-ayuda.captura id="modelo-detalle" alt="Detalle de un modelo con stock por talla y color" />

<h2>Agrupar productos que ya tenías</h2>
<p>Si cargaste cada talla como producto suelto, márcalos en la lista de productos y pulsa <x-ayuda.ui>Agrupar en modelo</x-ayuda.ui>. Conservan su stock, su historial, su SKU y su código de barras; solo se les asigna modelo, talla y color. Antes de confirmar ves una vista previa de los cambios.</p>
<x-ayuda.nota tipo="info">Una talla o un color que ya se usa no se borra: se desactiva. Al renombrarlos, las combinaciones toman el nombre nuevo y las ventas pasadas conservan el anterior.</x-ayuda.nota>
