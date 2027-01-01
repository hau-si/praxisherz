# Kasse – Modul von Praxisherz

Kassieren in der Arztpraxis: Kartenzahlung am SumUp-Terminal, bar oder per Überweisung mit QR-Code – für Rechnungen aus T2med
und für IGeL- und GOÄ-Leistungen ohne T2med-Rechnung.

Aktuelle Version und Änderungen: [Release-Notizen](RELEASE.md) (Zweig `beta`). Teil von [Praxisherz](../../README.md); Basis und andere Module stehen dort.

![kasse-start](../../docs/screenshots/kasse-start.png)

![kasse-igel](../../docs/screenshots/kasse-igel.png)

![kasse-goae](../../docs/screenshots/kasse-goae.png)

![kasse-vorgaenge](../../docs/screenshots/kasse-vorgaenge.png)

![kasse-einstellungen](../../docs/screenshots/kasse-einstellungen.png)

![kasse-ablage](../../docs/screenshots/kasse-ablage.png)

![weg-der-rechnung](../../docs/screenshots/weg-der-rechnung.png)

![kasse-versand-mail](../../docs/screenshots/kasse-versand-mail.png)

![kasse-versand-post](../../docs/screenshots/kasse-versand-post.png)

![kasse-sammelversand](../../docs/screenshots/kasse-sammelversand.png)

## Was es kann

- **Startseite:** links die Rechnungen aus T2med (Filter offen, bezahlt, zurückgestellt, alle; Namenssuche; die neueste ist vorgewählt), rechts die Kasse. Ohne Patienten aus T2med steht oben die gemeinsame Patientenwahl (Praxis → Verzeichnis oder von Hand); sie öffnet die freie Eingabe mit Name und Geburtsdatum.
  Aus T2med öffnet sich dieselbe Seite mit dem Patienten in der Patientenkarte.
- **Rechnungseingang:** In T2med auf den Drucker „vKasse“ drucken – die Kasse liest Nummer, Datum, Betrag und Patient (auch per Texterkennung).
  Nicht erkannte Rechnungen lassen sich anhand von Bildausschnitten nachbearbeiten.
- **Rechnungsvorlagen:** Für weitere Rechnungsformate aus nicht erkannten Rechnungen eine Vorlage anlegen – auf der Seitenvorschau ein Rechteck um
  jeden Wert ziehen, testen, speichern. Vorlagen lassen sich ändern und löschen.
- **Bezahlen:** An der Rechnung liegen „Karte“ (mit Betrag), „Bar“, „Überweisung“, „Rechnung drucken“ und „Verschicken“ direkt nebeneinander, jeweils ein Klick (bar mit einer Rückfrage). Karte über SumUp, Überweisung mit EPC-QR-Code; Beleg per Bondrucker, E-Mail oder Post (Letterxpress, Drucker „vBriefversand“). Auf Wunsch druckt der Bondrucker die Quittung von selbst – einstellbar getrennt für Bar- und Kartenzahlung.
- **Rechnung vorher oder danach drucken:** „Rechnung drucken“ druckt das Original sofort, wenn der Patient es schon vor dem Bezahlen möchte; nach der Zahlung wird es dann nicht noch einmal gedruckt. Ohne Klick druckt die Kasse nach der Zahlung von selbst (wenn so eingestellt); der Haken „Rechnung nach der Zahlung drucken“ ändert das für diese Rechnung. Vor einem zweiten Ausdruck fragt die Kasse nach. Was nach der Zahlung von selbst gedruckt wird, steht unter Einstellungen → Drucken; welche Zahlungsart vorgewählt ist und ob die Kasse danach von selbst zur nächsten offenen Rechnung geht, unter Einstellungen → Bezahlen.
- **E-Mail-Adresse für den Beleg:** Die Adresse aus dem Verzeichnis ist vorgeschlagen. Eine andere speichert „Adresse beim Patienten speichern“ mit einem Klick; eine vorhandene wird nur nach Rückfrage ersetzt. Eine Einwilligung in den Versand entsteht daraus nicht.
- **IGeL und GOÄ:** Leistungskatalog mit Gruppen, Suche nach Ziffer oder Namen im amtlichen GOÄ-Verzeichnis; beim Anlegen genügt der Endpreis,
  der Faktor wird nach § 5 GOÄ errechnet. Laborziffern mit H1–H4 werden automatisch auf den Höchstwert (3541.H usw.) begrenzt.
  Leistungen mit „Unterschrift erforderlich“ führen per Knopf zur Signatur; ohne eingegangene Unterschrift kassiert die Kasse nur nach Rückfrage und nennt die Leistung, für die noch ein Dokument fehlt (bei zwei Verträgen zählt der erste nicht für den zweiten); wer bestätigt, wird mit Namen an der Zahlung und unter Vorgänge vermerkt.
