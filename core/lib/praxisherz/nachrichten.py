"""Nachrichten-Ausgang der Basis: SMS und E-Mail für Module, ohne dass ein Modul die Zugangsdaten kennt.

Läuft als Dienstbenutzer ph-nachrichten (praxisherz-nachrichten.service, alle 20 Sekunden über praxisherz-nachrichten.timer).
Die Zugänge (SMS über seven.io oder ein eigenes Gerät – sms_geraet.py –, E-Mail über SMTP oder Gmail) bekommt nur er: /etc/praxisherz/verbindungen/nachrichten.json
(root:ph-nachrichten, 0640), dazu die Liste der Module, die die Verbindung „nachrichten“ angemeldet haben.

Ein Modul legt in seinen Ausgang /var/spool/praxisherz/nachrichten/<modul>/ (Besitzer ph-<modul>, Gruppe ph-nachrichten, 2770):
  <auftrag>.json   {"art": "sms", "an": "+491701234567", "text": "…"}
                   {"art": "mail", "an": ["a@example.org"], "betreff": "…", "text": "…"}
                   {"art": "mail", …, "anhang": {"name": "Befund.zip", "typ": "application/zip"}}  (seit core_api 10)
  <auftrag>.anhang  Inhalt des Anhangs (nur mit „anhang“ im Auftrag; PDF oder ZIP, höchstens MAX_ANHANG). Das Modul legt ihn vor der
                   .json ab; der Dienst löscht ihn zusammen mit dem Auftrag. Anhänge sind Dokumente für Patienten: verschlüsselt (ZIP oder PDF
                   mit Passwort) verschickt sie das Modul selbst.
Der Dienst verschickt, löscht den Auftrag und schreibt <auftrag>.ergebnis ({"stand": "gesendet"|"fehler", "meldung", "zeit"}, 0644).
Fehlschläge beim Versand werden 30 Minuten lang erneut versucht. Je Modul höchstens GRENZE Nachrichten je Stunde und Art.
Ob der Versand je Art gerade funktioniert, steht in STATE/stand.json (0644, ohne Empfänger und Inhalte): Die Basis zeigt einen
Fehlschlag (z. B. abgelaufene Google-Anmeldung) sofort rot unter Einrichtung → Verbindungen und im Einrichtungs-Überblick.
Ins Protokoll kommen nie Empfänger oder Inhalte, nur Modul, Art und Ergebnis.
Der Recall der Basis (Praxis → Recall) legt seine Nachrichten genauso ab, im Ordner „recall“; wie schnell, bestimmt er selbst (Recall.php).
Wie viele E-Mails heute hinausgingen, steht in STATE/tag.json (0644, nur die Zahl).
Monatsgrenzen (grenzen.py): SMS der Module zählt dieser Dienst je Monat in STATE/monat.json (0644, nur Zahlen) und sperrt an der Grenze;
die Warn-E-Mails für SMS und KI-Anfragen (Zahl aus dem Stand des KI-Dienstes) schickt er auch, je Monat und Stufe einmal.
"""
from __future__ import annotations

import json
import os
import re
import time
from pathlib import Path

from . import dateien, grenzen, sms_geraet
from . import verbindungen

