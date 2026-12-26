# Lizenzserver – Release-Notizen

## 0.1.0-beta.26

- Nimmt Zuordnungsdateien mit den neuen Angaben zu DMP-Dokumentationen an.
- Muss auf dem Webspace aktualisiert werden. Nicht auf dem echten Webspace geprüft.

## 0.1.0-beta.25

- Neuer Reiter „Zuordnungsdatei“: Datei für „Zahlen aus T2med“ hochladen, sehen, welche gilt, eine frühere wieder gelten lassen oder zurückziehen. Praxen mit gültiger Lizenz laden sie direkt in Praxisherz.
- Angaben, die nur zu einer Praxis passen (Ordner der Sicherungen, Leseprogramm, Uhrzeiten), lässt ein vorgewählter Haken weg. Eine Datei ohne sie nehmen nur Agents ab 2.32.0 an.
- Behoben: Fragten mehrere Praxisserver gleichzeitig an, konnte eine Abfrage mit einem Fehler enden.
- Muss auf dem Webspace aktualisiert werden. Nicht auf dem echten Webspace geprüft.

## 0.1.0-beta.24

- Anmeldung, Einrichtung und Downloads: Versuche werden zuverlässiger gezählt.
- Abgelaufene Lizenzen verwaltet nur der Server, zu dem sie gehören.
- Muss auf dem Webspace aktualisiert werden. Nicht auf dem echten Webspace geprüft.

## 0.1.0-beta.23

- Download-Seite: Menüweg zum Lizenzschlüssel (Einrichtung → Updates → Lizenz), Proxmox ab 8.3, Einleitung der fertigen VM ohne Lizenzabfrage. Muss auf dem Webspace aktualisiert werden.

## 0.1.0-beta.22

- Download-Seite: Kasten „Es klemmt?“ mit „Mit Claude fragen“ (öffnet claude.ai im Konto des Anwenders). Muss auf dem Webspace aktualisiert werden.

## 0.1.0-beta.21

- Bremsen zählen je IPv6-Netz (/64) und verpackte IPv4-Adressen als IPv4. Muss auf dem Webspace aktualisiert werden.

## 0.1.0-beta.20

- Download-Seite: **Stand mit Datum und Uhrzeit in deutscher Zeit** (Meldung des Nutzers 17.12.2026: Ein Bau um 0:56 Uhr stand als „16.12.2026“ da, weil GitHub
  UTC liefert; neue und alte Datei waren so nicht zu unterscheiden).
- Erster Start: Wartungspasswort muss nicht mehr geändert werden (steht auf dem Schlüsselblatt), erster Admin direkt im Browser ohne Code (Basis 0.22.0-beta.346).

## 0.1.0-beta.19

- Download-Seite: Die fertige VM fragt beim ersten Start nichts mehr ab; das erste Wartungspasswort steht am Bildschirm und wird beim ersten Anmelden geändert (Basis 0.22.0-beta.343).

## 0.1.0-beta.18

- Download-Seite: Auch bei der Start-ISO trägt man den Lizenzschlüssel nach der Installation im Browser ein (Basis 0.22.0-beta.324).

## 0.1.0-beta.17

- Download-Seite: Bei der fertigen VM trägt man den Lizenzschlüssel jetzt nach der Installation im Browser ein (Basis 0.22.0-beta.322); Texte angepasst.

## 0.1.0-beta.16

- **Downloads direkt von GitHub.** VM und Start-ISO der Download-Seite lädt der Browser jetzt direkt bei GitHub: Der Lizenzserver fragt mit seinem
  GitHub-Zugang nach der Datei und leitet auf die kurzlebige, signierte Adresse weiter (wenige Minuten gültig). Das geht bei öffentlichem wie
  privatem Repository, der Token verlässt den Server nicht. Bisher lud der Server neu gebaute Dateien beim ersten Klick selbst herunter; dabei lief
  die Anfrage in eine Zeitüberschreitung, und der Browser meldete „Website nicht verfügbar“. Alte Kopien im Ordner `daten/cache` werden beim
  nächsten Download entfernt. Die Bremse (10 Downloads je Adresse und Stunde) bleibt.