- **Zusatzwerte zur Blutabnahme** (IGeL → Zusatzwerte zur Blutabnahme, Recht `catalog`): Pakete aus Laborwerten, die Patienten auf eigenen Wunsch dazunehmen. 27 Pakete sind mitgeliefert (ändern, kopieren, ziehen, löschen, auf den Vorschlag zurücksetzen).
  Auf die Rechnung der Praxis kommen nur Werte des Basislabors (GOÄ 3550 bis 3621, Höchstwert 3541.H); für alles andere stellt das Labor die Rechnung, der Betrag ist ein Richtwert und steht nie in einer Summe. Alter und Geschlecht bestimmen, wer ein Paket sieht; Beratung (Nr. 1) und Blutabnahme (Nr. 250) sind je Versicherung einstellbar.
  Unter „Texte“ stehen alle Sätze für den Patienten, unter „Vorschau“ lässt sich die Auswahl samt Summe ausprobieren. „Wer sieht was“ ordnet sie dem Grund der Blutabnahme zu (sieben Anlässe mitgeliefert, eigene möglich; ziehen, „+ Paket“, zurücksetzen).
  Patienten sehen die Pakete im Fragebogen „Blutabnahme“, sobald die Praxis ihn einschaltet; ihr Wunsch steht danach am Termin im Kalender. Je Anlass kann die Praxis eintragen, was sie immer abnimmt („Werte für die Kasse“); das steht nur auf der Laborliste im Kalender.
  Am Termintag öffnet der Kalender den Auftrag in der Kasse: Vertrag über das Modul Signatur (oder auf Papier mit Vermerk), dann Blutabnahme, dann gleich Karte oder bar, sonst „Rechnung drucken“. Ohne Unterschrift gibt es keine Zahlung; ab der Unterschrift gelten die vereinbarten Preise. Ein Storno gibt den Schritt wieder frei. Wurde ohne die Zusatzwerte abgenommen, sind Vertrag und Zahlung gesperrt.
  Name und Auswahl löscht die Kasse bei einer Absage sofort (wenn nichts bezahlt ist), sonst nach der Löschfrist (Vorgabe 90 Tage nach dem Termin); Rechnungen bleiben wie alle anderen.
- **Rechnungsversand:** Rechnungen aus dem Eingang per Post (auf Wunsch mit Duplikat) oder per E-Mail – als verschlüsseltes PDF oder ZIP-Datei mit Passwort;
  das Passwort kommt per SMS oder ist das Geburtsdatum. „Verschicken“ nimmt den gemerkten Weg des Patienten; ohne gemerkten Weg fragt die Kasse einmal und merkt sich die Antwort. Ohne schriftliche Einwilligung bleibt die Warnung vor einer E-Mail; mehrere angehakte Rechnungen gehen im Sammelversand nach diesen Regeln hinaus.
  Wählt der Patient den Weg im Modul Fragebogen oder am Unterschriftenpad (Modul Signatur), ist das die Voreinstellung; der hinterlegte Weg steht als Abzeichen am Patientennamen und ist vorgewählt.
  SMS gehen nur an der Form nach gültige Handynummern (Festnetz nie); auf Wunsch geht eine Rechnung per Post, wenn für das Passwort per SMS keine Handynummer da ist.
  Betreff und Text der E-Mail und die Signatur stehen unter Praxis → Texte und Signatur (aus Einstellungen → Rechnungsversand mit einem Klick).
