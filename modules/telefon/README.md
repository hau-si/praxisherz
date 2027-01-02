# Telefon – Modul von Praxisherz

Telefonanlage auf dem Praxisserver: Leitungen, Telefone, Warteschlange, Sprachmenü mit Ansagen – und aufgesprochene Anliegen der Anrufer
(Rezept, Termin, Überweisung, Rückruf) als Text zum Abarbeiten.

Aktuelle Version und Änderungen: [Release-Notizen](RELEASE.md) (Zweig `beta`). Teil von [Praxisherz](../../README.md); Basis und andere Module stehen dort.

![telefon-vorgaenge](../../docs/screenshots/telefon-vorgaenge.png)

![telefon-rezept](../../docs/screenshots/telefon-rezept.png)

![telefon-anfrage](../../docs/screenshots/telefon-anfrage.png)

![telefon-email](../../docs/screenshots/telefon-email.png)

![telefon-statistik](../../docs/screenshots/telefon-statistik.png)

![telefon-anlage](../../docs/screenshots/telefon-anlage.png)

![telefon-einstellungen](../../docs/screenshots/telefon-einstellungen.png)

![telefon-sprachablauf](../../docs/screenshots/telefon-sprachablauf.png)

![telefon-anrufe](../../docs/screenshots/telefon-anrufe.png)

Fenster „Anruf“ am PC (Praxisherz-Agent, hier unter Linux):

<img src="../../docs/screenshots/telefon-anruf.png" alt="telefon-anruf" width="480">

![telefon-rufgruppen](../../docs/screenshots/telefon-rufgruppen.png)

![telefon-tasten](../../docs/screenshots/telefon-tasten.png)

## Was es kann

- **Anlage:** Leitungen der Anbieter, Telefone der Praxis (automatische Einrichtung für Snom-Telefone über die MAC-Adresse), Warteschlange, Rufgruppen,
  Kanalgrenze. Stellt auch die Faxleitung bereit; gefaxt wird im Modul Dokumente.
- **Einrichten nur mit Erlaubnis:** Ihre Zugangsdaten bekommen Snom-Telefone nur, solange ein Admin es erlaubt (30 Minuten, für ein Telefon oder für alle). Beim Eintragen der MAC-Adresse, bei einem neuen Passwort, beim Einschalten und bei „Einstellungen neu laden“ geschieht das von selbst.
  Eingerichtete Telefone laufen immer weiter: Außerhalb der Zeit antwortet der Server, als gäbe es keine Datei, und das Telefon behält seine Einstellungen. Geänderte Tasten, Töne und Namen holt es einmal am Tag und beim Neustart ohne Erlaubnis, von seiner bekannten Adresse. Fragt ein neues oder zurückgesetztes Telefon vergeblich, steht das bei den Telefonen mit dem Knopf „Einrichten erlauben“. Nicht an einem echten Telefon geprüft.
- **Klingeln in der Rufgruppe Normal:** alle Telefone gleichzeitig oder nacheinander in einer verschiebbaren Reihenfolge, je Telefon mit
  eigener Zeit bis zum nächsten; auf Wunsch klingeln die früheren weiter.
- **Snom-Telefone:** Tasten für alle oder je Telefon (Lampe einer Nebenstelle, Kurzwahl, Warteschlange an/ab, Bitte nicht stören, Rufumleitung,
  Heranholen, Parkplätze), Firmware je Modell
  zentral bereitstellen. Farbschema dunkel oder hell, Telefonbuch-Suche direkt auf dem Server, Privatpatienten auf Wunsch gekennzeichnet. Warteschlange an/ab geht auch im Browser: Schalter auf der Startseite für das Telefon des Arbeitsplatzes (nimmt es auch neu in die Warteschlange auf).
- **E-Mails von Patienten als Anliegen:** Ruft das Modul Dokumente ein E-Mail-Postfach mit dem Haken „als Anliegen“ ab, stehen die Nachrichten hier bei den
  Anliegen (Blasen „Anrufe“, „E-Mails“, „Online-Anfragen“ blenden je Herkunft ein und aus). Verdächtiges liegt im Reiter „Spam“. Der Patient wird über die
  E-Mail-Adresse vorgeschlagen; geantwortet wird per E-Mail (auf Wunsch per SMS, aber nur an die beim zugeordneten Patienten hinterlegte Handynummer) mit der Signatur aus Praxis → Texte und Signatur – von der Adresse, an die
  geschrieben wurde, wenn sie in der Basis als Absender eingerichtet ist. Anhänge (PDF, Bilder) gehen mit
  einem Klick in den Posteingang von Dokumente, gleich mit dem zugeordneten Patienten. Unter „Mehr“ geht auch das ganze Anliegen „Nach Dokumente“
  (mit Patient und Notizen); dort steht unter „Mehr“ der Rückweg „Als Anliegen ins Telefon geben“.
- **Antworten:** ein Knopf an jedem Anliegen. Er öffnet rechts ein Schreibfeld (am Handy füllend) mit den Wegen KIM, SMS und E-Mail; zu sehen ist nur, was hinterlegt und eingerichtet ist.
  Vorgewählt ist der Weg, auf dem es kam, für Patienten SMS, für Praxen, Heime und Kliniken KIM, darüber der Standardweg aus dem Verzeichnis. Beim Wechsel bleibt der Text stehen.
- **KIM aus jedem Anliegen:** Ruft ein fester Eintrag mit KIM-Adresse an oder schreibt er eine E-Mail, geht die Antwort auch per KIM, mit neutralem Betreff und „Rückgängig“. Patienten bekommen nie KIM.
  PDFs hängen Sie mit „+ PDF anhängen“ an. Bis zum Senden liegen sie verschlüsselt im Datenordner, höchstens einen Tag und nicht in der Datensicherung. Beides braucht Dokumente in passender Fassung.
