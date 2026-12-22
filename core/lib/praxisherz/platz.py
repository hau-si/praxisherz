"""Warnung, bevor die Festplatte des Servers voll ist (praxisherz-platz.timer, stündlich).

Ist die Platte voll, speichert kein Modul mehr, und Sicherung und Updates scheitern. Deshalb geht je Unterschreitung der Schwelle eine
E-Mail an die Empfänger der Sicherungsmeldungen, sonst an die Adresse der Monatsgrenzen; den roten Punkt auf der Startseite rechnet
core/php/SystemStatus.php mit derselben Schwelle (Test tests/core/test_platz.py).
"""
from __future__ import annotations

import json
import os
import time
from pathlib import Path

from . import dateien

ORT = Path(os.environ.get('PRAXISHERZ_PLATZ_ORT', '/var/lib/praxisherz'))
GB = 1 << 30


def knapp(frei: float, gesamt: float) -> bool:
    """Unter 10 GB frei, oder unter 10 % und zugleich unter 100 GB."""
    return frei < 10 * GB or (frei < gesamt / 10 and frei < 100 * GB)


def mail_text(frei: float, gesamt: float, host: str) -> tuple[str, str]:
    return ('Praxisherz: Festplatte des Servers fast voll',
            f'Auf dem Praxisherz-Server sind nur noch {dateien.text(int(frei))} von {dateien.text(int(gesamt))} frei.\n\n'
            'Ist die Festplatte voll, können die Module nichts mehr speichern, und Sicherung und Updates scheitern. '
            'Bitte Platz schaffen oder die Festplatte des Servers vergrößern (bei einer VM im VM-Programm).\n\n'
            f'Übersicht: https://{host}/\n\nDiese Nachricht hat Praxisherz automatisch verschickt.\n')


def lauf(mail=None, werte=None) -> str:
    """Freien Platz prüfen; liefert '' | 'knapp' | 'gewarnt'. Je Unterschreitung eine E-Mail, danach wieder, sobald einmal deutlich mehr frei war."""
    from . import grenzen, sicherung, verbindungen
    if werte is None:
        s = os.statvfs(ORT)
        werte = s.f_bavail * s.f_frsize, s.f_blocks * s.f_frsize
    frei, gesamt = werte
    marke = verbindungen.STATE / 'platz-gewarnt'
    if not knapp(frei, gesamt):
        if not knapp(frei / 1.2, gesamt):      # erst mit Abstand (ein Fünftel): Schwankt der Platz um die Schwelle, kommt nicht jedes Mal eine E-Mail
            marke.unlink(missing_ok=True)
        return ''
    if marke.exists():
        return 'knapp'
    config = verbindungen.load()
    an = sicherung.settings().get('mail_an') or [a for a in [grenzen.normal(config.get('grenzen'))['mail']] if a]
    zugang = verbindungen.mail_system(config)
    if not an or not zugang:
        return 'knapp'
    conf = sicherung.PRAXISHERZ_ETC / 'core' / 'core.json'
    host = (json.loads(conf.read_text(encoding='utf-8')).get('hostnames') or ['?'])[0] if conf.is_file() else '?'
    try:
        (mail or verbindungen.send_mail)(zugang, an, *mail_text(frei, gesamt, host))
    except verbindungen.Fehler:
        return 'knapp'            # Versand gescheitert: in einer Stunde erneut
    try:
        marke.write_text(str(int(time.time())))
    except OSError:
        pass                      # Platte schon ganz voll: lieber stündlich warnen als gar nicht
    return 'gewarnt'
