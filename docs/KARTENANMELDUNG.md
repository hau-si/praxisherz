# Anmelden mit Mitarbeiterkarte

Stand: Basis 0.22.0-beta.123, Agent 2.5.0. **Nicht mit echter Karte, echtem Leser oder unter Windows geprüft** (nur mit nachgebauter Karte und
nachgebautem Leser in den Tests).

## Was es tut

- Karte auf den Leser am PC legen: Die Person ist in Praxisherz angemeldet.
- Karte abnehmen: Die Person ist abgemeldet; offene Seiten wechseln innerhalb von etwa drei Sekunden zur Anmeldung. Auf Wunsch sperrt der Agent den
  Rechner (Windows-Sperrbildschirm). Entsperrt wird wie gewohnt (PIN oder Passwort des Windows-Kontos); mit der Karte geht das nicht.
  Das Sperren ist je PC einstellbar (wie allgemein / sperren / nicht sperren) und auf Wunsch verzögert (0 bis 600 Sekunden): Abgemeldet wird sofort,
  gesperrt erst nach der Frist – und gar nicht, wenn vorher die nächste Person ihre Karte auflegt. Bis dahin bleiben andere Programme (z. B. T2med) sichtbar;
  am Empfang mit Patienten in Sichtweite deshalb kurz halten.
- Je nach Einstellung verlangt Praxisherz zusätzlich das Passwort: einmal am Tag (Vorgabe), nie oder immer.
- **Nach Feierabend** (`core/php/Kartensperre.php`, Einstellung `karte.feierabend`, ab Werk an) gilt die Passwortfreigabe des Tages nicht mehr, auch nicht für T2med:
  nach dem Ausstempeln, sonst zwei Stunden nach dem letzten veröffentlichten Dienst, ohne Dienst an dem Tag nach zwei Stunden ohne Aktivität. Gelöscht werden `karte.pw.<uid>`
  und `t2med.heute.<uid>`; Sitzungen enden erst nach zehn Minuten Ruhe, Sitzungen mit „Angemeldet bleiben“ nie. Gerechnet wird ohne eigenen Zeitgeber, höchstens einmal je
  Minute und gleich nach jedem Stempeln (`ausgestempelt.json`, `docs/MODUL-SCHNITTSTELLE.md`). Liegt die Karte noch, vergisst der Agent ab 2.40.0 die Zugangsdaten für T2med
  (Feld `t2med_weg` in `/agent/abholen`), ein älterer erst beim Abnehmen. Bei „Die Karte allein genügt“ wird nur abgemeldet und T2med gesperrt.

## Was man braucht

| Teil | Empfehlung |
|---|---|
| Kartenleser je PC | USB, kontaktlos, PC/SC. Empfohlen: **HID OMNIKEY 5022 / 5022 CL** (Angabe des Nutzers); ebenfalls möglich z. B. ACS ACR1252U, Identiv uTrust 3700 F |
| Karte je Person | Empfohlen: **MIFARE DESFire EV3** (2K genügt; EV2 geht auch), neu und unbeschrieben |
| Am PC | Praxisherz-Agent ab 2.5.0 unter Windows |

Nicht geeignet: 125-kHz-Karten und MIFARE Classic (lassen sich kopieren), Karten mit zufälliger Kennung („Random ID“).

## Einrichten

1. Einrichtung → Sicherheit → Karten: „Anmeldung mit Karte einschalten“, Sperren und Passwort wählen, speichern.
2. An jedem PC mit Leser einmal als Admin anmelden und dort „Diesen Browser verbinden“ wählen (PC in der Liste auswählen).
3. „Karte anlernen“: Person und PC wählen, „Anlernen“, dann die neue Karte auf den Leser legen. Fertig, wenn die Karte in der Liste steht.
4. Karte abnehmen und zum Anmelden neu auflegen.

Karte verloren: in der Liste entfernen. Sie meldet dann niemanden mehr an.

## Wie es sicher ist

- Die Karte wird bei jedem Auflegen vom **Server** geprüft (gegenseitige Prüfung mit AES-128, DESFire-Befehl 0xAA). Der Agent am PC reicht nur
  Befehle und Antworten durch (`POST /agent/karte`); am PC liegt kein Schlüssel. Eine kopierte Kartennummer genügt nicht.
