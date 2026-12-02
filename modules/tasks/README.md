# Aufgaben – Modul von Praxisherz

Wiederkehrende Aufgaben der Praxis als Abhaklisten – je Arbeitsplatz (Empfang, Labor …) oder Funktion (Impfmanagement …), dazu Team-Tafel,
Wochenplan, ein Gerätebuch mit Wartungsintervallen und eine Bestellliste je Lieferant.

Version 0.1.0-beta.10 (Zweig `beta`). Teil von [Praxisherz](../../README.md); Basis und andere Module stehen dort.

![tasks-start](../../docs/screenshots/tasks-start.png)

![tasks-team](../../docs/screenshots/tasks-team.png)

![tasks-geraete](../../docs/screenshots/tasks-geraete.png)

![tasks-bestellung](../../docs/screenshots/tasks-bestellung.png)

## Was es kann

- **Meine Aufgaben:** was heute an meinem Arbeitsplatz und in meinen Funktionen ansteht; abhaken, auf Wunsch mit Messwert (z. B. Kühlschrank-Temperatur mit Sollbereich) und Notiz.
- **Fälligkeit und Vorlauf je Aufgabe:** wöchentlich, monatlich, je Quartal, Halbjahr oder Jahr mit wählbarem Fälligkeitstag (z. B. 15. im 2. Monat des Quartals);
  „Anzeigen ab … Tagen vor der Fälligkeit“ lässt die Aufgabe erst kurz vorher erscheinen. Nicht Abgehaktes bleibt als überfällig stehen.
- **Arbeitsplatz für heute** selbst wählen oder aus dem Wochenplan übernehmen.
- **Team-Tafel:** alle Arbeitsplätze auf einen Blick, Verlauf der erledigten Aufgaben.
- **Gerätebuch:** Geräte mit Wartungsintervallen, Fälligkeiten und Ansprechpartnern; Wartungen eintragen.
- **Bestellung:** Alle melden per Kachel oder QR-Etikett (Handy), was leer wird – mit Standardmenge und Schutz gegen Doppelbestellung; Suche nach Namensteilen. Daraus entsteht je Lieferant eine Bestellliste zum Drucken, Kopieren oder Mailen. QR-Etiketten druckt Praxisherz direkt auf dem Etikettendrucker (Praxis → Drucker, Größe dort einstellbar, z. B. 50 × 25 mm für den Zebra ZD411) oder im Browser.
- Auf der Startseite von Praxisherz fasst „Mein Überblick“ zusammen, was ansteht; Erinnerungen über den Nachrichten-Ausgang der Basis.

## Was man braucht

- Nichts außer der Basis; für Erinnerungen per E-Mail oder SMS die Verbindungen der Basis.

## Einrichten

1. Unter Betrieb → Module „Aufgaben“ installieren.
2. Arbeitsplätze, Funktionen und Aufgabenlisten anlegen, den Wochenplan füllen, Geräte eintragen.

## Rechte

Vergeben unter Praxis → Benutzer und Gruppen (je Gruppe, einzelne Benutzer abweichend). Admins des Moduls dürfen alles.

- **Aufgaben und Team-Tafel abhaken, Gerätebuch lesen, Leeres melden** (`abhaken`)
- **Aufgabenlisten, Arbeitsplätze, Funktionen und Wochenplan pflegen** (`listen`)
- **Gerätebuch pflegen und Wartungen eintragen** (`geraete`)
- **Bestellungen aufgeben: Artikel und Lieferanten pflegen, Bestellliste erstellen und abhaken** (`bestellen`); melden dürfen alle mit `abhaken`

## Stand

Vorabversion im Zweig `beta`. Was schon auf echter Hardware geprüft ist und was noch nicht, steht in den [Release-Notizen](RELEASE.md). Alle Bilder zeigen erfundene Beispieldaten.
