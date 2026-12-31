<p>Las materias primas son los insumos, ingredientes y envases que usas para fabricar. No se venden: entran con una compra (ingreso de materia prima) y salen con la producción.</p>
<p><x-ayuda.ruta :pasos="['Producción', 'Materias primas']" /></p>
<x-ayuda.captura id="materias-primas" alt="Almacén de materias primas con stock y costo promedio" />

<h2>Crear una materia prima</h2>
<x-ayuda.pasos>
    <x-ayuda.paso titulo="Pulsa «Nueva materia prima»" />
    <x-ayuda.paso titulo="Nombre, código y unidad">El código se genera solo (MP-0001). Se compra y se usa en la misma unidad: si en las recetas usas cantidades muy pequeñas, elige una unidad menor (g en vez de kg).</x-ayuda.paso>
    <x-ayuda.paso titulo="Stock mínimo y máximo">Activan los avisos y la sugerencia de compra.</x-ayuda.paso>
    <x-ayuda.paso titulo="Lote y vencimiento">Actívalo si la materia prima vence; desmárcalo en envases y materiales que no vencen.</x-ayuda.paso>
</x-ayuda.pasos>

<h2>Ingresar materia prima</h2>
<p>En el menú, entra a <b>Producción › Compras MT</b> y pulsa <x-ayuda.ui>Nueva compra</x-ayuda.ui>. Es una <x-ayuda.enlace tema="compras">compra</x-ayuda.enlace> como las demás, pero solo ofrece materias primas: eliges el proveedor, añades las materias primas con su costo, lote y vencimiento, y la confirmas. Con cada ingreso el sistema recalcula el <b>costo promedio</b>.</p>
<x-ayuda.pregunta titulo="Compro por kilo o por litro, pero uso mililitros. ¿Qué costo escribo?">El de <b>un mililitro</b>: divide lo que pagaste entre los mililitros que recibiste y escríbelo con hasta 6 decimales, sin redondear. Por ejemplo, 22.000 ml por Bs 40 son Bs 0,001818 por ml. Revisa que el subtotal coincida con tu factura. Si compras por kilo, recuerda que 1 kg son 1.000 ml solo en el agua; en otros líquidos depende de su densidad.</x-ayuda.pregunta>

<h2>Sugerencia de compra</h2>
<p>Lista lo que está bajo el mínimo y propone comprar hasta el máximo (o hasta el mínimo si no tiene máximo). Se puede exportar a CSV para enviarla al proveedor.</p>

<h2 id="stock-negativo">Stock negativo</h2>
<p>Si tu empresa permite producir sin stock registrado, una materia prima puede quedar en negativo. El Inicio te avisa y aquí puedes filtrar por <b>Stock negativo</b>.</p>
<ul>
    <li><b>Faltaba registrar la compra o el traspaso:</b> regístralo. Lo que ya se usó se descuenta solo: si hay −6 y llegan 50, quedan 44.</li>
    <li><b>No sabes qué pasó:</b> cuenta lo que hay, pulsa <x-ayuda.ui>Corregir</x-ayuda.ui> y escribe la cantidad. Si se controla por lote, escribe también el lote y su vencimiento.</li>
</ul>
<x-ayuda.nota tipo="consejo">Usa una sola forma. Si corriges el conteo y después registras la misma compra, el stock se suma dos veces.</x-ayuda.nota>
