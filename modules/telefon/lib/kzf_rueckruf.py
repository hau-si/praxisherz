"""Rückruf aus der Warteschlange „praxis“ (Wunsch des Nutzers 22.12.2026, Vorgabe aus): Wer länger wartet, hört das Angebot, mit einer Taste
zurückgerufen zu werden. Ohne Taste wartet er weiter, sein Platz bleibt.

So arbeitet es in der Anlage (nur Mittel von app_queue; der Anrufer verlässt die Warteschlange nie, bevor er die Taste drückt):
  - Angebot = periodic-announce der Warteschlange. Das gilt für alle Wartenden; hören kann es nur, wessen Kanal die Sprache
    „de_kienzlefon_rr“ hat: Die Datei liegt nur im gleichnamigen Unterordner, für alle anderen findet Asterisk nichts und spielt nichts.
    Alle übrigen Ansagen fallen von „de_kienzlefon_rr“ auf „de_kienzlefon“ und „de“ zurück.
  - ph-rueckruf (vor jedem Eintritt) vergibt diese Sprache nur bei übertragener, wählbarer, nicht gesperrter Nummer und nur, wenn beide
    Ansagen und der Schlüssel für die Anliegen da sind. Es merkt auch, ab wann die Taste gilt (PH_RR_AB).
  - Taste = context der Warteschlange. ph-rueckruf-taste kennt die Ziffer erst ab PH_RR_AB (eswitch wertet je Anrufer aus). Ob jemand abhebt
    oder die Taste zählt, entscheidet app_queue im selben Faden des Anrufers: Es gewinnt immer genau eines.
  - ph-rueckruf-zusage legt den Eintrag verschlüsselt ab (lib/rueckruf.agi) und sagt den Rückruf erst danach zu. Klappt das nicht, geht es
    ohne Zusage zurück auf Platz 1 der Warteschlange.
Dateien in <daten>/kienzlefon: rueckruf.json (Einstellung), rueckruf/de_kienzlefon_rr/angebot.*, rueckruf/zusage.*, rueckruf/stand.json.
"""
from __future__ import annotations

import json
import os
import re
from pathlib import Path

TASTE = '5'
MINUTEN = (1, 15)
MINUTEN_VORGABE = 2
MAX_TEXT = 300
ORDNER = 'rueckruf'
SPRACHE = 'de_kienzlefon'            # Sprache der Warteschlange von Kienzlefon (queue_prompts.ASTERISK_QUEUE_LANGUAGE)
SPRACHE_RR = SPRACHE + '_rr'
# Name → (Titel im Modul, Vorgabetext); gleich Anlage::RUECKRUF_TEXTE (Test). Nie „heute“: kurz vor Ende der Telefonzeit wäre es falsch.
TEXTE = {
    'angebot': ('Angebot in der Warteschlange', 'Möchten Sie nicht länger warten? Drücken Sie die {taste}, dann rufen wir Sie zurück. '
                'Sonst bleiben Sie einfach dran, Ihr Platz bleibt erhalten.'),
    'zusage': ('Nach der Taste', 'Wir rufen Sie zurück unter der Nummer, von der Sie anrufen. Auf Wiederhören.'),
}
STEUER = re.compile(r'[\x00-\x1f\x7f]')


class Fehler(ValueError):
    pass


def pruefen(roh) -> dict:
    """Einstellung prüfen (anlage.json: warteschlange.rueckruf). Leere Texte = Vorgabe."""
    r = roh if isinstance(roh, dict) else {}
    try:
        minuten = int(r.get('minuten') or MINUTEN_VORGABE)
    except (TypeError, ValueError):
        minuten = 0
    if not MINUTEN[0] <= minuten <= MINUTEN[1]:
        raise Fehler(f'Rückruf anbieten: {MINUTEN[0]} bis {MINUTEN[1]} Minuten.')
    texte = r.get('texte') if isinstance(r.get('texte'), dict) else {}
    out = {}
    for name, (titel, vorgabe) in TEXTE.items():
        v = STEUER.sub(' ', str(texte.get(name) or '')).strip()
        if v in ('', vorgabe):
            continue
        if len(v) > MAX_TEXT:
            raise Fehler(f'{titel}: höchstens {MAX_TEXT} Zeichen.')
        if name == 'angebot' and '{taste}' not in v:
            raise Fehler(f'{titel}: Bitte {{taste}} stehen lassen, dort sagt das Telefon die Ziffer an.')
        out[name] = v
    return {'an': r.get('an') is True, 'minuten': minuten, 'texte': out}


