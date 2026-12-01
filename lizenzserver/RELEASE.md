# Lizenzserver – Release-Notizen

## 0.1.0-beta.11

- **Download-Seite mit eigenem Zielordner `lizenzserver/download`** (Meldung des Nutzers: `download.praxisherz.de` zeigte die Verwaltung, weil der Webspace den
  Namen der Subdomain nicht an das Programm weitergibt). Die Subdomain zeigt jetzt auf `…/lizenzserver/download`; dort liegt nur eine kleine Startdatei, die das
  gemeinsame Programm in die Download-Seite schickt – mit denselben Einstellungen (`daten`) und demselben GitHub-Zugang. In diesem Ordner gibt es keine Verwaltung
  und keine Schnittstelle für Praxisserver. `/download` auf dem Lizenzserver bleibt.
- Mit Tests geprüft (eigener PHP-Server auf dem neuen Ordner, beliebiger Name); nicht auf dem echten Webspace.

## 0.1.0-beta.10

- Download-Seite: Hinweis beim ersten Start der fertigen VM, dass ohne signierte Endversion nach einer Warnung und Bestätigung die neueste Vorabversion installiert wird. Mit Tests geprüft, nicht auf dem echten Webspace.

## 0.1.0-beta.9

- **Download-Seite mit beiden Wegen** (Wunsch des Nutzers): oben die **fertige VM** (empfohlen; `praxisherz-vm.ova` für VMware, VirtualBox, Proxmox ab 8.2 und
  `praxisherz-vm-hyperv.zip` für Hyper-V), darunter die **Start-ISO**. Je Programm die Schritte zum Importieren, die ISO-Anleitung eingeklappt; Prüfsummen zum Aufklappen.
- `Quelle::downloads|downloadDatei` (ersetzt `startIso|startIsoDatei`): Dateien aus den Releases „vm-abbild“ und „start-iso“ (nur aus `main` gebaut), bis 2 GB je Datei.
- Mit Tests geprüft; nicht auf dem echten Webspace und nicht mit den echten Dateien von GitHub.

## 0.1.0-beta.8

- **Download-Seite für die Start-ISO** (Wunsch des Nutzers, Entwurf C): auf der Subdomain `download.praxisherz.de` (Zielordner wie der Lizenzserver: `public`) bzw. unter `/download`.
  Links die Start-ISO mit Stand, Größe, Prüfsumme (SHA-256) und den Voraussetzungen (mindestens 2 Kerne, 4 GB, 50 GB; empfohlen 4 Kerne, 8 GB, 200 GB; zum Installieren 8 GB),
  rechts die Anleitung je VM-Programm (Proxmox, Hyper-V, VMware, VirtualBox) als Reiter ohne JavaScript und die Schritte nach dem Start. Auch am Handy lesbar.
- Die ISO kommt aus dem GitHub-Release „start-iso“ des privaten Repositorys über den GitHub-Zugang des Lizenzservers (`Quelle::startIso|startIsoDatei`), einmal geladen und
  im Zwischenspeicher gehalten; eine neu gebaute ISO (neue Kennung bei GitHub) ersetzt die alte. Kein Lizenzschlüssel nötig; höchstens 10 Downloads je Adresse und Stunde.
  Die Start-ISO erscheint nicht in der Release-Liste für die Praxisserver.
- Mit Tests geprüft (eingebauter PHP-Server, Subdomain und `/download`, Bremse); **nicht auf dem echten Webspace und nicht mit der echten ISO von GitHub**.

## 0.1.0-beta.7

- Die Verwaltung zeigt unten die laufende Fassung („Lizenzserver 0.1.0-beta.7“). So lässt sich nach dem Hochladen prüfen, ob der Webspace die neuen Dateien wirklich verwendet. Mit Tests geprüft, nicht auf dem echten Webspace.

## 0.1.0-beta.6

- **Bezahlung in der Verwaltung umschalten** (Wunsch des Nutzers): Bereich „Bezahlung (Abonnement)“ mit Auswahl aus/Testmodus. Umschalten verlangt das Verwaltungspasswort
  erneut, weil der Testmodus jeder Praxis kostenlose Verlängerungen erlaubt; solange er an ist, steht ein roter Hinweis da. Der Umweg über `einrichtung.txt` und `/einrichten`
  ist dafür nicht mehr nötig. Mit Tests geprüft, nicht auf dem echten Webspace.