- **KIM-Verzeichnis:** Fehlt die KIM-Adresse, steht „KIM-Adresse suchen“ am Anliegen, bei Unbekannten „Als Kontakt anlegen“. Dafür muss das KIM-Verzeichnis in der Basis eingerichtet sein.
- **KIM-Nachrichten anderer Praxen als Anliegen:** Reine Textnachrichten aus KIM, die das Modul Dokumente abruft, stehen hier mit der Marke „KIM“ (eigene Blase).
  Der Absender ist eine Praxis: kein Patient wird vorgeschlagen, nichts gilt als Spam, nichts geht an die KI, und geantwortet wird nie per SMS oder E-Mail. Einen Patienten ordnen Sie von Hand zu.
  „Antworten“ gibt Text und PDFs verschlüsselt an Dokumente; gesendet wird nur an den Absender, mit Signatur und „Rückgängig“. Ist das Senden per KIM nicht eingerichtet, steht der Weg am Anliegen.
  Ging die Antwort nicht oder nicht sicher hinaus oder kam sie als unzustellbar zurück, liegt das Anliegen wieder unter „Neu“, mit Hinweis auf der Startseite; von selbst wird nichts noch einmal geschickt.
  Im Alltag muss niemand etwas an T2med weitergeben. Nur für den Ausnahmefall steht bei laufendem KIM-Filter ganz unten in „Mehr“ die Zeile „Ausnahme: an T2med geben …“.
  Mit einem echten KIM-Clientmodul ist das noch nicht geprüft. Format: `docs/MODUL-SCHNITTSTELLE.md`.
- **Telefonbuch:** steht in der Basis unter **Praxis → Verzeichnis** (feste Nummern wie Apotheken und Labor, Patienten aus einer CSV-Liste der
  Patientensuche von T2med, Ortsvorwahl). Das Telefon liest es: Namen erscheinen am Telefon, unter „Anrufe“ und in der Suche oben; klingelt das
  Telefon am Arbeitsplatz, bietet der PC die Akte an.
- **Auskunftspersonen:** Ruft jemand an, der laut Verzeichnis für einen Patienten Auskunft bekommen darf, steht in Anrufen, Anliegen, Telefonfenster und am PC „Anna Beispiel ruft an für Mustermann, Max“, bei eingeschränktem Umfang mit Hinweis.
  Den Patienten wählen Sie selbst; die Nummer wird nie bei ihm eingetragen. Hat ein Patient dieselbe Nummer als eigene, geht das vor.
- **Sprachmenü:** Ansagen per Sprachausgabe auf dem Server (wahlweise nachladbar), Wartemusik, Zeiten und Vertretung aus Praxis → Öffnungszeiten (auch stundenweise Schließungen: Ansage nur in diesen Stunden).
- **Einfacher Ablauf (Vorgabe):** 1 = Rezept oder Überweisung, 2 = Terminwunsch (beide auch bei geschlossener Praxis), 3 = Praxis (Warteschlange, nur zu Telefonzeiten), 9 = medizinisches Fachpersonal. Das Telefon fragt den Namen und meistens nur bei fremden Nummern auch das Geburtsdatum (manchmal umgekehrt, je Nummer ein Quartal lang gleich); fehlt es, steht das am Anliegen. Danach kommt das Anliegen als Aufnahme. Ist die Praxis zu, sagt es Vertretung bzw. Bereitschaftsdienst aus Praxis → Öffnungszeiten an und wann die Praxis wieder öffnet. Tasten und Texte im Sprachablauf grafisch einstellbar; umschaltbar auf das ausführliche Menü.
- **Akuttermin im Telefonmenü buchen (freiwillig, Vorgabe aus):** Wer „Termin“ wählt, wird gefragt, ob es um einen Akuttermin geht. Bei Ja kommt der Hinweis auf die 112 (Brustschmerzen, plötzliche starke
  Luftnot), dann nennt das Telefon bis zu drei freie Zeiten aus dem Modul Kalender. Der Anrufer wählt mit einer Taste und sagt seinen Namen (manchmal auch das Geburtsdatum). „Gebucht“ hört er erst, wenn der
  Kalender den Termin eingetragen hat; an eine Handynummer geht eine SMS. Alle anderen Terminwünsche werden aufgenommen wie bisher.
  - **Einschalten** im Kalender unter Einstellungen → „Am Telefon buchen“. Texte, Zustand und „Ablauf anhören“ stehen im Sprachablauf unter „Akuttermin buchen“. Braucht den einfachen Ablauf und eine Sprachausgabe.
  - **Weitere Terminarten:** Im Kalender lässt sich jede einzeln für das Telefon einschalten, höchstens vier zusammen. Dann fragt das Telefon „Welchen Termin möchten Sie?“, nennt die Terminarten mit ihren Tasten und danach freie Zeiten mit Datum. „Alles andere“ wird aufgenommen wie bisher.
  - **Neu gesprochen wird nur, was sich ändert:** eine neue Terminart braucht ihren Namen und neue Uhrzeiten, eine umbenannte nur den Namen; Farbe, Dauer und Reihenfolge ändern nichts. Bis der neue Name gesprochen ist, fehlt die Terminart im Menü.
  - **Am Anliegen „Termin · Akut“** (bzw. mit dem Namen der Terminart) steht die gebuchte Zeit. Bitte die Aufnahme anhören und den Patienten zuordnen: „Zuordnen und erledigt“ trägt den Namen im Kalender ein. Das Anliegen schließt sich nie von selbst, zugeordnet wird immer von Ihnen.
  - Hat jemand aufgelegt, bevor die Zeit angesagt war, und bekommt er keine SMS, steht „Bitte anrufen“ am Anliegen.
  - Fällt der Kalender aus, fehlt eine Ansage oder ist die Nummer unterdrückt, läuft der Anruf wie bisher: Aufnahme, Anliegen. Der Anrufer hört nie, ob seine Nummer bekannt ist oder schon ein Termin besteht.
  - **Krankschreibung (abschaltbar):** Nach der Buchung eines Akuttermins fragt das Telefon einmal, ob eine Krankschreibung gebraucht wird. Bei 1 steht der Wunsch am Anliegen und im Kalender („AU-Wunsch erfragen“); jede andere Taste oder keine: weiter wie bisher.
    Text und Schalter stehen unter „Akuttermin buchen“. Der Text verspricht nichts, der Arzt entscheidet. Bis die Ansage gesprochen ist, wird ohne die Frage gebucht.
  - Das Gespräch mit der KI bucht nicht.
