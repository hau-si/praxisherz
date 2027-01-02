---
titel: E-Mail, SMS und KI verbinden
kurz: Damit Praxisherz E-Mails und SMS verschicken und Texte zusammenfassen kann.
gruppe: Für Admins: einrichten
reihe: 180
suche: verarbeitungsverzeichnis verarbeitungstätigkeiten dsgvo artikel 30 e-mail mail postfach smtp sms seven verbinden versand kommt nicht an künstliche intelligenz ki anbieter avv vertrag kosten grenze kim kim-adresse konnektor ldap vzd kim-verzeichnis mandant client-zertifikat virus viren virenschutz anhang
programm: /verwaltung/verbindungen
symbol: mail
stand: 02.01.2027
seiten: /verwaltung/verbindungen?v=mail#mail /verwaltung/verbindungen?v=sms#sms /verwaltung/verbindungen?v=grenzen#grenzen /verwaltung/verarbeitungen#verarbeitungen /verwaltung/sicherheit?bereich=viren#viren
---
Diese Verbindungen richten Sie einmal ein. Danach nutzen sie alle Programme.

## E-Mail-Adresse der Praxis verbinden {#mail}
Sie brauchen Adresse und Passwort des Postfachs und vom Anbieter den Namen des Postausgangsservers (SMTP-Server).

#### Adresse hinzufügen
Öffnen Sie **Einrichtung → Verbindungen → E-Mail** und klicken Sie auf [[E-Mail-Adresse hinzufügen]].

#### Zugangsdaten eintragen
Tippen Sie E-Mail-Adresse und Passwort ein. Lassen Sie den Haken bei „Senden“ und tragen Sie den SMTP-Server ein, zum Beispiel `smtp.example.org`.

![Formular zum Verbinden der E-Mail-Adresse mit SMTP-Server](verbindungen-mail.png "Adresse und Passwort oben, darunter der Server des Anbieters.")

#### Speichern und prüfen
Klicken Sie auf [[Speichern und prüfen]].

#### Testnachricht schicken
Klicken Sie auf [[Testnachricht senden]] und sehen Sie in Ihrem Postfach nach.

> Danach: Die Kachel „E-Mail“ ist grün, und die Testnachricht ist angekommen.

> Tipp: Bei KIM heißt der Knopf [[Testnachricht an mich selbst]]. Er erscheint, sobald das Senden per KIM eingetragen ist. Die Nachricht geht an Ihre eigene KIM-Adresse und steht nach einigen Minuten im Telefon bei den Anliegen. Ruft T2med dasselbe Postfach ab, kann sie auch dort landen.

> Klappt nicht: Bleibt die Zeile rot, obwohl das Passwort stimmt? Oft verlangt das Postfach ein eigenes App-Passwort, oder der Anbieter muss den Versand über andere Programme erst freischalten. Das ändern Sie dort im Kundenkonto.

## SMS verschicken {#sms}
Sie brauchen ein Konto beim SMS-Anbieter seven.io mit Guthaben.

#### Schlüssel kopieren
Melden Sie sich bei seven.io an und kopieren Sie dort Ihren API-Schlüssel.

#### Schlüssel eintragen
Öffnen Sie **Einrichtung → Verbindungen → SMS**, klicken Sie auf „seven.io“ und fügen Sie den Schlüssel ein. Als Absendername geht zum Beispiel `Praxis`. Klicken Sie auf [[Speichern]].

#### Prüfen
Klicken Sie auf [[Schlüssel prüfen]] und danach auf [[Test-SMS senden]].

> Danach: Die SMS kommt auf Ihrem Handy an.

> Klappt nicht: Prüfen Sie zuerst das Guthaben beim Anbieter. SMS gehen nur an Handynummern, nie ins Festnetz.

## KIM und Konnektor {#kim-konnektor}
Unter **Einrichtung → Verbindungen → KIM** tragen Sie die KIM-Adresse der Praxis ein. Die Angaben Mandant, Client-System und Arbeitsplatz stehen dort im Abschnitt „Konnektor“. Sie müssen genau so heißen wie im Konnektor.

Darunter steht freiwillig der Unterpunkt **Konnektor: im KIM-Verzeichnis suchen**. Ist er eingerichtet, finden Sie KIM-Adressen anderer Praxen und Kliniken nach Name, Ort oder Postleitzahl.

#### Konnektor vorbereiten
Der Konnektor muss online sein und im Praxisnetz auf Port 636 antworten. Verlangt er von Clientsystemen ein Zertifikat, erzeugen Sie dort eines und exportieren es als .p12-Datei mit Kennwort. Ihr IT-Betreuer kennt diese Einstellung.

#### Adresse eintragen
Tragen Sie die Adresse des Konnektors ein und bei Bedarf die .p12-Datei mit ihrem Kennwort. Klicken Sie auf [[Speichern und prüfen]].

