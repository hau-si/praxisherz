"""nginx-Konfiguration von Praxisherz aus festen Vorlagen erzeugen.

Eingaben sind nur geprüfte Werte: Servernamen (wie im Zertifikat) und das Modulverzeichnis aus manifest.check_all.
Grundsätze:
- Ein Zugang über Port 443. Port 80 leitet nur weiter (wer die Adresse ohne „https://“ eintippt, landet sonst im Leeren):
  keine Inhalte, keine Module, unbekannte Namen werden ohne Antwort getrennt.
- Jede Anfrage an ein Modul wird vorher per auth_request von der Basis geprüft (/_auth/<id>).
- Benutzer und Rechte gehen nur aus der Antwort der Basis an das Modul. Kopfzeilen gleichen Namens vom Browser werden
  bei HTTP durch proxy_set_header ersetzt; bei FastCGI heißen die Werte PRAXISHERZ_* (ohne HTTP_-Vorsilbe), die ein
  Browser nicht erzeugen kann.
- /_auth/ ist nur intern, /_health nur von localhost erreichbar.
"""
from __future__ import annotations

import ipaddress
import re

CORE_ROOT = '/opt/praxisherz/core/current'
MODULE_ROOT = '/opt/praxisherz/{id}/current'
CORE_SOCKET = '/run/praxisherz/core/web.sock'
NOTRUF_ORDNER = '/run/praxisherz/core/notruf'   # Stand-Datei des Notfallrufs (Notruf::$ordner)
CA_DIR = '/etc/praxisherz/ca'
HOST = re.compile(r'^(?=.{1,253}$)[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)*$')
FORWARD = (('benutzer', 'Benutzer'), ('name', 'Name'), ('rolle', 'Rolle'), ('rechte', 'Rechte'), ('csrf', 'Csrf'), ('bestaetigt', 'Bestaetigt'),
           ('praxis', 'Praxis'), ('drucker', 'Drucker'), ('menue', 'Menue'), ('arbeitsplatz', 'Arbeitsplatz'), ('karte', 'Karte'),
           ('personen', 'Personen'))
SAFE = re.compile(r'^[A-Za-z0-9_./:-]+$')


class Fehler(Exception):
    pass


def _safe(value: str) -> str:
    """Zusätzliche Absicherung: nur einfache Zeichen in die Konfiguration (die Werte sind ohnehin geprüft)."""
    if not isinstance(value, str) or not SAFE.match(value) or '..' in value:
        raise Fehler(f'Unzulässiger Wert für nginx: {str(value)[:60]}')
    return value


def server_names(hostnames: list[str]) -> list[str]:
    out = []
    for h in hostnames:
        try:
            out.append(str(ipaddress.ip_address(h)))
        except ValueError:
            if not HOST.match(h):
                raise Fehler(f'Ungültiger Servername: {h[:60]}') from None
            out.append(h)
    if not out:
        raise Fehler('Mindestens ein Servername nötig.')
    return out


def _fastcgi_common() -> list[str]:
    return ['        include fastcgi_params;', '        fastcgi_param HTTPS on;', '        fastcgi_param HTTP_PROXY "";',
            '        fastcgi_read_timeout 120s;']


WARTUNG = ("'<!doctype html><html lang=\"de\"><head><meta charset=\"utf-8\"><meta http-equiv=\"refresh\" content=\"3\">"
           "<meta name=\"viewport\" content=\"width=device-width,initial-scale=1\"><title>Einen Moment bitte</title></head>"
           "<body style=\"font-family:sans-serif;max-width:32em;margin:4em auto;padding:0 1em\"><h1>Einen Moment bitte</h1>"
           "<p>Praxisherz wird gerade aktualisiert oder neu gestartet. Diese Seite lädt sich automatisch neu.</p></body></html>'")


