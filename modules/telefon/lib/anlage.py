#!/usr/bin/env python3
"""Telefonanlage des Moduls telefon (Praxisherz): Asterisk-Konfiguration erzeugen, neu laden, Zustand lesen.

Übernommen aus Kienzlefax 3.5.0 von Dr. Thomas Kienzle (installer-modular/pjsip-provider.sh, extensions.sh,
telefonie-queue.sh): Leitungsvorlagen der Anbieter, gemeinsame Kanalgrenze (kfx_external_capacity), Faxversand
(fax-out, kfx_sendfax), Faxempfang (fax-in), Telefonieeingang, Warteschlange „praxis“ mit wachsender Rufgruppe,
interne Nebenstellen und Sipgate-Überlauf. Die Namen der Kontexte bleiben gleich, damit die Teile aus Kienzlefon
(Sprachmenü, Vermittlung) später darauf aufsetzen können.

Anders als dort: kein root, keine Dateien unter /etc/asterisk. Asterisk läuft als ph-telefon mit eigener
Konfiguration unter <Datenordner>/asterisk; die Einstellungen kommen als JSON von der Weboberfläche (stdin).

Aufrufe (als ph-telefon):
  anlage.py grundgeruest       Ordner und Grunddateien anlegen (vor dem Start von Asterisk, ohne Zugangsdaten)
  anlage.py pruefen   < json   Einstellungen prüfen, nichts schreiben
  anlage.py anwenden  < json   prüfen, Dateien schreiben, Asterisk neu laden
  anlage.py status             Zustand als JSON (Leitungen, Telefone, Gespräche, Warteschlange)
  anlage.py pflege             Protokolle und alte Empfangsreste aufräumen (täglich)
"""
from __future__ import annotations

import contextlib
import datetime
import glob
import hashlib
import ipaddress
import json
import os
import re
import secrets
import shutil
import sqlite3
import subprocess
import tomllib
import sys
import time
from pathlib import Path

E = os.environ.get
DATA = Path(E('PRAXISHERZ_DATEN', '/var/lib/praxisherz/telefon'))
AST = DATA / 'asterisk'
ETC = AST / 'etc'
EXCHANGE = Path(E('PRAXISHERZ_AUSTAUSCH', '/var/spool/praxisherz/austausch/dokumente_telefon'))
PROGRAM = Path(E('PRAXISHERZ_PROGRAMM', '/opt/praxisherz/telefon/current'))
ASTERISK = E('PRAXISHERZ_ASTERISK', '/usr/sbin/asterisk')
LOG_KEEP_DAYS = 7
# Protokoll der Anmeldungen (auch aller erfolgreichen): im Arbeitsspeicher, kurz und mit fester Obergrenze. Warnungen und Fehler (messages.log) bleiben auf der Platte.
ANMELDUNG_TAGE = 2
ANMELDUNG_MAX = 5 << 20      # höchstens so viel zusammen
ANMELDUNG_TEIL = 2 << 20     # so groß darf die laufende Datei werden; der Rest ist Luft bis zur nächsten Prüfung (lib/telefon-ereignisse, alle paar Sekunden)

PROVIDER_PORT = 5070
PHONE_PORT = 5060
PHONE_PORT_VPN = 5062   # zweiter Port für Telefone hinter Routern, die SIP auf 5060 abfangen (SIP-ALG, z. B. UniFi im VPN)
PHONE_PORT_TLS = 5063  # verschlüsselt (TLS für die Anmeldung, SRTP für die Sprache); 5061 gehört der TLS-Leitung von 1&1
PHONE_PORTS = (PHONE_PORT, PHONE_PORT_VPN, PHONE_PORT_TLS)
PROBE_CODE = '*43'       # PC als Telefon: Probeanruf – die Anlage schickt zurück, was sie hört
PC_PORT = 8768   # PC als Telefon: WebSocket der Anlage, nur 127.0.0.1; dorthin reicht nur nginx nach der Anmeldeprüfung durch ([web] websocket in module.toml)
TLS_PORT = 5061
RTP_START, RTP_END = 12000, 12999
AMI_PORT = 5038
AMI_USER = 'praxisherz-fax'
AMI_WEB_USER = 'praxisherz-web'
AMI_ABHEBEN_USER = 'praxisherz-abheben'         # „Annehmen“ am PC für ein Tischtelefon (src/Tischtelefon.php): nur PJSIPNotify, das verlangt „system“
AMI_EREIGNISSE_USER = 'praxisherz-ereignisse'   # Anrufstatistik (lib/telefon-ereignisse): lesen (call = Klingeln für „Akte öffnen“ am Arbeitsplatz), dazu Warteschlange (agent)
CA_LIST = '/etc/ssl/certs/ca-certificates.crt'

# Anmeldung beim Anbieter. Ohne max_retries hört Asterisk nach zehn Fehlversuchen für immer auf (bei einer Ablehnung sofort): Nach einer längeren Störung des
# Internets blieb die Leitung dann bis zum Neustart weg. Antwortet niemand, kommt der nächste Versuch bald; lehnt der Anbieter ab (z. B. falsches Passwort),
# nur selten, damit er die Praxis nicht sperrt. Die kurze Gültigkeit (ablauf, Vorgabe 120 s) bringt nach neuer Internetadresse Anrufe schnell zurück.
ANMELDEN = 'retry_interval=30\nforbidden_retry_interval=300\nfatal_retry_interval=300\nmax_retries=1000000\n'
VERBINDEN_WARTEN = 14        # Sekunden: so lange wartet „Neu verbinden“ auf den Anbieter (Asterisk meldet ab und nach etwa fünf Sekunden wieder an)

# Anbietervorlagen (pjsip-provider.sh und telefonie-queue.sh von Kienzlefax).
ANBIETER = {
    '1und1': {'name': '1&1 (UDP)', 'domain': 'sip.1und1.de', 'identify': '212.227.0.0/16'},
    '1und1-tls': {'name': '1&1 (TLS, verschlüsselt)', 'domain': 'sip.1und1.de', 'identify': '212.227.0.0/16', 'tls': True},
    'telekom': {'name': 'Telekom', 'domain': 'tel.t-online.de'},
    'sipgate': {'name': 'sipgate (Basic/Team)', 'domain': 'sipgate.de'},
    'sipgate-trunk': {'name': 'sipgate trunking (nur Überlauf)', 'domain': 'sipconnect.sipgate.de', 'identify': '217.10.68.150', 'trunk': True},
    'voip2gsm': {'name': 'voip2gsm', 'domain': 'b.vsip.eu', 'identify_domain': True, 'line': True, 'national': True},
    'fonial': {'name': 'Fonial / Plusnet', 'domain': 'sip.plusnet.de', 'proxy': 'sbc.sip.plusnet.de', 'line': True},
    'andere': {'name': 'Anderer Anbieter', 'domain': ''},
}
NOTRUF = {'110', '112', '115', '116116', '116117'}
# Sprachausgabe für die Ansagen von Kienzlefon: Piper (Standard, lokal), Google und Kokoro wahlweise.
TTS = ('piper', 'google', 'kokoro')

ID = re.compile(r'^[a-z0-9]{1,12}$')
NUMMER = re.compile(r'^\+?[0-9]{3,20}$')
NEBENSTELLE = re.compile(r'^[1-8][0-9]{2,3}$')
MAC = re.compile(r'^[0-9a-f]{12}$')
PC = re.compile(r'^(-|[A-Za-z0-9_.-]{1,64})$')   # Arbeitsplatz der Basis; „-“ = Nebenstelle eines früheren PC-Telefons, wartet auf den nächsten PC
PROV_SCHLUESSEL = re.compile(r'^[0-9a-f]{32}$')
ANNEHMEN = ('', 'dialog', 'endpunkt', 'webmenue')   # Weg, auf dem dieses Tischtelefon nach einem Klick am PC abhebt (gleich Tischtelefon::WEGE)
TELEFON_ADMIN = re.compile(r'^([A-Za-z0-9]{16,64}):([0-9]{6,12})$')   # Webmenü-Passwort:Admin-PIN eines Telefons (vergibt die Seite)
ZEITSERVER_VORGABE = 'de.pool.ntp.org'
ABRUF_SEKUNDEN = 86400   # so oft holen die Snom-Telefone ihre Einstellungen von selbst neu (settings_refresh_timer)
PROV_PORT = 8780   # Einrichtung der Telefone (lib/prov-dienst), nur aus den Praxisnetzen (Firewall)
HOST = re.compile(r'^(?=.{1,253}$)[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?(?:\.[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?)*(?::[0-9]{1,5})?$')
SIP_USER = re.compile(r'^[A-Za-z0-9_.+@-]{1,80}$')
URI = re.compile(r'^sip:[A-Za-z0-9_.+@:-]{1,150}$')
CONTROL = re.compile(r'[\x00-\x1f\x7f]')


class Fehler(Exception):
    pass


# ---- Prüfung -----------------------------------------------------------------------------------------------------
def _text(value, name: str, limit: int, required: bool = False) -> str:
    value = '' if value is None else str(value).strip()
    if required and not value:
        raise Fehler(f'{name}: Bitte ausfüllen.')
    if CONTROL.search(value) or len(value) > limit:
        raise Fehler(f'{name}: höchstens {limit} Zeichen, keine Steuerzeichen.')
    return value


def _name(value, name: str, limit: int = 40) -> str:
    """Anzeigename für Asterisk (callerid, Kommentar): keine Zeichen, die die Konfiguration brechen."""
    value = _text(value, name, limit)
    if re.search(r'[;<>"\\\[\]=,()|^$`]', value):
        raise Fehler(f'{name}: Bitte nur Buchstaben, Zahlen, Leerzeichen, Punkt, Bindestrich, & und /.')
    return value


def _ascii(text) -> str:
    text = str(text or '').strip()
    for a, b in (('ä', 'ae'), ('ö', 'oe'), ('ü', 'ue'), ('Ä', 'Ae'), ('Ö', 'Oe'), ('Ü', 'Ue'), ('ß', 'ss')):
        text = text.replace(a, b)
    return re.sub(r' +', ' ', re.sub(r'[^A-Za-z0-9 .&/-]', '', text)).strip()


def _kuerzen(text: str, limit: int) -> str:
    if len(text) > limit:
        cut = text[:limit]
        text = cut.rsplit(' ', 1)[0] if ' ' in cut and text[limit] != ' ' else cut
    return text.strip(' .&/-')


def kennung_kurz(name) -> str:
    """Stationskennung im Faxprotokoll: T.30 erlaubt nur 20 Zeichen (ASCII); an Wortgrenze gekürzt."""
    return _kuerzen(_ascii(name), 20) or 'Fax'


def kennung_aus_praxis(praxis) -> str:
    """Vorgabe der Faxkennung (Name im Faxkopf): Praxisname der Basis ohne Sonderzeichen, höchstens 60 Zeichen; sonst „Fax“."""
    return _kuerzen(_ascii(praxis), 60) or 'Fax'


def _pattern(value, regex: re.Pattern, name: str, example: str, required: bool = False) -> str:
    value = '' if value is None else str(value).strip()
    if not value:
        if required:
            raise Fehler(f'{name}: Bitte ausfüllen (z. B. {example}).')
        return ''
    if not regex.match(value):
        raise Fehler(f'{name}: „{value[:40]}“ ist ungültig (z. B. {example}).')
    return value


def _int(value, name: str, low: int, high: int, default: int) -> int:
    if value in (None, ''):
        return default
    try:
        n = int(value)
    except (TypeError, ValueError):
        raise Fehler(f'{name}: Bitte eine Zahl angeben.') from None
    if not low <= n <= high:
        raise Fehler(f'{name}: zwischen {low} und {high}.')
    return n


def _net(value, name: str) -> str:
    """Ein oder mehrere IPv4-Netze, getrennt durch Komma oder Leerzeichen (z. B. VPN und Praxisnetz); Rückgabe: normalisiert, mit Komma."""
    value = _text(value, name, 200)
    if not value:
        return ''
    out: list[str] = []
    for part in re.split(r'[,;\s]+', value):
        if not part:
            continue
        try:
            net = ipaddress.ip_network(part, strict=False)
        except ValueError:
            raise Fehler(f'{name}: „{part[:43]}“ ist kein Netz (z. B. 192.0.2.0/24; mehrere mit Komma trennen).') from None
        if net.version != 4:
            raise Fehler(f'{name}: nur IPv4-Netze.')
        if str(net) not in out:
            out.append(str(net))
    if len(out) > 8:
        raise Fehler(f'{name}: höchstens 8 Netze.')
    return ','.join(out)


def did(value) -> str:
    """Rufnummer, wie sie der Anbieter in der Anfrage schickt: Ziffern, ein führendes + wird entfernt."""
    return str(value or '').strip().lstrip('+')


def _rueckruf():
    """lib/kzf_rueckruf.py (Rückruf aus der Warteschlange)."""
    if str(Path(__file__).resolve().parent) not in sys.path:
        sys.path.insert(0, str(Path(__file__).resolve().parent))
    import kzf_rueckruf
    return kzf_rueckruf


def check(cfg: dict) -> dict:
    """Einstellungen prüfen und vereinheitlichen. Wirft Fehler mit einer verständlichen Meldung."""
    if not isinstance(cfg, dict):
        raise Fehler('Einstellungen fehlen.')
    out: dict = {'leitungen': [], 'nebenstellen': []}
    ids = set()
    for n, raw in enumerate(cfg.get('leitungen') or [], 1):
        if not isinstance(raw, dict):
            raise Fehler('Leitung ungültig.')
        lid = _pattern(raw.get('id'), ID, f'Leitung {n}', 'l1', required=True)
        if lid in ids:
            raise Fehler(f'Leitung {n}: Kennung doppelt.')
        ids.add(lid)
        anbieter = str(raw.get('anbieter') or '')
        if anbieter not in ANBIETER:
            raise Fehler(f'Leitung {n}: Bitte einen Anbieter wählen.')
        vorlage = ANBIETER[anbieter]
        name = _name(raw.get('name'), f'Leitung {n}: Name', 40) or vorlage['name']
        line = {
            'id': lid, 'name': name, 'anbieter': anbieter,
            'benutzer': _pattern(raw.get('benutzer'), SIP_USER, f'{name}: Benutzername', '4930123456', required=True),
            'passwort': _text(raw.get('passwort'), f'{name}: Passwort', 128, required=True),
            'domain': _pattern(raw.get('domain'), HOST, f'{name}: Server', 'sip.example.org') or vorlage['domain'],
            'nummer': did(_pattern(raw.get('nummer'), NUMMER, f'{name}: Rufnummer', '4930123456')),
            'proxy': _pattern(raw.get('proxy'), HOST, f'{name}: Proxy', 'sbc.example.org') or vorlage.get('proxy', ''),
            'identify': _text(raw.get('identify'), f'{name}: Absender-Netz', 200),
            'client_uri': _pattern(raw.get('client_uri'), URI, f'{name}: Client-URI', 'sip:4930123456@sip.example.org'),
            'from_user': _pattern(raw.get('from_user'), SIP_USER, f'{name}: From-User', '4930123456'),
            'ablauf': _int(raw.get('ablauf'), f'{name}: Registrierungsdauer', 60, 3600, 600 if vorlage.get('trunk') else 120),
            'codecs': _codecs(raw.get('codecs'), name),
        }
        if not line['domain']:
            raise Fehler(f'{name}: Bitte den SIP-Server des Anbieters angeben.')
        if any(c in line['passwort'] for c in '\r\n'):
            raise Fehler(f'{name}: Passwort ohne Zeilenumbruch.')
        if line['identify'] == '-':
            line['identify'] = ''
        elif not line['identify']:
            line['identify'] = line['domain'].split(':')[0] if vorlage.get('identify_domain') else vorlage.get('identify', '')
        for part in [p for p in line['identify'].split(',') if p.strip()]:
            part = part.strip()
            try:
                ipaddress.ip_network(part, strict=False)
            except ValueError:
                if not HOST.match(part):
                    raise Fehler(f'{name}: Absender-Netz „{part[:40]}“ ist weder Netz noch Servername.') from None
        if vorlage.get('line') and not line['nummer']:
            raise Fehler(f'{name}: {vorlage["name"]} braucht die Rufnummer der Leitung.')
        out['leitungen'].append(line)
    by_id = {x['id']: x for x in out['leitungen']}

    def pick(value, name: str, required: bool) -> str:
        value = str(value or '')
        if not value:
            if required:
                raise Fehler(f'{name}: Bitte eine Leitung wählen.')
            return ''
        if value not in by_id:
            raise Fehler(f'{name}: Leitung unbekannt.')
        return value

    f = cfg.get('fax') or {}
    fax = {'leitung': pick(f.get('leitung'), 'Fax', False)}
    if fax['leitung']:
        if ANBIETER[by_id[fax['leitung']]['anbieter']].get('trunk'):
            raise Fehler('Fax: sipgate trunking ist nur für den Telefonie-Überlauf vorgesehen.')
        fax['nummer'] = did(_pattern(f.get('nummer'), NUMMER, 'Faxnummer', '4930123459', required=True))
        fax['kennung'] = _pattern(f.get('kennung'), NUMMER, 'Absendernummer für Faxe', '4930123459') or fax['nummer']
        fax['name'] = _name(f.get('name'), 'Faxkennung', 60) or kennung_aus_praxis(cfg.get('praxis'))
        fax['t38'] = f.get('t38') is True
    out['fax'] = fax

    t = cfg.get('telefon') or {}
    tel = {'leitung_ein': pick(t.get('leitung_ein'), 'Telefon (eingehend)', False)}
    if tel['leitung_ein']:
        if ANBIETER[by_id[tel['leitung_ein']]['anbieter']].get('trunk'):
            raise Fehler('Telefon: sipgate trunking ist nur für den Überlauf vorgesehen.')
        tel['nummer_ein'] = did(_pattern(t.get('nummer_ein'), NUMMER, 'Telefonnummer der Praxis', '4930123456', required=True))
        if fax.get('nummer') and fax['nummer'] == tel['nummer_ein']:
            raise Fehler('Telefonnummer und Faxnummer müssen verschieden sein.')
        tel['leitung_aus'] = pick(t.get('leitung_aus'), 'Telefon (ausgehend)', False) or tel['leitung_ein']
        if ANBIETER[by_id[tel['leitung_aus']]['anbieter']].get('trunk'):
            raise Fehler('Telefon (ausgehend): sipgate trunking ist nur für den Überlauf vorgesehen.')
        tel['kennung_aus'] = _pattern(t.get('kennung_aus'), NUMMER, 'Absendernummer beim Anrufen', '4930123456') or tel['nummer_ein']
        tel['aus_zaehlt'] = t.get('aus_zaehlt', True) is not False
        tel['ausland'] = t.get('ausland') is True
        tel['sonderrufnummern'] = t.get('sonderrufnummern') is True
    out['telefon'] = tel

    u = cfg.get('ueberlauf') or {}
    ueb = {'leitung': pick(u.get('leitung'), 'Überlauf', False)}
    if ueb['leitung']:
        if not tel['leitung_ein']:
            raise Fehler('Überlauf: zuerst die eingehende Telefonleitung einrichten.')
        if not ANBIETER[by_id[ueb['leitung']]['anbieter']].get('trunk'):
            raise Fehler('Überlauf: nur mit einer Leitung „sipgate trunking“.')
        ueb['nummer'] = did(_pattern(u.get('nummer'), NUMMER, 'Überlauf-Rufnummer', '4930123457', required=True))
    out['ueberlauf'] = ueb

    k = cfg.get('kanaele') or {}
    kan = {'gesamt': _int(k.get('gesamt'), 'Kanäle insgesamt', 1, 60, 4)}
    kan['telefon'] = _int(k.get('telefon'), 'Kanäle für Telefon', 1, 60, min(3, kan['gesamt']))
    kan['fax'] = _int(k.get('fax'), 'Kanäle für Fax', 1, 60, min(3, kan['gesamt']))
    kan['ueberlauf'] = _int(k.get('ueberlauf'), 'Kanäle des Überlaufs', 1, 30, 2)
    if kan['telefon'] > kan['gesamt'] or kan['fax'] > kan['gesamt']:
        raise Fehler('Kanäle: Telefon und Fax dürfen die Gesamtzahl nicht überschreiten.')
    out['kanaele'] = kan
    ws = cfg.get('warteschlange') or {}
    out['warteschlange'] = {'max_wartend': _int(ws.get('max_wartend'), 'Wartende Anrufer', 1, 50, 5),
                            'rufversuch': _int(ws.get('rufversuch'), 'Rufversuch', RUFVERSUCH[0], RUFVERSUCH[1], RUFVERSUCH_VORGABE)}
    try:
        out['warteschlange']['rueckruf'] = _rueckruf().pruefen(ws.get('rueckruf'))
    except ValueError as e:
        raise Fehler(str(e)) from None

    seen = set()
    macs: dict[str, str] = {}
    for n, raw in enumerate(cfg.get('nebenstellen') or [], 1):
        if not isinstance(raw, dict):
            raise Fehler('Nebenstelle ungültig.')
        num = _pattern(raw.get('nummer'), NEBENSTELLE, f'Nebenstelle {n}', '201', required=True)
        if num in seen:
            raise Fehler(f'Nebenstelle {num} ist doppelt.')
        if num in NOTRUF or num.startswith('11'):
            raise Fehler(f'Nebenstelle {num}: 11x ist für Notrufe und Sonderdienste reserviert.')
        seen.add(num)
        pw = _text(raw.get('passwort'), f'Nebenstelle {num}: Passwort', 128, required=True)
        if len(pw) < 16 or not re.fullmatch(r'[A-Za-z0-9]+', pw):
            raise Fehler(f'Nebenstelle {num}: Passwort zu schwach (mindestens 16 Buchstaben und Ziffern).')
        pc = str(raw.get('pc') or '')
        if pc and not PC.match(pc):
            raise Fehler(f'Nebenstelle {num}: Arbeitsplatz ungültig.')
        tisch = str(raw.get('tisch') or '') if pc and pc != '-' else ''      # Rechner neben einem Tischtelefon: dessen Nummer (rechner_anwenden)
        if tisch and not NEBENSTELLE.match(tisch):
            raise Fehler(f'Nebenstelle {num}: Tischtelefon ungültig.')
        if pc:       # der Rechner selbst ist das Telefon (Browser, WebSocket): kein Gerät, keine Einrichtung, immer eine Anmeldung
            raw = {**{k: raw[k] for k in ('name', 'warteschlange', 'direkt') if k in raw}, 'tasten': []}
        mac = re.sub(r'[\s:.-]', '', str(raw.get('mac') or '')).lower()
        if mac and not MAC.match(mac):
            raise Fehler(f'Nebenstelle {num}: MAC-Adresse ungültig (12 Zeichen 0–9 und a–f, z. B. 00:04:13:A1:B2:C3).')
        if mac and mac in macs:
            raise Fehler(f'Nebenstelle {num}: Die MAC-Adresse gehört schon zu Telefon {macs[mac]}.')
        if mac:
            macs[mac] = num
        modell = str(raw.get('modell') or '').strip().upper()
        if modell and not MODELL.match(modell):
            raise Fehler(f'Nebenstelle {num}: Modell ungültig (z. B. D735).')
        try:
            port = int(raw.get('port') or PHONE_PORT)
        except (TypeError, ValueError):
            port = 0
        if port not in PHONE_PORTS:
            raise Fehler(f'Nebenstelle {num}: Port {PHONE_PORT}, {PHONE_PORT_VPN} oder {PHONE_PORT_TLS} (verschlüsselt).')
        webmenue = str(raw.get('webmenue') or '').strip().lower()
        if webmenue and not re.fullmatch(r'[a-z0-9]([a-z0-9.-]{0,251}[a-z0-9])?(:[0-9]{1,5})?', webmenue):
            raise Fehler(f'Nebenstelle {num}: Adresse fürs Webmenü ungültig (z. B. 192.0.2.7:8080).')
        admin = str(raw.get('admin') or '')
        if admin and not TELEFON_ADMIN.match(admin):
            raise Fehler(f'Nebenstelle {num}: Admin-Zugang des Telefons ungültig.')
        annehmen = str(raw.get('annehmen') or '')
        if annehmen not in ANNEHMEN:
            raise Fehler(f'Nebenstelle {num}: „Annehmen am PC“ ungültig.')
        out['nebenstellen'].append({'nummer': num, 'annehmen': annehmen, 'name': _name(raw.get('name'), f'Nebenstelle {num}: Name', 30) or f'Telefon {num}',
                                    'passwort': pw, 'warteschlange': raw.get('warteschlange', True) is not False, 'mac': mac, 'modell': modell, 'port': port, 'admin': admin,
                                    'webmenue': webmenue, 'pc': pc, **({'tisch': tisch} if tisch else {}),
                                    'tasten': raw.get('tasten'), 'direkt': raw.get('direkt', True) is not False,
                                    'geraete': 2 if str(raw.get('geraete') or '1') == '2' else 1})
    feste = {x['nummer'] for x in out['nebenstellen'] if not x['pc']}
    for x in out['nebenstellen']:
        if x.get('tisch') and x['tisch'] not in feste:      # Tischtelefon gelöscht: der Rechner ist ein eigenes Telefon
            del x['tisch']
    if len(out['nebenstellen']) > 100:
        raise Fehler('Höchstens 100 Nebenstellen.')
    out['durchwahlen'] = durchwahlen_pruefen(cfg.get('durchwahlen'), out, pick)
    # Tasten der Telefone (Snom): gemeinsame Liste für alle, je Telefon auf Wunsch eine eigene (None = die gemeinsame gilt).
    namen = {x['nummer']: x['name'] for x in out['nebenstellen']}
    out['tasten'] = _tasten(cfg.get('tasten'), 'Tasten für alle Telefone', namen)
    for x in out['nebenstellen']:
        x['tasten'] = None if x['tasten'] is None else _tasten(x['tasten'], f'Tasten von Telefon {x["nummer"]}', namen)
    pv = cfg.get('provisionierung') if isinstance(cfg.get('provisionierung'), dict) else {}
    schluessel = str(pv.get('schluessel') or '')
    if schluessel and not PROV_SCHLUESSEL.match(schluessel):
        raise Fehler('Einrichtung der Telefone: Schlüssel ungültig.')
    if pv.get('aktiv') is True and not schluessel:
        raise Fehler('Einrichtung der Telefone: Schlüssel fehlt.')
    zeitserver = _pattern(pv.get('zeitserver'), HOST, 'Zeitserver der Telefone', ZEITSERVER_VORGABE) or ZEITSERVER_VORGABE
    weiter = str(pv.get('weiterverbinden') or WEITERVERBINDEN_VORGABE)
    if weiter not in WEITERVERBINDEN:
        raise Fehler('Weiterverbinden: angekündigt oder direkt wählen.')
    thema = str(pv.get('thema') or THEMA_VORGABE)
    if thema not in THEMEN:
        raise Fehler('Farbschema der Telefone: dunkel oder hell wählen.')
    buch = str(pv.get('telefonbuch') or TELEFONBUCH_VORGABE)
    if buch not in TELEFONBUCH:
        raise Fehler('Telefonbuch der Telefone: aus, Einrichtungen oder auch Patienten wählen.')
    privat = str(pv.get('privat') or 'aus')
    if privat not in PRIVAT:
        raise Fehler('Privatpatienten am Telefon: aus, Name oder Bild wählen.')
    out['provisionierung'] = {'aktiv': pv.get('aktiv') is True, 'schluessel': schluessel, 'zeitserver': zeitserver, 'firmware_direkt': pv.get('firmware_direkt') is True,
                              'weiterverbinden': weiter, 'thema': thema, 'telefonbuch': buch, 'privat': privat}

    kz = cfg.get('kienzlefon') or {}
    tts = str(kz.get('tts') or 'piper')
    if tts not in TTS:
        raise Fehler('Sprachausgabe: Piper, Google oder Kokoro wählen.')
    g = kz.get('google') if isinstance(kz.get('google'), dict) else {}
    google = {'schluessel': _text(g.get('schluessel'), 'Google-Schlüssel', 200), 'stimme': _text(g.get('stimme'), 'Google-Stimme', 60) or 'de-DE-Chirp3-HD-Enceladus',
              'tempo': g.get('tempo') if g.get('tempo') not in (None, '') else 0.93}
    if google['schluessel'] and not re.fullmatch(r'[A-Za-z0-9_-]{20,200}', google['schluessel']):
        raise Fehler('Google-Schlüssel: nur Buchstaben, Ziffern, - und _ (so wie in der Google Cloud Console angezeigt).')
    if not re.fullmatch(r'[a-z]{2}-[A-Z]{2}-[A-Za-z0-9-]{1,50}', google['stimme']):
        raise Fehler('Google-Stimme: z. B. de-DE-Chirp3-HD-Enceladus.')
    try:
        google['tempo'] = round(float(str(google['tempo']).replace(',', '.')), 2)
    except ValueError:
        raise Fehler('Google-Sprechtempo: Zahl zwischen 0,25 und 2.') from None
    if not 0.25 <= google['tempo'] <= 2.0:
        raise Fehler('Google-Sprechtempo: Zahl zwischen 0,25 und 2.')
    if tts == 'google' and not google['schluessel']:
        raise Fehler('Sprachausgabe Google: Bitte den Google-Schlüssel eintragen (Text-to-Speech API).')
    wartemusik = str(kz.get('wartemusik') or 'klingelzeichen')
    if wartemusik not in ('klingelzeichen', 'musik'):
        raise Fehler('Wartemusik: Klingelzeichen oder Musik wählen.')
    out['kienzlefon'] = {'aktiv': kz.get('aktiv') is True, 'tts': tts, 'google': google, 'wartemusik': wartemusik,
                         'whisper_genau': kz.get('whisper_genau') is True, 'rufgruppen': kz.get('rufgruppen') is True}
    # Einfacher Ablauf (lib/kzf_einfach.py): Tasten 1/2/3/9, Texte; Vorgabe an.
    if str(Path(__file__).resolve().parent) not in sys.path:
        sys.path.insert(0, str(Path(__file__).resolve().parent))
    import kzf_einfach
    try:
        out['kienzlefon']['einfach'] = kzf_einfach.pruefen(kz.get('einfach'))
    except kzf_einfach.Fehler as e:
        raise Fehler(f'Einfacher Ablauf: {e}') from None
    # Texte zum Akuttermin im Telefonmenü (lib/kzf_akut.py); ein- und ausgeschaltet wird es im Modul Kalender
    import kzf_akut
    try:
        out['kienzlefon']['akut'] = kzf_akut.pruefen(kz.get('akut'))
    except kzf_akut.Fehler as e:
        raise Fehler(f'Akuttermin: {e}') from None
    if out['kienzlefon']['rufgruppen'] and not out['kienzlefon']['aktiv']:
        raise Fehler('Rufgruppen brauchen das eingeschaltete Sprachmenü.')
    out['kienzlefon']['klingeln'] = klingeln_pruefen(kz.get('klingeln'), [str(x['nummer']) for x in out['nebenstellen'] if x['warteschlange']])
    if out['kienzlefon']['aktiv'] and not tel.get('leitung_ein'):
        raise Fehler('Sprachmenü: zuerst die eingehende Telefonleitung unter „Rufnummern“ wählen.')
    if out['kienzlefon']['aktiv']:
        # Kienzlefon erwartet die Telefone der Warteschlange als lückenlose Reihe (wie Kienzlefax: erste Nummer und Anzahl).
        reihe = sorted(int(x['nummer']) for x in out['nebenstellen'] if x['warteschlange'])
        if not reihe:
            raise Fehler('Sprachmenü: Bitte zuerst mindestens ein Telefon anlegen, das in der Warteschlange klingelt.')
        if reihe != list(range(reihe[0], reihe[0] + len(reihe))):
            raise Fehler(f'Sprachmenü: Die Telefone der Warteschlange müssen fortlaufend nummeriert sein (z. B. 201, 202, 203); jetzt: {", ".join(map(str, reihe))}.')
    if any(x['pc'] for x in out['nebenstellen']) and not pc_telefon_moeglich():
        raise Fehler('Rechner als Telefon: Der Telefonanlage dieses Servers fehlt der Teil für Browser (Paket asterisk-modules).')
    nz = cfg.get('netz') or {}
    netz = {'lokal': _net(nz.get('lokal'), 'Netz der Telefone'), 'erlaubt': _net(nz.get('erlaubt'), 'Erlaubtes Netz für Telefone'),
            'extern': _pattern(nz.get('extern'), HOST, 'Öffentliche Adresse', 'praxis.example.org')}
    if (any(not x['pc'] for x in out['nebenstellen']) or out['kienzlefon']['aktiv']) and not netz['lokal']:
        raise Fehler('Netz der Telefone: Bitte angeben (z. B. 192.0.2.0/24), sonst darf sich kein Telefon anmelden.')
    if not netz['erlaubt']:
        netz['erlaubt'] = netz['lokal']
    out['netz'] = netz
    kt = cfg.get('klingelton') if isinstance(cfg.get('klingelton'), dict) else {}
    out['klingelton'] = {}
    for gruppe in ('normal', 'rot'):
        wert = str(kt.get(gruppe) or 'standard')
        if wert not in KLINGELTOENE:
            raise Fehler(f'Klingelton für {"ROT" if gruppe == "rot" else "Normal"}: ungültig.')
        out['klingelton'][gruppe] = wert
    out['praxis'] = _name(cfg.get('praxis'), 'Praxisname', 60)   # leer: bisherigen Namen behalten (Aufruf aus einem Haken)
    return out