- **Google-Stimme:** Unter Einstellungen → Ansagen und Sprachmenü → Stimme alle 30 deutschen Chirp3-HD-Stimmen zur Auswahl, Knopf „Anhören“ für eine kurze Probe (nur ein fester Beispielsatz geht an Google). Nach einem Wechsel werden die Ansagen neu erzeugt.
- **KI-Zusammenfassung (freiwillig, nur Admin):** Knopf „Mit KI zusammenfassen“ am Anliegen; dorthin geht nur das Anliegen (Aufnahme oder Text), nie Name, Geburtsdatum oder Nummern. Die Anbieter (eigener KI-Server im Praxisnetz, IONOS AI Model Hub, OpenAI) richten Sie in der Basis ein (Einrichtung → Verbindungen → KI-Anbieter); im Telefon wählen Sie je Aufgabe (Zusammenfassen, Aufnahme in Text umwandeln) einen davon. Anweisung (Prompt) einstellbar. Externe Dienste erst nach Zustimmung zu den Datenschutz-Hinweisen (Vertrag zur Auftragsverarbeitung, Rechtsgrundlage, Schweigepflicht).
- **Gespräch mit der KI am Telefon (freiwillig, nur Admin):** Unter Einstellungen → Ansagen und Sprachmenü → Gespräch mit der KI. Die KI fragt Anrufer nach dem Anliegen, fragt nach und fasst zusammen; Name, Geburtsdatum und Rückrufnummer fragen feste Ansagen ab und gehen nie an die KI. Ist kein Platz frei oder die KI nicht bereit, läuft der Ablauf wie bisher; jede Taste führt ins Tastenmenü. Braucht den einfachen Telefonablauf, einen KI-Anbieter mit Modell für Aufnahmen und eine Sprachausgabe. Plätze = „Gleichzeitige Anfragen“ der KI-Anbieter in der Basis.
- **Mit KI in Text umwandeln:** Knopf am Anliegen; die Aufnahme des Anliegens (nie die von Name oder Geburtsdatum) wird über den dafür gewählten KI-Anbieter in Text umgewandelt und steht unter der Aufnahme.
- **Leitung weg:** Nach einer Störung des Internets oder einer neuen Internetadresse meldet sich die Leitung von selbst wieder an. „Neu verbinden“ (Zustand der Anlage oder Einstellungen → Leitungen) versucht es sofort.
- **Ausfall melden (Vorgabe aus, nur Admin):** Unter Einstellungen → Übersicht → Ausfall melden kommt zur roten Zeile auf der Startseite auf Wunsch eine E-Mail oder SMS dazu, wenn Anrufe seit zwei Minuten nicht ankommen (bei einem langen Ausfall alle vier Stunden noch einmal), zu den Sprechzeiten (und eine Stunde davor) oder immer. „Probe schicken“ zeigt, ob es klappt. Ohne Internet geht beides nicht.
- **Ansicht der Anliegen:** Überschrift, eine Zeile mit Herkunft, Zeit und Nummer, eine Knopfzeile mit dem Hauptschritt in Grün (Rückruf und Termin: „Zurückrufen“, Rezept und Überweisung: „Erledigt“ mit „SMS: Rezept ist fertig“, E-Mail: „Antworten“); „Zurückrufen“ steht immer direkt in der Zeile, und in Grün, sobald jemand noch einmal vergeblich angerufen hat. Seltenes und die technischen Schritte stehen unter „Mehr“, das Feld für SMS oder E-Mail öffnet sich erst auf Klick. Nach „Erledigt“ öffnet sich das nächste Anliegen der Liste, die Bestätigung steht darüber. Hat inzwischen jemand anderes das offene Anliegen erledigt, bleibt es stehen, und die Seite sagt, wer es wann war.
- **Aufnahmen anhören:** Abspielen und Pause, 5 Sekunden zurück und vor, normales oder 1,5-faches Tempo (merkt sich der Browser), Spulen in der Lautstärkekurve mit Klick, Ziehen, Finger oder Pfeiltasten.
- **Texte der KI ändern:** „Kurz gesagt“ und „KI-Text“ anklicken und tippen; gespeichert wird beim Verlassen, Esc verwirft, „KI-Text wiederherstellen“ holt den ursprünglichen zurück. Der geänderte Text geht in den Akteneintrag. Haben zwei Personen gleichzeitig geändert, fragt die Seite nach. Ein Ergebnis der KI, das erst später eintrifft, überschreibt einen geänderten Text nie.
- **Bearbeitung:** steht offen am Anliegen, neueste zuerst: wer übernommen, angerufen, kommentiert, gefragt, geantwortet, geschrieben oder erledigt hat. Technisches und die KI stehen dort nicht. Darunter gleich das Feld für einen Kommentar.
- **Anfragen der Homepage:** Medikamente mit Stärke und Packung und Überweisungen als Tabelle, je Zeile ein Knopf „Kopieren“.
- **Selbst aufschreiben:** Das „+“ über der Liste legt ein Anliegen von Hand an (Art, Notiz, Patient, Rückrufnummer). Während eines Gesprächs am eigenen Telefon stehen Nummer und passende Patienten schon da.
- **Patient bleibt gewählt:** Klicken Sie ein Anliegen an, dessen Patient gewählt oder sicher zugeordnet ist (zwei Merkmale), gilt dieser Patient in Praxisherz weiter, auch in Fragebogen, Signatur oder Sono. Das beim Öffnen vorgewählte Anliegen ändert nichts.
- **E-Mail-Adresse merken:** Schreibt ein zugeordneter Patient von einer neuen Adresse, speichert ein Klick sie im Verzeichnis. Steht dort schon eine andere, fragt Praxisherz vor dem Ersetzen. Eine Einwilligung entsteht daraus nicht; bei Spam und nicht bestätigtem Absender fehlt der Knopf.
- **Automatisch an die KI:** Unter Einstellungen → Anliegen → KI-Hilfe wählbar (zusammenfassen, in Text umwandeln oder beides); neue Anliegen gehen dann ohne Knopfdruck an die KI, das Ergebnis steht nach etwa einer Minute unter „Kurz gesagt“. Ist der KI-Rechner aus, warten die Aufträge und werden nachgeholt, sobald er wieder an ist; so lange steht am Anliegen eine kurze Zeile „KI folgt …“, und es lässt sich schon bearbeiten. Von selbst zusammengefasst wird nur, wo es sich lohnt: längere Anrufe, längere E-Mails und „Sonstiges“ der Homepage mit viel Text – nicht Homepage-Rezepte, -Überweisungen und kurze Texte (diese werden nur auf Dringlichkeit geprüft). Von Hand geht es immer über „Mehr“.
- **Ohne Whisper:** Unter Einstellungen → Ansagen und Sprachmenü → Aufnahme wählbar; Anliegen kommen ohne Sprachmodell als Tonaufnahme an („(Aufnahme anhören)“), Text bei Bedarf über die KI. Namen bleiben dann nur als Aufnahme.
- **Anliegen (Startseite):** Anrufer sprechen ihr Anliegen auf; die Spracherkennung auf dem Server macht daraus ein Anliegen (Name, Geburtsdatum,
  Rückrufnummer, Anliegen). Links die Liste (Reiter Neu, In Arbeit, Beim Arzt, Später, darunter die Ablage mit Erledigt, Papierkorb und Spam; Suche, Arten), rechts das gewählte Anliegen:
  Zurückrufen, Erledigt, Übernehmen, Dringend, Kommentare, SMS an den Anrufer, Aufnahmen 14 Tage anhören (Vorgabe; bei offenen Anliegen, bis sie erledigt sind). Oben eine Leiste mit dem Zustand der Anlage,
  Gesprächen, Warteschlange und „Nummer wählen“. Anliegen liegen verschlüsselt auf dem Server. Mit dem Modul Homepage kommen auch
  Online-Anfragen (Rezept, Überweisung, Sonstiges) von der Homepage hierher („Homepage · Rezept“).
