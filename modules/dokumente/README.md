# Dokumente

Posteingang der Praxis für Faxe, gescannte Post und hochgeladene Dateien – und der Ort, an dem die Praxis Faxe sendet. Versionen und Änderungen: [RELEASE.md](RELEASE.md).

![dokumente-start](../../docs/screenshots/dokumente-start.png)

![dokumente-lesen](../../docs/screenshots/dokumente-lesen.png)

![dokumente-antwort](../../docs/screenshots/dokumente-antwort.png)

![dokumente-mitteilen](../../docs/screenshots/dokumente-mitteilen.png)

![dokumente-fristen](../../docs/screenshots/dokumente-fristen.png)

![dokumente-emails](../../docs/screenshots/dokumente-emails.png)

![dokumente-ausgang](../../docs/screenshots/dokumente-ausgang.png)

![dokumente-merkblaetter](../../docs/screenshots/dokumente-merkblaetter.png)

![dokumente-einstellungen](../../docs/screenshots/dokumente-einstellungen.png)

## Was es kann

- **Groß lesen mit Zusammenfassung:** Das Dokument nutzt den ganzen Bildschirm aus, die Zusammenfassung steht rechts oben immer im Blick.
  Sie ist dort direkt änderbar (anklicken, tippen, Feld verlassen = gespeichert); der Text der KI lässt sich wiederherstellen.
  Der Lesemodus (Knopf über dem Dokument oder Taste L) zeigt das Dokument über das ganze Fenster, zwei Seiten nebeneinander, oben Patient,
  „Dringend“ und Zusammenfassung; Pfeiltasten blättern zum nächsten Dokument, Enter = „Gesehen und weiter“, Esc zurück.
- **Bearbeitung:** Rechts steht, was Anmeldung und Ärztinnen, Ärzte mit dem Dokument gemacht haben, das Neueste zuerst. Eingang, KI und Aufbereitung stehen unter „Mehr → Technischer Verlauf“.
- **Titel mit einem Klick ändern:** Der große Titel über dem Dokument lässt sich anklicken und umschreiben (Enter speichert, Esc bricht ab).
  Ein eigener Titel bleibt, auch wenn KI, Regeln oder Benennung etwas anderes vorschlagen, und steht so in der Akte; der Dateiname bleibt.
  Darunter „In die Akte“, „An Arzt“, „Erledigt“, rechts „Aufgabe“ und „Mehr“ mit allem Seltenen.
- **Dem Absender antworten:** Ein Knopf „Antworten“ für KIM, Fax, E-Mail und Anrufen (`AntwortFeld`, `schreiben.js`). Gezeigt wird nur, was im Verzeichnis steht und eingerichtet ist; vorgewählt ist der
  „Standardweg für Antworten“, sonst E-Mail bei E-Mails und KIM vor Fax. Beim Wechseln bleibt der Text stehen. Per KIM gehen das Fax oder Dokument selbst (abwählbar) und bis zu fünf PDF-Dateien mit, zusammen
  höchstens 10 MB; per E-Mail nur Text mit neutralem Betreff. „Senden und erledigt“ legt das Dokument weg.
- **Auf ein Fax antworten:** Ist Fax vorgewählt (sonst oben im Schreibfeld „Fax“), öffnet „Antworten“ ein Textfeld direkt auf dem Fax, von selbst im größten leeren Bereich (verschieben und Größe
  ändern mit Maus, Finger oder Pfeiltasten). Praxis, Datum und Name stehen automatisch darunter; reicht der Platz nicht, kommt die Antwort auf
  eine eigene Seite davor. Textbausteine (Praxis → Texte und Signatur, Weg „Fax“) und bis zu drei Vorschläge der KI füllen nur das Feld, gesendet
  wird nie von selbst. Fehlende Angaben stehen als „…“ im Text; solange eines da ist, lässt sich das Fax nicht senden. „Zurückfaxen“ geht an
  die Nummer des Absenders. In die Akte kommt danach nur die Antwort als Text (Vorwahl), das Fax mit Antwort, beides oder nichts – erst wenn
  das Fax angekommen ist. Klappt es nicht, bleibt das Dokument offen und meldet es rot; der Text bleibt zum erneuten Senden.
  Liegt der Text auf Gedrucktem, warnt die Seite. Als fehlende Angabe gelten auch „___“, „XX“ und „[ ]“; Dosis, Tag oder Uhrzeit, die nicht im
  Fax stehen, ersetzt Praxisherz in den KI-Vorschlägen durch „…“. Dringendes, das noch niemand ärztlich gesehen hat, bleibt nach dem Faxen offen.
  Antwortet T2med beim Schreiben nicht eindeutig, fragt das Dokument nach, statt den Eintrag zu wiederholen („Antwort in die Akte“ oder
  „Steht schon in der Akte“); so lange lässt sich das Fax nicht löschen.
