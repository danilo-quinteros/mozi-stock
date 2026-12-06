<p>Si ya tienes tu lista de productos en Excel, puedes cargarla de una vez. No necesitas una plantilla: indicas qué columna es cada dato y revisas todo antes de guardar.</p>
<p><x-ayuda.ruta :pasos="['Inventario', 'Productos', 'Importar desde Excel']" /></p>

<h2>Antes de subir el archivo</h2>
<ul>
    <li>Formatos: Excel (.xlsx), LibreOffice (.ods) o CSV, hasta 10 MB.</li>
    <li>Solo se necesitan el <b>nombre</b> y el <b>precio de venta</b>. Código, categoría, unidad, precios minorista y mayorista y stock son opcionales.</li>
    <li>Para platos o servicios que no se cuentan, agrega una columna «Controla stock» con «no».</li>
    <li>Si tus códigos tienen ceros a la izquierda, da formato de Texto a esa columna en Excel antes de guardar.</li>
</ul>

<h2>Los pasos</h2>
<x-ayuda.pasos>
    <x-ayuda.paso titulo="Elige el archivo">El sistema lo lee y reconoce la fila de títulos. Si tu lista tiene un título arriba, puedes indicar la fila correcta.</x-ayuda.paso>
    <x-ayuda.paso titulo="Asigna las columnas">Para cada columna eliges qué dato de MoziStock es, o <b>No importar</b>. El sistema propone una asignación a partir de los títulos.</x-ayuda.paso>
    <x-ayuda.paso titulo="Stock inicial (si tu archivo lo trae)">Decide si esas cantidades serán el stock inicial y en qué sucursal. Se registran como una entrada «Inventario inicial» en Ajustes y traspasos.</x-ayuda.paso>
    <x-ayuda.paso titulo="Categorías y unidades">Relaciona cada valor del archivo con una categoría o unidad que ya tienes, o crea una nueva.</x-ayuda.paso>
    <x-ayuda.paso titulo="Revisa los productos">Ves cuántas filas están listas, cuáles tienen advertencias, cuáles tienen errores y cuáles ya existen (mismo código o código de barras). <x-ayuda.ui>Descargar filas con errores</x-ayuda.ui> te da un archivo para corregirlas.</x-ayuda.paso>
    <x-ayuda.paso titulo="Importa">Pulsa <x-ayuda.ui>Importar</x-ayuda.ui>. Se crean solo las filas correctas; puedes subir las demás corregidas después.</x-ayuda.paso>
</x-ayuda.pasos>
<x-ayuda.captura id="importar-productos" alt="Importación de productos: asignación de columnas" />

<x-ayuda.nota tipo="info">Nada se guarda en tu catálogo hasta el último paso. Si cancelas, no se crea ningún producto. Las importaciones recientes quedan listadas para continuarlas o consultarlas.</x-ayuda.nota>