- **Kurzfragebogen schicken** (mit Modul Fragebogen): Am Anliegen den passenden Bogen antippen, der Patient bekommt eine SMS mit Link und beantwortet vor dem Rückruf wenige Fragen. Die Antworten
  stehen danach oben am Anliegen, Warnzeichen in Rot über den Knöpfen; das Anliegen wird dann dringend, auch wenn es schon erledigt war. Bis dahin liegt es unter „Später“, höchstens bis zum
  nächsten Praxistag. Zur Auswahl stehen nur Bögen, die die Praxis im Modul Fragebogen eingeschaltet hat, und nur bei sicher zugeordnetem Patienten mit Geburtsdatum und Handynummer.
- **Wiedervorlage:** „Morgen wieder vorlegen“ legt ein Anliegen mit einem Klick auf den nächsten Praxistag (geschlossene Tage und Wochenenden ohne
  Sprechzeiten werden übersprungen); über den Pfeil Tag, Ziel (alle, Arbeitsplatz aus Aufgaben, Person) und Notiz. Bis dahin Reiter „Später“; im Modul
  Aufgaben erscheint unter „Mein Tag“ nur die Zahl mit Link hierher. Ruft der Patient vorher noch einmal vergeblich an, steht das Anliegen gleich wieder unter „Neu“.
- **Für den nächsten Kontakt:** „Auf die Liste“ neben „Erledigt“ legt ein Anliegen mit einem Klick auf die Liste des Patienten (gehört der Basis, Recht „Patienten“;
  bei „dringend“ mit Rückfrage). Das Anliegen bleibt im Telefon und wartet unter „Später“ mit der Marke „Auf der Liste“. Wird der Punkt dort abgehakt, ist es hier erledigt
  (der Name steht unter „Bearbeitung“); „Zurückholen“, „Rückgängig“ oder das Löschen des Punkts bringen es zurück. Eine Antwort vom Arzt, eine unzustellbare E-Mail, ein
  vergeblicher Anruf, eine fällige Wiedervorlage oder „dringend“ holen es vorher nach vorn; liegt es beim Arzt, wartet eine ungelesene Antwort oder kam eine E-Mail nicht an,
  bleibt es auch nach dem Abhaken offen. Wer es hier erledigt oder löscht, muss den Punkt nicht abhaken: Etwa eine Minute später
  nimmt ihn die nächste geöffnete Seite „Anliegen“ still von der Liste. Ist der Patient nur vermutet, bestätigt ihn ein Klick auf „Patient stimmt“.
