# Updates signieren

Mit der Signatur erkennt jeder Praxisserver, dass ein Update vom Herausgeber stammt. Nur signierte Sicherheitsupdates spielt er von selbst ein.
Signiert wird auf GitHub, nach einer Freigabe durch den Herausgeber. Der Weg über das Programm für Windows bleibt als Ersatz.

## Auf GitHub

**Einmal einrichten, vor dem ersten Beta-Release:** Fehlt das Environment, legt GitHub es beim ersten Lauf selbst an, ohne Freigabe und ohne Grenze.
Im Repository unter „Settings“ → „Environments“ → „New environment“, Name genau `signieren`:

1. „Required reviewers“ ankreuzen und sich selbst eintragen. „Prevent self-review“ bleibt aus. „Allow administrators to bypass“ ausschalten.
2. „Deployment branches and tags“ → „Selected branches and tags“ → nur `main`. Ohne diese Grenze käme jeder an den Schlüssel, der auf `beta` schreiben darf.
3. Erst danach „Environment secrets“: `RELEASE_SCHLUESSEL` (ganzer Inhalt der privaten Datei `praxisherz-release-2027.pem`, mit den Zeilen BEGIN und END) und
   `RELEASE_PASSWORT`. Unter „Environment secrets“, nicht unter „Repository secrets“: Dort gälte keine Freigabe.

**Bei jedem Update:** Nach der Veröffentlichung startet der Lauf „Signieren“ von selbst, baut jeden Teil nach, vergleicht ihn mit dem Release und wartet.
Lauf öffnen, Liste ansehen, „Review deployments“ → `signieren` ankreuzen → „Approve and deploy“. Beta-Updates brauchen das nicht; den Lauf dann einfach
stehen lassen, der nächste ersetzt ihn. Solange ein Update signiert werden soll, bis zum Ende des Laufs nichts auf `beta` pushen.
Von Hand: „Actions“ → „Signieren“ → „Run workflow“, Zweig `main`, darunter den Stand wählen. Nötig ist das, wenn „Beta-Release“ von Hand gestartet wurde; nach „Release“ startet „Signieren“ immer von selbst.

Meldet der Lauf „Nichts signiert“, fehlt eines der beiden Geheimnisse aus Schritt 3.

**Grenze:** Wer das GitHub-Konto des Herausgebers übernimmt, kann damit auch signieren. Zwei-Faktor-Anmeldung ist deshalb Pflicht, am besten mit Passkey oder
Sicherheitsschlüssel. Der Reserveschlüssel kommt nie zu GitHub: Mit ihm lässt sich der Hauptschlüssel ersetzen, falls etwas passiert.

# Ersatzweg: Programm für Windows

`Praxisherz-Signieren.exe` läuft auf einem Windows-PC. Der private Schlüssel bleibt dabei auf dem eigenen Stick.

## Einmal vorbereiten

