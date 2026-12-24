"""SMS über einen USB-Stick mit SIM-Karte am Server. Vorgesehen sind zwei (Wunsch des Nutzers 24.12.2026: „beide zulassen“): Sticks mit dem Modem
Quectel EC25 (dieser Teil) und der Huawei/Brovi E3372-325 (sms_hilink.py). Das Einrichten hier unten gilt für beide.

Quectel EC25 (USB-Kennung 2c7c:0125; das EG25-G meldet sich genauso): Angesprochen wird er über den ModemManager von Ubuntu (D-Bus,
org.freedesktop.ModemManager1): Der kümmert sich um Treiber, Zeichensatz und lange SMS. Andere Sticks, die ModemManager mit SMS kennt, gehen
ebenso, sind aber nicht vorgesehen. Gemeinsames steht in sms_geraet.py.

Einrichten (root, `praxisherz-verbindungen sms-stick`, eigene Einheit über systemd-run wie beim Virenschutz): Pakete modemmanager, python3-dbus
und usb-modeswitch, fehlende USB-Treiber des Kernels, eine Freigabe (polkit) nur für den Dienst ph-nachrichten. Für den E3372-325: eine Regel, die ihn
nach dem Einstecken zur Netzwerkkarte umschaltet (`umschalten`), und eine Netzwerkeinstellung nur mit Adresse, ohne Route und Namensserver.
Stand: STATE/sms-stick.json der Verbindungen.
Die SIM-Karte darf keine PIN verlangen: Eine falsche PIN würde die Karte nach drei Versuchen sperren, deshalb gibt Praxisherz nie eine ein.
"""
from __future__ import annotations

import hashlib
import json
import os
import subprocess
import time
from pathlib import Path

from . import sms_hilink
from .sms_geraet import Fehler, Unterwegs, als_zeit

E = os.environ.get
MM = 'org.freedesktop.ModemManager1'
WURZEL = '/org/freedesktop/ModemManager1'
MODEM, NACHRICHTEN, NETZ, SMS = f'{MM}.Modem', f'{MM}.Modem.Messaging', f'{MM}.Modem.Modem3gpp', f'{MM}.Sms'
SENDEFRIST = 60                 # so lange darf das Netz eine SMS annehmen
STAND = Path(E('PRAXISHERZ_STICK_STAND', '/var/lib/praxisherz/verbindungen/sms-stick.json'))
AUFTRAG = Path(E('PRAXISHERZ_STICK_AUFTRAG', '/var/lib/praxisherz/verbindungen/sms-stick-auftrag.json'))
REGEL = Path(E('PRAXISHERZ_STICK_REGEL', '/etc/polkit-1/rules.d/50-praxisherz-sms.rules'))
PROGRAMM = E('PRAXISHERZ_STICK_PROGRAMM', '/opt/praxisherz/core/current/bin/praxisherz-verbindungen')
TROCKEN = E('PRAXISHERZ_STICK_TROCKEN', '') == '1'      # Tests: keine Systembefehle
PAKETE = ['modemmanager', 'python3-dbus', 'usb-modeswitch']
TREIBER = ('option', 'qmi_wwan', 'cdc_ether', 'rndis_host')
WURZEL_ETC = Path(E('PRAXISHERZ_STICK_ETC', '/etc'))
EINHEIT = 'praxisherz-sms-stick'
REGEL_TEXT = f"""// Praxisherz: Nur der Nachrichten-Dienst darf über den USB-Stick SMS senden und lesen.
polkit.addRule(function(action, subject) {{
    if (subject.user === 'ph-nachrichten' && (action.id === '{MM}.Messaging' || action.id === '{MM}.Device.Control')) return polkit.Result.YES;
}});
"""

UMSCHALTER = 'praxisherz-sms-stick-umschalten.service'