- **Rücksprache mit dem Arzt:** Ein Anliegen geht mit einer Frage an eine Ärztin oder einen Arzt (Knopf „Arzt fragen“, Reiter „Beim Arzt“, Hinweis in der Seitenleiste);
  die Antwort schickt es zurück zur Bearbeitung an die Person, die gefragt hat. Kurzantworten senden mit einem Tipp und lassen sich kurz zurücknehmen; die Texte stehen unter
  Einstellungen → Anliegen → Rückfragen. Fehlt die gefragte Person heute (Modul Personal), sieht die Vertretung die Frage, ohne Eintrag alle Ärztinnen und Ärzte. Wer wen vertritt, steht einmal für Rückfragen und Briefe unter Einrichtung → Benutzer und Gruppen → Vertretung.
  Fehlt die Person, die gefragt hat, oder öffnet sie die Antwort zwei Stunden Sprechzeit lang nicht, steht die Antwort für alle unter „Neu“.
- **Jemand fehlt:** „Carla fehlt heute: 2 Anliegen“ über der Liste übernimmt angefangene Anliegen mit einem Klick (braucht das Modul Personal mit Urlaub; ein Grund steht nie dabei).
- **Patient in T2med:** Zu jedem Anliegen sucht das Modul im Telefonverzeichnis passende Patienten über Rückruf- und Anrufernummer (gemeinsame
  Festnetznummern zeigen alle), Name und Geburtsdatum; „Akte öffnen“ öffnet die Akte am eigenen PC. Kommen mehrere in Frage, wählt man den
  richtigen mit „Diesen wählen“ oder sucht im Telefonbuch (dasselbe Suchfeld wie in Dokumente); der gewählte Patient gilt dann für den Akteneintrag.
- **Hausbesuch mit einem Klick:** Das Symbol mit dem Arztkoffer in der Patientenleiste des Anliegens merkt den Besuch für heute vor, mit dem Grund aus dem Anliegen (Praxis → Hausbesuche).
- **Dokumentation des Hausbesuchs in die Akte:** Was am Hausbesuch aufgeschrieben ist, schreibt das Modul nach T2med, dieselbe Dokumentation nie zweimal. Bei unklarem Ausgang fragt die Seite nach.
- **Anrufen und SMS in jeder Patientenkarte:** In Kasse, Signatur, Sono, Fragebogen und Dokumente stehen „Anrufen“ und „SMS“ als Symbole
  in der Leiste mit dem Namen, sobald die Nummer im Verzeichnis steht (Rechte „Patienten suchen“ und „Wählen“ bzw. „Anliegen“). Ist am Platz noch kein Telefon gewählt, fragt die Karte einmal danach. Die Karte zeigt auch offene Anliegen des Patienten.
- **Antworten per SMS:** Verschickt die Praxis SMS über ein eigenes Gerät mit SIM-Karte (Einrichtung → Verbindungen → SMS), kommen Antworten von Patienten auf Wunsch als Anliegen an.
- **SMS an Patienten:** eigene Seite „SMS“; mit dem Aufruf „SMS an Patienten“ aus T2med steht der Patient mit seinen Handynummern schon da; ohne Aufruf oben im Telefonbuch suchen oder von Hand eingeben (mit Patientennummer kommen die Handynummern aus dem Telefonbuch, ein Akteneintrag entsteht dann nicht). Unter dem Text stehen Zeichenzahl und Anzahl der SMS.
- **Weg in die Akte:** Aufruf aus T2med (FHIR, bis 4 Stunden), sonst Device Flow (nur mit Freigabe durch T2med), sonst GDT – je nachdem, was unter Einrichtung → T2med → Zugang je Modul an ist. Der Verlauf des Anliegens nennt den Weg.
  Vorgegebene Texte (z. B. „Rezept versandt“) mit einem Klick, auf Wunsch mit Akteneintrag.
- **Antworttexte:** vorbereitete SMS-Texte je Art des Anliegens mit Platzhaltern; ein Klick am Anliegen setzt den Text ein. Die Texte stehen für alle Module unter Praxis → Texte und Signatur.
- **Akteneintrag in T2med:** Aus einem Anliegen entsteht auf Wunsch ein Eintrag in der Akte (Patient in T2med mit „SMS an Patienten“ öffnen – das wählt ihn auch für den Akteneintrag; Name und Geburtsdatum müssen passen).
- **PC oder Mac als Telefon:** Unter Einrichtung → Arbeitsplätze → PCs „Dieser Rechner ist das Telefon“ wählen, dann telefoniert der Rechner mit Headset im
  Telefonfenster: annehmen, stumm, halten, weiterverbinden, Patient und Notiz daneben. Braucht den verbundenen Agent; von zu Hause das VPN der Praxis.
- **Dieser Rechner als Telefon (Windows, Mac, Linux):** Klick auf das Herz neben der Uhr, dann auf den Kopfhörer. Der Agent telefoniert dann selbst, ohne offenes Fenster: annehmen, stumm, halten, verbinden,
  Tasten im Fenster „Anruf“. Braucht Chrome, Edge oder Chromium und ein Mikrofon. Noch ein Klick auf den Kopfhörer: Mikrofon, Lautsprecher und Klingeln fest wählen, auch abweichend vom System.
  Wird das Headset im Gespräch abgezogen, ist der Ton aus, bis jemand „Über Lautsprecher weiter“ klickt oder es wieder steckt. Steht daneben ein
  Tischtelefon, schalten Kopfhörer und Hörer um: Es klingelt nur das gewählte Gerät, auch in der Warteschlange.
