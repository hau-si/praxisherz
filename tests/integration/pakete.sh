#!/usr/bin/env bash
# Pakete für die Prüfung installieren (als root):  bash tests/integration/pakete.sh <paket> …
# Das Herunterladen hat eine Zeitgrenze und wird wiederholt: Am 23.12.2026 hing es auf einem Rechner von GitHub 45 Minuten.
# Nur geladen wird mit Zeitgrenze, nie installiert – ein abgebrochenes Installieren hinterließe ein halbes System.
set -euo pipefail
[ $# -gt 0 ] || { echo 'Bitte Pakete angeben.'; exit 2; }
export DEBIAN_FRONTEND=noninteractive
grenze=${PAKETE_GRENZE:-240}
apt=(apt-get -o Acquire::http::Timeout=20 -o Acquire::https::Timeout=20 -o Acquire::Retries=3 -y)
laden() { timeout -k 10 "$grenze" "${apt[@]}" update && timeout -k 10 "$grenze" "${apt[@]}" install --no-install-recommends --download-only "$@"; }
for versuch in 1 2 3; do
  if laden "$@"; then "${apt[@]}" install --no-install-recommends "$@"; exit 0; fi
  echo "Herunterladen der Pakete: Versuch $versuch gescheitert."
  # Am 25.12.2026 war der nächstgelegene Server in zwei Teilen zugleich zu langsam: ab dem zweiten Versuch der allgemeine. Schon Geladenes bleibt.
  for liste in /etc/apt/apt-mirrors.txt /etc/apt/sources.list /etc/apt/sources.list.d/*; do
    if [ -f "$liste" ]; then sed -i 's#azure\.archive\.ubuntu\.com#archive.ubuntu.com#g' "$liste"; fi
  done
done
exit 1