# ---- Erzeugen ----------------------------------------------------------------------------------------------------
def cfg_value(value: str) -> str:
    """Wert für eine Asterisk-Konfigurationszeile (wie ast_cfg_value in Kienzlefax)."""
    return value.replace('\\', '\\\\').replace(';', '\\;')


def endpoint(lid: str) -> str:
    return f'kfx-leitung-{lid}'


def module_dir() -> str:
    for d in sorted(glob.glob('/usr/lib/*/asterisk/modules')) + ['/usr/lib/asterisk/modules']:
        if Path(d).is_dir():
            return d
    return '/usr/lib/x86_64-linux-gnu/asterisk/modules'


DURCHWAHL_MAX = 10


def durchwahlen_pruefen(roh, c: dict, pick) -> list[dict]:
    """Direktdurchwahlen (Wunsch des Nutzers 21.12.2026): Anrufe auf einer Leitung bzw. Rufnummer klingeln rund um die Uhr direkt an einer
    Nebenstelle – ohne Sprachmenü, Warteschlange und Öffnungszeiten. Ohne Rufnummer gehört die ganze Leitung der Durchwahl."""
    if roh is None:
        return []
    if not isinstance(roh, list):
        raise Fehler('Direktdurchwahlen ungültig.')
    if len(roh) > DURCHWAHL_MAX:
        raise Fehler(f'Höchstens {DURCHWAHL_MAX} Direktdurchwahlen.')
    nebenstellen = {str(x['nummer']) for x in c['nebenstellen']}
    belegt = {n: z for n, z in ((c['fax'].get('nummer'), 'Fax'), (c['telefon'].get('nummer_ein'), 'Telefon'), (c['ueberlauf'].get('nummer'), 'Überlauf')) if n}
    andere = {lid for lid in (c['fax'].get('leitung'), c['telefon'].get('leitung_ein'), c['ueberlauf'].get('leitung')) if lid}
    aus: list[dict] = []
    for n, raw in enumerate(roh, 1):
        if not isinstance(raw, dict):
            raise Fehler('Direktdurchwahl ungültig.')
        name = f'Direktdurchwahl {n}'
        leitung = pick(raw.get('leitung'), name, True)
        nummer = did(_pattern(raw.get('nummer'), NUMMER, f'{name}: Rufnummer', '4930123458'))
        ziel = str(raw.get('ziel') or '')
        if ziel not in nebenstellen:
            raise Fehler(f'{name}: Bitte das Telefon wählen, an dem es klingeln soll.')
        if nummer:
            if nummer in belegt:
                raise Fehler(f'{name}: Die Rufnummer {nummer} gehört schon zu {belegt[nummer]}.')
            belegt[nummer] = name
        elif leitung in andere or any(d['leitung'] == leitung for d in aus):
            raise Fehler(f'{name}: Ohne Rufnummer gehört die ganze Leitung der Durchwahl – diese Leitung wird aber schon anders genutzt. Bitte die Rufnummer angeben.')
        if any(d['leitung'] == leitung and not d['nummer'] for d in aus):
            raise Fehler(f'{name}: Die Leitung gehört schon ganz einer anderen Direktdurchwahl.')
        aus.append({'leitung': leitung, 'nummer': nummer, 'ziel': ziel})
        andere.add(leitung)
    return aus


DURCHWAHL = r"""
; =============================================================================
; DIREKTDURCHWAHL (Praxisherz): klingelt rund um die Uhr am gewählten Telefon, ohne Sprachmenü, Warteschlange und Öffnungszeiten.
; =============================================================================
[ph-durchwahl]
@ZIELE@
"""


def durchwahl_kontext(c: dict) -> str:
    ziele = sorted({d['ziel'] for d in c.get('durchwahlen') or []}, key=int)
    if not ziele:
        return ''
    agi = f"{PROGRAM / 'lib' / 'anrufername.agi'},{DATA}"
    bild = f',,{KLINGELTON_GOSUB}' if c['provisionierung']['privat'] == 'bild' else ''
    zeilen = ''.join(f'exten => {z},1,NoOp(Direktdurchwahl zu {z})\n same => n,AGI({agi})\n same => n,Set(CHANNEL(language)=de)\n'
                     f' same => n,Dial(PJSIP/{z}{bild})\n same => n,GotoIf($["${{DIALSTATUS}}"="BUSY"]?besetzt)\n same => n,Hangup()\n'
                     f' same => n(besetzt),Busy(10)\n' for z in ziele)
    return DURCHWAHL.replace('@ZIELE@', zeilen.rstrip('\n'))


def roles(c: dict) -> dict[str, list[tuple[str, str]]]:
    """Je Leitung die eingehenden Ziele: (Rufnummer, Dialplan-Ziel)."""
    out: dict[str, list[tuple[str, str]]] = {x['id']: [] for x in c['leitungen']}
    if c['fax'].get('leitung'):
        out[c['fax']['leitung']].append((c['fax']['nummer'], 'fax-in,s,1'))
    if c['telefon'].get('leitung_ein'):
        out[c['telefon']['leitung_ein']].append((c['telefon']['nummer_ein'], 'kfx-phone-in,s,1'))
    if c['ueberlauf'].get('leitung'):
        out[c['ueberlauf']['leitung']].append((c['ueberlauf']['nummer'], 'kfx-phone-overflow-in,s,1'))
    for d in c.get('durchwahlen') or []:
        out[d['leitung']].append((d['nummer'], f"ph-durchwahl,{d['ziel']},1"))
    return out


def fax_line(c: dict) -> set[str]:
    return {c['fax']['leitung']} if c['fax'].get('leitung') else set()


T38_AN = 't38_udptl=yes\nt38_udptl_ec=redundancy\nt38_udptl_nat=yes\nt38_udptl_maxdatagram=400'


CODECS = ('g722', 'alaw', 'ulaw')   # wählbar je Leitung (gleich Anlage::CODECS im PHP-Teil)


def _codecs(roh, name: str) -> str:
    """Codecs einer Leitung in der Reihenfolge des Vorrangs, z. B. „g722,alaw,ulaw“; '' = Vorgabe (codecs_von). alaw oder ulaw muss dabei sein,
    sonst gehen Gespräche zu Gegenstellen ohne HD nicht."""
    teile = roh if isinstance(roh, list) else str(roh or '').split(',')
    liste: list[str] = []
    for t in teile:
        t = str(t).strip().lower()
        if not t:
            continue
        if t not in CODECS:
            raise Fehler(f'{name}: Codec „{t[:12]}“ unbekannt (g722, alaw, ulaw).')
        if t not in liste:
            liste.append(t)
    if liste and not {'alaw', 'ulaw'} & set(liste):
        raise Fehler(f'{name}: Bitte alaw oder ulaw als Rückfall mit auswählen.')
    return ','.join(liste)


def codecs_von(line: dict, carries_fax: bool) -> str:
    """Codecs einer Leitung: Fax nur mit alaw/ulaw (G.722 verfälscht Faxtöne), sonst die gewählte Reihenfolge, ohne Wahl alaw/ulaw.
    G.722 ist in keiner Vorgabe mehr (Meldung des Nutzers 23.12.2026: ging weder intern noch über die Leitungen); nur wer es ausdrücklich wählt."""
    if carries_fax:
        return 'alaw,ulaw'
    if line.get('codecs'):
        return line['codecs']
    return 'alaw,ulaw'


def render_line(line: dict, carries_fax: bool, t38: bool = False) -> str:
    """identify_by=ip: Eine Leitung erkennt Anrufe nur an der Adresse des Anbieters (identify) oder am Kennzeichen ihrer Anmeldung (line=yes),
    nie am Namen im Absender – den könnte jeder einsetzen, auch über den WebSocket der PCs, und so ohne Zugang einen Anruf von außen vortäuschen."""
    v = ANBIETER[line['anbieter']]
    name = endpoint(line['id'])
    transport = 'transport-1und1-tls' if v.get('tls') else 'transport-udp'
    if v.get('tls'):
        server_uri = aor_contact = 'sip:tls-sip.1und1.de:5061\\;transport=tls'
    else:
        server_uri = aor_contact = f'sip:{line["domain"]}'
    client_uri = line['client_uri'] or f'sip:{line["benutzer"]}@{line["domain"]}'
    proxy = ''
    if line['proxy']:
        uri = line['proxy'].removeprefix('sip:')
        proxy = f'outbound_proxy=sip:{cfg_value(uri if ";lr" in uri else uri + ";lr")}'
    contact_user = line['benutzer']
    line_cfg = ''
    if v.get('line'):
        contact_user = line['nummer']
        line_cfg = f'line=yes\nendpoint={name}\n'
    if v.get('trunk'):
        server_uri = f'sip:{line["benutzer"]}@{line["domain"]}'
        contact_user = 'inbound-calls'
        line_cfg = f'line=yes\nendpoint={name}\n'
    codecs = codecs_von(line, carries_fax)
    media = 'media_encryption=sdes\nmedia_encryption_optimistic=no\n' if v.get('tls') else ''
    trust = 'trust_id_inbound=yes\n' if v.get('trunk') else 'trust_id_outbound=yes\n'
    out = (f'\n; Leitung {line["id"]}: {line["name"]} ({v["name"]})\n'
           f'[{name}-registration]\ntype=registration\ntransport={transport}\noutbound_auth={name}-auth\nserver_uri={server_uri}\n'
           f'client_uri={cfg_value(client_uri)}\ncontact_user={contact_user}\n{line_cfg}{ANMELDEN}'
           f'expiration={line["ablauf"]}\n' + (proxy + '\n' if proxy else '') +
           f'\n[{name}-auth]\ntype=auth\nauth_type=userpass\nusername={cfg_value(line["benutzer"])}\npassword={cfg_value(line["passwort"])}\n'
           f'\n[{name}-aor]\ntype=aor\ncontact={aor_contact}\n' + (proxy + '\n' if proxy else '') +
           f'\n[{name}]\ntype=endpoint\nidentify_by=ip\ntransport={transport}\ncontext={name}-in\ndisallow=all\nallow={codecs}\n{media}'
           f'outbound_auth={name}-auth\naors={name}-aor\ndirect_media=no\nrewrite_contact=yes\nrtp_symmetric=yes\nforce_rport=yes\n'
           f'{T38_AN if t38 else "t38_udptl=no\nt38_udptl_nat=no"}\n'
           f'from_user={cfg_value(line["from_user"] or line["benutzer"])}\nfrom_domain={line["domain"].split(":")[0]}\n'
           f'send_pai=yes\nsend_rpid=yes\n{trust}' + (proxy + '\n' if proxy else ''))
    matches = [p.strip() for p in line['identify'].split(',') if p.strip()]
    if matches:
        out += f'\n[{name}-identify]\ntype=identify\nendpoint={name}\n' + ''.join(f'match={m}\n' for m in matches)
    return out


def render_pjsip(c: dict) -> tuple[str, str]:
    """pjsip.conf (Transporte, Leitungen) und pjsip-kfx-telefonie.conf (Telefone) wie Kienzlefax."""
    tls = any(ANBIETER[x['anbieter']].get('tls') for x in c['leitungen'])
    nets = ['10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16']
    lokal = [n for n in c['netz']['lokal'].split(',') if n]
    for n in lokal:
        if not any(ipaddress.ip_network(n).subnet_of(ipaddress.ip_network(g)) for g in nets):
            nets.append(n)
    ext = c['netz']['extern']
    external = f'external_signaling_address={ext}\nexternal_media_address={ext}\n' if ext else ''
    local = ''.join(f'local_net={n}\n' for n in nets)
    out = ('; Erzeugt vom Modul telefon von Praxisherz (Vorlagen aus Kienzlefax). Änderungen gehen verloren.\n\n'
           '[system]\ntype=system\ncompact_headers=yes\n\n[global]\ntype=global\nuser_agent=Praxisherz\n\n'
           f'[transport-udp]\ntype=transport\nprotocol=udp\nbind=0.0.0.0:{PROVIDER_PORT}\n{external}{local}')
    if tls:
        out += (f'\n[transport-1und1-tls]\ntype=transport\nprotocol=tls\nbind=0.0.0.0:{TLS_PORT}\nmethod=tlsv1_2\nverify_server=yes\n'
                f'verify_client=no\nrequire_client_cert=no\nca_list_file={CA_LIST}\nallow_reload=no\n{external}{local}')
    phone = '; Erzeugt vom Modul telefon (Telefone wie Kienzlefax telefonie-queue.sh).\n'
    if c['nebenstellen'] or c['kienzlefon']['aktiv']:
        phone += f'\n[transport-kfx-phone]\ntype=transport\nprotocol=udp\nbind=0.0.0.0:{PHONE_PORT}\n' + ''.join(f'local_net={n}\n' for n in lokal)
        if any(x.get('port') == PHONE_PORT_VPN for x in c['nebenstellen']):
            phone += f'\n[transport-kfx-phone-vpn]\ntype=transport\nprotocol=udp\nbind=0.0.0.0:{PHONE_PORT_VPN}\n' + ''.join(f'local_net={n}\n' for n in lokal)
        if any(x.get('port') == PHONE_PORT_TLS for x in c['nebenstellen']):
            # Eigenes Zertifikat der Anlage (tls_zertifikat); Telefone melden sich ohne eigenes Zertifikat an (Name und Passwort wie sonst).
            phone += (f'\n[transport-kfx-phone-tls]\ntype=transport\nprotocol=tls\nbind=0.0.0.0:{PHONE_PORT_TLS}\nmethod=tlsv1_2\n'
                      f'cert_file={TLS_ORDNER / "anlage.crt"}\npriv_key_file={TLS_ORDNER / "anlage.key"}\nca_list_file={CA_LIST}\n'
                      'verify_client=no\nrequire_client_cert=no\nverify_server=no\nallow_reload=no\n' + ''.join(f'local_net={n}\n' for n in lokal) + tls_marke())
    carries = fax_line(c)
    for line in c['leitungen']:
        out += render_line(line, line['id'] in carries, line['id'] in carries and bool(c['fax'].get('t38')))
    out += '\n#tryinclude "/etc/asterisk/pjsip-kfx-telefonie.conf"\n'
    allowed = [n for n in c['netz']['erlaubt'].split(',') if n]
    for x in c['nebenstellen']:
        n = x['nummer']
        if x.get('pc'):
            phone += pc_endpunkt(x)
            continue
        acl = '' if '0.0.0.0/0' in allowed else ('deny=0.0.0.0/0.0.0.0\n' + ''.join(f'permit={a}\n' for a in allowed)
                                                  + 'contact_deny=0.0.0.0/0.0.0.0\n' + ''.join(f'contact_permit={a}\n' for a in allowed))
        phone += (f'\n[{n}-auth]\ntype=auth\nauth_type=userpass\nusername={n}\npassword={cfg_value(x["passwort"])}\n'
                f'\n[{n}]\ntype=aor\nmax_contacts={x.get("geraete", 1)}\nremove_existing=yes\nqualify_frequency=30\n'
                f'\n[{n}]\ntype=endpoint\ntransport={phone_transport(x)}\ncontext=kfx-phone-local\ndisallow=all\nallow=alaw,ulaw\n'
                f'auth={n}-auth\naors={n}\ncallerid={x["name"]} <{n}>\ndirect_media=no\nrewrite_contact=yes\nrtp_symmetric=yes\n'
                f'force_rport=yes\ndevice_state_busy_at=1\nallow_subscribe=yes\ncall_group=1\npickup_group=1\n'
                # Name des Angerufenen beim Rauswählen (CONNECTEDLINE aus anrufername.agi): ohne PAI/RPID erfährt das Telefon ihn nie.
                'send_pai=yes\nsend_rpid=yes\ntrust_id_outbound=yes\n' + acl
                + ('media_encryption=sdes\nmedia_encryption_optimistic=no\n' if x.get('port') == PHONE_PORT_TLS else ''))
    return out, phone


def opus_da() -> bool:
    return (Path(module_dir()) / 'codec_opus_open_source.so').is_file()


def pc_endpunkt(x: dict) -> str:
    """PC als Telefon (Browser): Anmeldung nur über den WebSocket von nginx (Absender 127.0.0.1) – mit dem Passwort kommt niemand über die Ports der
    Telefone herein. webrtc=yes schaltet ICE, DTLS-SRTP (Zertifikat erzeugt Asterisk je Start selbst, geprüft über den Fingerabdruck) und rtcp-mux ein.
    rtp_timeout beendet ein Gespräch, wenn der Browser verschwindet, ohne aufzulegen."""
    n = x['nummer']
    return (f'\n; PC als Telefon\n[{n}-auth]\ntype=auth\nauth_type=userpass\nusername={n}\npassword={cfg_value(x["passwort"])}\n'
            f'\n[{n}]\ntype=aor\nmax_contacts=1\nremove_existing=yes\nqualify_frequency=30\n'
            f'\n[{n}]\ntype=endpoint\ncontext=kfx-phone-local\ndisallow=all\nallow={"opus," if opus_da() else ""}alaw,ulaw\nwebrtc=yes\n'
            f'auth={n}-auth\naors={n}\ncallerid={x["name"]} <{n}>\ndirect_media=no\nrtp_symmetric=yes\nforce_rport=yes\nrewrite_contact=yes\n'
            'device_state_busy_at=1\ncall_group=1\npickup_group=1\nrtp_timeout=30\nrtp_timeout_hold=3600\ndeny=0.0.0.0/0.0.0.0\npermit=127.0.0.1/255.255.255.255\n')


CAPACITY = r"""
; =============================================================================
; GEMEINSAME KANALGRENZE (aus Kienzlefax)
; - Eine Sperre macht Prüfen und Reservieren für Telefon und Fax atomar.
; - Gruppen hängen an genau einem Kanal und verschwinden beim Auflegen.
; =============================================================================
[kfx_external_capacity]
exten => primary-phone,1,NoOp(KFX CAPACITY request=primary-phone)
 same => n,Set(KFX_CAPACITY_OK=0)
 same => n,GotoIf($["${GROUP(kfx_primary_total)}"="active" & "${GROUP(kfx_primary_phone)}"="active"]?already_reserved)
 same => n,Set(KFX_CAPACITY_LOCK=${LOCK(kfx_external_capacity_lock)})
 same => n,GotoIf($["${KFX_CAPACITY_LOCK}"="1"]?locked:lock_failed)
 same => n(locked),Set(KFX_PRIMARY_TOTAL_COUNT=${GROUP_COUNT(active@kfx_primary_total)})
 same => n,Set(KFX_PRIMARY_PHONE_COUNT=${GROUP_COUNT(active@kfx_primary_phone)})
 same => n,GotoIf($[${KFX_PRIMARY_TOTAL_COUNT} >= @GESAMT@]?full)
 same => n,GotoIf($[${KFX_PRIMARY_PHONE_COUNT} >= @TELEFON@]?full)
 same => n,Set(GROUP(kfx_primary_total)=active)
 same => n,Set(GROUP(kfx_primary_phone)=active)
 same => n,Set(KFX_CAPACITY_OK=1)
 same => n,Set(KFX_CAPACITY_UNLOCK=${UNLOCK(kfx_external_capacity_lock)})
 same => n,Return()
 same => n(full),Set(KFX_CAPACITY_UNLOCK=${UNLOCK(kfx_external_capacity_lock)})
 same => n,NoOp(KFX CAPACITY full primary-phone)
 same => n,Return()
 same => n(already_reserved),Set(KFX_CAPACITY_OK=1)
 same => n,Return()
 same => n(lock_failed),NoOp(KFX CAPACITY lock failed primary-phone - fail closed)
 same => n,Return()

exten => primary-fax,1,NoOp(KFX CAPACITY request=primary-fax)
 same => n,Set(KFX_CAPACITY_OK=0)
 same => n,GotoIf($["${GROUP(kfx_primary_total)}"="active" & "${GROUP(kfx_primary_fax)}"="active"]?already_reserved)
 same => n,Set(KFX_CAPACITY_LOCK=${LOCK(kfx_external_capacity_lock)})
 same => n,GotoIf($["${KFX_CAPACITY_LOCK}"="1"]?locked:lock_failed)
 same => n(locked),Set(KFX_PRIMARY_TOTAL_COUNT=${GROUP_COUNT(active@kfx_primary_total)})
 same => n,Set(KFX_PRIMARY_FAX_COUNT=${GROUP_COUNT(active@kfx_primary_fax)})
 same => n,GotoIf($[${KFX_PRIMARY_TOTAL_COUNT} >= @GESAMT@]?full)
 same => n,GotoIf($[${KFX_PRIMARY_FAX_COUNT} >= @FAX@]?full)
 same => n,Set(GROUP(kfx_primary_total)=active)
 same => n,Set(GROUP(kfx_primary_fax)=active)
 same => n,Set(KFX_CAPACITY_OK=1)
 same => n,Set(KFX_CAPACITY_UNLOCK=${UNLOCK(kfx_external_capacity_lock)})
 same => n,Return()
 same => n(full),Set(KFX_CAPACITY_UNLOCK=${UNLOCK(kfx_external_capacity_lock)})
 same => n,NoOp(KFX CAPACITY full primary-fax)
 same => n,Return()
 same => n(already_reserved),Set(KFX_CAPACITY_OK=1)
 same => n,Return()
 same => n(lock_failed),NoOp(KFX CAPACITY lock failed primary-fax - fail closed)
 same => n,Return()

exten => sipgate-phone,1,NoOp(KFX CAPACITY request=sipgate-phone)
 same => n,Set(KFX_CAPACITY_OK=0)
 same => n,GotoIf($["${GROUP(kfx_sipgate_overflow)}"="active"]?already_reserved)
 same => n,Set(KFX_CAPACITY_LOCK=${LOCK(kfx_external_capacity_lock)})
 same => n,GotoIf($["${KFX_CAPACITY_LOCK}"="1"]?locked:lock_failed)
 same => n(locked),Set(KFX_SIPGATE_COUNT=${GROUP_COUNT(active@kfx_sipgate_overflow)})
 same => n,GotoIf($[${KFX_SIPGATE_COUNT} >= @UEBERLAUF@]?full)
 same => n,Set(GROUP(kfx_sipgate_overflow)=active)
 same => n,Set(KFX_CAPACITY_OK=1)
 same => n,Set(KFX_CAPACITY_UNLOCK=${UNLOCK(kfx_external_capacity_lock)})
 same => n,Return()
 same => n(full),Set(KFX_CAPACITY_UNLOCK=${UNLOCK(kfx_external_capacity_lock)})
 same => n,NoOp(KFX CAPACITY full sipgate-phone)
 same => n,Return()
 same => n(already_reserved),Set(KFX_CAPACITY_OK=1)
 same => n,Return()
 same => n(lock_failed),NoOp(KFX CAPACITY lock failed sipgate-phone - fail closed)
 same => n,Return()
"""