- Jede Karte hat einen eigenen Schlüssel: berechnet aus dem Hauptschlüssel der Praxis (verschlüsselt in den Einstellungen der Basis) und der
  Kartennummer. In der Datenbank stehen weder Kartennummern (nur ein Prüfwert) noch Kartenschlüssel. Der Hauptschlüssel ist Teil der Sicherung.
- Welcher Browser an welchem Leser steht, legt ein Admin fest (Cookie `ph_leser`, zufällig, auf dem Server nur als SHA-256). Andere Geräte im Netz
  werden nicht angemeldet, auch wenn irgendwo eine Karte aufliegt.
- Sitzungen einer Karte enden beim Abnehmen, beim Ausschalten der Funktion und wenn sich der Agent 90 Sekunden nicht meldet.
- Konten mit Admin-Rechten: mindestens einmal am Tag die volle Anmeldung (Passwort und Code oder Passkey). Nach einer Kartenanmeldung verlangen
  Einstellungen und heikle Aktionen zusätzlich Passwort (und Code).
- Kontaktkarten im selben Leser (z. B. ein Praxisausweis) fasst Praxisherz nicht an: Nur kontaktlose Karten bekommen Befehle.
- Protokoll: Abgelehnte, angelernte und entfernte Karten (`karte-abgelehnt`, `karte-angelernt`, `karte-entfernt`) stehen im Änderungsprotokoll. Der Alltag
  (`karte-aufgelegt`, `karte-ok`, `karte-abgenommen`, `sichtschutz-auf`, `karte-stempel`) steht getrennt in einer Datei je Tag
  (`/var/lib/praxisherz/core/karten-protokoll`), ist nach 7 Tagen weg (Vorgabe; einstellbar unter Einrichtung → Übersichten, höchstens 90 Tage, sonst entstünde ein Bewegungsbild) und kommt weder in die Datensicherung noch in die Kopie vor Updates. Beides zeigt
  Einrichtung → Sicherheit → Protokoll. Stempel und Zeiterfassung lesen diese Dateien nicht.
- Am PC (`starter.log`) stehen Kartenzeilen ohne Namen und sind nach 7 Tagen weg.
- „Zuletzt benutzt“ in der Kartenliste ist auf den Tag genau. Die laufende Prüfung liegt nur im Arbeitsspeicher; nach einem Neustart mitten im Auflegen
  die Karte neu auflegen.

## Technik in Kürze

- Server: `core/php/Desfire.php` (Rechenwege), `core/php/Karten.php` (Anlernen, Prüfen, aufliegende Karte, Browser, Einstellungen),
  `Auth::loginWithCard`, Prüfung der Bindung in `Auth::session`, Seiten in `Web.php` (`kartenBody`, `kartenAction`, `kartenAnmeldung`).
- Agent: `core/client/starter/karte.go` (Wächter, alle 0,5 s), `karte_windows.go` (PC/SC über `winscard.dll`, Sperren über
  `WTSDisconnectSession`). Lebenszeichen `karte` in `/agent/abholen`; Sollzustand `karte.an`.
- Anlernen: Anwendung `PHZ` (50 48 5A) mit einem AES-Schlüssel anlegen, mit dem Auslieferungsschlüssel prüfen, eigenen Schlüssel schreiben
  (0xC4), zur Kontrolle damit erneut prüfen.

## Sichtschutz (seit Basis 0.22.0-beta.126, Agent 2.6.0)

Statt Windows zu sperren, kann der PC beim Abnehmen der Karte eine ruhige Seite über alle Bildschirme legen. Windows bleibt angemeldet, die Programme
(auch T2med) laufen darunter weiter.

- **Einstellen:** Einrichtung → Sicherheit → Karten, allgemein und je PC: „Sichtschutz“ (ja/nein) und „Aussehen“ – schwarz mit Uhrzeit (Vorgabe) oder
  Praxisfarbe mit Praxisname und dem Satz „Einen Moment bitte – wir sind gleich für Sie da.“ (für Plätze, auf die Patienten sehen). Namen von Mitarbeitern
  zeigt die Seite nie.
