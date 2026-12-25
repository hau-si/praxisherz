#!/usr/bin/env bash
# Alle Tests Praxisherz. Muss vor jedem Commit grün sein (AGENTS.md).
#   bash tests/run-all.sh                  alles nacheinander
#   bash tests/run-all.sh kern telefon     nur diese Gruppen
# Die Gruppen laufen auf GitHub gleichzeitig (.github/workflows/pruefung.yml) und sind etwa gleich lang; zusammen sind sie alles.
# Jeder Abschnitt steht in einem Block „if gruppe …“ (Test tests/core/test_workflows.py).
set -euo pipefail
cd -- "$(dirname -- "$0")/.."
GRUPPEN='kern module telefon anlage browser1 browser2'
GEWAEHLT=" ${*:-$GRUPPEN} "
for g in $GEWAEHLT; do case " $GRUPPEN " in *" $g "*) ;; *) echo "Unbekannte Gruppe: $g (möglich: $GRUPPEN)"; exit 2 ;; esac; done
gruppe() { local g; for g in "$@"; do case "$GEWAEHLT" in *" $g "*) return 0 ;; esac; done; return 1; }
# Tests der Telefonanlage: die lange laufenden Dateien bilden die Gruppe „anlage“, alles Übrige gehört zu „telefon“.
TELEFON_ANLAGE='test_akut_kalender test_rueckruf test_zeiten'
telefon_tests() {
  local f n
  for f in modules/telefon/tests/test_*.py; do
    n=$(basename "$f" .py)
    case " $TELEFON_ANLAGE " in *" $n "*) gruppe anlage && echo "$n" ;; *) gruppe telefon && echo "$n" ;; esac
  done
  return 0
}
# Wie auf dem Server: ohne Xdebug (bei GitHub mitinstalliert). Es hält die letzten Ausnahmen samt offenen Datenbankabfragen fest, Tests sehen dann einen alten Stand.
export XDEBUG_MODE=off
# Zwischendateien von Python nicht im Repository ablegen.
PYTHONPYCACHEPREFIX=$(mktemp -d); export PYTHONPYCACHEPREFIX; trap 'rm -rf -- "$PYTHONPYCACHEPREFIX"' EXIT
# Wie auf dem Server (core/lib/praxisherz/module.py): PHP rechnet in deutscher Zeit. Sonst haben Test und Seite zwischen 0 und 1 Uhr verschiedene Tage.
export PHP_INI_SCAN_DIR=":$PYTHONPYCACHEPREFIX"; echo 'date.timezone = Europe/Berlin' > "$PYTHONPYCACHEPREFIX/zeitzone.ini"

step() { printf '\n== %s\n' "$*"; }
# Prüfwerkzeuge (ruff, shellcheck): am eigenen Rechner dürfen sie fehlen. In den Läufen auf GitHub setzt der Workflow
# PRUEFWERKZEUGE=pflicht – fehlt dort eines, schlägt der Lauf fehl, statt die Prüfung still zu überspringen.
werkzeug_fehlt() {
  if [ "${PRUEFWERKZEUGE:-}" = pflicht ]; then echo "$1 fehlt, ist in diesem Lauf aber Pflicht (PRUEFWERKZEUGE=pflicht)."; exit 1; fi
  echo "$1 nicht installiert – übersprungen."
}