FAX_GESPERRT = ('900', '137', '138', '118', '19')   # hinter der 0: wie Faxen::GESPERRT im Modul dokumente (Test vergleicht)

FAX_OUT = r"""
; =============================================================================
; FAX SENDEN (Praxisherz)
; Der Fax-Dienst ruft über AMI Local/<nummer>@fax-out an und gibt Auftrag, Datei und Übertragungseinstellung als
; Variablen mit (PHFAX_JOB, PHFAX_DATEI, PHFAX_ECM, PHFAX_RATE). Der Wählplan meldet jeden Schritt als UserEvent
; „PraxisherzFax“ zurück (waehlt, sendet, fax, ende, belegt, gesperrt); Dateien schreibt er nicht.
; =============================================================================
[fax-out]
@NATIONAL@
exten => _49X.,1,Goto(0${EXTEN:2},1)

; Teure Sonderrufnummern und Auskunft werden nie angefaxt (gleiche Liste wie Faxen::GESPERRT im Modul dokumente).
@SPERREN@
exten => ph_gesperrt,1,UserEvent(PraxisherzFax,Job: ${PHFAX_JOB},Schritt: gesperrt)
 same => n,Set(PHFAX_GEMELDET=1)
 same => n,Hangup(21)

exten => _0X.,1,NoOp(Fax senden | Auftrag ${PHFAX_JOB})
 same => n,GotoIf($["${PHFAX_DATEI}"=""]?ph_gesperrt,1)
 same => n,Gosub(kfx_external_capacity,primary-fax,1)
 same => n,GotoIf($["${KFX_CAPACITY_OK}"="1"]?frei)
 same => n,UserEvent(PraxisherzFax,Job: ${PHFAX_JOB},Schritt: belegt)
 same => n,Set(PHFAX_GEMELDET=1)
 same => n,Hangup(17)
 same => n(frei),UserEvent(PraxisherzFax,Job: ${PHFAX_JOB},Schritt: waehlt)
 same => n,Set(CALLERID(num)=@KENNUNG@)
 same => n,Set(CALLERID(name)=@NAME@)
 same => n,Dial(PJSIP/${EXTEN}@@ENDPOINT@,60,gU(ph-fax-senden^${PHFAX_JOB}^${PHFAX_DATEI}^${PHFAX_ECM}^${PHFAX_RATE}))
 same => n,Hangup()

exten => h,1,GotoIf($["${PHFAX_GEMELDET}"="1"]?fertig)
 same => n,UserEvent(PraxisherzFax,Job: ${PHFAX_JOB},Schritt: ende,Wahl: ${DIALSTATUS},Grund: ${HANGUPCAUSE})
 same => n(fertig),NoOp(Fax-Anruf beendet)

; Läuft auf dem angerufenen Kanal, sobald die Gegenstelle abgenommen hat. Kein Jitterpuffer: er verfälscht Faxtöne.
[ph-fax-senden]
exten => s,1,Set(CHANNEL(hangup_handler_push)=ph-fax-ergebnis,s,1(${ARG1}))
 same => n,UserEvent(PraxisherzFax,Job: ${ARG1},Schritt: sendet)
 same => n,Set(FAXOPT(ecm)=${IF($["${ARG3}"="no"]?no:yes)})
 same => n,Set(FAXOPT(maxrate)=${IF($["${ARG4}"=""]?9600:${ARG4})})
 same => n,Set(FAXOPT(minrate)=2400)
 same => n,Set(FAXOPT(headerinfo)=@NAME@)
 same => n,Set(FAXOPT(localstationid)=@KURZ@)
 same => n,TryExec(SendFAX(${ARG2}@T38@))
 same => n,Return()

[ph-fax-ergebnis]
exten => s,1,Set(PHFAX_FEHLER=${FILTER(A-Za-z0-9 _.-,${FAXERROR})})
 same => n,Set(PHFAX_SEITEN=${FILTER(0-9,${FAXPAGES})})
 same => n,UserEvent(PraxisherzFax,Job: ${ARG1},Schritt: fax,Status: ${FILTER(A-Z,${FAXSTATUS})},Fehler: ${PHFAX_FEHLER},Seiten: ${PHFAX_SEITEN},Rate: ${FILTER(0-9,${FAXBITRATE})})
 same => n,Return()
"""

FAX_IN = r"""
; =============================================================================
; FAX EMPFANGEN (Praxisherz): TIFF empfangen; lib/kfx/fax-empfangen legt es als PDF in den Austauschordner (empfang/).
; =============================================================================
[fax-in]
exten => s,1,NoOp(Fax kommt an)
 same => n,Gosub(kfx_external_capacity,primary-fax,1)
 same => n,GotoIf($["${KFX_CAPACITY_OK}"="1"]?frei)
 same => n,Hangup(17)
 same => n(frei),Answer()
 same => n,Set(FAXOPT(ecm)=yes)
 same => n,Set(FAXOPT(maxrate)=14400)
 same => n,Set(FAXOPT(minrate)=2400)
 same => n,Set(PHFAX_VON=${FILTER(0-9,${CALLERID(num)})})
 same => n,Set(PHFAX_NAME=${STRFTIME(${EPOCH},,%Y%m%d-%H%M%S)}_${IF($["${PHFAX_VON}"=""]?unbekannt:${PHFAX_VON})}_${FILTER(0-9,${UNIQUEID})})
 same => n,Set(CHANNEL(hangup_handler_push)=ph-fax-angekommen,s,1(${PHFAX_NAME}))
 same => n,ReceiveFAX(@SPOOL@/${PHFAX_NAME}.tif@T38@)
 same => n,Hangup()

; Auch wenn die Gegenstelle mittendrin auflegt, wird abgelegt, was angekommen ist.
[ph-fax-angekommen]
exten => s,1,System(@EMPFANG@ ${ARG1} ${FILTER(A-Z,${FAXSTATUS})} ${FILTER(0-9,${FAXPAGES})})
 same => n,Return()
"""

PHONE = r"""
; =============================================================================
; TELEFONIE (aus Kienzlefax telefonie-queue.sh)
; =============================================================================
[kfx-phone-in]
exten => s,1,NoOp(Telefonieeingang Hauptanschluss)
 same => n,AGI(@NAMEN@)
 same => n,Gosub(kfx_external_capacity,primary-phone,1)
 same => n,GotoIf($["${KFX_CAPACITY_OK}"="1"]?accepted)
 same => n,NoOp(KFX PHONE rejected before answer: primary provider capacity full)
 same => n,Hangup(17)
 same => n(accepted),Goto(kfx-phone-queue,s,1)

[kfx-phone-overflow-in]
exten => s,1,NoOp(Telefonieeingang Sipgate-Ueberlauf)
 same => n,AGI(@NAMEN@)
 same => n,Gosub(kfx_external_capacity,sipgate-phone,1)
 same => n,GotoIf($["${KFX_CAPACITY_OK}"="1"]?accepted)
 same => n,NoOp(KFX PHONE rejected before answer: sipgate overflow capacity full)
 same => n,Hangup(17)
 same => n(accepted),Goto(kfx-phone-queue,s,1)

[kfx-phone-queue]
exten => s,1,NoOp(KienzleFax Telefoniewarteschlange)
 same => n,Set(CHANNEL(language)=de)
 same => n,Set(KFX_QUEUE_WAITING=${QUEUE_WAITING_COUNT(praxis)})
 same => n,GotoIf($[${KFX_QUEUE_WAITING} >= @MAX_WARTEND@]?full)
 same => n,Answer()
 same => n,Set(QUEUE_RAISE_PENALTY=0)
 same => n,Queue(praxis,r)
 same => n,GotoIf($["${QUEUESTATUS}"="FULL"]?full)
 same => n,Hangup()
 same => n(full),NoOp(KFX PHONE rejected before answer: queue maxlen reached)
 same => n,Hangup(17)
"""


def render_extensions(c: dict) -> tuple[str, str]:
    """Hauptdatei (Kanalgrenze, Leitungen, Fax) und Telefonie-Datei (extensions-kfx-telefonie.conf) wie Kienzlefax."""
    out = ('; Erzeugt vom Modul telefon von Praxisherz (Vorlagen aus Kienzlefax). Änderungen gehen verloren.\n'
           '[general]\nstatic=yes\nwriteprotect=yes\nclearglobalvars=no\n')
    k = c['kanaele']
    out += (CAPACITY.replace('@GESAMT@', str(k['gesamt'])).replace('@TELEFON@', str(k['telefon']))
            .replace('@FAX@', str(k['fax'])).replace('@UEBERLAUF@', str(k['ueberlauf'])))
    by_id = {x['id']: x for x in c['leitungen']}
    # Eingang je Leitung: Rufnummern verteilen; hat eine Leitung nur ein Ziel, landet jede andere Nummer dort.
    # Jede Leitung kennt auch die Rufnummern der anderen Leitungen: Melden sich mehrere Leitungen beim selben
    # Anbieter-Server an (z. B. voip2gsm mit Telefon- und Faxleitung), kann Asterisk den Anruf nicht sicher der
    # richtigen Leitung zuordnen; dann entscheidet die gewählte Rufnummer (sonst landeten Telefonanrufe beim Fax).
    alle = roles(c)
    for lid, targets in alle.items():
        out += f'\n[{endpoint(lid)}-in]\nexten => _+X.,1,Goto({endpoint(lid)}-in,${{EXTEN:1}},1)\n'
        gesehen = set()
        for number, target in targets + [t for other, ts in alle.items() if other != lid for t in ts]:
            if not number or number in gesehen:
                continue
            gesehen.add(number)
            out += f'exten => {number},1,Goto({target})\n'
        if len(targets) == 1:
            t = targets[0][1]
            out += f'exten => _X.,1,Goto({t})\nexten => s,1,Goto({t})\nexten => inbound-calls,1,Goto({t})\n'
        elif not targets:
            out += 'exten => _X.,1,NoOp(Leitung ohne Ziel)\n same => n,Hangup(21)\n'
    if c['fax'].get('leitung'):
        line = by_id[c['fax']['leitung']]
        national = ('; voip2gsm: internationale Ziele ohne + bzw. 00.\nexten => _+X.,1,Goto(00${EXTEN:1},1)\nexten => _0049X.,1,Goto(0${EXTEN:4},1)\n'
                    'exten => _[1-9]X.,1,Goto(00${EXTEN},1)\n') if ANBIETER[line['anbieter']].get('national') else (
            '; Ziele national (0…), international (00…) oder ohne 00 gespeichert (wie das Modul dokumente: 49…, 33…).\nexten => _[1-9]X.,1,Goto(00${EXTEN},1)\n')
        sperren = ''.join(f'exten => _{v}{p}X.,1,Goto(ph_gesperrt,1)\n' for p in FAX_GESPERRT for v in ('0', '0049'))
        t38 = ',z' if c['fax'].get('t38') else ''      # z: T.38 selbst anbieten, wenn die Gegenstelle es nicht tut
        out += (FAX_OUT.replace('@NATIONAL@', national).replace('@SPERREN@', sperren.rstrip('\n')).replace('@ENDPOINT@', endpoint(line['id'])).replace('@T38@', t38)
                .replace('@KENNUNG@', c['fax']['kennung']).replace('@NAME@', c['fax']['name']).replace('@KURZ@', kennung_kurz(c['fax']['name'])))
        out += FAX_IN.replace('@SPOOL@', str(AST / 'spool' / 'fax-empfang')).replace('@EMPFANG@', str(PROGRAM / 'lib' / 'kfx' / 'fax-empfangen')).replace('@T38@', t38)
    out += durchwahl_kontext(c)
    out += '\n#tryinclude "/etc/asterisk/extensions-kfx-telefonie.conf"\n'
    main, out = out, '; Erzeugt vom Modul telefon (Telefonie wie Kienzlefax telefonie-queue.sh). Änderungen gehen verloren.\n'
    # Anrufername aus dem T2med-Telefonverzeichnis (lib/anrufername.agi; ohne Verzeichnis ändert es nichts).
    out += PHONE.replace('@MAX_WARTEND@', str(c['warteschlange']['max_wartend'])).replace('@NAMEN@', f"{PROGRAM / 'lib' / 'anrufername.agi'},{DATA}")
    # Interne Nebenstellen: klingeln nur, wenn frei (kein Anklopfen).
    out += '\n[kfx-phone-local]\n'
    rechner = rechner_je_tisch(c)
    for x in c['nebenstellen']:
        n = x['nummer']
        # Zustand der Nebenstelle für die Lampen (BLF) der anderen Telefone
        # Rufumleitung (nur Telefone mit dieser Taste, nur interne Anrufe, nie zweimal hintereinander) und „Bitte nicht stören“
        ziel = umleitung_ziel(x, c['tasten'])
        out += f'exten => {n},hint,PJSIP/{n}\nexten => {n},1,NoOp(Interner Anruf zu {n})\n'
        for p in rechner.get(n, []):      # der Rechner am Platz ist gerade das Telefon (rechner_anwenden): mit dessen Zustand und „Bitte nicht stören“
            out += f' same => n,GotoIf({_rechner_da(p)}?kfx-phone-local,{p},1)\n'
        if ziel:
            out += f' same => n,GotoIf($["${{DB_EXISTS(kfxcf/{n})}}${{KFX_CF}}"="1"]?um)\n'
        out += (f' same => n,Set(KFX_INTERNAL_TARGET_STATE=${{IF($["${{DB_EXISTS(kfxdnd/{n})}}"="1"]?RUHE:${{DEVICE_STATE(PJSIP/{n})}})}})\n'
                f' same => n,GotoIf($["${{KFX_INTERNAL_TARGET_STATE}}"="NOT_INUSE"]?dial:busy)\n same => n(dial),Dial(PJSIP/{n},120)\n'
                f' same => n,Hangup()\n same => n(busy),NoOp(Interner Anruf zu {n} abgewiesen: ${{KFX_INTERNAL_TARGET_STATE}})\n same => n,Hangup(17)\n')
        if ziel:
            out += (f' same => n(um),Set(__KFX_CF=x)\n same => n,Goto(kfx-phone-local,{ziel},1)\n'
                    f'exten => {UML_CODE}{n},hint,Custom:kfxcf{n}\nexten => {UML_CODE}{n},1,NoOp(Rufumleitung an/aus)\n'
                    f' same => n,GotoIf($["${{CALLERID(num)}}"!="{n}"]?ende)\n same => n,Answer()\n same => n,GotoIf($["${{DB_EXISTS(kfxcf/{n})}}"="1"]?aus)\n'
                    f' same => n,Set(DB(kfxcf/{n})=1)\n same => n,Set(DEVICE_STATE(Custom:kfxcf{n})=INUSE)\n same => n(ende),Hangup()\n'
                    f' same => n(aus),NoOp(${{DB_DELETE(kfxcf/{n})}})\n same => n,Set(DEVICE_STATE(Custom:kfxcf{n})=NOT_INUSE)\n same => n,Hangup()\n')
        out += f'exten => {RUHE_CODE}{n},hint,Custom:kfxdnd{n}\n\n'
    # Warteschlange an/ab mit einer Taste: Pause in allen Warteschlangen umschalten; der Hinweis zeigt den Zustand für die Lampe der Taste.
    # Mit Sprachmenü trägt Kienzlefon die Telefone als Local/<n>@kienzlefon-queue-member ein (ws_schnittstelle); nur damit greift die Pause.
    for x in c['nebenstellen']:
        if x['warteschlange'] or c['kienzlefon']['aktiv']:
            out += f'exten => {WS_CODE}{x["nummer"]},hint,Queue:praxis_pause_{ws_schnittstelle(c, x["nummer"])}\n'
    # Das eigene Telefon erkennt die Anlage an der Absendernummer, die sie dem Telefon selbst gibt (callerid des Endpunkts; nur Ziffern gelten).
    eigen = (' same => n,Set(KFX_N=${FILTER(0-9,${CALLERID(num)})})\n'
             f' same => n,Set(KFX_WS={ws_schnittstelle(c, "${KFX_N}")})\n same => n,Answer()\n')
    out += (f'exten => {WS_CODE},1,NoOp(Warteschlange an/ab)\n{eigen}'
            ' same => n,GotoIf($["${QUEUE_MEMBER(praxis,paused,${KFX_WS})}"="1"]?an)\n'
            f' same => n,PauseQueueMember(,${{KFX_WS}},,{WS_GRUND})\n same => n,Hangup()\n'
            f' same => n(an),UnpauseQueueMember(,${{KFX_WS}},,{WS_GRUND})\n same => n,Hangup()\nexten => _{WS_CODE}X.,1,Goto({WS_CODE},1)\n\n')
    # Bitte nicht stören: interne Anrufe hören „besetzt“, das Telefon ist an der Warteschlange abgemeldet; „aus“ meldet es wieder an.
    out += (f'exten => {RUHE_CODE},1,NoOp(Bitte nicht stören an/aus)\n{eigen}'
            ' same => n,GotoIf($["${KFX_N}"=""]?ende)\n same => n,GotoIf($["${DB_EXISTS(kfxdnd/${KFX_N})}"="1"]?aus)\n'
            ' same => n,Set(DB(kfxdnd/${KFX_N})=1)\n same => n,Set(DEVICE_STATE(Custom:kfxdnd${KFX_N})=INUSE)\n'
            f' same => n,PauseQueueMember(,${{KFX_WS}},,{WS_GRUND})\n same => n(ende),Hangup()\n'
            ' same => n(aus),NoOp(${DB_DELETE(kfxdnd/${KFX_N})})\n same => n,Set(DEVICE_STATE(Custom:kfxdnd${KFX_N})=NOT_INUSE)\n'
            f' same => n,UnpauseQueueMember(,${{KFX_WS}},,{WS_GRUND})\n same => n,Hangup()\nexten => _{RUHE_CODE}X.,1,Goto({RUHE_CODE},1)\n\n')
    if any(x.get('pc') for x in c['nebenstellen']):
        out += f'exten => {PROBE_CODE},1,NoOp(Probeanruf)\n same => n,Answer()\n same => n,Set(TIMEOUT(absolute)=60)\n same => n,Echo()\n same => n,Hangup()\n'
    # Klingelnden Anruf eines anderen Telefons heranholen (alle Telefone sind in einer Gruppe)
    out += f'exten => {HOLEN_CODE},1,NoOp(Anruf heranholen)\n same => n,Pickup()\n same => n,Hangup()\n'
    # Gezielt heranholen: Lampen-Taste einer Nebenstelle wählt beim Klingeln HOLEN_CODE + Nummer (Snom „blf …|*8“)
    for muster in ('XXX', 'XXXX'):
        nr = f'${{EXTEN:{len(HOLEN_CODE)}}}'
        out += f'exten => _{HOLEN_CODE}{muster},1,NoOp(Anruf von {nr} heranholen)\n same => n,PickupChan(PJSIP/{nr})\n same => n,Hangup()\n'
    out += '\n'
    # Parken: Weiterleiten an PARK_EXT parkt, die Nummer des Parkplatzes holt den Anruf zurück; nur wenn die Nummern frei sind.
    if not {x['nummer'] for x in c['nebenstellen']} & {PARK_EXT, *PARK_PLAETZE}:
        out += f'exten => {PARK_EXT},1,NoOp(Anruf parken)\n same => n,Park(default,s)\n same => n,Hangup()\n'
        for p in PARK_PLAETZE:
            out += f'exten => {p},hint,park:{p}@kfx-parken\nexten => {p},1,ParkedCall(default,{p})\n same => n,Hangup()\n'
        out += '\n'
    tel = c['telefon']
    if tel.get('leitung_aus') and c['kienzlefon']['aktiv']:
        # Mit Kienzlefon: Ausgang genau wie Kienzlefax; Kienzlefon ersetzt ihn durch seine Wahlregeln (kienzlefon-outbound).
        line = by_id[tel['leitung_aus']]
        if ANBIETER[line['anbieter']].get('national'):
            out += '; BEGIN voip2gsm\nexten => _+X.,1,Goto(00${EXTEN:1},1)\nexten => _0049X.,1,Goto(0${EXTEN:4},1)\nexten => _49X.,1,Goto(0${EXTEN:2},1)\n; END voip2gsm\n\n'
        # Die beiden NoOp-Zeilen „KienzleFax …“ sind Ankerzeilen, nach denen Kienzlefon (asterisk.py) sucht – nicht umbenennen.
        out += ('exten => _X.,1,NoOp(KienzleFax Telefonie ausgehend)\n'
                f' same => n,GotoIf($["{"y" if tel["aus_zaehlt"] else "n"}"!="y"]?dial)\n'
                ' same => n,Gosub(kfx_external_capacity,primary-phone,1)\n same => n,GotoIf($["${KFX_CAPACITY_OK}"="1"]?dial)\n'
                ' same => n,NoOp(KFX PHONE outgoing rejected: primary provider capacity full)\n same => n,Hangup(17)\n'
                f' same => n(dial),Set(CALLERID(num)={tel["kennung_aus"]})\n same => n,Dial(PJSIP/${{EXTEN}}@{endpoint(line["id"])},120)\n same => n,Hangup()\n')
    elif tel.get('leitung_aus'):
        line = by_id[tel['leitung_aus']]
        if ANBIETER[line['anbieter']].get('national'):
            out += 'exten => _+X.,1,Goto(00${EXTEN:1},1)\nexten => _0049X.,1,Goto(0${EXTEN:4},1)\nexten => _49X.,1,Goto(0${EXTEN:2},1)\n'
        for n in sorted(NOTRUF):
            out += f'exten => {n},1,Goto(kfx-phone-out,${{EXTEN}},1)\n'
        if not tel['ausland']:
            out += 'exten => _00X.,1,NoOp(Auslandsgespraech gesperrt)\n same => n,Playback(ss-noservice)\n same => n,Hangup(21)\n'
        if not tel['sonderrufnummern']:
            # auch in der Schreibweise mit Landesvorwahl (0049900…, +49900…), die bei erlaubtem Ausland sonst an der Sperre vorbeiginge
            gesperrt = ('_0900X.', '_0137X.', '_0138X.', '_118XX', '_118XXX', '_0049900X.', '_0049137X.', '_0049138X.', '_0049118X.',
                        '_+49900X.', '_+49137X.', '_+49138X.', '_+49118X.')
            for p in gesperrt:
                out += f'exten => {p},1,NoOp(Sonderrufnummer gesperrt)\n same => n,Playback(ss-noservice)\n same => n,Hangup(21)\n'
        # Hinaus geht nur eine reine Ziffernfolge: „_X.“ prüft bloß die erste Stelle, die Sperren darüber sollen aber die ganze Nummer sehen
        out += ('exten => _X.,1,Set(PH_ZIFFERN=${FILTER(0-9,${EXTEN})})\n same => n,GotoIf($[${LEN(${PH_ZIFFERN})}=${LEN(${EXTEN})}]?kfx-phone-out,${PH_ZIFFERN},1)\n'
                ' same => n,NoOp(Keine Rufnummer)\n same => n,Playback(ss-noservice)\n same => n,Hangup(28)\n')
        gate = '' if tel['aus_zaehlt'] else 'dial'
        out += ('\n[kfx-phone-out]\nexten => _X.,1,NoOp(Telefonie ausgehend)\n'
                + (f' same => n,Goto({gate})\n' if gate else '') +
                ' same => n,Gosub(kfx_external_capacity,primary-phone,1)\n same => n,GotoIf($["${KFX_CAPACITY_OK}"="1"]?dial)\n'
                ' same => n,NoOp(KFX PHONE outgoing rejected: primary provider capacity full)\n same => n,Hangup(17)\n'
                f' same => n(dial),Set(CALLERID(num)={tel["kennung_aus"]})\n same => n,Dial(PJSIP/${{EXTEN}}@{endpoint(line["id"])},120)\n same => n,Hangup()\n')
    else:
        out += 'exten => _X.,1,NoOp(Keine ausgehende Leitung eingerichtet)\n same => n,Hangup(21)\n'
    return main, out


# ---- Klingeln in der Rufgruppe Normal: gleichzeitig oder nacheinander (Wunsch des Nutzers 14.12.2026) --------------------
# Nur mit Rufgruppen (Kienzlefon): art '' = wie bisher über die Rufstufen; 'gleichzeitig' = alle Telefone zugleich;
# 'nacheinander' = Reihenfolge der Liste, je Telefon die Sekunden bis zum nächsten. Ein Rufzyklus der Warteschlange umfasst dann die
# ganze Reihe (Summe der Sekunden); der Kanal des Telefons wartet im Kontext ph-klingeln bis zu seinem Einsatz (klingeln_dialplan).
KLINGELN_ARTEN = ('', 'gleichzeitig', 'nacheinander')
KLINGELN_SEKUNDEN = (5, 120)                 # je Telefon
KLINGELN_ZYKLUS_MAX = 600                    # Obergrenze von Kienzlefon für den Rufversuch (queue_dialplan.practice_timing)
KLINGELN_VORGABE = 20


def klingeln_pruefen(roh, telefone: list[str]) -> dict:
    """Einstellung „Klingeln“ prüfen; die Reihe enthält danach genau die Telefone der Warteschlange (fehlende hinten mit der Vorgabe)."""
    k = roh if isinstance(roh, dict) else {}
    art = k.get('art') or ''
    if art not in KLINGELN_ARTEN:
        raise Fehler('Klingeln: gleichzeitig oder nacheinander wählen.')
    reihe, gesehen = [], set()
    for e in k.get('reihe') if isinstance(k.get('reihe'), list) else []:
        nr = str(e.get('nummer', '')) if isinstance(e, dict) else ''
        if nr not in telefone or nr in gesehen:
            continue
        try:
            sek = int(e.get('sekunden', KLINGELN_VORGABE))
        except (TypeError, ValueError):
            raise Fehler(f'Klingeln: Sekunden für Telefon {nr} als Zahl angeben.') from None
        if not KLINGELN_SEKUNDEN[0] <= sek <= KLINGELN_SEKUNDEN[1]:
            raise Fehler(f'Klingeln: Telefon {nr} klingelt {KLINGELN_SEKUNDEN[0]} bis {KLINGELN_SEKUNDEN[1]} Sekunden, bevor das nächste dran ist.')
        gesehen.add(nr)
        reihe.append({'nummer': nr, 'sekunden': sek})
    reihe += [{'nummer': nr, 'sekunden': KLINGELN_VORGABE} for nr in telefone if nr not in gesehen]
    if art == 'nacheinander' and sum(x['sekunden'] for x in reihe) > KLINGELN_ZYKLUS_MAX:
        raise Fehler(f'Klingeln: Alle Zeiten zusammen höchstens {KLINGELN_ZYKLUS_MAX} Sekunden.')
    return {'art': art, 'reihe': reihe, 'weiter': k.get('weiter') is True}


