#!/usr/bin/env bash
# Praxisherz-Agent von diesem Linux-PC entfernen: Dienst, Symbol, Programm, Daten, Aufruf aus T2med, Zertifikat und Eintrag in /etc/hosts.
# Die virtuellen Drucker bleiben (bei Bedarf in den Druckereinstellungen entfernen). Aufruf: sudo bash deinstallieren-linux.sh
set -uo pipefail
if [ "$(id -u)" != 0 ]; then echo 'Bitte mit sudo ausführen: sudo bash deinstallieren-linux.sh'; exit 1; fi
systemctl disable --now praxisherz-agent.service 2>/dev/null
rm -f /etc/systemd/system/praxisherz-agent.service
systemctl daemon-reload 2>/dev/null
rm -f /usr/share/applications/praxisherz-starter.desktop /etc/xdg/autostart/praxisherz-symbol.desktop
# Vorgabe für Links tel: wieder entfernen (nur die eigene Zeile)
[ -f /etc/xdg/mimeapps.list ] && sed -i '/^x-scheme-handler\/tel=praxisherz-starter\.desktop$/d' /etc/xdg/mimeapps.list
pkill -f '/opt/praxisherz-agent/praxisherz-starter --tray' 2>/dev/null
command -v update-desktop-database >/dev/null && update-desktop-database /usr/share/applications 2>/dev/null
# Telefon an diesem Rechner: Browserprofil der Person, die mit sudo aufruft
heim=$(getent passwd "${SUDO_USER:-}" | cut -d: -f6)
if [ -n "$heim" ] && [ -d "$heim/.cache/Praxisherz/Telefon" ]; then rm -rf -- "$heim/.cache/Praxisherz/Telefon"; fi
# Zertifikat: Speicher des Systems und Richtlinien der Browser (die Firefox-Richtlinie nur, wenn sie vom Agent stammt).
rm -f /etc/opt/chrome/policies/managed/praxisherz.json /etc/chromium/policies/managed/praxisherz.json
if [ -f /etc/firefox/policies/policies.json ] && grep -q '"praxisherz"' /etc/firefox/policies/policies.json; then rm -f /etc/firefox/policies/policies.json; fi
if [ -f /usr/local/share/ca-certificates/praxisherz-ca.crt ]; then rm -f /usr/local/share/ca-certificates/praxisherz-ca.crt; update-ca-certificates >/dev/null 2>&1; fi
if [ -f /etc/pki/ca-trust/source/anchors/praxisherz-ca.crt ]; then rm -f /etc/pki/ca-trust/source/anchors/praxisherz-ca.crt; update-ca-trust >/dev/null 2>&1; fi
# Eigener Eintrag des Servernamens (Marke „# Praxisherz“, vom Einrichten)
sed -i '/# Praxisherz$/d' /etc/hosts 2>/dev/null
for f in /var/lib/praxisherz-agent/GDT/*; do [ -e "$f" ] && rm -f -- "$f"; done
rmdir /var/lib/praxisherz-agent/GDT /var/lib/praxisherz-agent/anstoss 2>/dev/null
for f in agent.json client.json ca.crt server.crt status.json starter.log starter.log.1 dienst.lock anruf.json offen.json sichtschutz.json drucker.txt telefon.sock sicherung-zuordnung.json sicherung-auto.json sicherung-auto-vorab.json sicherung-zuordnung-vorab.json sicherung-server-vorab.json sicherung-vorgaben.json sicherung-stand.json sicherung-geladen.json sicherung-nummer.json sicherung-sperre sicherung-abgelehnt.json sicherung-server.json sicherung-wunsch.json sicherung-agent.json sicherung-stand-verzeichnis.json sicherung-stand-hinweise.json sicherung-stand-rechnungen.json; do rm -f -- "/var/lib/praxisherz-agent/$f"; done
rmdir /var/lib/praxisherz-agent 2>/dev/null || echo 'Hinweis: In /var/lib/praxisherz-agent liegen noch Dateien; bitte von Hand prüfen und löschen.'
rm -f /opt/praxisherz-agent/praxisherz-starter /opt/praxisherz-agent/deinstallieren-linux.sh
rmdir /opt/praxisherz-agent 2>/dev/null
echo 'Praxisherz-Agent entfernt.'