- **Aufheben:** Karte auflegen (etwa eine Sekunde), oder eine beliebige Taste drücken und Anmeldename und Passwort eingeben. Das Passwort prüft der Server;
  am PC wird es nicht gespeichert. Fünf Fehlversuche sperren den PC für diesen Weg wie bei der Anmeldung. In Praxisherz selbst meldet man sich danach im
  Browser an.
- **Empfehlung:** Sichtschutz sofort **und** „Rechner sperren“ nach z. B. 300 Sekunden. Kommt in dieser Zeit niemand, greift die echte Windows-Sperre.
- **Ablauf:** Mit jeder anerkannten Karte bekommt der Agent vom Server Aussehen, Praxisname und eine Marke für diesen PC. Beim Abnehmen schreibt der Dienst
  `sichtschutz.json` in den Datenordner; das Symbol-Programm (läuft als angemeldeter Benutzer) zeigt das Fenster. Das Fenster schickt Anmeldename, Passwort
  und Marke an `POST /agent/sichtschutz`; der Dienst erfährt das Ergebnis bei seiner nächsten Abfrage und räumt die Datei weg.
- **Grenzen (wichtig):** Es ist ein Schutz vor Blicken und schnellem Zugriff, keine Sperre. Strg+Alt+Entf lässt Windows nicht abfangen; läuft das
  Symbol-Programm nicht, erscheint keine Seite. Nach dem Aufheben mit Passwort liegt kein Sichtschutz, bis wieder eine Karte aufgelegt und abgenommen wird.
  Nicht unter Windows geprüft.
- **Schaltflächen (seit Basis 0.22.0-beta.199, Agent 2.7.0):** unten auf der ruhigen Seite, mit der Maus zu bedienen.
  - „Abmelden“ und „Herunterfahren“: je PC in der Tabelle „PCs mit Kartenleser“ (Vorgabe aus). Nach dem Klick fragt die Seite nach
    („Ja, …“ / „Abbrechen“, 12 Sekunden); dann ruft das Symbol-Programm `shutdown.exe /l` bzw. `/s /t 0` auf (ohne Zwang: Programme mit
    ungespeicherter Arbeit dürfen nachfragen).
  - „Pause beginnen“ und „Ausstempeln“: allgemeine Einstellung „Auf dem Sichtschutz … anbieten“ (Vorgabe aus, braucht das Modul Personal).
    Das Fenster schickt Marke und Wunsch an `POST /agent/stempel`; er gilt für die Person der zuletzt anerkannten Karte dieses PCs (der
    Anmeldename liegt dafür im Stand der Marke), je Marke einmal Pause und einmal Ausstempeln, nicht nach dem Aufheben mit Passwort. Die
    Basis legt den Wunsch in `settings` `karte.stempelwuensche` (7 Tage, höchstens 40) und gibt die Liste dem Modul Personal im Kopf
    `X-Praxisherz-Karte` mit (`wuensche`); das Modul stempelt mit der Uhrzeit des Klicks und merkt sich die Kennungen.
  - Wer vor dem Sichtschutz steht, kann diese Schaltflächen bedienen – auch für die Person, die gerade gegangen ist. Einstempeln geht dort nicht.

## Stempeln mit der Karte (seit Basis 0.22.0-beta.197, Personal 0.1.0-beta.28)

Ein PC mit Leser kann zugleich Stempel-Platz sein: Dort ist im Browser ein Konto mit dem Recht „Stempel-Terminal bedienen“ angemeldet und die
Seite Personal → Stempel-Terminal geöffnet. Jedes Auflegen einer angelernten Karte stempelt einmal (Kommen, Gehen oder Pause beenden); die
Seite bestätigt groß und mit Ton. Die Basis prüft die Karte wie bei der Anmeldung und reicht nur den Anmeldenamen an das Modul weiter. Der
Browser muss mit dem Leser verbunden sein (Karten → „Diesen Browser verbinden“). Soll der PC beim Abnehmen der Karte nicht sperren, für
diesen PC „Rechner sperren: nein“ wählen. Der Leser selbst gibt kein Zeichen. Nicht mit echter Karte geprüft.