- Mit Tests und gegen das echte GitHub geprüft (Weiterleitung, Dateigröße, Dateiname); nicht auf dem Webspace.

## 0.1.0-beta.15

Fehlerbehebungen nach einer Durchsicht des ganzen Programms.

- **Eine gelöschte Lizenz vererbt nichts mehr.** Die Nummer der zuletzt angelegten Lizenz wurde nach dem Löschen neu vergeben; die nächste neue
  Lizenz übernahm dann Abo, Kundennummer beim Zahlungsdienst und Empfehlungen der gelöschten. Nummern werden jetzt nie wieder vergeben, mit der
  Lizenz wird ihr Abo-Eintrag entfernt (bezahlte Rechnungen bleiben in der Übersicht), und bei laufendem oder pausiertem Abo lehnt die
  Verwaltung das Löschen ab (erst kündigen oder nur sperren).
- **Meldungen von Stripe gehen nicht mehr verloren.** Eine Meldung galt als verarbeitet, bevor sie verarbeitet war; scheiterte die Buchung
  (Datenbank gesperrt, Stripe nicht erreichbar), blieb die bezahlte Rechnung ohne Verlängerung, und die Wiederholung wurde als „schon
  verarbeitet“ abgewiesen. Buchung und Merker gelingen jetzt zusammen oder gar nicht; bei einem vorübergehenden Fehler antwortet der Server mit
  503, und Stripe schickt die Meldung erneut. Die Gutschrift „Praxis wirbt Praxis“ trägt eine Kennung, damit Stripe sie auch bei einer
  Wiederholung nur einmal bucht.
- Nur mit Tests und nachgestelltem Stripe geprüft; nicht gegen echtes Stripe, nicht auf dem Webspace.

## 0.1.0-beta.14

- **Zwei-Faktor-Anmeldung auch per SMS** (Wunsch des Nutzers): Anmeldung jetzt in zwei Schritten (erst Passwort, dann App-Code, SMS-Code oder Wiederherstellungscode, 5 Minuten Zeit).
  SMS über seven.io (`src/Sms.php`, Schlüssel/Absender/Nummer in `daten/config.php`); die Nummer gilt erst nach Bestätigung per Code. Codes sechsstellig, 5 Minuten, 5 Versuche;
  höchstens 3 SMS je 10 Minuten und Anschluss, 10 je Stunde. Eine SMS geht erst nach richtigem Passwort hinaus.
- **Wiederherstellungscodes:** zehn Einmal-Codes beim ersten Einschalten (nur einmal angezeigt, gespeichert als SHA-256-Prüfwert), Anmeldung mit Code meldet die übrigen und steht im Protokoll;
  „Neue Codes erzeugen“, „Neues Gerät einrichten“ für die App. Ohne zweiten Faktor werden die Codes entfernt. App entfernen verlangt nur noch das Passwort (die Sitzung ist bereits mit zweitem Schritt angemeldet).
- Test mit nachgestelltem seven.io (`tests/sms-nachbau.php`). Nicht mit echtem seven.io und nicht auf dem Webspace geprüft.

## 0.1.0-beta.13

- Fehlerbehebung: Lizenzen, Abos, Tarife, Partner und Protokoll nutzen eine gemeinsame Datenbankverbindung (`Lizenzen::verbindung`). Getrennte Verbindungen zur selben Datei
  sperrten sich gelegentlich gegenseitig („database is locked“, aufgefallen im Test auf GitHub). Nicht auf dem Webspace geprüft.

## 0.1.0-beta.12

