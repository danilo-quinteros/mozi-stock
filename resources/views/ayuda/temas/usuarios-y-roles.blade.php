<p>Cada persona que usa MoziStock tiene su propio usuario. El <b>rol</b> decide qué puede hacer; la <b>sucursal</b> y la <b>caja</b>, dónde trabaja. Solo el administrador gestiona usuarios y roles.</p>
<p><x-ayuda.ruta :pasos="['Gestión', 'Usuarios']" /></p>
<x-ayuda.captura id="usuarios" alt="Lista de usuarios con rol, sucursal y caja" />

<h2>Crear un usuario</h2>
<x-ayuda.pasos>
    <x-ayuda.paso titulo="Pulsa «Nuevo usuario»">Se abre su página. Al guardar vuelves a la lista.</x-ayuda.paso>
    <x-ayuda.paso titulo="Nombre, correo y contraseña">La contraseña debe tener al menos 12 caracteres, con letras y números. El usuario puede cambiarla después en Mi cuenta.</x-ayuda.paso>
    <x-ayuda.paso titulo="Tipo y rol"><b>Administrador</b> (todos los permisos y todas las sucursales) o <b>Usuario con rol</b>.</x-ayuda.paso>
    <x-ayuda.paso titulo="Sucursal y caja">El vendedor trabaja solo en su sucursal asignada y no puede cambiarla. Elige también la caja donde cobra.</x-ayuda.paso>
    <x-ayuda.paso titulo="Permisos extra (opcional)">Suman a los de su rol, solo para esa persona.</x-ayuda.paso>
</x-ayuda.pasos>

<h2>Los roles</h2>
<p>La empresa trae dos roles por defecto, que puedes editar o duplicar:</p>
<div class="table-wrap">
    <table>
        <thead><tr><th>Rol</th><th>Qué puede hacer</th></tr></thead>
        <tbody>
            <tr><td><b>Vendedor</b></td><td>Ver y crear pedidos, vender, ver cuentas por cobrar y registrar abonos, usar su caja y crear clientes.</td></tr>
            <tr><td><b>Encargado de sucursal</b></td><td>Todo lo del vendedor, más devoluciones, despachos, anular cobros, supervisar cajas, egresos, compras, ajustes, traspasos, vencimientos y reportes, dentro de su sucursal.</td></tr>
        </tbody>
    </table>
</div>
<p>Con <x-ayuda.ui>Nuevo rol</x-ayuda.ui> creas uno a tu medida marcando sus permisos. Los permisos que otro necesita se marcan solos.</p>
<p><b>Vender sin stock</b> no se marca a mano: lo tienen todos los usuarios mientras <x-ayuda.ui>Ventas sin stock</x-ayuda.ui> esté activa en Configuración. Ver <x-ayuda.enlace tema="mi-empresa">Mi empresa</x-ayuda.enlace>.</p>
<x-ayuda.captura id="rol-formulario" alt="Formulario de rol con sus permisos" />
<x-ayuda.nota tipo="info" titulo="Lo exclusivo del administrador">Usuarios y roles, datos de la empresa, sucursales y cajas, suscripción y facturación electrónica no se pueden asignar a un rol.</x-ayuda.nota>

<h2>Entrar como otro usuario</h2>
<p>El administrador puede usar <x-ayuda.ui>Entrar como</x-ayuda.ui> para ver el sistema tal como lo ve un usuario y ayudarlo. Una barra superior lo recuerda, todo lo que haga queda registrado a nombre de ese usuario y <x-ayuda.ui>Volver a mi cuenta</x-ayuda.ui> termina el modo.</p>

<h2>Desactivar un usuario</h2>
<p>Pulsa <x-ayuda.ui>Editar</x-ayuda.ui> y desmarca <b>Usuario activo</b>: ya no podrá entrar, pero su historial se conserva. Un rol con usuarios no se elimina: primero asígnales otro.</p>