**Am eigenen PC (seit Basis 0.22.0-beta.199, Personal 0.1.0-beta.29):** Unter Personal → Einstellungen → Zeiterfassung lässt sich wählen,
dass die erste Anmeldung mit der Karte am Tag den Arbeitsbeginn stempelt und dass das Auflegen der Karte eine laufende Pause beendet.
Zusammen mit „Pause beginnen“ und „Ausstempeln“ auf dem Sichtschutz braucht es für den Arbeitstag keinen Klick im Browser.

## Offen

- **Anmeldung in T2med mit der Karte unter Linux und macOS:** nicht gebaut. Sie braucht das vordere Fenster (Titel, Programm), eine Farbmessung im Fenster und nachgestellte Tastendrücke. Unter Wayland sind alle drei für fremde Programme gesperrt; unter X11 ginge es; am Mac nur mit den Freigaben „Bedienungshilfen“ und „Bildschirmaufnahme“.
- **Kartenleser unter Linux (Agent 2.13.0):** Der Agent läuft dort als Dienst `praxisherz-agent` und spricht den Kartendienst `pcscd` über dessen
  Socket an (`karte_linux.go`, ohne C-Bibliothek; Pakete `pcscd` und `libccid` der Distribution). An- und Abmelden mit der Karte und „Rechner sperren“
  (`loginctl lock-sessions`) gehen damit; Sichtschutz und Symbol in der Leiste zeichnet seit Agent 2.15.0 `symbol-linux.py` (GTK 3).
- **Kartenleser unter macOS (Agent 2.14.0):** `karte_darwin.go` lädt PCSC.framework über purego (Apache 2.0, `vendor`). Nur gebaut, **nicht an einem Mac ausgeführt**; den Sichtschutz zeichnet seit Agent 2.15.0 `symbol-macos.js` (ebenfalls ungeprüft).
- **Windows per Karte entsperren:** geht mit einem gemeinsamen lokalen Windows-Konto nicht ohne Zusatzsoftware oder Domäne.
- **Terminalserver:** Der Leser muss am PC des Agents hängen; Sitzungen über Remotedesktop sind nicht bedacht.

## Anmeldung in T2med mit der Karte (Basis 0.22.0-beta.356, Agent 2.12.0)

Auf Wunsch des Nutzers (17.12.2026) gebaut, freiwillig und mit Vorgabe aus. Die frühere Entscheidung „kein Fernsteuern der T2med-Oberfläche“
ist damit aufgehoben; T2med hat diesen Weg nicht freigegeben (Rückfrage an API@t2med.de empfohlen).

- **Hinterlegen:** jede Person selbst unter Mein Konto → „T2med-Anmeldung mit Karte“, bestätigt mit dem eigenen Praxisherz-Passwort.
  Gespeichert in `settings` `t2med.anm.<uid>`: innen secretbox mit Schlüssel aus dem Praxisherz-Passwort (Argon2id, `sodium_crypto_pwhash`),
  außen mit dem Schlüssel der Basis. Ohne Passwort nicht zu öffnen – auch nicht für Admins oder aus einer Sicherung.
- **Tageskopie:** Anmeldung mit Passwort (nicht Passkey) legt `t2med.heute.<uid>` an (nur Schlüssel der Basis, gilt bis Mitternacht, höchstens bis Feierabend).
  Passwort ändern verschlüsselt neu; Zurücksetzen durch einen Admin löscht beides; Ausschalten löscht alle Tageskopien.
- **Freigabe:** nur bei einer am Server geprüften Karte (DESFire), allgemein erlaubt, am PC eingeschaltet und mit Tageskopie → Feld `t2med`
  der Antwort auf `/agent/karte` (Verbindung mit Zertifikat des Agents). Protokoll nur „T2med-Anmeldung freigegeben“.
- **Agent:** hält die Daten nur im Arbeitsspeicher, solange die Karte liegt (höchstens bis Mitternacht, höchstens 3 Abgaben je Auflegen).
  `t2med.json` enthält nur Titel, Programm und Nummer des Auflegens. Das Symbol holt die Daten über die lokale Pipe `\\.\pipe\PraxisherzT2med`
  (nur lesbar für Personen am PC; Gegenstelle muss dasselbe Programm in der Sitzung am Bildschirm sein) und tippt nur, solange das erkannte
  Fenster vorn ist; je Auflegen nur einmal, bis das Hauptfenster drei Sekunden lang zu sehen war (sonst droht eine Kontosperre in T2med).

