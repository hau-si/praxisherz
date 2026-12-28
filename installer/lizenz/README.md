# Lizenzserver von Praxisherz

Praxisherz braucht keinen Lizenzschlüssel, und Updates kommen direkt von GitHub. Den Lizenzserver fragt ein Praxisserver nur für die
Freischaltung der Zusatzinhalte, für die Zuordnungsdatei („Zahlen aus T2med“) und für die Regelpakete der Auswertung.

- `server.json`: Adressen des Lizenzservers (`"adressen": ["https://lizenz.example.org", …]`), in der Reihenfolge, in der sie versucht werden.
- `keys/*.pem`: öffentliche Schlüssel (Ed25519), mit denen der Lizenzserver seine Antworten signiert
  (Ausgabe von `php einrichten.php --schluessel` auf dem Lizenzserver). Nicht geheim.

Fehlt eines von beiden, fragt der Praxisserver dort nichts an. Der Installer kopiert beides nach `/etc/praxisherz/lizenz/`.
Beschreibung: `docs/LIZENZ.md`.