def klingeln_aktiv(c: dict) -> bool:
    kz = c.get('kienzlefon') or {}
    return bool(kz.get('aktiv') and kz.get('rufgruppen') and (kz.get('klingeln') or {}).get('art') == 'nacheinander')


def klingeln_zeiten(k: dict) -> list[tuple[str, int, int]]:
    """(Telefon, Beginn, Ende) in Sekunden ab Beginn des Rufzyklus. „weiter“: frühere Telefone klingeln bis zum Ende des Zyklus mit."""
    gesamt = sum(x['sekunden'] for x in k['reihe'])
    out, t = [], 0
    for x in k['reihe']:
        out.append((x['nummer'], t, gesamt if k['weiter'] else t + x['sekunden']))
        t += x['sekunden']
    return out


KLINGELN_DIAL_ALT = 'Dial(PJSIP/${EXTEN},${KF_QUEUE_RING_SECONDS})'   # Rufversuch im Mitgliedskontext von Kienzlefon (queue_dispatch)
KLINGELN_DIAL_NEU = ('Gosub(ph-klingeln,${EXTEN},1)\n same => n,GotoIf($[${KF_QUEUE_RING_SECONDS}>0]?:ph-aus)\n'
                     ' same => n,Dial(PJSIP/${EXTEN},${KF_QUEUE_RING_SECONDS})\n same => n(ph-aus),Hangup()')


def klingeln_dialplan(c: dict) -> str:
    """Kontexte für „nacheinander“: ph-klingeln setzt je Telefon KF_QUEUE_RING_SECONDS (Rest des Rufversuchs von Kienzlefon) auf das eigene
    Fenster und wartet bis zum Einsatz. Gilt nur für die Warteschlange praxis (Normal); ROT klingelt immer überall zugleich."""
    out = ('\n; Erzeugt vom Modul telefon: Telefone klingeln nacheinander (Rufgruppen → Klingeln).\n[ph-klingeln]\n')
    for nr, von, bis in klingeln_zeiten(c['kienzlefon']['klingeln']):
        out += f'exten => {nr},1,Gosub(ph-klingeln-fenster,s,1({von},{bis}))\n same => n,Return()\n'
    out += 'exten => _X.,1,Return()\n'
    return out + ('\n[ph-klingeln-fenster]\n'
                  'exten => s,1,GotoIf($["${KF_QUEUE_NAME}"!="praxis"]?fertig)\n'
                  ' same => n,GotoIf($[${KF_QUEUE_RING_SECONDS}>0]?:fertig)\n'
                  ' same => n,Set(LOCAL(lauf)=$[${KF_QUEUE_RING}-${KF_QUEUE_RING_SECONDS}])\n'
                  ' same => n,Set(LOCAL(warte)=$[${ARG1}-${lauf}])\n'
                  ' same => n,GotoIf($[${warte}>0]?:los)\n'
                  ' same => n,Wait(${warte})\n'
                  ' same => n,Set(LOCAL(lauf)=${ARG1})\n'
                  ' same => n(los),Set(KF_QUEUE_RING_SECONDS=$[${ARG2}-${lauf}])\n'
                  ' same => n,ExecIf($[${KF_QUEUE_RING_SECONDS}<0]?Set(KF_QUEUE_RING_SECONDS=0))\n'
                  ' same => n(fertig),Return()\n')


# Klingelton je Rufgruppe (Snom: Alert-Info „info=praxis-normal|praxis-rot“ → alert_group/alert_external_ring_sound); „standard“ = nichts ändern.
KLINGELTOENE = ('standard', *(f'Ringer{i}' for i in range(1, 11)), 'silent')
KLINGELTON_GOSUB = 'b(ph-klingelton^s^1)'
KLINGELTON_KONTEXT = ('\n; Klingelton je Rufgruppe: setzt Alert-Info am Telefon-Kanal (vor dem Klingeln), wenn der Anruf aus Normal oder ROT kommt.\n'
                      '[ph-klingelton]\nexten => s,1,GotoIf($["${PH_RUF}"=""]?ende)\n'
                      ' same => n,Set(PJSIP_HEADER(add,Alert-Info)=<http://127.0.0.1>\\;info=praxis-${PH_RUF})\n same => n(ende),GotoIf($["${PH_BILD}"=""]?fertig)\n'
                      # Bild für Privatpatienten (anrufername.agi setzt PH_BILD): Call-Info mit purpose=icon nach RFC 3261
                      ' same => n,Set(PJSIP_HEADER(add,Call-Info)=<${PH_BILD}>\\;purpose=icon)\n same => n(fertig),Return()\n')


def klingelton_anwenden(files: dict[str, str], c: dict, sonder: str = '', rot_dial: str = '') -> dict[str, str]:
    """Anrufe aus der Warteschlange (Normal) und aus ROT (Sonderqueue, rotes Telefon) markieren, damit das Telefon den gewählten Klingelton spielt.
    sonder: Name der Sonderqueue von Kienzlefon; rot_dial: Anfang des Dial() zum roten Telefon (beides leer ohne Sprachmenü)."""
    kt = c.get('klingelton') or {}
    an = {g: kt.get(g, 'standard') != 'standard' for g in ('normal', 'rot')}
    bild = c['provisionierung']['privat'] == 'bild'
    if not any(an.values()) and not bild:
        return files
    direkt = not c['kienzlefon']['aktiv']   # ohne Sprachmenü klingeln die Telefone direkt als PJSIP/<n> aus der Queue

    def queue(m: re.Match) -> str:
        gruppe = 'rot' if sonder and m['q'] == sonder else 'normal'
        zeile = m[0]
        if direkt and (an[gruppe] or bild):
            zeile = re.sub(r'^( same => n,Queue\([^,)]+)(?:,([^,)]*))?', lambda z: f'{z[1]},{z[2] or ""}{KLINGELTON_GOSUB}', zeile, count=1)
        return f' same => n,Set(__PH_RUF={gruppe if an[gruppe] else ""})\n{zeile}'

    out = {}
    for name, text in files.items():
        if name.startswith('extensions'):
            text = re.sub(r'^ same => n,Queue\((?P<q>[^,)\n]+)[^\n]*$', queue, text, flags=re.M)
            # Mitgliedskontext von Kienzlefon: der eigentliche Rufversuch zum Telefon
            text = text.replace(KLINGELN_DIAL_ALT, KLINGELN_DIAL_ALT[:-1] + ',' + KLINGELTON_GOSUB + ')')
            if rot_dial and (an['rot'] or bild):
                ruf = 'rot' if an['rot'] else ''
                text = text.replace(f' same => n,{rot_dial})', f' same => n,Set(__PH_RUF={ruf})\n same => n,{rot_dial},{KLINGELTON_GOSUB})')
                text = text.replace(f' same => n,{rot_dial},U(', f' same => n,Set(__PH_RUF={ruf})\n same => n,{rot_dial},{KLINGELTON_GOSUB}U(')
        out[name] = text
    out['extensions-kfx-telefonie.conf'] = out.get('extensions-kfx-telefonie.conf', '') + KLINGELTON_KONTEXT
    return out


def klingeln_anwenden(files: dict[str, str], c: dict) -> dict[str, str]:
    """Nach Kienzlefon: den Rufversuch seines Mitgliedskontexts über ph-klingeln führen (nur bei „nacheinander“)."""
    if not klingeln_aktiv(c):
        return files
    name = 'extensions-kienzlefon.conf'
    text = files.get(name, '')
    if text.count(KLINGELN_DIAL_ALT) != 1:
        raise Fehler('Klingeln nacheinander: Der Rufversuch von Kienzlefon hat sich geändert. Bitte „gleichzeitig“ wählen und den Fehler melden.')
    return {**files, name: text.replace(KLINGELN_DIAL_ALT, KLINGELN_DIAL_NEU) + klingeln_dialplan(c)}


# Länge eines Rufversuchs der Warteschlange (bei „gleichzeitig“): danach hört das Klingeln 1 Sekunde auf und beginnt neu. Wer genau
# an dieser Grenze abnimmt, verliert den Anruf (die Anlage hat ihn schon abgebrochen), deshalb lang. Rufstufen wirken erst ab dem nächsten Rufversuch.
RUFVERSUCH = (10, 600)
RUFVERSUCH_VORGABE = 120


def render_queues(c: dict) -> tuple[str, str]:
    members = [x for x in c['nebenstellen'] if x['warteschlange']]
    # Nacheinander: ein Rufversuch umfasst die ganze Reihe (Kienzlefon liest timeout/retry von hier und teilt den Rufversuch danach ein).
    zyklus = sum(x['sekunden'] for x in c['kienzlefon']['klingeln']['reihe']) if klingeln_aktiv(c) else c['warteschlange'].get('rufversuch', RUFVERSUCH_VORGABE)
    rr = _rueckruf()
    if rr.aktiv(c) and not klingeln_aktiv(c):
        zyklus = rr.rufversuch(c, zyklus)
    queues = ('; Erzeugt vom Modul telefon (Warteschlange aus Kienzlefax).\n\n[praxis]\nstrategy=ringall\n'
              'autofill=yes\nringinuse=no\njoinempty=yes\nleavewhenempty=no\n'
              f'; {zyklus} Sekunden Rufversuch + 1 Sekunde Pause, dann der nächste Rufversuch\ntimeout={zyklus}\nretry=1\ndefaultrule=kfx-phone-progressive\n'
              '; Ist ein Telefon frei, klingelt es sofort; den Platz hört nur, wer wirklich wartet (alle Telefone besetzt oder nach einem Rufversuch).\n'
              'announce-position=yes\nannounce-frequency=60\nmin-announce-frequency=60\nannounce-to-first-user=no\nannounce-holdtime=no\n'
              f'maxlen={c["warteschlange"]["max_wartend"]}\n' + (rr.queue_zeilen(c, KZF_DATA) if rr.aktiv(c) else ''))
    for i, x in enumerate(members):
        queues += f'member => PJSIP/{x["nummer"]},{i},{x["name"]},PJSIP/{x["nummer"]},no\n'
    rules = '; Erzeugt vom Modul telefon (Kienzlefax).\n\n[kfx-phone-progressive]\n' + ''.join(f'penaltychange => {i * 20},,,{i}\n' for i in range(1, len(members)))
    return queues, rules


def ami_secret(datei: str = 'ami.json', user: str = AMI_USER) -> str:
    path = DATA / datei
    try:
        value = json.loads(path.read_text(encoding='utf-8'))['secret']
        if re.fullmatch(r'[A-Za-z0-9]{32,64}', value):
            return value
    except (OSError, ValueError, KeyError, TypeError):
        pass
    value = secrets.token_hex(24)
    write(path, json.dumps({'user': user, 'secret': value, 'port': AMI_PORT}) + '\n', 0o600)
    return value


# Module für SIP, Faxe, Warteschlange, AGI und Ansagen; Kienzlefon (Stufe 2) ergänzt hier, was es braucht.
MODULES = (
    'res_sorcery_config', 'res_sorcery_memory', 'res_sorcery_astdb', 'res_security_log', 'res_pjproject', 'res_timing_timerfd', 'res_rtp_asterisk', 'res_srtp', 'res_crypto',
    'res_pjsip', 'res_pjsip_session', 'res_pjsip_pubsub', 'res_pjsip_outbound_publish', 'res_pjsip_exten_state',
    'res_pjsip_dialog_info_body_generator', 'res_pjsip_pidf_body_generator', 'res_pjsip_xpidf_body_generator',
    'res_pjsip_authenticator_digest', 'res_pjsip_outbound_authenticator_digest',
    'res_pjsip_endpoint_identifier_ip', 'res_pjsip_endpoint_identifier_user', 'res_pjsip_registrar', 'res_pjsip_outbound_registration', 'res_pjsip_notify',
    'res_pjsip_nat', 'res_pjsip_caller_id', 'res_pjsip_sdp_rtp', 'res_pjsip_dtmf_info', 'res_pjsip_rfc3326', 'res_pjsip_dlg_options',
    'res_pjsip_header_funcs', 'res_pjsip_path', 'res_pjsip_acl', 'res_pjsip_empty_info', 'res_pjsip_refer', 'res_pjsip_diversion',
    'res_pjsip_logger', 'chan_pjsip',
    'codec_alaw', 'codec_ulaw', 'codec_a_mu', 'codec_g722', 'codec_gsm', 'codec_resample',
    'format_gsm', 'format_wav', 'format_wav_gsm', 'format_pcm', 'format_sln',
    'bridge_simple', 'bridge_native_rtp', 'bridge_holding', 'bridge_builtin_features', 'bridge_builtin_interval_features',
    'pbx_config', 'app_dial', 'app_queue', 'app_playback', 'app_stack', 'app_system', 'app_exec', 'app_senddtmf', 'app_read',
    'app_record', 'app_echo', 'app_userevent', 'app_transfer', 'app_verbose', 'res_speech', 'res_agi', 'res_fax', 'res_fax_spandsp', 'res_musiconhold', 'res_clioriginate',
    'func_groupcount', 'func_db', 'app_directed_pickup', 'res_parking', 'func_lock', 'func_callerid', 'func_channel', 'func_strings', 'func_logic', 'func_math', 'func_devstate',
    'res_manager_devicestate',   # AMI DeviceStateList: Zustand der Telefone auf der Startseite (fehlte: alle „nicht angemeldet“)
    'pbx_loopback', 'func_module',   # Rückruf aus der Warteschlange (lib/kzf_rueckruf.py); fehlt eines, gibt es kein Angebot
    'func_jitterbuffer', 'func_global', 'func_env', 'func_sha1', 'func_rand', 'func_timeout', 'func_pjsip_endpoint', 'func_pjsip_contact', 'func_pjsip_aor',
)

# Nur wenn ein PC als Telefon dient (Marke pc-telefon.an, gesetzt von anwenden): WebSocket-Anmeldung und – falls im Paket – der Codec Opus.
PC_MODULE = ('res_http_websocket', 'res_pjsip_transport_websocket')
PC_MODULE_WENN_DA = ('res_format_attr_opus', 'codec_opus_open_source')
PC_MARKE = 'pc-telefon.an'


def pc_telefon_moeglich() -> bool:
    return all((Path(module_dir()) / f'{m}.so').is_file() for m in PC_MODULE)


def module_liste() -> tuple[str, ...]:
    if not (DATA / PC_MARKE).is_file():
        return MODULES
    return (*MODULES, *PC_MODULE, *(m for m in PC_MODULE_WENN_DA if (Path(module_dir()) / f'{m}.so').is_file()))


INDICATIONS = """[general]
country=de

[de]
description = Germany
ringcadence = 1000,4000
dial = 425
busy = 425/480,0/480
ring = 425/1000,0/4000
congestion = 425/240,0/240
callwaiting = !425/200,!0/200,!425/200,!0/5000,!425/200,!0/200,!425/200,!0/5000,!425/200,!0/200,!425/200
dialrecall = !425/100,!0/100,!425/100,!0/100,!425/100,!0/100,425
record = 1400/80,0/15000
info = 950/330,1400/330,1800/330,0/1000
stutter = 425+400
"""


def fluechtig() -> Path | None:
    """Ordner im Arbeitsspeicher (wie PraxisherzModul::fluechtig); None, wenn es ihn nicht gibt oder der Dienst dort nicht schreiben darf."""
    o = Path(E('PRAXISHERZ_FLUECHTIG') or ('/run/praxisherz' if str(DATA).startswith('/var/lib/praxisherz/') else '/nicht')) / DATA.name
    return o if o.is_dir() and os.access(o, os.W_OK) else None


def base_files() -> dict[str, str]:
    """Grunddateien ohne Zugangsdaten der Leitungen (asterisk.conf, Module, Protokoll, AMI, RTP)."""
    run = AST / 'run'
    pc = (DATA / PC_MARKE).is_file()
    files = {
        'asterisk.conf': ('; Erzeugt vom Modul telefon von Praxisherz: eigene Asterisk-Instanz als ph-telefon.\n[directories]\n'
                          f'astetcdir => {ETC}\nastmoddir => {module_dir()}\nastvarlibdir => {AST / "lib"}\nastdbdir => {AST / "lib"}\n'
                          f'astkeydir => {AST / "lib"}\nastdatadir => /usr/share/asterisk\nastagidir => {PROGRAM / "lib" / "kfx"}\n'
                          f'astspooldir => {AST / "spool"}\nastrundir => {run}\nastlogdir => {AST / "log"}\nastcachedir => {AST / "cache"}\nastsbindir => /usr/sbin\n\n'
                          '[options]\ndefaultlanguage = de\nhideconnect = yes\nastctlpermissions = 0600\nlive_dangerously = no\n'),
        'modules.conf': ('; Nur die Module, die die Anlage braucht (keine automatische Ladung: weniger Angriffsfläche, keine Fehlermeldungen).\n'
                         '[modules]\nautoload=no\n' + ''.join(f'load => {m}.so\n' for m in module_liste())),
        'logger.conf': ('; Nur Warnungen und Fehler (Rufnummern sind personenbezogen); Aufräumen nach 7 Tagen, Anmeldungen nach 2 (anlage.py pflege).\n'
                        '[general]\ndateformat=%F %T\nrotatestrategy=timestamp\nqueue_log=no\n\n[logfiles]\nmessages.log => warning,error\n'
                        # Abgelehnte Anmeldungen der Telefone (falsches Passwort, unbekannte Nebenstelle, Netz nicht erlaubt): Sicherheitsereignisse
                        # mit Nebenstelle und Adresse, ohne Rufnummern von Anrufern; die Einstellungen zeigen daraus den letzten Grund je Telefon.
                        # Jede Abfrage der Seiten meldet sich an der Anlage an und schreibt hier mit: deshalb im Arbeitsspeicher (anmeldung_begrenzen).
                        f'{ram / "anmeldung.log" if (ram := fluechtig()) else "anmeldung.log"} => security\n'),
        'cdr.conf': '[general]\nenable=no\n',
        # Knopf „Neu einrichten“: Snom holt die Einstellungsdatei neu und startet neu (SIP NOTIFY check-sync).
        # „Einstellungen neu laden“ (Normalfall, Wunsch des Nutzers 20.12.2026): dasselbe ohne Neustart.
        'pjsip_notify.conf': '[snom-neu]\nEvent=>check-sync\\;reboot=true\n\n[snom-laden]\nEvent=>check-sync\\;reboot=false\n',
        'cel.conf': '[general]\nenable=no\n',
        # PC als Telefon: nur auf diesem Rechner, nur /ws (keine festen Dateien, keine Statusseite); die Anmeldung prüft vorher die Basis (nginx).
        'http.conf': (f'[general]\nenabled=yes\nbindaddr=127.0.0.1\nbindport={PC_PORT}\ntlsenable=no\nenable_static=no\nenable_status=no\nsessionlimit=100\nservername=Praxisherz\n'
                      if pc else '[general]\nenabled=no\n'),
        'rtp.conf': f'[general]\nrtpstart={RTP_START}\nrtpend={RTP_END}\nicesupport={"yes" if pc else "no"}\n',
        'manager.conf': ('; AMI nur auf localhost, nur für den Fax-Dienst des Moduls.\n[general]\nenabled=yes\nwebenabled=no\n'
                         f'port={AMI_PORT}\nbindaddr=127.0.0.1\ndisplayconnects=no\nauthtimeout=10\nauthlimit=20\nchannelvars=KF_STATS_CALL_ID\n\n'
                         f'[{AMI_USER}]\nsecret={ami_secret()}\ndeny=0.0.0.0/0.0.0.0\npermit=127.0.0.1/255.255.255.255\n'
                         'read=system,call,reporting,user\nwrite=system,call,originate\n\n'
                         f'; Seite „Anrufe“ der Weboberfläche: Zustand lesen und per Klick wählen (keine Systembefehle).\n'
                         f'[{AMI_WEB_USER}]\nsecret={ami_secret("ami-web.json", AMI_WEB_USER)}\ndeny=0.0.0.0/0.0.0.0\npermit=127.0.0.1/255.255.255.255\n'
                         'read=call,reporting\nwrite=call,originate,reporting,agent\n\n'
                         '; „Annehmen“ am PC (src/Tischtelefon.php): Auftrag an ein Tischtelefon (SIP NOTIFY). Eigener Zugang, liest nichts.\n'
                         f'[{AMI_ABHEBEN_USER}]\nsecret={ami_secret("ami-abheben.json", AMI_ABHEBEN_USER)}\n'
                         'deny=0.0.0.0/0.0.0.0\npermit=127.0.0.1/255.255.255.255\nwrite=system\n\n'
                         '; Anrufstatistik (lib/telefon-ereignisse): Ereignisse lesen; schreiben nur „agent“ (Warteschlange) und „reporting“ (Zustand der Telefone abfragen).\n'
                         f'[{AMI_EREIGNISSE_USER}]\nsecret={ami_secret("ami-ereignisse.json", AMI_EREIGNISSE_USER)}\ndeny=0.0.0.0/0.0.0.0\npermit=127.0.0.1/255.255.255.255\n'
                         'read=user,agent,call\nwrite=agent,reporting\n\n'
                         f'; Zugang des Steuerungsdienstes für die Rufgruppen (nur wenn eingeschaltet, sonst leer)\n#tryinclude "{CONTROL_CONF}"\n'),
        'musiconhold.conf': '; Wartemusik folgt mit Kienzlefon (Stufe 2); die Warteschlange klingelt.\n[general]\n',
        'indications.conf': INDICATIONS,
        'udptl.conf': '[general]\nudptlstart=4000\nudptlend=4999\n',
        'features.conf': '[general]\n',
        'res_parking.conf': ('[general]\n\n[default]\ncontext => kfx-parken\n'
                             f'parkpos => {PARK_PLAETZE[0]}-{PARK_PLAETZE[-1]}\nparkinghints => no\nparkingtime => 180\ncomebacktoorigin => yes\n'),
        'ccss.conf': '[general]\n',
        'acl.conf': '',
        'pjproject.conf': '',
    }
    return files


def placeholder_files() -> dict[str, str]:
    """Leere Anlage (noch nichts eingerichtet): Asterisk startet ohne Leitungen und Telefone."""
    return {'pjsip.conf': '; Noch keine Leitung eingerichtet.\n', 'extensions.conf': '[general]\nstatic=yes\nwriteprotect=yes\n',
            'queues.conf': '[general]\npersistentmembers=no\n', 'queuerules.conf': ''}


def render(c: dict) -> dict[str, str]:
    """Alle erzeugten Dateien der Anlage in der Aufteilung von Kienzlefax (darauf setzt Kienzlefon auf)."""
    queues, rules = render_queues(c)
    pjsip, pjsip_phone = render_pjsip(c)
    ext, ext_phone = render_extensions(c)
    # Öffentliche Adresse als Name (DynDNS): jede Minute neu auflösen, sonst nennt die Anlage nach einem Adresswechsel die alte und Anrufer hören nichts
    dyn = bool(re.search('[A-Za-z]', c['netz']['extern']))
    return {'dnsmgr.conf': f'[general]\nenable={"yes" if dyn else "no"}\nrefreshinterval=60\n',
            'pjsip.conf': pjsip, 'pjsip-kfx-telefonie.conf': pjsip_phone, 'extensions.conf': ext, 'extensions-kfx-telefonie.conf': ext_phone,
            'queues.conf': '[general]\npersistentmembers=no\n\n#include "/etc/asterisk/queues-kfx.conf"\n', 'queues-kfx.conf': queues,
            'queuerules.conf': '; Erzeugt vom Modul telefon.\n#include "/etc/asterisk/queuerules-kfx.conf"\n', 'queuerules-kfx.conf': rules}



# ---- Kienzlefon (Sprachmenü, Zeiten, Ansagen) ------------------------------------------------------------------
KZF_SOURCE = PROGRAM / 'kienzlefon'          # unverändert übernommenes Kienzlefon 2.7 (kienzlefon/HERKUNFT.md)
KZF_DATA = DATA / 'kienzlefon'
WAHLPROTOKOLL_ZEILEN = 20000                  # je angefangene 30 Tage Frist bleiben höchstens so viele Zeilen (die neuesten)
MOH = KZF_DATA / 'wartemusik'                 # Wiedergabeformate der Wartemusik (statt /var/lib/asterisk/moh/kienzlefon-wartemusik)
PLACHETKA = PROGRAM / 'medien' / 'johannes-plachetka-warteschlange.mp3'
KZF_CONFIG = KZF_DATA / 'kienzlefon.toml'
KZF_BIN = PROGRAM / 'lib' / 'kzf-bin'         # Startskripte für die Programme, die der Dialplan von Kienzlefon aufruft
# Dateien, die Kienzlefon schreibt bzw. ändert (install_asterisk_config), zusätzlich zu den Dateien der Anlage.
KZF_FILES = ('features.conf', 'musiconhold.conf', 'pjsip-kienzlefon.conf', 'extensions-kienzlefon.conf', 'queues-kienzlefon.conf',
             'features-kienzlefon.conf', 'musiconhold-kienzlefon.conf', 'queuerules-kienzlefon.conf')
# Rufgruppen (Anlagensteuerung von Kienzlefon): AMI-Zugang nur für den Steuerungsdienst, Auftragsjournal im Datenordner.
CONTROL_CONF = 'manager_kienzlefon_control.conf'
CONTROL_USER = 'kienzlefon-control'
CONTROL_DIR = DATA / 'kienzlefon' / 'control'
CONTROL_AMI = DATA / 'kienzlefon' / 'control-ami.json'
PBX_ID = 'praxisherz-praxis'


def toml_entfernen(text: str, section: str, key: str) -> str:
    """Einen Schlüssel aus einem Abschnitt einer TOML-Datei entfernen (Kommentare bleiben)."""
    header = re.search(rf'^\[{re.escape(section)}\]\s*$', text, re.M)
    if header is None:
        return text
    nxt = re.search(r'^\[[^]]+\]\s*$', text[header.end():], re.M)
    end = header.end() + (nxt.start() if nxt else len(text) - header.end())
    body = re.sub(rf'^{re.escape(key)}\s*=.*\n?', '', text[header.end():end], count=1, flags=re.M)
    return text[:header.end()] + body + text[end:]


def toml_set(text: str, section: str, key: str, value) -> str:
    """Einen Wert in einer TOML-Datei setzen und Kommentare behalten (wie _set_toml_value aus kienzlefon/webadmin.py, auch für Zahlen)."""
    if isinstance(value, dict):   # Inline-Tabelle: { "a" = "b" } (json.dumps ergäbe „:“, das ist kein TOML)
        literal = '{ ' + ', '.join(f'{json.dumps(str(k))} = {json.dumps(str(v), ensure_ascii=False)}' for k, v in value.items()) + ' }' if value else '{}'
    else:
        literal = ('true' if value else 'false') if isinstance(value, bool) else str(value) if isinstance(value, (int, float)) else json.dumps(value, ensure_ascii=False)
    header = re.search(rf'^\[{re.escape(section)}\]\s*$', text, re.M)
    if header is None:
        return text.rstrip() + f'\n\n[{section}]\n{key} = {literal}\n'
    nxt = re.search(r'^\[[^]]+\]\s*$', text[header.end():], re.M)
    end = header.end() + (nxt.start() if nxt else len(text) - header.end())
    body, n = re.subn(rf'^(?P<p>{re.escape(key)}\s*=\s*).*$', lambda m: m['p'] + literal, text[header.end():end], count=1, flags=re.M)
    if n == 0:
        body = body.rstrip() + f'\n{key} = {literal}\n'
    return text[:header.end()] + body + text[end:]


def piper_bereit() -> bool:
    """Piper eingerichtet **und** seine Python-Umgebung vorhanden. Die Marke allein genügt nicht: Fehlt die Umgebung (z. B. nach einem
    abgebrochenen „Piper einrichten“), startet Kienzlefon Piper mit dem Python des Systems und scheitert („No module named piper“)."""
    return (DATA / 'piper' / 'bereit.json').is_file() and (DATA / 'piper' / 'venv' / 'bin' / 'python').exists()


