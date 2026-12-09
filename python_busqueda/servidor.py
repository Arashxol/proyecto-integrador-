"""Aplicación independiente. Sirve la interfaz y la API de inferencia."""

import argparse
from datetime import datetime
import html
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
import json
import os
from pathlib import Path
import re
from urllib.parse import urlsplit

if __package__:
    from .motor import catalogo, evaluar, VERSION_MOTOR
else:
    from motor import catalogo, evaluar, VERSION_MOTOR

VISTAS = Path(__file__).with_name("vistas")
PANTALLAS = re.compile(r"^(?:/|/reglas|/muestras/[0-9]+(?:/resultado)?)$")
ACTIVOS = {"/estilo.css": "text/css; charset=utf-8", "/interfaz.js": "text/javascript; charset=utf-8",
           "/alerta-resultado.js": "text/javascript; charset=utf-8"}


class DIALABExpertHandler(BaseHTTPRequestHandler):
    def responder(self, status, content, tipo):
        self.send_response(status)
        self.send_header("Content-Type", tipo)
        self.send_header("Content-Length", str(len(content)))
        self.send_header("Cache-Control", "no-store")
        self.send_header("X-Content-Type-Options", "nosniff")
        self.send_header("Referrer-Policy", "no-referrer")
        self.send_header("X-Frame-Options", "DENY")
        self.send_header("Content-Security-Policy",
                         "default-src 'self'; base-uri 'none'; frame-ancestors 'none'; "
                         f"form-action 'self'; connect-src 'self' {self.server.dialab}")
        self.end_headers()
        self.wfile.write(content)

    def json(self, status, data):
        self.responder(status, json.dumps(data, ensure_ascii=False, allow_nan=False).encode(), "application/json; charset=utf-8")

    def do_GET(self):
        path = urlsplit(self.path).path
        if path == "/salud":
            self.json(200, {"estado": "ok", "motor": VERSION_MOTOR})
        elif PANTALLAS.fullmatch(path):
            shell = (VISTAS / "index.html").read_text(encoding="utf-8")
            if path == "/reglas":
                vista = "reglas"
            elif path.endswith("/resultado"):
                vista = "resultado"
            else:
                vista = "detalle" if path != "/" else "cola"
            self.responder(200, shell.replace("%%DIALAB%%", html.escape(self.server.dialab)).replace("%%VISTA%%", vista).encode(),
                           "text/html; charset=utf-8")
        elif path in ACTIVOS:
            archivo = VISTAS / path[1:] if path != "/alerta-resultado.js" else VISTAS.parent.parent / "public" / "js" / "alerta-resultado.js"
            self.responder(200, archivo.read_bytes(), ACTIVOS[path])
        else:
            self.json(404, {"mensaje": "Ruta no encontrada."})

    def do_POST(self):
        path = urlsplit(self.path).path
        if path not in ("/motor/v1/evaluar", "/motor/v1/reglas"):
            self.json(404, {"mensaje": "Ruta no encontrada."})
            return
        if self.headers.get_content_type() != "application/json":
            self.json(415, {"mensaje": "Se requiere application/json."})
            return
        try:
            size = int(self.headers.get("Content-Length", "0"))
            if not 0 < size <= 512_000:
                self.json(413, {"mensaje": "Tamaño de solicitud inválido."})
                return
            data = json.loads(self.rfile.read(size))
            parametros = data["parametros"]
            if not isinstance(parametros, dict):
                raise ValueError("Los parámetros deben ser un objeto.")
            if path.endswith("/reglas"):
                respuesta = {"reglas": catalogo(parametros), "motor": VERSION_MOTOR}
            else:
                respuesta = evaluar(data["entrada"], parametros, datetime.fromisoformat(data["ahora"]))
            self.json(200, respuesta)
        except (ValueError, TypeError, KeyError, AttributeError, OverflowError):
            self.json(422, {"mensaje": "Los hechos o parámetros de inferencia no son válidos."})

    def log_message(self, _format, *args):
        # Evita escribir encabezados de sesión, datos clínicos o cuerpos de solicitudes.
        pass


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--host", default="127.0.0.1", choices=["127.0.0.1", "::1", "localhost"])
    parser.add_argument("--port", type=int, default=8092)
    parser.add_argument("--dialab", default=os.environ.get("DIALAB_URL", "http://127.0.0.1:8000"))
    args = parser.parse_args()
    dialab = urlsplit(args.dialab)
    if (dialab.scheme not in ("http", "https") or not dialab.hostname or dialab.username
            or not re.fullmatch(r"[a-zA-Z0-9.\-:\[\]]+", dialab.netloc)
            or dialab.path not in ("", "/") or dialab.query or dialab.fragment):
        parser.error("--dialab debe indicar el origen HTTP(S) de DIALAB.")
    if args.host == "::1":
        import socket

        class ServidorIPv6(ThreadingHTTPServer):
            address_family = socket.AF_INET6

        clase = ServidorIPv6
    else:
        clase = ThreadingHTTPServer
    with clase((args.host, args.port), DIALABExpertHandler) as servidor:
        servidor.dialab = args.dialab.rstrip("/")
        host = f"[{args.host}]" if ":" in args.host else args.host
        print(f"http://{host}:{servidor.server_port}", flush=True)
        servidor.serve_forever()


if __name__ == "__main__":
    main()
