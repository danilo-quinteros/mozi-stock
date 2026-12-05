<p>Mi empresa reúne los datos del negocio y sus preferencias. Solo el administrador la ve.</p>
<p><x-ayuda.ruta :pasos="['Cuenta', 'Mi empresa']" /></p>
<x-ayuda.captura id="configuracion" alt="Configuración de la empresa" />

<h2>Datos del negocio</h2>
<p>Nombre comercial, razón social, correo, teléfono y NIT, que salen en los documentos impresos. La moneda es el boliviano (Bs). Guarda con <x-ayuda.ui>Guardar cambios</x-ayuda.ui>.</p>

<h2>Funciones del negocio</h2>
<p>Elige tu <b>tipo de negocio</b> y el sistema activa solo las funciones que necesitas. Ventas, stock, caja, créditos y reportes son los mismos para todos.</p>
<div class="table-wrap">
    <table>
        <thead><tr><th>Tipo de negocio</th><th>Activa</th></tr></thead>
        <tbody>
            <tr><td>Tienda</td><td>Lo básico, sin funciones extra.</td></tr>
            <tr><td>Tienda de ropa y calzado</td><td><x-ayuda.enlace tema="tallas-y-colores">Tallas y colores</x-ayuda.enlace>.</td></tr>
            <tr><td>Farmacia</td><td><x-ayuda.enlace tema="vencimientos">Lotes y vencimientos</x-ayuda.enlace>.</td></tr>
            <tr><td>Distribuidora</td><td><x-ayuda.enlace tema="despachos">Despachos</x-ayuda.enlace>.</td></tr>
            <tr><td>Restaurante</td><td><x-ayuda.enlace tema="cocina">Pedidos en cocina</x-ayuda.enlace>.</td></tr>
            <tr><td>Fábricas y laboratorios</td><td>Producción y Lotes y vencimientos.</td></tr>
        </tbody>
    </table>
</div>
<p>También puedes marcar o desmarcar cada función por separado. Antes de guardar ves qué se activa y qué se desactiva.</p>
<x-ayuda.nota tipo="info">Despachos y Pedidos en cocina no pueden estar activas a la vez. Producción necesita Lotes y vencimientos.</x-ayuda.nota>

<h2>Facturación electrónica</h2>
<p>Si MoziStudios habilitó la facturación SIAT para tu empresa, aquí está el acceso <x-ayuda.ui>Abrir facturación</x-ayuda.ui>. Ver <x-ayuda.enlace tema="facturacion-siat">Facturación SIAT</x-ayuda.enlace>.</p>
