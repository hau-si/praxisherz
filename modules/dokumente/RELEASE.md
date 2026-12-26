# Release-Notizen Dokumente

## 0.1.0-beta.89

- Einstellungen → T2med nennt jetzt, woher die Daten kommen und auf welchem Weg sie in die Akte gehen: aus der T2med-Sicherung, per FHIR, per GDT, aus einer Datei oder von Hand.
- Braucht die Basis ab 0.22.0-beta.499. Nicht auf der VM geprüft.

## 0.1.0-beta.88

- **Virenschutz antwortet nicht:** Nachrichten mit Anhang warten im Postfach, alle Anhänge gemeinsam und höchstens etwa 30 Minuten. Danach kommen sie mit dem Vermerk „nicht auf Viren geprüft“ an, und Admins sehen einen Hinweis. Der Abruf der anderen Postfächer läuft weiter. Ohne eingerichteten Virenschutz ändert sich nichts.
- Als bestätigt gilt ein Absender nur noch nach der Angabe Ihres eigenen Mailservers.
- Seitenbilder lädt der Browser erst nach erneuter Prüfung von Anmeldung und Recht.
- Nicht mit echtem Virenschutz, echtem Postfach oder auf der VM geprüft.

## 0.1.0-beta.87

- **Erinnerung kam zurück:** Ist eine E-Mail des Recalls nicht zustellbar, meldet Dokumente das an den Recall. Übergeben werden nur eine Marke und die Zeit, nie Adresse oder Name.
- **Erledigte Dokumente** werden nach 14 Tagen gelöscht, wenn T2med die Annahme über die Schnittstelle bestätigt hat und nichts mehr auf sie verweist. Alle anderen bleiben 30 Tage.
  **Ihre eigene Zahl geht vor:** Haben Sie unter Einstellungen → Aufbewahrung schon einmal gespeichert, leeren Sie dort das Feld „Erledigte Dokumente“, damit die 14 Tage gelten.
- **Weniger Platz:** Anhänge von E-Mails und Rundfaxe liegen nur noch einmal auf der Platte. Vom Faxbericht wird nur die Berichtsseite gespeichert; beim Öffnen steht das gefaxte Dokument wie bisher dahinter.
- Seitenbilder bleiben zwei Tage statt 14 und verschwinden beim Erledigen; je Seite gilt das kleinere Format.
- Die Texterkennung liest Seite für Seite. Die Zwischenbilder liegen im Arbeitsspeicher (höchstens 64 MB, sonst auf der Platte) und sind sofort wieder weg.
- Reicht der Platz für eine Datei nicht, bleibt keine halbe Kopie liegen.
- Datenbank-Fassung 27. Nur mit Tests und nachgestellten Meldungen geprüft, das Einhängen des Arbeitsspeichers mit systemd 255; nicht auf der VM, nicht mit echter Faxleitung oder T2med.

## 0.1.0-beta.86

- Einstellungen und Stände werden nur noch bei einer Änderung geschrieben, sonst höchstens alle paar Minuten. An der Bedienung ändert sich nichts. Nicht auf der VM geprüft.

## 0.1.0-beta.85

- **Erledigt heißt: am PC angekommen.** Geht ein Dokument über GDT an T2med, gilt es erst als erledigt, wenn der PC die Datei geschrieben hat. Bis dahin steht es unter „Geht gerade an T2med“. Klappt es nicht, liegt es wieder offen im Posteingang, rot mit
  „Nicht in T2med“ und Grund. Ob T2med die Datei danach eingelesen hat, erfährt Praxisherz nicht.
- **Ganze E-Mails verschieben:** „Mehr“ → „Als Anliegen ins Telefon geben“ macht aus einer E-Mail ein Anliegen. Umgekehrt kommen E-Mail-Anliegen aus dem Telefon mit Patient und Notizen hierher. Gibt es die E-Mail hier nicht mehr, geht das Anliegen dort wieder auf.
- **PDF-Anhänge aus E-Mails** werden vor dem Öffnen neu geschrieben, ohne Skripte, eingebettete Dateien und Links. Bei E-Rechnungen geht das Original in den Rechnungsausgang. PDFs mit Kennwort lassen sich nicht bereinigen und sind so gekennzeichnet.
- **KIM nicht zustellbar:** Kommt eine gesendete Nachricht zurück, steht sie im Ausgang wieder unter „Offen“, rot und mit Grund.
- **Merkblätter mit Link** gibt es auch als QR-Code, am Bildschirm und auf dem Bondrucker.
- Alle markierten E-Mails gehen mit einem Klick in den Rechnungsausgang. Absender und Empfänger zeigen Symbol und Stockwerk-Zeichen aus dem Verzeichnis.
- **Schmale Patientenleiste:** Lupe = anderer Patient, Stift = Patientendaten ändern. Gedruckt wird am Drucker dieses PCs.
- Datenbank Fassung 26. Zusammen mit Basis 0.22.0-beta.493 und Telefon 0.1.0-beta.218 aktualisieren. Nicht mit echtem T2med, unter Windows, mit echtem Postfach, KIM-Clientmodul, Bondrucker oder auf der VM geprüft.

## 0.1.0-beta.84

- **Neuer Patientenkopf** (wie in allen Modulen): eine Zeile mit Name, Geburtsdatum und Notiz, darunter gleich große Kacheln mit Symbol. Weiß = etwas tun, Farbe = Stand einer Abfrage.
  Eine offene Abfrage antippen öffnet ihre Frage in einem Band darunter; nach der Antwort kommt die nächste. Er steht überall an derselben Stelle, direkt unter dem Seitenkopf. Braucht die Basis ab 0.22.0-beta.490.
- Ohne Patient steht an derselben Stelle die Suche im Verzeichnis, auch bei Werbung, E-Mails ohne Patient und im Fax-Entwurf.
- Behoben: Am schmalen Tablet ließ sich die Seite seitlich schieben.

## 0.1.0-beta.83

- „Befund mitteilen“, Merkblätter und Antworten aus dem E-Mail-Archiv fragen nach, wenn die Nummer oder Adresse beim Patienten noch nicht hinterlegt oder bestätigt ist.
- Beim Link zu einem Merkblatt steht, dass die Adresse in der SMS lesbar ist. Die SMS mit dem Passwort nennt weder Namen noch Anlass. Nicht mit echtem Versand geprüft.

## 0.1.0-beta.82

- **„Auf die Liste“ für den nächsten Kontakt:** an der Patientenkarte des Dokuments und beim Vidieren. Der Text kommt aus „Zu tun“ der KI oder aus dem Betreff und lässt sich vorher ändern.
  Das Dokument geht seinen Weg unverändert weiter und trägt „auf der Liste“, bis dort alles abgehakt ist.
- Ein Link auf ein gelöschtes Dokument sagt das jetzt, statt ein anderes zu zeigen. Nicht auf der VM geprüft.

## 0.1.0-beta.81

- **Heimnummern:** Steht beim Patienten die Nummer oder Adresse eines Pflegeheims oder einer Auskunftsperson, sagt Praxisherz das vorher und fragt beim Heim nach; von selbst geht dorthin nichts mehr.
- Im Ausgang ist der Rahmen am Feld „Empfänger“ nicht mehr abgeschnitten; „Weitere Empfänger“ und „Weitere Entwürfe anhängen“ stehen aufgeklappt wieder unter ihrer Überschrift.

## 0.1.0-beta.80

- **Befund mitteilen:** SMS oder E-Mail an den Patienten mit einem Klick, z. B. „unauffällig“ oder „bitte Termin vereinbaren“, auch gleich beim Vidieren. Nie mit Name, Wert oder Art des Befunds und nur mit
  eingetragener Einwilligung; sonst steht dort „Patient anrufen“. **Bitte die vier Texte vor dem ersten Einsatz lesen** (Praxis → Texte und Signatur).
- **Anfragen mit Frist:** Schreiben von Krankenkassen, MD und Ämtern bekommen einen Fristvorschlag aus dem Text, bestätigt mit einem Klick. Reiter „Fristen“, gelb ab drei Praxistagen vorher, rot am Tag.
- **Merkblätter:** eigene PDFs der Praxis, an der Patientenkarte mit einem Klick gedruckt oder per E-Mail geschickt, per SMS mit Link. Mitgeliefert wird keines.
- **Hausbesuch:** Knopf an der Patientenkarte.
- Eigene Knöpfe beim Vidieren werden um „Patient informieren: unauffällig“ und „… Termin“ ergänzt; sie lassen sich wieder entfernen.
- Datenbankfassung 25. Nicht mit echtem Versand, Drucker oder KI-Dienst geprüft.

## 0.1.0-beta.79

- **Vidieren mit einem Tipp:** Unter dem Brief, oben, in „Neu für Sie“ und im Lesemodus stehen die Knöpfe der Praxis (Termin vereinbaren, Patient anrufen, Medikamentenplan anpassen, Nur ablegen). Ein Tipp =
  gesehen, Aufgabe an die Anmeldung, nächster Brief. Einstellungen → Arzt und Akte → „Knöpfe beim Vidieren“.
- **Von mir vergeben:** Was die Ärztin angeordnet hat, steht unter Aufgaben, mit Hinweis, wenn es liegen bleibt.
- **„Rückgängig“ nach „Erledigt“ und „Papierkorb“**, auch für mehrere auf einmal. Was verschickt ist oder in T2med steht, bleibt und wird genannt.
- **Vom Arzt zurück:** Briefe mit Auftrag stehen im Posteingang zusammen oben. „seit 10:12“ und „seit gestern“ zeigen, was wartet.
- **Geändert:** Ist „Vidierte Dokumente von selbst in die Akte legen“ eingeschaltet, legt auch „Nur ablegen“ ab, mit denselben Prüfungen wie „Gesehen“.
- Datenbankfassung 24. Nicht mit echtem T2med geprüft.

## 0.1.0-beta.78

- **„Patient erinnern“:** Steht im Brief „Kontrolle in 6 Monaten“, merkt ein Knopf den Patienten im Recall vor, mit Anlass und Termin zum Ändern. Vorgemerkt wird nur nach
  Ihrem Klick, nie durch die KI; verschickt wird wie immer erst im Recall und nur mit Einwilligung.
- **Absender aus dem Verzeichnis:** Einrichtungen werden an Faxnummer, E-Mail- und KIM-Adresse erkannt. Bei Scans steht ein Vorschlag mit „Übernehmen“, unbekannte Absender kommen mit
  „Ins Verzeichnis“ hinein. Patienten werden nie als Einrichtung gemerkt; gelernte Absender verschwinden nach zwei Jahren ohne neues Dokument.
- **Ärztliche Vertretung** steht jetzt an einer Stelle: Einrichtung → Benutzer und Gruppen → Vertretung. **Bitte einmal neu eintragen;** bis dahin sehen alle Ärztinnen und Ärzte die Briefe.
- Messdateien eines Kühlschrank-Messgeräts gehen aus dem Postfach gleich ins QM.
- **Fehler behoben:** In seltenen Fällen konnte dieselbe E-Mail zweimal ankommen. Frühere Dokumente einer anderen Person hinter derselben Patientennummer erscheinen nicht mehr.
- Datenbankfassung 23. Nicht mit echtem Postfach, Fax oder KI geprüft.

## 0.1.0-beta.77

- **Fax ans Pflegeheim:** Wohnt der Patient des Dokuments laut Verzeichnis in einem Heim, ist dessen Faxnummer als Empfänger vorgewählt (Wohnbereich vor
  Heim). Gesendet wird nie von selbst. Hat sich Patient, Heim oder Nummer inzwischen geändert, lehnt Praxisherz das Senden ab und bittet um Neuladen.
- Einstellungen nach Thema geordnet, alle Löschfristen unter „Aufbewahrung“; fehlende Einrichtung mit direktem Link.
- Kopf der Liste wie in den anderen Modulen: Aktualisieren und Ablage oben.
- Braucht Basis 0.22.0-beta.478. Nicht mit echter Faxleitung geprüft.

## 0.1.0-beta.76

- Hinweise und Anleitung nennen den neuen Menüweg: Drucker sowie Benutzer und Gruppen stehen jetzt unter „Einrichtung“ (Basis 0.22.0-beta.475).

