"""Automatischer Anruf vor einem Termin (Wunsch des Nutzers 25.12.2026; Vorgabe aus, eingeschaltet wird im Modul Kalender).

Der Kalender entscheidet, wen und wann; die Anlage wählt und spricht. Sie erfährt die Nummer kurz vor dem Wählen, Uhrzeit und Terminart erst, wenn das
eingetippte Geburtsdatum stimmt. Bis dahin hört niemand etwas zum Termin, auch kein Anrufbeantworter: Kommt keine Taste, legt die Anlage auf. Der Name
wird nie gesagt. „Bestätigt“ und „abgesagt“ sagt sie nur nach der Antwort des Kalenders.

Austausch (Ordner kalender_telefon/ansage, docs/MODUL-SCHNITTSTELLE.md „Erinnerungsanruf“):
  bereit.json, schluessel.json   schreibt der Kalender: nötige Uhrzeiten, Terminarten, öffentlicher Schlüssel
  ruf.json                       jetzt ist ein Anruf fällig (nur eine zufällige Kennung); src/Terminanruf.php stößt ihn an
  auftraege/, antworten/         Fragen der Anlage (wen, geburt, wahl, ende), versiegelt, und die verschlüsselten Antworten
Ablauf in der Anlage: Local/s@ph-terminanruf-halt → <Kennung>@ph-terminanruf → terminanruf.agi „wen“ → Dial → beim Abheben terminanruf.agi „gespraech“ →
am Ende (Erweiterung h) terminanruf.agi „ende“. Im Datenordner: <daten>/kienzlefon/terminanruf/<name>.*. Weder Nummer noch Uhrzeit kommen ins Protokoll.
"""
from __future__ import annotations

import fcntl
import json
import os
import re
import time
from datetime import datetime
from pathlib import Path

import kzf_akut
import kzf_einfach

ORDNER = 'terminanruf'
RUF = re.compile(r'[0-9a-f]{32}')
TEXTE = {
    'gruss': 'Guten Tag, hier ist {praxis}. Dies ist ein automatischer Anruf.',
    'geburt': 'Bitte tippen Sie Ihr Geburtsdatum ein, mit acht Ziffern: Tag, Monat, Jahr. Zum Beispiel 0 1, 0 4, 1 9 5 0.',
    'geburt_nochmal': 'Bitte tippen Sie Ihr Geburtsdatum ein: zwei Ziffern für den Tag, zwei für den Monat, vier für das Jahr.',
    'falsch': 'Das passt leider nicht.',
    'termin': 'Danke. Sie haben einen Termin bei uns:',
    'wahl': 'Wenn Sie kommen, drücken Sie die 1. Für einen anderen Termin die 2. Zum Absagen die 3. Noch einmal hören: die 0. Möchten Sie keine automatischen Anrufe mehr: die 9.',
    'ungueltig': 'Diese Taste gibt es nicht.',
    'sicher': 'Möchten Sie den Termin wirklich absagen? Dann drücken Sie noch einmal die 3. Sonst die 1.',
    'moment': 'Einen Moment bitte.',
    'ende_1': 'Vielen Dank, wir haben es notiert. Auf Wiederhören.',
    'ende_2': 'Gut, wir rufen Sie zurück. Bis dahin bleibt Ihr Termin bestehen. Auf Wiederhören.',
    'ende_3': 'Ihr Termin ist abgesagt. Auf Wiederhören.',
    'ende_9': 'Gut, wir rufen Sie nicht mehr automatisch an. Ihr Termin bleibt bestehen. Auf Wiederhören.',
    'offen': 'Wir haben keine Taste gehört. Ihr Termin bleibt bestehen. Auf Wiederhören.',
    'schluss': 'Das hat leider nicht geklappt. Bitte rufen Sie uns an. Auf Wiederhören.',
}
ANSAGE = re.compile(r'(morgen|[1-5])-(0\d|1[0-3])\d\d|(morgen|[1-5])-14[0-3]\d')     # „morgen-0620“ = morgen, Minute 620; „1-0620“ = am Montag
KENNUNG = re.compile(r'[a-z0-9]{1,30}')
MAX_ANSAGEN = 200
MAX_ART = 60

