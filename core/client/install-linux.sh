#!/usr/bin/env bash
# Praxisherz-Agent für Linux einrichten: Hintergrunddienst (Zertifikat, Drucker, Aufrufe aus T2med, Aktualisierung, Mitarbeiterkarte
# am Kartenleser), Symbol in der Leiste mit Sichtschutz und das Starterprogramm. Braucht einmal das Passwort (sudo) und systemd. Gleich mehrfach ausführbar: jede Zeile
# sagt „neu“, „aktualisiert“ oder „unverändert“. Im Probelauf mit nachgestelltem System geprüft, nicht an einem Praxis-PC.
set -euo pipefail

fehler() { echo "$1" >&2; exit 1; }

paket=$(dirname -- "$0")
cd -- "$paket"

maschine=$(uname -m)
case "$maschine" in
  x86_64) arch=amd64 ;;
  aarch64 | arm64) arch=arm64 ;;
  armv6l | armv7l) arch=arm ;;
  *) fehler "Nicht unterstützte Architektur: $maschine" ;;
esac

for datei in client.json ca.crt server.crt schemas.txt; do
  [ -f "$datei" ] || fehler "$datei fehlt im Paket. Bitte das Paket auf dem Server neu laden."
done
command -v systemctl >/dev/null || fehler 'Dieser PC hat kein systemd; der Praxisherz-Agent braucht es für seinen Hintergrunddienst.'

programm="praxisherz-starter-linux-$arch"
if [ ! -f "$programm" ] || [ ! -f SHA256SUMS ]; then
  fehler "$programm oder SHA256SUMS fehlt im Paket. Bitte das Paket auf dem Server neu laden."
fi
# Prüfsumme aus SHA256SUMS (Zeilen „<sha256>  <Datei>“) mit der Datei vergleichen.
soll=''
while read -r summe name _; do
  if [ "$name" = "$programm" ]; then soll=$summe; fi
done < SHA256SUMS
read -r ist _ < <(sha256sum -- "$programm")
if [ -z "$soll" ] || [ "$soll" != "$ist" ]; then fehler 'Prüfsumme stimmt nicht.'; fi

echo 'Für die Einrichtung fragt Linux jetzt nach dem Passwort dieses Benutzers (beim Tippen unsichtbar).'
sudo -v

prog_ordner=/opt/praxisherz-agent
prog="$prog_ordner/praxisherz-starter"
daten=/var/lib/praxisherz-agent
einheit=/etc/systemd/system/praxisherz-agent.service

# Idempotent: jede Zeile sagt „neu“, „aktualisiert“ oder „unverändert“.
place() { # Quelle Ziel Modus Beschriftung
  if sudo test -f "$2" && sudo cmp -s "$1" "$2"; then printf '%-13s %s\n' unverändert "$4"; return; fi
  had=no; sudo test -f "$2" && had=yes
  sudo install -o root -g root -m "$3" "$1" "$2"
  printf '%-13s %s\n' "$([ $had = yes ] && echo aktualisiert || echo neu)" "$4"
}

# Laufenden Agent anhalten, damit das Programm ersetzt werden kann.
sudo systemctl stop praxisherz-agent.service 2>/dev/null || true
sudo install -d -o root -g root -m 755 "$prog_ordner" "$daten"
sudo install -d -o root -g root -m 1777 "$daten/anstoss"
place "$programm" "$prog" 755 'Programm (Starter und Agent)'
place client.json "$daten/client.json" 644 'Einstellungen und Schlüssel'
place ca.crt "$daten/ca.crt" 644 'Zertifizierungsstelle von Praxisherz (Datei)'
place server.crt "$daten/server.crt" 644 'Zertifikat des Servers (Datei)'

# Frühere Einrichtung nur für den Benutzer (ohne Dienst): entfernen, sonst gäbe es zwei Einträge für den Aufruf aus T2med.
benutzer_daten="${XDG_DATA_HOME:-$HOME/.local/share}"
if [ -d "$benutzer_daten/praxisherz-starter" ] || [ -f "$benutzer_daten/applications/praxisherz-starter.desktop" ]; then
  rm -f -- "$benutzer_daten/applications/praxisherz-starter.desktop"
  for f in praxisherz-starter client.json server.crt starter.log; do rm -f -- "$benutzer_daten/praxisherz-starter/$f"; done
  rmdir -- "$benutzer_daten/praxisherz-starter" 2>/dev/null || true
  if command -v update-desktop-database >/dev/null; then update-desktop-database -- "$benutzer_daten/applications" 2>/dev/null || true; fi
  printf '%-13s %s\n' entfernt 'frühere Einrichtung nur für diesen Benutzer'
