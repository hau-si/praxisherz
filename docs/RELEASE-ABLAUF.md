# Releases bauen, signieren, veröffentlichen

Gilt ab Basis 0.4.0. Konzept: `docs/ARCHITEKTUR.md`, Abschnitt „Updates“.

## Einmalig: Release-Schlüssel erzeugen

Am besten auf einem Rechner ohne Netz, mit Ubuntu, macOS oder Windows (WSL) und OpenSSL 3:

```
scripts/schluessel-erzeugen praxisherz-release-2027     # Hauptschlüssel
scripts/schluessel-erzeugen praxisherz-reserve-2027     # Reserveschlüssel
```

OpenSSL fragt jeweils nach einem Passwort (lang, nur im Kopf bzw. im Passwortmanager). Ergebnis je Schlüssel:

- `NAME.pem` – **privat**. Offline aufbewahren: USB-Stick im Praxistresor, zweite Kopie an einem anderen Ort.
  Nie ins Repository, nie per E-Mail. Auf GitHub nur als Geheimnis im Environment „signieren“ (`docs/SIGNIEREN.md`), der Reserveschlüssel nie.
- `NAME.pub.pem` – öffentlich. Nach `installer/release-keys/` legen und committen.

Den ausgegebenen Fingerabdruck in `README.md` eintragen. Wer installiert, vergleicht ihn mit der Ausgabe von
`openssl pkey -pubin -in /etc/praxisherz/release-keys/NAME.pub.pem -outform DER | sha256sum`.

Solange in `installer/release-keys/` kein Schlüssel liegt, nimmt der Updater keine Releases an. Ausnahme:
Beta-Versionen ohne Signatur, wenn ein Admin das im Beta-Kanal ausdrücklich zugelassen hat (siehe unten).

## Neues Repository: Reihenfolge

1. Environment „signieren“ einrichten (`docs/SIGNIEREN.md`), Issues eingeschaltet lassen, „Immutable releases“ nicht einschalten.
2. Zuerst nur `main` pushen und unter „Settings“ → „General“ prüfen, dass `main` der Standardzweig ist. „Fertige VM“ und „Start-ISO“ enden dabei
   ohne Abbild, weil es noch kein Release gibt.
3. Dann `beta` pushen und den Lauf „Beta-Release“ abwarten. Startet keiner: „Actions“ → „Beta-Release“ → „Run workflow“, Zweig `beta`.
   Fehlt danach das Release „signierprogramm“, den Workflow „Signierprogramm“ ebenso starten.
4. „Signieren“ freigeben. Nach einem Handstart von „Beta-Release“ startet er nicht von selbst.
5. „Fertige VM“ und „Start-ISO“ von Hand starten, Zweig `main`. Danach die Download-Seite prüfen.

Den ersten Commit danach nicht mehr ersetzen: Alle Releases hängen an ihm. Ältere Klone nicht mehr benutzen, sondern neu klonen.

## Beta-Kanal: automatische Vorabversionen

- Entwicklungsstand liegt auf dem Zweig `beta`. Trägt `core/VERSION` oder `version` in `modules/<id>/module.toml` eine Vorabversion
  (`0.20.0-beta.3`) und gibt es dazu noch kein Release, baut `.github/workflows/beta.yml` nach grünen Tests ein Prerelease
  `<teil>-v<version>` (Archiv und Manifest, ohne Signatur) auf GitHub. Von Hand: „Actions“ → „Beta-Release“ → „Run workflow“, Zweig `beta`.
- Server im Beta-Kanal (Einrichtung → Updates → Kanal) prüfen stündlich; neue Vorabversionen der Basis erscheinen unter Updates,
  die der Module unter Einrichtung → Module. Installiert werden Module nachts von selbst, die Basis auf Knopfdruck.
- „Fertige VM“ und „Start-ISO“ entstehen nach einem Release aus `main`, bei Änderungen an ihren Dateien und von Hand,
  die fertige VM außerdem einmal im Monat (am 5.). Nicht nach jeder Vorabversion.
- Stabil: Endversion (ohne `-beta`) nach `main` bringen und dort veröffentlichen (nächster Abschnitt). Server im stabilen Kanal sehen nur diese
  Releases, Server im Beta-Kanal beide.
- Nach einer Endversion geht es mit der nächsten Nummer weiter: nach `0.1.0` kommt `0.1.1-beta.1`. `0.1.0-beta.99` wäre älter als `0.1.0`.

## Endversionen veröffentlichen

1. Versionen ohne `-beta` samt Release-Notizen auf `beta` prüfen lassen, danach denselben Stand nach `main` bringen.
2. „Actions“ → „Release“ → „Run workflow“, Zweig `main`. Der Lauf nimmt alle Teile, deren Version eine Endversion ist und noch kein Release hat,
   prüft einmal und veröffentlicht sie zusammen. Teile mit Vorabversion lässt er aus.
3. Danach startet „Signieren“ von selbst und wartet auf die Freigabe (`docs/SIGNIEREN.md`). „Fertige VM“ und „Start-ISO“ werden neu gebaut.

Nur ein einzelner Teil: Tag setzen, siehe unten.

## Sicherheitsupdate kennzeichnen

