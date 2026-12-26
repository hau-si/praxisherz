"""Firewall Praxisherz (root-Dienst, Aufruf über core/bin/praxisherz-firewall).

Übernommen aus kienzle-suite-beta (scripts/firewall-apply.py) und verallgemeinert:
- Das Webinterface legt nur eine kleine Anfragedatei ab. Dieser Dienst prüft sie streng und erzeugt die Regeln aus
  festen Vorlagen, nie aus Text der Anfrage. Ports der Module stehen nicht in der Anfrage, sondern werden aus dem
  root-eigenen Modulverzeichnis (modules.json) nachgeschlagen; die Anfrage nennt nur, welche freigeschaltet sind.
- Eigene nftables-Tabelle „inet praxisherz“ (bis Basis 0.22.0-beta.247 „inet praxisherz“, wird beim Laden entfernt); andere Regeln des Servers bleiben unberührt.
- Schutz vor Aussperren: Ohne Bestätigung binnen WAIT Sekunden werden die vorherigen Regeln wiederhergestellt.
- Vorgabe ist „alles zu“ (policy drop); wahlweise werden nur die verwalteten Ports gesperrt (Beta-Verhalten).
- Neue Server bekommen die Firewall gleich bei der Installation (neuinstallation): Praxisherz, SSH und Drucken nur aus privaten Netzen. Eine
  vorhandene Installation schaltet nichts von selbst um.
"""
from __future__ import annotations

import ipaddress
import json
import os
import pwd
import re
import stat
import subprocess
import time


E = os.environ.get
NFT = E('PRAXISHERZ_FW_NFT', '/usr/sbin/nft')
SS = E('PRAXISHERZ_FW_SS', '/usr/bin/ss')
REQUEST = E('PRAXISHERZ_FW_REQUEST', '/var/lib/praxisherz/core/anfragen/firewall.json')
CONFIRM = E('PRAXISHERZ_FW_CONFIRM', '/var/lib/praxisherz/core/anfragen/firewall-bestaetigt')
STATE = E('PRAXISHERZ_FW_STATE', '/var/lib/praxisherz/firewall')
RULES = E('PRAXISHERZ_FW_RULES', '/etc/praxisherz/firewall.nft')
MODULES = E('PRAXISHERZ_FW_MODULES', '/var/lib/praxisherz/core/modules.json')
WAIT = int(E('PRAXISHERZ_FW_WAIT', '120'))
TABLE = 'praxisherz'
WEB_PORT = 443
UMLEITUNG_PORT = 80   # nginx leitet dort nur auf https weiter (Basis 0.22.0-beta.77); offen für dieselben Netze wie 443
AGENT_PORT = 8444     # Agents mit eigenem Zertifikat (nginx.AGENT_PORT, Basis 0.22.0-beta.232); offen für dieselben Netze wie 443
IPP_PORT = 631
IP = E('PRAXISHERZ_FW_IP', '/usr/sbin/ip')
SAMBA_PORT = 445

ALLOWED_RANGES = [ipaddress.ip_network(n) for n in
                  ('10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16', '100.64.0.0/10', '169.254.0.0/16', 'fc00::/7', 'fe80::/10')]
# Bei der Neuinstallation freigegeben: alle privaten Netze (Server und PCs stehen oft in verschiedenen). Der Admin grenzt das später ein.
# Ohne 169.254.0.0/16: Solche Adressen hat nur, wer im Netz keine bekommen hat. Gleich halten mit Firewall::PRIVATE_NETZE (Test).
NEU_NETZE = ('10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16', '100.64.0.0/10', 'fc00::/7', 'fe80::/10')
WERK_TEXT = 'Bei der Installation eingeschaltet: Der Server ist nur aus privaten Netzen erreichbar.'
CUSTOM = re.compile(r'^(tcp|udp) (\d{1,5})(?:-(\d{1,5}))?$')
MODULE_PORT = re.compile(r'^([a-z][a-z0-9-]{1,28})/([1-9]\d?)$')


class Rejected(Exception):
    pass


