"""Zentrale Verbindungen (T2med/FHIR, E-Mail, Netzwerkspeicher) – root-Dienst, Aufruf über core/bin/praxisherz-verbindungen.

Regel (docs/ARCHITEKTUR.md, „Zugänge zu anderen Diensten“): Was mehrere Module brauchen, verwaltet die Basis; ein Modul
bekommt nur die Verbindungen, die es in [[connections]] anmeldet, lesbar nur für seinen Benutzer.

- Gespeichert wird root-eigen in /etc/praxisherz/verbindungen/konfiguration.json (0600), samt Geheimnissen; die des T2med-Zugangs
  liegen verschlüsselt daneben (t2med_geheim.py).
- Das Webinterface (ph-core, ohne Netz) sieht nur eine Fassung ohne Geheimnisse (status.json) und schickt Änderungen als
  Anfragedatei; ein leeres Passwort heißt „unverändert“.
- Verteilt wird an /etc/praxisherz/verbindungen/module/<id>.json (root:ph-<id>, 0640) und an den Netzwerkspeicher-Dienst
  (/etc/praxisherz/verbindungen/ablage.json, root:ph-ablage, 0640). Dazu je Modul ein eigener Schlüssel für seine
  modul-eigenen Geheimnisse (/etc/praxisherz/schluessel/<id>.key, root:ph-<id>, 0640), den die Basis nicht verwendet.
"""
from __future__ import annotations

import base64
import binascii
import contextlib
import copy
import grp
import pwd
import hashlib
import json
import os
import re
import secrets
import shutil
import smtplib
import socket
import ssl
import stat
import subprocess
import time
import urllib.parse
from pathlib import Path

from . import manifest
from . import ablage
from . import akte_lesen
from . import akte_probe
from . import t2med_geheim
from . import t2med_api
from . import t2med_geraet
from . import uebersetzung_lokal
from . import virenschutz
from . import ki as ki_dienst
from . import grenzen as grenzen_mod
from . import kim_suche
from . import postfach
from . import sms_geraet
from . import sms_stick

E = os.environ.get
ETC = Path(E('PRAXISHERZ_VERB_ETC', '/etc/praxisherz/verbindungen'))
KEYS = Path(E('PRAXISHERZ_VERB_SCHLUESSEL', '/etc/praxisherz/schluessel'))
STATE = Path(E('PRAXISHERZ_VERB_STATE', '/var/lib/praxisherz/verbindungen'))
REQUEST = Path(E('PRAXISHERZ_VERB_REQUEST', '/var/lib/praxisherz/core/anfragen/verbindungen.json'))
MODULES = Path(E('PRAXISHERZ_VERB_MODULES', '/var/lib/praxisherz/core/modules.json'))
SPOOL = Path(E('PRAXISHERZ_ABLAGE_SPOOL', '/var/spool/praxisherz/ablage'))
NACHRICHTEN_SPOOL = Path(E('PRAXISHERZ_NACHRICHTEN_SPOOL', '/var/spool/praxisherz/nachrichten'))
KI_SPOOL = Path(E('PRAXISHERZ_KI_SPOOL', '/var/spool/praxisherz/ki'))
DATEN = Path(E('PRAXISHERZ_VERB_DATEN', '/var/lib/praxisherz'))   # Datenordner der Module (einmalige Übernahme der Postfächer)
ZUGANG = ETC / 'zugang'                              # Zugangstoken des Device Flow je Modul (t2med_geraet)
GOOGLE_SPOOL = Path(E('PRAXISHERZ_GOOGLE_SPOOL', '/var/spool/praxisherz/google'))   # Beiträge für das Google-Profil je Modul (google_beitraege)
# Hinweise an einzelne Arbeitsplätze (arbeitsplatz): das Modul legt <Arbeitsplatz>.json ab, die Basis (ph-core) liest sie für den Agent.
ARBEITSPLATZ_SPOOL = Path(E('PRAXISHERZ_ARBEITSPLATZ_SPOOL', '/var/spool/praxisherz/arbeitsplatz'))
# Zentrale Löschfristen (Einrichtung → Übersichten): bewusst eine eigene Datei. Eine ältere Basis, die konfiguration.json neu schreibt, darf sie nicht verlieren,
# sonst gälten nach dem nächsten Update plötzlich wieder die kürzeren Vorgaben.
FRISTEN = ETC / 'fristen.json'
# Legt sicherung.py nach dem Zurückspielen an; solange sie da ist, löscht niemand etwas nach Frist. Die Basis entfernt sie, wenn ein Admin bestätigt.
FRISTEN_RUHEN = DATEN / 'core' / 'fristen-ruhen'
GOOGLE_STAND = ETC / 'google'                        # Stand der Beiträge je Modul (root:ph-<id>, 0640; ohne Inhalte)
ABLAGE_PUB = Path(E('PRAXISHERZ_ABLAGE_SCHLUESSEL', '/var/lib/praxisherz/ablage/.ssh/id_ed25519') + '.pub')
OPENSSL = E('PRAXISHERZ_OPENSSL', '/usr/bin/openssl')
CHOWN = E('PRAXISHERZ_VERB_CHOWN', '1') == '1'          # Tests ohne root: 0
URL = re.compile(r'^https://[A-Za-z0-9.-]{1,253}(?::\d{1,5})?(?:/[A-Za-z0-9._~%/-]*)?$')
EMAIL = re.compile(r'^[A-Za-z0-9._%+-]{1,64}@[A-Za-z0-9.-]{1,253}\.[A-Za-z]{2,63}$')
CONTROL = re.compile(r'[\x00-\x1f\x7f]')


class Fehler(Exception):
    pass


class Gebremst(Fehler):
    """Die eingestellte Höchstzahl an SMS über das eigene Gerät ist erreicht: später erneut, kein Fehlschlag."""


def app_uid() -> int:
    if 'PRAXISHERZ_VERB_UID' in os.environ:
        return int(os.environ['PRAXISHERZ_VERB_UID'])
    import pwd
    return pwd.getpwnam('ph-core').pw_uid


# ---- Speichern ---------------------------------------------------------------------------------------------------
def _steht_schon(path: Path, text: str, mode: int, group: str | None) -> bool:
    """Gleicher Inhalt mit gleichen Rechten? Dann nicht neu schreiben: Das kostete die Platte und weckte die Dienste, die auf Änderungen warten."""
    try:
        st = path.lstat()
        if not stat.S_ISREG(st.st_mode) or stat.S_IMODE(st.st_mode) != mode or st.st_size != len(text.encode('utf-8')):
            return False
        if group and CHOWN and (st.st_uid, st.st_gid) != (0, grp.getgrnam(group).gr_gid):
            return False
        return path.read_text(encoding='utf-8') == text
    except (OSError, KeyError, ValueError):
        return False


def _write(path: Path, data: dict | str, mode: int, group: str | None = None) -> None:
    path.parent.mkdir(mode=0o755, parents=True, exist_ok=True)
    text = data if isinstance(data, str) else json.dumps(data, ensure_ascii=False, indent=1)
    if _steht_schon(path, text, mode, group):
        return
    tmp = path.with_name('.' + path.name + '.neu')
    fd = os.open(tmp, os.O_WRONLY | os.O_CREAT | os.O_TRUNC | os.O_NOFOLLOW, mode)
    with os.fdopen(fd, 'w', encoding='utf-8') as f:
        f.write(text)
    os.chmod(tmp, mode)
    if group and CHOWN:
        shutil.chown(tmp, 'root', group)
    os.replace(tmp, path)


def load() -> dict:
    try:
        data = json.loads((ETC / 'konfiguration.json').read_text(encoding='utf-8'))
    except FileNotFoundError:
        data = {}
    verschlossen = t2med_geheim.oeffnen(ETC, data)
    return {'verschlossen': verschlossen, 't2med': data.get('t2med'), 'mail': data.get('mail'), 'mail_weitere': mail_weitere_normal(data.get('mail_weitere')),
            'mail_wahl': mail_wahl_normal(data.get('mail_wahl')), 'postfaecher': postfach.normal(data.get('postfaecher')),
            'sms': data.get('sms'), 'sms_geraet': data.get('sms_geraet') if isinstance(data.get('sms_geraet'), dict) else None,
            'letterxpress': data.get('letterxpress'), 'uebersetzung': data.get('uebersetzung'),
            'ablage': data.get('ablage', []), 'zeiten': data.get('zeiten'), 'google': data.get('google'), 'briefkopf': data.get('briefkopf'), 'texte': data.get('texte'),
            't2med_geraet': data.get('t2med_geraet'), 'ki': ki_dienst.normal(data.get('ki')), 'grenzen': grenzen_mod.normal(data.get('grenzen')),
            'postfach_offen': data['postfach_offen'] if isinstance(data.get('postfach_offen'), list) else [],
            'kim_konnektor': kim_suche.normal(data.get('kim_konnektor')),
            't2med_zugang': data.get('t2med_zugang') if isinstance(data.get('t2med_zugang'), dict) else {},
            't2med_akte': data.get('t2med_akte') if isinstance(data.get('t2med_akte'), dict) else {},
            't2med_kontakt': data.get('t2med_kontakt') if isinstance(data.get('t2med_kontakt'), dict) else {},
            't2med_api': t2med_api.normal(data.get('t2med_api'))}


def save(config: dict) -> None:
    _write(ETC / 'konfiguration.json', t2med_geheim.sichern(ETC, config), 0o600)


@contextlib.contextmanager
def sperre():
    """Nur ein Lauf auf einmal ändert die Konfiguration (Anfragen des Webinterfaces und der minütliche Lauf des Device Flow)."""
    with t2med_geheim.sperre(ETC):
        yield


def _text(value, name: str, limit: int, required: bool = True) -> str:
    if not isinstance(value, str):
        raise Fehler(f'{name}: Text erwartet.')
    value = value.strip()
    if required and not value:
        raise Fehler(f'{name} fehlt.')
    if len(value) > limit or CONTROL.search(value):
        raise Fehler(f'{name} ungültig.')
    return value


def _url(value, name: str) -> str:
    value = _text(value, name, 300).rstrip('/')
    if not URL.match(value) or '..' in value:
        raise Fehler(f'{name}: nur https-Adressen ohne Benutzer, Parameter oder „..“, z. B. https://t2med-server:16567/aps/fhir/api/r4')
    port = urllib.parse.urlparse(value).port
    if port is not None and not 1 <= port <= 65535:
        raise Fehler(f'{name}: Port ungültig.')
    return value


def _cert(pem) -> str:
    """Genau ein Zertifikat im PEM-Format, von OpenSSL lesbar."""
    if not pem:
        return ''
    if not isinstance(pem, str) or len(pem) > 20000:
        raise Fehler('Zertifikat zu groß.')
    pem = pem.replace('\r', '').strip()
    if re.search(r'[\x00-\x09\x0b-\x1f\x7f]', pem) or pem.count('-----BEGIN CERTIFICATE-----') != 1 or not pem.endswith('-----END CERTIFICATE-----'):
        raise Fehler('Zertifikat: genau ein Zertifikat im PEM-Format (-----BEGIN CERTIFICATE----- … -----END CERTIFICATE-----).')
    r = subprocess.run([OPENSSL, 'x509', '-noout'], input=pem.encode(), capture_output=True, timeout=10)
    if r.returncode != 0:
        raise Fehler('Zertifikat lässt sich nicht lesen.')
    return pem + '\n'


def set_t2med(config: dict, d: dict) -> None:
    old = config.get('t2med') or {}
    launch = d.get('launch_urls', [])
    if not isinstance(launch, list) or len(launch) > 10:
        raise Fehler('Höchstens 10 Start-Adressen.')
    base = _url(d.get('base_url'), 'Adresse des FHIR-Servers')
    key = d.get('api_key', '')
    clear = d.get('api_key_entfernen') is True
    key = key.strip() if isinstance(key, str) else key   # beim Kopieren mitgenommene Leerzeichen am Rand
    if not isinstance(key, str) or len(key) > 300 or CONTROL.search(key):
        raise Fehler('API-Schlüssel ungültig.')
    if clear:
        t2med_geheim.vergessen(config, 't2med.api_key')
    config['t2med'] = {'base_url': base, 'launch_urls': sorted({_url(u, 'Start-Adresse') for u in launch} | {base}),
                       'api_key': '' if clear else (key or old.get('api_key', '')), 'ca_pem': _cert(d.get('ca_pem', '')) if 'ca_pem' in d else old.get('ca_pem', ''),
                       'pin': d.get('pin') is True}
    if config['t2med']['pin'] and not config['t2med']['ca_pem']:
        raise Fehler('Zum festen Prüfen (Pinning) bitte das Zertifikat des T2med-Servers eintragen.')


# Weitere Absenderadressen (Wunsch des Nutzers 20.12.2026): neben der ersten E-Mail-Verbindung bis zu MAIL_WEITERE_MAX SMTP-Zugänge.
# mail_wahl legt fest, welche Adresse die Systemmails der Basis und die Nachrichten je Modul verschickt ('' = die erste Verbindung).
MAIL_WEITERE_MAX = 5
MAIL_ID = re.compile(r'^[0-9a-f]{8}$')
MODUL_ID = re.compile(r'^[a-z][a-z0-9_-]{0,30}$')


def mail_weitere_normal(liste) -> list:
    aus = []
    for k in liste if isinstance(liste, list) else []:
        if isinstance(k, dict) and isinstance(k.get('id'), str) and MAIL_ID.match(k['id']) and isinstance(k.get('absender'), str) and k.get('host'):
            aus.append(k)
    return aus[:MAIL_WEITERE_MAX]


def mail_wahl_normal(w) -> dict:
    w = w if isinstance(w, dict) else {}
    module = w.get('module') if isinstance(w.get('module'), dict) else {}
    return {'system': w['system'] if isinstance(w.get('system'), str) and MAIL_ID.match(w['system']) else '',
            'module': {m: k for m, k in module.items() if isinstance(m, str) and MODUL_ID.match(m) and isinstance(k, str) and MAIL_ID.match(k)}}


def mail_konto(config: dict, kennung: str = '') -> dict | None:
    """Zugang zu einer Absenderadresse: '' oder unbekannt = die erste E-Mail-Verbindung."""
    if kennung:
        for k in config.get('mail_weitere') or []:
            if k.get('id') == kennung:
                return k
    return config.get('mail')


def mail_system(config: dict) -> dict | None:
    """Zugang für die Systemmails der Basis (Codes, Passwort-Links, Warnungen)."""
    return mail_konto(config, mail_wahl_normal(config.get('mail_wahl'))['system'])


def mail_konten(config: dict) -> list:
    """Alle Absenderadressen ohne Geheimnisse: [{id, absender}], die erste Verbindung mit id ''."""
    aus = [{'id': '', 'absender': config['mail']['absender']}] if config.get('mail') else []
    return aus + [{'id': k['id'], 'absender': k['absender']} for k in config.get('mail_weitere') or []]


def set_mail_konto(config: dict, d: dict) -> str:
    """Weitere Absenderadresse anlegen oder ändern (nur SMTP). Liefert die Kennung."""
    if not config.get('mail'):
        raise Fehler('Bitte zuerst die erste E-Mail-Verbindung einrichten.')
    liste = list(config.get('mail_weitere') or [])
    kid = d.get('id') or ''
    alt = next((k for k in liste if k['id'] == kid), None)
    if kid and not alt:
        raise Fehler('Absenderadresse nicht gefunden.')
    if not alt and len(liste) >= MAIL_WEITERE_MAX:
        raise Fehler(f'Höchstens {MAIL_WEITERE_MAX} weitere Absenderadressen.')
    probe = {'mail': dict(alt) if alt else None}
    set_mail(probe, d)
    neu = probe['mail']
    if not neu.get('passwort') and neu.get('benutzer'):
        raise Fehler('Bitte das Passwort eintragen.')
    if any(k['absender'].lower() == neu['absender'].lower() for k in liste if k is not alt) or config['mail']['absender'].lower() == neu['absender'].lower():
        raise Fehler('Diese Absenderadresse ist schon eingerichtet.')
    neu['id'] = kid or os.urandom(4).hex()
    if alt:
        liste[liste.index(alt)] = neu
    else:
        liste.append(neu)
    config['mail_weitere'] = liste
    return neu['id']


def remove_mail_konto(config: dict, kid) -> None:
    """Versand einer Adresse beenden. 'haupt' = die erste Verbindung: dann rückt die nächste Adresse nach (sie war sonst mit weg)."""
    weitere = list(config.get('mail_weitere') or [])
    wahl = mail_wahl_normal(config.get('mail_wahl'))
    if kid == HAUPT:
        if not config.get('mail'):
            raise Fehler('Absenderadresse nicht gefunden.')
        neu = weitere.pop(0) if weitere else None
        if neu:
            alt_id = neu.pop('id')
            wahl = {'system': '' if wahl['system'] == alt_id else wahl['system'], 'module': {m: k for m, k in wahl['module'].items() if k != alt_id}}
        config['mail'] = neu
    else:
        if not any(k['id'] == kid for k in weitere):
            raise Fehler('Absenderadresse nicht gefunden.')
        weitere = [k for k in weitere if k['id'] != kid]
    config['mail_weitere'] = weitere
    set_mail_wahl(config, wahl)


HAUPT = 'haupt'                                     # Kennung der ersten E-Mail-Verbindung in Formularen und Aufträgen


def _konto(config: dict, kid) -> dict | None:
    return config.get('mail') if kid == HAUPT else next((k for k in config.get('mail_weitere') or [] if k['id'] == kid), None)


def _fach(config: dict, fid) -> dict | None:
    return next((f for f in config.get('postfaecher') or [] if f['id'] == fid), None)


def _fach_ablegen(config: dict, alt: dict | None, neu: dict) -> None:
    liste = list(config.get('postfaecher') or [])
    if alt:
        liste[next(i for i, f in enumerate(liste) if f['id'] == alt['id'])] = neu
    elif len(liste) >= postfach.MAX:
        raise Fehler(f'Höchstens {postfach.MAX} Postfächer zum Empfangen (E-Mail und KIM zusammen).')
    else:
        liste.append(neu)
    config['postfaecher'] = liste