- **Direkt am Dokument faxen:** „Senden“ faxt jedes Dokument sofort an den Absender, einen Favoriten oder einen Eintrag mit Faxnummer, auf Wunsch
  „danach erledigt“. In der Liste steht „Fax unterwegs“, „Fax angekommen“ oder „Fax nicht angekommen“. Für mehrere Empfänger, Anhänge oder KIM:
  „Mehr → In den Ausgang legen“. Entwürfe, die länger als zwei Stunden liegen, zählen am Knopf „Ausgang“; nach 30 Tagen (Vorgabe) werden sie gelöscht.
- **Fax ans Pflegeheim vorgewählt:** Wohnt der Patient des Dokuments laut Verzeichnis in einem Heim, steht dessen Faxnummer schon als Empfänger da
  (Wohnbereich vor Heim, „Heim des Patienten“). Gibt es einen Absender oder haben Sie selbst gewählt, geht das vor, und das Heim ist ein Klick daneben. Gesendet wird nie von selbst;
  wechselt der Patient, wechselt die Vorwahl mit. Ohne sichere Zuordnung wird nichts vorgewählt.
- **Beim Vidieren gleich eine Aufgabe geben:** Punkte aus „Zu tun“ stehen als Knöpfe neben „Gesehen und Aufgabe“, ein Tipp genügt (ein vorher getippter Text steht dann in der Aufgabe) –
  auch in der Übersicht und im Lesemodus (dort wird auch der eigene Vermerk per Haken zur Aufgabe). „Erledigt“ fragt nach, solange eine Aufgabe offen ist.
- **Vidieren mit einem Tipp:** Unter dem Brief stehen „Termin vereinbaren“, „Patient anrufen“, „Medikamentenplan anpassen“ und „Nur ablegen“, geordnet nach „Gesehen und Aufgabe“, „… und Nachricht“, „… ohne Aufgabe“. Ein Tipp vermerkt den Brief
  als gesehen, gibt der Anmeldung die Aufgabe (oder nur den Vermerk) und öffnet den nächsten Brief; ein getippter Vermerk geht mit. Welche Knöpfe dastehen, in welcher Reihenfolge
  und mit welcher Frist, legt die Praxis unter Einstellungen → Arzt und Akte fest. Die Knöpfe gibt es auch in „Neu für Sie“ und im Lesemodus.
- **Rückgängig:** Nach „Gesehen“, „Erledigt“, Papierkorb und „Mehrere erledigen“ steht oben ein Satz („Erledigt: Max Mustermann, …“) mit „Rückgängig“, so lange wie unter
  Praxis → Texte und Signatur eingestellt. Bei „Gesehen“ geht auch die Aufgabe zurück. Was in T2med steht oder verschickt ist, bleibt; das steht dabei. Hat inzwischen jemand
  weitergearbeitet, bleibt es, wie es ist.
- **Beim Arzt und zurück:** In „Beim Arzt“ steht, seit wann etwas liegt („seit 10:12“, „seit gestern“). Wartet etwas länger als einen Praxistag, erinnert Praxisherz höchstens
  einmal am Tag, nie an geschlossenen Tagen. Kommt ein Brief mit Vermerk oder Aufgabe zurück, steht er im Posteingang unter „Vom Arzt zurück“, mit dem Auftrag in der Zeile;
  Dringendes bleibt ganz oben.
- **Von mir vergeben** (unter „Aufgaben“): alles, was Sie angeordnet haben, auch an die Anmeldung und als Vermerk: offen mit „seit …“, darunter das Erledigte der letzten sieben
  Tage mit Name und Uhrzeit. Ist etwas nach drei Praxistagen noch offen (dringende Briefe: nach einem), steht es auf Ihrer Startseite.