- **Adminpanel mit Reitern** (Wunsch des Nutzers): Lizenzen | Tarife | Empfehlungen und Partner | Zahlungen | Einstellungen | Protokoll, Abmelden oben rechts.
- **Tarife** (`src/Tarife.php`): Grundpreis mit erster Arztstelle, Preis je weiterer Stelle (in Viertel teilbar), Nachlass im Jahresabo. Gespeicherte Preise ändern sich nie:
  „Neue Fassung“ legt einen neuen Tarif an und löst den alten ab, bestehende Abos bleiben darauf, bis sie mit „Abos auf neue Fassung umstellen“ umgestellt werden.
  Neue Abos bekommen den Standardtarif; einzelnen Lizenzen lässt sich ein anderer Tarif zuteilen (Sonderpreis). Die Abo-Auskunft an den Praxisserver enthält die
  Preisangaben des Tarifs, damit der Rechner der Basis gleich rechnet (Basis 0.22.0-beta.118). `Preis.php` rechnet mit einem Tarif oder den bisherigen festen Werten.
- **Stripe im Testmodus** (`src/Stripe.php`): Schlüssel (nur `sk_test_`/`rk_test_`) und Umsatzsteuer unter Einstellungen, nur mit Passwort. „Bei Stripe einrichten“ legt Produkt,
  Steuersatz, die vier Preise je Tarif, das Kundenportal und den Webhook `…/zahlung/stripe` an (API-Fassung fest `2024-06-20`) und speichert dessen Geheimnis.
  Abo abschließen = Kunde + Bezahlseite (Checkout, Posten Grundpreis und weitere Viertelstelle, Gutscheincodes erlaubt), Stellen oder Tarif ändern = Posten anteilig angleichen,
  Pause = Abbuchung aussetzen, Kundenportal, Gratismonat (Praxis wirbt Praxis) = Guthaben brutto beim Kunden.
- **Meldungen von Stripe** an `POST /zahlung/stripe`: Signatur geprüft (HMAC, höchstens 5 Minuten alt), jede Meldung und jede Rechnung nur einmal. Bezahlte Rechnung
  (erste oder Folgerechnung) verlängert die Lizenz bis zum Ende des bezahlten Zeitraums plus 5 Tage; Anpassungsrechnungen werden nur vermerkt. Kündigung, beendetes Abo und
  fehlgeschlagene Zahlungen stehen im Protokoll. Kommt die Rechnung vor dem Abschluss an, wird das Abo über seine Kennzeichnung zugeordnet. Seite `/zahlung/fertig` als Rücksprung.
- **Vertriebspartner** (`src/Partner.php`): Name, Code, Provision in Prozent, Link `…/download?ref=<code>` (die Download-Seite zeigt Partner und Code). Ein Partnercode beim
  Abo-Abschluss ordnet die Praxis dem Partner zu. Abrechnung je Monat aus den bezahlten Nettobeträgen, Auszahlung von Hand abhaken; Partner aussetzen.
- **Zahlungen:** bezahlte Rechnungen (netto, Beleg mit Link ins Stripe-Dashboard) und Monatssummen. **Protokoll** (`src/Protokoll.php`) aller Änderungen und Meldungen, ohne Geheimnisse.
- **Zwei-Faktor-Anmeldung** (`src/Totp.php`, QR-Code mit `src/Qr.php`): Code aus einer Authenticator-App, jeder Code nur einmal; Ein- und Ausschalten mit Passwort und Code.
- Mit Tests geprüft (`tests/stripe.php` mit nachgestelltem Stripe, `tests/verwaltung.php` über den echten Eingang). **Nicht gegen das echte Stripe, nicht auf dem Webspace.**
## 0.1.0-beta.11

- **Download-Seite mit eigenem Zielordner `lizenzserver/download`** (Meldung des Nutzers: `download.praxisherz.de` zeigte die Verwaltung, weil der Webspace den
  Namen der Subdomain nicht an das Programm weitergibt). Die Subdomain zeigt jetzt auf `…/lizenzserver/download`; dort liegt nur eine kleine Startdatei, die das
  gemeinsame Programm in die Download-Seite schickt – mit denselben Einstellungen (`daten`) und demselben GitHub-Zugang. In diesem Ordner gibt es keine Verwaltung
  und keine Schnittstelle für Praxisserver. `/download` auf dem Lizenzserver bleibt.