# ---- Zeiten (Sekunden) -------------------------------------------------------------------------------------------------
KLINGELN = 40                      # kürzer als die meisten Anrufbeantworter brauchen, hilft nicht; länger stört
HOECHSTENS = 420                   # so lange dauert ein Anruf mit Klingeln höchstens
FRIST = {'wen': 8, 'geburt': 8, 'wahl': 8, 'ende': 300}
ZIFFER_MS, WAHL_MS = 5000, 8000
VERSUCHE = 3                       # Eingaben des Geburtsdatums; der Kalender zählt mit
OHNE_TASTE = 2                     # so oft ganz ohne Taste gefragt, dann aufgelegt
DURCHGAENGE, NOCHMAL = 3, 3
BLICK = 0.1
STILLE = 2.5
ALLE = '0123456789'
ENDE = {'BUSY': 'nicht_da', 'NOANSWER': 'nicht_da', 'CANCEL': 'nicht_da', 'ANSWER': 'still', 'BELEGT': 'belegt', 'CONGESTION': 'belegt'}


def austausch() -> Path:
    return kzf_akut.austausch().parent / 'ansage'


# ---- Ansagen -------------------------------------------------------------------------------------------------------------
def bereit_lesen() -> dict | None:
    return kzf_akut._json_lesen(austausch() / 'bereit.json', 20000)


def zeiten(liste) -> dict[str, str]:
    """„morgen-0620“ → Name der Ansage und Satz; Unbrauchbares fällt weg."""
    out = {}
    for x in sorted({x for x in liste if isinstance(x, str) and ANSAGE.fullmatch(x)} if isinstance(liste, list) else ())[:MAX_ANSAGEN]:
        tag, minute = x.split('-')
        uhr = kzf_einfach.uhr(datetime(2000, 1, 1, *divmod(int(minute), 60)))
        out[f'z-{x}'] = f'Morgen um {uhr}.' if tag == 'morgen' else f'Am {kzf_einfach.WOCHENTAGE[int(tag) - 1]} um {uhr}.'
    return out


def arten(roh) -> dict[str, str]:
    """Terminarten, die genannt werden dürfen: Kennung → Satz"""
    out = {}
    for kennung, name in list(roh.items())[:100] if isinstance(roh, dict) else ():
        name = kzf_einfach.STEUER.sub(' ', str(name)).strip()[:MAX_ART]
        if KENNUNG.fullmatch(str(kennung)) and name:
            out[f'art-{kennung}'] = f'Terminart: {name}.'
    return out


def ansagen(praxis: str, bereit: dict) -> dict[str, str]:
    return {**{n: t.replace('{praxis}', praxis) for n, t in TEXTE.items()}, **zeiten(bereit.get('ansagen')), **arten(bereit.get('arten'))}


def erzeugen(config, kzf_daten: Path) -> str:
    """Nur, wenn der Kalender anrufen lässt oder jemand den Probeanruf angefordert hat."""
    b = bereit_lesen()
    if b is None or b.get('an') is not True:
        return 'Anruf vor dem Termin aus'
    from kienzlefon.prompts import PromptGenerator
    gen = PromptGenerator(config)
    ordner = kzf_daten / ORDNER
    ordner.mkdir(mode=0o750, exist_ok=True)
    alle = os.environ.get('PRAXISHERZ_ALLE_NEU') == '1'
    with open(ordner / '.sperre', 'a', encoding='utf-8') as sperre:
        try:
            fcntl.flock(sperre, fcntl.LOCK_EX | (0 if alle else fcntl.LOCK_NB))
        except BlockingIOError:
            return 'Ansagen für den Anruf vor dem Termin entstehen schon'
        neu = kzf_akut.sprechen(gen, kzf_einfach.stimme_kennung(config), ordner, ansagen(str(config.practice.name).strip() or 'Ihre Praxis', b), alle, ORDNER, ('z-', 'art-'))
    return f'{neu} Ansagen für den Anruf vor dem Termin neu' if neu else 'Ansagen für den Anruf vor dem Termin aktuell'