- **Befund mitteilen:** „Mitteilen“ am Dokument schickt dem Patienten mit einem Klick eine von vier festen Nachrichten: unauffällig, bitte Termin vereinbaren, bitte anrufen,
  Rezept oder Änderung liegt bereit. Der Text steht vorher da und nennt nie Werte, Diagnosen, Art des Befunds oder den Namen (ändern: Praxis → Texte und Signatur). Per SMS
  oder E-Mail nur mit eingetragener Einwilligung; fehlt sie, gibt es „Patient anrufen“ und „Fragebogen zur Einwilligung schicken“. Die Anmeldung kann das erst, wenn der Befund
  vidiert ist; beim Vidieren gibt es dafür „Patient informieren: unauffällig“ und „… Termin“. „Rückgängig“ wie überall, danach steht am Dokument „Mitgeteilt … per SMS“.
  Ging die Nachricht nicht hinaus, ist das Dokument wieder offen und die Startseite sagt es.
- **Anfragen mit Frist:** Schreibt eine Kasse, der Medizinische Dienst, die Rentenversicherung, ein Amt, Gericht oder eine Versicherung, schlägt Praxisherz die Frist aus dem Brief
  vor („bis zum …“, „innerhalb von 14 Tagen“). Ein Klick bestätigt sie; ohne Fund 1, 2 oder 4 Wochen antippen. „Frist 12.01.“ steht in der Liste (Reiter „Fristen“) und beim Arzt,
  gelb ab drei Praxistagen vorher, rot am Tag. Ist das Antwortfax angekommen, fragt Praxisherz, ob die Anfrage damit beantwortet ist.
- **Merkblätter:** Eigene PDF-Dateien der Praxis (Ausgang → Merkblätter) mit Stichwörtern und Stern je Person. In jeder Patientenkarte – auch in der Übersicht des Patienten und am
  Anliegen im Telefon – gibt „Merkblatt geben“ sie mit einem Klick aus: drucken, per E-Mail, mit eingetragenem Link auch per SMS
  oder als QR-Code am Bildschirm und auf dem Bondrucker. Mitgeliefert wird keines. Gedruckt wird am Drucker, der dem PC zugeordnet ist (Einrichtung → Arbeitsplätze →
  „Drucker je PC“), sonst am Drucker für alle.
- **Patient erinnern:** Steht unter „Zu tun“ eine Kontrolle („in 6 Monaten“, „jährlich“), ist daneben „Patient erinnern“ mit Anlass und Datum vorbelegt, dazu die Stelle
  wörtlich aus dem Brief. Vorgemerkt wird erst mit „Vormerken“, nie von selbst; „Rückgängig“ steht am Dokument. Auch ohne Vorschlag unter „Mehr“, ebenso beim Vidieren und in „Neu für Sie“. Braucht einen sicher
  zugeordneten Patienten; verschickt wird erst im Recall (Praxis → Recall) und nur mit Einwilligung.
- **Hausbesuch mit einem Klick:** Das Symbol mit dem Arztkoffer in der Patientenleiste des Dokuments (z. B. Fax aus dem Heim) merkt den Besuch für heute vor, mit dem Grund (Praxis → Hausbesuche).
- **Auf die Liste für den nächsten Kontakt:** Was erst beim nächsten Besuch des Patienten wichtig ist, setzt „Auf die Liste“ an der Patientenkarte, beim
  Vidieren stattdessen am Dokument („Beim nächsten Kontakt“: oben, im Lesemodus und unter dem Brief), auf die Liste des Patienten. Der Text kommt aus „Zu tun“ der KI (mehrere einzeln wählbar), sonst aus dem
  Betreff, und lässt sich vorher ändern. Das Dokument geht seinen Weg unverändert weiter und trägt „auf der Liste“, bis dort alles abgehakt ist.
- **Kernaussagen und Markierungen:** Die KI nennt Diagnosen, geänderte Medikamente und „Zu tun“ als Listen; im Seitenbild sind Patient,
  Datum und die Textstellen zu Diagnose und Medikation farbig markiert, unsichere Angaben tragen „bitte prüfen“. Die Karte „Frühere
  Dokumente“ zeigt, was zu demselben Patienten schon da ist.
- **Wiedervorlage, Tagesübersicht, Vertretung:** Dokumente lassen sich mit Datum zurücklegen (Reiter „Später“). Ärztinnen und Ärzte sehen
  unter „Zu vidieren“ auf Wunsch alle Zusammenfassungen auf einer Seite („Neu für Sie“). Ist jemand laut Urlaubsplan (Modul Personal)
  abwesend, sieht die Vertretung die vorgelegten Dokumente; „An Arzt“ zeigt gleich, wer heute fehlt und wer vertritt. Wer wen vertritt, steht einmal für
  Briefe und Rückfragen unter Einrichtung → Benutzer und Gruppen → Vertretung. Auf Wunsch legt Praxisherz eindeutig zugeordnete Dokumente nach dem Vidieren
  von selbst in die Akte oder schon beim Vorlegen („An Arzt“; der Karteieintrag mit dem Vermerk folgt dann nach dem Vidieren), und die KI lässt sich auf das Praxisnetz beschränken.