def set_mail_adresse(config: dict, d: dict) -> tuple:
    """Eine E-Mail-Adresse mit einer Anmeldung zum Senden und/oder Empfangen (Wunsch des Nutzers 21.12.2026: jede Adresse nur einmal).

    konto = '' | 'haupt' | Kennung (Senden), fach = '' | Kennung (Empfangen); Benutzername und Passwort gelten für beides, außer
    „empfang.eigen“ nennt eigene Zugangsdaten (Gmail: App-Passwort). Liefert (konto, fach) nach dem Speichern."""
    kid, fid = d.get('konto') or '', d.get('fach') or ''
    alt_k, alt_f = _konto(config, kid) if kid else None, _fach(config, fid) if fid else None
    if (kid and not alt_k) or (fid and (not alt_f or alt_f['art'] != 'email')):
        raise Fehler('Die E-Mail-Adresse gibt es nicht mehr. Bitte die Seite neu laden.')
    gmail = bool(alt_k) and alt_k.get('art') == 'gmail'
    adresse = alt_k['absender'] if gmail else _text(d.get('adresse'), 'E-Mail-Adresse', 254)
    if not EMAIL.match(adresse):
        raise Fehler('Das ist keine gültige E-Mail-Adresse.')
    senden, empfangen = d.get('senden') is True, d.get('empfangen') is True
    if not senden and not empfangen and not alt_f:
        raise Fehler('Bitte „Senden“ oder „Empfangen“ einschalten (oder die Adresse entfernen).')
    if not alt_k and not alt_f and any(f['art'] == 'email' and f.get('adresse') == adresse.lower() for f in config.get('postfaecher') or []):
        raise Fehler('Diese E-Mail-Adresse ist schon eingerichtet.')
    benutzer = _text(d.get('benutzer', ''), 'Benutzername', 254, required=False) or adresse
    pw = d.get('passwort', '')
    if not isinstance(pw, str):
        raise Fehler('Passwort ungültig.')
    e = d.get('empfang') if isinstance(d.get('empfang'), dict) else {}
    eigen = e.get('eigen') is True or gmail
    # gespeichertes gemeinsames Passwort, damit „Senden“ oder „Empfangen“ später ohne neue Eingabe dazukommen kann
    gemerkt = (alt_k or {}).get('passwort', '') if alt_k and not gmail else (alt_f or {}).get('passwort', '') if alt_f and not alt_f.get('eigen') else ''
    if senden and not gmail:
        neu = {**{k: d.get(k) for k in ('host', 'port', 'sicherheit')}, 'absender': adresse, 'benutzer': benutzer, 'passwort': pw or gemerkt}
        if not neu['passwort']:
            raise Fehler('Bitte das Passwort eintragen.')
        doppelt = [k['absender'].lower() for k in [config.get('mail'), *(config.get('mail_weitere') or [])] if k and k is not alt_k]
        if adresse.lower() in doppelt:
            raise Fehler('Diese E-Mail-Adresse ist schon eingerichtet.')
        if kid == HAUPT or not config.get('mail'):
            set_mail(config, neu)
            kid = HAUPT
        else:
            kid = set_mail_konto(config, {**neu, 'id': kid})
    elif not senden and alt_k:
        remove_mail_konto(config, kid)
        kid = ''
    if empfangen:
        fach = {**{k: e.get(k) for k in ('protokoll', 'host', 'port', 'sicher', 'ordner')}, 'art': 'email', 'adresse': adresse, 'eigen': eigen, 'an': True,
                'alles': e.get('alles'), 'nutzer': (e.get('nutzer') or adresse) if eigen else benutzer,
                'passwort': e.get('passwort', '') if eigen else pw or gemerkt}
        neu_f = postfach.setzen(alt_f, fach)
        _fach_ablegen(config, alt_f, neu_f)
        fid = neu_f['id']
    elif alt_f:
        _fach_ablegen(config, alt_f, {**alt_f, 'an': False, 'adresse': adresse.lower()})      # Angaben bleiben für später
    return kid, fid


def remove_mail_adresse(config: dict, kid, fid) -> None:
    if not kid and not fid:
        raise Fehler('Die E-Mail-Adresse gibt es nicht mehr.')
    if kid:
        remove_mail_konto(config, kid)
    if fid:
        remove_postfach(config, fid)


def set_kim(config: dict, d: dict) -> str:
    """KIM-Konto anlegen oder ändern. Liefert die Kennung."""
    alt = _fach(config, d.get('id')) if d.get('id') else None
    if d.get('id') and (not alt or alt['art'] != 'kim'):
        raise Fehler('Das KIM-Konto gibt es nicht mehr. Bitte die Seite neu laden.')
    neu = postfach.setzen(alt, {**{k: v for k, v in d.items() if k not in ('id', 'abdruck')}, 'art': 'kim', 'sicher': d.get('sicher')})
    _fach_ablegen(config, alt, neu)
    return neu['id']


def test_kim_konnektor(config: dict) -> str:
    """Konnektor für die Suche im KIM-Verzeichnis prüfen (nur auf Klick oder nach dem Speichern) und als Prüfung merken. Wirft Fehler."""
    k = config.get('kim_konnektor')
    if not k:
        raise Fehler('Der Konnektor ist nicht eingetragen.')
    zert = ''
    try:
        ok, text = True, kim_suche.pruefen(k, next((f['adresse'] for f in config.get('postfaecher') or [] if f['art'] == 'kim'), ''))
    except postfach.Zertifikat as e:
        ok, zert = False, str(e.args[0])
        text = ('Der Konnektor zeigt ein anderes Zertifikat als das bestätigte. Wenn es erneuert wurde, bitte neu vergleichen und bestätigen.' if k.get('abdruck')
                else 'Bitte das Zertifikat des Konnektors vergleichen und bestätigen.')
    except kim_suche.Fehler as e:
        ok, text = False, str(e)
    _test_record('kim-konnektor', ok, text, zert)
    if not ok:
        raise Fehler(text)
    return text


def _kim_konnektor_dispatch(config: dict, action: str, d: dict, req: dict) -> str:
    """Konnektor für die Suche im KIM-Verzeichnis. Erst speichern, dann prüfen: Scheitert die Prüfung, bleiben die Angaben."""
    text = ''
    if action != 'kim-konnektor-pruefen':
        k = config.get('kim_konnektor')
        if action == 'kim-konnektor':
            try:
                k = kim_suche.setzen(k, d)
            except kim_suche.Fehler as e:
                raise Fehler(str(e)) from None
            text = 'Konnektor gespeichert.'
        elif action == 'kim-konnektor-zertifikat':
            abdruck = str(req.get('abdruck') or '')
            if not k or k['sicher'] != 'tls':
                raise Fehler('Der Konnektor ist nicht mehr eingetragen. Bitte die Seite neu laden.')
            if abdruck and (not postfach.ABDRUCK.match(abdruck) or _gesehenes_zertifikat('kim-konnektor') != abdruck):
                raise Fehler('Bitte die Verbindung noch einmal prüfen und dann das Zertifikat bestätigen.')
            k = {**k, 'abdruck': abdruck}
            text = 'Zertifikat bestätigt.' if abdruck else 'Bestätigtes Zertifikat vergessen.'
        else:
            k, text = None, 'Konnektor entfernt. Im KIM-Verzeichnis wird nicht mehr gesucht.'
        config['kim_konnektor'] = k
        save(config)
        _test_entfernen('kim-konnektor')
        view(config)
        if not k or (action == 'kim-konnektor-zertifikat' and not k['abdruck']):
            return text
    try:
        return (text + ' ' + test_kim_konnektor(config)).strip()
    except Fehler as e:
        raise Fehler(f'{text} {e}'.strip()) from None


def remove_postfach(config: dict, fid) -> None:
    if not _fach(config, fid):
        raise Fehler('Das Postfach gibt es nicht mehr.')
    config['postfaecher'] = [f for f in config['postfaecher'] if f['id'] != fid]


def test_postfach(config: dict, fid: str) -> tuple:
    """Empfang prüfen und als Prüfung merken. Liefert (ok, Meldung); ein unbekanntes Zertifikat wird zum Bestätigen gemerkt."""
    f = _fach(config, fid)
    if not f:
        raise Fehler('Das Postfach gibt es nicht mehr.')
    zert = ''
    try:
        ok, text = True, postfach.pruefen(f)
    except postfach.Zertifikat as e:
        ok, zert = False, str(e.args[0])
        text = ('Der Server zeigt ein anderes Zertifikat als das bestätigte. Wenn es erneuert wurde, unten neu bestätigen.' if f.get('abdruck')
                else 'Das Zertifikat des Servers ist nicht öffentlich beglaubigt' + (' (beim KIM-Clientmodul üblich)' if f['art'] == 'kim' else '')
                + '. Bitte unten den Abdruck vergleichen und bestätigen.')
    except postfach.Fehler as e:
        ok, text = False, str(e)
    _test_record('postfach:' + fid, ok, text, zert)
    return ok, text


def test_mail_adresse(config: dict, kid: str, fid: str) -> str:
    """„Verbindung prüfen“: Senden und Empfangen einer Adresse. Wirft Fehler, wenn eines von beiden nicht geht."""
    gut, texte = True, []
    if kid:
        try:
            text = test_mail(_konto(config, kid) or {})
            _test_record('mail' if kid == HAUPT else 'mail:' + kid, True, text)
            texte.append('Senden in Ordnung.')
        except Fehler as e:
            _test_record('mail' if kid == HAUPT else 'mail:' + kid, False, str(e))
            gut = False
            texte.append(f'Senden geht nicht: {e}')
    f = _fach(config, fid) if fid else None
    if f and f.get('an'):
        ok, text = test_postfach(config, fid)
        gut = gut and ok
        texte.append(text if ok else f'Empfangen geht nicht: {text}')
    if not texte:
        texte.append('Zum Prüfen „Senden“ oder „Empfangen“ einschalten.')
    if not gut:
        raise Fehler(' '.join(texte))
    return ' '.join(texte)


def postfaecher_uebernehmen(config: dict, mid: str) -> None:
    """Einmalige Übernahme (21.12.2026): Bis Dokumente 0.1.0-beta.59 führte das Modul seine Postfächer selbst. Beim Update legt es sie als
    post-uebergabe.json (0600, mit Passwörtern) in seinen Datenordner; die Basis prüft sie wie eine Eingabe, trägt sie ein und löscht die Datei.
    Was nicht geht, bleibt mit Server und Grund unter „postfach_offen“ stehen, bis es jemand als erledigt markiert (nie mit Passwort)."""
    pfad = DATEN / mid / 'post-uebergabe.json'
    try:
        fd = os.open(pfad, os.O_RDONLY | os.O_NOFOLLOW | os.O_NONBLOCK)
    except OSError:
        return
    try:
        info = os.fstat(fd)
        roh = os.read(fd, 200001) if stat.S_ISREG(info.st_mode) and info.st_size <= 200000 else b''
    finally:
        os.close(fd)
    neu = 0
    offen = config.setdefault('postfach_offen', [])

    def merken(text: str) -> None:
        offen.append({'id': secrets.token_hex(4), 'text': CONTROL.sub('', text)[:400]})

    try:
        liste = json.loads(roh)['postfaecher']
    except (ValueError, KeyError, TypeError):
        liste = None
    if not isinstance(liste, list):
        merken('Die Postfächer aus Dokumente ließen sich nicht übernehmen. Bitte unter E-Mail und KIM neu eintragen.')
        liste = []
    sender = {k['absender'].lower(): k for k in [config.get('mail'), *(config.get('mail_weitere') or [])] if k}
    for p in liste[:postfach.MAX]:
        if not isinstance(p, dict) or _fach(config, p.get('id')):
            continue
        name = f'„{str(p.get("name") or p.get("nutzer") or "")[:40]}“ (Server {str(p.get("host") or "?")[:80]}, {str(p.get("adresse") or p.get("nutzer") or "?")[:80]})'
        try:
            if p.get('art') == 'email':
                nutzer = str(p.get('nutzer') or '')
                p['adresse'] = nutzer if EMAIL.match(nutzer) else ''
                k = sender.get(nutzer.lower())
                p['eigen'] = not (k and k.get('benutzer') == nutzer and k.get('passwort') == p.get('passwort'))
            _fach_ablegen(config, None, postfach.setzen(None, p))
            neu += 1
            if p.get('passwort_unlesbar') is True:
                merken(f'Postfach {name} aus Dokumente übernommen, das gespeicherte Passwort ließ sich aber nicht lesen. Bitte dort neu eintragen.')
        except (Fehler, postfach.Fehler) as e:
            merken(f'Postfach {name} aus Dokumente nicht übernommen: {e} Bitte neu eintragen.')
    if neu or offen:
        save(config)
    with contextlib.suppress(OSError):
        os.unlink(pfad)


def set_mail_wahl(config: dict, d: dict) -> None:
    """Welche Adresse verschickt was: nur vorhandene Kennungen bleiben, alles andere fällt auf die erste Verbindung zurück."""
    w = mail_wahl_normal(d)
    da = {k['id'] for k in config.get('mail_weitere') or []}
    config['mail_wahl'] = {'system': w['system'] if w['system'] in da else '', 'module': {m: k for m, k in w['module'].items() if k in da}}


def set_mail(config: dict, d: dict) -> None:
    old = config.get('mail') or {}
    host = _text(d.get('host'), 'SMTP-Server', 253)
    if not ablage.HOST.match(host):
        raise Fehler('SMTP-Server ungültig.')
    port = d.get('port')
    if not isinstance(port, int) or not 1 <= port <= 65535:
        raise Fehler('Port ungültig.')
    sec = d.get('sicherheit')
    if sec not in ('starttls', 'smtps'):
        raise Fehler('Verschlüsselung: starttls oder smtps.')
    sender = _text(d.get('absender'), 'Absender', 254)
    if not EMAIL.match(sender):
        raise Fehler('Absender ist keine E-Mail-Adresse.')
    pw = d.get('passwort', '')
    if not isinstance(pw, str) or len(pw) > 300 or CONTROL.search(pw):
        raise Fehler('Passwort ungültig.')
    config['mail'] = {'host': host, 'port': port, 'sicherheit': sec, 'benutzer': _text(d.get('benutzer', ''), 'Benutzer', 254, required=False),
                      'passwort': pw if pw else old.get('passwort', ''), 'absender': sender}


SMS_NUMBER = re.compile(r'^\+[1-9][0-9]{7,14}$')
SMS_SENDER = re.compile(r'^(?:[A-Za-z0-9]{1,11}|\+?[0-9]{1,15})$')
SMS_URL = 'https://gateway.seven.io/api/'


def set_sms(config: dict, d: dict) -> None:
    """SMS-Verbindung (seven.io): API-Schlüssel und optionaler Absendername; ein leerer Schlüssel behält den gespeicherten."""
    old = config.get('sms') or {}
    key = d.get('api_key', '')
    if not isinstance(key, str) or len(key) > 200 or CONTROL.search(key) or ' ' in key:
        raise Fehler('API-Schlüssel ungültig.')
    key = key or old.get('api_key', '')
    if not key:
        raise Fehler('Bitte den API-Schlüssel von seven.io eingeben.')
    sender = _text(d.get('absender', ''), 'Absender', 16, required=False)
    if sender and not SMS_SENDER.match(sender):
        raise Fehler('Absender: höchstens 11 Buchstaben/Ziffern (ohne Leerzeichen) oder eine Nummer.')
    config['sms'] = {'anbieter': 'seven', 'api_key': key, 'absender': sender}


LXP_URL = 'https://api.letterxpress.de/v3'


def set_letterxpress(config: dict, d: dict) -> None:
    """Letterxpress (Briefversand): Benutzername, API-Key und Betrieb Test/Live; ein leerer Schlüssel behält den gespeicherten."""
    old = config.get('letterxpress') or {}
    key = d.get('api_key', '')
    if not isinstance(key, str) or len(key) > 200 or CONTROL.search(key):
        raise Fehler('API-Key ungültig.')
    key = key.strip() or old.get('api_key', '')
    if not key:
        raise Fehler('Bitte den Letterxpress API-Key eingeben.')
    mode = d.get('modus', 'test')
    if mode not in ('test', 'live'):
        raise Fehler('Betrieb: bitte Test oder Live wählen.')
    config['letterxpress'] = {'username': _text(d.get('username', ''), 'Benutzername', 200), 'api_key': key, 'modus': mode}


DEEPL_FREE = 'https://api-free.deepl.com/v2'
DEEPL_PRO = 'https://api.deepl.com/v2'


def deepl_url(key: str) -> str:
    """DeepL API Free: Schlüssel enden auf „:fx“ und gehen an api-free.deepl.com, sonst an die Pro-Adresse."""
    return DEEPL_FREE if key.endswith(':fx') else DEEPL_PRO


def set_uebersetzung(config: dict, d: dict) -> None:
    """Übersetzung (DeepL API Free oder Pro): nur der Schlüssel; ein leerer Schlüssel behält den gespeicherten."""
    old = config.get('uebersetzung') or {}
    key = d.get('api_key', '')
    if not isinstance(key, str) or len(key) > 200 or CONTROL.search(key) or ' ' in key.strip():
        raise Fehler('DeepL-Schlüssel ungültig.')
    key = key.strip() or old.get('api_key', '')
    if not key:
        raise Fehler('Bitte den Authentifizierungsschlüssel von DeepL eingeben.')
    if not re.fullmatch(r'[A-Za-z0-9-]{8,100}(:fx)?', key):
        raise Fehler('Der DeepL-Schlüssel hat ein unerwartetes Format (Buchstaben, Ziffern und Bindestriche, bei der Gratis-API mit „:fx“ am Ende).')
    config['uebersetzung'] = {'anbieter': 'deepl', 'api_key': key}