def sprachausgabe_wirksam(gewaehlt: str, google: bool) -> str:
    """Piper ist gewählt, aber nicht eingerichtet, und ein Google-Schlüssel ist gespeichert: dann spricht Google (Wunsch des Nutzers)."""
    return 'google' if gewaehlt == 'piper' and google and not piper_bereit() else gewaehlt


# Ohne eingetragene Ortsvorwahl: Nummern ohne führende 0 dürfen in kein Ortsnetz gehen. Kienzlefon verlangt eine Vorwahl; mit dieser
# (019… ist immer gesperrt, sperre_019) lehnt seine Wahlprüfung solche Nummern ab, statt sie in ein fremdes Ortsnetz zu wählen.
OHNE_ORTSVORWAHL = '0199'


def ortsvorwahl() -> str:
    """Ortsvorwahl der Praxis (Praxis → Patienten → Einstellungen, steht im Verzeichnis der Basis) oder ''."""
    import importlib.machinery
    import importlib.util
    pfad = Path(__file__).resolve().parent / 'anrufername.agi'
    loader = importlib.machinery.SourceFileLoader('anrufername', str(pfad))
    mod = importlib.util.module_from_spec(importlib.util.spec_from_loader('anrufername', loader))
    loader.exec_module(mod)
    try:
        return mod.ortsvorwahl()
    except Exception:          # nie die Anlage aufhalten: dann ohne Ortsvorwahl
        return ''


def national(nummer: str) -> str:
    """Rufnummer in der Schreibweise mit 0 (49301234567 → 0301234567); '' bei allem anderen."""
    n = str(nummer).lstrip('+')
    if n.startswith('0049'):
        n = n[2:]
    if re.fullmatch(r'49[1-9][0-9]{4,15}', n):
        return '0' + n[2:]
    return n if re.fullmatch(r'0[1-9][0-9]{4,15}', n) else ''


# Kürzere Begrüßung für den einfachen Ablauf (Wunsch des Nutzers 19.12.2026): nur die unveränderte Vorgabe wird ersetzt, eigene Texte bleiben.
ANSAGEN_KURZ = {
    'greeting_open': ('Guten Tag, Sie sind verbunden mit der Praxis {praxisname}. Die Praxis ist momentan geöffnet.', 'Praxis {praxisname}, guten Tag.'),
    'greeting_closed': ('Guten Tag, Sie sind verbunden mit der Praxis {praxisname}. Die Praxis ist momentan geschlossen.',
                        'Praxis {praxisname}, guten Tag. Wir haben gerade geschlossen.'),
    'emergency': ('Bei lebensbedrohlichen Notfällen wählen Sie bitte sofort die eins eins zwei.', 'Im Notfall wählen Sie eins eins zwei.'),
}


def ansagen_kuerzen(text: str) -> str:
    try:
        ansagen = tomllib.loads(text).get('ansagen', {})
    except (ValueError, AttributeError):
        return text
    for name, (alt, neu) in ANSAGEN_KURZ.items():
        if ansagen.get(name) == alt:
            text = toml_set(text, 'ansagen', name, neu)
    return text


def kienzlefon_toml(c: dict) -> str:
    """kienzlefon.toml: die gespeicherte Fassung (später aus den Seiten des Moduls) bzw. die Vorlage von Kienzlefon, mit den Ordnern
    des Moduls und den Angaben der Anlage. Geheimnisse (rotes Telefon) werden einmal erzeugt und bleiben."""
    try:
        text = KZF_CONFIG.read_text(encoding='utf-8')
    except OSError:
        text = (KZF_SOURCE / 'config' / 'kienzlefon.toml.example').read_text(encoding='utf-8')
    d = KZF_DATA
    by_id = {x['id']: x for x in c['leitungen']}
    tel = c['telefon']
    members = sorted((x['nummer'] for x in c['nebenstellen'] if x['warteschlange']), key=int)
    werte = [
        ('pfade', 'spool', str(d / 'spool')), ('pfade', 'runtime', str(d / 'run')), ('pfade', 'ansagen', str(d / 'ansagen')),
        ('pfade', 'ansagen_master', str(d / 'ansagen-master')), ('whisper', 'modellverzeichnis', str(d / 'modelle')),
        ('telepraxis', 'ausgabeverzeichnis', str(d / 'vorgaenge')), ('telepraxis', 'public_key', str(d / 'telepraxis-public.pem')),
        # Vorgänge verschlüsselt für die Seite „Vorgänge“ (Schlüsselpaar des Moduls, geheimer Teil nur mit dem Modulschlüssel lesbar),
        # ohne Tonaufnahmen (die löscht der Worker nach dem Umwandeln).
        ('telepraxis', 'demo', False), ('telepraxis', 'anrufernummern_anonymisieren', False),
        # Whisper: large-v3-turbo für alles; „genauer“ nimmt für Vor- und Nachnamen large-v3 (zusätzlich etwa 3 GB).
        ('whisper', 'modell_standard', 'large-v3-turbo'), ('whisper', 'modell_medikamente', 'large-v3-turbo'),
        ('whisper', 'modell_namen', 'large-v3' if c['kienzlefon'].get('whisper_genau') else 'large-v3-turbo'),
        # Lebenszeichen der Umwandlung: Kienzlefon schreibt es mit zwei fsync; alle 5 Sekunden kostete das mehr als alles andere an der Anlage.
        ('whisper', 'heartbeat_sekunden', 30), ('whisper', 'heartbeat_veraltet_sekunden', 90),
        ('whisper', 'geraet', 'cpu'), ('whisper', 'compute_type', 'int8'),
        ('tts', 'engine', sprachausgabe_wirksam(c['kienzlefon']['tts'], bool(c['kienzlefon']['google']['schluessel']))),
        ('tts', 'kokoro_generator', str(d / 'kokoro' / 'kienzlefon-kokoro-tts-generate')),
        ('tts', 'kokoro_modellverzeichnis', str(d / 'kokoro-thorsten')), ('tts', 'qwen_generator', str(KZF_BIN / 'kienzlefon-qwen3-tts-generate')),
        ('tts', 'google_generator', str(KZF_BIN / 'kienzlefon-google-tts-generate')), ('tts', 'google_konfig', str(d / 'google-tts.conf')),
        ('tts', 'stimmenverzeichnis', str(d / 'piper-voices')), ('tts', 'uploadverzeichnis', str(d / 'upload')),
        ('asterisk', 'telefon_transport', 'transport-kfx-phone'),
        # Rufgruppen: Steuerungsdienst nur auf diesem Rechner; Änderungen von außen (Middleware, App) bleiben aus.
        ('control_api', 'enabled', bool(c['kienzlefon'].get('rufgruppen'))), ('control_api', 'bind', '127.0.0.1'), ('control_api', 'port', 8767),
        ('control_api', 'allowed_networks', ['127.0.0.1/32']), ('control_api', 'credentials_file', str(d / 'control-identities.json')),
        ('control_api', 'pbx_id', PBX_ID), ('routing_policy', 'remote_enabled', False),
        # Anrufstatistik: Haken von Kienzlefon im Wählplan (Ereignisse liest lib/telefon-ereignisse, ohne Nummern).
        ('anrufstatistik', 'pbx_id', PBX_ID),
        ('asterisk', 'hauptausgang_endpoint', endpoint(tel['leitung_aus']) if tel.get('leitung_aus') in by_id else 'kfx-phone-in-endpoint'),
        ('asterisk', 'hauptausgang_nummer', tel.get('kennung_aus') or '0'), ('asterisk', 'ausgehend_zaehlt_kanalgrenze', bool(tel.get('aus_zaehlt', True))),
        ('asterisk', 'erste_queue_nebenstelle', int(members[0]) if members else 201), ('asterisk', 'queue_nebenstellen_anzahl', max(1, len(members))),
        ('ansagen_ivr', 'audit_log', str(d / 'ansagen-ivr-audit.jsonl')), ('wahlregeln', 'audit_log', str(d / 'telefonie-audit.jsonl')),
        # Zielnummer je Leitung: Kienzlefon wählt sonst „49…“ (ohne + und 00); voip2gsm nimmt nur 0… bzw. 00… an
        # (ohne diesen Eintrag scheiterte jeder Anruf nach draußen mit „busy/congested“).
        ('wahlregeln', 'sip_zielformate', {endpoint(x['id']): 'national' for x in c['leitungen'] if ANBIETER[x['anbieter']].get('national')}),
        ('control_api', 'credentials_file', str(d / 'control-identities.json')),
        # Wartemusik: installiert, sobald das Modul die Wiedergabeformate erzeugt hat; Musik nur dann, sonst Klingelzeichen.
        ('wartemusik', 'installiert', wartemusik_bereit()),
        ('wartemusik', 'modus', 'musik' if wartemusik_bereit() and c['kienzlefon'].get('wartemusik') == 'musik' else 'klingelzeichen'),
    ]
    if c.get('praxis'):
        werte.append(('praxis', 'name', c['praxis']))
    # Wahlregeln aus den Einstellungen der Praxis, nie aus der Beispieldatei (dort stehen eine fremde Ortsvorwahl und Rufnummer).
    sonder = bool(tel.get('sonderrufnummern'))
    werte += [('wahlregeln', 'ortsvorwahl', ortsvorwahl() or OHNE_ORTSVORWAHL), ('wahlregeln', 'international_gesperrt', not tel.get('ausland')),
              ('wahlregeln', 'sperre_0900', not sonder), ('wahlregeln', 'sperre_0137', not sonder), ('wahlregeln', 'sperre_118', not sonder),
              ('wahlregeln', 'sperre_019', True)]
    eigene = national(tel.get('kennung_aus') or tel.get('nummer_ein') or '')
    if eigene:
        werte.append(('wahlregeln', 'praxisrufnummer', eigene))
    for section, key, value in werte:
        text = toml_set(text, section, key, value)
    # Ohne „audio_beilegen“ behält Kienzlefon die Tonaufnahmen im Spool (spool/ready/<id>/audio); die Seite „Vorgänge“ spielt sie ab,
    # die Pflege löscht sie nach der Frist „ton“ (fristen.json). Mit true/false würde der Worker sie sofort löschen bzw. in ein Paket für die App legen.
    text = toml_entfernen(text, 'telepraxis', 'audio_beilegen')
    if (c['kienzlefon'].get('einfach') or {}).get('an') is not False:
        text = ansagen_kuerzen(text)
    if 'CHANGE_ME_RED_PHONE_SECRET' in text:
        text = toml_set(text, 'asterisk', 'rotes_telefon_passwort', secrets.token_hex(16))
    return text


def _anpassen() -> None:
    """Kienzlefon an das Modul anpassen (Journal im Datenordner, Prozesskennung der eigenen Asterisk-Instanz): lib/kzf_anpassung.py."""
    import importlib.util
    spec = importlib.util.spec_from_file_location('kzf_anpassung', Path(__file__).resolve().parent / 'kzf_anpassung.py')
    mod = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(mod)
    mod.DATA = DATA
    mod.anpassen()


def steuerung_einrichten(config, rechner: dict[str, str] | None = None) -> str:
    """Rufgruppen ein/aus (wie control_setup.provision von Kienzlefon, aber ohne manager.conf umzuschreiben, die das Modul selbst
    erzeugt): eigener AMI-Zugang (Geheimnis bleibt), lokale Identität, Rufgruppen-Richtlinie für die vorhandenen Telefone.
    Liefert den Inhalt von manager_kienzlefon_control.conf."""
    if not config.control_api.enabled:
        CONTROL_AMI.unlink(missing_ok=True)
        return '; Rufgruppen sind ausgeschaltet.\n'
    _anpassen()
    from kienzlefon.control_setup import ensure_credentials, write_policy
    from kienzlefon.telephony_policy import RoutingPolicy, managed_phones, policy_for
    try:
        secret = json.loads(CONTROL_AMI.read_text(encoding='utf-8'))['secret']
        if not re.fullmatch(r'[0-9a-f]{64}', secret):
            raise ValueError
    except (OSError, ValueError, KeyError, TypeError):
        secret = secrets.token_hex(32)
    write(CONTROL_AMI, json.dumps({'host': '127.0.0.1', 'port': AMI_PORT, 'user': CONTROL_USER, 'secret': secret}) + '\n', 0o600)
    ensure_credentials(config)
    # Richtlinie: beim ersten Einschalten aus den Telefonen der Warteschlange; gelöschte Telefone fallen heraus, neue kommen hinzu.
    policy = config.routing_policy
    phones = managed_phones(config)
    if not policy.members or policy.members.keys() - phones.keys() or phones.keys() - policy.members.keys():
        kept = RoutingPolicy(policy.remote_enabled, {k: v for k, v in policy.members.items() if k in phones}, policy.workplace_mode, policy.workplace_ids)
        from dataclasses import replace
        try:
            neu = policy_for(replace(config, routing_policy=kept))
            # Rechner neben einem Tischtelefon: anfangs in denselben Rufgruppen wie dieses
            wie_tisch = {pc: neu.members[t] for pc, t in (rechner or {}).items() if pc not in kept.members and pc in neu.members and t in neu.members}
            write_policy(config, replace(neu, members={**neu.members, **wie_tisch}), CONTROL_DIR)
        except ValueError as e:
            raise Fehler(f'Rufgruppen: {e}') from None
    return (f'; Erzeugt vom Modul telefon: Zugang des Steuerungsdienstes (Rufgruppen), nur von diesem Rechner.\n[{CONTROL_USER}]\nsecret={secret}\n'
            'deny=0.0.0.0/0.0.0.0\npermit=127.0.0.1/255.255.255.255\nread=system,call,agent,dialplan,reporting\nwrite=call,agent,reporting\n')


def kienzlefon_anwenden(files: dict[str, str], c: dict) -> dict[str, str]:
    """Kienzlefon auf die Dateien der Anlage setzen: install_asterisk_config aus Kienzlefon 2.7 in einem Arbeitsordner, danach die
    festen Pfade von Kienzlefon durch die Ordner des Moduls ersetzen. Liefert alle Dateien (die der Anlage und die von Kienzlefon)."""
    import sys
    import tempfile
    if str(KZF_SOURCE) not in sys.path:
        sys.path.insert(0, str(KZF_SOURCE))
    from kienzlefon.asterisk import AsteriskConfigError, install_asterisk_config
    from kienzlefon.config import load_config
    toml = kienzlefon_toml(c)
    for sub in ('', 'spool', 'run', 'ansagen', 'ansagen-master', 'upload', 'vorgaenge', 'piper-voices'):
        (KZF_DATA / sub).mkdir(mode=0o700, parents=True, exist_ok=True)
    write(KZF_CONFIG, toml, 0o600)
    # Google: Schlüssel nur in dieser Datei (0600) für den Generator von Kienzlefon; leer, solange keiner eingetragen ist.
    g = c['kienzlefon']['google']
    if g['schluessel']:
        write(KZF_DATA / 'google-tts.conf', f'# Erzeugt vom Modul telefon.\nAPI_KEY={g["schluessel"]}\nVOICE={g["stimme"]}\nLANG=de-DE\nRATE={g["tempo"]}\n', 0o600)
    else:
        (KZF_DATA / 'google-tts.conf').unlink(missing_ok=True)
    try:
        config = load_config(KZF_CONFIG)
        files = {**files, CONTROL_CONF: steuerung_einrichten(config, {x['nummer']: x['tisch'] for x in c['nebenstellen'] if x.get('tisch')})}
        config = load_config(KZF_CONFIG)
    except Fehler:
        raise
    except Exception as e:  # noqa: BLE001 - Kienzlefon meldet Konfigurationsfehler mit eigenen Ausnahmen
        raise Fehler(f'Kienzlefon: {str(e)[:200]}') from None
    with tempfile.TemporaryDirectory(prefix='telefon-kienzlefon-') as tmp:
        staging = Path(tmp)
        for name, text in files.items():
            (staging / name).write_text(text, encoding='utf-8')
        try:
            install_asterisk_config(config, staging)
        except (AsteriskConfigError, ValueError) as e:
            raise Fehler(f'Kienzlefon: {e}') from None
        out = {}
        for name in (*files, *KZF_FILES):
            path = staging / name
            if path.is_file():
                # Einbindungen mit dem Pfad des Arbeitsordners (z. B. features-kienzlefon.conf) auf /etc/asterisk zurückführen.
                out[name] = path.read_text(encoding='utf-8').replace(f'{staging}/', '/etc/asterisk/').replace(f'{staging.resolve()}/', '/etc/asterisk/')
    return out


SONDER_DATEI = 'queues-kienzlefon.conf'


def rot_anklopfen(files: dict[str, str]) -> dict[str, str]:
    """Vorrang-Warteschlange (Taste 9, Rufgruppe ROT): klingelt auch an Telefonen, die gerade im Gespräch sind (Anklopfen; Wunsch des
    Nutzers 19.12.2026). Nur diese Warteschlange – „Normal“ (praxis) klopft weiter nicht an. Die Datei erzeugt Kienzlefon mit ringinuse=no."""
    text = files.get(SONDER_DATEI)
    if text is None:
        return files
    neu, n = re.subn(r'(?ms)^(\[[^\]\n]+\]\n(?:(?!^\[).)*?^weight=\d+\n(?:(?!^\[).)*?^)ringinuse=no$', r'\1ringinuse=yes', text, count=1)
    if n != 1:
        raise Fehler('Vorrang-Warteschlange: Die Vorlage von Kienzlefon hat sich geändert (ringinuse). Bitte den Fehler melden.')
    return {**files, SONDER_DATEI: neu}


# Zwei Geräte je Nebenstelle (Wunsch des Nutzers 21.12.2026): die Nebenstelle nimmt zwei Anmeldungen an (max_contacts=2). Dial(PJSIP/201)
# riefe nur das zuerst angemeldete Gerät; PJSIP_DIAL_CONTACTS ruft alle. Ohne Anmeldung liefert die Funktion nichts – dann wie bisher
# PJSIP/201 (DIALSTATUS bleibt CHANUNAVAIL). „${EXTEN}“ steht nur im Rufversuch der Warteschlange; dort ist die Form für Telefone mit
# einem Gerät gleichwertig.
def _alle_geraete(ziel: str) -> str:
    return f'${{IF($["${{PJSIP_DIAL_CONTACTS({ziel})}}"=""]?PJSIP/{ziel}:${{PJSIP_DIAL_CONTACTS({ziel})}})}}'


def geraete_anwenden(files: dict[str, str], c: dict) -> dict[str, str]:
    zwei = {str(x['nummer']) for x in c['nebenstellen'] if x.get('geraete') == 2}
    if not zwei:
        return files
    fest = re.compile(r'Dial\(PJSIP/(' + '|'.join(sorted(map(re.escape, zwei))) + r')(?=[,)])')
    aus = {}
    for name, text in files.items():
        if name.endswith('.conf') and 'Dial(PJSIP/' in text:
            text = fest.sub(lambda m: 'Dial(' + _alle_geraete(m[1]), text)
            text = re.sub(r'Dial\(PJSIP/\$\{EXTEN\}(?=[,)])', lambda m: 'Dial(' + _alle_geraete('${EXTEN}'), text)
        aus[name] = text
    return aus


# Rechner neben einem Tischtelefon (Wunsch des Nutzers 23.12.2026): Der Agent des Platzes hat eine eigene Nebenstelle (Feld tisch = Nummer des
# Tischtelefons) und meldet sie nur an, solange die Person „dieser Rechner“ gewählt hat. Angemeldet gehen feste Anrufe an das Tischtelefon (intern,
# Direktdurchwahl, Sondertelefon) zum Rechner; sonst klingelt das Tischtelefon. Die Warteschlange stellt lib/telefon-ereignisse um (Platzwechsel).
def _rechner_da(nummer: str) -> str:
    # immer 0 oder 1: IF() nimmt keine leere Bedingung (ein Muster mit Klammern lieferte den gefundenen Text)
    zustand = f'"${{DEVICE_STATE(PJSIP/{nummer})}}"'
    return '$[' + ' & '.join(f'{zustand}!="{x}"' for x in ('UNAVAILABLE', 'UNKNOWN', 'INVALID')) + ']'


def rechner_je_tisch(c: dict) -> dict[str, list[str]]:
    aus: dict[str, list[str]] = {}
    for x in c['nebenstellen']:
        if x.get('tisch'):
            aus.setdefault(x['tisch'], []).append(x['nummer'])
    return aus


def rechner_anwenden(files: dict[str, str], c: dict) -> dict[str, str]:
    je = rechner_je_tisch(c)
    if not je:
        return files
    zwei = {str(x['nummer']) for x in c['nebenstellen'] if x.get('geraete') == 2}
    fest = re.compile(r'Dial\(PJSIP/(' + '|'.join(sorted(map(re.escape, je))) + r')(?=[,)])')

    def ziel(m: re.Match) -> str:
        aus = _alle_geraete(m[1]) if m[1] in zwei else f'PJSIP/{m[1]}'
        for n in reversed(je[m[1]]):
            aus = f'${{IF({_rechner_da(n)}?PJSIP/{n}:{aus})}}'
        return 'Dial(' + aus
    return {name: fest.sub(ziel, text) if name.endswith('.conf') else text for name, text in files.items()}


# voip2gsm mit Sprachmenü: Die Anlage setzt „+…“ selbst auf 00… um (Block „BEGIN voip2gsm“ in kfx-phone-local), Kienzlefon legt dort
# zusätzlich eine eigene Regel „_+X.“ an. Asterisk nahm immer die erste und meldete die zweite als „already in use“ (Protokoll des Nutzers
# 21.12.2026). Die zweite wirkte nie; sie wird entfernt, damit das Protokoll still bleibt. Am Verhalten ändert das nichts.
PLUS_KZF = re.compile(r'^exten => _\+X\.,1,NoOp\(KienzleFax Telefonie ausgehend\)\n(?: same => [^\n]*\n)*?(?= same => n,Goto\(kienzlefon-outbound)[^\n]*\n', re.M)


def plus_doppelt_entfernen(files: dict[str, str]) -> dict[str, str]:
    name = 'extensions-kfx-telefonie.conf'
    text = files.get(name)
    if not text or '; BEGIN voip2gsm\nexten => _+X.,1,' not in text:
        return files
    return {**files, name: PLUS_KZF.sub('', text)}


# Rauswählen mit Namen (Wunsch des Nutzers 21.12.2026): Vor dem Dial nach draußen sucht anrufername.agi die gewählte Nummer im
# Patientenverzeichnis und setzt bei genau einem Treffer CONNECTEDLINE(name) – das Telefon zeigt dann Name und Nummer. Mit Namen wählt
# Dial mit „I“ (die Leitung des Anbieters überschreibt den Namen nicht mit der bloßen Nummer). Gilt für beide Ausgänge (ohne und mit
# Kienzlefon), nie für Faxe (dort 60 Sekunden) und interne Anrufe (ohne @).
DIAL_AUSSEN = re.compile(r'^ same => n,Dial\(PJSIP/(\$\{EXTEN\}|\$\{KZF_SIP_TARGET\})@([^,()\n]+),120(?:,([^\n]*))?\)$', re.M)


def zielname_anwenden(files: dict[str, str]) -> dict[str, str]:
    agi = f"{PROGRAM / 'lib' / 'anrufername.agi'},{DATA}"
    out = {}
    for name, text in files.items():
        if name.endswith('.conf') and 'Dial(PJSIP/' in text:
            text = DIAL_AUSSEN.sub(lambda m: f' same => n,AGI({agi},ziel,{m[1]})\n'
                                   f' same => n,Dial(PJSIP/{m[1]}@{m[2]},120,${{PH_ZIEL_OPT}}{m[3] or ""})', text)
        out[name] = text
    return out


def pfade_ersetzen(files: dict[str, str]) -> dict[str, str]:
    """Feste Pfade von Kienzlefax/Kienzlefon (Einbindungen, Programmaufrufe) durch die Ordner des Moduls ersetzen."""
    replace = {'/var/lib/asterisk/moh/kienzlefon-wartemusik': str(MOH),
               '/opt/kienzlefon/venv/bin/': f'{KZF_BIN}/', '/etc/kienzlefon/kienzlefon.toml': str(KZF_CONFIG), '/etc/asterisk/': f'{ETC}/'}
    # Statistik-Haken: UUID() gibt es im Asterisk-Paket von Ubuntu nicht (func_uuid fehlt); gleich aufgebaute Kennung aus SHA1.
    uuid_alt = 'Set(__KF_STATS_CALL_ID=${UUID()})'
    uuid_neu = ('Set(KF_STATS_H=${SHA1(${UNIQUEID}-${EPOCH}-${RAND()})})\n same => n,Set(__KF_STATS_CALL_ID='
                '${KF_STATS_H:0:8}-${KF_STATS_H:8:4}-4${KF_STATS_H:13:3}-8${KF_STATS_H:17:3}-${KF_STATS_H:20:12})')
    out = {}
    for name, text in files.items():
        for old, new in replace.items():
            text = text.replace(old, new)
        out[name] = text.replace(uuid_alt, uuid_neu)
    return out

# ---- Dateien und Asterisk ------------------------------------------------------------------------------------------
def write(path: Path, text: str, mode: int = 0o600) -> bool:
    """Atomar schreiben; liefert True, wenn sich etwas geändert hat."""
    try:
        if path.read_text(encoding='utf-8') == text:
            return False
    except OSError:
        pass
    path.parent.mkdir(parents=True, exist_ok=True)
    tmp = path.with_name(f'.{path.name}.{os.getpid()}.neu')
    fd = os.open(tmp, os.O_WRONLY | os.O_CREAT | os.O_TRUNC | os.O_NOFOLLOW, mode)
    with os.fdopen(fd, 'w', encoding='utf-8') as f:
        f.write(text)
    os.chmod(tmp, mode)
    os.replace(tmp, path)
    return True


def grundgeruest() -> list[str]:
    """Ordner und Grunddateien der Anlage; liefert die Namen der geänderten Grunddateien."""
    geaendert = []
    for d in (ETC, AST / 'lib', AST / 'lib' / 'keys', AST / 'spool' / 'fax-empfang', AST / 'run', AST / 'log', AST / 'cache'):
        d.mkdir(mode=0o700, parents=True, exist_ok=True)
    (DATA / 'prov-stand').mkdir(mode=0o770, parents=True, exist_ok=True)   # letzter Abruf je Telefon (lib/prov-dienst schreibt)
    for name, text in base_files().items():
        # features.conf und musiconhold.conf ergänzt Kienzlefon um Einbindungen; die schreibt nur „anwenden“ neu.
        if (name not in ('features.conf', 'musiconhold.conf') or not (ETC / name).exists()) and write(ETC / name, text):
            geaendert.append(name)
    for name, text in placeholder_files().items():
        if not (ETC / name).exists():
            write(ETC / name, text)
    return geaendert


def module_nachladen() -> None:
    """Neu in MODULES aufgenommene Module in die laufende Anlage laden (modules.conf gilt sonst erst beim nächsten Start)."""
    _, geladen = rx('module show')
    for m in module_liste():
        if f'{m}.so' not in geladen:
            rx(f'module load {m}.so')


def rx(command: str, timeout: int = 8) -> tuple[int, str]:
    try:
        r = subprocess.run([ASTERISK, '-C', str(ETC / 'asterisk.conf'), '-rx', command], capture_output=True, text=True, timeout=timeout)
        return r.returncode, r.stdout
    except (OSError, subprocess.SubprocessError):
        return 127, ''


def running() -> bool:
    code, out = rx('core show version', 5)
    return code == 0 and 'Asterisk' in out