- **Tischtelefon vom PC bedienen:** Anruf am PC annehmen und auflegen, soweit das Telefon es kann (Probe je Telefon in den Einstellungen).
- **Fenster „Anruf“ schon ab Warteschlange (Vorgabe aus, je PC):** Einrichtung → Arbeitsplätze → PCs, Haken „ab Warteschlange“. Dann steht rechts unten, wer wartet, mit Akte und Praxisherz,
  auch wenn das eigene Telefon besetzt oder abgemeldet ist. „Annehmen“ kommt dazu, sobald es an diesem Platz klingelt.
- **Rückruf aus der Warteschlange (Vorgabe aus):** Wer länger wartet, kann mit der 5 einen Rückruf wünschen; er steht sofort bei den Anliegen.
- **Patientenübersicht aus T2med:** ein Klick in der Akte öffnet die Übersicht des Patienten (Aufruf „Patientenübersicht“, FHIR oder GDT).
- **Aufgabe in der Übersicht des Patienten:** Ein Tipp auf Rezept, Überweisung, Rückruf, Termin oder Sonstiges genügt; der Eintrag steht gleich richtig einsortiert unter „Anliegen“ (für heute, wenn nichts anderes gewählt ist).
- **Anrufe:** Live-Übersicht (wer wartet, wer telefoniert), per Klick wählen über das eigene Telefon.
- **Letzte Anrufer (Seite „Anrufe“):** Wer hat heute angerufen – angenommen, auf Band, leere Aufnahme, hat aufgelegt oder kam nicht durch. Mit Namen, wenn
  die Nummer zu genau einem Patienten oder festen Eintrag gehört; Akte und Rückruf je ein Klick. Interne Anrufe, Faxe und eigene Anrufe stehen dort nicht.
  Die Liste ist verschlüsselt und wird am Abend des nächsten Praxistags gelöscht.
- **Rückrufliste „Hat aufgelegt“:** Wer niemanden erreicht und nichts aufspricht, wird ein Anliegen – eines je Person mit der Zahl der Anrufe, mehrfache Anrufe
  weiter oben. Hat der Patient (oder dieselbe Nummer) schon ein offenes Anliegen, steht der Anruf dort („hat zusätzlich 2-mal angerufen“). Ist das nicht
  eindeutig (Familie, Pflegeheim), gibt es nur einen Hinweis mit „Zusammenlegen“. Kommt ein Gespräch zustande, erledigt sich der Eintrag von selbst –
  außer er liegt beim Arzt, auf Wiedervorlage, steht auf der Liste für den nächsten Kontakt oder wartet mit einer ungelesenen Antwort. Wer nach
  wenigen Sekunden auflegt, hat sich meist verwählt und steht nur in der Tagesliste, bis er noch einmal anruft; außerhalb der Telefonzeiten ebenso. Ein- und
  ausschalten: Einstellungen → Rückrufe → Rückrufliste (nur Admin).
- **Rezept fertig mit einem Klick:** Ist der Patient sicher und eine Handynummer da, schickt „SMS: Rezept ist fertig“ den Text, der darunter schon zu lesen ist,
  erledigt das Anliegen und zeigt das nächste. Der Stift öffnet den Text zum Ändern, „Erledigt ohne SMS“ steht daneben. „Rückgängig“ nimmt SMS und Erledigung zusammen
  zurück. Hat die Ärztin mit „Nein“ geantwortet oder hat sich etwas geändert, geht nichts hinaus.
- **Erledigt und Papierkorb mit „Rückgängig“:** Die Meldung nennt das Anliegen („Erledigt: Max Mustermann, Rezept“). Was schon verschickt ist oder in T2med steht, bleibt; das steht dann dabei.
- **Karte fehlt:** bittet per SMS oder E-Mail, mit der Versichertenkarte zu kommen; das Anliegen wartet 7 Tage unter „Später“ („wartet auf Karte“) und kommt dann von selbst wieder.
- **Termin geben:** Mit dem Modul Kalender stehen am Anliegen die drei nächsten freien Zeiten, sobald der Patient feststeht. Ein Klick vergibt die Zeit, schickt die SMS, deren Text schon darunter steht,
  und erledigt das Anliegen. „Rückgängig“ nimmt alles zusammen zurück. „Andere Zeit“ öffnet den Kalender mit den Angaben aus dem Anliegen. Von selbst wird nie ein Termin vergeben.
  - Ist die Handynummer noch nicht hinterlegt, bestätigt der Klick auf die Zeit sie („Nummer stimmt – eintragen und vergeben“).
  - Geht keine SMS (Festnetz, andere Nummer hinterlegt, keine SMS gewünscht), bleibt das Anliegen offen, bis Sie „Weiß Bescheid – erledigt“ klicken. Bei E-Mail-Anliegen teilen Sie den Termin danach per E-Mail mit.
  - Danach steht der Termin am Anliegen und in seinem Verlauf. Wird er im Kalender verlegt oder abgesagt, sehen Sie das hier.
  - **Patient wählt selbst:** Statt einer Zeit können Sie einen Terminlink per SMS schicken, sobald der Kalender das anbietet. Vor dem Klick auf „Link schicken“ steht der Text da. Der Link geht nur an
    eine hinterlegte oder von Ihnen bestätigte Handynummer und gilt für einen Termin. Das Anliegen wartet so lange unter „Später“. Wählt der Patient eine Zeit, ist es erledigt; wählt er keine
    oder kommt die SMS nicht an, steht es rot markiert wieder unter „Neu“. „Rückgängig“ und später „Zurückziehen“ machen den Link ungültig.
  - Ohne Kalender, ohne eingetragene Terminzeiten oder ohne das Recht „kalender“ bleibt alles wie bisher.
