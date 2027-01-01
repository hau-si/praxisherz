# Doku – Modul von Praxisherz

Das Gespräch mit dem Patienten aufnehmen, als Text lesen und daraus einen Entwurf für die Akte bekommen. Prüfen und übertragen macht immer ein Mensch.

Aktuelle Version und Änderungen: [Release-Notizen](RELEASE.md). Teil von [Praxisherz](../../README.md); Basis und andere Module stehen dort. Herkunft: [HERKUNFT.md](HERKUNFT.md).

![Gespräch mit Entwurf für die Akte](../../docs/screenshots/doku-gespraech.png)

![Aufgaben am Empfang](../../docs/screenshots/doku-aufgaben.png)

## Was es kann

- **Aus T2med starten:** „Gespräch dokumentieren“ öffnet Doku mit dem Patienten. Oder oben in der Patientenleiste suchen. Ruft man es am selben Tag noch einmal auf, geht dasselbe offene Gespräch weiter.
- **Gleich aufnehmen (ab Werk aus):** Unter Einstellungen → Aufnahme starten legt ein Admin fest, dass die Aufnahme nach „Gespräch dokumentieren“ in T2med von selbst beginnt: mit dem Haken zum Einverständnis, ohne diesen Haken sofort.
- **Aufnehmen im Browser:** Start, Pause und Ende mit je einem Klick, dazu Mikrofonwahl und Pegel. Vor der ersten Aufnahme am Tag bestätigt jemand, dass alle im Raum einverstanden sind; dieser Haken ist nie vorgewählt. Ein Admin kann ihn und den Haken vor dem Übertragen unter Einstellungen → Bestätigungen für die Praxis ausschalten; das Einverständnis braucht es trotzdem. Der Ton geht laufend an den Praxisserver. Fällt die Verbindung kurz aus, läuft die Aufnahme weiter und wird nachgereicht, solange das Fenster offen bleibt. Nach 20 Minuten beginnt nahtlos ein neuer Abschnitt.
- **Text mit Sprechern:** Kann der Anbieter Sprecher trennen, steht „[Sprecher 1]“, „[Sprecher 2]“ davor. Die Nummern gelten nur innerhalb einer Aufnahme. Der Text lässt sich ändern.
- **Entwurf mit vier Feldern:** Anamnese, Befund, Therapie, Prozedere. Er kommt nach der Aufnahme von selbst. Haben Sie etwas von Hand geändert, überschreibt die KI es nicht; „Neu zusammenfassen“ fragt vorher.
- **Diktieren:** „Diktieren“ nimmt nur Sie auf, ohne Haken und ohne Sprechertrennung; der Text kommt als eigener Abschnitt unter das Gespräch. Das Mikrofon neben jedem Feld schreibt direkt hinein. Ein neuer Entwurf der KI lässt Diktiertes stehen.
- **Danach zu tun:** Aufgaben anhaken oder dazuschreiben und an den Empfang geben. Nichts ist vorgewählt. Vorschläge kommen aus der Liste der Praxis (Einstellungen → Danach zu tun) und, wenn eingeschaltet, von der KI aus dem Gespräch. Der Empfang hakt sie unter Doku → Aufgaben ab; das Modul Aufgaben zählt sie in „Mein Tag“.
- **Wörterliste:** Unter Einstellungen → Wörterliste stehen Medikamente, Kliniken und Orte, die die Spracherkennung oft falsch schreibt. Doku berichtigt bekannte Hörfehler in jeder neuen Aufnahme und gibt der KI die richtigen Schreibweisen mit.
- **Zahlen prüfen:** Steht im Entwurf eine Zahl, die so nicht im Gespräch vorkommt (z. B. eine andere Wirkstärke), ist sie markiert. Das ersetzt das Vergleichen nicht.
- **In die Akte übertragen:** erst nach dem Haken „Ich habe den Entwurf mit dem Gespräch verglichen“. Zweimal klicken überträgt nichts doppelt.
- **Aufnahmen links:** alle offenen und die zuletzt übertragenen Gespräche, mit Suche. Alle mit dem Recht zum Aufnehmen sehen alle offenen Gespräche.
- **Patient bleibt beim Modulwechsel:** Der gewählte Patient gilt im selben Browser-Tab auch in Kasse, Signatur, Sono, Fragebogen und Telefon, und umgekehrt.
- **Ohne KI:** Gespräch und Entwurf lassen sich auch von Hand schreiben und übertragen.
- **Patient später zuordnen:** Eine Aufnahme geht auch ohne Patient. Er lässt sich danach oben wählen, bis zum Übertragen auch noch ändern. Ohne Patient geht nichts in die Akte; so lassen sich auch Mikrofon und KI ausprobieren.

## Weg zu T2med

- **GDT (ab Werk an):** Der Eintrag kommt als ein Text mit allen Feldern an, höchstens 99 Zeilen; ist er länger, sagt Doku es vorher. Er geht an den PC, an dem das Gespräch geöffnet wurde; dort muss der Praxisherz-Agent laufen.
- **T2med-API (vorbereitet, gesperrt):** Link mit FHIR-Kontext, je Feld der passende Eintrag in T2med (Anamnese, Befund, Therapie, Prozedere) und Device Flow. Erst mit freigeschalteter API und nur, wenn sie unter **Einrichtung → T2med → Zugang je Modul** eingeschaltet ist.

