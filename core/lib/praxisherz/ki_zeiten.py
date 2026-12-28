"""Praxisherz: Zeiten eines eigenen KI-Servers, der nur zu den Praxiszeiten läuft (Wunsch des Nutzers 17.12.2026).

Ein Anbieter mit `zeiten` = 'praxis' gilt als wach von `vorlauf` Minuten vor dem ersten Beginn der Sprechzeiten des Tages bis zu ihrem letzten
Ende (Mittagspause eingeschlossen). Grundlage sind die Öffnungszeiten aus Praxis → Öffnungszeiten (Paket wie bei den Modulen: Wochenplan,
Schließungen, Sonderöffnungen, Feiertage). Außerhalb lehnt der KI-Dienst Aufträge mit einer Meldung ab, die „beschäftigt“ enthält – die Module
versuchen es dann später erneut, ohne Fehlversuch. Mit einer MAC-Adresse weckt der Dienst den Rechner zu Beginn des Fensters (Wake-on-LAN).
Ohne gespeicherte Öffnungszeiten gilt der Anbieter immer als wach, damit nichts liegen bleibt.
"""
from __future__ import annotations

import re
import socket
from datetime import date, datetime, timedelta
from zoneinfo import ZoneInfo

ZONE = ZoneInfo('Europe/Berlin')
WOCHE = ('mo', 'di', 'mi', 'do', 'fr', 'sa', 'so')
VORLAUF = 30            # Minuten vor Praxisbeginn (Vorgabe)
VORLAUF_MAX = 240
MAC = re.compile(r'^[0-9a-f]{2}(:[0-9a-f]{2}){5}$')


def mac_normal(wert: object) -> str:
    """„AA-BB-CC-DD-EE-FF“, „aabb.ccdd.eeff“ oder „aa:bb:…“ → „aa:bb:cc:dd:ee:ff“; '' bleibt ''; sonst ValueError."""
    roh = re.sub(r'[\s:.-]', '', str(wert or '')).lower()
    if roh == '':
        return ''
    if not re.fullmatch(r'[0-9a-f]{12}', roh) or roh in ('000000000000', 'ffffffffffff'):
        raise ValueError('MAC-Adresse wie AA:BB:CC:DD:EE:FF eingeben.')
    return ':'.join(roh[i:i + 2] for i in range(0, 12, 2))


def _min(hm: str) -> int:
    return int(hm[:2]) * 60 + int(hm[3:5])


def _fenster(liste) -> list[tuple[int, int]]:
    out = []
    for x in liste if isinstance(liste, list) else []:
        if isinstance(x, str) and re.fullmatch(r'\d{2}:\d{2}-\d{2}:\d{2}', x) and _min(x[6:]) > _min(x[:5]):
            out.append((_min(x[:5]), _min(x[6:])))
    return sorted(out)


def _datum(x) -> date | None:
    try:
        return date.fromisoformat(str(x))
    except ValueError:
        return None


def offen_am(z: dict, tag: date) -> list[tuple[int, int]]:
    """Sprechzeiten eines Tages in Minuten (wie im Telefonmodul): Sonderöffnung > Feiertag/Schließung > Wochenplan.
    Stundenweise Schließungen ändern das Fenster des Servers nicht (er läuft den Tag über durch)."""
    ev = [e for e in z.get('ereignisse') or [] if isinstance(e, dict) and (v := _datum(e.get('von'))) and (b := _datum(e.get('bis'))) and v <= tag <= b]
    for e in ev:
        if e.get('art') == 'sonder':
            return _fenster(e.get('zeiten'))
    f = z.get('feiertage') if isinstance(z.get('feiertage'), dict) else {}
    if any(isinstance(t, dict) and _datum(t.get('datum')) == tag for t in f.get('tage') or []):
        return []
    for e in ev:
        if e.get('art') == 'feiertag' or not _fenster(e.get('stunden')):
            return []      # Feiertag oder ganztägige Schließung
    return _fenster(((z.get('woche') or {}).get('sprech') or {}).get(WOCHE[tag.weekday()]))


def vorlauf(a: dict) -> int:
    try:
        n = int(a.get('vorlauf', VORLAUF))
    except (TypeError, ValueError):
        return VORLAUF
    return min(max(n, 0), VORLAUF_MAX)