1. `Praxisherz-Signieren.exe` herunterladen (<https://github.com/hau-si/praxisherz/releases/tag/signierprogramm>, unter „Assets“) und auf den
   Desktop legen. Die private Schlüsseldatei (`…release-2027.pem`, **ohne** `.pub`
   im Namen) gehört auf einen USB-Stick, nicht auf den PC.
2. Eine Kopie der Schlüsseldatei und den Reserveschlüssel an einem anderen Ort aufbewahren.
3. Prüfsumme vergleichen: PowerShell öffnen und den Befehl aus der Arbeitssitzung einfügen. Er enthält die richtige Prüfsumme und antwortet mit
   `True`. Bei `False` das Programm nicht starten. So sieht er aus:

   ```powershell
   (Get-FileHash "$HOME\Desktop\Praxisherz-Signieren.exe").Hash -eq "PRÜFSUMME"
   ```

4. Beim ersten Start warnt Windows, weil das Programm nicht zertifiziert ist: „Weitere Informationen“ → „Trotzdem ausführen“. Ist unter
   Windows 11 „Smart App Control“ eingeschaltet, lässt Windows es gar nicht zu; dann einen anderen PC nehmen.
5. Beim ersten Signieren fragt das Programm, ob es die Schlüsseldatei stärker schützen soll. Mit „Ja“ antworten, danach die Kopien ersetzen und
   die alten Fassungen löschen. Das Passwort bleibt gleich.

Fehlt das Release „signierprogramm“, baut es „Actions“ → „Signierprogramm“ → „Run workflow“ mit dem Zweig `beta`.

## Bei jedem Update

1. Stick einstecken, Programm starten. Es findet die Schlüsseldatei und zeigt je Teil die neueste Version ohne gültige Signatur. Die Haken so
   lassen: Der Prüfcode gilt für genau diese Auswahl.
2. Den **Prüfcode** aus der Arbeitssitzung kopieren und ins Programm wechseln: Es setzt ihn von selbst ein.
3. Passwort der Schlüsseldatei eingeben (oder leer lassen, wenn es gespeichert ist) und „Signieren“ anklicken. Das Programm lädt jedes Archiv und prüft es.
4. **Stick abziehen.** Vorher öffnet „Hochladen …“ nichts, damit die Schlüsseldatei nicht versehentlich mit hochgeladen wird.
5. „Hochladen …“ anklicken. Es öffnen sich ein Ordner und eine Seite von GitHub. Im Ordner `Strg+A` drücken, die Dateien auf die Seite ziehen,
   unten „Commit changes“ anklicken. Programm schließen.
6. GitHub prüft die Signaturen und hängt sie nach etwa einer Minute an die Versionen („Actions“ → „Signaturen“, grüner Haken).
   Praxisserver sehen sie bei der nächsten stündlichen Prüfung.

## Wenn es nicht klappt

- **Der Prüfcode passt nicht:** Fehlt ein Haken, oder gibt es inzwischen eine neuere Version? Dann nach dem neuen Prüfcode fragen. Sonst nicht
  signieren und melden.
- **Roter Lauf unter „Actions“ → „Signaturen“:** Lauf öffnen, die Meldung lesen. War GitHub gestört: „Re-run failed jobs“, oder
  „Signaturen“ → „Run workflow“ mit dem Zweig `beta`. Dieselbe Datei noch einmal hochzuladen bewirkt nichts.
- **Schlüsseldatei versehentlich hochgeladen:** Sofort melden. Der Schlüssel muss gewechselt werden, löschen allein genügt nicht.

## Der Prüfcode

Er stammt aus einem Nachbau, nicht aus den Dateien bei GitHub:

```bash
git fetch --tags origin && scripts/release-pruefcode
```

Das geht nur in einem aktuellen Klon. Klone von vor dem 28.12.2026 nicht mehr benutzen: Das Repository hat an diesem Tag neu begonnen.

Das Skript nimmt wie das Programm nur Teile ohne Signatur, baut jeden aus dem Commit seines Release-Tags noch einmal, vergleicht ihn Byte für Byte mit dem Release und rechnet daraus den
Code. Passt er im Programm nicht, wurde entweder etwas anderes angekreuzt oder eine Version bei GitHub ausgetauscht. Dann **nicht signieren**,
sondern nachsehen. Der Code schützt nicht davor, dass schon der Quelltext verändert oder die Arbeitssitzung übernommen wurde.

Die Go-Version steht in `beta.yml` und `release.yml` (ein Test vergleicht beide). Neue Sicherheitsversionen von Go dort eintragen.

## Was das Programm nicht tut

Es verschickt nichts. Das Passwort speichert es nur, wenn Sie „Passwort auf diesem PC merken“ ankreuzen. Die Schlüsseldatei ändert es nur, um sie auf Nachfrage stärker zu schützen. Es schreibt kein Protokoll, braucht keinen Zugang zu GitHub und aktualisiert sich
nie selbst. Gebaut wird es mit `scripts/signieren-bauen`, der Quelltext steht in `werkzeuge/signieren`. Der Bau ist nachvollziehbar: Dieselbe Fassung ergibt überall dieselbe Prüfsumme.

## Passwort merken

Ab Werk aus. Angekreuzt, verschlüsselt Windows das Passwort für dieses Windows-Konto an diesem PC (DPAPI, `%LocalAppData%\Praxisherz-Signieren`), nie auf
dem Stick. Signieren kann dann jeder, der an diesem PC mit Ihrem Konto arbeitet **und** den Stick hat. Deshalb die Schlüsseldatei nur auf dem Stick lassen.
Haken weg = Passwort gelöscht. Im Passwortmanager muss es trotzdem stehen: Ein neuer PC kennt es nicht.

Den Prüfcode holt das Programm bewusst nicht aus dem Netz, nur aus der Zwischenablage. Läge er bei GitHub, ließe er sich dort mit der Version austauschen.

## Grenzen

- Schadsoftware auf dem PC könnte Schlüssel und Passwort beim Signieren mitlesen. Deshalb den Stick nur dafür einstecken.
- Das Programm liest die Liste ohne Anmeldung. Das geht, weil das Repository öffentlich ist.
- Signaturen allein halten fremde Versionen nicht ab, solange der Praxisserver auch Versionen ohne Signatur annimmt
  (Einrichtung → Updates → Signatur). Erst mit „Pflicht“ gilt nur noch Signiertes; dann muss jede Version signiert werden.
- Schlüssel verloren oder gestohlen: `docs/RELEASE-ABLAUF.md`, „Schlüssel wechseln oder Verlust“.

Ohne Windows: `scripts/release-signieren` mit OpenSSL (`docs/RELEASE-ABLAUF.md`), die `.sig` danach ebenso nach `signaturen/` hochladen.
