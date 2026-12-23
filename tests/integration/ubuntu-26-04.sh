#!/usr/bin/env bash
# Testgruppen (tests/run-all.sh) oder die Ende-zu-Ende-Prüfung (nginx.sh) in einem Container mit Ubuntu 26.04, der Zielplattform.
#   bash tests/integration/ubuntu-26-04.sh kern telefon
#   bash tests/integration/ubuntu-26-04.sh nginx
# Läuft auf GitHub (.github/workflows/pruefung.yml) und auf jedem Rechner mit Docker. Das Repository wird im Container kopiert, nie verändert.
set -euo pipefail
repo=$(cd -- "$(dirname -- "$0")/../.." && pwd)
[ $# -gt 0 ] || { echo 'Bitte Testgruppen oder „nginx“ angeben.'; exit 2; }
abbild=praxisherz-pruefung-ubuntu:26.04
# Das offizielle Ubuntu-Abbild liegt an mehreren Stellen; jede lehnt zeitweise ab (Docker Hub am 16.12.2026 mit 429, Amazon am
# 23.12.2026 mit „Data limit exceeded“). Deshalb der Reihe nach, dann noch zwei Runden mit Pause.
holen() {
  local runde q
  for runde in 1 2 3; do
    for q in public.ecr.aws/ubuntu/ubuntu:26.04 mirror.gcr.io/library/ubuntu:26.04 docker.io/library/ubuntu:26.04; do
      if docker pull -q "$q"; then docker tag "$q" "$abbild"; return 0; fi
    done
    [ "$runde" = 3 ] || sleep $((runde * 20))
  done
  echo 'Das Ubuntu-Abbild ist an keiner der drei Stellen zu bekommen.'; return 1
}
holen
docker run --rm -i -v "$repo:/quelle:ro" "$abbild" bash -s -- "$@" <<'INNEN'
set -euo pipefail
export DEBIAN_FRONTEND=noninteractive
{
  apt-get update
  apt-get install -y --no-install-recommends git ca-certificates python3 shellcheck restic php-cli php-sqlite3 php-mbstring php-gd php-curl php-xml php-zip openssl librsvg2-bin poppler-utils qpdf fonts-dejavu-core ghostscript python3-openpyxl python3-pil python3-fonttools dcmtk python3-pydicom python3-numpy python3-qrcode tesseract-ocr tesseract-ocr-deu asterisk asterisk-modules asterisk-prompt-de libtiff-tools python3-reportlab python3-pypdf python3-pytest python3-cryptography python3-yaml python3-venv ffmpeg
} < /dev/null
# Eigene Kopie, die root gehört; die Tests prüfen Dateirechte über die Modusbits und legen Dateien an.
cp -r --preserve=mode,timestamps,links /quelle /pruefung
cd /pruefung
git config --global --add safe.directory /pruefung
if [ "$*" = nginx ]; then bash tests/integration/nginx.sh < /dev/null; else bash tests/run-all.sh "$@" < /dev/null; fi
exit 0
INNEN
