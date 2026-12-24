"""Schnelle Vorabprüfung für den Nachrichten-Ausgang (alle 20 Sekunden): Liegt überhaupt etwas an?

Bewusst ohne weitere Teile von Praxisherz: Der volle Lauf lädt die ganze Verbindungsverwaltung. Im Zweifel (Ordner nicht lesbar,
Zeitmarke fehlt) lautet die Antwort immer „ja“. Aufräumen und Monatswarnung laufen ohne Aufträge alle PAUSE Sekunden mit.
"""
import json
import os
import time

SPOOL = os.environ.get('PRAXISHERZ_NACHRICHTEN_SPOOL', '/var/spool/praxisherz/nachrichten')
STATE = os.environ.get('PRAXISHERZ_NACHRICHTEN_STATE', '/var/lib/praxisherz/nachrichten')
CONFIG = os.environ.get('PRAXISHERZ_NACHRICHTEN_KONFIG', '/etc/praxisherz/verbindungen/nachrichten.json')
MARKE = 'voller-lauf'
PAUSE = 600


def noetig(now=None):
    try:
        alter = (now or time.time()) - os.stat(os.path.join(STATE, MARKE)).st_mtime
        if not 0 <= alter < PAUSE:
            return True
        with os.scandir(SPOOL) as module:
            for m in module:
                if m.is_dir(follow_symlinks=False):
                    with os.scandir(m.path) as inhalt:
                        if any(e.name.endswith('.json') and not e.name.startswith('.') for e in inhalt):
                            return True
        return False
    except OSError:
        return True


def geraet():
    """Eigenes SMS-Gerät (Handy oder Stick), wenn es sendet oder empfängt; sonst None. Es wird bei jedem Lauf nach neuen SMS gefragt."""
    try:
        with open(CONFIG, encoding='utf-8') as f:
            g = json.load(f).get('sms_geraet')
    except (OSError, ValueError, AttributeError):
        return None
    return g if isinstance(g, dict) and (g.get('an') or g.get('empfang') != 'aus') else None


def gelaufen():
    """Nach einem vollen Lauf: Zeitmarke setzen (scheitert das, läuft der nächste Durchgang wieder voll)."""
    try:
        with open(os.path.join(STATE, MARKE), 'w', encoding='utf-8') as f:
            f.write('')
        os.utime(os.path.join(STATE, MARKE))
    except OSError:
        pass
