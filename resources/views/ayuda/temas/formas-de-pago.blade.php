<p>Al confirmar una venta eliges cómo pagó el cliente. MoziStock registra <b>solo lo que realmente recibiste</b>; lo que falta queda como saldo pendiente.</p>

<h2>Los métodos</h2>
<div class="table-wrap">
    <table>
        <thead><tr><th>Método</th><th>Cuándo usarlo</th><th>Qué se registra</th></tr></thead>
        <tbody>
            <tr><td><b>Efectivo</b></td><td>Pago en billetes y monedas.</td><td>Un cobro en efectivo que entra al cajón de tu turno.</td></tr>
            <tr><td><b>Electrónico</b></td><td>QR o transferencia.</td><td>Un cobro electrónico. No va al cajón.</td></tr>
            <tr><td><b>Mixto</b></td><td>Parte en efectivo y parte electrónico.</td><td>Un solo cobro con los dos importes por separado.</td></tr>
        </tbody>
    </table>
</div>
<x-ayuda.nota tipo="importante" titulo="Pago mixto: los importes deben sumar exacto">
    <p>Sin crédito, efectivo + electrónico debe ser igual al <b>total de la venta</b>.</p>
    <p>Con crédito, efectivo + electrónico debe ser igual a la <b>cuota inicial</b> (que puede ser Bs 0).</p>
</x-ayuda.nota>

<h2>Venta a crédito</h2>
<p>Si el cliente paga una parte ahora y el resto después:</p>
<x-ayuda.pasos>
    <x-ayuda.paso titulo="Identifica al cliente">Una venta a crédito siempre necesita un cliente registrado.</x-ayuda.paso>
    <x-ayuda.paso titulo="Activa «Pago en cuotas»">En el POS se llama <x-ayuda.ui>Venta a crédito</x-ayuda.ui>.</x-ayuda.paso>
    <x-ayuda.paso titulo="Escribe la cuota inicial">Lo que el cliente paga hoy. Puede ser Bs 0 si se lleva todo fiado.</x-ayuda.paso>
    <x-ayuda.paso titulo="Opcional: el vencimiento del saldo">Una fecha límite para pagar. Después puedes cambiarla por un plan de cuotas.</x-ayuda.paso>
</x-ayuda.pasos>
<x-ayuda.captura id="pedido-pago-credito" alt="Forma de pago con Pago en cuotas activado" />
<p>El resumen muestra el <b>Saldo pendiente (crédito)</b>. Cada pago posterior se registra como abono en el Historial de pagos; lo explica <x-ayuda.enlace tema="ventas-a-credito">Ventas a crédito y abonos</x-ayuda.enlace>.</p>

<h2>Referencia y comprobante</h2>
<p>Al registrar un cobro o un abono puedes anotar una <b>referencia</b> (número de transferencia o de recibo), una <b>nota</b> y adjuntar el <b>comprobante</b> (imagen o PDF). El comprobante se guarda en privado y solo lo ven los usuarios de tu empresa con permiso.</p>
