// Videos del manual con un solo comando:
//   npm run manual:videos                     (todos)
//   npm run manual:videos -- carga-productos  (solo esos ids)
//
// 1. Voz: cada frase del guion con la voz de Edge es-BO-SofiaNeural (voz.mjs), con caché y el tiempo de cada palabra.
// 2. Datos y grabación: recrea mozistock_manual antes de cada video, levanta php -S y graba el guion en Chrome
//    (grabador.mjs), con la preparación sin grabar que pida el guion.
// 3. Montaje: Remotion (proyecto video/, composición src/manual) une pantalla, cursor, voz y subtítulos.
// Resultado en public/manual/videos: {id}.mp4, {id}.vtt (subtítulos), {id}.jpg (portada) e indice.json (título,
// descripción y duración de cada video, que lee el centro de ayuda).
import { spawnSync } from 'node:child_process';
import { existsSync, mkdirSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { join, resolve } from 'node:path';
import { APP, abrirNavegador, iniciarServidor, prepararDatos } from './demo.mjs';
import { grabar } from './grabador.mjs';
import { VIDEOS } from './videos.guiones.mjs';
import { comprobarVoz, frase, sinVoz, VOZ } from './voz.mjs';

const PROYECTO_VIDEO = resolve(APP, '../video');
const TRABAJO = join(PROYECTO_VIDEO, 'public/manual-trabajo');
const SALIDA = join(APP, 'public/manual/videos');
const FPS = 30;
const INTRO = 2.6;
const OUTRO = 4;

const elegidos = process.argv.slice(2);
const videos = elegidos.length ? VIDEOS.filter(v => elegidos.includes(v.id)) : VIDEOS;
const desconocidos = elegidos.filter(id => !VIDEOS.some(v => v.id === id));
if (desconocidos.length) {
    console.error(`No hay guion para: ${desconocidos.join(', ')}. Ids: ${VIDEOS.map(v => v.id).join(', ')}`);
    process.exit(1);
}
if (!existsSync(join(PROYECTO_VIDEO, 'node_modules/@remotion/cli'))) {
    console.error('Falta instalar Remotion: cd ../video; npm install');
    process.exit(1);
}

/** Corta la narración en subtítulos de una o dos líneas (frases; si una frase es larga, en sus comas). */
function cortar(texto, maximo = 80) {
    const partes = [];
    for (const oracion of texto.match(/[^.?!]+[.?!]*/g) ?? [texto]) {
        let actual = '';
        for (const trozo of oracion.trim().split(/(?<=,)\s+/)) {
            if (actual && (actual + ' ' + trozo).length > maximo) {
                partes.push(actual);
                actual = trozo;
            } else actual = actual ? `${actual} ${trozo}` : trozo;
        }
        if (actual) partes.push(actual);
    }
    return partes;
}

/**
 * Tiempos de los subtítulos de una escena. Con los tiempos de cada palabra de la voz, cada subtítulo aparece cuando se
 * dice su primera palabra; si no coinciden (o no hay voz), se reparte la duración según el largo de cada subtítulo.
 */
function sincronizar(partes, voz, escena) {
    const palabras = texto => texto.split(/\s+/).filter(t => /[\p{L}\p{N}]/u.test(t)).length;
    const cuentas = partes.map(palabras);
    let inicios;
    if (voz.palabras.length > 0 && cuentas.reduce((a, b) => a + b, 0) === voz.palabras.length) {
        let indice = 0;
        inicios = cuentas.map(cuenta => {
            const inicio = escena.inicio + Math.max(0, voz.palabras[indice].inicio - 120);
            indice += cuenta;
            return inicio;
        });
    } else {
        const total = partes.reduce((suma, p) => suma + p.length, 0);
        let desde = escena.inicio;
        inicios = partes.map(p => {
            const inicio = desde;
            desde += (voz.segundos * 1000 * p.length) / total;
            return inicio;
        });
    }
    return partes.map((texto, i) => ({
        inicio: Math.round(inicios[i]),
        fin: Math.round(i + 1 < partes.length ? inicios[i + 1] : Math.max(escena.inicio + voz.segundos * 1000, escena.fin - 150)),
        texto,
    }));
}

const tiempo = segundos => {
    const ms = Math.round(segundos * 1000);
    const h = String(Math.floor(ms / 3600000)).padStart(2, '0');
    const m = String(Math.floor(ms / 60000) % 60).padStart(2, '0');
    const s = String(Math.floor(ms / 1000) % 60).padStart(2, '0');
    return `${h}:${m}:${s}.${String(ms % 1000).padStart(3, '0')}`;
};

try {
    comprobarVoz();
} catch (error) {
    console.error(error.message);
    process.exit(1);
}
console.log(sinVoz() ? 'Voz: desactivada (MANUAL_SIN_VOZ=1). Los videos salen con subtítulos y sin voz.' : `Voz: ${VOZ} (Microsoft Edge).`);

// 1. Voz
const voces = {};
for (const video of videos) {
    voces[video.id] = [];
    for (const escena of video.escenas) voces[video.id].push(await frase(escena.texto));
}

// 2. Grabación
const referencias = prepararDatos();
const detener = await iniciarServidor();
const navegador = await abrirNavegador();
const grabaciones = {};
const fallidos = [];
try {
    for (const [n, video] of videos.entries()) {
        // Cada video parte de la base recién creada: lo que hizo el video anterior no lo afecta.
        if (n > 0) Object.assign(referencias, prepararDatos());
        const carpeta = join(TRABAJO, video.id);
        rmSync(carpeta, { recursive: true, force: true });
        mkdirSync(carpeta, { recursive: true });
        const guion = { ...video, escenas: video.escenas.map((e, n) => ({ ...e, segundos: voces[video.id][n].segundos })) };
        const url = ruta => ruta.replace(/\{(\w+)\}/g, (_, clave) => String(referencias[clave] ?? ''));
        try {
            grabaciones[video.id] = await grabar(navegador, referencias.correos[video.como], guion, url, carpeta);
            console.log(`  ✓ ${video.id}: grabado (${(grabaciones[video.id].duracion / 1000).toFixed(1)} s)`);
        } catch (error) {
            fallidos.push(video.id);
            console.error(`  ✗ ${video.id}: ${error.message.split('\n')[0]}`);
        }
    }
} finally {
    await navegador.close();
    detener();
}

// 3. Montaje
mkdirSync(SALIDA, { recursive: true });
const indiceRuta = join(SALIDA, 'indice.json');
const indice = existsSync(indiceRuta) ? JSON.parse(readFileSync(indiceRuta, 'utf8')) : {};

for (const video of videos) {
    const grabacion = grabaciones[video.id];
    if (!grabacion) continue;
    const carpeta = join(TRABAJO, video.id);
    const escenas = grabacion.escenas.map((escena, n) => {
        const voz = voces[video.id][n];
        const archivo = `voz-${n}.${voz.extension}`;
        writeFileSync(join(carpeta, archivo), voz.audio);
        return { ...escena, voz: `manual-trabajo/${video.id}/${archivo}`, subtitulos: sincronizar(cortar(video.escenas[n].texto), voz, escena) };
    });

    const props = {
        titulo: video.titulo,
        descripcion: video.descripcion,
        siguiente: video.siguiente ?? null,
        fps: FPS,
        intro: INTRO,
        outro: OUTRO,
        duracion: grabacion.duracion,
        carpeta: `manual-trabajo/${video.id}`,
        frames: grabacion.frames,
        cursor: grabacion.cursor,
        escenas,
    };
    const rutaProps = join(carpeta, 'props.json');
    writeFileSync(rutaProps, JSON.stringify(props));

    // La CLI de Remotion se corre con node directamente (sin shell): las rutas con espacios no se rompen.
    const remotion = (...argumentos) => spawnSync(process.execPath, [join(PROYECTO_VIDEO, 'node_modules/@remotion/cli/remotion-cli.js'), ...argumentos, `--props=${rutaProps}`],
        { cwd: PROYECTO_VIDEO, stdio: 'inherit' });
    const mp4 = join(SALIDA, `${video.id}.mp4`);
    if (remotion('render', 'src/manual/index.ts', 'ManualVideo', mp4, '--log=warn').status !== 0) {
        fallidos.push(video.id);
        continue;
    }
    // Portada: un momento de la primera escena con zoom (o la mitad del video).
    const conZoom = escenas.find(e => e.zoom);
    const segundoPortada = INTRO + (conZoom ? (conZoom.inicio + conZoom.fin) / 2000 : grabacion.duracion / 2000);
    remotion('still', 'src/manual/index.ts', 'ManualVideo', join(SALIDA, `${video.id}.jpg`), `--frame=${Math.round(segundoPortada * FPS)}`, '--log=warn');

    const vtt = ['WEBVTT', ''];
    for (const escena of escenas) {
        for (const sub of escena.subtitulos) {
            vtt.push(`${tiempo(INTRO + sub.inicio / 1000)} --> ${tiempo(INTRO + sub.fin / 1000)}`, sub.texto, '');
        }
    }
    writeFileSync(join(SALIDA, `${video.id}.vtt`), vtt.join('\n'));

    indice[video.id] = {
        titulo: video.titulo,
        descripcion: video.descripcion,
        tema: video.tema ?? null,
        grupo: video.grupo ?? 'despues',
        orden: VIDEOS.indexOf(video) + 1,
        segundos: Math.round(INTRO + grabacion.duracion / 1000 + OUTRO),
        con_voz: !voces[video.id].some(v => v.sinVoz),
        generado: new Date().toISOString().slice(0, 10),
    };
    writeFileSync(indiceRuta, JSON.stringify(indice, null, 4) + '\n');
    rmSync(carpeta, { recursive: true, force: true });
    console.log(`  ✓ ${video.id}: public/manual/videos/${video.id}.mp4`);
}

const listos = videos.length - new Set(fallidos).size;
console.log(`\n${listos} de ${videos.length} videos en public/manual/videos.`);
if (fallidos.length) {
    console.error(`Fallaron: ${[...new Set(fallidos)].join(', ')}`);
    process.exit(1);
}