## 0.1.0-beta.75

- **Dokument geht nach der Einwilligung von selbst hinaus** (Wunsch des Nutzers): Nach „Fragebogen zur Einwilligung schicken“ wartet das Dokument im
  Ausgang („Wartet auf Einwilligung“). Stimmt der Patient mit Unterschrift zu, geht es in der nächsten Minute per E-Mail hinaus, an die Adresse und mit
  dem Passwortweg, die er gewählt hat. Lehnt er ab oder fehlt etwas (etwa die Handynummer für die SMS), geht nichts hinaus; das Dokument bleibt mit
  Hinweis im Ausgang, und die Startseite meldet es. „Nicht von selbst senden“, ein anderer Patient oder ein anderer Weg beenden das Warten.
  Nur mit Tests geprüft, nicht mit echtem Versand oder auf der VM.
- Fehlt der Bogen zur Einwilligung, nennt die Meldung am Dokument die Stelle, an der man ihn einstellt.

## 0.1.0-beta.74

- Fertige Dokumente, die per GDT in die Akte gingen: Im Menü „Mehr“ steht „Erneut an T2med schicken“ – für den Fall, dass der Auftrag in T2med nicht
  ankam. Ein Klick fragt „Wirklich neu schicken?“; erst der Haken schickt das Dokument (mit Titel bzw. Eintrag) noch einmal an den PC, an dem Sie arbeiten.
  Das Dokument bleibt erledigt, der Verlauf nennt Person und PC. Kam das erste doch an, liegt es danach doppelt in der Akte.
- Nur mit GDT für Dokumente (Einrichtung → T2med → Zugang je Modul) und mit Patientennummer. Nur Tests, nicht mit T2med und nicht auf der VM.

## 0.1.0-beta.73

- Patient von Hand mit Patientennummer eingetragen (am Dokument oder im Ausgang): Fehlt er im Verzeichnis, wird er dort gleich angelegt. Braucht Basis 0.22.0-beta.455.

## 0.1.0-beta.72

- Neue Einstellung „Beim Vorlegen gleich in die Akte legen“ (Vorgabe aus): Mit „An Arzt“ wird das Dokument sofort in der Akte in T2med abgelegt und
  bleibt zum Vidieren offen. Fehlt der Patient oder klappt die Ablage nicht, wird trotzdem vorgelegt, und die Meldung sagt es.
- Nach dem Vidieren wird nichts doppelt abgelegt. Vorlagen durch eine Regel (im Hintergrund) gehen nicht sofort in die Akte. Nicht mit echtem T2med geprüft.

## 0.1.0-beta.71

- Texte in der Antwort auf eine E-Mail: Anrede mit „Frau/Herr“, wenn der zugeordnete Patient selbst schreibt.

## 0.1.0-beta.70

- Patientenübersicht: offene, dringende und vorgelegte Dokumente, Wiedervorlagen und Post an den Patienten. Wer nur vidiert, sieht nur Vorgelegtes.
- Ersatz-Anbieter für die KI, mit eigener Zustimmung bei externen Anbietern.

## 0.1.0-beta.69

- „Rückgängig“ nach Dokumenten per E-Mail an Patienten und nach Antworten im E-Mail-Archiv; der Entwurf steht danach wieder da.
- Das Passwort per SMS kann nicht mehr doppelt hinausgehen, wenn Dienst und geöffnete Seite gleichzeitig nachsehen. Nicht mit echtem Versand
  geprüft.

## 0.1.0-beta.68

- „Rückgängig“ auch nach „Fragebogen zur Einwilligung schicken“ im Ausgang.

## 0.1.0-beta.67

- „Patient stimmt“ und „Patient ändern“ stehen als große Knöpfe in der Patientenkarte. Einmal bestätigt, verschwindet die rote Warnung, und an diesem Dokument fragt nichts mehr nach, auch nicht beim Antworten auf ein Fax. Erst wenn der Patient geändert wird, prüft Praxisherz neu (Datenbank 20).

## 0.1.0-beta.66

- Früheres Fax-Telefonbuch kommt nicht von selbst zurück, entfallene Einträge stehen zur Entscheidung unter Ausgang → Verzeichnis, „Empfänger
  merken“ holt sie zurück; alte Textbausteine bleiben 90 Tage aufgehoben; Überblick meldet nur eigene Links; unlesbare Postfach-Passwörter werden
  bei der Übergabe an die Basis gekennzeichnet; beim Antworten auf ein Fax steht „Wohin schreiben“ oben.

## 0.1.0-beta.65

- Fax-Bausteine, Begleittext und Signatur aus der Basis; offene Dokumente in der Patientenkarte, Anruf aus der Karte wird am Dokument vermerkt;
  „Patient ändern“ als Stift.
- Fehlt heute jemand, lassen sich seine offenen Aufgaben im Posteingang mit einem Klick übernehmen und wieder zurückgeben; ärztliche Vorlagen gehen
  nur an die eingestellte Vertretung, und eine Vertretung ohne Konto oder Recht zählt nicht. Faxempfänger und Favoriten kommen aus dem Verzeichnis
  der Praxis; das eigene Fax-Telefonbuch entfällt, vorhandene Einträge werden übernommen (Datenbank 19).

## 0.1.0-beta.64

- Das Dokument steht in einer ruhigen Karte. Die Zusammenfassung ändern Sie direkt am Dokument; sie speichert beim Verlassen des Feldes oder mit
  Strg+S. Klappt das Speichern nicht, bleibt Ihr Text stehen. Der Text der KI lässt sich wiederherstellen und das wieder rückgängig machen. Unter
  „Bearbeitung“ sehen Sie, was Anmeldung und Ärztinnen oder Ärzte getan haben; der technische Verlauf steht unter „Mehr“. Erledigt und Papierkorb
  stehen direkt unter den Reitern. Im Ausgang heißt der erste Reiter jetzt „Offen“. Datenbank Fassung 18, wird beim Update von selbst ergänzt.
- Eine von Hand geänderte Zusammenfassung überschreibt die KI nie mehr, auch nicht bei „Neu lesen lassen“.

## 0.1.0-beta.63

- Sind Device Flow und GDT an, sucht und legt Dokumente über den Device Flow ab und nimmt GDT als Ersatz, aber nicht, wenn der Patient in T2med
  nicht passt. Der Verlauf nennt Weg und Grund.
- Hat T2med beim Ablegen eines Dokuments nicht eindeutig geantwortet, steht das am Dokument. Vor einem neuen Versuch fragt Praxisherz nach; „Steht
  schon in der Akte“ schließt es ab. Antworten auf Faxe nutzen denselben Rückweg in die Akte.

## 0.1.0-beta.62

- Auf Faxe antworten: „Antworten“ öffnet ein Textfeld direkt auf dem Fax, von selbst an der größten freien Stelle. Praxis, Datum und Name stehen
  automatisch darunter. Textbausteine und bis zu drei Vorschläge der KI helfen beim Schreiben. Was die KI nicht im Fax gelesen hat (Dosis, Tag,
  Uhrzeit), steht als „…“ da, und solange eine Angabe fehlt, lässt sich nichts senden. „Zurückfaxen“ geht an den Absender. Ist das Fax angekommen,
  kommt die Antwort auf Wunsch in die T2med-Akte und das Dokument ist erledigt. Klappt es nicht, bleibt das Dokument offen und meldet es rot; der
  Text bleibt erhalten.
- Direkt am Dokument faxen: „Senden“ faxt jedes Dokument sofort an Absender, Favoriten oder einen Eintrag aus dem Telefonbuch. In der Liste sehen
  Sie, ob das Fax unterwegs, angekommen oder nicht angekommen ist.
- Beim Vidieren geben Sie mit einem Tipp gleich eine Aufgabe weiter.
- Sicherheit: Auch bei Doppelklick oder zwei Personen gleichzeitig geht nur ein Fax hinaus. Wird der Patient danach geändert, fragt Praxisherz nach,
  bevor etwas in die Akte kommt. Antwortet T2med nicht eindeutig, sehen Sie zuerst nach, statt dass die Antwort doppelt eingetragen wird.
  Dringendes, das noch niemand ärztlich gesehen hat, bleibt nach dem Faxen offen. Liegt Ihr Text auf Gedrucktem, warnt die Seite.
- Noch nicht geprüft: echte Faxleitung, echtes T2med, echter KI-Dienst.
- Ist die KI nicht da, liegen Dokumente und E-Mails trotzdem gleich offen im Posteingang, auch bei großem Rückstau. Die Angaben der KI kommen nach
  und überschreiben nichts, was Sie selbst eingetragen haben, auch nicht, wenn Sie schneller waren als die KI.
- Auskunft (Löschfristen, KI, E-Mail-Empfänger).
- Vorbereitete Antwortvorschläge für Faxe warten ebenfalls auf den KI-Rechner.

## 0.1.0-beta.61

- Posteingang neu geordnet: Patient oben, großer Titel zum Anklicken und Ändern (bleibt trotz KI, Regeln und Benennung, gilt auch für die Akte),
  eine Knopfzeile mit „Mehr“ für seltene Funktionen, rechts die Zusammenfassung, alles Weitere zugeklappt.
- E-Mails von Patienten, die als Anliegen im Telefon liegen, werden nur dort beantwortet; „Im Telefon beantworten“ öffnet genau dieses Anliegen. Das
  gilt auch nach dem Einsortieren in einen Ordner, solange das Telefon das Anliegen behält. Wem dort das Recht fehlt, der sieht einen Hinweis. Diese
  E-Mails zählen nur noch im Telefon.
- Dringende Dokumente bleiben unter „Zu vidieren“, bis sie ärztlich gesehen sind, auch wenn sie schon in der Akte oder erledigt sind (gilt für
  alles, was ab diesem Update erledigt wird). Jede Ärztin und jeder Arzt darf sie als gesehen markieren; ein Vermerk öffnet ein schon erledigtes
  Dokument wieder. Vor „Erledigt“ und „Papierkorb“ fragt Praxisherz bei ungesehenen nach.
- Häufige Vermerke („Termin vereinbaren“, „Patient anrufen“ …) zum Anklicken am Dokument und in der Übersicht „Neu für Sie“.
- Das geöffnete Dokument mit sicher zugeordnetem Patienten merkt diesen Patienten für die anderen Module im selben Tab.
- Am Handy und Tablet: Liste oder Dokument statt beides untereinander, Knöpfe im Lesemodus unten erreichbar, kein Springen mehr zur Patientensuche,
  mehrere E-Mails wählen und verschieben ohne Strg-Taste.
- Nicht lesbare Scans erscheinen oben im Posteingang: herunterladen, noch einmal einlesen (ein neuer Scan gleichen Namens bleibt erhalten) oder
  löschen.
- T2med: kein eigener Schalter mehr, es gilt Einrichtung → T2med → Zugang je Modul. Schnellere Listen, Aufbereitung mit Zeitgrenze und höchstens
  drei Anläufen, Vorschaubilder werden aufgeräumt und nicht mehr gesichert. Wer nur Faxe senden darf, kann Dokumente des Posteingangs nicht mehr
  abrufen. Beim Öffnen eines Eintrags rollt nur noch die Liste. Nur Tests und Vorschau, nicht auf der VM geprüft.
- **Texterkennung in eigenem Dienst:** Ein langes Dokument hält Sofort-Faxe, Passwort-SMS und die Meldung über neue Faxe nicht mehr auf. Reste
  abgebrochener Läufe werden nach einem Tag entfernt und nicht mehr gesichert.
- Texterkennung rechnet mit einem Faden: Auf einem stark ausgelasteten Server wird sie deutlich schneller fertig und scheitert nicht mehr an der Zeitgrenze.

## 0.1.0-beta.60

