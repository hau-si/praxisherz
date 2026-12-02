# Release-Notizen Personal (Modul `personal`)

## 0.1.0-beta.3

- **Fehler behoben:** „Neues Gespräch“ in einer Akte öffnete das Formular für eine neue Akte. Jetzt öffnet sich das Gespräch.
- **Gesprächsvorlagen:** Nach „Neues Gespräch“ wählen Sie die Art (Jahres-, Probezeit-, Feedback-, Gehalts-, Rückkehr-, Kritik-, Ausbildungsgespräch oder leeres Blatt).
  Jede Vorlage bringt Leitfragen für den Inhalt und ein Gerüst für die Vereinbarungen mit; Jahres- und Ausbildungsgespräch schlagen das Datum des nächsten Gesprächs vor.
  Alles bleibt frei änderbar. Die Leitfragen sind Vorschläge, nicht arbeitsrechtlich geprüft.
- Nur mit Tests und in der lokalen Vorschau geprüft, nicht auf der VM.

## 0.1.0-beta.2

Stufe 2 von 4: **Zeiterfassung**. Urlaub und Dienstplan folgen. Braucht die Basis ab 0.22.0-beta.127.

- **Meine Zeit** (neue Startseite, Entwurf A): große Stempeluhr mit Kommen, Pause, Pause beenden und Gehen; daneben „Heute“ und „Meine Woche“ mit Ist und Soll aus dem Vertragsstand;
  darunter die eigenen Zeiten des Monats, der Vertrag und was ansteht.
- **Nachfragen statt Automatik:** Nach der Anmeldung fragt Praxisherz „Arbeitsbeginn jetzt stempeln?“ (einmal am Tag), beim Abmelden „Arbeitsende jetzt stempeln?“. Beides ist abschaltbar.
- **Umkleidezeit pauschal** für Kommen und Gehen einstellbar (0 bis 30 Minuten). Die gestempelte Uhrzeit bleibt zusätzlich gespeichert.
- **Pausen** werden gestempelt. Fehlt die Pflichtpause (über 6 Stunden 30 Minuten, über 9 Stunden 45 Minuten; unter 18 Jahren 30 Minuten nach 4,5 und 60 Minuten nach 6 Stunden),
  ergänzt Praxisherz sie und markiert den Tag – nie unter die Grenze, ab der die Pause nötig ist. Als Pause zählen nur Abschnitte ab 15 Minuten; die Mittagsunterbrechung zwischen zwei
  Anwesenheiten zählt mit. Die Praxisleitung kann für einen Tag festhalten, dass durchgearbeitet wurde (bleibt markiert).
- **Warnungen:** kurz vor und über 10 Stunden am Tag (unter 18: 8 Stunden), fällige Pause, Ruhezeit unter 11 Stunden, über 48 Stunden in der Woche, fehlende Abmeldung
  (auch als Hinweis auf der Startseite von Praxisherz).
- **Korrigieren und Nachtragen nur mit Grund:** Jede Änderung steht mit Fassung vorher und nachher, Name, Zeit und Grund im Protokoll; der Augenblick des Stempelns wird nie überschrieben,
  gestrichene Einträge bleiben erhalten. Mitarbeiter dürfen eigene Zeiten des laufenden und des vorigen Monats ändern (abschaltbar), die Praxisleitung alle.
- **Team → Zeiten** (neues Recht „Arbeitszeiten aller sehen, korrigieren und auswerten“): wer ist da, heute, Woche gegen Soll, Monat, Tage zum Prüfen; Reiter „Zeiten“ in der Akte.
  **Monat als Tabelle (CSV)** für das Lohnbüro, auch für die eigenen Zeiten.
- **Chip-Leser vorbereitet:** Seite „Terminal“ für einen Rechner am Eingang (neues Recht „Stempel-Terminal bedienen“); ein Lesegerät, das sich wie eine Tastatur verhält, stempelt je nach Stand
  Kommen, Gehen oder Pause beenden. Chips ordnet man in der Akte zu; gespeichert wird nur ein Prüfwert.
- **Behoben:** Unter „Konto in Praxisherz“ stehen jetzt alle aktiven Konten zur Wahl, nicht nur die mit einem Recht in diesem Modul (Konten ohne Recht sind gekennzeichnet).
- Noch nicht enthalten: Stundenkonto/Saldo über Wochen (kommt mit Urlaub und Feiertagen in Stufe 3). Die Zeiten werden nicht automatisch gelöscht (das Arbeitszeitgesetz verlangt mindestens zwei Jahre).
- Datenbank-Fassung 2. Mit Tests und im Browser (lokale Vorschau) geprüft; **nicht auf der VM und nicht mit einem echten Chip-Leser**. Die Regeln folgen dem Arbeitszeitgesetz und dem
  Jugendarbeitsschutzgesetz nach bestem Wissen, sind aber nicht rechtlich geprüft.

