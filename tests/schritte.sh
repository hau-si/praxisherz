#!/usr/bin/env bash
# Kurze Prüfungen ohne eigene Testdatei (Versionsangaben, Syntax, Stil); aufgerufen von tests/laeufer.py mit dem Namen eines Schritts.
#   bash tests/schritte.sh versionen
# Neuer Schritt: hier als Funktion „schritt_<name>“, dazu eine Zeile in tests/aufgaben.py.
set -euo pipefail
cd -- "$(dirname -- "$0")/.."

# Prüfwerkzeuge (ruff, shellcheck): am eigenen Rechner dürfen sie fehlen. In den Läufen auf GitHub setzt der Workflow
# PRUEFWERKZEUGE=pflicht – fehlt dort eines, schlägt der Lauf fehl, statt die Prüfung still zu überspringen.
werkzeug_fehlt() {
  if [ "${PRUEFWERKZEUGE:-}" = pflicht ]; then echo "$1 fehlt, ist in diesem Lauf aber Pflicht (PRUEFWERKZEUGE=pflicht)."; exit 1; fi
  echo "$1 nicht installiert – übersprungen."
}

modul_version() { sed -nE 's/^version = "([^"]+)"$/\1/p' "modules/$1/module.toml" | head -1; }

# Jede Version hat ihren Abschnitt in den Release-Notizen, VERSION und module.toml stimmen überein.
schritt_versionen() {
  local m v
  grep -Eq '^[0-9]+\.[0-9]+\.[0-9]+(-[0-9A-Za-z]+(\.[0-9A-Za-z]+)*)?$' core/VERSION || { echo 'core/VERSION ungültig'; return 1; }
  grep -Eq "^## $(cat core/VERSION)\$" docs/RELEASE.md || { echo "docs/RELEASE.md: Abschnitt für $(cat core/VERSION) fehlt"; return 1; }
  for m in lizenzserver briefkasten; do
    grep -Eq "^## $(cat "$m/VERSION")\$" "$m/RELEASE.md" || { echo "$m/RELEASE.md: Abschnitt für die Version fehlt"; return 1; }
  done
  for m in modules/*/; do
    m=$(basename "$m"); v=$(modul_version "$m")
    grep -Eq "^## ${v//./\\.}\$" "modules/$m/RELEASE.md" || { echo "modules/$m: RELEASE.md ohne Abschnitt für $v"; return 1; }
    [ "$m" = beispiel ] && continue          # Vorlage ohne eigene Datei VERSION
    grep -qx "$v" "modules/$m/VERSION" || { echo "modules/$m/VERSION passt nicht zu module.toml"; return 1; }
  done
  echo 'in Ordnung'
}

schritt_python() {
  local bins=(core/bin/praxisherz-module core/bin/praxisherz-modul-pruefen core/bin/praxisherz-zertifikat core/bin/praxisherz-web core/bin/praxisherz-firewall core/bin/praxisherz-update core/bin/praxisherz-lizenz core/bin/praxisherz-verbindungen core/bin/praxisherz-ablage core/bin/praxisherz-sicherung core/bin/praxisherz-ueberblick core/bin/praxisherz-drucker core/bin/praxisherz-entfernung core/bin/praxisherz-servername core/bin/praxisherz-neustart core/bin/praxisherz-nachrichten scripts/release-bauen scripts/release-signieren scripts/release-pruefcode scripts/signaturen-pruefen scripts/zusatz-buendeln)
  local telefon=(modules/telefon/lib/anlage.py modules/telefon/lib/zeiten-abgleich modules/telefon/lib/kzf_einfach.py modules/telefon/lib/kzf_akut.py modules/telefon/lib/kzf_live.py modules/telefon/lib/kzf_rueckruf.py modules/telefon/lib/rueckruf.agi modules/telefon/lib/kzf_termin.py modules/telefon/lib/kzf_terminanruf.py modules/telefon/lib/terminanruf.agi modules/telefon/lib/einfach-erzeugen modules/telefon/lib/kzf-bin/kienzlefon-agi modules/telefon/lib/anrufername.agi modules/telefon/lib/telefon-ereignisse)
  python3 -B -m py_compile core/lib/praxisherz/*.py "${bins[@]}" tests/*.py tests/core/*.py tests/integration/*.py "${telefon[@]}" \
    modules/telefon/lib/kfx/fax-dienst modules/telefon/lib/kfx/fax-empfangen modules/telefon/lib/kfx/faxdienst.py modules/telefon/tests/test_pc_telefon.py
  if command -v ruff >/dev/null; then
    ruff check --no-cache --select E,F,W,B --line-length 180 core tests "${bins[@]}" "${telefon[@]}" modules/telefon/lib/ansagen-auftrag modules/telefon/lib/kzf_anpassung.py \
      modules/telefon/lib/kzf-bin/kienzlefon-worker modules/telefon/tests modules/sono/lib modules/sono/tests
  else
    werkzeug_fehlt ruff
  fi
}

# Alle PHP-Dateien mit einem Aufruf (ab PHP 8.3 nimmt -l mehrere Dateien); gezählt wird, ob für jede eine Antwort kam.
schritt_php() {
  local f n dateien=()
  for f in core/php/*.php core/php/modul/*.php core/public/*.php lizenzserver/*.php lizenzserver/src/*.php lizenzserver/public/*.php lizenzserver/download/*.php lizenzserver/forum/*.php lizenzserver/forum/src/*.php lizenzserver/forum-start/*.php lizenzserver/tests/*.php briefkasten/src/*.php briefkasten/public/*.php briefkasten/tests/*.php core/bin/praxisherz-admin core/bin/praxisherz-tresor core/bin/praxisherz-aushang core/bin/praxisherz-patienten core/bin/praxisherz-recall tests/php/*.php \
           tests/browser/*.php scripts/*.php scripts/*-vorschau/*.php modules/*/src/*.php modules/*/seiten/*.php modules/*/public/*.php modules/*/tests/*.php modules/*/lib/*.php modules/homepage/wordpress/*/*.php; do
    if [ -f "$f" ]; then dateien+=("$f"); fi
  done
  # Haken und Drucker der Module: je nach Kopfzeile PHP oder Shell.
  for f in modules/*/bin/* modules/*/printer/*; do
    [ -f "$f" ] || continue
    case "$(head -c 40 "$f")" in
      '#!/usr/bin/php'*) dateien+=("$f") ;;
      '#!/bin/sh'*|'#!/usr/bin/env bash'*|'#!/bin/bash'*) sh -n "$f" ;;
    esac
  done
  php -l "${dateien[@]}" > "$TMPDIR/php.txt" 2>&1 || true
  n=$(grep -c '^No syntax errors detected in ' "$TMPDIR/php.txt" || true)
  if [ "$n" != "${#dateien[@]}" ]; then grep -v '^No syntax errors detected in ' "$TMPDIR/php.txt" || true; echo "Nur $n von ${#dateien[@]} Dateien in Ordnung."; return 1; fi
  echo "$n Dateien in Ordnung"
}

schritt_shell() {
  local s=(tests/run-all.sh tests/schritte.sh installer/install.sh tests/integration/nginx.sh tests/integration/ubuntu-26-04.sh tests/integration/pakete.sh iso/bauen.sh vm/bauen.sh scripts/starter-bauen scripts/signieren-bauen scripts/schluessel-erzeugen)
  local f
  for f in "${s[@]}" core/client/install-linux.sh core/client/install-macos.command; do bash -n "$f"; done
  sh -n modules/homepage/tests/mariadb.sh
  if command -v shellcheck >/dev/null; then shellcheck -S warning "${s[@]}"; else werkzeug_fehlt shellcheck; fi
}

schritt_javascript() {
  local f n=0
  if ! command -v node >/dev/null; then echo 'node nicht installiert – übersprungen.'; return 0; fi
  for f in core/public/assets/*.js core/public/unterwegs/*.js modules/*/public/assets/*.js briefkasten/public/*.js lizenzserver/forum/assets/*.js modules/homepage/wordpress/*/*.js; do node --check "$f"; n=$((n + 1)); done
  echo "$n Dateien in Ordnung"
}

