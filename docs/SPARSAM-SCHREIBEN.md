# Sparsam schreiben

Gilt für jede Änderung und jedes neue Modul. Der Server läuft oft als VM, deren Datenträger jeden einmal beschriebenen Block behält: Wer im Leerlauf
schreibt, füllt ihn und nutzt ihn ab. Ziel: Tut niemand etwas, gehen **weniger als 1 MB je Minute** auf die Platte.

**Ausnahme:** Patientendaten, Zahlungen und Unterschriften werden immer sofort und sicher gespeichert (`synchronous=FULL` bleibt). Gespart wird nur an dem,
was sich nicht geändert hat oder nach einem Neustart fehlen darf – nie an Nachvollziehbarkeit, und nie wird etwas still verworfen.

| Statt | so |
|---|---|
| Statusdatei bei jedem Lauf neu schreiben | nur, wenn sich etwas geändert hat: `dateien.unveraendert()` (Python), Vergleich mit dem Vorhandenen (PHP) |
| `UPDATE … SET wert = ?` mit demselben Wert | `ON CONFLICT … DO UPDATE SET wert = excluded.wert WHERE wert IS NOT excluded.wert` |
| Lebenszeichen („zuletzt gesehen“) und Zwischenspeicher in Datenbank oder Datenordner | Arbeitsspeicher (`/run`): Basis `Fluechtig`, Module `PraxisherzModul::fluechtig($datenordner)` |
| Beim Ansehen, in `/hinweise` oder in einer Hintergrundabfrage aufräumen und speichern | Abfragen schreiben nichts; aufgeräumt wird im Zeitgeber oder bei der Änderung |
| zehn einzelne `INSERT` | eine Transaktion |
| Zeitgeber jede Minute „zur Sicherheit“ | Pfad-Einheit (`.path`) oder seltener. Öfter als stündlich nur mit `# Takt: <warum>` im Zeitgeber und einer Bedingung am Dienst: `ConditionPathExists=` auf eine Marke oder `ConditionPathExistsGlob=` auf wartende Aufträge (Muster auch in der Mitte des Pfads, `…/*/auftrag.json`; das gilt nur für Bedingungen, eine `.path`-Einheit bemerkt solche Dateien nicht). Sie muss alles abdecken, was der Dienst als Arbeit ansieht, auch Aufräumen und Fehlerstand. Geht das nicht, `# Ohne Bedingung: <warum>` |
| Eine Zeile je Lauf im Journal | nur Warnungen und Fehler, `LogLevelMax=notice` am Dienst; Ausführliches nur, solange das ausführliche Protokoll an ist (`/run/praxisherz/protokoll/stand.json`) |
| `PrivateTmp=yes` an einem Dienst, der jede Minute läuft | `TemporaryFileSystem=/tmp:mode=1777,size=128M /var/tmp:mode=1777,size=128M` |
| Listen, Protokolle und Ordner, die immer weiter wachsen | Höchstzahl und Löschfrist gleich mit einbauen |
| Dieselbe Datei an zwei Orten | einmal ablegen, sonst darauf verweisen. Verwiesenes nie an Ort und Stelle ändern, sondern ersetzen |
| Derselbe Text in zwei Spalten | einmal ablegen und die Stelle nennen (Vorbild: `Mailarchiv::mail`, Modul Dokumente) |
| Lange Kennung als Textschlüssel (`TEXT PRIMARY KEY`) in einer Tabelle mit kurzen Zeilen | `WITHOUT ROWID`, sonst steht der Schlüssel doppelt in der Datei |
| Zwischendateien liegen lassen | im selben Lauf löschen (`finally`). Was trotzdem übrig bleiben kann, heißt `/tmp/praxisherz-<zweck>-<8 Zeichen>` (wie von `tempfile.mkdtemp`) oder steht in `core/lib/praxisherz/aufraeumen.py` (`PUNKTE`) |

Vorlage für einen Dienst: `modules/beispiel/systemd/`. Wie die Basis das umsetzt (Datenbanken offen halten, Journal begrenzen, Aufräumen):
`docs/ARCHITEKTUR.md`, „Schreiben und Speicherplatz“.

## Automatisch geprüft

`bash tests/run-all.sh --nur test_sparsam` findet neue Module und Dienste von selbst:

- **Dienste und Zeitgeber:** Journalstufe, Takt mit Begründung, Bedingung.
- **Leerlauf je Modul mit Webseite:** Startseite, `/hinweise` und die eigenen Hintergrundabfragen werden wiederholt, ohne dass etwas geschieht. Danach darf keine
  Datei angefasst und in keiner Datenbank geschrieben sein (`PRAGMA data_version`). Dazu braucht das Modul Beispieldaten in `scripts/modul-vorschau`; eine neue
  Abfrage mit `X-Praxisherz-Hintergrund` kommt in `ABFRAGEN` in `tests/core/test_sparsam.py`.

Nicht erfasst: was die Hintergrunddienste selbst schreiben. Nach einem neuen Dienst deshalb auf dem Server messen.

## Auf dem Server messen

Eine Minute lang, während niemand arbeitet: zuerst die Menge aller Datenträger, dann die Dateien, die in dieser Minute geändert wurden.

```bash
w() { awk '$3 ~ /^(sd[a-z]+|vd[a-z]+|nvme[0-9]+n[0-9]+)$/ {s += $10} END {printf "%.0f\n", s / 2}' /proc/diskstats; }; a=$(w); sleep 60; echo "$(( $(w) - a )) KB in 60 Sekunden"
sudo find /var/lib/praxisherz /var/spool/praxisherz /var/log -xdev -type f -newermt '-60 seconds'
```
