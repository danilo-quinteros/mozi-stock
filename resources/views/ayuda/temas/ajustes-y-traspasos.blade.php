<p>Esta pantalla reúne los movimientos manuales de inventario: <b>entradas</b>, <b>salidas</b>, <b>correcciones</b> y <b>traspasos</b> entre sucursales, con un historial único y trazable por usuario y sucursal.</p>
<p><x-ayuda.ruta :pasos="['Inventario', 'Ajustes y traspasos']" /></p>
<x-ayuda.captura id="ajustes-historial" alt="Historial de ajustes y traspasos" />

<h2>El historial</h2>
<p>Cada fila muestra la fecha, el tipo, el producto, la sucursal, la cantidad, el saldo resultante, el usuario y la nota. Puedes buscar por producto, usuario, nota o referencia, filtrar por tipo y sucursal y exportar con <x-ayuda.ui>Exportar CSV</x-ayuda.ui>.</p>

<h2>Nuevo ajuste: entrada, salida o corrección</h2>
<x-ayuda.pasos>
    <x-ayuda.paso titulo="Pulsa «Nuevo ajuste»" />
    <x-ayuda.paso titulo="Elige el tipo">
        <ul>
            <li><b>Entrada</b> · agregar stock. Motivos: Reposición manual, Devolución, Compra externa (solo stock), Inventario inicial.</li>
            <li><b>Salida</b> · disminuir stock. Motivos: Merma, Producto dañado, Devolución a proveedor y, con lotes, Vencido.</li>
            <li><b>Ajuste</b> · corrección después de un conteo: eliges si suma o resta existencias.</li>
        </ul>
    </x-ayuda.paso>
    <x-ayuda.paso titulo="Sucursal y nota">La nota es obligatoria: explica brevemente por qué se hace el movimiento.</x-ayuda.paso>
    <x-ayuda.paso titulo="Agrega los productos y las cantidades">La tabla muestra el stock que quedará después. Una salida no puede dejar stock negativo.</x-ayuda.paso>
    <x-ayuda.paso titulo="Revisa y confirma" />
</x-ayuda.pasos>
<x-ayuda.captura id="ajuste-nuevo" alt="Formulario de nuevo ajuste de inventario" />
<x-ayuda.nota tipo="info">Un ajuste no es un cobro ni un egreso: no mueve dinero. Si compraste mercadería, regístrala en <x-ayuda.enlace tema="compras">Compras</x-ayuda.enlace>.</x-ayuda.nota>

<h2 id="stock-negativo">Poner al día un stock negativo</h2>
<p>Si tu empresa permite vender sin stock registrado, un producto puede quedar en negativo. El Inicio te avisa y en <x-ayuda.enlace tema="productos">Productos</x-ayuda.enlace> puedes filtrar por <b>Stock negativo</b>. Hay tres formas de ponerlo al día:</p>
<ul>
    <li><b>Faltaba registrar la compra:</b> regístrala. Si hay −2 y llegaron 24, quedan 22.</li>
    <li><b>Vino de otra sucursal:</b> registra el traspaso.</li>
    <li><b>No sabes qué pasó:</b> cuenta lo que hay, pulsa <x-ayuda.ui>Corregir</x-ayuda.ui> en Productos y escribe la cantidad. El sistema calcula el ajuste.</li>
</ul>
<p>En un producto con <b>lote y vencimiento</b>, lo que se vendió sin registrar aparece como <b>Sin lote</b>. Al registrar la compra se descuenta solo del lote que entra: si faltaban 3 y llegan 20, quedan 17. Si corriges por conteo, el sistema pide el lote y el vencimiento de lo que contaste; con 0 no los pide. Si hay unidades vencidas en el estante, cuéntalas también o dales de baja primero.</p>
<x-ayuda.nota tipo="consejo">Usa una sola forma. Si corriges el conteo y después registras la misma compra, el stock se suma dos veces.</x-ayuda.nota>

<h2>Nuevo traspaso entre sucursales</h2>
<x-ayuda.pasos>
    <x-ayuda.paso titulo="Pulsa «Nuevo traspaso»">Necesitas al menos dos sucursales activas.</x-ayuda.paso>
    <x-ayuda.paso titulo="Elige origen y destino">Y una nota, por ejemplo «Reposición de sucursal».</x-ayuda.paso>
    <x-ayuda.paso titulo="Agrega los productos y cantidades">Se valida que el origen tenga stock suficiente.</x-ayuda.paso>
    <x-ayuda.paso titulo="Confirma el traspaso">Sale del origen y entra al destino en una sola operación: o se hacen los dos movimientos, o ninguno.</x-ayuda.paso>
</x-ayuda.pasos>
<x-ayuda.captura id="traspaso-nuevo" alt="Formulario de traspaso entre sucursales" />

<h2>Preguntas frecuentes</h2>
<x-ayuda.pregunta titulo="¿Un vendedor puede traspasar desde otra sucursal?">No. Quien solo trabaja en su sucursal traspasa desde ella hacia cualquier sucursal activa. La sucursal se valida en el servidor.</x-ayuda.pregunta>
<x-ayuda.pregunta titulo="¿Por qué en un traspaso el saldo es de una sola sucursal?">En el historial, el saldo que se muestra en un traspaso es el de la sucursal de origen.</x-ayuda.pregunta>
<x-ayuda.pregunta titulo="¿Puedo deshacer un ajuste?">No se borra. Registra el movimiento contrario (una entrada si fue una salida) con una nota que lo explique.</x-ayuda.pregunta>