def _dateien() -> dict[str, str]:
    """Für den E3372-325 (Kennung 3566) und, was die Netzwerkkarte betrifft, ältere Huawei-Sticks (12d1)."""
    netz = {f'systemd/network/05-praxisherz-sms-stick-{k}.network': f"""# Praxisherz: USB-Stick für SMS. Nur eine Adresse, kein Weg ins Internet über den Stick.
[Match]
Property=ID_VENDOR_ID={k}

[Link]
RequiredForOnline=no

[Network]
DHCP=ipv4
LinkLocalAddressing=no
IPv6AcceptRA=no

[DHCPv4]
UseRoutes=no
UseGateway=no
UseDNS=no
UseNTP=no
UseDomains=no
UseHostname=no
SendHostname=no
RouteMetric=4000
""" for k in ('3566', '12d1')}
    return netz | {
        'udev/rules.d/40-praxisherz-sms-stick.rules': f"""# Praxisherz: Huawei/Brovi E3372-325 nach dem Einstecken zur Netzwerkkarte umschalten; der ModemManager lässt ihn in Ruhe.
ATTRS{{idVendor}}=="3566", ENV{{ID_MM_DEVICE_IGNORE}}="1"
ACTION=="add", SUBSYSTEM=="usb", ENV{{DEVTYPE}}=="usb_device", ATTR{{idVendor}}=="3566", TAG+="systemd", ENV{{SYSTEMD_WANTS}}+="{UMSCHALTER}"
""",
        f'systemd/system/{UMSCHALTER}': f"""# Praxisherz: USB-Stick für SMS zur Netzwerkkarte umschalten (sms_stick.py)
[Unit]
Description=Praxisherz SMS-Stick umschalten
StartLimitIntervalSec=600
StartLimitBurst=5

[Service]
Type=oneshot
ExecStart={PROGRAMM} sms-stick-umschalten
TimeoutStartSec=180
"""}


class Dbus(Exception):
    """Fehler des ModemManagers; name = Kennung auf dem D-Bus."""

    def __init__(self, name: str) -> None:
        super().__init__(name)
        self.name = name


class Bus:
    """Schmale Hülle um python3-dbus (Tests setzen eine nachgestellte ein)."""

    def __init__(self) -> None:
        try:
            import dbus
        except ImportError:
            raise Fehler('Der USB-Stick ist noch nicht eingerichtet (Einrichtung → Verbindungen → SMS → „Stick einrichten“).', True) from None
        self.dbus = dbus
        try:
            self.bus = dbus.SystemBus()
        except dbus.exceptions.DBusException:
            raise Fehler('Der Systemdienst für den USB-Stick ist nicht erreichbar.', True) from None

    def rufen(self, pfad: str, schnittstelle: str, methode: str, *werte, frist: float = 25):
        try:
            return self.bus.get_object(MM, pfad, introspect=False).get_dbus_method(methode, schnittstelle)(*werte, timeout=frist)
        except self.dbus.exceptions.DBusException as e:
            raise Dbus(e.get_dbus_name() or '') from None

    def text(self, werte: dict):
        return self.dbus.Dictionary({k: self.dbus.String(v) for k, v in werte.items()}, signature='sv')


def _modem(bus: Bus) -> tuple[str, dict]:
    """(Pfad, Eigenschaften je Schnittstelle) des Sticks, bereit zum Senden. Wirft Fehler mit dem, was zu tun ist."""
    try:
        alle = bus.rufen(WURZEL, 'org.freedesktop.DBus.ObjectManager', 'GetManagedObjects')
    except Dbus as e:
        if e.name.endswith(('ServiceUnknown', 'NameHasNoOwner', 'NoServer')):
            raise Fehler('Der USB-Stick ist noch nicht eingerichtet (Einrichtung → Verbindungen → SMS → „Stick einrichten“).', True) from None
        raise Fehler('Der Dienst für den USB-Stick antwortet nicht.', True) from None
    modems = sorted((str(p), i) for p, i in alle.items() if MODEM in i)
    if not modems:
        raise Fehler('Kein USB-Stick gefunden. Bitte prüfen: Steckt er am Server, und ist er bei einer virtuellen Maschine an sie durchgereicht?', True)
    pfad, i = next((m for m in modems if NACHRICHTEN in m[1]), modems[0])
    p = i[MODEM]
    if int(p.get('UnlockRequired', 1)) not in (0, 1, 3, 5):     # 3 und 5: nur die zweite PIN, sie stört nicht
        raise Fehler('Die SIM-Karte im Stick verlangt eine PIN. Bitte die Karte in ein Handy stecken und dort die PIN-Abfrage ausschalten.', True)
    if int(p.get('State', 0)) == -1:
        raise Fehler('Der USB-Stick findet keine SIM-Karte.' if int(p.get('StateFailedReason', 0)) == 2 else
                     'Der USB-Stick meldet eine Störung. Bitte einmal aus- und wieder einstecken.', True)
    if NACHRICHTEN not in i:
        raise Fehler('Dieser USB-Stick kann keine SMS verschicken oder startet noch.', True)
    if int(p.get('State', 0)) == 3:                             # ausgeschaltet (nach jedem Neustart des Servers)
        try:
            bus.rufen(pfad, MODEM, 'Enable', True, frist=60)
        except Dbus:
            raise Fehler('Der USB-Stick ließ sich nicht einschalten.', True) from None
        raise Fehler('Der USB-Stick meldet sich gerade im Mobilfunknetz an.', True)
    if int(p.get('State', 0)) < 8:
        raise Fehler('Der USB-Stick ist nicht im Mobilfunknetz angemeldet (Empfang, SIM-Karte und Vertrag prüfen).', True)
    return pfad, i


