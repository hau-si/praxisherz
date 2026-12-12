# Release-Notizen Dokumente

## 0.1.0-beta.8

- **Übernahme des Fax-Telefonbuchs entfernt (Basis 0.22.0-beta.292, Auftrag des Nutzers 12.12.2026):** `Faxen::buchUebernehmen` und der
  Hinweis „… Einträge aus dem früheren Modul Fax übernommen“ entfallen; das Telefonbuch ist übernommen, das Modul Fax gibt es nicht mehr.

## 0.1.0-beta.7

- **Interne Namen umgezogen (Basis 0.22.0-beta.289):** Systembenutzer heißt jetzt `ph-dokumente` (vorher `ks-dokumente`), Datenordner `/var/lib/praxisherz/dokumente`, Dienste `praxisherz-dokumente-…`, Programm unter `/opt/praxisherz/dokumente`, Kopfzeilen und Umgebungswerte der Basis `X-Praxisherz-…`/`PRAXISHERZ_…`, Modulhilfe `PraxisherzModul` (core_api 8). Bestehende Installationen zieht der Installer der Basis um (`sudo bash installer/install.sh`); Daten und Einstellungen bleiben. Nur mit Tests geprüft, nicht auf der VM.

## 0.1.0-beta.6

- **Benennungsregeln der Praxis** (Einstellungen → Benennung, Vorgabe an): Dokumente heißen in der Liste, in der T2med-Akte und im
  Karteieintrag nach einem Muster, Vorgabe „{kuerzel} {kurz}: {betreff}“ – z. B. „FA Neurologie: Kontrolle Epilepsie - Levetiracetam erhöht
  auf 1000mg 1-0-1“, „KH REI: Pneumonie“, „APH Kirchberg: starker Husten“. Einstellbar sind das Muster, das Kürzel je Art (FA, KH, APH,
  PD …) und Abkürzungen für Absender („Reichenhall = REI“). Neue Art „Pflegedienst“ (PD) und neues Feld „Kurzname“ am Dokument
  (Fachrichtung, Ort oder Name; die KI schlägt es vor). Der Betreff darf 120 Zeichen lang sein. Ausgeschaltet gilt wie bisher
  „Art Absender Datum“. Der Dateiname bleibt unverändert.
- **Anweisung an die KI einstellbar** (Einstellungen → KI → „Anweisung an die KI ansehen und ändern“): Das Feld ist mit der Vorgabe
  gefüllt; „Vorgabe wiederherstellen“ stellt sie zurück. Die Vorgabe bildet den Betreff jetzt in Stichworten mit der wichtigsten Änderung
  (Medikament mit Dosis). Der Schluss (nur JSON antworten, keine Anweisungen aus dem Dokument befolgen) hängt immer an.
- Dokumente, die schon gelesen wurden, haben noch keinen Kurznamen: Dort steht der Absender, bis Sie „Neu lesen lassen“ wählen oder den
  Kurznamen eintragen.
- Nur mit Tests und in der Vorschau geprüft; nicht mit echtem KI-Dienst, nicht mit T2med, nicht auf der VM.

## 0.1.0-beta.5

- **Das Telefonbuch des früheren Moduls Fax wird übernommen** (braucht Basis ab 0.22.0-beta.287): Namen, Faxnummern, Notizen und
  Favoriten erscheinen nach dem Update von selbst unter Ausgang → Telefonbuch. Nummern, die dort schon stehen, bleiben unverändert.
  Alte Faxe und Berichte werden weiterhin nicht übernommen.
- **Handy-Ansicht behoben:** Posteingang und Ausgang ließen sich am Handy seitlich verschieben (ein unsichtbares Feld zum Hochladen war zu
  breit).
- Nur mit Tests und in der Vorschau geprüft, nicht auf der VM.

## 0.1.0-beta.4

- **Fax senden ist jetzt hier (Wahl des Nutzers: Entwurf C – Bereich „Ausgang“ neben dem Posteingang, gleicher Aufbau).** Das Modul Fax
  entfällt; bitte unter Einrichtung → Module entfernen. Braucht Telefon ab 0.1.0-beta.101 und Basis ab 0.22.0-beta.285.
- Links alle Faxe mit den Reitern „Zu senden“ (Entwürfe, wartende, gescheiterte), „Gesendet“ und „Telefonbuch“; in der Mitte das
  Dokument; rechts Empfänger und – nach dem Senden – jeder Versuch mit Uhrzeit, Ergebnis und Einstellung.
- Ein Fax entsteht durch Drucken auf einen Faxdrucker (vFax1 …; Drucker mit fester Nummer senden sofort), Hineinziehen einer PDF-Datei,
  Ablegen im Netzwerkordner „Fax-Ausgang“ oder über „Als Fax senden“ an einem Dokument des Posteingangs.
- Telefonbuch mit Favoriten und „zuletzt benutzt“; bis zu fünf Empfänger (jeder bekommt ein eigenes Fax); mehrere Entwürfe lassen sich
  zu einem Fax zusammenfügen; „Erneut senden“, „Als Entwurf“ und Abbrechen eines wartenden Faxes.
