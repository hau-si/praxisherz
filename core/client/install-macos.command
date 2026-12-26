#!/bin/bash
# Praxisherz-Agent für macOS einrichten: Hintergrunddienst (Drucker, Zertifikat, Aufrufe aus T2med, Aktualisierung),
# Symbol in der Menüleiste und Hilfs-App für die Aufrufe praxisherz-…:// aus T2med. Braucht einmal das Mac-Passwort (sudo).
# Gleich mehrfach ausführbar: jede Zeile sagt „neu“, „aktualisiert“ oder „unverändert“. Nicht auf einem Mac geprüft.
set -euo pipefail
cd -- "$(dirname -- "$0")"
# Aus dem Browser geladene Dateien tragen die Kennzeichnung „aus dem Internet“ (Quarantäne). Ohne Apple-Signatur verweigert macOS
# dann den Start des Starterprogramms („… kann nicht geöffnet werden, da Apple darin nicht nach Schadsoftware suchen kann“).
# Die Prüfsumme unten stellt sicher, dass das Programm unverändert vom eigenen Server stammt.
xattr -dr com.apple.quarantine . 2>/dev/null || true
case "$(uname -m)" in arm64) arch=arm64;; x86_64) arch=amd64;; *) echo 'Nicht unterstützte Architektur.'; exit 1;; esac
for f in client.json ca.crt schemas.txt; do test -f "$f" || { echo "$f fehlt im Paket. Bitte das Paket auf dem Server neu laden."; exit 1; }; done
asset="praxisherz-starter-darwin-$arch"
test -f "$asset" || { echo "$asset fehlt im Paket. Bitte das Paket auf dem Server neu laden."; exit 1; }
test -f SHA256SUMS || { echo 'SHA256SUMS fehlt im Paket. Bitte das Paket auf dem Server neu laden.'; exit 1; }
expected=$(awk -v name="$asset" '$2==name {print $1}' SHA256SUMS)
actual=$(shasum -a 256 "$asset"); actual=${actual%% *}
if [ -z "$expected" ] || [ "$expected" != "$actual" ]; then echo 'Prüfsumme stimmt nicht.'; exit 1; fi

echo 'Für die Einrichtung fragt macOS jetzt nach dem Passwort dieses Mac-Benutzers (beim Tippen unsichtbar).'
sudo -v

daten='/Library/Application Support/Praxisherz'
prog="$daten/praxisherz-starter"
app='/Applications/Praxisherz-Starter.app'
dienst='/Library/LaunchDaemons/de.praxisherz.agent.plist'
symbol='/Library/LaunchAgents/de.praxisherz.symbol.plist'
place() { # Quelle Ziel Modus Beschriftung
  if sudo test -f "$2" && sudo cmp -s "$1" "$2"; then printf '%-13s %s\n' unverändert "$4"; return; fi
  had=no; sudo test -f "$2" && had=yes
  sudo install -o root -g wheel -m "$3" "$1" "$2"
  printf '%-13s %s\n' "$([ $had = yes ] && echo aktualisiert || echo neu)" "$4"
}

# Dienst anhalten, damit das Programm ersetzt werden kann.
sudo launchctl bootout system/de.praxisherz.agent 2>/dev/null || true
sudo install -d -o root -g wheel -m 755 "$daten"
sudo install -d -o root -g wheel -m 1777 "$daten/anstoss"
place "$asset" "$prog" 755 Starterprogramm
sudo xattr -d com.apple.quarantine "$prog" 2>/dev/null || true
sudo codesign --force --sign - "$prog" 2>/dev/null || true   # eigene (lokale) Signatur, sonst startet es auf Apple-Chips nicht
# client.json enthält den Starter-Schlüssel; wie unter Windows für Benutzer lesbar (der Starter läuft beim Aufruf aus T2med als Benutzer).
place client.json "$daten/client.json" 644 'Einstellungen und Schlüssel'
place ca.crt "$daten/ca.crt" 644 'Zertifizierungsstelle (Datei)'
place deinstallieren-macos.command "$daten/deinstallieren-macos.command" 755 'Deinstallation'

# Hilfs-App: nimmt die Aufrufe praxisherz-…:// aus T2med an und gibt sie an das Starterprogramm weiter.
source_file=$(mktemp -t praxisherz-starter)
neu_app=$(mktemp -d -t praxisherz-app)
trap 'rm -rf "$source_file" "$neu_app"' EXIT
cat > "$source_file" <<'APPLESCRIPT'
on run
    display dialog "Der Praxisherz-Starter wird aus T2med gestartet. Den Zustand zeigt das Herz-Symbol in der Menüleiste." buttons {"OK"} default button "OK"