E = os.environ.get
CONFIG = Path(E('PRAXISHERZ_NACHRICHTEN_KONFIG', '/etc/praxisherz/verbindungen/nachrichten.json'))
SPOOL = Path(E('PRAXISHERZ_NACHRICHTEN_SPOOL', '/var/spool/praxisherz/nachrichten'))
STATE = Path(E('PRAXISHERZ_NACHRICHTEN_STATE', '/var/lib/praxisherz/nachrichten'))
KI_MONAT = Path(E('PRAXISHERZ_KI_STATE', '/var/lib/praxisherz/ki')) / 'monat.json'
WARN_PAUSE = 600                        # gescheiterte Warn-E-Mail frühestens so viel später erneut
JOB = re.compile(r'^[A-Za-z0-9_-]{8,64}$')
MID = re.compile(r'^[a-z][a-z0-9-]{1,30}$')
GRENZE = {'sms': 60, 'mail': 120}       # je Modul und Stunde
WIEDERHOLEN = 30 * 60                   # so lange werden Fehlschläge erneut versucht
BREMSE_MAX = 4 * 3600                   # so lange wartet eine SMS auf die Bremse des eigenen Geräts, danach meldet sie sich als Fehler
GERAET_ZEIT = 90                        # so viele Sekunden je Lauf für SMS über das eigene Gerät; die übrigen gehen im nächsten Lauf hinaus
ERGEBNIS_TAGE = 7
MAX_AUFTRAG = 64 * 1024
MAX_ANHANG = 8 * 1024 * 1024            # Gmail nimmt über die Schnittstelle nicht beliebig große Nachrichten an
ANHANG_TYPEN = {'application/pdf': '.pdf', 'application/zip': '.zip'}
ANHANG_NAME = re.compile(r'^[A-Za-z0-9ÄÖÜäöüß][A-Za-z0-9ÄÖÜäöüß ._-]{0,79}$')
SMS_TEXT = 320                          # wie send_sms der Basis (zwei SMS-Teile)
MAIL_TEXT = 20000
# Aus Fehlermeldungen für die Stand-Datei entfernen: E-Mail-Adressen und Telefonnummern (Empfänger stehen sonst womöglich darin).
ADRESSE = re.compile(r'[^\s<>()"\']+@[^\s<>()"\']+|\+?\d[\d /-]{6,}\d')


class Fehler(Exception):
    pass


class Gebremst(Fehler):
    """Höchstzahl des eigenen SMS-Geräts erreicht: wartet, ohne als Störung zu gelten."""


WARTEN_MAX = 120         # Sekunden, die ein Auftrag mit „ab“ höchstens zurückgehalten wird


def log(text: str) -> None:
    print(f'nachrichten: {text}', flush=True)


def zu_frueh(job: dict, now: float) -> bool:
    """Auftrag mit „ab“ (Unixzeit, höchstens WARTEN_MAX in der Zukunft): erst ab dann verschicken."""
    ab = job.get('ab') if isinstance(job, dict) else None
    return isinstance(ab, int) and not isinstance(ab, bool) and now < ab <= now + WARTEN_MAX


def zu_spaet(job: dict, now: float) -> bool:
    """Auftrag mit „bis“ (Unixzeit): danach nicht mehr verschicken, der Inhalt stimmte sonst nicht mehr („heute warten Sie …“)."""
    bis = job.get('bis')
    return isinstance(bis, int) and not isinstance(bis, bool) and 0 < bis <= now


def pruefen(job: dict) -> dict:
    """Auftrag prüfen und vereinheitlichen; wirft Fehler mit Meldung für das Modul."""
    if not isinstance(job, dict):
        raise Fehler('Auftrag ungültig.')
    art = job.get('art')
    text = job.get('text')
    if not isinstance(text, str) or not text.strip() or verbindungen.CONTROL.search(text.replace('\n', ' ').replace('\t', ' ')):
        raise Fehler('Text fehlt oder enthält Steuerzeichen.')
    if art == 'sms':
        an = job.get('an')
        if not isinstance(an, str) or not verbindungen.SMS_NUMBER.match(an):
            raise Fehler('Handynummer bitte im Format +491701234567.')
        if len(text) > SMS_TEXT:
            raise Fehler(f'SMS-Text höchstens {SMS_TEXT} Zeichen.')
        return {'art': 'sms', 'an': an, 'text': text}
    if art == 'mail':
        an = job.get('an')
        an = [an] if isinstance(an, str) else an
        if not isinstance(an, list) or not 1 <= len(an) <= 5 or not all(isinstance(a, str) and verbindungen.EMAIL.match(a) for a in an):
            raise Fehler('Ein bis fünf gültige E-Mail-Adressen.')
        betreff = job.get('betreff')
        if not isinstance(betreff, str) or not betreff.strip() or len(betreff) > 150 or verbindungen.CONTROL.search(betreff):
            raise Fehler('Betreff fehlt oder ist ungültig (höchstens 150 Zeichen).')
        if len(text) > MAIL_TEXT:
            raise Fehler(f'E-Mail-Text höchstens {MAIL_TEXT} Zeichen.')
        out = {'art': 'mail', 'an': an, 'betreff': betreff, 'text': text}
        von = job.get('von')
        if von not in (None, ''):
            if not isinstance(von, str) or not verbindungen.MAIL_ID.match(von):
                raise Fehler('Absenderadresse ungültig.')
            out['von'] = von
        # Antwort im selben Gesprächsfaden und Marke zum Zuordnen eines Zustellfehlers (beides freiwillig)
        for feld, muster in (('antwort_auf', verbindungen.MAIL_BEZUG), ('marke', verbindungen.MAIL_MARKE)):
            wert = job.get(feld)
            if wert not in (None, ''):
                if not isinstance(wert, str) or not muster.match(wert):
                    raise Fehler('Angabe zum Gesprächsfaden ungültig.')
                out[feld] = wert
        ab = job.get('abbestellen')          # Link zum Abbestellen (Recall): Kopfzeilen List-Unsubscribe
        if ab not in (None, ''):
            if not isinstance(ab, str) or not verbindungen.ABBESTELLEN.match(ab):
                raise Fehler('Link zum Abbestellen ungültig.')
            out['abbestellen'] = ab
        anhang = job.get('anhang')
        if anhang is not None:
            if not isinstance(anhang, dict) or anhang.get('typ') not in ANHANG_TYPEN:
                raise Fehler('Anhang nur als PDF oder ZIP.')
            name = anhang.get('name')
            if not isinstance(name, str) or not ANHANG_NAME.match(name) or '..' in name or not name.lower().endswith(ANHANG_TYPEN[anhang['typ']]):
                raise Fehler('Dateiname des Anhangs ungültig.')
            out['anhang'] = {'name': name, 'typ': anhang['typ']}
        return out
    raise Fehler('Art muss „sms“ oder „mail“ sein.')


