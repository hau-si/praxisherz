#!/usr/bin/env python3
"""Dauerdienst der Signatur: startet für jeden Vorgang „am Pad“ einen Arbeitsprozess (padauftrag.py), je Pad höchstens einen.

Die Pad-Bibliothek kann je Prozess nur ein Pad öffnen, deshalb ein Prozess je Pad. Läuft als ph-signatur (systemd)."""
from __future__ import annotations

import json
import os
import signal
import subprocess
import sys
import time

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import padauftrag  # noqa: E402
import padnachweis  # noqa: E402

TAKT = 2.0
LAUFEND: dict[int, tuple[subprocess.Popen, int]] = {}  # pad_id -> (Prozess, Vorgang)
STOP = False
PDF_FEHLER: set[int] = set()
ABLAGE = {'proc': None, 'zuletzt': 0.0}
# Austauschordner mit dem Modul Fragebogen: pads.json (Namen der Pads) und Aufträge pad-qr/<kennung>.json (QR-Code am Pad zeigen).
FRAGEBOGEN = os.environ.get('PRAXISHERZ_AUSTAUSCH_FRAGEBOGEN', '/var/spool/praxisherz/austausch/fragebogen_signatur')
PADS_GEMELDET = {'inhalt': None, 'zeit': 0.0}
# Übergaben an die Kasse (Datei mit verschlüsseltem T2med-Zugang, src/Uebergabe.php): nicht eingelöste nach kurzer Frist entfernen.
KASSE = os.environ.get('PRAXISHERZ_AUSTAUSCH', '/var/spool/praxisherz/austausch/kasse_signatur')
UEBERGABE_GUELTIG = 120  # Sekunden, gleich Uebergabe::GUELTIG
UEBERGABE = {'zuletzt': 0.0}
# Datenschutz-Unterschriften: Gültigkeit und Widerrufe mit dem Fragebogen abgleichen (PHP: lib/haken.php datenschutz, src/Datenschutz.php).
DATENSCHUTZ = {'proc': None, 'zuletzt': -60.0, 'stand': None}
DATENSCHUTZ_TAKT = 60.0  # Sekunden Abstand, wenn die eigene Datei danach immer noch fehlt
ABLAGE_TAKT = 10.0  # Sekunden zwischen zwei Ablage-Läufen (PHP: lib/haken.php ablage)  # Vorgänge, deren PDF sich nicht erzeugen ließ (nicht bei jedem Durchlauf erneut versuchen)


def halt(*_):
    global STOP
    STOP = True


def beim_start(c) -> None:
    """Nach einem Neustart läuft kein Arbeitsprozess mehr: Vorgänge „am Pad“ gehen auf „wartet“ zurück."""
    n = c.execute("UPDATE vorgaenge SET status='wartet', meldung='Dienst wurde neu gestartet. Bitte erneut am Pad zeigen.' WHERE status='am_pad'").rowcount
    c.commit()
    if n:
        padauftrag.log(f'{n} Vorgang/Vorgänge zurückgesetzt.')
    padauftrag.vorschau_leeren(padauftrag.DATEN)
    if n := padnachweis.reste_weg(os.path.join(padauftrag.DATEN, 'unterschriften')):
        padauftrag.log(f'{n}-mal lesbare Stiftdaten entfernt; sie liegen verschlüsselt im PDF.')


def pdf_nachholen(c, ordner: str | None = None) -> int:
    """Unterschriebene Vorgänge ohne PDF (z. B. vor dieser Version unterschrieben): PDF erzeugen. Je Durchlauf höchstens einer."""
    ordner = ordner or os.path.join(padauftrag.DATEN, 'unterschriften')
    for r in c.execute("SELECT id FROM vorgaenge WHERE status IN ('unterschrieben','uebertragen') ORDER BY id DESC").fetchall():
        vid = int(r['id'])
        if vid in PDF_FEHLER or os.path.exists(os.path.join(ordner, f'{vid}.pdf')) or not os.path.isfile(os.path.join(ordner, f'{vid}.png')):
            continue
        if not padauftrag.pdf_erzeugen(c, vid, ordner):
            PDF_FEHLER.add(vid)
        return 1
    return 0


def ablage_offen(c) -> bool:
    """Unterschriebene Vorgänge, deren PDF noch in T2med abgelegt werden muss (direkt oder über die Kasse)."""
    try:
        if c.execute("SELECT COUNT(*) FROM vorgaenge WHERE status='bestaetigt' OR (status='unterschrieben' AND ablage IN ('','an_kasse'))").fetchone()[0] > 0:
            return True
    except Exception:  # noqa: BLE001 - Spalte fehlt, solange die Datenbank noch nicht auf Schema 8 ist
        return False
    try:
        # Druck nach der Unterschrift (Schema 21): derselbe Lauf druckt das unterschriebene PDF einmal.
        return c.execute("SELECT COUNT(*) FROM vorgaenge WHERE druck_nachher=1 AND gedruckt_nach=0 AND status IN ('unterschrieben','uebertragen')").fetchone()[0] > 0
    except Exception:  # noqa: BLE001 - Spalte fehlt, solange die Datenbank noch nicht auf Schema 8 ist
        return False