MODELL = re.compile(r'^[A-Z][A-Z0-9]{1,9}$')   # Snom-Modell, z. B. D735 (für die Firmware-Datei)
TASTEN_MAX = 24
TASTEN_ARTEN = ('leer', 'blf', 'kurzwahl', 'warteschlange', 'ruhe', 'umleitung', 'holen', 'parken')
# Taste „Warteschlange an/ab“: Diese Nummer schaltet um, die Lampe (Hinweis <Code><Nebenstelle>) leuchtet, solange das Telefon abgemeldet ist.
WS_CODE = '*40'
# Mitgliedsschnittstelle der Warteschlange „praxis“: ohne Sprachmenü das Telefon selbst, mit Sprachmenü der Local-Kanal von Kienzlefon
# (gleich MEMBER_CONTEXT in kienzlefon/queue_dispatch.py; Anrufe::mitglied liest sie aus QueueStatus).
WS_KIENZLEFON = 'kienzlefon-queue-member'


def ws_schnittstelle(c: dict, nummer: str) -> str:
    return f'Local/{nummer}@{WS_KIENZLEFON}' if c['kienzlefon']['aktiv'] else f'PJSIP/{nummer}'
# Grund der Abmeldung: daran erkennt lib/telefon-ereignisse die Abmeldung durch die Person und merkt sie (gleich WS_GRUND dort).
WS_GRUND = 'Praxisherz'
KURZWAHL = re.compile(r'^[0-9+*#]{1,30}$')
# Weitere Tasten: Bitte nicht stören (Lampe = an), Rufumleitung interner Anrufe an ein festes Ziel (Lampe = an), klingelnden Anruf heranholen,
# Parkplatz (Lampe = belegt; Druck holt den Anruf; geparkt wird durch Weiterleiten an PARK_EXT).
RUHE_CODE, UML_CODE, HOLEN_CODE = '*41', '*42', '*8'
PARK_EXT, PARK_PLAETZE = '700', ('701', '702', '703', '704')
UML_ZIEL = re.compile(r'^[0-9]{2,30}$')
TASTEN_NAMEN = {'warteschlange': 'Warteschlange', 'ruhe': 'Nicht stören', 'umleitung': 'Umleitung', 'holen': 'Heranholen'}


def umleitung_ziel(x: dict, gemeinsam: list) -> str:
    """Ziel der Taste „Rufumleitung“ dieses Telefons (erste solche Taste; eigene Tasten gehen vor), '' = keine."""
    for t in (gemeinsam if x.get('tasten') is None else x['tasten']) or []:
        if t['art'] == 'umleitung' and t['ziel'] != x['nummer']:
            return t['ziel']
    return ''


def _tasten(raw, wo: str, namen: dict) -> list:
    """Tastenbelegung prüfen: blf = Lampe einer Nebenstelle (frei, klingelt, besetzt; Druck ruft an), kurzwahl = Nummer wählen, leer = Taste frei.
    Leere Tasten am Ende fallen weg; die Reihenfolge ist die der Tasten am Telefon."""
    if raw in (None, ''):
        return []
    if not isinstance(raw, list) or len(raw) > TASTEN_MAX:
        raise Fehler(f'{wo}: höchstens {TASTEN_MAX} Tasten.')
    out = []
    for n, t in enumerate(raw, 1):
        if not isinstance(t, dict):
            raise Fehler(f'{wo}: Taste {n} ungültig.')
        art = str(t.get('art') or 'leer')
        ziel = re.sub(r'[\s/()-]', '', str(t.get('ziel') or ''))
        if art not in TASTEN_ARTEN:
            raise Fehler(f'{wo}: Taste {n}: Art unbekannt.')
        if art == 'leer':
            out.append({'art': 'leer', 'ziel': '', 'name': ''})
            continue
        if art in ('warteschlange', 'ruhe', 'holen'):
            out.append({'art': art, 'ziel': '', 'name': (_name(t.get('name'), f'{wo}: Taste {n}: Beschriftung', 20) or TASTEN_NAMEN[art])[:20]})
            continue
        if art == 'umleitung':
            if not UML_ZIEL.match(ziel):
                raise Fehler(f'{wo}: Taste {n}: Für die Rufumleitung bitte das Ziel angeben (nur Ziffern, z. B. eine Nebenstelle oder eine Rufnummer).')
            out.append({'art': art, 'ziel': ziel, 'name': (_name(t.get('name'), f'{wo}: Taste {n}: Beschriftung', 20) or TASTEN_NAMEN[art])[:20]})
            continue
        if art == 'parken':
            ziel = ziel or PARK_PLAETZE[0]
            if ziel not in PARK_PLAETZE:
                raise Fehler(f'{wo}: Taste {n}: Parkplatz bitte {PARK_PLAETZE[0]} bis {PARK_PLAETZE[-1]}.')
            if set(namen) & {PARK_EXT, *PARK_PLAETZE}:
                raise Fehler(f'{wo}: Taste {n}: Parken braucht die Nummern {PARK_EXT} bis {PARK_PLAETZE[-1]}; sie sind an Telefone vergeben.')
            out.append({'art': art, 'ziel': ziel, 'name': (_name(t.get('name'), f'{wo}: Taste {n}: Beschriftung', 20) or f'Parken {ziel}')[:20]})
            continue
        if art == 'blf' and ziel not in namen:
            raise Fehler(f'{wo}: Taste {n}: Für die Lampe (BLF) bitte eine vorhandene Nebenstelle angeben.')
        if art == 'kurzwahl' and not KURZWAHL.match(ziel):
            raise Fehler(f'{wo}: Taste {n}: Nummer der Kurzwahl ungültig (nur Ziffern, +, * und #).')
        name = _name(t.get('name'), f'{wo}: Taste {n}: Beschriftung', 20) or (namen[ziel] if art == 'blf' else ziel)
        out.append({'art': art, 'ziel': ziel, 'name': name[:20]})
    while out and out[-1]['art'] == 'leer':
        out.pop()
    return out


def phone_transport(x: dict) -> str:
    """Transport eines Telefons: Port 5062 für Telefone, deren Router SIP auf 5060 abfängt (Antworten der Anlage gehen dann auch von 5062)."""
    if x.get('port') == PHONE_PORT_TLS:
        return 'transport-kfx-phone-tls'
    return 'transport-kfx-phone-vpn' if x.get('port') == PHONE_PORT_VPN else 'transport-kfx-phone'


TLS_ORDNER = DATA / 'tls'


SERVER_CRT = Path('/etc/praxisherz/ca/server.crt')   # öffentliches Zertifikat der Basis: nennt Namen und Adressen des Servers


def tls_namen(server_crt: Path | None = None, trie: Path | None = None) -> tuple[list[str], list[str]]:
    """(Namen, IPv4-Adressen), unter denen Telefone diesen Server erreichen: aus dem Zertifikat der Basis und den eigenen Adressen."""
    namen: set[str] = set()
    ips: list[str] = []
    from cryptography import x509
    try:
        san = x509.load_pem_x509_certificate((server_crt or SERVER_CRT).read_bytes()).extensions.get_extension_for_class(x509.SubjectAlternativeName).value
        namen = set(san.get_values_for_type(x509.DNSName))
        ips = [str(i) for i in san.get_values_for_type(x509.IPAddress) if i.version == 4]
    except (OSError, ValueError, x509.ExtensionNotFound):
        pass
    try:
        ips += re.findall(r'\|-- ([0-9.]{7,15})\n\s+/32 host LOCAL', (trie or Path('/proc/net/fib_trie')).read_text(encoding='utf-8'))
    except OSError:
        pass
    return sorted(namen), [i for i in dict.fromkeys(ips) if not i.startswith('127.')]


def tls_zertifikat(ordner: Path | None = None, namen: tuple[list[str], list[str]] | None = None) -> bool:
    """Zertifikat der Anlage für Telefone mit Port 5063, unterschrieben von einer eigenen Stelle nur für die Telefone (10 Jahre gültig).
    Snom prüft ab Firmware 10 die Stelle und den Namen des Servers, abschaltbar ist das nicht (Meldung des Nutzers 23.12.2026, D785): Die Stelle
    (anlage-ca.der) holt das Telefon mit seiner Einrichtung (lib/prov-dienst), Namen und Adressen des Servers stehen im Zertifikat.
    Neu ausgestellt wird nur, wenn ein Name oder eine Adresse fehlt; die Stelle bleibt dabei dieselbe. Liefert True, wenn es neu entstanden ist."""
    from cryptography import x509
    from cryptography.hazmat.primitives import hashes, serialization
    from cryptography.hazmat.primitives.asymmetric import rsa
    from cryptography.x509.oid import ExtendedKeyUsageOID, NameOID
    ordner = ordner or TLS_ORDNER
    dns, ips = namen if namen is not None else tls_namen()
    pem = serialization.Encoding.PEM

    def schluessel_text(k) -> str:
        return k.private_bytes(pem, serialization.PrivateFormat.PKCS8, serialization.NoEncryption()).decode()

    def bauen(name: str, key, stelle: str, stellen_key, ca: bool):
        jetzt = datetime.datetime.now(datetime.timezone.utc)
        n, i = (x509.Name([x509.NameAttribute(NameOID.COMMON_NAME, t)]) for t in (name, stelle))
        return (x509.CertificateBuilder().subject_name(n).issuer_name(i).public_key(key.public_key()).serial_number(x509.random_serial_number())
                .not_valid_before(jetzt - datetime.timedelta(days=1)).not_valid_after(jetzt + datetime.timedelta(days=3650))
                .add_extension(x509.BasicConstraints(ca=ca, path_length=0 if ca else None), critical=True)
                .add_extension(x509.KeyUsage(not ca, False, not ca, False, False, ca, ca, False, False), critical=True)
                .add_extension(x509.SubjectKeyIdentifier.from_public_key(key.public_key()), critical=False)
                .add_extension(x509.AuthorityKeyIdentifier.from_issuer_public_key(stellen_key.public_key()), critical=False))

    ordner.mkdir(mode=0o700, parents=True, exist_ok=True)
    stelle = 'Praxisherz Telefonanlage Stelle'
    try:
        ca_key = serialization.load_pem_private_key((ordner / 'anlage-ca.key').read_bytes(), None)
        ca = x509.load_der_x509_certificate((ordner / 'anlage-ca.der').read_bytes())
        if ca.public_key().public_numbers() != ca_key.public_key().public_numbers():
            raise ValueError
    except (OSError, ValueError):
        ca_key = rsa.generate_private_key(65537, 2048)
        ca = bauen(stelle, ca_key, stelle, ca_key, True).sign(ca_key, hashes.SHA256())
        write(ordner / 'anlage-ca.key', schluessel_text(ca_key), 0o600)
        neu = ordner / '.anlage-ca.der.neu'
        neu.write_bytes(ca.public_bytes(serialization.Encoding.DER))
        neu.chmod(0o600)
        os.replace(neu, ordner / 'anlage-ca.der')
    try:
        if not (ordner / 'anlage.key').is_file():
            raise ValueError
        alt = x509.load_pem_x509_certificate((ordner / 'anlage.crt').read_bytes())
        alt.verify_directly_issued_by(ca)
        san = alt.extensions.get_extension_for_class(x509.SubjectAlternativeName).value
        if set(dns) <= set(san.get_values_for_type(x509.DNSName)) and set(ips) <= {str(i) for i in san.get_values_for_type(x509.IPAddress)}:
            return False
    except Exception:   # noqa: BLE001  fehlt, unlesbar, von einer anderen Stelle (bis beta.201 selbst unterschrieben) oder ohne Namen
        pass
    key = rsa.generate_private_key(65537, 2048)
    eintraege = [x509.DNSName(d) for d in dns] + [x509.IPAddress(ipaddress.ip_address(i)) for i in ips]
    cert = (bauen(((ips or dns or ['Praxisherz Telefonanlage'])[0])[:64], key, stelle, ca_key, False)
            .add_extension(x509.ExtendedKeyUsage([ExtendedKeyUsageOID.SERVER_AUTH]), critical=False)
            .add_extension(x509.SubjectAlternativeName(eintraege or [x509.DNSName('praxisherz')]), critical=False).sign(ca_key, hashes.SHA256()))
    write(ordner / 'anlage.key', schluessel_text(key), 0o600)
    write(ordner / 'anlage.crt', cert.public_bytes(pem).decode(), 0o600)
    return True


def tls_marke() -> str:
    """Kommentar im Transport: ändert sich das Zertifikat, ändert sich der Abschnitt und die Anlage startet neu (Transporte lädt sie nicht nach)."""
    try:
        return f'; Zertifikat {hashlib.sha256((TLS_ORDNER / "anlage.crt").read_bytes()).hexdigest()[:16]}\n'
    except OSError:
        return ''


def transports(text: str) -> str:
    """Abschnitte der Transporte: ändern sie sich, muss Asterisk neu starten (PJSIP lädt Transporte nicht neu)."""
    return '\n'.join(re.findall(r'^\[transport-[^\]]+\][^\[]*', text, flags=re.M))


SNOM_VORLAGE = '''<?xml version="1.0" encoding="utf-8"?>
<settings>
  <phone-settings e="2">
    <user_active idx="1" perm="R">on</user_active>
    <user_realname idx="1" perm="R">{name}</user_realname>
    <user_name idx="1" perm="R">{nummer}</user_name>
    <user_host idx="1" perm="R">{{{{HOST}}}}{host_port}</user_host>
    <user_pname idx="1" perm="R">{nummer}</user_pname>
    <user_pass idx="1" perm="R">{passwort}</user_pass>
    <user_outbound idx="1" perm="R">{outbound}</user_outbound>
    <language perm="">Deutsch</language>
    <web_language perm="">Deutsch</web_language>
    <ui_theme perm="">{thema}</ui_theme>
    <timezone perm="">GER+1</timezone>
    <tone_scheme perm="">GER</tone_scheme>
    <call_waiting perm="">on</call_waiting>{direkt}{zeit}{admin}{klingel}{abruf}{update}
  </phone-settings>{tasten}{firmware}{stelle}
</settings>
'''


def firmware_ordner() -> Path:
    """Firmware-Dateien der Telefone, je Modell eine (<Daten>/firmware/<MODELL>.bin); hochgeladen von einem Admin, ausgeliefert von lib/prov-dienst."""
    return DATA / 'firmware'


# Weiterverbinden an den Snom-Telefonen (Taste „Transfer“ und Lampentaste im Gespräch): angekündigt = erst mit dem Ziel sprechen,
# direkt = sofort weiter. Namen der Einstellungen (transfer_dialing_on_transfer, quick_transfer) nach der Beschreibung des Herstellers
# (Gigaset-/Snom-Wiki) und Berichten aus der Praxis, nicht an einem Gerät geprüft.
WEITERVERBINDEN = {'angekuendigt': 'attended', 'direkt': 'blind'}
WEITERVERBINDEN_VORGABE = 'angekuendigt'


# Farbschema der Snom-Anzeige (ui_theme); Werte nach der Beschreibung des Herstellers (Gigaset-/Snom-Wiki), Dark seit jeher Vorgabe.
THEMEN = {'Dark': 'dunkel', 'Light': 'hell'}
THEMA_VORGABE = 'Dark'
# Telefonbuch am Telefon (Taste „Verzeichnis“): Das Telefon speichert nichts, es fragt bei jeder Suche lib/prov-dienst
# (…/telefonbuch.xml); fest = Telefone der Praxis und feste Einträge des Verzeichnisses, patienten = zusätzlich Patienten (Suche ab 3 Zeichen).
TELEFONBUCH = {'aus': 'aus', 'fest': 'Telefone der Praxis und feste Einträge', 'patienten': 'zusätzlich Patienten (nur per Suche)'}
TELEFONBUCH_VORGABE = 'fest'
# Privatpatient ruft an: „Privat:“ vor dem Namen, bei bild zusätzlich ein blaues Bild (lib/anrufername.agi, medien/privat.jpg)
PRIVAT = {'aus': 'nicht kennzeichnen', 'name': '„Privat:“ vor dem Namen', 'bild': '„Privat:“ vor dem Namen und blaues Bild'}

SNOM_CODECS = 'pcma,pcmu,telephone-event'   # Snom-Schreibweise: pcma = alaw, pcmu = ulaw, telephone-event = Tastentöne (DTMF)


def snom_datei(x: dict, tasten: list | None = None, schluessel: str = '', zeitserver: str = '', klingelton: dict | None = None, firmware_direkt: bool = False,
               nur_firmware: bool = False, weiterverbinden: str = WEITERVERBINDEN_VORGABE, thema: str = THEMA_VORGABE,
               telefonbuch: str = TELEFONBUCH_VORGABE) -> str:
    """Einstellungsdatei eines Snom-Telefons (D7xx). Der Platzhalter {{HOST}} setzt der Dienst aus der Adresse ein, unter der das Telefon ihn erreicht.
    Tasten: BLF (Lampe einer Nebenstelle) und Kurzwahl; Firmware: Adresse der Datei des Modells, wenn eine hochgeladen ist."""
    from xml.sax.saxutils import escape, quoteattr
    tls = x.get('port') == PHONE_PORT_TLS
    port = f':{PHONE_PORT_TLS};transport=tls' if tls else (f':{PHONE_PORT_VPN}' if x.get('port') == PHONE_PORT_VPN else '')
    # Registrar (user_host) nimmt beim Snom nur Name und Port: mit „;transport=tls“ zeigt das Telefon „user-host1-illegal-host-port“ und
    # meldet sich nicht an (Meldung des Nutzers 23.12.2026, D785). Der Weg über TLS steht deshalb im Outbound-Proxy.
    host_port = f':{PHONE_PORT_TLS}' if tls else port
    outbound = f'sip:{{{{HOST}}}}:{PHONE_PORT_TLS};transport=tls' if tls else ''
    zeit = f'\n    <ntp_server perm="R">{escape(zeitserver)}</ntp_server>' if zeitserver else ''
    adm = TELEFON_ADMIN.match(x.get('admin') or '')
    # Eigener Admin-Zugang je Telefon: Webmenü (Benutzer admin) und Admin-PIN am Gerät; ersetzt die Abfrage beim ersten Start.
    admin = (f'\n    <http_user perm="R">admin</http_user>\n    <http_pass perm="R">{adm.group(1)}</http_pass>'
             f'\n    <admin_mode_password perm="R">{adm.group(2)}</admin_mode_password>') if adm else ''
    # Klingelton je Rufgruppe: Normal über „alert_group“, ROT über „alert_external“ (Text im Alert-Info der Anlage, siehe klingelton_anwenden)
    klingel = ''
    for gruppe, art in (('normal', 'group'), ('rot', 'external')):
        ton = (klingelton or {}).get(gruppe, 'standard')
        if ton != 'standard':
            klingel += (f'\n    <alert_{art}_ring_text perm="R">praxis-{gruppe}</alert_{art}_ring_text>'
                        f'\n    <alert_{art}_ring_sound perm="R">{ton}</alert_{art}_ring_sound>')
    # Wählen vom PC: Das Telefon nimmt den Anruf der Anlage mit dem Vermerk „selbst annehmen“ sofort an (Anrufe::DIREKT im PHP-Teil:
    # Alert-Info info=alert-autoanswer bzw. Call-Info answer-after=0). Namen der Einstellungen nach der Beschreibung des Herstellers,
    # nicht an einem Gerät geprüft.
    # „always“ statt „idle“: auch wenn gerade ein Anruf aus der Warteschlange am Telefon klingelt, nimmt es den Anruf zum Wählen an
    # (der wartende Anruf klingelt als zweiter weiter). Im Gespräch wählt Praxisherz gar nicht erst (Anrufe::waehlenVon).
    an = x.get('direkt', True) is not False
    direkt = (f'\n    <intercom_enabled perm="">{"on" if an else "off"}</intercom_enabled>'
              f'\n    <answer_after_policy perm="">{"always" if an else "off"}</answer_after_policy>')
    art = WEITERVERBINDEN.get(weiterverbinden, WEITERVERBINDEN[WEITERVERBINDEN_VORGABE])
    direkt += (f'\n    <transfer_dialing_on_transfer perm="">{art}</transfer_dialing_on_transfer>'
               f'\n    <quick_transfer perm="">{art}</quick_transfer>')
    # Verschlüsselt (Port 5063): Anmeldung über TLS, Sprache nur mit SRTP. Namen der Einstellungen nach der Beschreibung des Herstellers,
    # nicht an einem Gerät geprüft.
    # Codecs der Identität 1 (Telefon: Identity 1 → RTP → Codec): nur alaw/ulaw wie an der Anlage, G.722 nie (Meldung des Nutzers 23.12.2026).
    direkt += f'\n    <codec_priority_list idx="1" perm="R">{SNOM_CODECS}</codec_priority_list>'
    # Telefonbuch vom Server: Taste „Verzeichnis“ öffnet die Suche des Einrichtungsdienstes (XML-Minibrowser), nichts liegt auf dem Gerät.
    # Schreibweise „url …“ nach der Beschreibung des Herstellers, nicht an einem Gerät geprüft.
    if schluessel and telefonbuch in TELEFONBUCH and telefonbuch != 'aus':
        direkt += f'\n    <dkey_directory perm="">url http://{{{{IP}}}}:{PROV_PORT}/{schluessel}/telefonbuch.xml</dkey_directory>'
    direkt += (f'\n    <user_srtp idx="1" perm="R">{"on" if tls else "off"}</user_srtp>'
               f'\n    <user_savp idx="1" perm="R">{"mandatory" if tls else "off"}</user_savp>')
    zeilen = ''
    for i, t in enumerate(tasten or []):
        telefon = t['art'] == 'blf'   # Lampe einer Nebenstelle: Druck beim Klingeln holt den Anruf heran (Vorwahl HOLEN_CODE + Nummer)
        if t['art'] == 'leer' or (t['art'] == 'warteschlange' and not x.get('warteschlange')):
            continue
        if t['art'] in ('warteschlange', 'ruhe', 'umleitung'):
            t = {**t, 'art': 'blf', 'ziel': {'warteschlange': WS_CODE, 'ruhe': RUHE_CODE, 'umleitung': UML_CODE}[t['art']] + x['nummer']}
        elif t['art'] == 'holen':
            t = {**t, 'art': 'kurzwahl', 'ziel': HOLEN_CODE}
        elif t['art'] == 'parken':
            t = {**t, 'art': 'blf'}
        # Schreibweise wie bei MikoPBX/3CX: <sip:…;user=phone>|Vorwahl fürs Heranholen
        wert = (f'blf <sip:{t["ziel"]}@{{{{HOST}}}}{port};user=phone>' + (f'|{HOLEN_CODE}' if telefon else '')) if t['art'] == 'blf' else f'speed {t["ziel"]}'
        zeilen += f'\n    <fkey idx="{i}" context="active" label={quoteattr(t["name"])} perm="">{escape(wert)}</fkey>'
    block = f'\n  <functionKeys e="2">{zeilen}\n  </functionKeys>' if zeilen else ''
    firmware = update = ''
    modell = x.get('modell') or ''
    if modell and schluessel and (firmware_ordner() / f'{modell}.bin').is_file():
        # Über einen Link von snom.com geladen: das Telefon holt sie dort per https (neuere Snom-Firmware lehnt Updates über http teils ab);
        # sonst (hochgeladen) vom Einrichtungsdienst.
        try:
            meta = json.loads((firmware_ordner() / f'{modell}.json').read_text(encoding='utf-8'))
            quelle, name = str(meta.get('url') or ''), str(meta.get('name') or '')
        except (OSError, ValueError, AttributeError):
            quelle = name = ''
        # Snom erkennt ein Update am Dateinamen in der Adresse (snomD785-10.1.241.12-SIP-r.bin) und lädt dieselbe Adresse kein zweites Mal.
        # Mit der festen Adresse „…/D785.bin“ startete das Telefon nur neu (Meldung des Nutzers 20.12.2026). Deshalb der Originalname.
        name = next((n for n in (name, quelle.rsplit('/', 1)[-1]) if re.fullmatch(r'snom[A-Za-z0-9]{2,12}-[0-9][0-9.]{2,30}-SIP-r\.bin', n)), '')
        lokal = f'http://{{{{HOST}}}}:{PROV_PORT}/{schluessel}/firmware/{modell}' + (f'/{name}' if name else '.bin')
        # Vorgabe: zentral vom Praxisherz-Server (Wunsch des Nutzers 20.12.2026); „direkt bei Snom“ nur auf Wunsch und nur für geladene Links
        adresse = quelle if firmware_direkt and re.fullmatch(r'https://([a-z0-9-]+\.)*snom\.com/[A-Za-z0-9._/%+-]{1,300}\.bin', quelle) else lokal
        firmware = f'\n  <firmware-settings e="2">\n    <firmware perm="">{escape(adresse)}</firmware>\n  </firmware-settings>'
        # Wie 3CX: zusätzlich eine eigene Firmware-Datei je Modell, auf die firmware_status zeigt – manche Snom-Firmware beachtet den Block
        # in der Einstellungsdatei nicht (Hinweis des Nutzers 20.12.2026: Telefon richtet sich neu ein, aktualisiert aber nicht).
        update = ('\n    <update_policy perm="">auto_update</update_policy>'
                  f'\n    <firmware_status perm="">http://{{{{HOST}}}}:{PROV_PORT}/{schluessel}/firmware/{modell}.xml</firmware_status>')
    if nur_firmware:
        return firmware
    # Abruf festlegen (Meldung des Nutzers 20.12.2026: Web-Passwort kam nur bei einem Teil der Telefone an): Adresse dieses Dienstes fest ins
    # Telefon schreiben – mit der IP-Adresse des Servers ({{IP}} setzt lib/prov-dienst ein; Wunsch des Nutzers: nicht der Name) –, PnP aus
    # (kein anderes Gerät im Netz verteilt Einstellungen) und einmal am Tag von selbst neu abrufen. {mac} ersetzt das Telefon.
    abruf = (f'\n    <setting_server perm="R">http://{{{{IP}}}}:{PROV_PORT}/{schluessel}/{{mac}}.xml</setting_server>'
             f'\n    <pnp_config perm="R">off</pnp_config>\n    <settings_refresh_timer perm="R">{ABRUF_SEKUNDEN}</settings_refresh_timer>') if schluessel else ''
    # Snom: Die Firmware-Adresse darf nicht in der Einstellungsdatei stehen, nur firmware_status (Zeiger auf die eigene Firmware-Datei).
    # Mit beidem fragte das Telefon die Firmware gar nicht an (Protokoll des Nutzers 20.12.2026).
    # Stelle des Zertifikats der Anlage (tls_zertifikat): ohne sie lehnt das Telefon die verschlüsselte Anmeldung ab („Unbekannte Zertifikate“).
    stelle = (f'\n  <certificates>\n    <certificate url="http://{{{{IP}}}}:{PROV_PORT}/{schluessel}/anlage-ca.der"/>\n  </certificates>'
              if tls and schluessel else '')
    return SNOM_VORLAGE.format(thema=thema if thema in THEMEN else THEMA_VORGABE, stelle=stelle,
                               name=escape(x['name']), nummer=escape(x['nummer']), passwort=escape(x['passwort']), tasten=block, firmware='',
                               update=update, host_port=host_port, outbound=outbound, zeit=zeit, admin=admin, klingel=klingel, direkt=direkt, abruf=abruf)


def modell_erkannt(mac: str) -> str:
    """Modell, das das Telefon beim letzten Abruf seiner Einstellungen genannt hat (lib/prov-dienst, <Daten>/prov-stand/<mac>.json); sonst ''."""
    try:
        m = str(json.loads((DATA / 'prov-stand' / f'{mac}.json').read_text(encoding='utf-8')).get('modell') or '')
    except (OSError, ValueError, AttributeError):
        return ''
    return m if MODELL.match(m) else ''


