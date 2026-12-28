#!/usr/bin/env bash
# Bildschirmfotos der Basis und aller Module mit erfundenen Daten erzeugen: bash scripts/bildschirmfotos.sh [Zielordner, Standard docs/screenshots] [Name …]
# Benötigt php, gs, qpdf, Chrome/Chromium und Playwright für Python; mit libfaketime (Paket faketime) zeigen alle Bilder denselben Vormittag, mit pngquant werden sie klein.
# Eigene Ports über BASIS_PORT, KASSE_PORT, MODUL_PORT, HOMEPAGE_PORT, BRIEFKASTEN_PORT; BILDER_DATEN=<Ordner> behält die Daten für weitere Aufnahmen.
set -euo pipefail
cd "$(dirname "$0")/.."
unset PRAXISHERZ_ZUSATZ PRAXISHERZ_REGELPAKETE_BESTAND   # nur die erfundenen Regelpakete: Auf den Bildern stehen nie echte Vertragsbeträge
ziel="${1:-docs/screenshots}"; [ $# -gt 0 ] && shift
mkdir -p "$ziel"
daten="${BILDER_DATEN:-$(mktemp -d)}"
export BASIS_PORT="${BASIS_PORT:-8097}" KASSE_PORT="${KASSE_PORT:-8099}" MODUL_PORT="${MODUL_PORT:-8098}" HOMEPAGE_PORT="${HOMEPAGE_PORT:-8096}" BRIEFKASTEN_PORT="${BRIEFKASTEN_PORT:-8095}"
server=()
ende() {
    for p in "${server[@]}"; do kill -- "-$p" 2>/dev/null || true; done
    if [ -z "${BILDER_DATEN:-}" ]; then rm -rf "$daten"; fi
}
trap ende EXIT
# Fester Augenblick (Dienstagvormittag), damit Uhrzeiten, Sprechzeit und Wochentag auf jedem Bild passen; ohne libfaketime gilt die echte Uhr.
uhr=()
for lib in /usr/lib/*/faketime/libfaketimeMT.so.1; do
    [ -f "$lib" ] || continue
    export BILDER_VERSATZ="${BILDER_VERSATZ:-$(($(TZ=Europe/Berlin date -d "${BILDER_ZEIT:-2026-12-15 10:42}" +%s) - $(date +%s)))}"
    uhr=(env "LD_PRELOAD=$lib" "FAKETIME=$(printf '%+d' "$BILDER_VERSATZ")")   # libfaketime braucht das Vorzeichen, auch bei einem Tag in der Zukunft
done
php=(php -d date.timezone=Europe/Berlin)   # wie im Betrieb; sonst stehen die Uhrzeiten mancher Module eine Stunde daneben
export VORSCHAU_VERSAND=1 VORSCHAU_BILDER=1 PRAXISHERZ_PATIENTEN_MELDUNGEN="$daten/module/meldungen" BASIS_DATEN="$daten/live" OMP_THREAD_LIMIT=1
if [ ! -f "$daten/fertig" ]; then
    mkdir -p "$daten/seiten" "$daten/homepage" "$daten/briefkasten"
    "${uhr[@]}" "${php[@]}" scripts/bildschirmfotos.php "$daten/seiten" >/dev/null
    "${uhr[@]}" "${php[@]}" scripts/basis-vorschau/router.php init >/dev/null
    VORSCHAU_DATEN="$daten/kasse" "${uhr[@]}" "${php[@]}" scripts/kasse-vorschau/init.php >/dev/null
    VORSCHAU_DATEN="$daten/module" "${uhr[@]}" "${php[@]}" scripts/modul-vorschau/init.php >/dev/null
    "${uhr[@]}" "${php[@]}" scripts/modul-vorschau/init-bilder.php "$daten/module" "$daten/kasse" >/dev/null
    "${uhr[@]}" "${php[@]}" scripts/modul-vorschau/init-bilder-auswertung.php "$daten/module" >/dev/null
    # Patientenkarte und Übersicht: Max Mustermann mit Offenem in jedem Modul (eigene Kopie der Kasse, damit deren Bilder bleiben, wie sie sind)
    cp -r "$daten/kasse" "$daten/kasse-karte"
    "${uhr[@]}" "${php[@]}" scripts/modul-vorschau/init-karte.php "$daten/module" "$daten/kasse-karte" >/dev/null
    "${uhr[@]}" "${php[@]}" scripts/modul-vorschau/init-recall.php "$daten/module" >/dev/null
    touch "$daten/fertig"
fi
starten() { # <Port> <Router> [php-Angaben …]
    local port="$1" router="$2"; shift 2
    setsid "${uhr[@]}" env PHP_CLI_SERVER_WORKERS=4 "${php[@]}" -S "127.0.0.1:$port" "$@" "$router" >/dev/null 2>&1 </dev/null &
    server+=("$!")
}
starten "$BASIS_PORT" scripts/basis-vorschau/router.php
VORSCHAU_DATEN="$daten/kasse" starten "$KASSE_PORT" scripts/kasse-vorschau/router.php
VORSCHAU_KASSE="$daten/kasse-karte" VORSCHAU_DATEN="$daten/module" starten "$MODUL_PORT" scripts/modul-vorschau/router.php
WP_OPTIONEN="$daten/homepage/wp-optionen.json" WP_HOME="http://127.0.0.1:$HOMEPAGE_PORT" starten "$HOMEPAGE_PORT" modules/homepage/tests/wp-server.php
BRIEFKASTEN_DATEN="$daten/briefkasten" BRIEFKASTEN_TEST=1 starten "$BRIEFKASTEN_PORT" briefkasten/public/index.php -t briefkasten/public
sleep 1
if [ ! -f "$daten/patient.json" ]; then
    # Aus Sicht der Patienten: Aufnahmebogen am Handy und „Daten prüfen“ am Tablet (Kopie des Moduls am Briefkasten), Stellenliste der Homepage
    mkdir -p "$daten/patient/meldungen"
    cp -r "$daten/module/fragebogen" "$daten/module/verbindungen" "$daten/module/schluessel" "$daten/module/patienten" "$daten/patient/"
    geheim="$(openssl rand -hex 32)"
    printf "<?php return ['geheim' => '%s', 'ticket' => '%s', 'salz' => '%s'];" "$geheim" "$(openssl rand -hex 32)" "$(openssl rand -hex 16)" >"$daten/briefkasten/config.php"
    PRAXISHERZ_PATIENTEN_ORDNER="$daten/patient/patienten" PRAXISHERZ_PATIENTEN_MELDUNGEN="$daten/patient/meldungen" \
        "${uhr[@]}" "${php[@]}" scripts/modul-vorschau/init-patient.php "$daten/patient" "http://127.0.0.1:$BRIEFKASTEN_PORT" "$geheim" >"$daten/patient.json"
    # Weihnachten ist die Praxis zu: Diese Wochen dürfen in der Bewerbung nicht als frei erscheinen
    mkdir -p "$daten/homepage/personal"
    "${uhr[@]}" "${php[@]}" scripts/modul-vorschau/init-praxisurlaub.php "$daten/homepage/personal"
    "${uhr[@]}" "${php[@]}" tests/browser/stellen-homepage.php "$daten/homepage" "$HOMEPAGE_PORT" vorbereiten >/dev/null
fi
gewollt() { local n="$1"; shift; [ $# -eq 0 ] && return 0; for x in "$@"; do [ "$x" = "$n" ] && return 0; done; return 1; }
python3 -B scripts/bildschirmfotos-seiten.py "$ziel" "$daten" "$@"
# Muster-Befund: PDF des Moduls Sono und die erste Seite als Bild
if gewollt sono-befund "$@"; then
    curl -fsS "http://127.0.0.1:$MODUL_PORT/sono/beispiel/c.pdf" -o "$daten/sono-befund.pdf"
    pdftoppm -r 110 -f 1 -singlefile -H 1010 -png "$daten/sono-befund.pdf" "$ziel/sono-befund"
    if [ "$ziel" = docs/screenshots ]; then cp "$daten/sono-befund.pdf" docs/beispiele/sono-befund-abdomen.pdf; fi
    echo sono-befund
fi
# Fenster „Anruf“ am PC: das echte Programm für Linux auf einem unsichtbaren Bildschirm (braucht xvfb und GTK 3)
if gewollt telefon-anruf "$@"; then
    if "${uhr[@]}" python3 -B scripts/bildschirmfoto-anruf.py "$ziel/telefon-anruf.png"; then echo telefon-anruf
    else echo "Fenster Anruf nicht aufgenommen (xvfb, python3-gi und GTK 3 nötig), das bisherige Bild bleibt." >&2; fi
fi
# Verkleinern: höchstens 256 Farben, ohne sichtbaren Unterschied
if command -v pngquant >/dev/null; then
    find "$ziel" -maxdepth 1 -name '*.png' -newer "$daten/fertig" -exec pngquant --force --skip-if-larger --strip --speed 1 --quality 70-95 --ext .png {} + || true
else
    echo "Hinweis: pngquant fehlt, die Bilder sind größer als nötig." >&2
fi
echo "Bilder in $ziel"
