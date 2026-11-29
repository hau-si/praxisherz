# Lizenzserver – Release-Notizen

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