def _module(m: dict) -> list[str]:
    mid = _safe(m['module']['id'])
    web = m['web']
    path = _safe(web['path'])
    socket = _safe(web['upstream'].removeprefix('unix:'))
    if socket != f'/run/praxisherz/{mid}/web.sock':
        raise Fehler(f'{mid}: Socket {socket} unzulässig.')
    lines = [f'    # Modul {mid}', f'    location = {path} {{ return 301 {path}/; }}', f'    location ^~ {path}/ {{',
             f'        auth_request /_auth/{mid};']
    for var, _ in FORWARD:
        lines.append(f'        auth_request_set $praxisherz_{var} $upstream_http_x_praxisherz_{var};')
    lines += ['        error_page 401 = @anmelden;', '        error_page 403 = @verboten;', '        error_page 500 502 503 504 @wartung;', '        client_max_body_size 25m;']
    if web['protocol'] == 'fastcgi':
        entry = _safe(web['entry'])
        lines += _fastcgi_common()
        lines.append(f'        fastcgi_param SCRIPT_FILENAME {MODULE_ROOT.format(id=mid)}/{entry};')
        lines.append(f'        fastcgi_param SCRIPT_NAME {path};')
        for var, _ in FORWARD:
            lines.append(f'        fastcgi_param PRAXISHERZ_{var.upper()} $praxisherz_{var};')
        lines.append(f'        fastcgi_param PRAXISHERZ_PFAD {path};')
        lines.append(f'        fastcgi_pass unix:{socket};')
    else:
        lines += ['        proxy_http_version 1.1;', '        proxy_set_header Host $host;', '        proxy_set_header Connection "";',
                  '        proxy_set_header X-Forwarded-Proto https;', '        proxy_set_header X-Forwarded-For $remote_addr;',
                  '        proxy_set_header X-Real-IP $remote_addr;', f'        proxy_set_header X-Praxisherz-Pfad {path};',
                  '        proxy_read_timeout 120s;', '        proxy_redirect off;']
        for var, header in FORWARD:
            lines.append(f'        proxy_set_header X-Praxisherz-{header} $praxisherz_{var};')
        lines.append(f'        proxy_pass http://unix:{socket}:;')
    lines.append('    }')
    if web.get('websocket'):
        # Nur mit Anmeldung und nur von unseren eigenen Seiten (Origin); Sitzung und Kopfzeilen der Basis gehen nicht mit weiter.
        lines += [f'    location = {path}/ws {{', '        if ($http_origin != "https://$http_host") { return 403; }', f'        auth_request /_auth/{mid};',
                  '        proxy_http_version 1.1;', '        proxy_set_header Host 127.0.0.1;', '        proxy_set_header Upgrade $http_upgrade;',
                  '        proxy_set_header Connection "upgrade";', '        proxy_set_header Cookie "";', '        proxy_set_header Authorization "";',
                  '        proxy_set_header Origin "";', '        proxy_connect_timeout 5s;', '        proxy_read_timeout 300s;', '        proxy_send_timeout 60s;',
                  '        proxy_buffering off;', '        access_log off;', f'        proxy_pass http://127.0.0.1:{int(web["websocket"])}/ws;', '    }']
        if web['protocol'] == 'fastcgi':
            # Abmelden beim Schließen des Fensters (sendBeacon), auch wenn die Sitzung schon beendet ist: Das Modul prüft die Zufallskennung des Fensters.
            lines += [f'    location = {path}/ws/zu {{', '        limit_except POST { deny all; }', '        if ($http_origin != "https://$http_host") { return 403; }',
                      '        client_max_body_size 1k;', '        access_log off;'] + _fastcgi_common() + [
                      f'        fastcgi_param SCRIPT_FILENAME {MODULE_ROOT.format(id=mid)}/{_safe(web["entry"])};', f'        fastcgi_param SCRIPT_NAME {path};',
                      '        fastcgi_param PRAXISHERZ_OEFFENTLICH ws-zu;', f'        fastcgi_param PRAXISHERZ_PFAD {path};', f'        fastcgi_pass unix:{socket};', '    }']
    return lines