#### Zertifikat vergleichen
Praxisherz zeigt den Fingerprint des Konnektors. Vergleichen Sie ihn mit der Anzeige in der Verwaltungsoberfläche des Konnektors und klicken Sie auf [[Diesem Zertifikat vertrauen]].

> Tipp: Beim Suchen gehen nur Name, Ort, Postleitzahl oder KIM-Adresse der gesuchten Einrichtung hinaus, nie Angaben zu Patienten. Antworten werden höchstens 5 Minuten aufgehoben.

## KI eines Anbieters verbinden {#ki}
Die KI fasst Anliegen und Dokumente zusammen. Sie entscheidet nichts und schickt nichts von selbst ab.

#### Anbieter hinzufügen
Öffnen Sie **Einrichtung → Verbindungen → KI** und klicken Sie auf [[KI-Anbieter hinzufügen]].

#### Angaben eintragen
Wählen Sie die Art und fügen Sie den API-Schlüssel des Anbieters ein. Lesen Sie die Datenschutz-Hinweise, setzen Sie den Haken und klicken Sie auf [[Hinzufügen]].

#### Prüfen
Klicken Sie beim Anbieter auf [[Verbindung prüfen]].

#### In den Programmen auswählen
Wählen Sie den Anbieter in den Einstellungen von Telefon und Dokumente unter „KI“ aus. Erst dann wird er benutzt.

> Danach: An neuen Anliegen und Dokumenten steht eine Zusammenfassung.

> Achtung: Bei einem Anbieter im Internet verlassen Texte die Praxis. Dafür brauchen Sie einen Vertrag, siehe unten. Mit eigenem Rechner bleibt alles in der Praxis: [KI-Server für die Praxis](/hilfe/ki-server).

## „Vertrag (AVV) fehlt“ {#avv}
AVV heißt Auftragsverarbeitungsvertrag. Den brauchen Sie mit jeder Firma, die Daten Ihrer Patienten für Sie verarbeitet.

#### Vertrag holen
Die meisten Anbieter stellen ihn im Kundenkonto bereit. Schließen Sie ihn dort ab und laden Sie das PDF.

#### Hochladen
Laden Sie das PDF in der Zeile „Vertrag (AVV) fehlt“ hoch. Liegt der Vertrag im Ordner, genügt [[Erledigt]].

## Verzeichnis der Verarbeitungstätigkeiten {#verarbeitungen}
Die DSGVO verlangt eine Liste, wofür die Praxis welche Daten nutzt (Artikel 30). Sehen und ändern kann sie ein Admin oder wer das Recht dafür hat.

#### Vorschläge prüfen
Öffnen Sie **Einrichtung → Übersichten → Verarbeitungen** und klicken Sie an einer Zeile auf [[Prüfen]]. Ändern Sie, was nicht passt, und klicken Sie auf [[Geprüft und übernehmen]]. Löschfristen und Empfänger trägt Praxisherz selbst ein. Die Fristen ändert ein Admin unter [Löschfristen](/hilfe/loeschfristen).

#### Eigenes ergänzen
Mit dem Plus tragen Sie ein, was außerhalb von Praxisherz geschieht, zum Beispiel das Lohnbüro.

#### Drucken
Der Druckerknopf zeigt das ganze Verzeichnis. Ungeprüftes ist gekennzeichnet.

> Achtung: Die Vorschläge sind keine Rechtsberatung. Lassen Sie das Verzeichnis im Zweifel von Ihrer datenschutzbeauftragten Person ansehen.

## Kosten begrenzen {#grenzen}

#### Grenze eintragen
Öffnen Sie **Einrichtung → Verbindungen → Monatsgrenzen** und tragen Sie ein, wie viele SMS, Briefe und KI-Anfragen im Monat höchstens hinausgehen. Eine `0` heißt: ohne Grenze.

#### Warnung einschalten
Tragen Sie eine E-Mail-Adresse für die Warnung ein und klicken Sie auf [[Speichern]].

> Danach: Praxisherz warnt vorher und hält an, wenn die Grenze erreicht ist. Codes zum Anmelden gehen immer hinaus.

## Anhänge auf Viren prüfen {#viren}
Der Virenschutz prüft Anhänge, bevor sie im Posteingang oder an einem Anliegen erscheinen, und Dokumente, die Patienten mit dem Fragebogen hochladen.

#### Einschalten
Öffnen Sie **Einrichtung → Sicherheit → Virenschutz** und klicken Sie auf [[Virenschutz einrichten]]. Das Laden dauert einige Minuten.

> Danach: Dort steht „✓ eingerichtet“.

> Klappt nicht: Steht dort „antwortet nicht“, klicken Sie auf [[Neu einrichten]].