def test_uebersetzung(c: dict | None) -> str:
    """Schlüssel prüfen über die Nutzungsabfrage (es wird nichts übersetzt)."""
    if not c:
        raise Fehler('Die Übersetzung ist nicht eingerichtet (Einrichtung → Verbindungen → Übersetzung).')
    import urllib.request
    req = urllib.request.Request(deepl_url(c['api_key']) + '/usage', method='GET', headers={'Authorization': 'DeepL-Auth-Key ' + c['api_key'], 'Accept': 'application/json'})
    try:
        with urllib.request.urlopen(req, timeout=15) as r:  # noqa: S310 (feste https-Adresse)
            out = json.loads(r.read(20000).decode('utf-8', 'replace'))
    except OSError as e:
        raise Fehler(f'DeepL nicht erreichbar oder Schlüssel abgelehnt: {str(e)[:100]}') from None
    except ValueError:
        raise Fehler('DeepL hat unlesbar geantwortet.') from None
    n, grenze = out.get('character_count'), out.get('character_limit')
    tarif = 'DeepL API Free' if c['api_key'].endswith(':fx') else 'DeepL API Pro'
    if isinstance(n, int) and isinstance(grenze, int) and grenze > 0:
        return f'Verbunden ({tarif}). Diesen Monat {n:,} von {grenze:,} Zeichen genutzt.'.replace(',', '.')
    return f'Verbunden ({tarif}).'


def letterxpress_balance(c: dict | None) -> float | None:
    """Guthaben bei Letterxpress abfragen (nichts wird gedruckt oder verschickt); None, wenn die Antwort keinen Betrag enthält."""
    if not c:
        raise Fehler('Letterxpress ist nicht eingerichtet (Einrichtung → Verbindungen → Letterxpress).')
    import urllib.request
    body = json.dumps({'auth': {'username': c['username'], 'apikey': c['api_key'], 'mode': c.get('modus', 'test')}}).encode()
    req = urllib.request.Request(LXP_URL + '/balance', data=body, method='GET', headers={'Accept': 'application/json', 'Content-Type': 'application/json'})
    try:
        with urllib.request.urlopen(req, timeout=15) as r:  # noqa: S310 (feste https-Adresse)
            out = json.loads(r.read(20000).decode('utf-8', 'replace'))
    except OSError as e:
        raise Fehler(f'Letterxpress nicht erreichbar oder Zugangsdaten abgelehnt: {str(e)[:100]}') from None
    except ValueError:
        raise Fehler('Letterxpress hat unlesbar geantwortet.') from None
    data = out.get('data') if isinstance(out, dict) and isinstance(out.get('data'), dict) else {}
    bal = data.get('balance')
    return float(bal) if isinstance(bal, (int, float)) and not isinstance(bal, bool) else None


def _balance_record(key: str, value: float | None) -> None:
    """Letzten abgerufenen Wert samt Zeit merken (Anzeige auf der Verbindungsseite)."""
    try:
        old = json.loads((STATE / 'status.json').read_text(encoding='utf-8'))
    except (OSError, ValueError):
        old = {}
    g = old.get('guthaben', {})
    alt = g.get(key) if isinstance(g.get(key), dict) else {}
    g[key] = {'wert': value, 'zeit': int(time.time())} | ({'gewarnt': alt['gewarnt']} if 'gewarnt' in alt else {})
    old['guthaben'] = g
    _write(STATE / 'status.json', old, 0o644)


def guthaben_lauf(mail=None) -> list[str]:
    """Einmal am Tag (praxisherz-guthaben.timer): Guthaben bei seven.io und Letterxpress abfragen und merken; unter der Schwelle
    (grenzen.guthaben_sms/guthaben_briefe, in Euro) geht je Unterschreitung eine E-Mail an grenzen.mail. Liefert die Namen der gewarnten Dienste."""
    mail = mail or send_mail
    gewarnt = []
    with sperre():
        config = load()
        g = grenzen_mod.normal(config.get('grenzen'))
        for feld, (key, name) in grenzen_mod.GUTHABEN.items():
            c = config.get(key)
            if not c:
                continue
            try:
                wert = sms_balance(c) if key == 'sms' else letterxpress_balance(c)
                if key != 'sms':
                    _balance_record(key, wert)
            except Fehler:
                continue          # Anbieter nicht erreichbar: morgen wieder, der letzte Wert bleibt stehen
            try:
                st = json.loads((STATE / 'status.json').read_text(encoding='utf-8'))
            except (OSError, ValueError):
                continue
            eintrag = st.get('guthaben', {}).get(key)
            if not isinstance(eintrag, dict):
                continue
            niedrig = grenzen_mod.guthaben_niedrig(wert, g[feld])
            if not niedrig:
                if eintrag.pop('gewarnt', None) is not None:
                    _write(STATE / 'status.json', st, 0o644)
                continue
            if eintrag.get('gewarnt') or not g['mail'] or not mail_system(config):
                continue
            try:
                mail(mail_system(config), [g['mail']], *grenzen_mod.guthaben_mail(name, float(wert), g[feld]))
            except Fehler:
                continue          # Versand gescheitert: beim nächsten Lauf erneut
            eintrag['gewarnt'] = int(time.time())
            _write(STATE / 'status.json', st, 0o644)
            gewarnt.append(name)
    return gewarnt


def test_letterxpress(c: dict | None) -> str:
    """Zugangsdaten prüfen (Guthaben abfragen); es wird nichts gedruckt oder verschickt."""
    bal = letterxpress_balance(c)
    _balance_record('letterxpress', bal)
    betrieb = 'Live (echter Postversand)' if c.get('modus') == 'live' else 'Test (nichts wird verschickt)'
    return 'Verbunden' + (f'. Guthaben: {bal:.2f} €' if bal is not None else '') + f'. Betrieb: {betrieb}.'


def balance_letterxpress(c: dict | None) -> str:
    bal = letterxpress_balance(c)
    _balance_record('letterxpress', bal)
    return f'Guthaben bei Letterxpress: {bal:.2f} €.' if bal is not None else 'Letterxpress hat kein Guthaben gemeldet.'


def sms_zugang(config: dict) -> dict | None:
    """Weg für SMS: das eigene Gerät (samt seven.io als Ersatz, wenn gewünscht), sonst seven.io; None = kein Versand eingerichtet."""
    g, seven = config.get('sms_geraet'), config.get('sms')
    if g and g.get('an'):
        return {'anbieter': 'geraet', 'geraet': g, 'ersatz': seven if g.get('ersatz') else None}
    return seven or None


def set_sms_geraet(config: dict, d: dict) -> None:
    try:
        config['sms_geraet'] = sms_geraet.einstellen(config.get('sms_geraet'), d)
    except sms_geraet.Fehler as e:
        raise Fehler(str(e)) from None


def _sms_call(c: dict, path: str, payload: dict | None) -> dict:
    import urllib.request
    data = json.dumps(payload).encode() if payload is not None else None
    req = urllib.request.Request(SMS_URL + path, data=data, method='POST' if payload is not None else 'GET',
                                 headers={'X-Api-Key': c['api_key'], 'Accept': 'application/json', 'Content-Type': 'application/json', 'SentWith': 'Praxisherz'})
    try:
        with urllib.request.urlopen(req, timeout=15) as r:  # noqa: S310 (feste https-Adresse)
            body = r.read(20000).decode('utf-8', 'replace')
    except OSError as e:
        raise Fehler(f'seven.io nicht erreichbar oder Schlüssel abgelehnt: {str(e)[:100]}') from None
    try:
        out = json.loads(body)
    except ValueError:
        out = body.strip()
    return out if isinstance(out, dict) else {'wert': out}


def sms_balance(c: dict | None) -> float | None:
    """Guthaben bei seven.io abfragen (es wird nichts verschickt) und samt Zeit merken; None, wenn kein Betrag gemeldet wird."""
    if not c:
        raise Fehler('SMS ist nicht eingerichtet (Einrichtung → Verbindungen → SMS).')
    bal = _sms_betrag(_sms_call(c, 'balance', None))
    _balance_record('sms', bal)
    return bal


def _sms_betrag(antwort: dict) -> float | None:
    """Betrag aus der Antwort von seven.io lesen: Zahl, Text („20.50“, „20,50“) oder Objekt mit amount/balance/value."""
    wert = antwort.get('wert') if 'wert' in antwort else next((antwort[k] for k in ('amount', 'balance', 'value', 'credit') if k in antwort), None)
    if isinstance(wert, dict):
        return _sms_betrag(wert)
    if isinstance(wert, bool):
        return None
    if isinstance(wert, (int, float)):
        return float(wert)
    if isinstance(wert, str):
        try:
            return float(wert.strip().replace('€', '').replace(',', '.'))
        except ValueError:
            return None
    return None


def test_sms(c: dict | None) -> str:
    bal = sms_balance(c)
    return 'Schlüssel von seven.io akzeptiert (keine SMS gesendet).' + (f' Guthaben: {bal:.2f} €.' if bal is not None else '')


def balance_sms(c: dict | None) -> str:
    bal = sms_balance(c)
    return f'Guthaben bei seven.io: {bal:.2f} €.' if bal is not None else 'seven.io hat kein Guthaben gemeldet.'


def send_sms(c: dict | None, to: str, text: str, *, kennung: str = '', zettel=None, alter: float | None = None) -> str:
    """Eine SMS über die zentrale Verbindung (nur kurzer Text, keine Patientendaten). Liefert den Weg: geraet | seven.

    Der Nachrichten-Dienst gibt kennung (geht über das eigene Gerät nie doppelt hinaus), zettel (Bremse, Wiederholung) und alter (Sekunden
    seit dem Auftrag) mit; ohne sie ist es eine eilige SMS (Anmeldecode, Test). seven.io springt nur ein, wenn das Gerät die SMS sicher nicht
    verschickt hat. sms_geraet.Unterwegs (angenommen, noch nicht draußen) geht an den Aufrufer."""
    if not c:
        raise Fehler('SMS ist nicht eingerichtet (Einrichtung → Verbindungen → SMS).')
    if not isinstance(to, str) or not SMS_NUMBER.match(to):
        raise Fehler('Handynummer bitte im Format +491701234567 angeben.')
    if not isinstance(text, str) or not text.strip() or len(text) > 320 or CONTROL.search(text.replace('\n', ' ')):
        raise Fehler('SMS-Text ungültig.')
    if c.get('anbieter') == 'geraet':
        try:
            sms_geraet.senden(c['geraet'], to, text, kennung, m=zettel, eilig=zettel is None)
            return 'geraet'
        except sms_geraet.Fehler as e:
            if not e.sicher or not c.get('ersatz') or (alter is not None and alter < sms_geraet.GEDULD and not e.bremse):
                raise Gebremst(str(e)) if e.bremse else Fehler(str(e)) from None
        c = c['ersatz']
    payload = {'to': to, 'text': text}
    if c.get('absender'):
        payload['from'] = c['absender']
    r = _sms_call(c, 'sms', payload)
    if str(r.get('success', '')) != '100':
        raise Fehler(f'seven.io hat die SMS nicht angenommen (Antwort {str(r.get("success", r))[:40]}).')
    return 'seven'


def _stick_auftrag(entfernen: bool) -> str:
    try:
        return sms_stick.auftrag(entfernen)
    except sms_geraet.Fehler as e:
        raise Fehler(str(e)) from None


def test_sms_send(c: dict | None, to: str) -> str:
    weg = send_sms(c, to, 'Praxisherz: Testnachricht. Es ist nichts weiter zu tun.')
    return f'Test-SMS an {to} verschickt' + (
        ' (über das eigene Gerät).' if weg == 'geraet' else ' (über seven.io, das eigene Gerät hat nicht geklappt).' if c.get('ersatz') else '.')


ZEITEN_MAX = 450_000                                     # reicht auch für alle erlaubten Schließungen, Praxen und Dienste zusammen (Extremfall knapp 390 000)
TEXTE_MAX = 60_000
# Felder des Pakets aus Zeiten::paket (PHP) – gleich halten, sonst wird jedes Paket abgelehnt (Test test_felder_wie_php).
ZEITEN_FELDER = {'format', 'stand', 'praxis', 'woche', 'ereignisse', 'praxen', 'dienste', 'notdienst', 'notruf', 'feiertage', 'vertreten', 'zu', 'anfragen'}


def set_zeiten(config: dict, d: dict) -> None:
    """Öffnungszeiten, Schließungen und Feiertage aus Praxis → Öffnungszeiten (keine Geheimnisse, keine Patientendaten).
    Das Webinterface rechnet alles aus; hier wird nur der Aufbau geprüft und die Größe begrenzt, dann an die Module verteilt."""
    if not isinstance(d, dict) or set(d) - ZEITEN_FELDER or d.get('format') != 1:
        raise Fehler('Öffnungszeiten: Aufbau ungültig.')
    if not isinstance(d.get('stand'), str) or not re.fullmatch(r'[0-9a-f]{16,64}', d['stand']):
        raise Fehler('Öffnungszeiten: Stand ungültig.')
    if not isinstance(d.get('woche'), dict) or not isinstance(d.get('ereignisse'), list) or len(d['ereignisse']) > 150:
        raise Fehler('Öffnungszeiten: Aufbau ungültig.')
    if any(not isinstance(e, dict) for e in d['ereignisse']):
        raise Fehler('Öffnungszeiten: Aufbau ungültig.')
    if len(json.dumps(d, ensure_ascii=False)) > ZEITEN_MAX:
        raise Fehler('Öffnungszeiten: zu viele Einträge.')
    config['zeiten'] = d


FRISTEN_MAX = 300
FRISTEN_SCHLUESSEL = re.compile(r'[a-z0-9-]{1,30}\.[a-z0-9_-]{1,40}')
FRISTEN_WERT_MAX = 36500


def fristen_pruefen(d) -> dict:
    """Paket aus Fristen::paket (PHP): {"format": 1, "stand", "werte": {"<modul>.<name>": {"wert", "ab", "vorher"}}}. Nur Zahlen; im Zweifel ablehnen."""
    def zahl(x, hoechstens: int) -> bool:
        return type(x) is int and 0 <= x <= hoechstens

    if not isinstance(d, dict) or set(d) != {'format', 'stand', 'werte'} or type(d['format']) is not int or d['format'] != 1:
        raise Fehler('Löschfristen: Aufbau ungültig.')
    if not isinstance(d['stand'], str) or not re.fullmatch(r'[0-9a-f]{16,64}', d['stand']):
        raise Fehler('Löschfristen: Stand ungültig.')
    if not isinstance(d['werte'], dict) or len(d['werte']) > FRISTEN_MAX:
        raise Fehler('Löschfristen: Aufbau ungültig.')
    for k, e in d['werte'].items():
        if not isinstance(k, str) or not FRISTEN_SCHLUESSEL.fullmatch(k) or not isinstance(e, dict) or set(e) != {'wert', 'ab', 'vorher'}:
            raise Fehler('Löschfristen: Aufbau ungültig.')
        if not zahl(e['wert'], FRISTEN_WERT_MAX) or not zahl(e['ab'], 9_999_999_999) or not (e['vorher'] is None or zahl(e['vorher'], FRISTEN_WERT_MAX)):
            raise Fehler('Löschfristen: Wert ungültig.')
    return d


def set_fristen(d: dict) -> None:
    _write(FRISTEN, fristen_pruefen(d), 0o600)


def fristen_fuer_module() -> dict:
    """Was jedes Modul bekommt. Ruht, solange nach dem Zurückspielen niemand bestätigt hat oder die eigene Datei nicht stimmt: Dann wird nichts gelöscht."""
    ruht = os.path.lexists(FRISTEN_RUHEN)
    try:
        d = fristen_pruefen(json.loads(FRISTEN.read_text(encoding='utf-8')))
    except FileNotFoundError:
        d = {'stand': '', 'werte': {}}                     # noch nie etwas eingestellt: Jedes Modul bleibt bei seinen bisherigen Fristen
    except (OSError, ValueError, Fehler):
        d, ruht = {'stand': '', 'werte': {}}, True
    return {'format': 1, 'stand': d['stand'], 'werte': d['werte'], 'ruht': ruht}


# Felder des Pakets aus Texte::paket (PHP) – gleich halten (Test test_texte.py).
TEXTE_FELDER = {'format', 'stand', 'liste', 'fest', 'signatur', 'praxis', 'rueck', 'nennen', 'uebernommen'}
# Was Nachrichten nennen dürfen (Texte::NENNEN).
TEXTE_NENNEN = {'name', 'termin', 'erinnerung'}


def set_texte(config: dict, d: dict) -> None:
    """Texte und Signatur aus Praxis → Texte und Signatur (nur Vorlagen mit Platzhaltern, keine Patientendaten): Aufbau und Größe prüfen, dann verteilen."""
    if not isinstance(d, dict) or set(d) != TEXTE_FELDER or d['format'] != 1 or not isinstance(d['liste'], list) or len(d['liste']) > 200:
        raise Fehler('Texte und Signatur: Aufbau ungültig.')
    if not isinstance(d['stand'], str) or not re.fullmatch(r'[0-9a-f]{32}', d['stand']) or not isinstance(d['signatur'], str) or not isinstance(d['praxis'], dict):
        raise Fehler('Texte und Signatur: Aufbau ungültig.')
    if any(not isinstance(t, dict) for t in d['liste']) or not isinstance(d['fest'], dict) or not isinstance(d['uebernommen'], list):
        raise Fehler('Texte und Signatur: Aufbau ungültig.')
    if not isinstance(d['nennen'], list) or any(not isinstance(n, str) or n not in TEXTE_NENNEN for n in d['nennen']):
        raise Fehler('Texte und Signatur: Aufbau ungültig.')
    if type(d['rueck']) is not int or not 0 <= d['rueck'] <= 30:      # Sekunden „Rückgängig“ nach dem Verschicken
        raise Fehler('Texte und Signatur: Aufbau ungültig.')
    if len(json.dumps(d, ensure_ascii=False)) > TEXTE_MAX:
        raise Fehler('Texte und Signatur: zusammen zu lang.')
    config['texte'] = d