def app_uid() -> int:
    """UID des Webinterfaces (ph-core); nur dessen Anfragen werden angenommen. -1 = nicht prüfen (nur Tests)."""
    if 'PRAXISHERZ_FW_UID' in os.environ:
        return int(os.environ['PRAXISHERZ_FW_UID'])
    return pwd.getpwnam('ph-core').pw_uid


def status(state: str, message: str, **extra) -> None:
    os.makedirs(STATE, mode=0o755, exist_ok=True)
    data = {'state': state, 'message': message, 'time': int(time.time()), **extra}
    tmp = os.path.join(STATE, '.status.tmp')
    with open(tmp, 'w', encoding='utf-8') as f:
        json.dump(data, f, ensure_ascii=False)
    os.chmod(tmp, 0o644)
    os.replace(tmp, os.path.join(STATE, 'status.json'))


def _stand() -> dict:
    """Inhalt von status.json (nur dieser Dienst schreibt sie); leer, wenn es noch keine gibt."""
    try:
        with open(os.path.join(STATE, 'status.json'), encoding='utf-8') as f:
            s = json.load(f)
    except (OSError, ValueError):
        return {}
    return s if isinstance(s, dict) else {}


def read_small(path: str, uid: int, limit: int = 8192) -> str:
    """Nur echte, kleine Dateien des Webinterfaces lesen (kein Symlink, keine fremden Dateien)."""
    fd = os.open(path, os.O_RDONLY | os.O_NOFOLLOW | os.O_NONBLOCK)
    try:
        info = os.fstat(fd)
        if not stat.S_ISREG(info.st_mode) or info.st_size > limit:
            raise Rejected('Anfrage ungültig.')
        if uid >= 0 and info.st_uid != uid:
            raise Rejected('Anfrage stammt nicht vom Webinterface.')
        return os.read(fd, limit + 1).decode('utf-8', 'strict')
    finally:
        os.close(fd)


def clean_networks(values) -> list[str]:
    if not isinstance(values, list) or not values or len(values) > 20:
        raise Rejected('Es müssen 1 bis 20 Netze angegeben werden.')
    out = []
    for value in values:
        if not isinstance(value, str) or len(value) > 50:
            raise Rejected('Netz ungültig.')
        try:
            net = ipaddress.ip_network(value.strip(), strict=False)
        except ValueError:
            raise Rejected('Netz ungültig: ' + re.sub(r'[^0-9a-fA-F:./]', '', value)[:50]) from None
        if not any(net.version == r.version and net.subnet_of(r) for r in ALLOWED_RANGES):
            raise Rejected('Nur private Netze sind erlaubt: ' + str(net))
        if str(net) not in out:
            out.append(str(net))
    return out


def clean_custom(values) -> list[str]:
    if values is None:
        return []
    if not isinstance(values, list) or len(values) > 20:
        raise Rejected('Höchstens 20 eigene Ports.')
    out = []
    for v in values:
        m = CUSTOM.match(v) if isinstance(v, str) else None
        if not m:
            raise Rejected('Eigener Port ungültig (Beispiel: tcp 8080 oder udp 5000-5100).')
        lo, hi = int(m.group(2)), int(m.group(3) or m.group(2))
        if not 1 <= lo <= hi <= 65535:
            raise Rejected('Portnummer außerhalb 1–65535.')
        entry = f'{m.group(1)} {lo}' + (f'-{hi}' if hi != lo else '')
        if entry not in out:
            out.append(entry)
    return out


def module_ports(path: str = '') -> dict[str, dict]:
    """Freischaltbare Ports aller Module: „<modul>/<n>“ → {name, proto, from, to, scope}. Quelle: root-eigenes modules.json."""
    path = path or MODULES
    try:
        info = os.stat(path, follow_symlinks=False)
    except FileNotFoundError:
        return {}
    owner = int(E('PRAXISHERZ_FW_MODULES_OWNER', '0'))   # nur Tests weichen ab
    if not stat.S_ISREG(info.st_mode) or info.st_uid != owner or info.st_mode & 0o022:
        raise Rejected('Modulverzeichnis ist nicht vertrauenswürdig (muss root gehören).')
    with open(path, encoding='utf-8') as f:
        data = json.load(f)
    out = {}
    for m in data.get('modules', []):
        mid = m['module']['id']
        for n, p in enumerate(m.get('firewall', []), 1):
            lo, hi = int(p['from']), int(p['to'])
            if p['proto'] not in ('tcp', 'udp') or p['scope'] not in ('nets', 'any') or not 1 <= lo <= hi <= 65535:
                raise Rejected('Modulverzeichnis enthält ungültige Ports.')
            out[f'{mid}/{n}'] = {'name': p['name'], 'proto': p['proto'], 'from': lo, 'to': hi, 'scope': p['scope']}
    return out


