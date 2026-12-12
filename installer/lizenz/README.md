# Lizenzserver der Praxisherz-Suite

- `server.json`: Adressen des Lizenzservers (`"adressen": ["https://lizenz.example.org", …]`), in der Reihenfolge, in der sie
  versucht werden. Mehrere Adressen erlauben einen Umzug (erst die neue ergänzen, die alte später streichen).
- `keys/*.pem`: öffentliche Schlüssel (Ed25519), mit denen der Lizenzserver seine Antworten signiert
  (Ausgabe von `php einrichten.php --schluessel` auf dem Lizenzserver). Nicht geheim. Der Ordner fehlt, solange es keinen Schlüssel gibt.

Die Lizenzprüfung ist nur aktiv, wenn eine Adresse **und** mindestens ein Schlüssel hier liegen. Solange `keys/` leer ist,
bleibt alles wie bisher: keine Prüfung, Updates direkt von GitHub. Der Installer kopiert beides
nach `/etc/praxisherz/lizenz/`. Beschreibung: `docs/LIZENZ.md`.
