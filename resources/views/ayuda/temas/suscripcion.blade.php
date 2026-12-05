<p>Mi suscripción muestra tu plan, lo que pagas cada mes, el próximo vencimiento y tus pagos a MoziStudios. Solo el administrador la ve.</p>
<p><x-ayuda.ruta :pasos="['Cuenta', 'Mi empresa', 'Mi suscripción']" /></p>
<x-ayuda.captura id="suscripcion" alt="Pantalla Mi suscripción" />

<h2>Pagar la mensualidad</h2>
<x-ayuda.pasos>
    <x-ayuda.paso titulo="Escanea el QR de MoziStudios">Con la aplicación de tu banco, y paga exactamente el importe indicado.</x-ayuda.paso>
    <x-ayuda.paso titulo="Adjunta el comprobante">Imagen (JPG, PNG, WebP) o PDF de hasta 5 MB. Puedes anotar el número de operación.</x-ayuda.paso>
    <x-ayuda.paso titulo="Pulsa «Enviar comprobante para revisión»">El pago se acredita cuando MoziStudios lo aprueba. Enviarlo no cambia tu vencimiento hasta la aprobación.</x-ayuda.paso>
</x-ayuda.pasos>
<x-ayuda.nota tipo="info">El vencimiento no desactiva automáticamente tu empresa: el acceso sigue habilitado. Recibirás recordatorios por correo y en el panel.</x-ayuda.nota>

<h2>Cambiar de plan o sumar extras</h2>
<ul>
    <li><x-ayuda.ui>Cambiar de plan</x-ayuda.ui>: al subir de plan pagas solo la diferencia proporcional por los días que faltan; al bajar, el cambio se aplica en la próxima renovación y hoy no pagas nada.</li>
    <li><x-ayuda.ui>Agregar sucursales o usuarios</x-ayuda.ui>: eliges con + y −, ves el nuevo total antes de confirmar y, si corresponde, pagas la parte proporcional.</li>
</ul>
<p>La sección <b>Últimos pagos</b> lista los comprobantes enviados y su revisión.</p>