def zustand(c: dict, bus: Bus | None = None) -> dict:
    _, i = _modem(bus or Bus())
    signal = i[MODEM].get('SignalQuality') or (0, False)
    return {'name': ' '.join(str(i[MODEM].get(k) or '') for k in ('Manufacturer', 'Model')).strip()[:60],
            'netz': str((i.get(NETZ) or {}).get('OperatorName') or '')[:40], 'signal': int(signal[0])}


GRUENDE = {'NoNetwork': 'Der USB-Stick hat kein Mobilfunknetz.', 'NetworkTimeout': 'Das Mobilfunknetz hat nicht geantwortet.',
           'SimFailure': 'Die SIM-Karte im Stick meldet einen Fehler.',
           'MemoryFull': 'Der Speicher des Sticks ist voll.', 'NetworkNotAllowed': 'Das Mobilfunknetz lässt diese SIM-Karte nicht zu.',
           'Unauthorized': 'Der Dienst darf den USB-Stick nicht benutzen. Bitte „Stick einrichten“ noch einmal ausführen.'}


def _grund(name: str) -> str:
    return next((t for k, t in GRUENDE.items() if k in name), 'Der USB-Stick konnte die SMS nicht verschicken. Bitte SIM-Karte, Netz und Tarif prüfen.')


def _alle(bus: Bus, modem: str) -> list[tuple[str, dict]]:
    aus = []
    for p in bus.rufen(modem, NACHRICHTEN, 'List'):
        try:
            aus.append((str(p), bus.rufen(str(p), 'org.freedesktop.DBus.Properties', 'GetAll', SMS)))
        except Dbus:
            continue                    # inzwischen gelöscht
    return aus


def _weg(bus: Bus, modem: str, sms: str) -> None:
    try:
        bus.rufen(modem, NACHRICHTEN, 'Delete', bus.dbus.ObjectPath(sms))
    except Dbus:
        pass


def senden(c: dict, kid: str, an: str, text: str, *, offen: bool, alter: float, eilig: bool, warten: float | None = None, bus: Bus | None = None) -> tuple[bool, str]:
    """Eine SMS verschicken: (verschickt, Grund). offen = ein früherer Lauf brach ab: Dann entscheidet, was der Stick noch über sie weiß."""
    bus = bus or Bus()
    modem, _ = _modem(bus)
    pfad = ''
    try:
        if offen:
            alt = [(p, int(s.get('State', 0))) for p, s in _alle(bus, modem) if int(s.get('PduType', 0)) == 2 and str(s.get('Number', '')) == an and str(s.get('Text', '')) == text]
            if not alt:
                raise Fehler('Der USB-Stick wurde während des Versands unterbrochen; ob die SMS hinausging, ist unklar.')
            pfad, stand = alt[-1]
            if stand == 5:
                _weg(bus, modem, pfad)
                return True, ''
            if stand == 4:
                raise Unterwegs
        else:
            pfad = str(bus.rufen(modem, NACHRICHTEN, 'Create', bus.text({'number': an, 'text': text})))
    except Dbus as e:
        if offen:
            raise Fehler('Der USB-Stick antwortet nicht.') from None
        return False, _grund(e.name)
    try:
        bus.rufen(pfad, SMS, 'Send', frist=SENDEFRIST)
    except Dbus as e:
        if e.name.endswith(('NoReply', 'Timeout', 'TimedOut', 'Disconnected', 'ServiceUnknown')):
            raise Unterwegs from None   # vielleicht hinaus: der nächste Lauf fragt den Stick
        _weg(bus, modem, pfad)
        return False, _grund(e.name)
    _weg(bus, modem, pfad)
    return True, ''