- **Richtige Akte:** Stehen Name und Geburtsdatum des Patienten nicht im Text oder war der Text kaum lesbar (Foto, Handschrift, schlechtes Fax), weist
  Praxisherz oben darauf hin. Vor der Ablage klicken Sie einmal auf „Patient stimmt“; von selbst geht ein solches Dokument nicht in die Akte.
  Wählen Sie den Patienten bei kaum lesbarem Text selbst aus, genügt das. Bei sehr kurzen E-Mails fragt erst „In die Akte“ nach. Hängen Sie ein anderes
  Dokument an, prüft Praxisherz neu.
- **Fotografieren mit dem Handy:** Papier Seite für Seite aufnehmen; Praxisherz schneidet zu, dreht gerade, hellt auf und legt die
  Seiten als ein Dokument in den Posteingang. Die Medikation steht in den Kernaussagen getrennt nach neu, abgesetzt und Dosis geändert;
  aus jedem Punkt unter „Zu tun“ wird mit einem Klick eine Aufgabe.
- **Kennt die Absender aus dem Verzeichnis der Praxis:** an Faxnummer, E-Mail- oder KIM-Adresse. Bei Scans schlägt Praxisherz den Absender nur vor, wenn genau eine
  Einrichtung passt (Name, oder Telefon, Fax oder Adresse im Briefkopf) – ein Klick übernimmt ihn. Beim Tippen im Feld „Absender“ erscheinen die Einrichtungen aus dem
  Verzeichnis; unbekannte kommen mit „Ins Verzeichnis“ hinein, Patienten und Sammeladressen (Faxdienst, „noreply“, Scanner) nie.
- **Lernt und folgt Regeln, auch ohne KI:** Korrekturen an Art, Absender und Kurzname merkt sich das Modul je Faxnummer oder Adresse, bei Scans Absender und Kurzname je
  gelesenem Absender (als Vorschlag); feste
  Regeln (Einstellungen → Regeln für Dokumente) legen Art und Absender fest, legen immer vor oder räumen Werbung nach einigen Tagen weg.
  Arztbriefe per KIM bringen Absender, Datum und Patient aus der beiliegenden Datei mit; den Patienten sucht das Modul gleich in T2med.
- **Hilft beim Abarbeiten:** Sammelscans trennen und Teile zusammenfügen, Doppelte erkennen, Warnung vor der Ablage, wenn der Patient nicht
  zum Text passt, Suche über alle Bereiche mit Filtern, mehrere Dokumente auf einmal erledigen, Tasten J/K/E, Hinweis auf zu lange liegendes
  Dringendes und eine kleine Auswertung der letzten 30 Tage.
- **Patientennummer von selbst:** Erkennt die KI einen Patienten, sucht Praxisherz Name, Vorname und Geburtsdatum im Patientenverzeichnis der Basis (Praxis → Verzeichnis). Passt genau ein Patient, steht seine Patientennummer am Dokument (nötig für den Weg über GDT).
- **Patient schnell finden:** Ein Suchfeld sucht im Patientenverzeichnis der Basis nach Namensteilen, Geburtsdatum oder Patientennummer; ein
  Treffer genügt, damit das Dokument mit der Patientennummer in T2med gefunden und abgelegt werden kann. Findet es nichts, trägt man von Hand ein.

- **Eingänge:** Netzwerkordner „Scaneingang“ (PDF, PNG, JPEG vom Scanner), empfangene Faxe (über die Leitung des Moduls Telefon), Hochladen im Browser
  (auch per Ziehen auf die Liste), **E-Mail-Postfächer** (IMAP/POP3, auch eFax) und **KIM** über das KIM-Clientmodul der Praxis: PDF- und
  Bildanhänge werden jede Minute abgeholt. Nur Empfang; gelöscht wird auf dem Server nur, wenn es am Postfach eingeschaltet ist.
  CSV- und PDF-Anhänge der Messgeräte, deren Absender im Modul QM an einem Kühlschrank eingetragen sind, gehen dorthin statt in den Posteingang.