fi

# Aufruf aus T2med: Eintrag für alle Benutzer (der Agent hält ihn später selbst aktuell).
grep -qx 'praxisherz' schemas.txt || fehler 'schemas.txt enthält keine Einträge.'
eintrag=$(mktemp)
printf '%s\n' '[Desktop Entry]' 'Type=Application' 'Name=Praxisherz-Starter' "Exec=\"$prog\" --url %u" 'Terminal=false' 'NoDisplay=true' \
  'MimeType=x-scheme-handler/praxisherz;' > "$eintrag"
place "$eintrag" /usr/share/applications/praxisherz-starter.desktop 644 'Aufruf praxisherz'
rm -f -- "$eintrag"
if command -v update-desktop-database >/dev/null; then sudo update-desktop-database /usr/share/applications 2>/dev/null || true; fi

# Servername: Kennt dieser PC den Namen des Servers nicht (kein Eintrag im Router/DNS), trägt das Skript ihn in /etc/hosts ein –
# mit der Adresse, unter der der Server antwortet (aus dem Zertifikat bzw. die Adresse, über die das Paket geladen wurde).
# Eigene Zeilen tragen die Marke „# Praxisherz“; braucht einmal das Passwort (sudo).
einzeilig=$(tr -d '\n' < client.json)
servername=$(printf '%s' "$einzeilig" | sed -nE 's#.*"server_url"[[:space:]]*:[[:space:]]*"https://([^"/:]+).*#\1#p')
antwortet() { timeout 3 bash -c "exec 3<>/dev/tcp/$1/443" 2>/dev/null; }
if [ -n "$servername" ] && ! printf '%s' "$servername" | grep -Eq '^[0-9]+(\.[0-9]+){3}$'; then
  # Eigener früherer Eintrag, dessen Adresse nicht mehr antwortet (Server hat eine neue Adresse): entfernen und neu bestimmen.
  alt=$(awk -v n="$servername" '$2 == n && $3 == "#" && $4 == "Praxisherz" { print $1; exit }' /etc/hosts 2>/dev/null || true)
  if [ -n "$alt" ] && ! antwortet "$alt"; then
    sudo sed -i -E "/^[[:space:]]*[0-9.]+[[:space:]]+${servername//./\\.}[[:space:]]+# Praxisherz[[:space:]]*\$/d" /etc/hosts
  fi
  if getent hosts "$servername" >/dev/null 2>&1; then
    printf '%-13s %s\n' unverändert "Servername $servername (dieser PC kennt ihn)"
  else
    eingetragen=nein
    for ip in $(printf '%s' "$einzeilig" | grep -Eo '"(server_ips|hosts_ip)"[^]}]*' | grep -Eo '[0-9]+(\.[0-9]+){3}' || true); do
      if antwortet "$ip"; then
        printf '\n%s\t%s\t# Praxisherz\n' "$ip" "$servername" | sudo tee -a /etc/hosts >/dev/null
        printf '%-13s %s\n' neu "Servername $servername in /etc/hosts ($ip)"
        eingetragen=ja; break
      fi
    done
    if [ "$eingetragen" = nein ]; then
      echo "Hinweis: Dieser PC kennt den Servernamen $servername nicht, und unter keiner bekannten Adresse antwortet der Server."
      echo 'Bitte Praxisherz an diesem PC im Browser über die IP-Adresse des Servers öffnen, das Paket dort neu laden und erneut ausführen – oder den Namen im Router eintragen.'
    fi
  fi
fi

# Beim Server anmelden (eigener Zugang dieses PCs, liegt nur für root lesbar im Datenordner).
# Ein gültiger bisheriger Zugang bleibt; ein neuer wartet auf die Freigabe unter Einrichtung → Arbeitsplätze (steht dann in der Meldung).
if sudo "$prog" --anmelden; then
  printf '%-13s %s\n' ok 'Anmeldung beim Server'
elif sudo test -f "$daten/agent.json"; then
  printf '%-13s %s\n' unverändert 'Anmeldung beim Server (gerade nicht erreichbar)'
else
  fehler 'Anmeldung beim Server fehlgeschlagen. Ist der Server erreichbar? Sonst das Paket auf der Seite „Arbeitsplätze“ neu laden.'
fi