def eingang(c: dict, von: float, bus: Bus | None = None) -> list[dict]:
    """Empfangene SMS auf dem Stick, älteste zuerst (unvollständige lange SMS erst, wenn alle Teile da sind)."""
    bus = bus or Bus()
    modem, _ = _modem(bus)
    aus = []
    try:
        for p, s in _alle(bus, modem):
            if int(s.get('State', 0)) != 3 or int(s.get('PduType', 1)) != 1:
                continue
            text, nr = str(s.get('Text') or ''), str(s.get('Number') or '')
            z = als_zeit(s.get('Timestamp')) or time.time()
            aus.append({'von': nr, 'text': text, 'zeit': z, 'pfad': p, 'modem': modem,
                        'schluessel': f'{s.get("Timestamp")}|{nr}|{hashlib.sha256(text.encode()).hexdigest()}'})
    except Dbus:
        raise Fehler('Die empfangenen SMS ließen sich nicht vom Stick lesen.') from None
    return sorted(aus, key=lambda x: x['zeit'])


def loeschen(c: dict, x: dict, bus: Bus | None = None) -> None:
    _weg(bus or Bus(), x['modem'], x['pfad'])


# ---- Einrichten (root) ------------------------------------------------------------------------------------------------------------------------

def _schreiben(pfad: Path, inhalt: str, modus: int) -> None:
    pfad.parent.mkdir(mode=0o755, parents=True, exist_ok=True)
    tmp = pfad.with_name('.' + pfad.name + '.neu')
    fd = os.open(tmp, os.O_WRONLY | os.O_CREAT | os.O_TRUNC | os.O_NOFOLLOW, modus)
    with os.fdopen(fd, 'w', encoding='utf-8') as f:
        f.write(inhalt)
    os.chmod(tmp, modus)
    os.replace(tmp, pfad)


def stand() -> dict:
    try:
        s = json.loads(STAND.read_text(encoding='utf-8'))
        return s if isinstance(s, dict) else {}
    except (OSError, ValueError):
        return {}


def _stand_setzen(zustand: str, meldung: str = '') -> None:
    _schreiben(STAND, json.dumps({'zustand': zustand, 'meldung': meldung[:300], 'zeit': int(time.time())}, ensure_ascii=False), 0o644)


def _system(befehl: list[str], zeit: int = 900, pflicht: bool = True) -> bool:
    if TROCKEN:
        with open(STAND.with_name('sms-stick-befehle.log'), 'a', encoding='utf-8') as f:
            f.write(' '.join(befehl) + '\n')
        return True
    r = subprocess.run(befehl, timeout=zeit, capture_output=True, text=True, check=False,
                       env={'PATH': '/usr/sbin:/usr/bin:/sbin:/bin', 'DEBIAN_FRONTEND': 'noninteractive', 'LANG': 'C.UTF-8'})
    if r.returncode != 0 and pflicht:
        letzte = (r.stderr or r.stdout).strip().splitlines()[-1:] or ['ohne Meldung']
        raise Fehler(f'{befehl[0]} scheiterte: {letzte[0][:200]}')
    return r.returncode == 0