- **Aufbereitung** (jeder Schritt abschaltbar): leere Seiten entfernen, Text erkennen, wenn das Dokument keinen enthält (der Text liegt danach
  unsichtbar über dem Bild), Seiten gerade drehen, große Dateien verkleinern. Seiten lassen sich auch von Hand drehen und entfernen.
- **Erfassung durch eine KI** (freiwillig; über einen KI-Anbieter der Basis: eigener Server im Praxisnetz oder externer Dienst): Art (Facharztbrief, Krankenhausbrief, Anfrage
  Pflegeheim, Werbung, Sonstiges), Absender, Datum, Betreff, Zusammenfassung, Patient und **Dringendes** (z. B. neue Krebsdiagnose, eilige Anfrage
  aus dem Pflegeheim, geänderter Medikamentenplan). Die KI schlägt nur vor; alles lässt sich ändern. Ist der KI-Rechner aus, liegt das Dokument trotzdem sofort im Posteingang; die Angaben kommen nach, sobald er wieder an ist, und überschreiben nichts von Hand Eingetragenes. Daraus entsteht ein einheitlicher Name nach den Benennungsregeln der Praxis (Einstellungen → Benennung: Muster, Kürzel je Art wie FA/KH/APH/PD, Abkürzungen wie „Musterstadt = MUS“; die Anweisung an die KI lässt sich unter Einstellungen → KI ändern). Ohne Regeln: ein Name
  („Krankenhausbrief Klinikum Beispielstadt 08.12.2026“).
- **Patient in T2med:** Suche mit Nachname, Vorname und Geburtsdatum; bei mehreren Treffern wählt die Anmeldung.
- **Arbeiten am Dokument:** Aufgaben anlegen (für eine Person, einen Arbeitsplatz aus dem Modul Aufgaben oder alle, mit Fälligkeit; „Mein Tag“ in Aufgaben zeigt ihre Zahl), Akte in T2med öffnen, einer Ärztin oder einem Arzt zur
  Ansicht schicken, erledigen, Papierkorb (Vorgabe 7 Tage).
- **Vidieren:** Vorgelegte Dokumente stehen unter „Zu vidieren“; Dringendes liegt dort von selbst zusätzlich, bis es ärztlich gesehen ist –
  auch wenn es schon in der Akte liegt oder erledigt ist.
  Der Vermerk der Ärztin oder des Arztes geht zurück an die Anmeldung; war das Dokument schon erledigt, öffnet er es wieder.
- **Fax senden (Bereich „Ausgang“):** auf einen Faxdrucker (vFax1 …) drucken, eine PDF-Datei hineinziehen, in den Netzwerkordner „Fax-Ausgang“
  legen oder ein Dokument aus dem Posteingang nehmen. Links alle Faxe vom Entwurf bis zum gesendeten, in der Mitte das Dokument, rechts
  Empfänger und Versuche. Empfänger aus dem Verzeichnis der Praxis (Praxis → Verzeichnis → Feste Nummern, auch Bereiche einer Einrichtung; dort stehen Faxnummer, Telefonnummer für „Absender anrufen“, Kurzname für die Benennung und Symbol) mit Favoriten (Arztpraxis, Krankenhaus, Apotheke, Pflegeheim, Labor; das Telefonbuch des früheren Moduls Fax wird übernommen), bis zu fünf Empfänger je Fax (jeder bekommt ein eigenes), mehrere Entwürfe zu einem Fax,
  Faxdrucker mit fester Nummer (senden sofort), Bericht je Fax mit jedem Versuch und dem gefaxten Dokument, „Erneut senden“, Abbrechen. Sonderrufnummern sind gesperrt,
  das Ausland nur nach Freigabe durch den Admin. Auf Wunsch E-Mail bei jedem empfangenen Fax.
- **E-Mails von Patienten als Anliegen:** Ein E-Mail-Postfach mit dem Haken „Nachrichten als Anliegen ins Telefon geben“ landet nicht im Posteingang:
  Text und Absender gehen verschlüsselt an das Modul Telefon (dort zuordnen, beantworten, erledigen). Gefährliche Anhänge werden nie angenommen,
  Verdächtiges wird als Spam gekennzeichnet; ein Filter lernt aus Ihren Entscheidungen im Telefon mit. Ist ClamAV auf dem Server installiert, wird jeder Anhang auf Viren geprüft. PDF-Anhänge schreibt Praxisherz vor dem Öffnen neu: Skripte, eingebettete Dateien und Links fallen weg. Ging das nicht (zum Beispiel mit Kennwort geschützt), steht „Nicht bereinigt“ daneben; von einer E-Rechnung geht das Original in den Rechnungsausgang. PDF- und Bildanhänge warten, bis im Telefon „In den Posteingang“ geklickt wird (höchstens 30 Tage).