# Dienst: startet beim Hochfahren und nach Ende oder Aktualisierung neu. Zertifikat (System, Chrome, Firefox) und Drucker richtet
# er in den nächsten Minuten selbst ein.
dienst=$(mktemp)
cat > "$dienst" <<EINHEIT
[Unit]
Description=Praxisherz-Agent (Zertifikat, Drucker, Aufrufe aus T2med, Mitarbeiterkarte)
After=network-online.target pcscd.socket
Wants=network-online.target

[Service]
ExecStart=$prog --dienst
Restart=always
RestartSec=30

[Install]
WantedBy=multi-user.target
EINHEIT
place "$dienst" "$einheit" 644 'Dienst praxisherz-agent'
rm -f -- "$dienst"
sudo systemctl daemon-reload
sudo systemctl enable --now praxisherz-agent.service >/dev/null 2>&1 || fehler 'Der Dienst praxisherz-agent ließ sich nicht starten (sudo systemctl status praxisherz-agent).'
sudo systemctl restart praxisherz-agent.service  # läuft er schon, sonst mit dem alten Programm weiter
printf '%-13s %s\n' läuft 'Praxisherz-Agent (Zertifikat und Drucker richtet er in den nächsten Minuten selbst ein)'

# Symbol in der Leiste und Sichtschutz: startet bei jeder grafischen Anmeldung (der Agent hält den Eintrag aktuell), jetzt einmal sofort.
auto=$(mktemp)
printf '%s\n' '[Desktop Entry]' 'Type=Application' 'Name=Praxisherz-Starter' "Exec=\"$prog\" --tray" 'Terminal=false' 'NoDisplay=true' \
  'X-GNOME-Autostart-enabled=true' > "$auto"
sudo install -d -o root -g root -m 755 /etc/xdg/autostart
place "$auto" /etc/xdg/autostart/praxisherz-symbol.desktop 644 'Symbol und Sichtschutz (Start bei der Anmeldung)'
rm -f -- "$auto"
if /usr/bin/python3 -c 'import gi; gi.require_version("Gtk", "3.0")' 2>/dev/null; then
  if [ -n "${DISPLAY:-}${WAYLAND_DISPLAY:-}" ]; then
    pkill -u "$(id -u)" -f "$prog --tray" 2>/dev/null || true
    (nohup "$prog" --tray >/dev/null 2>&1 &)
    printf '%-13s %s\n' läuft 'Symbol in der Leiste und Sichtschutz'
  fi
else
  echo 'Hinweis: Für das Symbol in der Leiste und den Sichtschutz fehlt GTK für Python. Bei Bedarf nachinstallieren:'
  echo '  Debian/Ubuntu:  sudo apt install python3-gi gir1.2-gtk-3.0 gir1.2-ayatanaappindicator3-0.1      Fedora:  sudo dnf install python3-gobject gtk3 libayatana-appindicator-gtk3'
fi

# Mitarbeiterkarte: Der Agent spricht den Kartenleser über den Kartendienst pcscd an.
if [ -S /run/pcscd/pcscd.comm ] || command -v pcscd >/dev/null; then
  printf '%-13s %s\n' vorhanden 'Kartendienst pcscd (für die Anmeldung mit Mitarbeiterkarte)'
else
  echo 'Hinweis: Für die Anmeldung mit Mitarbeiterkarte fehlt der Kartendienst. Bei Bedarf nachinstallieren:'
  echo '  Debian/Ubuntu:  sudo apt install pcscd libccid      Fedora:  sudo dnf install pcsc-lite ccid'
fi
[ -f deinstallieren-linux.sh ] && sudo install -o root -g root -m 755 deinstallieren-linux.sh "$prog_ordner/deinstallieren-linux.sh"
echo
if sudo test -f "$daten/sicherung-zuordnung.json"; then
  echo 'Eingerichtet. Dieser Rechner liest die T2med-Sicherung. Neue Versionen des Agents bestätigen Sie hier selbst, außer Sie haben das mit --automatik umgestellt:'
  echo "  sudo $prog_ordner/praxisherz-starter --agent-aktualisieren"
else
  echo 'Arbeitsplatz eingerichtet. Das Paket kann gelöscht werden; künftig aktualisiert sich alles selbst.'
fi
echo "Akte öffnen: in T2med beim GDT-Gerät Telefonaufruf als Importdatei $daten/GDT/AUFRUFi.gdt eintragen."
echo "Entfernen: sudo bash $prog_ordner/deinstallieren-linux.sh"