if gruppe kern; then
step 'Versionsangaben'
grep -Eq '^[0-9]+\.[0-9]+\.[0-9]+(-[0-9A-Za-z]+(\.[0-9A-Za-z]+)*)?$' core/VERSION || { echo 'core/VERSION ungültig'; exit 1; }
grep -Eq "^## $(cat core/VERSION)\$" docs/RELEASE.md || { echo "docs/RELEASE.md: Abschnitt für $(cat core/VERSION) fehlt"; exit 1; }
for m in modules/*/; do
  v=$(sed -nE 's/^version = "([^"]+)"$/\1/p' "$m/module.toml" | head -1)
  grep -Eq "^## ${v//./\\.}\$" "$m/RELEASE.md" || { echo "$m: RELEASE.md ohne Abschnitt für $v"; exit 1; }
done
fi

if gruppe kern; then
step 'Installations-ISO (iso/)'
for t in iso/tests/test_*.py; do python3 -B "$t"; done
bash -n iso/bauen.sh
fi

if gruppe kern; then
step 'Fertige VM (vm/)'
python3 -B vm/tests/test_vm.py
bash -n vm/bauen.sh
fi

if gruppe kern; then
step 'Python: Syntax und Stil'
python_bins=(core/bin/praxisherz-module core/bin/praxisherz-modul-pruefen core/bin/praxisherz-zertifikat core/bin/praxisherz-web core/bin/praxisherz-firewall core/bin/praxisherz-update core/bin/praxisherz-lizenz core/bin/praxisherz-verbindungen core/bin/praxisherz-ablage core/bin/praxisherz-sicherung core/bin/praxisherz-ueberblick core/bin/praxisherz-drucker core/bin/praxisherz-servername core/bin/praxisherz-neustart core/bin/praxisherz-nachrichten scripts/release-bauen scripts/release-signieren)
python3 -B -m py_compile core/lib/praxisherz/*.py "${python_bins[@]}" tests/core/*.py tests/integration/*.py
if command -v ruff >/dev/null; then
  ruff check --no-cache --select E,F,W,B --line-length 180 core tests "${python_bins[@]}"
else
  werkzeug_fehlt ruff
fi
fi

if gruppe kern; then
step 'PHP: Syntax'
for f in core/php/*.php core/php/modul/*.php core/public/*.php lizenzserver/*.php lizenzserver/src/*.php lizenzserver/public/*.php lizenzserver/download/*.php lizenzserver/tests/*.php briefkasten/src/*.php briefkasten/public/*.php briefkasten/tests/*.php core/bin/praxisherz-admin core/bin/praxisherz-tresor core/bin/praxisherz-aushang core/bin/praxisherz-patienten core/bin/praxisherz-recall tests/php/*.php \
         modules/*/src/*.php modules/*/seiten/*.php modules/*/public/*.php modules/*/tests/*.php modules/*/lib/*.php; do
  [ -f "$f" ] || continue
  php -l "$f" >/dev/null || { php -l "$f"; exit 1; }
done
# Haken und Drucker der Module: je nach Kopfzeile PHP oder Shell.
for f in modules/*/bin/* modules/*/printer/*; do
  case "$(head -c 40 "$f")" in
    '#!/usr/bin/php'*) php -l "$f" >/dev/null || { php -l "$f"; exit 1; } ;;
    '#!/bin/sh'*|'#!/usr/bin/env bash'*|'#!/bin/bash'*) sh -n "$f" ;;
  esac
done
echo 'in Ordnung'
fi

if gruppe kern; then
step 'Shell: Syntax'
bash -n tests/run-all.sh installer/install.sh tests/integration/nginx.sh tests/integration/ubuntu-26-04.sh tests/integration/pakete.sh scripts/schluessel-erzeugen
if command -v shellcheck >/dev/null; then shellcheck -S warning tests/run-all.sh installer/install.sh tests/integration/nginx.sh tests/integration/ubuntu-26-04.sh tests/integration/pakete.sh iso/bauen.sh vm/bauen.sh scripts/starter-bauen scripts/schluessel-erzeugen; else werkzeug_fehlt shellcheck; fi
fi

if gruppe kern; then
step 'Python: Prüfprogramm, Zertifikate, nginx-Vorlage (tests/core)'
python3 -B tests/gleichzeitig.py tests/core test_sicherung   # mehrere Prozesse; test_sicherung (echtes restic) je Klasse
fi

if gruppe kern; then
if command -v node >/dev/null; then
  step 'JavaScript: Syntax'
  for f in core/public/assets/core.js modules/*/public/assets/*.js briefkasten/public/*.js; do node --check "$f"; done
  echo 'in Ordnung'
fi
fi

if gruppe module; then
step 'PHP: Basis (tests/php)'
for t in tests/php/core.php tests/php/passkeys.php tests/php/web.php tests/php/cli.php tests/php/erste_einrichtung.php tests/php/firewall.php tests/php/updates.php tests/php/lizenz.php tests/php/verbindungen.php tests/php/sicherung.php tests/php/einrichtung.php tests/php/drucker.php tests/php/druckplatz.php tests/php/oidc.php tests/php/server.php tests/php/uhrzeit.php tests/php/module.php tests/php/startseite.php tests/php/konto_mail.php tests/php/starter.php tests/php/arbeitsplaetze.php tests/php/bereiche.php tests/php/zeiten.php tests/php/texte.php tests/php/aushang.php tests/php/karten.php tests/php/routen_rollen.php tests/php/fhir.php tests/php/uebergabe.php tests/php/modul_datei.php tests/php/gdt.php tests/php/rueckweg.php tests/php/patienten.php tests/php/kontakt.php tests/php/andere_person.php tests/php/recall.php tests/php/hausbesuche.php tests/php/unterwegs.php tests/php/besuchsdaten.php tests/php/ziffern.php tests/php/ziffern_seite.php tests/php/qualifikationen.php tests/php/entfernung.php tests/php/ziele.php tests/php/ki_schlange.php tests/php/uebersichten.php tests/php/patientenkarte.php tests/php/t2med_kontakt.php tests/php/heim.php tests/php/daten_pruefen.php tests/php/tempo.php tests/php/arztvertretung.php tests/php/auskunft.php tests/php/gleichzeitig_oeffnen.php tests/php/akte_probe.php tests/php/akte_lesen.php tests/php/kontaktliste.php tests/php/hilfe.php tests/php/handy.php tests/php/notruf.php; do echo "-- $t"; php "$t"; done
fi

if gruppe kern; then
step 'Lizenzserver (lizenzserver/tests)'
php lizenzserver/tests/lizenzserver.php
php lizenzserver/tests/download.php
php lizenzserver/tests/stripe.php
php lizenzserver/tests/verwaltung.php
grep -Eq "^## $(cat lizenzserver/VERSION)\$" lizenzserver/RELEASE.md || { echo 'lizenzserver/RELEASE.md: Abschnitt für die Version fehlt'; exit 1; }
fi

if gruppe kern; then
step 'Modul Kasse (modules/kasse/tests)'
for t in critical reader-cancel invoice t2med-invoice letterxpress letterdrucker auto-print settings tax goae-t2med cash transfer print-format mail-mime suite fhir-error startseite review discard goae-verzeichnis signatur-ablage rechnungsvorlagen buchhaltung hoechstwert versand karte-abgleich geldeingang rechnungsnummer ohne-akte schnellstart patient-uebersicht vertraege versand-warten drucker-platz; do
  echo "-- $t"; php "modules/kasse/tests/$t.php"
done
grep -qx "$(sed -nE 's/^version = "([^"]+)"$/\1/p' modules/kasse/module.toml | head -1)" modules/kasse/VERSION || { echo 'modules/kasse/VERSION passt nicht zu module.toml'; exit 1; }
fi

if gruppe kern; then
step 'Modul Terminzettel (modules/terminzettel/tests)'
php modules/terminzettel/tests/seite.php
(cd modules/terminzettel/tests && python3 -B -m unittest discover -s . -p 'test_*.py')
grep -qx "$(sed -nE 's/^version = "([^"]+)"$/\1/p' modules/terminzettel/module.toml | head -1)" modules/terminzettel/VERSION || { echo 'modules/terminzettel/VERSION passt nicht zu module.toml'; exit 1; }
sh -n modules/terminzettel/printer/praxisherz-terminzettel && for h in modules/terminzettel/bin/*; do sh -n "$h"; done
fi

if gruppe kern; then
step 'Modul Signatur (modules/signatur/tests)'
php modules/signatur/tests/signatur.php
php modules/signatur/tests/uebersicht.php
php modules/signatur/tests/auskunft.php
php modules/signatur/tests/vertrag.php
(cd modules/signatur/tests && python3 -B -m unittest discover -s . -p 'test_*.py')
grep -qx "$(sed -nE 's/^version = "([^"]+)"$/\1/p' modules/signatur/module.toml | head -1)" modules/signatur/VERSION || { echo 'modules/signatur/VERSION passt nicht zu module.toml'; exit 1; }
for h in modules/signatur/bin/*; do sh -n "$h"; done
fi

if gruppe telefon; then
step 'Modul Telefon (modules/telefon/tests)'
python3 -B -m py_compile modules/telefon/lib/anlage.py modules/telefon/lib/anrufername.agi modules/telefon/lib/telefon-ereignisse modules/telefon/lib/kfx/fax-dienst modules/telefon/lib/kfx/fax-empfangen \
  modules/telefon/lib/kfx/faxdienst.py modules/telefon/lib/zeiten-abgleich modules/telefon/tests/test_pc_telefon.py \
  modules/telefon/lib/kzf_einfach.py modules/telefon/lib/kzf_akut.py modules/telefon/lib/kzf_live.py modules/telefon/lib/kzf_rueckruf.py modules/telefon/lib/rueckruf.agi modules/telefon/lib/einfach-erzeugen modules/telefon/lib/kzf-bin/kienzlefon-agi
if command -v ruff >/dev/null; then ruff check --no-cache --select E,F,W,B --line-length 180 modules/telefon/lib/anlage.py modules/telefon/lib/zeiten-abgleich modules/telefon/lib/kzf_einfach.py modules/telefon/lib/kzf_akut.py modules/telefon/lib/kzf_live.py modules/telefon/lib/kzf_rueckruf.py modules/telefon/lib/rueckruf.agi modules/telefon/lib/einfach-erzeugen modules/telefon/lib/ansagen-auftrag modules/telefon/lib/kzf-bin/kienzlefon-agi modules/telefon/lib/kzf_anpassung.py modules/telefon/lib/kzf-bin/kienzlefon-worker modules/telefon/lib/anrufername.agi modules/telefon/lib/telefon-ereignisse modules/telefon/tests; fi
php modules/telefon/tests/telefon.php
php modules/telefon/tests/agent-telefon.php
php modules/telefon/tests/seiten.php
php modules/telefon/tests/patient_tab.php
php modules/telefon/tests/t2med.php
php modules/telefon/tests/telefonbuch.php
php modules/telefon/tests/antworten.php
php modules/telefon/tests/ki.php
php modules/telefon/tests/live.php
php modules/telefon/tests/wiedervorlage.php
php modules/telefon/tests/kontaktliste.php
php modules/telefon/tests/sofort.php
php modules/telefon/tests/kurzbogen.php
php modules/telefon/tests/kalendertermin.php
php modules/telefon/tests/kalenderlink.php
php modules/telefon/tests/uebersicht.php
php modules/telefon/tests/anliegen.php
php modules/telefon/tests/anrufer.php
php modules/telefon/tests/auskunft.php
php modules/telefon/tests/patientenaufruf.php
php modules/telefon/tests/band.php
php modules/telefon/tests/pc-telefon.php
php modules/telefon/tests/akut.php
grep -qx "$(sed -nE 's/^version = "([^"]+)"$/\1/p' modules/telefon/module.toml | head -1)" modules/telefon/VERSION || { echo 'modules/telefon/VERSION passt nicht zu module.toml'; exit 1; }
for h in modules/telefon/bin/*; do sh -n "$h"; done
# Kienzlefon 2.7 (unverändert übernommen): eigene Tests, ohne die nicht übernommenen Bash-Installer (HERKUNFT.md).
if python3 -c 'import pytest, cryptography' 2>/dev/null; then
  (cd modules/telefon/kienzlefon && python3 -B -m pytest -q -p no:cacheprovider tests \
    -k 'not installer and not test_web_bind_address_without_wireguard and not test_passwordless_practice_reconfiguration and not test_numbered_voices_preserve_or_change_existing_selection and not test_saved_key_survives_interruption_and_can_be_replaced')
else
  echo 'pytest oder cryptography fehlt – Tests von Kienzlefon übersprungen.'
fi
fi

if gruppe telefon anlage; then
step 'Modul Telefon: Anlage und Dienste (modules/telefon/tests)'
# Enthält durchgehende Tests mit echtem Asterisk; ohne Asterisk werden sie übersprungen. Neue Dateien laufen von selbst in der Gruppe „telefon“ mit.
mapfile -t telefon_dateien < <(telefon_tests)
(cd modules/telefon/tests && python3 -B -m unittest "${telefon_dateien[@]}")
fi

if gruppe module; then
step 'Modul Qualitätsmanagement (modules/qm/tests)'
php modules/qm/tests/qm.php
php modules/qm/tests/seiten.php
php modules/qm/tests/kuehlschrank.php
php modules/qm/tests/kuehlschrank_seiten.php
php modules/qm/tests/fehlerbuch.php
php modules/qm/tests/fehlerbuch_seiten.php
php modules/qm/tests/besprechung.php
php modules/qm/tests/besprechung_seiten.php
grep -qx "$(sed -nE 's/^version = "([^"]+)"$/\1/p' modules/qm/module.toml | head -1)" modules/qm/VERSION || { echo 'modules/qm/VERSION passt nicht zu module.toml'; exit 1; }
for h in modules/qm/bin/*; do sh -n "$h"; done
fi

if gruppe module; then
step 'Briefkasten (briefkasten/tests)'
php briefkasten/tests/briefkasten.php
python3 scripts/briefkasten-soll.py --pruefen   # Soll-Prüfsummen der Echtheitsprüfung (Fragebogen) passen zu briefkasten/public
grep -Eq "^## $(cat briefkasten/VERSION)\$" briefkasten/RELEASE.md || { echo 'briefkasten/RELEASE.md: Abschnitt für die Version fehlt'; exit 1; }
fi

if gruppe kern; then
step 'Modul Fragebogen (modules/fragebogen/tests)'
if command -v node >/dev/null; then php modules/fragebogen/tests/fragebogen.php; else echo 'node fehlt – Test mit Verschlüsselung im Browser übersprungen.'; fi
php modules/fragebogen/tests/seiten.php
php modules/fragebogen/tests/scores.php
php modules/fragebogen/tests/geri.php
php modules/fragebogen/tests/ki.php
php modules/fragebogen/tests/uebersicht.php
php modules/fragebogen/tests/datenschutz.php
php modules/fragebogen/tests/andere_person.php
php modules/fragebogen/tests/abrechnung.php
php modules/fragebogen/tests/vertrag.php
php modules/fragebogen/tests/warnzeichen.php
if command -v node >/dev/null; then php modules/fragebogen/tests/kurzbogen.php; fi
python3 -B -m unittest -q modules/fragebogen/tests/test_mlkem.py
if command -v node >/dev/null; then PRAXISHERZ_MLKEM_REIN=1 php modules/fragebogen/tests/fragebogen.php; fi
grep -qx "$(sed -nE 's/^version = "([^"]+)"$/\1/p' modules/fragebogen/module.toml | head -1)" modules/fragebogen/VERSION || { echo 'modules/fragebogen/VERSION passt nicht zu module.toml'; exit 1; }
for h in modules/fragebogen/bin/*; do sh -n "$h"; done
fi

if gruppe module; then
step 'Modul Personal (modules/personal/tests)'
php modules/personal/tests/personal.php
php modules/personal/tests/qualifikationen.php
php modules/personal/tests/zeiten.php
php modules/personal/tests/stempelluecken.php
php modules/personal/tests/urlaub.php
php modules/personal/tests/dienst.php
php modules/personal/tests/einspringen.php
php modules/personal/tests/besetzung.php
php modules/personal/tests/lehrpraxis.php
php modules/personal/tests/lehrfrist.php
php modules/personal/tests/bewerbungen.php
php modules/personal/tests/abschluss.php
php modules/personal/tests/verbandbuch.php
php modules/personal/tests/seiten.php
php modules/personal/tests/verbandbuch-seiten.php
grep -qx "$(sed -nE 's/^version = "([^"]+)"$/\1/p' modules/personal/module.toml | head -1)" modules/personal/VERSION || { echo 'modules/personal/VERSION passt nicht zu module.toml'; exit 1; }
for h in modules/personal/bin/*; do sh -n "$h"; done
fi

if gruppe module; then
step 'Modul Tasks (modules/tasks/tests)'
php modules/tasks/tests/tasks.php
php modules/tasks/tests/bestellung.php
php modules/tasks/tests/vorrat.php
php modules/tasks/tests/scan.php
php modules/tasks/tests/ablauf.php
php modules/tasks/tests/einteilung.php
php modules/tasks/tests/praxistage.php
php modules/tasks/tests/auftraege.php
php modules/tasks/tests/seiten.php
grep -qx "$(sed -nE 's/^version = "([^"]+)"$/\1/p' modules/tasks/module.toml | head -1)" modules/tasks/VERSION || { echo 'modules/tasks/VERSION passt nicht zu module.toml'; exit 1; }
for h in modules/tasks/bin/*; do sh -n "$h"; done
fi

if gruppe module; then
step 'Modul Auswertung (modules/auswertung/tests)'
php modules/auswertung/tests/lesen.php
php modules/auswertung/tests/rechnen.php
php modules/auswertung/tests/regeln.php
php modules/auswertung/tests/seiten.php
grep -qx "$(sed -nE 's/^version = "([^"]+)"$/\1/p' modules/auswertung/module.toml | head -1)" modules/auswertung/VERSION || { echo 'modules/auswertung/VERSION passt nicht zu module.toml'; exit 1; }
for h in modules/auswertung/bin/*; do sh -n "$h"; done
fi

if gruppe module; then
step 'Modul Kalender (modules/kalender/tests)'
php modules/kalender/tests/termine.php
php modules/kalender/tests/zeitplan.php
php modules/kalender/tests/zeitplan_online.php
php modules/kalender/tests/zufall.php
php modules/kalender/tests/besetzung.php
php modules/kalender/tests/obergrenze.php
php modules/kalender/tests/ressourcen.php
php modules/kalender/tests/abgeben.php
php modules/kalender/tests/gleichzeitig.php
php modules/kalender/tests/sms.php
php modules/kalender/tests/seiten.php
php modules/kalender/tests/terminlink_seiten.php
php modules/kalender/tests/zeiten_seiten.php
php modules/kalender/tests/wunsch.php
php modules/kalender/tests/anliegen.php
php modules/kalender/tests/online.php
php modules/kalender/tests/online_gleich.php
php modules/kalender/tests/onlinearten.php
php modules/kalender/tests/terminlink.php
php modules/kalender/tests/alltag.php
php modules/kalender/tests/absagelink.php
php modules/kalender/tests/verschieben.php
php modules/kalender/tests/zusammenspiel.php
php modules/kalender/tests/ausfall.php
php modules/kalender/tests/ausfall_last.php
php modules/kalender/tests/ausfall_zusammen.php
php modules/kalender/tests/absage_terminlink.php
php modules/kalender/tests/telefonliste.php
php modules/kalender/tests/erinnerung.php
php modules/kalender/tests/erinnerung_stau.php
php modules/kalender/tests/zaehler.php
php modules/kalender/tests/verzug.php
php modules/kalender/tests/umstellung.php
php modules/kalender/tests/aufbau.php
php modules/kalender/tests/haken.php
php modules/kalender/tests/haken_buchung.php
php modules/kalender/tests/anruf.php
php modules/kalender/tests/mehrere.php
php modules/kalender/tests/buchung_seiten.php
php modules/kalender/tests/woerter.php
php modules/kalender/tests/menue.php
php modules/kalender/tests/menue_gleich.php
php modules/kalender/tests/menue_seiten.php
grep -qx "$(sed -nE 's/^version = "([^"]+)"$/\1/p' modules/kalender/module.toml | head -1)" modules/kalender/VERSION || { echo 'modules/kalender/VERSION passt nicht zu module.toml'; exit 1; }
for h in modules/kalender/bin/*; do sh -n "$h"; done
fi

if gruppe module; then
step 'Modul Homepage (modules/homepage/tests)'
php modules/homepage/tests/homepage.php
php modules/homepage/tests/seiten.php
php modules/homepage/tests/oeffnung.php
# Online-Anfrage: die Verschlüsselung im Browser wird mit anfrage.js unter Node geprüft (auf dem Ubuntu-26.04-Rechner der Prüfung fehlt Node).
if command -v node >/dev/null; then php modules/homepage/tests/anfrage.php; node --check modules/homepage/wordpress/praxisherz-hinweise/anfrage.js; else echo 'node fehlt – Test der Online-Anfrage übersprungen.'; fi
php modules/homepage/tests/aktualisierung.php
# Akuttermine: gleichzeitige Buchungen gegen eine echte MariaDB (eigener Ordner, nur Socket); ohne MariaDB überspringt sich dieser Teil selbst.
php modules/homepage/tests/termin-plugin.php
php modules/homepage/tests/termin-arten.php
php modules/homepage/tests/termin.php
sh -n modules/homepage/tests/mariadb.sh
if command -v node >/dev/null; then node modules/homepage/tests/termin.test.js; node modules/homepage/tests/termin-arten.test.js; fi
if command -v node >/dev/null; then PRAXISHERZ_MLKEM_REIN=1 php modules/homepage/tests/anfrage.php; fi
if command -v node >/dev/null; then php modules/homepage/tests/bewerbung.php; php modules/homepage/tests/texte.php; php modules/homepage/tests/urlaub.php; else echo 'node fehlt – Test der Bewerbungen übersprungen.'; fi
php -l modules/homepage/wordpress/praxisherz-hinweise/praxisherz-hinweise.php >/dev/null
grep -qx "$(sed -nE 's/^version = "([^"]+)"$/\1/p' modules/homepage/module.toml | head -1)" modules/homepage/VERSION || { echo 'modules/homepage/VERSION passt nicht zu module.toml'; exit 1; }
for h in modules/homepage/bin/*; do sh -n "$h"; done
fi

if gruppe module; then
step 'Modul Dokumente (modules/dokumente/tests)'
# Aufbereitung mit echtem gs, qpdf, pdftotext und tesseract (fehlt eines, überspringt sich der Test selbst)
php modules/dokumente/tests/dokumente.php
php modules/dokumente/tests/seiten.php
php modules/dokumente/tests/rueck.php
php modules/dokumente/tests/migration.php
php modules/dokumente/tests/erinnern.php
php modules/dokumente/tests/liste.php
php modules/dokumente/tests/frist.php
php modules/dokumente/tests/mitteilen.php
php modules/dokumente/tests/fax.php
php modules/dokumente/tests/antwort.php
php modules/dokumente/tests/mailarchiv.php
php modules/dokumente/tests/kischlange.php
php modules/dokumente/tests/patientenpost.php
php modules/dokumente/tests/post.php
php modules/dokumente/tests/spamordner.php
php modules/dokumente/tests/uebersicht.php
php modules/dokumente/tests/absender.php
python3 -B -W ignore::ResourceWarning modules/dokumente/tests/test_postabruf.py
for f in modules/dokumente/src/*.php modules/dokumente/lib/*.php modules/dokumente/public/index.php; do php -l "$f" >/dev/null; done
if command -v node >/dev/null; then for f in dokumente antwort; do node --check modules/dokumente/public/assets/$f.js; done; fi
grep -qx "$(sed -nE 's/^version = "([^"]+)"$/\1/p' modules/dokumente/module.toml | head -1)" modules/dokumente/VERSION || { echo 'modules/dokumente/VERSION passt nicht zu module.toml'; exit 1; }
for h in modules/dokumente/bin/* modules/dokumente/printer/*; do sh -n "$h"; done
fi

if gruppe module; then
step 'Modul Sono (modules/sono/tests)'
php modules/sono/tests/sono.php
php modules/sono/tests/tirads.php
php modules/sono/tests/seiten.php
php modules/sono/tests/uebersicht.php
php modules/sono/tests/recall.php
# Empfangsdienst: braucht pydicom, numpy und Pillow; der Test über das Netz zusätzlich DCMTK (sonst übersprungen)
python3 -B -W ignore::ResourceWarning -m unittest discover -s modules/sono/tests -p 'test_*.py'
if command -v ruff >/dev/null; then ruff check --no-cache --select E,F,W,B --line-length 180 modules/sono/lib modules/sono/tests; fi
if command -v node >/dev/null; then node --check modules/sono/public/assets/sono.js; fi
grep -qx "$(sed -nE 's/^version = "([^"]+)"$/\1/p' modules/sono/module.toml | head -1)" modules/sono/VERSION || { echo 'modules/sono/VERSION passt nicht zu module.toml'; exit 1; }
for h in modules/sono/bin/*; do sh -n "$h"; done
fi

if gruppe kern; then
step 'Arbeitsplatz-Starter (core/client/starter)'
if command -v go >/dev/null; then (cd core/client/starter && go vet ./... && go test ./...); else echo 'go nicht installiert – Starter-Tests übersprungen.'; fi
for h in core/client/install-linux.sh core/client/install-macos.command; do bash -n "$h"; done
fi

if gruppe browser1; then
step 'Browser: Kassieren, Anliegen erledigen, Fragebogen schicken'
# Echter Browser (Chromium über Playwright für Python) gegen die Vorschau mit erfundenen Daten; ohne Playwright oder Browser übersprungen.
if python3 -c 'import playwright' 2>/dev/null; then python3 -B -m unittest tests/browser/test_ablaeufe.py tests/browser/test_ziehen.py tests/browser/test_dienstplan.py; else echo 'Playwright nicht installiert – Browser-Tests übersprungen.'; fi
python3 -B -m unittest tests/browser/test_patientenkarte.py
python3 -B -m unittest tests/browser/test_t2med_kontakt.py
python3 -B -m unittest tests/browser/test_geschlecht.py
fi

if gruppe browser2; then
step 'Browser: Patientenübersicht, Fragebogen, Texte, Stellen'
python3 -B -m unittest tests/browser/test_patient_uebersicht.py
python3 -B -m unittest tests/browser/test_recall_karte.py
python3 -B -m unittest tests/browser/test_hausbesuche.py
python3 -B -m unittest tests/browser/test_entfernung.py
python3 -B -m unittest tests/browser/test_unterwegs.py
python3 -B -m unittest tests/browser/test_akte_karte.py
python3 -B -m unittest tests/browser/test_kontaktliste.py
python3 -B -m unittest tests/browser/test_liste_dokumente.py
python3 -B -m unittest tests/browser/test_liste_telefon.py
python3 -B -m unittest tests/browser/test_t2med_uebersicht.py
python3 -B -m unittest tests/browser/test_kasse_rueck.py
python3 -B -m unittest tests/browser/test_kasse_vertraege.py
python3 -B -m unittest tests/browser/test_vertraege_editor.py
python3 -B -m unittest tests/browser/test_auswertung.py
python3 -B -m unittest tests/browser/test_fragebogen_karten.py
python3 -B -m unittest tests/browser/test_abschnittseite.py
python3 -B -m unittest tests/browser/test_heim.py
python3 -B -m unittest tests/browser/test_auskunft.py
python3 -B -m unittest tests/browser/test_fragebogen_bekannt.py
python3 -B -m unittest tests/browser/test_kontaktseite.py
python3 -B -m unittest tests/browser/test_fragebogen_zeichnung.py
python3 -B -m unittest tests/browser/test_texte_seite.py
python3 -B -m unittest tests/browser/test_aushang.py
python3 -B -m unittest tests/browser/test_stellen_homepage.py
python3 -B -m unittest tests/browser/test_homepage_urlaub.py
python3 -B -m unittest tests/browser/test_termin_homepage.py
python3 -B -m unittest tests/browser/test_termin_link.py
python3 -B -m unittest tests/browser/test_termin_arten.py
python3 -B -m unittest tests/browser/test_termin_ablauf.py
python3 -B -m unittest tests/browser/test_stellen_personal.py
python3 -B -m unittest tests/browser/test_verbandbuch.py
fi

if gruppe browser1; then
step 'Browser: Fragebogen (Editor, Links, Wege), Sono, Befundseite, Daten prüfen'
python3 -B -m unittest tests/browser/test_fragebogen_editor.py
python3 -B -m unittest tests/browser/test_fragebogen_links.py
python3 -B -m unittest tests/browser/test_fragebogen_wege.py
python3 -B -m unittest tests/browser/test_geri.py
python3 -B -m unittest tests/browser/test_kurzbogen.py
python3 -B -m unittest tests/browser/test_sono.py
python3 -B -m unittest tests/browser/test_signatur_vorgaenge.py
python3 -B -m unittest tests/browser/test_daten_pruefen.py
python3 -B -m unittest tests/browser/test_kalender.py
python3 -B -m unittest tests/browser/test_patientenkopf_lage.py
python3 -B -m unittest tests/browser/test_kalender_online.py
python3 -B -m unittest tests/browser/test_kalender_links.py
python3 -B -m unittest tests/browser/test_kalender_alltag.py
python3 -B -m unittest tests/browser/test_kalender_zeiten.py
python3 -B -m unittest tests/browser/test_kalender_buchung.py
python3 -B -m unittest tests/browser/test_ausfall.py
python3 -B -m unittest tests/browser/test_termin_anliegen.py
python3 -B -m unittest tests/browser/test_terminlink_anliegen.py
python3 -B -m unittest tests/browser/test_kuehlschrank.py
python3 -B -m unittest tests/browser/test_fehlerbuch.py
python3 -B -m unittest tests/browser/test_besprechung.py
fi

if gruppe browser2; then
step 'Browser: Eingaben bleiben nach einer Fehlermeldung'
python3 -B -m unittest tests/browser/test_eingaben.py
python3 -B -m unittest tests/browser/test_pflicht.py
python3 -B -m unittest tests/browser/test_stelle.py
python3 -B -m unittest tests/browser/test_leiste.py
python3 -B -m unittest tests/browser/test_hilfe.py
python3 -B -m unittest tests/browser/test_tasten.py
python3 -B -m unittest tests/browser/test_wege.py
(cd tests/browser && python3 -B -m unittest test_heute)   # übernimmt playwright_da aus test_tasten
fi

if gruppe kern; then
step 'module.toml: alle Module im Repository'
core/bin/praxisherz-modul-pruefen --alle modules
fi

if [ "$GEWAEHLT" = " $GRUPPEN " ]; then printf '\nAlle Tests grün.\n'; else printf '\nGrün:%s\n' "$GEWAEHLT"; fi