- **Zugänge der Postfächer in die Basis umgezogen** (Wunsch des Nutzers 21.12.2026): Server, Anmeldung und Zertifikat stehen unter Einrichtung →
  Verbindungen → E-Mail bzw. KIM (Verbindung `postfaecher`, core_api 15). Unter Dokumente → Einstellungen → E-Mail und KIM bleibt, was mit den
  Nachrichten geschieht (Löschen, Anliegen, Spamordner), mit Links genau zum Zugang. Vorhandene Postfächer gibt das Modul beim Update einmal an die Basis
  ab (`Post::uebergeben`, `post-uebergabe.json`, 0600); Merkliste und Einstellungen bleiben, nichts wird neu eingelesen. Passwörter liegen danach
  nicht mehr im Modul.
- Hinweise auf fehlende E-Mail- oder KIM-Angaben führen direkt zum passenden Feld.
- Nur Tests und Vorschau, nicht auf der VM.

## 0.1.0-beta.59

- **KIM: Löschen gleich nach dem Ablegen** (Meldung des Nutzers 21.12.2026: KIM-Nachrichten kamen trotz „Löschen“ in T2med an):
  `Post::abruf` löscht vollständig übernommene Nachrichten (Stand ok) jetzt im selben Lauf mit einem zweiten kurzen Aufruf (`max` −1 = nichts
  abrufen) statt erst beim nächsten Abruf eine Minute später – dazwischen holte T2med sie ab. Scheitert das Löschen, löscht der nächste Abruf
  wie bisher. Weiterhin bleiben Nachrichten, die keine Befunde sind (eAU, Labor als LDT, DMP), für T2med stehen. Test mit nachgebautem POP3-Server;
  nicht mit echtem Clientmodul.

## 0.1.0-beta.58

- **Einfacher arbeiten mit Akte und Telefon** (Wünsche des Nutzers 21.12.2026, keine Entwürfe gezeigt):
  - „Absender anrufen“ und neu „Patient anrufen“ (Nummer aus dem Patientenverzeichnis der Basis) wählen sofort am Telefon des Arbeitsplatzes
    (`Praxisherz.anrufen`), ohne die Seite des Telefons zu öffnen. Danach wird das Telefonat am Dokument vermerkt (`dokumente.telefonate`,
    JSON ohne Telefonnummer) und rechts steht die Karte „Telefonate“ mit Feld und Schnellnotizen (Nicht erreicht, Auf Anrufbeantworter
    gesprochen, Rückruf erbeten, Besprochen); Aktionen `telefonat`, `telefonat-notiz`.
  - Rechts die Karte „In die Akte“: der Text des Karteieintrags steht sichtbar im Feld und lässt sich ändern (`dokumente.akte_text`, DB 14;
    leer = Vorschlag aus Titel, Zusammenfassung, Kernaussagen, Vermerk und Telefonaten – `Akte::vorschlag`), „Text speichern“,
    „Vorschlag wiederherstellen“ (Aktion `akte-vorschlag`). Notizen zu Telefonaten kommen in den Text. Der Knopf „In die Akte“ oben legt
    mit einem Klick ab (schickt das Feld rechts), ohne Aufklappfeld.
  - Nur Tests, nicht im Browser, nicht am Telefon, nicht mit T2med und nicht auf der VM.

## 0.1.0-beta.57

- **Posteingang „älteste zuerst“** (Wunsch des Nutzers 21.12.2026): Knopf mit Symbol „Sortieren“ im Kopf der Liste schaltet zwischen
  neueste und älteste zuerst (`?sort=alt|neu`, gemerkt je Browser im Cookie `dk_sort`, ein Jahr). Dringendes und fällige Wiedervorlagen
  bleiben oben; gilt in allen Bereichen und beim Vidieren (`Dokumente::liste(…, $alt)`). Nur Tests, nicht im Browser und nicht auf der VM.

## 0.1.0-beta.56

- **Spamordner des E-Mail-Postfachs** (Wünsche des Nutzers 20.12.2026; nur IMAP, nur Postfächer mit „Anliegen ins Telefon“), zwei neue Haken im Postfach:
  - **Spamordner mit abrufen:** Was der Spamfilter des Anbieters aussortiert hat, steht im E-Mail-Archiv im Ordner „Spam“ (im Telefon bei den
    Spam-Anliegen), auch was dort schon liegt. Praxisherz liest dort nur und löscht nie. Der Ordner wird gesucht (Markierung \Junk, sonst „Spam“,
    „Junk“ u. a.) oder von Hand eingetragen; der gefundene Name steht im Postfach.
  - **Als Spam markierte E-Mails auf dem Server in den Spamordner legen**, damit der Filter des Anbieters mitlernt; „Kein Spam“ (im Archiv oder
    im Telefon) legt sie zurück in den Ordner des Postfachs. Ausgeführt beim nächsten Abruf (IMAP MOVE, sonst kopieren und löschen), gesucht über
    die Message-ID; der Verlauf der E-Mail zeigt es. Eine so verschobene E-Mail kommt nicht ein zweites Mal ins Archiv oder ins Telefon.
  - Gilt nur für E-Mails, die ab dieser Version abgerufen wurden (ältere kennen ihren Ort auf dem Server nicht).
- Nur mit nachgebauten IMAP-Servern und nachgestelltem Abrufprogramm geprüft, nicht mit einem echten Mailanbieter und nicht auf der VM.

## 0.1.0-beta.55

- **E-Mails: vier Ergänzungen** (Auswahl des Nutzers 20.12.2026 aus der Liste „noch nicht gebaut“):
  - **Mehrere auf einmal ziehen:** Strg + Klick wählt einzelne Zeilen, Umschalt + Klick eine Reihe; zieht man eine gewählte Zeile auf einen
    Ordner, kommen alle gewählten mit.
  - **Rückgängig:** Nach dem Ziehen steht an der Meldung „Verschoben.“ eine Minute lang „Rückgängig“; es legt jede E-Mail dorthin zurück, wo
    sie lag (Ordner, Erledigt oder Papierkorb). Ein Anliegen, das das Telefon dabei schon zurückgenommen hat, liegt dort weiter im Papierkorb.
  - **Regeln nach Absender:** Einstellungen → E-Mails → „Regeln nach Absender“ (Absender enthält …, auf Wunsch Wort im Betreff → Ordner;
    höchstens 30). An einer einsortierten E-Mail legt „E-Mails von … immer nach …“ die Regel mit einem Klick an. Regeln gelten für neu
    eingehende E-Mails, gehen der KI vor und nie in Eingang oder Spam.
  - **Rechnungen von selbst exportieren:** Haken unter Einstellungen → E-Mails. Sobald eine E-Mail im Ordner „Rechnungen“ liegt (durch KI,
    Regel oder von Hand), geht sie einmal in den Rechnungsausgang; ein Fehler steht im Verlauf der E-Mail.
  - **Spam im Archiv:** Als Spam bewertete E-Mails liegen im neuen festen Ordner „Spam“ (nie an die KI, nicht in der Suche, nicht im Zähler,
    nach der eingestellten Zahl von Tagen in den Papierkorb). „Kein Spam“ bzw. „Als Spam“ im Telefon verschiebt sie auch hier; wer hier eine
    E-Mail in den Ordner Spam legt oder herausholt, bringt es dem Spamfilter bei. Datenbank 13.
- Die Hintergrunddienste des Moduls dürfen jetzt in den Ausgang zum Netzwerkspeicher schreiben (für den automatischen Export): nach dem
  Update einmal den Installer ausführen.
- Ziehen, Mehrfachwahl und „Rückgängig“ in der Vorschau im Browser geprüft; sonst nur Tests. Nicht mit echtem Postfach, KI-Dienst,
  Netzwerkspeicher oder auf der VM.

## 0.1.0-beta.54

- **E-Mails mit Ordnern** (Wünsche des Nutzers 20.12.2026; Wahl: Entwurf A mit der Vorschlagszeile aus B als Einstellung): neue Seite
  „E-Mails“ neben Posteingang und Ausgang. Links die Ordner (fest: Eingang, Rechnungen, Werbung; eigene mit einer Unterebene; dazu
  Dringend, Erledigt, Papierkorb), in der Mitte die Liste, rechts die Nachricht. E-Mails zieht man aus der Liste auf einen Ordner;
  ohne Maus gibt es „Verschieben nach“. Die Suche geht über alle Ordner (Absender, Betreff, Text, Tags, Antworten).
- **Zentrales Archiv:** Jede E-Mail aus einem Postfach „als Anliegen“ geht wie bisher sofort ans Telefon und zusätzlich als Dokument
  hierher (der Text als PDF, Anhänge daneben). Damit gelten Aufgabe, Wiedervorlage, „An Arzt“, „In die Akte“ und Vidieren wie bei
  jedem Dokument. Antworten aus dem Telefon stehen danach im Verlauf der E-Mail; erledigte E-Mails bleiben unbefristet.
  Spam wird nicht archiviert.
- **KI:** Der unter „KI“ gewählte Anbieter vergibt Art (Patientenanliegen, Rezept, Termin, Rechnung, Werbung, Kollegen, Kasse/KV/Behörde,
  Lieferant, Sonstiges) und bis zu drei Tags, erkennt Dringendes (rot, steht oben und liegt zusätzlich unter „Zu vidieren“), fasst
  zusammen, schlägt einen Ordner und bis zu drei Antworten vor. Hinaus gehen nur Betreff und Text, nie Absender oder Adresse.
  Einstellungen → E-Mails: Vorschlagen und bestätigen (Vorgabe, „Alle so einsortieren“), selbst einsortieren oder nicht sortieren.
- **Zusammenspiel mit dem Telefon:** Legt man eine E-Mail in einen Ordner, verschwindet das Anliegen im Telefon, solange es dort noch
  niemand bearbeitet hat. Anliegen von Patienten bleiben im Eingang und im Telefon.
- **Rechnungsausgang:** Knopf „In den Rechnungsausgang“ legt die PDF-Anhänge (ohne Anhang die E-Mail selbst) in einen Netzwerkordner
  (neue Verbindung „ablage“, Ziel und Unterordner unter Einstellungen → E-Mails) und vermerkt „exportiert“.
- Außerdem: Antworten direkt aus Dokumente (E-Mail-Verbindung der Basis, selber Gesprächsfaden), Anhang als eigenes Dokument in den
  Posteingang, Werbung nach 30 Tagen in den Papierkorb (einstellbar), Hinweis und Zähler „E-Mails im Eingang“. Datenbank 12.
- Noch nicht gebaut: mehrere E-Mails auf einmal ziehen, „Rückgängig“ nach dem Verschieben, Regeln nach Absender, automatischer Export
  von Rechnungen. Nur mit Tests, nachgestellter KI und in der Vorschau geprüft – nicht mit echtem Postfach, KI-Dienst,
  Netzwerkspeicher oder auf der VM. Nach dem Update einmal den Installer ausführen (neue Verbindung zum Netzwerkspeicher).

## 0.1.0-beta.53

- Filterblasen im Posteingang: **KIM** und **E-Mail** sind zwei eigene Blasen (vorher eine gemeinsame „KIM/E-Mail“; Wunsch des Nutzers
  20.12.2026). Nur Tests.

## 0.1.0-beta.52

- **Behoben: „Virenprüfung nicht eingerichtet“ trotz eingerichtetem Virenschutz** (Hinweis des Nutzers 20.12.2026): Die Weboberfläche darf `/run/clamav`
  nicht sehen (open_basedir), die Prüfung auf den Dienst schlug dort immer fehl. Mit `/usr/bin/clamdscan` gilt der Dienst in der Weboberfläche jetzt als
  vorhanden (`Virenscan::befehl`); antwortet er nicht, meldet die Prüfung wie bisher „fehler“ und der Anhang wird wie ohne Virenschutz behandelt.

## 0.1.0-beta.51

- Hinweis zur Virenprüfung (Einstellungen → E-Mail und KIM): verweist auf die Einrichtung mit einem Klick unter Einrichtung → Sicherheit →
  Virenschutz (Basis ab beta.416) statt auf einen Befehl am Server.
- Zur Frage des Nutzers vom 20.12.2026: Anhänge aus E-Mails durchlaufen nach der Virenprüfung dieselbe Aufbereitung wie alle Dokumente
  (leere Seiten entfernen, Text erkennen, drehen, verkleinern) – sowohl aus gewöhnlichen Postfächern als auch nach „In den Posteingang“
  aus einem E-Mail-Anliegen; beides legt das Dokument mit dem Stand „neu“ an, den die Verarbeitung abarbeitet. Nichts geändert.