BRIEFKOPF_MAX = 300_000                                  # Bytes des Logos (Base64 passt damit in eine Formularanfrage der Basis)
BRIEFKOPF_ARTEN = {'png': b'\x89PNG\r\n\x1a\n', 'jpeg': b'\xff\xd8\xff'}


def set_briefkopf(config: dict, d: dict) -> None:
    """Praxislogo für den Briefkopf (Einrichtung → Praxisdaten): PNG oder JPEG, an Module mit der Verbindung „briefkopf“ verteilt.
    Geprüft werden nur Art, Größe und Dateianfang; das Bild wird hier nie geöffnet oder umgerechnet."""
    if not isinstance(d, dict):
        raise Fehler('Praxislogo: Aufbau ungültig.')
    if d.get('entfernen'):
        config['briefkopf'] = None
        return
    typ, daten = d.get('typ'), d.get('daten')
    if typ not in BRIEFKOPF_ARTEN or not isinstance(daten, str) or len(daten) > BRIEFKOPF_MAX * 4 // 3 + 8:
        raise Fehler('Praxislogo: nur PNG oder JPEG bis 300 KB.')
    try:
        roh = base64.b64decode(daten, validate=True)
    except (ValueError, binascii.Error):
        raise Fehler('Praxislogo: Datei nicht lesbar.') from None
    if not roh.startswith(BRIEFKOPF_ARTEN[typ]) or len(roh) > BRIEFKOPF_MAX:
        raise Fehler('Praxislogo: nur PNG oder JPEG bis 300 KB.')
    config['briefkopf'] = {'typ': typ, 'daten': base64.b64encode(roh).decode('ascii'), 'stand': hashlib.sha256(roh).hexdigest()[:16], 'groesse': len(roh)}


def set_target(config: dict, d: dict) -> None:
    if not isinstance(d, dict):
        raise Fehler('Ziel ungültig.')
    old = next((t for t in config['ablage'] if t['id'] == d.get('id')), {})
    merged = {**d}
    if d.get('art') == 'smb' and not d.get('passwort') and not d.get('gast'):
        merged['passwort'] = old.get('passwort', '')
    if d.get('art') == 'sftp':
        # Der Serverschlüssel kommt nur über „abrufen und übernehmen“ (Fingerabdruck geprüft), nie mit dem Formular.
        merged['hostkey'] = old.get('hostkey', '') if old.get('host') == d.get('host') and old.get('port', 22) == d.get('port', 22) else ''
    target = ablage.check_target(merged)
    if not old and len(config['ablage']) >= 20:
        raise Fehler('Höchstens 20 Ziele.')
    config['ablage'] = [t for t in config['ablage'] if t['id'] != target['id']] + [target]
    config['ablage'].sort(key=lambda t: t['id'])


# ---- Verteilen ---------------------------------------------------------------------------------------------------
def registry() -> list[dict]:
    try:
        return manifest.registry_lesen(MODULES)['modules']
    except manifest.Unsicher as e:
        raise Fehler(str(e)) from e


def _group_exists(name: str) -> bool:
    if not CHOWN:
        return True
    try:
        grp.getgrnam(name)
        return True
    except KeyError:
        return False


def _eigener_ordner(path: Path, user: str, group: str | None) -> None:
    """Unterordner in einem Ordner anlegen, den ein Modul-Benutzer beschreiben darf: Rechte und Besitzer nur am Ordner selbst.

    Liegt dort ein Verweis oder etwas anderes als ein Ordner, wird nichts geändert (sonst bekäme das Modul das Ziel des Verweises geschenkt)."""
    try:
        os.mkdir(path, 0o2770)
    except FileExistsError:
        pass
    try:
        fd = os.open(path, os.O_RDONLY | os.O_DIRECTORY | os.O_NOFOLLOW)
    except OSError as e:
        raise Fehler(f'{path.name} ist kein Ordner (Verweis?), nichts verteilt.') from e
    try:
        os.fchmod(fd, 0o2770)
        if group:
            os.fchown(fd, pwd.getpwnam(user).pw_uid, grp.getgrnam(group).gr_gid)
    finally:
        os.close(fd)


# ---- Zugang je Modul (Einrichtung → T2med → Zugang je Modul) -----------------------------------------------------
# Drei unabhängige Haken je Modul (Entscheidung des Nutzers 21.12.2026): „gdt“ (Dateien über den Agent), „aufruf“ (FHIR mit Aufruf aus der Akte)
# und „ohne“ (Device Flow, nur mit eingetragener Freigabe durch T2med für genau dieses Modul). Beide Aufrufe können nebeneinander an sein; beim
# Zurückschreiben nehmen die Module FHIR, sonst Device Flow, sonst GDT (PraxisherzRueckweg der Modulhilfe).
# „weg“ wird nur noch abgeleitet (gdt = ausschließlich GDT), für Module mit älterer Fassung. Fehlt das Feld „gdt“ (gespeichert vor dieser
# Fassung), gilt „weg“: gdt heißt NUR GDT, auch wenn daneben noch aufruf = true steht. Gleich gerechnet in core/php/T2medZugang.php.
ZUGANG_WEGE = ('fhir', 'gdt')
ZUGANG_DATUM = re.compile(r'^20\d\d-(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])$')
# Ohne eigene Wahl: nur GDT; die FHIR-Wege schaltet die Praxis ein, wenn T2med sie freigegeben hat (gleich T2medZugang::VORGABE).
ZUGANG_VORGABE = {'weg': 'gdt', 'gdt': True, 'aufruf': False, 'ohne': False, 'freigabe': ''}
ZUGANG_AUS = ('auswertung',)          # ohne eigene Wahl kein Aufruf (gleich T2medZugang::AUS)


def _zugang_haken(z: dict) -> tuple[bool, bool]:
    """(gdt, aufruf) aus einem gespeicherten Eintrag; ohne Feld „gdt“ entscheidet das frühere Feld „weg“."""
    if 'gdt' in z:
        return z['gdt'] is True, z.get('aufruf') is True
    if z.get('weg') == 'gdt':
        return True, False
    return False, z.get('aufruf', True) is True


def zugang_von(config: dict, mid: str) -> dict:
    """Gewählter Zugang eines Moduls: drei unabhängige Haken; „ohne“ ist nur mit eingetragener Freigabe wirksam.
    Solange die T2med-API gesperrt ist (t2med_api), bleibt davon nur GDT, auch für Module, die bisher nur FHIR hatten: Sonst stünden sie ohne jeden Weg da.
    Die gespeicherte Wahl gilt nach dem Freischalten wieder. Gleich gerechnet in Connections::zugangGesperrt."""
    roh = (config.get('t2med_zugang') or {}).get(mid) or ({'gdt': False, 'aufruf': False} if mid in ZUGANG_AUS else ZUGANG_VORGABE)
    gdt, aufruf = _zugang_haken(roh)
    freigabe = roh.get('freigabe') or ''
    if not t2med_api.frei(config):
        gdt = gdt or aufruf or bool(roh.get('ohne') and freigabe)
        return {'weg': 'gdt' if gdt else 'fhir', 'gdt': gdt, 'aufruf': False, 'ohne': False, 'freigabe': freigabe}
    return {'weg': 'gdt' if gdt and not aufruf else 'fhir', 'gdt': gdt, 'aufruf': aufruf, 'ohne': bool(roh.get('ohne') and freigabe), 'freigabe': freigabe}


def set_zugang(config: dict, d: dict, grau: bool = False) -> None:
    """Wahl je Modul prüfen und übernehmen. Nur Module, die eine T2med-Verbindung anmelden; unbekannte Schlüssel werden abgelehnt.
    grau = Das Formular zeigte FHIR gesperrt (die Haken fehlen dann im Auftrag), auch wenn inzwischen freigeschaltet ist."""
    if not isinstance(d, dict) or len(d) > 40:
        raise Fehler('Zugang je Modul: Aufbau ungültig.')
    erlaubt = {m['module']['id'] for m in registry() if any(c['id'] in ('t2med', 't2med_geraet') for c in m.get('connections', []))}
    neu = {}
    for mid, z in d.items():
        if mid not in erlaubt:
            raise Fehler(f'Zugang je Modul: {str(mid)[:30]} nutzt keine T2med-Verbindung.')
        if not isinstance(z, dict) or set(z) - set(ZUGANG_VORGABE):
            raise Fehler(f'Zugang je Modul ({mid}): Aufbau ungültig.')
        weg, freigabe = z.get('weg', 'fhir'), z.get('freigabe', '')
        if weg not in ZUGANG_WEGE or not isinstance(z.get('gdt', False), bool):
            raise Fehler(f'Zugang je Modul ({mid}): Weg ist FHIR oder GDT.')
        if not isinstance(freigabe, str) or (freigabe and not ZUGANG_DATUM.match(freigabe)):
            raise Fehler(f'Zugang je Modul ({mid}): Datum der Freigabe im Format JJJJ-MM-TT.')
        if z.get('ohne') is True and not freigabe:
            raise Fehler(f'Zugang je Modul ({mid}): „Ohne Aufruf“ erst mit dem Datum der Freigabe durch T2med.')
        gdt, aufruf = _zugang_haken({'aufruf': False, **z})
        neu[mid] = {'weg': 'gdt' if gdt and not aufruf else 'fhir', 'gdt': gdt, 'aufruf': aufruf, 'ohne': z.get('ohne') is True, 'freigabe': freigabe}
    if grau or not t2med_api.frei(config):                # Nur GDT ändert sich, die frühere Wahl für FHIR bleibt gespeichert. GDT aus heißt hier: dieses Modul gar nicht.
        for mid, z in neu.items():
            alt = (config.get('t2med_zugang') or {}).get(mid)
            alt = alt if isinstance(alt, dict) and z['gdt'] else ZUGANG_VORGABE
            aufruf = _zugang_haken(alt)[1]
            z.update(weg='gdt' if z['gdt'] and not aufruf else 'fhir', aufruf=aufruf, ohne=alt.get('ohne') is True, freigabe=alt.get('freigabe') or '')
    config['t2med_zugang'] = neu


def kontakt_einstellung(config: dict) -> dict:
    """Rückfrage vor dem Ändern von Kontaktdaten, wenn T2med keine Versionsnummer liefert: an, solange niemand sie ausdrücklich ausgeschaltet hat."""
    e = config.get('t2med_kontakt') or {}
    wer, wann = e.get('wer'), e.get('wann')
    return {'rueckfrage': e.get('rueckfrage') is not False, 'wer': wer if isinstance(wer, str) else '', 'wann': wann if isinstance(wann, int) else 0}


def set_kontakt(config: dict, d: dict) -> None:
    if not isinstance(d, dict) or set(d) != {'rueckfrage', 'wer'} or not isinstance(d['rueckfrage'], bool) or not isinstance(d['wer'], str) \
            or not 0 < len(d['wer']) <= 80 or CONTROL.search(d['wer']):
        raise Fehler('Neue Kontaktdaten in T2med: Aufbau ungültig.')
    if d['rueckfrage'] == kontakt_einstellung(config)['rueckfrage'] and config.get('t2med_kontakt'):
        return                                          # nichts geändert: der Vermerk nennt weiter, wer es so eingestellt hat
    config['t2med_kontakt'] = {'rueckfrage': d['rueckfrage'], 'wer': d['wer'], 'wann': int(time.time())}


def _bisheriger_schluessel(config: dict, mid: str) -> str:
    """Lässt sich der API-Schlüssel gerade nicht entschlüsseln, arbeitet das Modul mit seiner bisherigen Kopie weiter."""
    if 't2med.api_key' not in (config.get('verschlossen') or {}):
        return ''
    try:
        key = json.loads((ETC / 'module' / f'{mid}.json').read_text(encoding='utf-8'))['t2med']['api_key']
    except (OSError, ValueError, KeyError, TypeError):
        return ''
    return key if isinstance(key, str) else ''


def distribute(config: dict) -> list[str]:
    """Dateien je Modul und für den Netzwerkspeicher schreiben. Liefert Hinweise (z. B. fehlende Benutzer)."""
    notes = []
    _write(ETC / 'ablage.json', {'ziele': config['ablage']}, 0o640, 'ph-ablage' if _group_exists('ph-ablage') else None)
    wanted = set()
    senden = []                                         # Module mit Nachrichten-Ausgang (Verbindung „nachrichten“)
    fragen = []                                         # Module mit KI-Ausgang (Verbindung „ki“)
    fristen = fristen_fuer_module()
    for m in registry():
        mid = m['module']['id']
        group = f'ph-{mid}'
        if not _group_exists(group):
            notes.append(f'{mid}: Benutzer {group} fehlt, nichts verteilt.')
            continue
        key = KEYS / f'{mid}.key'
        if not key.exists():
            _write(key, secrets.token_hex(32) + '\n', 0o640, group)
        ids = [c['id'] for c in m.get('connections', [])]
        out: dict = {'fristen': fristen}                  # für jedes Modul, auch ohne Verbindungen: Ohne diese Angabe löscht es nichts
        zugang = zugang_von(config, mid)
        if 't2med' in ids or 't2med_geraet' in ids:
            out['t2med_zugang'] = {k: zugang[k] for k in ('weg', 'gdt', 'aufruf', 'ohne')}
            if zugang['gdt']:
                # GDT-Weg: Ergebnisse (Satzart 6310 mit PDF) legt das Modul in seinen Ordner unter /var/spool/praxisherz/arbeitsplatz,
                # die Basis (Gruppe ph-core) gibt sie dem Agent des Arbeitsplatzes (wie die Hinweise der Verbindung „arbeitsplatz“).
                try:
                    ARBEITSPLATZ_SPOOL.mkdir(mode=0o755, parents=True, exist_ok=True)
                    _eigener_ordner(ARBEITSPLATZ_SPOOL / mid, group, 'ph-core' if CHOWN and _group_exists('ph-core') else None)
                    out['t2med_zugang']['ordner'] = str(ARBEITSPLATZ_SPOOL / mid)
                except (Fehler, OSError) as e:
                    notes.append(f'{mid}: Ordner für GDT-Ergebnisse nicht anlegbar ({getattr(e, "strerror", None) or e})')
        if 't2med' in ids and config['t2med'] and t2med_api.frei(config) and (zugang['weg'] == 'fhir' or zugang['ohne']):
            out['t2med'] = {**config['t2med'], 'api_key': config['t2med'].get('api_key') or _bisheriger_schluessel(config, mid),
                            'kontakt_rueckfrage': kontakt_einstellung(config)['rueckfrage']}   # nur GDT: keine FHIR-Zugangsdaten
        if 't2med_geraet' in ids and config.get('t2med') and config.get('t2med_geraet') and zugang['ohne']:
            g = config['t2med_geraet']
            out['t2med_geraet'] = {'datei': str(ZUGANG / f'{mid}.json'), 'client_id': g.get('client_id', ''),
                                   'lanr': g.get('lanr', ''), 'bsnr': g.get('bsnr', '')}
        if 'postfaecher' in ids:
            # Postfächer zum Empfangen (E-Mail und KIM) mit Zugang: nur für das Modul, das sie abruft (Dokumente).
            postfaecher_uebernehmen(config, mid)
            out['postfaecher'] = {'faecher': config.get('postfaecher') or []}
        if 'mail' in ids and config['mail']:
            out['mail'] = config['mail']
        if 'letterxpress' in ids and config.get('letterxpress'):
            g = grenzen_mod.normal(config.get('grenzen'))
            out['letterxpress'] = {**config['letterxpress'], 'grenze': {'briefe': g['briefe'], 'warnung': g['warnung'], 'mail': g['mail']}}
        if 'uebersetzung' in ids and config.get('uebersetzung'):
            out['uebersetzung'] = {**config['uebersetzung'], 'url': deepl_url(config['uebersetzung']['api_key'])}
        if 'zeiten' in ids and config.get('zeiten'):
            out['zeiten'] = config['zeiten']
        if 'texte' in ids and config.get('texte'):
            out['texte'] = config['texte']
        if 'briefkopf' in ids and config.get('briefkopf'):
            out['briefkopf'] = config['briefkopf']
        if 'uebersetzung_lokal' in ids and (lokal := uebersetzung_lokal.fuer_modul()):
            out['uebersetzung_lokal'] = lokal
        if 'ablage' in ids:
            spool = SPOOL / mid
            spool.mkdir(mode=0o2770, parents=True, exist_ok=True)
            os.chmod(spool, 0o2770)
            if CHOWN and _group_exists('ph-ablage'):
                shutil.chown(spool, group, 'ph-ablage')
            inbox = spool / 'eingang'
            # eingang: Rückweg; holen/geholt: Lesezugriff (Anfragen des Moduls und zurückgeholte Dateien, siehe ablage.holen).
            # Der Ordner darüber gehört dem Modul – deshalb nie durch einen Verweis hindurch Rechte setzen.
            try:
                for name in ('eingang', 'holen', 'geholt'):
                    _eigener_ordner(spool / name, group, 'ph-ablage' if CHOWN and _group_exists('ph-ablage') else None)
            except Fehler as e:
                notes.append(f'{mid}: {e}')
                continue
            out['ablage'] = {'ausgang': str(spool), 'eingang': str(inbox), 'holen': str(spool / 'holen'), 'geholt': str(spool / 'geholt'),
                             'ziele': [{'id': t['id'], 'name': t['name']} for t in config['ablage']]}
        if 'nachrichten' in ids:
            # Ausgang für SMS und E-Mail: das Modul legt Aufträge ab, ph-nachrichten verschickt sie mit den Zugängen der Basis.
            ausgang = NACHRICHTEN_SPOOL / mid
            ausgang.mkdir(mode=0o2770, parents=True, exist_ok=True)
            os.chmod(ausgang, 0o2770)
            if CHOWN and _group_exists('ph-nachrichten'):
                shutil.chown(ausgang, group, 'ph-nachrichten')
            out['nachrichten'] = {'ausgang': str(ausgang), 'sms': bool(sms_zugang(config)), 'mail': bool(config.get('mail')),
                                  # Absenderadressen ohne Zugangsdaten und die für dieses Modul eingestellte ('' = erste Verbindung)
                                  'konten': mail_konten(config), 'standard': mail_wahl_normal(config.get('mail_wahl'))['module'].get(mid, '')}
            senden.append(mid)
        if 'ki' in ids:
            # Ausgang für KI-Aufträge: das Modul legt Anweisung und Text ab, ph-ki fragt den Anbieter mit den Zugängen der Basis.
            # Das Modul erfährt nur Kennung, Name und Modelle der Anbieter, nie Adresse oder Schlüssel.
            try:
                KI_SPOOL.mkdir(mode=0o755, parents=True, exist_ok=True)
                _eigener_ordner(KI_SPOOL / mid, group, 'ph-ki' if CHOWN and _group_exists('ph-ki') else None)
                out['ki'] = {'ausgang': str(KI_SPOOL / mid), 'anbieter': ki_dienst.fuer_modul(config.get('ki'))}
                fragen.append(mid)
            except (Fehler, OSError) as e:
                notes.append(f'{mid}: Ordner für KI-Aufträge nicht anlegbar ({getattr(e, "strerror", None) or e})')
        if 'google_beitraege' in ids:
            # Beiträge im Google-Unternehmensprofil: das Modul legt die gewünschten Beiträge in seinem Ordner ab (auftrag.json),
            # praxisherz-google-beitraege überträgt sie mit dem Zugang der Basis und schreibt den Stand nach /etc/praxisherz/verbindungen/google/<id>.json.
            try:
                GOOGLE_SPOOL.mkdir(mode=0o755, parents=True, exist_ok=True)
                _eigener_ordner(GOOGLE_SPOOL / mid, group, group if CHOWN else None)
                ordner_da = True
            except OSError as e:   # die übrigen Verbindungen des Moduls bleiben davon unberührt
                notes.append(f'{mid}: Ordner für Google-Beiträge nicht anlegbar ({e.strerror or e})')
                ordner_da = False
            except Fehler as e:
                notes.append(f'{mid}: {e}')
                ordner_da = False
            if ordner_da:
                g = config.get('google') or {}
                out['google_beitraege'] = {'ordner': str(GOOGLE_SPOOL / mid), 'stand': str(GOOGLE_STAND / f'{mid}.json'),
                                           'verbunden': bool(g.get('ort')), 'titel': g.get('titel', '')}
        if 'arbeitsplatz' in ids:
            # Hinweise an Arbeitsplätze (z. B. „Anruf: Akte öffnen“): Ordner gehört dem Modul, Gruppe ph-core darf lesen (2770).
            try:
                ARBEITSPLATZ_SPOOL.mkdir(mode=0o755, parents=True, exist_ok=True)
                _eigener_ordner(ARBEITSPLATZ_SPOOL / mid, group, 'ph-core' if CHOWN and _group_exists('ph-core') else None)
                out['arbeitsplatz'] = {'ordner': str(ARBEITSPLATZ_SPOOL / mid)}
            except (Fehler, OSError) as e:
                notes.append(f'{mid}: Ordner für Hinweise an Arbeitsplätze nicht anlegbar ({getattr(e, "strerror", None) or e})')
        _write(ETC / 'module' / f'{mid}.json', out, 0o640, group)
        wanted.add(f'{mid}.json')
    for old in (ETC / 'module').glob('*.json') if (ETC / 'module').is_dir() else []:
        if old.name not in wanted:
            old.unlink()
    # Recall der Basis (Praxis → Recall): eigener Ausgang, in den nur ph-core schreibt.
    try:
        _eigener_ordner(NACHRICHTEN_SPOOL / 'recall', 'ph-core', 'ph-nachrichten' if CHOWN and _group_exists('ph-nachrichten') else None)
        senden.append('recall')
    except (Fehler, OSError) as e:
        notes.append(f'recall: Ordner für Nachrichten nicht anlegbar ({getattr(e, "strerror", None) or e})')
    # Zugänge für den Nachrichten-Dienst (nur ph-nachrichten liest sie) und die Liste der Module, deren Ausgang er abarbeitet.
    _write(ETC / 'nachrichten.json', {'sms': sms_zugang(config), 'sms_geraet': config.get('sms_geraet') or None, 'mail': config.get('mail') or None, 'module': sorted(senden),
                                      'mail_weitere': config.get('mail_weitere') or [], 'mail_wahl': mail_wahl_normal(config.get('mail_wahl')),
                                      'grenzen': grenzen_mod.normal(config.get('grenzen'))}, 0o640,
           'ph-nachrichten' if _group_exists('ph-nachrichten') else None)
    # Zugänge für den KI-Dienst (nur ph-ki liest sie), Reihenfolge und die Liste der Module, deren Ausgang er abarbeitet.
    g = grenzen_mod.normal(config.get('grenzen'))
    _write(ETC / 'ki.json', {**ki_dienst.fuer_dienst(config.get('ki'), fragen, config.get('zeiten')), 'grenze': g['ki']}, 0o640, 'ph-ki' if _group_exists('ph-ki') else None)
    geraet_verteilen(config)
    return notes