def _starter_kontext(m: dict) -> list[str]:
    """Startkontexte des Moduls (module.toml [[starters]]): POST https://<server>/starter/<modul-id>. Die Basis prüft hier
    den Starter-Schlüssel (auth_request), das Modul bekommt nur geprüfte Aufrufe (PRAXISHERZ_STARTER_GEPRUEFT) und weiß nicht, wer es war."""
    mid = _safe(m['module']['id'])
    web = m['web']
    if web['protocol'] != 'fastcgi':
        raise Fehler(f'{mid}: Startkontexte nur für FastCGI-Module.')
    socket = _safe(web['upstream'].removeprefix('unix:'))
    return [f'    # Startkontexte des Moduls {mid} (Starter-Schlüssel prüft die Basis)', f'    location = /starter/{mid} {{',
            '        limit_except POST { deny all; }', '        client_max_body_size 64k;', f'        auth_request /_starter-pruefen/{mid};',
            '        # Rechner, deren Agent gerade von derselben Adresse aus arbeitet (Kennungen mit Komma): Nur für diese gilt die Angabe im Aufruf.',
            '        auth_request_set $praxisherz_starter_plaetze $upstream_http_x_praxisherz_plaetze;'] + _fastcgi_common() + [
            f'        fastcgi_param SCRIPT_FILENAME {MODULE_ROOT.format(id=mid)}/{_safe(web["entry"])};',
            f'        fastcgi_param SCRIPT_NAME {_safe(web["path"])};', '        fastcgi_param PRAXISHERZ_OEFFENTLICH starter;',
            '        fastcgi_param PRAXISHERZ_STARTER_GEPRUEFT 1;', '        fastcgi_param PRAXISHERZ_STARTER_PLAETZE $praxisherz_starter_plaetze;',
            f'        fastcgi_param PRAXISHERZ_PFAD {_safe(web["path"])};', f'        fastcgi_pass unix:{socket};', '    }']


# Schlüsseltausch: zuerst hybrid und nachquantensicher (X25519 + ML-KEM-768, OpenSSL ab 3.5), dann klassisch. Kennt das OpenSSL des
# Servers die Gruppe nicht, lehnt `nginx -t` ab; praxisherz-web schreibt dann ERSATZ_GRUPPEN (render mit pq=False).
PQ_GRUPPEN = 'X25519MLKEM768:X25519:prime256v1:secp384r1'
ERSATZ_GRUPPEN = 'X25519:prime256v1:secp384r1'

# Zertifikats-Port der Agents (gleich Web::AGENT_PORT und AgentPort im Agent). Eigener Port, weil nginx hier ein Zertifikat vom
# Gegenüber anfordert: Auf Port 443 würden Browser an Praxis-PCs mit eingesteckten Karten (eHBA, SMC-B) sonst nach einem Zertifikat fragen.
AGENT_PORT = 8444
AGENT_PFADE = r'^/agent/(abholen|ergebnis|karte|zertifikat|verzeichnis|zuordnung|programm/praxisherz-starter-[a-z0-9-]+(\.exe)?)$'


def _agent_modul(m: dict) -> list[str]:
    """Weg des Agents zu einem Modul: POST /agent/<modul> mit [web] websocket (Telefonieren, dazu /agent/<modul>/ws an dessen WebSocket) oder
    [web] agent (Summen für die Auswertung, bis 1 MB) oder [web] agent_fenster (POST /agent/<modul>/fenster:
    Fenster „Offene Ziffern“). Nur an diesem Port und nur mit Zugang UND eingetragenem
    Zertifikat (/_agent-pruefen/). Den Arbeitsplatz nennt allein die Prüfung; Cookies und andere Kopfzeilen zählen nicht."""
    web, mid = m['web'], _safe(m['module']['id'])
    if web['protocol'] != 'fastcgi':
        return []
    socket, pfad = _safe(web['upstream'].removeprefix('unix:')), _safe(web['path'])

    def weg(ort: str, pruefung: str, groesse: str) -> list[str]:
        return [f'    location = /agent/{ort} {{', '        limit_except POST { deny all; }', f'        client_max_body_size {groesse};',
                f'        auth_request /_agent-pruefen/{pruefung};', '        auth_request_set $praxisherz_platz $upstream_http_x_praxisherz_arbeitsplatz;'] + _fastcgi_common() + [
                '        fastcgi_param HTTP_COOKIE "";', '        fastcgi_param HTTP_AUTHORIZATION "";', '        fastcgi_param PRAXISHERZ_ARBEITSPLATZ $praxisherz_platz;',
                f'        fastcgi_param SCRIPT_FILENAME {MODULE_ROOT.format(id=mid)}/{_safe(web["entry"])};', f'        fastcgi_param SCRIPT_NAME {pfad};',
                '        fastcgi_param PRAXISHERZ_OEFFENTLICH agent;', f'        fastcgi_param PRAXISHERZ_PFAD {pfad};', f'        fastcgi_pass unix:{socket};', '    }']
    aus = weg(mid, mid, '1m' if web.get('agent') else '16k') if web.get('websocket') or web.get('agent') else []
    if web.get('websocket'):
        aus += [f'    location = /agent/{mid}/ws {{', f'        auth_request /_agent-pruefen/{mid}-ws;',
                '        proxy_http_version 1.1;', '        proxy_set_header Host 127.0.0.1;', '        proxy_set_header Upgrade $http_upgrade;',
                '        proxy_set_header Connection "upgrade";', '        proxy_set_header Cookie "";', '        proxy_set_header Authorization "";',
                '        proxy_set_header Origin "";', '        proxy_connect_timeout 5s;', '        proxy_read_timeout 300s;', '        proxy_send_timeout 60s;',
                '        proxy_buffering off;', f'        proxy_pass http://127.0.0.1:{int(web["websocket"])}/ws;', '    }']
    return aus + (weg(f'{mid}/fenster', f'{mid}-fenster', '64k') if web.get('agent_fenster') else [])