## Was man braucht

- Einen KI-Anbieter mit Modell für Aufnahmen und einen für Texte unter **Einrichtung → Verbindungen → KI**; am besten einen Server im eigenen Praxisnetz ([Anleitung](../../core/hilfe/ki-server.md)). Wird Ton über einen externen Dienst umgewandelt, verlassen die Stimmen aller Beteiligten die Praxis.
- Teilen sich mehrere Module einen eigenen KI-Rechner, kommen Gespräche aus Doku vor Dokumenten und Telefon dran. Nur Anrufer, die gerade mit der KI sprechen, gehen vor. Laufendes wird nicht abgebrochen; bei externen Diensten gilt die Reihenfolge unter Einrichtung → Verbindungen → KI.
- Einen PC mit Mikrofon und aktuellem Edge, Chrome, Firefox oder Safari.
- Den Praxisherz-Agent am PC und das Gerät „Gespräch dokumentieren“ in T2med.

## Einrichten

1. **Einrichtung → Module:** „Doku“ installieren.
2. **Doku → Einstellungen → KI:** Anbieter für die Aufnahme und für den Entwurf wählen.
3. **Doku → Einstellungen → Anweisung für den Entwurf:** Eine Ärztin oder ein Arzt liest die Anweisung, ändert sie bei Bedarf und gibt sie frei. Vorher schreibt die KI keinen Entwurf. Nach jeder Änderung ist eine neue Freigabe nötig, auch wenn ein Update die Vorgabe ändert.
4. **Einrichtung → T2med → GDT:** Gerätedatei „Gespräch dokumentieren“ laden und in T2med importieren.
5. **Einrichtung → Benutzer und Gruppen:** Rechte vergeben.
6. Mit einer Aufnahme ohne Patient und danach mit einem Testpatienten ausprobieren.

## Rechte

Vergeben unter Einrichtung → Benutzer und Gruppen. Admins des Moduls dürfen alles. Für die MFA ist nur `aufgaben` vorgewählt.

- **Gespräche aufnehmen, Text und Entwurf ansehen und ändern** (`aufnehmen`)
- **Geprüften Entwurf in die T2med-Akte übertragen** (`uebertragen`; schließt `aufnehmen` ein)
- **Aufgaben aus dem Sprechzimmer ansehen und abhaken** (`aufgaben`; zeigt Patient und Aufgabe, nie Gespräch oder Entwurf; wer aufnehmen darf, sieht sie auch)
- **KI, Anweisung und Ablage einstellen** (`einstellungen`)

## Datenschutz

- **Einverständnis:** Ohne Einverständnis aller Anwesenden darf nicht aufgenommen werden (§ 201 StGB). Doku merkt sich je Gespräch, wer es wann bestätigt hat. Ob die Praxis zusätzlich eine schriftliche Einwilligung und eine Datenschutz-Folgenabschätzung braucht, klärt sie mit ihrer oder ihrem Datenschutzbeauftragten.
- **Was an die KI geht:** die Tonaufnahme und der Text des Gesprächs. Felder mit Name, Geburtsdatum oder Nummer gibt Doku nicht mit, im Gespräch selbst können solche Angaben aber vorkommen.
- **Ton:** liegt im Arbeitsspeicher des Servers und während der Umwandlung kurz in der KI-Warteschlange auf der Platte. Er wird gelöscht, sobald der Text da ist, spätestens nach 12 Stunden, und kommt nie in eine Datensicherung. Startet der Server vorher neu, ist er verloren; das steht dann am Gespräch.
- **Aufgaben am Empfang:** Patient und Text sind verschlüsselt. Offene bleiben, bis jemand sie abhakt, auch wenn das Gespräch gelöscht ist; erledigte werden nach 7 Tagen gelöscht (Vorgabe, einstellbar unter Einrichtung → Übersichten). Hinweise und „Mein Tag“ bekommen nur die Zahl.
- **Texte:** Patient, Gespräch und Entwurf sind in der Datenbank verschlüsselt. Übertragenes wird nach 7 Tagen gelöscht, nicht Übertragenes 30 Tage nach der letzten Änderung, mit einem Hinweis auf der Startseite drei Tage vorher. Beides ist die Vorgabe; einstellbar ist es unter Einrichtung → Übersichten, auch „unbegrenzt“. Ist nicht klar, welche Frist gilt, wird nichts gelöscht. Datensicherungen behalten die Texte so lange, wie sie aufbewahrt werden.

## Stand

Neu und nur mit Tests geprüft: nicht mit einem echten T2med, nicht mit einem echten KI-Anbieter, nicht unter Ubuntu 26.04 und nicht an einem echten Mikrofon. Die mitgelieferte Anweisung ist ein Vorschlag und noch nicht ärztlich durchgesehen. Ob ein solches Programm im Einzelfall als Medizinprodukt gilt, ist nicht geklärt.