**Erkennung und Tippfolge** (nach Bildern des Nutzers): Anmeldemaske und Hauptfenster heißen beide „T2med“. Die Maske ist eine ganz blaue Fläche
(Sperrmaske mit vorgewähltem Benutzer, nur Passwortfeld mit Cursor, darunter „Benutzer wechseln“; nach „Benutzer wechseln“ Benutzername mit Cursor
und markiertem alten Namen, Passwort, „Anmelden“). Der Agent prüft acht Messpunkte (`t2medMesspunkte`), alle müssen blau sein. Folge in der
Sperrmaske: Tab, Tab, Leertaste, warten bis die Maske wieder erkannt ist, dann Benutzername, Tab, Passwort, Tab, Leertaste (mit den Prüfungen unten). Knöpfe reagieren
auf die Leertaste, nicht auf Enter. Strg+Umschalt+Q (Benutzer wechseln) geht nur aus dem angemeldeten Hauptfenster und setzt den Cursor ins
Feld Benutzername (Angabe des Nutzers). **Wer angemeldet ist**, weiß das Symbol aus dem eigenen Verlauf (`T2medTipper.Sehen|Getippt|Wer`): nach dem
eigenen Tippen erscheint innerhalb von 15 s das Hauptfenster ⇒ diese Person (Prüfwert `t2medKennung` des T2med-Benutzernamens, auch in `t2med.json`);
Maske, anderer T2med-Prozess oder Anmeldung von Hand ⇒ unbekannt. Das Symbol sieht auch ohne Karte hin. Liegt die Karte einer anderen Person
(Kartenwechsel am Leser) ⇒ Strg+Umschalt+Q, einmal je Auflegen; dieselbe Person ⇒ nichts; unbekannt ⇒ nur mit der Einstellung „Auch wechseln,
wenn der Agent nicht weiß, wer in T2med angemeldet ist“. Den Namen unten links im Hauptfenster liest der Agent nicht. Über das Menü unten links (Name → „Abmelden“)
lässt sich T2med abmelden; ein Abmelden beim Abnehmen der Karte ist **nicht** gebaut (bräuchte Mausklicks im Hauptfenster).

**Klicken oder Tippen währenddessen (Meldung des Nutzers 23.12.2026: Nach einem Klick stünde das Passwort lesbar im Feld Benutzername).** Ablauf in
`core/client/starter/t2med_tippen.go`, Windows-Aufrufe in `t2med_tippen_windows.go`:

1. **Vorher:** Solange jemand klickt oder tippt, wartet der Agent (eine halbe Sekunde Ruhe nötig); erst dann holt er die Zugangsdaten.
2. **Eingaben aufhalten:** Während er tippt, kommen Klicks und Tasten der Person nirgends an (`WH_MOUSE_LL`, `WH_KEYBOARD_LL`; in der Regel ein bis zwei
   Sekunden; jede Sperre endet nach höchstens fünf von selbst). Mausbewegungen bleiben frei. Beim Warten auf die Maske wird nicht gesperrt; wer dann tippt,
   meldet sich selbst an. Tippt jemand schon beim Klick auf „Benutzer wechseln“ (vielleicht das eigene Passwort, der Cursor springt dabei ins lesbare Feld
   Benutzername), gibt der Agent erst nach einer kurzen Pause wieder frei. Nach einem Klick wartet er vor dem Tippen ebenfalls kurz. Lassen sich die Haken
   nicht setzen oder wirken sie nicht mehr, tippt der Agent nicht.
3. **Nachweis:** Der Benutzername muss sich aus dem Feld genau so wieder herauskopieren lassen. Im nächsten Feld steht dann ein harmloses „x“; ein Feld
   zurück (Umschalt+Tab) muss der Benutzername unverändert stehen, und das „x“ selbst darf sich nicht kopieren lassen. Erst dann kommt das Passwort,
   Zeichen für Zeichen, vor jedem: T2med vorn, Sperre wirkt, keine Eingabe durchgerutscht.
