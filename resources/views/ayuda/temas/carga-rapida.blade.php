<p>La forma más rápida de empezar a vender: escribes tus productos uno debajo de otro, con su nombre, su precio y, si quieres, el stock que tienes hoy. No necesitas Excel.</p>
<p><x-ayuda.ruta :pasos="['Inventario', 'Productos', 'Carga rápida']" /></p>
<x-ayuda.video id="carga-productos" />

<h2>Qué escribir en cada columna</h2>
<ul>
    <li><b>Nombre del producto</b> (obligatorio): como lo buscarás al vender, por ejemplo «Coca-Cola 2 L».</li>
    <li><b>Precio consumidor</b> (obligatorio): lo que cobras al cliente, por ejemplo 13,50.</li>
    <li><b>Stock actual</b> (opcional): lo que tienes hoy. Si lo vas a cargar con una <x-ayuda.enlace tema="compras">compra</x-ayuda.enlace>, déjalo vacío: así también queda registrado el costo.</li>
    <li><b>Código de barras</b> (opcional): con lector, haz clic en la casilla y escanea.</li>
</ul>
<p>Categoría, precios minorista y mayorista y stock mínimo los agregas después, editando el producto en <x-ayuda.enlace tema="productos">Productos</x-ayuda.enlace>.</p>

<h2>Los pasos</h2>
<x-ayuda.pasos>
    <x-ayuda.paso titulo="Abre la carga rápida">En Productos, pulsa <x-ayuda.ui>Carga rápida</x-ayuda.ui>. Si tu catálogo está vacío, el botón aparece en el centro de la pantalla.</x-ayuda.paso>
    <x-ayuda.paso titulo="Escribe tus productos">Una fila por producto. <b>Enter</b> pasa a la fila de abajo y, al llegar a la última, agrega más. Las filas vacías no se guardan.</x-ayuda.paso>
    <x-ayuda.paso titulo="Elige la sucursal (si tienes varias)">El stock actual que escribas se carga en la <b>Sucursal del stock</b>. Con una sola sucursal no se pregunta.</x-ayuda.paso>
    <x-ayuda.paso titulo="Guarda">Pulsa <x-ayuda.ui>Guardar productos</x-ayuda.ui>. Si una fila tiene un error, queda marcada en rojo con el motivo y no se guarda nada hasta que la corrijas. Si solo hay avisos, pulsa otra vez para guardar.</x-ayuda.paso>
</x-ayuda.pasos>
<x-ayuda.captura id="carga-rapida" alt="Carga rápida: nombre, precio, stock y código de barras por fila" />

<x-ayuda.nota tipo="importante" titulo="El stock inicial no es una compra">Se registra como una entrada «Inventario inicial» en <x-ayuda.enlace tema="ajustes-y-traspasos">Ajustes y traspasos</x-ayuda.enlace>: no toca la caja ni las cuentas por pagar. No vuelvas a registrar ese mismo stock con una compra, porque se sumaría dos veces.</x-ayuda.nota>

<h2>Preguntas frecuentes</h2>
<x-ayuda.pregunta titulo="¿Qué significan los avisos en amarillo?">Que algo merece una mirada, pero no impide guardar: por ejemplo, ya tienes un producto con ese nombre o el mismo nombre está en dos filas. Si está bien, pulsa <x-ayuda.ui>Guardar productos</x-ayuda.ui> otra vez.</x-ayuda.pregunta>
<x-ayuda.pregunta titulo="Una fila dice que el código de barras ya existe.">Ese producto ya está en tu catálogo: esa fila no se guarda y las demás sí.</x-ayuda.pregunta>
<x-ayuda.pregunta titulo="¿Por qué no acepta 1,5 en el stock?">Los productos de la carga rápida se venden por unidades enteras. Para productos por peso o medida (kilos, litros), créalos en <x-ayuda.ui>Nuevo producto</x-ayuda.ui> con su unidad.</x-ayuda.pregunta>
<x-ayuda.pregunta titulo="¿Cuántos productos puedo cargar?">Hasta 200 por vez. Guarda y sigue con <x-ayuda.ui>Cargar más productos</x-ayuda.ui>. Si ya tienes tu lista en Excel, usa <x-ayuda.enlace tema="importar-productos">Importar productos</x-ayuda.enlace>.</x-ayuda.pregunta>
<x-ayuda.pregunta titulo="Ya guardé. ¿Puedo vender?">Sí. El resultado lista los productos que guardaste, con su precio y stock, y muestra <x-ayuda.ui>Ir a vender</x-ayuda.ui>, que abre el <x-ayuda.enlace tema="punto-de-venta">punto de venta</x-ayuda.enlace>.</x-ayuda.pregunta>