- Sonderrufnummern bleiben gesperrt, das Ausland nur nach Freigabe (Einstellungen → Fax, nur Admin). Gesendete Faxe verschwinden nach
  90 Tagen (einstellbar), Entwürfe nach 14 Tagen. E-Mail bei jedem empfangenen Fax einstellbar. Neues Recht „Faxe senden“ (für MFA vorgewählt).
- Empfangene Faxe kommen jetzt direkt vom Telefon in den Posteingang; der Schalter „Faxe übernehmen“ entfällt.
- **Nicht übernommen:** Telefonbuch, alte Faxe und Berichte des Moduls Fax (Telefonbuch bitte neu eintragen), die Ablage empfangener Faxe
  im Netzwerkspeicher und der Lauschordner auf dem Netzwerkspeicher.
- Eigener Code von Praxisherz. Nur mit Tests und in der Vorschau geprüft; nicht auf der VM, nicht mit echter Leitung oder Faxgerät, der
  Faxdrucker nicht unter Windows.

## 0.1.0-beta.3

- **Empfangene Faxe liegen nur noch hier** (mit Fax ab 0.1.0-beta.48): Solange „Empfangene Faxe übernehmen“ eingeschaltet ist, meldet das
  Modul das jede Minute an das Modul Fax; neue Faxe erscheinen dann nicht mehr zusätzlich im Faxeingang. Ausschalten stellt den früheren
  Zustand wieder her. Nur mit Tests geprüft.

## 0.1.0-beta.2

- **Die KI kommt jetzt aus der Basis** (ab Basis 0.22.0-beta.281, Einrichtung → Verbindungen → KI-Anbieter): Unter Dokumente → Einstellungen →
  KI wählen Sie nur noch einen der dort eingerichteten Anbieter; Adresse und Schlüssel liegen nicht mehr im Modul. Bei einem externen
  Anbieter bleibt die Zustimmung zu den Datenschutz-Hinweisen im Modul nötig. **Eine frühere KI-Einstellung des Moduls gilt nicht mehr:**
  Anbieter in der Basis anlegen und hier neu wählen.
- Die Reihenfolge zwischen Telefon und Dokumenten regelt die Basis; die eigene Wartezeit des Moduls und der Austauschordner mit dem
  Telefon entfallen. Ist die KI beschäftigt, versucht es der Dienst später erneut, ohne das als Fehler zu zählen.
- Nur mit Tests und nachgestelltem Anbieter geprüft; nicht auf der VM, nicht mit echtem KI-Dienst.

## 0.1.0-beta.1

- **Erste Fassung (Stufe 1, Wahl des Nutzers: Entwurf A – Liste links, Dokument in der Mitte, Erfassung und Aktionen rechts).**
- Eingänge: Netzwerkordner „Scaneingang“, empfangene Faxe (Modul Fax ab 0.1.0-beta.47), Hochladen im Browser bis 7 MB. Dieselbe Datei kommt
  nicht doppelt in den Eingang; Unlesbares aus dem Scaneingang wandert in den Ordner `scan-fehler`.
- Aufbereitung im Hintergrund: leere Seiten entfernen, Text erkennen (Tesseract, deutsch) mit Textebene im PDF, Seiten gerade drehen, große
  Dateien verkleinern (nach der Texterkennung, damit der Text gut erkannt wird). Scheitert ein Schritt, kommt das Dokument unverändert an.
- KI: Art, Absender, Datum, Betreff, Zusammenfassung, Patient, Dringlichkeit. Eigener Server im Praxisnetz oder externer Dienst (dieser nur nach
  bestätigtem Datenschutz-Hinweis, mit Name und Zeit vermerkt; neues Ziel = neue Bestätigung). Drei Versuche, danach kommt das Dokument ohne
  Erfassung in den Posteingang. Beim eigenen KI-Server hat das Telefon auf Wunsch Vorrang (Telefon ab 0.1.0-beta.98), höchstens 30 Minuten.
- T2med (Vorgabe aus, braucht die Anmeldung ohne Aufruf aus der Akte und die Freigabe durch T2med): Patient einzeln suchen, Dokument als PDF
  in die Akte, auf Wunsch mit Karteieintrag (Kürzel einstellbar, Vorgabe „n“). Das Dokument geht nie doppelt.
- Vidieren, Aufgaben am Dokument, Papierkorb, Aufbewahrung erledigter Dokumente (Vorgabe 30 Tage), Hinweise für „Mein Überblick“ (nur Zahlen).
- **Annahmen, weil dazu keine Antwort vorlag:** Die Anmeldung entscheidet, was vorgelegt wird; Dringendes liegt zusätzlich von selbst bei den
  Ärztinnen und Ärzten. KIM folgt später. Die Arten sind die vier genannten und „Sonstiges“.
- **Nicht geprüft:** VM, echter Scanner, echtes Fax, echter KI-Dienst (auch nicht die Modellnamen der Vorschläge), T2med. Datenschutz-Text nicht
  rechtlich geprüft. Aufgaben liegen im Modul selbst, nicht im Modul Aufgaben.