# ---- Anlage ----------------------------------------------------------------------------------------------------------------
def dialplan(c: dict, agi: Path, daten: Path) -> str:
    """Eigene Kontexte; angerufen wird nur, was terminanruf.agi als Ziel setzt."""
    tel, k = c['telefon'], c['kanaele']
    # Eine Leitung bleibt frei, soweit es mehr als eine gibt: Patienten sollen die Praxis erreichen
    frei = {g: max(0, k[n] - 2) for g, n in (('kfx_primary_total', 'gesamt'), ('kfx_primary_phone', 'telefon'))}
    ruf = f'AGI({agi},{daten}'
    zaehlt = (' same => n,Gosub(kfx_external_capacity,primary-phone,1)\n same => n,GotoIf($["${KFX_CAPACITY_OK}"="1"]?:belegt)\n') if tel.get('aus_zaehlt', True) else ''
    return (
        '\n; Erzeugt vom Modul telefon: automatischer Anruf vor einem Termin (lib/kzf_terminanruf.py). Diese Seite wartet nur, bis der Anruf zu Ende ist.\n'
        f'[ph-terminanruf-halt]\nexten => s,1,Answer()\n same => n,Wait({HOECHSTENS})\n same => n,Hangup()\n'
        '\n[ph-terminanruf]\n'
        f'exten => _[0-9a-f].,1,Set(TA_RUF=${{FILTER(0-9a-f,${{EXTEN}})}})\n same => n,Set(TIMEOUT(absolute)={HOECHSTENS})\n'
        f' same => n,{ruf},wen,${{TA_RUF}})\n same => n,GotoIf($["${{TA_ZIEL}}"=""]?ende)\n same => n,GotoIf($["${{TA_INTERN}}"="1"]?dial)\n'
        ' same => n,GotoIf($[0${QUEUE_WAITING_COUNT(praxis)}>0]?belegt)\n'
        + ''.join(f' same => n,GotoIf($[${{GROUP_COUNT(active@{g})}}>{n}]?belegt)\n' for g, n in frei.items())
        + zaehlt +
        f' same => n(dial),Set(CALLERID(all)=<{tel.get("kennung_aus") or tel.get("nummer_ein") or ""}>)\n'
        f' same => n,Dial(${{TA_ZIEL}},{KLINGELN},U(ph-terminanruf-gespraech^${{TA_RUF}}))\n same => n,Hangup()\n'
        ' same => n(belegt),Set(TA_AUS=BELEGT)\n same => n(ende),Hangup()\n'
        f'exten => h,1,GotoIf($["${{TA_ZIEL}}"=""]?fertig)\n'
        f' same => n,{ruf},ende,${{TA_RUF}},${{IF($["${{TA_AUS}}"=""]?${{DIALSTATUS}}:${{TA_AUS}})}})\n same => n(fertig),NoOp()\n'
        f'\n[ph-terminanruf-gespraech]\nexten => s,1,{ruf},gespraech,${{FILTER(0-9a-f,${{ARG1}})}})\n same => n,Hangup()\n')


def anwenden(files: dict[str, str], c: dict, agi: Path, daten: Path) -> dict[str, str]:
    """Nur mit Sprachmenü (sonst gibt es keine Stimme) und einer Leitung nach draußen; ohne Auftrag des Kalenders ruft hier niemand an."""
    if not c['kienzlefon']['aktiv'] or not c['telefon'].get('leitung_aus'):
        return files
    name = 'extensions-kfx-telefonie.conf'
    return {**files, name: files.get(name, '') + dialplan(c, agi, daten)}