def abdruck(p: dict) -> str:
    """Woran ein Modul-Port wiedererkannt wird, wenn ein Update seine Nummer im Modul verschiebt."""
    return f"{p['proto']}:{p['from']}-{p['to']}:{p['scope']}"


def abdruecke(chosen: list[str], catalog: dict[str, dict]) -> dict[str, str]:
    return {c: abdruck(catalog[c]) for c in chosen}


def wiederfinden(gewaehlt: list, gemerkt, catalog: dict[str, dict]) -> list[str]:
    """Gewählte Modul-Ports nach einem Update: Die Kennung „<modul>/<n>“ zählt nur die Einträge des Moduls durch.

    Fügt ein Modul einen Port in der Mitte ein, zeigt dieselbe Kennung auf einen anderen Port (Telefon: die Freigabe für
    Sprache/RTP war so nach einem Update weg). Deshalb wird je Kennung der Port gemerkt; passt er nicht mehr, gilt der Eintrag
    desselben Moduls mit genau diesem Port. Gibt es ihn nicht mehr, fällt die Freigabe weg – nie wird ein anderer Port geöffnet.
    """
    gemerkt = gemerkt if isinstance(gemerkt, dict) else {}
    out = []
    for c in gewaehlt:
        if not isinstance(c, str):
            continue
        soll = gemerkt.get(c)
        if not isinstance(soll, str):          # Stand von früher ohne gemerkte Ports: Kennung gilt wie bisher
            if c in catalog:
                out.append(c)
            continue
        if c in catalog and abdruck(catalog[c]) == soll:
            out.append(c)
            continue
        modul = c.split('/', 1)[0] + '/'
        out.extend(k for k, p in catalog.items() if k.startswith(modul) and abdruck(p) == soll)
    return out


def clean_modules(values, catalog: dict[str, dict]) -> list[str]:
    if values is None:
        return []
    if not isinstance(values, list) or len(values) > 100 or not all(isinstance(v, str) and MODULE_PORT.match(v) and v in catalog for v in values):
        raise Rejected('Unbekannter Modul-Port.')
    return sorted(set(values))


def ssh_ports() -> list[int]:
    """Ports, auf denen sshd lauscht (aus ss, nur wenn der Prozess sshd heißt); sonst 22."""
    try:
        out = subprocess.run([SS, '-H', '-ltnp'], capture_output=True, text=True, timeout=10).stdout
    except (OSError, subprocess.SubprocessError):
        return [22]
    ports = set()
    for line in out.splitlines():
        if '"sshd' in line:
            m = re.search(r'[:\]](\d{1,5})\s', line)
            if m and 1 <= int(m.group(1)) <= 65535:
                ports.add(int(m.group(1)))
    return sorted(ports) or [22]


def port_sets(ssh, ipp, samba, modules: list[dict], custom: list[str]) -> dict:
    """Verwaltete Ports je (Bereich, Protokoll) als nft-Listen („80“, „1000-2000“)."""
    sets = {('nets', 'tcp'): [str(UMLEITUNG_PORT), str(WEB_PORT), str(AGENT_PORT)], ('nets', 'udp'): [], ('any', 'tcp'): [], ('any', 'udp'): []}
    sets[('nets', 'tcp')] += [str(p) for p in (ssh or [])] + ([str(IPP_PORT)] if ipp else []) + ([str(SAMBA_PORT)] if samba else [])
    for p in modules:
        sets[(p['scope'], p['proto'])].append(str(p['from']) if p['from'] == p['to'] else f'{p["from"]}-{p["to"]}')
    for entry in custom:
        proto, port = entry.split(' ')
        sets[('nets', proto)].append(port)

    def order(p):
        return int(p.split('-')[0])
    return {k: sorted(set(v), key=lambda p: (order(p), p)) for k, v in sets.items()}