Schließt eine Version eine Sicherheitslücke, steht in ihrem Abschnitt der Release-Notizen (`docs/RELEASE.md` bzw. `modules/<id>/RELEASE.md`) genau eine
solche Zeile, neutral und **ohne Hinweis, wie sich die Lücke ausnutzen ließe**:

    - **Sicherheitsupdate:** Schließt eine Lücke bei der Anmeldung.

`scripts/release-bauen` schreibt daraus `sicherheit` ins Manifest, mit allen gekennzeichneten früheren Versionen; so zählt auch eine übersprungene. Das
Manifest wird mit unterschrieben, der Text auf der GitHub-Seite entscheidet nichts.
Praxisherz meldet das Update rot und spielt es von selbst ein – **aber nur mit gültiger Signatur**. Sicherheitsupdates deshalb auch im Beta-Kanal signieren
(`docs/SIGNIEREN.md`: Programm für den Windows-PC, hochgeladen wird nach `signaturen/`).

Verlangt eine Version einen Schritt von Hand (zum Beispiel einmal `install.sh`), kommt dazu `- **Von Hand:** Einmal install.sh ausführen.` Dann wird nichts von
selbst eingespielt, nur gemeldet.

Die tägliche Prüfung `.github/workflows/sicherheit.yml` sieht Fremdpakete nach und führt höchstens ein offenes Issue „Fremdpakete prüfen“. Entweder das Paket
erhöhen oder, wenn die Lücke Praxisherz nicht betrifft, mit Grund und Ablaufdatum (höchstens ein halbes Jahr) in `.github/sicherheit-ausnahmen.json` eintragen.

## Einzelner Teil über einen Tag

1. Version in `core/VERSION` erhöhen, `docs/RELEASE.md` ergänzen, alle Tests grün, committen und pushen.
2. Tag setzen und pushen: `git tag core-v<version> && git push origin core-v<version>`. Der Ablauf „Release“ baut
   Archiv und Manifest und veröffentlicht das Release (Vorabversion, wenn die Version einen Bindestrich hat).
3. Signieren: den wartenden Lauf „Signieren“ freigeben (`docs/SIGNIEREN.md`), oder mit OpenSSL auf dem Rechner mit dem privaten Schlüssel:
   ```
   gh release download core-v<version> -p '*.manifest.json' -D dist
   scripts/release-signieren dist/core-<version>.manifest.json --schluessel /media/tresor/praxisherz-release-2027.pem
   gh release upload core-v<version> dist/core-<version>.manifest.json.sig
   ```
   Ab dann installieren alle Server das Release mit eingeschalteter Signaturprüfung.

## Je Release der Basis (von Hand)

1. Version in `core/VERSION` erhöhen, `docs/RELEASE.md` ergänzen, alle Tests grün, committen.
2. Bauen (nur eingecheckte Dateien, reproduzierbar):
   ```
   scripts/release-bauen core                 # stabil
   scripts/release-bauen core --kanal beta    # Vorabversion, Version z. B. 0.5.0-beta.1
   ```
   Ergebnis: `dist/core-<version>.tar.gz` und `dist/core-<version>.manifest.json`.
3. Signieren mit dem privaten Schlüssel (fragt nach dem Passwort, prüft gegen `installer/release-keys/`):
   ```
   scripts/release-signieren dist/core-<version>.manifest.json --schluessel /media/tresor/praxisherz-release-2027.pem
   ```
4. Veröffentlichen als GitHub-Release mit dem Tag `core-v<version>`; bei Beta als Vorabversion:
   ```
   gh release create core-v<version> dist/core-<version>.* --title "Basis <version>" --notes-file notizen.md [--prerelease]
   ```
   Die Notizen erscheinen auf der Update-Seite der Praxis (nur Text).

## Was der Server prüft

- Signatur über das Manifest mit einem Schlüssel aus `/etc/praxisherz/release-keys/`. Eine vorhandene, aber falsche
  Signatur wird **immer** abgelehnt.
- Manifest: Format, Teil, Version neuer als die installierte, Kanal.
- Archiv: Größe und SHA-256 laut Manifest; beim Auspacken nur normale Dateien, genau die Dateien des Manifests, jede
  mit Größe, SHA-256 und Rechten (0644 oder 0755).
- Danach: Schnappschuss, Installer der neuen Version, Prüfung nach dem Start, bei Fehler Rücksprung.

## Unsignierte Beta-Versionen

Ein Basis-Admin kann unter **Einrichtung → Updates → Kanal** im Beta-Kanal „auch unsignierte Versionen zulassen“.
Dann installiert der Updater Vorabversionen **ohne Signaturdatei**. Manifest und Prüfsummen werden weiter geprüft;
das schützt aber nur vor Beschädigung, nicht vor Fälschung: Wer Releases im Repository anlegen kann, könnte dann
Programme mit root-Rechten auf den Server bringen. Nur für Test-Server. Stabile Versionen brauchen immer eine Signatur.

## Schlüssel wechseln oder Verlust

- Neuen öffentlichen Schlüssel nach `installer/release-keys/` legen und ein Release mit einem **bisher vertrauten**
  Schlüssel signieren; der Installer dieses Releases bringt den neuen Schlüssel mit. Danach den alten entfernen.
- Hauptschlüssel verloren oder gestohlen: mit dem Reserveschlüssel ein Release signieren, das den alten Schlüssel aus
  `installer/release-keys/` entfernt.
