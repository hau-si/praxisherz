#!/usr/bin/env bash
# Praxisherz: Installer der Basis für Ubuntu Server 26.04 LTS.
#
#   sudo bash installer/install.sh                         (Erstinstallation; Name und Praxis danach im Webinterface)
#   sudo bash installer/install.sh --name praxisherz [--name 192.0.2.10] [--praxis "Praxis Dr. Muster"]
#   sudo bash installer/install.sh --wiederherstellen     (neue VM nach Totalausfall: alles aus der Sicherung holen)
#   sudo bash installer/install.sh --admin-reset NAME     (Admin-Zugang an der Konsole zurücksetzen, wie praxisherz-admin)
#   sudo bash installer/install.sh --kanal beta           (Update-Kanal festlegen: stabil oder beta)
#   sudo bash installer/install.sh --aeltere-erlauben     (ältere Version über eine neuere installieren; nur im Notfall)
#
# Mehrfaches Ausführen ist erlaubt: Vorhandenes (Schlüssel, Zertifizierungsstelle, Daten) bleibt erhalten.
# Richtet ein: Anmeldung, Zertifizierungsstelle, nginx/php-fpm, Firewall, Updater, Verbindungen, Sicherung, CUPS und Samba
# als Druckserver, automatische Sicherheitsupdates, AppArmor-Ergänzungen der Module, Einrichtungs-Überblick.
# Anleitung: docs/INSTALLATION.md. Für eine unbeaufsichtigte Installation: installer/autoinstall.yaml.
set -Eeuo pipefail

# Bricht ein Schritt ab, sagt das Skript, wo und was als Nächstes zu tun ist (statt nur die Meldung des gescheiterten Befehls zu zeigen).
schritt='Vorbereitung'
abbruch() {
  local code=$? zeile=$1
  # Nur im Hauptskript melden: In Befehlsersetzungen ($(…), <(…)) bleibt alles wie ohne diese Meldung.
  [ "$BASHPID" = "$$" ] || return 0
  trap - ERR
  {
    echo
    echo "ABGEBROCHEN im Schritt: $schritt (Zeile $zeile, Fehler $code)."
    echo 'Die Meldungen direkt darüber nennen die Ursache. Häufig sind es: keine Internetverbindung, Paketquelle nicht erreichbar,'
    echo 'zu wenig Speicherplatz oder ein gleichzeitig laufender Paketvorgang.'
    echo 'Nach dem Beheben einfach erneut starten; Vorhandenes bleibt erhalten:  sudo bash installer/install.sh'
  } >&2
  exit "$code"
}
trap 'abbruch $LINENO' ERR

here=$(cd -- "$(dirname -- "$0")/.." && pwd)
# Aus dem Repository: Programm in core/. Aus einem installierten Versionsordner (Rücksprung): Programm direkt in $here.
if [ -f "$here/core/VERSION" ]; then src=$here/core; else src=$here; fi
version=$(tr -dc '0-9A-Za-z.+-' < "$src/VERSION")
nosystemd=${PRAXISHERZ_OHNE_SYSTEMD:-}      # nur für Tests im Container ohne systemd
names=(); auto_names=''; practice=''; update=''; restore=''; restore_json=''; admin_reset=''; kanal=''; aeltere=''

usage() { echo 'Aufruf: sudo bash installer/install.sh --name SERVERNAME [--name IP] [--praxis "Name"]'; exit 2; }
while [ $# -gt 0 ]; do
  case "$1" in
    --name) [ $# -ge 2 ] || usage; names+=("$(printf '%s' "$2" | tr 'A-Z' 'a-z')"); shift 2 ;;
    --praxis) [ $# -ge 2 ] || usage; practice=$2; shift 2 ;;
    --aktualisieren) update=1; shift ;;   # vom Updater: ohne Rückfragen, ohne Einrichtungslink
    --wiederherstellen) restore=1; shift ;;
    --admin-reset) [ $# -ge 2 ] || usage; admin_reset=$2; shift 2 ;;
    --aeltere-erlauben) aeltere=1; shift ;;
    --kanal) [ $# -ge 2 ] || usage; kanal=$2; shift 2 ;;
    --wiederherstellen-json) [ $# -ge 2 ] || usage; restore=1; restore_json=$2; shift 2 ;;   # für Tests: Angaben aus Datei
    -h|--hilfe) usage ;;
    *) echo "Unbekannte Option: $1"; usage ;;
  esac
done

[ "$EUID" -eq 0 ] || { echo 'Bitte mit sudo ausführen.'; exit 1; }
. /etc/os-release
if [ "${ID:-}" != ubuntu ] || [ "${VERSION_ID:-}" != 26.04 ]; then
  echo "Praxisherz unterstützt nur Ubuntu Server 26.04 LTS (gefunden: ${PRETTY_NAME:-unbekannt})."; exit 1
fi
[ -n "$nosystemd" ] || command -v systemctl >/dev/null || { echo 'systemd wird benötigt.'; exit 1; }
[[ $version =~ ^[0-9]+\.[0-9]+\.[0-9]+(-[0-9A-Za-z]+(\.[0-9A-Za-z]+)*)?$ ]] || { echo 'core/VERSION ungültig.'; exit 1; }
[ -z "$kanal" ] || [ "$kanal" = stabil ] || [ "$kanal" = beta ] || { echo 'Kanal: stabil oder beta.'; exit 2; }
[ -z "$admin_reset" ] || [[ $admin_reset =~ ^[a-z0-9._-]{1,64}$ ]] || { echo "Ungültiger Benutzername: $admin_reset"; exit 2; }

# Nie versehentlich zurück: Ein alter Klon des Repositorys brächte sonst eine ältere Basis über neuere Daten. Der Updater nimmt --aktualisieren.
laufend=/opt/praxisherz/core/current/VERSION
if [ -z "$update$restore$admin_reset$aeltere" ] && [ -f "$laufend" ] && ! PYTHONPATH="$src/lib" python3 -B - "$version" "$laufend" <<'PY'
import sys
from pathlib import Path
from praxisherz import release
try:
    da = release.parse_version(Path(sys.argv[2]).read_text(encoding='utf-8').strip())
except (OSError, release.Fehler):
    sys.exit(0)          # die laufende Version ist nicht lesbar: diese Installation behebt das