end run
on open location theURL
    do shell script "'/Library/Application Support/Praxisherz/praxisherz-starter' --url " & (quoted form of theURL) & " >/dev/null 2>&1 &"
end open location
APPLESCRIPT
osacompile -o "$neu_app/Praxisherz-Starter.app" "$source_file"
plist="$neu_app/Praxisherz-Starter.app/Contents/Info.plist"
/usr/libexec/PlistBuddy -c 'Delete :CFBundleURLTypes' "$plist" 2>/dev/null || true
/usr/libexec/PlistBuddy -c 'Add :CFBundleURLTypes array' "$plist"
/usr/libexec/PlistBuddy -c 'Add :CFBundleURLTypes:0 dict' "$plist"
/usr/libexec/PlistBuddy -c 'Add :CFBundleURLTypes:0:CFBundleURLSchemes array' "$plist"
i=0
while IFS= read -r s; do
  case "$s" in praxisherz) /usr/libexec/PlistBuddy -c "Add :CFBundleURLTypes:0:CFBundleURLSchemes:$i string $s" "$plist"; i=$((i+1)); echo "Eingerichtet: $s";; esac
done < schemas.txt
test "$i" -gt 0 || { echo 'schemas.txt enthält keine Einträge.'; exit 1; }
/usr/libexec/PlistBuddy -c 'Set :CFBundleIdentifier de.praxisherz.starter' "$plist" 2>/dev/null || /usr/libexec/PlistBuddy -c 'Add :CFBundleIdentifier string de.praxisherz.starter' "$plist"
/usr/libexec/PlistBuddy -c 'Add :LSUIElement bool true' "$plist" 2>/dev/null || true
sudo rm -rf "$app"
sudo mv "$neu_app/Praxisherz-Starter.app" "$app"
sudo xattr -dr com.apple.quarantine "$app" 2>/dev/null || true
sudo codesign --force --deep --sign - "$app"
'/System/Library/Frameworks/CoreServices.framework/Frameworks/LaunchServices.framework/Support/lsregister' -f "$app"
printf '%-13s %s\n' eingerichtet 'Hilfs-App für die Aufrufe aus T2med'

# Frühere Einrichtung nur für diesen Benutzer entfernen (sonst gäbe es zwei Apps für dieselben Aufrufe).
if [ -d "$HOME/Applications/Praxisherz-Starter.app" ] || [ -d "$HOME/Library/Application Support/Praxisherz-Starter" ]; then
  '/System/Library/Frameworks/CoreServices.framework/Frameworks/LaunchServices.framework/Support/lsregister' -u "$HOME/Applications/Praxisherz-Starter.app" 2>/dev/null || true
  rm -rf "$HOME/Applications/Praxisherz-Starter.app" "$HOME/Library/Application Support/Praxisherz-Starter"
  printf '%-13s %s\n' entfernt 'frühere Einrichtung nur für diesen Benutzer'
fi

# Zertifizierungsstelle von Praxisherz für alle Benutzer vertrauenswürdig (macOS fragt dafür eventuell noch einmal nach dem Passwort).
if security verify-cert -c "$daten/ca.crt" >/dev/null 2>&1; then
  printf '%-13s %s\n' unverändert 'Zertifikat vertrauenswürdig'
elif sudo security add-trusted-cert -d -r trustRoot -k /Library/Keychains/System.keychain "$daten/ca.crt"; then
  printf '%-13s %s\n' neu 'Zertifikat vertrauenswürdig'
else
  echo 'Zertifikat nicht eingetragen (abgelehnt). Bitte das Skript erneut ausführen und die Rückfrage von macOS bestätigen.'
fi

