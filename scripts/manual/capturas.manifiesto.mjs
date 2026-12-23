// Capturas del manual. Cada entrada genera public/manual/capturas/{id}-oscuro.png y {id}-claro.png,
// que el componente <x-ayuda.captura id="…"> muestra según el tema del lector.
//
//   id       nombre del archivo (el mismo que usa la vista del tema)
//   como     usuario demo: clave de ManualDemoSeeder::CORREOS (tienda, vendedor, fabrica, ropa, distribuidora, restaurante, nueva, cyclone, servicios)
//   url      ruta a abrir; {nombre} se reemplaza por los ids que devuelve mozistock:manual-demo
//   pasos    acciones antes de capturar (ver ejecutar() en demo.mjs)
//   recorte  selector: captura solo ese elemento en lugar de la ventana
//   alto     alto de la ventana para esta captura (por defecto 860)
export default [
    // Inicio
    { id: 'inicio-guia', como: 'nueva', url: '/dashboard' },
    { id: 'menu-lateral', como: 'tienda', url: '/dashboard', recorte: '.sidebar', alto: 1250,
        pasos: [{ evaluar: "document.querySelectorAll('details.nav-group').forEach(d => d.open = true)" }] },
    { id: 'inicio-resumen', como: 'tienda', url: '/dashboard' },
    { id: 'agente-mozi', como: 'tienda', url: '/agente-mozi',
        pasos: [{ click: '.agente-sugerencia:visible:has-text("cobré realmente")' }, { pausa: 6000 }] },

    // Ventas y finanzas
    { id: 'pedidos-lista', como: 'tienda', url: '/pedidos' },
    { id: 'pedido-editor', como: 'tienda', url: '/pedidos/{pedido_pendiente}' },
    { id: 'venta-detalle', como: 'tienda', url: '/ventas/{venta_contado}' },
    { id: 'pos', como: 'vendedor', url: '/pos',
        pasos: [{ click: '.pos-product >> nth=0' }, { click: '.pos-product >> nth=2' }, { click: '.pos-product >> nth=2' }, { click: '.pos-product >> nth=4' }, { pausa: 2500 }, { evaluar: 'window.scrollTo(0, 0)' }] },
    { id: 'pedido-pago-credito', como: 'tienda', url: '/pedidos/{pedido_pendiente}', recorte: '.payment-card',
        pasos: [{ click: '.payment-card [role="switch"]:visible' }, { esperar: '.payment-card [role="switch"][aria-checked="true"]' }] },
    { id: 'credito-historial', como: 'tienda', url: '/creditos/{venta_credito}' },
    { id: 'credito-registrar-cobro', como: 'tienda', url: '/creditos/{venta_credito}', recorte: '.credit-payment-card' },
    { id: 'devolucion', como: 'tienda', url: '/ventas/{venta_devolucion}/devolucion' },
    { id: 'despachos', como: 'distribuidora', url: '/pedidos?pestana=despachos' },
    { id: 'cocina-panel', como: 'restaurante', url: '/dashboard', pasos: [{ click: '[data-cocina-boton] button' }, { pausa: 500 }] },
    { id: 'caja-abrir-turno', como: 'restaurante', url: '/dashboard', pasos: [{ click: '.topbar button:has-text("Abrir caja")' }, { pausa: 500 }] },
    { id: 'mi-caja', como: 'vendedor', url: '/caja' },
    { id: 'cuentas-por-cobrar', como: 'tienda', url: '/creditos' },
    { id: 'cobrar-cliente', como: 'tienda', url: '/creditos/cobrar' },
    { id: 'cuentas-por-pagar', como: 'tienda', url: '/cuentas-por-pagar' },
    { id: 'egresos', como: 'tienda', url: '/egresos' },
    { id: 'facturacion-asistente', como: 'tienda', url: '/facturacion' },

    // Inventario
    { id: 'productos-lista', como: 'tienda', url: '/productos' },
    { id: 'producto-formulario', como: 'tienda', url: '/productos/nuevo' },
    { id: 'servicios-lista', como: 'servicios', url: '/servicios' },
    { id: 'servicio-formulario', como: 'servicios', url: '/servicios/nuevo',
        pasos: [{ escribir: ['#nombre', 'Lavado de motor'] }, { escribir: ['#descripcion', 'Lavado a presión del motor con desengrasante.'] }, { escribir: ['#precio_consumidor', '60'] }] },
    { id: 'importar-productos', como: 'tienda', url: '/productos/importar',
        pasos: [{ archivo: ['#archivo', 'scripts/manual/ejemplo-productos.csv'] }, { esperar: 'text=¿Qué dato tiene cada columna?' }] },
    { id: 'tallas-colores', como: 'ropa', url: '/configuracion/tallas-y-colores' },
    { id: 'carga-rapida', como: 'nueva', url: '/productos/carga-rapida', alto: 980,
        pasos: [{ escribir: ["[data-fila='0'][data-col='0']", 'Martillo carpintero'] },
            { escribir: ["[data-fila='0'][data-col='1']", '45'] },
            { escribir: ["[data-fila='0'][data-col='2']", '6'] },
            { escribir: ["[data-fila='0'][data-col='3']", '7791234500011'] },
            { escribir: ["[data-fila='1'][data-col='0']", 'Clavos 2 pulgadas (bolsa)'] },
            { escribir: ["[data-fila='1'][data-col='1']", '12,50'] },
            { escribir: ["[data-fila='1'][data-col='2']", '30'] },
            { escribir: ["[data-fila='2'][data-col='0']", 'Cinta métrica 5 m'] },
            { escribir: ["[data-fila='2'][data-col='1']", '35'] },
            { escribir: ["[data-fila='2'][data-col='2']", '8'] },
            { escribir: ["[data-fila='3'][data-col='0']", 'Pintura látex blanca 4 L'] },
            { escribir: ["[data-fila='3'][data-col='1']", '160'] },
            { escribir: ["[data-fila='4'][data-col='0']", 'Destornillador plano'] },
            { escribir: ["[data-fila='4'][data-col='1']", '18'] },
            { escribir: ["[data-fila='4'][data-col='2']", '12'] }] },
    { id: 'modelo-detalle', como: 'ropa', url: '/productos/modelos/{modelo}' },
    { id: 'compras-lista', como: 'tienda', url: '/compras' },
    { id: 'compra-nueva', como: 'tienda', url: '/compras/nueva' },
    { id: 'ajustes-historial', como: 'tienda', url: '/inventario' },
    { id: 'ajuste-nuevo', como: 'tienda', url: '/inventario/ajuste' },
    { id: 'traspaso-nuevo', como: 'tienda', url: '/inventario/traspaso' },
    { id: 'vencimientos', como: 'fabrica', url: '/inventario/vencimientos' },

    // Producción
    { id: 'materias-primas', como: 'fabrica', url: '/produccion/materias-primas' },
    { id: 'receta-detalle', como: 'fabrica', url: '/produccion/recetas/{receta}' },
    { id: 'orden-detalle', como: 'fabrica', url: '/produccion/ordenes/{orden}' },
    { id: 'envasado', como: 'fabrica', url: '/produccion/envasados/nuevo', alto: 1000,
        pasos: [{ elegir: ['#granel_id', { index: 1 }] }, { pausa: 400 }] },
    { id: 'produccion-reportes', como: 'fabrica', url: '/produccion/reportes' },

    // Gestión
    { id: 'clientes', como: 'tienda', url: '/clientes' },
    { id: 'cliente-ficha', como: 'tienda', url: '/clientes/{cliente}' },
    { id: 'proveedores', como: 'tienda', url: '/proveedores' },
    { id: 'sucursales', como: 'tienda', url: '/sucursales' },
    { id: 'usuarios', como: 'tienda', url: '/usuarios' },
    { id: 'rol-formulario', como: 'tienda', url: '/usuarios/roles/{rol_vendedor}' },
    { id: 'caja-arqueo', como: 'tienda', url: '/caja' },

    // Reportes y cuenta
    { id: 'reportes', como: 'tienda', url: '/reportes' },
    { id: 'configuracion', como: 'tienda', url: '/configuracion' },
    { id: 'suscripcion', como: 'tienda', url: '/suscripcion' },
    { id: 'mi-cuenta', como: 'tienda', url: '/settings/profile' },
];