# ---- Device Flow (Anmeldung ohne Aufruf aus der Akte, vorbereitet) -----------------------------------------------
def _geraet_module(config: dict) -> list[str]:
    """Module, die das Zugangstoken bekommen: Verbindung „t2med_geraet“ und „ohne Aufruf“ mit Freigabe durch T2med."""
    try:
        return [m['module']['id'] for m in registry() if any(c['id'] == 't2med_geraet' for c in m.get('connections', []))
                and _group_exists(f"ph-{m['module']['id']}") and zugang_von(config, m['module']['id'])['ohne']]
    except (Fehler, OSError, ValueError, KeyError):
        return []


def geraet_verteilen(config: dict, token: str | None = None) -> None:
    """Zugangstoken an die Module mit „t2med_geraet“ verteilen. token None = das zuletzt geholte (root-eigen), sofern noch gültig."""
    g, t2 = config.get('t2med_geraet') or {}, config.get('t2med')
    datei = ETC / 't2med-zugang.json'
    if token:
        _write(datei, {'token': token, 'bis': int(g.get('zugang_bis') or 0)}, 0o600)
    else:
        try:
            alt = json.loads(datei.read_text(encoding='utf-8'))
            token = alt['token'] if int(alt.get('bis', 0)) > time.time() and g.get('refresh_token') else None
        except (OSError, ValueError, KeyError, TypeError):
            token = None
    if not (t2 and g.get('refresh_token') and t2med_api.frei(config)):
        token = None
        datei.unlink(missing_ok=True)
    t2med_geraet.zugang_schreiben(ZUGANG, _geraet_module(config), token, int(g.get('zugang_bis') or 0), (t2 or {}).get('base_url', ''),
                                  lambda pfad, daten, modus, gruppe: _write(pfad, daten, modus, gruppe if _group_exists(gruppe) else None))


def _geheim_stand(config: dict) -> None:
    """Hat sich geändert, was sich entschlüsseln lässt: Oberfläche und Module auf den Stand bringen."""
    neu = t2med_geheim.stand(ETC, config)
    try:
        alt = json.loads((STATE / 'status.json').read_text(encoding='utf-8')).get('t2med_speicher')
    except (OSError, ValueError, AttributeError):
        alt = None
    alt = alt if isinstance(alt, dict) else {'verschlossen': [], 'klartext': []}
    if neu == alt:
        return
    extra = {}
    if neu['verschlossen'] != alt.get('verschlossen'):
        try:
            extra['hinweise'] = distribute(config)
        except (Fehler, OSError, ValueError, KeyError) as e:       # die Erneuerung des Zugangs darf daran nicht scheitern
            extra['hinweise'] = [f'Verteilen an die Module fehlgeschlagen ({type(e).__name__}).']
    view(config, extra)


def _module_mit_api() -> bool:
    """Hat ein Modul noch Zugangsdaten der T2med-API?"""
    for datei in (ETC / 'module').glob('*.json'):
        try:
            d = json.loads(datei.read_text(encoding='utf-8'))
        except (OSError, ValueError):
            continue
        if isinstance(d, dict) and ('t2med' in d or 't2med_geraet' in d):
            return True
    return False


def geraet_lauf() -> None:
    """Minütlicher Lauf (praxisherz-t2med-geraet.timer): laufende Anmeldung abfragen, Zugangstoken rechtzeitig erneuern.
    Zuerst löscht er liegen gebliebene Ergebnisse von „Akte probelesen“ (akte_probe, spätestens nach 10 Minuten)
    und der Suche im KIM-Verzeichnis (kim_suche, 5 Minuten) und verschlüsselt, was vom T2med-Zugang noch im Klartext liegt (frühere Fassung, eingelesener Export)."""
    akte_probe.aufraeumen()
    kim_suche.aufraeumen()
    with sperre():
        config = load()
        if t2med_geheim.stand(ETC, config)['klartext']:
            save(config)
        _geheim_stand(config)
        if not t2med_api.frei(config):                   # gesperrt: nichts bei T2med fragen, ein noch gültiges Zugangstoken einziehen
            if (ETC / 't2med-zugang.json').exists() or any(ZUGANG.glob('*.json')):
                geraet_verteilen(config)
            if _module_mit_api():                        # z. B. aus einem eingelesenen Export der Einstellungen
                view(config, {'hinweise': distribute(config)})
            return
        g, t2 = config.get('t2med_geraet'), config.get('t2med')
        if not g or not t2:
            return
        vorher = json.dumps(g, sort_keys=True)
        try:
            token = t2med_geraet.abfragen(t2, g) if g.get('vorgang') else t2med_geraet.erneuern(t2, g, immer=not (ETC / 't2med-zugang.json').exists())
        except t2med_geraet.Fehler as e:
            g['fehler'] = str(e)[:300]
            token = None
        if json.dumps(g, sort_keys=True) != vorher:
            save(config)
            geraet_verteilen(config, token)
            view(config)



def fetch_certificate(base_url: str) -> str:
    """Zertifikat des T2med-Servers abrufen (ungeprüft; der Admin bestätigt es anhand des Fingerabdrucks)."""
    url = urllib.parse.urlparse(base_url)
    ctx = ssl.SSLContext(ssl.PROTOCOL_TLS_CLIENT)
    ctx.minimum_version = ssl.TLSVersion.TLSv1_2
    ctx.check_hostname = False
    ctx.verify_mode = ssl.CERT_NONE
    try:
        with socket.create_connection((url.hostname, url.port or 443), timeout=10) as raw, ctx.wrap_socket(raw, server_hostname=url.hostname) as s:
            der = s.getpeercert(binary_form=True)
    except (OSError, ssl.SSLError) as e:
        raise Fehler(f'T2med nicht erreichbar: {str(e)[:120]}') from None
    if not der:
        raise Fehler('Der Server liefert kein Zertifikat.')
    return ssl.DER_cert_to_PEM_cert(der)


# ---- Prüfen ------------------------------------------------------------------------------------------------------
def test_t2med(c: dict) -> str:
    """Server und Zertifikat prüfen, ohne einen FHIR-Aufruf: T2med erlaubt nur die dokumentierten Funktionen (kein /metadata),
    und jeder Aufruf braucht das Token, das es nur beim Öffnen aus der Akte mitgibt. Schlüssel und Pfad prüft der erste Aufruf aus T2med."""
    if not c:
        raise Fehler('T2med ist nicht eingerichtet (Einrichtung → T2med → FHIR-Adresse).')
    ctx = ssl.create_default_context()
    if c.get('ca_pem'):
        ctx = ssl.create_default_context(cadata=c['ca_pem'])
    if c.get('pin') and c.get('ca_pem'):
        # Fest hinterlegtes Zertifikat: nur der Fingerabdruck zählt (auch selbstsigniert, auch bei IP-Adresse statt Namen)
        ctx = ssl.SSLContext(ssl.PROTOCOL_TLS_CLIENT)
        ctx.check_hostname = False
        ctx.verify_mode = ssl.CERT_NONE
    ctx.minimum_version = ssl.TLSVersion.TLSv1_2
    url = urllib.parse.urlparse(c['base_url'])
    try:
        with socket.create_connection((url.hostname, url.port or 443), timeout=10) as raw, ctx.wrap_socket(raw, server_hostname=url.hostname) as s:
            if c.get('pin'):
                der = ssl.PEM_cert_to_DER_cert(c['ca_pem'])
                if hashlib.sha256(s.getpeercert(binary_form=True)).digest() != hashlib.sha256(der).digest():
                    raise Fehler('Der T2med-Server zeigt ein anderes Zertifikat als eingetragen.')
    except (OSError, ssl.SSLError) as e:
        hint = ' Das Zertifikat lässt sich abrufen und nach Prüfung des Fingerabdrucks übernehmen (Einrichtung → T2med → Zertifikat).' \
            if 'CERTIFICATE_VERIFY_FAILED' in str(e) else ''
        raise Fehler(f'T2med nicht erreichbar: {str(e)[:120]}.{hint}') from None
    ohne = '' if c.get('api_key') else ' Es ist noch kein API-Schlüssel eingetragen.'
    return ('T2med ist erreichbar und das Zertifikat stimmt. Schlüssel und Pfad der FHIR-Adresse prüft erst der erste Aufruf aus T2med '
            '(T2med gibt das nötige Token nur beim Öffnen aus der Akte mit).' + ohne)


def _smtp(c: dict, action) -> None:
    ctx = ssl.create_default_context()
    ctx.minimum_version = ssl.TLSVersion.TLSv1_2
    if E('PRAXISHERZ_SMTP_CAFILE'):                       # nur Tests: eigener Test-Server
        ctx.load_verify_locations(E('PRAXISHERZ_SMTP_CAFILE'))
    smtp = smtplib.SMTP_SSL(c['host'], c['port'], timeout=15, context=ctx) if c['sicherheit'] == 'smtps' else smtplib.SMTP(c['host'], c['port'], timeout=15)
    with smtp:
        if c['sicherheit'] == 'starttls':
            smtp.starttls(context=ctx)
        if c.get('benutzer'):
            smtp.login(c['benutzer'], c.get('passwort', ''))
        action(smtp)


GOOGLE_TOKEN = 'https://oauth2.googleapis.com/token'
GMAIL_SEND = 'https://gmail.googleapis.com/gmail/v1/users/me/messages/send'
GOOGLE_REDIRECT = 'http://localhost'
CLIENT_ID = re.compile(r'^[A-Za-z0-9._-]{10,200}$')


def _google_post(url: str, data: bytes, headers: dict) -> dict:
    """POST an Google; Fehler ohne Schlüssel und mit kurzer Begründung."""
    import urllib.error
    import urllib.request
    req = urllib.request.Request(url, data=data, method='POST', headers=headers)
    try:
        with urllib.request.urlopen(req, timeout=20) as r:  # noqa: S310 (feste https-Adressen)
            out = json.loads(r.read(200000).decode('utf-8', 'replace') or '{}')
    except urllib.error.HTTPError as e:
        try:
            err = json.loads(e.read(20000).decode('utf-8', 'replace'))
        except ValueError:
            err = {}
        fehler = err.get('error')
        why = err.get('error_description') or (fehler if isinstance(fehler, str) else '') or (fehler.get('message') if isinstance(fehler, dict) else '') or ''
        if fehler == 'invalid_grant':
            # Dauer-Token abgelaufen oder widerrufen; im Teststatus der Google-App nach 7 Tagen (Google Auth Platform → Zielgruppe).
            raise Fehler('Die Anmeldung bei Google ist abgelaufen oder wurde widerrufen. '
                         'Bitte neu mit Google verbinden (Einrichtung → Verbindungen → E-Mail bzw. Einrichtung → Verbindungen → Google). '
                         'Läuft sie nach einer Woche wieder ab, steht die App bei Google noch auf „Test“: Google Auth Platform → Zielgruppe → '
                         '„App veröffentlichen“.') from None
        raise Fehler(f'Google lehnt ab (HTTP {e.code})' + (f': {CONTROL.sub(" ", str(why))[:160]}' if why else '') + '.') from None
    except (OSError, ValueError) as e:
        raise Fehler(f'Google nicht erreichbar: {str(e)[:100]}') from None
    return out if isinstance(out, dict) else {}


def set_gmail(config: dict, d: dict) -> None:
    """Gmail per OAuth: eigener Google-Client der Praxis; der Code aus der Anmeldung wird gegen ein Refresh-Token getauscht.
    Ohne neuen Code bleibt die bestehende Anmeldung (nur Absender, Client ändern ist dann nicht möglich)."""
    old = config.get('mail') if (config.get('mail') or {}).get('art') == 'gmail' else {}
    cid = _text(d.get('client_id', old.get('client_id', '')), 'Client-ID', 200)
    if not CLIENT_ID.match(cid):
        raise Fehler('Client-ID ungültig (sie endet meist auf .apps.googleusercontent.com).')
    secret = d.get('client_secret', '')
    if not isinstance(secret, str) or len(secret) > 200 or CONTROL.search(secret) or ' ' in secret:
        raise Fehler('Client-Secret ungültig.')
    secret = secret or old.get('client_secret', '')
    if not secret:
        raise Fehler('Bitte das Client-Secret eintragen.')
    sender = _text(d.get('absender'), 'Absender', 254)
    if not EMAIL.match(sender):
        raise Fehler('Absender ist keine E-Mail-Adresse (die Gmail-Adresse, mit der du dich anmeldest).')
    code = d.get('code', '')
    if not isinstance(code, str) or len(code) > 500 or CONTROL.search(code) or ' ' in code:
        raise Fehler('Code ungültig.')
    refresh = old.get('refresh_token', '')
    if code:
        data = urllib.parse.urlencode({'code': code, 'client_id': cid, 'client_secret': secret, 'redirect_uri': GOOGLE_REDIRECT, 'grant_type': 'authorization_code'}).encode()
        out = _google_post(GOOGLE_TOKEN, data, {'Content-Type': 'application/x-www-form-urlencoded', 'Accept': 'application/json'})
        refresh = out.get('refresh_token', '')
        if not refresh:
            raise Fehler('Google hat kein Dauer-Token geliefert. Bitte die Anmeldung wiederholen und unter „Zugriff“ alles bestätigen '
                         '(ggf. bei myaccount.google.com → Sicherheit den alten Zugriff entfernen).')
    if not refresh:
        raise Fehler('Noch nicht mit Google angemeldet: bitte auf „Mit Google verbinden“ klicken und den Code übernehmen.')
    alt = config.get('mail')
    if alt and alt.get('art') != 'gmail' and alt.get('absender', '').lower() != sender.lower() and len(config.get('mail_weitere') or []) < MAIL_WEITERE_MAX:
        config['mail_weitere'] = [*(config.get('mail_weitere') or []), {**alt, 'id': os.urandom(4).hex()}]     # die bisherige Adresse bleibt als weitere erhalten
    config['mail'] = {'art': 'gmail', 'client_id': cid, 'client_secret': secret, 'refresh_token': refresh, 'absender': sender}