# Servername: Kennt dieser Mac den Namen des Servers nicht (kein Eintrag im Router/DNS), trägt das Skript ihn in /etc/hosts ein –
# mit der Adresse, unter der der Server antwortet (aus dem Zertifikat bzw. die Adresse, über die das Paket geladen wurde).
einzeilig=$(tr -d '\n' < client.json)
servername=$(printf '%s' "$einzeilig" | sed -nE 's#.*"server_url"[[:space:]]*:[[:space:]]*"https://([^"/:]+).*#\1#p')
if [ -n "$servername" ] && ! printf '%s' "$servername" | grep -Eq '^[0-9]+(\.[0-9]+){3}$'; then
  # Eigener früherer Eintrag, dessen Adresse nicht mehr antwortet (Server hat eine neue Adresse): entfernen und neu bestimmen.
  alt=$(awk -v n="$servername" '$2 == n && $3 == "#" && $4 == "Praxisherz" { print $1; exit }' /etc/hosts 2>/dev/null || true)
  if [ -n "$alt" ] && ! nc -z -G 3 "$alt" 443 2>/dev/null; then
    sudo sed -i '' -E "/^[[:space:]]*[0-9.]+[[:space:]]+${servername//./\\.}[[:space:]]+# Praxisherz[[:space:]]*\$/d" /etc/hosts
    sudo dscacheutil -flushcache 2>/dev/null || true
  fi
  if [ -n "$(dscacheutil -q host -a name "$servername" 2>/dev/null)" ]; then
    printf '%-13s %s\n' unverändert "Servername $servername (dieser Mac kennt ihn)"
  else
    eingetragen=nein
    for ip in $(printf '%s' "$einzeilig" | grep -Eo '"(server_ips|hosts_ip)"[^]}]*' | grep -Eo '[0-9]+(\.[0-9]+){3}' || true); do
      if nc -z -G 3 "$ip" 443 2>/dev/null; then
        printf '\n%s\t%s\t# Praxisherz\n' "$ip" "$servername" | sudo tee -a /etc/hosts >/dev/null
        sudo dscacheutil -flushcache 2>/dev/null || true
        printf '%-13s %s\n' neu "Servername $servername in /etc/hosts ($ip)"
        eingetragen=ja; break
      fi
    done
    if [ "$eingetragen" = nein ]; then
      echo "Dieser Mac kennt den Servernamen $servername nicht, und unter keiner bekannten Adresse antwortet der Server."
      echo 'Bitte Praxisherz an diesem Mac im Browser über die IP-Adresse des Servers öffnen, das Paket dort neu laden und erneut ausführen – oder den Namen im Router eintragen.'
      exit 1
    fi
  fi
fi

# Beim Server anmelden (eigener Zugang dieses Macs, liegt nur für root lesbar im Datenordner).
# Ein gültiger bisheriger Zugang bleibt; ein neuer wartet auf die Freigabe unter Einrichtung → Arbeitsplätze (steht dann in der Meldung).
if sudo "$prog" --anmelden; then
  printf '%-13s %s\n' ok 'Anmeldung beim Server'
elif sudo test -f "$daten/agent.json"; then
  printf '%-13s %s\n' unverändert 'Anmeldung beim Server (gerade nicht erreichbar)'
else
  echo 'Anmeldung beim Server nicht möglich (siehe Meldung oben). Der Agent versucht es später selbst erneut.'
fi

# Hintergrunddienst (root, startet mit dem Mac und nach jedem Ende neu) und Symbol in der Menüleiste (jede Anmeldung).
sudo tee "$dienst" >/dev/null <<PLIST
<?xml version="1.0" encoding="UTF-8"?>
<!DOCTYPE plist PUBLIC "-//Apple//DTD PLIST 1.0//EN" "http://www.apple.com/DTDs/PropertyList-1.0.dtd">
<plist version="1.0"><dict>
<key>Label</key><string>de.praxisherz.agent</string>
<key>ProgramArguments</key><array><string>$prog</string><string>--dienst</string></array>
<key>RunAtLoad</key><true/>
<key>KeepAlive</key><true/>
<key>ThrottleInterval</key><integer>10</integer>
</dict></plist>
PLIST
sudo chown root:wheel "$dienst"; sudo chmod 644 "$dienst"
sudo launchctl bootstrap system "$dienst"
printf '%-13s %s\n' gestartet 'Praxisherz-Agent (Hintergrunddienst)'
sudo tee "$symbol" >/dev/null <<PLIST
<?xml version="1.0" encoding="UTF-8"?>
<!DOCTYPE plist PUBLIC "-//Apple//DTD PLIST 1.0//EN" "http://www.apple.com/DTDs/PropertyList-1.0.dtd">
<plist version="1.0"><dict>
<key>Label</key><string>de.praxisherz.symbol</string>
<key>ProgramArguments</key><array><string>$prog</string><string>--tray</string></array>
<key>LimitLoadToSessionType</key><string>Aqua</string>
<key>RunAtLoad</key><true/>
<key>KeepAlive</key><true/>
<key>ThrottleInterval</key><integer>30</integer>
</dict></plist>
PLIST
sudo chown root:wheel "$symbol"; sudo chmod 644 "$symbol"
launchctl bootout "gui/$(id -u)/de.praxisherz.symbol" 2>/dev/null || true
launchctl bootstrap "gui/$(id -u)" "$symbol" 2>/dev/null || true
printf '%-13s %s\n' gestartet 'Herz-Symbol in der Menüleiste'

echo
echo 'Praxisherz-Agent eingerichtet. Drucker, Zertifikat und Aufrufe hält der Agent ab jetzt selbst aktuell;'
echo 'den Zustand zeigt das Herz-Symbol oben in der Menüleiste. Der Ordner mit dem Paket kann gelöscht werden.'