def build_rules(nets, ssh=None, ipp=False, samba=False, strict=True, modules=(), custom=()) -> str:
    """Regeln aus festen Vorlagen. Alle Eingaben sind zuvor geprüft: Netze (ipaddress), Ports (int), Modul-Ports (Katalog)."""
    v4 = [n for n in nets if ':' not in n]
    v6 = [n for n in nets if ':' in n]
    sets = port_sets(ssh, ipp, samba, list(modules), list(custom))
    fmt = ', '.join
    lines = [f'table inet {TABLE}', f'delete table inet {TABLE}', f'table inet {TABLE} {{', '  chain input {',
             f'    type filter hook input priority -10; policy {"drop" if strict else "accept"};',
             '    iifname "lo" accept', '    ct state established,related accept', '    ct state invalid drop',
             '    meta l4proto { icmp, ipv6-icmp } accept']
    if strict:
        lines += ['    udp sport 67 udp dport 68 accept', '    ip6 saddr fe80::/10 udp dport 546 accept']
    for proto in ('tcp', 'udp'):
        if sets[('any', proto)]:
            lines.append(f'    {proto} dport {{ {fmt(sets[("any", proto)])} }} accept')
    for family, group in (('ip', v4), ('ip6', v6)):
        if not group:
            continue
        for proto in ('tcp', 'udp'):
            if sets[('nets', proto)]:
                lines.append(f'    {family} saddr {{ {fmt(group)} }} {proto} dport {{ {fmt(sets[("nets", proto)])} }} accept')
        if strict:
            lines.append(f'    {family} saddr {{ {fmt(group)} }} udp dport 5353 accept')
    if not strict:
        for proto in ('tcp', 'udp'):
            if sets[('nets', proto)]:
                lines.append(f'    {proto} dport {{ {fmt(sets[("nets", proto)])} }} drop')
    lines += ['  }', '}', '']
    return '\n'.join(lines)


def nft(*args, stdin=None):
    return subprocess.run([NFT, *args], input=stdin, capture_output=True, text=True, timeout=30)


def current_table():
    """Geladene Tabelle oder None."""
    r = nft('list', 'table', 'inet', TABLE)
    return r.stdout if r.returncode == 0 else None


def restore(previous):
    if previous:
        nft('-f', '-', stdin=f'table inet {TABLE}\ndelete table inet {TABLE}\n' + previous)
    else:
        nft('delete', 'table', 'inet', TABLE)


def confirmed(since: float, uid: int) -> bool:
    try:
        fd = os.open(CONFIRM, os.O_RDONLY | os.O_NOFOLLOW | os.O_NONBLOCK)
    except OSError:
        return False
    try:
        info = os.fstat(fd)
        return stat.S_ISREG(info.st_mode) and info.st_mtime >= since - 1 and (uid < 0 or info.st_uid == uid)
    finally:
        os.close(fd)


def _unlink(path):
    try:
        os.unlink(path)
    except OSError:
        pass


def _weiter_aktiv(vorher: dict, text: str) -> None:
    status('active', text, **{k: v for k, v in vorher.items() if k not in ('state', 'message', 'time', 'deadline')})


def _nicht_uebernommen(text: str) -> None:
    """Änderung abgelehnt. War die Firewall an, gilt ihre Einstellung weiter; „Fehler“ hieße für die Oberfläche „aus“ und böte an, sie neu einzuschalten."""
    vorher = _stand()
    if vorher.get('state') == 'active' and current_table():
        _weiter_aktiv(vorher, 'Die letzte Änderung wurde nicht übernommen, es gilt weiter die vorherige Einstellung. ' + text)
    else:
        status('failed', text)


