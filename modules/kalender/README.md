# Kalender

Termine der Praxis: Terminarten mit eigenen Zeiten und eigener Dauer, Vergeben am Empfang, Ankunft, Absage, SMS. Stand und Änderungen: `RELEASE.md`.

## Was es kann

- **Terminarten:** „Akuttermin“ ist dabei, weitere legen Sie selbst an. Zeiten je Wochentag und Dauer stehen in den Einstellungen und sind anfangs leer.
- **Freie Zeiten** richten sich nach Urlaub, Feiertagen und Schließungen unter Praxis → Öffnungszeiten.
- **Tag und Woche:** Tagesliste mit dem nächsten Termintag daneben, Wochenansicht, Druck der Tagesliste (ohne Handynummern).
- **Schnell vergeben:** Name tippen, ein Klick auf den nächsten freien Termin. Mit „+“ auch andere Zeiten, Anlass, Rezept und AU.
- **Termine** vergeben, verlegen, absagen, zurückholen, einschieben; „Ist da“, „Fertig“, „Nicht erschienen“ (nur vermerkt).
- **SMS** nur mit Praxis, Tag, Uhrzeit und Hinweissatz – nie mit Name oder Anlass.

Noch nicht dabei: Buchen über Homepage und Telefon, Serien, Warteliste, Erinnerungen, Zähler und Sperren (die Tabellen dafür gibt es schon).

## Was man braucht

Nichts außer der Basis. Für SMS eine SMS-Verbindung unter Einrichtung → Verbindungen.

## Einrichten

1. Kalender → Einstellungen → Terminzeiten: Zeiten je Wochentag eintragen, z. B. „10-11“.
2. Dieselben Zeiten in T2med sperren und in den Einstellungen abhaken. Praxisherz und T2med wissen nichts voneinander.

## Rechte

| Recht | erlaubt |
|---|---|
| `kalender` (für MFA vorgeschlagen) | Termine sehen, vergeben, verlegen, absagen, abhaken, SMS |
| `absagen_alle` | Allen Patienten eines Tages absagen |
| `einstellen` | Terminarten, Zeiten, Anlässe, Löschfrist |

## Datenschutz

Name, Geburtsdatum, Patientennummer, Handynummer, Anlass und AU liegen verschlüsselt in `kalender.db`; im Klartext stehen nur Zeit, Terminart, Stand und die
angetippten Anlässe (als Nummer). Der Pflege-Dienst löscht Termine samt Verlauf nach der Frist (Vorgabe 14 Tage). Hinweise, Adressen und Protokolle nennen keinen Patienten.

## Für die Entwicklung

`$k` ist immer das Modul (`kal_modul()`), `$wer` der Name der Person. Zeiten sind Unix-Sekunden, Tage `JJJJ-MM-TT`, Uhrzeiten `HH:MM`. Fehler mit Meldung für das Team:
`InvalidArgumentException` (Eingabe) und `Belegt` (Zeit nicht zu haben; `->einschieben` und `->mehr` sagen, welche Rückfrage weiterhilft).

**Warum nichts doppelt vergeben wird:** Jeder Termin belegt Kästchen von 5 Minuten in der Tabelle `zellen` mit dem Schlüssel Ressource + Spur + Kästchen. Zwei Termine
auf demselben Kästchen lehnt die Datenbank ab. Alle Schreibwege gehen über `Termine`; nie direkt in `termine`, `zellen` oder `kontingent` schreiben. Zahlen in Ausdrücken
mit `CAST(? AS INTEGER)` binden (PDO bindet Text).

| Klasse | Methoden |
|---|---|
| `Tagesplan` | `tag($k, $tag)` Zeilen (Termine und freie Zeiten), Zahlen, Schließung · `naechsterTag($k, $nach)` · `woche($k, $tag)` sieben Tage ab Montag |
| `Termine` | `vergeben($k, $in, $wer)` → id, neu, hinweise · `verlegen($k, $id, $in, $wer)` · `absagen` · `zurueckholen` · `allenAbsagen($k, $tag, $ids, $wer)` · `stand($k, $id, da\|fertig\|nicht_erschienen, $wer)` · `standZurueck` · `angabenAendern` · `eins($k, $id)` · `amTag($k, $tag, $auchWeg)` · `offeneAm($tag)` · `fuerPatient($k, $patient)` · `klaeren($k)` |
| `Terminarten` | `liste` · `eine` · `speichern($k, $kennung, $in)` · `zeiten` · `zeitenSpeichern($k, $kennung, $texte, $hoechstens)` · `zeitenText` · `ausserhalb` (nicht in der Sprechzeit) · `t2medHinweis` · `t2medErledigt` · `anliegen…` |
| `Frei` | `tag($kennung, $tag, $paket)` alle Plätze mit Grund, warum nicht frei · `naechste($kennung, $paket, $anzahl, $ab, vm\|nm)` |
| `Kontakt` | `vorschlag($patient)` Handynummer aus dem Verzeichnis · `sms($termin)` darf und kann eine SMS gehen? mit `fremd` für `PraxisherzPatienten::fremdFrage` |
| `Nachricht` | `text($praxis, $termin, neu\|verlegt\|absage)` · `senden` · `sendenAlle` · `zurueck` · `abgleichen` · `gescheitert` |
| `Rueckgaengig` | `merken` · `offen($k, $login)` für `PraxisherzModul::rueckLeiste` · `ausfuehren` |
| `Aktionen` | `tun($k, $_POST, $login, $wer)` alle Knöpfe mit Recht; Liste in `RECHTE` · `zurueck($in, $fehler)` Seite nach einem Fehler |
| `Ansicht` | Rahmen, Kopf und gemeinsame Teile; davon erben `TagAnsicht`, `WocheAnsicht`, `VergebenAnsicht` (vergeben, verlegen, Angaben), `EinstAnsicht`. `Druck` ist eine eigene Seite ohne Rahmen. |

Felder für `vergeben`: `kennung` (32 Hex, je Formular neu – macht den zweiten Klick unschädlich), `terminart`, `beginn` oder `tag` + `uhr`, `patient[nummer|vorname|nachname|geburtsdatum]`,
`handy`, `anliegen[]`, `anlass`, `beratung`, `rezept`, `au` mit `au_ab` oder `au_vor` (0–3 Tage vor dem Termin) und `au_tage`, `notiz`, `einschieben`, `mehr`, dazu in der Aktion `sms` und `fremd`.

Eine Zeit bleibt buchbar, bis sie zu Ende ist (10:00–10:05 also bis 10:05). Ändert sich die Dauer, behalten vergebene Termine Uhrzeit und Länge.

Kleine Abfragen des Skripts (JSON): `POST /kalender/patient` (Handynummer und offene Termine des gewählten Patienten), `GET /kalender/frei` (freie Zeiten eines Tages), `GET /kalender/stand`
(Prüfwert; ändert er sich, lädt die Tagesliste neu). Kein Patient steht je in einer Adresse.

Tests: `php modules/kalender/tests/termine.php`, `gleichzeitig.php` (20 Prozesse), `sms.php`, `seiten.php`, im Browser `tests/browser/test_kalender.py`. Vorschau: `scripts/modul-vorschau`, `/kalender/` (`PRAXISHERZ_KALENDER_JETZT` = fester Zeitpunkt).