def fenster(a: dict, z: dict | None, tag: date) -> tuple[datetime, datetime] | None:
    """Wachzeit des Servers an diesem Tag (deutsche Zeit) oder None (geschlossen)."""
    f = offen_am(z or {}, tag)
    if not f:
        return None
    null = datetime.combine(tag, datetime.min.time(), ZONE)
    return null + timedelta(minutes=f[0][0] - vorlauf(a)), null + timedelta(minutes=f[-1][1])


def zeitgebunden(a: dict, z: dict | None) -> bool:
    """Nur zu Praxiszeiten – und es gibt Öffnungszeiten, nach denen sich das richten kann."""
    return a.get('zeiten') == 'praxis' and isinstance(z, dict) and isinstance(z.get('woche'), dict)


def wach(a: dict, z: dict | None, now: float) -> bool:
    if not zeitgebunden(a, z):
        return True
    jetzt = datetime.fromtimestamp(now, ZONE)
    f = fenster(a, z, jetzt.date())
    return f is not None and f[0] <= jetzt < f[1]


def naechster_start(a: dict, z: dict | None, now: float) -> datetime | None:
    """Beginn des nächsten Wachfensters (höchstens 60 Tage voraus)."""
    jetzt = datetime.fromtimestamp(now, ZONE)
    for i in range(61):
        f = fenster(a, z, jetzt.date() + timedelta(days=i))
        if f and f[1] > jetzt:
            return max(f[0], jetzt)
    return None


def schlaf_text(a: dict, z: dict | None, now: float) -> str:
    """Meldung für die Module; enthält „beschäftigt“, damit sie es später erneut versuchen (kein Fehlversuch)."""
    s = naechster_start(a, z, now)
    wann = ''
    if s:
        heute = datetime.fromtimestamp(now, ZONE).date()
        tag = 'heute' if s.date() == heute else ('morgen' if s.date() == heute + timedelta(days=1) else s.strftime('%d.%m.'))
        wann = f' Weiter {tag} ab {s.strftime("%H:%M")} Uhr.'
    return f'Der KI-Server „{a.get("name", "")}“ läuft nur zu den Praxiszeiten; die KI ist bis dahin beschäftigt.{wann}'


def wecken(mac: str, sende=None) -> None:
    """Wake-on-LAN: magisches Paket (6 × FF, 16 × MAC) als Broadcast an Port 9."""
    paket = b'\xff' * 6 + bytes.fromhex(mac.replace(':', '')) * 16
    if sende is not None:
        sende(paket)
        return
    with socket.socket(socket.AF_INET, socket.SOCK_DGRAM) as s:
        s.setsockopt(socket.SOL_SOCKET, socket.SO_BROADCAST, 1)
        s.sendto(paket, ('255.255.255.255', 9))


class Wecker:
    """Weckt zeitgebundene Anbieter mit MAC zu Beginn ihres Fensters und, solange sie im Fenster nicht antworten, alle 10 Minuten.
    Anbieter ohne Zeiten („Immer“) nur, wenn sie nicht antworten und Aufträge auf sie warten. Wer in ruhe steht (heute von Hand
    heruntergefahren), wird nicht geweckt."""
    PAUSE = 600

    def __init__(self, sende=None):
        self.sende = sende
        self.zuletzt: dict[str, float] = {}
        self.fehler: set[str] = set()

    def melden(self, aid: str, ok: bool) -> None:
        (self.fehler.discard if ok else self.fehler.add)(aid)

    def schritt(self, anbieter: list, z: dict | None, now: float, log=print, wartend=(), ruhe=()) -> list[str]:
        geweckt = []
        for a in anbieter:
            mac = a.get('wol') or ''
            if not mac or a['id'] in ruhe or not wach(a, z, now) or (not zeitgebunden(a, z) and a['id'] not in wartend):
                continue
            f = fenster(a, z, datetime.fromtimestamp(now, ZONE).date()) if zeitgebunden(a, z) else None
            letzte = self.zuletzt.get(a['id'], 0.0)
            neu_im_fenster = f is not None and letzte < f[0].timestamp()
            if neu_im_fenster or (a['id'] in self.fehler and now - letzte >= self.PAUSE):
                try:
                    wecken(mac, self.sende)
                    geweckt.append(a['id'])
                    log(f'KI-Server {a["id"]} per Wake-on-LAN geweckt.')
                except OSError as e:
                    log(f'Wake-on-LAN für {a["id"]} fehlgeschlagen: {e.strerror or e}')
                self.zuletzt[a['id']] = now
        return geweckt
