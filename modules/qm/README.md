# Qualitätsmanagement – Modul von Praxisherz

QM-Handbuch der Praxis: Dokumente schreiben oder aus Word übernehmen, vidieren, den Mitarbeitenden zur Kenntnis vorlegen und das Lesen bestätigen lassen.

Aktuelle Version und Änderungen: [Release-Notizen](RELEASE.md) (Zweig `beta`). Teil von [Praxisherz](../../README.md); Basis und andere Module stehen dort.

![qm-lesemappe](../../docs/screenshots/qm-lesemappe.png)

![qm-handbuch](../../docs/screenshots/qm-handbuch.png)

![qm-dokument](../../docs/screenshots/qm-dokument.png)

![qm-editor](../../docs/screenshots/qm-editor.png)

![qm-import](../../docs/screenshots/qm-import.png)

![qm-befragung](../../docs/screenshots/qm-befragung.png)

## Was es kann

- **Meine Lesemappe:** was mir vorgelegt wurde (mit Frist), was ich vidieren soll, was fällig ist, meine Entwürfe. Die Zahl der Dokumente zum Lesen steht auch in „Mein Tag“ des Moduls Aufgaben.
- **Handbuch:** ein Baum mit Ordnern und ihren Dokumenten, Tags, Sofortsuche nach Namensschnipseln und Volltextsuche, Vorschau rechts; Lesestand je Dokument. Dokumente und Ordner lassen sich in andere Ordner ziehen (oder über „Verschieben nach …“ wählen), mit „Rückgängig“. Das kleine „+“ an jedem Ordner legt dort ein Dokument oder einen Unterordner an oder importiert Dateien.
- **Dokument:** gültige Fassung und Entwurf getrennt; Änderungen der neuen Fassung sind markiert; „gelesen und verstanden“ bestätigen; Druck.
- **Editor:** Überschriften, Listen, Checklisten, Tabellen, Bilder; Gerüste für häufige Dokumente (Notfallplan, Hygiene, Datenschutz, Teambesprechung …).
- **Import:** Word-Dateien (.docx) oder ein ZIP samt Ordnern als Entwürfe übernehmen, z. B. die QEP-Muster der KBV (nicht mitgeliefert), sowie einen ganzen Bereich aus Confluence (Atlassian, HTML-Export als ZIP bis 500 MB; Seiten werden Dokumente, Seiten mit Unterseiten Ordner).
- **Patientenbefragung:** Ergebnis der anonymen Praxisbewertung aus dem Modul Fragebogen nach Quartalen, Ziel und Ampel je Frage, beschlossene Maßnahmen mit Zuständigkeit und Prüftermin, Ausdruck als Nachweis. Das QM liest nur Summen; einzelne Bewertungen und Anmerkungen bleiben im Fragebogen.
- **Wiedervorlage:** Prüffrist je Dokument; Fälliges erscheint in der Lesemappe.
- **Hinweise:** Vorgelegtes, zu Vidierendes und Fälliges steht als Zähler in der Seitenleiste und auf der Startseite von Praxisherz; wer Dokumente vorlegt, sieht dort unter „Team heute“, wer noch nicht gelesen hat.

## Was man braucht

- Nichts außer der Basis. Für die Patientenbefragung zusätzlich das Modul Fragebogen mit eingeschalteter Bewertung. Zum Vorlegen nutzt das Modul die Benutzer und Gruppen der Basis (z. B. „MFA“).

## Einrichten

1. Unter Einrichtung → Module das Qualitätsmanagement installieren.
2. Rechte unter Einrichtung → Benutzer und Gruppen vergeben (lesen, schreiben, vidieren, vorlegen, Patientenbefragung).
3. Dokumente anlegen oder unter „Import“ übernehmen, vidieren und vorlegen.

## Rechte

Vergeben unter Einrichtung → Benutzer und Gruppen (je Gruppe, einzelne Benutzer abweichend). Admins des Moduls dürfen alles.

- **Handbuch lesen und Lesebestätigungen abgeben** (`lesen`)
- **Dokumente anlegen und bearbeiten, Ordner, Import** (`schreiben`)
- **Dokumente prüfen und vidieren (freigeben), archivieren** (`vidieren`)
- **Dokumente zur Kenntnis vorlegen und den Lesestand sehen** (`vorlegen`)
- **Patientenbefragung auswerten, Ziele und Maßnahmen pflegen** (`befragung`)

## Stand

Vorabversion im Zweig `beta`. Was schon auf echter Hardware geprüft ist und was noch nicht, steht in den [Release-Notizen](RELEASE.md). Alle Bilder zeigen erfundene Beispieldaten.
