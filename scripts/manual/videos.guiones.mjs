// Guiones de los videos del manual. Cada video tiene escenas; cada escena tiene la narración (que también es el
// subtítulo) y las acciones que se ven mientras se escucha. Para cambiar un video, edita su guion y vuelve a correr:
//   npm run manual:videos -- carga-productos
//
// Escena:
//   texto  narración en español, frases cortas (la voz lee exactamente esto).
//   url    pantalla que se abre al empezar la escena (la primera escena siempre la lleva: Resumen, /dashboard; de ahí
//          en adelante se navega con el menú, como lo haría el usuario).
//   zoom   selector que se acerca durante la escena, para que se lea en el celular.
//   pasos  { click }, { mover } (solo el cursor), { teclear: [selector, texto] } (letra por letra),
//          { escribir: [selector, texto] } (de golpe, como un lector), { tecla }, { esperar }, { elegir }, { pausa },
//          { desplazar } (sube la página hasta dejar ese elemento arriba, fuera de los subtítulos),
//          { menu: [grupo, entrada] } (abre el grupo del menú lateral y entra; [entrada] sola para Resumen).
//          Si el elemento de un clic está fuera de la pantalla, la página se desliza con suavidad hasta él.
//          Cada paso admite «despues» (ms de espera al terminar). «teclear» reemplaza lo que tenga la casilla.
//
// preparar (opcional): [{ url, pasos }] que se hacen antes de grabar, sin que se vean (pasos de demo.mjs → ejecutar).
// Cada video parte de la base de demostración recién creada.
//
// grupo: 'inicio' (Empieza a vender hoy), 'despues' (Cuando ya vendes), 'servicios' (Empresas de servicios) o
// 'cyclone' (Distribuidores de Cyclone);
// el centro de ayuda los muestra en el orden de esta lista.
//
// Usuarios: los de ManualDemoSeeder (`nueva` es Ferretería El Tornillo; `cyclone` es Distribuidora Brillo Sur,
// recién creada y vinculada al catálogo central de Cyclone; `servicios` es Taller Mecánico El Pistón, con Servicios).

const casilla = (fila, columna) => `[data-fila='${fila}'][data-col='${columna}']`;

/** Más productos de la ferretería, para que la lista de la compra se vea llena: [nombre, precio, stock]. */
const MAS_PRODUCTOS = [
    ['Brocha de 3 pulgadas', '18', ''],
    ['Silicona transparente', '28', ''],
    ['Destornillador plano', '25', '10'],
    ['Cinta métrica 5 m', '35', '8'],
    ['Llave inglesa 10 pulgadas', '70', '4'],
    ['Tornillos para madera (caja 100)', '22', '15'],
    ['Lija al agua N.º 120', '4', '50'],
];

/** Los productos del primer video, ya guardados (stock de la pintura opcional), y si se pide, los de MAS_PRODUCTOS. */
const productosFerreteria = (stockPintura = '', extras = []) => [{
    url: '/productos/carga-rapida',
    pasos: [
        { escribir: [casilla(0, 0), 'Martillo carpintero'] }, { escribir: [casilla(0, 1), '45'] }, { escribir: [casilla(0, 2), '6'] },
        { escribir: [casilla(1, 0), 'Clavos de 2 pulgadas'] }, { escribir: [casilla(1, 1), '12,50'] }, { escribir: [casilla(1, 2), '30'] },
        { escribir: [casilla(2, 0), 'Pintura látex blanca 4 litros'] }, { escribir: [casilla(2, 1), '160'] }, { escribir: [casilla(2, 2), stockPintura] },
        ...extras.flatMap(([nombre, precio, stock], i) => [
            { escribir: [casilla(i + 3, 0), nombre] }, { escribir: [casilla(i + 3, 1), precio] }, { escribir: [casilla(i + 3, 2), stock] },
        ]),
        { click: '[data-test="carga-rapida-guardar"]' }, { esperar: '[data-test="carga-rapida-resultado"]' },
    ],
}];
/** Preparación: caja abierta con Bs 100 de fondo (para cobrar en efectivo). */
const cajaAbierta = {
    url: '/pos',
    pasos: [
        { click: '.top-caja button:has-text("Abrir caja")' }, { escribir: ['#fondoInicial', '100'] },
        { click: '.modal-actions button[type="submit"]' }, { esperar: '.top-caja button:has-text("Cerrar caja")' },
    ],
};
/** Preparación: un cliente registrado desde el POS. */
const clienteCarlos = {
    url: '/pos',
    pasos: [
        { click: 'button[aria-label="Registrar cliente"]' }, { escribir: ['#clienteNombre', 'Carlos Mamani'] },
        { click: '.modal-actions button[type="submit"]' }, { pausa: 600 },
    ],
};
/** Preparación: el proveedor del video de compras. */
const proveedorPinturas = {
    url: '/compras/nueva',
    pasos: [
        { click: '[data-test="nuevo-proveedor"]' }, { escribir: ['#proveedorNombre', 'Pinturas del Sur'] },
        { click: '.modal-actions button[type="submit"]' }, { pausa: 600 },
    ],
};
const marcar = nombre => `#listado-masivo .multipick-item:has-text("${nombre}")`;
const linea = (columna, nombre) => `input[aria-label^='${columna} de ${nombre}']`;
const buscador = 'input[type="search"][x-ref="buscador"]';

