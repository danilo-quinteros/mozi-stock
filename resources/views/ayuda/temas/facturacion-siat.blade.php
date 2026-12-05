<p>MoziStock emite facturas del Servicio de Impuestos Nacionales (SIN) desde tus ventas, con el sistema de facturación en línea SIAT. Primero se conecta tu empresa con Impuestos; después, cada venta confirmada puede llevar su factura.</p>
<p><x-ayuda.ruta :pasos="['Cuenta', 'Mi empresa', 'Abrir facturación']" /></p>
<x-ayuda.nota tipo="info">La facturación se habilita por empresa. MoziStudios la activa cuando tu empresa cuenta con su autorización del SIN y el plan la incluye. Solo el administrador configura los datos fiscales.</x-ayuda.nota>

<h2>Conectar tu empresa con Impuestos</h2>
<p>El asistente de facturación tiene cuatro pasos. Cada paso indica si está <b>Correcto</b>, <b>Pendiente</b> o si <b>No aplica</b>.</p>
<x-ayuda.pasos>
    <x-ayuda.paso titulo="Modalidad"><b>Electrónica en línea</b> (cada factura se firma digitalmente) o <b>Computarizada en línea</b> (sin firma). Es la que figura en tu registro del SIAT.</x-ayuda.paso>
    <x-ayuda.paso titulo="Sistema y token">En el portal SIAT asocia tu NIT al sistema de MoziStock y genera un <b>token delegado</b>. Pégalo y pulsa <x-ayuda.ui>Guardar y verificar</x-ayuda.ui>: MoziStock lo comprueba con Impuestos y sincroniza los catálogos del SIN. El token se guarda cifrado y solo se muestran sus últimos 4 caracteres.</x-ayuda.paso>
    <x-ayuda.paso titulo="Firma digital">Solo en la modalidad electrónica: sube el archivo <b>.p12</b> (o .pfx) y su contraseña. Se guarda en almacenamiento privado.</x-ayuda.paso>
    <x-ayuda.paso titulo="Revisar">Muestra qué falta. Pulsa <x-ayuda.ui>Verificar con el SIN</x-ayuda.ui> para confirmar todo.</x-ayuda.paso>
</x-ayuda.pasos>
<x-ayuda.captura id="facturacion-asistente" alt="Asistente de conexión con Impuestos Nacionales" />

<h2>Sucursales y puntos de venta</h2>
<p>Cada sucursal de MoziStock se registra con el mismo código y municipio con que figura en el padrón del SIN (0 = casa matriz). Dentro de cada sucursal se crean los <b>puntos de venta</b>, con sus códigos:</p>
<ul>
    <li><b>CUIS</b>: dura un año.</li>
    <li><b>CUFD</b>: dura 24 horas. MoziStock lo renueva solo cada hora cuando le quedan menos de 2 horas; también puedes pedirlo a mano.</li>
</ul>

<h2>Facturar una venta</h2>
<x-ayuda.pasos>
    <x-ayuda.paso titulo="Marca «Emitir factura SIAT»">Al confirmar la venta, en el pedido o en el POS.</x-ayuda.paso>
    <x-ayuda.paso titulo="Completa los datos del comprador">NIT o CI y razón social. Sin datos se emite a nombre de control tributario (NIT 99002).</x-ayuda.paso>
    <x-ayuda.paso titulo="Confirma la venta">La factura se envía al SIN. Cuando queda validada, en el detalle de la venta aparece <x-ayuda.ui>Imprimir / PDF</x-ayuda.ui>.</x-ayuda.paso>
</x-ayuda.pasos>
<x-ayuda.nota tipo="importante" titulo="Una factura bloqueada no detiene la venta">Si falta algún dato o el SIN rechaza la factura, la venta se confirma igual y la factura queda <b>bloqueada</b>. Desde el detalle de la venta puedes <x-ayuda.ui>Corregir datos y reintentar</x-ayuda.ui> o <x-ayuda.ui>Reintentar</x-ayuda.ui>. MoziStock nunca ajusta precios ni IVA para que la factura cuadre.</x-ayuda.nota>

<h2>Anular una factura</h2>
<p>En el detalle de la venta, <x-ayuda.ui>Anular factura</x-ayuda.ui> la anula en el SIN. Después avisa al comprador. La anulación se puede revertir una sola vez dentro del plazo que permite Impuestos.</p>
<p>La pestaña <b>Facturas</b> de facturación lista todas las facturas emitidas con su estado.</p>
