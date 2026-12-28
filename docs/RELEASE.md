# Basis – Release-Notizen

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
