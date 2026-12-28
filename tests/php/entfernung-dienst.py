"""Startet den Dienst praxisherz-entfernung gegen einen nachgestellten Server auf 127.0.0.1: entfernung-dienst.py <ordner> <antworten.json> <log>"""
import http.client
import json
import sys
import threading
from http.server import BaseHTTPRequestHandler, HTTPServer
from pathlib import Path
from urllib.parse import parse_qs, urlsplit

sys.path.insert(0, str(Path(__file__).resolve().parents[2] / 'core' / 'lib'))
from praxisherz import entfernung  # noqa: E402

ordner, antworten, log = Path(sys.argv[1]), json.loads(Path(sys.argv[2]).read_text(encoding='utf-8')), Path(sys.argv[3])
antworten = antworten or {}


class Nachbau(BaseHTTPRequestHandler):
    def do_GET(self):
        with log.open('a', encoding='utf-8') as f:
            f.write(json.dumps({'pfad': self.path, 'kopf': dict(self.headers)}) + '\n')
        q = parse_qs(urlsplit(self.path).query).get('q', [''])[0]
        roh = antworten.get('roh') or json.dumps({'type': 'FeatureCollection', 'features': antworten.get(q, [])})
        self.send_response(antworten.get('status', 200))
        if 'ziel' in antworten:
            self.send_header('Location', antworten['ziel'])
        self.end_headers()
        try:
            self.wfile.write(roh.encode())
        except OSError:
            pass

    def log_message(self, *a):
        pass


server = HTTPServer(('127.0.0.1', 0), Nachbau)
threading.Thread(target=server.serve_forever, daemon=True).start()
entfernung.verbindung = lambda: http.client.HTTPConnection('127.0.0.1', server.server_port, timeout=5)
print(entfernung.lauf(ordner, schlafen=lambda s: None))
server.shutdown()
