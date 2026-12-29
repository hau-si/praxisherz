"""Sperre der T2med-API (FHIR mit Aufruf, Device Flow, Lesen der Akte). Beschreibung: docs/ARCHITEKTUR.md, „T2med-API freischalten“.

Die API ist ab Werk gesperrt. Ein Admin schaltet sie unter Einrichtung → T2med → FHIR-Verbindung mit dem Code des Herausgebers frei, sobald T2med sie
für Praxisherz freigegeben hat. Bis dahin gibt der root-Dienst keine Zugangsdaten an Module, holt kein Zugangstoken und fragt T2med nichts über die API.
GDT und das Lesen der Datensicherung sind nicht betroffen.

Hier steht nur ein Prüfwert des Codes (scrypt mit Salz), nie der Code selbst. Der Code kommt nie in Protokoll, Meldung oder Einstellungen.
Neuer Code: pruefwert(code) mit neuem Salz rechnen und PRUEFWERT ersetzen; schon Freigeschaltetes bleibt frei."""
import hashlib
import hmac
import time

SALZ = 'de3306510763ad65f121258ad4c7de4d'
PRUEFWERT = '0bb601187e2fa333460fe350264f1fcebb6573f53939aebb38a94a717c3332a0'
GESPERRT = 'Die T2med-API ist gesperrt. Zuerst den Code des Herausgebers eingeben: Einrichtung → T2med → FHIR-Verbindung.'
FALSCH = 'Der Code stimmt nicht. Die T2med-API bleibt gesperrt.'
MAX = 100


def pruefwert(code: str, salz: str = SALZ) -> str:
    return hashlib.scrypt(code.encode(), salt=bytes.fromhex(salz), n=2 ** 15, r=8, p=1, maxmem=2 ** 26, dklen=32).hex()


def stimmt(code: object) -> bool:
    """Leerzeichen am Rand zählen nicht, Groß- und Kleinschreibung schon."""
    return isinstance(code, str) and 0 < len(code.strip()) <= MAX and hmac.compare_digest(pruefwert(code.strip()), PRUEFWERT)


def normal(e: object) -> dict:
    if not isinstance(e, dict) or e.get('frei') is not True:
        return {}
    return {'frei': True, 'wann': e['wann'] if type(e.get('wann')) is int else 0}


def frei(config: dict) -> bool:
    return normal(config.get('t2med_api')) != {}


def setzen(config: dict, code: object) -> bool:
    """Freischalten; False = falscher Code, dann bleibt alles, wie es war."""
    if not stimmt(code):
        return False
    config['t2med_api'] = {'frei': True, 'wann': int(time.time())}
    return True
