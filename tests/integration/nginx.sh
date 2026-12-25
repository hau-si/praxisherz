#!/usr/bin/env bash
# Ende-zu-Ende-Prüfung der Basis mit echtem nginx und php-fpm: Installer, Zertifikat, Anmeldung, /_auth, Weitergabe an ein Modul.
# Läuft in GitHub Actions im Container ubuntu:26.04 als root, ohne systemd (Dienste werden hier von Hand gestartet).
# Nur Platzhalter-Namen (example.org); auf einem echten Server NICHT ausführen.
set -euo pipefail
repo=$(cd -- "$(dirname -- "$0")/../.." && pwd)
host=praxisherz.example.org
pw='Wiesen-Blume-Fahrrad-7'
T=$(mktemp -d)
fail() { echo "FEHLER: $*"; for f in "$T"/*.log /var/log/nginx/error.log; do [ -f "$f" ] && { echo "--- $f"; tail -n 40 "$f"; }; done; exit 1; }
c() { curl -sS --noproxy '*' --max-time 10 --cacert /etc/praxisherz/ca/ca.crt --resolve "$host:443:127.0.0.1" "$@"; }
code() { c -o /dev/null -w '%{http_code} %{redirect_url}' "$@"; }

echo '== Installer'
export PRAXISHERZ_OHNE_SYSTEMD=1
PRAXISHERZ_OHNE_SYSTEMD=1 bash "$repo/installer/install.sh" --name "$host" --praxis 'Praxis Beispiel'

echo '== Dienste starten'
phpv=$(php -r 'echo PHP_MAJOR_VERSION . "." . PHP_MINOR_VERSION;')
runuser -u ph-core -- "/usr/sbin/php-fpm$phpv" --nodaemonize --fpm-config /etc/praxisherz/core/php-fpm.conf > "$T/php.log" 2>&1 &
for _ in $(seq 1 50); do [ -S /run/praxisherz/core/web.sock ] && break; sleep 0.2; done
[ -S /run/praxisherz/core/web.sock ] || fail 'php-fpm-Socket fehlt'
[ "$(stat -c '%a %U %G' /run/praxisherz/core)" = '750 ph-core www-data' ] || fail 'Socket-Ordner falsch geschützt'
nginx
sleep 1

echo '== Zertifikat und Servername'
c "https://$host/_health" | grep -- '"status":"ok"' >/dev/null || fail 'Gesundheitsprüfung'
c "https://$host/anmelden" | grep -- '<h1>Anmelden</h1>' >/dev/null || fail 'Anmeldeseite'
[ "$(curl -s -o /dev/null -w "%{http_code}" --noproxy "*" --max-time 5 -k --resolve "evil.example:443:127.0.0.1" https://evil.example/)" = 421 ] || fail "fremder Servername bekommt eine Seite"
[ "$(code "https://$host/_auth/beispiel")" = '404 ' ] || fail '/_auth von außen erreichbar'
heads=$(c -I "https://$host/anmelden" | tr -d '\r')   # Kopfzeilen enden auf \r\n
grep -qi '^content-security-policy:' <<< "$heads" || fail 'CSP fehlt'
grep -qi '^strict-transport-security:' <<< "$heads" || fail 'HSTS fehlt'
grep -qi '^server: nginx$' <<< "$heads" || fail "Serverversion wird verraten: $(grep -i '^server:' <<< "$heads")"
[ "$(c -o /dev/null -w '%{http_code}' "https://$host/ca.crt")" = 200 ] || fail 'ca.crt nicht abrufbar'
[ "$(code "https://$host/assets/core.js")" = '200 ' ] || fail 'assets fehlen'

echo '== Erster Admin über den Einrichtungslink'
link=$(/opt/praxisherz/core/current/bin/praxisherz-admin einrichtungslink | grep -o 'https://[^ ]*')
[ -n "$link" ] || fail 'kein Einrichtungslink'
[ "$(stat -c %U /var/lib/praxisherz/core/core.sqlite)" = ph-core ] || fail 'Datenbank gehört nicht ph-core'
r=$(code -c "$T/anna" -b "$T/anna" -H "Origin: https://$host" --data-urlencode "t=${link##*t=}" -d login=anna --data-urlencode "password=$pw" --data-urlencode "password2=$pw" "https://$host/einrichten")
[ "$r" = "303 https://$host/konto/otp?empfohlen=1&weiter=%2F" ] || fail "Einrichtung: $r"
[ "$(code -b "$T/anna" "https://$host/")" = "200 " ] || fail 'Admin ohne OTP (App nur empfohlen) kommt nicht weiter'

echo '== Modul hinter nginx'
id ph-beispiel >/dev/null 2>&1 || useradd --system --no-create-home --shell /usr/sbin/nologin ph-beispiel
install -d -m 0750 -o ph-beispiel -g www-data /run/praxisherz/beispiel
runuser -u ph-beispiel -- python3 -I "$repo/tests/integration/echo-modul.py" /run/praxisherz/beispiel/web.sock > "$T/modul.log" 2>&1 &
for _ in $(seq 1 50); do [ -S /run/praxisherz/beispiel/web.sock ] && break; sleep 0.2; done
# Nur das Beispielmodul (die Kasse wird weiter unten über die Modulverwaltung installiert).
mkdir -p "$T/module" && cp -r "$repo/modules/beispiel" "$T/module/"
PRAXISHERZ_NGINX_RELOAD='' /opt/praxisherz/core/current/bin/praxisherz-web schreiben "$T/module" || fail 'praxisherz-web'
nginx -s reload; sleep 1
[ "$(stat -c '%a %U %G' /etc/praxisherz/schluessel/beispiel.key)" = '640 root ph-beispiel' ] || fail 'Modulschlüssel falsch geschützt'
[ "$(stat -c '%a %U %G' /etc/praxisherz/verbindungen/module/beispiel.json)" = '640 root ph-beispiel' ] || fail 'Verbindungsdatei des Moduls falsch geschützt'
if runuser -u ph-core -- cat /etc/praxisherz/schluessel/beispiel.key >/dev/null 2>&1; then fail 'ph-core liest den Modulschlüssel'; fi

runuser -u ph-core -- php -r '
require "/opt/praxisherz/core/current/php/bootstrap.php";
use Praxisherz\Core\{Config, Database, Modules, Secrets, Users};
$c = Config::load("/etc/praxisherz/core/core.json"); $db = new Database($c->dataDir); $db->migrate();
$u = new Users($db, Secrets::fromFile($c->secretKey), new Modules($c->modules));
$b = $u->create("bert", "Bert", false); $u->setPassword($b, "Sonnen-Uhr-Garten-3"); $u->setAccess($b, "beispiel", false, ["ansehen"]);
$k = $u->create("carla", "", false); $u->setPassword($k, "Sonnen-Uhr-Garten-3");' || fail 'Testkonten'

[ "$(code "https://$host/beispiel/liste")" = "303 https://$host/anmelden?weiter=/beispiel/liste" ] || fail 'Modul ohne Anmeldung erreichbar'
[ "$(code "https://$host/beispiel")" = "301 https://$host/beispiel/" ] || fail 'Weiterleitung auf /beispiel/'
login() { [ "$(code -c "$T/$1" -b "$T/$1" -H "Origin: https://$host" -d "login=$1" -d 'password=Sonnen-Uhr-Garten-3' "https://$host/anmelden")" = "303 https://$host/" ] || fail "Anmeldung $1"; }
login bert; login carla
out=$(c -b "$T/bert" -H 'X-Praxisherz-Benutzer: anna' -H 'X-Praxisherz-Rolle: admin' -H 'X-Praxisherz-Rechte: alles' -H 'X_Praxisherz_Benutzer: anna' "https://$host/beispiel/liste")
echo "$out" | python3 -c '
import json, sys
d = json.load(sys.stdin)["kopfzeilen"]
want = {"x-praxisherz-benutzer": ["bert"], "x-praxisherz-name": ["Bert"], "x-praxisherz-rolle": ["mitarbeiter"], "x-praxisherz-rechte": ["ansehen"], "x-praxisherz-pfad": ["/beispiel"]}
for k, v in want.items():
    assert d.get(k) == v, (k, d.get(k))
assert len(d.get("x-praxisherz-csrf", [""])[0]) == 64, d
' || fail "Weitergabe an das Modul falsch oder fälschbar: $out"
[ "$(c -b "$T/carla" -o /dev/null -w '%{http_code}' "https://$host/beispiel/liste")" = 403 ] || fail 'Konto ohne Recht erreicht das Modul'
[ "$(c -b "$T/bert" -o /dev/null -w '%{http_code}' "https://$host/verwaltung/benutzer")" = 403 ] || fail 'Mitarbeiter in der Verwaltung'

echo '== Erneut installieren ändert nichts Wichtiges'
fp=$(/opt/praxisherz/core/current/bin/praxisherz-zertifikat status | head -1)
key=$(sha256sum /etc/praxisherz/core/secret.key)
# Der erste Lauf hat die Agent-Programme gebaut (wie aus einem Git-Klon). Der zweite findet sie fertig vor, wie im Release-Archiv: Beide Wege des Installers
# sind geprüft, und das Bauen (eineinhalb Minuten) läuft nur einmal. $repo ist hier eine Kopie (tests/integration/ubuntu-26-04.sh).
agent=/opt/praxisherz/core/current/client-dist/SHA256SUMS
[ -f "$agent" ] || fail 'Agent-Programme nicht gebaut'
gebaut=$(sha256sum < "$agent"); cp -r -- "${agent%/*}" "$repo/core/client-dist"
PRAXISHERZ_OHNE_SYSTEMD=1 bash "$repo/installer/install.sh" > "$T/zweiter-lauf.log" 2>&1 || fail 'zweiter Lauf'
[ "$gebaut" = "$(sha256sum < "$agent")" ] || fail 'Mitgelieferte Agent-Programme nicht übernommen'
if grep -q 'Agent-Programme bauen' "$T/zweiter-lauf.log"; then fail 'Mitgelieferte Agent-Programme noch einmal gebaut'; fi
[ "$fp" = "$(/opt/praxisherz/core/current/bin/praxisherz-zertifikat status | head -1)" ] || fail 'CA beim zweiten Lauf ersetzt'
[ "$key" = "$(sha256sum /etc/praxisherz/core/secret.key)" ] || fail 'Schlüssel beim zweiten Lauf ersetzt'
[ "$(stat -c '%a %U %G' /etc/praxisherz/core/secret.key)" = '640 root ph-core' ] || fail 'Schlüsselrechte'
[ "$(stat -c '%a %U' /etc/praxisherz/ca/ca.key)" = '600 root' ] || fail 'CA-Schlüsselrechte'
[ "$(stat -c '%a %U' /var/lib/praxisherz/core)" = '700 ph-core' ] || fail 'Datenordner'
[ "$(stat -c '%a %U' /var/lib/praxisherz/core/anfragen)" = '700 ph-core' ] || fail 'Anfrageordner'
for u in praxisherz-firewall.path praxisherz-firewall-anwenden.service praxisherz-firewall.service; do [ -f "/etc/systemd/system/$u" ] || fail "$u fehlt"; done
/opt/praxisherz/core/current/bin/praxisherz-firewall laden || fail 'Firewall laden ohne Regeln'
for u in praxisherz-update.path praxisherz-update-anwenden.service praxisherz-update-pruefen.service praxisherz-update-pruefen.timer praxisherz-update-start.service; do
  [ -f "/etc/systemd/system/$u" ] || fail "$u fehlt"; done
[ -f /opt/praxisherz/core/current/installer/install.sh ] || fail 'Installer nicht im Versionsordner'
[ -d /etc/praxisherz/release-keys ] || fail 'Schlüsselordner fehlt'
id ph-ablage >/dev/null || fail 'Benutzer ph-ablage fehlt'
[ -f /var/lib/praxisherz/ablage/.ssh/id_ed25519.pub ] || fail 'SSH-Schlüssel des Netzwerkspeichers fehlt'
[ "$(stat -c '%a %U %G' /etc/praxisherz/verbindungen/ablage.json)" = '640 root ph-ablage' ] || fail 'ablage.json falsch geschützt'
runuser -u ph-ablage -- /opt/praxisherz/core/current/bin/praxisherz-ablage abarbeiten || fail 'praxisherz-ablage ohne Aufträge'
if runuser -u ph-core -- cat /etc/praxisherz/verbindungen/ablage.json >/dev/null 2>&1; then fail 'ph-core liest die NAS-Zugangsdaten'; fi

/opt/praxisherz/core/current/bin/praxisherz-update start || fail 'praxisherz-update start'

echo '== Drucken, Sicherheitsupdates, Überblick'
cmp -s /etc/cups/cupsd.conf /opt/praxisherz/core/current/installer/vorlagen/cupsd.conf || fail 'cupsd.conf nicht aus der Vorlage'
cmp -s /etc/samba/smb.conf /opt/praxisherz/core/current/installer/vorlagen/smb.conf || fail 'smb.conf nicht aus der Vorlage'
[ -f /etc/praxisherz/original/smb.conf ] || fail 'ursprüngliche smb.conf nicht gesichert'
ls /etc/cups/cupsd.conf.praxisherz-vorher /etc/samba/smb.conf.praxisherz-vorher >/dev/null 2>&1 && fail 'Zwischenkopien bleiben liegen'
if testparm -s --suppress-prompt /etc/samba/smb.conf 2>/dev/null | grep -E '^\[' | grep -v -- '^\[global\]' >/dev/null; then fail 'Samba hat Freigaben ohne Auftrag'; fi
grep -q 'Automatic-Reboot "false"' /etc/apt/apt.conf.d/52praxisherz-unattended || fail 'unattended-upgrades ohne Neustart-Sperre'
[ -d /var/lib/praxisherz/ueberblick ] || fail 'Ordner für Überblicke fehlt'
for u in praxisherz-ueberblick.path praxisherz-ueberblick.service praxisherz-ueberblick.timer; do [ -f "/etc/systemd/system/$u" ] || fail "$u fehlt"; done

echo '== Update-Seite'
runuser -u ph-core -- php -r '
require "/opt/praxisherz/core/current/php/bootstrap.php";
$c = Praxisherz\Core\Config::load("/etc/praxisherz/core/core.json"); $db = new Praxisherz\Core\Database($c->dataDir);
$u = new Praxisherz\Core\Users($db, Praxisherz\Core\Secrets::fromFile($c->secretKey), new Praxisherz\Core\Modules($c->modules));
$id = $u->create("dora", "", true); $u->setPassword($id, "Sonnen-Uhr-Garten-3"); $u->enableOtp($id, "JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP", 0);' || fail 'Admin für Update-Test'
code=$(php -r 'require "/opt/praxisherz/core/current/php/bootstrap.php"; echo Praxisherz\Core\Totp::code("JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP", Praxisherz\Core\Totp::step());')
[ "$(code -c "$T/dora" -b "$T/dora" -H "Origin: https://$host" -d login=dora -d 'password=Sonnen-Uhr-Garten-3' "https://$host/anmelden")" = "303 https://$host/anmelden/code" ] || fail 'Admin-Anmeldung'
[ "$(code -c "$T/dora" -b "$T/dora" -H "Origin: https://$host" -d "code=$code" "https://$host/anmelden/code")" = "303 https://$host/" ] || fail 'Admin-Code'
c -b "$T/dora" "https://$host/verwaltung/updates" | grep -- 'Installiert: Basis ' >/dev/null || fail 'Update-Seite'
c -b "$T/dora" "https://$host/verwaltung/firewall" | grep -- 'Freigegebene Netze' >/dev/null || fail 'Firewall-Seite'
c -b "$T/dora" "https://$host/verwaltung/verbindungen" | grep -- 'href="/verwaltung/t2med"' >/dev/null || fail 'Verbindungsseite'
c -b "$T/dora" "https://$host/verwaltung/t2med" | grep -- 'Verbindung zu T2med (FHIR)' >/dev/null || fail 'Seite T2med'
c -b "$T/dora" "https://$host/verwaltung/einrichtung" | grep -- 'Admin mit Authenticator-App' >/dev/null || fail 'Einrichtungsseite'
c "https://$host/.well-known/openid-configuration" | grep -F -- "\"issuer\":\"https://$host\"" >/dev/null || fail 'OIDC-Discovery über nginx'
c "https://$host/oidc/jwks" | grep -- '"crv":"P-256"' >/dev/null || fail 'OIDC-JWKS über nginx'
[ "$(code -X POST "https://$host/oidc/token" -d grant_type=authorization_code -d code=x -d client_id=unbekannt)" = '401 ' ] || fail 'OIDC-Token ohne Client nicht 401'
c -b "$T/dora" "https://$host/verwaltung/sso" | grep -- 'Dienst hinzufügen' >/dev/null || fail 'Seite Dienste'
c "https://$host/hilfe/arbeitsplatz" | grep -- "$(openssl x509 -in /etc/praxisherz/ca/ca.crt -noout -fingerprint -sha256 | cut -d= -f2)" >/dev/null || fail 'Hilfe Arbeitsplätze ohne Fingerabdruck'
# Die Seiten müssen Status und Einheiten der root-Dienste sehen (open_basedir von php-fpm).
for p in firewall updates verbindungen t2med sicherung einrichtung drucker sso module; do
  if c -b "$T/dora" "https://$host/verwaltung/$p" | grep -- 'Bitte den Installer ausführen' >/dev/null; then fail "Seite $p sieht ihren Dienst nicht"; fi
done
c -b "$T/dora" "https://$host/verwaltung/verbindungen?v=ablage" | grep -- 'ssh-ed25519 ' >/dev/null || fail 'Verbindungsseite zeigt den SSH-Schlüssel nicht (Status unlesbar)'
runuser -u ph-core -- php -d open_basedir="$(sed -n 's/^php_admin_value\[open_basedir\] = //p' /etc/praxisherz/core/php-fpm.conf)" -r 'exit(is_executable("/usr/bin/qrencode") ? 0 : 1);' \
  || fail 'qrencode unter open_basedir nicht erreichbar (QR-Code für OTP)'

echo '== Sicherung (echtes restic, Ziel: lokaler Ordner)'
for u in praxisherz-sicherung.path praxisherz-sicherung-anwenden.service praxisherz-sicherung.service praxisherz-sicherung.timer; do [ -f "/etc/systemd/system/$u" ] || fail "$u fehlt"; done
sicher() { runuser -u ph-core -- sh -c "umask 077; printf '%s' '$1' > /var/lib/praxisherz/core/anfragen/sicherung.json"; /opt/praxisherz/core/current/bin/praxisherz-sicherung anwenden
  python3 -c 'import json,sys; s=json.load(open("/var/lib/praxisherz/sicherung/status.json"))["letzte"]; print(s["meldung"]); sys.exit(0 if s["ok"] else 1)' || fail "Sicherung: $1"; }
sicher '{"action":"einrichten","ziel":{"art":"lokal","pfad":"/srv/test-sicherung"},"praxis":"Praxis Beispiel"}'
[ "$(stat -c '%a %U' /etc/praxisherz/sicherung/passwort)" = '600 root' ] || fail 'Sicherungspasswort falsch geschützt'
if runuser -u ph-core -- cat /etc/praxisherz/sicherung/passwort >/dev/null 2>&1; then fail 'ph-core liest das Sicherungspasswort'; fi
blatt=$(c -b "$T/dora" "https://$host/verwaltung/sicherung/blatt")
grep -qF "$(cat /etc/praxisherz/sicherung/passwort)" <<< "$blatt" || fail "Schlüsselblatt: $(head -c 300 <<< "$blatt")"
sicher '{"action":"jetzt"}'
sicher '{"action":"probe"}'
sicher '{"action":"pruefen","lesen":true}'
snap=$(python3 -c 'import json; print(json.load(open("/var/lib/praxisherz/sicherung/status.json"))["schnappschuesse"][-1]["id"])')
sql() { runuser -u ph-core -- php -r '$p = new PDO("sqlite:/var/lib/praxisherz/core/core.sqlite"); $r = $p->query($argv[1]); echo $r ? $r->fetchColumn() : "";' "$1"; }
sql "INSERT INTO settings VALUES ('test_nach_sicherung', '1', 0)" >/dev/null
[ "$(sql "SELECT count(*) FROM settings WHERE key = 'test_nach_sicherung'")" = 1 ] || fail 'Testeintrag'
sicher "{\"action\":\"wiederherstellen\",\"teil\":\"core\",\"snapshot\":\"$snap\"}"
[ "$(sql "SELECT count(*) FROM settings WHERE key = 'test_nach_sicherung'")" = 0 ] || fail 'Wiederherstellung hat den späteren Eintrag nicht entfernt'
[ "$(sql "SELECT count(*) FROM users WHERE login = 'dora'")" = 1 ] || fail 'Benutzer nach Wiederherstellung fehlt'
[ "$(stat -c '%U' /var/lib/praxisherz/core/core.sqlite)" = ph-core ] || fail 'Datenbank nach Wiederherstellung nicht ph-core'
c -b "$T/dora" "https://$host/verwaltung/sicherung" | grep -- 'Letzte Sicherung' >/dev/null || fail 'Sicherungsseite'
sicher '{"action":"export","passwort":"Ein-langes-Export-Passwort"}'
c -b "$T/dora" -o "$T/export.kse" "https://$host/verwaltung/sicherung/export" || fail 'Export herunterladen'
head -c 32 "$T/export.kse" | grep -- '^PRAXISHERZ-EINSTELLUNGEN 1 ' >/dev/null || fail 'Export-Datei falsch'
if grep -qa 'BEGIN' "$T/export.kse"; then fail 'Export enthält Klartext'; fi
python3 -I -c 'import sys; sys.path.insert(0, "/opt/praxisherz/core/current/lib"); from pathlib import Path; from praxisherz import sicherung as s
f = s.import_settings(Path(sys.argv[1]), "Ein-langes-Export-Passwort", False, Path(sys.argv[2])); sys.exit(0 if f else 1)' "$T/export.kse" "$T/ansicht" || fail 'Export entschlüsseln'
cmp -s "$T/ansicht/etc/praxisherz/ca/ca.crt" /etc/praxisherz/ca/ca.crt || fail 'CA fehlt im Export'
[ ! -e "$T/ansicht/etc/praxisherz/sicherung/passwort" ] || fail 'Sicherungspasswort ohne Auswahl im Export'
sicher '{"action":"blatt-gedruckt"}'
[ ! -e /var/lib/praxisherz/sicherung/blatt.html ] || fail 'Blatt nicht gelöscht'

echo '== Servername ändern (Einrichtung → Server)'
[ -f /etc/systemd/system/praxisherz-servername.path ] || fail 'praxisherz-servername.path fehlt'
c -b "$T/dora" -H "Origin: https://$host" "https://$host/verwaltung/server" | grep -- 'Name des Servers' >/dev/null || fail 'Seite Server'
runuser -u ph-core -- sh -c "umask 077; printf '%s' '{\"namen\":[\"$host\",\"praxisherz.praxis.internal\",\"10.11.12.13\"],\"praxis\":\"Praxis Test\"}' > /var/lib/praxisherz/core/anfragen/servername.json"
PRAXISHERZ_NGINX_RELOAD='nginx -s reload' /opt/praxisherz/core/current/bin/praxisherz-servername anwenden
python3 -c 'import json,sys; s=json.load(open("/var/lib/praxisherz/servername/status.json"))["letzte"]; print(s["meldung"]); sys.exit(0 if s["ok"] else 1)' || fail 'Servername nicht übernommen'
openssl x509 -in /etc/praxisherz/ca/server.crt -noout -ext subjectAltName | grep -- 'DNS:praxisherz.praxis.internal' >/dev/null || fail 'Zertifikat ohne neuen Namen'
sleep 1
curl -fsS --noproxy '*' --max-time 10 --cacert /etc/praxisherz/ca/ca.crt --resolve "praxisherz.praxis.internal:443:127.0.0.1" -o /dev/null https://praxisherz.praxis.internal/anmelden || fail 'neuer Name nicht erreichbar'
# Aufruf über die IP: Browser schicken dabei kein SNI – muss trotzdem gehen.
curl -fsS --noproxy '*' --max-time 10 --cacert /etc/praxisherz/ca/ca.crt --connect-to "10.11.12.13:443:127.0.0.1:443" -o /dev/null https://10.11.12.13/anmelden || fail 'Aufruf über die IP (ohne SNI) geht nicht'
[ "$(curl -s -o /dev/null -w '%{http_code}' --noproxy '*' --max-time 10 -k --resolve "fremd.example.net:443:127.0.0.1" https://fremd.example.net/)" = 421 ] || fail 'fremder Name nicht mit 421 abgewiesen'
if /opt/praxisherz/core/current/bin/praxisherz-servername setzen bank.example.net 2>/dev/null; then fail 'Name außerhalb der Zertifizierungsstelle angenommen'; fi
PRAXISHERZ_NGINX_RELOAD='nginx -s reload' /opt/praxisherz/core/current/bin/praxisherz-servername setzen "$host" || fail 'Servername zurücksetzen'
sleep 1

echo '== Drucker (echtes CUPS ohne systemd)'
for u in praxisherz-drucker.path praxisherz-drucker-anwenden.service praxisherz-drucker.timer; do [ -f "/etc/systemd/system/$u" ] || fail "$u fehlt"; done
# ippeveprinter braucht DNS-SD (avahi über D-Bus); im Container von Hand starten.
install -d -m 0755 /run/dbus && dbus-daemon --system --fork || fail 'dbus startet nicht'
avahi-daemon -D || fail 'avahi startet nicht'
/usr/sbin/cupsd || fail 'cupsd startet nicht'
for _ in $(seq 1 50); do [ -S /run/cups/cups.sock ] && break; sleep 0.2; done
if id -nG ph-core | grep -qw lpadmin; then fail 'ph-core ist in der Gruppe lpadmin'; fi
drucker() { runuser -u ph-core -- sh -c "umask 077; printf '%s' '$1' > /var/lib/praxisherz/core/anfragen/drucker.json"; /opt/praxisherz/core/current/bin/praxisherz-drucker anwenden
  python3 -c 'import json,sys; s=json.load(open("/var/lib/praxisherz/drucker/status.json"))["letzte"]; print(s["meldung"]); sys.exit(0 if s["ok"] else 1)' || fail "Drucker: $1"; }
drucker '{"action":"anlegen","art":"bon","name":"Bon-Test","adresse":"socket://192.0.2.50:9100","freigabe":["samba"]}'
lpstat -v Bon-Test | grep -- 'socket://192.0.2.50:9100' >/dev/null || fail 'Warteschlange fehlt in CUPS'
testparm -s --suppress-prompt 2>/dev/null | grep -- '^\[Bon-Test\]' >/dev/null || fail 'Samba-Freigabe fehlt'
# Programmordner wie bei einer echten Installation: root-eigene Kopie (der Arbeitsordner der CI ist für ph-beispiel nicht lesbar).
install -d -m 0755 /opt/praxisherz/beispiel/releases && rm -rf /opt/praxisherz/beispiel/releases/test && cp -r "$repo/modules/beispiel" /opt/praxisherz/beispiel/releases/test
chmod -R u=rwX,go=rX /opt/praxisherz/beispiel/releases/test && ln -sfn releases/test /opt/praxisherz/beispiel/current
install -d -m 0750 -o ph-beispiel -g ph-beispiel /var/lib/praxisherz/beispiel
[ "$(stat -c '%a %U' /usr/lib/cups/backend/praxisherz-leer)" = '755 root' ] || fail 'Backend praxisherz-leer fehlt'
grep -q 'include = /etc/samba/praxisherz-netz.conf' /etc/samba/smb.conf || fail 'smb.conf ohne Windows-Netz'
[ "$(testparm -s --suppress-prompt --parameter-name=workgroup 2>/dev/null)" = WORKGROUP ] || fail 'Arbeitsgruppe fehlt'
# Der zweite Lauf des Installers hat das Modulverzeichnis geleert; praxisherz-web schreiben gleicht die Drucker mit ab.
PRAXISHERZ_NGINX_RELOAD='' /opt/praxisherz/core/current/bin/praxisherz-web schreiben "$T/module" || fail 'praxisherz-web mit Modul'
lpstat -v Beispiel-Drucker | grep -- 'praxisherz-beispiel-beispiel-drucker:/Beispiel-Drucker' >/dev/null || fail 'virtueller Drucker fehlt'
[ "$(stat -c '%a %U' /usr/lib/cups/backend/praxisherz-beispiel-beispiel-drucker)" = '755 root' ] || fail 'Backend falsch geschützt'
# IPP-Everywhere-Drucker des Moduls (ippeveprinter als ph-beispiel, nur localhost)
grep -q '^User=ph-beispiel' /etc/systemd/system/praxisherz-drucker-beispiel-beispiel-pdf.service || fail 'Einheit des IPP-Druckers fehlt'
if ! lpstat -v Beispiel-PDF 2>/dev/null | grep -- 'ipp://localhost:471' >/dev/null; then
  ls -l /usr/sbin/ippeveprinter 2>&1 || true; cat /var/lib/praxisherz/drucker/*.log 2>&1 | tail -n 20 || true; env | grep -c PRAXISHERZ_OHNE_SYSTEMD || true
  runuser -u ph-beispiel -- test -x /opt/praxisherz/beispiel/current/printer/praxisherz-beispiel-druck || echo 'ph-beispiel kann das Programm nicht ausführen'
  fail 'IPP-Everywhere-Drucker fehlt in CUPS'
fi
pgrep -u ph-beispiel -f ippeveprinter >/dev/null || fail 'ippeveprinter läuft nicht als ph-beispiel'
lp -d Beispiel-PDF "$repo/tests/integration/test.pdf" | grep -- 'request id is Beispiel-PDF-' >/dev/null || fail 'Auftrag an den IPP-Drucker'
for _ in $(seq 1 30); do [ -s /var/lib/praxisherz/beispiel/letzter-auftrag ] && break; sleep 0.5; done
[ -s /var/lib/praxisherz/beispiel/letzter-auftrag ] && echo "IPP-Drucker hat den Auftrag erhalten ($(cat /var/lib/praxisherz/beispiel/letzter-auftrag) Byte)." \
  || echo 'Hinweis: Der Auftrag kam (noch) nicht beim Programm des Moduls an (Filter von CUPS im Container?).'
drucker '{"action":"arbeitsgruppe","arbeitsgruppe":"PRAXIS"}'
[ "$(testparm -s --suppress-prompt --parameter-name=workgroup 2>/dev/null)" = PRAXIS ] || fail 'Arbeitsgruppe nicht übernommen'
runuser -u ph-beispiel -- php -r 'require "/opt/praxisherz/core/current/php/modul/Praxisherz.php"; $k = new PraxisherzModul("beispiel", ["X" => "1"]);
  echo $k->drucken("Beispiel-Drucker", "%PDF-1.4 erfunden", "Test"), "\n";' | grep -- '^Beispiel-Drucker-' >/dev/null || fail 'Modul druckt nicht'
c -b "$T/dora" "https://$host/verwaltung/drucker" | grep -- 'Bon-Test' >/dev/null || fail 'Druckerseite'
drucker '{"action":"entfernen","name":"Bon-Test"}'
if lpstat -v Bon-Test >/dev/null 2>&1; then fail 'Warteschlange nicht entfernt'; fi
rm -rf /opt/praxisherz/beispiel
PRAXISHERZ_NGINX_RELOAD='' /opt/praxisherz/core/current/bin/praxisherz-web schreiben || fail 'praxisherz-web ohne Modul'
if lpstat -v Beispiel-Drucker >/dev/null 2>&1; then fail 'virtueller Drucker nach Entfernen des Moduls noch da'; fi
[ ! -e /usr/lib/cups/backend/praxisherz-beispiel-beispiel-drucker ] || fail 'Backend nach Entfernen noch da'
[ ! -e /etc/systemd/system/praxisherz-drucker-beispiel-beispiel-pdf.service ] || fail 'Einheit des IPP-Druckers nach Entfernen noch da'
if lpstat -v Beispiel-PDF >/dev/null 2>&1; then fail 'IPP-Drucker nach Entfernen des Moduls noch da'; fi
pkill -u ph-beispiel -f ippeveprinter || true

echo '== Modul Kasse über die Modulverwaltung'
[ -f /opt/praxisherz/core/current/modules/kasse/module.toml ] || fail 'Kasse nicht mit der Basis geliefert'
[ ! -e /opt/praxisherz/core/current/modules/beispiel ] || fail 'Beispielmodul mitgeliefert'
/opt/praxisherz/core/current/bin/praxisherz-module liste | grep -- '^verfügbar *kasse' >/dev/null || fail 'Kasse nicht im Angebot'
/opt/praxisherz/core/current/bin/praxisherz-module installieren kasse > "$T/kasse-installieren.log" 2>&1 || fail 'Kasse installieren'
[ "$(stat -c '%a %U' /var/lib/praxisherz/kasse)" = '700 ph-kasse' ] || fail 'Datenordner der Kasse'
[ "$(stat -c '%a %U %G' /run/praxisherz/kasse)" = '750 ph-kasse www-data' ] || fail 'Socket-Ordner der Kasse'
[ "$(stat -c '%U' /opt/praxisherz/kasse/current/src/App.php)" = root ] || fail 'Programm der Kasse nicht root-eigen'
[ -f /var/lib/praxisherz/kasse/grundwerte.json ] && [ "$(stat -c '%a %U' /var/lib/praxisherz/kasse/grundwerte.json)" = '600 ph-kasse' ] || fail 'Grundwerte der Kasse'
grep -q '^User=ph-kasse' /etc/systemd/system/praxisherz-kasse-php.service || fail 'Einheit der Kasse'
runuser -u ph-kasse -- "/usr/sbin/php-fpm$phpv" --nodaemonize --fpm-config /etc/praxisherz/module/kasse/php-fpm.conf > "$T/kasse-php.log" 2>&1 &
for _ in $(seq 1 50); do [ -S /run/praxisherz/kasse/web.sock ] && break; sleep 0.2; done
[ -S /run/praxisherz/kasse/web.sock ] || fail 'php-fpm der Kasse startet nicht'
nginx -s reload; sleep 1
[ "$(code "https://$host/kasse/")" = "303 https://$host/anmelden?weiter=/kasse/" ] || fail 'Kasse ohne Anmeldung'
[ "$(c -b "$T/bert" -o /dev/null -w '%{http_code}' "https://$host/kasse/")" = 403 ] || fail 'Kasse ohne Recht erreichbar'
runuser -u ph-core -- php -r '
require "/opt/praxisherz/core/current/php/bootstrap.php";
$c = Praxisherz\Core\Config::load("/etc/praxisherz/core/core.json"); $db = new Praxisherz\Core\Database($c->dataDir);
$u = new Praxisherz\Core\Users($db, Praxisherz\Core\Secrets::fromFile($c->secretKey), new Praxisherz\Core\Modules($c->modules));
$u->setAccess((int)$u->byLogin("bert")["id"], "kasse", false, ["kassieren"]);' || fail 'Recht Kassieren vergeben'
page=$(c -b "$T/bert" "https://$host/kasse/")
grep -q 'data-base="/kasse/"' <<< "$page" || fail "Kasse-Seite: $(head -c 400 <<< "$page")"
[ "$(code -b "$T/bert" "https://$host/kasse/assets/app.js")" = '200 ' ] || fail 'Dateien der Kasse'
kcsrf=$(sed -n 's/.*name="praxisherz-csrf" content="\([0-9a-f]*\)".*/\1/p' <<< "$page")
r=$(c -b "$T/bert" -H "Origin: https://$host" -H "X-Praxisherz-Csrf: $kcsrf" -H 'Content-Type: application/json' -d '{"action":"demo"}' "https://$host/kasse/api.php")
python3 -c 'import json,sys; u=json.loads(sys.argv[1])["url"]; sys.exit(0 if u.startswith("https://"+sys.argv[2]+"/kasse/#launch=") else 1)' "$r" "$host" || fail "Testpatient in der Kasse: $r"
[ "$(c -b "$T/bert" -o /dev/null -w '%{http_code}' "https://$host/kasse/settings.php")" = 403 ] || fail 'Einstellungen ohne Recht'
lpstat -v vKasse 2>/dev/null | grep -- 'ipp://localhost:471' >/dev/null || echo 'Hinweis: Drucker „vKasse“ im Container nicht angelegt.'
c -b "$T/dora" "https://$host/verwaltung/module" | grep -E -- 'mod-name">Kasse</p>.*mod-ver">2\.' >/dev/null || fail 'Seite Module'
/opt/praxisherz/core/current/bin/praxisherz-module entfernen kasse > /dev/null || fail 'Kasse entfernen'
[ ! -e /opt/praxisherz/kasse ] && [ -d /var/lib/praxisherz/kasse ] || fail 'Entfernen: Programm noch da oder Daten weg'
pkill -u ph-kasse -f php-fpm || true

echo 'Ende-zu-Ende-Prüfung bestanden.'