def firmware_datei(text: str) -> str:
    """Eigene Firmware-Datei eines Modells (Ziel von firmware_status) aus dem Firmware-Block einer Einstellungsdatei."""
    m = re.search(r'<firmware-settings e="2">.*?</firmware-settings>', text, flags=re.S)
    if not m:
        return ''
    # Form aus der Snom-Anleitung „Firmware Update XML Settings“: <firmware-settings> als oberstes Element.
    return '<?xml version="1.0" encoding="utf-8"?>\n' + m.group(0).replace(' e="2"', '').replace('\n  ', '\n') + '\n'


def provisionierung_schreiben(c: dict) -> list[str]:
    """Einstellungsdateien je Telefon mit eingetragener MAC-Adresse nach <Daten>/prov/<Schlüssel>/<mac>.xml; alles andere dort verschwindet."""
    root = DATA / 'prov'
    pv = c['provisionierung']
    wanted: dict[Path, str] = {}
    if pv['aktiv']:
        for x in c['nebenstellen']:
            if x['mac']:
                if not x['modell']:   # ohne Auswahl: das erkannte Modell (für die Firmware) – aus dem Abruf, sonst aus der Anmeldung
                    x = {**x, 'modell': modell_erkannt(x['mac']) or str(kontakt_details().get(x['nummer'], {}).get('modell') or '')}
                text = snom_datei(x, c['tasten'] if x['tasten'] is None else x['tasten'], pv['schluessel'], pv['zeitserver'], c['klingelton'],
                                  pv['firmware_direkt'], weiterverbinden=pv['weiterverbinden'], thema=pv['thema'], telefonbuch=pv['telefonbuch'])
                wanted[root / pv['schluessel'] / f'{x["mac"]}.xml'] = text
                fw = firmware_datei(snom_datei(x, None, pv['schluessel'], firmware_direkt=pv['firmware_direkt'], nur_firmware=True))
                if x['modell'] and fw:
                    wanted[root / pv['schluessel'] / f'fw-{x["modell"]}.xml'] = fw
        # Für die Suche im Telefonbuch (lib/prov-dienst): Art und die Telefone der Praxis (ohne Rechner und Passwörter)
        if wanted and pv['telefonbuch'] != 'aus':
            intern = [[x['nummer'], x['name']] for x in c['nebenstellen'] if not x.get('pc')]
            wanted[root / pv['schluessel'] / 'telefonbuch.json'] = json.dumps({'art': pv['telefonbuch'], 'intern': intern}, ensure_ascii=False) + '\n'
    written = []
    if root.is_dir():
        for folder in root.iterdir():
            if folder.is_dir() and not folder.is_symlink():
                for f in folder.iterdir():
                    if f not in wanted:
                        f.unlink(missing_ok=True)
                if folder.name != pv['schluessel'] or not pv['aktiv']:
                    shutil.rmtree(folder, ignore_errors=True)
    for path, text in wanted.items():
        path.parent.mkdir(mode=0o700, parents=True, exist_ok=True)
        if write(path, text, 0o600):
            written.append(path.name)
    return written


def anwenden(cfg: dict) -> dict:
    c = check(cfg)
    if any(x['pc'] for x in c['nebenstellen']):
        write(DATA / PC_MARKE, '1\n', 0o600)
    else:
        (DATA / PC_MARKE).unlink(missing_ok=True)
    write(DATA / 'privat-anzeige.json', json.dumps({'art': c['provisionierung']['privat']}) + '\n', 0o600)
    grund = grundgeruest()
    if any(x.get('port') == PHONE_PORT_TLS for x in c['nebenstellen']):
        tls_zertifikat()
    files = render(c)
    if c['kienzlefon']['aktiv']:
        files = kienzlefon_anwenden({**files, **{n: t for n, t in base_files().items() if n in ('features.conf', 'musiconhold.conf')}}, c)
    else:
        files[CONTROL_CONF] = '; Rufgruppen sind ausgeschaltet.\n'
        CONTROL_AMI.unlink(missing_ok=True)
    files = rot_anklopfen(klingeln_anwenden(files, c))
    sonder = rot_dial = ''
    if c['kienzlefon']['aktiv']:
        from kienzlefon.config import load_config
        kc = load_config(KZF_CONFIG)
        sonder, rot_dial = kc.special_queue.name, (f'Dial(PJSIP/{kc.ivr.red_extension},{kc.ivr.red_ring_seconds}' if kc.ivr.red_enabled else '')
    files = _rueckruf().anwenden(klingelton_anwenden(files, c, sonder, rot_dial), c, KZF_DATA, PROGRAM / 'lib' / 'rueckruf.agi', DATA,
                                 national(c['telefon'].get('kennung_aus') or c['telefon'].get('nummer_ein') or ''))
    import kzf_terminanruf
    files = kzf_terminanruf.anwenden(files, c, PROGRAM / 'lib' / 'terminanruf.agi', DATA)
    files = geraete_anwenden(rechner_anwenden(plus_doppelt_entfernen(zielname_anwenden(pfade_ersetzen(files))), c), c)
    if c['kienzlefon']['aktiv']:
        rufstufen_nullen(c)
        KZF_DATA.mkdir(mode=0o700, parents=True, exist_ok=True)
        write(KZF_DATA / 'einfach.json', json.dumps(c['kienzlefon']['einfach'], ensure_ascii=False, indent=1) + '\n', 0o640)
        write(KZF_DATA / 'akut.json', json.dumps(c['kienzlefon']['akut'], ensure_ascii=False, indent=1) + '\n', 0o640)
        write(KZF_DATA / 'rueckruf.json', json.dumps(c['warteschlange']['rueckruf'], ensure_ascii=False, indent=1) + '\n', 0o640)
    old = ''
    for name in ('pjsip.conf', 'pjsip-kfx-telefonie.conf'):
        try:
            old += (ETC / name).read_text(encoding='utf-8')
        except OSError:
            pass
    changed = [name for name, text in files.items() if write(ETC / name, text)]
    provisionierung_schreiben(c)
    if c['praxis'] or not (DATA / 'praxis.txt').exists():
        write(DATA / 'praxis.txt', (c['praxis'] or 'Praxis') + '\n', 0o600)
    write(DATA / 'fax.json', json.dumps({'aktiv': bool(c['fax'].get('leitung')), 'nummer': c['fax'].get('nummer', ''),
                                         'kennung': c['fax'].get('kennung', '')}) + '\n', 0o600)
    result = {'ok': True, 'geaendert': changed, 'neustart': False, 'laeuft': running()}
    if result['laeuft']:       # ohne Neustart: laufende Gespräche bleiben
        if 'rtp.conf' in grund:
            rx('module reload res_rtp_asterisk.so')
        if 'http.conf' in grund:
            rx('module reload http')
        if 'logger.conf' in grund:
            rx('logger reload')
        if 'manager.conf' in grund:
            rx('manager reload')
        if 'modules.conf' in grund:
            module_nachladen()
    if result['laeuft'] and changed:
        dyndns_neu = 'dnsmgr.conf' in changed and 'enable=yes' in files['dnsmgr.conf']
        if dyndns_neu or transports(old) != transports(files['pjsip.conf'] + files.get('pjsip-kfx-telefonie.conf', '')):
            # Wie Kienzlefax: Transportänderung braucht einen Neustart; erst wenn kein Gespräch mehr läuft.
            rx('core restart when convenient')
            result['neustart'] = True
        else:
            if any(n.startswith('pjsip') for n in changed):
                rx('module reload res_pjsip.so')
            if 'pjsip_notify.conf' in changed:      # eigene Datei, eigenes Modul: sonst kennt die laufende Anlage neue Abschnitte nicht
                rx('module reload res_pjsip_notify.so')
            if any(n.startswith('extensions') for n in changed):
                rx('dialplan reload')
            if any(n.startswith('queue') for n in changed):
                rx('module reload app_queue.so')
            if any(n.startswith('manager') for n in changed):
                rx('manager reload')
            if any(n.startswith(('features', 'musiconhold')) for n in changed):
                rx('module reload features')
                rx('moh reload')
            rx('pjsip send register *all')
    return result


def parse_registrations(text: str) -> dict[str, str]:
    out = {}
    for line in text.splitlines():
        parts = line.split()
        if len(parts) >= 3 and parts[0].startswith('kfx-leitung-') and '-registration/' in parts[0]:
            lid = parts[0].split('-registration/')[0].removeprefix('kfx-leitung-')
            out[lid] = parts[2]
    return out


ANMELDE_ZEILE = re.compile(r"(?:(No) response received|'(\d{3})'(?: fatal)?(?: response)? received|(403) Forbidden fatal response received)"
                           r"[^\n]*? on registration attempt to '([^'\n]+)'")


def anmelde_gruende(leitungen) -> dict[str, str]:
    """Warum die Anmeldung einer Leitung zuletzt scheiterte: „still“ (keine Antwort, meist kein Internet) oder die Antwort des Anbieters („403“). Aus dem
    Ende des Protokolls der Anlage; ohne Eintrag fehlt die Leitung."""
    leitungen = set(leitungen)
    if not leitungen:
        return {}
    try:
        conf = (ETC / 'pjsip.conf').read_text(encoding='utf-8')
        with open(AST / 'log' / 'messages.log', 'rb') as f:
            f.seek(max(0, os.fstat(f.fileno()).st_size - 65536))
            text = f.read().decode('utf-8', 'replace')
    except OSError:
        return {}
    letzte = {m.group(4): 'still' if m.group(1) else m.group(2) or m.group(3) for m in ANMELDE_ZEILE.finditer(text)}
    out = {}
    for m in re.finditer(r'^\[kfx-leitung-([a-z0-9]{1,12})-registration\]\n(?:(?!\[).*\n)*?client_uri=(.+)$', conf, flags=re.M):
        if m.group(1) in leitungen and m.group(2) in letzte:
            out[m.group(1)] = letzte[m.group(2)]
    return out


def leitung_verbinden(job: dict) -> dict:
    """Eine Leitung neu beim Anbieter anmelden (Knopf „Neu verbinden“). Hängt die verschlüsselte Verbindung (TLS), etwa nach neuer Internetadresse, sendet
    Asterisk weiter über die tote Verbindung; dann startet die Anlage neu, sobald kein Gespräch mehr läuft. „automatisch“: nur dieser zweite Schritt
    (Minutendienst, Stoerung::nachhelfen), denn neu anmelden versucht Asterisk von selbst."""
    lid = str(job.get('id') or '')
    try:
        conf = (ETC / 'pjsip.conf').read_text(encoding='utf-8')
    except OSError:
        conf = ''
    m = re.search(rf'^\[kfx-leitung-{lid}-registration\]\ntype=registration\ntransport=(\S+)', conf, flags=re.M) if ID.match(lid) else None
    if not m:
        raise Fehler('Leitung unbekannt.')
    code, reg = rx('pjsip show registrations')
    if code != 0:
        raise Fehler('Die Telefonanlage läuft nicht.')
    if not job.get('automatisch'):
        rx(f'pjsip send register kfx-leitung-{lid}-registration')
        beginn = time.monotonic()
        while time.monotonic() - beginn < VERBINDEN_WARTEN:
            time.sleep(1)
            _, reg = rx('pjsip show registrations')
            if parse_registrations(reg).get(lid) == 'Registered':
                break
    da = parse_registrations(reg).get(lid) == 'Registered'
    grund = '' if da else anmelde_gruende([lid]).get(lid, '')
    neustart = not da and grund in ('', 'still') and m.group(1) == 'transport-1und1-tls' and (not job.get('automatisch') or (grund == 'still' and not kanaele()))
    if neustart:
        rx('core restart when convenient')
    return {'ok': True, 'angemeldet': da, 'grund': grund, 'neustart': neustart}


KONTAKT_UA = re.compile(r'snom([A-Z]?[0-9]{3,4}[A-Za-z]{0,3})[/ -](?:SIP )?([0-9]{1,3}(?:\.[0-9]{1,4}){1,4})')


def kontakt_details() -> dict[str, dict]:
    """Je angemeldetem Telefon, was es bei der Anmeldung selbst nennt: Kennung (Modell, Firmware) und seine eigene Adresse (Via) – die kann hinter
    einem VPN-Router eine andere sein als die, von der die Anmeldung kommt. Eine Minute zwischengespeichert (ein Aufruf der Anlage je Telefon)."""
    cache = DATA / 'telefon-details.json'
    try:
        if time.time() - cache.stat().st_mtime < 60:
            return json.loads(cache.read_text(encoding='utf-8'))
    except (OSError, ValueError):
        pass
    out: dict[str, dict] = {}
    if running():
        _, con = rx('pjsip show contacts')
        for m in re.finditer(r'Contact:\s+(([0-9]{2,8})/sips?:[A-Za-z0-9@.:;=_\[\]-]{3,200})\s', con):
            if not NEBENSTELLE.match(m.group(2)) or m.group(2) in out:
                continue
            _, text = rx(f'pjsip show contact {m.group(1)}')
            ua = re.search(r'^\s*user_agent\s*:\s*(.{0,120})$', text, flags=re.M)
            via = re.search(r'^\s*via_addr\s*:\s*([0-9a-fA-F.:]{3,45})\s*$', text, flags=re.M)
            k = KONTAKT_UA.search(ua.group(1) if ua else '')
            out[m.group(2)] = {'modell': k.group(1).upper() if k else '', 'firmware': k.group(2) if k else '', 'eigene': via.group(1) if via else ''}
        try:
            write(cache, json.dumps(out) + '\n', 0o600)
        except OSError:
            pass
    return out


def parse_contact_addresses(text: str) -> dict[str, str]:
    """Adresse (IP:Port), unter der ein Telefon angemeldet ist, aus „pjsip show contacts“ (für die Telefonliste)."""
    out = {}
    for m in re.finditer(r'Contact:\s+([0-9]{2,8})/sips?:[^@\s]*@\[?([0-9a-fA-F.:]+?)\]?(?::([0-9]{1,5}))?[;>\s]', text):
        if NEBENSTELLE.match(m.group(1)):
            out[m.group(1)] = m.group(2) + (':' + m.group(3) if m.group(3) else '')
    return out


def parse_contacts(text: str) -> dict[str, str]:
    out = {}
    for line in text.splitlines():
        parts = line.split()
        if len(parts) >= 4 and parts[0] == 'Contact:' and '/' in parts[1]:
            aor = parts[1].split('/')[0]
            if NEBENSTELLE.match(aor):
                out[aor] = parts[3]
    return out


KANAL = re.compile(r'^[A-Za-z0-9_]{1,20}/[A-Za-z0-9_.@:;,+=~-]{1,120}$')


def kanaele() -> list[dict]:
    """Offene Kanäle der Anlage (für die Seite „Telefonanlage“): Name, Kontext, Zustand, Dauer in Sekunden. Ohne Rufnummern."""
    if not running():
        return []
    _, out = rx('core show channels concise')
    liste = []
    for zeile in out.splitlines():
        f = zeile.split('!')
        if len(f) < 12 or not KANAL.match(f[0]):
            continue
        try:
            dauer = int(f[11])
        except ValueError:
            dauer = 0
        liste.append({'kanal': f[0], 'kontext': f[1][:60], 'zustand': f[4][:20], 'dauer': dauer})
    return liste


def telefone_neu(job: dict) -> dict:
    """Telefone neu einrichten lassen (Knopf, nur Admins): angemeldete Telefone ohne laufendes Gespräch bekommen „check-sync“,
    holen die Einstellungsdatei neu und starten neu – mit 'neustart': False laden sie nur neu (ohne Neustart).
    job: {'nummern': ['201', …], 'neustart': True} (die Seite kennt die Telefone der Praxis)."""
    if not running():
        raise Fehler('Die Telefonanlage läuft nicht.')
    ziele = job.get('nummern')
    if not isinstance(ziele, list) or not 1 <= len(ziele) <= 100 or not all(isinstance(n, str) and NEBENSTELLE.match(n) for n in ziele):
        raise Fehler('Telefon unbekannt.')
    belegt = {k['kanal'].split('/', 1)[1].rsplit('-', 1)[0] for k in kanaele() if k['kanal'].startswith('PJSIP/')}
    _, kontakte = rx('pjsip show contacts')
    angemeldet = set(re.findall(r'Contact:\s+([0-9]{2,8})/sip:\S+\s+\S+\s+(?:Avail|NonQual)', kontakte))
    ergebnis = {'ok': True, 'neu': [], 'gespraech': [], 'abgemeldet': []}
    for n in ziele:
        if n in belegt:
            ergebnis['gespraech'].append(n)
        elif n not in angemeldet:
            ergebnis['abgemeldet'].append(n)
        else:
            code, _ = rx(f'pjsip send notify {"snom-laden" if job.get("neustart") is False else "snom-neu"} endpoint {n}')
            (ergebnis['neu'] if code == 0 else ergebnis['abgemeldet']).append(n)
    return ergebnis


def kanaele_beenden() -> dict:
    """Alle offenen Kanäle auflegen (Knopf „Offene Gespräche beenden“, nur Admins): räumt Kanäle auf, deren Ende nicht ankam."""
    if not running():
        raise Fehler('Die Telefonanlage läuft nicht.')
    n = 0
    for k in kanaele():
        code, _ = rx(f'channel request hangup {k["kanal"]}')
        n += code == 0
    return {'ok': True, 'beendet': n}


def status() -> dict:
    from concurrent.futures import ThreadPoolExecutor   # nur hier gebraucht, sonst startet das Programm unnötig langsamer
    # Die erste Abfrage zeigt zugleich, ob die Anlage läuft (kein eigener Aufruf dafür: die Seiten fragen den Zustand oft ab).
    code, reg = rx('pjsip show registrations')
    if code != 0:
        return {'laeuft': False}
    # Die übrigen drei gleichzeitig: Die Seiten warten auf diese Auskunft, und jede startet einen eigenen Prozess.
    with ThreadPoolExecutor(3) as gleichzeitig:
        (_, con), (_, chans), (_, queue) = gleichzeitig.map(rx, ('pjsip show contacts', 'core show channels count', 'queue show praxis'))
    m = re.search(r'(\d+) active call', chans)
    q = re.search(r'has (\d+) calls?', queue)
    leitungen = parse_registrations(reg)
    return {'laeuft': True, 'leitungen': leitungen,
            'gruende': anmelde_gruende(k for k, v in leitungen.items() if v != 'Registered'), 'telefone': parse_contacts(con), 'adressen': parse_contact_addresses(con),
            'gespraeche': int(m.group(1)) if m else 0, 'wartend': int(q.group(1)) if q else 0, 'abgelehnt': anmeldung_gruende()}


# Abgelehnte Anmeldungen (Wunsch des Nutzers 21.12.2026: „wo sehe ich, warum die Anmeldung scheitert?“). Asterisk meldet sie als
# Sicherheitsereignis (logger.conf: anmeldung.log => security); je Nebenstelle zählt das letzte Ereignis der letzten 24 Stunden.
ANMELDUNG_GRUND = {'ChallengeResponseFailed': 'Passwort falsch', 'InvalidPassword': 'Passwort falsch', 'InvalidAccountID': 'Nebenstelle unbekannt',
                   'FailedACL': 'Netz nicht erlaubt (Netz der Telefone)', 'RequestNotAllowed': 'Netz nicht erlaubt (Netz der Telefone)',
                   'SuccessfulAuth': ''}
ANMELDUNG_ZEILE = re.compile(r'^\[(?P<zeit>\d{4}-\d\d-\d\d \d\d:\d\d:\d\d)\][^\n]*SecurityEvent="(?P<art>[A-Za-z]+)"[^\n]*?AccountID="(?P<konto>[0-9]{2,8})"'
                             r'[^\n]*?RemoteAddress="IPV[46]/(?:UDP|TCP|TLS)/(?P<adresse>[0-9A-Fa-f:.]{3,45})/', re.M)


def anmeldung_dateien() -> list[Path]:
    """Alle Teile des Protokolls, ältester zuerst (im Arbeitsspeicher; ging das nicht, bei den übrigen Protokollen)."""
    teile = []
    for ordner in {fluechtig(), AST / 'log'} - {None}:
        for p in ordner.glob('anmeldung.log*'):
            try:
                if p.is_file() and not p.is_symlink():
                    teile.append((p.stat().st_mtime, p.name == 'anmeldung.log', p))
            except OSError:
                pass
    return [t[-1] for t in sorted(teile)]


def anmeldung_begrenzen(now: float | None = None) -> None:
    """Obergrenze des Protokolls: Wird die laufende Datei zu groß, kommt ihr neuester Teil daneben und sie beginnt von vorn (Asterisk hängt nur an);
    von den früheren Teilen bleiben die neuesten, zusammen höchstens ANMELDUNG_MAX."""
    dateien = anmeldung_dateien()
    voll = False
    for p in [p for p in dateien if p.name == 'anmeldung.log' and p.stat().st_size > ANMELDUNG_TEIL]:
        voll = True
        ziel = p.with_name(f'anmeldung.log.{time.time_ns() if now is None else int(now * 1e9)}')
        try:
            with open(p, 'rb') as f:
                f.seek(-ANMELDUNG_TEIL, 2)
                rest = f.read(ANMELDUNG_TEIL).partition(b'\n')[2]
            with open(os.open(ziel, os.O_WRONLY | os.O_CREAT | os.O_EXCL | os.O_NOFOLLOW, 0o600), 'wb') as f:
                f.write(rest)
        except OSError:                       # kein Platz: Die Grenze gilt trotzdem, dann fehlt dieser Teil
            ziel.unlink(missing_ok=True)
        os.truncate(p, 0)
    summe = ANMELDUNG_MAX // 2                # für die laufende Datei
    for p in reversed(anmeldung_dateien() if voll else dateien):
        if p.name != 'anmeldung.log':
            summe += p.stat().st_size
            if summe > ANMELDUNG_MAX:
                p.unlink(missing_ok=True)


def anmeldung_gruende(now: float | None = None, dateien: list[Path] | None = None) -> dict:
    """Letzter Grund je Nebenstelle: {nummer: {zeit, grund, adresse}}; eine spätere erfolgreiche Anmeldung löscht ihn. Gelesen werden die letzten
    256 KB, ohne die Zugriffe der eigenen Dienste (AMI), die sonst die Telefone verdrängen."""
    now = time.time() if now is None else now
    zeilen: list[bytes] = []
    for pfad in anmeldung_dateien() if dateien is None else dateien:
        try:
            with open(pfad, 'rb') as f:
                f.seek(max(0, f.seek(0, 2) - ANMELDUNG_MAX))
                zeilen += [z for z in f if b'Service="AMI"' not in z]
        except OSError:
            pass
    text = b''.join(zeilen)[-262144:].decode('utf-8', 'replace')
    aus: dict = {}
    for m in ANMELDUNG_ZEILE.finditer(text):
        if m['art'] not in ANMELDUNG_GRUND:
            continue
        try:
            zeit = datetime.datetime.strptime(m['zeit'], '%Y-%m-%d %H:%M:%S').timestamp()
        except ValueError:
            continue
        if zeit < now - 86400:
            continue
        if not ANMELDUNG_GRUND[m['art']]:
            aus.pop(m['konto'], None)
        else:
            aus[m['konto']] = {'zeit': int(zeit), 'grund': ANMELDUNG_GRUND[m['art']], 'adresse': m['adresse']}
    return aus


def loeschfristen():
    """Löschfristen des Moduls (fristen.json, Werte unter Einrichtung → Übersichten), jedes Mal frisch gelesen. grenze() = None heißt: nichts löschen."""
    if str(Path(__file__).resolve().parent) not in sys.path:
        sys.path.insert(0, str(Path(__file__).resolve().parent))
    import fristen
    return fristen.fuer('telefon', Path(__file__).resolve().parents[1] / 'fristen.json')


def protokoll_kuerzen(pfad: Path, grenze: float, hoechstens: int = WAHLPROTOKOLL_ZEILEN) -> int:
    """Zeilenprotokoll von Kienzlefon (JSON je Zeile mit „zeit“) kürzen: Zeilen vor „grenze“ und Zeilen ohne lesbare Zeit
    streichen, höchstens die neuesten „hoechstens“ Zeilen behalten. Ersetzt die Datei in einem Schritt (Rechte bleiben); hängt Kienzlefon
    genau währenddessen eine Zeile an, bleibt die Datei bis zum nächsten Lauf unverändert. Liefert die Zahl der gestrichenen Zeilen."""
    try:
        if pfad.is_symlink() or not pfad.is_file():
            return 0
        vorher = pfad.stat()
        zeilen = pfad.read_bytes().splitlines(keepends=True)
    except OSError:
        return 0
    behalten = []
    for z in zeilen:
        try:
            zeit = datetime.datetime.fromisoformat(str(json.loads(z).get('zeit', '')))
            if zeit.tzinfo is None:
                zeit = zeit.astimezone()
            if zeit.timestamp() >= grenze:
                behalten.append(z if z.endswith(b'\n') else z + b'\n')
        except (ValueError, AttributeError, OverflowError):
            pass
    behalten = behalten[-hoechstens:] if hoechstens > 0 else []
    weg = len(zeilen) - len(behalten)
    if weg <= 0:
        return 0
    tmp = pfad.with_name(f'.{pfad.name}.neu.{os.getpid()}')
    try:
        fd = os.open(tmp, os.O_WRONLY | os.O_CREAT | os.O_TRUNC, 0o600)
        try:
            os.write(fd, b''.join(behalten))
            os.fchmod(fd, vorher.st_mode & 0o777)
            os.fsync(fd)
        finally:
            os.close(fd)
        if pfad.stat().st_size != vorher.st_size:      # inzwischen angehängt: nichts verlieren, nächster Lauf kürzt
            tmp.unlink()
            return 0
        os.replace(tmp, pfad)
    except OSError:
        try:
            tmp.unlink()
        except OSError:
            pass
        return 0
    return weg


def _offen(vorgang: str) -> bool:
    """Liegt zu diesem Anruf ein offenes Anliegen (auch übernommen oder beim Arzt) oder ein Text, der noch keines ist? Dann bleibt seine Aufnahme."""
    o = KZF_DATA / 'vorgaenge'
    return any((o / d / f'{vorgang}.json.enc').is_file() for d in ('', 'text'))


def _auf_der_liste(ordner: Path) -> set[str]:
    """Abgeschlossene Anliegen, deren Punkt „Für den nächsten Kontakt“ in der Basis noch offen steht: Sie bleiben, bis der Browser ihn weggenommen hat."""
    out = set()
    for p in ordner.glob('*.stand.json') if ordner.is_dir() else []:
        try:
            if json.loads(p.read_text(encoding='utf-8'))['liste']['stand'] == 'offen':
                out.add(p.name.split('.')[0])
        except (OSError, ValueError, KeyError, TypeError):
            pass
    return out


