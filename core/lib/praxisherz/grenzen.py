"""Monatsgrenzen für kostenpflichtige Dienste (Wunsch des Nutzers 16.12.2026): SMS, Briefe (Letterxpress) und KI-Anfragen.

Eingestellt unter Einrichtung → Verbindungen → Monatsgrenzen (Konfiguration `grenzen` in verbindungen.py):
  {"sms": 0, "briefe": 0, "ki": 0, "warnung": 80, "mail": ""}     0 = ohne Grenze; warnung in Prozent (50–99); mail = Empfänger der Warnung
Gezählt wird je Kalendermonat (Zeit des Servers) von dem Dienst, der verschickt: SMS der Module im Nachrichten-Ausgang (nachrichten.py),
KI-Anfragen im KI-Dienst (ki.py), Briefe in der Kasse (zählt ihre Live-Briefe selbst). Ist die Grenze erreicht, wird bis zum Monatsende
nichts mehr verschickt; die Module arbeiten ohne den Dienst weiter. Anmeldecodes der Basis per SMS zählen nie und werden nie gesperrt.
Vorher kommt eine E-Mail an `mail`, sobald `warnung` Prozent erreicht sind, und eine zweite bei 100 % (je Monat und Stufe einmal).

Guthaben (Wunsch des Nutzers 19.12.2026): `guthaben_sms` und `guthaben_briefe` = Schwelle in Euro (0 = nie warnen). Einmal am Tag fragt
praxisherz-guthaben.timer die Guthaben bei seven.io und Letterxpress ab (verbindungen.guthaben_lauf); liegt eines unter der Schwelle, kommt
eine E-Mail an `mail` (je Unterschreitung einmal) und ein roter Hinweis auf der Verbindungsseite und der Startseite.
"""
from __future__ import annotations

import re
import time

ARTEN = {'sms': 'SMS', 'briefe': 'Briefe (Letterxpress)', 'ki': 'KI-Anfragen'}
MAX = 1_000_000
GUTHABEN = {'guthaben_sms': ('sms', 'seven.io (SMS)'), 'guthaben_briefe': ('letterxpress', 'Letterxpress (Briefe)')}   # Feld → (Verbindung, Name)
GUTHABEN_MAX = 10_000
WARNUNG = 80
EMAIL = re.compile(r'^[^@\s<>()"\',;]{1,64}@[A-Za-z0-9.-]{1,190}\.[A-Za-z]{2,}$')


class Fehler(Exception):
    pass


def normal(d: object) -> dict:
    d = d if isinstance(d, dict) else {}
    out = {a: int(d.get(a)) if isinstance(d.get(a), int) and 0 <= d.get(a) <= MAX else 0 for a in ARTEN}
    w = d.get('warnung')
    out['warnung'] = w if isinstance(w, int) and 50 <= w <= 99 else WARNUNG
    m = d.get('mail')
    out['mail'] = m if isinstance(m, str) and EMAIL.match(m) else ''
    for a in GUTHABEN:
        out[a] = d.get(a) if isinstance(d.get(a), int) and not isinstance(d.get(a), bool) and 0 <= d.get(a) <= GUTHABEN_MAX else 0
    return out


def setzen(d: object) -> dict:
    """Eingabe der Seite prüfen (Zahlen als Text oder Zahl); wirft Fehler mit Meldung."""
    d = d if isinstance(d, dict) else {}
    out = {}
    for a, name in ARTEN.items():
        v = str(d.get(a, '') if d.get(a) is not None else '').strip()
        if v == '':
            v = '0'
        if not re.fullmatch(r'\d{1,7}', v) or int(v) > MAX:
            raise Fehler(f'{name}: eine ganze Zahl von 0 bis {MAX} (0 = ohne Grenze).')
        out[a] = int(v)
    w = str(d.get('warnung', '') or WARNUNG).strip()
    if not re.fullmatch(r'\d{2}', w) or not 50 <= int(w) <= 99:
        raise Fehler('Warnung: eine Zahl von 50 bis 99 (Prozent).')
    out['warnung'] = int(w)
    m = str(d.get('mail', '') or '').strip()
    if m and not EMAIL.match(m):
        raise Fehler('E-Mail-Adresse für die Warnung ist ungültig.')
    out['mail'] = m
    for a, (_, name) in GUTHABEN.items():
        v = str(d.get(a, '') if d.get(a) is not None else '').strip() or '0'
        if not re.fullmatch(r'\d{1,5}', v) or int(v) > GUTHABEN_MAX:
            raise Fehler(f'Guthaben {name}: ein Betrag in ganzen Euro von 0 bis {GUTHABEN_MAX} (0 = nie warnen).')
        out[a] = int(v)
    return out