schritt_starter() {
  if ! command -v go >/dev/null; then echo 'go nicht installiert – Starter-Tests übersprungen.'; return 0; fi
  (cd core/client/starter && go vet ./... && go test ./...)
  (cd werkzeuge/signieren && go vet ./... && GOOS=windows go vet ./... && go test ./...)
}

# Kienzlefon 2.7 (unverändert übernommen): eigene Tests, ohne die nicht übernommenen Bash-Installer (HERKUNFT.md).
schritt_kienzlefon() {
  if ! python3 -c 'import pytest, cryptography' 2>/dev/null; then echo 'pytest oder cryptography fehlt – Tests von Kienzlefon übersprungen.'; return 0; fi
  (cd modules/telefon/kienzlefon && python3 -B -m pytest -q -p no:cacheprovider tests \
    -k 'not installer and not test_web_bind_address_without_wireguard and not test_passwordless_practice_reconfiguration and not test_numbered_voices_preserve_or_change_existing_selection and not test_saved_key_survives_interruption_and_can_be_replaced')
}

TMPDIR=${TMPDIR:-/tmp}
case "${1:-}" in
  versionen|python|php|shell|javascript|starter|kienzlefon) "schritt_$1" ;;
  *) echo "Unbekannter Schritt: ${1:-}"; exit 2 ;;
esac