def uebergaben_aufraeumen(ordner=None, jetzt=None, takt=30.0) -> int:
    """Löscht abgelaufene Übergaben an die Kasse (auch wenn niemand die Seiten der Signatur öffnet). Höchstens alle `takt` Sekunden."""
    if time.monotonic() - UEBERGABE['zuletzt'] < takt:
        return 0
    UEBERGABE['zuletzt'] = time.monotonic()
    ordner = ordner or os.path.join(KASSE, 'uebergabe-kasse')
    jetzt = time.time() if jetzt is None else jetzt
    n = 0
    try:
        namen = os.listdir(ordner)
    except OSError:
        return 0
    for name in namen:
        if not (name.endswith('.json') or (name.startswith('.') and name.endswith('.tmp'))):
            continue
        pfad = os.path.join(ordner, name)
        try:
            st = os.lstat(pfad)
            if not os.path.isfile(pfad) or os.path.islink(pfad):
                continue
            if st.st_mtime < jetzt - UEBERGABE_GUELTIG or st.st_mtime > jetzt + UEBERGABE_GUELTIG:
                os.unlink(pfad)
                n += 1
        except OSError:
            continue
    return n


def ablage_anstossen(c, jetzt=time.monotonic, starten=None) -> bool:
    """Startet den Ablage-Lauf (PHP, braucht T2med-Zugang und Verschlüsselung von Praxisherz) höchstens alle ABLAGE_TAKT Sekunden, nie doppelt."""
    proc = ABLAGE['proc']
    if proc is not None and proc.poll() is None:
        return False
    ABLAGE['proc'] = None
    if jetzt() - ABLAGE['zuletzt'] < ABLAGE_TAKT or not ablage_offen(c):
        return False
    ABLAGE['zuletzt'] = jetzt()
    starten = starten or (lambda: subprocess.Popen(['/usr/bin/php', os.path.join(os.path.dirname(os.path.abspath(__file__)), 'haken.php'), 'ablage']))
    ABLAGE['proc'] = starten()
    return True


def datenschutz_abgleichen(jetzt=time.monotonic, starten=None) -> bool:
    """Startet den Abgleich, wenn die eigene Datei im Austauschordner fehlt oder der Fragebogen seine geändert hat; nie doppelt."""
    proc = DATENSCHUTZ['proc']
    if not os.path.isdir(FRAGEBOGEN) or (proc is not None and proc.poll() is None):
        return False
    DATENSCHUTZ['proc'] = None
    try:
        stand = os.stat(os.path.join(FRAGEBOGEN, 'datenschutz-fragebogen.json')).st_mtime_ns
    except FileNotFoundError:
        stand = None
    fehlt = not os.path.isfile(os.path.join(FRAGEBOGEN, 'datenschutz-signatur.json'))
    if not (stand is not None and stand != DATENSCHUTZ['stand']) and not (fehlt and jetzt() - DATENSCHUTZ['zuletzt'] >= DATENSCHUTZ_TAKT):
        return False
    DATENSCHUTZ.update(zuletzt=jetzt(), stand=stand)
    starten = starten or (lambda: subprocess.Popen(['/usr/bin/php', os.path.join(os.path.dirname(os.path.abspath(__file__)), 'haken.php'), 'datenschutz'],
                                                   env={**os.environ, 'PRAXISHERZ_SIGNATUR_AUSTAUSCH_FRAGEBOGEN': FRAGEBOGEN}))
    DATENSCHUTZ['proc'] = starten()
    return True


def einmal(c, starten=None) -> None:
    """Ein Durchlauf: beendete Prozesse abräumen, für freie Pads den ältesten Vorgang „am Pad“ starten."""
    starten = starten or (lambda vid: subprocess.Popen([sys.executable, os.path.join(os.path.dirname(os.path.abspath(__file__)), 'padauftrag.py'), str(vid)]))
    for pad_id, (proc, vid) in list(LAUFEND.items()):
        if proc.poll() is None:
            continue
        del LAUFEND[pad_id]
        padauftrag.Vorschau(padauftrag.DATEN, vid).weg()      # nach einem Absturz läge sie sonst noch da
        # Endete der Prozess, ohne den Vorgang abzuschließen (Absturz), darf er nicht „am Pad“ hängen bleiben.
        if padauftrag.status_setzen(c, vid, 'fehler', 'Der Pad-Prozess ist unerwartet beendet worden.'):
            padauftrag.log(f'Vorgang {vid}: Prozess beendet (Code {proc.returncode}) ohne Ergebnis.')
    rows = c.execute("SELECT v.id, v.pad_id FROM vorgaenge v JOIN pads p ON p.id=v.pad_id WHERE v.status='am_pad' AND p.aktiv=1 ORDER BY v.erstellt, v.id").fetchall()
    for r in rows:
        if r['pad_id'] in LAUFEND:
            continue
        LAUFEND[r['pad_id']] = (starten(r['id']), r['id'])
        padauftrag.log(f"Vorgang {r['id']}: Pad {r['pad_id']} wird bedient.")
    try:
        pads_melden(c)
        qr_einsammeln(c)
        datenschutz_abgleichen()
    except OSError as exc:
        padauftrag.log(f'Austausch mit Fragebogen: {exc}')
    pdf_nachholen(c)
    try:
        ablage_anstossen(c)
    except OSError as exc:
        padauftrag.log(f'Ablage nicht gestartet: {exc}')