- **Termin mitteilen** (neben „Termin geben“ heißt es „Anderen Termin mitteilen“): Tag und Uhrzeit eintragen, senden, erledigt. Liegt der Termin außerhalb der Sprechzeiten, steht ein Hinweis da. Der Grund steht nie in der Nachricht; eingetragen wird der Termin weiter in T2med.
- **Nicht erreicht:** „In 1 Stunde noch mal“, „Morgen“ oder eine SMS „Wir haben versucht, Sie zu erreichen“. Am Anliegen steht „2-mal versucht, zuletzt 10:12 Anna“. Nach einem Rückruf ohne Antwort fragt Praxisherz von selbst.
  Alle drei Texte stehen unter Praxis → Texte und Signatur.
- **Wer ist gerade dran:** Die Liste aktualisiert sich alle paar Sekunden selbst; „Anna ruft an“ und „Anna hat es offen“ stehen an der Zeile und im Anliegen. Was Sie gerade tippen, bleibt stehen.
- **Rückfragen antippen:** „Arzt fragen“ bietet häufige Fragen zum Antippen. Die Antwort bestimmt den nächsten Schritt: „Ja, bitte ausstellen“ macht „SMS: Rezept ist fertig“ zum grünen Knopf,
  „Nein, erst Termin“ einen Text mit der Bitte um einen Termin, „Bitte zurückrufen“ den Rückruf. Fragen und Kurzantworten ändern Sie unter Einstellungen → Anliegen → Rückfragen.
- **Ich rufe selbst an:** Antwortet die Ärztin so, steht das Anliegen oben unter „Meine Rückrufe“ mit „Anrufen“ und „Erledigt“. Ist es am nächsten Praxistag noch offen, erinnert die Startseite.
  Am Handy ruft ein Tipp auf die Nummer an. Fehlt die Ärztin, kann die Vertretung den Rückruf übernehmen.
- **Telefon ausgefallen:** Läuft die Anlage oder die Leitung länger als etwa zwei Minuten nicht, steht das bei allen mit Zugang zum Telefon rot unter „Jetzt wichtig“ – beim Admin mit dem Weg zur richtigen Seite.
- **Ansage bei Schließungen:** Unter Praxis → Öffnungszeiten steht an jeder Schließung, ob die Telefonansage fertig ist, mit „Anhören“; daneben Homepage und Google. Fehlt etwas, erinnert die Startseite zwei Praxistage vorher.
- **Anruf vor dem Termin** (Vorgabe aus, eingeschaltet im Modul Kalender): Das Telefon ruft Patienten ohne SMS und E-Mail an, fragt nach dem Geburtsdatum und sagt dann Tag und Uhrzeit. Taste 1 bestätigt, 2 wünscht einen anderen Termin, 3 sagt ab.
- **Löschfristen:** einstellbar unter Einrichtung → Übersichten, fast alle auch „unbegrenzt“. Vorgabe: Erledigte Anliegen und Papierkorb 7 Tage, Aufnahmen 14 Tage ab dem Anruf (nicht in der Datensicherung), Wahlprotokoll 30 Tage (höchstens 365), Statistik 24 Monate, kurzer Verlauf je Patient 12 Monate. Die Listen zeigen die letzten 1.000 erledigten oder gelöschten Anliegen. Ist nicht klar, welche Frist gilt, wird nichts gelöscht.
- **Protokoll der Anmeldungen:** Welches Telefon sich wann an der Anlage angemeldet hat, bleibt 2 Tage und nur im Arbeitsspeicher (höchstens 5 MB; nach einem Neustart des Servers leer). Warnungen und Fehler bleiben 7 Tage gespeichert.
- **Statistik:** Anrufe je Tag, Anliegen, angenommene Anrufe, Wartezeit, Zeiten mit den meisten Anrufen – ohne Nummern und Namen.
- **T2med:** Patienten suchen und die Akte am Arbeitsplatz öffnen.
- **Einstellungen:** links die Themen (Übersicht, Telefone, Warteschlange, Ansagen und Sprachmenü, Rückrufe, Anliegen, In die Akte, Leitungen) mit farbigem Punkt für den Zustand, rechts immer nur ein Teil; weitere Teile eines Themas stehen darüber als Reiter. „Übersicht“ zeigt, was noch fehlt, je mit einem Knopf zur richtigen Stelle. Der Sprachablauf zeigt den Weg eines Anrufs als Kette von Bausteinen. Admins können hängende Gespräche unter „Zustand der Anlage“ beenden.

## Was man braucht

- SIP-Leitung eines Anbieters und SIP-Telefone (z. B. Snom).
- Firewall (wird vom Modul angemeldet): Telefone 5060/UDP und Einrichtung 8780/TCP im Praxisnetz, Anbieter 5070/UDP und Sprache 12000–12999/UDP nach außen.
- Für die Spracherkennung genug Arbeitsspeicher und Speicherplatz (Modelle werden auf Wunsch nachgeladen).

## Einrichten

1. Unter Einrichtung → Module „Telefon“ installieren.
2. Telefon → Einstellungen: „Übersicht“ nennt, was noch fehlt. Unter „Leitungen“ die Leitung eintragen und unter „Anrufe von außen“ zuordnen, unter „Telefone“ die Telefone anlegen.
3. Optional: unter „Ansagen und Sprachmenü“ → „Stimme“ das Sprachmenü einschalten; „Ablauf“ zeigt den Weg eines Anrufs als Kette von Bausteinen (Zeiten, Ansagen, Tasten, Wartemusik), „Aufnahme“ die Spracherkennung.

