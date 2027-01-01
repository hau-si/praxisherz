# Signatur – Modul von Praxisherz

Verträge, Aufklärungen und Datenschutzerklärungen am Unterschriftenpad unterschreiben lassen – das unterschriebene PDF kommt in die Akte in T2med.

Aktuelle Version und Änderungen: [Release-Notizen](RELEASE.md) (Zweig `beta`). Teil von [Praxisherz](../../README.md); Basis und andere Module stehen dort.

![signatur-vorgaenge](../../docs/screenshots/signatur-vorgaenge.png)

![signatur-editor](../../docs/screenshots/signatur-editor.png)

![signatur-pads](../../docs/screenshots/signatur-pads.png)

![signatur-software](../../docs/screenshots/signatur-software.png)

## Was es kann

- **Erklärungen für Team und Praktikum:** Vorlage „Schweigepflicht und Datenschutz“ (Art „Team und Praktikum“), ausgelöst im Modul Personal; das unterschriebene PDF geht in die Akte im Modul Personal, nie nach T2med.
- **Vorgang anlegen:** Patient aus T2med – oder ohne Aufruf oben im Verzeichnis (Praxis → Verzeichnis) suchen (Name, Geburtsdatum, Patientennummer) bzw. von Hand eingeben; mit Patientennummer öffnet ein Klick die Akte, und wenn in der Basis der Device Flow für die Signatur eingeschaltet ist (Einrichtung → T2med → Zugang je Modul), landet das PDF trotzdem in T2med. Dokument wählen, an das Pad am Arbeitsplatz senden; die Live-Ansicht zeigt, was der Patient gerade sieht.
  Dokumente lassen sich vor der Unterschrift (Exemplar zum Mitlesen, sofort per Klick) und danach (unterschrieben, auf Wunsch von selbst) am Praxisdrucker drucken.
  Hat ein PC einen eigenen Drucker (Einrichtung → Arbeitsplätze → „Drucker je PC“), druckt der unterschriebene Vertrag an dem PC, an dem der Vorgang begann.
- **Vorgänge:** links die Liste mit Reitern, Suche und Filtern; abgeschlossene Vorgänge archivieren, abgebrochene löschen. Rückfragen (z. B. vor dem Löschen) erscheinen direkt am Knopf.
  Die Seite „Vorgänge“ zeigt Tag, Woche, Monat, Jahr oder alle, mit Filtern zum Antippen und Suche beim Tippen.
- **Nicht in der Akte:** Kommt ein unterschriebenes Dokument nicht in T2med an, steht das rot auf der Startseite. Ein Klick führt zur Liste mit dem Grund und „Erneut ablegen“; haben Sie das PDF selbst abgelegt, vermerken Sie das mit dem Haken (lässt sich zurücknehmen).
- **Editor:** Dokumente aus Bausteinen – Text mit Platzhaltern (`{{patient}}`, `{{geburtsdatum}}`, `{{leistungen}}` …), Patientendaten, Ankreuzfeld,
  Einzel- und Mehrfachauswahl, Aufzählung, Bild, Trennlinie, Seitenumbruch; Vorschau wie am Pad. Favoriten, Gruppen, Export und Import von Vorlagen.
- **Verträge für Leistungen der Kasse:** Im Editor unter „Für Leistung“ die Leistung aus der Liste der Kasse suchen und den Betrag eintragen. Nach der Unterschrift zeigt die Kasse den Vertrag beim Patienten an, und die Leistung ist dort mit einem Klick gewählt – auch wenn der Vorgang nicht aus der Kasse kam. Als Unterschrift für die Zahlung zählt er nur, wenn der Betrag im Text steht. „Gilt für“: eine Behandlung oder alle Behandlungen innerhalb von 1, 3, 6, 12 oder 24 Monaten ab der Unterschrift (für Serien, die einzeln bezahlt werden; der Betrag gilt je Behandlung). Der Zeitraum muss im Text stehen, am einfachsten mit „Zeitraum in den Text einfügen“ (`{{gilt_bis}}`). Wird der Vorgang abgebrochen oder vor der Ablage gelöscht, zählt er auch dort nicht mehr. Frühere Namen und Ziffern (Weitere Einstellungen) gelten weiter.
- **Zusätzliche Laborwerte:** mitgeliefertes Muster für den Vertrag vor der Blutabnahme, mit Posten und Summe der Praxis und getrennt davon den Werten, die das Labor berechnet (`{{laborwerte}}`). Berechnet das Labor nichts, fällt dieser Absatz weg. Die Kasse schickt es (höchstens 60 Zeilen); bitte vor Gebrauch prüfen und anpassen.
- **Mehr:** zweite Unterschrift (z. B. Ärztin), Sprachfassungen mit Übersetzung, Einwilligungen mit Gültigkeit, Vorlage je IGeL-Leistung aus der Kasse (ist eine hinterlegt, geht sie ohne weiteren Klick ans Pad; passen mehrere, stehen sie zur Wahl).
- **QR-Code eines Fragebogens:** Das Modul Fragebogen kann einen QR-Code auf dem Pad zeigen, den der Patient mit dem Handy scannt („Fertig“ am Pad oder „Vom Pad nehmen“ im Modul Fragebogen beendet die Anzeige;
  ein Vorgang der Signatur hat immer Vorrang).
