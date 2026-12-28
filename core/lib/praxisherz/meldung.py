"""Automatische E-Mails der Basis an die Praxis (Sicherheitsupdate, Neustart, volle Festplatte).

Empfänger sind die Adressen der Sicherungsmeldungen, sonst die Adresse der Monatsgrenzen (Einrichtung → Übersichten nennt sie). Der Text ist
immer neutral: nie Einzelheiten einer Lücke, nie Namen, nie Patientendaten.
"""
from __future__ import annotations

import json

FUSS = '\n\nDiese Nachricht hat Praxisherz automatisch verschickt.\n'


def empfaenger(config: dict) -> list[str]:
    from . import grenzen, sicherung
    return sicherung.settings().get('mail_an') or [a for a in [grenzen.normal(config.get('grenzen'))['mail']] if a]


def host() -> str:
    from . import sicherung
    try:
        return (json.loads((sicherung.PRAXISHERZ_ETC / 'core' / 'core.json').read_text(encoding='utf-8')).get('hostnames') or ['?'])[0]
    except (OSError, ValueError, AttributeError):
        return '?'


def senden(betreff: str, text: str, mail=None) -> bool:
    """Eine E-Mail schicken. False = keine Adresse, keine Verbindung oder Versand gescheitert (der Aufrufer versucht es später erneut)."""
    from . import verbindungen
    try:
        config = verbindungen.load()
        an, zugang = empfaenger(config), verbindungen.mail_system(config)
        if not an or not zugang:
            return False
        (mail or verbindungen.send_mail)(zugang, an, 'Praxisherz: ' + betreff, text + f'\n\nÜbersicht: https://{host()}/' + FUSS)
        return True
    except (verbindungen.Fehler, OSError, ValueError, KeyError, TypeError):
        return False
