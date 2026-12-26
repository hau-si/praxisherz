"""Neustart des Servers nach Sicherheitsupdates von Ubuntu (praxisherz-neustart.timer, jede Minute, nur wenn etwas ansteht).

Neuer Kernel oder neue Grundbibliotheken wirken erst nach einem Neustart. Ist er sicherheitsrelevant, startet Praxisherz den Server von selbst neu:
 1. Ankündigung 10 Minuten vorher auf allen offenen Seiten (core/php/Ankuendigung.php).
 2. Vor dem Neustart wird nachgesehen: Telefonat, Kartenzahlung (hooks.busy der Module), Update, Sicherung, Wiederherstellung, Paketverwaltung.
    Läuft etwas davon, wartet der Neustart höchstens 60 Minuten; danach verschwindet die Ankündigung und kommt im nächsten ruhigen Augenblick
    wieder. Spätestens nachts (3 bis 6 Uhr) bricht er nach dieser Stunde auch ein Telefonat ab, nie aber Update, Sicherung, Wiederherstellung,
    Installation und Paketverwaltung.
 3. Nach dem Start wird geprüft, ob alle Dienste laufen; das Ergebnis geht per E-Mail hinaus.
Von selbst höchstens einmal in 12 Stunden, also nie eine Schleife. Einstellung (Einrichtung → Server → Neustart): sofort (Vorgabe) | nachts | nie.

Der Stand (neustart.json) ist für die Weboberfläche lesbar; geschrieben wird nur bei Änderung. Anfragen der Weboberfläche nimmt
core/bin/praxisherz-neustart an. Tests: tests/core/test_neustart.py, dort sind alle Programme ersetzt.
"""
from __future__ import annotations

import fcntl
import json
import os
import re
import subprocess
import time
from pathlib import Path

E = os.environ.get
STATE = Path(E('PRAXISHERZ_NEUSTART_STATE', '/var/lib/praxisherz/wartung'))
NOETIG = Path(E('PRAXISHERZ_NEUSTART_NOETIG', '/run/reboot-required'))
BOOT = Path(E('PRAXISHERZ_NEUSTART_BOOT', '/proc/sys/kernel/random/boot_id'))
UPTIME = Path(E('PRAXISHERZ_NEUSTART_UPTIME', '/proc/uptime'))
DPKG = Path(E('PRAXISHERZ_NEUSTART_DPKG', '/var/lib/dpkg/lock-frontend'))
MARKE = 'neustart-offen'                          # diese Datei hält den Zeitgeber wach (Bedingung in praxisherz-neustart.service)
EINSTELLUNGEN = ('sofort', 'nachts', 'nie')
VORLAUF = 600                                     # Ankündigung vor dem Neustart
GEDULD = 3600                                     # so lange bleibt der Neustart angekündigt, wenn etwas dazwischenkommt
VERSCHIEBEN = 3600
VERSCHIEBEN_MAX = 3
ABSTAND = 12 * 3600                               # höchstens ein Neustart von selbst in dieser Zeit
NACH_START = 240                                  # so lange nach dem Start wird geprüft, ob alles läuft
# Läuft einer dieser Dienste, wird nie neu gestartet: ein Abbruch könnte Daten oder Pakete beschädigen.
VORGAENGE = {
    'praxisherz-update-anwenden.service': 'ein Update', 'praxisherz-update-start.service': 'ein Update', 'praxisherz-module-anwenden.service': 'ein Update der Module',
    'praxisherz-module-auto.service': 'ein Update der Module', 'praxisherz-sicherung.service': 'die Sicherung', 'praxisherz-sicherung-anwenden.service': 'die Sicherung',
    'praxisherz-wartung-anwenden.service': 'das Aufräumen', 'praxisherz-wartung.service': 'das Aufräumen', 'praxisherz-verbindungen-anwenden.service': 'eine Einrichtung',
    'apt-daily.service': 'ein Update von Ubuntu', 'apt-daily-upgrade.service': 'ein Update von Ubuntu', 'praxisherz-virenschutz.service': 'die Einrichtung des Virenschutzes',
    'praxisherz-uebersetzung-lokal.service': 'die Einrichtung der Übersetzung',
}


# ---- Werkzeuge ---------------------------------------------------------------------------------------------------
def _run(cmd: list[str], timeout: int = 30) -> subprocess.CompletedProcess:
    try:
        return subprocess.run(cmd, capture_output=True, text=True, timeout=timeout, env={**os.environ, 'LC_ALL': 'C.UTF-8', 'LANGUAGE': 'C'})
    except (OSError, subprocess.SubprocessError) as e:
        return subprocess.CompletedProcess(cmd, 127, '', str(e)[:200])