def _agent_server(names: list[str], pq: bool, registry: dict | None = None) -> list[str]:
    """Port für Agents mit eigenem Zertifikat: nur die Pfade des Agents; das vorgelegte Zertifikat geht als PRAXISHERZ_AGENT_ZERT an die
    Basis, die es mit dem eingetragenen Fingerabdruck vergleicht (selbst unterschrieben, deshalb optional_no_ca). Keine
    Sitzungswiederaufnahme: Jede Verbindung beweist den Schlüssel neu."""
    return ['# Agents mit eigenem Zertifikat (Basis prüft den Fingerabdruck)', 'server {', f'    listen {AGENT_PORT} ssl;', f'    listen [::]:{AGENT_PORT} ssl;',
            '    server_name ' + ' '.join(names) + ';', f'    ssl_certificate {CA_DIR}/server.crt;', f'    ssl_certificate_key {CA_DIR}/server.key;',
            '    ssl_protocols TLSv1.3;', f'    ssl_ecdh_curve {PQ_GRUPPEN if pq else ERSATZ_GRUPPEN};', '    ssl_session_cache off;', '    ssl_session_tickets off;',
            '    ssl_verify_client optional_no_ca;', '    server_tokens off;', '    ignore_invalid_headers on;', '    underscores_in_headers off;',
            '    client_max_body_size 1m;', '    access_log off;', '',
            f'    location ~ {AGENT_PFADE} {{'] + _fastcgi_common() + [
            '        # Das Programm (Selbstaktualisierung) gepackt schicken: halbe Datenmenge über langsame Leitungen (VPN); Go entpackt von selbst.',
            '        # Nur application/octet-stream – die JSON-Antworten mit Zugangsdaten bleiben ungepackt (kein BREACH).',
            '        gzip on;', '        gzip_types application/octet-stream;', '        gzip_min_length 1024;', '        gzip_comp_level 6;',
            '        fastcgi_param PRAXISHERZ_AGENT_ZERT $ssl_client_escaped_cert;', f'        fastcgi_param SCRIPT_FILENAME {CORE_ROOT}/public/index.php;',
            f'        fastcgi_pass unix:{CORE_SOCKET};', '    }',
            '    location ^~ /_agent-pruefen/ {', '        internal;',
            '        fastcgi_pass_request_body off;', '        fastcgi_buffer_size 32k;', '        fastcgi_buffers 8 32k;'] + _fastcgi_common() + [
            '        fastcgi_param CONTENT_LENGTH "";', '        fastcgi_param REQUEST_URI $uri;',
            '        fastcgi_param PRAXISHERZ_AGENT_ZERT $ssl_client_escaped_cert;',
            f'        fastcgi_param SCRIPT_FILENAME {CORE_ROOT}/public/index.php;', f'        fastcgi_pass unix:{CORE_SOCKET};', '    }',
            *(z for m in (registry or {}).get('modules', []) if m.get('web') for z in _agent_modul(m)),
            '    location / { return 404; }', '}', '']


