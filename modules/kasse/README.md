# Kasse – Modul von Praxisherz

Kassieren in der Hausarztpraxis: Kartenzahlung am SumUp-Terminal, bar oder per Überweisung mit QR-Code – für Rechnungen aus T2med
und für IGeL- und GOÄ-Leistungen ohne T2med-Rechnung.

Aktuelle Version und Änderungen: [Release-Notizen](RELEASE.md) (Zweig `beta`). Teil von [Praxisherz](../../README.md); Basis und andere Module stehen dort.

![kasse-start](../../docs/screenshots/kasse-start.png)

![kasse-igel](../../docs/screenshots/kasse-igel.png)

![kasse-goae](../../docs/screenshots/kasse-goae.png)

![kasse-vorgaenge](../../docs/screenshots/kasse-vorgaenge.png)

![kasse-einstellungen](../../docs/screenshots/kasse-einstellungen.png)

![kasse-ablage](../../docs/screenshots/kasse-ablage.png)

![weg-der-rechnung](../../docs/screenshots/weg-der-rechnung.png)

## Was es kann

- **Startseite:** links die Rechnungen aus T2med (Filter offen, bezahlt, zurückgestellt, alle; Namenssuche; die neueste ist vorgewählt), rechts die Kasse.
  Aus T2med öffnet sich dieselbe Seite mit dem Patienten in der Patientenkarte.
- **Rechnungseingang:** In T2med auf den Drucker „vKasse“ drucken – die Kasse liest Nummer, Datum, Betrag und Patient (auch per Texterkennung).
  Nicht erkannte Rechnungen lassen sich anhand von Bildausschnitten nachbearbeiten.
- **Rechnungsvorlagen:** Für weitere Rechnungsformate aus nicht erkannten Rechnungen eine Vorlage anlegen – auf der Seitenvorschau ein Rechteck um
  jeden Wert ziehen, testen, speichern. Vorlagen lassen sich ändern und löschen.
- **Bezahlen:** Karte (SumUp), bar, Überweisung mit EPC-QR-Code, „Patient zahlt später“; Beleg per Bondrucker, E-Mail oder Post (Letterxpress, Drucker „vBriefversand“). Auf Wunsch druckt der Bondrucker die Quittung von selbst – einstellbar getrennt für Bar- und Kartenzahlung.
- **IGeL und GOÄ:** Leistungskatalog mit Gruppen, Suche nach Ziffer oder Namen im amtlichen GOÄ-Verzeichnis; beim Anlegen genügt der Endpreis,
  der Faktor wird nach § 5 GOÄ errechnet. Laborziffern mit H1–H4 werden automatisch auf den Höchstwert (3541.H usw.) begrenzt.
  Leistungen mit „Unterschrift erforderlich“ führen per Knopf zur Signatur; ohne eingegangene Unterschrift kassiert die Kasse nur nach Rückfrage; wer bestätigt, wird mit Namen an der Zahlung und unter Vorgänge vermerkt.
- **Rechnungsversand:** Rechnungen aus dem Eingang per Post (auf Wunsch mit Duplikat) oder per E-Mail – als verschlüsseltes PDF oder ZIP-Datei mit Passwort;
  das Passwort kommt per SMS oder ist das Geburtsdatum. Der Versandweg wird je Patient gemerkt; mehrere angehakte Rechnungen gehen im Sammelversand nach diesen Regeln hinaus.
  Wählt der Patient den Weg im Modul Fragebogen oder am Unterschriftenpad (Modul Signatur), ist das die Voreinstellung.
- **Vorgänge:** Tag, Woche, Monat, Jahr mit Filtern, Abhaken in T2med, Storno (eigene Stornonummer), Excel-Liste für die Steuerberatung.
- **Ablage:** Rechnungen als PDF in einen Ordner auf dem Netzwerkspeicher (z. B. `Rechnungen/{jahr}/{monat}`).
- **Buchhaltung:** am Monatsersten automatisch eine DATEV-Datei (Buchungsstapel für die Steuerkanzlei, auf Wunsch im Netzwerkspeicher), Lexware Office bekommt jede Zahlung sofort als Beleg (mit PDF, wenn gewünscht). Monatskacheln zeigen den Stand; Patientennamen werden nur mitgeschickt, wenn es eingeschaltet ist.

## Was man braucht

- SumUp-Konto und Kartenterminal (Solo) für Kartenzahlungen; Bondrucker (z. B. Epson TM-m30III) für Belege.
- Verbindungen der Basis (Praxis → Verbindungen): T2med, E-Mail, Letterxpress, Netzwerkspeicher – je nachdem, was genutzt wird.
- Praxisherz-Agent auf den Arbeitsplätzen (virtuelle Drucker „vKasse“ und „vBriefversand“, Aufruf aus T2med `praxisherz-kasse://`).

## Einrichten

1. Unter Betrieb → Module die Kasse installieren.
2. Kasse → Zahnrad (Einstellungen): die Punkte der Einrichtung von oben nach unten erledigen, Rotes zuerst; die rote Zahl am Zahnrad zeigt, was noch offen ist.
3. In T2med den Aufruf der Kasse eintragen (Adresse steht unter Praxis → Verbindungen → T2med).

## Rechte

Vergeben unter Praxis → Benutzer und Gruppen (je Gruppe, einzelne Benutzer abweichend). Admins des Moduls dürfen alles.

- **Kartenzahlung und Barzahlung aus T2med** (`kassieren`)
- **T2med-Rechnungen in den Vorgängen abhaken** (`paid`)
- **Rechnungseingang, Nachbearbeitung, Rechnungsvorlagen und Löschen von Rechnungen** (`inbox`)
- **Rechnungen per Post oder E-Mail versenden, auch Sammelversand** (`letter`)
- **Leistungen und GOÄ-Positionen bearbeiten** (`catalog`)
- **Excel-Export der Vorgänge und DATEV-Dateien herunterladen** (`export`)
- **Rechnungen stornieren** (`storno`)
- **Monats- und Jahresansicht der Vorgänge** (`periods`)

## Stand

Vorabversion im Zweig `beta`. Was schon auf echter Hardware geprüft ist und was noch nicht, steht in den [Release-Notizen](RELEASE.md). Alle Bilder zeigen erfundene Beispieldaten.
