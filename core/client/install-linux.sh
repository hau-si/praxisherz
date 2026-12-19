#!/usr/bin/env bash
# Praxisherz-Starter für den angemeldeten Linux-Benutzer einrichten (erneutes Ausführen aktualisiert).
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

daten="${XDG_DATA_HOME:-$HOME/.local/share}"
target="$daten/praxisherz-starter"
anwendungen="$daten/applications"

for datei in client.json server.crt schemas.txt; do
  [ -f "$datei" ] || fehler 'client.json, schemas.txt und server.crt aus dem Paket fehlen.'
done
hash xdg-mime 2>/dev/null || fehler 'Das Paket xdg-utils fehlt (z. B. sudo apt install xdg-utils).'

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

umask 077
mkdir -p -- "$target" "$anwendungen"

# Idempotent: jede Zeile sagt „neu“, „aktualisiert“ oder „unverändert“.
place() { # Quelle Ziel Modus Beschriftung
  if [ -f "$2" ] && cmp -s "$1" "$2"; then printf '%-13s %s\n' unverändert "$4"; return; fi
  had=no; [ -f "$2" ] && had=yes
  install -m "$3" "$1" "$2"
  printf '%-13s %s\n' "$([ $had = yes ] && echo aktualisiert || echo neu)" "$4"
}
place "$programm" "$target/praxisherz-starter" 700 Starterprogramm
place client.json "$target/client.json" 600 'Einstellungen und Schlüssel'
place server.crt "$target/server.crt" 644 'Zertifikat (Datei)'

# Pfad für die Exec-Zeile der .desktop-Datei maskieren (Backslash zuerst, dann " $ ` und %).
exec_pfad=$target
for zeichen in "\\" '"' '$' '`'; do exec_pfad=${exec_pfad//"$zeichen"/\\$zeichen}; done
exec_pfad=${exec_pfad//%/%%}

# Aufrufe aus T2med: nur das Schema praxisherz:// (welches Modul, sagt der Parameter „aktion“).
schemes=$(grep -E '^praxisherz$' schemas.txt || true)
[ -n "$schemes" ] || fehler 'schemas.txt enthält keine Einträge.'
mime=''
for s in $schemes; do mime+="x-scheme-handler/$s;"; done
eintrag="$anwendungen/praxisherz-starter.desktop"
printf '%s\n' '[Desktop Entry]' 'Type=Application' 'Name=Praxisherz-Starter' \
  "Exec=\"$exec_pfad/praxisherz-starter\" --url %u" 'Terminal=false' 'NoDisplay=true' "MimeType=$mime" > "$eintrag"
chmod 644 -- "$eintrag"
if hash update-desktop-database 2>/dev/null; then update-desktop-database -- "$anwendungen"; fi
for s in $schemes; do xdg-mime default praxisherz-starter.desktop "x-scheme-handler/$s"; echo "Eingerichtet: $s"; done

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

# Virtuelle Drucker (drucker.txt: Name|Adresse|Papier je Zeile) über CUPS einrichten
if [ -f drucker.txt ] && grep -q '|' drucker.txt && command -v lpadmin >/dev/null; then
  while IFS='|' read -r name url _; do
    [ -n "$name" ] || continue
    cups="ipp://${url#http://}"
    if lpstat -v "$name" 2>/dev/null | grep -qF "$cups"; then printf '%-13s %s\n' unverändert "Drucker $name"; continue; fi
    if sudo lpadmin -p "$name" -E -v "$cups" -m everywhere; then printf '%-13s %s\n' neu "Drucker $name"
    else printf 'Drucker %s nicht eingerichtet (Anleitung: Seite „Arbeitsplätze“ von Praxisherz).\n' "$name"; fi
  done < drucker.txt
fi
echo 'Arbeitsplatz eingerichtet. Das Paket kann gelöscht werden.'
echo "Im Browser noch $target/server.crt als vertrauenswürdiges Zertifikat importieren."
echo 'Der Starter selbst erkennt den Server schon am Fingerabdruck seines Zertifikats.'
