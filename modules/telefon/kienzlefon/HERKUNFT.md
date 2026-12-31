# Kienzlefon im Modul Telefon

Übernahme (Code unverändert) von [thomaskien/kienzlefon](https://github.com/thomaskien/kienzlefon) 2.7 (Commit `af33f2f`, 26.11.2026),
Urheber Thomas Kienzle, MIT-Lizenz (`LICENSE`, `THIRD_PARTY_NOTICES.md`). Seit dem 08.12.2026 wird nichts mehr aus seinem Repository nachgezogen; die Hinweise zu Urheber und Lizenz bleiben.

**Übernommen:** Python-Paket `kienzlefon/`, Tests, README und Änderungsliste, Konfigurationsvorlage, Skripte für Kokoro und Google-TTS,
die alte Weboberfläche `webinterface/` (nur als Vorlage für die Seiten des Moduls).

**Nicht übernommen:** die Bash-Installer (Einrichtung übernimmt das Modul), die Demo-Webseite und die SMS-Teile der
Praxis-App (SMS kommt aus der Basis), die Wartemusik als WAV (die MP3 von Johannes Plachetka liegt unter `../medien/`, MIT).
Die Tests, die diese Installer aufrufen, lässt `tests/run-all.sh` aus.

**Weggelassen seit dem 28.12.2026:** der ganze Ordner `docs/` (Anleitungen, Schnittstellenbeschreibungen, Beispieldateien, Prüfberichte, Übergabe- und
Planungspapiere zu anderen Projekten). Weder der Code noch die Tests lesen ihn. Verweise auf `docs/…` in `README.md`, `CHANGELOG.md`, `webinterface/README.md` und den
Vorlagen unter `config/` führen deshalb ins Leere; die Dateien stehen im ursprünglichen Repository.

**Weggelassen seit dem 31.12.2026:** die Paketliste `scripts/kokoro/requirements-cpu.lock.txt`. Benutzt wird nur die Liste des Moduls mit den
Sicherheitsupdates, `../lib/kokoro/requirements-cpu.lock.txt`; `lib/kokoro-einrichten` legt sie dem unveränderten `scripts/kokoro/install.py` hin.

**Einbau ohne Änderung am Code:** Kienzlefon setzt wie bisher auf die Kienzlefax-Dateien der Anlage auf
(`extensions-kfx-telefonie.conf`, `queues-kfx.conf`, Kontexte `kfx-*`). Das Modul erzeugt diese im Kienzlefax-Format und
ersetzt in den von Kienzlefon geschriebenen Asterisk-Dateien die festen Pfade (`/etc/asterisk`, `/etc/kienzlefon`,
`/opt/kienzlefon/venv/bin`) durch die Ordner des Moduls. Programmaufrufe aus dem Dialplan gehen an kleine Startskripte des
Moduls, die `kienzlefon` aus diesem Ordner laden.

**Sprachausgabe (Entscheidung 26.11.2026):** Piper (Standard, lokal); Google (nur feste Praxistexte) und Kokoro wahlweise zuschaltbar.
Python-Pakete aus PyPI mit festen Versionen in einer eigenen Umgebung des Moduls.
