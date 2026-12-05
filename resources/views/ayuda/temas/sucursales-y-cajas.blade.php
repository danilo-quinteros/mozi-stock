<p>Aquí el administrador crea las sucursales del negocio, sus cajas y decide qué vendedor cobra en cada caja.</p>
<p><x-ayuda.ruta :pasos="['Gestión', 'Sucursales y cajas']" /></p>
<x-ayuda.captura id="sucursales" alt="Sucursales con sus cajas y vendedores" />

<h2>Crear una sucursal</h2>
<p>Con <x-ayuda.ui>Nueva sucursal</x-ayuda.ui> escribes el nombre, un código corto, la dirección y el teléfono. Al crearla se crea también su <b>Caja principal</b>, lista para asignarle vendedores.</p>
<x-ayuda.nota tipo="info">La cantidad de sucursales depende de tu plan. Si llegaste al límite, puedes sumar más en <x-ayuda.enlace tema="suscripcion">Mi suscripción</x-ayuda.enlace>.</x-ayuda.nota>

<h2>Agregar una caja</h2>
<x-ayuda.pasos>
    <x-ayuda.paso titulo="Pulsa «Agregar caja» en la sucursal" />
    <x-ayuda.paso titulo="Dale un nombre y un código">Por ejemplo «Caja 2».</x-ayuda.paso>
    <x-ayuda.paso titulo="Elige cómo se usa"><b>Compartida</b>: varios vendedores cobran en el mismo turno, cada venta guarda quién la hizo. <b>Individual</b>: solo cobra quien abre el turno; si dos personas cobran a la vez con su propio dinero, crea dos cajas.</x-ayuda.paso>
</x-ayuda.pasos>

<h2>Asignar vendedores a una caja</h2>
<p>Con <x-ayuda.ui>Vendedores</x-ayuda.ui> en la caja eliges quién la usa. Solo aparecen los vendedores de esa sucursal. Cada vendedor usa una caja y una caja puede tener varios.</p>
<x-ayuda.nota tipo="importante" titulo="Vendedor sin caja">Un vendedor sin caja no puede abrir turno ni vender en el POS. La pantalla te avisa con <x-ayuda.ui>Asignar caja</x-ayuda.ui>.</x-ayuda.nota>

<h2>Desactivar</h2>
<p>Una sucursal o caja inactiva no admite operaciones nuevas, pero no se borra su historial. Antes de desactivar cierra sus turnos abiertos y reasigna o desactiva a sus vendedores. Los vendedores se crean y cambian de sucursal en <x-ayuda.enlace tema="usuarios-y-roles">Usuarios y roles</x-ayuda.enlace>.</p>
