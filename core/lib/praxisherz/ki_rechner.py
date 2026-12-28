"""Praxisherz: KI-Rechner im Praxisnetz ein- und ausschalten (Wunsch des Nutzers 19.12.2026, Entwurf B: eigene Karte je Rechner).

Ein „Rechner“ sind alle eigenen KI-Server (Art lokal) mit derselben Adresse, z. B. Ollama auf Port 11434 und Whisper auf Port 8000.
- Einschalten: Wake-on-LAN an die MAC-Adresse der Anbieter (ki_zeiten.wecken), von Hand oder zu Beginn der Praxiszeit (ki_zeiten.Wecker).
- Ausschalten: per SSH als Benutzer `ph-aus` mit einem eigenen Schlüssel des KI-Dienstes. Auf dem KI-Rechner ist der Schlüssel so eingetragen
  (`command=…,restrict` in authorized_keys), dass er nur `systemctl poweroff` auslösen kann – keine Anmeldung, keine anderen Befehle.
- Automatisch aus (Einstellung je Rechner): frühestens NACHLAUF nach dem Ende der Praxiszeit, nur wenn kein Auftrag für den Rechner wartet oder
  läuft und nur einmal am Tag. Aufträge, die heute ohnehin nicht mehr gehen (ki.schlange_schritt), halten ihn nicht an.
- Von Hand heruntergefahren: bis zum nächsten Tag bzw. bis er wieder läuft weckt ihn auch die Warteschlange nicht.
- Befehle von der Seite der Basis kommen als Datei /var/spool/praxisherz/ki/_rechner/befehl.json (geschrieben vom root-Dienst verbindungen.py,
  Ordner gehört ph-ki; „_“ passt auf keine Modulkennung, wird also nie als Ausgang gelesen); der Stand steht in
  STATE/rechner.json (0644, ohne Inhalte: Adresse, an/aus, wartende Aufträge, Zeiten, öffentlicher Schlüssel).
"""
from __future__ import annotations

import json
import os
import socket
import subprocess
import time
import urllib.parse
from datetime import datetime
from pathlib import Path

from . import dateien, ki_zeiten

NUTZER = 'ph-aus'
NACHLAUF = 300          # Sekunden nach Praxisende, bevor automatisch ausgeschaltet wird
BEFEHL_ALTER = 120      # ältere Befehle verwerfen (z. B. nach einem Neustart des Dienstes)
AUS_FRIST = 180         # so lange darf das Herunterfahren dauern, danach gilt es als nicht angekommen
EIN_FRIST = 300         # so lange darf der Rechner nach dem Weckruf brauchen, bis die KI antwortet
WEG = ('timed out', 'No route to host', 'Connection refused', 'Network is unreachable')


def host_port(a: dict) -> tuple[str, int]:
    u = urllib.parse.urlsplit(str(a.get('url') or ''))
    try:
        port = u.port or (443 if u.scheme == 'https' else 80)
    except ValueError:
        port = 80
    return (u.hostname or '').lower(), port


def gruppen(anbieter: list) -> dict:
    """{Adresse: [Anbieter]} für eigene Server."""
    out: dict = {}
    for a in anbieter:
        if isinstance(a, dict) and a.get('art') == 'lokal':
            h, _ = host_port(a)
            if h:
                out.setdefault(h, []).append(a)
    return out


def mac(gruppe: list) -> str:
    return next((a.get('wol') for a in gruppe if a.get('wol')), '')


def fenster_heute(gruppe: list, z: dict | None, now: float) -> tuple[float, float] | None:
    """Frühester Beginn und spätestes Ende der Praxiszeit-Fenster der zeitgebundenen Anbieter heute (Unix-Zeit)."""
    tag = datetime.fromtimestamp(now, ki_zeiten.ZONE).date()
    f = [ki_zeiten.fenster(a, z, tag) for a in gruppe if ki_zeiten.zeitgebunden(a, z)]
    f = [x for x in f if x]
    return (min(x[0] for x in f).timestamp(), max(x[1] for x in f).timestamp()) if f else None