- **Briefe zur Bestätigung:** Rechnungen, die in T2med auf „vBriefversand“ gedruckt werden, warten unter „Briefe“ mit Vorschau, Anschrift aus dem Adressfenster und Seitenzahl. „Verschicken“ (auch für mehrere auf einmal) schickt sie genau einmal hinaus, „Verwerfen“ lässt die Rechnung offen. Die Seitenleiste zählt mit; wartende Briefe löscht die Kasse nie von selbst. Wer weiter ohne Bestätigung verschicken will, schaltet sie unter Einstellungen → Versand → Letterxpress aus. „Per Post“ an einer Rechnung in der Kasse braucht keine zweite Bestätigung.
- **Rückgängig nach dem Verschicken:** Nach dem Klick wartet der Versand 10 Sekunden (einstellbar unter Praxis → Texte und Signatur). Unten steht je Auftrag eine Zeile „Rechnung 12 geht gleich per Post hinaus“ mit „Rückgängig“; Sie können sofort weiterarbeiten, auch mit der nächsten Rechnung. Wer die Kasse ganz verlässt, schickt ab. Eine Rechnung geht dabei nie doppelt hinaus, eine inzwischen stornierte gar nicht; klappt etwas nicht, bleibt die Meldung mit der Rechnungsnummer stehen.
- **„Geld ist da“:** Eine offene Überweisung bestätigen Sie, wenn das Geld auf dem Konto ist, auch Tage später: unter Vorgänge (Filter „Offen“) oder in der Einzelansicht der Startseite. Der Tag des Eingangs ist mit heute vorbelegt und änderbar (nicht vor der Rechnung). Rechnungsnummer und Rechnungsdatum bleiben, wie sie beim Ausstellen waren; gebucht wird am Tag des Eingangs; ist die DATEV-Datei dieses Monats schon erstellt, kommt ein Nachtrag. Den Akteneintrag schreibt die Kasse über den Weg, der noch geht (Device Flow, GDT); geht keiner, steht das als Hinweis dabei, und Sie tragen die Zahlung von Hand ein.
- **Rechnungsnummer sofort (IGeL, freie Eingabe):** Bei Überweisung steht die Nummer mit dem Ausstellen fest, auf der Rechnung, im Verwendungszweck und im QR-Code. Zahlt der Patient doch mit Karte oder bar, bleibt es dieselbe Rechnung mit derselben Nummer. Ändern sich Leistungen oder Betrag, bekommt die alte Rechnung ein Storno und die neue eine neue Nummer. Eine abgelehnte Kartenzahlung verbraucht keine Nummer. Im Verwendungszweck werden Umlaute und Sonderzeichen umschrieben, die Banken nicht weitergeben.
- **Stornieren:** Eigene und T2med-Rechnungen gleich, bei Karte, Bar und Überweisung (offen oder bezahlt): direkt nach der Zahlung in der Kassenansicht, in der Einzelansicht der Startseite (sieben Tage, offene Überweisungen immer) und ohne Frist unter Vorgänge. Die Stornorechnung hat eine eigene Nummer und lässt sich als PDF öffnen und auf dem Bondrucker drucken. Geld erstattet die Kasse nie von selbst. Steht der Vorgang in der T2med-Akte, schreibt die Kasse „storniert“ dazu (Device Flow oder GDT); geht das nicht, steht das als Hinweis dabei, und Sie tragen es von Hand ein.
- **Unterschriebene Verträge:** Hat der Patient in der Signatur oder im Fragebogen einen Vertrag über eine Leistung unterschrieben, steht über der Leistungsliste „Vertrag unterschrieben am …“, und die Leistung ist mit einem Klick gewählt. Steht der Betrag im Vertrag, fragt die Kasse vor dem Bezahlen nicht mehr nach der Unterschrift; ohne Betrag („(ohne Betrag)“) fragt sie weiter. Eine Unterschrift zählt für eine Behandlung; danach steht „bezahlt am …“ dabei. Gilt der Vertrag für alle Behandlungen eines Zeitraums (z. B. zehn Akupunktur-Sitzungen, einzeln bezahlt), steht „gilt bis …“ und „zuletzt bezahlt am …“ da, und die Kasse fragt bis dahin nicht noch einmal; der Betrag gilt je Behandlung. Kostet die Leistung inzwischen mehr als im Vertrag, fragt sie und nennt den Grund. Hat der Patient widerrufen: Papierkorb am Vertrag, „gilt nicht mehr“ (beendet auch einen Zeitraum sofort). Verträge über eine Behandlung sind 90 Tage gültig, einstellbar unter Einstellungen → „Zahlungsart und Ablauf“.
- **Noch in T2med buchen:** Reiter in den Vorgängen mit allen bezahlten T2med-Rechnungen ohne Haken, über alle Tage. Der Haken je Zeile wirkt sofort, „Rückgängig“ nimmt ihn zurück. Gebucht wird weiter von Hand in T2med. Abschaltbar unter Einstellungen → „In die Akte“.
- **Vorgänge:** Tag, Woche, Monat, Jahr mit Filtern, Abhaken in T2med (einzeln oder alle angekreuzten auf einmal, mit „Rückgängig“), Storno (eigene Stornonummer; danach lässt sich die Rechnung neu kassieren), Excel-Liste für die Steuerberatung.
- **Ablage:** Rechnungen als PDF in einen Ordner auf dem Netzwerkspeicher (z. B. `Rechnungen/{jahr}/{monat}`).
- **Buchhaltung:** am Monatsersten automatisch eine DATEV-Datei (Buchungsstapel für die Steuerkanzlei, auf Wunsch im Netzwerkspeicher), Lexware Office bekommt jede Zahlung sofort als Beleg (mit PDF, wenn gewünscht). Monatskacheln zeigen den Stand; Patientennamen werden nur mitgeschickt, wenn es eingeschaltet ist.