def ziel(config, endpoint: str, nummer: str, intern: bool) -> str:
    """Wohin gewählt wird; '' = nie. Draußen gelten dieselben Regeln wie für die Telefone (gesperrte Rufnummern, Ausland)."""
    from kienzlefon.dialing import decide_number, format_sip_target
    if intern:
        return f'PJSIP/{nummer}' if re.fullmatch(r'\d{2,6}', nummer) and nummer in config.local_extensions else ''
    if not re.fullmatch(r'\+?\d{5,20}', nummer) or nummer in config.local_extensions:
        return ''
    e = decide_number(config.dial_rules, nummer)
    if not e.allowed or len(re.sub(r'\D', '', e.normalized)) < 7:                 # nie Notruf und Kurznummern
        return ''
    t = format_sip_target(config.dial_rules, e, endpoint)
    return f'PJSIP/{t}@{endpoint}' if re.fullmatch(r'\+?\d{7,20}', t) else ''


# ---- Fragen an den Kalender ---------------------------------------------------------------------------------------------------
class Kalender:
    def __init__(self, ruf: str):
        self.ruf = ruf
        self.pk = kzf_akut._roh((kzf_akut._json_lesen(austausch() / 'schluessel.json') or {}).get('pk'), 32)

    def senden(self, art: str, **mehr) -> tuple[str, bytes] | None:
        name, k, jetzt = os.urandom(16).hex(), os.urandom(32), int(time.time())
        o = austausch() / 'auftraege'
        tmp = o / f'.{os.urandom(8).hex()}.tmp'
        try:
            klar = {'format': 1, 'art': art, 'ruf': self.ruf, 'zeit': jetzt, **({} if art == 'ende' else {'k': kzf_akut._b64(k)}), **mehr}
            tmp.write_text(json.dumps(kzf_akut.versiegeln(klar, self.pk, 'ansage', name)), encoding='utf-8')
            os.chmod(tmp, 0o660)
            os.replace(tmp, o / f'{name}.json')
        except Exception:  # noqa: BLE001 – Platte voll, Ordner weg, Schlüssel unbrauchbar: keine Frage
            try:
                tmp.unlink(missing_ok=True)
            except OSError:
                pass
            return None
        return name, k

    @staticmethod
    def antwort(name: str, k: bytes) -> dict | None:
        from cryptography.hazmat.primitives.ciphers.aead import ChaCha20Poly1305
        f = austausch() / 'antworten' / f'{name}.json'
        d = kzf_akut._json_lesen(f)
        if d is None or d.get('auftrag') != name:
            return None
        try:
            f.unlink()
        except OSError:
            pass
        try:
            roh = kzf_akut.base64.urlsafe_b64decode(str(d.get('ct')) + '=' * (-len(str(d.get('ct'))) % 4))
            a = json.loads(ChaCha20Poly1305(k).decrypt(kzf_akut._roh(d.get('nonce'), 12) or b'', roh, kzf_akut.INFO + f'|antwort|{name}'.encode()))
        except Exception:  # noqa: BLE001 – nicht für uns oder verändert
            return {'stand': 'weg'}
        return a if isinstance(a, dict) and isinstance(a.get('stand'), str) else {'stand': 'weg'}

    def fragen(self, art: str, warten=None, **mehr) -> dict:
        """Eine Frage und die Antwort; stand „stumm“ = Der Kalender hat nicht geantwortet. warten = was der Angerufene nach einer Weile Stille hört."""
        x = self.senden(art, **mehr)
        if x is None:
            return {'stand': 'stumm'}
        ende = time.monotonic() + FRIST[art]
        still = time.monotonic()
        while time.monotonic() < ende:
            if (a := self.antwort(*x)) is not None:
                return a
            if warten and time.monotonic() - still >= STILLE:
                warten()
                still = time.monotonic()
            time.sleep(BLICK)
        try:                                                 # damit er nicht später noch beantwortet wird
            (austausch() / 'auftraege' / f'{x[0]}.json').unlink()
        except OSError:
            pass
        return self.antwort(*x) or {'stand': 'stumm'}

    def ende(self, ausgang: str) -> None:
        self.senden('ende', ausgang=ausgang)