# ---- Google-Unternehmensprofil (Öffnungszeiten und Schließtage aus Praxis → Öffnungszeiten) ------------------------
# Eigener Google-Client der Praxis (Desktop-App), Bereich business.manage. Die Business-Profile-Schnittstellen muss die Praxis bei Google
# beantragen (Profil seit über 60 Tagen bestätigt, Antrag „Application for Basic API Access“). Übertragen werden nur Öffnungszeiten
# (regularHours) und Sonderzeiten (specialHours: geschlossene Tage, Sonderöffnungen); Vertretungen kennt das Profil nicht.
GBP_SCOPE = 'https://www.googleapis.com/auth/business.manage'
GBP_KONTEN = 'https://mybusinessaccountmanagement.googleapis.com/v1/accounts'
GBP_INFO = 'https://mybusinessbusinessinformation.googleapis.com/v1/'
GBP_ORT = re.compile(r'^locations/[0-9]{1,30}$')
GBP_KONTO = re.compile(r'^accounts/[0-9]{1,30}$')
GBP_TAGE = {'mo': 'MONDAY', 'di': 'TUESDAY', 'mi': 'WEDNESDAY', 'do': 'THURSDAY', 'fr': 'FRIDAY', 'sa': 'SATURDAY', 'so': 'SUNDAY'}
GBP_VORAUS = 400            # Sondertage so viele Tage im Voraus


def _google_json(method: str, url: str, token: str, body: dict | None = None) -> dict:
    """GET/PATCH an die Business-Profile-Schnittstellen; Fehler mit kurzer Begründung, ohne Token."""
    import urllib.error
    import urllib.request
    data = json.dumps(body).encode() if body is not None else None
    req = urllib.request.Request(url, data=data, method=method, headers={'Authorization': 'Bearer ' + token, 'Accept': 'application/json',
                                                                       **({'Content-Type': 'application/json'} if data else {})})
    try:
        with urllib.request.urlopen(req, timeout=30) as r:  # noqa: S310 (feste https-Adressen)
            out = json.loads(r.read(2_000_000).decode('utf-8', 'replace') or '{}')
    except urllib.error.HTTPError as e:
        try:
            err = json.loads(e.read(20000).decode('utf-8', 'replace')).get('error', {})
        except (ValueError, AttributeError):
            err = {}
        why = err.get('message', '') if isinstance(err, dict) else ''
        if e.code == 403 and ('disabled' in why or 'has not been used' in why or 'quota' in why.lower()):
            why = 'Schnittstelle nicht freigeschaltet – Zugang bei Google beantragen und die Business-Profile-Schnittstellen im Projekt aktivieren'
        raise Fehler(f'Google lehnt ab (HTTP {e.code})' + (f': {CONTROL.sub(" ", str(why))[:200]}' if why else '') + '.') from None
    except (OSError, ValueError) as e:
        raise Fehler(f'Google nicht erreichbar: {str(e)[:100]}') from None
    return out if isinstance(out, dict) else {}


def set_google(config: dict, d: dict) -> None:
    """Anmeldung abschließen: Code gegen ein Dauer-Token tauschen, danach die Standorte des Kontos laden (Auswahl auf der Seite)."""
    cid = _text(d.get('client_id'), 'Client-ID', 200)
    if not CLIENT_ID.match(cid):
        raise Fehler('Client-ID ungültig (sie endet meist auf .apps.googleusercontent.com).')
    secret, code = d.get('client_secret', ''), d.get('code', '')
    for wert, name in ((secret, 'Client-Secret'), (code, 'Code')):
        if not isinstance(wert, str) or not wert or len(wert) > 500 or CONTROL.search(wert) or ' ' in wert:
            raise Fehler(f'{name} ungültig.')
    data = urllib.parse.urlencode({'code': code, 'client_id': cid, 'client_secret': secret, 'redirect_uri': GOOGLE_REDIRECT, 'grant_type': 'authorization_code'}).encode()
    out = _google_post(GOOGLE_TOKEN, data, {'Content-Type': 'application/x-www-form-urlencoded', 'Accept': 'application/json'})
    refresh = out.get('refresh_token', '')
    if not refresh:
        raise Fehler('Google hat kein Dauer-Token geliefert. Bitte die Anmeldung wiederholen und den Zugriff bestätigen.')
    alt = config.get('google') or {}
    config['google'] = {'client_id': cid, 'client_secret': secret, 'refresh_token': refresh, 'ort': '', 'titel': '', 'orte': [],
                        'regular': alt.get('regular', True), 'special': alt.get('special', True), 'letzte': None}
    google_orte(config)


def _google_access(g: dict) -> str:
    return _gmail_access(g)


def google_orte(config: dict) -> None:
    """Standorte aller Konten lesen (Name, Anschrift) und merken; ohne Freigabe der Schnittstellen meldet Google 403."""
    g = config.get('google')
    if not g:
        raise Fehler('Google-Unternehmensprofil ist nicht verbunden.')
    token = _google_access(g)
    orte = []
    for konto in _google_json('GET', GBP_KONTEN, token).get('accounts', [])[:20]:
        kname = str(konto.get('name', ''))
        if not GBP_KONTO.match(kname):
            continue
        url = GBP_INFO + kname + '/locations?' + urllib.parse.urlencode({'readMask': 'name,title,storefrontAddress', 'pageSize': 100})
        for o in _google_json('GET', url, token).get('locations', [])[:100]:
            if not GBP_ORT.match(str(o.get('name', ''))):
                continue
            adr = o.get('storefrontAddress') or {}
            zeilen = [*(adr.get('addressLines') or [])[:2], ' '.join(x for x in (adr.get('postalCode', ''), adr.get('locality', '')) if x)]
            orte.append({'name': o['name'], 'konto': kname, 'titel': CONTROL.sub(' ', str(o.get('title', '')))[:120],
                         'adresse': CONTROL.sub(' ', ', '.join(z for z in zeilen if z))[:200]})
    if not orte:
        raise Fehler('Im Google-Konto wurde kein Unternehmensprofil gefunden. Bitte mit dem Konto anmelden, das das Profil verwaltet.')
    g['orte'] = orte
    if len(orte) == 1 and not g.get('ort'):
        g['ort'], g['titel'] = orte[0]['name'], orte[0]['titel']
    if (gewaehlt := next((o for o in orte if o['name'] == g.get('ort')), None)):
        g['konto'] = gewaehlt['konto']               # Beiträge (localPosts) brauchen Konto und Standort


def set_google_ort(config: dict, d: dict) -> None:
    g = config.get('google')
    if not g:
        raise Fehler('Google-Unternehmensprofil ist nicht verbunden.')
    ort = next((o for o in g.get('orte', []) if o['name'] == d.get('ort')), None)
    if not ort:
        raise Fehler('Bitte einen Standort aus der Liste wählen.')
    g['ort'], g['titel'], g['konto'] = ort['name'], ort['titel'], ort.get('konto', '')
    g['regular'], g['special'] = d.get('regular') is True, d.get('special') is True


def _zeit(hm: str) -> dict:
    h, m = (int(x) for x in hm.split(':'))
    return {'hours': h} if not m else {'hours': h, 'minutes': m}


def _datum(d) -> dict:
    return {'year': d.year, 'month': d.month, 'day': d.day}


def google_inhalt(zeiten: dict, heute=None) -> dict:
    """regularHours aus den Sprechzeiten, specialHours aus Schließungen/Feiertagen (geschlossen) und Sonderöffnungen (Zeiten) mit Haken „Google“."""
    from datetime import date, timedelta
    heute = heute or date.today()
    perioden = []
    for kurz, tag in GBP_TAGE.items():
        for f in (zeiten.get('woche', {}).get('sprech', {}) or {}).get(kurz, []) or []:
            if isinstance(f, str) and re.fullmatch(r'\d{2}:\d{2}-\d{2}:\d{2}', f):
                a, b = f.split('-')
                perioden.append({'openDay': tag, 'openTime': _zeit(a), 'closeDay': tag, 'closeTime': _zeit(b)})
    sonder, belegt = [], {}
    for e in zeiten.get('ereignisse', []):
        if not isinstance(e, dict) or e.get('google') is not True:
            continue
        try:
            von, bis = date.fromisoformat(str(e.get('von'))), date.fromisoformat(str(e.get('bis')))
        except ValueError:
            continue
        tag = max(von, heute)
        # Stundenweise Schließung: je Tag die verbleibenden Sprechzeiten (Feld „offen“ der Basis) wie eine Sonderöffnung.
        teil = e.get('offen') if e.get('stunden') and isinstance(e.get('offen'), dict) else None
        while tag <= min(bis, heute + timedelta(days=GBP_VORAUS)):
            if teil is not None:
                rest = teil.get(tag.isoformat())
                if isinstance(rest, list) and tag not in belegt:
                    belegt[tag] = 'sonder'
                    gueltig = [x for x in rest if isinstance(x, str) and re.fullmatch(r'\d{2}:\d{2}-\d{2}:\d{2}', x)][:4]
                    for f in gueltig:
                        a, b = f.split('-')
                        sonder.append({'_tag': tag, 'startDate': _datum(tag), 'openTime': _zeit(a), 'endDate': _datum(tag), 'closeTime': _zeit(b)})
                    if not gueltig:
                        sonder.append({'_tag': tag, 'startDate': _datum(tag), 'endDate': _datum(tag), 'closed': True})
                tag += timedelta(days=1)
                continue
            offen = e.get('art') == 'sonder'
            if not offen or tag not in belegt:          # Schließung geht vor Sonderöffnung am selben Tag
                belegt[tag] = 'sonder' if offen else 'zu'
                sonder = [s for s in sonder if s['_tag'] != tag]
                if offen:
                    for f in [x for x in e.get('zeiten', []) if isinstance(x, str) and re.fullmatch(r'\d{2}:\d{2}-\d{2}:\d{2}', x)][:4]:
                        a, b = f.split('-')
                        sonder.append({'_tag': tag, 'startDate': _datum(tag), 'openTime': _zeit(a), 'endDate': _datum(tag), 'closeTime': _zeit(b)})
                else:
                    sonder.append({'_tag': tag, 'startDate': _datum(tag), 'endDate': _datum(tag), 'closed': True})
            tag += timedelta(days=1)
    sonder.sort(key=lambda s: s['_tag'])
    return {'regularHours': {'periods': perioden}, 'specialHours': {'specialHourPeriods': [{k: v for k, v in s.items() if k != '_tag'} for s in sonder]}}


def google_sync(config: dict) -> str:
    """Öffnungszeiten an den gewählten Standort schicken; Ergebnis (ohne Inhalte) in config['google']['letzte']."""
    g = config.get('google')
    if not g or not g.get('ort'):
        raise Fehler('Google-Unternehmensprofil: noch kein Standort gewählt.')
    z = config.get('zeiten')
    if not z:
        raise Fehler('Noch keine Öffnungszeiten gespeichert (Praxis → Öffnungszeiten → Zeiten).')
    inhalt = google_inhalt(z)
    maske = []
    if g.get('regular') and inhalt['regularHours']['periods']:   # leere Woche nie schicken (würde alle Zeiten bei Google löschen)
        maske.append('regularHours')
    if g.get('special'):
        maske.append('specialHours')
    if not maske:
        return 'Nichts zu übertragen.'
    try:
        _google_json('PATCH', GBP_INFO + g['ort'] + '?' + urllib.parse.urlencode({'updateMask': ','.join(maske)}), _google_access(g), {k: inhalt[k] for k in maske})
    except Fehler as e:
        g['letzte'] = {'ok': False, 'meldung': str(e)[:300], 'zeit': int(time.time()), 'stand': z.get('stand', '')}
        raise
    n = len(inhalt['specialHours']['specialHourPeriods'])
    g['letzte'] = {'ok': True, 'meldung': ('Öffnungszeiten' if 'regularHours' in maske else '') + (' und ' if len(maske) == 2 else '')
                   + (f'{n} Sondertage' if 'specialHours' in maske else '') + ' übertragen.', 'zeit': int(time.time()), 'stand': z.get('stand', '')}
    return 'Google: ' + g['letzte']['meldung']


def _google_status(g: dict | None) -> dict | None:
    if not g:
        return None
    return {'ort': g.get('ort', ''), 'titel': g.get('titel', ''), 'orte': g.get('orte', []), 'regular': g.get('regular', True), 'special': g.get('special', True),
            'letzte': g.get('letzte')}


def _gmail_access(c: dict) -> str:
    data = urllib.parse.urlencode({'client_id': c['client_id'], 'client_secret': c['client_secret'], 'refresh_token': c['refresh_token'], 'grant_type': 'refresh_token'}).encode()
    out = _google_post(GOOGLE_TOKEN, data, {'Content-Type': 'application/x-www-form-urlencoded', 'Accept': 'application/json'})
    token = out.get('access_token')
    if not isinstance(token, str) or not token:
        raise Fehler('Google hat kein Zugriffs-Token geliefert.')
    return token


def test_mail(c: dict) -> str:
    if not c:
        raise Fehler('E-Mail ist nicht eingerichtet (Einrichtung → Verbindungen → E-Mail).')
    if c.get('art') == 'gmail':
        _gmail_access(c)
        return 'Anmeldung bei Google erfolgreich (keine Nachricht gesendet).'
    try:
        _smtp(c, lambda smtp: None)
    except (OSError, smtplib.SMTPException, ssl.SSLError) as e:
        raise Fehler(f'Anmeldung am SMTP-Server fehlgeschlagen: {str(e)[:120]}') from None
    return 'Anmeldung am SMTP-Server erfolgreich (keine Nachricht gesendet).'


MAIL_BEZUG = re.compile(r'^<[^<>\s]{3,190}>$')      # Message-ID einer Nachricht, auf die geantwortet wird
# Link zum Abbestellen im Briefkasten des Fragebogens (/a/<Kennung>)
ABBESTELLEN = re.compile(r'^https://[A-Za-z0-9./:_-]{3,320}/a/[A-Za-z0-9_-]{22}$')
MAIL_MARKE = re.compile(r'^[0-9a-f]{16}$')          # Marke des Moduls: steht in der Message-ID, damit ein Zustellfehler zugeordnet werden kann


def send_mail(c: dict | None, to: list[str], subject: str, body: str, anhang: dict | None = None, kopf: dict | None = None) -> None:  # noqa: C901
    """Nachricht über die zentrale E-Mail-Verbindung. $anhang {name, typ, daten}: eine Datei (vom Modul verschlüsselt, z. B. Dokument
    für einen Patienten als ZIP mit Passwort); der Text selbst enthält keine Patientendaten. $kopf {antwort_auf, marke}: Antwort im
    selben Gesprächsfaden (In-Reply-To, References) und eine Marke in Message-ID und X-Praxisherz-Marke."""
    from email.message import EmailMessage
    if not c:
        raise Fehler('E-Mail ist nicht eingerichtet (Einrichtung → Verbindungen → E-Mail).')
    to = [a for a in to if isinstance(a, str) and EMAIL.match(a)][:10]
    if not to:
        raise Fehler('Keine gültige Empfängeradresse.')
    msg = EmailMessage()
    msg['From'], msg['To'], msg['Subject'] = c['absender'], ', '.join(to), CONTROL.sub('', subject)[:150]
    msg['Auto-Submitted'] = 'auto-generated'
    kopf = kopf or {}
    bezug = kopf.get('antwort_auf')
    if isinstance(bezug, str) and MAIL_BEZUG.match(bezug):
        msg['In-Reply-To'], msg['References'] = bezug, bezug
    marke = kopf.get('marke')
    if isinstance(marke, str) and MAIL_MARKE.match(marke):
        import secrets
        bereich = str(c['absender']).rpartition('@')[2].strip('> ').lower()
        msg['Message-ID'] = f'<ph.{marke}.{secrets.token_hex(4)}@{bereich if re.fullmatch(r"[a-z0-9.-]{3,190}", bereich) else "praxisherz.invalid"}>'
        msg['X-Praxisherz-Marke'] = marke
    ab = kopf.get('abbestellen')
    if isinstance(ab, str) and ABBESTELLEN.match(ab):        # Knopf „Abbestellen“ im Mailprogramm, ein Klick (RFC 8058)
        msg['List-Unsubscribe'], msg['List-Unsubscribe-Post'] = f'<{ab}>', 'List-Unsubscribe=One-Click'
    msg.set_content(body[:20000])
    if anhang:
        haupt, _, unter = str(anhang['typ']).partition('/')
        msg.add_attachment(anhang['daten'], maintype=haupt, subtype=unter, filename=str(anhang['name']))
    if c.get('art') == 'gmail':
        import base64
        raw = base64.urlsafe_b64encode(msg.as_bytes()).decode()
        kopf = {'Authorization': 'Bearer ' + _gmail_access(c), 'Content-Type': 'application/json', 'Accept': 'application/json'}
        _google_post(GMAIL_SEND, json.dumps({'raw': raw}).encode(), kopf)
        return
    try:
        _smtp(c, lambda smtp: smtp.send_message(msg))
    except (OSError, smtplib.SMTPException, ssl.SSLError) as e:
        raise Fehler(f'Versand fehlgeschlagen: {str(e)[:120]}') from None