## 0.1.0-beta.50

- **Zustellfehler erkennen** (Wunsch des Nutzers 20.12.2026; braucht Telefon ab beta.153): Ein Postfach „als Anliegen“ erkennt
  Unzustellbar-Meldungen zu Antworten aus dem Telefon (Bericht des Mailservers oder Absender mailer-daemon/postmaster **und** die Marke der
  eigenen E-Mail darin) und meldet dem Telefon nur Marke, Statuscode und Zeit (`dokumente_telefon/zustellfehler/<marke>.json`) – statt ein
  neues Anliegen anzulegen. Verzögerungen (Status 4.x.x) zählen nicht; fremde Meldungen ohne Marke bleiben gewöhnliche Anliegen.
- Antwortet ein Patient auf eine Antwort der Praxis, geht die Marke als `bezug` mit dem Anliegen ans Telefon.
- Nur mit nachgestellten Meldungen geprüft (Aufbau nach RFC 3464); echte Mailserver schreiben solche Meldungen unterschiedlich.

## 0.1.0-beta.49

- **Lernender Spamfilter für E-Mail-Anliegen** (Stufe 2, Auftrag des Nutzers 20.12.2026): `src/Spamfilter.php` lernt aus den Entscheidungen
  im Telefon – „Als Spam einordnen“ und gelöschter Spam zählen als Spam; „Kein Spam“, beantwortete und erledigte Nachrichten als erwünscht.
  Ab je zehn gelernten Nachrichten ändert er die Bewertung neuer Nachrichten (ähnelt früherem Spam: +4 Punkte; ähnelt erwünschten
  Nachrichten: −3). Gespeichert werden keine Wörter oder Adressen, nur Prüfwerte (HMAC mit einem Schlüssel im Datenordner) und Zähler;
  eine geänderte Entscheidung nimmt die frühere zurück.
- **Virenprüfung der Anhänge** mit ClamAV, wenn es auf dem Server installiert ist (`src/Virenscan.php`; freiwillig, einmal am Server
  `sudo apt install clamav-daemon`): Jeder Anhang wird geprüft, bevor er in den Posteingang oder ins Telefon kommt. Befallene Anhänge werden
  gelöscht; im Anliegen steht nur ihr Name, die Nachricht gilt als Spam. Bei normalen Postfächern bleibt die Nachricht im Postfach.
- Einstellungen → E-Mail und KIM zeigen den Stand: Virenprüfung aktiv oder nicht installiert, abgewiesene Anhänge, gelernte Nachrichten.
- **Nicht geprüft:** mit echtem ClamAV (nur mit einem nachgestellten Prüfprogramm – ob der Dienst unter der systemd-Härtung des Abrufs
  erreichbar ist, ist offen), mit echten Nachrichten, auf der VM. Der Filter ist ein einfaches Zählverfahren und ersetzt den Spamfilter des
  Mailanbieters nicht. Tests `tests/dokumente.php`, `tests/seiten.php`.

## 0.1.0-beta.48

- **E-Mail-Anliegen: Empfängeradresse wird mitgegeben** (Wunsch des Nutzers 20.12.2026: Antwort von derselben Adresse). Der Abruf liest, an
  welche Adressen eine Nachricht ging (An, Kopie, Zustelladresse), und gibt sie mit dem Anliegen ans Telefon (`an`). Nur Tests.

## 0.1.0-beta.47

- **E-Mails von Patienten als Anliegen ins Telefon** (Auftrag des Nutzers 19./20.12.2026, Wahl: Entwurf A): Ein E-Mail-Postfach bekommt in
  Einstellungen → E-Mail und KIM den Haken **„Nachrichten als Anliegen ins Telefon geben“**. Dann liest der Abruf auch den Text der Nachricht
  (nur Text – HTML wird zu Text, Verweise sind nie anklickbar), prüft die Angabe des Mailservers zum Absender (SPF/DKIM/DMARC aus
  `Authentication-Results`) und bewertet Spam nach Punkten (Absender nicht bestätigt, Kurzlinks, viele Verweise, typische Werbewörter, nur HTML,
  gesperrte Anhänge; ab 5 Punkten Spam). Die Nachricht geht verschlüsselt an das Modul Telefon (`src/Anliegen.php`, Austauschordner
  `dokumente_telefon/anfragen`) und erscheint **nicht** im Posteingang.
- **Anhänge mit einem Klick in den Posteingang:** PDF- und Bildanhänge warten im Modul (`<daten>/anliegen/<Kennung>`, höchstens 30 Tage), bis im
  Telefon am Anliegen „In den Posteingang“ geklickt wird; dann legt der Hintergrunddienst sie als Dokumente an – mit dem Patienten, der im
  Telefon zugeordnet ist. Ausführbare Dateien, Office-Dateien mit Makros, Archive und Ähnliches werden nie angenommen (nur der Name wird genannt).
- **Nicht geprüft:** mit einem echten Mailanbieter, auf der VM. Es gibt noch keinen Virenscanner (geplant als zweite Stufe); die Spamerkennung
  ist eine einfache Punkteliste, kein lernender Filter. Tests `tests/test_postabruf.py`, `tests/dokumente.php`.

## 0.1.0-beta.46

- **Knopfzeile am Dokument aufgeräumt** (Meldung des Nutzers 20.12.2026 „zu viel, zu ungeordnet“; Wahl: Entwurf A): Links stehen mit Text nur noch
  „In die Akte“, „An Arzt“ und „Erledigt“. Alles Seltenere steht rechts als runde Symbolknöpfe in drei Gruppen: Später und Aufgabe | Als Fax,
  An Patienten und Absender anrufen | Anhängen und Papierkorb. Der Name steht beim Überfahren und als Überschrift im aufgeklappten Feld. Nur Tests und Vorschau.

## 0.1.0-beta.45

- **Senden per KIM** (Auftrag des Nutzers 19.12.2026): Im Ausgang gibt es neben „Per Fax“ und „Per E-Mail“ den Weg **„Per KIM“**. Empfänger ist
  ein Eintrag mit KIM-Adresse aus dem Verzeichnis der Praxis (Praxis → Patienten → Feste Nummern, auch ein Bereich) oder eine von Hand
  eingetragene KIM-Adresse; dazu Betreff und Text (vorbelegt, ohne Patientendaten). Das Dokument geht als PDF mit. Gesendet wird sofort per
  SMTP an das KIM-Clientmodul, das signiert und verschlüsselt; Praxisherz selbst verschlüsselt nicht. Eine Ablehnung (Empfänger unbekannt,
  Anmeldung) steht als Fehler am Eintrag und lässt sich nach „Ändern und erneut senden“ wiederholen. Höchstens 10 MB je PDF.
- **Einrichten:** Einstellungen → E-Mail und KIM → KIM-Postfach, Abschnitt „Senden per KIM“: SMTP-Port des Clientmoduls und Mailserver des
  Anbieters für den Versand mit Port (beides steht in T2med in den KIM-Einstellungen). Ohne diese Angaben gibt es den Weg nicht.
- **Nicht gebaut:** eArztbrief (festes Format mit Strukturdatei und Signatur), Zuordnung von Zustellfehlern aus dem Postfach zum gesendeten
  Eintrag, Suche im Verzeichnisdienst der Telematik.