- Mit Tests geprüft (eigener PHP-Server auf dem neuen Ordner, beliebiger Name); nicht auf dem echten Webspace.

## 0.1.0-beta.10

- Download-Seite: Hinweis beim ersten Start der fertigen VM, dass ohne signierte Endversion nach einer Warnung und Bestätigung die neueste Vorabversion installiert wird. Mit Tests geprüft, nicht auf dem echten Webspace.

## 0.1.0-beta.9

- **Download-Seite mit beiden Wegen** (Wunsch des Nutzers): oben die **fertige VM** (empfohlen; `praxisherz-vm.ova` für VMware, VirtualBox, Proxmox ab 8.2 und
  `praxisherz-vm-hyperv.zip` für Hyper-V), darunter die **Start-ISO**. Je Programm die Schritte zum Importieren, die ISO-Anleitung eingeklappt; Prüfsummen zum Aufklappen.
- `Quelle::downloads|downloadDatei` (ersetzt `startIso|startIsoDatei`): Dateien aus den Releases „vm-abbild“ und „start-iso“ (nur aus `main` gebaut), bis 2 GB je Datei.
- Mit Tests geprüft; nicht auf dem echten Webspace und nicht mit den echten Dateien von GitHub.

## 0.1.0-beta.8

- **Download-Seite für die Start-ISO** (Wunsch des Nutzers, Entwurf C): auf der Subdomain `download.praxisherz.de` (Zielordner wie der Lizenzserver: `public`) bzw. unter `/download`.
  Links die Start-ISO mit Stand, Größe, Prüfsumme (SHA-256) und den Voraussetzungen (mindestens 2 Kerne, 4 GB, 50 GB; empfohlen 4 Kerne, 8 GB, 200 GB; zum Installieren 8 GB),
  rechts die Anleitung je VM-Programm (Proxmox, Hyper-V, VMware, VirtualBox) als Reiter ohne JavaScript und die Schritte nach dem Start. Auch am Handy lesbar.
- Die ISO kommt aus dem GitHub-Release „start-iso“ des privaten Repositorys über den GitHub-Zugang des Lizenzservers (`Quelle::startIso|startIsoDatei`), einmal geladen und
  im Zwischenspeicher gehalten; eine neu gebaute ISO (neue Kennung bei GitHub) ersetzt die alte. Kein Lizenzschlüssel nötig; höchstens 10 Downloads je Adresse und Stunde.
  Die Start-ISO erscheint nicht in der Release-Liste für die Praxisserver.
- Mit Tests geprüft (eingebauter PHP-Server, Subdomain und `/download`, Bremse); **nicht auf dem echten Webspace und nicht mit der echten ISO von GitHub**.

## 0.1.0-beta.7

- Die Verwaltung zeigt unten die laufende Fassung („Lizenzserver 0.1.0-beta.7“). So lässt sich nach dem Hochladen prüfen, ob der Webspace die neuen Dateien wirklich verwendet. Mit Tests geprüft, nicht auf dem echten Webspace.

## 0.1.0-beta.6

- **Bezahlung in der Verwaltung umschalten** (Wunsch des Nutzers): Bereich „Bezahlung (Abonnement)“ mit Auswahl aus/Testmodus. Umschalten verlangt das Verwaltungspasswort
  erneut, weil der Testmodus jeder Praxis kostenlose Verlängerungen erlaubt; solange er an ist, steht ein roter Hinweis da. Der Umweg über `einrichtung.txt` und `/einrichten`
  ist dafür nicht mehr nötig. Mit Tests geprüft, nicht auf dem echten Webspace.
- Fehler behoben: Erneutes Einrichten mit leerem Feld „Repository“ übernahm die bisherige Quelle nicht sauber; jetzt bleibt sie unverändert.

## 0.1.0-beta.5