def handle() -> None:
    """Eine Anfrage verarbeiten (ausgelöst durch die systemd-.path-Einheit)."""
    started = time.time()
    _unlink(CONFIRM)
    uid = app_uid()
    try:
        raw = read_small(REQUEST, uid)
    except OSError:
        raw = None      # fehlt oder ist ein Symlink/keine reguläre Datei: ohne Wirkung
    except Rejected as e:
        raw = e
    finally:
        _unlink(REQUEST)
    if raw is None:
        return
    try:
        if isinstance(raw, Rejected):
            raise raw
        request = json.loads(raw)
        if not isinstance(request, dict) or request.get('action') not in ('apply', 'disable'):
            raise Rejected('Anfrage ungültig.')
        if request['action'] == 'disable':
            nft('delete', 'table', 'inet', TABLE)
            _unlink(RULES)
            status('off', 'Firewall ausgeschaltet.')
            return
        catalog = module_ports()
        nets = clean_networks(request.get('cidrs'))
        ssh = ssh_ports() if request.get('ssh') is True else None
        ipp = request.get('ipp') is True
        samba = request.get('samba') is True
        strict = request.get('strict') is not False
        chosen = clean_modules(request.get('modules'), catalog)
        custom = clean_custom(request.get('custom'))
        rules = build_rules(nets, ssh, ipp, samba, strict, [catalog[c] for c in chosen], custom)
    except (Rejected, ValueError, UnicodeDecodeError, KeyError, TypeError) as e:
        _nicht_uebernommen(str(e) if isinstance(e, Rejected) else 'Anfrage ungültig.')
        return

    check = nft('-c', '-f', '-', stdin=rules)
    if check.returncode != 0:
        _nicht_uebernommen('Regeln werden von nftables abgelehnt: ' + check.stderr.strip()[:200])
        return
    previous = current_table()
    applied = nft('-f', '-', stdin=rules)
    if applied.returncode != 0:
        restore(previous)
        _nicht_uebernommen('Regeln konnten nicht geladen werden: ' + applied.stderr.strip()[:200])
        return
    vorher = _stand() if previous else {}
    summary = {'networks': nets, 'ssh': ssh is not None, 'ipp': ipp, 'samba': samba, 'strict': strict, 'modules': chosen, 'custom': custom,
               'modul_ports': abdruecke(chosen, catalog),
               'ports': sorted({UMLEITUNG_PORT, WEB_PORT, AGENT_PORT, *(ssh or []), *([IPP_PORT] if ipp else []), *([SAMBA_PORT] if samba else [])})}
    deadline = int(time.time()) + WAIT
    status('pending', f'Firewall geladen. Bitte binnen {WAIT} Sekunden bestätigen, sonst wird sie zurückgesetzt.', deadline=deadline, **summary)
    while time.time() < deadline:
        if confirmed(started, uid):
            _speichern(rules)
            _unlink(CONFIRM)
            status('active', 'Firewall aktiv und bestätigt. Sie wird beim Start des Servers automatisch geladen.', **summary)
            return
        time.sleep(1)
    restore(previous)
    if vorher.get('state') == 'active':        # die bestätigte Einstellung gilt weiter; „zurückgesetzt“ hieße für die Oberfläche „aus“
        _weiter_aktiv(vorher, 'Die letzte Änderung wurde nicht bestätigt. Es gilt weiter die vorherige Einstellung.')
        return
    status('reverted', 'Nicht bestätigt: Die Änderung wurde zurückgenommen, die Firewall ist aus.')


def _speichern(rules: str) -> None:
    """Regeln dauerhaft ablegen (werden beim Start des Servers geladen)."""
    os.makedirs(os.path.dirname(RULES), exist_ok=True)
    tmp = RULES + '.neu'
    fd = os.open(tmp, os.O_WRONLY | os.O_CREAT | os.O_TRUNC | os.O_NOFOLLOW, 0o600)
    with os.fdopen(fd, 'w') as f:
        f.write(rules)
    os.replace(tmp, RULES)


def _privat(adresse: str) -> bool:
    try:
        ip = ipaddress.ip_address(adresse.strip('[]').split('%', 1)[0])
    except ValueError:
        return False
    ip = getattr(ip, 'ipv4_mapped', None) or ip
    return ip.is_loopback or any(ip.version == n.version and ip in n for n in map(ipaddress.ip_network, NEU_NETZE))