sys.exit(1 if release.parse_version(sys.argv[1]) < da else 0)
PY
then
  echo "Dieser Ordner enthält Praxisherz Basis $version, installiert ist schon die neuere $(tr -dc '0-9A-Za-z.+-' < "$laufend"). Es wurde nichts geändert."
  echo 'Zum Reparieren den Installer der installierten Version nehmen:  sudo bash /opt/praxisherz/core/current/installer/install.sh'
  echo 'Neue Versionen kommen über Einrichtung → Updates. Soll wirklich die ältere darüber, hilft --aeltere-erlauben.'
  exit 1
fi

# Läuft gerade ein Update aus dem Webinterface, hält es diese Sperre: nie zwei Installationen gleichzeitig.
sperre=/var/lib/praxisherz/update/.sperre
if [ -z "$update" ] && [ -f "$sperre" ] && ! flock -n "$sperre" true; then
  echo 'Gerade läuft ein Update von Praxisherz. Bitte warten, bis es fertig ist (Einrichtung → Updates), und dann erneut starten.'; exit 1
fi
# Solange dieses Skript läuft, startet Praxisherz den Server nicht von selbst neu und spielt nichts von selbst ein (update.installer_laeuft).
echo "$$" > /run/praxisherz-installer.pid || true

# Vorabprüfungen (nur Hinweise; die Installation läuft trotzdem weiter).
if [ -z "$update" ]; then
  cores=$(nproc 2>/dev/null || echo 1)
  mem_kb=$(awk '/^MemTotal:/ {print $2}' /proc/meminfo 2>/dev/null || echo 0)
  disk_kb=$(df -Pk / 2>/dev/null | awk 'NR==2 {print $2}')
  # Mindestens 2 Kerne, 4 GB, 30 GB; empfohlen 4 Kerne, 8 GB, 200 GB (gleiche Angaben auf download.praxisherz.de).
  [ "$cores" -ge 2 ] || echo "Hinweis: $cores CPU-Kern(e); nötig sind mindestens 2, empfohlen 4."
  [ "${mem_kb:-0}" -ge 3800000 ] || echo "Hinweis: $(( ${mem_kb:-0} / 1024 )) MB Arbeitsspeicher; nötig sind mindestens 4 GB, empfohlen 8 GB."
  [ "${disk_kb:-0}" -ge 27000000 ] || echo "Hinweis: $(( ${disk_kb:-0} / 1048576 )) GB Speicher auf /; nötig sind mindestens 30 GB, empfohlen 200 GB."
fi

conf=/etc/praxisherz/core/core.json
# Neuer Server? Nur dann schaltet die Installation am Ende die Firewall ein; eine vorhandene Installation wird nie von selbst umgeschaltet.
neu=''
neu_merker=/etc/praxisherz/.neuer-server          # bleibt, bis die Installation einmal durchgelaufen ist (nach einem Abbruch gilt sie weiter als neu)
if [ -z "$update$restore$nosystemd" ]; then
  if [ ! -e /var/lib/praxisherz/core/core.sqlite ]; then install -d -m 0755 /etc/praxisherz; touch "$neu_merker"; fi
  if [ -e "$neu_merker" ]; then neu=1; fi
fi
if [ -n "$restore" ] && [ -f /var/lib/praxisherz/core/core.sqlite ]; then
  echo 'Auf diesem Server ist Praxisherz schon eingerichtet. Wiederherstellen nur auf einer frischen VM.'; exit 2