def auftrag(entfernen: bool) -> str:
    """Von verbindungen.dispatch: Auftrag ablegen und in eigener Einheit ausführen lassen (kehrt sofort zurück)."""
    s = stand()
    if s.get('zustand') == 'laeuft' and time.time() - s.get('zeit', 0) < 1800:
        raise Fehler('Der USB-Stick wird gerade eingerichtet. Bitte warten, bis das fertig ist.')
    _schreiben(AUFTRAG, json.dumps({'entfernen': entfernen}), 0o600)
    _stand_setzen('laeuft')
    if not TROCKEN:
        subprocess.run(['systemd-run', '--no-block', '--collect', '--quiet', f'--unit={EINHEIT}', '--property=TimeoutStartSec=1800', '--service-type=oneshot',
                        PROGRAMM, 'sms-stick'], check=False, timeout=30, capture_output=True)
    return 'Die Programme für den Stick werden entfernt.' if entfernen else 'Der Stick wird eingerichtet. Das dauert ein bis drei Minuten.'


def einrichten() -> None:
    _system(['apt-get', 'update', '-q'], pflicht=False)
    _system(['apt-get', 'install', '-y', '-q', '--no-install-recommends', *PAKETE])
    # Schlanke Kernel virtueller Maschinen bringen die Treiber für Mobilfunk-Sticks nicht mit
    if TROCKEN or not all(_system(['modinfo', x], pflicht=False) for x in TREIBER):
        if not _system(['apt-get', 'install', '-y', '-q', f'linux-modules-extra-{os.uname().release}'], pflicht=False):
            raise Fehler('Die Treiber für Mobilfunk-Sticks fehlen in diesem Kernel und ließen sich nicht nachladen.')
        _system(['apt-get', 'install', '-y', '-q', 'linux-image-extra-virtual'], pflicht=False)      # damit sie nach einem Kernel-Update wieder da sind
    for treiber in TREIBER:
        _system(['modprobe', treiber], zeit=60, pflicht=False)
    _schreiben(REGEL, REGEL_TEXT, 0o644)
    for name, inhalt in _dateien().items():
        _schreiben(WURZEL_ETC / name, inhalt, 0o644)
    _neu_laden()
    _system(['systemctl', 'enable', 'ModemManager.service'], zeit=60)
    _system(['systemctl', 'restart', 'ModemManager.service'], zeit=60)
    if sms_hilink.steckt():             # steckt schon: jetzt umschalten, sonst erst beim nächsten Einstecken
        umschalten()


def _neu_laden() -> None:
    _system(['systemctl', 'daemon-reload'], zeit=60)
    _system(['udevadm', 'control', '--reload'], zeit=60, pflicht=False)
    _system(['networkctl', 'reload'], zeit=60, pflicht=False)


def umschalten(pause: float = 1.0) -> bool:
    """Der E3372-325 meldet sich nach dem Einstecken zuerst als Laufwerk. Erst der Umschaltbefehl, dann ein Neustart des Anschlusses; nach zwei
    Runden ist Schluss. Meldet er sich danach neu, stößt udev denselben Dienst an: Ist die Netzwerkkarte da, endet er sofort."""
    befehle = (None, '-J', '-R', '-J', '-R')
    for b in befehle:
        if b:
            _system(['usb_modeswitch', '-v', '3566', '-p', '2001', b], zeit=60, pflicht=False)
        for _ in range(8 if b is None else 15):
            name = sms_hilink.schnittstelle()
            if name:
                _system(['networkctl', 'reconfigure', name], zeit=60, pflicht=False)
                return True
            if TROCKEN:
                break
            time.sleep(pause)
        if not sms_hilink.steckt():
            return False
    print('sms-stick: Der Huawei-Stick meldet sich nicht als Netzwerkkarte.', flush=True)
    return False


def entfernen() -> None:
    REGEL.unlink(missing_ok=True)
    for name in _dateien():
        (WURZEL_ETC / name).unlink(missing_ok=True)
    _neu_laden()
    _system(['systemctl', 'disable', '--now', 'ModemManager.service'], zeit=60, pflicht=False)


def ausfuehren() -> int:
    try:
        weg = json.loads(AUFTRAG.read_text(encoding='utf-8')).get('entfernen') is True
    except (OSError, ValueError, AttributeError):
        return 0
    AUFTRAG.unlink(missing_ok=True)
    try:
        if weg:
            entfernen()
            _stand_setzen('aus')
        else:
            einrichten()
            _stand_setzen('bereit')
    except (Fehler, OSError, subprocess.SubprocessError) as e:
        _stand_setzen('fehler', str(e))
    from . import verbindungen
    verbindungen.view(verbindungen.load())
    return 0