- **E-Mails mit Ordnern (Seite „E-Mails“):** Alle E-Mails aus Postfächern „als Anliegen“ liegen zusätzlich hier im Archiv – links die Ordner
  (Eingang, Rechnungen, Werbung, eigene), in der Mitte die Liste, rechts die Nachricht. E-Mails ziehen Sie auf einen Ordner. Die KI vergibt
  Art und Tags, kennzeichnet Dringendes, fasst zusammen und schlägt Ordner und Antworten vor (bestätigen oder selbst einsortieren lassen).
  Rechnungen gehen mit einem Klick in den Rechnungsausgang (Netzwerkordner), auch mehrere markierte auf einmal. Aufgabe, Wiedervorlage, „An Arzt“ und „In die Akte“ gelten wie
  bei jedem Dokument; die Suche geht über alle Ordner. Anliegen von Patienten stehen zugleich im Telefon und
  werden nur dort beantwortet („Im Telefon beantworten“ öffnet genau dieses Anliegen). Unter „Mehr“ macht „Als Anliegen ins Telefon geben“ aus
  jeder E-Mail eines; im Telefon steht dort der umgekehrte Weg „Nach Dokumente geben“.
  Mehrere E-Mails wählen Sie mit Strg + Klick oder über den Knopf im Listenkopf (auch am Handy); Regeln sortieren bestimmte Absender gleich ein, Rechnungen gehen auf Wunsch von selbst
  in den Rechnungsausgang, Spam liegt in einem eigenen Ordner.
- **E-Mail an Patienten (ebenfalls im Ausgang):** auf den Drucker „vPatient“ drucken, in den Netzwerkordner „Patienten-Ausgang“ legen, am Dokument
  „Mehr → An den Patienten schicken“ wählen oder einen Fax-Entwurf umschalten. Patient aus dem Verzeichnis oder von Hand, E-Mail und Handy eintragen; das Dokument geht als
  ZIP-Datei oder PDF mit Passwort, das Passwort per SMS (erst nach der E-Mail) oder als Geburtsdatum (TTMMJJJJ). Betreff und Dateiname verraten den Inhalt nicht.
- **Drucker „Hausbesuch“:** Medikationsplan und Impfliste aus T2med gehen verschlüsselt an die Basis und stehen dort am Hausbesuch (Praxis → Hausbesuche), nicht im Posteingang; nie an eine KI.
- **Ablage in T2med:** das Dokument als PDF in die Akte, auf Wunsch mit einem Karteieintrag aus Titel, Zusammenfassung und Vermerk.
- **Einwilligung beim E-Mail-Versand:** E-Mail, Handy und Passwortweg kommen aus Praxis → Verzeichnis. Ohne schriftliche Einwilligung erscheint ein Hinweis mit „Fragebogen zur Einwilligung schicken“ (ein Klick); senden geht dann nur mit dem Haken „mündlich zugestimmt“.

## Was man braucht

- Einen Scanner oder ein Multifunktionsgerät, das in einen Netzwerkordner (SMB) scannt. Für Faxe das Modul Telefon mit einer Leitung, die Fax überträgt.
- Für die KI: einen eigenen Rechner mit Grafikkarte im Praxisnetz (OpenAI-kompatible Schnittstelle) **oder** einen externen Dienst, eingerichtet unter Einrichtung → Verbindungen → KI. Bei einem
  externen Dienst verlässt der vollständige Text jedes Dokuments die Praxis; das geht nur nach bestätigtem Datenschutz-Hinweis durch den Admin.
- Für Suche und Ablage in T2med: Einrichtung → T2med → Zugang je Modul, Zeile „Dokumente“: Device Flow (nur mit Freigabe durch T2med), GDT (ohne Freigabe) oder beides – dann ist GDT der Ersatz. Einen eigenen Schalter im Modul gibt es nicht.
- **Über GDT erst erledigt, wenn es angekommen ist:** Nach „In die Akte“ steht das Dokument unter „Geht gerade an T2med“, bis der PC die Datei geschrieben hat. Klappt es nicht, liegt es mit rotem „Nicht in T2med“ und dem Grund wieder oben im Posteingang.