def test_mail_send(c: dict | None, to: str) -> str:
    if not isinstance(to, str) or not EMAIL.match(to):
        raise Fehler('Bitte eine gültige Empfängeradresse eingeben.')
    send_mail(c, [to], 'Praxisherz: Testnachricht', 'Diese Nachricht wurde von Praxisherz verschickt, um die E-Mail-Verbindung zu prüfen.\n'
              'Es ist nichts weiter zu tun.\n')
    return f'Testnachricht an {to} verschickt.'


# ---- Status ohne Geheimnisse -------------------------------------------------------------------------------------
def _mail_status(mail: dict) -> dict:
    """Mail-Verbindung für die Statusanzeige (ohne Passwort, Secret und Token)."""
    if mail.get('art') == 'gmail':
        return {'art': 'gmail', 'client_id': mail['client_id'], 'absender': mail['absender'],
                'secret_gesetzt': bool(mail.get('client_secret')), 'verbunden': bool(mail.get('refresh_token'))}
    return {'art': 'smtp', **{k: mail[k] for k in ('host', 'port', 'sicherheit', 'benutzer', 'absender')}, 'passwort_gesetzt': bool(mail.get('passwort'))}


def view(config: dict, extra: dict | None = None) -> dict:
    try:
        old = json.loads((STATE / 'status.json').read_text(encoding='utf-8'))
    except (OSError, ValueError):
        old = {}
    t2 = config['t2med']
    mail = config['mail']
    sms = config.get('sms')
    lxp = config.get('letterxpress')
    ueb = config.get('uebersetzung')
    ca_fp = ''
    if t2 and t2.get('ca_pem'):
        ca_fp = hashlib.sha256(ssl.PEM_cert_to_DER_cert(t2['ca_pem'])).hexdigest()
    usage = []
    try:
        for m in registry():
            for c in m.get('connections', []):
                usage.append({'modul': m['module']['id'], 'name': m['module']['name'], 'verbindung': c['id'], 'zweck': c['purpose'], 'pflicht': c['required']})
    except (Fehler, OSError, ValueError):
        pass
    out = {'zeit': int(time.time()), 'tests': old.get('tests', {}), 'hostkeys': old.get('hostkeys', {}), 'zertifikate': old.get('zertifikate', {}),
           'hinweise': old.get('hinweise', []), 'guthaben': old.get('guthaben', {}),
           't2med': {**{k: t2[k] for k in ('base_url', 'launch_urls', 'pin')}, 'api_key_gesetzt': bool(t2.get('api_key')), 'zertifikat': ca_fp} if t2 else None,
           'mail': _mail_status(mail) if mail else None,
           'mail_weitere': [{'id': k['id'], **_mail_status(k)} for k in config.get('mail_weitere') or []],
           'mail_wahl': mail_wahl_normal(config.get('mail_wahl')),
           'postfaecher': [postfach.ansicht(f) for f in config.get('postfaecher') or []],
           'postfach_offen': config.get('postfach_offen') or [],
           # Suche im KIM-Verzeichnis über den Konnektor (kim_suche.py): ohne Schlüssel; kim_suche = eingerichtet, es kann gesucht werden
           'kim_konnektor': kim_suche.ansicht(config.get('kim_konnektor')), 'kim_suche': kim_suche.bereit(config.get('kim_konnektor')),
           'sms': {'anbieter': sms['anbieter'], 'absender': sms.get('absender', ''), 'schluessel_gesetzt': bool(sms.get('api_key'))} if sms else None,
           'sms_geraet': sms_geraet.ansicht(config.get('sms_geraet')), 'sms_bereit': bool(sms_zugang(config)), 'sms_stick': sms_stick.stand(),
           'letterxpress': {'username': lxp['username'], 'modus': lxp.get('modus', 'test'), 'schluessel_gesetzt': bool(lxp.get('api_key'))} if lxp else None,
           'uebersetzung': {'anbieter': ueb.get('anbieter', 'deepl'), 'gratis': ueb.get('api_key', '').endswith(':fx'),
                            'schluessel_gesetzt': bool(ueb.get('api_key'))} if ueb else None,
           'ablage': [{**{k: v for k, v in t.items() if k != 'passwort'}, 'passwort_gesetzt': bool(t.get('passwort')),
                       'fingerprint': ablage.fingerprint(t['hostkey']) if t.get('hostkey') else ''} for t in config['ablage']],
           'zeiten': {'stand': config['zeiten'].get('stand', '')} if config.get('zeiten') else None,
           'texte': {'stand': config['texte'].get('stand', '')} if config.get('texte') else None,
           'briefkopf': {k: config['briefkopf'].get(k) for k in ('typ', 'stand', 'groesse')} if config.get('briefkopf') else None,
           'uebersetzung_lokal': uebersetzung_lokal.fuer_ansicht(),
           'virenschutz': virenschutz.fuer_ansicht(),
           'ki': ki_dienst.fuer_ansicht(config.get('ki')),
           'grenzen': grenzen_mod.normal(config.get('grenzen')),
           'google': _google_status(config.get('google')),
           't2med_geraet': t2med_geraet.ansicht(config.get('t2med_geraet')),
           't2med_speicher': t2med_geheim.stand(ETC, config),
           't2med_zugang': config.get('t2med_zugang') or {},
           't2med_akte': akte_lesen.einstellung(config),
           't2med_kontakt': kontakt_einstellung(config),
           't2med_api': t2med_api.normal(config.get('t2med_api')),
           'nutzung': usage, 'sftp_schluessel': ABLAGE_PUB.read_text(encoding='utf-8').strip() if ABLAGE_PUB.is_file() else '',
           # Letzter gescheiterter Versuch, die Öffnungszeiten zu verteilen (Seite Öffnungszeiten zeigt ihn); ein Erfolg löscht ihn.
           'zeiten_fehler': old.get('zeiten_fehler') if isinstance(old.get('zeiten_fehler'), dict) else None}
    out['fristen'] = {k: w for k, w in fristen_fuer_module().items() if k in ('stand', 'ruht')}
    out['fristen_fehler'] = old.get('fristen_fehler') if isinstance(old.get('fristen_fehler'), dict) else None
    out.update(extra or {})
    _write(STATE / 'status.json', out, 0o644)
    return out


# ---- Anfragen ----------------------------------------------------------------------------------------------------
WARTEND = re.compile(r'^-\d{1,20}-[0-9a-f]{8,32}$')
MAX_JE_LAUF = 200
AUFTRAG_MAX = 600_000                                    # Bytes je Auftragsdatei: Öffnungszeiten (ZEITEN_MAX) und Praxislogo (BRIEFKOPF_MAX als Base64) müssen hineinpassen


def wartende() -> list[Path]:
    """Wartende Aufträge der Weboberfläche, älteste zuerst. Je Auftrag eine Datei „verbindungen-<Zeit>-<Zufall>.json“ (Mail, SMS-Code und
    Einstellungen überschreiben sich so nicht). REQUEST nennt dafür Ordner, Stamm und Endung."""
    stamm, endung = REQUEST.stem, REQUEST.suffix
    try:
        namen = os.listdir(REQUEST.parent)
    except OSError:
        return []
    neu = sorted(n for n in namen if n.startswith(stamm + '-') and n.endswith(endung) and WARTEND.match(n[len(stamm):len(n) - len(endung)]))
    return [REQUEST.parent / n for n in neu]


def _lesen(pfad: Path, uid: int) -> bytes | None:
    """Auftragsdatei lesen und in jedem Fall entfernen (auch Unbrauchbares: sonst liefe die Pfad-Einheit im Kreis)."""
    raw = None
    try:
        fd = os.open(pfad, os.O_RDONLY | os.O_NOFOLLOW | os.O_NONBLOCK)
    except OSError:
        fd = -1
    if fd >= 0:
        try:
            info = os.fstat(fd)
            raw = os.read(fd, AUFTRAG_MAX + 1) if stat.S_ISREG(info.st_mode) and info.st_size <= AUFTRAG_MAX and (uid < 0 or info.st_uid == uid) else None
        finally:
            os.close(fd)
    try:
        os.unlink(pfad)
    except IsADirectoryError:
        try:
            os.rmdir(pfad)
        except OSError:
            shutil.rmtree(pfad, ignore_errors=True)
    except OSError:
        pass
    return raw


ARBEITET = 'arbeitet.json'


def _einer(raw: bytes | None) -> None:
    """Einen Auftrag ausführen. Die Auftragsdatei ist da schon weg; damit die Seite Verbindungen trotzdem weiter „wird übernommen“
    zeigt und sich neu lädt (Anmeldung bei Google dauert einige Sekunden), liegt währenddessen die Marke „arbeitet.json“ im Stand-Ordner."""
    with sperre():
        marke = STATE / ARBEITET
        try:
            _write(marke, {'seit': int(time.time())}, 0o644)
        except OSError:
            pass
        try:
            _handle(raw)
        finally:
            marke.unlink(missing_ok=True)


def _handle(raw: bytes | None) -> None:
    config = load()            # je Auftrag frisch: der vorige kann Einstellungen geändert haben
    req = None
    try:
        req = json.loads(raw) if raw else None
        if not isinstance(req, dict):
            raise Fehler('Anfrage ungültig.')
        result = dispatch(config, req)
        view(config, {'letzte': {'ok': True, 'meldung': result, 'zeit': int(time.time())}})
    except (Fehler, ablage.Fehler, t2med_geraet.Fehler, ValueError, TypeError, KeyError) as e:
        msg = str(e) if isinstance(e, (Fehler, ablage.Fehler, t2med_geraet.Fehler)) else 'Anfrage ungültig.'
        extra = {'letzte': {'ok': False, 'meldung': msg[:300], 'zeit': int(time.time())}}
        if isinstance(req, dict) and req.get('action') in ('zeiten', 'fristen'):
            extra[req['action'] + '_fehler'] = {'meldung': msg[:300], 'zeit': int(time.time())}
        view(config, extra)


def handle() -> None:
    """Alle wartenden Aufträge der Reihe nach abarbeiten (auch solche, die währenddessen dazukommen)."""
    uid = app_uid()
    erledigt = 0
    while erledigt < MAX_JE_LAUF:
        liste = wartende()
        if not liste:
            return
        for pfad in liste[:MAX_JE_LAUF - erledigt]:
            erledigt += 1
            _einer(_lesen(pfad, uid))
    # Rest: Die Pfad-Einheit startet den Dienst erneut, solange noch Aufträge liegen.


def _test_record(key: str, ok: bool, message: str, zertifikat: str = '') -> None:
    try:
        old = json.loads((STATE / 'status.json').read_text(encoding='utf-8'))
    except (OSError, ValueError):
        old = {}
    tests = old.get('tests', {})
    tests[key] = {'ok': ok, 'meldung': message[:300], 'zeit': int(time.time()), **({'zertifikat': zertifikat} if zertifikat else {})}
    old['tests'] = tests
    _write(STATE / 'status.json', old, 0o644)


def _test_vergessen(key: str) -> None:
    """Ein gescheitertes Prüfergebnis entfernen."""
    try:
        old = json.loads((STATE / 'status.json').read_text(encoding='utf-8'))
        if old['tests'][key].get('ok') is False:
            del old['tests'][key]
            _write(STATE / 'status.json', old, 0o644)
    except (OSError, ValueError, KeyError, TypeError, AttributeError):
        pass


def _test_entfernen(key: str) -> None:
    """Ein Prüfergebnis entfernen, weil die Angaben dazu nicht mehr gelten."""
    try:
        old = json.loads((STATE / 'status.json').read_text(encoding='utf-8'))
        del old['tests'][key]
    except (OSError, ValueError, KeyError, TypeError):
        return
    _write(STATE / 'status.json', old, 0o644)


def _gesehenes_zertifikat(key: str) -> str | None:
    """Abdruck, den die letzte Prüfung gesehen hat; nur dieser lässt sich bestätigen."""
    try:
        return json.loads((STATE / 'status.json').read_text(encoding='utf-8'))['tests'][key].get('zertifikat')
    except (OSError, ValueError, KeyError, TypeError, AttributeError):
        return None


def _post_dispatch(config: dict, action: str, d: dict, req: dict) -> str:
    """Aufträge zu E-Mail-Adressen und KIM. Erst speichern und verteilen, dann prüfen: Scheitert die Prüfung, bleiben die Angaben."""
    try:
        if action == 'mail-pruefen':
            return test_mail_adresse(config, str(req.get('konto') or ''), str(req.get('fach') or ''))
        if action == 'postfach-pruefen':
            ok, text = test_postfach(config, str(req.get('id') or ''))
            if not ok:
                raise Fehler(text)
            return text
        if action == 'kim-testnachricht':
            f = _fach(config, str(req.get('id') or ''))
            if not f:
                raise Fehler('Das Postfach gibt es nicht mehr.')
            try:
                text = postfach.testnachricht(f)
            except postfach.Fehler as e:
                _test_record('kimsenden:' + f['id'], False, str(e))
                raise
            _test_record('kimsenden:' + f['id'], True, text)
            return text
        neu = copy.deepcopy(config)                    # eine abgelehnte Eingabe ändert nichts
        konto = fach = ''
        if action == 'mail-adresse':
            konto, fach = set_mail_adresse(neu, d)
            text = 'E-Mail-Adresse gespeichert.'
        elif action == 'mail-adresse-entfernen':
            remove_mail_adresse(neu, req.get('konto') or '', req.get('fach') or '')
            text = 'E-Mail-Adresse entfernt.'
        elif action == 'mail-wahl':
            set_mail_wahl(neu, d)
            text = 'Gespeichert, welche Adresse was verschickt.'
        elif action == 'kim':
            fach = set_kim(neu, d)
            text = 'KIM-Konto gespeichert.'
        elif action == 'postfach-offen-erledigt':
            neu['postfach_offen'] = [o for o in neu.get('postfach_offen') or [] if o.get('id') != req.get('id')]
            text = 'Hinweis entfernt.'
        elif action == 'postfach-entfernen':
            remove_postfach(neu, req.get('id'))
            text = 'Entfernt. Schon übernommene Dokumente bleiben.'
        else:
            fach = str(req.get('id') or '')
            f = _fach(neu, fach)
            abdruck = str(req.get('abdruck') or '')
            if not f:
                raise Fehler('Das Postfach gibt es nicht mehr.')
            if abdruck:                                # nur das zuletzt beim Prüfen gesehene Zertifikat
                if not postfach.ABDRUCK.match(abdruck) or _gesehenes_zertifikat('postfach:' + fach) != abdruck:
                    raise Fehler('Bitte die Verbindung noch einmal prüfen und dann das Zertifikat bestätigen.')
            f['abdruck'] = abdruck
            text = 'Zertifikat bestätigt.' if abdruck else 'Bestätigtes Zertifikat vergessen.'
    except postfach.Fehler as e:
        raise Fehler(str(e)) from None
    config.clear()
    config.update(neu)
    save(config)
    view(config, {'hinweise': distribute(config)})
    f = _fach(config, fach) if fach else None
    if not konto and not (f and f.get('an')):
        return text
    try:
        return text + ' ' + test_mail_adresse(config, konto, fach)
    except Fehler as e:
        raise Fehler(f'{text} {e}') from None


# Aufträge, die es nur mit freigeschalteter T2med-API gibt. Entfernen und Abmelden gehen immer.
NUR_API = ('t2med', 't2med-geraet', 't2med-geraet-starten', 't2med-geraet-pruefen', 't2med-geraet-zertifikat-holen', 't2med-geraet-zertifikat-uebernehmen',
           't2med-akte', 't2med-kontakt', 'zertifikat-holen', 'zertifikat-uebernehmen')


