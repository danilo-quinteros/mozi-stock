// Entorno de demostración del manual: base mozistock_manual recién creada, servidor PHP local y
// sesiones de navegador por usuario demo. Lo usan el script de capturas y, en la fase 2, el de videos.
// Nunca toca la base de trabajo (mozistock): el comando de Laravel se niega si la base no termina en _manual.
import { spawn, spawnSync } from 'node:child_process';
import { randomBytes } from 'node:crypto';
import { readFileSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { chromium } from 'playwright-core';

export const APP = resolve(dirname(fileURLToPath(import.meta.url)), '../..');
export const PUERTO = Number(process.env.MANUAL_PUERTO ?? 8765);
export const BASE_URL = `http://127.0.0.1:${PUERTO}`;
export const VIEWPORT = { width: 1366, height: 860 };

/** Contraseña de un solo uso: vive en memoria mientras corre el script y no se escribe en ningún archivo. */
const clave = randomBytes(18).toString('base64url');

const entorno = {
    ...process.env,
    APP_ENV: 'local',
    APP_URL: BASE_URL,
    DB_DATABASE: process.env.MANUAL_DB ?? 'mozistock_manual',
    SESSION_DRIVER: 'file',
    CACHE_STORE: 'array',
    QUEUE_CONNECTION: 'sync',
    MAIL_MAILER: 'log',
    MOZISTOCK_MODE: 'saas',
    MANUAL_DEMO_CLAVE: clave,
};

/** Recrea la base de demostración y devuelve los ids de referencia (ventas, clientes, modelos…). */
export function prepararDatos() {
    const archivo = join(tmpdir(), `mozistock-manual-${process.pid}.json`);
    const r = spawnSync('php', ['artisan', 'mozistock:manual-demo', `--referencias=${archivo}`], { cwd: APP, env: entorno, stdio: 'inherit' });
    if (r.status !== 0) throw new Error('No se pudieron preparar los datos de demostración.');
    const referencias = JSON.parse(readFileSync(archivo, 'utf8'));
    rmSync(archivo, { force: true });
    return referencias;
}

/** Arranca `php -S` desde public/ con la base de demostración. Devuelve una función para detenerlo. */
// PHP del servidor de grabación con OPcache: sin él cada pantalla recompila Laravel entero (~1 s por petición en
// Windows) y en los videos la pantalla parece detenida tras cada clic. php -S atiende de a una petición, así que
// cada milisegundo cuenta. Solo afecta a este servidor local, no al php.ini del equipo ni a producción.
const PHP_RAPIDO = ['-d', 'zend_extension=opcache', '-d', 'opcache.enable_cli=1', '-d', 'opcache.memory_consumption=256',
    '-d', 'opcache.max_accelerated_files=50000', '-d', 'realpath_cache_size=8M'];

export async function iniciarServidor() {
    const servidor = spawn('php', [...PHP_RAPIDO, '-S', `127.0.0.1:${PUERTO}`, '../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php'],
        { cwd: join(APP, 'public'), env: entorno, stdio: 'ignore' });
    for (let i = 0; i < 60; i++) {
        try {
            await fetch(`${BASE_URL}/login`);
            return () => servidor.kill();
        } catch {
            await new Promise(r => setTimeout(r, 250));
        }
    }
    servidor.kill();
    throw new Error(`El servidor no respondió en ${BASE_URL}.`);
}

/** Chrome instalado en el equipo (playwright-core no descarga navegadores). */
export function abrirNavegador() {
    return chromium.launch({ channel: process.env.MANUAL_NAVEGADOR ?? 'chrome' });
}

/** Contexto con sesión iniciada como el usuario demo indicado (correo de ManualDemoSeeder::CORREOS). */
export async function sesion(navegador, correo, opciones = {}) {
    const contexto = await navegador.newContext({ viewport: VIEWPORT, baseURL: BASE_URL, locale: 'es-BO', timezoneId: 'America/La_Paz', ...opciones });
    const pagina = await contexto.newPage();
    await pagina.goto('/login');
    await pagina.fill('input[name="email"]', correo);
    await pagina.fill('input[name="password"]', clave);
    await Promise.all([pagina.waitForURL(url => !url.pathname.startsWith('/login')), pagina.click('[data-test="login-button"]')]);
    return { contexto, pagina };
}

/** Cambia el tema guardado; se aplica en la siguiente carga de página. */
export async function tema(pagina, nombre) {
    await pagina.evaluate(t => localStorage.setItem('mozistock-theme', t), nombre);
}

/** Espera a que la página y Livewire terminen de cargar. */
export async function quieta(pagina, extra = 400) {
    await pagina.waitForLoadState('networkidle');
    await pagina.evaluate(() => document.fonts.ready);
    await pagina.waitForTimeout(extra);
}

/**
 * Ejecuta los pasos de una escena. Cada paso es uno de:
 * { click: selector } · { escribir: [selector, texto] } · { tecla: 'Enter' } · { esperar: selector }
 * { pausa: ms } · { archivo: [selector, ruta relativa a la app] } · { elegir: [selector, valor] } · { quitar: selector }
 * { teclear: [selector, texto] } (letra por letra, para videos) · { evaluar: 'código JS en la página' }
 */
export async function ejecutar(pagina, pasos = []) {
    for (const paso of pasos) {
        if (paso.click) await pagina.locator(paso.click).first().click();
        else if (paso.escribir) await pagina.locator(paso.escribir[0]).first().fill(paso.escribir[1]);
        else if (paso.teclear) await pagina.locator(paso.teclear[0]).first().pressSequentially(paso.teclear[1], { delay: 30 });
        else if (paso.tecla) await pagina.keyboard.press(paso.tecla);
        else if (paso.esperar) await pagina.locator(paso.esperar).first().waitFor();
        else if (paso.pausa) await pagina.waitForTimeout(paso.pausa);
        else if (paso.archivo) await pagina.locator(paso.archivo[0]).first().setInputFiles(join(APP, paso.archivo[1]));
        else if (paso.elegir) await pagina.locator(paso.elegir[0]).first().selectOption(paso.elegir[1]);
        else if (paso.evaluar) await pagina.evaluate(paso.evaluar);
        else if (paso.quitar) await pagina.locator(paso.quitar).evaluateAll(nodos => nodos.forEach(n => n.remove()));
        await quieta(pagina, 150);
    }
}