- **Abonnement (ohne echten Zahlungsdienst):** `src/Abos.php` hält je Lizenz Stellen, Zahlweise, Stand, bezahlten Zeitraum und einen Empfehlungscode; eine gemeldete Zahlung
  verlängert die Lizenz bis zum bezahlten Ende plus 5 Tage (ein Testschlüssel wird dabei zum Vollschlüssel). Stellen ändern, Pausieren (die Lizenz meldet dann „pausiert“),
  Fortsetzen, Kündigung. Praxis wirbt Praxis: nach drei bezahlten Monaten der geworbenen Praxis bekommen beide einen Gratismonat gutgeschrieben, je geworbener Praxis einmal.
- Anfragen der Praxisserver: `POST /v1/abo/start|aendern|pause|portal` (auch mit abgelaufener oder pausierter Lizenz). Die signierte Antwort der Lizenzprüfung enthält die Abo-Auskunft.
- **Testmodus der Bezahlung** (`/einrichten` → „Bezahlung“): nachgestellte Bezahlseite `/zahlung/test`, bucht kein Geld; jeder Klick auf „Zahlung bestätigen“ zählt als bezahlte Rechnung.
  Ein echter Zahlungsdienst ist noch nicht angebunden (`src/Zahlung.php` ist die Schnittstelle dafür). Die Verwaltung zeigt je Schlüssel den Abo-Stand.
- Mit Tests geprüft, nicht auf dem echten Webspace.

## 0.1.0-beta.4

- **Vorbereitung des Abonnements:** Preisberechnung `src/Preis.php` (39,00 € im Monat mit der ersten Arztstelle, jede weitere Stelle 19,00 € anteilig, Weiterbildung
  kostenlos, Jahresabo 15 % günstiger; gerechnet in Cent und Viertelstellen). Noch ohne Wirkung: Bezahlung, Verlängerung und Oberfläche folgen (`docs/ABO.md`).

## 0.1.0-beta.3

- **Fehler behoben (Nutzer-Meldung „Der Einrichtungscode stimmt nicht“):** Die Datei `einrichtung.txt` wird jetzt auch richtig gelesen, wenn der Windows-Editor
  sie mit unsichtbarer Kennung am Anfang (BOM), als UTF-16 oder in der alten Windows-Kodierung gespeichert hat; Leerzeichen am Rand zählen nicht.
  Die Fehlermeldung nennt den Versuch (nach 10 wird die Datei gelöscht) und die Zeichenzahl der Datei. Mit Tests geprüft, nicht auf dem echten Webspace.

## 0.1.0-beta.2

- **Einrichtung im Browser für Webspace ohne SSH:** Seite `/einrichten`. Es gibt sie nur, solange per FTP die Datei `daten/einrichtung.txt` mit einem selbst
  gewählten Einrichtungscode (mindestens 12 Zeichen) abgelegt ist; nach der Einrichtung und nach 10 falschen Codes wird die Datei gelöscht.
  Erneut einrichten (Passwort oder Token ändern) geht genauso, das Schlüsselpaar bleibt.
- Die Verwaltung zeigt unter „Verbindung“ den öffentlichen Schlüssel des Lizenzservers.
- `php einrichten.php` (SSH) nutzt dieselbe Prüfung. Nur mit Tests geprüft, **nicht auf dem echten Webspace**.

## 0.1.0-beta.1

- **Neu:** Lizenzserver für die Praxisherz-Suite (PHP ab 8.1, für einfachen Webspace). Stellt Lizenzschlüssel aus (Demo mit Ablaufdatum
  oder Vollschlüssel), prüft sie für die Praxisserver mit signierter Antwort (Ed25519), bindet jeden Schlüssel an einen Server und
  reicht Updates aus dem privaten GitHub-Repository nur an Server mit gültigem Schlüssel weiter. Verwaltungsseite mit Passwort:
  ausstellen, Datum setzen, sperren, in Vollschlüssel umwandeln, Server lösen, löschen.
- Nur mit Tests geprüft (eingebauter PHP-Server), **nicht auf dem echten Webspace und nicht gegen ein privates GitHub-Repository**.