- Fehler behoben: Erneutes Einrichten mit leerem Feld „Repository“ übernahm die bisherige Quelle nicht sauber; jetzt bleibt sie unverändert.

## 0.1.0-beta.5

- **Abonnement (ohne echten Zahlungsdienst):** `src/Abos.php` hält je Lizenz Stellen, Zahlweise, Stand, bezahlten Zeitraum und einen Empfehlungscode; eine gemeldete Zahlung
  verlängert die Lizenz bis zum bezahlten Ende plus 5 Tage (ein Testschlüssel wird dabei zum Vollschlüssel). Stellen ändern, Pausieren (die Lizenz meldet dann „pausiert“),
  Fortsetzen, Kündigung. Praxis wirbt Praxis: nach drei bezahlten Monaten der geworbenen Praxis bekommen beide einen Gratismonat gutgeschrieben, je geworbener Praxis einmal.
- Anfragen der Praxisserver: `POST /v1/abo/start|aendern|pause|portal` (auch mit abgelaufener oder pausierter Lizenz). Die signierte Antwort der Lizenzprüfung enthält die Abo-Auskunft.
- **Testmodus der Bezahlung** (`/einrichten` → „Bezahlung“): nachgestellte Bezahlseite `/zahlung/test`, bucht kein Geld; jeder Klick auf „Zahlung bestätigen“ zählt als bezahlte Rechnung.
  Ein echter Zahlungsdienst ist noch nicht angebunden (`src/Zahlung.php` ist die Schnittstelle dafür). Die Verwaltung zeigt je Schlüssel den Abo-Stand.
- Mit Tests geprüft, nicht auf dem echten Webspace.

## 0.1.0-beta.4

- **Vorbereitung des Abonnements:** Preisberechnung `src/Preis.php` (39,00 € im Monat mit der ersten Arztstelle, jede weitere Stelle 19,00 € anteilig, Weiterbildung
  kostenlos, Jahresabo 15 % günstiger; gerechnet in Cent und Viertelstellen). Noch ohne Wirkung: Bezahlung, Verlängerung und Oberfläche folgen (`docs/ABO.md`).

## 0.1.0-beta.3

- **Fehler behoben (Nutzer-Meldung „Der Einrichtungscode stimmt nicht“):** Die Datei `einrichtung.txt` wird jetzt auch richtig gelesen, wenn der Windows-Editor
  sie mit unsichtbarer Kennung am Anfang (BOM), als UTF-16 oder in der alten Windows-Kodierung gespeichert hat; Leerzeichen am Rand zählen nicht.
  Die Fehlermeldung nennt den Versuch (nach 10 wird die Datei gelöscht) und die Zeichenzahl der Datei. Mit Tests geprüft, nicht auf dem echten Webspace.

## 0.1.0-beta.2

- **Einrichtung im Browser für Webspace ohne SSH:** Seite `/einrichten`. Es gibt sie nur, solange per FTP die Datei `daten/einrichtung.txt` mit einem selbst
  gewählten Einrichtungscode (mindestens 12 Zeichen) abgelegt ist; nach der Einrichtung und nach 10 falschen Codes wird die Datei gelöscht.
  Erneut einrichten (Passwort oder Token ändern) geht genauso, das Schlüsselpaar bleibt.
- Die Verwaltung zeigt unter „Verbindung“ den öffentlichen Schlüssel des Lizenzservers.
- `php einrichten.php` (SSH) nutzt dieselbe Prüfung. Nur mit Tests geprüft, **nicht auf dem echten Webspace**.

## 0.1.0-beta.1

- **Neu:** Lizenzserver für die Praxisherz-Suite (PHP ab 8.1, für einfachen Webspace). Stellt Lizenzschlüssel aus (Demo mit Ablaufdatum
  oder Vollschlüssel), prüft sie für die Praxisserver mit signierter Antwort (Ed25519), bindet jeden Schlüssel an einen Server und
  reicht Updates aus dem privaten GitHub-Repository nur an Server mit gültigem Schlüssel weiter. Verwaltungsseite mit Passwort:
  ausstellen, Datum setzen, sperren, in Vollschlüssel umwandeln, Server lösen, löschen.
- Nur mit Tests geprüft (eingebauter PHP-Server), **nicht auf dem echten Webspace und nicht gegen ein privates GitHub-Repository**.