def senden(cfg: dict, job: dict) -> None:
    try:
        if job['art'] == 'sms':
            job['weg'] = verbindungen.send_sms(cfg.get('sms'), job['an'], job['text'], kennung=job.get('kennung', ''), zettel=cfg.get('zettel'), alter=job.get('alter'))
        else:
            # Absender: vom Modul gewünscht (job.von), sonst die für das Modul eingestellte Adresse, sonst die erste Verbindung
            verbindungen.send_mail(verbindungen.mail_konto(cfg, str(job.get('von') or '')), job['an'], job['betreff'], job['text'], job.get('anhang'),
                                   {'antwort_auf': job.get('antwort_auf'), 'marke': job.get('marke'), 'abbestellen': job.get('abbestellen')})
    except verbindungen.Gebremst as e:
        raise Gebremst(str(e)) from None
    except verbindungen.Fehler as e:
        raise Fehler(str(e)) from None


def _zaehler() -> dict:
    try:
        d = json.loads((STATE / 'zaehler.json').read_text(encoding='utf-8'))
    except (OSError, ValueError):
        d = {}
    stunde = int(time.time() // 3600)
    return d if d.get('stunde') == stunde else {'stunde': stunde, 'anzahl': {}}


def tag_zaehlen(n: int, now: float) -> None:
    """Verschickte E-Mails des Tages (Empfänger, alle Module) in STATE/tag.json: Der Recall hält damit die Tagesgrenze des Anbieters ein."""
    tag = time.strftime('%Y-%m-%d', time.localtime(now))
    try:
        d = json.loads((STATE / 'tag.json').read_text(encoding='utf-8'))
    except (OSError, ValueError):
        d = {}
    bisher = int(d.get('mail') or 0) if isinstance(d, dict) and d.get('tag') == tag else 0
    _schreiben(STATE / 'tag.json', {'tag': tag, 'mail': bisher + n}, 0o644)


def _schreiben(path: Path, data: dict, mode: int) -> None:
    tmp = path.with_name('.' + path.name + '.neu')
    fd = os.open(tmp, os.O_WRONLY | os.O_CREAT | os.O_TRUNC | os.O_NOFOLLOW, mode)
    with os.fdopen(fd, 'w', encoding='utf-8') as f:
        f.write(json.dumps(data, ensure_ascii=False) + '\n')
    os.chmod(tmp, mode)
    os.replace(tmp, path)


def _ergebnis(ordner: Path, name: str, stand: str, meldung: str) -> None:
    antwort = json.dumps({'stand': stand, 'meldung': meldung[:300], 'zeit': int(time.time())}, ensure_ascii=False) + '\n'
    dateien.schreiben(ordner, f'{name}.ergebnis', antwort.encode('utf-8'), 0o644)
    (ordner / f'{name}.anhang').unlink(missing_ok=True)   # Auftrag erledigt: Anhang (Dokument eines Patienten) nicht liegen lassen


def _anhang_lesen(ordner: Path, name: str, job: dict) -> None:
    """Inhalt des Anhangs zum Auftrag lesen (in job['anhang']['daten']); prüft Art und Größe."""
    if 'anhang' not in job:
        return
    try:
        daten = dateien.lesen(ordner / f'{name}.anhang', MAX_ANHANG)
    except OSError:
        raise Fehler('Anhang fehlt.') from None
    if len(daten) > MAX_ANHANG:
        raise Fehler(f'Anhang zu groß (höchstens {MAX_ANHANG // 1024 // 1024} MB).')
    if not daten.startswith(b'%PDF-' if job['anhang']['typ'] == 'application/pdf' else b'PK\x03\x04'):
        raise Fehler('Anhang passt nicht zur angegebenen Art.')
    job['anhang']['daten'] = daten


def stand_merken(art: str, ok: bool, meldung: str = '', now: float | None = None) -> None:
    """Zustand des Versands je Art für die Basis: ok, Meldung (ohne Adressen), seit wann es scheitert, letzte Prüfung."""
    now = int(now or time.time())
    try:
        d = json.loads((STATE / 'stand.json').read_text(encoding='utf-8'))
    except (OSError, ValueError):
        d = {}
    d = d if isinstance(d, dict) else {}
    alt = d.get(art) if isinstance(d.get(art), dict) else {}
    if ok:
        neu = {'ok': True, 'meldung': '', 'seit': 0, 'zeit': now}
    else:
        neu = {'ok': False, 'meldung': ADRESSE.sub('…', meldung)[:300], 'seit': int(alt.get('seit') or now) if alt.get('ok') is False else now, 'zeit': now}
    if {k: v for k, v in alt.items() if k != 'zeit'} == {k: v for k, v in neu.items() if k != 'zeit'} and 0 <= now - int(alt.get('zeit') or 0) < 60:
        return          # nichts Neues; die Zeit bleibt auf eine Minute genau, weil die Basis das neueste Ergebnis zeigt
    d[art] = neu
    _schreiben(STATE / 'stand.json', d, 0o644)


def _lesen(path: Path) -> dict:
    raw = dateien.lesen(path, MAX_AUFTRAG)
    if len(raw) > MAX_AUFTRAG:
        raise Fehler('Auftrag zu groß.')
    try:
        return json.loads(raw.decode('utf-8'))
    except ValueError:
        raise Fehler('Auftrag ist kein gültiges JSON.') from None


def _monat(now: float) -> dict:
    try:
        d = json.loads((STATE / 'monat.json').read_text(encoding='utf-8'))
    except (OSError, ValueError):
        d = {}
    m = grenzen.monat(now)
    if not isinstance(d, dict) or d.get('monat') != m:
        return {'monat': m, 'sms': 0, 'gewarnt': {}, 'versuch': 0}
    d['gewarnt'] = d.get('gewarnt') if isinstance(d.get('gewarnt'), dict) else {}
    return d


def ki_anzahl(now: float) -> int:
    """KI-Anfragen dieses Monats laut KI-Dienst (0, wenn unbekannt oder aus einem anderen Monat)."""
    try:
        d = json.loads(KI_MONAT.read_text(encoding='utf-8'))
    except (OSError, ValueError):
        return 0
    return int(d.get('anzahl') or 0) if isinstance(d, dict) and d.get('monat') == grenzen.monat(now) else 0


def warnen(cfg: dict, m: dict, now: float, send=None) -> bool:
    """Warn-E-Mails für SMS und KI-Anfragen (ab warnung % und bei 100 %, je Monat und Stufe einmal). Liefert True, wenn sich m geändert hat."""
    send = send or senden
    g = grenzen.normal(cfg.get('grenzen'))
    if not g['mail'] or not cfg.get('mail') or now - float(m.get('versuch') or 0) < WARN_PAUSE:
        return False
    for art, anzahl in (('sms', int(m.get('sms') or 0)), ('ki', ki_anzahl(now))):
        st = grenzen.stufe(anzahl, g[art], g['warnung'])
        if not st or m['gewarnt'].get(art) in (st, 'voll'):
            continue
        betreff, text = grenzen.warn_mail(art, anzahl, g[art], st)
        try:
            send(cfg, {'art': 'mail', 'an': [g['mail']], 'betreff': betreff, 'text': text, 'von': verbindungen.mail_wahl_normal(cfg.get('mail_wahl'))['system']})
        except Fehler:
            m['versuch'] = now
            log(f'Warnung zur Monatsgrenze ({art}) nicht verschickt, neuer Versuch später.')
            return True
        m['gewarnt'][art] = st
        log(f'Warnung zur Monatsgrenze ({art}, {st}) verschickt.')
        return True
    return False


def _ausgang(mid: str, ordner: Path, cfg: dict, now: float, send, grenze: dict, zaehler: dict, monat: dict, out: dict) -> None:
    """Aufträge eines Moduls verschicken und alte Ergebnisse entfernen; zählt in zaehler, monat und out mit."""
    for p in sorted(ordner.glob('*.json')):
        name = p.name[:-5]
        if not JOB.match(name) or p.is_symlink() or p.is_dir():
            continue
        try:
            alter = now - p.stat().st_mtime
            roh = _lesen(p)
            if zu_frueh(roh, now):           # bis dahin kann das Modul die Nachricht zurücknehmen („Rückgängig“)
                out['wartet'] += 1
                continue
            job = pruefen(roh)
            _anhang_lesen(ordner, name, job)
        except (Fehler, OSError) as e:
            if not p.exists():               # eben zurückgenommen (Recall, „Rückgängig“): kein Fehler
                continue
            _ergebnis(ordner, name, 'fehler', str(e))
            p.unlink(missing_ok=True)
            out['fehler'] += 1
            log(f'{mid}: Auftrag abgelehnt.')
            continue
        # Was das eigene Gerät schon hat, lässt sich nicht mehr aufhalten: Dort zählt, was es meldet
        if zu_spaet(roh, now) and not (job['art'] == 'sms' and cfg.get('zettel') and cfg['zettel'].uebergeben(f'{mid}/{name}')):
            _ergebnis(ordner, name, 'fehler', 'Wäre zu spät gekommen; nicht verschickt.')
            p.unlink(missing_ok=True)
            out['fehler'] += 1
            log(f'{mid}: {job["art"]} nicht verschickt (zu spät).')
            continue
        if job['art'] == 'mail' and not job.get('von'):
            job['von'] = verbindungen.mail_wahl_normal(cfg.get('mail_wahl'))['module'].get(str(mid), '')
        if not cfg.get(job['art']):
            meldung = 'SMS ist noch nicht eingerichtet (Einrichtung → Verbindungen → SMS).' if job['art'] == 'sms' else \
                'E-Mail ist noch nicht eingerichtet (Einrichtung → Verbindungen → E-Mail).'
            _ergebnis(ordner, name, 'fehler', meldung)
            p.unlink(missing_ok=True)
            out['fehler'] += 1
            continue
        if job['art'] == 'sms' and grenzen.stufe(int(monat['sms']), grenze['sms'], grenze['warnung']) == 'voll':
            _ergebnis(ordner, name, 'fehler', grenzen.voll_text('sms', grenze['sms']))
            p.unlink(missing_ok=True)
            out['fehler'] += 1
            log(f'{mid}: sms nicht verschickt (Monatsgrenze).')
            continue
        schluessel = f'{mid}/{job["art"]}'
        if zaehler['anzahl'].get(schluessel, 0) >= GRENZE[job['art']]:
            if alter > WIEDERHOLEN:
                _ergebnis(ordner, name, 'fehler', 'Zu viele Nachrichten in kurzer Zeit; nicht verschickt.')
                p.unlink(missing_ok=True)
                out['fehler'] += 1
            else:
                out['wartet'] += 1
            continue
        geraet = job['art'] == 'sms' and isinstance(cfg['sms'], dict) and cfg['sms'].get('anbieter') == 'geraet'
        if geraet:
            if time.monotonic() > cfg['ende']:
                out['wartet'] += 1
                continue
            job['kennung'], job['alter'] = f'{mid}/{name}', alter
        try:
            send(cfg, job)
        except sms_geraet.Unterwegs:         # liegt beim Gerät: Der nächste Lauf fragt nach, doppelt geht sie nie hinaus
            out['wartet'] += 1
            continue
        except Gebremst as e:
            if alter > BREMSE_MAX:
                _ergebnis(ordner, name, 'fehler', str(e))
                p.unlink(missing_ok=True)
                out['fehler'] += 1
            else:
                out['wartet'] += 1
            continue
        except Fehler as e:
            stand_merken(job['art'], False, str(e), now)
            if alter > WIEDERHOLEN:
                _ergebnis(ordner, name, 'fehler', str(e))
                p.unlink(missing_ok=True)
                out['fehler'] += 1
                log(f'{mid}: {job["art"]} nicht verschickt (aufgegeben).')
            else:
                out['wartet'] += 1
                log(f'{mid}: {job["art"]} noch nicht verschickt, neuer Versuch folgt.')
            continue
        p.unlink(missing_ok=True)            # zuerst: scheitert danach das Schreiben (volle Platte), geht die Nachricht nie ein zweites Mal hinaus
        stand_merken(job['art'], True, now=now)
        zaehler['anzahl'][schluessel] = zaehler['anzahl'].get(schluessel, 0) + 1
        _schreiben(STATE / 'zaehler.json', zaehler, 0o600)
        if job['art'] == 'mail':
            tag_zaehlen(len(job['an']), now)
        if geraet and job.get('weg') == 'geraet':
            sms_geraet.gesendet_merken(cfg['zettel'], job['an'], mid, name, now)
        if job['art'] == 'sms':
            monat['sms'] = int(monat['sms']) + 1
            _schreiben(STATE / 'monat.json', monat, 0o644)
        _ergebnis(ordner, name, 'gesendet', 'SMS verschickt.' if job['art'] == 'sms' else 'E-Mail verschickt.')
        out['gesendet'] += 1
        log(f'{mid}: {job["art"]} verschickt.')
    for r in [*ordner.glob('*.ergebnis'), *ordner.glob('*.anhang')]:
        try:
            # Ergebnisse nach ERGEBNIS_TAGE; Anhänge ohne Auftrag (Modul brach vor der .json ab) nach einem Tag
            frist = ERGEBNIS_TAGE * 86400 if r.suffix == '.ergebnis' else 86400
            if not r.is_symlink() and r.stat().st_mtime < now - frist and not (r.suffix == '.anhang' and r.with_suffix('.json').exists()):
                r.unlink()
        except OSError:
            pass


def abarbeiten(now: float | None = None, send=senden) -> dict:
    """Alle Ausgänge der angemeldeten Module abarbeiten. Liefert Zähler {gesendet, fehler, wartet}."""
    now = now or time.time()
    out = {'gesendet': 0, 'fehler': 0, 'wartet': 0}
    try:
        cfg = json.loads(CONFIG.read_text(encoding='utf-8'))
    except (OSError, ValueError):
        return out
    STATE.mkdir(mode=0o755, parents=True, exist_ok=True)
    zaehler = _zaehler()
    monat = _monat(now)
    grenze = grenzen.normal(cfg.get('grenzen'))
    if isinstance(cfg.get('sms'), dict) and cfg['sms'].get('anbieter') == 'geraet':
        cfg['zettel'], cfg['ende'] = sms_geraet.Merkzettel(STATE), time.monotonic() + GERAET_ZEIT
    # Der Recall zuletzt: Rechnungen, Dokumente und Fragebögen gehen vor.
    for mid in sorted(cfg.get('module', []), key=lambda m: m == 'recall'):
        ordner = SPOOL / str(mid)
        if not MID.match(str(mid)) or not ordner.is_dir() or ordner.is_symlink():
            continue
        try:
            _ausgang(str(mid), ordner, cfg, now, send, grenze, zaehler, monat, out)
        except OSError as e:                 # z. B. unerwartete Ordner darin: hält nur dieses Modul auf, nie die Nachrichten der anderen
            log(f'{mid}: Ausgang nicht vollständig bearbeitet ({e.strerror or type(e).__name__}).')
    if warnen(cfg, monat, now, send):
        _schreiben(STATE / 'monat.json', monat, 0o644)
    return out
