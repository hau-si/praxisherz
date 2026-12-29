# Basis – Release-Notizen

## 0.22.0-beta.518

- **GDT:** Der Weg über GDT ist im Praxisbetrieb mit T2med unter Windows erprobt. Der Hinweis „Noch nicht mit T2med unter Windows geprüft“ unter Einrichtung → T2med ist deshalb entfernt.
- **Neue Vorgabe:** Module sprechen ab Werk nur über GDT mit T2med. „FHIR mit Aufruf“ und Device Flow schaltet die Praxis je Modul ein, wenn T2med die Schnittstelle freigegeben hat. Für die Auswertung bleibt beides aus.
- **Bestehende Server:** Was unter Einrichtung → T2med → Zugang je Modul gespeichert ist, bleibt. Wurde dort nie gespeichert, gilt nach dem Update GDT; wer FHIR nutzt, schaltet „FHIR mit Aufruf“ dort einmal ein.
- **Startseite:** „T2med verbinden“ ist auch dann erledigt, wenn T2med zum ersten Mal ein Modul über GDT geöffnet hat.
- **Anleitungen:** „Server einrichten“ und „Praxisherz und T2med“ beschreiben zuerst GDT, die FHIR-Schnittstelle als späteren Schritt.
- **README:** Alle Module sind im Praxisalltag erprobt.
- Die neue Vorgabe ist nur mit Tests geprüft, nicht auf einem frisch installierten Server.

## 0.22.0-beta.517

- **Neuer Startstand:** Das öffentliche Repository beginnt mit dieser Fassung neu. Frühere Release-Notizen sind nicht enthalten. Klone von vorher bitte nicht mehr verwenden.
- **Agent auf dem T2med-Server (2.39.0):** zwei Schalter unter „Details“ → „Von selbst einspielen …“, beide ab Werk aus: Updates des Agents ohne Bestätigung und neue Zuordnungsdatei automatisch. Umschalten kann nur ein Administrator an diesem Rechner, mit Sicherheitshinweis. Praxisherz zeigt den Stand nur an. Diese Fassung bestätigen Sie dort noch einmal von Hand.
- **Zusatzinhalte:** Auch die Regeln und Wegezonen der KV Bayern für Hausbesuche kommen jetzt nach der Freischaltung. Was die bisherige Basis mitbrachte, hebt das Update auf.
- **Sicherheitslücke melden:** neuer Abschnitt unter Einrichtung → Sicherheit, dazu `SECURITY.md`.
- Start-ISO und fertige VM fragen nicht mehr nach einem Lizenzschlüssel und laden bei Bedarf direkt von GitHub.
- Einrichtung → Server nennt für den Installer einen Befehl, der überall gilt: `sudo bash /opt/praxisherz/core/current/installer/install.sh`.
- Umstellungen aus früheren Vorabversionen sind entfernt. Sicherungen lassen sich ab Basis 0.22.0-beta.516 zurückspielen.
- Die Pakete des Agents enthalten die Lizenztexte von Go und purego.
- Nur mit Tests geprüft: nicht auf der VM, nicht unter Windows oder macOS, Start-ISO und fertige VM nicht neu gestartet.