def eigene_adressen() -> list[str]:
    """IPv4-Adressen des Servers (ohne lo)."""
    try:
        out = subprocess.run([IP, '-o', '-4', 'addr', 'show'], capture_output=True, text=True, timeout=10).stdout
    except (OSError, subprocess.SubprocessError):
        return []
    return [a for a in re.findall(r'\binet (\d+\.\d+\.\d+\.\d+)/', out) if not a.startswith('127.')]


def ssh_gegenstellen(ports: list[int]) -> list[str]:
    """Adressen, von denen gerade jemand per SSH angemeldet ist."""
    try:
        out = subprocess.run([SS, '-H', '-tn', 'state', 'established'], capture_output=True, text=True, timeout=10).stdout
    except (OSError, subprocess.SubprocessError):
        return []
    ziel = []
    for line in out.splitlines():
        teile = [t for t in line.split() if re.search(r':\d{1,5}$', t)]
        if len(teile) >= 2 and int(teile[-2].rsplit(':', 1)[1]) in ports:
            ziel.append(teile[-1].rsplit(':', 1)[0])
    return ziel


def neuinstallation() -> tuple[str, str]:
    """Firewall eines neuen Servers einschalten (nur vom Installer, nur wenn hier noch nie eine Firewall eingestellt war).

    Eine Bestätigung im Browser ist noch nicht möglich. Deshalb gelten Regeln, die niemanden aussperren: Praxisherz, SSH und die
    virtuellen Drucker aus allen privaten Netzen. Würde das die Fernwartung oder den Weg zum Server kappen (Anmeldung von einer
    öffentlichen Adresse, Server ohne private Adresse), bleibt sie aus. Liefert ('an'|'schon'|'aus'|'fehler', Text für die Konsole).
    """
    if _stand() or os.path.lexists(RULES) or current_table():
        return 'schon', 'Firewall: vorhandene Einstellung bleibt unverändert.'
    ssh = ssh_ports()
    adressen = eigene_adressen()
    grund = ''
    if adressen and not any(_privat(a) for a in adressen):
        grund = 'Der Server hat nur eine öffentliche Adresse. Praxisherz gehört in das Netz der Praxis, nicht ins Internet.'
    elif any(not _privat(a) for a in ssh_gegenstellen(ssh)):
        grund = 'Sie sind gerade von einer öffentlichen Adresse per SSH angemeldet und kämen danach nicht mehr auf den Server.'
    if grund:
        status('off', 'Bei der Installation nicht eingeschaltet: ' + grund)
        return 'aus', 'Firewall NICHT eingeschaltet: ' + grund
    rules = build_rules(list(NEU_NETZE), ssh, True, True, True)
    for pruefen in (True, False):
        r = nft(*(['-c'] if pruefen else []), '-f', '-', stdin=rules)
        if r.returncode != 0:
            if not pruefen:
                restore(None)
            status('failed', 'Bei der Installation ließ sich die Firewall nicht einschalten: ' + r.stderr.strip()[:200])
            return 'fehler', 'Firewall NICHT eingeschaltet: ' + r.stderr.strip()[:200]
    try:
        _speichern(rules)
        status('active', WERK_TEXT, werk=True, networks=list(NEU_NETZE), ssh=True, ipp=True, samba=True, strict=True, modules=[], custom=[], modul_ports={},
               ports=sorted({UMLEITUNG_PORT, WEB_PORT, AGENT_PORT, IPP_PORT, SAMBA_PORT, *ssh}))
    except OSError as e:
        restore(None)
        _unlink(RULES)
        raise Rejected(f'Regeln ließen sich nicht speichern: {e}') from None
    modul_ports_nachziehen()
    return 'an', 'Firewall eingeschaltet: Praxisherz, SSH und Drucken sind nur aus privaten Netzen erreichbar.'


def ausschalten() -> None:
    """Von der Konsole (praxisherz-firewall aus): Regeln entladen und nicht mehr beim Start laden."""
    nft('delete', 'table', 'inet', TABLE)
    _unlink(RULES)
    status('off', 'Firewall an der Konsole ausgeschaltet.')