def laden() -> dict:
    try:
        d = json.loads((STATE / 'neustart.json').read_text(encoding='utf-8'))
    except (OSError, ValueError):
        d = {}
    return d if isinstance(d, dict) else {}


def speichern(s: dict) -> None:
    """Stand ablegen (nur bei Änderung) und den Zeitgeber wach halten, solange etwas ansteht."""
    STATE.mkdir(mode=0o755, parents=True, exist_ok=True)
    f = STATE / 'neustart.json'
    if not f.is_file() or laden() != json.loads(json.dumps(s)):
        neu = f.with_name('.neustart.json.neu')
        with open(os.open(neu, os.O_WRONLY | os.O_CREAT | os.O_TRUNC | os.O_NOFOLLOW, 0o644), 'w', encoding='utf-8') as h:
            json.dump(s, h, ensure_ascii=False)
        os.chmod(neu, 0o644)
        os.replace(neu, f)
    marke = STATE / MARKE
    if s.get('phase') or s.get('kernel') or s.get('post'):
        if not marke.exists():
            marke.touch(mode=0o644)
    else:
        marke.unlink(missing_ok=True)


class Sperre:
    """Zeitgeber und Anfrage der Weboberfläche ändern den Stand nie gleichzeitig."""

    def __enter__(self):
        STATE.mkdir(mode=0o755, parents=True, exist_ok=True)
        self.f = open(STATE / '.neustart.sperre', 'w')
        fcntl.flock(self.f, fcntl.LOCK_EX)

    def __exit__(self, *_):
        self.f.close()


def einstellung(s: dict) -> str:
    return s['einstellung'] if s.get('einstellung') in EINSTELLUNGEN else 'sofort'


def boot_id() -> str:
    try:
        return BOOT.read_text(encoding='ascii').strip()
    except OSError:
        return ''


def laeuft_seit() -> float:
    try:
        return float(UPTIME.read_text(encoding='ascii').split()[0])
    except (OSError, ValueError, IndexError):
        return 1e9


# ---- Steht einer an, und ist er wichtig für die Sicherheit? ------------------------------------------------------
def pakete() -> list[str]:
    try:
        namen = NOETIG.with_name(NOETIG.name + '.pkgs').read_text(encoding='utf-8').split()
    except OSError:
        return []
    return sorted({n for n in namen if re.fullmatch(r'[a-z0-9][a-z0-9+.:-]{0,100}', n)})[:40]


def aus_sicherheitsquelle(ausgabe: str) -> bool | None:
    """Ausgabe von „apt-cache policy <paket>“: Kommt die installierte Fassung aus einer Quelle „…-security“? None = nicht zu erkennen."""
    herkunft, drin = [], False
    for z in ausgabe.splitlines():
        if z.startswith(' *** '):
            drin = True
        elif drin and re.match(r'^ {8,}', z):
            herkunft.append(z)
        elif drin:
            break
    quellen = [z for z in herkunft if '/var/lib/dpkg/status' not in z]
    return any('-security' in z for z in quellen) if quellen else None


def sicherheitsrelevant(namen: list[str]) -> bool:
    """Im Zweifel ja: ohne Paketliste und bei jedem Paket, dessen Herkunft nicht zu erkennen ist."""
    if not namen:
        return True
    for n in namen:
        r = _run(['/usr/bin/apt-cache', 'policy', n])
        if r.returncode != 0 or aus_sicherheitsquelle(r.stdout) is not False:
            return True
    return False


# ---- Was gerade nicht gestört werden darf ------------------------------------------------------------------------
def harte_sperren() -> list[str]:
    """Vorgänge, die nie abgebrochen werden dürfen."""
    r = _run(['/usr/bin/systemctl', 'is-active', *VORGAENGE])
    zustand = r.stdout.split()
    out = {VORGAENGE[n] for n, z in zip(VORGAENGE, zustand, strict=False) if z in ('active', 'activating', 'reloading', 'deactivating')}
    try:                                              # jemand arbeitet gerade von Hand mit apt oder dpkg
        fd = os.open(DPKG, os.O_RDWR | os.O_NOFOLLOW)
        try:
            fcntl.lockf(fd, fcntl.LOCK_EX | fcntl.LOCK_NB)
        except OSError:
            out.add('die Installation von Paketen')
        finally:
            os.close(fd)
    except OSError:
        pass
    # Was nicht als Dienst läuft: von Hand gestartete Sicherung, install.sh, Wiederherstellung eines ganzen Servers.
    from . import module, update
    if update.sicherung_laeuft():
        out.add('die Sicherung')
    if update.installer_laeuft():
        out.add('die Installation von Praxisherz')
    if update.gehalten(update.STATE / '.sperre'):
        out.add('ein Update')
    if update.gehalten(module.STATE / '.sperre'):
        out.add('ein Update der Module')
    return sorted(out)


