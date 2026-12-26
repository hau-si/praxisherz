# Plan: Recall (Patienten erinnern)

Stand 23.12.2026. Stufe 1 gebaut (Basis 0.22.0-beta.469, Entwurf B mit einer Karte je Anlass). Wunsch des Nutzers: Erinnerungsfunktion, die sich auf die Einwilligung des Patienten beruft
und bevorzugt per E-Mail schreibt, sonst per SMS.

## Grundsätze

- **Ohne „ja“ bei „Erinnerungen“ geht nie eine Nachricht hinaus.** Geprüft wird beim Vormerken, noch einmal unmittelbar vor dem Versand.
  Ein Widerruf stoppt alles Offene.
- **Weg:** gültige E-Mail-Adresse und E-Mail nicht abgelehnt ⇒ E-Mail; sonst gültige Handynummer und SMS nicht abgelehnt ⇒ SMS; sonst auf die
  Liste „Bitte anrufen“. Kommt die E-Mail als unzustellbar zurück ⇒ SMS bzw. Liste, nie beides gleichzeitig.
- **Nachricht:** Praxis, Bitte um einen Termin, Rückweg (Telefon oder Link zur Terminbuchung), Hinweis zum Abbestellen. **Der Anlass darf im Text stehen**
  (Wunsch des Nutzers 23.12.2026: „Ultraschallkontrolle Bauch oder Schilddrüse“): je Anlass das Feld „So steht es in der Nachricht“, Platzhalter
  `{{anlass}}`; leer = ohne Anlass, die Zeile entfällt (deshalb steht `{{abbestellen}}` immer in einer eigenen Zeile; ohne Abmeldelink geht nichts hinaus). **Nie der Name des Patienten, nie Diagnose, Befund oder DMP; der Betreff bleibt neutral.**
  Die mitgelieferten Fragen zur Einwilligung sagen, dass in einer Erinnerung stehen kann, worum es geht.
- **Versand:** Vorgabe erst nach Klick, einzeln oder „Alle fälligen schicken“; automatisch als Option je Anlass (Wünsche des Nutzers 22.12.2026),
  einschaltbar nur durch den Admin. Automatisch: Tagesliste am Morgen, Versand erst einige Stunden später, bis dahin anhalten oder Einzelne abwählen.
- **Abbestellen mit einem Klick** in jeder Nachricht (Wunsch des Nutzers): Link auf den Briefkasten mit zufälliger Kennung (dort kein Name, kein
  Anlass), ohne Anmeldung und Geburtsdatum. Die Seite trägt den Widerruf beim Öffnen ein und bietet „War ein Versehen“ an. Reines Abrufen durch
  Virenscanner und Linkvorschauen darf nichts abbestellen (erst das Skript der sichtbaren Seite meldet). E-Mails zusätzlich mit
  `List-Unsubscribe` und `List-Unsubscribe-Post` (Knopf „Abbestellen“ im Mailprogramm). Abgleich jede Minute, dazu unmittelbar vor jedem Versand;
  ist der Briefkasten nicht erreichbar, wartet der automatische Versand. Folge: „Erinnerungen: nein“ im Verzeichnis (Quelle „vom Patienten
  abbestellt“), alles Offene gestoppt; E-Mail- und SMS-Einwilligung bleiben. Gehört in Stufe 1.
- **Langsam über eine Warteliste** (Wunsch des Nutzers 23.12.2026): einstellbar im Recall, Vorgabe 20 in der Stunde und 200 am Tag; andere E-Mails gehen
  vor und zählen beim Tag mit.
- Kein Anlass wird geraten. Fachliche Abstände trägt die Praxis selbst ein bzw. bestätigt die Vorschläge vor dem Einschalten.

## Woher der Anlass kommt

T2med gibt über die dokumentierte Schnittstelle keine Liste fälliger Untersuchungen und keine Termine heraus. Deshalb:

1. **Am Patienten mit einem Klick:** Knopf „Erinnern“ in Patientenkarte und Übersicht (3, 6, 12, 24, 36 Monate oder Datum, Anlass aus der Liste).
2. **Aus Praxisherz:** abgeschlossene Sonographie mit „Kontrolle … in 6 Monaten“ im Procedere ⇒ von selbst vorgemerkt (gebaut; Wunsch des Nutzers
   23.12.2026: automatisch, in Sono → Einstellungen → Kontrolle vormerken abstellbar). Die Zeile steht vor dem Abschluss im Befund, mit änderbarem Termin
   und Haken zum Weglassen. Eine spätere Untersuchung derselben Art erledigt die alte Kontrolle; Bauch und Schilddrüse stehen nebeneinander. Fällig wird
   sie um den Vorlauf des Anlasses früher (Vorgabe 4 Wochen). Verschickt wird auch hier erst nach Klick und nur mit Einwilligung.
   Ausgefüllte Gesundheitsuntersuchung ⇒ Vorschlag, nie von selbst (offen).