## Einrichten

1. Einrichtung → Module → „Dokumente“ installieren.
2. Einrichtung → Drucker → „Ordner zum Ablegen (Windows-Freigabe)“: Freigabe „Scaneingang“ einschalten, Kennwort vergeben; am Scanner den dort gezeigten Pfad mit der IP-Adresse (z. B. `\\192.0.2.10\Scaneingang`) als Ziel und die Anmeldung NTLMv2 eintragen.
3. Für die KI: unter Einrichtung → Verbindungen → KI einen Anbieter anlegen.
4. Dokumente → Einstellungen: Eingänge, Erkennen und benennen (Aufbereitung, KI, Benennung), Sortieren und Regeln, Arzt und Akte (auch die Knöpfe beim Vidieren), Fax und Versand nach Bedarf einstellen. Die Löschfristen stellt ein Admin unter Einrichtung → Übersichten ein, auch „unbegrenzt“; was gilt, steht unter Aufbewahrung. Ab Werk: Erledigte Dokumente löscht das Modul nach 30 Tagen, nach 14 Tagen, wenn T2med die Annahme über die Schnittstelle bestätigt hat (nicht bei GDT) und nichts mehr auf das Dokument verweist. Ist nicht klar, welche Frist gilt, wird nichts gelöscht. Seitenbilder für die Ansicht bleiben zwei Tage und verschwinden beim Erledigen; sie entstehen beim Ansehen neu. Nicht lesbare Scans meldet der Posteingang oben (ansehen, noch einmal einlesen, löschen).
5. Für E-Mail, eFax oder KIM: Einrichtung → Verbindungen → E-Mail bzw. KIM → Adresse hinzufügen, „Speichern und prüfen“; was mit den Nachrichten geschieht, steht unter Dokumente → Einstellungen → Postfächer abrufen. Für KIM brauchen Sie
   KIM-Adresse und Passwort, den Mailserver des Anbieters mit Port, Adresse und POP3-Port des KIM-Clientmoduls im Praxisnetz und den
   Aufrufkontext des Konnektors (Mandant, Client-System, Arbeitsplatz). Ruft auch T2med dieses Postfach ab: „Befunde … löschen“ eingeschaltet
   lassen (Praxisherz übernimmt nur Arztbriefe und KIM-Mails und löscht sie danach, damit sie in T2med nicht doppelt ankommen; eAU, eEB,
   Abrechnung, DMP und Labordaten bleiben für T2med liegen) und in T2med das Abrufintervall für KIM auf einige Minuten stellen. Jeder Anhang wird ein eigenes Dokument, auch
   TIFF, Word (.docx), OpenDocument, RTF, HTML und Text: aus Texten wird eine vereinfachte Abschrift, aus allem anderen (ZIP, Excel, altes .doc) ein Deckblatt. Das Original liegt unverändert am Dokument zum Herunterladen,
   ebenso die XML-Datei und die Signatur eines Arztbriefs. Gelöscht wird eine Nachricht nur, wenn sie vollständig im Posteingang liegt. Mit mehr als 40 oder zu großen Anhängen (über 30 MB), mit Schadsoftware,
   mit Daten für T2med, mit ungültiger Signatur oder nicht entschlüsselt bleibt sie im Postfach; was jemand ansehen soll (auch Fehlermeldungen des Clientmoduls), steht in den Einstellungen und als Hinweis für Admins.
   Bei mehreren Anhängen genügt eine Zuordnung: Der Patient gilt für alle Dokumente der Nachricht. Nicht übernommen wird er, wo der Text eine andere oder nicht sicher dieselbe Person nennt; dort bleibt die Nachfrage.
   „Rückgängig“ nimmt alle zurück, „Nur dieses Dokument“ trennt einen Anhang ab. Nach dem Ändern der Adresse des Clientmoduls bleibt beim selben KIM-Konto gemerkt, was schon übernommen oder gesperrt ist.
   Der Text der Nachricht steht an jedem ihrer Dokumente und wird von der Suche gefunden. **Textnachrichten:** Eine KIM-Nachricht, die ein Mensch nur als Text geschrieben hat, erscheint als Anliegen im Modul Telefon, auch ohne KIM-Dienstkennung (abschaltbar am Postfach:
   „Textnachrichten als Anliegen ins Telefon“); ohne das Modul, oder solange es nichts abholt, bleibt sie im KIM-Postfach. Ist das Senden eingerichtet, steht an Dokumenten aus KIM der Knopf „Antworten“ (Recht `fax`): Die Antwort geht
   per KIM an den Absender. Auch auf ein **Fax** oder eine E-Mail lässt sich per KIM antworten, wenn der Absender im Verzeichnis mit dieser Nummer oder Adresse und einer KIM-Adresse steht; das Dokument geht als PDF mit. Ist ungeklärt, ob sie hinausging, fragt Praxisherz und sendet nie von selbst noch einmal. Kommt dieselbe PDF noch einmal und liegt sie im Papierkorb, holt Praxisherz sie zurück. Abruf und Senden laufen je KIM-Konto nie zugleich.
   **KIM-Filter für T2med** (freiwillig, ab Werk aus): T2med ruft KIM dann über den Praxisherz-Server ab (Port 11995, Senden über 11465; in T2med immer beides zusammen umstellen) und sieht Arztbriefe nicht mehr, die
   Praxisherz übernimmt; eAU, eEB, Abrechnung, DMP und Labordaten kommen unverändert an. Freie KIM-Mails mit Anhang können in der Stufe „Arztbriefe nur an Praxisherz“ weiter in beiden Programmen ankommen.
   Hat die Praxis die Firewall selbst eingestellt, öffnet ein Update die Ports nicht: unter Einrichtung → Sicherheit → Firewall anhaken, laden und bestätigen. Eingeschaltet wird der KIM-Filter unter Einrichtung → Verbindungen → KIM → „KIM-Filter für T2med“, zuerst auf „Nur durchreichen zum Testen“.
   Hält er zurück, bleibt Übernommenes drei Tage im KIM-Postfach, für T2med verborgen, und wird dann gelöscht (sofort, wenn T2med länger als einen Praxistag nicht abruft). Nur notfalls nötig: Unter „Mehr“ am Dokument gibt „Ausnahme: an T2med geben …“ die ganze Nachricht
   doch an T2med, zurücknehmen lässt es sich bis zur Abholung. Zurück zum alten Weg: zuerst den KIM-Filter ausschalten, warten, bis der Hinweis zum Löschen weg ist, erst dann T2med umstellen.
   Noch nicht an einem echten Clientmodul geprüft. Anleitung: Hilfe → „KIM-Filter: T2med umstellen“.
   Senden per KIM (freiwillig): unter Einrichtung → Verbindungen → KIM den SMTP-Port des Clientmoduls und den Mailserver des Anbieters für den Versand eintragen.
   Danach gibt es im Ausgang den Weg „Per KIM“; Empfänger sind Einträge mit KIM-Adresse unter Praxis → Verzeichnis → Feste Nummern. Noch nicht
   an einem echten Clientmodul geprüft – zuerst dort auf „Testnachricht an mich selbst“ klicken.
   Neue Nachricht: im Ausgang der Knopf „KIM-Nachricht“, mit oder ohne PDF-Dateien. „Senden“ am Dokument geht ebenfalls per KIM. Neue KIM-Adressen lassen sich beim Senden mit Namen ins Verzeichnis aufnehmen.
   Kommt eine Nachricht als unzustellbar zurück, steht sie im Ausgang wieder unter „Offen“, rot und mit Grund.
5. Für Fax: Dokumente → Einstellungen → Faxdrucker und Ordner (Faxdrucker anlegen), danach Einrichtung → Drucker; die Drucker richtet der Praxisherz-Agent an den PCs ein.
6. Einrichtung → Benutzer und Gruppen: Ärztinnen und Ärzten das Recht „Dokumente vidieren“ geben.

## Rechte

- **Posteingang bearbeiten** (`eingang`, für MFA vorgewählt): Dokumente sehen, Angaben ändern, Aufgaben, vorlegen, ablegen, erledigen.
- **Faxe senden** (`fax`, für MFA vorgewählt): „Antworten“ und „Senden“ am Dokument, Bereich „Ausgang“ mit Entwürfen, Senden, Berichten und Verzeichnis, auch E-Mails an Patienten und Senden per KIM.
- **Dokumente vidieren** (`vidieren`): vorgelegte und dringende Dokumente ansehen, als gesehen vermerken und dabei Aufgaben geben.
- Einstellungen nur Admins. Aufgaben abhaken dürfen alle mit Zugang zum Modul.

## Stand

Im Praxisalltag erprobt und im produktiven Einsatz. Der Text der
Datenschutz-Hinweise ist nicht rechtlich geprüft.