- **Aufrufe ohne Zahlung:** Wurde ein Patient nur aufgerufen und nie eine Zahlung begonnen, löscht die Kasse den Aufruf (Name, Geburtsdatum, Anschrift) nach der Löschfrist (Vorgabe 90 Tage). Alle Fristen stehen in `fristen.json` und werden nur unter Einrichtung → Übersichten eingestellt; fehlen die Angaben der Basis, löscht die Kasse nichts. Zahlungen, auch gescheiterte und stornierte, und Aufrufe mit Unterschrift bleiben.
- **Zahlung ohne Aufruf aus der Akte:** Nach Freigabe durch T2med trägt die Kasse auch Zahlungen zu nur gedruckten Rechnungen in die Akte ein (Einstellung, nutzt die Anmeldung der Basis; Name und Geburtsdatum müssen in T2med eindeutig passen).
- **Weg in die Akte:** Aufruf aus T2med (FHIR, bis 4 Stunden), sonst Device Flow (nur mit Freigabe durch T2med), sonst GDT – je nachdem, was unter Einrichtung → T2med → Zugang je Modul an ist. Eine bezahlte, noch nicht eingetragene Rechnung bleibt dafür 8 Stunden länger erreichbar.
- **Versandwunsch aus Praxis → Verzeichnis:** Rechnungen gehen nach dem Wunsch des Patienten im Verzeichnis der Basis. Per E-Mail ohne schriftliche Einwilligung (Fragebogen, Unterschrift am Pad) nur nach einer Warnung; das wird als mündliche Zustimmung mit Ihrem Namen vermerkt.

## Was man braucht

- SumUp-Konto und Kartenterminal (Solo) für Kartenzahlungen; Bondrucker (z. B. Epson TM-m30III) für Belege.
- Mehrere Kassenplätze: Hat ein PC einen eigenen Drucker (Einrichtung → Arbeitsplätze → „Drucker je PC“), kommen Beleg und Rechnung dort heraus. Quittung und Rechnung, die nach der Zahlung von selbst drucken, kommen an dem PC, an dem die Zahlung begann – auch wenn ein anderer sie abschließt.
- Verbindungen der Basis (Einrichtung → Verbindungen): E-Mail, SMS, Letterxpress, Netzwerkspeicher – je nachdem, was genutzt wird; dazu die T2med-Anbindung (Einrichtung → T2med).
- Praxisherz-Agent auf den Arbeitsplätzen (virtuelle Drucker „vKasse“ und „vBriefversand“, Aufruf aus T2med `praxisherz://?aktion=kasse`).

## Einrichten

1. Unter Einrichtung → Module die Kasse installieren.
2. Kasse → Zahnrad (Einstellungen): die Punkte der Einrichtung von oben nach unten erledigen, Rotes zuerst; die rote Zahl am Zahnrad zeigt, was noch offen ist. Links stehen acht Themen: Überblick, Bezahlen, Drucken, Rechnungen aus T2med, In die Akte, Eigene Rechnungen, Versand, Buchhaltung.
3. Den Einstieg „Kasse“ legt T2med im Eintrag „Praxisherz“ an (Adresse steht unter Einrichtung → T2med → Drittanbieter). In der Funktionsleiste von T2med eine Schaltfläche dafür anlegen.

## Rechte

Vergeben unter Einrichtung → Benutzer und Gruppen (je Gruppe, einzelne Benutzer abweichend). Admins des Moduls dürfen alles.

- **Kartenzahlung und Barzahlung aus T2med** (`kassieren`)
- **T2med-Rechnungen in den Vorgängen abhaken** (`paid`)
- **Rechnungseingang, Nachbearbeitung, Rechnungsvorlagen und Löschen von Rechnungen** (`inbox`)
- **Rechnungen per Post oder E-Mail versenden, auch Sammelversand und Briefe bestätigen** (`letter`)
- **Leistungen und GOÄ-Positionen bearbeiten** (`catalog`; jede Änderung steht mit Anmeldename im Protokoll)
- **Excel-Export der Vorgänge und DATEV-Dateien herunterladen** (`export`)
- **Rechnungen stornieren** (`storno`; nötig für bezahlte Rechnungen; eine noch offene, unbezahlte Überweisung storniert überall auch, wer kassieren darf)
- **Monats- und Jahresansicht der Vorgänge** (`periods`)

## Stand

Im Praxisalltag erprobt und im produktiven Einsatz. Was sich je Version geändert hat, steht in den [Release-Notizen](RELEASE.md). Alle Bilder zeigen erfundene Beispieldaten.