def render(hostnames: list[str], registry: dict, pq: bool = True) -> str:
    names = server_names(hostnames)
    out = ['# Praxisherz – erzeugt von praxisherz-web. Nicht von Hand ändern: Änderungen gehen beim nächsten Erzeugen verloren.',
           '', '# Feste Dateien der Basis: Adressen mit ?v=<Prüfsumme> ändern sich mit dem Inhalt und dürfen ein Jahr liegen bleiben.',
           'map $arg_v $praxisherz_feste_dateien {', '    default "public, max-age=3600";', '    "~^[0-9a-f]{8}$" "public, max-age=31536000, immutable";', '}',
           '', '# Rückweg nach der Anmeldung: der Pfad, wie der Browser ihn geschickt hat ($uri wäre entschlüsselt und gehört in keine Kopfzeile),',
           '# und nur aus einfachen Zeichen; alles andere führt nach der Anmeldung zur Startseite (gleiche Zeichen wie Web::next).',
           'map $request_uri $praxisherz_weiter {', '    default "/";', '    "~^(?<praxisherz_pfad>/[A-Za-z0-9/_.-]{0,200})(?:\\?|$)" $praxisherz_pfad;', '}',
           '', '# Port 80: nur Weiterleitung auf https (keine Inhalte). Unbekannte Namen: Verbindung ohne Antwort schließen.',
           'server {', '    listen 80 default_server;', '    listen [::]:80 default_server;', '    server_tokens off;', '    access_log off;', '    return 444;', '}', '',
           'server {', '    listen 80;', '    listen [::]:80;', '    server_name ' + ' '.join(names) + ';', '    server_tokens off;', '    access_log off;',
           '    return 301 https://$host$request_uri;', '}',
           '', 'server {', '    listen 443 ssl default_server;', '    listen [::]:443 ssl default_server;', '    server_tokens off;',
           f'    ssl_certificate {CA_DIR}/server.crt;', f'    ssl_certificate_key {CA_DIR}/server.key;',
           '    # Unbekannte Namen: keine Seite. Den Handshake nicht abweisen – ohne SNI (Aufruf über die IP) bräche sonst jede',
           '    # Verbindung ab; nginx wählt den Server danach über die Kopfzeile Host.', '    return 421;', '}', '',
           'server {', '    listen 443 ssl;', '    listen [::]:443 ssl;', '    http2 on;', '    server_name ' + ' '.join(names) + ';',
           f'    ssl_certificate {CA_DIR}/server.crt;', f'    ssl_certificate_key {CA_DIR}/server.key;',
           '    ssl_protocols TLSv1.2 TLSv1.3;', '    ssl_prefer_server_ciphers off;', '    ssl_session_tickets off;',
           f'    ssl_ecdh_curve {PQ_GRUPPEN if pq else ERSATZ_GRUPPEN};',
           '    ssl_session_cache shared:praxisherz:10m;', '    server_tokens off;', '    ignore_invalid_headers on;', '    underscores_in_headers off;',
           '    client_max_body_size 1m;', '    access_log off;  # keine Adressen mit Vorgangs- oder Patientenbezug protokollieren',
           '    add_header Strict-Transport-Security "max-age=31536000" always;', '',
           '    location @anmelden { return 303 /anmelden?weiter=$praxisherz_weiter; }', '',
           '    location @verboten { return 403; }', '',
           '    # Kurze Pause beim Update oder Neustart: statt „502 Bad Gateway“ eine Seite, die sich selbst neu lädt', '    error_page 502 503 504 @wartung;',
           '    location @wartung {', '        default_type text/html;', f'        return 503 {WARTUNG};', '    }', '',
           '    # Prüfung für Module (nur intern über auth_request)', '    location ^~ /_auth/ {', '        internal;',
           '        # Der Körper der Anfrage geht nicht an die Prüfung, nginx prüft aber auch hier die Größe: ohne diese Zeile gälte das Limit',
           '        # des Servers (1m) und Uploads in Modulen (bis 25m) scheiterten schon an der Anmeldeprüfung mit 413.',
           '        client_max_body_size 25m;', '        fastcgi_pass_request_body off;', '        fastcgi_param CONTENT_LENGTH "";',
           '        # Platz für die Kopfzeilen der Prüfung (Menü, Personenliste für Module mit [web] personen); fastcgi_buffers muss',
           '        # mitwachsen, sonst lehnt nginx die Konfiguration ab (fastcgi_busy_buffers_size > Summe der Puffer).',
           '        fastcgi_buffer_size 32k;', '        fastcgi_buffers 8 32k;'] + _fastcgi_common() + [
           '        fastcgi_param REQUEST_URI $uri;  # sonst stünde hier die ursprüngliche Adresse',
           f'        fastcgi_param SCRIPT_FILENAME {CORE_ROOT}/public/index.php;', f'        fastcgi_pass unix:{CORE_SOCKET};', '    }', '',
           '    # Prüfung des Starter-Schlüssels für /starter/<modul> (nur intern über auth_request; der Schlüssel steht im Kopf Authorization;',
           '    # das Modul im Pfad, weil der Aufruf aus T2med je Modul abgeschaltet sein kann)',
           '    location ^~ /_starter-pruefen/ {', '        internal;', '        fastcgi_pass_request_body off;',
           '        fastcgi_param CONTENT_LENGTH "";'] + _fastcgi_common() + [
           '        fastcgi_param REQUEST_URI $uri;', f'        fastcgi_param SCRIPT_FILENAME {CORE_ROOT}/public/index.php;',
           f'        fastcgi_pass unix:{CORE_SOCKET};', '    }', '',
           '    location = /_health {', '        allow 127.0.0.1;', '        allow ::1;', '        deny all;'] + _fastcgi_common() + [
           f'        fastcgi_param SCRIPT_FILENAME {CORE_ROOT}/public/index.php;', f'        fastcgi_pass unix:{CORE_SOCKET};', '    }', '',
           '    location = /ca.crt {', f'        alias {CA_DIR}/ca.crt;', '        default_type application/x-x509-ca-cert;',
           '        add_header Content-Disposition "attachment; filename=praxisherz-ca.crt" always;', '    }', '',
           '    location ^~ /assets/ {', f'        alias {CORE_ROOT}/public/assets/;', '        add_header X-Content-Type-Options nosniff always;',
           '        # Eigene add_header-Zeilen heben die des Servers auf: Strict-Transport-Security hier noch einmal.',
           '        add_header Strict-Transport-Security "max-age=31536000" always;', '        add_header Cache-Control $praxisherz_feste_dateien;',
           '        # Nur feste Dateien (CSS, Skripte, Symbole) gepackt; Seiten und JSON mit Sitzungsmarken bleiben ungepackt (kein BREACH).',
           '        gzip on;', '        gzip_types text/css application/javascript text/javascript image/svg+xml;', '        gzip_min_length 1024;',
           '        gzip_comp_level 6;', '        gzip_vary on;', '    }', '',
           '    # Notfallruf: Jede offene Seite fragt alle 1,5 Sekunden, ob sich etwas geändert hat – eine Datei mit wenigen Zeichen, ohne PHP. Der Name ist',
           '    # geheim (32 Hex), der Inhalt ohne Aussage. Fehlt die Datei (Neustart), antwortet einmal die Basis und legt sie neu an.',
           '    location ~ "^/notruf-stand/([0-9a-f]{32})$" {', '        limit_except GET { deny all; }', f'        alias {NOTRUF_ORDNER}/$1;', '        default_type text/plain;',
           '        log_not_found off;',
           '        add_header Cache-Control no-store always;', '        add_header X-Content-Type-Options nosniff always;',
           '        add_header Strict-Transport-Security "max-age=31536000" always;',
           '        error_page 403 404 = @notruf_stand;', '    }',
           '    location @notruf_stand {'] + _fastcgi_common() + [
           f'        fastcgi_param SCRIPT_FILENAME {CORE_ROOT}/public/index.php;', f'        fastcgi_pass unix:{CORE_SOCKET};', '    }', '']
    for m in registry.get('modules', []):
        if m.get('web'):
            out += _module(m) + ['']
            if m.get('starters'):
                out += _starter_kontext(m) + ['']
    # Seitenbilder der Ausdrucke aus T2med: Was nicht in die Puffer passt, legte nginx sonst im Klartext als Zwischendatei auf die Platte
    for ort in ('^~ /patienten/ausdruck/', '= /unterwegs/api/seite'):
        out += [f'    location {ort} {{', '        fastcgi_buffer_size 16k;', '        fastcgi_buffers 80 16k;', '        fastcgi_max_temp_file_size 0;'] + _fastcgi_common() + [
                f'        fastcgi_param SCRIPT_FILENAME {CORE_ROOT}/public/index.php;', f'        fastcgi_pass unix:{CORE_SOCKET};', '    }', '']
    out += ['    # Basis: alle übrigen Pfade', '    location / {'] + _fastcgi_common() + [
            f'        fastcgi_param SCRIPT_FILENAME {CORE_ROOT}/public/index.php;', f'        fastcgi_pass unix:{CORE_SOCKET};', '    }', '}', '']
    out += _agent_server(names, pq, registry)
    return '\n'.join(out)
