# Release-Notizen Personal (Modul `personal`)

## 0.1.0-beta.2

- Farben nur noch aus den festen Stufen der Basis (rund 45 statt vieler Einzelwerte); einzelne Töne sind dadurch minimal angeglichen. Im Browser stichprobenartig geprüft, nicht auf der VM.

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