def nachziehen(laden: bool = True) -> str:
    """Bestätigte Regeln an neue feste Ports der Basis anpassen (z. B. 8444 für den Agent seit Basis 0.22.0-beta.232).

    Die gespeicherten Regeln werden sonst nur beim Laden über das Webinterface neu erzeugt; nach einem Update fehlten so neue
    Ports der Basis. Grundlage ist allein die Zusammenfassung der letzten bestätigten Wahl (status.json, von diesem Dienst
    geschrieben): gleiche Netze, gleiche Art, gleiche Module und eigene Ports – es kommen nur die festen Ports der Basis dazu.
    Liefert 'gleich', 'angepasst', 'aus' (keine bestätigte Firewall) oder 'fehler'.
    """
    try:
        with open(os.path.join(STATE, 'status.json'), encoding='utf-8') as f:
            s = json.load(f)
    except (OSError, ValueError):
        return 'aus'
    if not isinstance(s, dict) or s.get('state') != 'active' or not os.path.isfile(RULES) or os.path.islink(RULES):
        return 'aus'
    try:
        catalog = module_ports()
        nets = clean_networks(s.get('networks'))
        ssh = ssh_ports() if s.get('ssh') is True else None
        ipp, samba, strict = s.get('ipp') is True, s.get('samba') is True, s.get('strict') is not False
        gewaehlt = s.get('modules') if isinstance(s.get('modules'), list) else []
        werk = s.get('werk') is True
        if werk:       # seit der Installation nicht angefasst: installierte Module sind aus den privaten Netzen erreichbar; „von überall“ gibt nur ein Admin frei
            gewaehlt = [c for c in catalog if catalog[c]['scope'] == 'nets']
            s['modul_ports'] = {}
        chosen = clean_modules(wiederfinden(gewaehlt, s.get('modul_ports'), catalog), catalog)   # entfernte Module fallen weg
        merken = abdruecke(chosen, catalog)
        custom = clean_custom(s.get('custom') if isinstance(s.get('custom'), list) else [])
        rules = build_rules(nets, ssh, ipp, samba, strict, [catalog[c] for c in chosen], custom)
        with open(RULES, encoding='utf-8') as f:
            if f.read() == rules:
                if s.get('modul_ports') != merken or s.get('modules') != chosen:   # Stand von früher: Ports ab jetzt merken
                    s.update(modules=chosen, modul_ports=merken)
                    status(s.pop('state'), str(s.pop('message', '')), **{k: v for k, v in s.items() if k != 'time'})
                return 'gleich'
    except (Rejected, ValueError, OSError, KeyError, TypeError):
        return 'fehler'
    if nft('-c', '-f', '-', stdin=rules).returncode != 0:
        return 'fehler'
    _speichern(rules)
    if laden and nft('-f', RULES).returncode != 0:
        return 'fehler'
    ports = sorted({UMLEITUNG_PORT, WEB_PORT, AGENT_PORT, *(ssh or []), *([IPP_PORT] if ipp else []), *([SAMBA_PORT] if samba else [])})
    status('active', WERK_TEXT if werk else 'Firewall aktiv und bestätigt. Neue Ports der Basis wurden nach dem Update ergänzt.', networks=nets, ssh=ssh is not None,
           ipp=ipp, samba=samba, strict=strict, modules=chosen, custom=custom, modul_ports=merken, ports=ports, **({'werk': True} if werk else {}))
    return 'angepasst'


def modul_ports_nachziehen() -> None:
    """Nach dem Installieren oder Entfernen eines Moduls: Gilt noch die Einstellung der Neuinstallation, kommen seine Ports dazu bzw. fallen weg.

    Hat der Admin selbst gewählt, ändert sich hier nichts. Scheitert es, bleibt das Modul trotzdem installiert.
    """
    if _stand().get('werk') is True and nachziehen() == 'fehler':
        print('Firewall: Die Ports der Module ließen sich nicht freigeben. Bitte unter Einrichtung → Sicherheit → Firewall prüfen.', flush=True)


def boot() -> int:
    """Beim Start: bestätigte Regeln (an neue Ports der Basis angepasst) laden."""
    nachziehen(laden=False)
    if os.path.isfile(RULES) and not os.path.islink(RULES):
        r = nft('-f', RULES)
        if r.returncode != 0:
            print('Firewall-Regeln konnten nicht geladen werden:', r.stderr.strip(), flush=True)
            return 1
    return 0
