// Genera todas las capturas del manual con un solo comando:   npm run manual:capturas
// Solo algunas:                                               npm run manual:capturas -- pos mi-caja
//
// 1. Recrea la base mozistock_manual con datos de demostración (mozistock:manual-demo).
// 2. Arranca un servidor PHP local con esa base.
// 3. Inicia sesión con cada usuario demo y guarda cada pantalla en modo oscuro y claro.
// Requiere MySQL en marcha, Google Chrome instalado y los recursos compilados (npm run build).
import { mkdirSync } from 'node:fs';
import { join } from 'node:path';
import manifiesto from './capturas.manifiesto.mjs';
import { APP, VIEWPORT, abrirNavegador, ejecutar, iniciarServidor, prepararDatos, quieta, sesion, tema } from './demo.mjs';

const DESTINO = join(APP, 'public/manual/capturas');
const TEMAS = { oscuro: 'dark', claro: 'light' };

const pedidas = process.argv.slice(2);
const escenas = pedidas.length > 0 ? manifiesto.filter(e => pedidas.includes(e.id)) : manifiesto;
if (escenas.length === 0) {
    console.error(`Ninguna captura coincide con: ${pedidas.join(', ')}`);
    process.exit(1);
}

mkdirSync(DESTINO, { recursive: true });
const referencias = prepararDatos();
const detener = await iniciarServidor();
const navegador = await abrirNavegador();
const fallidas = [];

try {
    const porUsuario = Map.groupBy(escenas, e => e.como);
    for (const [como, lista] of porUsuario) {
        const { contexto, pagina } = await sesion(navegador, referencias.correos[como]);
        for (const escena of lista) {
            const url = escena.url.replace(/\{(\w+)\}/g, (_, nombre) => referencias[nombre] ?? `{${nombre}}`);
            try {
                for (const [sufijo, valor] of Object.entries(TEMAS)) {
                    await pagina.setViewportSize({ ...VIEWPORT, height: escena.alto ?? VIEWPORT.height });
                    await tema(pagina, valor);
                    await pagina.goto(url);
                    await quieta(pagina);
                    await ejecutar(pagina, escena.pasos);
                    const archivo = join(DESTINO, `${escena.id}-${sufijo}.png`);
                    await (escena.recorte ? pagina.locator(escena.recorte).first() : pagina).screenshot({ path: archivo, animations: 'disabled', caret: 'hide' });
                }
                console.log(`  ✓ ${escena.id}`);
            } catch (error) {
                fallidas.push(escena.id);
                console.error(`  ✗ ${escena.id}: ${error.message.split('\n')[0]}`);
            }
        }
        await contexto.close();
    }
} finally {
    await navegador.close();
    detener();
}

console.log(`\n${escenas.length - fallidas.length} de ${escenas.length} capturas en public/manual/capturas.`);
if (fallidas.length > 0) {
    console.error(`Revisar: ${fallidas.join(', ')}`);
    process.exit(1);
}