def erreichbar(host: str, port: int, zeit: float = 1.0) -> bool:
    try:
        with socket.create_connection((host, port), timeout=zeit):
            return True
    except OSError:
        return False


def schluessel(ordner: Path, lauf=subprocess.run) -> str:
    """Öffentlicher Teil des SSH-Schlüssels (wird beim ersten Mal erzeugt)."""
    ordner.mkdir(mode=0o700, parents=True, exist_ok=True)
    geheim = ordner / 'id_ed25519'
    if not geheim.exists():
        lauf(['ssh-keygen', '-q', '-t', 'ed25519', '-N', '', '-C', 'praxisherz-ki', '-f', str(geheim)], check=True, capture_output=True, timeout=30)
    return (ordner / 'id_ed25519.pub').read_text(encoding='utf-8').strip()


def ausschalten(host: str, ordner: Path, lauf=subprocess.run) -> tuple[bool, str]:
    """Per SSH herunterfahren. Der Rechner trennt die Verbindung dabei oft selbst (Rückgabe 255 mit „closed“) – das zählt als Erfolg."""
    befehl = ['ssh', '-F', '/dev/null', '-i', str(ordner / 'id_ed25519'), '-o', 'BatchMode=yes', '-o', 'ConnectTimeout=8',
              '-o', 'StrictHostKeyChecking=accept-new', '-o', f'UserKnownHostsFile={ordner / "known_hosts"}', '-o', 'LogLevel=ERROR',
              f'{NUTZER}@{host}', 'poweroff']
    try:
        r = lauf(befehl, capture_output=True, text=True, timeout=30)
    except (OSError, subprocess.TimeoutExpired) as e:
        return False, f'SSH nicht möglich: {e}'
    fehler = (r.stderr or '').strip()
    if r.returncode == 0 or (r.returncode == 255 and 'closed' in fehler.lower()):
        return True, 'Wird heruntergefahren.'
    if 'Permission denied' in fehler:
        return False, 'Der Rechner kennt den Schlüssel von Praxisherz nicht (Einrichtung auf dem KI-Rechner fehlt).'
    if 'Host key verification failed' in fehler or 'REMOTE HOST IDENTIFICATION' in fehler:
        return False, 'Der Rechner meldet sich mit einem anderen Schlüssel als beim ersten Mal (neu installiert?).'
    if any(w in fehler for w in WEG):
        return False, 'Der Rechner ist nicht erreichbar (aus oder noch beim Starten).'
    return False, (fehler.splitlines()[-1] if fehler else f'SSH endete mit {r.returncode}.')[:200]