def monat(now: float | None = None) -> str:
    return time.strftime('%Y-%m', time.localtime(now or time.time()))


def stufe(anzahl: int, grenze: int, warnung: int) -> str:
    """'' (nichts), 'warnung' (ab warnung %) oder 'voll' (Grenze erreicht). Ohne Grenze immer ''."""
    if grenze <= 0:
        return ''
    if anzahl >= grenze:
        return 'voll'
    return 'warnung' if anzahl * 100 >= grenze * warnung else ''


def voll_text(art: str, grenze: int) -> str:
    return (f'Die Monatsgrenze für {ARTEN[art]} ist erreicht ({grenze}); bis zum Monatsende wird nichts mehr verschickt. '
            'Ändern unter Einrichtung → Verbindungen → Monatsgrenzen.')


def warn_mail(art: str, anzahl: int, grenze: int, wann: str, praxis: str = '') -> tuple[str, str]:
    """Betreff und Text der Warnung (ohne Empfänger, Inhalte oder Patientendaten)."""
    name = ARTEN[art]
    if wann == 'voll':
        betreff = f'Praxisherz: Monatsgrenze für {name} erreicht'
        satz = (f'Die Monatsgrenze für {name} ist erreicht: {anzahl} von {grenze}. Bis zum Monatsende verschickt Praxisherz keine weiteren '
                f'{name}; die Module arbeiten ohne diesen Dienst weiter.')
    else:
        betreff = f'Praxisherz: {name} – {anzahl * 100 // max(grenze, 1)} % der Monatsgrenze erreicht'
        satz = f'In diesem Monat sind {anzahl} von {grenze} {name} verbraucht. Ist die Grenze erreicht, verschickt Praxisherz bis zum Monatsende keine weiteren.'
    text = ((f'Praxis: {praxis}\n\n' if praxis else '') + satz + '\n\nDie Grenze lässt sich unter Einrichtung → Verbindungen → Monatsgrenzen ändern.\n\n'
            '-- \nDiese Nachricht hat Praxisherz automatisch verschickt.')
    return betreff, text


def guthaben_niedrig(wert: object, schwelle: int) -> bool:
    """Unter der Schwelle? Ohne Schwelle oder ohne gemeldeten Betrag nie."""
    return schwelle > 0 and isinstance(wert, (int, float)) and not isinstance(wert, bool) and wert < schwelle


def guthaben_mail(name: str, wert: float, schwelle: int, praxis: str = '') -> tuple[str, str]:
    """Betreff und Text der Warnung bei niedrigem Guthaben."""
    betrag = f'{wert:.2f}'.replace('.', ',')
    betreff = f'Praxisherz: Guthaben bei {name} unter {schwelle} €'
    text = ((f'Praxis: {praxis}\n\n' if praxis else '') + f'Das Guthaben bei {name} beträgt {betrag} € und liegt damit unter der eingestellten Schwelle von {schwelle} €. '
            'Bitte beim Anbieter aufladen, damit der Versand nicht stehen bleibt.\n\n'
            'Praxisherz prüft das Guthaben einmal am Tag. Die Schwelle lässt sich unter Einrichtung → Verbindungen → Monatsgrenzen ändern.\n\n'
            '-- \nDiese Nachricht hat Praxisherz automatisch verschickt.')
    return betreff, text