3. **Liste aus T2med (CSV) – Hauptweg für viele Patienten (Wunsch des Nutzers 22.12.2026, in Stufe 1):** Patientensuche in T2med, Datei auf
   die Recall-Seite ziehen, Anlass und Termin wählen. Gleiche Datei und gleicher Einleser wie im Verzeichnis (`Verzeichnis::csvLesen`).
   - Zuordnung nur über die Patientennummer, Geburtsdatum als Gegenprobe; wer im Verzeichnis fehlt, wird ausgelassen und
     gezählt (ohne Eintrag gibt es keine Einwilligung; zuerst dort einlesen), Verstorbene fallen weg.
   - Vorschau vor dem Übernehmen mit Zahlen: per E-Mail | per SMS | bitte anrufen | ohne Einwilligung | abgelehnt | schon vorgemerkt.
     Einzelne lassen sich abwählen.
   - „Ohne Einwilligung“ bekommt keine Erinnerung; die Liste bleibt für den nächsten Besuch (Marke an der Patientenkarte: Einwilligung erfragen).
   - Dieselbe Liste später noch einmal einlesen: gleicher Anlass wird nicht doppelt vorgemerkt; wer kürzlich erinnert wurde, wird angezeigt.
   - Die Datei wird nach dem Lesen gelöscht; der Suchbegriff (z. B. eine Diagnosesuche in T2med) steht nirgends. In die Nachricht kommt nur, was am Anlass unter
     „So steht es in der Nachricht“ eingetragen ist.
   **Abstand je Patient (26.12.2026, gebaut):** Das Modul Auswertung liefert zu Gesundheitsuntersuchung und Hautkrebs-Screening Abstand und letzte Untersuchung (`recall-auswahl-*.json`, Feld `abstand`). Es zählen immer Kalenderjahre
   (Wunsch des Nutzers): fällig am 1. Januar, keine Verteilung nach Monaten; die Mengengrenze des Versands bremst, wer am längsten wartet, geht zuerst hinaus.
4. **Alter und Geschlecht** aus dem Verzeichnis (z. B. Aortenscreening Männer ab 65): Vorschlagsliste zum Durchsehen, weil Praxisherz nicht weiß,
   ob die Untersuchung schon gemacht wurde.
5. **Später Termine:** Erinnerung an den Termin selbst erst, wenn T2med Termine über die Schnittstelle anbietet.

## Aufbau

- Daten in der Basis beim Verzeichnis in einer eigenen Datei `recall.sqlite`, die kein Modul lesen kann: Der Anlass sagt
  etwas über die Gesundheit. Einwilligung und Kontakt kommen immer frisch aus dem Verzeichnis.
- Seite Praxis → Recall: „Diese Woche fällig“ | „Bitte anrufen“ | „Geschickt“ | „Einstellungen“ (Anlässe mit Abstand und Text).
- Versand über den Nachrichten-Ausgang: Monatsgrenzen für SMS, Absenderadresse, „Rückgängig“ und Rückmeldung bei Fehlern wie überall.
  Zeitfenster nur an Praxistagen zu Sprechzeiten; Höchstzahl je Tag, damit das Telefon nicht überläuft.
- Höchstens eine zweite Erinnerung (Vorgabe nach 4 Wochen), danach „Bitte anrufen“ oder erledigt. Mehrere Anlässe eines Patienten = eine Nachricht.
- Erledigt: von Hand, oder wenn der Patient über den Link antwortet („Termin vereinbart“).
- Eigenes Recht `core:recall` (MFA vorgewählt). Protokolle ohne Namen und Anlass. Verstorbene bzw. im Verzeichnis entfernte Patienten fallen weg.

## Stufen

1. CSV aus T2med mit Vorschau, Knopf „Erinnern“, Liste, Versand per Klick mit Einwilligungsprüfung und Weg E-Mail → SMS → Anruf, Abbestellen mit einem Klick, Anlässe und Texte.
2. Sonographie, Vorschläge nach Alter und Geschlecht (nur zur Auswahl, nie Impfungen), automatischer Versand als Option (Vorgabe aus): gebaut. Offen: Vorschlag aus dem ausgefüllten Bogen zur Gesundheitsuntersuchung.
3. Zweite Erinnerung, „Bitte anrufen“, zurückgekommene E-Mails, Terminwahl über einen persönlichen Link, vergebener Termin erledigt die Erinnerung: gebaut (`core/php/RecallAblauf.php`). Offen: Auswertung.
4. Terminerinnerung: im Modul Kalender gebaut.

## Offen

- Anlässe und Abstände der Praxis; Texte und Einwilligung nicht rechtlich geprüft (auch: gilt eine mündliche Zustimmung für Erinnerungen?
  Reicht eine Einwilligung aus der Zeit vor dem Hinweis, dass der Anlass in der Nachricht stehen kann?).
