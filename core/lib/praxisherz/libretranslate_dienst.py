"""Praxisherz: LibreTranslate nur für diesen Rechner (praxisherz-libretranslate.service, läuft mit dem Python der eigenen Umgebung).

Hört nur auf 127.0.0.1 und beantwortet nur Anfragen mit dem Schlüssel in der Kopfzeile X-Praxisherz-Schluessel (Module bekommen ihn über die
Verbindung „uebersetzung_lokal“). Ohne Weboberfläche, ohne Datei-Übersetzung, Modelle werden beim Start nicht nachgeladen (kein Netz nötig).
Texte werden weder gespeichert noch protokolliert.
"""
from __future__ import annotations

import hmac
import os
import sys
from pathlib import Path


def schluessel_lesen() -> str:
    """Schlüssel aus den systemd-Zugangsdaten (LoadCredential=schluessel:…)."""
    ordner = os.environ.get('CREDENTIALS_DIRECTORY', '')
    datei = Path(ordner) / 'schluessel' if ordner else Path(os.environ.get('LT_SCHLUESSEL_DATEI', '/etc/praxisherz/libretranslate.key'))
    s = datei.read_text(encoding='utf-8').strip()
    if len(s) < 32:
        raise SystemExit('Schlüssel fehlt oder ist zu kurz.')
    return s


def geschuetzt(app, schluessel: str):
    """WSGI-Hülle: ohne passenden Schlüssel 403, sonst weiter an LibreTranslate."""
    erwartet = schluessel.encode()

    def huelle(environ, start_response):
        gesendet = environ.get('HTTP_X_PRAXISHERZ_SCHLUESSEL', '').encode()
        if not gesendet or not hmac.compare_digest(gesendet, erwartet):
            start_response('403 Forbidden', [('Content-Type', 'application/json'), ('Cache-Control', 'no-store')])
            return [b'{"error":"Schluessel fehlt oder stimmt nicht."}']
        return app(environ, start_response)
    return huelle


def argumente(sprachen: str, port: int) -> list[str]:
    return ['libretranslate', '--host', '127.0.0.1', '--port', str(port), '--load-only', sprachen, '--disable-web-ui', '--disable-files-translation',
            '--char-limit', '20000', '--batch-limit', '100', '--threads', '2']


def main() -> None:
    sprachen = os.environ.get('LT_SPRACHEN', 'de,en')
    port = int(os.environ.get('LT_PORT', '5005'))
    schluessel = schluessel_lesen()
    sys.argv = argumente(sprachen, port)
    from libretranslate.app import create_app
    from libretranslate.main import get_args
    from waitress import serve
    app = create_app(get_args())
    serve(geschuetzt(app, schluessel), host='127.0.0.1', port=port, threads=2, ident='praxisherz')


if __name__ == '__main__':
    main()