def pads_melden(c, jetzt=time.time) -> bool:
    """Namen der eingerichteten Pads für das Modul Fragebogen (nur, wenn der Austauschordner existiert); höchstens alle 10 Minuten neu."""
    if not os.path.isdir(FRAGEBOGEN):
        return False
    namen = [r['name'] for r in c.execute('SELECT name FROM pads WHERE aktiv=1 ORDER BY id').fetchall()]
    if namen == PADS_GEMELDET['inhalt'] and jetzt() - PADS_GEMELDET['zeit'] < 600:
        return False
    ziel = os.path.join(FRAGEBOGEN, 'pads.json')
    tmp = os.path.join(FRAGEBOGEN, '.pads.json.neu')
    with open(os.open(tmp, os.O_WRONLY | os.O_CREAT | os.O_TRUNC | os.O_NOFOLLOW, 0o660), 'w', encoding='utf-8') as f:
        json.dump({'pads': namen, 'zeit': int(jetzt())}, f, ensure_ascii=False)
    os.chmod(tmp, 0o660)
    os.replace(tmp, ziel)
    PADS_GEMELDET.update(inhalt=namen, zeit=jetzt())
    return True


def qr_einsammeln(c, starten=None, jetzt=time.time) -> int | None:
    """Ältesten Auftrag „QR-Code am Pad“ auf dem ersten freien Pad zeigen (padqr.py). Abgelaufene Aufträge fallen weg."""
    ordner = os.path.join(FRAGEBOGEN, 'pad-qr')
    if not os.path.isdir(ordner):
        return None
    dateien = sorted((e for e in os.scandir(ordner) if e.is_file(follow_symlinks=False) and e.name.endswith('.json') and len(e.name) == 21),
                     key=lambda e: e.stat().st_mtime)
    for e in dateien:
        if jetzt() - e.stat().st_mtime > 300:
            os.unlink(e.path)
            padauftrag.log('QR-Code für das Pad verworfen: kein Pad wurde rechtzeitig frei.')
    for e in os.scandir(ordner):      # Marken „Vom Pad nehmen“ ohne laufende Anzeige aufräumen
        if e.name.endswith('.weg') and e.is_file(follow_symlinks=False) and jetzt() - e.stat().st_mtime > 600:
            os.unlink(e.path)
    dateien = [e for e in dateien if os.path.exists(e.path)]
    if not dateien:
        return None
    belegt = {r['pad_id'] for r in c.execute("SELECT pad_id FROM vorgaenge WHERE status='am_pad'").fetchall()}
    frei = [r['id'] for r in c.execute('SELECT id FROM pads WHERE aktiv=1 ORDER BY id').fetchall() if r['id'] not in LAUFEND and r['id'] not in belegt]
    if not frei:
        return None
    pad_id = frei[0]
    laeuft = dateien[0].path[:-5] + '.laeuft'
    os.replace(dateien[0].path, laeuft)
    starten = starten or (lambda pid, pfad: subprocess.Popen([sys.executable, os.path.join(os.path.dirname(os.path.abspath(__file__)), 'padqr.py'), str(pid), pfad]))
    LAUFEND[pad_id] = (starten(pad_id, laeuft), 0)
    padauftrag.log(f'QR-Code eines Fragebogens: Pad {pad_id}.')
    return pad_id


def main() -> int:
    signal.signal(signal.SIGTERM, halt)
    signal.signal(signal.SIGINT, halt)
    os.makedirs(padauftrag.DATEN, exist_ok=True)
    c = padauftrag.db_oeffnen(padauftrag.DATEN)
    beim_start(c)
    padauftrag.log('Pad-Dienst gestartet.')
    while not STOP:
        try:
            einmal(c)
            uebergaben_aufraeumen()
        except Exception as exc:  # noqa: BLE001 - der Dienst darf wegen eines Fehlers nicht enden
            padauftrag.log(f'Fehler im Durchlauf: {exc}')
        time.sleep(TAKT)
    for proc, _ in LAUFEND.values():
        proc.terminate()
    return 0


if __name__ == '__main__':
    sys.exit(main())