## 0.1.0-beta.1

Erste Fassung (Stufe 1 von 4: Akte und Gehalt). Zeiterfassung, Urlaub und Dienstplan folgen in den nächsten Fassungen.

- **Team:** Liste links, rechts die Personalakte mit Reitern Stammdaten | Vertrag und Gehalt | Gespräche | Fortbildungen | Dokumente | Verlauf.
  Eine Akte lässt sich mit einem Konto von Praxisherz verknüpfen; die Person sieht dann unter „Mein Bereich“ ihre eigenen Daten.
- **Vertragsstände mit „gültig ab“:** Wochenstunden, Arbeitstage, Urlaubstage, Tätigkeitsgruppe oder frei vereinbartes Gehalt – Stunden erhöhen oder senken bleibt im Verlauf sichtbar,
  auch künftige Stände lassen sich vorab eintragen.
- **Gehalt nach Tarif:** Vorgabe ist der Tarifvertrag für Medizinische Fachangestellte (Gehaltstabelle ab 01.01.2026, Tätigkeitsgruppen I–VI, Berufsjahrstufen, Ausbildungsvergütung).
  Das Modul zeigt Berufsjahr, Stufe, Monatsgehalt bei Teilzeit und **wann die nächste Stufe beginnt** (mit Betrag). Neue Tarifabschlüsse trägt man unter Einstellungen als neue Fassung ein
  (Helfer „alle Beträge um … % erhöhen“); frühere Fassungen bleiben für Rückblicke erhalten.
- **Rechner:** Stundenlohn mit Urlaub, ohne Urlaub und je anwesender Stunde (ohne Urlaub und Feiertage, mit Sonderzahlung), Sonderzahlung (Weihnachtsgeld) nach Tarif
  (erstes Jahr / danach, Wartezeit, anteilig nach Monaten), Jahresgehalt und Kosten für die Praxis mit pauschalen Arbeitgeberanteilen.
- **Gehalt und Kosten:** Übersicht über alle – Stellen in Vollzeit, Gehälter, Sonderzahlung, Kosten im Monat und Jahr.
- **Fortbildungen und Nachweise:** Arten mit Auffrischung (z. B. NäPA alle 3 Jahre, Strahlenschutz alle 5 Jahre, jährliche Unterweisungen, Masernschutz); die Liste ist änderbar.
  Fehlendes und Fälliges steht in den Fristen.
- **Mitarbeitergespräche** mit Inhalt, Vereinbarungen und Termin des nächsten Gesprächs; der Inhalt liegt verschlüsselt in der Datenbank.
- **Dokumente** je Akte als PDF (Vertrag, Zeugnis, Zertifikat …), höchstens 7 MB.
- **Fristen:** Probezeit, Befristung, letzter Arbeitstag, Jubiläum, nächste Stufe, neuer Vertragsstand, Auffrischungen, Gespräche und eigene Fristen – nach Datum, Überfälliges rot.
  Auf Wunsch einmal am Tag per E-Mail an die Praxisleitung (ohne Gehalt und ohne Gesprächsinhalte), dazu Hinweise auf der Startseite von Praxisherz.
- **Rechte getrennt:** eigener Bereich (für die MFA vorgewählt), Akten, Gehalt, Gespräche, Fortbildungen. Ohne das Recht „Gehalt“ erscheint nirgends ein Betrag.
- **Datensparsam:** keine Bankverbindung, Steuer- oder Sozialversicherungsnummer; der Verlauf nennt, wer was geändert oder geöffnet hat, aber keine Inhalte.

Stand der Prüfung: mit Tests und im Browser (lokale Vorschau mit erfundenen Daten, auch bei 390 px) geprüft; **nicht auf der VM**, E-Mail-Versand nur bis zum Auftrag im Ausgang der Basis.
Die Tarifzahlen stammen aus öffentlich zugänglichen Auszügen und sind **nicht am Vertragstext geprüft** – bitte einmal mit dem Tarifvertrag der eigenen Ärztekammer vergleichen
(Einstellungen → Tarif). Der Rechner ersetzt nicht die Abrechnung des Lohnbüros (Elternzeit, Krankheit, Rückzahlung der Sonderzahlung sind nicht berücksichtigt).