def ansagen(e: dict) -> dict[str, str]:
    return {name: (e['texte'].get(name) or vorgabe).replace('{taste}', TASTE) for name, (_, vorgabe) in TEXTE.items()}


def lesen(kzf_daten: Path) -> dict | None:
    try:
        return pruefen(json.loads((kzf_daten / 'rueckruf.json').read_text(encoding='utf-8')))
    except (OSError, ValueError):
        return None


def datei(kzf_daten: Path, name: str) -> Path:
    """Ort der Ansage (ohne Endung). Das Angebot liegt im Unterordner der eigenen Sprache, sonst hörten es alle."""
    return kzf_daten / ORDNER / SPRACHE_RR / name if name == 'angebot' else kzf_daten / ORDNER / name


# ---- Anlage -----------------------------------------------------------------------------------------------------------
def aktiv(c: dict) -> bool:
    """Nur mit Sprachmenü: Ohne gibt es keine Sprachausgabe für die Ansagen."""
    return bool(c['kienzlefon']['aktiv'] and c['warteschlange']['rueckruf']['an'])


def rufversuch(c: dict, sekunden: int) -> int:
    """app_queue sagt nur zwischen zwei Rufversuchen etwas an. Damit das Angebot pünktlich kommt, geht der Rufversuch ganzzahlig in der Zeit bis zum Angebot auf."""
    zeit = c['warteschlange']['rueckruf']['minuten'] * 60
    return min(sekunden, zeit // -(-zeit // sekunden))


def queue_zeilen(c: dict, kzf_daten: Path) -> str:
    return (f'; Rückruf anbieten (lib/kzf_rueckruf.py)\ncontext=ph-rueckruf-taste\nperiodic-announce={datei(kzf_daten, "angebot").parent.parent / "angebot"}\n'
            f'periodic-announce-frequency={c["warteschlange"]["rueckruf"]["minuten"] * 60}\n')


def nummer_regeln(c: dict, eigene: str = '') -> list[tuple[str, bool]]:
    """Muster (REGEX von Asterisk) und ob sie passen müssen: Nur eine Nummer, die die Praxis selbst wählen darf, bekommt das Angebot.
    eigene = Rufnummer der Praxis (0…): ein Anruf von dort ist eine Weiterleitung, kein Anrufer."""
    tel = c['telefon']
    vor = '(0|0049|[+]49|49)'
    wahl = f'^{vor}[1-9][0-9][0-9][0-9][0-9][0-9]+$'
    if tel.get('ausland'):
        wahl = f'({wahl})|(^([+]|00)[1-9][0-9][0-9][0-9][0-9][0-9][0-9]+$)'
    gesperrt = '|'.join((*(() if tel.get('sonderrufnummern') else ('900', '137', '138', '118')), '19'))
    regeln = [(wahl, True), (f'^{vor}({gesperrt})', False)]
    if re.fullmatch(r'0[1-9][0-9]+', eigene):
        regeln.append((f'^{vor}{eigene[1:]}$', False))
    return regeln


def dialplan(c: dict, kzf_daten: Path, agi: Path, daten: Path, eigene: str = '') -> str:
    sek = c['warteschlange']['rueckruf']['minuten'] * 60
    da = [f'{datei(kzf_daten, n)}.ulaw' for n in TEXTE] + [str(kzf_daten / 'telepraxis-public.pem')]
    out = ('\n; Erzeugt vom Modul telefon: Rückruf aus der Warteschlange (lib/kzf_rueckruf.py).\n[ph-rueckruf]\n'
           'exten => s,1,Set(PH_RR_AB=)\n same => n,Set(PH_RR_SEIT=${EPOCH})\n'
           ' same => n,GotoIf($["${IFMODULE(pbx_loopback.so)}"="1"]?:ende)\n')
    out += ''.join(f' same => n,GotoIf($["${{STAT(e,{f})}}"="1"]?:ende)\n' for f in da)
    out += ' same => n,GotoIf($["${CALLERID(num-pres):0:7}"="allowed"]?:ende)\n same => n,GotoIf($[${LEN(${CALLERID(num)})}>17]?ende)\n'
    out += ''.join(f' same => n,GotoIf($["${{REGEX("{r}" ${{CALLERID(num)}})}}"="1"]?{":ende" if soll else "ende"})\n' for r, soll in nummer_regeln(c, eigene))
    return out + (f' same => n,Set(PH_RR_AB=$[${{EPOCH}}+{sek - 1}])\n same => n,Set(CHANNEL(language)={SPRACHE_RR})\n same => n(ende),Return()\n'
                  '\n; Ziffern in der Warteschlange: gilt erst ab PH_RR_AB, vorher und für alle anderen gibt es die Taste nicht.\n'
                  f'[ph-rueckruf-taste]\neswitch => Loopback/${{IF($["${{PH_RR_AB}}"!="" & ${{EPOCH}}>=0${{PH_RR_AB}}]?{TASTE}:x)}}@ph-rueckruf-zusage/{TASTE}\n'
                  f'\n[ph-rueckruf-zusage]\nexten => {TASTE},1,Goto(ph-rueckruf-zusage,s,1)\n'
                  f'exten => s,1,Set(CHANNEL(language)={SPRACHE})\n same => n,Set(PH_RR_AB=)\n same => n,Set(PH_RR_OK=)\n'
                  # „taste“ meldet erst rueckruf.agi, wenn der Eintrag liegt; auflegen bricht es nicht ab. Legt jemand vorher auf, zählt der Anruf als „aufgelegt“.
                  ' same => n,Set(AGISIGHUP=no)\n'
                  f' same => n,AGI({agi},{daten},${{PH_RR_SEIT}})\n same => n,GotoIf($["${{PH_RR_OK}}"="1"]?ok)\n'
                  ' same => n,Set(QUEUE_PRIO=1000)\n same => n,Queue(praxis,r)\n same => n,Hangup()\n'
                  f' same => n(ok),Playback({datei(kzf_daten, "zusage")})\n same => n,Hangup()\n')


QUEUE_PRAXIS = re.compile(r'^(?= same => n,Queue\(praxis[,)])', re.M)


def anwenden(files: dict[str, str], c: dict, kzf_daten: Path, agi: Path, daten: Path, eigene: str = '') -> dict[str, str]:
    """Nach Kienzlefon: vor jeden Eintritt in „praxis“ die Prüfung setzen (Fachstellen und Apotheken-Regeln von Kienzlefon bleiben unberührt)."""
    if not aktiv(c):
        return files
    out = {n: QUEUE_PRAXIS.sub(' same => n,Gosub(ph-rueckruf,s,1)\n', t) if n.startswith('extensions') else t for n, t in files.items()}
    name = 'extensions-kfx-telefonie.conf'
    out[name] = out.get(name, '') + dialplan(c, kzf_daten, agi, daten, eigene)
    return out


# ---- Ansagen erzeugen (aus lib/einfach-erzeugen) ----------------------------------------------------------------------
def erzeugen(config, kzf_daten: Path) -> str:
    e = lesen(kzf_daten)
    if e is None or not e['an']:
        return 'Rückruf aus der Warteschlange aus'
    import kzf_einfach
    from kienzlefon.prompts import PromptGenerator
    gen = PromptGenerator(config)
    ordner = kzf_daten / ORDNER
    ordner.mkdir(mode=0o750, exist_ok=True)
    try:
        stand = json.loads((ordner / 'stand.json').read_text(encoding='utf-8'))
    except (OSError, ValueError):
        stand = {}
    neu = 0
    for name, satz in ansagen(e).items():
        pw, ziel = kzf_einfach._pruef(satz, kzf_einfach.stimme_kennung(config)), datei(kzf_daten, name)
        if os.environ.get('PRAXISHERZ_ALLE_NEU') != '1' and stand.get(name) == pw and ziel.with_suffix('.ulaw').is_file():
            continue
        kzf_einfach._ton(gen, satz, ziel, f'rueckruf-{name}')
        stand[name] = pw
        neu += 1
        kzf_einfach._json(ordner / 'stand.json', stand)
    return f'{neu} Ansagen für den Rückruf neu' if neu else 'Ansagen für den Rückruf aktuell'