- **Einstellungen** im einheitlichen Aufbau: links die Themen (Unterschriftenpad mit Pads und Pad-Software, Einwilligungen, Drucken, In die Akte), rechts immer nur ein Thema.
- **Stiftdaten im PDF (ab Werk an, abschaltbar):** Die biometrischen Stiftdaten liegen verschlüsselt im unterschriebenen PDF und bleiben so lange wie das Dokument. Öffnen lassen sie sich nur mit dem Schlüssel vom
  Schlüsselblatt der Sicherung, unter Einstellungen → Stiftdaten im PDF; PDF und Schlüssel bleiben dabei im Browser. Die Datensicherung muss eingerichtet sein. Bitte mit der Datenschutzberatung klären.
- **Löschfristen** (`fristen.json`): abgeschlossene und abgebrochene Vorgänge 30 Tage, Einwilligungen 1 Jahr nach ihrem Ablauf; einstellbar unter Einrichtung → Übersichten. Lesbare Stiftdaten gehen immer spätestens nach 30 Tagen, auch wenn der Vorgang länger bleibt.
- **Rechnungsversand:** Eine Auswahlfrage kann festlegen, wie der Patient Rechnungen bekommt (Brief, Brief mit Duplikat, E-Mail mit Passwort per SMS oder Geburtsdatum; eine Möglichkeit lässt sich vorbelegen); die Kasse übernimmt die Wahl als Voreinstellung.
- **Ablage:** PDF und auf Wunsch ein Akteneintrag in T2med; Start aus der Kasse gibt das Dokument an die Kasse zurück, die es ablegt. Nach Freigabe durch T2med auch nach mehr als 4 Stunden (Einstellung für Admins, nutzt die Anmeldung der Basis ohne Aufruf aus der Akte).
- **Weg in die Akte:** Aufruf aus T2med (FHIR, bis 4 Stunden), sonst Device Flow (nur mit Freigabe durch T2med), sonst GDT – je nachdem, was unter Einrichtung → T2med → Zugang je Modul an ist. Der Weg steht am Vorgang, wenn es nicht der einfache war.
- **Neue Kontaktdaten in T2med:** Ohne gültigen Aufruf aus T2med (oder bei Ablage per GDT) steht eine neue Handynummer oder E-Mail-Adresse an der Patientenkarte zum Übernehmen; „Nein“ gilt für diesen Wert auch in den anderen Modulen und auch für die Übernahme von selbst nach der Unterschrift.
- **Versand und Einwilligung:** Die Vorlage „Versand und Einwilligung (Muster)“ fragt am Pad nach Rechnungen, Dokumenten und der Einwilligung in den Versand per E-Mail; nach der Unterschrift geht alles ins Verzeichnis der Basis (Praxis → Verzeichnis) und gilt dort als schriftlich.
- **Auskunft an Angehörige:** Im Verzeichnis der Basis (Praxis → Verzeichnis) beim Patienten auf „Am Pad unterschreiben lassen“ klicken: Die Vorlage „Auskunft an Angehörige (Muster)“ kommt mit Person, Verhältnis, Umfang und
  Gültigkeit ans Pad. Das unterschriebene PDF steht danach von selbst im Verzeichnis und geht wie jedes Dokument in die Akte. Den Mustertext bitte vor dem Einsatz prüfen lassen.

## Was man braucht

- Unterschriftenpad signotec Delta (oder Alpha) mit Netzwerkanschluss (Ethernet/PoE), ein Pad je Arbeitsplatz.
- Die Pad-Software von signotec (signoPAD-API für Linux) lädt ein Admin selbst als ZIP hoch; sie wird nicht mitgeliefert.
- T2med-Anbindung (Einrichtung → T2med; Einstieg `praxisherz://?aktion=signatur` im Eintrag „Praxisherz“), für Übersetzungen die Verbindung „Übersetzung“ (Einrichtung → Verbindungen).

## Einrichten

1. Unter Einrichtung → Module die Signatur installieren.
2. Signatur → Einstellungen → Unterschriftenpad: Pad-Software hochladen, Pads eintragen (Suche im Netzwerk, Anleitung für das Servicemenü des Pads).
3. Eigene Dokumente im Editor anlegen oder die Mustervorlagen anpassen.

## Rechte

Vergeben unter Einrichtung → Benutzer und Gruppen (je Gruppe, einzelne Benutzer abweichend). Admins des Moduls dürfen alles.

- **Vorgänge anlegen, ansehen und abbrechen** (`vorgaenge`)
- **Vorlagen und Vertragstexte ändern** (`vorlagen`)

## Stand

Im Praxisalltag erprobt und im produktiven Einsatz. Was sich je Version geändert hat, steht in den [Release-Notizen](RELEASE.md). Alle Bilder zeigen erfundene Beispieldaten.