def pflege(now: float | None = None) -> int:
    """Protokolle älter als 7 Tage (Anmeldungen: ANMELDUNG_TAGE) und liegengebliebene Empfangsdateien löschen; Anliegen, Aufnahmen und
    Wahlprotokolle nach den Löschfristen der Basis. Sind die gerade nicht lesbar oder ruhen sie, bleibt alles, was sich einstellen lässt."""
    now = now or time.time()
    removed = 0
    frist = loeschfristen()
    # Datensparsamkeit: Kienzlefon schreibt jede Wahl (Anrufer, gewählte Nummer) und jede Bedienung der Ansagen per Telefon in ein
    # Zeilenprotokoll, das sonst unbegrenzt wüchse.
    wahl = frist.grenze('wahlprotokoll', jetzt=now)
    zeilen = WAHLPROTOKOLL_ZEILEN * -(-(frist.wert('wahlprotokoll', jetzt=now) or 30) // 30)
    for name in ('telefonie-audit.jsonl', 'ansagen-ivr-audit.jsonl') if wahl is not None else ():
        removed += protokoll_kuerzen(KZF_DATA / name, wahl, zeilen)
    # Datensparsamkeit: fertig verarbeitete Anrufe im Spool von Kienzlefon (Klartext der Anliegen)
    # nach 2 Tagen, fehlgeschlagene nach 7 Tagen.
    # Spool von Kienzlefon: Tonaufnahmen (zum Anhören auf der Seite „Vorgänge“) nach der Frist „ton“; die Klartext-Abschrift
    # (call.json, steht verschlüsselt im Vorgang) fertig verarbeiteter Anrufe schon nach 2 Tagen. Alter aus der Vorgangs-ID (Anrufzeit).
    # Nie vor der Bearbeitung: Solange das Anliegen offen ist, bleibt die Aufnahme. Was noch auf die Umwandlung wartet (queue, processing),
    # wird nur gelöscht, wenn es schon als Anliegen da war (Marke „angezeigt“) und dieses nicht mehr offen ist.
    ton = frist.grenze('ton', jetzt=now)
    for folder in (KZF_DATA / 'spool' / s for s in ('ready', 'error', 'queue', 'processing')):
        for p in folder.glob('*') if folder.is_dir() else []:
            try:
                if not p.is_dir() or p.is_symlink():
                    continue
                m = re.match(r'^(\d{8}_\d{6})_', p.name)
                beginn = time.mktime(time.strptime(m.group(1), '%Y%m%d_%H%M%S')) if m else p.stat().st_mtime
                wartet = folder.name in ('queue', 'processing')
                if ton is not None and beginn < ton:
                    if _offen(p.name) or (wartet and not (p / 'angezeigt').is_file()):
                        continue
                    shutil.rmtree(p)
                    removed += 1
                elif folder.name == 'ready' and beginn < now - 2 * 86400:
                    for f in p.iterdir():
                        if f.is_file() and not f.is_symlink() and f.name not in ('angezeigt', 'geloescht'):
                            f.unlink()
                            removed += 1
            except (OSError, ValueError):
                pass
    for folder, grenze in ((AST / 'log', now - LOG_KEEP_DAYS * 86400), (AST / 'spool' / 'fax-empfang', now - 2 * 86400),
                           (KZF_DATA / 'vorgaenge' / 'erledigt', frist.grenze('erledigt', jetzt=now)),
                           (KZF_DATA / 'vorgaenge' / 'papierkorb', frist.grenze('papierkorb', jetzt=now))):
        if grenze is None:
            continue
        bleibt = _auf_der_liste(folder) if folder.parent.name == 'vorgaenge' else set()
        for p in folder.glob('*') if folder.is_dir() else []:
            try:
                if p.is_file() and not p.is_symlink() and p.stat().st_mtime < (min(grenze, now - 30 * 86400) if p.name.split('.')[0] in bleibt else grenze):
                    p.unlink()
                    removed += 1
            except OSError:
                pass
    laeuft = running()
    # Ein früherer Teil endet mit dem täglichen Wechsel unten und reicht einen Tag zurück: Nach ANMELDUNG_TAGE ist seine älteste Zeile zu alt.
    for p in anmeldung_dateien():
        try:
            if (p.name != 'anmeldung.log' or not laeuft) and p.stat().st_mtime < now - (ANMELDUNG_TAGE - 1) * 86400 + 3600:
                p.unlink()
                removed += 1
        except OSError:
            pass
    if laeuft:
        rx('logger rotate')
    try:
        anmeldung_begrenzen()
    except OSError:
        pass
    # Einmal am Tag nach neuer Firmware der Telefone suchen lassen (nur Hinweis; Dienst praxisherz-telefon-ansagen, der darf ins Netz)
    try:
        cfg = json.loads((DATA / 'anlage.json').read_text(encoding='utf-8'))
        if (cfg.get('provisionierung') or {}).get('aktiv') is True and not (KZF_DATA / 'auftrag.json').exists():
            KZF_DATA.mkdir(mode=0o700, parents=True, exist_ok=True)
            write(KZF_DATA / 'auftrag.json', json.dumps({'aktion': 'firmware-pruefen'}) + '\n', 0o600)
    except (OSError, ValueError, AttributeError):
        pass
    return removed


# ---- Wartemusik (Johannes Plachetka oder eigene Datei) ----------------------------------------------------------------
WARTEMUSIK_MAX_SEKUNDEN = 1800


def wartemusik_bereit() -> bool:
    return all((MOH / f'wartemusik.{s}').is_file() for s in ('wav16', 'sln16', 'g722', 'alaw', 'ulaw'))


def wartemusik_stand() -> dict:
    try:
        info = json.loads((MOH / 'quelle.json').read_text(encoding='utf-8'))
    except (OSError, ValueError):
        info = {}
    return {'ok': True, 'bereit': wartemusik_bereit(), 'quelle': info.get('quelle', ''), 'dauer': info.get('dauer', 0)}


def _dauer(path: Path) -> float:
    try:
        r = subprocess.run(['ffprobe', '-v', 'error', '-show_entries', 'format=duration', '-of', 'csv=p=0', str(path)],
                           capture_output=True, text=True, timeout=30, check=False)
        return float(r.stdout.strip())
    except (OSError, ValueError, subprocess.SubprocessError):
        return 0.0


def wartemusik_einrichten(job: dict) -> dict:
    """Musik von Johannes Plachetka oder die hochgeladene Datei (kienzlefon/wartemusik-upload) mit hold_music.install_media aus
    Kienzlefon umwandeln (Lautheit -23 LUFS, alle Asterisk-Formate). Die hochgeladene Datei wird danach gelöscht."""
    quelle = job.get('quelle') if isinstance(job, dict) else None
    if quelle not in ('plachetka', 'eigene'):
        raise Fehler('Unbekannte Wartemusik.')
    source = PLACHETKA if quelle == 'plachetka' else KZF_DATA / 'wartemusik-upload'
    try:
        if not source.is_file() or source.is_symlink():
            raise Fehler('Die Datei fehlt. Bitte noch einmal hochladen.')
        dauer = _dauer(source)
        if not 3 <= dauer <= WARTEMUSIK_MAX_SEKUNDEN:
            raise Fehler('Die Datei ist keine lesbare Musikdatei oder kürzer als 3 Sekunden bzw. länger als 30 Minuten.')
        if str(KZF_SOURCE) not in sys.path:
            sys.path.insert(0, str(KZF_SOURCE))
        from kienzlefon.hold_music import HoldMusicError, install_media
        KZF_DATA.mkdir(mode=0o700, parents=True, exist_ok=True)
        try:
            install_media(source, MOH)
        except HoldMusicError as e:
            raise Fehler(f'Die Musik ließ sich nicht umwandeln: {str(e)[:200]}') from None
        write(MOH / 'quelle.json', json.dumps({'quelle': quelle, 'dauer': round(dauer)}) + '\n', 0o644)
    finally:
        if quelle == 'eigene':
            source.unlink(missing_ok=True)
    return wartemusik_stand()


def wartemusik_entfernen() -> dict:
    if MOH.is_dir():
        for f in MOH.iterdir():
            if f.is_file() or f.is_symlink():
                f.unlink()
        MOH.rmdir()
    return wartemusik_stand()


# ---- Rufgruppen Normal und ROT (Seite /telefon/rufgruppen) --------------------------------------------------------------
def _steuerung():
    """Kienzlefon mit dem Auftragsjournal des Moduls laden; liefert (Konfiguration, Prüfsumme von kienzlefon.toml)."""
    import hashlib
    if str(KZF_SOURCE) not in sys.path:
        sys.path.insert(0, str(KZF_SOURCE))
    _anpassen()
    from kienzlefon.config import load_config
    if not KZF_CONFIG.is_file():
        return None, None
    config = load_config(KZF_CONFIG)
    return config, hashlib.sha256(KZF_CONFIG.read_bytes()).hexdigest()


def rufgruppen_lesen() -> dict:
    """Standards je Telefon (aus kienzlefon.toml) und die zuletzt von Asterisk bestätigte Teilnahme (members-confirmed.json)."""
    config, stand = _steuerung()
    if config is None or not config.control_api.enabled:
        return {'ok': True, 'bereit': False}
    from kienzlefon.telephony_policy import managed_phones, policy_for
    policy = policy_for(config)
    try:
        bestaetigt = json.loads((CONTROL_DIR / 'members-confirmed.json').read_text(encoding='utf-8'))
        alter = time.time() - (CONTROL_DIR / 'members-confirmed.json').stat().st_mtime
    except (OSError, ValueError):
        bestaetigt, alter = {}, None
    live = bestaetigt.get('members') or {}
    grund = ''
    if bestaetigt:
        from kienzlefon.telephony_control import Journal
        try:
            journal = Journal(CONTROL_DIR)
            grund = steuerung_grund(config, journal, None)
            st = journal.load()
            if not grund and st and str(bestaetigt.get('revision', '')) != f"r1:{st['epoch']}:{st['revision']}":
                grund = 'Der Steuerungsdienst hat den letzten Stand der Anlage noch nicht bestätigt.'
        except (OSError, ValueError):
            grund = 'Der Stand des Steuerungsdienstes der Rufgruppen ist nicht lesbar.'
    telefone = []
    for nummer, name in sorted(managed_phones(config).items(), key=lambda x: int(x[0])):
        m = policy.members[nummer]
        telefone.append({'nummer': nummer, 'name': name, **{route: {
            'zugelassen': m[route].eligible, 'standard': m[route].default_member, 'stufe': m[route].penalty,
            'jetzt': nummer in (live.get(route) or [])} for route in ('normal', 'specialist')}})
    return {'ok': True, 'bereit': True, 'stand': stand, 'revision': str(bestaetigt.get('revision', '')), 'bestaetigt': bool(bestaetigt) and not grund,
            'grund': grund, 'alter': alter, 'telefone': telefone}


def rufstufen_nullen(c: dict) -> None:
    """Mit „gleichzeitig“ oder „nacheinander“ (Klingeln) gilt keine Rufstufe mehr: alle Telefone in Normal auf Stufe 0 (wie im Formular der
    Standards; der Steuerungsdienst übernimmt das für angemeldete Telefone). Ohne Rufgruppen oder ohne Abweichung geschieht nichts."""
    if not (c['kienzlefon'].get('rufgruppen') and c['kienzlefon']['klingeln']['art']):
        return
    config, stand = _steuerung()
    if config is None or not config.control_api.enabled:
        return
    from dataclasses import replace
    from kienzlefon.control_setup import write_policy
    from kienzlefon.telephony_policy import RoutingPolicy, policy_for
    policy = policy_for(config)
    if all(routes['normal'].penalty == 0 for routes in policy.members.values()):
        return
    neu = {nr: {route: replace(m, penalty=0) if route == 'normal' else m for route, m in routes.items()} for nr, routes in policy.members.items()}
    try:
        write_policy(config, RoutingPolicy(policy.remote_enabled, neu, policy.workplace_mode, policy.workplace_ids), CONTROL_DIR, expected_hash=stand)
    except ValueError as e:
        raise Fehler(f'Rufstufen: {str(e)[:300]}') from None


def steuerung_grund(config, journal, prozess: str | None) -> str:
    """Warum der Steuerungsdienst gerade nichts schalten lässt ('' = er ist bereit). prozess None = Anlage nicht gefragt (nur lesen)."""
    from kienzlefon.telephony_policy import policy_for
    try:
        state = journal.load()
        wartet = bool(journal.pending())
    except (OSError, ValueError, sqlite3.Error):
        return 'Der Stand des Steuerungsdienstes der Rufgruppen ist nicht lesbar.'
    dienst = ' Bleibt das länger als eine Minute, läuft der Dienst „praxisherz-telefon-steuerung“ nicht richtig.'
    if state is None or (prozess is not None and state.get('process') != prozess):
        return 'Der Steuerungsdienst hat die Telefonanlage seit ihrem letzten Start noch nicht übernommen.' + dienst
    if state.get('policy') != policy_for(config).export():
        return 'Der Steuerungsdienst hat die geänderten Standards noch nicht übernommen.' + dienst
    if wartet:
        return 'Ein Auftrag an die Rufgruppen wartet noch.' + dienst
    return ''


class _OhneSperre:
    """Journal des Steuerungsdienstes, dessen Sperre der Aufrufer schon hält (flock lässt sich im selben Prozess nicht zweimal nehmen)."""

    def __init__(self, journal):
        self._journal = journal

    def __getattr__(self, name):
        return getattr(self._journal, name)

    @contextlib.contextmanager
    def locked(self):
        yield


def rufgruppen_schalten(job: dict) -> dict:
    """Ein Telefon jetzt an- oder abmelden. Mit „merken“ folgt der Standard dem Klick (bleibt nach einem Neustart der Anlage), sonst gilt es bis dahin."""
    config, _ = _steuerung()
    if config is None or not config.control_api.enabled:
        raise Fehler('Rufgruppen sind ausgeschaltet.')
    from kienzlefon.control_api import read_ami
    from kienzlefon.telephony_ami import AsteriskPlant
    from kienzlefon.telephony_control import Controller, Journal, SourceError
    route, nummer, an = job.get('gruppe'), job.get('nummer'), job.get('an')
    if route not in ('normal', 'specialist') or not isinstance(nummer, str) or not re.fullmatch(r'[0-9]{2,8}', nummer) or type(an) is not bool:
        raise Fehler('Ungültige Angaben.')
    plant = AsteriskPlant(read_ami(CONTROL_AMI))
    try:
        plant.connect()
        journal = Journal(CONTROL_DIR)
        # Meldung des Nutzers 20.12.2026: Jeder Klick scheiterte mit „Rufgruppenstand geändert oder noch nicht bestätigt“. Der Klick ist eindeutig
        # (dieses Telefon an oder aus), deshalb zählt der aktuelle Stand des Dienstes, nicht der beim Laden der Seite; hängt der Dienst wirklich,
        # sagt die Meldung woran.
        # Weiter gemeldet nach beta.166 (20.12.2026): Zwischen dem Lesen des Stands und dem Schalten erhöht der Dienst den Stand oft selbst
        # (er gleicht laufend mit der Anlage ab). Deshalb Stand lesen und schalten unter derselben Sperre wie der Dienst.
        with journal.locked():
            grund = steuerung_grund(config, journal, plant.process_key())
            if grund:
                raise Fehler(grund)
            state = journal.load()
            Controller(_OhneSperre(journal), plant).set_local_member(config, f"r1:{state['epoch']}:{state['revision']}", route, nummer, an)
    except (SourceError, ValueError, OSError) as e:
        raise Fehler(str(e)[:300] or 'Die Anlage hat nicht geantwortet.') from None
    finally:
        if plant.connection:
            plant.connection.close()
    gemerkt = False
    if job.get('merken') is True:
        # Wunsch des Nutzers 20.12.2026: Die Wahl bleibt auch nach einem Neustart der Anlage – der Standard des Telefons folgt dem Klick.
        # Scheitert das Merken (z. B. letzter Standard der Gruppe), gilt die Wahl wie bisher bis zum Neustart.
        try:
            from dataclasses import replace
            from kienzlefon.control_setup import write_policy
            from kienzlefon.telephony_policy import RoutingPolicy, policy_for
            config, stand = _steuerung()
            policy = policy_for(config)
            m = policy.members[nummer][route]
            if m.default_member != an:
                neu = {nr: dict(routes) for nr, routes in policy.members.items()}
                neu[nummer][route] = replace(m, default_member=an)
                write_policy(config, RoutingPolicy(policy.remote_enabled, neu, policy.workplace_mode, policy.workplace_ids), CONTROL_DIR, expected_hash=stand)
            gemerkt = True
        except (ValueError, OSError, KeyError, AttributeError):
            gemerkt = False
    return {'ok': True, 'gemerkt': gemerkt}


def rufgruppen_speichern(job: dict) -> dict:
    """Standards (wer nach einem Neustart klingelt), Zulassung und Rufstufe je Telefon; Freigaben für Middleware/App bleiben unverändert."""
    config, stand = _steuerung()
    if config is None or not config.control_api.enabled:
        raise Fehler('Rufgruppen sind ausgeschaltet.')
    if job.get('stand') != stand:
        raise Fehler('Die Einstellungen wurden inzwischen geändert. Bitte die Seite neu laden.')
    from dataclasses import replace
    from kienzlefon.control_setup import write_policy
    from kienzlefon.telephony_policy import RoutingPolicy, policy_for
    policy = policy_for(config)
    neu = {}
    eingabe = job.get('telefone') if isinstance(job.get('telefone'), dict) else {}
    for nummer, routes in policy.members.items():
        e = eingabe.get(nummer) if isinstance(eingabe.get(nummer), dict) else {}
        neu[nummer] = {}
        for route, m in routes.items():
            r = e.get(route) if isinstance(e.get(route), dict) else {}
            zugelassen = r.get('zugelassen', m.eligible or r.get('standard') is True) is True
            stufe = r.get('stufe', m.penalty)
            if route == 'specialist':
                stufe = 0
            if type(stufe) is not int or not 0 <= stufe <= 1000:
                raise Fehler(f'Rufstufe von {nummer}: 0 bis 1000.')
            neu[nummer][route] = replace(m, eligible=zugelassen, default_member=zugelassen and r.get('standard', m.default_member) is True,
                                         can_enable=zugelassen and m.can_enable, can_disable=zugelassen and m.can_disable, penalty=stufe)
    try:
        write_policy(config, RoutingPolicy(policy.remote_enabled, neu, policy.workplace_mode, policy.workplace_ids), CONTROL_DIR, expected_hash=stand)
    except ValueError as e:
        raise Fehler(str(e)[:300]) from None
    return {'ok': True}


# ---- Sprachmenü: Zeiten, Ansagetexte, Menütasten (Seite /telefon/sprachmenue) ---------------------------------------
ZEITEN = {'oeffnungszeiten': 'Öffnungszeiten', 'telefonzeiten': 'Telefonzeiten', 'apothekenzeiten': 'Apotheken und Pflege',
          'fachstellenzeiten': 'Krankenhaus, Notarzt und Kollegen'}


def _kienzlefon():
    import sys
    if str(KZF_SOURCE) not in sys.path:
        sys.path.insert(0, str(KZF_SOURCE))
    from kienzlefon import ivr_keys, webadmin
    from kienzlefon.config import CONFIGURABLE_PROMPT_MODES, WEEKDAYS, load_config
    from kienzlefon.prompts import rendered_prompts
    return webadmin, ivr_keys, load_config, rendered_prompts, CONFIGURABLE_PROMPT_MODES, WEEKDAYS


def _zeitliste(text: str) -> list[str]:
    return [t.strip().replace(' ', '') for t in re.split(r'[,;\n]+', str(text)) if t.strip()]


def sprachmenue_lesen() -> dict:
    """Werte der Seite aus kienzlefon.toml (Vorgaben aus der Vorlage von Kienzlefon). Liefert bereit=false ohne Sprachmenü."""
    import hashlib
    import tomllib
    if not KZF_CONFIG.is_file():
        return {'ok': True, 'bereit': False}
    webadmin, ivr_keys, load_config, rendered_prompts, modes, days = _kienzlefon()
    try:
        config = load_config(KZF_CONFIG)
    except Exception as e:  # noqa: BLE001
        raise Fehler(f'Kienzlefon: {str(e)[:200]}') from None
    raw = tomllib.loads(KZF_CONFIG.read_text(encoding='utf-8'))
    vorgabe = tomllib.loads((KZF_SOURCE / 'config' / 'kienzlefon.toml.example').read_text(encoding='utf-8'))
    rendered = set(rendered_prompts(config))
    erzeugt = set(ivr_keys.GENERATED_PROMPTS) if config.ivr_keys != ivr_keys.DEFAULTS else set()
    ansagen = []
    for name, text in raw.get('ansagen', {}).items():
        if name not in vorgabe.get('ansagen', {}):
            continue
        modus_name = 'opening_hours' if name == 'opening_hours_prefix' else name
        ansagen.append({'name': name, 'label': webadmin._prompt_label(name), 'gruppe': webadmin._prompt_group(name), 'text': str(text),
                        'standard': str(vorgabe['ansagen'][name]), 'erzeugt': name in erzeugt,
                        'modus': config.prompt_mode(modus_name) if modus_name in modes and modus_name in rendered else None,
                        'modus_name': modus_name})
    menues = [('Hauptmenü', ivr_keys.MAIN), ('Untermenü Rückruf/Sonstiges', ivr_keys.SUBMENU),
              ('Nach einem Medikament', ivr_keys.MEDICATION), ('Nach einem Anliegen', ivr_keys.AFTER_CONCERN)]
    return {'ok': True, 'bereit': True, 'stand': hashlib.sha256(KZF_CONFIG.read_bytes()).hexdigest(),
            'zeiten': {s: {'titel': t, 'tage': {d: ', '.join(raw.get(s, {}).get(d, [])) for d in days}} for s, t in ZEITEN.items()},
            'ansagen': ansagen,
            'tasten': [{'titel': t, 'tasten': [{'id': i, 'label': lab, 'taste': config.ivr_keys.get(i, ''), 'standard': std}
                                                for i, (std, lab) in m.items()]} for t, m in menues]}


def sprachmenue_schreiben(job: dict) -> dict:
    """Geänderte Werte prüfen (Prüfung der Weboberfläche von Kienzlefon) und in kienzlefon.toml schreiben."""
    import hashlib
    import tomllib
    if not isinstance(job, dict) or set(job) - {'stand', 'zeiten', 'ansagen', 'modi', 'tasten'}:
        raise Fehler('Ungültige Angaben.')
    if not KZF_CONFIG.is_file():
        raise Fehler('Das Sprachmenü ist noch nicht eingeschaltet.')
    webadmin, _, load_config, _, _, days = _kienzlefon()
    text = KZF_CONFIG.read_text(encoding='utf-8')
    stand = hashlib.sha256(text.encode('utf-8')).hexdigest()
    if job.get('stand') != stand:
        raise Fehler('Die Einstellungen wurden inzwischen geändert. Bitte die Seite neu laden.')
    config = load_config(KZF_CONFIG)
    zeiten = job.get('zeiten') or {}
    alt = tomllib.loads(text)
    if not isinstance(zeiten, dict) or any(not isinstance(v, dict) for v in zeiten.values()):
        raise Fehler('Ungültige Zeiten.')
    auftrag = {'config_hash': stand,
               'schedules': {s: {d: _zeitliste(tage[d]) if d in tage else list(alt.get(s, {}).get(d, [])) for d in days} for s, tage in zeiten.items()},
               'prompts': {str(k): str(v) for k, v in (job.get('ansagen') or {}).items()},
               'prompt_modes': {str(k): str(v) for k, v in (job.get('modi') or {}).items()}}
    if job.get('tasten'):
        auftrag['ivr_keys'] = {str(k): str(v).strip() for k, v in job['tasten'].items()}
    try:
        values = webadmin._validate_save_request(auftrag, config)
    except (webadmin.WebAdminError, ValueError, TypeError) as e:
        raise Fehler(str(e)[:300]) from None
    neu = webadmin._render_updated_config(text, values)
    if neu == text:
        return {'ok': True, 'geaendert': False}
    tmp = KZF_DATA / '.kienzlefon.toml.neu'
    write(tmp, neu, 0o600)
    try:
        load_config(tmp)
    except Exception as e:  # noqa: BLE001 - Konfigurationsfehler von Kienzlefon
        tmp.unlink(missing_ok=True)
        raise Fehler(f'Kienzlefon: {str(e)[:200]}') from None
    os.replace(tmp, KZF_CONFIG)
    return {'ok': True, 'geaendert': True}


def termin_anruf(job: dict) -> dict:
    """Automatischen Anruf vor einem Termin beginnen (lib/kzf_terminanruf.py); wen er erreicht, erfährt die Anlage erst danach vom Kalender."""
    ruf = str(job.get('ruf') or '')
    if not re.fullmatch(r'[0-9a-f]{32}', ruf):
        raise Fehler('Kennung ungültig.')
    code, _ = rx(f'channel originate Local/s@ph-terminanruf-halt/n extension {ruf}@ph-terminanruf')
    return {'ok': code == 0}


def main(argv: list[str]) -> int:
    action = argv[1] if len(argv) > 1 else ''
    try:
        if action == 'grundgeruest':
            grundgeruest()
            return 0
        if action in ('pruefen', 'anwenden'):
            raw = sys.stdin.read(2_000_000)
            cfg = json.loads(raw) if raw.strip() else {}
            if action == 'pruefen':
                check(cfg)
                print(json.dumps({'ok': True}))
            else:
                print(json.dumps(anwenden(cfg), ensure_ascii=False))
            return 0
        if action == 'sprachmenue-lesen':
            print(json.dumps(sprachmenue_lesen(), ensure_ascii=False))
            return 0
        if action == 'sprachmenue-schreiben':
            raw = sys.stdin.read(1_000_000)
            print(json.dumps(sprachmenue_schreiben(json.loads(raw) if raw.strip() else {}), ensure_ascii=False))
            return 0
        if action in ('rufgruppen-lesen', 'rufgruppen-schalten', 'rufgruppen-speichern'):
            raw = sys.stdin.read(200_000)
            job = json.loads(raw) if raw.strip() else {}
            r = rufgruppen_lesen() if action == 'rufgruppen-lesen' else rufgruppen_schalten(job) if action == 'rufgruppen-schalten' else rufgruppen_speichern(job)
            print(json.dumps(r, ensure_ascii=False))
            return 0
        if action in ('wartemusik', 'wartemusik-entfernen', 'wartemusik-stand'):
            raw = sys.stdin.read(10_000)
            job = json.loads(raw) if raw.strip() else {}
            r = wartemusik_einrichten(job) if action == 'wartemusik' else wartemusik_entfernen() if action == 'wartemusik-entfernen' else wartemusik_stand()
            print(json.dumps(r, ensure_ascii=False))
            return 0
        if action == 'telefone-details':
            print(json.dumps({'ok': True, 'telefone': kontakt_details()}, ensure_ascii=False))
            return 0
        if action == 'telefone-neu':
            raw = sys.stdin.read(10_000)
            print(json.dumps(telefone_neu(json.loads(raw) if raw.strip() else {}), ensure_ascii=False))
            return 0
        if action in ('kanaele', 'kanaele-beenden'):
            print(json.dumps({'kanaele': kanaele()} if action == 'kanaele' else kanaele_beenden(), ensure_ascii=False))
            return 0
        if action == 'leitung-verbinden':
            raw = sys.stdin.read(10_000)
            print(json.dumps(leitung_verbinden(json.loads(raw) if raw.strip() else {}), ensure_ascii=False))
            return 0
        if action == 'termin-anruf':
            raw = sys.stdin.read(10_000)
            print(json.dumps(termin_anruf(json.loads(raw) if raw.strip() else {}), ensure_ascii=False))
            return 0
        if action == 'status':
            print(json.dumps(status(), ensure_ascii=False))
            return 0
        if action == 'pflege':
            print(json.dumps({'entfernt': pflege()}))
            return 0
    except Fehler as e:
        print(json.dumps({'ok': False, 'fehler': str(e)}, ensure_ascii=False))
        return 1
    except ValueError:
        print(json.dumps({'ok': False, 'fehler': 'Einstellungen ungültig.'}))
        return 1
    print('Aufruf: anlage.py grundgeruest|pruefen|anwenden|status|pflege|sprachmenue-lesen|sprachmenue-schreiben', file=sys.stderr)
    return 2


if __name__ == '__main__':
    sys.exit(main(sys.argv))
