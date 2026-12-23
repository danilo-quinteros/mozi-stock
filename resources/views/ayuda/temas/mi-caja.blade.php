<p>Cada vendedor cobra en una <b>caja</b> de su sucursal. El dinero en efectivo que cobras durante tu <b>turno</b> se suma a esa caja; al cerrar el turno cuentas el efectivo y el sistema te dice si cuadra.</p>
<p><x-ayuda.ruta :pasos="['Ventas y finanzas', 'Mi caja']" /></p>

<h2>Abrir el turno</h2>
<x-ayuda.pasos>
    <x-ayuda.paso titulo="Pulsa «Abrir caja» en la barra superior">El indicador de la barra superior muestra tu caja y si está abierta o cerrada.</x-ayuda.paso>
    <x-ayuda.paso titulo="Escribe el fondo inicial">El efectivo con el que empiezas (cambio). Puede ser Bs 0,00.</x-ayuda.paso>
    <x-ayuda.paso titulo="Confirma con «Abrir turno»">Desde ese momento, el efectivo que cobres entra a este turno.</x-ayuda.paso>
</x-ayuda.pasos>
<x-ayuda.captura id="caja-abrir-turno" alt="Ventana para abrir el turno de caja" />

<h2>La pantalla Mi caja</h2>
<p>Muestra lo que <b>debe haber en el cajón</b>: fondo inicial + cobros en efectivo − salidas en efectivo = efectivo esperado. Aparte ves lo electrónico del turno (QR y transferencias), que no está en el cajón, y la lista de tus cobros.</p>
<x-ayuda.captura id="mi-caja" alt="Pantalla Mi caja con el efectivo esperado del turno" />

<h2>Ver tu turno desde la barra superior</h2>
<p>Toca el nombre de tu caja en la barra superior: se abre el turno con el fondo inicial, los cobros y lo que debe haber en efectivo. <x-ayuda.ui>Ir a la caja</x-ayuda.ui> te lleva a Mi caja, también si eres administrador o encargado.</p>

<h2>Cerrar el turno y arquear</h2>
<x-ayuda.pasos>
    <x-ayuda.paso titulo="Pulsa «Cerrar caja»">En la barra superior o en Mi caja.</x-ayuda.paso>
    <x-ayuda.paso titulo="Cuenta el efectivo del cajón">Escríbelo en el campo de efectivo contado.</x-ayuda.paso>
    <x-ayuda.paso titulo="Revisa el resultado">Si coincide, verás <b>Caja cuadrada</b>. Si no, el sistema muestra el <b>faltante</b> o el <b>sobrante</b> y te pide el motivo.</x-ayuda.paso>
    <x-ayuda.paso titulo="Confirma el cierre">El cierre queda registrado con tu nombre. El administrador lo ve en <x-ayuda.enlace tema="caja-y-arqueo">Caja y arqueo</x-ayuda.enlace>.</x-ayuda.paso>
</x-ayuda.pasos>

<h2>Caja compartida o individual</h2>
<ul>
    <li><b>Compartida</b>: varios vendedores cobran en el mismo turno. Cada cobro guarda quién lo recibió.</li>
    <li><b>Individual</b>: solo cobra quien abrió el turno. Si otra persona tiene abierta tu caja, debes esperar a que la cierre.</li>
</ul>
<p>Lo define el administrador en <x-ayuda.enlace tema="sucursales-y-cajas">Sucursales y cajas</x-ayuda.enlace>.</p>

<h2>Preguntas frecuentes</h2>
<x-ayuda.pregunta titulo="Dice «No tienes cajas asignadas».">El administrador debe asignarte una caja en Sucursales y cajas. Sin caja no puedes cobrar en efectivo ni vender en el POS.</x-ayuda.pregunta>
<x-ayuda.pregunta titulo="Escribí mal el fondo inicial. ¿Lo puedo cambiar?">Pídelo al administrador o al encargado: con el turno abierto lo corrigen con <x-ayuda.ui>Modificar</x-ayuda.ui>, junto al fondo inicial. Queda registrado quién lo cambió, cuándo y los dos importes.</x-ayuda.pregunta>
<x-ayuda.pregunta titulo="Olvidé cerrar el turno ayer.">Al abrir la caja, el sistema te avisa que hay un turno de un día anterior y te deja <x-ayuda.ui>Continuar turno anterior</x-ayuda.ui> o <x-ayuda.ui>Cerrar anterior y abrir nuevo</x-ayuda.ui>. Lo recomendable es cerrarlo y arquearlo.</x-ayuda.pregunta>
<x-ayuda.pregunta titulo="¿Los cobros electrónicos cuentan en el arqueo?">Se muestran para que veas todo lo cobrado, pero no forman parte del efectivo esperado: no están en el cajón.</x-ayuda.pregunta>
