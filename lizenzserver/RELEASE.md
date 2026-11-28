# Lizenzserver – Release-Notizen

## 0.1.0-beta.1

- **Neu:** Lizenzserver für die Praxisherz-Suite (PHP ab 8.1, für einfachen Webspace). Stellt Lizenzschlüssel aus (Demo mit Ablaufdatum
  oder Vollschlüssel), prüft sie für die Praxisserver mit signierter Antwort (Ed25519), bindet jeden Schlüssel an einen Server und
  reicht Updates aus dem privaten GitHub-Repository nur an Server mit gültigem Schlüssel weiter. Verwaltungsseite mit Passwort:
  ausstellen, Datum setzen, sperren, in Vollschlüssel umwandeln, Server lösen, löschen.
- Nur mit Tests geprüft (eingebauter PHP-Server), **nicht auf dem echten Webspace und nicht gegen ein privates GitHub-Repository**.
