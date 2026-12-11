#!/usr/bin/env python3
"""QR-Code eines Fragebogens am Pad zeigen (Auftrag des Moduls Fragebogen über den Austauschordner fragebogen_signatur).

Aufruf (vom Pad-Dienst): python3 padqr.py <Pad-Nummer> <Auftragsdatei>
Der Dienst hat die Datei schon nach *.laeuft umbenannt; dieser Prozess löscht sie am Ende. Die Anzeige endet mit „Fertig“ am Pad,
nach ZEIGEN Sekunden oder wenn ein Vorgang der Signatur für dieses Pad wartet (der hat Vorrang)."""
from __future__ import annotations

import json
import os
import re
import sys
import time

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import padauftrag  # noqa: E402
import padseiten  # noqa: E402

ZEIGEN = 180  # Sekunden
HOST = re.compile(r'^[A-Za-z0-9.-]{1,253}$')


class Fehler(Exception):
    pass


def lesen(pfad: str, jetzt: float | None = None) -> dict:
    """Auftrag prüfen: nur das erwartete Format, quadratische QR-Matrix aus 0/1, kurze Texte."""
    try:
        with open(pfad, encoding='utf-8') as f:
            roh = f.read(200000)
        a = json.loads(roh)
    except (OSError, ValueError) as exc:
        raise Fehler(f'Auftrag unlesbar: {exc}') from None
    if not isinstance(a, dict) or a.get('format') != 'praxisherz-pad-qr' or a.get('version') != 1:
        raise Fehler('Auftrag hat ein unbekanntes Format.')
    if int(a.get('bis') or 0) < (jetzt if jetzt is not None else time.time()):
        raise Fehler('Auftrag ist abgelaufen.')
    qr = a.get('qr')
    if not isinstance(qr, list) or not 21 <= len(qr) <= 177 or any(not isinstance(z, str) or len(z) != len(qr) or set(z) - {'0', '1'} for z in qr):
        raise Fehler('QR-Code im Auftrag ist ungültig.')
    host = str(a.get('host') or '')
    return {'titel': str(a.get('titel') or 'Fragebogen')[:80], 'praxis': str(a.get('praxis') or '')[:80], 'qr': qr, 'host': host if HOST.match(host) else ''}


def weg_marke(pfad: str) -> str:
    """<kennung>.weg neben <kennung>.laeuft: „Vom Pad nehmen“ im Fragebogen."""
    return pfad[:-len('.laeuft')] + '.weg' if pfad.endswith('.laeuft') else ''


def vorrang(c, pad_id: int) -> bool:
    """Wartet ein Vorgang der Signatur auf dieses Pad?"""
    return c.execute("SELECT COUNT(*) FROM vorgaenge WHERE status='am_pad' AND pad_id=?", (pad_id,)).fetchone()[0] > 0


def ablauf(c, pad_id: int, auftrag: dict, geraet, jetzt=time.time, zeigen: int = ZEIGEN, weg: str = '') -> str:
    """Seite zeigen und warten. Liefert fertig | zeit | vorrang | weggenommen | getrennt. $weg: Marke „Vom Pad nehmen“ aus dem Fragebogen."""
    s = padseiten.qrseite(auftrag['titel'], auftrag['praxis'], auftrag['qr'], auftrag['host'])
    geraet.zeige(s['bild'])
    ids = geraet.knoepfe(s['knoepfe'])
    namen = {ids[n]: n for n in ids}
    start = jetzt()
    try:
        while True:
            if jetzt() - start > zeigen:
                return 'zeit'
            if vorrang(c, pad_id):
                return 'vorrang'
            if weg and os.path.exists(weg):
                return 'weggenommen'
            ev = geraet.ereignis(1.0)
            if ev is None:
                continue
            art, wert = ev
            if art == padauftrag.EV_DISCONNECT:
                return 'getrennt'
            if art == padauftrag.EV_HOTSPOT and namen.get(wert) == 'Fertig':
                return 'fertig'
    finally:
        geraet.raeumen()


def main(argv: list[str]) -> int:
    if len(argv) != 2 or not argv[0].isdigit():
        print(__doc__)
        return 2
    pad_id, pfad = int(argv[0]), argv[1]
    import padtest
    ordner = os.path.join(padauftrag.DATEN, 'signotec')
    if ordner not in os.environ.get('LD_LIBRARY_PATH', '').split(':'):
        try:
            padtest.tiff_verweis(ordner)
        except OSError as exc:
            padauftrag.log(f'Hinweis: libtiff.so.5 nicht anlegbar ({exc})')
        os.environ['LD_LIBRARY_PATH'] = ordner + ':' + os.environ.get('LD_LIBRARY_PATH', '')
        os.execv(sys.executable, [sys.executable, os.path.abspath(__file__), *argv])
    os.chdir(ordner)
    geraet = None
    try:
        auftrag = lesen(pfad)
        c = padauftrag.db_oeffnen(padauftrag.DATEN)
        pad = c.execute('SELECT * FROM pads WHERE id=? AND aktiv=1', (pad_id,)).fetchone()
        if not pad:
            raise Fehler('Pad nicht (mehr) eingerichtet.')
        geraet = padauftrag.PadGeraet(ordner, pad['adresse'], int(pad['port']), os.path.join(padauftrag.DATEN, 'tmp-pad'))
        padauftrag.log(f'QR-Code eines Fragebogens am Pad {pad_id}: {ablauf(c, pad_id, auftrag, geraet, weg=weg_marke(pfad))}')
        return 0
    except Exception as exc:  # noqa: BLE001 - jeder Fehler nur ins Protokoll; der Auftrag ist danach erledigt
        padauftrag.log(f'QR-Code am Pad {pad_id}: FEHLER {exc}')
        return 1
    finally:
        if geraet:
            geraet.schliessen()
        for p in (pfad, weg_marke(pfad)):
            try:
                os.unlink(p)
            except OSError:
                pass


if __name__ == '__main__':
    sys.exit(main(sys.argv[1:]))
