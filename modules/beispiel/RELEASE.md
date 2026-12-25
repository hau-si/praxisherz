# Beispielmodul – Release-Notizen

## 0.2.1-beta.4

- Vorlage für einen sparsamen Hintergrunddienst (`systemd/praxisherz-beispiel-worker.service`).

## 0.2.1-beta.3

- **Interne Namen umgezogen (Basis 0.22.0-beta.289):** Systembenutzer heißt jetzt `ph-beispiel` (vorher `ks-beispiel`), Datenordner `/var/lib/praxisherz/beispiel`, Dienste `praxisherz-beispiel-…`, Programm unter `/opt/praxisherz/beispiel`, Kopfzeilen und Umgebungswerte der Basis `X-Praxisherz-…`/`PRAXISHERZ_…`, Modulhilfe `PraxisherzModul` (core_api 8). Bestehende Installationen zieht der Installer der Basis um (`sudo bash installer/install.sh`); Daten und Einstellungen bleiben. Nur mit Tests geprüft, nicht auf der VM.

## 0.2.1-beta.2

- Datei `VERSION` ergänzt (wie in allen anderen Modulen; gleich mit `module.toml`). Mit Tests geprüft.

## 0.2.1-beta.1

- PPD des Beispiel-Druckers: Hersteller und Modellname „Praxisherz“ statt „Kienzle-Suite“. Mit Tests geprüft, nicht auf der VM.

## 0.2.0

- Zweiter virtueller Drucker „Beispiel-PDF“ als IPP-Everywhere-Drucker (`command`, Basis 0.10.0).

## 0.1.3

- `[backup] settings`: `einstellungen.json` kommt in den verschlüsselten Export der Einstellungen (Basis 0.6.1).

## 0.1.2

- Socket im eigenen Ordner: `upstream = "unix:/run/kienzle/beispiel/web.sock"` (Format der Basis 0.2.0).

## 0.1.1

- Zeigt das neue Feld `[[connections]]` (T2med als Pflicht, E-Mail optional).

## 0.1.0

- Erste Fassung: zeigt alle Felder von `module.toml` (Format der Basis 0.1.0, `core_api` 1) und dient den Tests der Basis.
  Kein echtes Modul, wird nie auf einem Praxisserver installiert.