- **Nicht geprüft:** echtes Clientmodul. Die Dienstkennung `KIM-Mail;Default;V1.0` und die Schreibweise des SMTP-Benutzernamens
  (Adresse#Mailserver:Port#Mandant#Client#Arbeitsplatz) stammen aus der Spezifikation. Bitte zuerst an die eigene KIM-Adresse senden.
  Getestet nur gegen einen nachgebauten SMTP-Server.

## 0.1.0-beta.44

- **Das Telefonbuch steht jetzt im Verzeichnis der Praxis** (Praxis → Patienten → Feste Nummern, Basis ab beta.405; Wunsch des Nutzers
  19.12.2026): Empfänger beim Faxen, Favoriten-Knöpfe und der Reiter „Telefonbuch“ lesen von dort – auch Bereiche einer Einrichtung
  („Seniorenheim … · Wohnbereich 1“). Geändert und neu angelegt wird im Verzeichnis; im Reiter „Telefonbuch“ merkt man nur noch Favoriten.
  Die bisherigen Einträge werden von selbst dorthin übernommen (samt Symbol, Bemerkung und Telefonnummer) und bleiben bis dahin in der Liste.
- **Faxeingang:** Steht die Faxnummer des Absenders im Verzeichnis, kommen Absender und Benennung von dort – Kurzname der Einrichtung und
  dahinter der Kurzname des Bereichs, z. B. „APH Kirchberg WB Zwiesel“. Das gilt vor Gelerntem und vor dem Vorschlag der KI; eigene Regeln
  und die Angaben eines eArztbriefs gehen weiter vor.
- „Absender anrufen“ nimmt die Telefonnummer des Eintrags bzw. Bereichs aus dem Verzeichnis; „Telefonnummer hinterlegen“ führt dorthin.
- Mit einer älteren Basis bleibt alles beim eigenen Telefonbuch. Nur Tests, nicht auf der VM.

## 0.1.0-beta.43

- **„Absender anrufen“ wählt nicht mehr die Faxnummer** (Wunsch des Nutzers 19.12.2026): Im Telefonbuch (Ausgang → Telefonbuch) gibt es je
  Eintrag zusätzlich das freiwillige Feld „Telefonnummer zum Anrufen“. An einem empfangenen Fax ruft „Absender anrufen“ nur diese Nummer an.
  Fehlt sie, steht dort „Telefonnummer hinterlegen“: Der Knopf öffnet den Eintrag des Absenders im Telefonbuch oder einen neuen Eintrag, bei
  dem Name und Faxnummer schon eingetragen sind. Eine Telefonnummer, die gleich der Faxnummer ist, wird abgelehnt. Nur Tests, nicht auf der VM.

## 0.1.0-beta.42

- Das „+“ im Spaltenkopf (Posteingang, Ausgang, Telefonbuch) ist grün gefüllt wie in den anderen Modulen (Wahl des Nutzers 19.12.2026: Entwurf A). Nur Vorschau.

## 0.1.0-beta.41

- Hintergrunddienste (Verarbeiten, Post, KI) dürfen in den Meldeordner des Patientenverzeichnisses schreiben (`ReadWritePaths`), wie die
  Web-Einheit. Vorsorglich. Nicht auf der VM geprüft.

## 0.1.0-beta.40

- Hochladen in den Fax-Ausgang nimmt freiwillig Faxnummer und Name des Empfängers mit (Köpfe `X-Dokumente-Nummer`, `X-Dokumente-Name`): so legt
  Praxis → Öffnungszeiten → Vertretung den Fax-Bogen der Vertretungsanfrage gleich adressiert als Entwurf ab (Basis beta.376).
- Nur Tests, nicht auf der VM.

## 0.1.0-beta.39

- **Aufgabe zum Dokument auch für einen Arbeitsplatz** (z. B. Anmeldung, aus dem Modul Aufgaben; Wunsch des Nutzers 17.12.2026). Solche Aufgaben sehen alle.
- **„Mein Tag“ im Modul Aufgaben** zeigt die Zahl offener Aufgaben zu Dokumenten („für Sie“, „für Anmeldung“, „für alle“) mit Link hierher;
  erledigt wird weiter hier. Übertragen werden nur Tag, Ziel und Zahl (Austauschordner `dokumente_tasks`), nie Text, Absender oder Patient.
- Nur Tests, nicht auf der VM.

## 0.1.0-beta.38

- **Gleiche Breite auf allen Seiten** (Meldung des Nutzers 17.12.2026: beim Wechsel zwischen Posteingang, Ausgang und „Zu vidieren“ springen Breite und Knöpfe
  oben): Posteingang und „Zu vidieren“ waren 1900 px breit, Ausgang, Aufgaben und Einstellungen 1400 px. Jetzt alle Seiten gleich breit, mit festem Platz
  für die Bildlaufleiste (sonst verschob ihr Erscheinen alles um einige Pixel) und gleich hohem Kopf der Liste links.
- **Ausgang, E-Mail an Patienten** (Meldungen des Nutzers 17.12.2026):
  - Der Patient steht jetzt wie im Posteingang **oben in der Leiste** über Dokument und rechter Spalte; ohne Patient ist dort gleich die Suche im Telefonbuch
    offen („Kein Patient“, „Patient eintragen“), vorher war sie klein in der rechten Spalte.
  - **Umschalter „Per Fax | Per E-Mail“ eindeutig:** gewählter Weg grün mit Haken, der andere ein weißer Knopf; vorher sah der gewählte wie ausgegraut aus,
    und neben „Fax“ stand ein weißer Balken. Der Umschalter steht über der rechten Spalte.
  - **Von Hand eingetippte E-Mail-Adresse und Handynummer gehen nicht mehr verloren:** Der Knopf „Fragebogen zur Einwilligung schicken“ war ein eigenes
    Formular und schickte die Felder nicht mit; jetzt gehört er zum Senden-Formular. Wurde erst die E-Mail eingetippt und danach der Patient eingetragen,
    löschte das die Eingabe – jetzt nur noch beim Wechsel auf einen anderen Patienten.
  - **Handynummer aus dem Telefonbuch:** Hat ein Patient im Patientenverzeichnis kein eigenes Handyfeld, nimmt Dokumente die erste Handynummer unter
    seinen Telefonnummern (aus der eingelesenen T2med-Liste).
- **Symbole im Fax-Telefonbuch** (Wunsch des Nutzers 17.12.2026): je Eintrag freiwillig Arztpraxis, Krankenhaus, Apotheke, Pflegeheim, Labor oder Person;
  das Symbol steht in der Liste und auf den Favoriten-Knöpfen beim Senden. DB 8 (`fax_kontakte.symbol`). Die Symbole kommen aus der Basis (ab beta.370;
  mit älterer Basis bleiben sie leer).
- Nur Tests und Vorschau (Chromium), nicht auf der VM, nicht mit echtem Versand.

## 0.1.0-beta.37

- **Suche links filtert beim Tippen** (Meldung des Nutzers 17.12.2026: „die Suche ging nicht“): Das Suchfeld suchte erst nach Enter; beim Tippen passierte
  nichts, anders als in den Listen der anderen Module. Jetzt blendet die Liste beim Tippen im Browser alles aus, was nicht passt (Patient, Geburtsdatum,
  Patientennummer, Titel, Absender; ä = a), zusammen mit den Chips. Enter sucht wie bisher auf dem Server auch im Text aller Dokumente in Offen, Beim Arzt
  und Erledigt; passt beim Tippen nichts, steht dieser Hinweis unter der Liste. Gilt auch unter „Zu vidieren“. Ob das die Ursache beim Nutzer war, ist nicht
  bestätigt. Nur in der Vorschau (Chromium) und mit Tests geprüft.

## 0.1.0-beta.36

- **KIM und E-Mail: unvollständig übernommene Nachrichten werden nie gelöscht** (Frage und Auftrag des Nutzers 17.12.2026 „Lücke schließen“): Hat eine
  Nachricht mehr als 10 Anhänge (`MAX_DATEIEN`), einen Anhang über 30 MB oder einen Anhang, der sich nicht als Dokument lesen lässt, übernimmt Praxisherz,
  was geht, merkt die Nachricht als „teil“ (`lib/postabruf.py` Feld `ausgelassen`, `Post::abruf`) und löscht sie nie – auch nicht mit „nach dem Abruf löschen“.
  Vorher fielen solche Anhänge still weg und die Nachricht wurde gelöscht. Unter Einstellungen → E-Mail und KIM steht je Postfach
  „n Nachrichten nicht vollständig übernommen“ mit „Erledigt“ (Aktion `post-teil`, nur Admin, `Post::unvollstaendig|unvollstaendigErledigt`; auch ganze
  Nachrichten über der Größengrenze), dazu ein Hinweis für Admins. Jeder Anhang wird weiterhin ein eigenes Dokument mit den Angaben des eArztbriefs.
- **Chips der Liste:** „Scan“ zeigte alles außer Faxen (auch KIM, E-Mail, Hochgeladenes). Jetzt Fax, Scan und neu „KIM/E-Mail“ getrennt; mehrere Chips gelten
  zusammen. „Ohne Patient“ zählt einen aus dem Telefonbuch oder von Hand gewählten Patienten nicht mehr mit (Meldung des Nutzers 17.12.2026: „der Filter links geht nicht“;
  die Auswahlfelder unter „Filter“ funktionierten in der Vorschau – ob das die Ursache war, ist nicht bestätigt).
- Tests `tests/test_postabruf.py`, `tests/post.php`, `tests/seiten.php`. Nicht mit echtem KIM-Postfach, nicht auf der VM.

## 0.1.0-beta.35

- **Scaneingang: IP-Adresse statt Servername** (Rückmeldung des Nutzers 17.12.2026: am Scanner half der Pfad über die IP-Adresse): Der Hinweis unter
  Einstellungen → Eingänge sagt, dass am Scanner die IP-Adresse des Servers und die Anmeldung NTLMv2 einzutragen sind; den Pfad zum Kopieren zeigt die Basis
  (Basis 0.22.0-beta.368). README angepasst. Nur in Tests geprüft.

## 0.1.0-beta.34

- **Direkter Link zum Scaneingang** (Wunsch des Nutzers 17.12.2026): Unter Einstellungen → Eingänge und beim Ordner „Fax-Ausgang“ führt ein Link direkt zu
  Praxis → Drucker → „Ordner zum Ablegen (Windows-Freigabe)“ (`/verwaltung/drucker#ablage`, der Abschnitt klappt auf). Der frühere Menüweg „Einrichtung → Dienste →
  Netzwerkordner“ war falsch. README angepasst. Nur in Tests geprüft.

## 0.1.0-beta.33

- **Patient zwischen den Modulen (Basis 0.22.0-beta.360):** Patient dieses Browser-Tabs (aus T2med oder gewählt in einem anderen Modul) mit einem Klick ins Patientenfeld übernehmen („Patient aus diesem Tab übernehmen“, mit Patientennummer). Nur in Tests, nicht im Browser und nicht auf der VM geprüft.

## 0.1.0-beta.32

- **E-Mail an Patienten mit Einwilligung** (Wünsche des Nutzers 17.12.2026): E-Mail, Handy und Passwortweg kommen beim Wählen des Patienten
  aus Praxis → Patienten. Ohne schriftliche Einwilligung (Fragebogen, Unterschrift am Pad) oder mit dem Wunsch „Dokumente nur in der Praxis“
  steht ein gelber Hinweis; Senden geht dann nur mit dem Haken „mündlich zugestimmt“ (wird mit Ihrem Namen vermerkt). Daneben **„Fragebogen zur
  Einwilligung schicken“** mit einem Klick: Das Modul Fragebogen schickt ihn in der nächsten Minute (E-Mail, sonst SMS). Nicht auf der VM, nicht mit echtem Versand (E-Mail, SMS) geprüft; der Text der Einwilligung ist ein Entwurf und nicht rechtlich geprüft.

## 0.1.0-beta.31

- **Patientennummer aus dem Patientenverzeichnis der Basis** (Praxis → Patienten, Basis 0.22.0-beta.358): statt des Index im Austauschordner des
  Telefons liest Dokumente das Verzeichnis selbst (Verbindung `patienten`, `core_api = "11"`, `PraxisherzPatienten::finden`: Patientennummer,
  sonst Geburtsdatum und Name; zweiter Vorname oder „von“ nur auf einer Seite gehen auch). Nur Tests, nicht auf der VM.

## 0.1.0-beta.30

- **E-Mail an Patienten** (Wunsch des Nutzers 17.12.2026, Wahl: Entwurf A = ein Ausgang, je Eintrag Fax oder E-Mail; Weg nach Eingang vorbelegt): Der Ausgang
  nimmt neben Faxen jetzt E-Mails an Patienten auf. Eigener Drucker **„vPatient“** und eigener Netzwerkordner **„Patienten-Ausgang“** legen Entwürfe mit dem Weg
  E-Mail an (Faxdrucker und „Fax-Ausgang“ weiter mit Fax); am Dokument im Posteingang Knopf „An Patienten“; oben im rechten Feld Umschalter Fax | E-Mail an Patienten.
  Patient aus dem Telefonbuch oder von Hand, dazu E-Mail und Handy. Verschickt wird als **ZIP-Datei (AES-256)** oder **verschlüsseltes PDF** (qpdf, AES-256) über den
  Nachrichten-Ausgang der Basis (Anhang, Basis beta.355); Passwort **zufällig per SMS** (erst wenn die E-Mail verschickt ist; bis dahin nur verschlüsselt gespeichert,
  danach gelöscht) oder das **Geburtsdatum** (TTMMJJJJ). Betreff, Text und Dateiname nennen weder Titel noch Inhalt („Dokument TT.MM.JJJJ“). Stand je Eintrag
  (E-Mail wird verschickt → SMS → gesendet), Fehler mit Grund, „Erneut senden“. `src/Patientenpost.php`, `src/PatientenpostAnsicht.php`, Spalten `faxe.weg|patient|mail|geheim`
  (DB 7), höchstens 9 Faxdrucker (einer der zehn Drucker ist vPatient). Braucht `php-zip` (Update des Moduls installiert es) und die E-Mail der Basis, für das
  Passwort per SMS auch die SMS. Kontaktdaten aus der Kasse kommen später über die zentralen Patientenkontakte der Basis. Test `tests/patientenpost.php`,
  `tests/seiten.php`. **Nicht mit echtem Mail- und SMS-Versand, nicht mit dem Drucker vPatient unter Windows und nicht auf der VM geprüft.**

## 0.1.0-beta.29

- **Aufgaben mit Zeitangabe erst zum Termin offen** (Wunsch des Nutzers 16.12.2026: „Kontrolle PSA in 6 Monaten“ soll nicht von Anfang an offen sein): Ohne eingetragenes Datum liest `Dokumente::faelligAus` die Fälligkeit aus dem Text („in/nach 6 Monaten“, „3 Wochen“, „10 Tagen“, „einem Jahr“, „einem halben Jahr“, „3–6 Monaten“ = der frühere Zeitpunkt), gerechnet ab dem Datum des Briefs (sonst ab Eingang). Aufgaben mit Fälligkeit in der Zukunft zählen nicht als offen (Zähler, Hinweise, Liste) und stehen unter Aufgaben → „Geplant“ (eingeklappt) sowie am Dokument mit „ab <Datum>“; ab dem Tag sind sie offen. Gilt auch für Aufgaben mit von Hand eingetragenem späterem Datum. Test `tests/dokumente.php`. Nicht auf der VM geprüft.

## 0.1.0-beta.28

- Hinweistext zur KI nennt auch STACKIT und noirdoc (Basis beta.344).

## 0.1.0-beta.27

- **Betreff von eArztbriefen (KIM) schreibt die KI** (Wunsch des Nutzers 16.12.2026: Titel wie „FA Pneumologie: E-Arztbrief zu Vorname Nachname Geburtsdatum“ sind sinnlos): Der Titel aus der Arztbrief-Datei wird nicht mehr als Betreff übernommen (`Post::brief`, `Wissen::anwenden`); Absender, Datum und Patient aus der Datei bleiben. Schon eingegangene Dokumente behalten ihren Betreff (unter „Angaben ändern“ anpassbar). Test `tests/dokumente.php`. Nicht mit echtem KIM/KI-Dienst geprüft.

## 0.1.0-beta.26

- **Längere Titel in der Akte** (Meldung des Nutzers 16.12.2026): Per FHIR bis 160 statt 120 Zeichen (description, attachment.title), per GDT über die Basis (beta.340) bis 160 statt 60. Nicht mit T2med geprüft, ob es längere Titel ganz anzeigt.

## 0.1.0-beta.25

- Meldung ohne erkannten PC verweist auf den Weg über den Agent (Aufruf aus T2med, „Praxisherz öffnen“ am Symbol, „Diesen PC erkennen“; Basis beta.337). Haken heißt jetzt „mit KI-Zusammenfassung im Eintrag“ (Wunsch des Nutzers 16.12.2026: im GDT-Eintrag wahlweise die ganze Zusammenfassung): mit Haken stehen Titel, ganze Zusammenfassung der KI, erkannte Diagnosen, Medikation, Aufgaben und der Vermerk der Ärztin oder des Arztes im Eintrag, ohne Haken per GDT nur der Titel. Vorgabe in den Einstellungen wie bisher.

## 0.1.0-beta.24

- **GDT: Ablage nur an den PC dieses Browsers (Meldung des Nutzers 16.12.2026: Dokument „erledigt“, aber nicht in der Akte):**
  Kannte Praxisherz den Arbeitsplatz des Browsers nicht, ging der Auftrag an den nächsten beliebigen Agent, und das Dokument stand trotzdem
  auf „erledigt“. Jetzt lehnt die Ablage ab, wenn der PC unbekannt ist (Hinweis auf Mein Konto → Mein Arbeitsplatz) oder sein Agent sich nicht
  meldet; das Dokument bleibt offen. Der Verlauf nennt den PC, an den das Dokument ging (`Akte::gdtPlatz`).
- **Titel in T2med:** Auf dem GDT-Weg geht der Titel jetzt auch ohne Eintrag als Befundzeile (6220) mit, damit T2med den Karteieintrag nicht
  „Dokument <Datum>“ nennt; auf dem FHIR-Weg steht er lesbar in `attachment.title` (laut FAQ von T2med das Feld für den Titel; vorher ein
  Dateiname). Die Überschrift „Sonstiges“ lässt sich über die Schnittstelle nicht steuern. Tests `tests/dokumente.php`. **Nicht mit echtem T2med
  oder auf der VM geprüft.**

## 0.1.0-beta.23

- **Patientennummer aus dem Telefonbuch** (Wunsch des Nutzers 16.12.2026: für den GDT-Weg braucht T2med die Patientennummer): Erkennt die KI einen Patienten oder trägt jemand ihn von Hand ohne Nummer ein, sucht `Telefonbuch::ergaenzen` Nachname, Vorname (erstes Wort) und Geburtsdatum in der Datei des Moduls Telefon im Austauschordner `dokumente_telefon` (nur Prüfwerte). Genau eine Nummer ⇒ eingetragen und vermerkt; mehrere (z. B. gleiche Namen), kein Vorname oder kein Treffer ⇒ nichts. Läuft in `Akte::zuordnen` vor der Suche in T2med (auch für eArztbriefe) und nach dem Eintragen von Hand. Auf dem FHIR-Weg sucht Praxisherz weiter über die Anmeldung ohne Aufruf (Device Flow) direkt in T2med; die Nummer engt die Suche dann ein. Dienste `praxisherz-dokumente-ki` und `-post` dürfen den Austauschordner lesen. Test `tests/dokumente.php`. Nicht mit echtem Telefonbuch, T2med oder auf der VM geprüft.

## 0.1.0-beta.22

- **Modell bei IONOS vorbelegt** (Wahl des Nutzers 16.12.2026): Bleibt das Modellfeld unter Einstellungen → KI leer und ist IONOS gewählt, liest Llama 3.3 70B die Dokumente (genauer bei langen Arztbriefen; `Ki::modell`, Empfehlung der Basis). Das Feld bietet die IONOS-Modelle zur Auswahl. Nicht gegen echtes IONOS geprüft.

## 0.1.0-beta.21

- **GDT-Aufruf aus T2med scheiterte mit „Der Start konnte nicht verarbeitet werden“** (Meldung des Nutzers 16.12.2026): Der Starter rief `PraxisherzGdt::istAufruf(…)`, bevor die Modulhilfe der Basis geladen war; PHP sucht die Klasse vor den Argumenten (Fehler „Class not found“). Der Autoloader des Moduls lädt die Modulhilfe jetzt für alle Klassen der Basis (`Praxisherz…` ohne Namensraum). Test `tests/php/gdt.php`. Nicht mit T2med, nicht auf der VM geprüft.

## 0.1.0-beta.20

- **GDT-Weg zu T2med:** Steht Dokumente auf GDT, sucht das Modul nicht in T2med; „Für T2med übernehmen“ braucht die Patientennummer (aus dem Telefonbuch oder von Hand). Die Ablage geht als GDT-Ergebnis mit PDF und Eintrag an T2med (`Akte::ablegen`), am Arbeitsplatz, an dem sie ausgelöst wurde.
- Braucht Basis 0.22.0-beta.321 (core_api 9) und den Agent 2.10.0. Nur mit Tests geprüft, nicht mit T2med, nicht unter Windows, nicht auf der VM.

## 0.1.0-beta.19

- **Patientenkarte einheitlich (Wahl des Nutzers 14.12.2026: Entwurf A, „alle Module anpassen“):** Patient aus dem Telefonbuch als blaue Karte „Telefonbuch“; mit Patientennummer öffnet ein Klick auf das linke Feld oder den Namen die Akte (der eigene Knopf „Akte öffnen“ entfällt). Neu: Mülltonne rechts nimmt den Patienten vom Dokument. Nur mit Tests und in der Vorschau (Chromium) geprüft, nicht mit echtem T2med und nicht auf der VM.

## 0.1.0-beta.18

- **KIM: Befunde nach der Übernahme löschen, Rückmeldungen bleiben für T2med (Wunsch des Nutzers 14.12.2026):** KIM (POP3) kennt keine
  Markierung „abgerufen“; T2med holt alles, was noch im Postfach liegt. Praxisherz übernimmt bei KIM jetzt nur Befunde – Dienstkennung
  `Arztbrief`, `eArztbrief`, `KIM-Mail` oder ohne Kennung (`Post::BEFUND_DIENSTE`, `nur_dienste` im Auftrag an `lib/postabruf.py`) – und
  löscht sie mit dem Haken „Befunde nach der Übernahme im KIM-Postfach löschen“ beim nächsten Abruf. Alles andere (eAU, eEB, Abrechnung, DMP,
  andere Dienstkennungen) und Nachrichten mit Datensätzen für die Praxissoftware (LDT/xDT/DMP-Dateien, `fuer_praxissoftware`) übernimmt
  Praxisherz nicht und löscht sie nie. Neue KIM-Postfächer haben den Haken vorgewählt; **ein schon eingerichtetes KIM-Postfach muss man
  einmal öffnen, den Haken setzen und speichern.** Hilfetext angepasst. Grundlage: gematik, Primärsystem-Leitfaden zu KIM (Abruf per UIDL,
  Löschen per DELE). Die Liste der Dienstkennungen für DMP und Labor ist nicht veröffentlicht gefunden; Unbekanntes bleibt deshalb liegen.
- **eArztbrief: Patient gleich in T2med suchen:** Absender, Datum, Betreff und Patient aus der beiliegenden CDA-Datei wurden schon übernommen;
  die Suche in T2med lief aber erst nach der KI. Jetzt sucht der Postfach-Dienst den Patienten direkt nach der Aufbereitung
  (`Akte::briefeZuordnen`, je Dokument einmal, höchstens 10 je Lauf, Briefe der letzten 7 Tage; nur wenn T2med eingeschaltet und angemeldet ist).
  Genau ein Treffer = zugeordnet, mehrere = Auswahl an der Anmeldung.
- Nur mit Tests (nachgebaute POP3-Server, nachgestelltes T2med) geprüft, nicht mit echtem Clientmodul, T2med oder auf der VM.

## 0.1.0-beta.17

- Patientensuche nutzt jetzt das gemeinsame Suchfeld der Basis (`Praxisherz.telefonbuchSuche`, Basis 0.22.0-beta.314), damit die Auswahl in
  Dokumente und im Telefon gleich aussieht und sich gleich bedient; eigene Trefferliste und Stile entfallen. Regeln: `docs/MODUL-GESTALTUNG.md`
  („Patient wählen – gemeinsame Regeln“). Nur in der Vorschau geprüft.

## 0.1.0-beta.16

Patient suchen und Datum eintragen (Wünsche des Nutzers 14.12.2026; keine Entwürfe gezeigt, der Nutzer gab die Form vor).

- **Ein Suchfeld für den Patienten:** „Patient eintragen/ändern“ zeigt ein Feld, das im Telefonbuch des Moduls Telefon nach Namensteilen,
  Geburtsdatum (TT.MM.JJJJ) oder Patientennummer sucht (`GET /telefon/patienten/wahl`, ohne Telefonnummern). Ein Treffer (Klick oder Enter)
  übernimmt Name, Geburtsdatum und Patientennummer und speichert gleich; mit eingeschaltetem T2med sucht Dokumente den Patienten danach in T2med und
  nimmt nur den Treffer mit dieser Nummer – so lässt sich das Dokument ohne Aufruf aus T2med ablegen. Findet die Suche nichts (oder gibt es das
  Modul Telefon nicht), „Von Hand eintragen“ wie bisher. Stand `p_stand = telefonbuch` („Aus dem Telefonbuch“; die KI überschreibt ihn nicht).
- **Datum des Dokuments:** Datumsfeld, ohne Datum mit heute vorbelegt; wie in allen Datumsfeldern h = heute, g = gestern, m = morgen, + und − einen Tag.
- Im Browser (Chromium, Vorschau) geprüft; nicht mit echtem T2med, nicht auf der VM.

## 0.1.0-beta.15

KIM-Postfach einrichten (Meldung des Nutzers 14.12.2026: Anmeldung am Clientmodul abgelehnt; beim Mailserver des Anbieters stand die
Adresse des Clientmoduls).

- **Mailserver des Anbieters geprüft:** Eine IP-Adresse oder dieselbe Adresse wie beim Clientmodul lehnt das Speichern mit einer klaren
  Meldung ab; Beispiel und Hinweis im Formular nennen den Mailserver von kv.dox (`mail.akquinet.kim.telematik:995`) und wo er in T2med
  steht (im POP3-Benutzernamen zwischen dem ersten und dem zweiten „#“).
- **KIM ohne Passwort:** Bei kv.dox ist das Passwort des KIM-Kontos freiwillig. Ein KIM-Postfach lässt sich jetzt ohne Passwort speichern;
  ein gespeichertes Passwort löscht der Haken „Ohne Passwort abrufen“. E-Mail-Postfächer brauchen weiter ein Passwort.

Nur mit den Tests (nachgebauter POP3-Server) geprüft, nicht mit echtem Clientmodul oder auf der VM.

## 0.1.0-beta.14

Dokumentansicht aufgeräumt (Meldung des Nutzers 13.12.2026: rechte Leiste zu lang, Patient wieder nach oben, Abstand links anders als
in den anderen Modulen; Wahl aus drei Entwürfen: B).

- **Patient oben:** Die Patientenkarte steht bei jedem Dokument über Seitenbild und rechter Spalte, auch wenn noch kein Patient erkannt
  ist. „In T2med suchen“ und „Patient ändern“ sind Knöpfe in der Karte; das Formular und die Auswahl bei mehreren Treffern klappen
  darunter auf. Die Karte „Patient“ in der rechten Spalte entfällt.
- **Aktionen über dem Seitenbild:** In die Akte, An Arzt, Erledigt, Später, Aufgabe, Als Fax, Anhängen, Absender anrufen und Papierkorb
  stehen als Leiste im Kopf des Dokuments. Was Angaben braucht, öffnet ein Feld unter dem Knopf (immer nur eines; Esc oder ein Klick
  daneben schließt). Die Karte „Weiter“ entfällt.
- **Rechte Spalte kurz:** Offen bleiben nur Hinweise (Dringend, Vorlage, Wiedervorlage), Zusammenfassung, Kernaussagen und „Vidieren“.
  Angaben, Aufgaben, frühere Dokumente und Verlauf sind zugeklappte Zeilen mit Kurzinfo („Krankenhausbrief · 08.12.“, „1 offen“,
  „4 Einträge“).
- **Abstand links:** Der Inhalt hatte einen zweiten Seitenrand und stand deshalb 40 px weiter rechts als in Telefon und Signatur;
  jetzt gleich. Am Handy steht der Titel des Dokuments über den Knöpfen.

Nur in der Vorschau (Chromium, 1720/1500/390 px) geprüft, nicht auf der VM.

## 0.1.0-beta.13

Drei weitere Verbesserungen (Auswahl des Nutzers 13.12.2026 aus zehn Vorschlägen; keine Entwürfe gezeigt).

- **Medikation vorher/nachher:** Die KI nennt je Medikament, ob es neu ist, abgesetzt wurde oder die Dosis geändert wurde (dann mit
  „vorher → jetzt“). Die Karte „Kernaussagen“ zeigt das getrennt mit farbiger Marke, Abgesetztes durchgestrichen; der Karteieintrag
  nennt die Art mit. Früher erfasste Dokumente behalten ihre einfache Liste (sonst „Neu lesen lassen“).
- **„Zu tun“ mit einem Klick als Aufgabe:** An jedem Punkt steht ein Knopf, der daraus eine Aufgabe am Dokument anlegt (für alle);
  gibt es die Aufgabe schon, steht dort die Marke „Aufgabe“.
- **Dokument fotografieren:** Neue Seite „Dokument fotografieren“ (Bild-Knopf über der Liste, am Handy gedacht): Seite für Seite
  aufnehmen, dann „Fertig“. Der Browser verkleinert jedes Foto, der Server schneidet den Rand um das Blatt ab, dreht bis etwa 7 Grad
  gerade und hellt auf; mehrere Seiten werden ein Dokument (Eingang „Foto“). Liegen gebliebene Seiten verschwinden nach einem Tag.
  Keine perspektivische Entzerrung: das Blatt von oben aufnehmen.

Nicht geprüft: echtes Handy mit Kamera (nur Chromium mit einem gezeichneten Bild), echter KI-Dienst (liefert das Modell die Art je
Medikament?), VM.

## 0.1.0-beta.12

Zehn weitere Verbesserungen (Auswahl des Nutzers 13.12.2026 aus zwölf Vorschlägen; nicht gebaut: Rückfrage an den Absender per Fax,
Scan-Deckblatt mit QR-Code; keine Entwürfe gezeigt).

- **Laborbericht als eigene Art** (Kürzel „LAB“ in der Benennung, in Filter, Regeln und der Anweisung an die KI).
- **Kernaussagen:** Die KI liefert zusätzlich Diagnosen, Änderungen der Medikation und „Zu tun“ als Listen. Sie stehen in einer eigenen
  Karte unter der Zusammenfassung, in der Tagesübersicht und im Karteieintrag. Der Zusatz hängt immer an der Anweisung, auch an einer
  geänderten.
- **Unsichere Angaben:** Die KI nennt je Angabe (Patient, Datum, Absender), wie sicher sie ist. Was nicht sicher ist, trägt die Marke
  „bitte prüfen“. Wer die Angaben speichert, bestätigt sie damit.
- **Fundstellen im Dokument:** Name und Geburtsdatum des Patienten (gelb), das Datum des Schreibens (blau) sowie die Textstellen zu
  Diagnose und Medikation (grün) sind im Seitenbild markiert. Der Knopf mit der Lupe über dem Dokument blendet sie aus und ein.
  Braucht die Textebene der Datei (bei gescannten Seiten die Texterkennung).
- **Wiedervorlage:** Ein Dokument lässt sich mit Datum und Grund zurücklegen. Bis dahin steht es im neuen Reiter „Später“, am Tag selbst
  wieder oben im Posteingang mit der Marke „Wiedervorlage“. Die Suche findet es immer.
- **Tagesübersicht „Neu für Sie“:** Unter „Zu vidieren“ zeigt der Listen-Knopf alle Dokumente der Ärztin oder des Arztes auf einer
  Seite – Patient, Dringend-Grund, Frage der Anmeldung, Zusammenfassung, Kernaussagen – mit „Gesehen“ je Dokument.
- **Vertretung beim Vidieren:** Ist die Person abwesend, der ein Dokument vorgelegt wurde, sieht es die eingetragene Vertretung
  (Einstellungen → Vidieren und Aufbewahrung → Vertretung), sonst alle Ärztinnen und Ärzte. Wer abwesend ist, meldet das Modul Personal
  (ab 0.1.0-beta.50; nur Anmeldenamen je Tag, nie der Grund). Im Verlauf steht „in Vertretung für …“.
- **Von selbst ablegen nach dem Vidieren** (Einstellungen → T2med, Vorgabe aus): nur wenn das Dokument vorgelegt und ohne Vermerk
  vidiert wurde, der Patient in T2med gefunden ist und zum Text passt, keine Angabe unsicher ist und keine Aufgabe offen ist. Alles
  andere bleibt bei der Anmeldung. Braucht wie jede Ablage die Freigabe durch T2med.
- **Nur KI im Praxisnetz** (Einstellungen → KI): Eingeschaltet lässt sich kein externer Anbieter wählen; ein schon gewählter wird nicht
  mehr benutzt.
- **Frühere Dokumente:** Karte in der rechten Spalte mit den letzten Dokumenten desselben Patienten, die vom selben Absender zuerst.
- Datenbank 6 (`dokumente.kern`, `wieder`, `wieder_notiz`), neuer Austauschordner `dokumente_personal`.

Nur mit Tests und in der Vorschau (Chromium) geprüft. Nicht mit echtem KI-Dienst (ob ein Modell die neuen Felder und wörtliche
Textstellen zuverlässig liefert, ist offen), nicht mit T2med, nicht auf der VM. Markierungen auf von Hand gedrehten Seiten nicht geprüft.

## 0.1.0-beta.11

Leseansicht (Wunsch des Nutzers 12.12.2026: Dokumente schnell und groß lesen, gleichzeitig die Zusammenfassung sehen; Wahl: Entwurf A
mit dem Lesemodus aus Entwurf B).

- **Das Dokument ist größer:** Die Seite des Posteingangs nutzt breite Bildschirme aus (bis 1900 px statt 1400 px), Liste und rechte
  Spalte sind schmaler, die Seitenbilder schärfer (150 statt 110 dpi). Der Knopf links über dem Dokument blendet die Liste aus und ein
  (gemerkt je Browser).
- **Zusammenfassung immer im Blick:** eigene Karte ganz oben in der rechten Spalte, die beim Blättern im Dokument stehen bleibt. Die
  erkannten Angaben stehen kurz darunter; das Formular dazu klappt mit „Angaben ändern“ auf.
- **Lesemodus** (Knopf „Lesemodus“ oder Taste L): das Dokument über das ganze Fenster, bei mehreren Seiten zwei nebeneinander; oben eine
  Leiste mit Patient, „Dringend“, Zusammenfassung und „Dokument n von m“. Pfeiltasten blättern zum Dokument davor und danach, Enter =
  „Gesehen und weiter“ (nur für Ärztin oder Arzt bei vorgelegten Dokumenten), Esc zurück zur Liste. Der Lesemodus bleibt beim Blättern an.
- Nur in der Vorschau (Chromium) mit erfundenen Dokumenten geprüft; nicht auf der VM, nicht mit echten Faxen oder Scans.

## 0.1.0-beta.10

Zehn Verbesserungen (Auswahl des Nutzers 12.12.2026 aus dreizehn Vorschlägen; keine Entwürfe gezeigt). Datenbank 5.

- **Absender lernen:** Wird bei einem Fax, einer E-Mail oder einer KIM-Nachricht Art, Absender oder Kurzname korrigiert, merkt sich das
  Modul die Zuordnung zur Faxnummer bzw. Adresse und setzt sie beim nächsten Dokument von dort gleich ein – auch ohne KI und vor deren
  Vorschlag. Gemerkt wird nie etwas über Patienten. Aus- und zurücksetzbar unter Einstellungen → Regeln und Gelerntes.
- **Regeln ohne KI** (Einstellungen → Regeln und Gelerntes, nur Admin, höchstens 30): Wenn Eingang, Absender (Nummer/Adresse enthält …)
  und/oder ein Wort im Text zutreffen, dann Art, Absender, Kurzname festlegen, immer einer Ärztin, einem Arzt oder allen vorlegen und/oder
  nach n Tagen in den Papierkorb legen. Dringendes, Vidiertes und Dokumente mit offener Aufgabe wandern nie von selbst in den Papierkorb.
  Rang: eArztbrief vor Regel vor Gelerntem vor KI.
- **eArztbrief:** Liegt einer KIM-Nachricht die Datei des Arztbriefs (CDA-XML) bei, stehen Absender, Datum, Titel und Patient daraus sofort
  am Dokument. Dateien mit DOCTYPE oder ENTITY und Dateien über 2 MB werden nie gelesen. Nur aus der Spezifikation gebaut.
- **Sammelscans:** Knopf „Ab hier neues Dokument“ an jeder Seite ab der zweiten; unter „Weiter“ lässt sich ein anderes offenes Dokument
  anhängen (es wandert danach in den Papierkorb).
- **Doppelte:** Kommt fast derselbe Text innerhalb von 30 Tagen noch einmal (z. B. per Fax und per KIM), zeigt das Dokument „Vermutlich
  doppelt“ mit Verweis auf das andere; in der Liste steht „Doppelt?“. Gelöscht wird nichts von selbst.
- **Patient prüfen vor der Ablage:** Stehen Nachname oder Geburtsdatum des zugeordneten Patienten nicht im Text, warnt die Patientenkarte,
  und die Ablage in T2med verlangt den Haken „Der Patient stimmt“ (steht dann im Verlauf).
- **Suche über alle Bereiche und Filter:** Die Suche findet jetzt auch Erledigtes und was beim Arzt liegt (Papierkorb nur, wenn man dort
  sucht); darunter Filter nach Art, Eingang und Zeitraum.
- **Stapel und Tastatur:** „Mehrere wählen“ über der Liste, dann „Erledigt“ oder „Papierkorb“ für alle gewählten (höchstens 100).
  Tasten J/K = nächstes/voriges Dokument, E = erledigt, / = Suche.
- **Liegezeiten:** Hinweis für Anmeldung und Ärzte, wenn Dringendes länger als eingestellt (Vorgabe 4 Stunden, Einstellungen → Vidieren
  und Aufbewahrung) niemand ärztlich gesehen hat. Einstellungen → Auswertung zeigt die letzten 30 Tage: Eingänge je Weg, Erledigtes,
  übliche Zeit bis erledigt und bis Dringendes gesehen ist – nie Namen oder Inhalte.
- **Absender anrufen:** Bei Faxen mit Absendernummer öffnet ein Knopf das Modul Telefon mit vorbelegtem Wählfeld (ab Telefon beta.105).
- Nicht gebaut (Wunsch des Nutzers): Senden per KIM, Fax-Deckblatt, Aufgaben im Modul Aufgaben.
- Nicht geprüft: echte eArztbriefe/KIM, T2med, VM; Schwelle der Doppelt-Erkennung (85 % gemeinsame Wörter) nur an erfundenen Texten.

## 0.1.0-beta.9

- **E-Mail und KIM als Eingang** (Einstellungen → E-Mail und KIM, nur Admin; Auftrag des Nutzers 12.12.2026, Anbieter des Nutzers: kv.dox):
  bis zu fünf Postfächer, die das Modul jede Minute abruft. PDF- und Bildanhänge (JPEG, PNG; kleine Bilder wie Logos nicht) kommen als
  Dokumente in den Posteingang und laufen wie Scan und Fax weiter (Aufbereitung, KI, Benennung, Ablage). Absender steht am Dokument,
  Betreff und Name des Anhangs im Verlauf. Nachrichten ohne solchen Anhang bleiben unberührt. Nur Empfang.
  - **E-Mail (auch eFax):** IMAP oder POP3 mit Benutzername und Passwort (bei manchen Anbietern App-Passwort). Microsoft 365 geht so nicht.
  - **KIM:** POP3 beim KIM-Clientmodul im Praxisnetz; angemeldet wird mit KIM-Adresse, Mailserver des Anbieters und dem Aufrufkontext des
    Konnektors (Mandant, Client-System, Arbeitsplatz). Rückmeldungen zur eAU, Abrechnung und ähnliche Dienste (`Post::OHNE_DIENSTE`)
    werden übersprungen. Konnte das Clientmodul eine Nachricht nicht entschlüsseln, versucht das Modul es alle zehn Minuten erneut.
  - **Gelöscht wird nichts,** außer der Haken „nach der Übernahme löschen“ ist gesetzt (für ein Postfach bzw. eine KIM-Adresse nur für
    Praxisherz) – und dann nur Nachrichten, aus denen ein Dokument wurde. Ohne Haken liest Praxisherz nur mit; ruft auch T2med das
    KIM-Postfach ab, muss Praxisherz vorher abrufen (in T2med das Abrufintervall für KIM länger stellen).
  - **Beim Anlegen** wird nur gemerkt, was schon im Postfach liegt (sonst käme alte Post in den Eingang); auf Wunsch auch das übernehmen.
  - **Zertifikat:** Zeigt der Server ein nicht öffentlich beglaubigtes Zertifikat (beim Clientmodul üblich), nennt „Speichern und prüfen“
    den Abdruck; nach der Bestätigung verbindet sich das Modul nur noch mit genau diesem Zertifikat. Unverschlüsselt geht es nur zu
    Adressen im Praxisnetz.
  - Scheitert der Abruf länger als 30 Minuten, sehen Admins einen Hinweis. Passwörter liegen verschlüsselt im Modul und werden nie
    angezeigt oder protokolliert.
  - Technik: `src/Post.php`, `src/PostAnsicht.php`, `lib/postabruf.py` (nur Python-Bordmittel, neues Paket `python3`), Dienst
    `praxisherz-dokumente-post.service|timer` (läuft nur mit Marke `post.an`), Tabelle `post_gesehen` (DB 4), neue Quelle „E-Mail“.
  - **Nicht geprüft:** echtes KIM-Clientmodul (kv.dox), Konnektor, echter Mailanbieter, T2med daneben, VM. Die Schreibweise des
    KIM-Benutzernamens und die Kopfzeilen `X-KIM-Dienstkennung`/`X-KIM-DecryptionResult` stammen aus der Spezifikation, nicht aus einem
    Versuch. Getestet mit nachgebauten POP3-/IMAP-Servern. eArztbrief-XML wird nicht ausgewertet (nur das PDF). Keine Entwürfe gezeigt.

## 0.1.0-beta.8

- **Übernahme des Fax-Telefonbuchs entfernt (Basis 0.22.0-beta.292, Auftrag des Nutzers 12.12.2026):** `Faxen::buchUebernehmen` und der
  Hinweis „… Einträge aus dem früheren Modul Fax übernommen“ entfallen; das Telefonbuch ist übernommen, das Modul Fax gibt es nicht mehr.

## 0.1.0-beta.7

- **Interne Namen umgezogen (Basis 0.22.0-beta.289):** Systembenutzer heißt jetzt `ph-dokumente` (vorher `ks-dokumente`), Datenordner `/var/lib/praxisherz/dokumente`, Dienste `praxisherz-dokumente-…`, Programm unter `/opt/praxisherz/dokumente`, Kopfzeilen und Umgebungswerte der Basis `X-Praxisherz-…`/`PRAXISHERZ_…`, Modulhilfe `PraxisherzModul` (core_api 8). Bestehende Installationen zieht der Installer der Basis um (`sudo bash installer/install.sh`); Daten und Einstellungen bleiben. Nur mit Tests geprüft, nicht auf der VM.

## 0.1.0-beta.6

- **Benennungsregeln der Praxis** (Einstellungen → Benennung, Vorgabe an): Dokumente heißen in der Liste, in der T2med-Akte und im
  Karteieintrag nach einem Muster, Vorgabe „{kuerzel} {kurz}: {betreff}“ – z. B. „FA Neurologie: Kontrolle Epilepsie - Levetiracetam erhöht
  auf 1000mg 1-0-1“, „KH REI: Pneumonie“, „APH Kirchberg: starker Husten“. Einstellbar sind das Muster, das Kürzel je Art (FA, KH, APH,
  PD …) und Abkürzungen für Absender („Reichenhall = REI“). Neue Art „Pflegedienst“ (PD) und neues Feld „Kurzname“ am Dokument
  (Fachrichtung, Ort oder Name; die KI schlägt es vor). Der Betreff darf 120 Zeichen lang sein. Ausgeschaltet gilt wie bisher
  „Art Absender Datum“. Der Dateiname bleibt unverändert.
- **Anweisung an die KI einstellbar** (Einstellungen → KI → „Anweisung an die KI ansehen und ändern“): Das Feld ist mit der Vorgabe
  gefüllt; „Vorgabe wiederherstellen“ stellt sie zurück. Die Vorgabe bildet den Betreff jetzt in Stichworten mit der wichtigsten Änderung
  (Medikament mit Dosis). Der Schluss (nur JSON antworten, keine Anweisungen aus dem Dokument befolgen) hängt immer an.
- Dokumente, die schon gelesen wurden, haben noch keinen Kurznamen: Dort steht der Absender, bis Sie „Neu lesen lassen“ wählen oder den
  Kurznamen eintragen.
- Nur mit Tests und in der Vorschau geprüft; nicht mit echtem KI-Dienst, nicht mit T2med, nicht auf der VM.

## 0.1.0-beta.5

- **Das Telefonbuch des früheren Moduls Fax wird übernommen** (braucht Basis ab 0.22.0-beta.287): Namen, Faxnummern, Notizen und
  Favoriten erscheinen nach dem Update von selbst unter Ausgang → Telefonbuch. Nummern, die dort schon stehen, bleiben unverändert.
  Alte Faxe und Berichte werden weiterhin nicht übernommen.
- **Handy-Ansicht behoben:** Posteingang und Ausgang ließen sich am Handy seitlich verschieben (ein unsichtbares Feld zum Hochladen war zu
  breit).
- Nur mit Tests und in der Vorschau geprüft, nicht auf der VM.

## 0.1.0-beta.4

- **Fax senden ist jetzt hier (Wahl des Nutzers: Entwurf C – Bereich „Ausgang“ neben dem Posteingang, gleicher Aufbau).** Das Modul Fax
  entfällt; bitte unter Einrichtung → Module entfernen. Braucht Telefon ab 0.1.0-beta.101 und Basis ab 0.22.0-beta.285.
- Links alle Faxe mit den Reitern „Zu senden“ (Entwürfe, wartende, gescheiterte), „Gesendet“ und „Telefonbuch“; in der Mitte das
  Dokument; rechts Empfänger und – nach dem Senden – jeder Versuch mit Uhrzeit, Ergebnis und Einstellung.
- Ein Fax entsteht durch Drucken auf einen Faxdrucker (vFax1 …; Drucker mit fester Nummer senden sofort), Hineinziehen einer PDF-Datei,
  Ablegen im Netzwerkordner „Fax-Ausgang“ oder über „Als Fax senden“ an einem Dokument des Posteingangs.
- Telefonbuch mit Favoriten und „zuletzt benutzt“; bis zu fünf Empfänger (jeder bekommt ein eigenes Fax); mehrere Entwürfe lassen sich
  zu einem Fax zusammenfügen; „Erneut senden“, „Als Entwurf“ und Abbrechen eines wartenden Faxes.
- Sonderrufnummern bleiben gesperrt, das Ausland nur nach Freigabe (Einstellungen → Fax, nur Admin). Gesendete Faxe verschwinden nach
  90 Tagen (einstellbar), Entwürfe nach 14 Tagen. E-Mail bei jedem empfangenen Fax einstellbar. Neues Recht „Faxe senden“ (für MFA vorgewählt).
- Empfangene Faxe kommen jetzt direkt vom Telefon in den Posteingang; der Schalter „Faxe übernehmen“ entfällt.
- **Nicht übernommen:** Telefonbuch, alte Faxe und Berichte des Moduls Fax (Telefonbuch bitte neu eintragen), die Ablage empfangener Faxe
  im Netzwerkspeicher und der Lauschordner auf dem Netzwerkspeicher.
- Eigener Code von Praxisherz. Nur mit Tests und in der Vorschau geprüft; nicht auf der VM, nicht mit echter Leitung oder Faxgerät, der
  Faxdrucker nicht unter Windows.

## 0.1.0-beta.3

- **Empfangene Faxe liegen nur noch hier** (mit Fax ab 0.1.0-beta.48): Solange „Empfangene Faxe übernehmen“ eingeschaltet ist, meldet das
  Modul das jede Minute an das Modul Fax; neue Faxe erscheinen dann nicht mehr zusätzlich im Faxeingang. Ausschalten stellt den früheren
  Zustand wieder her. Nur mit Tests geprüft.

## 0.1.0-beta.2

- **Die KI kommt jetzt aus der Basis** (ab Basis 0.22.0-beta.281, Einrichtung → Verbindungen → KI-Anbieter): Unter Dokumente → Einstellungen →
  KI wählen Sie nur noch einen der dort eingerichteten Anbieter; Adresse und Schlüssel liegen nicht mehr im Modul. Bei einem externen
  Anbieter bleibt die Zustimmung zu den Datenschutz-Hinweisen im Modul nötig. **Eine frühere KI-Einstellung des Moduls gilt nicht mehr:**
  Anbieter in der Basis anlegen und hier neu wählen.
- Die Reihenfolge zwischen Telefon und Dokumenten regelt die Basis; die eigene Wartezeit des Moduls und der Austauschordner mit dem
  Telefon entfallen. Ist die KI beschäftigt, versucht es der Dienst später erneut, ohne das als Fehler zu zählen.
- Nur mit Tests und nachgestelltem Anbieter geprüft; nicht auf der VM, nicht mit echtem KI-Dienst.

## 0.1.0-beta.1

- **Erste Fassung (Stufe 1, Wahl des Nutzers: Entwurf A – Liste links, Dokument in der Mitte, Erfassung und Aktionen rechts).**
- Eingänge: Netzwerkordner „Scaneingang“, empfangene Faxe (Modul Fax ab 0.1.0-beta.47), Hochladen im Browser bis 7 MB. Dieselbe Datei kommt
  nicht doppelt in den Eingang; Unlesbares aus dem Scaneingang wandert in den Ordner `scan-fehler`.
- Aufbereitung im Hintergrund: leere Seiten entfernen, Text erkennen (Tesseract, deutsch) mit Textebene im PDF, Seiten gerade drehen, große
  Dateien verkleinern (nach der Texterkennung, damit der Text gut erkannt wird). Scheitert ein Schritt, kommt das Dokument unverändert an.
- KI: Art, Absender, Datum, Betreff, Zusammenfassung, Patient, Dringlichkeit. Eigener Server im Praxisnetz oder externer Dienst (dieser nur nach
  bestätigtem Datenschutz-Hinweis, mit Name und Zeit vermerkt; neues Ziel = neue Bestätigung). Drei Versuche, danach kommt das Dokument ohne
  Erfassung in den Posteingang. Beim eigenen KI-Server hat das Telefon auf Wunsch Vorrang (Telefon ab 0.1.0-beta.98), höchstens 30 Minuten.
- T2med (Vorgabe aus, braucht die Anmeldung ohne Aufruf aus der Akte und die Freigabe durch T2med): Patient einzeln suchen, Dokument als PDF
  in die Akte, auf Wunsch mit Karteieintrag (Kürzel einstellbar, Vorgabe „n“). Das Dokument geht nie doppelt.
- Vidieren, Aufgaben am Dokument, Papierkorb, Aufbewahrung erledigter Dokumente (Vorgabe 30 Tage), Hinweise für „Mein Überblick“ (nur Zahlen).
- **Annahmen, weil dazu keine Antwort vorlag:** Die Anmeldung entscheidet, was vorgelegt wird; Dringendes liegt zusätzlich von selbst bei den
  Ärztinnen und Ärzten. KIM folgt später. Die Arten sind die vier genannten und „Sonstiges“.
- **Nicht geprüft:** VM, echter Scanner, echtes Fax, echter KI-Dienst (auch nicht die Modellnamen der Vorschläge), T2med. Datenschutz-Text nicht
  rechtlich geprüft. Aufgaben liegen im Modul selbst, nicht im Modul Aufgaben.