def weiche_sperren() -> list[str]:
    """Module, die „beschäftigt“ melden (Telefonat, Kartenzahlung, Verarbeitung)."""
    from . import update
    worte = {'telefon': 'ein Telefonat', 'kasse': 'eine Kartenzahlung'}
    try:
        return sorted({worte.get(m, 'ein laufender Vorgang') for m in update.busy_modules()})
    except (OSError, subprocess.SubprocessError):
        return ['ein laufender Vorgang']


def stunde(jetzt: float) -> int:
    return time.localtime(jetzt).tm_hour


# ---- Ablauf ------------------------------------------------------------------------------------------------------
def _ohne_phase(s: dict) -> dict:
    return {k: v for k, v in s.items() if k not in ('phase', 'um', 'zuerst', 'wartet_auf', 'verschoben')}


def _ankuendigen(s: dict, jetzt: float) -> dict:
    um = int(jetzt // 60 * 60) + VORLAUF + 60       # volle Minute, nie weniger als 10 Minuten
    return {**s, 'phase': 'angekuendigt', 'um': um, 'zuerst': um, 'wartet_auf': '', 'verschoben': s.get('verschoben', 0)}


def _neu_starten(s: dict, jetzt: float, von_hand: bool, starten) -> dict:
    s = {**_ohne_phase(s), 'phase': 'laeuft', 'um': int(jetzt), 'boot': boot_id(), 'von_hand': von_hand}
    if not von_hand:
        s['letzter'] = int(jetzt)
    if s.get('kernel'):
        s['kernel_zuletzt'] = int(jetzt)
    speichern(s)                                    # vor dem Neustart, sonst wüsste danach niemand davon
    os.sync()
    starten()
    return s


def reboot() -> None:
    _run(['/usr/bin/systemctl', '--no-block', 'reboot'])


def _post(s: dict, betreff: str, text: str) -> dict:
    return {**s, 'post': {'betreff': betreff, 'text': text, 'seit': int(time.time()), 'versuch': 0}}


def _verschicken(s: dict, mail) -> dict:
    """Wartende E-Mail schicken; gescheiterter Versand wird stündlich erneut versucht, höchstens einen Tag lang."""
    p, jetzt = s.get('post'), int(time.time())
    if not isinstance(p, dict) or 0 <= jetzt - p.get('versuch', 0) < 3600:
        return s
    from . import meldung
    if meldung.senden(p.get('betreff', ''), p.get('text', ''), mail) or jetzt - p.get('seit', 0) > 86400:
        return {k: v for k, v in s.items() if k != 'post'}
    return {**s, 'post': {**p, 'versuch': jetzt}}


def lauf(jetzt: float | None = None, starten=reboot, mail=None) -> dict:
    """Ein Schritt (jede Minute). Liefert den neuen Stand."""
    with Sperre():
        s = _verschicken(_schritt(laden(), time.time() if jetzt is None else jetzt, starten), mail)
        speichern(s)
        return s


def _schritt(s: dict, jetzt: float, starten) -> dict:  # noqa: C901
    if s.get('phase') == 'laeuft':
        return _nach_dem_start(s, jetzt)
    kernel = s.get('kernel') == boot_id() != ''
    if not kernel:
        s = {k: v for k, v in s.items() if k != 'kernel'}
    if not NOETIG.exists() and not kernel:
        return {k: v for k, v in _ohne_phase(s).items() if k not in ('noetig', 'seit', 'pakete', 'sicherheit', 'gemeldet')}
    namen = pakete()
    if s.get('noetig') is not True or s.get('pakete') != namen:
        s = {**s, 'noetig': True, 'seit': s.get('seit') or int(jetzt), 'pakete': namen, 'sicherheit': kernel or sicherheitsrelevant(namen)}
    if not s['sicherheit']:
        return _ohne_phase(s)                       # nur melden (Einrichtung → Server); der nächste wichtige nimmt es mit
    wahl, h = einstellung(s), stunde(jetzt)
    if wahl == 'nie':
        s = _ohne_phase(s)
        if s.get('gemeldet'):
            return s
        return _post({**s, 'gemeldet': True}, 'Neustart des Servers nötig',
                     'Sicherheitsupdates von Ubuntu wirken erst nach einem Neustart des Servers. Von selbst startet er nicht neu, so ist es eingestellt.\n\n'
                     'Bitte unter Einrichtung → Server → Neustart neu starten, am besten heute nach der Sprechstunde. Das dauert etwa 3 Minuten.')
    if jetzt - s.get('letzter', 0) < ABSTAND:
        return _ohne_phase(s)
    phase = s.get('phase', '')
    if phase == 'angekuendigt' and jetzt < s.get('um', 0):
        return s
    if phase == '':
        if wahl == 'nachts' and not 2 <= h < 5:
            return s
        return _ankuendigen(s, jetzt)
    hart, weich = harte_sperren(), weiche_sperren()
    sperren = hart + weich
    if phase == 'ruhig':
        # Ein Telefonat hält nachts nur noch den Neustart selbst auf, nicht mehr die Ankündigung.
        if hart or (weich and not 3 <= h < 5) or (wahl == 'nachts' and not 2 <= h < 5):
            return s
        return _ankuendigen(s, jetzt)
    if not sperren:
        return _neu_starten(s, jetzt, False, starten)
    if jetzt - s.get('zuerst', jetzt) >= GEDULD:
        if not hart and 3 <= h < 6:                 # eine Stunde gewartet, und es ist Nacht: jetzt
            return _neu_starten(s, jetzt, False, starten)
        return {**s, 'phase': 'ruhig', 'wartet_auf': sperren[0]}
    return {**s, 'wartet_auf': sperren[0]}


def _nach_dem_start(s: dict, jetzt: float) -> dict:
    """Läuft nach dem Neustart alles wieder? Gemeldet wird jedes Ergebnis eines Neustarts von selbst und jeder Fehler."""
    if s.get('boot') == boot_id():
        if jetzt - s.get('um', 0) < 1800:
            return s                                # der Neustart läuft noch an
        s = {**_ohne_phase(s), 'nach': {'zeit': int(jetzt), 'ok': False, 'fehler': ['Der Neustart kam nicht zustande.'], 'boot': boot_id()}}
        return _post(s, 'Neustart des Servers nicht gelungen', 'Der Server sollte neu starten, läuft aber noch. Bitte unter Einrichtung → Server → Neustart neu starten.')
    if laeuft_seit() < NACH_START:
        return s
    fehler = nicht_gestartet()
    von_hand = s.get('von_hand') is True
    nach = {'zeit': int(jetzt), 'ok': not fehler, 'fehler': klartext(fehler)}
    s = {k: v for k, v in _ohne_phase(s).items() if k not in ('boot', 'von_hand', 'kernel', 'gemeldet')} | {'nach': nach}
    if fehler:
        return _post(s, 'Nach dem Neustart läuft etwas nicht', 'Der Server wurde neu gestartet. Das läuft nicht: ' + ', '.join(klartext(fehler))
                       + '.\n\nBitte unter Einrichtung → Server → Neustart die Dienste neu starten. Hilft das nicht, rufen Sie bitte Ihre IT-Betreuung an.'
                       + '\n\nFür die IT-Betreuung: ' + ', '.join(fehler))
    if von_hand:
        return s
    return _post(s, 'Server neu gestartet', 'Praxisherz hat den Server nach Sicherheitsupdates von Ubuntu neu gestartet. Alle Dienste laufen wieder. Sie müssen nichts tun.')


def nicht_gestartet() -> list[str]:
    """Dienste, die nach dem Start nicht laufen: gescheiterte Einheiten von Praxisherz und nginx sowie Dauerdienste der Module."""
    r = _run(['/usr/bin/systemctl', 'list-units', '--failed', '--plain', '--no-legend', 'praxisherz-*', 'nginx.service'])
    out = {z.split()[0] for z in r.stdout.splitlines() if z.strip()}
    for n in ('nginx.service', 'praxisherz-core-php.service'):
        if _run(['/usr/bin/systemctl', 'is-active', n]).stdout.strip() != 'active':
            out.add(n)
    try:
        from . import module
        for dienste in module.service_states().values():
            out |= {d['name'] for d in dienste if d['aktiv'] is False}
    except (OSError, subprocess.SubprocessError, ValueError, KeyError):
        pass
    return sorted(out)[:20]


def klartext(dienste: list[str]) -> list[str]:
    """Was nicht läuft, in Worten: Name des Moduls statt des Dienstes."""
    worte = {'nginx.service': 'Webserver', 'praxisherz-core-php.service': 'Weboberfläche'}
    try:
        from . import module
        namen = {mid: str(m['module'].get('name') or mid) for mid, m in module.installed().items()}
    except (OSError, ValueError, KeyError, TypeError):
        namen = {}
    out = []
    for d in dienste:
        mid = next((m for m in sorted(namen, key=len, reverse=True) if d.startswith(f'praxisherz-{m}-') or d.startswith(f'praxisherz-{m}.')), None)
        out.append(worte.get(d) or (f'Modul {namen[mid]}' if mid else d.removeprefix('praxisherz-').rsplit('.', 1)[0]))
    return list(dict.fromkeys(out))


def nachpruefen() -> None:
    """Lief nach einem Neustart etwas nicht: noch einmal nachsehen. Läuft inzwischen alles, verschwindet die rote Meldung (Messung für „Schutz
    prüfen“, „Dienste neu starten“ und „Noch einmal prüfen“)."""
    if (laden().get('nach') or {}).get('ok') is not False:
        return
    fehler = klartext(nicht_gestartet())
    with Sperre():
        s = laden()
        nach = s.get('nach') or {}
        if nach.get('ok') is not False:
            return
        if nach.get('boot') and nach['boot'] == boot_id() and s.get('noetig'):
            fehler = nach['fehler']                 # der Neustart selbst steht noch aus
        speichern({**s, 'nach': {**nach, 'ok': not fehler, 'fehler': fehler}})


def kernel_melden(neuer: bool) -> None:
    """Aus der Messung für „Schutz prüfen“ (schutz.py): Es läuft noch ein älterer Kernel als der installierte, auch wenn Ubuntu das nicht vermerkt hat."""
    with Sperre():
        s = laden()
        # Startet der Server trotz Neustart weiter mit dem alten Kernel (Startmenü), hilft ein weiterer nicht: dann nie in Schleife.
        if neuer and s.get('kernel') != boot_id() and time.time() - s.get('kernel_zuletzt', 0) > 30 * 86400:
            speichern({**s, 'kernel': boot_id()})


# ---- Anfragen der Weboberfläche ----------------------------------------------------------------------------------
def anfrage(a: dict, jetzt: float | None = None, starten=reboot) -> bool:
    """{"art": "einstellung", "wert": …} | {"art": "verschieben"} | {"art": "sofort"[, "trotzdem": true]} | {"art": "pruefen"}.
    Weboberfläche: nur Admins (Web::restartDo). „sofort“ bricht Telefonat und Kartenzahlung nur mit „trotzdem“ ab, eine Sicherung oder ein Update nie."""
    jetzt = time.time() if jetzt is None else jetzt
    if a.get('art') == 'pruefen':
        nachpruefen()
        return True
    with Sperre():
        s = {k: v for k, v in laden().items() if k != 'prueft'}
        if a.get('art') == 'einstellung' and a.get('wert') in EINSTELLUNGEN:
            s = {**s, 'einstellung': a['wert']}
            if s.get('phase') != 'laeuft':
                s = _ohne_phase(s)                  # neu entscheiden: der nächste Schritt kündigt nach der neuen Wahl an
            s.pop('gemeldet', None)
        elif a.get('art') == 'verschieben':
            if s.get('phase') != 'angekuendigt' or s.get('verschoben', 0) >= VERSCHIEBEN_MAX:
                return False
            um = max(int(s.get('um', 0)), int(jetzt)) + VERSCHIEBEN
            s = {**s, 'um': um, 'zuerst': um, 'wartet_auf': '', 'verschoben': s.get('verschoben', 0) + 1}
        elif a.get('art') == 'sofort':
            s.pop('abgelehnt', None)
            speichern({**s, 'prueft': int(jetzt)})      # die Seite wartet auf die Antwort
            hart = harte_sperren()
            sperren = hart or ([] if a.get('trotzdem') is True else weiche_sperren())
            if sperren:
                speichern({**s, 'abgelehnt': {'zeit': int(jetzt), 'grund': sperren[0], 'trotzdem': not hart}})
                return False
            _neu_starten(s, jetzt, True, starten)
            return True
        else:
            return False
        s.pop('abgelehnt', None)
        s.pop('prueft', None)
        speichern(s)
        return True
