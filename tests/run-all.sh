#!/usr/bin/env bash
# Alle Tests Praxisherz. Muss vor jedem Commit grün sein (AGENTS.md).
#   bash tests/run-all.sh                  alles
#   bash tests/run-all.sh kern telefon     nur diese Gruppen
#   PRAXISHERZ_ZUSATZ=<Ordner> bash tests/run-all.sh   auch die Tests mit den echten Zusatzinhalten (docs/LIZENZ.md); ohne den Ordner überspringen sie sich
#   bash tests/run-all.sh --nur kalender   nur Aufgaben mit „kalender“ im Namen; weitere Angaben in tests/laeufer.py
# Hier steht nur die Umgebung. Was läuft und in welcher Gruppe: tests/aufgaben.py (Testdateien werden gefunden, nicht aufgezählt).
# Wie es läuft (mehrere zugleich, Ausgabe je Aufgabe am Stück, nachgezählt): tests/laeufer.py. Kurze Prüfungen ohne Testdatei: tests/schritte.sh.
set -euo pipefail
cd -- "$(dirname -- "$0")/.."
# Wie auf dem Server: ohne Xdebug (bei GitHub mitinstalliert). Es hält die letzten Ausnahmen samt offenen Datenbankabfragen fest, Tests sehen dann einen alten Stand.
export XDEBUG_MODE=off
# Zwischendateien von Python nicht im Repository ablegen.
PYTHONPYCACHEPREFIX=$(mktemp -d); export PYTHONPYCACHEPREFIX; trap 'rm -rf -- "$PYTHONPYCACHEPREFIX"' EXIT
# Wie auf dem Server (core/lib/praxisherz/module.py): PHP rechnet in deutscher Zeit. Sonst haben Test und Seite zwischen 0 und 1 Uhr verschiedene Tage.
export PHP_INI_SCAN_DIR=":$PYTHONPYCACHEPREFIX"; echo 'date.timezone = Europe/Berlin' > "$PYTHONPYCACHEPREFIX/zeitzone.ini"
# Python, Node und der Browser ebenso: Ohne TZ rechnen sie in UTC und haben kurz nach Mitternacht einen anderen Tag als die Seiten.
export TZ=Europe/Berlin
# Im Hintergrund, damit ein Abbruch (Strg+C, kill) sofort ankommt; der Läufer beendet dann auch die laufenden Tests.
python3 -B tests/laeufer.py "$@" & lauf=$!
trap 'kill "$lauf" 2> /dev/null' INT TERM
ende=0; wait "$lauf" || ende=$?
if kill -0 "$lauf" 2> /dev/null; then wait "$lauf" || ende=$?; fi          # nach einem Abbruch noch aufräumen lassen
exit "$ende"