# ---- Das Gespräch ------------------------------------------------------------------------------------------------------------------
class Gespraech:
    def __init__(self, kanal, kalender: Kalender, kzf_daten: Path):
        self.k, self.kal, self.ordner = kanal, kalender, kzf_daten / ORDNER

    def _da(self, name: str) -> bool:
        return (self.ordner / f'{name}.ulaw').is_file()

    def _sage(self, name: str, ziffern: str = '') -> str | None:
        return self.k.stream_file(self.ordner / name, ziffern) or None

    def _taste(self, ms: int) -> str | None:
        """Nächste Taste; None = keine"""
        r = self.k.command(f'WAIT FOR DIGIT {ms}')
        return chr(r.result) if r.result > 0 else None

    def _geburt(self, ansage: str) -> str:
        """Acht Ziffern; „*“ beginnt von vorn, „#“ schließt ab."""
        z = self._sage(ansage, ALLE + '*#')
        eingabe = ''
        while True:
            z = z or self._taste(ZIFFER_MS if eingabe else WAHL_MS)
            if z is None or z == '#':
                return eingabe
            eingabe = '' if z == '*' else eingabe + z
            if len(eingabe) == 8:
                return eingabe
            z = None

    def _warten(self) -> None:
        self._sage('moment')

    def fuehren(self) -> str:
        """@return Ausgang, wenn der Kalender ihn noch nicht kennt: still, falsch, fehler"""
        from kienzlefon.agi import AgiHangup
        try:
            return self._fuehren()
        except AgiHangup:
            return self.stand
        except Exception:  # noqa: BLE001
            return 'fehler'

    def _fuehren(self) -> str:
        self.stand = 'still'
        self.k.command('WAIT FOR DIGIT 600')                 # erst ganz am Ohr
        self._sage('gruss')
        stumm, versuche, ansage = 0, 0, 'geburt'
        while True:
            geburt = self._geburt(ansage)
            ansage = 'geburt_nochmal'
            if geburt == '':
                stumm += 1
                if stumm >= OHNE_TASTE:
                    return 'still'                           # vermutlich ein Anrufbeantworter: ohne ein weiteres Wort auflegen
                continue
            versuche += 1
            self.stand = 'falsch'
            if len(geburt) == 8:
                a = self.kal.fragen('geburt', self._warten, geburt=geburt)
                if a['stand'] == 'ok':
                    break
                if a['stand'] != 'falsch':
                    self._sage('schluss')
                    return 'falsch' if a['stand'] == 'schluss' else 'fehler'
            if versuche >= VERSUCHE:
                self._sage('schluss')
                return 'falsch'
            self._sage('falsch')
        zeit = f'z-{a.get("ansage")}'
        if not ANSAGE.fullmatch(str(a.get('ansage'))) or not self._da(zeit):
            self._sage('schluss')
            return 'fehler'
        folge = ['termin', zeit]
        # Nur mit dem Namen von jetzt: Wurde die Terminart gerade umbenannt, fehlt er lieber, bis er neu gesprochen ist
        art = f'art-{a.get("art")}'
        satz = arten((bereit_lesen() or {}).get('arten')).get(art)
        if satz and kzf_akut.gesprochen(self.ordner, {art: satz}):
            folge.append(art)
        return self._waehlen([*folge, 'wahl'])

    def _hoeren(self, folge: list[str]) -> str | None:
        for name in folge:
            if (z := self._sage(name, ALLE)) is not None:
                return z
        return self._taste(WAHL_MS)

    def _waehlen(self, folge: list[str]) -> str:
        self.stand = 'still'
        durchgang = nochmal = 0
        while durchgang < DURCHGAENGE:
            z = self._hoeren(folge)
            if z == '0' and nochmal < NOCHMAL:
                nochmal += 1
                continue
            if z == '3':
                z = self._hoeren(['sicher'])
                if z not in ('3', '1'):
                    durchgang += 1
                    continue
            if z in ('1', '2', '3', '9'):
                a = self.kal.fragen('wahl', self._warten, wahl=int(z))
                self._sage(f'ende_{z}' if a['stand'] == 'ok' else 'schluss')
                return 'still'
            if z is not None:
                self._sage('ungueltig')
            durchgang += 1
        self._sage('offen')
        return 'still'