fi
if [ ${#names[@]} -eq 0 ] && [ -z "$restore" ]; then
  if [ -f "$conf" ]; then
    mapfile -t names < <(python3 -c 'import json,sys; print("\n".join(json.load(open(sys.argv[1]))["hostnames"]))' "$conf")
  else
    # Erstinstallation ohne Angaben: Rechnername und alle IPv4-Adressen der VM. Den endgültigen Namen legt ein Admin
    # danach unter Einrichtung → Server fest (dort auch Praxisname); das Zertifikat wird dann neu ausgestellt.
    # Zuerst die IP-Adressen: Unter ihnen erreichen die Arbeitsplätze den Server sicher schon jetzt (Einrichtungslink).
    for ip in $(hostname -I 2>/dev/null); do
      if [[ $ip =~ ^[0-9]+\.[0-9]+\.[0-9]+\.[0-9]+$ ]] && [[ ! $ip =~ ^127\. ]]; then names+=("$ip"); fi
    done
    host=$(hostname -f 2>/dev/null | tr 'A-Z' 'a-z')
    if [[ $host =~ ^[a-z0-9]([a-z0-9.-]{0,251}[a-z0-9])?$ ]] && [ "$host" != localhost ]; then names+=("$host"); fi
    [ ${#names[@]} -gt 0 ] || { echo 'Weder Rechnername noch IP-Adresse gefunden. Bitte mit --name angeben.'; exit 2; }
    auto_names=1
  fi
fi
for n in "${names[@]}"; do
  [[ $n =~ ^[a-z0-9.:-]{1,253}$ ]] || { echo "Ungültiger Servername: $n"; exit 2; }
done
if [ -z "$practice" ] && [ -f "$conf" ]; then practice=$(python3 -c 'import json,sys; print(json.load(open(sys.argv[1])).get("practice",""))' "$conf"); fi

# Paketsperre: Läuft gerade ein anderer Paketvorgang (z. B. automatische Updates), bis zu 10 Minuten warten.
# (übernommen aus kienzle-suite-beta, scripts/install-server.sh)
wait_apt() {
  local i
  for i in $(seq 1 120); do
    if ! fuser /var/lib/dpkg/lock-frontend /var/lib/dpkg/lock /var/lib/apt/lists/lock >/dev/null 2>&1; then return 0; fi
    [ "$i" -eq 1 ] && echo 'Warte auf einen laufenden Paketvorgang (höchstens 10 Minuten) …'
    sleep 5
  done
  echo 'Paketsperre nach 10 Minuten noch belegt.'; return 1
}
schritt="Praxisherz Basis $version"; echo "== Praxisherz Basis $version"
# Vorab: Erreicht der Server die Paketquellen? Ohne Internet scheitern die nächsten Schritte mit schwer lesbaren Meldungen.
netz_pruefen() {
  local host
  for host in archive.ubuntu.com security.ubuntu.com; do
    if timeout 8 bash -c "exec 3<>/dev/tcp/$host/80" 2>/dev/null; then return 0; fi
  done
  return 1
}
if ! netz_pruefen; then
  echo 'Hinweis: Die Paketquellen von Ubuntu sind von diesem Server aus nicht erreichbar.'
  echo '  Bitte prüfen: Netzwerkkabel, Adresse per DHCP (ip -br a), Namensauflösung (resolvectl status), Proxy oder Firewall der Praxis.'
  echo '  Die Installation versucht es trotzdem; fehlen Pakete, bricht sie gleich mit einer Meldung ab.'
fi
wait_apt
DEBIAN_FRONTEND=noninteractive apt-get update -q
wait_apt
DEBIAN_FRONTEND=noninteractive apt-get install -y -q --no-install-recommends \
  nginx php-fpm php-cli php-sqlite3 php-mbstring openssl qrencode python3 ca-certificates psmisc curl nftables iproute2 smbclient openssh-client restic cifs-utils sshfs acl \
  cups cups-bsd cups-ipp-utils avahi-daemon avahi-utils libnss-mdns samba unattended-upgrades

phpv=$(php -r 'echo PHP_MAJOR_VERSION . "." . PHP_MINOR_VERSION;')
phpfpm=/usr/sbin/php-fpm$phpv
[ -x "$phpfpm" ] || { echo "php-fpm für PHP $phpv fehlt."; exit 1; }
php -r 'exit(function_exists("sodium_crypto_secretbox") && defined("PASSWORD_ARGON2ID") ? 0 : 1);' || { echo 'PHP ohne libsodium/Argon2.'; exit 1; }

schritt='Uhrzeit'; echo '== Uhrzeit'
# Authenticator-Codes brauchen die richtige Uhrzeit. Zeitsynchronisation an, Zeitzone der Praxis (falls noch UTC).
if [ -z "$nosystemd" ] && command -v timedatectl >/dev/null; then
  case "$(timedatectl show -p Timezone --value 2>/dev/null)" in Etc/UTC|UTC|'') timedatectl set-timezone Europe/Berlin || true ;; esac
  timedatectl set-ntp true >/dev/null 2>&1 || true
  for _ in $(seq 1 20); do [ "$(timedatectl show -p NTPSynchronized --value 2>/dev/null)" = yes ] && break; sleep 1; done
  if [ "$(timedatectl show -p NTPSynchronized --value 2>/dev/null)" = yes ]; then echo "Uhrzeit synchronisiert: $(date '+%d.%m.%Y %H:%M:%S')"
  else echo "Hinweis: Uhrzeit nicht synchronisiert (Server: $(date '+%d.%m.%Y %H:%M:%S')). Bei der Einrichtung der Authenticator-App bietet Praxisherz an, die Uhr zu stellen."; fi
fi
schritt='Benutzer und Ordner'; echo '== Benutzer und Ordner'
id ph-core >/dev/null 2>&1 || useradd --system --home-dir /var/lib/praxisherz/core --no-create-home --shell /usr/sbin/nologin ph-core
id ph-ablage >/dev/null 2>&1 || useradd --system --home-dir /var/lib/praxisherz/ablage --no-create-home --shell /usr/sbin/nologin ph-ablage
id ph-nachrichten >/dev/null 2>&1 || useradd --system --home-dir /var/lib/praxisherz/nachrichten --no-create-home --shell /usr/sbin/nologin ph-nachrichten
id ph-ki >/dev/null 2>&1 || useradd --system --home-dir /var/lib/praxisherz/ki --no-create-home --shell /usr/sbin/nologin ph-ki
# Patientenverzeichnis (Praxis → Patienten): ph-core pflegt es, Module mit der Verbindung „patienten“ lesen es über diese Gruppe.
getent group ph-patienten >/dev/null 2>&1 || groupadd --system ph-patienten
usermod -aG ph-patienten ph-core
install -d -m 0755 -o root -g root /etc/praxisherz /var/lib/praxisherz /opt/praxisherz /opt/praxisherz/core /opt/praxisherz/core/releases
install -d -m 0750 -o root -g ph-core /etc/praxisherz/core
install -d -m 0700 -o ph-core -g ph-core /var/lib/praxisherz/core
# Unterordner in Ordnern eines Dienstes legt er selbst an (install -d als root folgt Verweisen).
runuser -u ph-core -- install -d -m 0700 /var/lib/praxisherz/core/anfragen
install -d -m 0755 -o root -g root /var/lib/praxisherz/firewall /var/lib/praxisherz/update /var/lib/praxisherz/lizenz /var/lib/praxisherz/verbindungen
install -d -m 0755 -o root -g root /etc/praxisherz/verbindungen /etc/praxisherz/verbindungen/module /etc/praxisherz/schluessel /var/spool/praxisherz /var/spool/praxisherz/ablage
install -d -m 0755 -o ph-ablage -g ph-ablage /var/lib/praxisherz/ablage
install -d -m 0755 -o root -g root /var/spool/praxisherz/nachrichten /var/spool/praxisherz/google
install -d -m 0755 -o ph-nachrichten -g ph-nachrichten /var/lib/praxisherz/nachrichten
# SMS des Mobilfunkanbieters: nur die Weboberfläche liest mit
install -d -m 2750 -o ph-nachrichten -g ph-core /var/lib/praxisherz/sms-dienst
rm -f /var/lib/praxisherz/nachrichten/sms-dienst.json
install -d -m 0755 -o root -g root /var/spool/praxisherz/ki
install -d -m 0755 -o ph-ki -g ph-ki /var/lib/praxisherz/ki
install -d -m 0700 -o root -g root /etc/praxisherz/sicherung /var/cache/praxisherz-sicherung
install -d -m 0755 -o root -g root /var/lib/praxisherz/sicherung /var/lib/praxisherz/ueberblick /var/lib/praxisherz/servername /var/lib/praxisherz/module /var/lib/praxisherz/wartung /etc/praxisherz/module
runuser -u ph-ablage -- install -d -m 0700 /var/lib/praxisherz/ablage/.ssh
install -d -m 2750 -o ph-core -g ph-patienten /var/lib/praxisherz/patienten
install -d -m 3770 -o ph-core -g ph-patienten /var/spool/praxisherz/patienten
# Eigener SSH-Schlüssel des Netzwerkspeicher-Dienstes (für SFTP-Ziele; der öffentliche Teil steht unter Einrichtung → Verbindungen).
if [ ! -f /var/lib/praxisherz/ablage/.ssh/id_ed25519 ] && command -v ssh-keygen >/dev/null; then
  runuser -u ph-ablage -- ssh-keygen -q -t ed25519 -N '' -C "ph-ablage@$(hostname)" -f /var/lib/praxisherz/ablage/.ssh/id_ed25519
fi

# Programm in den Versionsordner kopieren (nur root beschreibbar) und „current“ atomar umsetzen.
release=/opt/praxisherz/core/releases/$version
tmp=$(mktemp -d /opt/praxisherz/core/releases/.neu.XXXXXX)
# Ordner kopieren; was die laufende Version genauso hat, wird mit ihr geteilt (harter Verweis, core/lib/praxisherz/teilen.py) statt noch einmal geschrieben.
# Deshalb danach nie in eine Datei hineinschreiben: löschen und neu anlegen. Geht das Teilen nicht, von vorn eine gewöhnliche Kopie.
kopiere() { # QUELLE ZIEL GEGENSTUECK_DER_LAUFENDEN_VERSION
  rm -rf -- "$2"
  if [ -d "$3" ] && [ -f "$src/lib/praxisherz/teilen.py" ] && python3 -I -B "$src/lib/praxisherz/teilen.py" "$1" "$2" "$3"; then return 0; fi
  rm -rf -- "$2"; mkdir -- "$2"; cp -r -- "$1/." "$2/"
}
laufend=/opt/praxisherz/core/current
kopiere "$src" "$tmp" "$laufend"
# Agent-Programme (Praxisherz-Setup.exe, Selbstaktualisierung der Agents): liegen im Release-Archiv, ein Git-Klon hat sie nicht
# (core/client-dist ist nicht in git). Dann hier bauen (Go aus Ubuntu); geht das nicht, die Programme der zuletzt installierten Version nehmen.
# Ohne sie gäbe es unter Einrichtung → Arbeitsplätze nur ein Paket mit Skripten.
if [ ! -f "$tmp/client-dist/SHA256SUMS" ] && [ -f "$here/scripts/starter-bauen" ] && [ -d "$here/core/client/starter" ]; then
  schritt='Agent-Programme'; echo '== Agent-Programme bauen'
  if ! command -v go >/dev/null; then wait_apt; DEBIAN_FRONTEND=noninteractive apt-get install -y -q --no-install-recommends golang-go || true; fi
  # Bauen schreibt mehrere hundert MB: Sind Quelltext und Go unverändert, genügen die Programme der vorigen Version.
  agentquelle=$( { cd "$here" && find core/client/starter scripts/starter-bauen -type f -print0 | LC_ALL=C sort -z | xargs -0 sha256sum; go version 2>/dev/null || true; } | sha256sum | cut -d' ' -f1)
  for d in /opt/praxisherz/core/releases/*/client-dist; do
    if [ -f "$d/SHA256SUMS" ] && [ "$(cat -- "$d.quelle" 2>/dev/null)" = "$agentquelle" ] && ( cd "$d" && sha256sum --quiet -c SHA256SUMS >/dev/null 2>&1 ); then
      kopiere "$d" "$tmp/client-dist" "$d"; echo 'Unverändert, übernommen.'; break
    fi
  done
fi
if [ -n "${agentquelle:-}" ] && [ ! -f "$tmp/client-dist/SHA256SUMS" ]; then
  gocache=$(mktemp -d)
  if ! { command -v go >/dev/null && STARTER_ZIEL="$tmp/client-dist" GOCACHE="$gocache" GOPATH="$gocache/pfad" GOTOOLCHAIN=local \
         bash "$here/scripts/starter-bauen"; }; then
    rm -rf -- "$tmp/client-dist"; vorher=''
    for d in /opt/praxisherz/core/releases/*/client-dist; do
      if [ -f "$d/SHA256SUMS" ] && { [ -z "$vorher" ] || [ "$d/SHA256SUMS" -nt "$vorher/SHA256SUMS" ]; }; then vorher=$d; fi
    done
    if [ -n "$vorher" ]; then kopiere "$vorher" "$tmp/client-dist" "$vorher"; echo "Hinweis: Agent-Programme nicht gebaut, die bisherigen übernommen ($vorher)."
    else echo 'Hinweis: Agent-Programme fehlen (Bauen nicht möglich). Einrichtung → Arbeitsplätze bietet dann nur Skripte an; Update über Einrichtung → Updates bringt sie mit.'; fi
  fi
  rm -rf -- "$gocache"
  if [ -z "${vorher+x}" ] && [ -f "$tmp/client-dist/SHA256SUMS" ]; then agentneu=1; fi
fi
if [ -n "${agentquelle:-}" ] && { [ -n "${agentneu:-}" ] || [ -z "${gocache:-}" ]; }; then rm -f -- "$tmp/client-dist.quelle"; printf '%s\n' "$agentquelle" > "$tmp/client-dist.quelle"; fi
# Installer mit ablegen: Damit kann der Updater später auf genau diese Version zurückspringen.
kopiere "$here/installer" "$tmp/installer" "$laufend/installer"
# Mitgelieferte Module (ohne Beispielmodul): installierbar über Einrichtung → Module.
if [ "$src" != "$here" ] && [ -d "$here/modules" ]; then
  rm -rf -- "$tmp/modules"; mkdir "$tmp/modules"
  for m in "$here"/modules/*/; do
    m=${m%/}; [ "$(basename -- "$m")" = beispiel ] && continue
    [ -f "$m/module.toml" ] && kopiere "$m" "$tmp/modules/$(basename -- "$m")" "$laufend/modules/$(basename -- "$m")"
  done
fi
# Python-Teile vorab übersetzen (die Programme starten mit „-B“ und legen selbst nichts ab): Dienste im Minutentakt starten dann schneller.
# Nur ein Zeitgewinn – scheitert es, geht alles wie bisher.
python3 -m compileall -q -d "$release/lib/praxisherz" "$tmp/lib/praxisherz" || true
chown -R root:root "$tmp"; chmod -R u=rwX,go=rX "$tmp"
rm -rf -- "$release.alt"; [ -e "$release" ] && mv -- "$release" "$release.alt"
mv -- "$tmp" "$release"; rm -rf -- "$release.alt"
ln -sfn "releases/$version" /opt/praxisherz/core/.current.neu && mv -Tf /opt/praxisherz/core/.current.neu /opt/praxisherz/core/current
for tool in praxisherz-admin praxisherz-zertifikat praxisherz-web praxisherz-modul-pruefen praxisherz-update praxisherz-verbindungen praxisherz-sicherung praxisherz-ueberblick praxisherz-drucker praxisherz-servername praxisherz-module praxisherz-neustart praxisherz-wartung praxisherz-firewall; do ln -sfn "/opt/praxisherz/core/current/bin/$tool" "/usr/local/sbin/$tool"; done
# Schlüssel des Servers für den Schlüsselspeicher (Zugangsdaten für T2med): Die abgeschotteten Dienste dürfen ihn nur lesen. Gibt es ihn schon, bleibt er.
systemd-creds setup >/dev/null 2>&1 || true

if [ -n "$restore" ]; then
  echo '== Wiederherstellung aus der Sicherung'
  if [ -n "$restore_json" ]; then
    /opt/praxisherz/core/current/bin/praxisherz-sicherung komplett --json "$restore_json"
  else
    /opt/praxisherz/core/current/bin/praxisherz-sicherung komplett < /dev/tty
  fi
  # Namen und Praxis kommen aus der gesicherten Einstellung, sofern nicht neu angegeben.
  if [ ${#names[@]} -eq 0 ]; then
    mapfile -t names < <(python3 -c 'import json,sys; print("\n".join(json.load(open(sys.argv[1]))["hostnames"]))' "$conf")
  fi
  if [ -z "$practice" ]; then practice=$(python3 -c 'import json,sys; print(json.load(open(sys.argv[1])).get("practice",""))' "$conf"); fi
  chown -R ph-core:ph-core /var/lib/praxisherz/core
fi

schritt='Einstellungen und Schlüssel'; echo '== Einstellungen und Schlüssel'
python3 - "$conf" "$practice" "${names[@]}" <<'PY'
import json, os, sys
path, practice, names = sys.argv[1], sys.argv[2], sys.argv[3:]
data = {}
if os.path.exists(path):
    with open(path, encoding='utf-8') as f:
        data = json.load(f)
data.update({'hostnames': names, 'practice': practice[:60], 'data_dir': '/var/lib/praxisherz/core',
             'secret_key': '/etc/praxisherz/core/secret.key', 'modules': '/var/lib/praxisherz/core/modules.json'})
tmp = path + '.neu'
with open(os.open(tmp, os.O_WRONLY | os.O_CREAT | os.O_TRUNC, 0o640), 'w', encoding='utf-8') as f:
    json.dump(data, f, ensure_ascii=False, indent=1)
os.replace(tmp, path)
PY
chown root:ph-core "$conf"; chmod 0640 "$conf"
if [ ! -s /etc/praxisherz/core/secret.key ]; then
  (umask 077; openssl rand -hex 32 > /etc/praxisherz/core/secret.key)
fi
chown root:ph-core /etc/praxisherz/core/secret.key; chmod 0640 /etc/praxisherz/core/secret.key

# Öffentliche Release-Schlüssel (nur *.pem). Ohne Schlüssel bleiben Updates gesperrt.
install -d -m 0755 -o root -g root /etc/praxisherz/release-keys
find /etc/praxisherz/release-keys -maxdepth 1 -name '*.pem' -delete
for key in "$here"/installer/release-keys/*.pem; do [ -f "$key" ] && install -m 0644 -o root -g root "$key" /etc/praxisherz/release-keys/; done

# Lizenzserver (docs/LIZENZ.md): seine Adresse und seine öffentlichen Schlüssel, für Freischaltung, Zuordnungsdatei und Zusatzinhalte.
# Freischaltung, ein eingetragener Lizenzschlüssel und die Server-Kennung (server-id) bleiben erhalten.
install -d -m 0755 -o root -g root /etc/praxisherz/lizenz /etc/praxisherz/lizenz/keys
find /etc/praxisherz/lizenz/keys -maxdepth 1 -name '*.pem' -delete
for key in "$here"/installer/lizenz/keys/*.pem; do [ -f "$key" ] && install -m 0644 -o root -g root "$key" /etc/praxisherz/lizenz/keys/; done
if [ -f "$here/installer/lizenz/server.json" ]; then install -m 0644 -o root -g root "$here/installer/lizenz/server.json" /etc/praxisherz/lizenz/server.json; fi

schritt='Zertifikat'; echo '== Zertifikat'
/opt/praxisherz/core/current/bin/praxisherz-zertifikat einrichten

vorlagen=/opt/praxisherz/core/current/installer/vorlagen
schritt='Drucken: CUPS und Samba'; echo '== Drucken: CUPS und Samba'
# Feste Vorlagen der Basis. Erst prüfen (cupsd -t, testparm), dann die bisherige Datei einmalig sichern und ersetzen;
# startet der Dienst danach nicht, kommt die vorige Datei zurück. (Vorgehen aus terminzettel/install.py.)
install -d -m 0700 -o root -g root /etc/praxisherz/original
conf_changed=()
put_conf() {   # Vorlage Ziel Dienst Prüfbefehl…
  local src=$1 dest=$2 unit=$3; shift 3
  local check; check=$(mktemp -d)
  cp -- "$src" "$check/$(basename -- "$dest")"
  if ! "$@" "$check/$(basename -- "$dest")" >"$check/log" 2>&1; then
    echo "Vorlage $(basename -- "$dest") wird abgelehnt, bisherige bleibt:"; tail -n 5 "$check/log"; rm -rf -- "$check"; return 1
  fi
  rm -rf -- "$check"
  if [ -f "$dest" ] && cmp -s "$src" "$dest"; then return 0; fi
  [ -f "$dest" ] && [ ! -f "/etc/praxisherz/original/$(basename -- "$dest")" ] && cp -p -- "$dest" "/etc/praxisherz/original/$(basename -- "$dest")"
  [ -f "$dest" ] && cp -p -- "$dest" "$dest.praxisherz-vorher"
  install -m 0644 -o root -g root "$src" "$dest"
  conf_changed+=("$unit:$dest")
}
cups_check() { cupsd -t -c "$1" -s /etc/cups/cups-files.conf; }
install -d -m 0755 /var/lib/praxisherz/drucker /usr/share/ppd/praxisherz
[ -f /etc/samba/praxisherz-drucker.conf ] || install -m 0644 /dev/null /etc/samba/praxisherz-drucker.conf
[ -f /etc/samba/praxisherz-netz.conf ] || printf '   workgroup = WORKGROUP\n   server role = standalone server\n' > /etc/samba/praxisherz-netz.conf
install -m 0755 -o root -g root /opt/praxisherz/core/current/backend/praxisherz-leer /usr/lib/cups/backend/praxisherz-leer
put_conf "$vorlagen/cupsd.conf" /etc/cups/cupsd.conf cups.service cups_check || true
put_conf "$vorlagen/smb.conf" /etc/samba/smb.conf smbd.service testparm -s --suppress-prompt || true
install -d -m 1777 /var/spool/samba
if [ -n "$nosystemd" ]; then for e in "${conf_changed[@]}"; do rm -f -- "${e#*:}.praxisherz-vorher"; done; fi

schritt='Automatische Sicherheitsupdates'; echo '== Automatische Sicherheitsupdates'
# Nur die Sicherheitsquelle der Distribution, kein automatischer Neustart (übernommen aus kienzle-suite-beta).
if ! grep -rqs 'APT::Periodic::Unattended-Upgrade' /etc/apt/apt.conf.d/; then
  printf 'APT::Periodic::Update-Package-Lists "1";\nAPT::Periodic::Unattended-Upgrade "1";\n' > /etc/apt/apt.conf.d/20auto-upgrades
fi
printf '// Praxisherz: Neustarts plant die Praxis selbst.\nUnattended-Upgrade::Automatic-Reboot "false";\n' > /etc/apt/apt.conf.d/52praxisherz-unattended
# Geladene Paketdateien einmal in der Woche löschen (sie sind schon installiert); eigene Werte des Servers gelten weiter.
if ! grep -rqs --exclude=53praxisherz-platz 'APT::Periodic::CleanInterval' /etc/apt/apt.conf.d/; then printf 'APT::Periodic::CleanInterval "7";\n' > /etc/apt/apt.conf.d/53praxisherz-platz; fi
# Nach Sicherheitsupdates startet Ubuntu Dienste neu (needrestart). Vorgänge von Praxisherz, die gerade laufen (Update, Module, Sicherung …), davon ausnehmen.
install -d -m 0755 -o root -g root /etc/needrestart/conf.d
install -m 0644 -o root -g root "$vorlagen/needrestart-praxisherz.conf" /etc/needrestart/conf.d/praxisherz.conf

if [ -n "$kanal" ]; then
  python3 - "$kanal" <<'PY'
import json, os, sys
path = '/var/lib/praxisherz/update/einstellungen.json'
data = {}
if os.path.exists(path):
    with open(path, encoding='utf-8') as f:
        data = json.load(f)
data['kanal'] = sys.argv[1]
if data.get('signatur') == 'beta' and sys.argv[1] != 'beta':
    data['signatur'] = 'aus'
with open(path + '.neu', 'w', encoding='utf-8') as f:
    json.dump(data, f)
os.replace(path + '.neu', path)
PY
  echo "Update-Kanal: $kanal"
fi

schritt='Dienste'; echo '== Dienste'
vorlagen=/opt/praxisherz/core/current/installer/vorlagen
install -m 0644 "$vorlagen/tmpfiles-praxisherz.conf" /etc/tmpfiles.d/praxisherz.conf
if [ -n "$nosystemd" ]; then
  install -d -m 0755 -o root -g root /run/praxisherz; install -d -m 0750 -o ph-core -g www-data /run/praxisherz/core
  install -d -m 0755 -o ph-core -g www-data /run/praxisherz/core/notruf
  install -d -m 0700 -o ph-core -g ph-core /run/praxisherz/probelesen /run/praxisherz/kimsuche /run/praxisherz/core/fluechtig; install -d -m 0700 -o root -g root /run/praxisherz/kimsuche-dienst; install -d -m 0755 -o root -g root /run/praxisherz/protokoll
else
  systemd-tmpfiles --create /etc/tmpfiles.d/praxisherz.conf
fi
install -m 0640 -o root -g ph-core "$vorlagen/php-fpm-core.conf" /etc/praxisherz/core/php-fpm.conf
sed "s#@PHPFPM@#$phpfpm#" "$vorlagen/praxisherz-core-php.service" > /etc/systemd/system/praxisherz-core-php.service
install -m 0644 "$vorlagen/praxisherz-zertifikat.service" "$vorlagen/praxisherz-zertifikat.timer" \
  "$vorlagen/praxisherz-firewall.path" "$vorlagen/praxisherz-firewall-anwenden.service" "$vorlagen/praxisherz-firewall.service" \
  "$vorlagen/praxisherz-update.path" "$vorlagen/praxisherz-update-anwenden.service" "$vorlagen/praxisherz-update-pruefen.service" \
  "$vorlagen/praxisherz-update-pruefen.timer" "$vorlagen/praxisherz-update-start.service" \
  "$vorlagen/praxisherz-lizenz.path" "$vorlagen/praxisherz-lizenz-anwenden.service" "$vorlagen/praxisherz-lizenz.service" "$vorlagen/praxisherz-lizenz.timer" \
  "$vorlagen/praxisherz-verbindungen.path" "$vorlagen/praxisherz-verbindungen-anwenden.service" "$vorlagen/praxisherz-ablage.service" "$vorlagen/praxisherz-ablage.timer" "$vorlagen/praxisherz-ablage-lauschen.service" "$vorlagen/praxisherz-ablage-lauschen.timer" \
  "$vorlagen/praxisherz-nachrichten.service" "$vorlagen/praxisherz-nachrichten.timer" "$vorlagen/praxisherz-ki.service" \
  "$vorlagen/praxisherz-t2med-geraet.service" "$vorlagen/praxisherz-t2med-geraet.timer" \
  "$vorlagen/praxisherz-akte-probe.path" "$vorlagen/praxisherz-akte-probe.service" \
  "$vorlagen/praxisherz-kim-suche.path" "$vorlagen/praxisherz-kim-suche.service" \
  "$vorlagen/praxisherz-google-beitraege.timer" "$vorlagen/praxisherz-google-beitraege.service" "$vorlagen/praxisherz-google-beitraege-auffrischen.service" "$vorlagen/praxisherz-google-beitraege-auffrischen.timer" \
  "$vorlagen/praxisherz-guthaben.service" "$vorlagen/praxisherz-guthaben.timer" \
  "$vorlagen/praxisherz-platz.service" "$vorlagen/praxisherz-platz.timer" "$vorlagen/praxisherz-datenbanken.service" \
  "$vorlagen/praxisherz-wartung.path" "$vorlagen/praxisherz-wartung-anwenden.service" "$vorlagen/praxisherz-wartung.service" "$vorlagen/praxisherz-wartung.timer" \
  "$vorlagen/praxisherz-sicherung.path" "$vorlagen/praxisherz-sicherung-anwenden.service" "$vorlagen/praxisherz-sicherung.service" "$vorlagen/praxisherz-sicherung.timer" \
  "$vorlagen/praxisherz-ueberblick.path" "$vorlagen/praxisherz-ueberblick.service" "$vorlagen/praxisherz-ueberblick.timer" \
  "$vorlagen/praxisherz-drucker.path" "$vorlagen/praxisherz-drucker-anwenden.service" "$vorlagen/praxisherz-drucker.timer" \
  "$vorlagen/praxisherz-servername.path" "$vorlagen/praxisherz-servername-anwenden.service" "$vorlagen/praxisherz-neustart.path" "$vorlagen/praxisherz-neustart-anwenden.service" "$vorlagen/praxisherz-neustart.service" "$vorlagen/praxisherz-neustart.timer" \
  "$vorlagen/praxisherz-module.path" "$vorlagen/praxisherz-module-anwenden.service" "$vorlagen/praxisherz-module-pruefen.service" "$vorlagen/praxisherz-module-pruefen.timer" "$vorlagen/praxisherz-module-auto.service" "$vorlagen/praxisherz-module-auto.timer" \
  "$vorlagen/praxisherz-aushang.service" "$vorlagen/praxisherz-aushang.timer" "$vorlagen/praxisherz-patienten.path" "$vorlagen/praxisherz-patienten.service" "$vorlagen/praxisherz-recall.service" "$vorlagen/praxisherz-recall.timer" \
  "$vorlagen/praxisherz-entfernung.path" "$vorlagen/praxisherz-entfernung.service" "$vorlagen/praxisherz-entfernung.timer" \
  "$vorlagen/praxisherz-uebersetzung-lokal.service" "$vorlagen/praxisherz-libretranslate.service" \
  /etc/systemd/system/
chmod 0644 /etc/systemd/system/praxisherz-core-php.service

# nginx: nur Praxisherz. Die Beispielseite der Distribution wird abgeschaltet (nur der mitgelieferte Verweis).
if [ -L /etc/nginx/sites-enabled/default ] && [ "$(readlink /etc/nginx/sites-enabled/default)" = /etc/nginx/sites-available/default ]; then
  rm -f /etc/nginx/sites-enabled/default
fi
# Modulverzeichnis aus den installierten Modulen (ohne Module: nur die Basis).
PRAXISHERZ_NGINX_RELOAD="" /opt/praxisherz/core/current/bin/praxisherz-web module || PRAXISHERZ_NGINX_RELOAD="" /opt/praxisherz/core/current/bin/praxisherz-web neu
/opt/praxisherz/core/current/bin/praxisherz-verbindungen verteilen
# Patientenverzeichnis: Ordner und Rechte setzen, eine vorhandene Datei auf die Fassung dieser Basis umstellen.
/opt/praxisherz/core/current/bin/praxisherz-verbindungen patienten || echo "Patientenverzeichnis: Rechte ließen sich nicht setzen – bitte die Installation erneut starten."
# Stand der Lizenz für das Webinterface ablegen (ohne Lizenzserver: „nicht eingerichtet“). Ein Fehler hält die Installation nicht auf.
/opt/praxisherz/core/current/bin/praxisherz-lizenz bestand || echo 'Hinweis: Die Ziffern der KV und der Hausarztverträge für Hausbesuche ließen sich nicht aufheben. Bitte die Zusatzinhalte laden.'
/opt/praxisherz/core/current/bin/praxisherz-lizenz pruefen || true
# Bestätigte Firewall um neue feste Ports der Basis ergänzen (z. B. 8444 für den Agent); Netze und Wahl bleiben gleich.
if [ -z "$nosystemd" ]; then
  /opt/praxisherz/core/current/bin/praxisherz-firewall nachziehen || echo "Firewall konnte nicht angepasst werden – bitte unter Einrichtung → Sicherheit → Firewall neu laden."
fi
if [ -z "$nosystemd" ]; then
  # Systemprotokoll: nur Wichtiges, höchstens 50 MB und 7 Tage (eigene Werte des Servers gelten weiter)
  /opt/praxisherz/core/current/bin/praxisherz-wartung einrichten || echo 'Hinweis: Das Systemprotokoll ließ sich nicht begrenzen.'
  systemctl daemon-reload
  # Der php-fpm-Dienst der Distribution (Pool www-data) wird nicht gebraucht.
  systemctl disable --now "php$phpv-fpm.service" >/dev/null 2>&1 || true
  systemctl enable --now praxisherz-core-php.service praxisherz-zertifikat.timer praxisherz-firewall.path
  systemctl enable praxisherz-firewall.service praxisherz-update-start.service
  systemctl enable --now praxisherz-update.path praxisherz-update-pruefen.timer praxisherz-lizenz.path praxisherz-lizenz.timer praxisherz-verbindungen.path praxisherz-ablage.timer praxisherz-ablage-lauschen.timer praxisherz-nachrichten.timer praxisherz-ki.service praxisherz-sicherung.path praxisherz-sicherung.timer praxisherz-ueberblick.path praxisherz-ueberblick.timer praxisherz-drucker.path praxisherz-drucker.timer praxisherz-servername.path praxisherz-neustart.path praxisherz-neustart.timer praxisherz-module.path praxisherz-module-pruefen.timer praxisherz-t2med-geraet.timer praxisherz-akte-probe.path praxisherz-kim-suche.path praxisherz-module-auto.timer praxisherz-aushang.timer praxisherz-patienten.path praxisherz-recall.timer praxisherz-entfernung.path praxisherz-entfernung.timer praxisherz-google-beitraege.timer praxisherz-google-beitraege-auffrischen.timer praxisherz-guthaben.timer praxisherz-platz.timer praxisherz-datenbanken.service praxisherz-wartung.path praxisherz-wartung.timer
  systemctl try-restart praxisherz-ki.service praxisherz-datenbanken.service || true   # laufen dauernd: nach einem Update mit dem neuen Programm
  systemctl enable --now fstrim.timer >/dev/null 2>&1 || true   # gelöschte Blöcke einmal in der Woche melden (nur, wenn der Datenträger das kann)
  # Druckserver: CUPS und smbd; nmbd (NetBIOS) und der AD-Dienst werden nicht gebraucht.
  systemctl disable --now nmbd.service samba-ad-dc.service >/dev/null 2>&1 || true
  systemctl enable avahi-daemon.service cups.service smbd.service >/dev/null 2>&1 || true
  for entry in "${conf_changed[@]}"; do
    unit=${entry%%:*}; dest=${entry#*:}
    if ! systemctl restart "$unit"; then
      echo "$unit startet mit der neuen Konfiguration nicht – vorige Datei wieder eingesetzt."
      [ -f "$dest.praxisherz-vorher" ] && cp -p -- "$dest.praxisherz-vorher" "$dest" && systemctl restart "$unit" || true
    fi
    rm -f -- "$dest.praxisherz-vorher"
  done
  systemctl start avahi-daemon.service cups.service smbd.service >/dev/null 2>&1 || true
  if command -v ufw >/dev/null && ufw status 2>/dev/null | grep -q 'Status: active'; then
    echo 'Hinweis: ufw ist aktiv. Die Firewall von Praxisherz (Einrichtung → Sicherheit → Firewall) arbeitet unabhängig davon; bitte nur eine von beiden verwenden.'
  fi
  systemctl restart praxisherz-core-php.service
  # Öffentlicher Schlüssel für die Stiftdaten der Unterschriften (nur mit eingerichteter Sicherung; geschrieben wird nur, was fehlt).
  /opt/praxisherz/core/current/bin/praxisherz-sicherung stiftschluessel || true
  # Einstellungen der Modul-Webdienste angleichen (nur, was abweicht), damit Module sie ohne neue Version bekommen; wirksam mit dem Neustart gleich danach.
  /opt/praxisherz/core/current/bin/praxisherz-module webdienste || echo 'Hinweis: Die Einstellungen der Modul-Webdienste ließen sich nicht angleichen; sie laufen mit den bisherigen weiter.'
  # Modul-Dienste (php-fpm) neu starten, sonst liefern sie nach einem Basis-Update noch den alten Rahmen (Seitenleiste) aus dem Zwischenspeicher.
  for u in $(systemctl list-unit-files 'praxisherz-*-php.service' --no-legend 2>/dev/null | awk '{print $1}'); do [ "$u" = praxisherz-core-php.service ] || systemctl restart "$u" || true; done
  systemctl enable nginx.service >/dev/null 2>&1 || true
  systemctl restart nginx.service
  # Erreichbarkeit prüfen: über den ersten Namen mit Prüfung gegen die eigene CA.
  ok=''
  for _ in $(seq 1 20); do
    if curl -fsS --noproxy '*' --max-time 5 --cacert /etc/praxisherz/ca/ca.crt --connect-to "${names[0]}:443:127.0.0.1:443" "https://${names[0]}/_health" >/dev/null 2>&1; then ok=1; break; fi
    sleep 1
  done
  [ -n "$ok" ] || { echo 'Die Basis antwortet nicht. Details: journalctl -u praxisherz-core-php -u nginx'; exit 1; }
fi

echo
echo "Praxisherz Basis $version ist installiert: https://${names[0]}/"
echo 'Arbeitsplätze einrichten (Paket je PC, Zertifikat von Hand): https://'"${names[0]}"'/hilfe/arbeitsplatz'
echo 'Zertifizierungsstelle für die Arbeitsplätze: https://'"${names[0]}"'/ca.crt'
echo "Einrichtungs-Überblick: https://${names[0]}/verwaltung/einrichtung"
echo "Fingerabdruck zum Vergleich: $(/opt/praxisherz/core/current/bin/praxisherz-zertifikat status | sed -n 's/^CA (SHA-256): //p')"
if [ -n "$auto_names" ]; then
  echo "Erreichbar unter: ${names[*]}. Den endgültigen Namen (für Passkeys nötig) und den Praxisnamen bitte unter"
  echo "Einrichtung → Server festlegen."
fi
/opt/praxisherz/core/current/bin/praxisherz-ueberblick sammeln >/dev/null || echo 'Hinweis: Einrichtungs-Überblicke der Module nicht lesbar.'
# Hing davor ein Update auf „läuft“, ist es mit dieser gelungenen Installation erledigt (sonst nähme der nächste Neustart sie zurück).
if [ -z "$update" ]; then /opt/praxisherz/core/current/bin/praxisherz-update von-hand || echo 'Hinweis: Der Stand des Updates ließ sich nicht aktualisieren.'; fi
# Angebot für Einrichtung → Module (GitHub darf fehlen) und Module auf den neuen Stand
if [ -n "$update" ] && [ -z "$nosystemd" ]; then
  # Vom Updater gestartet: Er prüft die neue Basis erst nach diesem Skript und springt sonst zurück. Der Dienst wartet darauf (module.basis_abwarten).
  /opt/praxisherz/core/current/bin/praxisherz-module pruefen >/dev/null 2>&1 || true
  systemctl start --no-block praxisherz-module-auto.service || true
else
  /opt/praxisherz/core/current/bin/praxisherz-module pruefen --sofort >/dev/null 2>&1 || true
fi
if [ -n "$restore" ]; then
  # Nach der Komplett-Wiederherstellung: gesicherte Module wieder installieren, Drucker anlegen, den Rest auflisten.
  schritt='Module und Drucker nach der Wiederherstellung'; echo '== Module und Drucker nach der Wiederherstellung'
  /opt/praxisherz/core/current/bin/praxisherz-sicherung nacharbeit || echo 'Hinweis: Module und Drucker bitte unter Einrichtung → Module und Einrichtung → Drucker prüfen.'
fi
# Von Hand aktualisiert: Hier räumt kein Updater auf. Es bleiben die neue und die vorige Version.
if [ -z "$update$nosystemd$restore" ]; then /opt/praxisherz/core/current/bin/praxisherz-wartung aufraeumen versionen geladen pakete || true; fi
if [ -n "$admin_reset" ]; then /opt/praxisherz/core/current/bin/praxisherz-admin zuruecksetzen "$admin_reset"; fi
if [ -n "$nosystemd" ] || [ -n "$update" ]; then exit 0; fi
if [ -n "$neu" ]; then
  # Erst ganz am Ende: Alles ist installiert, und ein Fehler hier hält nichts mehr auf.
  schritt='Firewall'; echo '== Firewall'; rm -f "$neu_merker"
  if /opt/praxisherz/core/current/bin/praxisherz-firewall neu; then
    echo 'Eingrenzen oder ändern: Einrichtung → Sicherheit → Firewall. Kommt niemand mehr auf die Seite: sudo praxisherz-firewall aus'
  else
    echo 'ACHTUNG: Die Installation ist fertig, aber die Firewall ist aus. Bitte gleich nach der ersten Anmeldung unter Einrichtung → Sicherheit → Firewall einschalten.'
  fi
fi
if ! /opt/praxisherz/core/current/bin/praxisherz-admin benutzer 2>/dev/null | grep -q 'Basis-Admin'; then
  echo; /opt/praxisherz/core/current/bin/praxisherz-admin einrichtungslink
else
  echo 'Admin-Zugang verloren? sudo praxisherz-admin zuruecksetzen NAME'
fi
