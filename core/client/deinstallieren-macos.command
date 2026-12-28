#!/bin/bash
# Praxisherz-Agent vom Mac entfernen: Dienst, Symbol, Hilfs-App und Datenordner. Fragt, ob auch die Drucker von Praxisherz
# und das Zertifikat entfernt werden sollen. Starten im Terminal mit:  bash "/Library/Application Support/Praxisherz/deinstallieren-macos.command"
set -uo pipefail
daten='/Library/Application Support/Praxisherz'
echo 'Für die Deinstallation fragt macOS nach dem Passwort dieses Mac-Benutzers.'
sudo -v || exit 1

# Drucker von Praxisherz: Adresse zeigt auf den Server aus client.json.
server=''
if [ -f "$daten/client.json" ]; then
  server=$(sed -n 's/.*"server_url": *"https*:\/\/\([^":/]*\).*/\1/p' "$daten/client.json" | head -1)
fi
drucker=()
if [ -n "$server" ]; then
  while IFS= read -r zeile; do
    name=${zeile#device for }; name=${name%%:*}
    case "$zeile" in *"$server"*"/printers/"*) drucker+=("$name");; esac
  done < <(LANG=C lpstat -v 2>/dev/null)
fi
if [ ${#drucker[@]} -gt 0 ]; then
  echo 'Diese Drucker von Praxisherz sind eingerichtet:'
  printf '  - %s\n' "${drucker[@]}"
  read -r -p 'Sollen sie ebenfalls entfernt werden? (j/n) ' antwort
  case "$antwort" in j|J|ja|Ja|y|yes) for d in "${drucker[@]}"; do sudo lpadmin -x "$d" && printf '%-13s %s\n' entfernt "Drucker $d"; done;; esac
fi

sudo launchctl bootout system/de.praxisherz.agent 2>/dev/null
launchctl bootout "gui/$(id -u)/de.praxisherz.symbol" 2>/dev/null
sudo rm -f /Library/LaunchDaemons/de.praxisherz.agent.plist /Library/LaunchAgents/de.praxisherz.symbol.plist
printf '%-13s %s\n' entfernt 'Hintergrunddienst und Symbol in der Menüleiste'
'/System/Library/Frameworks/CoreServices.framework/Frameworks/LaunchServices.framework/Support/lsregister' -u /Applications/Praxisherz-Starter.app 2>/dev/null
sudo rm -rf /Applications/Praxisherz-Starter.app
# Eigener Eintrag des Servernamens (Marke „# Praxisherz“, vom Einrichten) wieder aus /etc/hosts.
sudo sed -i '' '/# Praxisherz$/d' /etc/hosts 2>/dev/null || true
printf '%-13s %s\n' entfernt 'Hilfs-App für die Aufrufe aus T2med'

read -r -p 'Soll auch das Zertifikat von Praxisherz entfernt werden? (j/n) ' antwort
case "$antwort" in j|J|ja|Ja|y|yes) [ -f "$daten/ca.crt" ] && sudo security remove-trusted-cert -d "$daten/ca.crt" 2>/dev/null && printf '%-13s %s\n' entfernt 'Zertifikat';; esac
sudo rm -rf "$daten"
[ -d "$HOME/Library/Caches/Praxisherz/Telefon" ] && rm -rf "$HOME/Library/Caches/Praxisherz/Telefon"   # Telefon an diesem Mac: Browserprofil
printf '%-13s %s\n' entfernt "$daten"
echo 'Praxisherz-Agent entfernt. Den Arbeitsplatz unter „Einrichtung → Arbeitsplätze“ in Praxisherz bei Bedarf löschen.'