4. **Vor „Anmelden“:** Im Feld Benutzername steht noch genau der Benutzername. Das Passwort selbst wird nie kopiert.
5. **Abbruch:** Getipptes löschen (nur in der unberührten Maske), nie „Anmelden“, Sprechblase am Symbol „T2med: Bitte selbst anmelden – …“, Grund einmal
   im Protokoll ohne Inhalte. Kein weiterer Versuch bei diesem Auflegen.

Zwischenablage: Vorher kopierter Text wird zurückgelegt, Bilder, Dateien und Formatierungen nicht. Was der Agent hineinlegt, ist vom Verlauf (Windows+V)
und von der Cloud ausgenommen; den Benutzernamen kopiert T2med selbst, er kann deshalb im Verlauf und bei Programmen erscheinen, die die Zwischenablage
mitlesen. UI Automation wird bewusst nicht benutzt: Schon die Abfrage schaltet in manchen Programmen deren Bedienungshilfen ein und kann hängen.

Grenzen: Strg+Alt+Entf und Windows+L kommen immer durch (dann Abbruch). Berührungen am Touchscreen gehen an den Haken vorbei; sie fallen vor dem nächsten
Zeichen auf, sobald Windows sie als Mausklick meldet, ein einzelnes Zeichen kann dann noch daneben landen. Ein Fenster, das genau zwischen Prüfung und
Tastendruck von selbst nach vorn springt, kann ebenso ein einzelnes Zeichen bekommen. Setzte T2med den Cursor mitten im Passwort von selbst in ein anderes
Feld, fiele das erst vor „Anmelden“ auf (Feld wird geleert, etwa eine Sekunde lang wäre es zu sehen). Hat jemand auf der Sperrmaske den Cursor vorher
mit der Tabulatortaste auf „Benutzer wechseln“ gesetzt, trifft die Leertaste „Anmelden“ mit leerem Passwort. Geprüft mit nachgestellter Maske an jeder
Stelle des Ablaufs und unter Wine mit echten Windows-Feldern; **nicht mit T2med und nicht an einem Praxis-PC**. Lässt T2med das Kopieren aus dem Feld
Benutzername nicht zu, bricht der Agent immer ab (Protokoll: „Der Cursor stand nicht im Feld Benutzername“).

**Nach vorn holen (seit Agent 2.12.2, je PC, Vorgabe aus):** Beim Auflegen sucht das Symbol höchstens 15 s ein sichtbares T2med-Fenster, holt es aus der
Taskleiste und nach vorn; danach Anmeldung bzw. Benutzerwechsel wie oben.

**Fehlersuche (seit Agent 2.12.1):** Im Protokoll des Agents (Symbol → Protokoll, `starter.log`) stehen je Auflegen „Karte anerkannt“, „T2med-Anmeldung
bereit“ und mit „Symbol:“ davor, was das Symbol gesehen hat: Programm passt nicht, keine Anmeldemaske erkannt (mit den Farben an den acht Messpunkten),
unbekannt wer angemeldet ist, Maske nach Strg+Umschalt+Q als neues Fenster (seit Agent 2.12.4 übernommen), Zugangsdaten nicht erhalten (seit Agent 2.12.3 mit Grund: Pipe nicht gefunden, belegt, Zugriff verweigert mit
Windows-Fehlernummer – oder „der Dienst hat nichts abgegeben“; dann nennt die Zeile „T2med-Anmeldung: …“ des Dienstes ohne „Symbol:“ den Grund, z. B.
Remotedesktop-Sitzung, anderes Programm, schon dreimal abgegeben oder keine Zugangsdaten bereit), Abbruch oder „eingetippt“.
Fehlt „T2med-Anmeldung bereit“, hat der Server nichts freigegeben (allgemein aus, am PC aus, nichts hinterlegt oder heute nicht mit Passwort angemeldet;
unter „Mitarbeiterkarten“ im Protokoll der Basis steht dann „karte-aufgelegt“ ohne „(T2med-Anmeldung freigegeben)“).
