"""Nachgebautes KIM-Clientmodul für tests/kimtext.php: POP3 zum Abrufen, SMTP zum Senden. Gibt beide Ports aus und läuft, bis die Standardeingabe schließt."""
import json
import sys
import threading
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
import test_postabruf as t  # noqa: E402

fach, post = t.Postfach({}), {}
fach.nutzer = sys.argv[1]
ports = []
for klasse, box in ((t.Pop3, fach), (t.Smtp, post)):
    server = t.Server(('127.0.0.1', 0), klasse)
    server.box, server.tls = box, None
    threading.Thread(target=server.serve_forever, daemon=True).start()
    ports.append(server.server_address[1])
print(*ports, flush=True)
for zeile in sys.stdin:     # eml <Kennung> <Datei> · da · smtp [Störung] · gesendet
    befehl, *rest = zeile.strip().split(' ', 2)
    antwort: object = sorted(fach.nachrichten)
    if befehl == 'eml':
        fach.nachrichten[rest[0]] = Path(rest[1]).read_bytes()
        antwort = True
    elif befehl == 'smtp':
        post['ablehnen'] = rest[0] if rest else ''
    elif befehl == 'gesendet':
        antwort = [post.get('zahl', 0), post.get('an', ''), post.get('nachricht', b'').decode('utf-8', 'replace')]
    print(json.dumps(antwort), flush=True)
