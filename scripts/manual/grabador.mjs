// Graba un guion de video en el navegador: la pantalla como cuadros JPG nítidos (transmisión de pantalla de Chrome,
// 1280 × 720 a escala 1,5 = 1920 × 1080), las posiciones del cursor y los clics, y el inicio y fin de cada escena.
// Cada escena dura al menos lo que su narración: si las acciones terminan antes, la pantalla espera a que la voz
// acabe. El cursor no lo dibuja el navegador: se anota aquí y lo dibuja Remotion, con un movimiento suave.
import { mkdirSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { ejecutar, quieta, sesion, tema } from './demo.mjs';

export const ESCALA = 1.5;
export const VIEWPORT_VIDEO = { width: 1280, height: 720 };
const MOVER_MS = 650;
const LETRA_MS = 55;

/**
 * @param {import('playwright-core').Browser} navegador
 * @param {{ como: string, preparar?: object[], escenas: Array<{ url?: string, zoom?: string, pasos?: object[], segundos: number }> }} guion
 * @param {(url: string) => string} url  reemplaza los {referencia} de las rutas
 * @param {string} carpeta  carpeta de trabajo del video (se escriben los cuadros en frames/)
 */
export async function grabar(navegador, correo, guion, url, carpeta) {
    const { contexto, pagina } = await sesion(navegador, correo, { viewport: VIEWPORT_VIDEO, deviceScaleFactor: ESCALA });
    await tema(pagina, 'dark');
    // Preparación sin grabar (por ejemplo, cargar los productos que el video necesita), con los pasos de demo.mjs.
    for (const { url: ruta, pasos } of guion.preparar ?? []) {
        await pagina.goto(url(ruta));
        await quieta(pagina, 300);
        await ejecutar(pagina, pasos);
    }
    await pagina.goto(url(guion.escenas[0].url));
    await quieta(pagina, 600);
    // El video no muestra barras de desplazamiento ni el botón flotante del asistente.
    await pagina.addStyleTag({ content: '::-webkit-scrollbar{display:none} html{scrollbar-width:none}' });

    mkdirSync(join(carpeta, 'frames'), { recursive: true });
    const frames = [];
    const cdp = await contexto.newCDPSession(pagina);
    let t0 = Date.now();
    let pendientes = Promise.resolve();
    cdp.on('Page.screencastFrame', marco => {
        const t = Math.max(0, Math.round((marco.metadata.timestamp ? marco.metadata.timestamp * 1000 : Date.now()) - t0));
        const nombre = `frames/${String(frames.length).padStart(5, '0')}.jpg`;
        frames.push({ t, src: nombre });
        writeFileSync(join(carpeta, nombre), Buffer.from(marco.data, 'base64'));
        pendientes = pendientes.then(() => cdp.send('Page.screencastFrameAck', { sessionId: marco.sessionId }).catch(() => {}));
    });
    await cdp.send('Page.startScreencast', { format: 'jpeg', quality: 88, maxWidth: 1920, maxHeight: 1080, everyNthFrame: 1 });
    t0 = Date.now();

    const ahora = () => Date.now() - t0;
    const cursor = [{ t: 0, x: 960, y: 600, click: false }];
    const escenas = [];

    const centro = async selector => {
        const caja = await pagina.locator(selector).first().boundingBox();
        if (!caja) throw new Error(`No se encontró ${selector}.`);
        return { x: Math.round((caja.x + caja.width / 2) * ESCALA), y: Math.round((caja.y + caja.height / 2) * ESCALA) };
    };
    const mover = async selector => {
        await deslizarHasta(pagina.locator(selector).first());
        cursor.push({ t: ahora(), ...(await centro(selector)), click: false });
        await pagina.waitForTimeout(MOVER_MS);
    };
    const clic = async selector => {
        await mover(selector);
        cursor.push({ t: ahora(), ...(await centro(selector)), click: true });
        await pagina.locator(selector).first().click();
    };

    // Menú lateral: abre el grupo si está cerrado (Inventario, Gestión…) y entra a la pantalla, como lo haría el usuario.
    const menu = async ([grupo, entrada]) => {
        const nav = 'nav.nav-groups';
        let enlace = `${nav} > a.nav-item[title="${grupo}"]`;
        if (entrada) {
            const detalle = `${nav} details.nav-group:has(> summary[title="${grupo}"])`;
            if (!(await pagina.locator(detalle).first().evaluate(el => el.open))) {
                await clic(`${detalle} > summary`);
                await pagina.waitForTimeout(450);
            }
            enlace = `${detalle} a.nav-item[title="${entrada}"]`;
        }
        await clic(enlace);
        await pagina.waitForLoadState('load');
        await quieta(pagina, 300);
    };

    for (const [n, escena] of guion.escenas.entries()) {
        const inicio = ahora();
        if (n > 0 && escena.url) {
            await pagina.goto(url(escena.url));
            await quieta(pagina, 300);
        }
        let zoom = null;
        if (escena.zoom) {
            const caja = await pagina.locator(escena.zoom).first().boundingBox();
            if (caja) zoom = { x: caja.x * ESCALA, y: caja.y * ESCALA, w: caja.width * ESCALA, h: caja.height * ESCALA };
        }
        await pagina.waitForTimeout(350);

        for (const paso of escena.pasos ?? []) {
            if (paso.menu) await menu(paso.menu);
            else if (paso.click) await clic(paso.click);
            else if (paso.mover) await mover(paso.mover);
            else if (paso.teclear) {
                // Reemplaza lo que tenga la casilla (por ejemplo, un 0 o un 1 por defecto).
                await clic(paso.teclear[0]);
                await pagina.keyboard.press('Control+A');
                await pagina.locator(paso.teclear[0]).first().pressSequentially(paso.teclear[1], { delay: LETRA_MS });
            } else if (paso.escribir) {
                // Rellena de golpe, como un lector de código de barras.
                await clic(paso.escribir[0]);
                await pagina.locator(paso.escribir[0]).first().fill(paso.escribir[1]);
            } else if (paso.tecla) await pagina.keyboard.press(paso.tecla);
            else if (paso.esperar) await pagina.locator(paso.esperar).first().waitFor();
            else if (paso.elegir) await pagina.locator(paso.elegir[0]).first().selectOption(paso.elegir[1]);
            else if (paso.pausa) await pagina.waitForTimeout(paso.pausa);
            else if (paso.desplazar) {
                // Sube la página con suavidad hasta dejar el elemento arriba: lo importante no queda bajo los subtítulos.
                await pagina.locator(paso.desplazar).first().evaluate(el => window.scrollBy({ top: el.getBoundingClientRect().top - 24, behavior: 'smooth' }));
                await pagina.waitForTimeout(700);
            }
            await pagina.waitForTimeout(paso.despues ?? 250);
        }

        const falta = Math.round(escena.segundos * 1000) + 500 - (ahora() - inicio);
        if (falta > 0) await pagina.waitForTimeout(falta);
        escenas.push({ inicio, fin: ahora(), zoom });
    }

    await pagina.waitForTimeout(400);
    const duracion = ahora();
    await cdp.send('Page.stopScreencast');
    await pendientes;
    await contexto.close();

    if (frames.length === 0) throw new Error('El navegador no envió cuadros de pantalla.');
    frames[0].t = 0;

    return { duracion, frames, escenas, cursor };
}

/**
 * Si el elemento está fuera de la pantalla, la página (o el panel que lo contiene) baja o sube con suavidad hasta
 * dejarlo al centro, en lugar del salto brusco de Playwright. Espera a que el desplazamiento termine.
 * @param {import('playwright-core').Locator} elemento
 */
async function deslizarHasta(elemento) {
    await elemento.waitFor();
    await elemento.evaluate(el => new Promise(listo => {
        const caja = el.getBoundingClientRect();
        if (caja.top >= 0 && caja.bottom <= window.innerHeight) return listo();
        let quieto;
        const terminar = () => { removeEventListener('scroll', esperar, true); listo(); };
        const esperar = () => { clearTimeout(quieto); quieto = setTimeout(terminar, 160); };
        addEventListener('scroll', esperar, true);
        esperar();
        setTimeout(terminar, 1600);
        el.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }));
}