export const VIDEOS = [
    {
        id: 'carga-productos',
        titulo: 'Carga tus productos',
        descripcion: 'Nombre, precio y stock de todos tus productos en una sola pantalla, para vender desde el primer día.',
        tema: 'carga-rapida',
        grupo: 'inicio',
        siguiente: 'Carga tu stock con una compra',
        como: 'nueva',
        escenas: [
            {
                url: '/dashboard',
                texto: 'Para vender desde el primer día, primero carga tus productos. En el menú, abre Inventario y entra a Productos.',
                pasos: [{ pausa: 3000 }, { menu: ['Inventario', 'Productos'] }],
            },
            {
                texto: 'Pulsa Carga rápida.',
                pasos: [{ pausa: 300 }, { click: '[data-test="productos-vacio"] a.btn.primary', despues: 600 }],
            },
            {
                zoom: '.carga-rapida-tabla',
                texto: 'Escribe un producto por fila: el nombre y el precio al que lo vendes.',
                pasos: [
                    { teclear: [casilla(0, 0), 'Martillo carpintero'] },
                    { teclear: [casilla(0, 1), '45'] },
                ],
            },
            {
                zoom: '.carga-rapida-tabla',
                texto: 'Si ya tienes ese producto en tu tienda, escribe en Stock actual cuántos tienes hoy.',
                pasos: [
                    { pausa: 1700 },
                    { teclear: [casilla(0, 2), '6'], despues: 500 },
                    { teclear: [casilla(1, 0), 'Clavos de 2 pulgadas'] },
                    { teclear: [casilla(1, 1), '12,50'] },
                    { teclear: [casilla(1, 2), '30'] },
                ],
            },
            {
                zoom: '.carga-rapida-tabla',
                texto: 'Si todavía no lo tienes, deja el stock vacío. Lo cargarás después con una compra, y así también queda registrado el costo.',
                pasos: [
                    { teclear: [casilla(2, 0), 'Pintura látex blanca 4 litros'] },
                    { teclear: [casilla(2, 1), '160'] },
                    { mover: casilla(2, 2) },
                ],
            },
            {
                zoom: '.carga-rapida-tabla',
                texto: 'El código de barras es opcional. Si tienes lector, haz clic en la casilla y escanea.',
                pasos: [{ pausa: 3300 }, { escribir: [casilla(0, 3), '7791234500011'], despues: 800 }],
            },
            {
                texto: 'Cuando termines, pulsa Guardar productos.',
                pasos: [{ pausa: 600 }, { click: '[data-test="carga-rapida-guardar"]' }, { esperar: '[data-test="carga-rapida-resultado"]' }],
            },
            {
                zoom: '[data-test="carga-rapida-guardados"]',
                texto: 'Listo. Aquí ves los productos que guardaste, con su precio y su stock inicial.',
                pasos: [{ pausa: 1200 }, { mover: '[data-test="carga-rapida-guardados"] tbody tr:first-child' }],
            },
            {
                texto: 'Ya puedes ir a vender.',
                pasos: [{ mover: '[data-test="carga-rapida-vender"]' }],
            },
            {
                texto: 'Y si ya tienes tu lista en Excel, pulsa Importar desde Excel.',
                pasos: [{ mover: '.page-actions a[href$="/productos/importar"]' }],
            },
        ],
    },
    {
        id: 'compra-stock',
        titulo: 'Carga tu stock con una compra',
        descripcion: 'Registra la mercadería que compras: sube tu stock y queda guardado lo que te costó.',
        tema: 'compras',
        grupo: 'inicio',
        siguiente: 'Vende en el punto de venta',
        como: 'nueva',
        preparar: productosFerreteria('', MAS_PRODUCTOS),
        escenas: [
            {
                url: '/dashboard',
                texto: 'Cuando compras mercadería, regístrala como una compra: así sube tu stock y queda guardado lo que te costó. En Inventario, entra a Compras y pulsa Nueva compra.',
                pasos: [{ pausa: 5000 }, { menu: ['Inventario', 'Compras'] }, { click: 'main a.btn.primary[href$="/compras/nueva"]', despues: 600 }],
            },
            {
                texto: 'Elige el proveedor. Si es la primera vez que le compras, pulsa Nuevo proveedor y escribe su nombre.',
                pasos: [
                    { pausa: 1800 },
                    { click: '[data-test="nuevo-proveedor"]', despues: 500 },
                    { teclear: ['#proveedorNombre', 'Pinturas del Sur'], despues: 300 },
                    { click: '.modal-actions button[type="submit"]', despues: 600 },
                ],
            },
            {
                texto: 'Haz clic en el buscador: se abre la lista de tus productos. Marca los que compraste y pulsa Agregar marcados a la tabla.',
                pasos: [
                    { desplazar: '.rapid-main' },
                    { click: buscador, despues: 2200 },
                    { click: marcar('Pintura látex'), despues: 450 },
                    { click: marcar('Brocha'), despues: 450 },
                    { click: marcar('Silicona'), despues: 900 },
                    { click: '[data-test="agregar-marcados"]', despues: 1200 },
                ],
            },
            {
                zoom: '.rapid-table-wrap',
                texto: 'Escribe cuántas unidades compraste de cada uno y cuánto te costó cada unidad. El total se calcula solo. También puedes escribir el nombre en el buscador o escanear el código.',
                pasos: [
                    { teclear: [linea('Cantidad', 'Pintura'), '10'] },
                    { teclear: [linea('Costo unitario', 'Pintura'), '110'], despues: 400 },
                    { teclear: [linea('Cantidad', 'Brocha'), '12'] },
                    { teclear: [linea('Costo unitario', 'Brocha'), '10'], despues: 400 },
                    { teclear: [linea('Cantidad', 'Silicona'), '6'] },
                    { teclear: [linea('Costo unitario', 'Silicona'), '18'], despues: 600 },
                ],
            },
            {
                texto: 'A la derecha, indica cómo pagaste. Si pagarás después, elige Crédito, y la deuda queda en Cuentas por pagar.',
                pasos: [{ mover: '#condicion' }],
            },
            {
                texto: 'Si no pagaste con el dinero de la caja de ventas, deja Fuera de caja.',
                pasos: [{ mover: '#caja' }],
            },
            {
                texto: 'Pulsa Revisar y confirmar, mira el resumen y pulsa Confirmar compra.',
                pasos: [
                    { click: 'button:has-text("Revisar y confirmar")', despues: 2600 },
                    { click: 'button:has-text("Confirmar compra")' },
                    { esperar: 'h1:has-text("Compra COM-")' },
                ],
            },
            {
                texto: 'Listo. La compra quedó registrada, y el stock de los tres productos ya subió, listo para vender.',
                pasos: [{ pausa: 3000 }, { mover: 'td:has-text("10 und.")' }],
            },
        ],
    },
    {
        id: 'vender-pos',
        titulo: 'Vende en el punto de venta',
        descripcion: 'Abre tu caja, agrega productos, cobra y entrega el cambio: tu primera venta en un minuto.',
        tema: 'punto-de-venta',
        grupo: 'inicio',
        siguiente: 'Vende a crédito y cobra abonos',
        como: 'nueva',
        preparar: productosFerreteria('10'),
        escenas: [
            {
                url: '/dashboard',
                texto: 'Para vender, en el menú entra a Pedidos y pulsa Venta rápida.',
                pasos: [{ pausa: 1400 }, { menu: ['Ventas y finanzas', 'Pedidos'] }, { click: 'main a.btn[href$="/pos"]', despues: 600 }],
            },
            {
                texto: 'Antes de la primera venta del día, abre tu caja.',
                pasos: [{ pausa: 800 }, { click: '.top-caja button:has-text("Abrir caja")', despues: 600 }],
            },
            {
                texto: 'Escribe con cuánto efectivo empiezas para dar cambio, por ejemplo cien bolivianos, y pulsa Abrir turno.',
                pasos: [
                    { pausa: 1500 },
                    { teclear: ['#fondoInicial', '100'], despues: 1800 },
                    { click: '.modal-actions button[type="submit"]', despues: 600 },
                ],
            },
            {
                texto: 'Toca un producto para agregarlo a la venta. Si tienes lector, escanea su código.',
                pasos: [
                    { click: '.pos-product:has-text("Martillo")', despues: 700 },
                    { click: '.pos-product:has-text("Clavos")', despues: 700 },
                ],
            },
            {
                texto: 'Si lleva más de uno, cambia la cantidad con los botones más y menos.',
                pasos: [
                    { desplazar: '.pos-cart-head', despues: 800 },
                    { click: 'button[aria-label="Aumentar cantidad de Clavos de 2 pulgadas"]', despues: 400 },
                    { click: 'button[aria-label="Aumentar cantidad de Clavos de 2 pulgadas"]', despues: 400 },
                    { click: 'button[aria-label="Aumentar cantidad de Clavos de 2 pulgadas"]', despues: 400 },
                ],
            },
            {
                texto: 'Elige cómo te pagan: en efectivo, electrónico, como QR o transferencia, o mixto.',
                pasos: [
                    { desplazar: '.pos-grand' },
                    { mover: '.pos-method:has-text("Efectivo")', despues: 900 },
                    { mover: '.pos-method:has-text("Electrónico")', despues: 900 },
                    { mover: '.pos-method:has-text("Mixto")', despues: 600 },
                ],
            },
            {
                texto: 'En efectivo, escribe cuánto te dieron, y verás el cambio.',
                pasos: [{ teclear: ['#recibido', '100'], despues: 800 }],
            },
            {
                texto: 'Pulsa Confirmar venta. El stock baja y el dinero entra a tu caja.',
                pasos: [{ pausa: 300 }, { click: '.pos-complete' }, { esperar: '.pos-last' }],
            },
            {
                texto: 'Listo. Puedes imprimir el ticket, y la pantalla queda lista para la siguiente venta.',
                pasos: [{ pausa: 1500 }, { mover: '.pos-last button:has-text("Imprimir")' }],
            },
        ],
    },
    {
        id: 'venta-credito',
        titulo: 'Vende a crédito y cobra abonos',
        descripcion: 'Una venta con cuota inicial y saldo pendiente, y cómo registrar cada abono el día que te pagan.',
        tema: 'ventas-a-credito',
        grupo: 'despues',
        siguiente: 'Compra a crédito y paga al proveedor',
        como: 'nueva',
        preparar: [...productosFerreteria('10'), cajaAbierta],
        escenas: [
            {
                url: '/dashboard',
                texto: 'Para vender a crédito, entra a Pedidos, pulsa Venta rápida y agrega los productos como siempre.',
                pasos: [
                    { pausa: 900 },
                    { menu: ['Ventas y finanzas', 'Pedidos'] },
                    { click: 'main a.btn[href$="/pos"]', despues: 900 },
                    { click: '.pos-product:has-text("Pintura")', despues: 700 },
                ],
            },
            {
                texto: 'Un crédito necesita cliente. Si es nuevo, pulsa el botón más, escribe su nombre y pulsa Registrar.',
                pasos: [
                    { pausa: 1800 },
                    { click: 'button[aria-label="Registrar cliente"]', despues: 500 },
                    { teclear: ['#clienteNombre', 'Carlos Mamani'], despues: 300 },
                    { click: '.modal-actions button[type="submit"]', despues: 600 },
                ],
            },
            {
                texto: 'Activa Venta a crédito y escribe la cuota inicial, lo que el cliente te paga hoy. Puede ser cero.',
                pasos: [
                    { desplazar: '.pos-grand' },
                    { click: 'button.switch[aria-label="Venta a crédito"]', despues: 900 },
                    { teclear: ['#pago_cuota_inicial', '50'], despues: 900 },
                ],
            },
            {
                texto: 'El resto queda como saldo pendiente. Pulsa Confirmar venta.',
                pasos: [{ mover: '.pos-figure.orange', despues: 1200 }, { click: '.pos-complete' }, { esperar: '.pos-last' }],
            },
            {
                texto: 'Hoy entra a tu caja solo la cuota inicial. El saldo queda en Cuentas por cobrar.',
                pasos: [{ pausa: 1800 }, { menu: ['Ventas y finanzas', 'Cuentas por cobrar'] }, { mover: 'a:has-text("Ver y cobrar")' }],
            },
            {
                texto: 'Cuando el cliente vuelva a pagarte, pulsa Ver y cobrar.',
                pasos: [{ pausa: 1500 }, { click: 'a:has-text("Ver y cobrar")', despues: 600 }],
            },
            {
                texto: 'Escribe cuánto te paga, elige cómo te paga y pulsa Registrar cobro.',
                pasos: [
                    { desplazar: '.credit-payment-card' },
                    { teclear: ['#monto', '60'], despues: 400 },
                    { mover: '#metodo', despues: 600 },
                    { click: '.credit-payment-card button[type="submit"]', despues: 800 },
                ],
            },
            {
                texto: 'Listo. El saldo baja, y el abono cuenta en los cobros del día en que lo recibes, no el día de la venta.',
                pasos: [{ pausa: 600 }, { desplazar: 'main' }],
            },
        ],
    },
    {
        id: 'compra-credito',
        titulo: 'Compra a crédito y paga al proveedor',
        descripcion: 'Registra una compra que pagarás después y cada pago que le haces al proveedor.',
        tema: 'cuentas-por-pagar',
        grupo: 'despues',
        siguiente: 'Prepara una cotización',
        como: 'nueva',
        preparar: [...productosFerreteria(), proveedorPinturas],
        escenas: [
            {
                url: '/dashboard',
                texto: 'Si le compras a crédito a un proveedor, registra la compra como siempre. En Inventario, entra a Compras y pulsa Nueva compra.',
                pasos: [{ pausa: 3600 }, { menu: ['Inventario', 'Compras'] }, { click: 'main a.btn.primary[href$="/compras/nueva"]', despues: 600 }],
            },
            {
                texto: 'Elige el proveedor y agrega los productos.',
                pasos: [
                    { mover: '#proveedor_id' },
                    { elegir: ['#proveedor_id', { label: 'Pinturas del Sur' }], despues: 500 },
                    { desplazar: '.rapid-main' },
                    { click: buscador, despues: 900 },
                    { click: marcar('Pintura látex'), despues: 400 },
                    { click: '[data-test="agregar-marcados"]', despues: 900 },
                ],
            },
            {
                zoom: '.rapid-table-wrap',
                texto: 'Escribe la cantidad y el costo de cada uno.',
                pasos: [
                    { teclear: [linea('Cantidad', 'Pintura'), '10'] },
                    { teclear: [linea('Costo unitario', 'Pintura'), '110'], despues: 400 },
                ],
            },
            {
                texto: 'En Condición de pago, elige Crédito y pon la fecha en que vas a pagar. Si pagas una parte ahora, elige Pago parcial.',
                pasos: [
                    { pausa: 600 },
                    { mover: '#condicion' },
                    { elegir: ['#condicion', 'credito'], despues: 900 },
                    { escribir: ['#vencimiento', '2027-01-05'], despues: 800 },
                ],
            },
            {
                texto: 'Revisa y confirma. El stock sube igual, y la deuda queda en Cuentas por pagar.',
                pasos: [
                    { click: 'button:has-text("Revisar y confirmar")', despues: 2200 },
                    { click: 'button:has-text("Confirmar compra")' },
                    { esperar: 'h1:has-text("Compra COM-")' },
                ],
            },
            {
                texto: 'En Cuentas por pagar ves cuánto le debes a cada proveedor. Pulsa Ver y pagar.',
                pasos: [{ pausa: 1500 }, { menu: ['Ventas y finanzas', 'Cuentas por pagar'] }, { pausa: 1200 }, { click: 'a:has-text("Ver y pagar")', despues: 600 }],
            },
            {
                texto: 'Cuando le pagues, escribe el monto, elige cómo pagaste y pulsa Registrar pago.',
                pasos: [
                    { desplazar: '.credit-payment-card' },
                    { teclear: ['#monto', '500'], despues: 400 },
                    { mover: '#metodo', despues: 600 },
                    { click: '.credit-payment-card button[type="submit"]', despues: 800 },
                ],
            },
            {
                texto: 'Listo. El saldo baja, y cada pago queda en el historial de la cuenta.',
                pasos: [{ pausa: 600 }, { desplazar: 'main' }],
            },
        ],
    },
    {
        id: 'cotizacion',
        titulo: 'Prepara una cotización',
        descripcion: 'Pasa un precio a tu cliente sin tocar el stock, y conviértelo en venta cuando acepte.',
        tema: 'pedidos-y-ventas',
        grupo: 'despues',
        como: 'nueva',
        preparar: [...productosFerreteria('10', MAS_PRODUCTOS), cajaAbierta, clienteCarlos],
        escenas: [
            {
                url: '/dashboard',
                texto: 'Una cotización es el precio que le pasas a un cliente: no descuenta stock ni cobra. Entra a Pedidos y pulsa Nuevo pedido.',
                pasos: [{ pausa: 3800 }, { menu: ['Ventas y finanzas', 'Pedidos'] }, { click: 'main a.btn.primary[href$="/pedidos/nuevo"]', despues: 600 }],
            },
            {
                texto: 'Busca al cliente y elígelo.',
                pasos: [
                    { teclear: ['#buscarCliente', 'Carlos'], despues: 700 },
                    { click: '.search-result:has-text("Carlos Mamani")', despues: 500 },
                ],
            },
            {
                texto: 'Agrega los productos: haz clic en el buscador, marca los que quiere el cliente y pulsa Agregar marcados a la tabla.',
                pasos: [
                    { desplazar: '#productos-titulo' },
                    { click: buscador, despues: 2000 },
                    { click: marcar('Pintura látex'), despues: 450 },
                    { click: marcar('Martillo'), despues: 900 },
                    { click: '[data-test="agregar-marcados"]', despues: 1500 },
                ],
            },
            {
                texto: 'Pulsa Guardar cotización. También puedes imprimirla para el cliente.',
                pasos: [{ click: 'button:has-text("Guardar cotización")', despues: 1200 }, { mover: 'button:has-text("Imprimir cotización")' }],
            },
            {
                texto: 'Mientras sea cotización, el stock no cambia. La encuentras en Pedidos, en la pestaña Cotizaciones.',
                pasos: [{ pausa: 1200 }, { menu: ['Ventas y finanzas', 'Pedidos'] }, { desplazar: 'button.tab:has-text("Cotizaciones")' }, { click: 'button.tab:has-text("Cotizaciones")', despues: 600 }],
            },
            {
                texto: 'Cuando el cliente acepte, ábrela y pulsa Confirmar venta.',
                pasos: [
                    { click: 'td a.btn:has-text("Abrir")', despues: 900 },
                    { click: '.action-bar button:has-text("Confirmar venta")', despues: 600 },
                ],
            },
            {
                texto: 'Revisa el cobro y confirma. Recién ahí baja el stock y se registra el pago.',
                pasos: [{ pausa: 2500 }, { click: '.modal-actions button:has-text("Confirmar venta")', despues: 1500 }],
            },
            {
                texto: 'Listo. La cotización ya es una venta.',
                pasos: [{ pausa: 800 }],
            },
        ],
    },
    {
        id: 'vende-servicios',
        titulo: 'Vende tus servicios',
        descripcion: 'Crea un servicio con nombre y precio, sin stock, y cóbralo en el punto de venta.',
        tema: 'servicios',
        grupo: 'servicios',
        como: 'servicios',
        preparar: [cajaAbierta],
        escenas: [
            {
                url: '/dashboard',
                texto: 'Si tu negocio da servicios, en el menú Inventario entra a Servicios.',
                pasos: [{ pausa: 1400 }, { menu: ['Inventario', 'Servicios'], despues: 600 }],
            },
            {
                texto: 'Aquí están tus servicios. Para agregar uno, pulsa Nuevo servicio.',
                pasos: [{ pausa: 1500 }, { click: '[data-test="nuevo-servicio"]', despues: 600 }],
            },
            {
                zoom: '[data-test="servicio-datos"]',
                texto: 'Escribe el nombre, por ejemplo, Lavado de motor. No pide stock ni código de barras.',
                pasos: [{ pausa: 600 }, { teclear: ['#nombre', 'Lavado de motor'], despues: 1200 }],
            },
            {
                texto: 'Escribe el precio y pulsa Guardar servicio.',
                pasos: [
                    { teclear: ['#precio_consumidor', '60'], despues: 900 },
                    { click: '[data-test="guardar-servicio"]' },
                    { esperar: 'tr:has-text("Lavado de motor")', despues: 800 },
                ],
            },
            {
                texto: 'Listo, ya está en tu lista. Para cobrarlo, entra a Pedidos y pulsa Venta rápida.',
                pasos: [
                    { mover: 'tr:has-text("Lavado de motor")', despues: 1200 },
                    { menu: ['Ventas y finanzas', 'Pedidos'] },
                    { click: 'main a.btn[href$="/pos"]', despues: 600 },
                ],
            },
            {
                zoom: '.pos-products',
                texto: 'Toca el servicio. Donde un producto muestra su stock, aquí dice Servicio: nunca se agota.',
                pasos: [{ pausa: 900 }, { click: '.pos-product:has-text("Lavado de motor")', despues: 1500 }],
            },
            {
                texto: 'Cobra como siempre: escribe cuánto te dieron y pulsa Confirmar venta.',
                pasos: [
                    { desplazar: '.pos-grand' },
                    { teclear: ['#recibido', '100'], despues: 900 },
                    { click: '.pos-complete' },
                    { esperar: '.pos-last' },
                ],
            },
            {
                texto: 'Listo. El dinero entra a tu caja, y no se descuenta nada del inventario.',
                pasos: [{ pausa: 1500 }],
            },
        ],
    },
    {
        id: 'arma-catalogo-cyclone',
        titulo: 'Arma tu catálogo con Cyclone',
        descripcion: 'Elige qué productos de Cyclone vender, agrega con precio y stock, o suma varios de golpe.',
        tema: null,
        grupo: 'cyclone',
        como: 'cyclone',
        // Precarga las fotos del catálogo en caché del navegador antes de grabar, para que aparezcan al instante.
        preparar: [{
            url: '/productos?tab=cyclone',
            pasos: [{
                evaluar: `Promise.all(Array.from(document.querySelectorAll('table img')).map(img => {
                    img.loading = 'eager';
                    return img.complete ? Promise.resolve() : new Promise(r => { img.onload = r; img.onerror = r; });
                }))`,
            }],
        }],
        escenas: [
            {
                url: '/dashboard',
                texto: 'Como distribuidor de Cyclone ya no necesitas crear tus productos desde cero. En el menú, abre Inventario y entra a Productos.',
                pasos: [{ pausa: 3200 }, { menu: ['Inventario', 'Productos'] }],
            },
            {
                texto: 'Pulsa Cargar desde Cyclone para ver el catálogo listo con nombres, presentaciones y fotos.',
                pasos: [
                    { desplazar: 'section.card.card-pad' },
                    { pausa: 900 },
                    { click: 'button:has-text("Cargar desde Cyclone")' },
                    { esperar: 'input[aria-label="Buscar en catálogo Cyclone"]', despues: 900 },
                ],
            },
            {
                zoom: 'section.card.card-pad .table-wrap',
                texto: 'Para agregar un producto con precio y stock inicial, pulsa Agregar en su fila.',
                pasos: [
                    { pausa: 1800 },
                    { click: 'tr:has-text("Cera Automotiva en Crema") button:has-text("Agregar")' },
                    { esperar: '#cyclonePrecio', despues: 400 },
                ],
            },
            {
                zoom: '.modal',
                texto: 'Escribe el precio al que lo vendes y tu stock inicial. Si todavía no tienes unidades, pon cero.',
                pasos: [
                    { pausa: 700 },
                    { teclear: ['#cyclonePrecio', '20'], despues: 500 },
                    { teclear: ['#cycloneStock', '12'], despues: 800 },
                ],
            },
            {
                texto: 'Pulsa Agregar y el producto ya queda en tu catálogo, listo para vender.',
                pasos: [
                    { click: '.modal-actions button[type="submit"]' },
                    { esperar: 'tr:has-text("Cera Automotiva en Crema") .badge.success', despues: 1000 },
                ],
            },
            {
                texto: 'Si quieres sumar varios de golpe, marca sus casillas y pulsa Agregar marcados.',
                pasos: [
                    { click: 'tr:has-text("Ambientador Líquido Floral") input[type="checkbox"]', despues: 400 },
                    { click: 'tr:has-text("Desengrasante Industrial para Motores") input[type="checkbox"]', despues: 400 },
                    { click: 'tr:has-text("Desinfectante líquido") input[type="checkbox"]', despues: 600 },
                    { click: '.bulk-bar button:has-text("Agregar marcados")' },
                    { esperar: '[data-test="cyclone-marcados"]', despues: 600 },
                ],
            },
            {
                zoom: '.modal.cyclone-marcados',
                texto: 'Se abre la misma ventana, con una fila por producto. Escribe el precio y el stock inicial de cada uno.',
                pasos: [
                    { pausa: 900 },
                    { teclear: ['input[aria-label^="Precio de venta de Ambientador"]', '28'] },
                    { teclear: ['input[aria-label^="Stock inicial de Ambientador"]', '10'], despues: 300 },
                    { teclear: ['input[aria-label^="Precio de venta de Desengrasante"]', '35'] },
                    { teclear: ['input[aria-label^="Stock inicial de Desengrasante"]', '6'], despues: 300 },
                    { teclear: ['input[aria-label^="Precio de venta de Desinfectante"]', '25'] },
                    { teclear: ['input[aria-label^="Stock inicial de Desinfectante"]', '0'], despues: 600 },
                ],
            },
            {
                texto: 'Pulsa Agregar 3 productos. Entran todos juntos, con su precio y su stock.',
                pasos: [
                    { pausa: 500 },
                    { click: '[data-test="cyclone-marcados-agregar"]' },
                    { esperar: 'tr:has-text("Desinfectante líquido") .badge.success', despues: 1200 },
                ],
            },
            {
                texto: 'Vuelve a la pestaña Productos para verlos.',
                pasos: [
                    { pausa: 600 },
                    { click: 'button[role="tab"]:has-text("Productos")' },
                    { esperar: 'table.catalogo-tabla tbody tr:has-text("Cera Automotiva en Crema")', despues: 1000 },
                    { desplazar: 'section.card.card-pad .tool-row' },
                ],
            },
            {
                zoom: 'table.catalogo-tabla',
                texto: 'Listo. Tus productos de Cyclone ya están en tu catálogo, con su precio y su stock, listos para vender.',
                pasos: [
                    { pausa: 1600 },
                    { mover: 'table.catalogo-tabla tr:has-text("Ambientador Líquido Floral")', despues: 1400 },
                ],
            },
        ],
    },
];
