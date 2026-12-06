"""Voz de los videos del manual con las voces de Microsoft Edge («Leer en voz alta»), mediante el paquete edge-tts.

Decisión del propietario (05/12/2026): se usa esta vía, gratuita y sin cuenta, aunque no es un servicio oficial de
Microsoft y puede dejar de funcionar; si pasa, solo hay que cambiar este archivo (los audios ya generados quedan en la
caché). Se conecta solo por IPv4: en la red del propietario la conexión IPv6 a ese servicio se corta.

Uso (lo llama voz.mjs): recibe por la entrada estándar {"texto", "voz", "velocidad", "salida"}, escribe el MP3 en
«salida» y devuelve por la salida estándar {"palabras": [{"texto", "inicio", "fin"}]} con los tiempos en ms.
"""

import asyncio
import json
import socket
import sys

import aiohttp
import edge_tts


async def sintetizar(pedido: dict) -> dict:
    conector = aiohttp.TCPConnector(family=socket.AF_INET)
    comunicar = edge_tts.Communicate(
        pedido["texto"], pedido["voz"], rate=pedido["velocidad"], boundary="WordBoundary", connector=conector,
    )
    palabras = []
    with open(pedido["salida"], "wb") as audio:
        async for parte in comunicar.stream():
            if parte["type"] == "audio":
                audio.write(parte["data"])
            elif parte["type"] == "WordBoundary":
                inicio = parte["offset"] / 10_000
                palabras.append({"texto": parte["text"], "inicio": round(inicio), "fin": round(inicio + parte["duration"] / 10_000)})
    return {"palabras": palabras}


def main() -> None:
    pedido = json.loads(sys.stdin.buffer.read().decode("utf-8"))
    for intento in range(4):
        try:
            resultado = asyncio.run(sintetizar(pedido))
            break
        except Exception as error:  # noqa: BLE001 - se reintenta cualquier fallo de red
            if intento == 3:
                print(f"No se pudo generar la voz: {error}", file=sys.stderr)
                sys.exit(1)
    sys.stdout.buffer.write(json.dumps(resultado, ensure_ascii=False).encode("utf-8"))


if __name__ == "__main__":
    main()