## Rechte

Vergeben unter Einrichtung → Benutzer und Gruppen (je Gruppe, einzelne Benutzer abweichend). Admins des Moduls dürfen alles.

- **Zustand der Anlage ansehen** (`status`)
- **Namen der Telefone und Warteschlange ändern** (`nebenstellen`)
- **aufgesprochene Anliegen (Rezept, Termin, Rückruf …) lesen und erledigen** (`vorgaenge`)
- **Anliegen zur Rücksprache bekommen und zurückschicken (Ärzte)** (`ruecksprache`)
- **Live-Übersicht der Anrufe sehen (wer wartet, wer telefoniert)** (`anrufe`)
- **Eigenes Telefon (am Arbeitsplatz) an der Warteschlange an- und abmelden** (`warteschlange`)
- **per Klick wählen und zurückrufen (eigenes Telefon klingelt zuerst)** (`waehlen`)
- **Telefone in den Rufgruppen Normal und ROT an- und abmelden** (`rufgruppen`)
- **Zeiten, Ansagetexte und Menütasten des Sprachmenüs ändern** (`sprachmenue`)
- **Patienten im Telefonbuch suchen und Akte in T2med öffnen** (`patienten`)

Das Telefonbuch selbst (Patienten, feste Nummern, Liste aus T2med einlesen, Ortsvorwahl) steht seit 0.1.0-beta.128 zentral unter **Praxis → Verzeichnis** (Recht der Basis „Patienten“); das Telefon liest es nur.
- **Anrufstatistik sehen (ohne Nummern und Namen)** (`statistik`)

## Telefonnummer am PC anklicken

Mit dem Praxisherz-Agent nimmt der PC Telefon-Links (`tel:`) an, zum Beispiel „Anrufen“ in T2med: Das Telefon, das dem PC zugeordnet
ist (Einrichtung → Arbeitsplätze, Reiter „PCs“), wählt sofort. Unter Windows wählen Sie beim ersten Klick einmal „Praxisherz“ und „Immer“.
Hat der PC kein Telefon, öffnet sich die Seite des Telefons mit der Nummer im Wählfeld. Das Telefon geht beim Wählen vom PC selbst an
(Lautsprecher oder Headset); wer das nicht möchte, schaltet es je Telefon unter Einstellungen → Telefone ab.

**Fenster am Herz-Symbol neben der Uhr (Windows, Linux, macOS):** Ein Klick (Linux und macOS: „Letzte Anrufer und Wählen …“ im Menü) zeigt oben, ob
alles in Ordnung ist – sonst nur das, was nicht stimmt; „Details“ klappt den Rest auf. Darunter wählen Sie mit „Name oder Nummer“ und Enter über das
Telefon des PCs und sehen die letzten Anrufer mit rotem Herz (Akte in T2med), grünem Herz (Patient in Praxisherz) und Hörer (Rückruf). Haben mehrere
Patienten dieselbe Nummer, zeigt „2 ▾“ sie mit eigenen Herzen. Ganz unten melden Sie das Telefon dieses PCs an der Warteschlange an oder ab. Das Feld findet nur Anrufer des Tages und feste Einträge; für andere Patienten öffnet „In Praxisherz suchen“ die Seite mit Anmeldung. Namen und
Nummern liegen nur im Speicher, solange das Fenster offen ist; bei Bildschirmsperre und Sichtschutz schließt es. Es braucht keine Anmeldung: An PCs, die
Fremde sehen können, schalten Sie die Anrufer unter Einrichtung → Arbeitsplätze → „PCs“ (Spalte „Letzte Anrufer“) aus.

**Am Windows-PC ohne Link wählen:** Rechtsklick auf das Herz-Symbol neben der Uhr zeigt die Nummer aus der Zwischenablage und die
Favoriten (Einstellungen → Telefone → Am PC, bis zu 15, nur Einrichtungen). Oder die Nummer in einem beliebigen Programm markieren und
Strg + Alt + W drücken. Ein eigener Eintrag im Rechtsklick-Menü anderer Programme ist unter Windows nicht möglich.

**Antwort per E-Mail kam nicht an:** Kommt eine Antwort auf ein E-Mail-Anliegen als unzustellbar zurück, steht das rot am Anliegen und
als Hinweis; ein erledigtes Anliegen liegt dann wieder unter „Neu“. Antworten erscheinen beim Patienten im selben Gesprächsverlauf.

## Hot Desking

Unter „Anrufe“ lässt sich jedem Arbeitsplatz ein Telefon zuordnen. Wer sich dort anmeldet, wählt von selbst mit diesem Telefon; den Arbeitsplatz wählt jede Person einmal unter „Mein Konto“.

Klingelt dieses Telefon, auch bei einem Anruf aus der Warteschlange, zeigt der Praxisherz-Agent am PC rechts unten ein kleines Fenster mit „In T2med öffnen“ und „In Praxisherz öffnen“; haben mehrere Patienten dieselbe Nummer, stehen alle zur Auswahl. Es erscheint auch bei unbekannter Nummer. Ist der Rechner selbst das Telefon, stehen „Annehmen“ und „Ablehnen“ immer da, solange das Telefonfenster offen ist; am Tischtelefon gibt es „Ablehnen“ und – nach der Probe unter Einstellungen → Telefone → Annehmen am PC – „Annehmen“. Ausschalten unter Einstellungen → In die Akte → Akte des Anrufers am PC.

## Stand

Im Praxisalltag erprobt und im produktiven Einsatz. Was sich je Version geändert hat, steht in den [Release-Notizen](RELEASE.md). Alle Bilder zeigen erfundene Beispieldaten.