class Steuerung:
    def __init__(self, ordner: Path, befehle: Path, lauf=subprocess.run, sende=None, pruefen=erreichbar):
        self.ordner = ordner
        self.befehle = befehle
        self.lauf = lauf
        self.sende = sende
        self.pruefen = pruefen
        self.aus_am: dict = {}        # Adresse → Tag (ISO), an dem automatisch ausgeschaltet wurde
        self.letzte: dict = {}        # Adresse → {zeit, was, ok, meldung}
        self.hand_aus: dict = {}      # Adresse → Zeit, zu der er von Hand heruntergefahren wurde
        self.vorgang: dict = {}       # Adresse → ('ein' | 'aus', Beginn): läuft gerade, bis der Rechner wirklich an bzw. aus ist

    def _merken(self, host: str, was: str, ok: bool, meldung: str, now: float, log) -> None:
        self.letzte[host] = {'zeit': int(now), 'was': was, 'ok': ok, 'meldung': meldung}
        log(f'KI-Rechner {host}: {was} – {meldung}')

    def befehl(self, cfg: dict, now: float, log=print) -> None:
        p = self.befehle / 'befehl.json'
        try:
            d = json.loads(p.read_text(encoding='utf-8'))
        except (OSError, ValueError):
            return
        finally:
            p.unlink(missing_ok=True)
        g = gruppen(cfg.get('anbieter') or [])
        host = str(d.get('host') or '') if isinstance(d, dict) else ''
        if host not in g or now - float(d.get('zeit') or 0) > BEFEHL_ALTER:
            return
        if d.get('tun') == 'ein':
            self.hand_aus.pop(host, None)
            m = mac(g[host])
            if not m:
                self._merken(host, 'ein', False, 'Zum Einschalten fehlt die MAC-Adresse des Rechners (Einrichtung → Verbindungen → KI, beim Anbieter).', now, log)
                return
            try:
                ki_zeiten.wecken(m, self.sende)
                self._merken(host, 'ein', True, 'Weckruf gesendet.', now, log)
                self.vorgang[host] = ('ein', now)
            except OSError as e:
                self._merken(host, 'ein', False, f'Weckruf nicht möglich: {e.strerror or e}', now, log)
        elif d.get('tun') == 'aus':
            an = any(self.pruefen(host, host_port(a)[1]) for a in g[host])
            ok, meldung = ausschalten(host, self.ordner / 'ssh', self.lauf)
            if not ok and not an and 'nicht erreichbar' in meldung:
                if self.vorgang.get(host, ('',))[0] == 'ein':
                    meldung = 'Der Rechner startet gerade noch. Bitte herunterfahren, sobald er läuft.'
                else:
                    ok, meldung = True, 'Der Rechner ist schon aus.'
                    self.vorgang.pop(host, None)
            elif ok:
                self.vorgang[host] = ('aus', now)
            self._merken(host, 'aus', ok, meldung, now, log)
            if ok:
                self.hand_aus[host] = now
        self._nachtragen(host, now)

    def erledigt(self, host: str, an: bool, now: float) -> None:
        """Eine Fehlermeldung bleibt nur, solange sie noch etwas sagt: nicht mehr, wenn der Rechner inzwischen an bzw. aus ist, und nicht am nächsten Tag."""
        x = self.letzte.get(host)
        if not x or x['ok']:
            return
        tag = [datetime.fromtimestamp(t, ki_zeiten.ZONE).date() for t in (x['zeit'], now)]
        if tag[0] != tag[1] or an is (x['was'] == 'ein'):
            del self.letzte[host]

    def lage(self, host: str, an: bool, now: float, log=print) -> str:
        """an | aus | startet | faehrt: der wirkliche Zustand. Ein laufender Vorgang endet, sobald er sichtbar geklappt hat oder die Frist um ist."""
        art, seit = self.vorgang.get(host, ('', 0.0))
        if art == 'aus':
            if not an:
                del self.vorgang[host]
                self._merken(host, 'aus', True, 'Ist ausgeschaltet.', now, log)
            elif now - seit > AUS_FRIST:
                del self.vorgang[host]
                self._merken(host, 'aus', False, 'Läuft noch: Das Herunterfahren hat nicht geklappt.', now, log)
            else:
                return 'faehrt'
        elif art == 'ein':
            if an:
                del self.vorgang[host]
                self._merken(host, 'ein', True, 'Läuft.', now, log)
            elif now - seit > EIN_FRIST:
                del self.vorgang[host]
                self._merken(host, 'ein', False, 'Hat sich nach dem Weckruf nicht gemeldet (Wake-on-LAN am Rechner und MAC-Adresse prüfen).', now, log)
            else:
                return 'startet'
        return 'an' if an else 'aus'

    def _nachtragen(self, host: str, now: float) -> None:
        """Nach einem Knopfdruck Meldung und Zustand gleich in den Stand schreiben (der volle Stand folgt mit dem nächsten Schritt)."""
        ziel = self.ordner / 'rechner.json'
        try:
            stand = json.loads(ziel.read_text(encoding='utf-8'))
            r = stand['rechner'][host]
        except (OSError, ValueError, KeyError, TypeError):
            return
        r['letzte'] = self.letzte.get(host)
        art = self.vorgang.get(host, ('',))[0]
        r['lage'] = {'ein': 'startet', 'aus': 'faehrt'}.get(art, r.get('lage') or ('an' if r.get('an') else 'aus'))
        self._schreiben(stand)

    def _schreiben(self, stand: dict) -> None:
        ziel = self.ordner / 'rechner.json'
        text = json.dumps(stand, ensure_ascii=False)
        try:
            if ziel.read_text(encoding='utf-8') == text:
                return                    # nichts Neues: alle 30 Sekunden nichts auf die Platte
        except (OSError, ValueError):
            pass
        neu = ziel.with_name('.rechner.json.neu')
        neu.write_text(text, encoding='utf-8')
        os.chmod(neu, 0o644)
        os.replace(neu, ziel)

    def ruhe(self, cfg: dict) -> set:
        """Kennungen der Anbieter, deren Rechner von Hand heruntergefahren wurde (nicht wecken)."""
        return {a['id'] for host, g in gruppen(cfg.get('anbieter') or []).items() if host in self.hand_aus for a in g}

    def schritt(self, cfg: dict, wartend: dict, laufend: set, now: float, log=print, wach: dict | None = None) -> dict:
        """Automatisch ausschalten, Stand schreiben. wartend = {Anbieter-Kennung: Zahl}, laufend = Kennungen mit laufenden Aufträgen,
        wach = der Teil der wartenden, der den Rechner nach Praxisende noch anhält (ohne Angabe: alle)."""
        wach = wartend if wach is None else wach
        z = cfg.get('zeiten')
        einst = cfg.get('rechner') if isinstance(cfg.get('rechner'), dict) else {}
        try:
            oeffentlich = schluessel(self.ordner / 'ssh', self.lauf)
        except (OSError, subprocess.SubprocessError) as e:
            oeffentlich = ''
            log(f'SSH-Schlüssel nicht erzeugt: {e}')
        stand: dict = {'schluessel': oeffentlich, 'nutzer': NUTZER, 'rechner': {}}
        heute = datetime.fromtimestamp(now, ki_zeiten.ZONE).date().isoformat()
        for host, g in gruppen(cfg.get('anbieter') or []).items():
            an = any(self.pruefen(host, host_port(a)[1]) for a in g)
            ids = {a['id'] for a in g}
            n = sum(wartend.get(i, 0) for i in ids)
            aus = self.hand_aus.get(host)
            if aus is not None and ((an and now - aus > 180) or datetime.fromtimestamp(aus, ki_zeiten.ZONE).date().isoformat() != heute):
                del self.hand_aus[host]
            if host not in self.vorgang:
                self.erledigt(host, an, now)
            f = fenster_heute(g, z, now)
            auto = (einst.get(host) or {}).get('aus') is True
            if (auto and an and f and now >= f[1] + NACHLAUF and not sum(wach.get(i, 0) for i in ids) and not (ids & laufend) and self.aus_am.get(host) != heute):
                ok, meldung = ausschalten(host, self.ordner / 'ssh', self.lauf)
                self._merken(host, 'automatisch aus', ok, meldung, now, log)
                if ok:
                    self.vorgang[host] = ('aus', now)
                self.aus_am[host] = heute       # auch bei Fehlschlag nur einmal am Tag versuchen
            stand['rechner'][host] = {
                'an': an, 'lage': self.lage(host, an, now, log), 'wartend': n, 'anbieter': sorted(a.get('name', '') for a in g), 'mac': mac(g), 'aus': auto,
                'heute_an': int(f[0]) if f else None, 'heute_aus': int(f[1]) if f else None, 'letzte': self.letzte.get(host)}
        self._schreiben(stand)
        return stand


def befehl_schreiben(ordner: Path, host: str, tun: str, now: float | None = None) -> None:
    """Vom root-Dienst: Auftrag an den KI-Dienst (der hat den SSH-Schlüssel)."""
    if tun not in ('ein', 'aus') or not host:
        raise ValueError('Befehl unbekannt.')
    # Der Ordner gehört dem KI-Dienst: nie in eine dort untergeschobene Datei oder durch einen Verweis schreiben.
    dateien.schreiben(ordner, 'befehl.json', json.dumps({'host': host, 'tun': tun, 'zeit': now or time.time()}).encode('utf-8'), 0o644)
