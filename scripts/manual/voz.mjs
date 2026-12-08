// Voz de los videos del manual: voces de Microsoft Edge («Leer en voz alta») con el paquete edge-tts, voz femenina
// boliviana es-BO-SofiaNeural. Decisión del propietario (05/12/2026): gratis y sin cuenta, aunque no es un servicio
// oficial y puede dejar de funcionar; en ese caso basta cambiar voz_edge.py. edge-tts vive en un entorno de Python
// propio, fuera de git (ver «Instalar la voz» en docs/MANUAL_DE_USUARIO.md).
//
// Cada frase se guarda en una caché local por su texto: regenerar un video solo pide las frases que cambiaron, y si
// el servicio falla, lo ya generado sigue sirviendo. Con MANUAL_SIN_VOZ=1 cada frase es un silencio de la duración
// estimada, para probar un guion sin conexión.
import { spawnSync } from 'node:child_process';
import { createHash } from 'node:crypto';
import { existsSync, mkdirSync, readFileSync, statSync, writeFileSync } from 'node:fs';
import { join, resolve } from 'node:path';
import { APP } from './demo.mjs';

export const VOZ = process.env.MANUAL_VOZ ?? 'es-BO-SofiaNeural';
const VELOCIDAD = process.env.MANUAL_VOZ_VELOCIDAD ?? '-4%';
const CACHE = join(APP, 'scripts/manual/.voz-cache');
const ENTORNO = resolve(APP, '../.tools/voz');
const PYTHON = join(ENTORNO, process.platform === 'win32' ? 'Scripts/python.exe' : 'bin/python');
// Edge entrega MP3 de 48 kbps constantes: 6000 bytes por segundo.
const BYTES_POR_SEGUNDO = 6000;
// Pronunciación de marcas en español (la voz lee esto; los subtítulos conservan la grafía original).
// Cada reemplazo mantiene el mismo número de palabras para que los tiempos por palabra sigan coincidiendo.
const PRONUNCIACION = [
    [/\bCyclone\b/g, 'Ciclone'],
];
const pronunciar = texto => PRONUNCIACION.reduce((t, [patron, sonido]) => t.replace(patron, sonido), texto);

export const sinVoz = () => process.env.MANUAL_SIN_VOZ === '1';

export function comprobarVoz() {
    if (sinVoz() || existsSync(PYTHON)) return;
    throw new Error('Falta instalar la voz. En la carpeta del proyecto: python -m venv .tools/voz; '
        + '.tools/voz/Scripts/python -m pip install edge-tts (o MANUAL_SIN_VOZ=1 para generar sin voz).');
}

/** Sin voz: un WAV en silencio de la duración indicada. */
function silencio(segundos) {
    const muestras = 24000;
    const datos = Math.round(segundos * muestras) * 2;
    const b = Buffer.alloc(44 + datos);
    b.write('RIFF', 0); b.writeUInt32LE(36 + datos, 4); b.write('WAVE', 8);
    b.write('fmt ', 12); b.writeUInt32LE(16, 16); b.writeUInt16LE(1, 20); b.writeUInt16LE(1, 22);
    b.writeUInt32LE(muestras, 24); b.writeUInt32LE(muestras * 2, 28); b.writeUInt16LE(2, 32); b.writeUInt16LE(16, 34);
    b.write('data', 36); b.writeUInt32LE(datos, 40);
    return b;
}

/**
 * Audio de una frase: { audio: Buffer, extension, segundos, palabras: [{ texto, inicio, fin }] (ms), sinVoz }.
 */
export function frase(texto) {
    if (sinVoz()) {
        const segundos = Math.max(1.5, texto.length / 14);
        return { audio: silencio(segundos), extension: 'wav', segundos, palabras: [], sinVoz: true };
    }
    mkdirSync(CACHE, { recursive: true });
    const hablado = pronunciar(texto);
    const base = join(CACHE, createHash('sha256').update(`edge|${VOZ}|${VELOCIDAD}|${hablado}`).digest('hex').slice(0, 32));
    if (!existsSync(`${base}.mp3`) || !existsSync(`${base}.json`) || statSync(`${base}.mp3`).size === 0) {
        const r = spawnSync(PYTHON, [join(APP, 'scripts/manual/voz_edge.py')], {
            input: JSON.stringify({ texto: hablado, voz: VOZ, velocidad: VELOCIDAD, salida: `${base}.mp3` }),
            encoding: 'utf8',
            maxBuffer: 10 * 1024 * 1024,
        });
        if (r.status !== 0) throw new Error((r.stderr || 'No se pudo generar la voz.').trim().split('\n').pop());
        writeFileSync(`${base}.json`, r.stdout);
    }
    const audio = readFileSync(`${base}.mp3`);
    const { palabras } = JSON.parse(readFileSync(`${base}.json`, 'utf8'));
    return { audio, extension: 'mp3', segundos: audio.length / BYTES_POR_SEGUNDO, palabras, sinVoz: false };
}