def dispatch(config: dict, req: dict) -> str:
    action = req.get('action')
    d = req.get('daten') if isinstance(req.get('daten'), dict) else {}
    entfernen = action in ('t2med', 't2med-geraet') and req.get('loeschen') is True
    if not t2med_api.frei(config) and not entfernen and (action in NUR_API or (action == 'pruefen' and req.get('art') == 't2med')):
        raise Fehler(t2med_api.GESPERRT)
    if action == 't2med-api':
        if req.get('sperren') is True:
            config['t2med_api'] = {}
        elif not t2med_api.setzen(config, req.get('code')):
            raise Fehler(t2med_api.FALSCH)
        save(config)
        notes = distribute(config)
        geraet_verteilen(config)
        view(config, {'hinweise': notes})
        return 'Die T2med-API ist freigeschaltet. Jetzt die Verbindung eintragen und FHIR je Modul einschalten.' if t2med_api.frei(config) else 'Die T2med-API ist wieder gesperrt.'
    if action == 't2med':
        if req.get('loeschen') is True:
            config['t2med'] = None
        else:
            set_t2med(config, d)
        save(config)
        notes = distribute(config)
        view(config, {'hinweise': notes})
        return 'T2med-Verbindung gespeichert und an die Module verteilt.' if config['t2med'] else 'T2med-Verbindung entfernt.'
    if action == 't2med-geraet':
        if req.get('loeschen') is True:
            config['t2med_geraet'] = None
        else:
            config['t2med_geraet'] = t2med_geraet.setzen(config.get('t2med_geraet'), d, _url)
            if d.get('client_secret_entfernen') is True:
                t2med_geheim.vergessen(config, 't2med_geraet.client_secret', 't2med_geraet.refresh_token')
        save(config)
        view(config, {'hinweise': distribute(config)})
        return 'Anmeldung ohne Aufruf aus der Akte gespeichert.' if config['t2med_geraet'] else 'Anmeldung ohne Aufruf aus der Akte entfernt.'
    if action == 't2med-geraet-starten':
        g = config.get('t2med_geraet')
        vorgang = t2med_geraet.starten(config.get('t2med'), g)
        g.update({'vorgang': vorgang, 'fehler': ''})
        save(config)
        return f'Bitte in T2med bestätigen: Adresse öffnen und den Code {vorgang["user_code"]} eingeben.'
    if action == 't2med-geraet-pruefen':
        g, t2 = config.get('t2med_geraet'), config.get('t2med')
        if not g or not g.get('vorgang') or not t2:
            raise Fehler('Es läuft keine Anmeldung.')
        try:
            rest = t2med_geraet.wartezeit(g)
            token = t2med_geraet.abfragen(t2, g)
        finally:
            save(config)                               # auch nach einem Netzfehler: der Abstand bis zur nächsten Abfrage gilt weiter
        if rest and g.get('vorgang'):
            return f'T2med erlaubt die nächste Abfrage erst in {rest} Sekunden. Bitte dann noch einmal prüfen; Praxisherz fragt auch selbst nach.'
        if token:
            geraet_verteilen(config, token)
            return 'Bei T2med angemeldet.'
        if g.get('vorgang'):
            return 'Noch nicht bestätigt. Bitte den Code in T2med eingeben; Praxisherz fragt jede Minute selbst nach.'
        raise Fehler(g.get('fehler') or 'Die Anmeldung ist gescheitert.')
    if action == 't2med-geraet-zertifikat-holen':
        g, t2 = config.get('t2med_geraet'), config.get('t2med')
        if not g or not t2:
            raise Fehler('Bitte zuerst Client-ID und Client-Secret speichern.')
        pem = fetch_certificate(t2med_geraet.basis(t2, g))
        try:
            bisher = json.loads((STATE / 'status.json').read_text(encoding='utf-8')).get('zertifikate') or {}
        except (OSError, ValueError):
            bisher = {}
        view(config, {'zertifikate': {**bisher, 't2med_geraet': {'pem': pem, 'fingerprint': t2med_geraet.fingerabdruck(pem)}}})
        return 'Zertifikat des Anmeldeservers abgerufen. Bitte den Fingerabdruck prüfen und übernehmen.'
    if action == 't2med-geraet-zertifikat-uebernehmen':
        status = json.loads((STATE / 'status.json').read_text(encoding='utf-8'))
        cand = (status.get('zertifikate') or {}).get('t2med_geraet')
        if not cand or not config.get('t2med_geraet') or cand.get('fingerprint') != req.get('fingerprint'):
            raise Fehler('Kein abgerufenes Zertifikat mit diesem Fingerabdruck.')
        config['t2med_geraet']['ca_pem'] = _cert(cand['pem'])
        config['t2med_geraet']['fehler'] = ''
        save(config)
        status['zertifikate'].pop('t2med_geraet', None)
        _write(STATE / 'status.json', status, 0o644)
        view(config)
        return 'Zertifikat des Anmeldeservers fest hinterlegt.'
    if action == 't2med-geraet-trennen':
        g = config.get('t2med_geraet') or {}
        for k in ('refresh_token', 'vorgang', 'verbunden_seit', 'zugang_bis', 'fehler'):
            g.pop(k, None)
        save(config)
        geraet_verteilen(config)
        return 'Anmeldung bei T2med beendet; Module bekommen kein Zugangstoken mehr.'
    if action == 't2med-zugang':
        set_zugang(config, d, req.get('grau') is True)
        save(config)
        view(config, {'hinweise': distribute(config)})
        return 'Zugang je Modul gespeichert und an die Module verteilt.'
    if action == 't2med-kontakt':
        set_kontakt(config, d)
        save(config)
        view(config, {'hinweise': distribute(config)})
        return 'Gespeichert und an die Module verteilt.'
    if action == 't2med-akte':
        akte_lesen.setzen(config, d)
        save(config)
        view(config)
        return 'Medikamente und Impfungen aus der Akte: gespeichert.'
    if action in ('mail-adresse', 'mail-adresse-entfernen', 'mail-pruefen', 'mail-wahl', 'kim', 'postfach-entfernen', 'postfach-offen-erledigt',
                  'postfach-pruefen', 'postfach-zertifikat', 'kim-testnachricht'):
        return _post_dispatch(config, action, d, req)
    if action in ('kim-konnektor', 'kim-konnektor-pruefen', 'kim-konnektor-zertifikat', 'kim-konnektor-entfernen'):
        return _kim_konnektor_dispatch(config, action, d, req)
    if action == 'gmail':
        set_gmail(config, d)
        save(config)
        view(config, {'hinweise': distribute(config)})
        return 'Gmail verbunden und an die Module verteilt.'
    if action == 'sms':
        if req.get('loeschen') is True:
            config['sms'] = None
        else:
            set_sms(config, d)
        save(config)
        view(config, {'hinweise': distribute(config)})
        return 'SMS-Verbindung gespeichert.' if config.get('sms') else 'SMS-Verbindung entfernt.'
    if action == 'sms-geraet':
        alt = config.get('sms_geraet') or {}
        if req.get('loeschen') is True:
            config['sms_geraet'] = None
        else:
            set_sms_geraet(config, d)
        neu = config.get('sms_geraet') or {}
        save(config)
        meldung = 'Eigenes SMS-Gerät gespeichert.' if neu else 'Eigenes SMS-Gerät entfernt.'
        if alt.get('art') == 'stick' and neu.get('art') != 'stick' and sms_stick.stand().get('zustand') == 'bereit':
            meldung += ' ' + _stick_auftrag(True)
        elif neu.get('art') == 'stick' and sms_stick.stand().get('zustand') not in ('bereit', 'laeuft'):
            meldung += ' ' + _stick_auftrag(False)
        view(config, {'hinweise': distribute(config)})
        return meldung
    if action == 'sms-stick':
        try:
            return _stick_auftrag(False)
        finally:
            view(config)
    if action == 'letterxpress':
        if req.get('loeschen') is True:
            config['letterxpress'] = None
        else:
            set_letterxpress(config, d)
        save(config)
        view(config, {'hinweise': distribute(config)})
        return 'Letterxpress gespeichert und an die Module verteilt.' if config.get('letterxpress') else 'Letterxpress entfernt.'
    if action == 'uebersetzung':
        if req.get('loeschen') is True:
            config['uebersetzung'] = None
        else:
            set_uebersetzung(config, d)
        save(config)
        view(config, {'hinweise': distribute(config)})
        return 'Übersetzung (DeepL) gespeichert und an die Module verteilt.' if config.get('uebersetzung') else 'Übersetzung entfernt.'
    if action == 'grenzen':
        try:
            config['grenzen'] = grenzen_mod.setzen(d)
        except grenzen_mod.Fehler as e:
            raise Fehler(str(e)) from None
        save(config)
        view(config, {'hinweise': distribute(config)})
        return 'Monatsgrenzen gespeichert.'
    if action == 'ki-rechner-befehl':          # Einschalten/Herunterfahren von Hand: der KI-Dienst führt aus (er hat den SSH-Schlüssel)
        if str(req.get('host') or '') not in ki_dienst.ki_rechner.gruppen(ki_dienst.normal(config.get('ki'))['anbieter']):
            raise Fehler('Diesen KI-Rechner gibt es nicht.')
        try:
            KI_SPOOL.mkdir(mode=0o755, parents=True, exist_ok=True)
            ordner = KI_SPOOL / '_rechner'
            _eigener_ordner(ordner, 'ph-ki', 'ph-ki' if CHOWN and _group_exists('ph-ki') else None)
            ki_dienst.ki_rechner.befehl_schreiben(ordner, str(req.get('host')), str(req.get('tun') or ''))
        except ValueError as e:
            raise Fehler(str(e)) from None
        return 'Wird eingeschaltet …' if req.get('tun') == 'ein' else 'Wird heruntergefahren …'
    if action in ('ki', 'ki-entfernen', 'ki-vorrang', 'ki-rechner'):
        try:
            if action == 'ki':
                config['ki'], meldung = ki_dienst.anbieter_setzen(config.get('ki'), d, req.get('wer'))
            elif action == 'ki-rechner':
                config['ki'], meldung = ki_dienst.rechner_setzen(config.get('ki'), req.get('host'), req.get('aus')), 'Gespeichert.'
            elif action == 'ki-entfernen':
                config['ki'], meldung = ki_dienst.anbieter_entfernen(config.get('ki'), req.get('id')), 'KI-Anbieter entfernt.'
            else:
                config['ki'], meldung = ki_dienst.vorrang_setzen(config.get('ki'), req.get('module')), 'Reihenfolge gespeichert.'
        except ki_dienst.Fehler as e:
            raise Fehler(str(e)) from None
        save(config)
        if action == 'ki' and d.get('id'):
            _test_vergessen('ki:' + str(d['id']))      # geänderte Angaben: Das alte Ergebnis sagt nichts mehr
        view(config, {'hinweise': distribute(config)})
        return meldung
    if action == 'virenschutz':
        try:
            return virenschutz.auftrag(d)
        except virenschutz.Fehler as e:
            raise Fehler(str(e)) from None
    if action == 'uebersetzung_lokal':
        try:
            return uebersetzung_lokal.auftrag(d)
        except uebersetzung_lokal.Fehler as e:
            raise Fehler(str(e)) from None
    if action == 'briefkopf':
        set_briefkopf(config, d)
        save(config)
        view(config, {'hinweise': distribute(config)})
        return 'Praxislogo gespeichert und an die Module verteilt.' if config.get('briefkopf') else 'Praxislogo entfernt.'
    if action == 'texte':
        set_texte(config, d)
        save(config)
        view(config, {'hinweise': distribute(config)})
        return 'Texte und Signatur an die Module verteilt.'
    if action == 'zeiten':
        set_zeiten(config, d)
        save(config)
        meldung = 'Öffnungszeiten an die Module verteilt.'
        if (config.get('google') or {}).get('ort'):
            try:
                meldung += ' ' + google_sync(config)
            except Fehler as e:
                meldung += f' Google: {e}'
            save(config)
        view(config, {'hinweise': distribute(config), 'zeiten_fehler': None})
        return meldung
    if action == 'fristen':
        set_fristen(d)
        view(config, {'hinweise': distribute(config), 'fristen_fehler': None})
        return 'Löschfristen an die Module verteilt.'
    if action == 'google':
        if req.get('loeschen') is True:
            config['google'] = None
            save(config)
            view(config, {'hinweise': distribute(config)})
            return 'Google-Unternehmensprofil getrennt.'
        set_google(config, d)
        save(config)
        view(config, {'hinweise': distribute(config)})
        return 'Mit Google verbunden.' + (' Bitte den Standort wählen.' if not config['google']['ort'] else '')
    if action == 'google-ort':
        set_google_ort(config, d)
        save(config)
        try:
            meldung = google_sync(config) if config.get('zeiten') else 'Standort gespeichert.'
        finally:
            save(config)
            # Module mit Google-Beiträgen erfahren den Standort (sie legen ihre Beiträge daraufhin neu ab).
            view(config, {'hinweise': distribute(config)})
        return meldung
    if action == 'google-sync':
        if req.get('orte') is True:
            google_orte(config)
            save(config)
            view(config)
            return 'Standorte neu geladen.'
        try:
            return google_sync(config)
        finally:
            save(config)
            view(config)
    if action == 'sms-senden':
        send_sms(sms_zugang(config), req.get('an'), req.get('text'))
        return 'SMS verschickt.'
    if action == 'mail-senden':
        send_mail(mail_system(config), [req.get('an')], str(req.get('betreff') or ''), str(req.get('text') or ''))
        return 'E-Mail verschickt.'
    if action == 'ziel':
        set_target(config, d)
        save(config)
        view(config, {'hinweise': distribute(config)})
        return f'Ziel „{d.get("name", "")}“ gespeichert.'
    if action == 'ablage-aufgegeben':          # der Dienst ph-ablage führt aus; er allein hat Zugriff auf die Ordner der Module
        try:
            ablage.befehl_schreiben(str(req.get('tun') or ''), str(req.get('modul') or ''))
        except ValueError as e:
            raise Fehler(str(e)) from None
        return 'Die Dateien werden in den nächsten Minuten erneut übertragen.' if req.get('tun') in ('erneut', 'jetzt') else 'Die Dateien werden gelöscht.'
    if action == 'ziel-loeschen':
        before = len(config['ablage'])
        config['ablage'] = [t for t in config['ablage'] if t['id'] != req.get('id')]
        if len(config['ablage']) == before:
            raise Fehler('Ziel nicht gefunden.')
        save(config)
        view(config, {'hinweise': distribute(config)})
        return 'Ziel entfernt.'
    if action == 'verteilen':
        notes = distribute(config)
        view(config, {'hinweise': notes})
        return 'Verbindungen neu verteilt.'
    if action == 'pruefen':
        art, tid = req.get('art'), req.get('id')
        key = 'ziel:' + str(tid) if art == 'ziel' else str(art)
        try:
            if art == 't2med':
                msg = test_t2med(config['t2med'])
            elif art == 'mail':
                msg = test_mail(config['mail'])
            elif art == 'sms':
                msg = test_sms(config.get('sms'))
            elif art == 'sms-geraet':
                try:
                    msg = sms_geraet.pruefen(config.get('sms_geraet'))
                except sms_geraet.Fehler as e:
                    raise Fehler(str(e)) from None
            elif art == 'letterxpress':
                msg = test_letterxpress(config.get('letterxpress'))
            elif art == 'uebersetzung':
                msg = test_uebersetzung(config.get('uebersetzung'))
            elif art == 'ki':
                key = 'ki:' + str(tid)
                try:
                    msg = ki_dienst.pruefen_anbieter(next((a for a in config['ki']['anbieter'] if a['id'] == tid), None))
                except ki_dienst.Fehler as e:
                    raise Fehler(str(e)) from None
            elif art == 'guthaben' and tid == 'sms':
                key = 'guthaben'
                msg = balance_sms(config.get('sms'))
            elif art == 'guthaben':
                key = 'guthaben'
                msg = balance_letterxpress(config.get('letterxpress'))
            elif art == 'testsms':
                msg = test_sms_send(sms_zugang(config), req.get('an'))
            elif art == 'testmail':
                key = 'mail'
                konto = _konto(config, req.get('id') or HAUPT)
                key = 'mail' if (req.get('id') or HAUPT) == HAUPT else 'mail:' + str(req.get('id'))
                msg = test_mail_send(konto, req.get('an'))
            elif art == 'ziel':
                target = next((t for t in config['ablage'] if t['id'] == tid), None)
                if not target:
                    raise Fehler('Ziel nicht gefunden.')
                if target['art'] == 'sftp' and not target.get('hostkey'):
                    # Noch kein Serverschlüssel bestätigt: gleich abrufen, damit unten die Schaltfläche zum Übernehmen erscheint.
                    keys = ablage.scan_hostkey(target['host'], target['port'])
                    view(config, {'hostkeys': {target['id']: [{'zeile': k, 'fingerprint': ablage.fingerprint(k), 'art': k.split()[1]} for k in keys]}})
                    raise Fehler('Der Schlüssel des Servers ist noch nicht bestätigt. Er wurde abgerufen: Bitte unten den Fingerabdruck '
                                 'mit der Anzeige des NAS vergleichen und auf „Übernehmen“ klicken, dann erneut prüfen.')
                msg = ablage.test_target(target)
            else:
                raise Fehler('Unbekannte Prüfung.')
        except (Fehler, ablage.Fehler, OSError, subprocess.SubprocessError) as e:
            _test_record(key, False, str(e))
            raise Fehler(str(e)) from None
        _test_record(key, True, msg)
        return msg
    if action == 'zertifikat-holen':
        t2 = config.get('t2med')
        if not t2:
            raise Fehler('Bitte zuerst die Adresse des FHIR-Servers speichern.')
        pem = fetch_certificate(t2['base_url'])
        der = ssl.PEM_cert_to_DER_cert(pem)
        view(config, {'zertifikate': {'t2med': {'pem': pem, 'fingerprint': hashlib.sha256(der).hexdigest()}}})
        return 'Zertifikat des T2med-Servers abgerufen. Bitte den Fingerabdruck mit der Anzeige in T2med oder im Browser vergleichen und übernehmen.'
    if action == 'zertifikat-uebernehmen':
        status = json.loads((STATE / 'status.json').read_text(encoding='utf-8'))
        cand = (status.get('zertifikate') or {}).get('t2med')
        if not cand or not config.get('t2med') or cand.get('fingerprint') != req.get('fingerprint'):
            raise Fehler('Kein abgerufenes Zertifikat mit diesem Fingerabdruck.')
        config['t2med']['ca_pem'] = _cert(cand['pem'])
        config['t2med']['pin'] = True
        save(config)
        status['zertifikate'].pop('t2med', None)
        _write(STATE / 'status.json', status, 0o644)
        view(config, {'hinweise': distribute(config)})
        return 'Zertifikat des T2med-Servers übernommen; es wird ab jetzt fest geprüft.'
    if action == 'hostkey-holen':
        target = next((t for t in config['ablage'] if t['id'] == req.get('id') and t['art'] == 'sftp'), None)
        if not target:
            raise Fehler('SFTP-Ziel nicht gefunden.')
        keys = ablage.scan_hostkey(target['host'], target['port'])
        found = [{'zeile': k, 'fingerprint': ablage.fingerprint(k), 'art': k.split()[1]} for k in keys]
        view(config, {'hostkeys': {target['id']: found}})
        return 'Schlüssel des Servers abgerufen. Bitte den Fingerabdruck mit der Anzeige des NAS vergleichen und übernehmen.'
    if action == 'hostkey-uebernehmen':
        status = json.loads((STATE / 'status.json').read_text(encoding='utf-8'))
        cand = next((k for k in status.get('hostkeys', {}).get(str(req.get('id')), []) if k['fingerprint'] == req.get('fingerprint')), None)
        target = next((t for t in config['ablage'] if t['id'] == req.get('id')), None)
        if not cand or not target:
            raise Fehler('Kein abgerufener Schlüssel mit diesem Fingerabdruck.')
        target['hostkey'] = cand['zeile']
        save(config)
        status['hostkeys'].pop(target['id'], None)
        _write(STATE / 'status.json', status, 0o644)
        view(config, {'hinweise': distribute(config)})
        return 'Schlüssel des Servers übernommen; er wird ab jetzt fest geprüft.'
    raise Fehler('Anfrage ungültig.')
