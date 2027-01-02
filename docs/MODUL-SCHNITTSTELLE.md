# Schnittstelle zwischen Basis und Modulen

Gilt für `core_api = "1"` (Basis ab 0.5.0). Das Format von `module.toml` steht in `docs/MODULE-TOML.md`.

## Eine Anmeldung für alle Module

Module haben **keine eigene Anmeldung**. nginx nimmt jede Anfrage an, fragt vorher die Basis und reicht nur
geprüfte Anfragen an das Modul weiter:

```
Browser ──HTTPS──▶ nginx ──auth_request /_auth/<id>──▶ Basis
                     │◀──────── 204 + Benutzer/Rechte ──┘   (401 → Anmeldeseite, 403 → kein Zugang)
                     └──▶ Modul (Unix-Socket /run/praxisherz/<id>/web.sock)
```

Ein Modul wird nur erreicht, wenn das Konto aktiv ist, vollständig angemeldet ist (bei Admin-Rollen mit OTP oder Passkey)
und für dieses Modul Admin ist oder mindestens ein Recht hat. Ein Basis-Admin hat **nicht** automatisch Zugang zu Modulen.

## Was das Modul bekommt

| HTTP-Modul (Kopfzeile) | FastCGI-Modul (`$_SERVER`) | Inhalt |
|---|---|---|
| `X-Praxisherz-Benutzer` | `PRAXISHERZ_BENUTZER` | Anmeldename, z. B. `anna` |
| `X-Praxisherz-Name` | `PRAXISHERZ_NAME` | Anzeigename, URL-kodiert (`rawurldecode`) |
| `X-Praxisherz-Rolle` | `PRAXISHERZ_ROLLE` | `admin` (Admin dieses Moduls) oder `mitarbeiter` |
| `X-Praxisherz-Rechte` | `PRAXISHERZ_RECHTE` | Rechte aus `[[rights]]`, mit Komma getrennt; leer möglich |
| `X-Praxisherz-Csrf` | `PRAXISHERZ_CSRF` | CSRF-Marke dieser Sitzung für dieses Modul (64 Hexzeichen) |
| `X-Praxisherz-Bestaetigt` | `PRAXISHERZ_BESTAETIGT` | Unix-Zeit der letzten Bestätigung mit Passwort+OTP oder Passkey |
| `X-Praxisherz-Menue` | `PRAXISHERZ_MENUE` | Menü der Seitenleiste (URL-kodiertes JSON: apps, ids, rechte je Anwendung – fehlt bei Admins des Moduls; für die Suche –, admin, login, name, farbe = Farbe der Person 1–20 für den Kopf der Seitenleiste, notruf = Knöpfe des Notfallrufs, setzt nur der Rahmen der Basis ein, druckwahl = es gibt je PC Drucker zu wählen, für die Suche, kimsuche = die Suche im KIM-Verzeichnis ist eingerichtet), nur Anwendungen mit Zugang, ohne Zähler und ohne Sitzungs-Marke; im PHP-Helfer `menue()` bzw. `rahmen()` |
| `X-Praxisherz-Drucker` | `PRAXISHERZ_DRUCKER` | Drucker für diese Anfrage (URL-kodiertes JSON: buero, bon, etikett, bonbreite, etikettformat): der des PCs, an dem der Browser sitzt, sonst der für alle; im PHP-Helfer `druckerRollen()`, `bonBreite()`, `etikett()`, siehe „Drucker je PC“ |
| `X-Praxisherz-Praxis` | `PRAXISHERZ_PRAXIS` | Praxisname und Anschrift (URL-kodiertes JSON: name, street, city, contact); im PHP-Helfer `praxis()` |
| `X-Praxisherz-Pfad` | `PRAXISHERZ_PFAD` | Webpfad des Moduls, z. B. `/kasse` |
| `X-Praxisherz-Personen` | `PRAXISHERZ_PERSONEN` | nur mit `[web] personen = true` (core_api 2): aktive Konten mit Zugang zu diesem Modul (URL-kodiertes JSON: `l` Anmeldename, `n` Name, `g` Gruppen, `a` Modul-Admin, `r` Rechte im Modul, `f` Farbe der Person 1–20 – im PHP-Helfer `farbe`, 0 = unbekannt; als Klasse `pf-<n>` setzt `core.css` die Variable `--pf`; nur mit `personen = "kontakt"` dazu `e` bestätigte E-Mail-Adresse und `m` Handynummer; nur für Dokumente und Telefon `v` = Anmeldename der ärztlichen Vertretung (Einrichtung → Benutzer und Gruppen → Vertretung), im PHP-Helfer `vertretung`, '' = keine; hat sie im Modul nicht das nötige Recht, behandelt das Modul sie wie keine); im PHP-Helfer `personen()`, 30 Sekunden zwischengespeichert |

**Fälschungssicher:** Bei HTTP-Modulen ersetzt nginx gleichnamige Kopfzeilen des Browsers. Bei FastCGI tragen die
Werte keine `HTTP_`-Vorsilbe; Kopfzeilen eines Browsers kommen in PHP immer als `HTTP_…` an und können
`PRAXISHERZ_…` nicht erzeugen. Kopfzeilen mit Unterstrichen verwirft nginx.

**Getrennte Sockets:** Der Ordner `/run/praxisherz/<id>/` gehört `ph-<id>`, Gruppe `www-data`, Rechte 0750. Nur das Modul
selbst und nginx kommen hinein; ein anderes Modul kann den Socket nicht an nginx vorbei ansprechen.

## Pflichten des Moduls

1. **Rechte selbst noch einmal prüfen:** jede Aktion gegen `Rolle` und `Rechte`. Die Basis prüft nur „darf ins Modul“.
2. **CSRF:** In jedes Formular bzw. jede schreibende Anfrage die Marke aus `X-Praxisherz-Csrf` schreiben und beim Empfang
   mit `hash_equals` vergleichen. Zusätzlich `Origin` bzw. `Sec-Fetch-Site` prüfen wie die Basis.
3. **Heikle Aktionen** (Schlüssel, Einstellungen, Löschen vieler Daten): verlangen, dass `Bestaetigt` höchstens
   24 Stunden alt ist; sonst auf `/bestaetigen?weiter=<eigener Pfad>` weiterleiten.
4. **Keine Patientendaten in Protokollen**, keine Geheimnisse in Antworten (siehe `docs/ARCHITEKTUR.md`).
5. **Abmelden** ist Sache der Basis: Link bzw. Formular auf `/abmelden` (POST mit der CSRF-Marke der Basis) oder einfach zur
   Startseite `/` verlinken.
6. **Sparsam schreiben:** Seitenaufrufe und Abfragen ohne Änderung schreiben nichts ([SPARSAM-SCHREIBEN.md](SPARSAM-SCHREIBEN.md)).

## Arbeitsplatz-Starter

Für alle Module: Einstiege aus T2med (`[[starters]]` mit `aktion` in `module.toml`, siehe `docs/MODULE-TOML.md`). T2med ruft nur `praxisherz://?aktion=…` auf;
der Starter schickt `aktion` mit, ein Modul mit mehreren Einstiegen unterscheidet sie an diesem Feld. nginx legt je Modul `POST /starter/<modul-id>`
an und lässt die Basis den Starter-Schlüssel prüfen (`auth_request`); das Modul bekommt nur geprüfte Aufrufe (`PRAXISHERZ_STARTER_GEPRUEFT=1`).
Beim Weg `tel` nennt die Basis zusätzlich die Arbeitsplätze, die unter der Adresse des Aufrufs verbunden sind (`PRAXISHERZ_STARTER_PLAETZE`): Angaben zu
Patienten und Aktionen für einen bestimmten PC gibt ein Modul nur für einen davon heraus, nie allein nach der Kennung im Körper der Anfrage.

Der Starter öffnet nach dem Aufruf `https://<server>/#launch=<64 Hexzeichen>&m=<modul-id>`.
Die Basis gibt diesen Teil nach der Anmeldung an `<web.path>/#launch=…` weiter (core.js, über `sessionStorage` im selben Tab,
falls erst angemeldet werden muss). Der Code verlässt den Browser dabei nicht.

## Praxisdaten und Internetadressen

`$k->praxis()` liefert Name und Anschrift, `$k->stammdaten()` Konto und Steuer, `$k->internet()` die Internetadressen aus Einrichtung → Praxisdaten → Internet:
`['homepage', 'impressum', 'datenschutz', 'termin']` (`''` = nicht eingetragen; Methode fehlt bei älterer Basis). **Module führen diese Angaben nicht selbst:**
Ein eigenes Feld heißt „abweichend“, ist leer vorbelegt und wird beim Speichern verworfen, wenn es der Basis gleicht. Hintergrunddienste haben keinen Kopf der Basis;
sie merken sich den Stand beim Seitenaufruf (`Anfragen::praxisMerken`, `Postfach::praxisMerken`). Eigene Werte meldet das Modul in seiner Auskunft
(`internet`, `docs/MODULE-TOML.md`), damit die Basis sie einmal übernimmt und Abweichungen zeigt. Das Praxislogo liefert die Verbindung `briefkopf`.

## Arbeitsplatz und „Akte öffnen“ (Praxisherz-Agent)

Die Basis weiß, an welchem PC der Browser sitzt, wenn dort der Praxisherz-Agent läuft (gleiche Adresse oder unter Mein Konto gewählt).
PHP: `$k->arbeitsplatz()` liefert `['id', 'name', 'online', 'erkannt']` oder `null`. `erkannt` = der Agent dieses PCs ist verbunden und
meldet sich von derselben Adresse wie der Browser; sonst ist der PC nur gewählt („Mein Arbeitsplatz“). Was nur am PC selbst gehen darf (Telefonieren), daran prüfen.

**Aufliegende Mitarbeiterkarte (seit Basis 0.22.0-beta.197):** Ist die Anmeldung mit Karte eingeschaltet, der Browser mit dem Kartenleser
seines PCs verbunden und liegt dort eine geprüfte Karte, liefert `$k->karte()` `['login', 'seit', 'platz']` (Anmeldename der Person,
Unix-Zeit des Auflegens, Kennung des Arbeitsplatzes), sonst `null` (auch bei älterer Basis). Die Angabe kommt nur von der Basis
(Kopf `X-Praxisherz-Karte`), nie aus dem Browser. Ein Auflegen erkennt man an `platz` + `login` + `seit`; wer darauf eine Aktion auslöst,
merkt sich diese Marke und führt sie je Auflegen nur einmal aus (Beispiel: `Zeiten::karte` im Modul Personal).

**Am Sichtschutz vorgemerkte Stempel (seit Basis 0.22.0-beta.199, nur Modul `personal`):** `$k->kartenStempel()` liefert eine Liste aus
`['id' (16 Hex-Zeichen), 'login', 'art' (geht | pause), 'zeit' (Unix-Zeit des Klicks)]`, älteste zuerst – Klicks auf „Ausstempeln“ und
„Pause beginnen“ am Sichtschutz eines PCs, für die Person der zuletzt dort anerkannten Karte. Die Basis schickt die Liste bis zu sieben
Tage lang bei jeder Anfrage mit (Feld `wuensche` im Kopf `X-Praxisherz-Karte`, auch ohne aufliegende Karte); das Modul merkt sich die
Kennungen, die es verarbeitet hat (`Zeiten::kartenStempel`).

Den Patienten in T2med öffnen (GDT-Satz 6301 an den Agent des PCs): aus der Modulseite per JavaScript

```js
fetch('/arbeitsplatz/akte', {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json', Accept: 'application/json'},
  body: JSON.stringify({modul: 'telefon', csrf: '<CSRF-Marke des Moduls>', patientennummer: '4711'})})
// 200 {ok, auftrag, platz} · 409 {error, waehlen?} (PC nicht erkannt oder Agent nicht verbunden) · 403 (Sitzung/CSRF)
```

Stand: `GET /arbeitsplatz/stand?id=<auftrag>` → `offen`, `abgeholt`, `ok: geschrieben`, `fehler: …`, `verfallen`.

## Gesundheitsprüfung

Die Basis antwortet auf `GET https://<server>/_health` (nur von localhost) mit `{"status":"ok","version":"…"}`.
Module melden ihren Zustand über `hooks.health`; die Modulverwaltung wartet nach dem Start bis zu 60 Sekunden darauf.
Haken bekommen `PRAXISHERZ_MODUL`, `PRAXISHERZ_MODUL_VERSION`, `PRAXISHERZ_DATEN` (Datenordner) und beim Aktualisieren `PRAXISHERZ_VORHER`.

## Hilfsdatei für PHP-Module

```php
require '/opt/praxisherz/core/current/php/modul/Praxisherz.php';
$k = new PraxisherzModul('kasse');
if (!$k->recht('paid')) $k->verweigern();
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$k->csrfGueltig($_POST['csrf'] ?? null)) $k->verweigern();
```

`benutzer()`, `name()`, `istAdmin()`, `rechte()`, `recht()`, `csrf()`, `csrfGueltig()`, `frischBestaetigt()`, `bestaetigenAdresse()`,
dazu die folgenden Abschnitte.

## Zentrale Verbindungen

Angemeldet in `[[connections]]` (`docs/MODULE-TOML.md`), eingetragen vom Admin unter **Einrichtung → Verbindungen**.
Die Basis schreibt sie nach `/etc/praxisherz/verbindungen/module/<id>.json` (root:ph-<id>, 0640), nur mit den angemeldeten
Verbindungen. Ändert der Admin etwas, wird die Datei neu geschrieben; Module lesen sie bei Bedarf neu.

| Verbindung | Inhalt |
|---|---|
| `t2med` | `base_url`, `launch_urls` (Liste), `api_key`, `ca_pem` (leer = Zertifikate des Systems), `pin` (nur genau dieses Zertifikat) |
| `mail` | `host`, `port`, `sicherheit` (`starttls`/`smtps`), `benutzer`, `passwort`, `absender` |
| `postfaecher` (core_api 15) | `faecher`: Liste je Postfach zum Empfangen: `id` (8 Hex), `art` (`email`/`kim`), `an`, `name`, `adresse`, `protokoll` (`imap`/`pop3`), `host`, `port`, `sicher` (`tls`/`starttls`/`ohne`), `abdruck` (bestätigtes Zertifikat), `nutzer`, `passwort`, `ordner`, `alles` (vorhandene Nachrichten mit holen); bei KIM dazu `fachdienst`, `mandant`, `client`, `platz`, `smtp_port`, `smtp_fachdienst`. Umgang mit den Nachrichten und Merklisten führt das Modul selbst, je `id` |
| `ablage` | `ausgang` (Ordner für Aufträge), `ziele` (Liste mit `id` und `name`, **ohne** Zugangsdaten) |
| `texte` (core_api 18) | Texte aus Praxis → Texte und Signatur, siehe „Texte und Signatur“; ohne Geheimnisse und Patientendaten |
| `zeiten` | Öffnungszeiten aus Praxis → Öffnungszeiten (keine Geheimnisse): `format` (1), `stand` (Prüfsumme, ändert sich mit jedem Inhalt), `feiertage` (`land` und `land_name` = gewähltes Bundesland, zum Beispiel `BY`, fehlt ohne Wahl; `von`, `bis`, `tage` mit `datum`/`name`, `dienst` = false, wenn der Bereitschaftsdienst dort wie an einem Wochentag läuft (Rosenmontag, Brückentage): alle gewählten Feiertage vom Vorjahr bis zwei Jahre voraus, auch vergangene und solche in einer Schließung), `zu` (Tage ohne Sprechzeit für Aufgaben: `von`, `bis`, `tage` als Liste von Datumsangaben, 370 Tage zurück bis 400 voraus; Feiertag, ganztägige Schließung oder Wochentag ohne Sprechzeit, eine Sonderöffnung zählt als offen, eine Schließung geht ihr vor; `null` = keine Sprechzeiten eingetragen, dann nichts daraus schließen; der Zeitraum wandert täglich und ändert `stand` nicht), `praxis`, `woche` (`sprech`/`telefon` je Tag `mo`…`so` als Liste „08:00-12:00“; Telefonzeiten schon aufgelöst), `ereignisse` (kommende Schließungen, Sonderöffnungen und gewählte Feiertage der nächsten drei Jahre: `id`, `art` = `urlaub`/`fortbildung`/`geschlossen`/`sonder`/`feiertag`, `titel`, `von`, `bis`, `zeiten`, `homepage`, `telefon`, `google` (soll dort erscheinen), `personal` (true = Praxisurlaub: das Modul Personal trägt den Zeitraum bei allen Mitarbeitern als Urlaub ein; nur Art `urlaub`, ganztags), `satz` (Text für die Homepage), `hinweis`, `ansage` (Text zum Vorlesen), `vertretung` (Liste mit `von`, `bis`, `praxen` mit `name`, `strasse`, `ort`, `telefon`, `zusatz`), `bereitschaft` (Bereitschaftsdienst an den Wochenenden und Feiertagen einer ganztägigen Schließung, von der Basis fertig ausgerechnet, chronologisch, leer ohne eingetragenen Dienst: Liste mit `wann` = „Am Wochenende und an Feiertagen“, `zeit` = „9–21 Uhr“, `praxis` = Kennung aus `praxen`; bewusst nicht unter `vertretung`; eine Praxis, die dort schon als Vertretung steht und jeden Dienst des Zeitraums hat, fehlt hier; `ansage` nennt ihn schon; ältere Basis: Feld fehlt)), `dienste` (Bereitschaftsdienst: `wann` = `mo`…`so`/`feiertag`/`datum`, `datum`, `von`, `bis` (vor `von` = bis zum Folgetag), `praxis` = Kennung; je Tag gilt Datum vor Feiertag vor Wochentag, ohne Eintrag `feiertag` der Wochentag; Einträge mit „Jedes Jahr wiederholen“ stehen für dieses und die nächsten zwei Jahre fertig mit Datum in der Liste; der 24.12. und der 31.12. zählen für Module nie als Feiertag – gilt dort in Bayern der Feiertagsdienst, stehen auch sie mit Datum in der Liste), `notdienst` (Hinweistext), `praxen` (alle Vertretungspraxen aus Praxis → Öffnungszeiten mit `id`, `name`, `strasse`, `ort`, `telefon`, `zusatz`; Module pflegen keine eigene Liste; E-Mail, Fax und HZV gehen nicht mit), `vertreten` (seit Basis 0.22.0-beta.374: Zeiträume ab heute, in denen wir andere Praxen vertreten – `von`, `bis`, `praxis` = Name; unsere Praxis ist dabei geöffnet). Die Basis schreibt die Datei nach jeder Änderung und einmal am Tag bzw. nach einem Update mit geändertem Aufbau (`Zeiten::FASSUNG`) beim ersten Seitenaufruf neu; Module vergleichen `stand` und reagieren z. B. mit einer `.path`-Einheit auf die Datei |

```php
$fhir = $k->verbindung('t2med');      // null, wenn nicht eingerichtet
```

## Firewall: Ist mein Port offen? (ab `core_api = "29"`)

`PraxisherzModul::firewallPort(int $port, string $ip = '', string $proto = 'tcp')` liest `/var/lib/praxisherz/firewall/status.json` (nur lesbar für Module mit `[[firewall]]`) und antwortet
`offen`, `zu`, `netz` (offen, aber `$ip` liegt in keinem freigegebenen Netz), `aus` (Firewall nicht eingeschaltet) oder `''` (unbekannt, nie als offen zeigen). Öffnen kann ein Modul nichts; es verlinkt auf
`/verwaltung/sicherheit?bereich=firewall`.

## KIM-Filter in der Basis (ab `core_api = "30"`)

Einrichtung → Verbindungen → KIM holt den Abschnitt „KIM-Filter für T2med“ vom Modul, das Postfächer abruft: `GET /<modul>/einstellungen/kim-filter` mit dem Kopf `X-Praxisherz-Teil: kim-filter`.
Antwort: `<div data-teil="kim-filter">…</div>` ohne Rahmen, leer, wenn es nichts zu zeigen gibt; ohne den Kopf leitet das Modul auf die Seite der Basis. Formulare schickt `core.js` mit demselben Kopf an das
Modul, das Modul leitet danach wieder auf diese Adresse. Nur für Admins.

## Löschfristen (Einrichtung → Übersichten, ab `core_api = "28"`)

Fristen stellt ein Basis-Admin nur in der Basis ein. Module beschreiben sie, fragen sie ab und löschen danach. **Oberste Regel: Ohne Zutun der Praxis ändert sich keine Frist, und im
Zweifel wird nichts gelöscht.** Ein Modul hat dafür kein eigenes Formular und keine eigene Zahl im Code.

### Beschreibung: `modules/<id>/fristen.json`

```json
{"termine": {"was": "Termine mit Patient, Anlass und Handynummer", "einheit": "tage", "vorgabe": 14, "min": 1, "unbegrenzt": true},
 "sperren": {"was": "Online-Sperren (nach ihrem Ende)", "einheit": "monate", "vorgabe": 12, "min": 3, "unbegrenzt": true,
             "nicht_kuerzer_als": ["kalender.zaehler"], "hinweis": "nicht kürzer als der Zähler, der sie begründet"},
 "eingang": {"was": "Reste abgebrochener Importe", "einheit": "tage", "vorgabe": 1, "fest": "Zwischenablage, wird danach nicht mehr gebraucht"}}
```

| Feld | Bedeutung (Vorgabe) |
|---|---|
| Schlüssel | Name der Frist, `[a-z0-9_-]`, höchstens 40 Zeichen; die Kennung heißt überall `<modul>.<name>`. Nie umbenennen: Der gespeicherte Wert hinge in der Luft |
| `was` | Pflicht, höchstens 120 Zeichen. Gab es die Zeile schon, **wörtlich gleich lassen** (daran hängt „geprüft“ im Verarbeitungsverzeichnis) |
| `einheit` | Pflicht: `tage`, `monate`, `jahre`, `quartale` (das laufende zählt mit) |
| `vorgabe` | Pflicht, ganze Zahl in dieser Einheit: genau das, was vorher galt; 0 = ab Werk unbegrenzt. Wächter: `VORGABEN` in `tests/core/test_fristen.py` |
| `min` | kleinster Wert (1); `max` größter Wert, 0 = keine Obergrenze (0) |
| `unbegrenzt` | „unbegrenzt“ wählbar (false). Ist es das nicht, sind `max` und der Grund in `hinweis` Pflicht, außer bei `fest` und `wie` |
| `hinweis` | ein Halbsatz zur Grenze („mindestens 30 Tage, weil Rückläufer so lange kommen“), höchstens 300 Zeichen |
| `fest` | Grund, warum die Frist nicht einstellbar ist; dann gilt immer `vorgabe`, auch wenn die Angaben der Basis fehlen |
| `wie` | Kennung einer anderen Frist, deren Wert hier gilt (auch in einem anderen Modul, gleiche Einheit). Ohne Wert der Basis gilt `$bisher` bzw. die eigene `vorgabe` |
| `nicht_kuerzer_als`, `nicht_laenger_als` | Listen von Kennungen; geprüft wird nur beim Speichern in der Basis, nie beim Lesen |
| `nach` | Text der Auskunft (`{frist}`): `{frist}` = „14 Tagen“, `{dauer}` = „14 Tage“, zum Beispiel `"{frist}, wenn erledigt"` |
| `sicherung` | false, wenn diese Daten nicht in der Datensicherung sind (true); für den Platzbedarf |

### Was die Basis verteilt

`/etc/praxisherz/verbindungen/module/<id>.json` enthält bei **jedem** Modul, auch ohne `[[connections]]`, die Werte aller Module:

```json
{"fristen": {"format": 1, "stand": "<32 Hex>", "ruht": false, "werte": {"kalender.termine": {"wert": 30, "ab": 0, "vorher": null}}}}
```

`wert` 0 = unbegrenzt. `ab` = Unix-Zeit, ab der `wert` gilt; bis dahin gilt `vorher` (0 = unbegrenzt, `null` = bis dahin hatte die Basis keinen Wert, es gilt weiter der bisherige des Moduls bzw. die Vorgabe).
So wirkt Kürzen erst nach 24 Stunden. `ruht` = nach dem Zurückspielen einer Sicherung, bis ein Admin bestätigt. Nie selbst auslesen, sondern nur so:

### PHP: `$k->fristen()` (`PraxisherzFristen`)

```php
$grenze = $k->fristen()->grenze('termine', $bisher);      // Unix-Zeit: löschen, was davor liegt
if ($grenze !== null) $pdo->prepare('DELETE FROM termine WHERE zeit < CAST(? AS INTEGER)')->execute([$grenze]);
$tag = $k->fristen()->tag('termine', $bisher);            // dasselbe als JJJJ-MM-TT für Spalten mit Tagen
```

| Aufruf | Ergebnis |
|---|---|
| `grenze($name, ?int $bisher = null, ?int $jetzt = null): ?int` | **null = nichts löschen.** Wirft nie |
| `tag($name, $bisher, $jetzt): ?string` | dasselbe als Datum; gelöscht wird, was **vor** diesem Tag liegt |
| `endet($name, int $seit, $bisher, $jetzt): ?int` | „Wird am … gelöscht“; null = nie, unbekannt oder ruht. Ein schon beschlossenes Kürzen zählt mit |
| `wert($name, $bisher, $jetzt): ?int` | geltender Wert in seiner Einheit, null = unbegrenzt. **Nur zum Anzeigen, nie zum Löschen** |
| `text($name, $bisher, bool $nach = false): string` | „14 Tage“, mit `$nach` „14 Tagen“, oder „unbegrenzt“ |
| `kommt($name, $jetzt): ?array` | beschlossener Wert, der noch nicht gilt: `['wert' => ?int, 'ab' => int]` |
| `sicher($name): bool`, `ruht(): bool` | darf gerade gelöscht werden; ruhen die Fristen |
| `regel($name): array`, `namen(): array`, `stufen($name, $bisher): array` | Beschreibung, alle Namen, Werte für die Auswahl (0 = unbegrenzt) |
| `auskunft($name, $bisher, ?callable $zahlen, ?string $was, ?string $nach): array` | fertige Zeile für `src/Auskunft.php` |

- `$bisher` = Wert, den das Modul früher selbst gespeichert hat, umgerechnet in die Einheit der `fristen.json`. `null` = **nie gespeichert** (nicht die Vorgabe einsetzen), 0 = unbegrenzt. Hieß 0 im Modul
  etwas anderes („sofort“, „aus“), muss das Modul diesen Fall vorher selbst behandeln. Der alte Wert bleibt gespeichert und lesbar, nur sein Formular entfällt. Er wird auch unter `min` nicht angehoben.
- Reihenfolge: Wert der Basis (mindestens `min`), sonst `$bisher`, sonst `vorgabe`. Fehlt die Datei, ist sie unlesbar, der Eintrag ungültig, die Frist nicht beschrieben oder ruht alles: `null`, dazu
  höchstens einmal am Tag eine Warnung im Protokoll. Feste Fristen (`fest`) hängen nicht daran.
- **Jeder Löschweg prüft `null` ausdrücklich.** Nie `(int)`, `?? 0`, `max(1, …)` oder `min(…)` um das Ergebnis, sonst wird aus „nie“ ein „sofort“.
- Tage zählen je 24 Stunden, `tag()` nach dem Kalender. Monate und Jahre gehen nach dem Kalender, mindestens aber 30,5 bzw. 366 Tage je Einheit, damit nichts früher verschwindet als bisher.
- Jeder Aufruf von `$k->fristen()` liest neu: vor einer Schleife einmal fragen, in einem Dauerdienst bei jedem Aufräumen.

### Python: `lib/fristen.py`

Kopie von `modules/beispiel/lib/fristen.py` (Test hält sie gleich), dieselben Regeln:

```python
import fristen
f = fristen.fuer('telefon')                       # bei jedem Aufräumen neu, liest die fristen.json neben lib/
grenze = f.grenze('ton')                          # float oder None = nichts löschen; dazu tag(), wert(), text(), sicher()
if grenze is not None:
    ...
```

### Platzbedarf: Feld `zahlen`

Die Basis zeigt je Frist „heute belegt“ und „voraussichtlich“. Das Modul zählt, aber nur, wenn der Haken `setup-overview` mit `PRAXISHERZ_ZAHLEN=1` läuft (einmal am Tag, bei geöffneter Seite höchstens
einmal je Stunde); sonst ist das Feld `null`, und die Basis behält die letzten Zahlen. `auskunft()` entscheidet das selbst: Die Abfrage wird erst dann aufgerufen.

```php
$k->fristen()->auskunft('termine', $bisher, fn() => $pdo->query('SELECT MIN(zeit), SUM(LENGTH(daten)) + 200 * COUNT(*), COUNT(*) FROM termine GROUP BY zeit / 86400', PDO::FETCH_NUM));
```

Die Abfrage liefert je Eintrag `[Zeit, Bytes]` oder zusammengefasst `[früheste Zeit, Bytes, Anzahl]`:
- Zeit = Unix-Zeit, ab der die Frist läuft, dieselbe Spalte wie beim Löschen. Nur, was der Frist wirklich unterliegt (Offenes nicht), und nichts in zwei Fristen zugleich, sonst stimmt die Summe nicht.
- Bytes = Größe der Dateien; bei Zeilen in der Datenbank `LENGTH` der großen Spalten und grob 200 Byte je Zeile. Nicht feststellbar: `null`, nie 0. Dateigrößen mit `filesize`, nichts einlesen.
- Alle Zählungen eines Aufrufs zusammen haben 5 Sekunden, der ganze Haken 20. Zusammenfassen (je Tag) ist deshalb besser als einzelne Zeilen.

Daraus rechnet `PraxisherzFristen::zahlen()`:

```json
{"anzahl": 412, "bytes": 335544320, "je_tag": 11184810, "alter": 29, "weg": {"7": 320, "14": 211, "30": 0}}
```

| Feld | Bedeutung |
|---|---|
| `anzahl` | Einträge, die der Frist unterliegen |
| `bytes` | heute belegt; `null` = unbekannt |
| `je_tag` | Zuwachs in Byte je Tag, Mittel der letzten 30 Tage (bei kürzerer Frist über deren Dauer); `null` = **noch nicht schätzbar** (zu kurzer Bestand oder Größe unbekannt) |
| `alter` | ältester Eintrag in Tagen; `null` = kein Eintrag |
| `weg` | je Wert der Auswahl (`stufen()`, in der Einheit der Frist): so viele Einträge fielen mit diesem Wert sofort weg |

- Ganzes Feld `null` = unbekannt (Fehler, zu langsam, noch nicht gezählt), nie 0. Stimmt ein Wert nicht, verwirft die Basis das ganze Feld.
- Die Seite rechnet: voraussichtlich = `je_tag` × Frist in Tagen (Monat 30,5, Jahr 366, Quartal 91,5); unbegrenzt = heute belegt und `je_tag` × 365 mehr im Jahr. Mit `sicherung` true kommt der Zuwachs in den
  Datensicherungen auf demselben Server dazu.

### Basis

- Werte stehen in der Einstellung `fristen.werte` (`core/php/Fristen.php`). `Fristen::regeln()` liefert dieselbe Klasse `PraxisherzFristen` für die Fristen der Basis (`Fristen::BASIS`, Kennungen `basis.…`).
- `Connections::saveFristen(Fristen::paket())` schickt `{"format": 1, "stand", "werte"}` an den root-Dienst. Er prüft jeden Eintrag (`fristen_pruefen`, höchstens 300, ganze Zahlen 0 bis 36500), legt alles in
  `/etc/praxisherz/verbindungen/fristen.json` ab (eigene Datei, damit eine ältere Basis nichts davon verliert) und verteilt an alle Module. `Connections::status()['fristen']` = `['stand', 'ruht']`, `['fristen_fehler']` = letzter Fehlschlag.
- Nach dem Zurückspielen von allem oder der Basis liegt `/var/lib/praxisherz/core/fristen-ruhen`. Solange sie da ist, ruht alles. Bestätigt ein Admin, löscht die Basis die Datei und ruft danach `saveFristen` auf.
- Die Anfrage an `praxisherz-ueberblick` mit `{"zahlen": true}` statt `{}` bittet um neue Zahlen (höchstens einmal je Stunde).

### Tests ohne root

`tests/fristen_attrappe.php` bzw. `.py` legen eine Verbindungsdatei an (`PRAXISHERZ_FRISTEN_DATEI`, gilt auch für Unterprozesse). **Ohne Attrappe fehlt die Datei, und es wird nichts gelöscht.**

```php
require dirname(__DIR__, 3) . '/tests/fristen_attrappe.php';
fristen_attrappe();                                // nichts eingestellt: bisherige Werte und Vorgaben
fristen_attrappe(['kalender.termine' => 0]);       // unbegrenzt
fristen_attrappe(null);                            // Datei fehlt: 0 Zeilen gelöscht
```

Je Löschweg sechs Fälle: kein Wert, kürzer, länger, unbegrenzt, Datei fehlt oder kaputt (beides 0 Zeilen), alter Modulwert gilt weiter.

## T2med ohne Aufruf aus der Akte (Device Flow, vorbereitet ab Basis 0.22.0-beta.204)

Neben dem Deep Link kennt T2med eine Anmeldung nach OAuth 2.0 Device Flow (Integrationsleitfaden FHIR-API, Abschnitte 1a und 5.1a;
auf fhir.t2med.de/funktionsumfang ab T2med 26.10 geführt). **Erst nutzen, wenn T2med die Erweiterung in der Anlage 2 für Praxisherz
freigegeben hat.**

- Die Praxis trägt unter Einrichtung → T2med (Bereich „Anmeldung ohne Aufruf aus der Akte“) Client-ID und Client-Secret ein und
  bestätigt die Anmeldung einmal in T2med
  (auf der Seite des Anmeldeservers zuerst mit den Benutzerdaten aus T2med anmelden, dann den Gerätecode eingeben). Client-Secret und Refresh-Token bleiben verschlüsselt in der Basis
  (`core/lib/praxisherz/t2med_geraet.py`, Dienst `praxisherz-t2med-geraet.timer`, jede Minute: Anmeldung abfragen, Token rechtzeitig erneuern).
- Die Praxis trägt dort außerdem die LANR des Arztes ein (und die BSNR, wenn er in mehreren Betriebsstätten arbeitet): Daraus
  entstehen Arztrolle und Behandlungsort des Kontexts.
- Ein Modul meldet `[[connections]] id = "t2med_geraet"` (zusätzlich zu `"t2med"`) an. Es bekommt `t2med_geraet` = `{datei, client_id, lanr, bsnr}`;
  die Datei `/etc/praxisherz/verbindungen/zugang/<modul>.json` (root:ph-<modul>, 0640) enthält `token`, `bis`, `base_url` und fehlt, solange
  die Praxis nicht angemeldet ist.
- PHP: `$k->t2medZugang()` liefert `['token', 'bis', 'base_url', 'lanr', 'bsnr']` oder null. Der übliche Weg (Basis ab
  0.22.0-beta.215) ist `$fhir->kontextOhneAkte($zugang, $patient)` (`\PraxisherzFhir`): kennt das Modul die T2med-ID (`pid`), liest es den
  Patienten direkt und verlangt dasselbe Geburtsdatum; sonst sucht es nach Name und Geburtsdatum und nimmt nur genau einen Treffer mit
  derselben Patientennummer (ohne Nummer kein Kontext). Dann Arztrolle (LANR), Behandlungsort (bei mehreren nach BSNR), `POST /Encounter`
  und zur Kontrolle `GET /Patient?identifier=<kontext>`. Liefert `['kontext', 'patient']`; das Token zum Schreiben ist `$zugang['token']`.
  **Ob ein Modul ohne Aufruf schreiben darf, entscheidet allein die Basis** (seit 21.12.2026, keine eigene Einstellung im Modul mehr):
  `$k->ohneAufruf()` ist wahr, wenn die Basis ihm den Zugang gibt; `$k->ohneAufrufBereit()` nur, wenn auch die Anmeldung bei T2med gilt (erst dann
  „Ablage möglich“ ankündigen); `$k->ohneAufrufMarke()` = Marke aus | an | an, Anmeldung fehlt; `$k->ohneAufrufZeile()` ist der fertige Hinweis mit Link auf
  `/verwaltung/t2med?reiter=zugang#zugang-<modul>`. Ab `core_api = "22"`: `$k->akteWege()` (Liste aus `fhir`, `gdt`, was für das Modul wirklich an ist), `$k->akteQuellen()` und `\PraxisherzModul::quelle|quellen()` (Marken „Quelle“, Regeln in `docs/MODUL-GESTALTUNG.md`). Von Hand geht es so: Damit sucht das Modul Patient, Arztrolle und Behandlungsort
  (`PraxisherzT2med::patientSuche|arztSuche|ortSuche`, nur dokumentierte Suchen), legt mit `PraxisherzT2med::kontextRessource()` per
  `POST /Encounter` einen Kontext an und liest die Kontext-ID aus dem `Location`-Kopf (`PraxisherzT2med::kontextAusLocation`). Ab dann
  wie beim Deep Link: Kontext-Identifier in jeder Ressource, höchstens 4 Stunden, bei Patientenwechsel ein neuer Kontext.
- **Zugang je Modul (core_api 17):** Unter Einrichtung → T2med → Zugang je Modul setzt die Praxis je Modul drei **unabhängige** Haken: GDT (keine
  Freigabe nötig), FHIR mit Aufruf aus der Akte und Device Flow ohne Aufruf (nur mit Datum der Freigabe durch T2med für genau dieses Modul).
  Seit Basis 0.22.0-beta.519 ist die T2med-API ab Werk gesperrt (`t2med_api.py`, Freischaltung mit Code des Herausgebers): Bis dahin sind `aufruf` und `ohne` für jedes Modul
  falsch, `t2med` und `t2med_geraet` fehlen. Module brauchen dafür nichts Eigenes, sie arbeiten wie bei „nur GDT“.
  Ohne eigene Wahl gilt seit Basis 0.22.0-beta.518 nur GDT (`T2medZugang::VORGABE` = `ZUGANG_VORGABE`), für die Auswertung gar nichts. Jedes Modul
  mit `t2med` oder `t2med_geraet` bekommt `t2med_zugang` = `{gdt, aufruf, ohne, weg}` und bei GDT den Ergebnisordner `ordner`. `weg` ist nur noch
  abgeleitet (`gdt` = ausschließlich GDT) und für ältere Module da; Module fragen `PraxisherzGdt::haken|an` statt `weg`. Eine alte Einstellung
  `weg = gdt` ohne das Feld `gdt` heißt „nur GDT“. `t2med` fehlt nur, wenn allein GDT an ist; `t2med_geraet` (und die
  Zugangsdatei) gibt es nur mit `ohne = true`. Ohne FHIR lehnt die Basis `/starter/<modul>` für `praxisherz://` ab (403), ohne GDT den Aufruf über die
  GDT-Datei. Ist weder FHIR noch GDT an, bekommt der Agent die Aktionen des
  Moduls nicht. Die Gerätedateien für den GDT-Import in T2med baut die Basis (`T2medZugang::geraetDatei`, je Einstieg ein Gerät, Kürzel `PH<xx>`,
  Auftrag `<PHxx>T2MD.gdt`, Ergebnis `T2MD<PHxx>.gdt` in `C:\Praxisherz\GDT`).
- Ohne Nummer und T2med-ID (Basis ab beta.218) nur mit `pruefen` => callable(array $p): bool (z. B. Name wie auf der Rechnung).
- Genutzt von Sono, Fragebogen, Signatur und Kasse (sobald die Basis den Zugang gibt). Den Behandlungsfall (`EpisodeOfCare`) nicht suchen: er steht nicht auf der Funktionsübersicht; ohne
  Angabe nimmt T2med den jüngsten passenden.

## Nachrichten-Ausgang (SMS und E-Mail)

Angemeldet mit `[[connections]] id = "nachrichten"`. Das Modul kennt weder den SMS- noch den E-Mail-Zugang. Es legt einen Auftrag
in seinem Ausgang ab (`/var/spool/praxisherz/nachrichten/<id>/`); der Dienst `ph-nachrichten` verschickt ihn innerhalb von etwa
20 Sekunden mit den Verbindungen der Basis (SMS über seven.io oder das eigene Gerät mit SIM-Karte, E-Mail über SMTP oder Gmail) und schreibt das Ergebnis zurück.
Fehlschläge werden 30 Minuten lang wiederholt. Je Modul höchstens 60 SMS und 120 E-Mails pro Stunde. Ist die eingestellte Höchstzahl des eigenen
Geräts erreicht, wartet eine SMS bis zu vier Stunden (`wartet`).

```php
$bereit = $k->nachrichtenBereit();                     // ['sms' => bool, 'mail' => bool]
$job = $k->smsSenden('+491701234567', 'Ihr Rezept liegt zur Abholung bereit.');      // höchstens 320 Zeichen
$job = $k->smsSenden($nr, $text, $k->rueckWarten());   // Zeit für „Rückgängig“ (zentral eingestellt), bis kurz vor dem Versand: $k->nachrichtZurueck($job)
$job = $k->smsSenden($nr, $text, $k->rueckWarten(), 900);   // nach 900 Sekunden nicht mehr verschicken (dann „fehler“): für alles, was später nicht mehr stimmt
$job = $k->mailSenden(['empfang@example.org'], 'Neues Fax eingegangen', $text);       // 1–5 Adressen, nur Text
$k->nachricht($job);                                    // ['stand' => 'wartet'|'gesendet'|'fehler'|'unbekannt', 'meldung' => …]
// Ab core_api 10 (Basis 0.22.0-beta.355): eine Datei anhängen, PDF oder ZIP, höchstens PraxisherzModul::ANHANG_MAX (8 MB)
$job = $k->mailSenden('patient@example.org', 'Ihr Dokument', $text, ['name' => 'Befund.zip', 'typ' => 'application/zip', 'daten' => $zip]);
// Ab Basis 0.22.0-beta.109: letzte Benachrichtigung eines Zwecks merken und anzeigen (Datei im eigenen Datenordner)
$k->nachrichtMerken($daten . '/melden-letzte.json', $job);            // oder ('', 'Grund'), wenn schon das Ablegen scheiterte
$k->nachrichtGemerkt($daten . '/melden-letzte.json');                 // wie nachricht() plus 'zeit'; null = noch keine
```

**Rückmeldung ist Pflicht:** Wer automatisch Nachrichten verschickt (z. B. „E-Mail bei Faxeingang“), zeigt in seinen Einstellungen, ob die
letzte rausging, und meldet einen Fehlschlag als roten Hinweis (`stufe: err`) an die Verantwortlichen. Sonst bleibt unbemerkt, wenn etwa
die Google-Anmeldung der Basis abgelaufen ist. Die Basis selbst zeigt einen Fehlschlag zusätzlich rot unter Einrichtung → Verbindungen
und im Einrichtungs-Überblick (`/var/lib/praxisherz/nachrichten/stand.json`). Ein Auftrag, der länger als zwei Minuten liegt, meldet
`wartet` mit dem Hinweis, dass der Versand gerade scheitert.

Texte so knapp wie möglich und **ohne Befunde oder Diagnosen**; SMS und E-Mail sind nicht Ende-zu-Ende verschlüsselt. Dokumente für
Patienten gehen nur **verschlüsselt** als Anhang (ZIP mit AES-256 oder PDF mit Passwort), das Passwort auf einem zweiten Weg (SMS) oder als
Geburtsdatum (so im Modul Dokumente). Im Ausgang liegt der Anhang als `<auftrag>.anhang` neben `<auftrag>.json` (zuerst der Anhang, dann der
Auftrag); der Dienst löscht beide nach dem Versand oder Fehlschlag, verwaiste Anhänge nach einem Tag.
Eigene Dienste des Moduls, die Nachrichten ablegen, tragen `-/var/spool/praxisherz/nachrichten/<id>` in `ReadWritePaths` ein.

### Antworten per SMS (Basis → Telefon, Basis ab 0.22.0-beta.484, Telefon ab 0.1.0-beta.211)

Hat die Praxis ein eigenes Gerät mit SIM-Karte (`core/lib/praxisherz/sms_geraet.py`, Android-Handy oder USB-Stick) und „Als Anliegen ins Telefon“ gewählt, legt der
Dienst `ph-nachrichten` jede empfangene SMS als `/var/spool/praxisherz/nachrichten/telefon/eingang/<JJJJMMTT_HHMMSS>_sms-<12 Hex>.json.enc` ab. Mehrere SMS derselben Nummer
kurz nacheinander werden ein Anliegen. Den Ordner und `telefon-schluessel.pem` legt das Telefon an; ohne beides bleiben die SMS im Gerät.
Verschlüsselt wie die Online-Anfragen (Format 2: RSA-OAEP, AES-256-GCM, AAD `praxisherz-vorgang-v2`). Inhalt:

```json
{"typ": "sms", "received_at": "2026-12-24T09:12:00+01:00", "payload": {"quelle": "sms", "vorname": "", "nachname": "", "geburtsdatum": "",
 "telefon": "+491701234567", "anliegen": "Danke, brauche ich die Karte?", "bezug": "<Auftrag der letzten SMS dieses Moduls an die Nummer oder leer>",
 "_kienzlefon": {"erstellt_am": "2026-12-24T09:12:00+01:00"}}}
```

SMS vom Mobilfunkanbieter oder von Absendern mit Namen oder Kurzwahl werden nie ein Anliegen. Nummer und Text stehen in keinem Protokoll.

## Texte und Signatur (Verbindung `texte`, ab `core_api = "18"`)

Fertige Texte für SMS, E-Mail und Fax sowie die E-Mail-Signatur der Praxis stehen **einmal** in der Basis (Praxis → Texte und Signatur, Recht `core:texte`,
Klasse `core/php/Texte.php`). Module lesen nur; eigene Textlisten, eigene Signaturen und eigene Formulare dafür gibt es nicht.

```php
$k->texte('sms');                       // Texte zum Anklicken für diesen Weg (sms|mail|fax), die im eigenen Modul erscheinen sollen, in der Reihenfolge der Praxis
$k->texte('sms', 'karte');              // … für die Patientenkarte
$k->textEinsetzen($t['text'], ['anrede' => PraxisherzModul::anrede($patient)]);   // Platzhalter; praxis, praxis_telefon und datum setzt die Hilfe selbst ein
$k->textEinsetzen($t['text'], $werte, 'sms');                             // … in SMS und E-Mail (sms|mail): Anrede und Namen nur, wenn die Praxis es erlaubt
$k->darfNennen('termin');               // Was Nachrichten nennen dürfen: name | termin (Terminart, Grund des Termins) | erinnerung (Organ)
$k->neutralerText();                    // der eine Text für nicht hinterlegte Nummern und Adressen („Bitte rufen Sie uns an“)
$k->festerText('rechnung_mail', ['anhang' => '…', 'passwort' => '…']);     // fester Begleittext: ['betreff' => …, 'text' => …]
$k->signatur();                         // unter jede E-Mail an Patienten, auch aus Hintergrunddiensten
$k->darfTexte() ? PraxisherzModul::texteAdresse($t['id']) : '';            // Adresse zum Ändern (Text-ID, 'neu' mit Weg, 'signatur' oder Kennung eines festen Textes)
```

- Ein Text: `id`, `titel`, `text`, `art` (`alle|rezept|ueberweisung|termin|rueckruf|sonstiges|email`), `wege` (Liste aus `sms|mail|fax`), `orte` (Liste aus `telefon|dokumente|karte`).
- Feste Begleittexte (`Texte::FEST`): `rechnung_mail` (Kasse), `dokument_mail` (Dokumente), `fragebogen_sms`, `fragebogen_mail`, `kurzbogen_sms` (Fragebogen), `befund_unauffaellig|termin|anrufen|bereit` und `merkblatt_mail|merkblatt_sms` (Dokumente; `pflicht` darf leer sein, `hinweis` = Satz über dem Textfeld). Pflicht-Platzhalter wie `{{link}}`
  oder `{{passwort}}` lassen sich nicht wegspeichern.
  Bei SMS prüft das Speichern die Länge mit den längsten eingesetzten Werten (`laengen`), `einmal` erlaubt einen Platzhalter nur einmal; passt der fertige Text trotzdem nicht, nimmt `festerText()` die Vorgabe,
  nie einen abgeschnittenen Link. Jeder Platzhalter braucht Beschriftung und Beispiel in `Texte::BEISPIELE` (Knopf und Vorschau). **Neuer Begleittext an Patienten ⇒ dort eintragen**; neuer Ort zum Anklicken ⇒ `Texte::ORTE`.
- **Anrede immer über `PraxisherzModul::anrede($patient, $sicher)`** (`vorname`, `nachname`, `geburtsdatum`, `geschlecht` = `male|female|other`, `nummer`): „Guten Tag Frau/Herr Nachname“, sonst neutral
  „Guten Tag Vorname Nachname“. Das Geschlecht kommt nur aus dem Aufruf von T2med oder dem sicher zugeordneten Eintrag im Verzeichnis, nie aus Vornamen; Minderjährige und Unsicheres (`$sicher = false`) bleiben
  neutral. Bei E-Mails prüft `PraxisherzModul::selbst($absender, $patient)`, ob der Patient selbst geschrieben hat. Feste Begleittexte (Link, Passwort) und Betreffzeilen nennen keinen Namen.
- **Was Nachrichten nennen dürfen** (`Texte::NENNEN`, Vorgabe überall aus; einschalten kann nur ein Admin mit angekreuzter Bestätigung, gespeichert werden Name und Zeit): Das Paket enthält dafür
  `nennen` = Liste der eingeschalteten Kennungen (`name`, `termin`, `erinnerung`). Fehlt das Feld (ältere Basis oder ein Auftrag von vor dem Update), gilt nichts davon; ältere Module übergehen es, bei ihnen
  bleibt alles wie bisher. Die Regel für Namen steckt nur in `Texte::werte()`: **jede SMS oder E-Mail mit eingesetzten Angaben ruft `textEinsetzen(…, 'sms')` bzw. `'mail'`**, dann wird `{{anrede}}` zu „Guten Tag“, und
  `{{vorname}}`, `{{nachname}}` und `{{patient}}` fallen weg. `termin` fragt der Kalender mit `darfNennen('termin')`, bevor die Terminart in eine SMS oder auf die Seite hinter dem Link kommt; den Anlass nennt er nie.
  `erinnerung` wertet der Recall der Basis aus. Rechnungen und Dokumente per E-Mail, Link- und Passwort-SMS und die Ansagen am Telefon nennen nie einen Namen, auch nicht mit dem Schalter.
- **Alle Schalter gelten nur für hinterlegte Nummern und Adressen** (`PraxisherzPatienten::seine`, Abschnitt „Patientenverzeichnis“); an alle anderen geht `neutralerText()`, gleich ob der Patient bekannt ist.
  Einzige Ausnahme ist die SMS zu einem Termin, den das Team eben mit dieser Person vereinbart hat (Kalender): nur Praxis, Tag und Uhrzeit, ohne Name, Terminart und Hinweissatz.
- Ohne Verbindung (noch nicht verteilt) gelten die mitgelieferten Texte, die Aufrufe funktionieren also immer.
- Im Modul bleiben Texte, die fachlich dorthin gehören: Bewerbungen, Homepage, Kurzantworten der Ärzte, Einwilligung und Lehrpraxis im Fragebogen, Codes und Passwörter per SMS, KIM an Kolleginnen und Kollegen.
- Texte enthalten nie Patientendaten; eingesetzt wird erst im Modul, und eingesetzte Werte werden nicht noch einmal als Platzhalter gelesen.

## Beiträge im Google-Unternehmensprofil (seit Basis 0.22.0-beta.241)

Module mit `[[connections]] id = "google_beitraege"` bekommen in ihrer Verbindungsdatei `google_beitraege` = `{ordner, stand, verbunden, titel}`.
Das Modul schreibt die **vollständige** Liste der Beiträge, die gerade im Profil stehen sollen, nach `<ordner>/auftrag.json`
(erst als Datei mit anderem Namen schreiben, dann umbenennen):

```json
{"format": 1, "beitraege": [{"schluessel": "m12", "text": "Grippeimpfstoff ist lieferbar. …", "url": "https://www.praxis-beispiel.example.org"}]}
```

- `schluessel`: `[a-z0-9_-]{1,40}`, je Beitrag fest (gleicher Schlüssel = derselbe Beitrag bei Google, Änderung = PATCH).
- `text`: 1–1500 Zeichen, keine Steuerzeichen außer Zeilenumbruch; `url`: leer oder `https://…` (Knopf „Mehr erfahren“).
- Höchstens 20 Beiträge. Eine leere Liste löscht alle Beiträge des Moduls bei Google.

Der root-Dienst `praxisherz-google-beitraege` (Zeitgeber jede Minute, dazu alle 30 Minuten zum Auffrischen) liest den Auftrag (nur gewöhnliche Datei des Modul-Benutzers),
entfernt ihn, gleicht mit Google ab (`mybusiness.googleapis.com/v4/…/localPosts`, Art `STANDARD`) und schreibt den Stand nach `stand`
(root:ph-<id>, 0640): `{zeit, ok, meldung, titel, beitraege: {<schluessel>: {status: sichtbar|pruefung|abgelehnt|fehler, seit, meldung}}}` – ohne Texte.
Zugang und Standort bleiben in der Basis (Einrichtung → Verbindungen → Google-Unternehmensprofil).

## Netzwerkspeicher

Das Modul kennt die Zugangsdaten zum NAS nicht. Es legt einen Auftrag ab; der Dienst `ph-ablage` überträgt ihn per SMB oder
SFTP, liest die Datei zur Kontrolle zurück und löscht den Auftrag erst danach. Ist das Ziel nicht erreichbar, bleibt
der Auftrag liegen und wird ohne Frist weiter versucht (zuerst alle 5, später alle 15 bzw. 60 Minuten). Nur ungültige Aufträge (unbekanntes
Ziel, unzulässiger Name, fehlende Datei) kommen nach zwei Tagen in `fehlgeschlagen/`. Beides zeigt die Basis unter Einrichtung → Verbindungen →
Netzwerkspeicher und im Einrichtungs-Überblick.

```php
$k->ablegen('steuerbuero', $pdf, '2026-03-15_RE-42_42,50EUR.pdf', 'Rechnungen/{jahr}/{monat}', $rechnungsdatum);
```

Dateinamen: Buchstaben, Ziffern, `_ . , -` und Leerzeichen, mit Endung, **ohne Patientendaten**.
Der Unterordner liegt unter dem Basisordner des Ziels; `{jahr}`/`{monat}` kommen aus dem Datum.

## Eigene Geheimnisse

Zugänge, die nur das Modul nutzt (z. B. Letterxpress, SumUp, Google), verschlüsselt das Modul selbst mit seinem eigenen
Schlüssel (`/etc/praxisherz/schluessel/<id>.key`, root:ph-<id>, 0640). Die Basis und andere Module können sie nicht lesen.

```php
$gespeichert = $k->verschluesseln($apiKey, 'letterxpress');
$apiKey = $k->entschluesseln($gespeichert, 'letterxpress');
```

## Drucken

Drucker richtet nur die Basis ein (Einrichtung → Drucker, root-Dienst `praxisherz-drucker`); kein Modul ist Mitglied der
Gruppe `lpadmin`. Die eingerichteten Warteschlangen stehen in `/var/lib/praxisherz/drucker/status.json` (für alle lesbar).

```php
$k = new PraxisherzModul('kasse');
$liste = $k->drucker();                                   // [['name' => 'Praxisdrucker', 'description' => …, 'state' => 'bereit'], …]
$auftrag = $k->drucken('Praxisdrucker', $pdf, 'Rechnung RE-42', ['media=A4', 'sides=two-sided-long-edge']);
$k->drucken('TM-m30III', $escpos, 'Bon', ['raw']);
```

Etiketten (Zebra, ZPL) in der unter Einrichtung → Drucker eingestellten Größe (z. B. 50 × 25 mm, 203 oder 300 dpi):

```php
$k->etikett();   // ['breite' => 50, 'hoehe' => 25, 'dpi' => 203, 'name' => '50x25']
$k->etikettenDrucken([['titel' => 'Handschuhe M', 'zeilen' => ['Lieferant'], 'qr' => 'https://…']], 'Etiketten');
```

Ohne zugeordneten Etikettendrucker wirft `etikettenDrucken()` eine `RuntimeException` mit Hinweis auf Einrichtung → Drucker. Größe und Auflösung gehören zum Drucker; `etikett()` liefert die des Druckers dieser Anfrage.

`drucken()` ruft `lp` als Modul-Benutzer auf und liefert die Auftragsnummer; der Titel darf keine Patientendaten enthalten.
Virtuelle Drucker des Moduls (`[[printers]]` in `module.toml`) legt die Basis beim Installieren bzw. Aktualisieren an
und entfernt sie mit dem Modul:

- **Empfohlen, `command`:** IPP-Everywhere-Drucker (`ippeveprinter`) als Dienst `praxisherz-drucker-<id>-<name>.service`, läuft als
  `ph-<id>` nur auf localhost. Jeder Auftrag landet als Datei unter `/var/lib/praxisherz/<id>/druckauftraege/`, das Programm
  bekommt ihren Pfad als erstes Argument und läuft als Modul-Benutzer. Arbeitsplätze sehen eine normale Warteschlange.
- Ältere Art, `ppd` (+ `backend`): Backend 0755 und PPD 0644 aus dem Programmordner, Adresse `praxisherz-<id>-<name>:/<name>`;
  ohne `backend` verwirft das Backend `praxisherz-leer` der Basis die Ausgabe der Filter.


### Lauschordner auf dem Netzwerkspeicher

Mit der Verbindung „ablage“ kann ein Modul auch Dateien vom NAS holen: `$k->lauschen($ziel, 'Ordner', ['pdf'])` schaltet einen Lauschordner
ein (leeres Ziel schaltet aus). `ph-ablage` holt neue Dateien mit den genannten Endungen (höchstens 20 je Durchlauf) nach
`$k->lauschenEingang()`, prüft sie durch zweites Lesen und löscht sie erst danach auf dem NAS. Das Modul liest und löscht die Dateien dort
selbst. Dateien mit gleichem Namen werden nicht überschrieben (Vorsatz `1-`, `2-` …).

### Lesezugriff: einzelne Dateien zurückholen (seit Basis 0.22.0-beta.187)

Ein Modul kann eine Datei, die es im Netzwerkspeicher abgelegt hat, wieder holen lassen – zum Beispiel ausgelagerte Bilder. Auf dem
Netzwerkspeicher wird dabei nichts gelöscht oder geändert.

```php
if ($k->holenMoeglich()) $kennung = $k->holen('nas', 'Sono/4711/2026-01-02_Abdomen_S1', 'Bild-001.jpg');
// später (meist nach wenigen Sekunden):
$e = $k->geholt($kennung);            // null = noch unterwegs
if ($e && $e['ok']) { $daten = file_get_contents($e['pfad']); }   // sonst $e['meldung']
$k->geholtLoeschen($kennung);
```

- Ordner relativ zum Ziel wie beim Ablegen, aber ohne `{jahr}`/`{monat}`; Dateiname nach denselben Regeln wie beim Ablegen.
- Die Basis versucht jede Anfrage genau einmal (kein Wiederholen), prüft die Datei durch zweites Lesen und begrenzt sie auf 200 MB.
  Nicht abgeholte Dateien löscht sie nach einer Stunde. Der Inhalt ist ungeprüft – das Modul prüft selbst, ob es die erwartete Art Datei ist.
- `holenMoeglich()` ist falsch, solange die Verbindung „ablage“ fehlt oder die Basis die Ordner noch nicht angelegt hat; Module, die auch mit
  einer älteren Basis laufen sollen, fragen vorher `method_exists($k, 'holenMoeglich')`.

### Ordnerliste (seit Basis 0.22.0-beta.235)

Nur die Dateinamen eines Ordners abfragen, z. B. um zu sehen, ob ein anderes Programm abgelegte Dateien schon abgeholt hat:

```php
if (method_exists($k, 'auflisten') && $k->holenMoeglich()) $kennung = $k->auflisten('nas', 'Fax-Eingang/2026/03');
$e = $k->aufgelistet($kennung);       // null = noch unterwegs; ['ok' => true, 'namen' => [...], 'vollstaendig' => bool] oder ['ok' => false, 'meldung' => …]
$k->geholtLoeschen($kennung);
```

- Fehlt der Ordner oder scheitert die Verbindung, ist `ok` falsch – nie eine leere Liste. Höchstens 5000 Namen (`vollstaendig`).
- Eine ältere Basis beantwortet die Anfrage mit `ok` = falsch.

## Seiten im Rahmen von Praxisherz

Ein PHP-Modul kann eine Seite in den Rahmen von Praxisherz setzen (Seitenleiste, Kopf, Praxisname): Inhalt mit `ob_start()` sammeln und
`echo $k->rahmen('Titel', $inhalt, ['roh' => true, 'kopf' => '<link …><script …>', 'body' => ' data-x="…"']);` ausgeben.
`roh` lässt den Inhalt unverändert (sonst setzt die Basis Überschrift und Karten), `kopf` hängt Stylesheets und Skripte des Moduls an
(Inhalt der Seite bekommt `<main class="modul">`). Das Menü kommt mit der ohnehin laufenden Anmelde-Prüfung (Kopfzeile `X-Praxisherz-Menue`),
es entsteht also keine zusätzliche Anfrage. Die Sitzungs-Marke der Basis erhält das Modul nicht: Abmelden führt deshalb über „Mein Konto“.
Schlanke Seiten (z. B. die in die Kasse-Startseite eingebettete Kassenansicht) bleiben ohne Rahmen.

## Hinweise: Morgenübersicht der Startseite, Zähler in der Seitenleiste, Zahl im Tab-Titel

Mit `[web] hinweise = true` (core_api 2, Basis ab 0.22.0-beta.70) zeigt die Startseite der Basis, was in dem Modul für die angemeldete Person
ansteht. Die Basis liest dafür keine Daten des Moduls: Die Startseite ruft im Browser `GET <path>/hinweise` auf (mit der Sitzung des
Benutzers, also über dieselbe Anmelde-Prüfung wie jede Modulseite) und zeichnet die Antworten als Zeilen.

```json
{"hinweise": [{"titel": "2 Dokumente zu lesen", "text": "Zur Kenntnisnahme vorgelegt", "marke": "1 überfällig", "stufe": "err", "zahl": 2, "link": "/qm/#mappe"}]}
```

- `titel` (Pflicht, bis 80 Zeichen), `text` (bis 160), `marke` (kurzes Etikett rechts, bis 30), `stufe` = `ok`, `warn`, `err` oder leer,
  `link` = Adresse **im eigenen Modul** (sonst führt die Zeile zur Startseite des Moduls). Höchstens 12 Zeilen je Modul, weitere entfallen.
- `zahl` (ganze Zahl, ab Basis 0.22.0-beta.73): wie viele Dinge offen sind. Die Zahlen aller Hinweise mit `warn` oder `err` ergeben den Zähler neben dem
  Modul in der Seitenleiste (rot, sobald ein Hinweis `err` ist) und die Zahl im Titel des Browser-Tabs. Ohne `zahl` oder mit 0 erscheint der Hinweis
  nur auf der Startseite.
- Die Abfrage läuft auf jeder Seite (Basis und Module im Rahmen), höchstens alle 45 Sekunden je Tab, im Modul selbst und auf der Startseite immer
  frisch, dazu jede Minute, solange der Tab sichtbar ist.
- Die Abfrage trägt die Kopfzeile `X-Praxisherz-Hintergrund: 1`; die Basis verlängert die Sitzung dafür nicht (ab 0.22.0-beta.74). Eigene Abfragen eines
  Moduls, die ohne Zutun der Person laufen, sollten dieselbe Kopfzeile setzen, damit die Abmeldung bei Untätigkeit wirkt.
- Nur melden, was die Person selbst betrifft und sehen darf; Rechte im Modul prüfen. **Keine Patientendaten**, möglichst nur Zahlen.
- **Einordnung auf der Startseite:** `err` steht unter „Jetzt wichtig“, `warn` und leer unter „Zu tun“; `ok` mit `zahl` 0 (alles erledigt) erscheint nicht.
  Den Titel deshalb so schreiben, dass er allein verständlich ist („2 Rückrufe“, nicht „Telefon“) – der Modulname steht nicht dabei.
  Die Startseite ist am Empfang einsehbar.
- Leere Liste = nichts steht an. Antwortet ein Modul nicht (Zeitgrenze zehn Sekunden), bleibt der Rest sichtbar und die Seite nennt das Modul.
  Kein Ausfall ist fehlender Zugang: 403 bleibt still, bei abgelaufener Lizenz steht „… ist wegen der Lizenz gesperrt“, nach dem Ende der Sitzung „Sie sind abgemeldet“.
  „Alles erledigt“ steht erst da, wenn alle geantwortet haben. Texte werden nie als HTML eingesetzt.
- `ton` (freiwillig, `true`, Basis ab 0.22.0-beta.78): Der Hinweis zählt etwas, das neu **ankommt** (neues Fax, neues Anliegen, neue Rechnung). Steigt `zahl` solcher Hinweise, spielt die Basis einen kurzen Ton – je Konto abschaltbar unter Mein Konto → Hinweise. Nicht für Fälligkeiten oder Störungen setzen.
- Nur `GET`, ohne Nebenwirkungen, schnell (die Startseite wartet nicht darauf). Umgesetzt in allen zwölf Modulen außer Beispiel: Kalender (`Hinweise::liste`), QM (`Dokumente::hinweise`), Aufgaben (`Ansicht::hinweise`), Kasse (`App::hinweise`), Fax (`Fax::hinweise`), Telefon (`Vorgaenge::hinweise`), Signatur (`Seite::hinweise`), Fragebogen (`Einladungen::hinweise`), Homepage (`Homepage::hinweise`, `Anfragen::hinweise`), Personal (`Ansicht::hinweise`), Sono (`Studien::hinweise`) und Terminzettel (`Seite::hinweise`).

### Morgenübersicht: Felder `uebernehmen`, `arbeitsplatz`, `laeuft`

Neben `hinweise` darf jedes Modul diese freiwilligen Felder liefern (ältere Basis: wirkungslos; `core_api` unverändert):

```json
{"hinweise": [], "uebernehmen": [{"login": "anna", "text": "3 Aufgaben", "zahl": 3, "link": "/tasks/#uebernehmen-anna"}],
 "arbeitsplatz": {"platz": "Empfang", "text": "laut Wochenplan"}, "laeuft": "Telefon"}
```

- `uebernehmen`: offene Arbeit von Personen, die heute fehlen, soweit die angemeldete Person sie übernehmen **darf**; je Person und Modul ein Eintrag.
  Wer heute den ganzen Tag fehlt, steht in der Personenliste der Basis (`$k->personen()`, Feld `fehlt`; braucht `[web] personen`), nie mit Grund.
  `text` = Zahl und Sache („2 Anliegen“, bis 60 Zeichen), `link` = Seite im eigenen Modul, auf der sich die Arbeit übernehmen lässt (bei mehreren Abwesenden je Person ein eigenes Sprungziel). Der Link selbst
  ändert nichts. Die Basis fasst alle Module je Person zusammen („Anna fehlt – 3 Aufgaben und 2 Anliegen übernehmen“) und beachtet nur Personen, die nach
  ihrem eigenen Stand fehlen. Bisher: Aufgaben (`Uebernahme::melden`), Telefon (`Vorgaenge::uebernehmenMelden`, angefangene Anliegen, nur bei `?team=1`)
  und Dokumente (`Uebernahme::melden`, nur bei `?team=1`: Aufgaben zu Dokumenten; ärztliche Vorlagen nur für die Vertretung). Keine Titel, keine Patientennamen.
- `arbeitsplatz`: eigener Arbeitsplatz heute. Gilt nur, wenn der Dienstplan (Modul Personal, `kalender.json`) nichts sagt. Bisher: Aufgaben.
- `laeuft`: ein Wort für die Zeile „Telefon, Sicherung und Server laufen“, nur solange der Dienst des Moduls wirklich läuft. Nur bei `?team=1` prüfen
  (das fragt die Startseite), nicht auf jeder Seite. Bisher: Telefon.

Ein Hinweis mit `"vorrang": true` (nur zusammen mit `err`) steht unter „Jetzt wichtig“ vor allen anderen Zeilen, auch vor den Störungen der Basis. Nur für das, was einen Patienten gefährden kann (Fragebogen: Warnzeichen; Telefon: Anrufe kommen nicht an).

### Aufträge und Nachrichten im Team: Feld `auftraege`

Bisher nur im Modul Aufgaben (`Auftraege::melden`). Die Startseite zeichnet daraus Zeilen mit eigenem Knopf und die Eingabe „Auftrag oder Nachricht“:

```json
{"hinweise": [{"titel": "1 Auftrag oder Nachricht für Sie", "stufe": "warn", "zahl": 1, "link": "/tasks/#auftraege", "auftraege": true}],
 "auftraege": {"ziel": "/tasks/auftrag", "marke": "<64 Hex-Zeichen>", "link": "/tasks/#auftraege", "sekunden": 10,
  "personen": [{"wert": "p:ben", "name": "Ben Beispiel (fehlt heute)"}], "fristen": [{"wert": "", "name": "ohne Datum"}, {"wert": "2026-12-28", "name": "heute"}],
  "fuer": [{"id": 1, "art": "auftrag", "text": "Toner bestellen", "klein": "bis heute · von Anna Muster", "stufe": "warn"}],
  "von": [{"id": 2, "art": "nachricht", "text": "Teamsitzung um 13 Uhr", "klein": "an alle · noch nicht gelesen von: Ben Beispiel", "offen": true}]}}
```

- `fuer` steht einzeln in der Morgenübersicht (`err` = überfällig unter „Jetzt wichtig“); der Hinweis mit `auftraege: true` ist nur für den Zähler am Menü und entfällt dort.
- Knöpfe schicken `POST <ziel>` mit `X-Praxisherz-Auftrag: <marke>` und `{"art": "neu", "text", "an": "alle|team|p:<login>", "bis"}` bzw. `{"art": "erledigt|zurueck", "id"}`; Antwort
  `{"ok": true, "text": …, "auftraege": <neuer Stand>}` oder `{"error": …}`. `sekunden` = Zeit für „Rückgängig“ (Praxis → Texte und Signatur, 0 = ohne).
- Der Wortlaut steht auf der Startseite: Das Modul weist an der Eingabe darauf hin, dass keine Patientennamen hineingehören.

### Team-Ecke auf der Startseite: Feld `teamecke`

Bisher nur im Modul QM (`Teamecke::start`), fehlt bei ausgeschalteter Team-Ecke. Die Startseite zeigt es in der Spalte „Team“ zum Mitmachen:

```json
{"hinweise": [{"titel": "Eine Danke-Karte für Sie", "zahl": 1, "link": "/qm/teamecke#danke", "teamecke": true}],
 "teamecke": {"ziel": "/qm/teamecke/start", "marke": "<64 Hex-Zeichen>", "link": "/qm/teamecke",
  "fragen": [{"id": 3, "art": "woche", "titel": "Frage der Woche", "frage": "Tee oder Kaffee?", "meine": "", "zahl": 2, "link": "/qm/teamecke#woche"}],
  "karten": [{"id": 7, "von": "Ben Beispiel", "text": "für die Hilfe am Empfang"}], "an": [{"wert": "ben", "name": "Ben Beispiel"}, {"wert": "g:alle", "name": "das ganze Team"}]}}
```

- `karten` enthält nur Karten an die angemeldete Person, auf die sie noch nicht geantwortet hat. Bei Schätz- und Quizfragen (`art` = `schaetz`, `quiz`) stehen nie Tipps, Lösung oder eine Zahl darin.
- Die Hinweise nennen weiter weder Namen noch Text; der Hinweis mit `teamecke: true` zählt nur am Menü. Die Basis legt Inhalte von `teamecke` nicht in die Sitzungsablage.
- Knöpfe schicken `POST <ziel>` mit `X-Praxisherz-Team: <marke>` und `{"art": "antwort", "id", "text"}`, `{"art": "freut", "id"}` oder `{"art": "danke", "an", "text"}`;
  Antwort `{"ok": true, "text": …, "teamecke": <neuer Stand>}` oder `{"error": …}`.

### Beim Abmelden melden: Feld `abmelden` (ab Basis 0.22.0-beta.267)

Ein Modul, das beim Abmelden der Person etwas zurücknehmen muss (Telefon: eigenes Telefon von der Warteschlange abmelden), darf neben `hinweise`
das Feld `abmelden` liefern:

```json
{"hinweise": [], "abmelden": {"ziel": "/telefon/warteschlange-ab", "marke": "<64 Hex-Zeichen>"}}
```

- `ziel` muss im Pfad des meldenden Moduls liegen, `marke` ist ein nur in dieser Sitzung gültiger Wert (z. B. HMAC über die CSRF-Marke).
- Die Basis merkt beides je Browser-Tab und ruft `ziel` einmal mit `POST` und dem Kopf `X-Praxisherz-Abmelden: <marke>` auf, bevor sie abmeldet
  („Abmelden“, „Benutzer wechseln“, „Gehen stempeln und abmelden“). Sie wartet höchstens zwei Sekunden und meldet danach in jedem Fall ab.
- Das Modul prüft Marke und Recht selbst und darf nichts voraussetzen: Wird der Browser einfach geschlossen, kommt kein Aufruf.

### Stand der Zeiterfassung: Feld `stempel` (ab Basis 0.22.0-beta.128)

Ein Modul, in dem die angemeldete Person ihre Arbeitszeit stempelt (Personal), darf neben `hinweise` das Feld `stempel` liefern:

```json
{"hinweise": [], "stempel": {"stand": "aus", "seit": "", "fragen_an": true, "fragen_ab": true, "ziel": "/personal/stempeln", "marke": "<64 Hex-Zeichen>"}}
```

- `stand`: `aus` | `an` | `pause`; `seit`: Uhrzeit `HH:MM` oder leer. `fragen_an`/`fragen_ab`: ob die Basis nachfragen soll (Einstellung des Moduls).
- Bei `stand = aus` und `fragen_an` zeigt die Basis außerhalb des Moduls einmal am Tag je Browser die Leiste „Arbeitsbeginn jetzt stempeln?“. Bei `an`/`pause` und `fragen_ab`
  fragt sie beim Abmelden unter „Mein Konto“ (`form.profil-abmelden`) „Arbeitsende jetzt stempeln?“. „Benutzer wechseln“ fragt nicht (am gemeinsamen PC wechselt man den ganzen Tag).
- Auf Knopfdruck schickt die Basis `POST <ziel>` mit `{"art": "kommt"}` bzw. `{"art": "geht"}` und der Kopfzeile `X-Praxisherz-Stempel: <marke>`; Antwort `{"ok": true, "stand": …, "text": …}`.
  `ziel` muss im meldenden Modul liegen. Die Marke leitet das Modul aus der CSRF-Marke der Sitzung ab (HMAC), sie gilt nur für diesen einen Zweck; das Modul prüft zusätzlich `Sec-Fetch-Site`.
- Das Modul stempelt nur für die angemeldete Person und nur Kommen und Gehen.
- `meldung` (freiwillig, ab Basis 0.22.0-beta.199, höchstens 120 Zeichen): Das Modul hat bei dieser Anfrage von selbst gestempelt (Anmeldung mit der
  Mitarbeiterkarte); die Basis zeigt den Satz einmal als Meldung.

- `luecke` (freiwillig): `{"schluessel": "geht:12:2026-12-21:<Prüfwert>", "text": "Gestern nicht ausgestempelt, Dienstende war 17:00.", "ja": "17:00 stimmt", "link": "/personal/#luecken"}`. Die Basis fragt außerhalb
  des Moduls einmal am Tag je Lücke. „ja“ schickt `{"art": "luecke", "schluessel": …}` an `ziel`; das Modul trägt nur genau den angezeigten Vorschlag ein und rechnet ihn dabei neu. Ohne sicheren
  Vorschlag fehlt `ja`, dann führt die Leiste nur zu `link`.

### Kacheln für „Team heute“ (ab Basis 0.22.0-beta.75)

Auf der Startseite fragt die Basis mit `?team=1`. Ein Modul darf dann zusätzlich das Feld `team` liefern – nur an Personen, die den Überblick
über das Team haben sollen (eigene Rechteprüfung im Modul), sonst lässt es das Feld weg:

```json
{"hinweise": [], "team": [{"titel": "Aufgaben heute", "wert": "7 von 16", "text": "Labor hängt: 2 von 6", "stufe": "warn", "link": "/tasks/team",
  "zeilen": [{"titel": "Labor", "text": "Carla Muster", "marke": "2 von 6", "stufe": "warn", "anteil": [2, 6]},
             {"titel": "Hygieneplan, Version 4", "text": "Frist 30.11.", "marke": "2 von 5 offen", "stufe": "warn", "personen": ["Emil Muster"], "link": "/qm/dokument/4"}]}]}
```

- Je Modul höchstens 4 Kacheln mit `titel` (bis 40 Zeichen), `wert`, `text`, `stufe`, `link` und bis zu 20 `zeilen`.
- Eine Zeile zeigt entweder einen Balken (`anteil` = erledigt, gesamt) oder Namen (`personen`, höchstens 12); `link` der Zeile ist freiwillig.
- Nur Namen von Mitarbeitenden, **keine Patientendaten**. Die Basis legt diese Daten nicht im Browser ab.
- Umgesetzt in Tasks (`Ansicht::teamKacheln`) und QM (`Dokumente::teamKacheln`).

## Patientenkarte: Anrufen, SMS, Einwilligungen und „Offen für diesen Patienten“ (ab `core_api = "18"`)

Jede Patientenkarte (`PraxisherzModul::patientKarte`, `Praxisherz.patientKarte`, `Praxisherz.patientWahl`; eigene Karten über
`Praxisherz.karteWer(karte, {nummer, vorname, nachname, geburtsdatum}, {von: '<modul-id>', marke: csrf})`, `null` = kein Patient) ergänzt `core.js` selbst.
Das Modul gibt der Karte nur mit:

| Angabe | Bedeutung |
|---|---|
| `nummer`, `geburtsdatum` | Patientennummer bzw. Name **und** Geburtsdatum; ohne beides bleibt die Karte, wie sie ist |
| `vorgang` | Kennung des gerade geöffneten Vorgangs; das eigene Modul nennt ihn nicht noch einmal |
| `ohne` | Teile, die die Seite schon hat: `anrufen`, `sms`, `offen`, `einwilligung`, `merkblatt`, `aendern` (Stift; nur auf dem Eintrag im Verzeichnis selbst) |
| `sicher` = `false` | Patient nur vermutet (z. B. Vorschlag der KI): nichts ergänzen |
| `wohnt` | Der Vorgang kommt aus einem Pflegeheim des Verzeichnisses: `{heim (rid), bereich (bid oder 0), text}`. Steht beim Patienten noch kein Heim, fragt die Karte „Wohnt in …?“ mit „Übernehmen“ (Schritt `heim` der Basis); nie von selbst, nie über ein eingetragenes Heim |

**Ablauf:** Der Browser fragt zuerst die Basis (`POST /patienten/karte`: Module der Person mit `[web] patient = true` samt CSRF-Marke, dazu Einwilligungen aus dem
Verzeichnis, nur mit dem Recht darauf), dann jedes Modul einmal: `POST <pfad>/patient-karte` mit Kopf `X-Praxisherz-Csrf` und
`{"patient": {"nummer", "vorname", "nachname", "geburtsdatum"}, "vorgang": "…"}`. **Der Patient steht nie in einer Adresse**; Antworten bleiben nur im Speicher der Seite.
Fehlt ein Modul oder antwortet es nicht, fehlt nur seine Zeile.

**Stift „Patientendaten ändern“:** Die Basis nennt in `verzeichnis.link` den Eintrag (nur mit dem Recht „Patienten“); die Karte zeigt daraus den Stift in jedem Modul. Steht der Patient noch nicht dort und
reichen die Angaben, antwortet sie mit `aufnehmen: true`; der Stift schickt dann `aktion` `anlegen` und öffnet den neuen Eintrag. Module tun dafür nichts und bauen keinen eigenen Stift.

**Antwort im Modul** (Route `/patient-karte` im Router, `module.toml`: `core_api = "18"` und `[web] patient = true`):

```php
PraxisherzKarte::beantworten($k, static fn(array $patient, string $vorgang): array => Karte::zeilen($rechte, $patient, $vorgang), mehrzahl: 'Anliegen');
```

- `beantworten` prüft POST, CSRF und die Angaben (weder Nummer noch Name mit Geburtsdatum ⇒ 422) und ergänzt sie bei einem sicheren Treffer aus dem Verzeichnis.
  Gibt es im Verzeichnis zwei Patienten mit gleichem Namen und Geburtsdatum, antwortet es ohne Patientennummer mit 422; mit Nummer trägt `$patient` `nur_nummer = true`,
  und `passt()` nimmt nur Vorgänge mit derselben Nummer (Module mit eigener Abfrage müssen `nur_nummer` selbst beachten, siehe Signatur `Karte::wo`).
- Zeilen mit `PraxisherzKarte::zeile($text, $link, $symbol, '' | 'warn' | 'err', $kurz)`, höchstens `MAX` = 6, Wichtigstes zuerst: ohne Namen, Link in das eigene Modul genau an die Stelle, nur mit
  Kennungen des Vorgangs. `$kurz` steht in der Karte (zwei, drei Wörter wie „Rezept 08:12“, Zeit über `wannKurz()`), `$text` im Titel und in der Liste. Stufe: '' = normal offen (ruhig),
  `warn` = heute fällig, `err` = dringend oder fehlgeschlagen.
- Je Modul **ein** kleines Feld: bei einem Vorgang der Link, bei mehreren „3 Anliegen“ (`mehrzahl`, ganze Zahl aus `anzahl`), das die Zeilen aufklappt.
- **Rechte prüft das Modul selbst**: Ohne Recht eine leere Liste.
- **Nie raten:** Zugehörigkeit nur über `PraxisherzKarte::passt($patient, $eintrag)` (gleiche Patientennummer, sonst Name und Geburtsdatum).
- Schnell antworten: nur offene Vorgänge ansehen, nie T2med, einen Dienst oder ein anderes Modul fragen.

Weitere Felder über den dritten Parameter: Telefon `anrufen` (Liste {nummer, anzeige, art, heim}; `heim: true` = Nummer des Wohnbereichs oder Heims, nach den eigenen Nummern des Patienten, nie für SMS), `telefone` (Liste {nummer, name}, nur wenn an diesem Platz noch kein Telefon gewählt ist;
Schritt `telefon` merkt die Wahl; `telefone_link` = Adresse der Einstellung im eigenen Modul, wenn noch kein Telefon angelegt ist und die Person es anlegen darf), `sms` (Kennung der
Nummer, Texte mit gefüllten Platzhaltern) und `ohne` (warum ein Knopf fehlt: {anrufen: `nummer`, sms: `handy`|`verbindung`, wem: Name des Heims, wenn nur dessen Handynummer eingetragen ist}; die Karte zeigt dann den direkten Weg dorthin).
`sms` hat zusätzlich `hinweis`, `frage` und `fremd`, wenn die Nummer auch eine Auskunftsperson hat (siehe „Fremde Nummern und Adressen“ beim Verzeichnis): Die Karte zeigt den Satz, fragt bei `frage` nach und schickt `fremd` mit;
Signatur und Fragebogen `datenschutz` ({stufe, marke, kurz, text, seit, quelle, ansehen, anfragen, widerrufen, zeit, ende}; `zeit` = Unterschrift, `ende` = letzter Widerruf, Unix-Zeit, 0 = keiner). Die Karte
zeigt die neuere gültige Unterschrift; ein Widerruf gilt für alle davor, auch die des anderen Moduls (Austausch unten). Ein Modul liefert das Feld nur, wenn `PraxisherzKarte::DATENSCHUTZ_MEHRERE` da ist
`merkblaetter` (nur Dokumente, „Merkblatt geben“: `druck` ja/nein, `mail` und `sms` je `{an, frage, grund}` – ohne `an` gibt es den Weg nicht, `frage` = Rückfrage davor –, `alle` = Seite im Modul,
`bon` = Bondrucker da, `liste` = `[{id, name, suche, stern, link, qr, pdf}]`, `qr` = Adresse des QR-Codes als Bild im eigenen Modul, '' = kein Link, Knopf ausgegraut;
Schritte `merkblatt` {merkblatt, weg druck/bon/mail/sms, gefragt} und `merkblatt-zurueck` {kennung}).
(ältere Karten kennen nur eine Quelle). Schritte (Telefon `sms`, Signatur und Fragebogen `widerrufen`) über den vierten Parameter; sie kommen mit `aktion` an dieselbe Route.
Die Handynummer schickt der Browser nie, nur die Kennung; gesendet wird an die Nummer im Verzeichnis. Nummern gibt es nur mit den Rechten `patienten` **und** `waehlen` bzw. `vorgaenge`.
Jede SMS trägt `sendung` (32 Hex-Zeichen): Kommt dieselbe Sendung noch einmal, weil die Antwort verloren ging, meldet das Modul Erfolg und verschickt nichts. Scheitern die weiteren Felder nach
einem Schritt, bleibt der Schritt trotzdem erfolgreich. Ein Schritt darf eine Zuordnung
mit `rueckgaengig` {aktion, kennung, sekunden} zurückgeben; die Karte zeigt dann „Rückgängig“ und schickt `aktion` mit `kennung` an dieselbe Route. Nach einem Anruf aus der Karte meldet sie das Ereignis `ph-angerufen` (Dokumente vermerkt damit das Telefonat).

Die Angaben aus dem Verzeichnis (Einwilligungen für E-Mail, SMS und Erinnerungen, Versicherung G/P/?, „Daten geprüft …“) und die Zeile mit Heim, Wohnbereich und Zimmer sowie die Zeile „Auskunft: Anna Beispiel, Ehefrau +2“ (`verzeichnis.auskunft`: Liste {name, wer, stand gilt|kuenftig|abgelaufen|widerrufen, hinweis, telefon, unterschrieben}; `ohne: ['auskunft']` blendet sie aus) zeichnet die Karte selbst; hat der Patient SMS abgelehnt, fragt sie vor dem Senden nach.

### Kontaktdaten in T2med

Ändert sich im Verzeichnis eine Handynummer oder E-Mail-Adresse, steht sie in T2med oft noch nicht. Dafür gibt es **einen** Merker für alle Module im Verzeichnis (Tabelle `t2med_offen`, Fassung 11: je
Patient und Feld der offene Wert und ob jemand „Nein“ oder „Erledigt“ gewählt hat). Nur `handy` und `email`; eine Festnetznummer ist nie dabei. **Module fragen nicht selbst, ob T2med geändert werden soll.**

- **Gemerkt** wird von selbst, was von Hand oder durch ein Modul geändert wird (nur Patienten mit Patientennummer und Geburtsdatum), nie, was aus T2med kommt. Entfernt wird der Merker, sobald der Wert in
  T2med steht: beim Einlesen der Liste, bei jedem Aufruf aus T2med (Meldung mit `t2med.steht`) oder nach „Übernehmen“. Ein „Nein“ gilt für genau diesen Wert.
- **Karte:** `POST /patienten/karte` liefert `verzeichnis.t2med` = Liste {feld, was, wert, kennung} und `verzeichnis.t2med_hand` (die Praxis arbeitet nur mit GDT). Die Frage „In T2med übernehmen?“ erscheint
  nur, wenn der Patient des Tabs derselbe ist (Nummer und Geburtsdatum), über FHIR aus T2med kam und ein Modul auf der Seite schreiben kann (Antwort auf `/patient-karte` mit `t2med: true`). Bei GDT
  steht dort nur „In T2med noch eintragen“ mit „Erledigt“ (`Praxisherz.patient.merken({…, gdt: true})`). Schritte der Basis: `t2med-nein`, `t2med-erledigt`, zurück mit `t2med-offen`.
- **Modul mit FHIR-Aufruf** (Telefon, Fragebogen, Signatur): `PraxisherzKarte::beantworten(…, t2med: ['fhir' => fn(): PraxisherzFhir, 'zugang' => fn(string $kontext): ?string])`, nur wenn
  `defined('PraxisherzKarte::T2MED')`. `zugang` gibt das Token nur für einen gültigen Aufruf zurück, den diese Person hier geöffnet hat. Der Schritt `t2med-uebernehmen` {feld, kennung, kontext} oder
  {feld, kennung, uebergabe, von} (Zugang aus einem anderen Modul) liest den Patienten in T2med und schreibt nur, wenn Nummer und Geburtsdatum gleich sind; der Wert kommt immer aus dem Verzeichnis, nie aus dem Browser.
  Hat T2med genau eine Handynummer (oder E-Mail-Adresse), wird sie ersetzt und in der Meldung genannt; bei mehreren kommt die neue dazu, damit keine fremde verloren geht.
- **Alle Angaben mitgeben:** `PraxisherzPatienten::neu($patient, …)` und jede Meldung mit `t2med.steht` nennen **alle** Handynummern und Adressen aus T2med (`telefone`, `emails` aus `PraxisherzFhir::patientLesen`),
  nicht nur die erste. Sonst fragt die Karte nach etwas, das dort schon steht. Meldet ein Modul eine Adresse, die es aus T2med vorgeschlagen hat, gehört `t2med.steht` in dieselbe Meldung.
- **Klasse `PraxisherzT2medKontakt`:** `bereit()`; `anKarte($patient, $werte, $wer)` → Felder, die die Karte fragt (den Rest behandelt das Modul wie bisher); `erledigt($patient, $feld, $wert)` = schon beantwortet
  (vor jedem automatischen Eintragen fragen); `nein($patient, $feld, $wert)` = nur ein ausdrückliches „Nein“ (Signatur: der Haken am Vorgang gilt sonst weiter); `melden($patient, ['steht' => ['handy' => […], 'email' => […]], 'offen' => […], 'nein' => […]], $wer)`. Nicht mit echtem T2med geprüft.

**Rückfrage vor dem Ändern (core_api 20, Entscheidung des Nutzers 25.12.2026).** `PraxisherzFhir::kontaktSchreiben` ist die einzige Stelle, die Telefon oder E-Mail in T2med ändert:

- Sie liest den Patienten unmittelbar vorher, schickt `PUT` mit `If-Match` und liest danach zur Kontrolle noch einmal.
- Nennt T2med keine Versionsnummer, meldet es einen Versionskonflikt (409/412) oder steht nach dem Schreiben etwas anderes da, wirft sie `PraxisherzKontaktFrage` und hat nichts (weiter) geändert.
  `$e->offen` = je Feld (`telefon`, `email`) {alt, neu}, `PraxisherzKontaktFrage::satz($alt, $neu)` = „In T2med steht: …. Ersetzen durch …?“, `PraxisherzKontaktFrage::ANTWORTEN` = Ersetzen | Zusätzlich eintragen | Nicht ändern.
  **Diese Ausnahme vor `RuntimeException` abfangen** und die Frage am Vorgang zeigen.
- Nach der Antwort ruft das Modul noch einmal mit `$bestaetigt` = je Feld der **angezeigte alte Wert** (bei „Zusätzlich eintragen“ dazu `$zusatz`). Steht in T2med inzwischen etwas anderes, kommt dieselbe Ausnahme mit dem neuen Stand.
- Einrichtung → T2med → „Neue Kontaktdaten in T2med“ (nur Admin, Vorgabe Rückfrage an) gilt für alle Module: `t2med.kontakt_rueckfrage` in der Verbindung. Fehlt der Wert, wird gefragt. Ist die Rückfrage aus, schreibt
  `kontaktSchreiben` auch ohne Versionsnummer; bei 409/412 oder abweichender Kontrolle fragt es trotzdem. Regeln eines Moduls wie „Rückfrage“ oder „Nie“ gehen vor.

### Übersicht des Patienten (Praxis → Verzeichnis)

`/verwaltung/patienten?id=<Kennung>&ansicht=uebersicht` zeigt die Patientenkarte, „Noch offen“, „Zuletzt“ und „Notiz oder Aufgabe“. Sie fragt dieselbe Route wie die Karte, je Modul einmal, mit
`"umfang": "uebersicht"`. Die Basis liest und speichert davon nichts; die Antworten stehen nur im Speicher der Seite. Freiwillig liefert das Modul dazu über `uebersicht` zwei Listen:

```php
PraxisherzKarte::beantworten($k, $zeilen, mehrzahl: 'Untersuchungen', uebersicht: static fn(array $patient): array => ['offen' => [...], 'verlauf' => [...]]);
PraxisherzKarte::eintrag($zeit, 'Sono Abdomen', ['text' => 'von Carla', 'stand' => 'Befund fehlt', 'stufe' => 'warn', 'symbol' => 'sono-abdomen', 'link' => $adresse, 'bereich' => 'Sono']);
```

- `offen` höchstens 20, `verlauf` höchstens 60 Zeilen, neueste zuerst. `stufe`: '' grau, `warn` gelb, `info` blau, `ok` grün, `err` rot. `bereich` = Filterblase über „Zuletzt“ (leer = `mehrzahl`).
  `link` nur in das eigene Modul und ohne Angaben zum Patienten; leer, wenn es den Vorgang nicht mehr gibt.
- Freiwillig `merkmale` (höchstens 6, über `PraxisherzKarte::merkmal()`; Zeile zwischen Patientenkarte und „Noch offen“): `[{titel, symbol, stand, stufe, text, dazu, marken: [{text, stufe}], knoepfe: [{text, symbol, link} | {text, symbol, aktion, kennung, frage}]}]`. Ein Knopf darf dazu `haupt` (grün) und mit `link` auch `neu` (neuer Tab) tragen.
  Ein `eintrag()` nimmt mit `knopf` genau einen solchen Knopf; er steht rund neben der Zeile, `text` ist seine Beschriftung für Maus und Vorleser.
  `link` nur ins eigene Modul und ohne Angaben zum Patienten; `aktion` kommt als Schritt an dieselbe Route `/patient-karte` zurück, `frage` = Rückfrage davor. Ein Modul übergibt es nur, wenn `defined('PraxisherzKarte::MAX_MERKMALE')`.
  **Einzige Ausnahme zur nächsten Regel:** Hier darf der Name eines Programms stehen, an dem der Patient teilnimmt. Nur in dieser Antwort und nur mit dem Recht des Moduls dafür; die Basis speichert und protokolliert davon nichts.
- **Nur Art, Datum, Stand und wer** – keine Befundtexte, Diagnosen, Betreffzeilen. Zugehörigkeit nur über `PraxisherzKarte::passt`, Rechte prüft das Modul. Ziel unter 100 ms: gezielt fragen, nicht alles entschlüsseln.
- Es liefern: Telefon, Sono, Dokumente, Fragebogen, Signatur (je `src/Uebersicht.php`) und Kasse (`src/PatientUebersicht.php`). Module ohne diese Felder: Die Übersicht nimmt die Zeilen der Karte als „Noch offen“. Ein Modul übergibt `uebersicht` nur, wenn `defined('PraxisherzKarte::MAX_VERLAUF')` (ältere Basis).
- Telefon zusätzlich: `aufgabe` {ziele [{id, name, art ich|platz|arzt|person}], tage [{tag, text}], ab, bis, max, arten [{id, name}]} für das Formular, Schritte `aufgabe` {text, art (freiwillig, aus `arten`; sonst Sonstiges), fuer, wann, sendung} und `aufgabe-zurueck` {kennung};
  `anruf` ({text, wo} oder `null`), alle drei Sekunden einzeln mit `"nur": "anruf"` (Parameter `nur` von `beantworten`). Nach einem Schritt mit `umfang` kommen beide Listen frisch mit.
- **Erinnerungen** gehören ebenfalls der Basis: `verzeichnis.erinnerungen` = [{id, text, art `faellig`|`erinnert`|`warte`|`spaeter`, erledigt}], nur mit dem Recht „Recall“, sonst leer.
  `aktion` `recall-erledigt` {kennung} hakt ab (Wiederkehrendes bekommt den nächsten Termin), `recall-offen` {kennung} nimmt das zurück; war es schon so (zweiter PC), ändert sich nichts und `rueckgaengig` fehlt. Module bekommen davon nichts und zeichnen es nicht selbst.
- **Hausbesuche** gehören der Basis (Praxis → Hausbesuche): `verzeichnis.besuch` = {offen, id, heute, link, text, quellen [„modul:kennung“]} bzw. {offen: false}, ohne das Recht `null`. Übergibt ein Modul an
  `patientKarte()` zusätzlich `'besuch' => ['grund' => …, 'dringend' => bool]`, zeigt die Karte den Knopf „Hausbesuch“ (ein Klick = heute); `vorgang` und `wohnt` gehen mit. Ein schon vorgemerkter Besuch steht
  an jeder Karte als Link; am Vorgang dann „Grund ergänzen“ und „Auf heute“. Schritte `besuch`, `besuch-heute` {grund, dringend, vorgang, heim, bereich}, `besuch-zurueck` {kennung, fassung}. Je Patient gibt es
  höchstens einen offenen Besuch. Weg zurück zum Vorgang: `Hausbesuche::QUELLEN` (heute `telefon` und `dokumente`) – ein weiteres Modul dort eintragen.
- **Liste „Für den nächsten Kontakt“** gehört der Basis (`Kontaktliste`): `verzeichnis.liste` = {offen, punkte, recall, druck, besuch}, nur mit dem Recht „Patienten“, sonst `null`. Die Karte zeichnet sie allein
  (ein Element mit der Zahl offener Punkte, ein Klick klappt auf). Übergibt ein Modul an `patientKarte()` zusätzlich zu `vorgang`
  `'liste' => ['text' => …, 'woher' => …, 'dringend' => bool, 'aendern' => bool, 'auswahl' => [Text, …], 'eigener' => bool]`, legt „Auf die Liste“ den Punkt zu diesem Vorgang mit einem Klick an.
  `text` höchstens 200 Zeichen; `woher` (höchstens 60, freiwillig) steht als Herkunft darunter, sonst „Anliegen“ bzw. „Dokument“; `dringend` fragt vorher nach; `aendern` öffnet den Text zum Ändern,
  `auswahl` (ab zwei) lässt einzelne wählen und ändern; `eigener` = das Modul hat selbst einen Knopf „Auf die Liste“ (er ruft `Praxisherz.liste`), die Karte zeigt dann nur „Liste“ mit der Zahl. Ändert das Modul das Attribut `data-pk-liste` im Browser, gilt gleich der neue Text. `ohne: ['liste']` blendet das Element aus.
  Aus `telefon` steht ein Vorgang höchstens einmal offen, aus `dokumente` jeder Text einmal; wird er bei einem anderen Patienten daraufgesetzt, ziehen alle seine offenen Punkte mit Text und Datum von der Liste des früheren um. Weg zurück: `Kontaktliste::QUELLEN` – ein weiteres Modul dort eintragen.
  Im Browser: Ereignis `ph-liste` an der Karte (steigt auf) nach dem Laden und nach jedem Schritt, `detail` = {vorgang, offen: Zahl beim Patienten, stand: `offen`|`erledigt`|``}; `Praxisherz.liste(karte, 'liste-weg')` nimmt
  den Vorgang der Karte von der Liste (auch von der eines anderen Patienten), `Praxisherz.liste(karte, 'liste-neu', {text | texte, woher})` setzt ihn darauf (Promise, `true` = geklappt, `false` auch ohne Recht).
  `Praxisherz.listeWeg(modul, csrf, vorgang)` nimmt einen im Modul abgeschlossenen Vorgang still von der Liste, ohne Karte, Patient und Leiste. Schritt `liste-aendern` {kennung, text, faellig, vorher: {text, faellig}}:
  Übernommen wird nur, was sich von `vorher` unterscheidet; hat jemand dasselbe Feld inzwischen geändert, kommt eine Meldung. Maßgeblich für den Stand im Modul ist die Datei
  `kontaktliste.json` (unten, Ordner `arbeitsplatz`).
- **Notizzettel** gehören der Basis (Verzeichnis, Tabelle `notizen`): `POST /patienten/karte` mit `aktion` `notiz` {text, sendung} bzw. `notiz-weg` {kennung}. Die Antwort nennt im Feld `verzeichnis` `notizen` und
  `uebersicht` (Adresse); beides zeigt die Karte in jedem Modul, nur mit dem Recht auf das Verzeichnis.

#### Ein Klick aus T2med: `telefon-patient`

Der Einstieg „Patientenübersicht“ des Telefons (`praxisherz://?aktion=telefon-patient&…` oder das GDT-Gerät `PHTP`) öffnet diese Übersicht mit dem Patienten der geöffneten Akte:

1. Der Starter bekommt `https://<server>/patient-oeffnen#launch=<Code>&m=telefon`. Diese Seite der Basis leitet nach `/telefon/patient` weiter; ohne Modul oder ohne Zugang zum Telefon
   erklärt sie, was fehlt (`data-launch-ende`: `core.js` verwirft den Code). Ohne Anmeldung geht es nach der Anmeldung dort weiter.
2. `/telefon/patient` löst den Code ein (`/telefon/verzeichnis/schritt`) und merkt den Patienten für den Tab (`Praxisherz.patient`), damit gilt er auch in den anderen Modulen.
   Es genügt das Recht „Verzeichnis“ oder „Anliegen“; ohne beide bleibt der Patient ungelesen.
3. Es entscheidet die **Patientennummer** (führende Nullen zählen nicht); widerspricht das Geburtsdatum, öffnet sich nichts. Mit dem Recht „Verzeichnis“ folgt die Übersicht, sonst das offene Anliegen.
4. Fehlt der Patient, ist er schon ans Verzeichnis gemeldet (`PraxisherzPatienten::neu`), und die Seite wartet kurz darauf. Klappt das nicht, zeigt `/telefon/patient?k=<Prüfwert des Aufrufs>` den Knopf „Anlegen und Übersicht öffnen“ (Recht „Verzeichnis“). Er meldet den Patienten mit `anlegen` und `nur_nummer`.

Kam der Patient über GDT aus einem anderen Modul ins Telefon, gehen Akteneinträge weiter an das Gerät „SMS an Patienten“ (`PHTS`), nie an „Patientenübersicht“ (`T2medZugang::NUR_HIN|rueckAktion`).

Nummer, Name und Geburtsdatum stehen in keiner Adresse. Logik: `modules/telefon/src/Patientenaufruf.php`.

### „Daten prüfen“ (Tablet und Unterschriftenpad)

Der Patient bestätigt am Gerät Handynummer und E-Mail, sagt, solange unbekannt, wie er versichert ist, wählt bei „Privat“ den Weg der Rechnungen und beantwortet die noch offenen Einwilligungen. Den Knopf zeichnet die
Karte; das Modul liefert über den Parameter `pruefen` von `PraxisherzKarte::beantworten` das Feld `pruefen` (`null` = gerade kein Gerät eingerichtet):

```php
PraxisherzKarte::beantworten($k, $zeilen, aktionen: ['pruefen' => fn($patient, $in) => …, 'pruefen-weg' => …, 'pruefen-uebernehmen' => …, 'pruefen-verwerfen' => …],
    pruefen: static fn(array $patient): ?array => ['ziele' => [['id' => 'tablet:Ab12', 'name' => 'iPad Anmeldung', 'bereit' => true]], 'laeuft' => null, 'vergleich' => null]);
```

| Feld | Inhalt |
|---|---|
| `ziele` | Geräte des Moduls: `id` = `tablet:<Kennung>` (Fragebogen) bzw. `pad:<Kennung>` (Signatur), Kennung `[A-Za-z0-9_-]{1,40}`; `name`; `bereit` (`false` = Auswahl nennt nur den Grund); `hinweis` (kurzer Grund, z. B. „Briefkasten aktualisieren“) |
| `laeuft` | `null` oder `{wo, kennung}`: Der Auftrag dieses Patienten liegt am Gerät `wo` (mit Zusatz, wenn es sich nicht meldet). Solange das so ist, fragt die Karte alle vier Sekunden leise nach. `fertig: true` = der Patient ist fertig, seine Antwort aber noch nicht gemeldet: kein „Abbrechen“ mehr |
| `ende` | freiwillig, `{text, zeit}`: Die letzte Prüfung dieses Patienten endete ohne Antwort (am Gerät abgebrochen, Zeit abgelaufen). Die Karte zeigt den Satz, solange nichts läuft und seit `zeit` nicht geprüft wurde; das Modul nennt es höchstens zwei Stunden |
| `vergleich` | `null` oder `{kennung, zeilen: [{was, bisher, neu}]}` aus `PraxisherzDaten::vergleich`; bleibt, bis jemand „Übernehmen“ oder „Verwerfen“ drückt |

Schritte an derselben Route: `pruefen` {ziel}, `pruefen-weg` {kennung}, `pruefen-uebernehmen` {kennung}, `pruefen-verwerfen` {kennung}. Die Antwort enthält den neuen Stand (`pruefen`) von selbst.
Die Nachfrage kommt mit `"nur": "pruefen"`; `beantworten` antwortet dann nur mit diesem Feld. Feld und Schritte gibt es **nur mit dem Recht auf das Verzeichnis** (`$k->darfPatienten()`);
das prüft `beantworten`. Kennungen muss das Modul gegen `$patient` prüfen.

Eine schon gegebene Antwort darf nie verloren gehen: Vor `pruefen-weg` und vor einem neuen `pruefen` holt das Modul Fertiges ab und sagt dann in der Meldung, dass der Patient schon fertig war. Liegt am Gerät
noch der Auftrag eines anderen Patienten, lehnt `pruefen` ab. Den `vergleich` rechnet das Modul bei jeder Nachfrage frisch; ein alter bleibt, bis die neue Antwort da ist.
Weil Basis und Module getrennt aktualisiert werden, gibt ein Modul den benannten Parameter `pruefen` nur mit, wenn es `PraxisherzDaten` gibt.

Wortlaut und Regeln stehen einmal in `PraxisherzDaten` (Modulhilfe):

| Methode | Zweck |
|---|---|
| `auftrag($patient, $abrechnung = null, $versicherung = false): ?array` | Was das Gerät zeigt; `null` = kein sicherer Treffer. `patient`, `name`, `gruss`, `titel`, `handy`, `handy_anzeige`, `email`, `fragen` (`email`, `sms`, `erinnerung` => Wortlaut, nur offene, **nie vorwählen**), `email_stand` ja/nein/offen, `rechnung` (`null` oder `{wert, wahl}`, nur bei „Privat“, `wert` vorbelegen), `unterschrift` (Fragen offen), `abrechnung` (`null` oder `{titel, text, frage}`: Text ganz zeigen, nie vorwählen, unbeantwortet möglich; `$abrechnung` = Text der Praxis, geprüft mit `abrechnungText($roh)`), `alles_da`, `knopf` „Alles stimmt“/„Fertig“, `hinweis` |
| `pruefen($auftrag, $roh): array` | `{antwort: {handy, email, fragen, rechnung, abrechnung}, fehler: {feld: Hinweis}}`; leer = unverändert bzw. unbeantwortet |
| Versicherung | `$versicherung = true` = das Gerät kann danach fragen. Ist sie unbekannt, steht in `versicherung` die Wahl `{gesetzlich, privat}` (sonst `null`); `rechnung` und `abrechnung` gehen dann mit, werden aber erst nach „Privat“ gezeigt und zählen nur dann. Antwort und Meldung mit `versicherung`; der Rechnungsweg geht in diesem Fall gleich mit |
| `hinweisOhne($auftrag, $gruende): string` | Satz für die Meldung am PC: offene Punkte aus `ohne` (`versicherung`, `abrechnung`), die dieses Gerät nicht fragt |
| `rechnungHinweis($auftrag, $antwort): string` | kurzer Hinweis bei „per E-Mail“ ohne Adresse oder mit „Nein“; erzwingt nichts |
| `vergleich($auftrag, $antwort): array` | geänderte Angaben als Zeilen; `$auftrag` frisch holen |
| `meldung($auftrag, $antwort, $unterschrieben, $wer, $zeit): array` | gleich nach der Antwort melden: `geprueft` und die Antworten („ja“ nur mit Unterschrift, „nein“ immer); `$zeit` = wann der Patient geantwortet hat |
| `meldungAenderungen($auftrag, $antwort, $wer): ?array` | bei „Übernehmen“ melden: nur Handy, E-Mail, Rechnungsweg |
| `geraeteMelden($k, $geraete): bool` | Geräteliste für Einrichtung → Arbeitsplätze → PCs |

`auftrag` enthält Patientendaten: im Modul nur verschlüsselt aufbewahren, nie in Adresse oder Protokoll. Offen ist eine Frage, solange weder ein schriftliches „ja“ noch ein „nein“ vorliegt;
nur mündlich Bestätigtes wird also noch einmal gefragt. Die Meldungen übernimmt die Basis einen Augenblick später: Nach „Übernehmen“ muss das Modul seinen `vergleich` selbst vergessen.

## Verschlüsselung der Fragebogen-Antworten (Praxisserver ↔ Briefkasten ↔ Browser)

- **Fassung 1 (bisher, Ersatzverfahren):** Schlüssel der Einladung = SPKI P-256 (91 Byte). Paket `{v:1, epk (65 Byte, unkomprimiert), iv (12), ct}`;
  ECDH P-256 → HKDF-SHA-256 (Salz = epk, Info `praxisherz-fragebogen-v1`) → AES-256-GCM, Zusatzdaten `praxisherz-fragebogen-v1|<Kennung>`.
- **Fassung 2 (hybrid, Fragebogen beta.40/Briefkasten beta.11):** Schlüssel = `PHQ1` + X25519 (32 Byte) + ML-KEM-768-Kapselungsschlüssel (1184 Byte),
  zusammen 1220 Byte. Paket `{v:2, epk (X25519, 32), kem (ML-KEM-Chiffrat, 1088), iv (12), ct}`; Schlüsselmaterial = ML-KEM-Geheimnis ‖ X25519-Geheimnis
  (je 32 Byte) → HKDF-SHA-256 (Salz = epk ‖ kem, Info `praxisherz-fragebogen-v2`) → AES-256-GCM, Zusatzdaten `praxisherz-fragebogen-v2|<Kennung>`.
  Geheimer Teil im Modul: JSON `{x: X25519 (32), m: ML-KEM-Seed (64)}`, verschlüsselt mit Zweck `einladung`. ML-KEM rechnet `lib/mlkem.py`
  (python3-cryptography); ohne das legt das Modul Fassung 1 an.
- Abdruck im Link = SHA-256 über die rohen Schlüsselbytes (beide Fassungen), Base64url, 22 Zeichen; nur noch an festen Links, der Bewertung, „Stimmen Ihre Daten?“ und
  Einladungen alter Art. Sonst steht hinter „#“ der Schlüssel des verschlüsselten Fragebogens (nächster Abschnitt).
- **Feste Längen:** Der Klartext bekommt das Feld `fuell` (Nullen), bis sein JSON eine Stufe erreicht; der Praxisserver wirft es weg. Antworten 16 384 | 65 536 | 262 144 | 299 900 Byte,
  Bewertung 4 096 | 14 000, Tablet-Aufträge 8 192 | 44 900. Größeres als die letzte Stufe bleibt, wie es ist.
- **Tablet koppeln (ab Briefkasten 0.1.0-beta.32):** QR-Code `<briefkasten>/t/<Kennung>#e.<Code>.<Abdruck der Bewertung>`; Code = 32 zufällige Byte (Base64url, 43 Zeichen),
  gilt einmal und 60 Minuten. Das Tablet erzeugt seinen eigenen Schlüssel S (32 Byte) und schickt `POST /t/<Kennung>/koppeln` mit `{token, neu, paket: {iv, ct}}`:
  `token` = Zugang des Codes (HKDF-SHA-256, Info `praxisherz-tablet-zugang`), `neu` = SHA-256 (hex) über den Zugang von S, `paket` = S unter dem Code
  (HKDF-Info `praxisherz-tablet-koppeln`, AES-256-GCM, Zusatzdaten `praxisherz-tablet-koppeln-v1|<Kennung>`). Der Briefkasten ersetzt den Prüfwert in einem Schritt
  (gleiches `neu` noch einmal = derselbe Erfolg, sonst 403 „schon benutzt“ oder „abgelaufen“). Im Abgleich meldet er `koppeln: true`; der Praxisserver schickt zu ungekoppelten
  Tablets `tablets[].koppeln = {bis}` und bekommt `tablets[].kopplung = {code, paket}`, bis er den neuen Prüfwert zurückgeschickt hat; dann vergisst der Briefkasten das Paket.
  Ein älterer Briefkasten meldet `koppeln` nicht: Dann bleibt es beim Link ohne „e.“, dessen Geheimnis dauerhaft gilt (so laufen auch früher gekoppelte Tablets weiter).
- **Bewertung** (Kennung `Bewertung::KENNUNG`) nutzt dieselben Fassungen (Fassung 2 ab Briefkasten beta.12). **Online-Anfrage der Homepage** ebenso, aber mit
  Info `praxisherz-anfrage-v1|v2` und Zusatzdaten = Info ohne Kennung; Fassung 2 ab Plugin 0.9.0. Nach einem Schlüsselwechsel werden noch liegende Pakete mit dem
  alten Schlüssel verworfen. Die Online-Anfrage nimmt nur das Paket
  mit der Liste `anliegen` an (Plugin ab 0.8.0).
- **Feste Längen (Plugin ab 0.15.0):** Online-Anfrage und Bewerbung füllen den Klartext mit dem Feld `fuell` (Leerzeichen) auf 8192, 16384 oder 19968 Byte auf;
  `Anfragen::entschluesseln` entfernt es.
- **Unterschrift jeder Übertragung an WordPress (Plugin ab 0.15.0):** zusätzlich zum HMAC (`X-Praxisherz-Signatur`) der Kopf `X-Praxisherz-Unterschrift` = Ed25519 (Hex) über
  `praxisherz-uebertragung-v1\n<hinweise|anfragen|bewerbungen|plugin>\n<Zeit>\n<Körper>` mit dem Signaturschlüssel des Praxisservers. Das Plugin verlangt ihn, sobald es den Schlüssel
  gemerkt hat (nur aus einer damit unterschriebenen Übertragung). Die Antworten auf `anfragen` und `bewerbungen` enthalten `schluessel` = SHA-256 (Hex) des dort gespeicherten öffentlichen
  Schlüssels (Base64-Text; '' = keiner) und `signatur` = `bekannt|fehlt`; `Homepage::schluesselPruefen` vergleicht und überträgt bei Abweichung neu.

### Dokumente zum Fragebogen (ab Briefkasten 0.1.2-beta.2)

- **Baustein** `dokumente` mit `namen` (1 bis 8 Bezeichnungen). **Antwort** `{k, dok: [{n, seiten: [{d, a, g, t, r}]}]}`: `k` = Schlüssel (Base64, 32 Byte), `n` = Nummer der Bezeichnung (−1 = anderes Dokument), `d` = Kennung der Datei (22 Zeichen),
  `a` = `jpg` | `heic` | `pdf`, `g` = Größe, `t` = Zahl der Teile, `r` = Vierteldrehungen im Uhrzeigersinn. Ein PDF steht immer allein. Am Bogen gespeichert werden nur Bezeichnung und Umfang (`Anlagen::loesen`).
- **Dateien:** mit Nullen auf volle 64 KB aufgefüllt, in Teile zu 768 KiB geschnitten. Teil = IV (12) ‖ Geheimtext ‖ Prüfsumme (16), AES-256-GCM, Zusatzdaten `praxisherz-dokument-v1|<Einladung>|<Datei>|<Teil>|<Teile>`.
  Hochladen: `POST /f/<id>/datei` roh (`application/octet-stream`) mit `X-Ticket`, `X-Datei`, `X-Teil: 0/3`; derselbe Teil noch einmal ist kein Fehler.
- **Abholen:** `POST /v1/datei` `{einladung, datei, teil}`, unterschrieben wie der Abgleich; erst nach dem Absenden; 404 mit `grund: fehlt`, wenn es den Teil nicht (mehr) gibt. Sind alle Dokumente einer Einladung da (oder gescheitert),
  nennt der nächste Abgleich sie in `dateien_quittung`, dann löscht der Briefkasten. Er meldet `dokumente: true`. Die Grenzen stehen in `DOK` (`formular.js`), `Anlagen` und `Briefkasten::DATEI_…` und müssen zusammenpassen (Test).
- **Umwandeln** nur im Dienst (`Dokumentbau`), **ablegen** nur auf Klick über `PraxisherzRueckweg`, je Dokument mit eigener Marke.

### Verschlüsselter Fragebogen auf dem Webspace (Umschlag) und die Sperre mit dem Geburtsdatum

Titel, Fragen und der öffentliche Schlüssel für die Antwort gehen nur als Paket in den Briefkasten (`src/Umschlag.php`; `umschlagKopf`, `gebSchluessel`, `umschlagOeffnen` in `formular.js`).
Im Link steht hinter „#“ ein Schlüssel (`/f/<Kennung>#<22 Zeichen>` = 128 Bit Zufall, Base64url), der nie einen Server erreicht: Der Webspace kann den Bogen weder lesen noch austauschen.
Kennt die Praxis das Geburtsdatum, öffnet sich der Bogen erst mit dem Link **und** dem Geburtsdatum (die Sperre).

- **Paket** `{v:2, kopf:{iv (12), ct}, iv (12), ct}` in `inhalt` {praxis, paket}, beide Teile AES-256-GCM. Es sieht mit und ohne Sperre gleich aus.
  - **Kopf:** Schlüssel = HKDF-SHA-256 (Schlüssel aus dem Link, Salz = Kennung, Info `praxisherz-fragebogen-umschlag-kopf-v2`), Zusatzdaten `<Info>|<Kennung>`. Inhalt `{sprachen: [Kürzel], telefon, runden, fuell}`,
    aufgefüllt auf 512 | 2 048 Byte. `telefon` = Nummer der Praxis (aus „Kontakt“ in den Praxisdaten) für den Hinweis „Bitte rufen Sie an“, leer = keine. `runden` gibt es nur mit Sperre.
  - **Bogen:** Info `praxisherz-fragebogen-umschlag-v2`, sonst gleich; Inhalt `{titel, bogen, schluessel, fuell}`, aufgefüllt auf 16 384 | 65 536 | 262 144 | 655 360 Byte. Schlüsselmaterial ohne Sperre =
    Schlüssel aus dem Link (16 Byte), mit Sperre = dieser ‖ PBKDF2-SHA-256 (Geburtsdatum `JJJJ-MM-TT`, Salz = Schlüssel aus dem Link ‖ Kennung, `runden`, 32 Byte).
  - `runden` = 300 000 (`Umschlag::RUNDEN`): gerechnet etwa eine Sekunde auf einem alten Handy, Bruchteile davon auf neuen. Der Browser nimmt 100 000 bis 1 000 000, der Wert darf also steigen.
- **Wo die Sperre gilt:** für jede Einladung an einen Patienten mit bekanntem Geburtsdatum – SMS, E-Mail, QR-Code, Bon, Pad, Tablet, mehrere Bögen in einem Link, Kurzfragebogen vor dem Rückruf, „Versand und
  Einwilligung“. Am Tablet der Praxis tippt der Patient sein Geburtsdatum wie bisher einmal ein, der Bogen geht damit von selbst auf.
- **Wo nicht:** Anmeldung zur Lehrpraxis und Vertretungsanfragen (kein Geburtsdatum, Bogenfeld `ohne_geb: true`), feste Links (öffentlich), Bewertung, „Stimmen Ihre Daten?“ (eigenes Paket, siehe dort),
  Abmeldung vom Recall, Vorschau im Editor, Einladungen alter Art – und Einladungen, bei denen das Geburtsdatum beim Schicken fehlte: Das Formular sagt es, der Bogen fragt trotzdem danach und zeigt nichts schon
  Bekanntes (`fest`: `geb_fehlt` und `FesteLinks::FREMDES_ZIEL`), nach dem Ausfüllen prüft das Team das angegebene Datum und gibt frei (`geb_ok` 0, die Freigabe übernimmt es).
- **Falsches Datum:** Die Seite sagt es und lässt weiter probieren; nach fünf Versuchen kommt „Bitte rufen Sie die Praxis an“ mit der Nummer dazu. Der Link bleibt gültig, gezählt wird nur auf der Seite.
  Steht das Datum in der Praxis falsch, ändert es das Team an der Einladung („Geburtsdatum ändern und neu schicken“, `Einladungen::gebAendern`): gleicher Link, neues Paket; eine noch offene Seite holt es
  beim nächsten Versuch von selbst.
- **Wovor das schützt:** Wer nur den Link hat und mit dem Geburtsdatum nicht weiterweiß (weitergeleitete Nachricht, falsche Nummer, Blick auf das Handy oder den Zettel), sieht weder Titel noch Fragen noch
  Vorgetragenes. Auf dem Webspace ist nicht zu erkennen, welches Datum richtig ist oder ob überhaupt eines nötig ist: Ohne den Schlüssel aus dem Link lässt sich dort kein Datum prüfen.
- **Wovor nicht:** Ein Geburtsdatum ist kein Passwort. Wer den Link hat, kann das Paket laden und alle Daten durchprobieren (100 Jahre = rund 36 500): auf einem normalen Rechner Minuten bis etwa eine
  Stunde, mit einer Grafikkarte Sekunden. Die fünf Versuche halten nur auf der Seite auf. Wer das Geburtsdatum kennt (Angehörige), kommt mit dem Link hinein. Und wer den Webspace übernimmt und die Seite
  selbst verändert, kann beides beim Eintippen mitlesen – dagegen hilft nur die regelmäßige Prüfung der Seiten (`Pruefung`). Wer mehr braucht, schaltet zusätzlich den SMS-Code ein.
- **Öffnen:** Der Briefkasten liefert `praxis`, `paket`, `bewertung` (ob sie gerade geöffnet ist), `ablauf`, `ticket`, `bits`. Passt der Schlüssel aus dem Link nicht, zeigt die Seite nichts vom Bogen und nennt den Link unvollständig.
- **Älterer Briefkasten:** Beim Abgleich meldet er `umschlag: true`. Fehlt das, legt das Modul neue Einladungen wie früher an (Abdruck im Link, Fragen lesbar) und meldet „Bitte zuerst den Briefkasten
  aktualisieren“. Konnte er es schon einmal, geht nichts mehr unverschlüsselt hinaus: Einladungen warten, bis er es wieder kann. Links alter Art gelten bis zu ihrem Ablauf.
- Ausnahmen in der alten Form: feste Links (der Bogen ist öffentlich) und „Stimmen Ihre Daten?“ (dort steht nur die Art, die Angaben kommen verschlüsselt über das Tablet bzw. den Link).
- **Vor dem Geburtsdatum** zeigen Handy und Tablet nur „Fragebogen Ihrer Praxis“ ohne Titel, Einleitung und Zahl der Fragen; der Tablet-Auftrag enthält den Titel nicht mehr, sein Feld `abdruck` ist das,
  was im Link hinter „#“ steht.

### Schon Festgelegtes nur bestätigen (Bausteinfelder `bekannt` und `thema`)

Steht beim Patienten im Verzeichnis schon „ja“ zu einer Einwilligung oder ein Rechnungsweg, fragt der Bogen nicht noch einmal, sondern zeigt den Stand mit „Ändern“; „Weiter“ bestätigt ihn
(`src/Bekannt.php`, `formular.js`). Nur bei sicher erkanntem Patienten (`Verzeichnis::sicher`, ohne Patientennummer kein Namensvetter), nie an festen Links
und nur, wenn jede angegebene Nummer und Adresse beim Patienten hinterlegt ist (`Zentral::hinterlegt`, Kontakt aus dem Aufruf in T2med zählt mit). Sonst bekommt er denselben Bogen wie jemand
Unbekanntes – auch die Versicherung aus dem Verzeichnis bleibt weg –, und neue Kontaktdaten, Einwilligungen und der Wunsch „per E-Mail“ daraus gehen erst nach „Geklärt – übernehmen“ ans Verzeichnis
(`FesteLinks::filtern|bestaetigen`, Einwilligung dann als mündlich).

- **Am Baustein `auswahl` der Einladung**, gesetzt beim Anlegen, nie in Vorlagen, Export oder Import: `bekannt` = Nummer der Antwort, die schon gilt (0 = erste), `thema` = `email` | `sms` |
  `erinnerung` | `rechnung` für die übersetzte Beschriftung; hat eine Frage mehrere Bedeutungen, stehen sie mit Leerzeichen getrennt da (`email sms`), und statt der Beschriftung erscheint die Frage selbst. Nur diese beiden Felder gehen an den Briefkasten: nie Name,
  Kontakt, Zeit oder Quelle. `bekannt` gibt es bei Einwilligungen nur für „ja“ und nur, wenn genau eine Antwort passt; der Rechnungsweg passt als `rechnung` + `passwort`: `post`, `postdup`,
  `mail`+`sms` = `emailsms`, `mail`+`geb` = `emailgeb`, `mail` ohne Passwortweg = `email`. „nein“, offen oder mehrdeutig: normale Frage.
- **Im Paket** (verschlüsselt, neben `antworten`): `bestaetigt` = Liste der Kennungen, die der Patient nur gezeigt bekommen und nicht geändert hat. Ihre Antwort steht wie jede andere in `antworten`.
  Was dort fehlt, hat er bewusst beantwortet. Ein älterer Briefkasten kennt die Felder nicht, zeigt die normale Frage und schickt kein `bestaetigt`.
- **Beim Übernehmen** gilt eine bloße Bestätigung nur, wenn das Verzeichnis noch denselben Stand hat (geprüft beim Abholen, vor der Freigabe und vor jeder erneuten Meldung). Sonst steht sie im
  Inhalt der Einladung unter `ueberholt` (Kennung → Grund), geht weder ans Verzeichnis noch an die Kasse und ist in Ansicht, PDF und Akte vermerkt. Meldungen, die die Basis noch nicht übernommen hat
  (`\PraxisherzPatienten::wartend($patient)`), und eine andere bewusste Antwort im selben Bogen zählen dabei schon. Ist das Verzeichnis gerade nicht lesbar (`Verzeichnis::bereit()`), stehen die Kennungen
  unter `ungeprueft`; der Abgleich vergleicht und meldet später. Nur bestätigte Wünsche (Rechnungsweg, Dokumente) meldet das Modul nie ans Verzeichnis, nur bestätigte Einwilligungen mit `bestaetigt` (siehe
  „Patientenverzeichnis“). „Erneut an die Kasse geben“ ändert den Vermerk am Bogen nicht mehr. Mit Unterschrift wird aus einer mündlichen
  Zustimmung auch dann eine schriftliche, wenn sie nur bestätigt wurde.
- **Abrechnung über die Verrechnungsstelle:** Hier gibt es `bekannt` auch am Baustein `janein` (Wert `ja`, `thema` = `abrechnung`), und zwar bei einem „ja“ mit Unterschrift oder von Hand (Papier). Der
  Einwilligungstext davor und die eigene Unterschrift dazu tragen dann `zu` = Kennung der Frage: Sie entfallen, solange der Patient nicht „Ändern“ tippt, und werden auch beim Prüfen der Antwort nicht verlangt.
  Das kann der Briefkasten erst mit der Fähigkeit `abrechnung` in seiner Antwort auf den Abgleich (`bk_abrechnung`); sonst bleibt es die normale Frage.

### Abrechnung über die privatärztliche Verrechnungsstelle (PVS)

- **Bedeutung `einwilligung_abrechnung` am Baustein** (`src/Abrechnung.php`): bei `auswahl` eine Liste je Antwort (`ja` | `nein` | `''`), bei `janein` true | false. Fehlt sie bei `janein`, zählt die Frage, wenn ihr
  Text „PVS“ oder „Verrechnungsstelle“ und „willige“ enthält (gleich in `bausteine.js`). Sie steht in Export und Import und geht nie an den Briefkasten.
- **„ja“ gilt nur mit Unterschrift:** gibt es eine Unterschrift mit Bedingung auf diese Frage, dann genau diese, sonst die des Bogens – nie eine zum
  Datenschutz oder eine mit Bedingung auf eine andere Frage, außer sie nennt selbst die Verrechnungsstelle.
- **Einwilligungstext** = die Hinweise (`info`) direkt vor der Frage ab dem ersten, der die Verrechnungsstelle nennt oder schon zur Erklärung gehört (Einwilligung, Entbindung von der
  Schweigepflicht, Abtretung). Nennt keiner die Verrechnungsstelle, gibt es keinen Text. Bei einer Auswahlfrage steht der Wortlaut der zustimmenden Antwort mit in `frage`. Der Text gehört der Verrechnungsstelle der Praxis und wird nie verändert oder gekürzt; das PDF
  enthält ihn bei „ja“ im Wortlaut. Er steht nie in einer Meldung, im Protokoll oder in einem KI-Auftrag.
- **Austausch** `fragebogen_signatur/abrechnung-fragebogen.json` (Fragebogen → Signatur, 0660, nur bei einer Änderung neu geschrieben, ohne Text gelöscht):
  `{"format": 1, "titel", "text", "frage"}`, höchstens 12 000 Zeichen Text; keine Patientendaten. Quelle ist der gewählte bzw. (automatisch) ein eingeschalteter Bogen, bevorzugt ein Aufnahmebogen.
  Beide Module geben ihn an `PraxisherzDaten::auftrag($patient, $text)`; das Feld `abrechnung` des Auftrags ist nur bei Privatversicherten ohne „ja“ oder „nein“ gesetzt, sonst `null`.

## Anzeige am Unterschriftenpad (Fragebogen → Signatur)

Das Pad gehört dem Modul Signatur. Andere Module zeigen dort etwas nur über den Austauschordner `fragebogen_signatur`:
Signatur schreibt `pads.json` (`{"pads": [Namen], "zeit"}`, nur eingerichtete Pads); das Modul legt `pad-qr/<16 Hex>.json` ab
(`{"format": "praxisherz-pad-qr", "version": 1, "praxis", "titel", "host", "bis", "qr": [Zeilen aus 0/1]}`, erst unter Punktnamen, dann umbenennen, 0660).
Der Pad-Dienst benennt ihn in `.laeuft` um, zeigt den QR-Code auf dem ersten freien Pad und löscht den Auftrag danach; keine Patientendaten im Auftrag.
„Vom Pad nehmen“: wartende Aufträge (`.json`) löscht das Modul selbst, für angezeigte legt es `<kennung>.weg` ab; der Pad-Dienst beendet dann die Anzeige.

## Datenschutz-Unterschrift (Fragebogen ↔ Signatur)

Auch eine Unterschrift im Fragebogen zählt als Datenschutz-Unterschrift. Merkmal am Baustein `unterschrift`: `datenschutz` (true|false); fehlt es, zählt der Baustein, wenn seine Frage
„Datenschutz“ enthält (`Boegen::zaehltDatenschutz`). Es steht in Export und Import (`praxisherz-fragebogen`) und geht nie an den Briefkasten. Gezählt wird nur bei geprüftem Patienten; Fragebogen
merkt dauerhaft Prüfwerte und Tag, keine Inhalte. Austausch im Ordner `fragebogen_signatur` (Dateien 0660, erst unter anderem Namen, dann umbenennen, geschrieben nur bei einer Änderung):

- `datenschutz-signatur.json` (Signatur → Fragebogen): `{"format": 1, "monate": 24, "widerrufe": [{"zeit", "nummer", "person"}]}`; `monate` = eingestellte Gültigkeitsdauer (1–120).
- `datenschutz-fragebogen.json` (Fragebogen → Signatur): `{"format": 1, "widerrufe": […]}`.

`nummer` = SHA-256 über `nummer|<Patientennummer>`, `person` = SHA-256 über `person|<Namensteile>|<JJJJ-MM-TT>` (Teile aus `Verzeichnis::namensTeile`, mit Leerzeichen getrennt), '' = nicht bekannt (`Karte::werte` bzw. `Datenschutz::werte`).
Ein Widerruf gilt für jede Unterschrift davor, auch die des anderen Moduls; beide übernehmen ihn in die eigene Datenbank. Fehlt die Signatur, gilt die Unterschrift im Fragebogen ohne Ablauf.
Die Signatur schreibt ihre Datei auch ohne geöffnete Karte (Pad-Dienst, `haken.php datenschutz`). Läuft sie (frische `pads.json`), hat aber noch nichts gemeldet, zeigt der Fragebogen „Datenschutz prüfen“ statt „unterschrieben“.
Wird ein noch nicht abgelegter Bogen von Hand gelöscht, zählt seine Unterschrift nicht mehr; nach der Ablage und nach der Aufbewahrungsfrist bleibt der Stand.

## Link zur Praxisbewertung (Fragebogen → Homepage)

Austauschordner `fragebogen_homepage` (beide Module melden ihn mit `[[exchange]]` an). Fragebogen schreibt `bewertung.json`
(`{"format": 1, "an": true|false, "link": "https://…/b#<Abdruck>.h"}`, erst unter anderem Namen, dann umbenennen, 0660) bei jedem Abgleich, wenn sich
etwas geändert hat. Homepage liest nur, prüft den Link (https, Seite `/b`, Abdruck mit „.h“) und gibt ihn an das WordPress-Plugin. Keine Bewertungen,
keine Schlüssel, keine Patientendaten in diesem Ordner.

## Texte auf der Homepage (Homepage → WordPress-Plugin, ab Plugin 0.12.0)

Teil der unterschriebenen Übertragung an `/praxisherz/v1/hinweise`:

- `texte`: `{Kennung: Text}`, nur Abweichungen vom Standard. Kennungen, Standardtexte, Längen und Arten stehen in `Texte::KATALOG` (Modul) und
  `PRAXISHERZ_TEXTE` (Plugin); ein Test hält beide gleich. Reiner Text, eine Zeile. Das Plugin prüft erneut; Fehlendes und Ungültiges = Standardtext.
  Einwilligungen (Art 2) sind nie leer, der Haken im Formular bleibt immer Pflicht.
- `urlaub_anzeige`: `{"monate": 1–24, "vertretung": true|false}`, Vorgabe für `[praxisherz_urlaube]`. Angaben am Kurzcode gehen vor.
- `kasten`: `{"ziel": CSS-Selektor oder "", "lage": "vor"|"anfang"|"ende"|"nach"}`; fehlt, bis das Modul den Platz kennt.

Die Antwort enthält `kasten` mit dem geltenden Platz; das Modul übernimmt ihn beim ersten Mal (früher in WordPress eingestellt), danach gilt nur Praxisherz.
Beim Trennen und bei einer anderen Adresse vergisst das Modul den Platz; die neue Homepage meldet wieder ihren eigenen.
`auto` in der Antwort (automatische Aktualisierung an/aus) wird nur angezeigt und lässt sich bewusst nicht von außen schalten.

## Erklärungen am Pad (Personal ↔ Signatur)

Austauschordner `personal_signatur` (beide Module melden ihn mit `[[exchange]]` an; Dateien 0660, erst unter anderem Namen, dann umbenennen).

- Personal legt `auftrag/<16 Hex>.json` ab: `{"format": 1, "kennung": "<16 Hex>", "name": "…", "vorname": "…", "nachname": "…", "zeit": 1700000000}`
  und öffnet `/signatur/?personal=<kennung>`. Signatur löst den Auftrag einmal ein (höchstens eine Stunde alt), legt einen Vorgang mit der ersten
  aktiven Vorlage der Art `team` an und löscht die Datei.
- Nach der Unterschrift schreibt Signatur `fertig/<kennung>.pdf` und danach `fertig/<kennung>.json` (`{"format": 1, "kennung": "…",
  "titel": "…", "zeit": …}`). Wohin das PDF gehört (Personalakte oder Person der Lehrpraxis), weiß nur Personal; unbekannte Kennungen verwirft es.
  Nie nach T2med.

## Auskunft am Pad (Verzeichnis der Basis ↔ Signatur)

Unterschrift zu „Wer darf Auskunft bekommen?“ (Praxis → Verzeichnis). Kein Austauschordner, sondern die vorhandenen Verbindungen `arbeitsplatz` und `patienten`.

- Angeboten wird der Weg nur, wenn `signatur/pruefgeraete.json` mindestens ein Pad und `"auskunft": true` enthält (Signatur meldet das nur mit eingeschalteter
  Vorlage der Art `auskunft`) und die Person in der Signatur Vorgänge anlegen darf.
- Die Basis legt `arbeitsplatz/signatur/auskunft-<16 Hex>.json` ab: `{"format": 1, "kennung", "zeit", "patient": {"nummer", "vorname", "nachname", "geburtsdatum"},
  "person": {"name", "verhaeltnis", "umfang": "alles"|"termine", "ab", "bis"}}` (nie die Telefonnummer) und öffnet `/signatur/?auskunft=<kennung>`. Signatur löst den Auftrag einmal ein
  (höchstens eine Stunde alt), löscht die Datei, legt einen Vorgang mit der ersten aktiven Vorlage der Art `auskunft` an (Platzhalter `{{auskunftsperson}}`, `{{verhaeltnis}}`, `{{umfang}}`,
  `{{gueltig}}`) und gibt ihn ans Pad; dieselbe Kennung noch einmal (Seite neu geladen) legt nichts Neues an. Unterschrieben wird nur dort, nie vom PC aus.
- Nach der Unterschrift meldet Signatur das PDF über `\PraxisherzPatienten::melden(['auskunft' => ['kennung' => …]], $pdfPfad)`: zuerst `<name>.pdf`, dann `<name>.json` mit demselben Namen im
  Meldungsordner des Verzeichnisses. Zu wem die Kennung gehört, weiß nur die Basis; angenommen wird sie einmal, nur von der Signatur, höchstens 14 Tage und nicht nach einem Widerruf. Danach geht das PDF
  wie jedes andere Dokument nach T2med.

## Drucker je PC (core_api 20)

Unter Einrichtung → Drucker → Zuordnung steht je Aufgabe ein Drucker für alle PCs (`buero` = Praxisdrucker A4, `bon`, `etikett`). Hat eine Praxis
mehrere, bekommt ein PC unter Einrichtung → Arbeitsplätze seinen eigenen (`core/php/Druckplatz.php`). Die Basis löst das je Anfrage auf, das Modul
muss für einen Druck beim Klick nichts tun: `$k->druckerRollen()`, `$k->bonBreite()` und `$k->etikett()` liefern Drucker und Format des PCs.

**Druckt ein Modul erst später oder im Hintergrund**, merkt es sich mit dem Vorgang den PC, an dem er begonnen hat (`$k->arbeitsplatz()['id'] ?? ''`),
nie einen Drucker „von der letzten Anfrage“:

```php
$k->druckerFuer('bon', $pc);   // Drucker für diesen PC; '' oder unbekannter PC (entfernt, Handy, Tablet) = Drucker für alle
$k->bonBreite($drucker);       // Papierbreite dieses Druckers, ebenso etikett($drucker)
$k->druckerFuerAlle();         // Zuordnung für alle, z. B. für einen gemerkten Rückfall
$k->amDrucker('bon');          // ' auf „Bon-2“' für title und Meldungen; '' solange es nur einen Drucker gibt
$k->druckerStand();            // Inhalt von drucker.json oder null
```

Ohne Anfrage brauchen diese Aufrufe die Verbindung `arbeitsplatz`: Die Basis legt in den Ordner des Moduls `drucker.json` (0644, nur lesen, ersetzt
über eine Zwischendatei, geschrieben gleich beim Speichern der Zuordnung und bei Anfragen an das Modul, nur bei Änderung). **Fehlt die Datei, gibt es nichts zu unterscheiden** (kleine
Praxis) – dann gilt der vom Modul gemerkte Drucker für alle:

```json
{"format": 1, "alle": {"buero": "A4-1", "bon": "Bon-1", "etikett": "", "bonbreite": 80, "etikettformat": {"groesse": "50x25", "dpi": 203}},
 "mehrere": ["buero", "bon"], "drucker": {"Bon-2": {"bonbreite": 58, "etikettformat": {"groesse": "50x25", "dpi": 203}}},
 "pcs": {"<PC>": {"name": "Anmeldung 2", "ip": "192.0.2.22", "bon": "Bon-2", "heute": {"tag": "2027-01-14", "bon": "Bon-1"}}}}
```

- `pcs` enthält nur PCs mit eigenem Drucker. `heute` gilt nur am genannten Tag und geht vor (Mein Konto → „Drucker an diesem PC“). `ip` fehlt, wenn sich
  mehrere PCs eine Adresse teilen.
- Module mit `core_api` unter 20 bekommen im Kopf weiter den Drucker für alle: Sie merken sich ihn für spätere Drucke und würden sonst am PC der letzten Anfrage drucken.
- Im Kopf stehen `alle` (wie oben) und `mehrere` nur, wenn es etwas zu unterscheiden gibt.
- **Nie still woanders drucken:** Ein entfernter Drucker kommt weiter mit seinem Namen zurück; `drucken()` meldet dann „ist in Praxisherz nicht
  eingerichtet“. Diese Meldung anzeigen, nicht auf einen anderen Drucker ausweichen.
- Knöpfe zum Drucken nennen den Drucker im `title` (`amDrucker`); keine Druckerauswahl an jedem Knopf. Für den seltenen Fall gibt es „heute woanders drucken“.

## Hinweise an Arbeitsplätze (Verbindung `arbeitsplatz`, Basis ab 0.22.0-beta.312, Agent ab 2.8.4)

Ein Modul mit `[[connections]] id = "arbeitsplatz"` bekommt in seiner Verbindungsdatei `arbeitsplatz.ordner` (`/var/spool/praxisherz/arbeitsplatz/<modul>`,
gehört dem Modul, Gruppe ph-core darf lesen). Darin legt es je Arbeitsplatz eine Datei `<Arbeitsplatz-ID>.json` ab (atomar ersetzen, kein Verweis);
die Arbeitsplatz-ID ist `$k->arbeitsplatz()['id']`. Die Basis liest sie bei jeder Abfrage des Agents (alle 2 s) und gibt sie nur geprüft weiter.
Einzige Art bisher: `anruf` (Modul Telefon, `lib/telefon-ereignisse`):

```json
{"format": 1, "art": "anruf", "kennung": "<16 Hex>", "zeit": 1700000000, "bis": 1700000900, "nummer": "+4930123456",
 "patienten": [{"nummer": "4711", "name": "Mustermann, Max", "geburtsdatum": "1960-02-01"}],
 "anruf": "<16 Hex>", "telefon": {"lage": "klingelt", "annehmen": true}}
```

- `patienten`: bis 50 Einträge (`Arbeitsplaetze::ANRUF_LISTE`; Datei höchstens 32 KB), in der Reihenfolge der Anzeige; `nummer` = Patientennummer in T2med (ohne führende 0; leer nur mit `oeffnen`), `name` höchstens 60 Zeichen,
  `geburtsdatum` leer oder JJJJ-MM-TT. Ohne Treffer leer: Das Fenster zeigt dann nur die Nummer (nur mit `telefon`).
- Mehr als drei (`ANRUF_MAX`): nur an Agents ab 2.22.0 (`ANRUF_AGENT`), ohne GDT-Sätze, mit `server: true` und je Patient `t2med`. Das Fenster zeigt drei und
  „Alle anzeigen“ (Liste mit Suchfeld); jeder Klick geht mit Kennung und Stelle über das Modul (`akte`, `praxisherz`, unten). Ältere Agents bekommen wie bisher nichts.
- Freiwillig `telefon` (Tischtelefon oder Rechner, der selbst das Telefon ist; nur an Agents ab 2.22.0): `lage` klingelt | gespraech, `annehmen` = „Annehmen am PC“ ist für dieses Telefon
  eingeschaltet (am Rechner als Telefon immer). Mit `telefon` dürfen `patienten` und `nummer` (unterdrückt) leer sein. `anruf` = Prüfwert des Kanals, liest nur das Modul selbst.
- `bis` > jetzt und höchstens 1 h nach `zeit`; das Modul löscht die Datei, sobald das Telefon nicht mehr klingelt bzw. aufgelegt ist.
- Freiwillig `"oeffnen": true` und je Patient `rid` (Nummer im Verzeichnis, liest nur das Modul Telefon selbst): Das Fenster zeigt dann auch „In Praxisherz öffnen“ (unten).
- Freiwillig `"auskunft": "<Name>"` (Nummer gehört nur einer Auskunftsperson, '' = mehreren mit verschiedenen Namen) und je Patient `"umfang": "termine"`: Der Titel heißt dann „Anna Beispiel ruft an für“, am Patienten steht „nur Termine und Rezepte“.
- Freiwillig `"zeile": "<Satz>"` (bis 120 Zeichen): steht klein im Fenster. „Wartet in der Warteschlange“ = noch klingelt hier kein Telefon (dann ohne `telefon`, `patienten` und `nummer` dürfen leer sein), „Wartet: Muster, Eva“ = weiterer
  Anrufer, während der eigene Anruf angezeigt wird. Nur an PCs aus `warteschlange` (unten). `ruf` und `vorher` (gleichbleibende und vorige Kennung) liest nur das Modul. Ältere Agents lassen die Zeile weg.
- Der Agent bekommt `anruf` {kennung, titel, patienten [{text, gdt}], praxisherz} (`praxisherz` nur bei `oeffnen`, `gdt` leer ohne Patientennummer) – den GDT-Satz (6301) baut die Basis, der Agent schreibt ihn nach einem Klick.

## Zuständigkeiten (Basis ab 0.22.0-beta.502)

Wer sich um Impfungen, DMP oder die Abrechnung kümmert, steht unter Einrichtung → Benutzer und Gruppen → Zuständigkeiten (`core/php/Zustaendigkeiten.php`). Module bekommen die Liste mit dem
Kopf `X-Praxisherz-Arbeitsplatz`; ein älteres Praxisherz kennt die Methoden nicht (`method_exists`), core_api ist gleich geblieben:

- `$k->zustaendigkeiten()` = `['liste' => [['id', 'name', 'gruppe', 'personen' (Anmeldenamen), 'vertretung' (Anmeldename oder '')]], 'uebernommen' => bool]` oder null (keine).
- `$k->zustaendigFuer($login, $gruppen)` = Namen der Zuständigkeiten einer Person, einzeln oder über eine Gruppe.
- `$k->zustaendigZeigt()` = Kennungen der Listen, deren Zahl die angemeldete Person schon als Karte sieht (nur für das Modul, dem die Listen gehören): dafür keinen eigenen Hinweis melden.
- Nur Aufgaben bekommt im selben Kopf `zustaendig_karte` `{"karten": [{"name", "vertretung" (bool), "fuer" (Namen der Vertretenen), "zeilen": [{"n", "was", "dazu", "tun", "link", "darf"}]}], "fertig"}`, fertig gerechnet von der Basis. `fertig` = Namen der
  Zuständigkeiten, bei denen heute nichts mehr offen ist, sonst ''.

Austausch im Ordner der Verbindung `arbeitsplatz` (atomar ersetzen, kein Verweis, **nur Zahlen, nie Namen, Nummern oder Diagnosen**):

- `tasks/funktionen.json` (Aufgaben → Basis): `{"format": 1, "funktionen": [{"id", "name", "gruppe", "personen": ["<Anmeldename>"]}], "aufgaben": {"<Kennung>": <Zahl>}}`. Einmal übernommen, die
  Kennungen bleiben (gibt es den Namen in der Basis schon, bekommt er die Kennung aus Aufgaben und deren Personen dazu, bei einer anderen Gruppe auch deren Mitglieder). `aufgaben` zählt Aufgaben und Abläufe und sperrt das
  Löschen, solange Aufgaben installiert ist. Fehlt später eine Kennung, an der noch Aufgaben hängen, behält Aufgaben sie mit ihren Personen.
- `auswertung/zustaendig-listen.json` (Auswertung → Basis): `{"format": 1, "zeit": <Unix>, "marke", "listen": ["<Kennung>"], "zahlen": {"<Kennung>": <Zahl>}}`. `listen` = was es in dieser Praxis gibt (nur das
  steht zur Auswahl), `marke` liest nur das Modul. Kennungen: `dmp-ohne-termin` (einladen), `dmp-versand` (Dokumentation abschicken), `dmp-kandidaten` (ansprechen; steht nur leise dabei: `leise: true` in der Zeile, nie rot), `vorsorge` (Zahlen `vorsorge` und `vorsorge-haut`), `chroniker-kontakt`, `hzv-ohne-kontakt`, `nachmelden`.
  `vorsorge` und `vorsorge-haut` zählen nur, wer noch nicht in den Recall gegeben ist und keinen künftigen Termin hat. **Was nicht gezählt werden kann, weglassen, nie 0 schreiben:** 0 heißt „nichts mehr offen“.
  Die drei DMP-Listen sieht, wer das Recht `dmp` der Auswertung hat (solange das installierte Modul es nicht kennt: `patienten`); sie führen nach `/auswertung/dmp`, `/auswertung/dmp?r=ab` und `/auswertung/dmp?r=kandidaten`.
  Älter als drei Tage gilt nicht. Unbekannte Kennungen übergeht die Basis; Wortlaut, Recht und Adresse stehen in `Zustaendigkeiten::LISTEN|ZAHLEN`.

## Bereiche und Telefon je PC (Basis ab 0.22.0-beta.432, core_api 14)

Bereiche (Empfang, Labor …) führt die Basis unter Einrichtung → Arbeitsplätze → Bereiche; je PC gibt es dort einen Bereich und ein Telefon
(`core/php/Bereiche.php`). Module bekommen beides mit dem Kopf `X-Praxisherz-Arbeitsplatz` (auch ohne erkannten PC):
`$k->bereiche()` = `['liste' => [['id', 'name', 'farbe' 0–20]], 'uebernommen' => bool]` oder null (keine Liste, ältere Basis);
`$k->arbeitsplatz()` liefert zusätzlich `bereich` (Kennung, 0 = keiner), `telefon` (Nebenstelle, '' = keines) und `pruefgeraet`
(`tablet:<Kennung>` | `pad:<Kennung>`, '' = keines; Auswahl „Daten prüfen an“ je PC, auch ohne Bereiche).

Austausch im Ordner der Verbindung `arbeitsplatz` (atomar ersetzen, kein Verweis, keine Patientendaten):

- `tasks/bereiche.json` (Aufgaben → Basis): `{"format": 1, "plaetze": [{"id", "name", "farbe"}], "pcs": {"<PC>": <Bereich>}, "aufgaben": {"<Bereich>": <Zahl>}}`.
  Die Basis übernimmt Arbeitsplätze und PC-Zuordnung einmal mit ihrer Kennung (gleicher Name schon da = ausgelassen) und lässt einen Bereich mit
  Aufgaben nicht löschen. Erst danach (`uebernommen`) übernimmt Aufgaben die Liste der Basis. Neue Bereiche der Basis haben Kennungen ab 1000.
- `telefon/telefone.json` (Telefon → Basis): `{"format": 1, "telefone": [{"nummer", "name"}], "plaetze": {"<PC>": "<Nebenstelle>"}}` – Auswahl für
  den Reiter „PCs“, `plaetze` einmal übernommen. Freiwillig: `"pc_moeglich": true` (ein Rechner kann selbst das Telefon sein), je Telefon `"pc": "<PC>"` (eigene
  Nebenstelle dieses Rechners, nicht in der Auswahl; `-` = frei), `"pc_fehler"` (Text, wenn die Nebenstelle nicht angelegt werden konnte).
- `fragebogen/pruefgeraete.json`, `signatur/pruefgeraete.json` (Modul → Basis, über `PraxisherzDaten::geraeteMelden`): `{"format": 1, "geraete": [{"id", "name"}]}` –
  Tablets (`tablet:…`) bzw. Unterschriftenpads (`pad:…`) für die Auswahl „Daten prüfen an“; bei jeder Änderung der Geräte neu schreiben.
- `tasks/verzeichnis.json` (Basis → Aufgaben, 0644): `{"format": 1, "eintraege": {"<Eintrag>|<Bereich>": {"name", "telefon", "fax", "email", "gruppe"}}}` – feste
  Einträge aus Praxis → Verzeichnis (Lieferanten, Praxen …), **nie Patienten**. So wählt ein Modul Einrichtungen aus, ohne Zugang zum
  Verzeichnis mit den Patienten zu brauchen. Gemerkt wird der Schlüssel; Name und Nummern kommen immer aus der Datei. Neu geschrieben bei der ersten
  Anfrage nach einer Änderung (`FesteEintraege::nachziehen`). Im Formular: `select[data-fest-wahl="name telefon …"]` mit `option[data-fest]` (core.js füllt und sperrt die Felder).
- `tasks/hausbesuche.json` (Basis → Aufgaben, 0644): `{"format": 1, "danach": 2}` – Zahl der offenen Aufgaben für die Anmeldung nach Hausbesuchen, **nie ihr Wortlaut**. Aufgaben zeigt sie in „Mein Tag“
  mit Link auf Praxis → Hausbesuche, nur mit dem Recht „Hausbesuche“ der Basis; abgehakt wird dort.
- **Ausnahme mit Patientendaten, deshalb versiegelt:** `dokumente/besuchsdruck-*` (Ausdrucke für den Hausbesuch, eigener Abschnitt unten).
- `telefon/kontaktliste.json`, `dokumente/kontaktliste.json` (Basis → Modul, 0644, bei jedem Schritt neu): `{"format": 1, "vorgaenge": {"<Kennung>": {"stand": "offen"|"erledigt", "marke": "12.3", "zeit": <Unix>, "wer": "<Name>"}}}` –
  welche Vorgänge des Moduls auf der Liste „Für den nächsten Kontakt“ stehen, **nie Text oder Patient**. `wer` = Person der Praxis, die abgehakt hat (nur bei `erledigt`). Abgehakte stehen 30 Tage darin.
  **Fehlt eine Kennung, steht der Vorgang nicht (mehr) auf der Liste** (gelöscht, zurückgeholt, Patient gelöscht): Was das Modul als „auf der Liste“ führt, kommt dann nach vorn, damit nichts verschwindet; das gilt auch,
  wenn die Datei fehlt. Nicht lesbar oder kein gültiges JSON ⇒ nichts ändern. `marke` ändert sich mit jedem Schritt: Das Modul merkt sich die zuletzt verarbeitete und handelt je Marke einmal
  (sonst würde ein dort wieder geöffneter Vorgang erneut erledigt). Auf `erledigt` kann mit neuer Marke wieder `offen` folgen („Rückgängig“).
  Die Zahl vor dem Punkt in `marke` wächst mit jedem neuen Punkt: Nennt `erledigt` eine kleinere als zuletzt gesehen, wurde nur der neuere Punkt zurückgenommen – dann nichts erledigen.
- `telefon/pc-telefon.json` (Basis → Telefon, 0644): `{"format": 1, "telefone": {"<PC>": "<Nebenstelle>"}}` – alle Zuordnungen; sobald es die Datei
  gibt, gilt nur sie (nicht mehr „@<PC>“ in `plaetze.json` des Moduls).
  Freiwillig `"pc_telefone": {"<PC>": "<Name>"}`: Diese Rechner sind selbst das Telefon („Dieser Rechner ist das Telefon“). Das Modul legt je Rechner eine
  Nebenstelle an bzw. löscht sie wieder; der Kopf `X-Praxisherz-Arbeitsplatz` nennt als `telefon` dann deren Nummer.
  Freiwillig `"ohne_anrufer": ["<PC>", …]`: dort zeigt das Fenster des Agenten keine Anrufer (Haken „Letzte Anrufer“ im Reiter „PCs“, Vorgabe an).
  Freiwillig `"warteschlange": ["<PC>", …]`: dort kommt das Fenster „Anruf“ schon, wenn jemand in die Warteschlange kommt (Haken „ab Warteschlange“, Vorgabe aus).
- `telefon/akte-<16 Hex>.json` (Telefon → Basis, 0660): `{"format": 1, "art": "akte", "platz": "<PC>", "nummer": "<Patientennummer>", "zeit": <Unix-Zeit>}` –
  „Akte öffnen“ aus dem Fenster des Agenten. Die Basis macht beim nächsten Abruf dieses PCs einen GDT-Aufruf daraus und löscht die Datei; nach 60 Sekunden
  verfällt sie. Nur das Modul Telefon, nur für Anrufer seiner Tagesliste. Der Agent selbst bekommt nie eine Patientennummer genannt, nur Namen und Kennungen.

- `kalender/offen-<16 Hex>.json` (Kalender → Basis, 0640): `{"format": 1, "art": "offen", "platz": "<PC>", "nummer": "<Patientennummer>", "zeit": <Unix-Zeit>}` – „Ist da“ geklickt, siehe „Fenster „Offene Ziffern““.
  Nur wenn der Kopf `X-Praxisherz-Arbeitsplatz` `offene_ziffern: true` nennt. Beim nächsten Abruf dieses PCs gelöscht, sonst nach 45 Sekunden mit dem Abruf eines anderen.

Telefonfenster (`POST /starter/telefon`, Kopf `X-Praxisherz-Weg: tel`): `{"action": "fenster", "arbeitsplatz"}` antwortet `{ok, fenster}` – Pfad der Seite, die der Agent nach der
Anmeldung am Rechner einmal öffnet; leer = dieser Rechner ist kein Telefon. Steht am Platz ein Tischtelefon, ist `fenster` leer und `tisch` nennt den Pfad: nur für „Telefon öffnen“ im Menü.
`{"action": "telefon", "was": "annehmen"|"ablehnen"|"auflegen", "id": "<Kennung des Anrufs>", "arbeitsplatz"}` steuert das Telefon dieses Platzes (Tischtelefon oder Telefonfenster) → `{ok}` oder `{error}`. Das Modul geht
von Arbeitsplatz über das zugeordnete Telefon zum laufenden Anruf; Kanalnamen verlassen den Server nie, ein fremder oder beendeter Anruf wird abgelehnt.
Agent ↔ Telefon (`POST /starter/telefon`, Kopf `X-Praxisherz-Weg: tel`): `{"action": "anrufer"}` liefert je Anrufer `akten` (Namen mit Patientennummer, für ältere Agents)
und `patienten` [{name, t2med, pruef}] – gleiche Stellen wie `akten`, danach Patienten ohne Patientennummer (`t2med: false`). `{"action": "akte", "id", "nr", "pruef"}` öffnet T2med,
`{"action": "praxisherz", "id", "nr", "pruef"}` (`id` bei beiden auch die Kennung des klingelnden Anrufs, `nr` = 0 bis 49, dann ohne `pruef`) antwortet `{ok, url}`: ein Link `/telefon/anrufer/oeffnen/<Zufallscode>`, 10 Minuten
gültig (im Pfad, weil die Weiterleitung zur Anmeldung keine Abfrage mitnimmt). `pruef` ist ein Prüfwert je Name: Er bestimmt den Patienten, nicht die Stelle; passt er zu
keinem mehr (Verzeichnis geändert), lehnt der Server ab. Ältere Agents schicken bei `akte` nur die Stelle. Erst dort, nach der Anmeldung, bestimmt der Server das Ziel: die Übersicht des Patienten; ohne Recht auf das Verzeichnis sein offenes Anliegen.

Die Anrufhinweise (`<Arbeitsplatz-ID>.json`, oben) liegen im selben Ordner; beim Start löscht `telefon-ereignisse` nur Dateien mit `"art": "anruf"`.

## Stellen und Bewerbungen (Personal ↔ Homepage)

Austauschordner `homepage_personal` (beide Module melden ihn mit `[[exchange]]` an; Dateien 0660, erst unter anderem Namen, dann umbenennen).
Die Hintergrunddienste beider Module tragen ihn in `ReadWritePaths`.

**Hin: `stellen.json` (Personal → Homepage).** Personal schreibt die Datei, wenn sich etwas geändert hat; Homepage liest nur, prüft jeden Wert und
überträgt bei einer Änderung an WordPress. Nie Namen oder Bewerbungen, belegte Zeiten nur als fehlende Woche.

```json
{"format": 1,
 "stellen": [{"id": 4, "titel": "…", "art": "mfa|wba|arzt|azubi|sonst", "umfang": "voll|teil|voll_teil|minijob|ausbildung", "arbeitszeit": ["FULL_TIME", "PART_TIME"], "stunden": "…",
              "beginn": "JJJJ-MM-TT", "bis": "JJJJ-MM-TT", "seit": "JJJJ-MM-TT", "text": "…", "aufgaben": ["…"], "profil": ["…"], "bieten": ["…"],
              "kontakt": "…", "knopf": "Bewerbung schicken"}],
 "lehre": {"plaetze": [{"art": "famulatur", "titel": "Famulatur", "text": "…", "knopf": "Bewerbung schicken", "zeitraum": "wochen"}],
           "wochen": ["2027-03-01", "2027-03-08"]}}
```

- `stellen`: nur eingeschaltete und nicht abgelaufene, höchstens 20; `beginn` leer = ab sofort, `bis` leer = offen; Listen eine Zeile je Punkt (höchstens 20).
- `lehre.plaetze`: nur eingeschaltete Lehrplätze, Reihenfolge und Werte von `art`: `block`, `famulatur`, `pj` (jede höchstens einmal). `text` bis 3000 Zeichen
  mit `\n`, `knopf` 1–40 Zeichen. Leere Liste = keine Lehrpraxis auf der Homepage. Lehrplätze bekommen kein JobPosting.
- `lehre.wochen`: Montage freier Wochen (Mo–Fr), aufsteigend, höchstens 60, für alle Lehrplätze gleich; leer, wenn kein Lehrplatz eingeschaltet ist. Die
  Anzeige lässt Montage weg, die nicht mehr in der Zukunft liegen.
- `zeitraum`: `wochen` = Auswahl nur aus `lehre.wochen`, in der Zeile „nächste freie Woche ab <erster Montag>“; `text` = freies Feld (höchstens 200 Zeichen),
  in der Zeile „auf Anfrage“ (PJ immer, die anderen, wenn nichts frei ist).

**Zurück: `bewerbung/` (Homepage → Personal).** Je abgeholter Bewerbung erst die PDFs `bewerbung/<16 Hex>-<n>.pdf` (n = 0…2, je höchstens 5 MB, geprüft
auf `%PDF-`), zuletzt `bewerbung/<16 Hex>.json` (höchstens 64 KB), für Stellen und Lehrplätze dasselbe Format:

```json
{"format": 1, "kennung": "<16 Hex>", "platz": "famulatur", "stelle": 0,
 "vorname": "…", "nachname": "…", "email": "…", "telefon": "…", "nachricht": "…",
 "uni": "…", "semester": "…", "adresse": "…", "famulatur": 2, "ziele": "…", "wochen": ["2027-03-01"], "zeitraum": "…",
 "dateien": [{"name": "Lebenslauf.pdf"}]}
```

| Feld | Bedeutung |
|---|---|
| `platz` | `block`, `famulatur`, `pj` = Lehrpraxis; `""` oder fehlend = Bewerbung auf eine Stelle |
| `stelle` | Zahl aus `stellen[].id`; 0 = ohne Stelle (Initiativbewerbung) und bei Lehrplätzen |
| `vorname`, `nachname` | Pflicht, je 60 Zeichen; `email` bis 254 (auch ungültig, dann nur als Vermerk), `telefon` bis 40, `nachricht` bis 4000 (Zeilen mit `\n`) |
| `uni`, `semester`, `adresse` | nur Lehrpraxis: 120, 40 und 200 Zeichen; `uni` Pflicht im Formular, `adresse` mit `\n` |
| `famulatur` | nur `platz = famulatur`: 1–4 = die wievielte, 5 = weitere; sonst 0 oder weglassen (Zahl, kein Text) |
| `ziele` | nur Famulatur und Blockpraktikum: persönliche Ziele, freiwillig, höchstens 1000 Zeichen |
| `wochen` | gewählte Montage (bei `zeitraum = wochen`), sonst `[]`; je Bewerbung höchstens 2 (Blockpraktikum) bzw. 6 (Famulatur), `Lehrpraxis::MAX_WUNSCH`, weitere nur in der Notiz; `zeitraum` = freier Text bis 200 Zeichen, sonst `""` |

| `fach`, `ab` | nur Stellen der Art `wba` und `arzt`, freiwillig: Fachgebiet (80 Zeichen) und gewünschter Beginn als Text (60 Zeichen) |
| `umfang` | wie `fach`: `voll` oder `teil` |
| `monate` | nur `wba`: bisherige Weiterbildung in Monaten, Zahl 0–240; dort gibt es auch `ziele` |

Bei Stellen fehlen die Felder der Lehrpraxis und nicht Ausgefülltes; Personal legt `fach`, `monate`, `ab`, `umfang`, `ziele` in `bewerbungen.angaben` ab und schlägt ein Datum in `ab` beim
Einstellen als Eintritt vor. Personal prüft jeden Wert, übernimmt jede Kennung nur einmal und löscht die Dateien. Lehrbewerbungen
werden eine Person der Lehrpraxis mit den Wochen als Anfrage; nicht mehr freie Wochen stehen in der Notiz (jede Woche einzeln geprüft), bei ausgeschaltetem Lehrplatz alle.
Unbestätigte Anfragen der Homepage nehmen keine freie Woche weg. Ohne Zusage löscht Personal sie nach sechs Monaten (abgesagt, im Archiv oder Wunsch verstrichen), nie bearbeitete ohne Zeitraum nach einem Jahr (gleich bei Anmeldungen aus dem Fragebogen); nach einer Zusage zehn Jahre nach dem Ende des Praktikums. Nach der Übernahme geht auf Wunsch die Eingangsbestätigung hinaus.

**Keine Internetadressen, Verdacht.** In keinem Textfeld sind Internetadressen erlaubt (auch E-Mail-Adressen nur im E-Mail-Feld). Das Formular meldet es am
Feld. Weil sich das im Browser umgehen lässt, prüft Personal nach dem Entschlüsseln noch einmal; Homepage verwirft deswegen nichts, sondern gibt die
Bewerbung unverändert weiter. Personal legt Auffälliges unter „Verdacht“ ab (Internetadresse auch in Dateinamen, Werbewörter, überwiegend fremde Schrift, unmöglicher Name, wortgleich mit einer
früheren), ohne Bestätigung, und löscht es nach 30 Tagen. Die Regeln für Adressen stehen in `PraxisherzPersonal\Verdacht` (`LINK`, `ADRESSE`, `GETRENNT`; gleichlautend in `anfrage.js`, Test);
davor entfernt `Verdacht::hatLink` unsichtbare Zeichen, macht Zeichen in voller Breite normal und aus `[.]`, `(dot)`, `(punkt)` einen Punkt – das Formular genauso; die Beispiele in `modules/personal/tests/links.json` (`links` = abgelehnt, `frei` = erlaubt) gelten für Personal und das Formular.

**In WordPress:** Option `praxisherz_stellen` = `{schluessel, stellen, lehre, praxis}` wie oben (jeder Wert im Plugin noch einmal geprüft). `[praxisherz_stellen]` zeigt Stellen und
darunter die Lehrpraxis (`lehrpraxis="nein"` lässt sie weg), `[praxisherz_lehrpraxis]` nur die Lehrpraxis; Ansichten `?ph_stelle=<id>` und `?ph_platz=<art>`, Formular `#ph-bewerben`.

- Im Browser: zufälliger AES-256-GCM-Schlüssel K je Bewerbung, je PDF eigener IV, Zusatzdaten `praxisherz-bewerbung-datei-v1|<n>`; Angaben + K +
  IVs wie die Online-Anfrage verschlüsselt (Fassung 1/2, Info `praxisherz-bewerbung-v1` bzw. `-v2`, eigenes Schlüsselpaar `bewerbung`). Hochladen
  in Teilen zu höchstens 1 MB an `bewerbung`, `bewerbung/teil`, `bewerbung/fertig`; Abholen über die unterschriebene Route `bewerbungen`.

## Anmeldung zur Lehrpraxis (Personal ↔ Fragebogen)

Austauschordner `fragebogen_personal` (beide Module melden ihn mit `[[exchange]]` an; Dateien 0660, erst unter anderem Namen, dann umbenennen).

- Personal schreibt `freie-wochen.json`, wenn sich etwas geändert hat: `{"format": 1, "tag": "JJJJ-MM-TT", "zeit": 1700000000,
  "wochen": ["JJJJ-MM-TT", …]}` – nur die Montage freier Wochen, nie Namen oder belegte Zeiten. Fragebogen liest nur und setzt die Wochen
  beim Schicken als Antworten in Bausteine der Art Mehrfachauswahl mit `quelle = lehrwochen` ein (höchstens 60).
- Fragebogen schreibt nach dem Ausfüllen `anmeldung/<16 Hex>.json`: `{"format": 1, "zeit": …, "name": "…", "art": "block|famulatur|pj",
  "uni": "…", "semester": "…", "telefon": "…", "email": "…", "adresse": "…", "notiz": "…", "famulatur": 0–5, "ziele": "…", "wochen": ["JJJJ-MM-TT", …]}` (`famulatur`
  und `ziele` wie oben bei der Homepage, aus den Fragen `lpfamu` und `lpziel`; fehlen sie in einem vorhandenen Bogen, ergänzt Fragebogen sie beim Schicken; `adresse` seit
  Fragebogen beta.69, bis 200 Zeichen, Zeilen mit `\n`). Name und Anschrift kommen aus dem Bogen (`lpname`, `lpadr`); die Praxis gibt beim Schicken
  nur die E-Mail-Adresse an, ein Geburtsdatum gibt es nicht (der Briefkasten bekommt im Bogen `ohne_geb: true` und fragt nicht danach).
  Fragebogen meldet gleich nach dem Eingang. Personal prüft jeden Wert, legt Person und Zeiträume im Stand „Anfrage“ an und löscht die Datei.

## „Können Sie einspringen?“ (Personal ↔ Fragebogen)

Im selben Ordner `fragebogen_personal`; nur, wenn die Praxis das Fragen einschaltet (Personal → Einstellungen → Dienstplan). Nie steht darin, wer gefragt ist (nur Nummer oder Adresse) oder wer fehlt.

- Fragebogen schreibt bei jedem Abgleich `einspringen-bereit.json`: `{"format": 1, "zeit": …, "sms": true, "mail": true}`, solange ein Briefkasten eingerichtet ist. Älter als zehn Minuten oder ohne den
  Weg: Personal verschickt selbst, ohne Link; die Person antwortet dann in Praxisherz.
- Personal legt `einspringen/<16 Hex>.json` ab: `{"format": 1, "kennung", "per": "sms|mail", "an", "wann": "Mi 23.12., 8:00–12:00 Uhr, Empfang", "praxis", "bis": <Ende des Dienstes>, "betreff", "text"}`,
  `text` mit `{{link}}`. Fragebogen löscht die Datei, bevor es verschickt (jeder Auftrag nur einmal); Personal nimmt eine noch liegende beim Zurückziehen
  weg, ebenso nach zehn Minuten ohne Stand (dann „nicht verschickt“). Unbrauchbare Aufträge meldet Fragebogen mit `"ok": false`. Weiter als 95 Tage voraus geht die Frage ohne Link hinaus.
- Fragebogen legt eine Einladung ohne Geburtsdatum an (Spalte `vertretung` = `{"einspringen": "<kennung>"}`, in keiner Liste) und schreibt `einspringen-antwort/<kennung>.stand.json` `{"format": 1, "kennung",
  "zeit", "ok", "meldung"}`, nach der Antwort `einspringen-antwort/<kennung>.antwort.json` `{"format": 1, "kennung", "zeit", "ja": true}`. Personal liest und löscht beide. Eine Zusage trägt nie von selbst ein.

## Kurzfragebögen vor Rückruf oder Termin (Telefon ↔ Fragebogen)

Austauschordner `fragebogen_telefon` (beide Module melden ihn mit `[[exchange]]` an; Dateien 0660, erst unter anderem Namen, dann umbenennen). Das Telefon bietet am
Anliegen „Kurzfragebogen schicken“ an, Fragebogen verschickt und meldet zurück. **Angaben zum Patienten und Antworten stehen im Ordner nie im Klartext**, offen sind nur Kennungen und Zeiten.

- Fragebogen schreibt `kurzboegen.json`: `{"format": 1, "boegen": [{"id": 12, "titel": "Rückenschmerzen", "symbol": "knochen", "ab": 18}], "schluessel": "<Base64, 32 Byte>", "zeit": …}` – nur
  eingeschaltete Bögen mit `kurzbogen: true`, `ab` = Mindestalter, `schluessel` = öffentlicher Schlüssel (`sodium_crypto_box`). Leer ohne Briefkasten oder SMS; Bögen, die auch den Patienten warnen, fehlen, solange der Briefkasten zu alt ist (`Fachbaustein::AB_STOPP`). Alle zehn Minuten neu; das Telefon
  nimmt die Liste höchstens eine Stunde alt.
- Telefon legt `telefon-schluessel.pem` (öffentlicher Schlüssel der Anliegen) und je Auftrag `auftraege/<32 Hex>.json` ab: `{"format": 1, "anliegen": "<Kennung>", "ab": …, "box": "<Base64>"}`.
  `box` = `sodium_crypto_box_seal` über `{auftrag, anliegen, bogen, name, geburtsdatum (JJJJ-MM-TT), nummer, geschlecht, telefon (+49…), wer}`. Vor `ab` rührt Fragebogen die Datei nicht an
  („Rückgängig“ = löschen), danach beansprucht es sie durch Umbenennen in `.nehme`: Ein Auftrag geht höchstens einmal hinaus, nach zwei Stunden gar nicht mehr.
- Fragebogen schreibt `antworten/<32 Hex Auftrag>-<6 Hex>.json.enc` (Format 2 wie die Anliegen der Homepage, AAD `praxisherz-vorgang-v2`):
  `{"format": 1, "auftrag", "anliegen", "stand": "da|pruefen|fehler|abgelaufen|zurueck", "zeit", "titel", "einladung", "warn": ["…"], "zeilen": [{"frage", "text", "hinweis": true}], "achtung": true, "grund": "…"}`.
  `pruefen` = Geburtsdatum passt nicht (ohne Antworten; `achtung` = es sind Warnzeichen darin), danach folgt nach der Freigabe `da`; auch nach `abgelaufen` kann `da` noch kommen. Dasselbe darf
  zweimal ankommen. Das Telefon löscht die Datei nach der Übernahme; Titel und Antworten liegen dort verschlüsselt am Anliegen.
- Felder am Bogen: `kurzbogen: true`, `link_tage` (1–90, gilt, wenn kürzer als die Einstellung). Am Baustein: `stopp` = `112` | `heute` (nur bei Warnzeichen; der Briefkasten bekommt
  `stopp: {"art": …, "bei": [Antworten]}` und zeigt den Hinweis sofort beim Antippen, ab Briefkasten 0.1.0-beta.29), an einer Antwort einer Mehrfachauswahl `allein: true` („Nichts davon“ wählt die anderen ab).
- Stufe je hervorgehobener Antwort (`arzt: true`) eines Warnzeichens: ohne Angabe warnt sie Patient (mit `stopp`) und Praxis, `praxis: true` nur die Praxis (dort rot und dringend wie jedes Warnzeichen),
  `still: true` ist nur ein Hinweis (weder `warn` noch Meldung an den Patienten). Beides zugleich gilt als `praxis`. Ohne `stopp` am Baustein warnt die ganze Frage nur die Praxis, auch bei Ja/Nein.
  Die Stufen stehen in der Export-Datei des Bogens, der Briefkasten bekommt sie nie.

## Fragebogen zum Termin (Fragebogen ↔ Kalender)

Austauschordner `fragebogen_kalender`, dasselbe Verfahren wie bei den Kurzfragebögen am Anliegen (`Kurzbogen::fuerKalender`), mit drei Unterschieden:
`kurzboegen.json` enthält **alle** eingeschalteten Bögen; `anliegen` ist die Kennung des Termins (32 Hex); Antworten sind eine sealed box (Base64) mit dem öffentlichen
X25519-Schlüssel aus `antwort-schluessel` (Base64, schreibt der Kalender) statt des RSA-Schlüssels des Telefons. Aufträge gehen
nach „Rückgängig“ (`ab`) hinaus; wird der Termin vorher abgesagt, nimmt der Kalender den Auftrag weg.

- **`kann`** in `kurzboegen.json` (Fragebogen ab beta.121): `["neutral", "aenderungen"]`. Fehlt ein Wert, schickt der Kalender das nicht und zeigt „Bitte das Modul Fragebogen aktualisieren.“
- **`labor`** in `kurzboegen.json` und in `kann`: Nummern der eingeschalteten Bögen mit Zusatzwerten zur Blutabnahme. Nur daran erkennt der Kalender den Bogen, nie am Namen.
  Die Antwort (`da`, nie bei `pruefen`) trägt dann `labor`: `{stand, anlass: {id, name}, versicherung: "kasse|hzv|privat|andere|", pakete: [{id, name, rechnung: "praxis|labor", preis_cents}], frei}`. `pakete` leer = „Nein, danke“;
  `preis_cents` ist der Betrag, den der Patient gelesen hat; `stand` gehört zur Liste der Kasse (Abschnitt „Zusatzwerte zur Blutabnahme“). Ein Wunsch, kein Vertrag. Der Kalender prüft jede Angabe und speichert sie verschlüsselt je Termin
  (`laborwuensche`, feste `kennung`, `fassung` steigt mit jeder neuen Antwort).
- **`ergaenzen: true`** im Auftrag (nur mit `ergaenzen` in `kann`): Der Patient hatte den Bogen schon. Die SMS fragt neutral, ob er etwas ergänzen möchte; im Bogen steht, dass nur die neue Antwort gilt. Ein noch offener Link wird vorher zurückgezogen.
- **`neutral: true`** im versiegelten Teil des Auftrags: Die Nummer ist nicht beim Patienten hinterlegt, die SMS nennt nur Praxis und Link, nie Titel oder Namen. Bei Erstvorstellungen von der Homepage immer, auch wenn es den
  Patienten hier schon gibt; sonst sähe man der SMS an, wer Patient ist.
- **`selbst: true`** im Auftrag: Name, Geburtsdatum und Nummer hat jemand bei der Buchung selbst angegeben (Homepage, Telefonmenü). Ist die Nummer nicht beim Patienten hinterlegt, wartet der ausgefüllte Bogen im Modul Fragebogen unter
  „Ohne Patient“ (`FesteLinks::warten`): keine Ablage, keine Meldung an Verzeichnis oder Kasse, bis das Team zuordnet. Dem Kalender meldet es trotzdem `da` mit den Antworten, bei anderem Geburtsdatum `pruefen`. Fehlt das Feld, bleibt alles wie bisher.
- **`aenderungen/<32 Hex>.json`** `{format: 1, auftrag, box}` (Kalender → Fragebogen), `box` = sealed box mit dem `schluessel` aus `kurzboegen.json`, Inhalt `{auftrag, art, einladung}`; `einladung` ist die Kennung aus der Antwort oder leer.
  `art: "zurueck"` = Termin abgesagt, ein noch nicht ausgefüllter Link gilt nicht mehr (Ausgefülltes bleibt). `art: "patient"` mit `nummer, name, geburtsdatum` = der Patient steht jetzt fest; ergänzt wird nur eine fehlende Nummer bei
  gleichem Geburtsdatum. Fremdes und Unlesbares wird verworfen, zweimal Angekommenes ändert nichts.

**Nur ein Link, für eine Einladung** (Fragebogen ab beta.122, Kalender ab beta.16): Der Kalender holt den Link und gibt ihn dem Recall mit; das Modul Fragebogen verschickt nichts.

- **`link`** in `kurzboegen.json`: Nummern der Bögen, für die es das gibt. Leer ohne Briefkasten oder mit „Code per SMS für jeden Fragebogen“ (der Code bräuchte eine zweite SMS).
- **Auftrag** zusätzlich im versiegelten Teil: `boegen: [8, 9]` (höchstens 6, ein gemeinsamer Link; geht auch ohne `nur_link`), `nur_link: true`, `titel: "neutral"`, `gilt_bis: "JJJJ-MM-TT"` (höchstens 118 Tage). `telefon` darf dann leer sein.
  `anliegen` ist die Kennung der Einladung, solange es keinen Termin gibt.
- **`titel: "neutral"`:** Nachricht und Seite des Patienten nennen nur „Fragebogen zu Ihrem Kontrolltermin“, nie die Namen der Bögen. Auch der Briefkasten kennt nur diesen Titel; er braucht keine neue Fassung.
- **Antwort `bereit`:** `{stand: "bereit", link: "https://…", gilt: <Unix>, titel, einladung}`. Danach wie immer `da`, `pruefen`, `abgelaufen`, `zurueck`; mehrere Bögen melden sich einmal gemeinsam.

## Termin am Anliegen (Telefon ↔ Kalender)

Austauschordner `kalender_telefon` (beide Module melden ihn mit `[[exchange]]` an; Dateien 0660, erst unter anderem Namen, dann umbenennen). Die Zeit gehört dem Kalender, nur er vergibt.
Am Anliegen zeigt das Telefon freie Zeiten; vergeben wird nur nach einem Klick. **Angaben zum Patienten stehen im Ordner nie im Klartext**, und der Browser bekommt nur einen Code.

**Browser:** `Praxisherz.modul(ziel, modul, marke)` (`core.js`) spricht ein anderes Modul mit dessen eigener CSRF-Marke an; `modul` und `marke` sind die eigenen. Antwort `null` = die Person darf es nicht
öffnen, sonst `{pfad, schicken(weg, daten, {leise, frist})}`. Ein Fehler trägt `message`, `status`, `daten` und `unklar` (= der Schritt kann trotzdem geschehen sein; dann nachfragen, nie einfach wiederholen).

1. **Freie Zeiten:** `POST /kalender/patient-karte` mit `nur: "angebot"` → `angebot` `{art, name, dauer, zeiten: [{beginn, uhr, nah, wann}], termine: [{wann, name, link}], sms, platz, seite}`. `sms` = Text, der hinausginge, mit `platz` an der
   Stelle der Zeit. `null` = keine Terminzeiten. Hat die Praxis mehrere Terminarten mit Zeiten, steht zusätzlich `arten` (höchstens acht) mit
   `{art, name, dauer, zeiten, sms}` je Terminart; oben gilt die erste.
2. **Übergabe:** Das Telefon legt nach dem Klick (`POST /telefon/termin-uebergabe`) `uebergabe/<Name>.json` ab: `{"v": 1, "daten": "<Base64: Nonce + secretbox>"}`. Der Browser bekommt `code` (32 Hex) und `kennung`.
   Name = `generichash('praxisherz-termin-v1|datei', code, 16)`, Schlüssel = `generichash('praxisherz-termin-v1|schluessel', code)`, `code` jeweils als Bytes. Inhalt: `{zeit, login, vorgang, kennung, fuer, patient
   {nummer, vorname, nachname, geburtsdatum}, handy, weg: sms|mail|keine, stimmt, anlass, rezept, au}`. Gilt 120 Sekunden, einmal, nur für dieselbe Person. `fuer` ist vom Telefon verschlüsselt; der Kalender reicht es nur zurück.
   Hat sich am Anliegen etwas geändert (Patient, Weg der SMS, erledigt, beim Arzt), lehnt das Telefon mit 409 ab.
3. **Vergeben:** `POST /kalender/anliegen` (Recht `kalender`), JSON mit `aktion`:

| `aktion` | dazu | Antwort |
|---|---|---|
| `vergeben` | `code`, `art`, `beginn`, `stimmt` (Klick bestätigt die Nummer), `zweiter` (Rückfrage „Zweiter Termin?“ beantwortet) | `{stand, termin, beginn, wann, sms, rueck, link, grund}` |
| `stand` | `kennung`, `code` | dasselbe, `stand: "unbekannt"` = nichts vergeben; der `code` gilt danach nicht mehr, eine verspätete Anfrage vergibt also nichts. Für verlorene Antworten |
| `zurueck` | `termin` | `{stand: "zurueck"}`; nimmt Termin und SMS zusammen zurück oder gar nichts |
| `andere` | `code` | `{seite}` = „Termin vergeben“ mit übernommenen Angaben; in der Adresse steht nur eine Kennung |
| `da` | | `{da}` = Terminzeiten eingetragen |

   Fehler `{error, weg}`: 409 = Zeit nicht mehr frei, 422 mit `weg: true` = am Anliegen gibt es schon einen Termin; 422 sonst = es hat sich etwas geändert (Code abgelaufen, der Patient hat inzwischen einen Termin): Angebot neu laden.
   Die Regeln für die SMS setzt der Kalender selbst durch (`PraxisherzPatienten::seine`, `darfNennen`); `weg` und `stimmt` können sie nur enger machen.
4. **Stand:** Der Kalender schreibt je Anliegen `termine/<Kennung des Anliegens>.json`: `{"format": 1, "fassung", "vorgang", "termin", "beginn", "stand": "gebucht|verlegt|abgesagt|zurueck",
   "sms": "wartet|gesendet|fehler|keine", "wer", "zeit", "fuer"}`, ohne Patient, Terminart und Anlass. Fehlt die Datei oder ist sie veraltet, holt es der nächste Aufruf oder der Pflege-Dienst nach.
   Das Telefon liest sie bei jedem Blick auf die Liste und **glaubt nur ihr, nie dem Browser**. Es zählt nur eine höhere `fassung`. Weiß der Patient Bescheid (`sms` wartet oder gesendet), erledigt es das Anliegen,
   aber nur einmal je Termin; `zurueck` öffnet es wieder, außer jemand hat es inzwischen bewegt. Das Telefon löscht die Dateien nicht; mit dem Termin löscht sie der Kalender.
   Freiwillig `still: true` (nur bei abgesagt oder zurueck): Der Kalender benachrichtigt den Patienten selbst oder führt ihn auf seiner Telefonliste. Das Telefon vermerkt es im Verlauf und öffnet das Anliegen nicht wieder.
5. **„Patient wählt selbst“ am Anliegen:** `POST /kalender/anliegen` mit `aktion: "link"` (`code`, `art`, `stimmt`) → `{stand: "link", bis, wann_bis, sms, rueck, grund}`, mit `aktion: "link-zurueck"` (`vorgang`) zieht den offenen Link zurück.
   Der Kalender schreibt `links/<Kennung des Anliegens>.json`: `{"format": 1, "fassung", "vorgang", "stand": "wartet|offen|gebucht|abgelaufen|fehler|zurueck|erledigt", "bis", "sms", "wer", "zeit", "fuer"}`, ohne Patient, Terminart und Code.
   Solange der Link gilt, steht das Anliegen auf Wiedervorlage; läuft er ab oder kommt er nicht an, steht es wieder unter „Neu“.

## Akuttermin am Telefon und weitere Terminarten im Telefonmenü

Wer anruft, bucht nach der Taste „Termin“ selbst (Vorgabe aus, je Terminart einzeln). **Der Kalender allein vergibt; das Telefon kennt nur gehaltene Zeiten.** Austausch in `kalender_telefon/menue`; Dateien 0660, geschrieben wird in
einem Zug (`.tmp`, dann umbenennen), höchstens 4 KB (`bereit.json`, `arten.json` 20 KB). Unbrauchbares gilt als nicht da; das Telefon nimmt dann auf wie bisher. Gemeinsame Prüfdatei beider Module: `tests/menue-beispiel.json`.

| Datei | schreibt | Inhalt |
| --- | --- | --- |
| `schluessel.json` | Kalender | `{"format": 1, "pk"}`: öffentlicher Schlüssel (X25519, base64url) |
| `bereit.json` | Kalender | `{"format": 1, "an", "termintage", "ansagen": ["1-0620", …]}`: nur zum Akuttermin (Wochentag 1–7, Minute des Tages). Ihr Alter ist das Lebenszeichen für alle Terminarten: älter als 45 s = nicht fragen |
| `arten.json` | Kalender | nur da, wenn außer dem Akuttermin eine Terminart eingeschaltet ist: `{"format": 1, "arten": [{"nr", "name", "akut", "tage", "uhren"}]}`, höchstens vier, die Reihenfolge ist die der Tasten. `nr` = feste Nummer der Terminart, `name` bis 40 Zeichen, `tage` = so weit voraus, `uhren` = Minuten des Tages, vierstellig („0620“ = 10:20 Uhr). Der Akuttermin steht mit `akut: true` und leeren `uhren` darin |
| `telefon.json` | Telefon | `{"format": 1, "zeit", "stand"}`, jede Minute: `ok`, `ki` oder der Grund, warum nicht gebucht werden kann. Mit `arten.json` zusätzlich `arten`: Nummern der Terminarten, deren Ansagen gesprochen sind; nur diese nennt das Menü |
| `auftraege/<32 Hex>.json` | Telefon | versiegelt (X25519, HKDF-SHA-256, ChaCha20-Poly1305), AAD `praxisherz-menue-v1|auftrag|<Name>`. Klartext `{"format": 1, "art", "anruf", "zeit", "bis", …}` mit `art` = `halten` (`nummer`, freiwillig `terminart` = `nr` aus `arten.json`; ohne sie der Akuttermin), `buchen` (`nr` = Wahl 1–3, `nummer`, `vorgang`), `wunsch` (nach der Buchung: `nummer`, `vorgang`, `au: true` = braucht eine Krankschreibung; gilt 300 s) oder `loslassen`. Auf `wunsch` und `loslassen` kommt keine Antwort |
| `antworten/<32 Hex>.json` | Kalender | `{"format": 1, "auftrag", "stand"}` mit `frei` (`zeiten`: `[{"nr", "beginn"}]`, höchstens drei), `voll`, `gebucht` (`beginn`, `sms`) oder `weg`. Nannte der Auftrag eine `terminart`, nennt die Antwort `frei` dieselbe; sonst bietet das Telefon nichts an |
| `patient/<Vorgang>.json` | Telefon | versiegelt, AAD `praxisherz-menue-v1|patient|<Vorgang>`: wessen Termin es ist, sobald jemand das Anliegen zugeordnet hat |

- Eine unbekannte, ausgeschaltete oder volle Terminart und jede Grenze heißen `voll`: Nach außen klingt alles gleich. „Gebucht“ sagt das Telefon nur nach einer gelesenen Antwort mit der gewählten Zeit.
- **Ansagen:** Gesprochen wird nur, was fehlt oder dessen Wortlaut oder Stimme sich geändert hat. `stand.json` im Ordner der Ansagen merkt je Name `da` (Stimme und Satz), `satz` (nur der Satz) und `weg` (seit wann nicht mehr gebraucht; gelöscht nach 60 Tagen,
  über 600 Dateien die ältesten früher). Passt `satz` nicht mehr, z. B. nach dem Umbenennen, fehlt die Terminart im Menü, bis ihr neuer Name gesprochen ist.
- Die Marke am Anruf (`_kienzlefon.akut` in `call.json`) nennt mit `art` den Namen der Terminart; ohne `art` war es der Akuttermin. `krank: true` steht nur da, wenn der Anrufer nach der Buchung eine Krankschreibung wünschte.
- **Krankschreibung:** nur beim Akuttermin und freiwillig. Der Kalender vermerkt `au_fragen` („AU-Wunsch erfragen“) nur an dem Termin, den dieser Anruf mit dieser Nummer gebucht hat. Ein älterer Kalender verwirft `wunsch`; die Buchung gilt immer. Fehlt die Ansage `akut_krank`, fragt das Telefon nicht danach.

## Erinnerungsanruf (Kalender ↔ Telefon)

Das Telefon ruft Patienten vor dem Termin automatisch an (Vorgabe aus). **Der Kalender entscheidet, wen, wann und wie oft; das Telefon wählt und spricht nur.** Austausch in `kalender_telefon/ansage`; Dateien 0660, geschrieben wird in einem Zug (`.tmp`, dann umbenannt).

| Datei | von | Inhalt |
|---|---|---|
| `schluessel.json` | Kalender | `{"format": 1, "pk"}`: X25519, dasselbe Schlüsselpaar wie im Telefonmenü |
| `bereit.json` | Kalender | `{"format": 1, "an", "ansagen": ["morgen-0630", "1-0480"], "arten": {"<Kennung>": "<Name>"}}`. `ansagen`: morgen bzw. Wochentag 1–5 und Minute des Tages; `arten` nur, wenn Nachrichten die Terminart nennen dürfen. Geschrieben nur bei Änderungen |
| `telefon.json` | Telefon | `{"format": 1, "stand": "ok|ablauf|stimme|leitung|ansagen", "bereit", "fehlt": [], "telefone": [{"nummer", "name"}]}`. `bereit` = SHA-256 der `bereit.json`, auf die sich das bezieht: Passt es nicht, wird nicht angerufen. `fehlt` = Uhrzeiten ohne Ansage. Älter als 30 Minuten gilt sie nicht |
| `ruf.json` | Kalender | `{"format": 1, "ruf": "<32 Hex>", "bis"}`: Ein Anruf ist fällig. Das Telefon sieht jede Minute nach und beginnt jede Kennung höchstens einmal |
| `auftraege/<32 Hex>.json` | Telefon | versiegelt wie im Telefonmenü, AAD `praxisherz-menue-v1|ansage|<Name>`; Klartext `{"format": 1, "art", "ruf", "zeit", "k", …}`, `k` = Schlüssel für die Antwort (32 Byte, base64url), nur einmal benutzt |
| `antworten/<32 Hex>.json` | Kalender | `{"format": 1, "auftrag", "nonce", "ct"}`: ChaCha20-Poly1305 mit `k`, AAD `praxisherz-menue-v1|antwort|<Name>` |

Fragen in dieser Reihenfolge; jede gilt 10 Sekunden (`ende` 300) und wird höchstens einmal beantwortet, die Datei ist vorher gelöscht:

1. `wen` → `{"stand": "anrufen", "nummer", "intern"}` oder `weg`. Der Kalender prüft dabei alles noch einmal. Ab hier zählt der Versuch.
2. `geburt` mit `geburt` (TTMMJJJJ) → `ok` mit `ansage` und `art`, `falsch` oder nach dem dritten Mal `schluss`. Vorher erfährt das Telefon nichts zum Termin.
3. `wahl` mit `wahl` 1 (kommt), 2 (anderer Termin), 3 (absagen), 9 (keine Anrufe mehr) → `ok` oder `weg`. Nur nach `ok` sagt das Telefon, dass es geklappt hat.
4. `ende` mit `ausgang` `nicht_da|still|falsch|belegt|fehler`, ohne Antwort. `belegt` zählt nicht als Versuch.

Bei `intern: true` (Probeanruf) ist `nummer` ein eigenes Telefon, der Termin erfunden. Offen steht im Ordner nie, wer angerufen wird oder wann sein Termin ist.

## Akuttermin online (Kalender ↔ Homepage ↔ WordPress-Plugin, Plugin ab 0.16.0)

Patienten nehmen auf der Homepage selbst einen Akuttermin und sagen ihn ab. **Grundsatz: Wem die Zeit gehört, der vergibt sie.** Der Kalender sperrt eine Zeit bei sich,
bevor er sie anbietet; danach entscheidet nur das Plugin „frei oder nicht“, mit einer Datenbank, die jede Zeit genau einmal hergibt. Will die Praxis die Zeit zurück, lässt
sie sie im nächsten Angebot weg; steht sie danach nicht unter `buchungen`, gehört sie wieder der Praxis. Das Plugin kennt keine Angaben zur Person, nur Geheimtext.
Plugin: Routen, Tabellen, Seiten. Modul Homepage (`src/Termine.php`): Bote. Modul Kalender (`src/Online.php`): Angebot, Übernahme, SMS.

**Eine Zeit** heißt `platz` = `<Beginn in Sekunden>.<laufende Nummer>` (`^[0-9]{9,11}\.[0-9]{1,12}$`, höchstens 24 Zeichen, nie wiederverwendet) und belegt 1 bis 100
**Kästchen** (`zellen`, je `^[A-Za-z0-9._:-]{1,32}$`, zum Beispiel `<Spalte>.<Zeit>`). Überlappende Zeiten teilen sich Kästchen; gebucht wird immer alles oder nichts.
**Eine Buchung oder Absage** heißt `buchung` = 32 Hexzeichen, zufällig im Browser gebildet. Alle Zeitangaben sind Unix-Sekunden, `lauf` und `folge` Millisekunden.

### Praxisserver → Plugin: `POST /?rest_route=/praxisherz/v1/termine`

Unterschrieben wie die Mitteilungen (HMAC und Ed25519, Route `termine`), höchstens 256 KB. Ohne gemerkten Signaturschlüssel oder ohne sodium gibt es kein Angebot.

```json
{"zeit": 1799740000, "format": 1, "lauf": 1799740000123, "folge": 1799739990000, "gilt": 900, "buchen": true, "zeigen": true,
 "schluessel": "<öffentlicher Schlüssel „termin“, Base64>",
 "angebot": [{"platz": "1799745900.17", "beginn": 1799745900, "ende": 1799746200, "bis": 1799745000, "zellen": ["2.1799745900"]}],
 "texte": {"anlaesse": [{"id": 3, "name": "Fieber", "symbol": "thermometer", "woerter": ["temperatur"]}], "notfall": ["atemnot"], "krise": [], "rezept": [], "ueberweisung": [],
           "hinweis": "", "telefon": "030 23125100"},
 "quittung": ["<buchung>"], "frei": ["<buchung>"]}
```

| Feld | Bedeutung |
|---|---|
| `lauf` | Uhrzeit dieses Laufs; muss größer sein als beim letzten angenommenen Lauf. So kann eine verspätete Übertragung nie ein neueres Angebot überschreiben. |
| `folge` | Fassung des Angebots im Kalender; gleich oder größer als zuletzt. Beide dürfen höchstens einen Tag in der Zukunft liegen. |
| `gilt` | so lange gilt das Angebot ohne neuen Lauf (60 bis 900 s). Danach bietet die Homepage nichts mehr an. |
| `buchen` | `false` = angehalten: keine Zeiten, Buchen antwortet „zu“. Absagen geht weiter. |
| `zeigen` | freiwillig, Vorgabe `true`: Kachel und Seite sichtbar (auch angehalten, dann „Bitte rufen Sie uns an“). `false` = Akuttermin ganz ausgeblendet. |
| `angebot` | **vollständig**, ersetzt das vorige; höchstens 200 Zeiten, höchstens 15 Tage voraus. `bis` = so lange buchbar (Vorlauf schon abgezogen, nie nach `beginn`). Eine einzige ungültige Zeit lässt die ganze Übertragung scheitern. |
| `texte` | Anlässe (höchstens 40, je 40 Wörter; `symbol` = Name aus der Tabelle in `anfrage.js`, sonst ohne) und Wortlisten (je 200, bis 60 Zeichen, mehrere Wörter = alle müssen vorkommen). Notfallzeile, 112, 116 117 und die Nummer der Telefonseelsorge stehen fest im Plugin. `hinweis` steht im orangen Kasten und in der Bestätigung (leer = „Nur für akute Beschwerden, keine anderen Anliegen.“). |
| `quittung` | Pakete, die sicher gespeichert sind: Das Plugin löscht den Geheimtext, die Zeit bleibt belegt. Darf wiederholt werden, höchstens 500 je Lauf. |
| `frei` | Buchungen, deren Zeit wieder vergeben werden darf (abgesagt, abgelehnt). Die Zeile der Buchung bleibt, damit eine verspätete Wiederholung nicht neu bucht. |

Alles geschieht in **einem** Schritt der Datenbank. Antwort (HTTP 200):

```json
{"ok": true, "lauf": 1799740000123, "folge": 1799739990000, "vorher": 1799739900000, "tabellen": true, "schluessel": "<SHA-256 des Schlüssels>", "signatur": "bekannt",
 "plugin": "0.16.0", "uhr": 1799740001, "buchungen": [{"buchung": "…", "platz": "1799745900.17"}],
 "pakete": [{"buchung": "…", "platz": "1799745900.17", "eingang": 1799739995, "v": 2, "epk": "…", "kem": "…", "iv": "…", "ct": "…"}], "mehr": false}
```

- `buchungen`: alle Buchungen, die gerade Kästchen belegen, bis einen Tag nach dem Termin. **Eine Zeit gilt erst als geholt, wenn dieser Lauf mit `ok` beantwortet ist, sie im Angebot fehlte und
  hier nicht steht.** Nach einem Fehler oder ohne Antwort gilt nichts als geholt (das Plugin kann den Lauf trotzdem ausgeführt haben): einfach den nächsten Lauf mit neuem `lauf` schicken.
- `pakete`: noch nicht quittierte Buchungen und Absagen (`platz` leer), höchstens 20, älteste zuerst; `mehr` = gleich noch ein Lauf. Ohne Quittung kommen sie wieder.
- `vorher`: `folge` vor diesem Lauf (0 = noch keine). Kleiner als die zuletzt bestätigte ⇒ der Webspace wurde auf einen alten Stand zurückgesetzt: anhalten, bis ein Mensch geprüft hat.
- `ok: false` heißt immer: **nichts geändert.** `grund` und `message` nennen, warum: `signatur` (kein sodium oder kein gemerkter Signaturschlüssel), `tabellen` (Tabellen lassen sich nicht anlegen oder
  sind nicht InnoDB; dazu `tabellen: false`. Nach einer schon bestätigten `folge` wie ein zurückgesetzter Webspace behandeln), `alt` (mit `lauf` und `folge` des vorhandenen Stands), `stoerung`
  (Datenbank, HTTP 503), `format` (HTTP 422). Falsche Unterschrift oder Uhrzeit: HTTP 403 wie bei den anderen Routen.

`Homepage::rest()` liefert bei `ok: false` nur die Meldung für Fehlercodes; für `grund`, `lauf` und `folge` muss die Gegenseite die Antwort selbst lesen.

### Browser → Plugin (öffentlich, ohne Cookies, nie im Zwischenspeicher)

- `GET …/termin/frei` → `{ok, buchen, zeiten: [{platz, beginn, ende}], schluessel, anlaesse, notfall, krise, rezept, ueberweisung, hinweis, telefon, jetzt}`. `zeiten` nur, wenn eingeschaltet, das Angebot gilt,
  `bis` nicht vorbei und kein Kästchen belegt ist; `buchen` ist dann `true`. `schluessel` steht immer da, weil Absagen auch angehalten geht. Der Text der Einwilligung steht im Formular
  (`af_einwilligung`, einstellbar unter Texte), nicht hier.
- `GET …/anfrage/ticket` wie bei der Online-Anfrage (Ticket, Mindestzeit 4 s, 2 Stunden gültig, Rechenaufgabe, einmal).
- `POST …/termin` für **Buchung und Absage**: `{ticket, zahl, webseite, buchung, platz, v, epk, kem, iv, ct}`, höchstens 32 KB; `platz` leer = Absage; `ct` genau 8208 Byte.
  Antwort **immer HTTP 200**: `{"ok":true}`, `{"ok":false,"grund":"weg"}` (nur: diese Zeit ist nicht mehr buchbar) oder `{"ok":false,"grund":"zu"}` (Störung, angehalten, Ticket abgelehnt, zu viele Versuche).
  Dieselbe `buchung` mit demselben `platz` bekommt immer wieder `ok`, auch ohne gültiges Ticket. Gefülltes Fangfeld `webseite`: scheinbar `ok`.
- Grenzen, getrennt von Anfragen und Bewerbungen: je Anschluss 5 in der Stunde und 10 am Tag (Buchung und Absage zusammen, Vergebliches zählt nicht), alle zusammen 120 Buchungen und davon getrennt 120 Absagen in der Stunde,
  höchstens 500 nicht abgeholte Zeilen.

**Nach außen nie ein Prüfergebnis:** Ob jemand bekannt ist, das Geburtsdatum stimmt, schon ein Termin besteht oder ein Absagecode gilt, weiß das Plugin nicht. Alles Weitere entscheidet der
Praxisserver und antwortet nur an die Handynummer.

### Verschlüsselung

Verfahren der Online-Anfrage (X25519 + ML-KEM-768 „PHQ1“, sonst P-256), eigenes Schlüsselpaar `Anfragen::schluessel($k, 'termin')`, Info `praxisherz-termin-v1` bzw. `praxisherz-termin-v2`.
Der Klartext ist immer genau 8192 Byte lang (Feld `fuell`), damit niemand Buchung, Absage oder eine Krankschreibung an der Länge erkennt. Öffnen: `Anfragen::entschluesseln($paket, $geheim, 'praxisherz-termin-v1', 'praxisherz-termin-v2')`.

```json
{"art": "buchung", "buchung": "…", "platz": "1799745900.17", "vorname": "Max", "nachname": "Mustermann", "geburtsdatum": "1970-04-01", "handy": "+491701234567", "fuer": "selbst",
 "anlaesse": [3], "text": "Husten seit gestern", "beratung": true, "rezept": false, "au": {"ab": "2027-01-12", "tage": 3}, "einwilligung": true, "erinnern": true, "fuell": "   …"}
{"art": "absage", "buchung": "…", "code": "<22 Zeichen base64url>", "fuell": "   …"}
```

Ab Plugin 0.20.0, Anmelden am Eingang (Seite `/?pa#<Code des Aushangs>`), gleicher Weg wie die Absage (`platz` leer): `{"art": "da", "buchung": "…", "code": "<22 Zeichen base64url>", "nachname": "…", "geburtsdatum": "JJJJ-MM-TT", "fuell": "   …"}`.
Die Antwort sagt nie, ob es einen Termin gibt. `texte.sprachen: true` (Kalender → Plugin → `termin/frei`) schaltet die Sprachwahl über den Terminformularen ein; übersetzt wird nur im Browser, das Paket bleibt deutsch.

`erinnern` (freiwillig, ab Plugin 0.25.0) ist die Antwort auf „Möchten Sie per SMS an den Termin erinnert werden?“; fehlt es, hat der Patient nicht geantwortet oder wurde nicht gefragt. Gefragt wird nur, wenn die Terminart in `soll.json` `erinnern` (Tage vorher, 1 bis 29) trägt.
`fuer` ist `selbst`, `kind` oder `andere`; `au` ist `null` oder `ab` (höchstens drei Tage vor dem Termintag) und `tage` 1 bis 14. `buchung` und `platz` stehen auch im Klartext: **Der Praxisserver muss alles
erneut prüfen** und vergleicht beide mit den offenen Feldern; passen sie nicht, gilt das Paket als unlesbar. Vorgesehen, aber noch nirgends angeboten: `art` `verschieben` (bis dahin ablehnen).

### Im Plugin

- Tabellen `<Präfix>praxisherz_termin` (`buchung`, `platz`, `paket`, `eingang`, `bis`) und `<Präfix>praxisherz_termin_zelle` (`zelle` einmalig, `buchung`, `bis`), beide InnoDB. Sie entstehen bei der ersten
  Übertragung an `termine` (nach einer Selbstaktualisierung läuft kein Aktivierungshaken). Die Zeile mit 32 Nullen hält den Stand; Buchen liest ihn mit Lesesperre, der Abgleich mit Schreibsperre.
- Gelöscht wird einen Tag nach dem Termin, nicht Abgeholtes sechs Tage später, Absagen nach sieben Tagen; beim Löschen des Plugins beide Tabellen.
- Oberfläche: Kachel „Ich bin akut krank“ im Fenster der Online-Anfrage, Kurzcode `[praxisherz_termin]`, Absage-Seite `https://www.example.org/?pt#<Code>`. Der Code steht hinter `#` und kommt so nie
  in Adressen oder Protokolle des Webservers. Die Seite nennt weder Tag noch Uhrzeit noch, ob es den Termin gibt.
- Denselben Link bekommt die SMS zu Terminen, die das Team vergibt oder verlegt (`Absagelink` im Kalender, Schalter unter Online buchen, Vorgabe an). Der Kalender schreibt `soll.json` deshalb auch bei ausgeschalteter
  Online-Buchung, dann mit `buchen: false, zeigen: false` und leerem Angebot. Dafür braucht es Plugin 0.17.0: Es gibt das Ticket für die Absage-Seite auch ohne Akuttermin und Online-Anfrage aus.
- Kachel mit dem Link zur Terminbuchung (`termin` der Online-Anfrage): bleibt neben dem Akuttermin stehen und heißt dort „Andere Termine“, solange `af_termin` bzw. `af_termin_klein` dem Standardtext entsprechen
  (`Texte::NEBEN_AKUT`, gleich im Plugin). Sie hängt nicht am Angebot. Beim Kurzcode `[praxisherz_termin]` steht derselbe Link bei Schritt 1 und bei „Bitte rufen Sie uns an“.
- Direktlinks `https://www.example.org/?anfrage=akut` und `?anfrage=kontakt` (`direktlink()` in `anfrage.js`): öffnen das Fenster beim Akuttermin wie ein Tippen auf die Kachel bzw. beim Anliegen „Sonstiges“, ohne
  Fenster geht es zum Kurzcode auf der Seite. Gibt es das Ziel nicht, erscheint die Auswahl; ohne Online-Anfrage bleibt `kontakt` auf der normalen Seite. Danach nimmt das Skript den Parameter aus der Adresse.
  Der Server wertet ihn nie aus (Seiten-Zwischenspeicher). Praxisherz zeigt die Adressen nur, wenn sie etwas öffnen (`Ansicht::direktKarte`); nie weitere Angaben in diese Adresse aufnehmen.
- Tests: `modules/homepage/tests/termin-plugin.php` (echte MariaDB über `mariadb.sh`), `termin.test.js`, `tests/browser/test_termin_homepage.py`.

### Seite hinter dem Link der Termin-SMS (Plugin ab 0.18.0)

Feste Beispiele für beide Seiten: `modules/homepage/tests/termin-link-beispiel.json`.

- **Ein Code für alle Termine eines Zettels (Plugin ab 0.26.0):** `<Adresse>/?pt#<Code><Zeit><Nummer>.<Code><Zeit><Nummer>…`, zwei bis acht Teile mit Punkt dazwischen, jeder so wie im einzelnen Link, nie mit `n`. Die Seite fragt zuerst
  „Welchen Termin?“; danach ist alles wie beim einzelnen Link, und jede Handlung schickt genau einen Code. Für den Praxisserver ändert sich nichts. Der Kalender baut ihn nur, wenn das gemeldete Plugin neu genug ist (`Aenderlink::PLUGIN_ALLE`).
  Vergangene Termine stehen nicht zur Wahl. Welche noch gelten, weiß die Seite nicht. Beispiel: `alle` in der Beispieldatei.
- **Link:** `<Adresse>/?pt#<Code 22><Zeit 3><Nummer 1>[n]`, Alphabet `A–Z a–z 0–9 - _`. Zeit = `((beginn − 1735689600) / 300) mod 262144`, höchste Stelle zuerst; Nummer = öffentliche Nummer der Terminart (1–63, 0 = unbekannt);
  `n` = Die Praxis hat abgesagt, bitte neue Zeit wählen. Er steht nur in `Aenderlink` (Kalender). Den langen Link bekommt nur ein Plugin, das mindestens 0.18.0 meldet; ältere zeigen damit eine gelungene Absage, die nie ankommt.
  Hinter dem Link steht nie ein Satzzeichen. Mit 22 Zeichen kommt weiter die bisherige Absageseite; vom abgeschnittenen Link zählt der Code.
- **`texte` (Kalender → Plugin)** zusätzlich: `nr` (Nummer des Akuttermins), `neu` (so viele Tage nach einem abgesagten Termin darf eine neue Zeit gewählt werden, 0–14), `vermerk` (Satz zu kurzfristigen Änderungen) und
  `regeln` je Nummer: `v` = darf verschieben, `bis` = Minuten vorher, `warn` = darunter erst nachfragen, `text` = eigener Warntext, `vor` = Vorbereitung, `a` = die Praxis ruft an. Der Name einer Terminart steht nie darin.
- **Paket „verschieben“:** `{"art": "verschieben", "buchung", "platz", "code", "von"}`, für den Webspace eine gewöhnliche Buchung. `von` = Beginn aus dem Link. Dasselbe Paket gilt für die neue Zeit nach einer Absage der Praxis.
- **Entschieden wird im Kalender** (`Verschieben::annehmen`): Code unbekannt ⇒ Zeit still wieder frei. Beginn, Regel und Frist stimmen ⇒ neuer Termin, erst dann wird der alte frei, neue SMS. Sonst bleibt der alte, und es kommt die SMS
  mit dem gültigen Termin. Nach außen kommt immer dieselbe Antwort; die Seite fragt nie, ob es einen Termin gibt.

### Weitere Terminarten, Frage vor der Buchung und Terminlink (Plugin ab 0.19.0)

Beispielwerte, gegen die Kalender und Plugin prüfen: `modules/homepage/tests/terminart-beispiel.json`.

- **`soll.json` freiwillig dazu**, nur wenn die Homepage ein Plugin ab 0.19.0 meldet; ohne weitere Terminart fehlen die Felder ganz: `arten` `[{nr, alle, name, anruf, hinweis, frage, angebot}]` (höchstens 20; `alle: false` = nur mit Terminlink, dann ohne Name,
  Hinweis und Frage), `links` `[{h, nr, ab, bis, ende}]` (höchstens 300; `ende` freiwillig, Plugin ab 0.23.0: Zeiten ab diesem Augenblick zeigt der Link nicht und nimmt sie nicht an; ältere Plugins übergehen das Feld) und `texte.frage` (Akuttermin). `frage` = `null` oder `{text, richtig: "ja"|"nein", hinweis}`. `angebot` enthält weiter nur den Akuttermin. Zusammen höchstens 300 weitere Zeiten (240 für
  alle, 60 nur mit Link), jede Zeit nur einmal. `zeigen` betrifft nur die Kachel des Akuttermins, `buchen: false` hält alles an.
- **Terminlink:** `<Adresse>/?pb#<Code 22>`. Der Browser schickt `wert = sha256hex("praxisherz-terminlink-v1|" + Code)`, im Angebot steht `h = sha256hex(wert)`; weder Webspace noch Datenbank kennen den Code. Ein Link bucht genau einmal (Kästchen `l.<30 Zeichen von h>`).
  Einen benutzten Link nimmt der Kalender gleich aus `links`.
- **Wege:** `GET termin/frei` zusätzlich mit `frage` und `arten` (nur `alle: true`). `POST termin/link` `{link: wert}` antwortet immer mit HTTP 200 und denselben Feldern `{ok, zeiten, anruf, bis, schluessel, telefon, jetzt}`; unbekannt, abgelaufen und benutzt sehen gleich aus.
- **Paket über einen Link:** `{"art": "buchung", "buchung", "platz", "link": "<Code>"}`, ohne Angaben zur Person. Das Plugin prüft nur das offene Feld `link`; den Code im verschlüsselten Paket prüft der Kalender. Passt er nicht, wird die Buchung nicht abgewiesen,
  sondern steht unter „Bitte klären“. Welche Terminart gebucht wurde, ergibt sich immer aus `platz`.
- Die Antwort auf die Frage bleibt im Browser des Patienten; der Kalender erfährt sie nicht.

### Neue Patienten, Besuch im Quartal, Versicherung (Plugin ab 0.22.0)

- **`arten[]` freiwillig dazu**, nur was eine Rolle spielt: `neu: true` (Kachel „Ich bin neu in der Praxis“, `?anfrage=neu`), `bogen: true` (danach kann ein Fragebogen kommen), `besuch` `erst|zweit`, `zweit_ab` (1 bis 90 Tage, −1 = ab dem
  nächsten Quartal), `zweit_wen` und `versicherung` `gesetzlich|privat` (HZV zählt als gesetzlich). Ältere Plugins übergehen die Felder. Dringende Terminarten haben sie nie.
- **`GET termin/frei`** nennt dieselben Felder; gerechnet wird im Browser. Beispiele, gegen die Browser und Kalender prüfen: `modules/homepage/tests/besuch-beispiel.json`.
- **Paket** freiwillig mit `besuch` `ja|nein` („in diesem Quartal schon bei uns“) und `versicherung` `gesetzlich|privat`, nur wenn gefragt wurde. Der Kalender vergleicht die gebuchte Zeit mit dieser Angabe, nie die Angabe mit Verzeichnis oder
  Terminen nach außen. Passt es nicht, gilt der Termin trotzdem und steht für das Team unter „Bitte klären“.

### Austauschordner `homepage_kalender` (Module Homepage und Kalender)

Dateien 0660, erst mit Endung `.neu` schreiben, dann umbenennen.

- `soll.json` (Kalender → Homepage), ohne Patientendaten: `{format, zeit, folge, buchen, zeigen, angebot, texte, quittung, frei, dienst}`; `zeit` = Lebenszeichen mindestens jede Minute, `zeigen` = Kachel zeigen (auch angehalten), `dienst` = öffentlicher
  Schlüssel des Kalenders. Älter als 10 Minuten ⇒ die Homepage überträgt `buchen: false` und ein leeres Angebot.
- `ist.json` (Homepage → Kalender): `{zeit, ok, meldung, folge, lauf, gilt_bis, buchungen, tabellen, signatur, plugin, zurueckgesetzt, adresse, folge_dort}`; `zeit` = letzter gelungener Lauf, `folge` = bestätigte Fassung des Kalenders (nach einem Fehler,
  einer verlorenen Antwort oder ohne Lebenszeichen des Kalenders unverändert), `folge_dort` = höchste Fassung, die das Plugin kennt; der Kalender zählt darüber weiter. `zurueckgesetzt` = Lauf, bei dem dort ein älterer Stand lag
  als schon bestätigt: Der Kalender hält die Online-Buchung an, bis jemand geprüft hat. Bis dahin gilt keine Zeit als geholt (dort kann eine noch nicht abgeholte Buchung verloren sein).
- Ging die Uhr des Praxisservers zeitweise weit vor, lehnt das Plugin `lauf` und `folge` ab (mehr als einen Tag in der Zukunft). Beide Module zählen dann von der richtigen Uhrzeit neu, immer über dem Stand des Plugins.
- `frei` bleibt in `soll.json` bis zwei Tage nach dem Termin: So lange hält das Plugin die Zeit belegt. Kommt ein schon übernommenes Paket später noch einmal, wird es wieder quittiert, nie ein zweites Mal eingetragen.
- `eingang/<buchung>.json` (Homepage → Kalender): `{format, buchung, platz, eingang, lesbar, daten}`; `daten` = Base64 von `sodium_crypto_box_seal(Klartext, dienst)`. Das Modul Homepage entschlüsselt nur im
  Arbeitsspeicher und protokolliert nichts davon; der Kalender löscht die Datei, wenn der Termin gespeichert ist.

**Reihenfolge je Lauf:** Homepage legt erst die Eingänge ab, dann `ist.json`; der Kalender übernimmt den Eingang, wertet `ist.json` aus und quittiert erst danach. Bricht etwas an einer Stelle ab, kommt dasselbe noch einmal;
die Kennung `buchung` macht es unschädlich. Kann das Modul Homepage ein Paket vorübergehend nicht öffnen, bleibt es auf dem Webspace; beschädigte gehen als `lesbar: false` weiter, die Zeit bleibt gesperrt.
Dienste: `praxisherz-homepage-termine` (Marke `termine.an`, neue Fassung sofort, sonst alle 20 s) und `praxisherz-kalender-online` (Marke `online.an`). Die SMS gehen über den Nachrichten-Ausgang des Kalenders, alle im
Zwei-Minuten-Takt mit 0 bis 60 Sekunden Zufall. Tests: `modules/homepage/tests/termin.php` (ganzer Weg, verlorene Antworten, zurückgesetzter Webspace, beide Dienste), `modules/kalender/tests/online.php`, `online_gleich.php`,
`tests/browser/test_termin_ablauf.py`.

## Zahlen der Praxisbewertung (Fragebogen → QM)

Austauschordner `fragebogen_qm` (beide Module melden ihn mit `[[exchange]]` an). Fragebogen schreibt `befragung.json` bei jedem Abgleich, wenn sich etwas
geändert hat (erst unter anderem Namen, dann umbenennen, 0660); das QM liest nur und prüft jeden Wert:

```json
{"format": 1, "an": true, "stand": "JJJJ-MM-TT", "fragen": [{"id": "gesamt", "text": "…"}],
 "zeit": {"30": {"anzahl": 21, "schnitt": 3.4, "vor": 3.3, "texte": 3, "quellen": {"tablet": 12, "aushang": 5, "homepage": 2, "link": 2},
                 "fragen": {"gesamt": {"n": 21, "schnitt": 3.6, "verteilung": [14, 5, 2, 0]}}}, "90": {}, "365": {}, "alle": {}},
 "quartale": [{"q": "2026-4", "anzahl": 52, "schnitt": 3.4, "fragen": {"gesamt": {"n": 52, "schnitt": 3.6}}}]}
```

`fragen` = nur Fragen mit vier Gesichtern; `schnitt` 1–4 (4 = sehr zufrieden) oder `null`; `verteilung` = Anzahl für 4, 3, 2, 1; `vor` = Durchschnitt des
gleich langen Zeitraums davor; `texte` = nur die Anzahl der Anmerkungen; höchstens die letzten 8 Quartale. **Nur Summen:** keine einzelnen Bewertungen,
keine Anmerkungen, keine Schlüssel in diesem Ordner. Ziele und Maßnahmen liegen nur im QM.

## Messdaten der Kühlschränke (Dokumente ↔ QM)

Austauschordner `dokumente_qm` (beide Module melden ihn mit `[[exchange]]` an). Dateien 0660, erst unter anderem Namen schreiben, dann umbenennen. Keine
Patientendaten. Fehlt eines der Module oder ist es älter, bleibt der Postabruf, wie er ist.

- **QM → Dokumente** `absender.json`: `{"format": 1, "zeit": 1798000000, "absender": ["bericht@example.org"]}` – Adressen, von denen die Messgeräte
  schicken (am Kühlschrank eingetragen). QM schreibt sie bei Änderungen und frischt `zeit` auf; älter als 60 Tage gilt sie nicht mehr.
- **Dokumente → QM** je E-Mail dieser Absender mit CSV- oder PDF-Anhang `mail-<JJJJMMTT_HHMMSS>-<12 hex>.json` (zuletzt geschrieben) und die Anhänge
  `mail-…-<nr>.csv|pdf` (je höchstens 7 MB):

```json
{"format": 1, "von": "bericht@example.org", "betreff": "Tagesbericht", "zeit": 1798000000, "bestaetigt": "ja",
 "dateien": [{"datei": "mail-20261223_070500-0a1b2c3d4e5f-0.csv", "name": "werte.csv", "art": "csv"}], "zu_gross": [], "andere": []}
```

  `bestaetigt` = Urteil des eigenen Mailservers über den Absender (`ja`, `nein`, leer = keine Angabe); bei `nein` fragt QM nach, statt einzulesen.
  `zu_gross` und `andere` (Format, das QM nicht liest) nennen nur die Namen der Anhänge. Aus so einer Nachricht entsteht weder ein Dokument noch ein
  Anliegen; Nachrichten desselben Absenders ohne Anhang und alle anderen Absender laufen wie immer. Nimmt QM nichts an, bleibt die Nachricht im Postfach
  und kommt beim nächsten Abruf wieder. QM liest beim Öffnen der Seite und bei jeder Abfrage der Hinweise ein und löscht die Dateien danach.
- **Dokumente → QM** `stand.json`: `{"format": 1, "postfach": true, "zeit": 1798000000}` – ob ein E-Mail-Postfach eingeschaltet ist und wann es zuletzt
  gelungen abgerufen wurde (nur für die Anzeige „E-Mail-Empfang“).

## Rechnungsversand laut Patient (Fragebogen → Kasse, Signatur → Kasse)

Seit Basis 0.22.0-beta.359 geht derselbe Wunsch zusätzlich ins Patientenverzeichnis der Basis (Abschnitt „Patientenverzeichnis“); die Kasse
liest zuerst dort und nimmt diesen Austausch nur noch für Patienten ohne Wunsch im Verzeichnis.

Austauschordner `fragebogen_kasse` (beide Module melden ihn mit `[[exchange]]` an). Hat eine Auswahlfrage des Fragebogens die Bedeutung
„Rechnungsversand“ (Baustein-Feld `versand`: je Antwort `post`, `postdup`, `emailsms`, `emailgeb`, `email` oder leer; Feld `vorwahl` = Nummer der vorbelegten Antwort), schreibt der Fragebogen nach dem Ausfüllen – bei
falschem Geburtsdatum erst nach der Freigabe durch die Praxis – `versand/<16 Hex>.json` (erst unter anderem Namen, dann umbenennen, 0660):

```json
{"format": 1, "name": "Max Mustermann", "geburtsdatum": "1975-01-01", "zeit": 1796554800,
 "weg": "mail", "duplikat": false, "email": "max@example.org", "handy": "0170 1234567", "passwort": "sms"}
```

`weg` = `post` oder `mail`; `duplikat` nur bei `post`; `email` und `handy` dürfen leer sein; `passwort` (freiwillig, nur bei `mail`) = `sms` oder `birthdate`: so hat der Patient den Passwortweg gewählt, die Kasse nimmt ihn statt ihrer Einstellung (fehlt das Feld, gilt die Einstellung). Die Kasse liest die Dateien beim Laden der
Rechnungsliste und vor dem Sammelversand, prüft jeden Wert, speichert die Wahl als Voreinstellung des Patienten (Prüfwert aus Namensteilen und
Geburtsdatum, Kontakt verschlüsselt, Quelle „fragebogen“) und **löscht die Datei**. „E-Mail“ ohne gültige Adresse wird nicht übernommen. Eine
spätere Wahl von Hand in der Kasse ersetzt die des Patienten und umgekehrt (die jüngste gilt). Mehr als Name, Geburtsdatum, Weg und Kontakt steht
nie in diesem Ordner.

Das Modul Signatur schreibt dieselben Dateien nach `versand/` im Austauschordner `kasse_signatur`, wenn eine Einzelauswahl des Dokuments die
Bedeutung „Rechnungsversand“ hat (Baustein-Feld `versand`) – nach der Unterschrift am Pad und nur, wenn der Vorgang Name und Geburtsdatum kennt.
Die Kasse liest beide Ordner gleich und vermerkt als Quelle „signatur“.

## Zusatzwerte zur Blutabnahme (Kasse → Fragebogen)

Austauschordner `fragebogen_kasse`, Datei `labor.json` (0660, erst unter anderem Namen, dann umbenennen; schreibt nur die Kasse, nur bei Änderungen, `Laboranlaesse::listeSchreiben`). Nie Patienten, nie Ziffern.

```json
{"format": 1, "stand": "0123456789abcdef",
 "anlaesse": [{"id": "gu", "name": "Gesundheitsuntersuchung", "pakete": ["gu-plus", "vitamin-d"], "frei": true}],
 "pakete": [{"id": "gu-plus", "name": "GU plus", "satz": "…", "enthaelt": "GPT, GGT, …", "hinweis": "", "rechnung": "praxis", "preis_cents": 3150, "alter_von": null, "alter_bis": null, "geschlecht": "", "gespraech": false}],
 "dazu": {"kasse": 0, "hzv": 0, "privat": 1492, "andere": 1492},
 "dazu_was": {"privat": "Beratung und Blutabnahme", "andere": "Beratung und Blutabnahme"}, "texte": {"nein": "Nein, danke"}}
```

- `enthaelt` = alle Werte des Pakets für den Patienten, abgekürzt, ohne Ziffern (`Laborpakete::enthaelt`); leer oder fehlend = nichts anzeigen.
- Nur Eingeschaltetes, Preise fertig gerechnet (`Laborpakete::auswahl` ist die einzige Rechenstelle). `rechnung: "labor"` = Richtwert, das Labor stellt die Rechnung; dieser Betrag steht nie in einer Summe.
- `dazu` = Beratung und Blutabnahme je Versicherung in Cent, `dazu_was` = was davon berechnet wird (`Beratung`, `Blutabnahme` oder `Beratung und Blutabnahme`; nur Versicherungen mit Betrag; fehlt es bei einem Betrag, gilt beides). `stand` = Prüfwert des Inhalts. Kennungen ändern sich nie.
- Der Fragebogen ersetzt damit beim Anlegen einer Einladung den Baustein mit `quelle: "labor"` durch fertige Fragen für Alter und Geschlecht. Fehlt die Datei, bleiben zwei freie Fragen (Grund, bestimmter Wert).

## Laborauftrag am Termin (Kalender ↔ Kasse, Vertrag über Signatur)

Austauschordner `kalender_kasse`. Der Kalender führt den Wunsch am Termin, die Kasse rechnet (`Laborpakete::auswahl`), lässt unterschreiben und kassiert. Alle Dateien 0660, erst unter anderem Namen, dann umbenennen.
Fehlt ein Modul, gibt es am Termin nur „Blut abgenommen“, ohne Zusatzwerte.

| Datei | schreibt | Inhalt |
|---|---|---|
| `schluessel` | Kasse | öffentlicher X25519-Schlüssel (Base64); der geheime Teil liegt verschlüsselt in ihrer Datenbank |
| `labor.json` | Kasse | wie im Abschnitt davor, dazu nur für das Team: `anlaesse[].kasse` (freier Text für die Laborliste), `werte` = `[{ziffer, name, preis_cents}]` (Basislabor), `versicherungen` = `{Kennung: Name}` |
| `wunsch/<32 Hex>.json` | Kalender | `{"format": 1, "kennung", "fassung", "pruef", "box"}`; `box` = Base64 einer versiegelten Box für `schluessel` |
| `stand/<32 Hex>.json` | Kasse | `{"format": 1, "kennung", "fassung", "vertrag": "offen|unterschrieben", "zahlung": "offen|laeuft|bezahlt|rechnung|keine", "am"}` |

In der `box`:

```json
{"kennung": "<32 Hex>", "fassung": 1, "gilt": true, "termin": {"id": 7, "tag": "2027-01-14", "uhr": "08:20"}, "abgenommen": 0,
 "patient": {"nummer": "4711", "vorname": "Max", "nachname": "Mustermann", "geburtsdatum": "1970-04-01", "geschlecht": "m"},
 "versicherung": "hzv", "pakete": [{"id": "gu-plus", "name": "GU plus", "preis_cents": 3150}], "werte": ["3560"],
 "laborwerte": [{"name": "Zink", "preis_cents": null}], "gespraech": false, "ohne": false}
```

- `kennung` gehört zum Wunsch und bleibt beim Verlegen. `fassung` steigt mit jeder Änderung der Auswahl; der Kalender übernimmt einen Stand nur zur selben Fassung, die Kasse kassiert nur mit der Fassung, die auf dem Bildschirm steht.
- `preis_cents` am Paket = Preis, den der Patient gelesen hat, `null` = vom Team dazugenommen. `werte` = Ziffern des Basislabors (Rechnung der Praxis), `laborwerte` = freie Namen (Rechnung vom Labor, Preis freiwillig). `abgenommen` = Unixzeit, 0 = noch nicht.
- `pruef` ändert sich mit jedem neuen Inhalt; die Kasse liest eine Datei nur, wenn er neu ist. `{"gilt": false}` (abgesagt, anderer Patient) trägt keine Angaben; die Kasse löscht diese Datei nach dem Lesen. Eine Zahlung storniert sie nie von selbst.
  Ist dann nichts bezahlt oder berechnet, löscht sie Name, Auswahl und Angebote sofort, sonst alles 90 Tage nach dem Termin. Vor Vertrag und Zahlung liest sie die Datei dieses Auftrags selbst noch einmal.
- `ohne: true` = bewusst ohne die Zusatzwerte abgenommen: Die Kasse nimmt dann weder Vertrag noch Zahlung an. „Doch angefordert“ am Termin setzt es zurück, gleiche Fassung.
- `zahlung: "keine"` = Nur das Labor stellt eine Rechnung. `laeuft` = Karte am Terminal. `rechnung` = Rechnung gedruckt, noch offen. Bei `laeuft`, `bezahlt` und `rechnung` sperrt der Kalender die Auswahl.
- Offen im Ordner stehen nur Kennung, Fassung und Stand: nie Name, Werte, Grund oder Beträge.

**Seite der Kasse:** `/kasse/?labor=<Kennung>` öffnet Vertrag, Blutabnahme und Zahlung zu diesem Auftrag. Merkmale der Übersicht (`PraxisherzKarte::merkmal`) dürfen dorthin verlinken.

**Vertrag:** Die Kasse gibt Signatur in der Übergabe `#uebergabe=<base64url-JSON>` neben `leistungen` (Posten der Praxis, darf leer sein) das Feld `labor` = `{"id": "<32 Hex>", "werte": [{"name", "preis": Cent|null|0}]}`; 0 = schon enthalten. Beide Listen höchstens 60 Zeilen, darüber lehnt die Kasse ab, statt zu kürzen.
`id` steht für genau dieses Angebot mit seinen Preisen. Signatur nimmt dafür nur Vorlagen mit dem Platzhalter `{{laborwerte}}` und meldet nach der Unterschrift `vertrag/<16 Hex>.json` (nächster Abschnitt) mit einer einzigen Leistung
`{"id": "<id des Angebots>", "name": "Zusätzliche Laborwerte", "code": "labor"}`. Nennt er einen anderen Betrag als das Angebot, zählt er nicht. Ein solcher Vertrag gilt nie für Leistungen aus dem Katalog der Kasse. Ändert sich die Auswahl, entsteht ein neues Angebot, das neu zu unterschreiben ist.

## Leistungen und Verträge (Kasse → Signatur und Fragebogen, zurück zur Kasse)

Austauschordner `kasse_signatur` und `fragebogen_kasse`, beide Richtungen gleich aufgebaut. Alle Dateien erst unter anderem Namen schreiben, dann
umbenennen, 0660. Fehlt ein Modul (der Ordner ist nicht da) oder schreibt eine ältere Fassung nichts, geht alles weiter wie ohne diesen Austausch.

**„An die Kasse“ aus Sono:** Die Kasse legt dieselbe Leistungsliste auch in `kasse_sono`. Sono öffnet `/kasse/?leistung=<32 Hex>[,<32 Hex>…]` (höchstens 10) im selben Tab: Die
Leistungen sind für den Patienten des Tabs einmal angehakt, kassiert wird erst nach dem Klick dort. Ein anderes Modul kann denselben Weg nehmen.

**Leistungsliste** `leistungen.json` (schreibt nur die Kasse, bei jeder Änderung des Katalogs; ohne Preise, ohne Patienten):

```json
{"format": 1, "leistungen": [{"id": "0123456789abcdef0123456789abcdef", "name": "Reiseimpfung", "code": "5855"}]}
```

`id` = Kennung der Leistung im Katalog dieser Kasse, `code` = GOÄ-Ziffer oder leer. Signatur bietet die Liste im Editor je Vorlage an, der Fragebogen am
Baustein Unterschrift. Frühere Freitexte an Vorlagen der Signatur („5855, Reiseimpfung“) gelten weiter; sie zählen als Leistung, wenn genau eine Leistung
der Liste so heißt oder diese Ziffer hat.

**Unterschriebener Vertrag** `vertrag/<16 Hex>.json` (schreiben Signatur und Fragebogen nach der Unterschrift; die Kasse liest und löscht):

```json
{"format": 1, "name": "Max Mustermann", "geburtsdatum": "1975-01-01", "nummer": "4711", "am": 1796554800, "titel": "IGeL-Vertrag",
 "betrag": 4500, "leistungen": [{"id": "0123456789abcdef0123456789abcdef", "name": "Reiseimpfung", "code": "5855"}], "monate": 12, "bis": "2027-12-06"}
```

- Der Dateiname ist die feste Kennung des Vertrags: Dieselbe Kennung ersetzt die frühere Meldung, `{"format": 1, "weg": true}` nimmt sie zurück
  (Signatur: „Abbrechen“; beide: von Hand gelöscht, bevor das Dokument abgelegt war. Das Aufräumen nach Ablauf der Frist meldet nichts).
- `nummer` darf leer sein, dann braucht es Name **und** Geburtsdatum. `am` = Zeitpunkt der Unterschrift (Unix-Zeit).
- `betrag` in Cent nur, wenn er im unterschriebenen Dokument wirklich steht, sonst `null`. **Ohne Betrag zählt der Vertrag nicht als Unterschrift für die Zahlung**;
  die Kasse zeigt „Vertrag unterschrieben am … (ohne Betrag)“ und fragt weiter.
- `monate` (freiwillig, nur 1, 3, 6, 12 oder 24): Der Vertrag gilt für **alle Behandlungen** innerhalb dieses Zeitraums ab der Unterschrift. Fehlt das Feld oder steht
  etwas anderes darin, gilt er für eine Behandlung. Nur mitgeben, wenn der Zeitraum im unterschriebenen Dokument steht. `bis` (freiwillig, JJJJ-MM-TT) = der letzte Tag,
  der im Dokument steht (Signatur, Platzhalter `{{gilt_bis}}`); die Kasse nimmt den früheren von `am` + `monate` und `bis`, ein unlesbares `bis` heißt „eine Behandlung“.
  Der letzte Tag zählt noch mit (31.01. + 1 Monat = letzter Tag im Februar). Eine ältere Kasse kennt beide Felder nicht und lässt den Vertrag für eine Behandlung gelten.
- Nie Antworten, Texte oder Kontaktdaten mitgeben. Nicht melden, wenn die Frage direkt vor der Unterschrift mit „Nein“ beantwortet ist, und im Fragebogen
  erst, wenn das Geburtsdatum stimmt oder die Praxis den Bogen freigegeben hat.

Die Kasse speichert vom Patienten nur Prüfwerte (Patientennummer; Name mit Geburtsdatum). Ein Vertrag gilt nur für denselben Patienten (verschiedene
Nummern: nie), nur für die genannten Leistungen, nur bis zur Höhe des Betrags und nur so lange wie unter Kasse → Einstellungen → „Zahlungsart und Ablauf“
eingestellt (Vorgabe 90 Tage). **Eine Unterschrift zählt je Leistung für eine Zahlung**; ein Storno gibt sie wieder frei. **Mit Zeitraum** zählt sie bis zum letzten Tag für
jede Zahlung, jede einzeln bis zur Höhe des Betrags; die 90 Tage gelten dafür nicht. Kostet die Leistung inzwischen mehr als im Vertrag, fragt die Kasse und nennt den Grund. Hat eine Kennung im Katalog inzwischen
eine andere Leistung (weder Name noch Ziffer gleich), zählt sie nicht. „Vertrag gilt nicht mehr“ an der Kasse (z. B. widerrufen) bleibt auch, wenn dieselbe
Unterschrift (gleiches `am`) noch einmal gemeldet wird. Abgeholt wird beim Öffnen des Patienten, vor dem Bezahlen und jede Minute im Hintergrund.

## Fax senden und empfangen (Dokumente ↔ Telefon)

Austauschordner `dokumente_telefon` (entsteht, wenn beide Module installiert sind). Das Modul Dokumente legt Sendeaufträge ab, der Faxdienst des Moduls Telefon sendet, schreibt Berichte und legt
empfangene Faxe nach `empfang/` (`<name>.pdf`, zuletzt `<name>.json`). Das vollständige Format steht in
`modules/telefon/docs/AUSTAUSCH-FAX.md`.

**Patientennummer:** Dokumente liest sie aus dem Patientenverzeichnis der Basis (Abschnitt „Patientenverzeichnis“).

### Absenderadressen für E-Mails (Basis ab 0.22.0-beta.411)

Die Verbindung `nachrichten` enthält zusätzlich `konten` = `[{id, absender}]` (id `''` = die erste E-Mail-Verbindung der Basis, sonst 8 Hex)
und `standard` = die in der Basis für dieses Modul eingestellte Kennung. `PraxisherzModul::mailKonten()` liefert sie mit `standard: bool`;
`mailSenden($an, $betreff, $text, $anhang, $von)` nimmt eine Kennung aus dieser Liste. Im Auftrag steht sie als `von`; fehlt sie, verschickt
der Dienst über die für das Modul eingestellte Adresse, sonst über die erste Verbindung. Zugangsdaten bekommt ein Modul nie.

### E-Mail-Anliegen (Dokumente → Telefon, ab Dokumente 0.1.0-beta.47 und Telefon 0.1.0-beta.148)

Im selben Austauschordner `dokumente_telefon`:

- `telefon-schluessel.pem`: öffentlicher RSA-Schlüssel des Telefons (legt das Telefon ab).
- `anfragen/<JJJJMMTT_HHMMSS>_mail-<12 Hex>.json.enc` (Spam-Verdacht: `_mails-`): eine E-Mail als Anliegen, Format 2 der Anliegen (RSA-OAEP +
  AES-256-GCM, AAD `praxisherz-vorgang-v2`). Inhalt `{typ: "email", received_at, payload}` mit `payload` = `quelle: "email"`, `email`, `vorname`,
  `nachname` (aus dem Anzeigenamen), `betreff`, `anliegen` (Text der Nachricht, nur Text), `anhaenge` [{nr, name, groesse, seiten}], `gesperrt`
  (Namen nicht angenommener Anhänge), `echt` ja|nein|'' (Angabe des Mailservers zum Absender), `spam` {punkte, spam, gruende}, `antwort_id`, `an` (Adressen, an die geschrieben wurde; seit Dokumente beta.48),
  `mail_kennung` (= Dateiname ohne Endung). Das Telefon verschiebt die Datei in seinen Datenordner.
- `uebernehmen/<Kennung>.json` (Telefon → Dokumente): `{kennung, nr: [] (leer = alle), wer, patient: {nachname, vorname, geburtsdatum JJJJ-MM-TT,
  nummer} | null}`. Dokumente legt die wartenden Anhänge dieser Nachricht als Dokumente an (Hintergrunddienst, jede Minute) und löscht die Datei.

- `spam-lernen/<Kennung>.json` (Telefon → Dokumente, seit Dokumente beta.49/Telefon beta.152): `{kennung, spam: true|false}` = Entscheidung
  der Praxis zu dieser Nachricht für den lernenden Spamfilter. Dokumente liest und löscht die Datei im Hintergrund. Das Anliegen trägt
  zusätzlich `viren` (Namen befallener, gelöschter Anhänge).
- `zurueck/<Kennung>.json` (Dokumente → Telefon, seit Dokumente beta.54/Telefon beta.158): `{kennung}` – die E-Mail wurde im E-Mail-Archiv
  von Dokumente in einen Ordner gelegt. Das Telefon legt das Anliegen in den Papierkorb, aber nur, solange es unberührt ist (Stand „Neu“,
  kein Kommentar, keine Antwort, keine Wiedervorlage, kein gewählter Patient). Nie für Spam (`_mails-`). Freiwillig `ab` (Unixzeit, höchstens
  120 Sekunden voraus): vorher lässt das Telefon die Datei liegen, Dokumente löscht sie bei „Rückgängig“ wieder. Behält das Telefon das
  Anliegen, meldet es `mail-stand` mit `bleibt`; solange die Datei liegt, gilt die E-Mail in Dokumente weiter als Anliegen. `spam-lernen` verschiebt seit Dokumente beta.55 auch
  die archivierte E-Mail zwischen Eingang und Ordner „Spam“.
- `mail-stand/<Kennung>-<8 Hex>.json` (Telefon → Dokumente, seit Dokumente beta.54/Telefon beta.158): `{kennung, stand, zeit, name, text}` mit
  `stand` = `antwort` (mit `text` der Antwort, höchstens 4000 Zeichen) | `erledigt` | `offen` | `papierkorb` | `bleibt`
  (Anliegen trotz `zurueck/` behalten, weil schon jemand daran arbeitet; Dokumente öffnet dafür nichts wieder). Dokumente übernimmt das an
  der archivierten E-Mail und löscht die Datei sofort. `abgegeben` = jemand hat das ganze Anliegen mit einem Klick nach Dokumente gegeben (freiwillig
  `patient` wie bei `uebernehmen` und `notizen`, höchstens 20 zu 300 Zeichen); im Telefon liegt es danach im Papierkorb. Gibt es die E-Mail in
  Dokumente nicht mehr, kommt sie über `wieder/` zurück; liegt sie dort im Papierkorb oder unter Spam, holt Dokumente sie heraus. Höchstens 64 KB. Freiwillig `ab` (Unixzeit): vorher lässt Dokumente die Datei liegen,
  das Telefon löscht sie bei „Rückgängig“ wieder. Die 8 Hex sind fortlaufend (Reihenfolge der Meldungen zur selben E-Mail).
- `wieder/<Kennung>.json` (Dokumente → Telefon): `{kennung}` – eine E-Mail aus dem Archiv soll (wieder) ein Anliegen sein. Dokumente legt zuerst
  dieselbe Nachricht noch einmal nach `anfragen/`; hat das Telefon sie noch (erledigt oder im Papierkorb), öffnet es sie stattdessen wieder. Den Ordner
  `wieder` legt Dokumente an, die leere Datei `wieder/bereit` das Telefon: Jede Seite zeigt ihren Knopf erst, wenn die andere das kann.
  Mit `grund: "fehlt"` ist ein abgegebenes Anliegen in Dokumente nicht (mehr) vorhanden: Das Telefon öffnet es wieder und schreibt den Grund dazu.
- `anliegen-personen.json` (Telefon → Dokumente): `{personen: [Anmeldenamen]}` – wer im Telefon Anliegen lesen darf. Nur diese Personen
  bekommen in Dokumente „Im Telefon beantworten“, die übrigen einen Hinweis. Fehlt die Datei, zählt der Zugang zum Modul Telefon.
- `zustellfehler/<Marke>.json` (Dokumente → Telefon, seit Dokumente beta.50/Telefon beta.153): `{marke, code, zeit}` – eine Antwort aus dem
  Telefon kam als unzustellbar zurück. `marke` = die 16 Hex-Zeichen, die das Telefon der Antwort mitgegeben hat (`mailSenden(…, $kopf)`,
  siehe unten), `code` = Status des Mailservers wie `5.1.1` ('' = unbekannt). Keine Adresse, kein Text. Das Anliegen trägt seitdem auch
  `bezug` (Marke, wenn der Patient auf eine Antwort der Praxis antwortet; sonst '').

- `zustellfehler-<Marke>.json` (Dokumente → Basis, Ordner der Verbindung `arbeitsplatz`): `{"format": 1, "marke": "<16 Hex>", "zeit": …}` – dieselbe Meldung geht auch an den
  Recall, weil nur der Absender weiß, wem die Marke gehört. Eine fremde Marke löscht er. Gehört sie zu einer Erinnerung, steht der Patient unter „Bitte anrufen“.

**Gesprächsfaden und Marke (Basis ab 0.22.0-beta.415):** `mailSenden($an, $betreff, $text, $anhang, $von, $kopf)` mit
`$kopf = ['antwort_auf' => '<Message-ID der Nachricht, auf die geantwortet wird>', 'marke' => '<16 Hex-Zeichen>']` (beides freiwillig,
Auftragsfelder `antwort_auf` und `marke`). Die Basis setzt `In-Reply-To`/`References` und schreibt die Marke in die Message-ID
(`<ph.<marke>.<8 Hex>@<Domain des Absenders>>`) und in den Kopf `X-Praxisherz-Marke`. Eine ältere Basis lässt beides weg.

Dateien mit 0660. Die Anhänge selbst verlassen den Datenordner von Dokumente nie; nach 30 Tagen ohne Übernahme werden sie gelöscht.

### KIM-Anliegen und Antworten per KIM (Dokumente ↔ Telefon, ab Dokumente 0.1.2-beta.3 und Telefon 0.1.3-beta.3)

Im selben Austauschordner `dokumente_telefon`, Unterordner `kim/`. Eine KIM-Nachricht, die nur aus Text besteht, wird ein Anliegen im Telefon. Im Ordner
steht nie ein Text, ein Name oder eine Adresse im Klartext. Alle Dateien entstehen fertig (erst `.…` schreiben, dann umbenennen), Rechte 0660.

- `kim/bereit` (Telefon, leer): Das Telefon versteht KIM-Anliegen. Nur dann übergibt Dokumente Textnachrichten; sonst bleiben sie im KIM-Postfach.
  Beim Entfernen nimmt das Telefon die Datei weg. Liegt ein KIM-Anliegen länger als 15 Minuten in `anfragen/`, gilt das Telefon als angehalten: Dokumente übergibt nichts mehr, zeigt
  Admins einen Hinweis und übernimmt die Nachrichten, sobald das Telefon wieder abholt.
- `anfragen/<JJJJMMTT_HHMMSS>_kim-<12 Hex>.json.enc` (Dokumente → Telefon): verschlüsselt wie ein E-Mail-Anliegen. Inhalt `{typ: "kim", received_at, payload}` mit `payload` =
  `quelle: "kim"`, `kim` (KIM-Adresse des Absenders), `absender` (Name aus dem Verzeichnis, sonst der Anzeigename, sonst `''`), `betreff`, `anliegen` (Text, höchstens 20000
  Zeichen), `kim_kennung` (= Dateiname ohne Endung), `echt: ""`. Der Absender ist eine Praxis oder Einrichtung, nie der Patient: kein Patient vorbelegt, keine Bewertung als Spam,
  nie eine Antwort per E-Mail. Übergeben wird nur reiner Text ohne Anhang (`KIM-Mail;Default`, ohne Kennung oder `Arztbrief;VHitG…`), entschlüsselt und mit gültiger Signatur; keine Fehlermeldung, kein Bericht, keine Lese- oder Empfangsbestätigung, keine automatische Antwort.
- `kim/dokumente.json` (Dokumente, nur bei Änderung): `{"format": 1, "pub": "<Base64>", "senden": bool, "t2med": bool}`. `pub` = öffentlicher Schlüssel (`crypto_box`) für die
  Aufträge, der private liegt nur im Datenordner von Dokumente. `senden` = Senden per KIM ist eingerichtet, `t2med` = der KIM-Filter hält gerade Nachrichten für T2med zurück.
  Fehlt die Datei, geht beides nicht.
- `kim/auftraege/<32 Hex>.json` (Telefon → Dokumente): `{"format": 1, "art": "antwort" | "t2med" | "t2med-zurueck", "kennung": "<Kennung des Anliegens>", "ab": <Unixzeit>,
  "box": "<Base64>"}`. `box` = `sodium_crypto_box_seal` über das JSON `{text, wer}` (bei `t2med…` nur `{wer}`), Text höchstens 20000 Zeichen. **Der Empfänger steht nie im
  Auftrag:** Dokumente antwortet nur an den Absender der gemerkten Nachricht. Bis `ab` nimmt das Telefon den Auftrag zurück, indem es die Datei löscht; danach nimmt ihn Dokumente durch
  Umbenennen in `.<32 Hex>.json` in Besitz und sendet genau einmal. Dieselben 32 Hex ein zweites Mal bewirken nichts. Was mehr als einen Tag liegt, wird nicht mehr ausgeführt.
- `kim/stand/<32 Hex>.json` (Dokumente → Telefon, Name = Auftrag): `{"format": 1, "kennung", "art", "stand", "grund", "zeit"}`. `grund` ist ein fester Satz ohne Namen. Das Telefon
  merkt den Stand am Anliegen und löscht die Datei; zu einem Auftrag kann später ein weiterer Stand kommen. Ist eine Antwort abgeholt und nach zwei Stunden ohne Stand, zeigt das Telefon
  sie als ungeklärt.

| `stand` | bei `art` | Bedeutung |
|---|---|---|
| `gesendet` | `antwort` | an das KIM-Clientmodul übergeben (nicht: gelesen) |
| `fehler` | alle | sicher nicht ausgeführt; darf ein Mensch noch einmal auslösen (neuer Auftrag) |
| `ungeklaert` | `antwort` | vielleicht gesendet; nie von selbst noch einmal |
| `zurueck` | `antwort` | kam als unzustellbar zurück, auch Tage nach `gesendet` |
| `zurueck` | `t2med-zurueck` | die Freigabe ist zurückgenommen, T2med bekommt die Nachricht nicht |
| `frei` | `t2med` | T2med bekommt die Nachricht beim nächsten Abruf |
| `weg` | `t2med`, `t2med-zurueck` | die Nachricht liegt nicht mehr im KIM-Postfach |
| `abgeholt` | `t2med` | nach der Freigabe nicht mehr im KIM-Postfach, vermutlich von T2med abgeholt |

**KIM aus anderen Anliegen und mit PDF (ab Dokumente 0.1.2-beta.11 und Telefon 0.1.3-beta.4):**

- `kim/dokumente.json` nennt zusätzlich `"neu": true` (Dokumente kennt `art: "neu"`), `"anhaenge": 5` (Zahl der PDFs je Auftrag) und `"anhang_max": <Byte zusammen>`. Fehlt eine Angabe,
  bietet das Telefon das Passende nicht an.
- `art: "neu"`: KIM-Nachricht zu einem Anliegen, das nicht per KIM kam (Anruf, Fax oder E-Mail einer Praxis oder eines Heims). `kennung` = Kennung dieses Anliegens. Auch hier steht
  **kein Empfänger im Auftrag**, sondern in `box` ein Verweis auf das Verzeichnis: `{text, wer, betreff, an: {rid, bid, wert}}`. `bid` = Bereich, 0 = die Einrichtung; `wert` = SHA-256
  (hex) der klein geschriebenen KIM-Adresse, die der Mensch gesehen hat. Dokumente schlägt die Adresse selbst nach; weicht sie ab oder fehlt sie, ist der Stand `fehler` und es geht
  nichts hinaus. `betreff` höchstens 120 Zeichen, nie Name oder Inhalt. Stände wie bei `antwort`.
- PDFs (bei `antwort` und `neu`): `kim/anhaenge/<32 Hex des Auftrags>-<1…5>.enc` = `sodium_crypto_box_seal` über die Bytes des PDFs; `box` nennt dazu `anhaenge: [{n, name, sha256,
  groesse}]`. Das Telefon schreibt erst die Anhänge, dann den Auftrag, und nimmt beim Zurückziehen erst den Auftrag, dann die Anhänge weg. Dokumente prüft Zahl, Größe, Prüfwert und Art
  (nur PDF) und löscht die Dateien nach dem Auftrag; fehlt oder passt eine nicht, ist der Stand `fehler`. Anhänge ohne Auftrag löscht Dokumente nach einem Tag.

Aufträge bearbeitet der Dienst `praxisherz-dokumente-post` (jede Minute). Ist kein Postfach eingeschaltet, meldet `praxisherz-dokumente-verarbeiten` sie als `fehler`.

## Patientenverzeichnis (Verbindung `patienten`, ab `core_api = "11"`, Basis ab 0.22.0-beta.358)

Praxis → Verzeichnis ist das eine Verzeichnis für alle Module: Telefonbuch (Patienten aus der CSV-Liste der T2med-Patientensuche oder von
Hand, feste Nummern wie Apotheke und Labor), Handy, E-Mail, Wünsche für Rechnungen und Dokumente, die Marke „Privat“ und die Einwilligungen
für E-Mail, SMS und Erinnerungen.

- **Anmelden:** `[[connections]] id = "patienten"` (Zweck nennen). Die Modulverwaltung nimmt den Modulbenutzer in die Gruppe
  `ph-patienten` auf und erlaubt PHP und den Diensten des Moduls den Ordner der Datei (lesen) und den der Meldungen (schreiben).
- **Lesen:** `\PraxisherzPatienten::verzeichnis()` liefert die Klasse `Praxisherz\Core\Verzeichnis` der Basis, fest auf „nur lesen“
  gestellt (oder `null`, wenn es noch kein Verzeichnis gibt). Nützlich: `finden`, `nachPatientennummer`, `patientWahl`, `suchen`,
  `nachNummer`, `alleNachNummer`, `eintrag` (mit `email`, `handy`, `rechnung`, `dokumente`, `passwort`, `einw`, `einw_quelle`,
  `einw_zeit`, `einw_wer`), `handyVon`, `ohneRueckfrage`, `einstellungen` (Ortsvorwahl). Kurzform `\PraxisherzPatienten::finden($nummer,
  $vorname, $nachname, $geburtsdatum)`: Patientennummer (führende Nullen egal), sonst Geburtsdatum JJJJ-MM-TT und dieselben Namensteile
  (ohne Titel, Reihenfolge egal; zweiter Vorname oder „von“ nur auf einer Seite geht auch); `null` = keiner oder nicht eindeutig.
  Python (Hilfsprogramme ohne PHP) liest die Datei `/var/lib/praxisherz/patienten/patienten.sqlite` selbst nur mit `mode=ro`
  (Beispiel `modules/telefon/lib/anrufername.agi`); Tests setzen den Ordner über `PRAXISHERZ_PATIENTEN_ORDNER`.
- **Antworten (Fassung 17, `core_api = "31"`):** `\PraxisherzPatienten::antwortKontakt($kontakt)` nennt den festen Eintrag zu einer Nummer oder Adresse mit allen Wegen zurück (`rid`, `bid`,
  `name`, `telefon`, `fax`, `email`, `kim`, `antwortweg`; eigene Wege des Bereichs, was fehlt von der Einrichtung), `null` = unbekannt oder mehrdeutig. `antwortweg` (auch am Patienten:
  `$e['antwortweg']`) ist der Standardweg: `''` = automatisch, sonst `kim`, `fax`, `sms`, `mail`, `telefon`. Er wählt nur vor (`\PraxisherzPatienten::antwortWeg($angeboten, $wunsch)`), ersetzt
  nie eine Einwilligung und sendet nie von selbst. Hat ein Patient keinen, gilt `\PraxisherzPatienten::antwortVorgabe()` (Voreinstellung der Praxis), außer bei der Antwort auf eine E-Mail.
  `festWege()` liefert zusätzlich `fach` (Fachrichtung) und `aerzte` (je Zeile „Name, Fachrichtung“) einer Arztpraxis und sucht auch darin.
- **KIM-Verzeichnis (`core_api = "31"`):** Module suchen nie selbst. Ein Knopf `<button type="button" class="secondary" data-kim-suche data-name="…" hidden>` öffnet den Suchdialog der Basis;
  sie zeigt ihn nur, wenn die Suche eingerichtet ist und die Person das Verzeichnis nutzen darf. `data-rid`/`data-bid` = die Adresse gehört an diesen Eintrag (sonst legt der Dialog auf Wunsch einen neuen
  an), `data-telefon`/`data-fax`/`data-email`/`data-kim` = bekannte Angaben für die Neuanlage oder den Abgleich. Nach dem Übernehmen meldet `document` das Ereignis `ph-kim-kontakt` mit `{rid, bid, name, kim}`.
  `data-ort` füllt das Feld „Ort“ vor. Nur die Basis selbst nutzt `data-kim-fuellen` (Formular eines neuen Eintrags ausfüllen) und `data-kim-oeffnen` (danach den Eintrag öffnen). Der Dialog ruft
  `POST /patienten/kim-suche` und `/patienten/kim-uebernehmen` (Kopfzeile `X-Praxisherz-Suche: 1`); übernommen wird nur eine Adresse aus dem eigenen Suchergebnis, ersetzt nur nach Rückfrage.
- **Geschlecht (Fassung 9):** `$e['geschlecht']` = `male` | `female` | `other` | `''` (nicht bekannt), aus der Spalte „Geschlecht“ der Liste aus T2med oder von
  Hand, nie geraten. `\PraxisherzPatienten::geschlecht(['nummer', 'vorname', 'nachname', 'geburtsdatum'])` liefert es nur bei einem sicheren Treffer
  (weder Nummer noch Geburtsdatum oder Name widersprechen, ohne Nummer nur Name **und** Geburtsdatum; ältere Basis: Methode fehlt, vorher `method_exists` prüfen). Module füllen damit nur leere Felder, eine Angabe aus dem
  Aufruf von T2med oder eine Wahl von Hand geht vor; bei einem anderen Patienten nie die alte stehen lassen. Nicht an KI-Dienste, nicht in Protokolle.
  Beim Ergebnis per GDT ergänzt die Basis ein fehlendes Geschlecht selbst.
- **Heim und Anschrift (Fassung 10):** Ein Patient kann in einem festen Eintrag wohnen (`$e['heim']` = rid, `$e['heim_bereich']` = bid oder 0, `$e['zimmer']`). Module nehmen nie diese Spalten, sondern
  `Verzeichnis::heimVon($e)`: `null` oder `rid`, `bid`, `heim`, `bereich`, `zimmer`, `text` („SH Beispiel · WB Zwiesel · Zi. 214“), `anschrift`, `rufe` (Liste {nummer, art Wohnbereich|Heim}, Wohnbereich zuerst)
  und `fax` ({nummer, bid}: Fax des Wohnbereichs, sonst das des Heims, '' = keines). `Verzeichnis::anschriftVon($e)` = Anschrift des Heims, sonst die eigene (mehrzeilig, von Hand);
  `Verzeichnis::bewohner($rid)` = Bewohner nach Wohnbereich und Zimmer, `Verzeichnis::heime()` = zur Auswahl. Vorher `method_exists($k, 'heimVon')` prüfen (ältere Basis). Es sind nur Verweise: Umbenennen wirkt sofort,
  mit dem Heim oder Wohnbereich verschwindet nur der Verweis. Keine Meldung ändert sie. **Heim, Zimmer und Anschrift nie in Protokolle, Adressen, Hinweise oder an KI-Dienste.**
  Wer ans Heim faxt (Dokumente, `Faxen::heim`), wählt nur vor und nur bei sicherem Treffer mit Patientennummer (`Verzeichnis::sicher`); wechselt der Patient, wechselt die Vorwahl mit.
- **Auskunftspersonen (Fassung 12):** „Wer darf Auskunft bekommen?“ – je Patient bis 10 Personen (Tabelle `auskunft`). Module lesen nur `Verzeichnis::auskunftVon($rid)` (alle, gültige zuerst; `stand` gilt|kuenftig|abgelaufen|widerrufen,
  `nachweis` ''|pad|pdf, `passt` = seit der Unterschrift unverändert) und `Verzeichnis::auskunftZurNummer($nummer)` (nur heute gültige; {rid, name, wer, umfang alles|termine, patient}; teilen sich mehrere Auskunftspersonen eines Patienten die Nummer: `name` = „Anna Beispiel oder Tom Muster“, `wer` leer, engster `umfang`); vorher `method_exists` prüfen. **Die Nummer einer Auskunftsperson ist nie die des Patienten:**
  `nachNummer|alleNachNummer|suchen` finden sie nicht, eigene Nummern gehen vor, von selbst zugeordnet wird darüber niemand, und `Verzeichnis::auskunftNummer($rid, $nummer)` = nicht beim Patienten eintragen (Meldungen des Telefons lehnt die Basis dann ab).
  Nie von selbst SMS oder E-Mail an sie. Die unterschriebenen PDFs liegen in `auskunft/` neben der Datei (0700, 0600) und sind für Module nicht lesbar. **Namen und Nummern nie in Protokolle, Adressen, Hinweise, `sessionStorage` oder an KI-Dienste.**
- **Fremde Nummern und Adressen:** Steht beim Patienten die Handynummer oder E-Mail-Adresse eines Heims (fester Eintrag, Wohnbereich) oder einer Auskunftsperson, gilt überall dieselbe Regel; **jeder Weg, der etwas an einen
  Patienten verschickt, nutzt sie** (vorher `method_exists('PraxisherzPatienten', 'fremd')`). An ein Heim und an jemanden, dem der Patient die Auskunft entzogen hat, geht nie etwas von selbst; von Hand steht vorher da, wem sie gehört, und der Knopf fragt nach. Hat
  eine Auskunftsperson dieselbe Nummer, genügt der Hinweis. Ohne fremde Nummer ändert sich nichts.
  - `\PraxisherzPatienten::fremd($eintrag, $nummer, $adresse …)` → Liste `{wem, fest, widerrufen, satz, marke}`, leer = nichts zu sagen; `$eintrag` null = Patient nicht im Verzeichnis.
  - Von Hand: `fremdHinweis($fremd, $eintrag, $k)` (Kasten `.ph-fremd` mit Feld `fremd` und Weg ins Verzeichnis) vor dem Knopf, `fremdFrage($fremd)` als `data-frage`; beim Senden `fremdPruefen($fremd, $_POST['fremd'] ?? '')` mit den **abgeschickten** Werten:
    '' = stand da, sonst nichts senden und die Meldung zeigen (danach muss der Hinweis zu genau diesen Werten auf der Seite stehen).
  - Von selbst: `Verzeichnis::eigenerKontakt($eintrag)` = `{email, handy}` ohne fremde ('' = keine; dann überspringen und sichtbar melden), oder nur weiter, wenn `fremdFrage` '' liefert.
- **Hinterlegte Nummern und Adressen:** Wer Name und Geburtsdatum eines anderen kennt, darf mit seiner eigenen Nummer nichts über ihn erfahren. Deshalb fragt jeder Weg, der auf ein Anliegen, einen Anruf
  oder einen Terminwunsch antwortet, zuerst `\PraxisherzPatienten::seine($eintrag, $nummerOderAdresse)` (dahinter `Verzeichnis::seineNummer` und `seineAdresse`; vorher `method_exists` prüfen).
  - Verglichen wird, **wohin gesendet wird**, nie ein Merkmal der Zuordnung. Hinterlegt ist, was in T2med steht, von Hand eingetragen oder vom Team bestätigt wurde. Was nur aus Fragebogen, Telefon, Homepage
    oder Kalender kam (`Verzeichnis::UNGEPRUEFT`), zählt erst nach der Bestätigung; Nummern eines Heims oder einer Person mit entzogener Auskunft nie.
  - `false` (auch bei `$eintrag` null) ⇒ nur `$k->neutralerText()`: keine Anrede, keine Namen, keine fertigen Antworten, keine Links. Weg, Text und Fehlermeldung bleiben für bekannte und unbekannte Personen
    gleich; einen Vermerk (keine SMS gewünscht, Heim, frühere Auskunftsperson, andere Nummer hinterlegt) sieht nur das Team. Nie still auf die hinterlegte Nummer umleiten.
    Nur die Termin-SMS des Kalenders nennt auch dann Tag und Uhrzeit, sonst nichts (Abschnitt „Texte und Signatur“). Hat der Patient eine andere Handynummer, fragt das Formular vor dem Senden nach.
  - Bestätigt wird mit einer Meldung `kontakt_bestaetigt` (unten) nach einem Klick, der sagt, was er tut („Nummer stimmt – eintragen und senden“, im Kalender der Haken „Nummer stimmt, beim Patienten eintragen“). `seine()` zählt sie sofort, auch bevor die Basis sie übernommen hat.
- **Schreiben** nie in die Datei, nur als Meldung: `\PraxisherzPatienten::melden($m)` legt eine Datei `<JJJJMMTT-HHMMSS>-<12 Hex>.json`
  (0640) in `/var/spool/praxisherz/patienten` ab; die Basis übernimmt sie (`praxisherz-patienten.path`) und löscht sie. Das meldende
  Modul ergibt sich aus dem Besitzer der Datei (`ph-<modul>`), nie aus dem Inhalt. Aufbau (höchstens 16 KB):

  ```json
  {"format": 1, "patient": {"nummer": "4711", "vorname": "Max", "nachname": "Mustermann", "geburtsdatum": "1970-04-01"},
   "email": "max@example.org", "handy": "+491701234567", "rechnung": "mail", "dokumente": "mail", "passwort": "sms",
   "einwilligung": "ja", "einw_quelle": "muendlich", "wer": "Carla Muster", "anlegen": false}
  ```

  `telefon` (Basis ab 0.22.0-beta.410, freiwillig): eine weitere Telefonnummer des Patienten, z. B. die Rückrufnummer aus einem Anliegen.
  Sie kommt zu seinen Nummern dazu, ersetzt keine und wird nicht doppelt eingetragen. Nur nach einem Klick des Teams oder aus einem Aufruf aus T2med melden: Eine Telefonnummer gilt danach als hinterlegt.

  `kontakt_bestaetigt: true` (freiwillig): Jemand aus dem Team hat `handy` bzw. `email` dieser Meldung angesehen und bestätigt (`wer` nennen). Nur damit ersetzt eine Meldung aus Telefon, Homepage oder Kalender eine
  vorhandene Handynummer oder trägt eine neue ein; ohne die Marke übernimmt die Basis sie nur, wenn dieselbe Nummer schon als Telefonnummer dieses Patienten dasteht, sonst bleibt sie ohne Wirkung.
  Ältere Module, deren Knopf „beim Patienten speichern“ die Nummer als `telefon` und `handy` meldet, gehen weiter.

  Alles außer `format` und `patient` ist freiwillig; leere oder ungültige Werte ändern nichts. `anfordern: false` = gleich danach zurücknehmen. `anfordern: true` (jedes Modul, z. B. Dokumente
  mit einem Klick) fordert den Fragebogen „Versand und Einwilligung“ an; nur das Modul Fragebogen meldet dazu `anfrage: "erledigt"` bzw.
  `anfrage: "fehler"` mit `anfrage_grund` adresse|bogen|versand|daten (Basis ab 0.22.0-beta.359).
  Seit Fassung 7 des Verzeichnisses außerdem `einwilligung_sms` und `einwilligung_erinnerung` (ja|nein, Regeln wie `einwilligung`), `geprueft: true` (nur `fragebogen` und
  `signatur`: Der Patient hat seine Daten bestätigt oder einen Aufnahmebogen ausgefüllt) und `versicherung` privat|gesetzlich. `zeit` (Unix-Zeit, freiwillig) = wann der Patient geantwortet hat, wenn die Meldung später kommen kann:
  Ein älteres „ja“ hebt dann einen seither vermerkten Widerruf nicht auf, und `geprueft` geht nie zurück; ein „nein“ gilt immer.
  Seit Fassung 9 auch `einwilligung_abrechnung` (ja|nein) = Datenweitergabe und Abrechnung über die privatärztliche Verrechnungsstelle: „ja“ nur aus `fragebogen` und `signatur` (die es nur mit Unterschrift
  melden), nie mündlich; mit `zeit` nie über einen neueren Stand, auch nicht mit „nein“. Gezeigt wird sie nur bei `versicherung` = privat (`Verzeichnis::abrechnungGefragt`); von Hand trägt die Praxis nur
  „Liegt unterschrieben vor“ (Quelle `hand`), „Abgelehnt“ oder Zurücksetzen ein.
  `bestaetigt` (Liste der Felder `einwilligung`, `einwilligung_sms`, `einwilligung_erinnerung`, freiwillig) = Der Patient hat dieses „ja“ nur bestätigt: Es gilt nur, solange im Verzeichnis noch „ja“ steht,
  macht aus einer mündlichen dann eine schriftliche Zustimmung und hebt nie ein „nein“ oder „zurückgesetzt“ auf, auch wenn die Meldung später kommt. `rechnung` post|postdup|mail,
  `dokumente` nein|mail, `passwort` sms|geb, `einwilligung` geschickt|ja|nein. Den Patienten sucht die Basis wie `finden`; unbekannt
  bleibt die Meldung ohne Wirkung, außer `anlegen` ist `true` (dann mit Nachname und Geburtsdatum als Eintrag „Von Hand“).
  Gehört die Patientennummer inzwischen jemand anderem (Name und Geburtsdatum passen beide nicht), bleibt sie ebenfalls ohne Wirkung. Steht beim Einlesen der Liste aus T2med eine andere Person
  hinter einer Nummer, bekommt diese einen neuen Eintrag mit neuer Kennung (`rid`); der frühere verschwindet mit allem, was daran hängt – auch vorgemerkte Erinnerungen (Recall).
  `finden` und `sicher` liefern für die Angaben des Früheren dann nichts. **Speichert ein Modul etwas allein unter der Patientennummer** (Unterschrift, Vertrag, Wahl), zählt es nur, wenn es ab
  `\PraxisherzPatienten::nummerSeit($nummer)` entstand (Unix-Zeit, ab der die Nummer dieser Person gehört; 0 = nie neu vergeben) oder Name und Geburtsdatum passen. Vorher `method_exists` prüfen (ältere Basis).
  Mit `nur_nummer: true` zählt allein die Patientennummer (Aufruf aus T2med): Name und Geburtsdatum ordnen dann nie zu, und bei abweichendem Geburtsdatum oder doppelter Nummer ändert sich nichts.
  Mit `nur_neu: true` (nur zusammen mit `anlegen` und `nur_nummer`; `PraxisherzPatienten::neu($patient, $wer, $hand)`) legt die Meldung nur einen fehlenden Patienten an und ändert an einem
  vorhandenen nichts. Mit `ergaenzen: true` (GDT-Auftrag) kommen E-Mail, Handy und Telefon bei einem vorhandenen Patienten in leere Felder; von Hand Geleertes bleibt leer. Gibt es denselben Menschen (Name und Geburtsdatum) ohne Nummer, ergänzt `hand: true` die Nummer dort; ein GDT-Auftrag legt dann nichts an. Jeder GDT-Auftrag
  meldet so von selbst (`PraxisherzGdt::anlegen`), jedes Modul nach dem FHIR-Aufruf mit dem gelesenen Patienten, ebenso die Eingabe von Hand mit Patientennummer in `Praxisherz.patientWahl`, Dokumente und Sono.
  Seit Fassung 11 `t2med` {steht: {handy: […], email: […]}, offen: {handy, email}, nein: {handy, email}} = was in T2med steht, dort fehlt oder nie wieder gefragt werden soll; ändert keine Angabe des
  Patienten (siehe „Kontaktdaten in T2med“, über `PraxisherzT2medKontakt::melden`).
  Seit Fassung 15 `vertretung` (true|false) = nur zur Vertretung hier: nur aus dem Modul `auswertung` und nur zusammen mit `nur_nummer: true`, `wer` = Name für den Verlauf; ändert sonst nichts (siehe „Vertretungspatient“).
  Seit Fassung 16 ebenso `vertretung_hzv` ('' = nichts angegeben | `nein` | Vertrag aus `Verzeichnis::HZV_VERTRAEGE`) mit freiwilligem `vertretung_hzv_ab` (`J-Q`, das laufende oder eins der vier Quartale davor; fehlt = laufendes), nur bei schon Markierten.
  Nur beim Anlegen mit `nur_nummer` zählt auch `patient.geschlecht` (male|female|other); an einem vorhandenen Eintrag ändert keine Meldung das Geschlecht.
- **Vertretungspatient (Fassung 15):** Spalte `patienten.vertretung` (0|1), gesetzt nur von Hand (Übersicht im Verzeichnis oder Meldung der Auswertung; nach Rückfrage, nur beim Vorschlag „HZV bei einer anderen Praxis“ mit einem Klick), nie aus T2med;
  `hzv_stand = vertretung` ist nur eine Angabe zum Vertrag. Einlesen (auch mit „fehlende entfernen“: Markierte bleiben), Abgleich und Zusammenführen behalten sie. Für den Patienten gibt es kein DMP, keinen Recall, keine Chronikerziffer mit H, keine Frage nach der HZV-Teilnahme (`hzv-kandidat`) und keine Vorschläge zu Vorsorge und Impfungen; Termine, Terminerinnerungen,
  Rechnungen und Befunde gehen weiter. Entschieden wird an einer Stelle: Basis `Verzeichnis::ohneAngebot($e)` (nicht mehr bei uns **oder** Vertretung; SQL `Verzeichnis::OHNE_ANGEBOT`), Auswertung `Auslassen`. **Neue Vorschläge dieser Art dort anschließen.**
  Wer schon auf der Warteliste des Recalls steht, geht mit `Recall::ruhen()` herunter; aus dem Recall übernommene Punkte „Für den nächsten Kontakt“ ruhen mit. Dokumente merkt keine Kontrolle vor, Fragebogen fragt nicht nach dem H.
  Module lesen `$e['vertretung']`; bei einer älteren Basis fehlt das Feld (= nein). `PraxisherzPatienten::vertretungWartend()` liefert, was gemeldet, aber noch nicht übernommen ist ([Nummer ohne führende Nullen => bool]).
  Die Marke „Vertretung“ an der Patientenkarte kommt von der Basis, den Knopf zeichnet `PraxisherzModul::vertretung($an, $form, $hzv)`.
  **HZV bei anderem Arzt (Fassung 16):** Spalten `patienten.vertretung_hzv` ('' | `nein` | Vertrag) und `vertretung_hzv_ab` (Quartal der Angabe, `J-Q`), nur mit der Marke und nur von Hand (`Verzeichnis::vertretungHzvSetzen`); gehen mit der Marke zurück.
  **Was gilt**, steht in `Symbole::handZaehlt` und genauso in `Patientenhinweise::einschreibung`: laut T2med hier eingeschrieben > Hand im Quartal der Angabe > T2med in einem späteren Quartal > Hand; vor ihrem Quartal gilt die Angabe nicht.
  Lesen über `Verzeichnis::vertretungHzv($e)` = `[Wert, Quartal]`, Name über `hzvName($v)`, T2med über `Verzeichnis::hzvLaut()`, noch nicht Übernommenes über `PraxisherzPatienten::vertretungHzvWartend()`.
  `$hzv` am Knopf = `{wert, ab, q: Quartal der Seite, vertraege: Kennung → Name, erkannt: [Kennung, Name, Quartal] laut T2med, eigen: [Name, Quartal] laut T2med hier eingeschrieben}`; `$form` bekommt dafür den Wert `hzv`,
  das Feld `hzv` steckt im Knopf, `war` nennt den gezeigten Wert: Passt er nicht mehr, lehnt die Seite ab. Ein neuer HZV-Vertrag in der Auswertung gehört auch in `HZV_VERTRAEGE` (Test `tests/php/vertretung.php`).
- **Einwilligung:** Als schriftlich gilt sie nur aus den Modulen `fragebogen` und `signatur` (der Patient hat dort selbst gewählt und
  unterschrieben); nur dann ist `ohneRueckfrage()` wahr. Schickt eines der beiden trotzdem `einw_quelle = muendlich` (Fragebogen: fester Link, dessen Kontakt das
  Verzeichnis nicht belegt), gilt auch ihr „ja“ nur als mündlich. Andere Module melden eine Zustimmung nur mit `einw_quelle = muendlich` und `wer`;
  sie überschreibt keine schriftliche. `geschickt` (Fragebogen zur Einwilligung verschickt) überschreibt kein erteiltes „ja“. Ohne
  schriftliche Einwilligung darf ein Modul per E-Mail nur nach einer Warnung an die Person am Bildschirm verschicken.
- **Drei Einwilligungen (Fassung 7):** `Verzeichnis::einwilligungen($e)` liefert `email`, `sms`, `erinnerung`, je `{stand '' | geschickt (nur email) | ja | nein, quelle, zeit, wer, schriftlich}`.
  „Mündlich“ ersetzt nie „schriftlich“; ein „nein“ des Patienten gilt immer. Erinnerungen verschickt Praxisherz noch nicht, die Einwilligung wird nur gespeichert.
- **Daten geprüft, Privat (Fassung 7):** `$e['geprueft']` (Zeit, 0 = nie), `$e['geprueft_quelle']` fragebogen|signatur|hand, `Verzeichnis::pruefungFaellig($e)` nach dem Zeitraum unter Praxis → Verzeichnis →
  Einstellungen (0 = nie, höchstens 60 Monate, Vorgabe 12). `$e['versicherung']` '' | privat | hzv | gesetzlich (hzv = gesetzlich mit Hausarztvertrag, `Verzeichnis::KASSE`): nur ausdrücklich gesetzt, nie aus einer Rechnung geschlossen.
- **Fragebogen zur Einwilligung (Basis ab 0.22.0-beta.359):** Der Knopf unter Praxis → Verzeichnis bzw. die Meldung `anfordern` setzt am Eintrag
  `anfrage` (Zeit). Das Modul Fragebogen liest `Verzeichnis::anfragen()` jede Minute, legt eine Einladung mit dem eingestellten Bogen an
  (Vorgabe: Muster „Versand und Einwilligung“), schickt sie per E-Mail, ohne E-Mail-Adresse per SMS, und meldet `einwilligung: "geschickt"` +
  `anfrage: "erledigt"`. Ausgefüllt und unterschrieben meldet es Wünsche, Kontakt und `einwilligung` (gilt dann als schriftlich).
  Bedeutungen je Antwort: Fragebogen `auswahl` mit `versand`, `dokversand` (mail|nein), `einwilligung` (ja|nein); Signatur `einzel` genauso.
- **Suche in der Leiste** (core.js, jede Seite der Basis und der Module): `POST /patienten/suche` {q} mit dem Kopf `X-Praxisherz-Suche: 1` und dem Recht auf das Verzeichnis → `treffer` [{id, name, geburt}], höchstens sechs,
  ab drei Zeichen, nie Nummern. Der Name steht nur im Körper, nie in einer Adresse. Module brauchen dafür nichts.
- **Recht:** Die Seite Praxis → Verzeichnis und die Patientenwahl aller Module (`GET /patienten/wahl?q=`, nur Nummer, Namen, Geburtsdatum, Geschlecht)
  brauchen das Recht der Basis „Patienten“ (`core:patienten`, MFA hat es).

### Feste Einträge mit Bereichen (Basis ab 0.22.0-beta.405)

Feste Einträge (Praxen, Pflegeheime, Labore …) haben Name, Kurzname, Gruppe, Symbol und Wege: Telefon, Fax, E-Mail, KIM-Adresse. Dazu
beliebig viele **Bereiche** (Wohnbereich, Station, Stockwerk) mit eigenem Namen, Kurznamen, Symbol, Wegen und Bemerkung.

- **Lesen:** `$k = PraxisherzPatienten::verzeichnis()`, dann `$k::festWege($suche)` – flache Liste aller Wege, je Zeile `rid`, `bid`,
  `pos` (0 = die Einrichtung selbst, sonst Bereich), `name`, `kurz`, `symbol`, `gruppe`, `bereich`, `bereich_kurz`, `bereich_symbol`,
  `telefon`, `fax`, `email`, `kim`, `notiz` und `benennung` (Kurzname der Einrichtung, sonst ihr Name, dahinter Kurzname des Bereichs,
  sonst sein Name – z. B. „APH Beispiel WB Garten“). `$k::festZurNummer($nummer, 'fax'|'telefon')` liefert den Weg zu einer Nummer.
  Vor dem Aufruf `method_exists($k, 'festWege')` prüfen (ältere Basis). Symbole: Namen aus `Verzeichnis::SYMBOLE` (Symboltabelle der
  Basis) oder ein Zeichen aus `Verzeichnis::ZIFFERN` (UG, EG, 1–9; als kleine runde Marke zeigen, es gibt kein Bild dazu).
- **Melden (nur zum Anlegen):** `PraxisherzPatienten::melden(['fest' => ['name' => …, 'kurz' => …, 'symbol' => …, 'gruppe' => …,
  'notiz' => …, 'telefon' => …, 'fax' => …, 'email' => …, 'kim' => …]])`. `name` und mindestens ein Weg sind Pflicht. Die Basis legt den Eintrag an,
  wenn sie keinen der Wege kennt (Fax, KIM, E-Mail, sonst Telefon) und es nicht genau einen Eintrag gleichen Namens gibt; sonst füllt sie dort höchstens leere
  Wege. Vorhandenes wird nie überschrieben. Gehört die E-Mail-Adresse oder Nummer einem Patienten, wird die Meldung verworfen. Geändert und gelöscht wird nur
  auf der Seite der Basis. Gedacht für „Empfänger merken“ und „Ins Verzeichnis“ am Absender (Dokumente).

## KI-Anbieter der Basis (Verbindung `ki`, ab `core_api = "7"`)

Die Zugänge zu KI-Diensten liegen nur in der Basis (Einrichtung → Verbindungen → KI-Anbieter). Ein Modul mit der Verbindung `ki` bekommt in
seiner Verbindungsdatei `ki` = `{"ausgang": "<Ordner>", "anbieter": [{"id", "name", "art": lokal|ionos|openai, "extern", "modell", "modell_ton", "bereit", "plaetze", "ersatz"}]}`
– nie Adresse oder Schlüssel. `extern` = der Anbieter steht außerhalb des Praxisnetzes; `bereit` = eingerichtet und (bei externen) in der
Basis bestätigt. Ob Inhalte an einen externen Anbieter gehen dürfen, entscheidet zusätzlich das Modul (eigene Zustimmung je Aufgabe).

Aufträge legt das Modul in seinen Ordner `/var/spool/praxisherz/ki/<modul>`: `<job>.json` (erst unter `.neu` schreiben, dann umbenennen) mit
`{"art": "text", "anbieter": "<id>", "anweisung": "…", "text": "…", "modell": "<leer = Vorgabe des Anbieters>", "json": true|false}` oder
`{"art": "ton", "anbieter": "<id>", "modell": "", "sprache": "de"}` mit der Aufnahme daneben als `<job>.ton` (WAV, WebM, Ogg oder MP4, höchstens 25 MB). Der Dienst `praxisherz-ki` der Basis
arbeitet je Anbieter so viele Aufträge gleichzeitig ab, wie dort als „Gleichzeitige Anfragen“ eingestellt ist (`plaetze`, 1–8, Vorgabe 1;
Reihenfolge der Module einstellbar, Vorgabe Telefon zuerst; je Modul höchstens 600 je Stunde; älter als 15 Minuten = verworfen) und schreibt `<job>.ergebnis` mit `{"stand": "fertig"|"fehler", "text", "meldung", "zeit", "dauer"}`.

In PHP: `$k->kiAnbieter()`, `$job = $k->kiText($anbieter, $anweisung, $text, ['modell' => '', 'json' => false])`,
`$k->kiTon($anbieter, $datei, ['sprache' => 'de'])`, `$k->kiWarten($job, $sekunden)` (liefert den Text, wirft bei Fehler; bei Zeitablauf
enthält die Meldung „beschäftigt“ – dann später erneut versuchen und nicht als Fehlversuch zählen), `$k->kiErgebnis($job)`, `$k->kiAbbrechen($job)`.

**Nach Sprechern getrennt** (ab `core_api = "24"`): Mit `"sprecher": true` im Auftrag (`kiSchlange` als Schlüssel, `kiTon` als Option) fragt der Dienst mit `response_format=diarized_json`
und liefert je Sprecherwechsel eine Zeile `[Sprecher 1] …`, nummeriert nach dem ersten Auftreten; ohne Angabe steht dort `[Sprecher unklar]`. Kann der Anbieter das nicht
(HTTP 400 oder 422, oder er übergeht die Angabe), kommt der Text ohne Sprecher wie sonst – kein Fehler, das Modul erkennt es am fehlenden `[Sprecher `. Die Nummern gelten nur
innerhalb einer Aufnahme und sagen nie, wer gesprochen hat. Lange Gespräche deshalb nicht in kurze Stücke teilen, sondern als eine komprimierte Datei schicken.

**Ersatz bei Ausfall** (freiwillig, seit 22.12.2026): Die Praxis stellt in der Basis je Anbieter einen Ersatz und eine Zeit ein („Ersatz nehmen nach“, seit
Beginn der Störung). Fällt der Anbieter aus, gehen eilige Aufträge und alles, worauf jemand wartet, sofort an den Ersatz, die Warteschlange nach dieser Zeit;
ist er planmäßig aus (nur zu den Praxiszeiten an), wartet alles wie bisher. Eine inhaltliche Ablehnung geht nie an den Ersatz. `kiAnbieter()` nennt ihn als
`ersatz` = `{"id", "name", "extern"}` oder `null`. **Ein Ersatz im Praxisnetz gilt ohne Zutun des Moduls, ein externer nur, wenn das Modul ihn am Auftrag
erlaubt** – also nach eigener Zustimmung für genau diesen Anbieter:

```php
$ersatz = $k->kiErsatz($anbieter, 'lang', $zugestimmt);   // Aufgabe kurz|lang|gespraech|ton; null = keiner eingetragen, false = extern ohne Zustimmung
$auftrag['ersatz'] = $ersatz;                             // kiSchlange; bei kiText und kiTon als Option 'ersatz'
```

Im Auftrag steht dann `"ersatz": {"anbieter": "<id>", "extern": true|false, "modell": "<Empfehlung für den Ersatz oder leer>"}` bzw. `false` (nie). Ein im Modul
gewähltes Modell gilt nur beim Hauptanbieter. Hat der Ersatz kein Modell für Aufnahmen, übernimmt er nur Texte. Dieselbe Angabe bekommen `kiRuht`, `kiFolgt`
und `kiAusfallSeit` (seit wann nichts mehr geht, 0 = alles gut) als zweites Argument, `true` als drittes für Aufnahmen. `kiErsatzFehlt($anbieter, $zugestimmt)`
liefert den Hinweis für die Einstellungen, wenn die Zustimmung fehlt; fehlt nur sie, bleibt die KI selbst nutzbar.

Die Zustimmung zum Ersatz ist ein eigener Haken je Anbieter (`kiErsatzHaken`, Feld `ersatz_ja[]`), der den gespeicherten Stand zeigt: `kiErsatzZustimmung`
rechnet beim Speichern den neuen Stand aus (`[Kennung => {anbieter, von, name, zeit}]`), Abwählen nimmt sie zurück. Danach `kiSchlangeOhneErsatz($bereich)`
rufen, damit auch schon Wartendes nicht mehr an den externen Ersatz geht; der nächste Lauf legt es ohne ihn neu an.

**Eilige Aufträge** (für Abläufe, bei denen ein Mensch wartet, z. B. das Gespräch am Telefon): Name beginnt mit `eil-`. Sie kommen vor allen
anderen, haben kurze Fristen (Text 25 s, Ton 20 s), verfallen nach 20 s ohne Bearbeitung, werden getrennt gezählt (3000 je Stunde und Modul)
und halten danach 20 s einen Platz des Anbieters frei. Nur dafür verwenden; alles andere bleibt ein gewöhnlicher Auftrag.

**Vorrang am eigenen KI-Rechner:** Aufträge des Moduls Doku (`VORN` in `ki.py`) kommen dort vor allen anderen außer den eiligen, unabhängig von der
eingestellten Reihenfolge, und danach bleibt 20 s ein Platz für den nächsten frei (nach dem Ton kommt der Entwurf). Was schon läuft, wird nicht
abgebrochen. Bei externen Diensten gilt die eingestellte Reihenfolge.

**Warteschlange** (ab `core_api = "16"`; für alles, worauf niemand warten muss – **neue Hintergrundaufgaben immer so**): Ist die KI nicht da (Rechner
aus, nur zu den Praxiszeiten an, ausgelastet, Stunden- oder Monatsgrenze erreicht), bleibt der Auftrag liegen und läuft von selbst, sobald es wieder
geht – nach Rang der Module, innerhalb eines Moduls zuerst, worauf jemand am Bildschirm wartet, dann die ältesten. Das Modul fragt bei jedem Lauf
nach, ohne zu warten:

```php
$auftrag = ['art' => 'text', 'anbieter' => $id, 'anweisung' => '…', 'text' => '…', 'modell' => '', 'json' => true];   // oder ['art' => 'ton', 'anbieter', 'datei', 'modell', 'sprache', 'sprecher']
$antwort = $k->kiSchlange('dok', (string)$nr, $auftrag);     // null = wartet noch, Text = fertig, RuntimeException = gescheitert (Fehlversuch)
if ($antwort !== null) { /* prüfen und speichern */ $k->kiSchlangeWeg('dok', (string)$nr); }
```

- `$bereich` und `$vorgang` sind die feste Kennung; dieselbe Eingabe wird nie doppelt abgelegt, eine geänderte ersetzt den alten Auftrag. Mehrere
  Teilaufträge eines Vorgangs unterscheidet `$teil`. Das Ergebnis bleibt liegen, bis das Modul gespeichert und `kiSchlangeWeg` gerufen hat.
- **Warten ist kein Fehlversuch.** Der Vorgang bleibt für das Team sofort benutzbar, mit dem ruhigen Vermerk `$k->kiFolgt($anbieter)`
  („KI folgt, sobald der KI-Rechner an ist.“); `$k->kiSchlangeWartet($bereich, $vorgang)` sagt, ob noch etwas wartet. Das späte Ergebnis darf
  nichts überschreiben, was inzwischen von Hand eingetragen wurde.
- Zu Beginn jedes Laufs `$k->kiSchlangeNur($bereich, [Kennungen, die es noch brauchen])`: Gelöschtes und Erledigtes verlässt die Schlange. Beim
  Ausschalten der KI mit leerer Liste.
- Knopf im Browser: `$k->kiSchlangeWarten($bereich, $vorgang, $auftrag, $teil, $sekunden)` wartet höchstens so lange, bei ausgeschaltetem Rechner
  (`$k->kiRuht($anbieter)`) gar nicht; `null` = „kommt nach“, und der nächste Lauf des Moduls muss das Ergebnis abholen.
- Grenzen: 300 Aufträge und 300 MB je Modul, 1 GB freier Platz; darüber liefert `kiSchlange` `null`, ohne abzulegen (der nächste Lauf reicht nach).
  Nach drei Tagen (Tage, an denen ein Server mit Praxiszeiten planmäßig aus ist, zählen nicht; höchstens 30) endet ein Auftrag als Fehler. Scheitert er
  bei erreichbarem Anbieter (Zeitablauf, HTTP 429 oder 5xx, abgebrochenes Hochladen), pausiert er immer länger, und andere kommen dazwischen dran.
  Nach acht Fehlschlägen, zwischen denen der Anbieter andere Aufträge erledigt hat, endet er als Fehler, ohne solchen Vergleich nach 24 Zeitabläufen.
  Ein Ausfall des Dienstes zählt nicht, und was er nicht angenommen hat, steht in keiner Stunden- oder Monatsgrenze.
- Den Vergleichsstand für Eingetragenes festhalten, sobald feststeht, dass die KI kommt, nicht erst beim Einreihen. Wünsche per Knopf und das
  Aufräumen mit `kiSchlangeNur` unter eine gemeinsame Sperre, sonst wirft ein laufender Dienst einen eben bestellten Auftrag weg.

Format: `w-<40 Hex>.json` (dazu `.ton`; leere Datei `.vor` = jemand wartet am Bildschirm). Der Dienst schreibt alle 30 Sekunden `schlange.stand` in den
Ordner des Moduls: `{"zeit", "anbieter": {"<id>": {"grund": aus|schlaeft|grenze|stunde|fehler|beschaeftigt, "ab": Unix-Zeit|0, "seit": Beginn
eines Ausfalls|0, "ersatz": "<id des Ersatzes, der einspringen kann>"|"", "ersatz_ab": ab wann er auch Wartendes übernimmt|0}}}`.

Tests stellen den Dienst mit `PraxisherzModul::$kiNachbau = fn(array $auftrag, ?string $ton): string` nach. Personenfelder gehören nie in einen Auftrag.

### „Mit KI erstellen“ (ab `core_api = "12"`)

Module, die Vorlagen von der KI entwerfen lassen, nutzen den gemeinsamen Assistenten (beschreiben → prüfen → übernehmen):

- **Seite:** ein Knopf `<button type="button" data-ki-entwurf="<pfad>/ki-entwurf" data-ki-csrf="…" data-ki-ziel="<CSS-Auswahl>" data-ki-titel="Fragebogen"
  data-ki-platz="Beispieltext">`. `core.js` (`Praxisherz.kiAssistent`) setzt den Assistenten hinter das Ziel und schickt JSON an die Route
  (Kopf `X-Praxisherz-Csrf`): `{aktion: "anbieter"}`, `{aktion: "start", beschreibung, anbieter, extern_ok[, vorher, wunsch]}`, `{aktion: "stand", job}`,
  `{aktion: "uebernehmen", entwurf}`.
- **Route des Moduls:** prüft Recht und CSRF und ruft `PraxisherzKiEntwurf::route($k, $anweisung, $pruefen, $speichern)`. `$anweisung` verlangt vom Modell
  JSON; `$pruefen(array $json)` liefert `['titel', 'vorschau' => [[Text, klein], …], 'entwurf' => array]` oder wirft `InvalidArgumentException` – es muss
  auch einen schon geprüften Entwurf annehmen (Übernehmen schickt ihn zurück, er wird erneut geprüft); `$speichern(array $entwurf)` speichert
  **ausgeschaltet** und liefert die Adresse zum Bearbeiten.
- **Regeln:** In die Anweisung gehören das Format und Verbote (keine erfundenen Zahlen, kein geschützter Wortlaut). Hinaus geht nur die Beschreibung der
  Anwender; nie Patientendaten in einen Auftrag. Externe Anbieter nur mit dem Haken im Assistenten. Ergebnisse nur als Text anzeigen. Das Modul braucht
  die Verbindung `ki` in `module.toml`.

## Dienstplan und Arbeitsplätze (Personal ↔ Aufgaben)

Austauschordner `dokumente_personal` (beide Module melden ihn mit `[[exchange]]` an). Personal schreibt `abwesend.json` (0660, erst `.neu`, dann
umbenennen): `{"format": 1, "von": "JJJJ-MM-TT", "bis": "JJJJ-MM-TT", "tage": {"JJJJ-MM-TT": ["anmeldename", …]}}` – je Tag von heute bis in
drei Wochen, wer ganztägig genehmigt abwesend ist. Nie die Art der Abwesenheit, kein Name, kein Grund. Dokumente liest die Datei nur
(Vertretung beim Vidieren) und beachtet sie nicht mehr, wenn `bis` vor heute liegt. Wer wen vertritt, steht nicht hier, sondern kommt mit der
Personenliste der Basis (`vertretung`).

Austauschordner `personal_telefon` (beide Module melden ihn mit `[[exchange]]` an): Personal schreibt dieselbe Datei `abwesend.json` auch dorthin.
Telefon liest sie nur: Rückfragen an abwesende Ärztinnen und Ärzte sieht die eingetragene Vertretung, Antworten für fehlende Personen stehen für alle
unter „Neu“, und Anliegen fehlender Personen lassen sich mit einem Klick übernehmen. Angezeigt wird nur „fehlt heute“, nie ein Grund.

Austauschordner `personal_tasks` (beide Module melden ihn mit `[[exchange]]` an). Dateien 0660, erst unter `<name>.neu` schreiben, dann umbenennen.
Aufgaben schreibt `plaetze.json` (`{"format": 1, "plaetze": [{"id", "name", "farbe"}]}`; `farbe` 1–20 = Farbe der Basis, fehlt ohne Wahl), Personal liest daraus die Arbeitsplätze für den Dienstplan nur, solange die Basis keine Bereiche führt (sonst `$k->bereiche()`; für Hintergrunddienste gemerkt).
Personal schreibt `dienstplan.json` (`{"format": 1, "tage": {"JJJJ-MM-TT": {"<anmeldename>": [[von, bis, platz], …]}}}`, Minuten seit Mitternacht): nur veröffentlichte Wochen,
heute bis 21 Tage voraus, nur Dienste mit Arbeitsplatz und verknüpftem Konto. Wechselt der Arbeitsplatz innerhalb eines Dienstes (nach einer Pause oder zu einer Uhrzeit),
steht je Block eine Zeile (Blöcke ohne Arbeitsplatz fehlen); sonst eine Zeile für den ganzen Dienst. Aufgaben nimmt den Platz des laufenden, sonst des ersten Dienstes des Tages; „selbst gewählt“ geht vor.
Keine Gehalts-, Urlaubs- oder Krankheitsangaben im Ordner.

## Abwesende in der Teambesprechung (Personal → QM)

Austauschordner `personal_qm` (beide Module melden ihn mit `[[exchange]]` an): Personal schreibt dieselbe Datei `abwesend.json` auch dorthin, hier zusätzlich
für die 14 Tage davor (`von`), weil ein Protokoll oft erst später fertig wird. **Nur Anmeldenamen je Tag, nie Art oder Grund der Abwesenheit.** Das QM wählt
diese Personen in der Teambesprechung nicht als anwesend vor und zeigt „abwesend“. Ohne das Modul Personal sind alle vorgewählt.

### Zettel zum Termin: Kalender → Terminzettel

Austauschordner `kalender_terminzettel` (beide Module melden ihn mit `[[exchange]]` an; Dateien 0660, erst unter anderem Namen, dann umbenennen).

- `<32 Hex>.json` (Kalender): `{"format": 1, "zeit": <Unix>, "drucker": "<Warteschlange>", "breite": 58|80, "termine": [{"tag": "2027-01-14", "uhr": "10:05", "art": ""|"anruf"}], "hinweise": ["Bitte beachten: …"]}`.
  Nie Name, Terminart, Anlass oder Rufnummer. Höchstens 60 Termine, nach 60 Sekunden ungültig.
- Freiwillig `"link": {"adresse": "https://…/?pt#…", "art": "aendern"|"absagen", "termine": <Zahl>}`: ein QR-Code für den ganzen Zettel, mit dem der Patient seine Termine ändert oder absagt. Der Kalender schickt ihn nur,
  wenn der Link gilt. `termine` = so viele Codes stehen in der Adresse; das sind immer die nächsten. `art` sagt, ob sich wenigstens einer verschieben lässt. Terminzettel nimmt nur genau diese Form (https, höchstens 8 Codes, höchstens
  331 Zeichen) und druckt sonst ohne Code. Mit Code entfällt der QR-Code zur Absage per E-Mail. Der Link ist wie ein Schlüssel: nie protokollieren.
- `<32 Hex>.ergebnis` (Terminzettel): `{"stand": "gedruckt"|"fehler"}`; der Kalender löscht es nach dem Lesen, Übriges verschwindet nach einer Stunde.
- Terminzettel nimmt einen Auftrag durch Umbenennen und löscht ihn vor dem Druck. Liegt er nach 4 Sekunden noch da, zieht ihn der Kalender zurück und druckt den schlichten Zettel selbst.

## Besetzung und fehlende Personen (Personal → Kalender)

Austauschordner `kalender_personal` (beide Module melden ihn mit `[[exchange]]` an). Personal schreibt `besetzung.json` (0660, erst `.neu`, dann umbenennen, nur bei Änderung), der Kalender liest sie nur:
`{"format": 1, "von": "JJJJ-MM-TT", "bis": "JJJJ-MM-TT", "mindest": true, "knapp": ["JJJJ-MM-TT", …], "weg": {"<anmeldename>": {"JJJJ-MM-TT": "ganz"|"vm"|"nm"}}}`.
`von` = heute, `bis` = 400 Tage später (`knapp` nur für die ersten 92). `mindest`: Ist eine Mindestbesetzung eingestellt? `knapp`: Tage unter der Mindestbesetzung (Personal → Einstellungen → Dienstplan → Mindestbesetzung), ohne Feiertage, Schließtage und Tage, an denen niemand arbeitet; wer nur halb fehlt, zählt als anwesend. `weg`: wer wann fehlt (`vm` = vormittags nicht da, `nm` = nachmittags nicht da). **Nur Anmeldename und Tag, nie Name, Art oder Grund der Abwesenheit.** Es zählen nur genehmigte Abwesenheiten. Praxisurlaub steht nicht darin, er kommt aus Praxis → Öffnungszeiten.
Fehlt die Datei oder ist sie unlesbar, gilt niemand als abwesend und kein Tag als unterbesetzt; Tage außerhalb von `von` bis `bis` gelten als nicht gemeldet, eine Datei mit einem `von` älter als sieben Tage wird nicht beachtet. Wird Personal entfernt, löscht es die Datei. Beispiel: `modules/personal/tests/besetzung-beispiel.json`.

### Wer ist wo eingeteilt? (`dienste.json`)

Im selben Ordner, genauso geschrieben: Zahl der eingeteilten Personen je Arbeitsplatz (Bereich der Basis). **Nur Zahlen, nie eine Person, ein Name oder ein Grund.**

```json
{"format": 1, "von": "2027-01-12", "bis": "2028-02-16", "standard": true,
 "wochen": {"2027-01-11": "plan", "2027-01-18": "standard"},
 "muster": [{"3": [[480, 600, 2], [600, 720, 1]], "5": [[480, 780, 1]]}],
 "tage": {"2027-01-12": 0, "2027-01-19": 0}}
```

- `von` = heute (steht in den ersten 80 Byte), `bis` = 400 Tage später: Der Kalender vergibt Termine bis zu 366 Tage voraus.
- `standard`: Ist in Personal ein Standarddienstplan gewählt (Einstellungen → Dienstplan → Musterwochen → „Als Standard“)?
- `wochen`: Montag → `plan` (veröffentlichter Dienstplan) oder `standard` (Musterwoche; bei mehreren Wochen die, die an der Reihe ist). Ein Entwurf zählt nie. **Fehlt eine Woche, gibt es für sie keine Angabe: Der Kalender sperrt dort nichts.**
- `tage`: Tag → Stelle in `muster` (ab 0). **Fehlt ein Tag in einer genannten Woche, ist dort niemand eingeteilt.** Im Standard fehlen Feiertage und Schließtage, Sonderöffnungen nicht.
- `muster`: jeder verschiedene Tag einmal. Nummer des Bereichs → Abschnitte `[von, bis, Zahl]` in Minuten seit Mitternacht (Ortszeit), sortiert, ohne Überschneidung, Zahl 1–99. Eine Lücke heißt: niemand.

Pausen mit Uhrzeit und Wechsel des Arbeitsplatzes sind eingerechnet, Pausen nur in Minuten nicht. Dienste ohne Arbeitsplatz kommen nicht vor. Genehmigte Abwesenheiten sind abgezogen (halbe Tage teilen sich um 12 Uhr), auch im Standard; offene Anträge zählen nicht.
Eine Person zählt je Arbeitsplatz und Zeit nur einmal, auch ohne Konto; vor dem Eintritt und nach dem Austritt nicht. Führt die Basis keine Bereiche, bleiben `wochen`, `muster` und `tage` leer.
Fehlt die Datei, ist sie ungültig, größer als 1 MB oder `von` älter als sieben Tage, gelten nur die Terminzeiten. Beispiel: `modules/personal/tests/dienste-beispiel.json`.

### Was der Kalender mit anzeigt (`plan.json`)

Im selben Ordner, genauso geschrieben: für die Ansichten Tag, Woche und Jahr. Auf freie Zeiten wirkt davon nichts. **Von Abwesenden nur der kurze Name und der Zeitraum, nie Art oder Grund.**

```json
{"format": 1, "stand": "2027-01-12", "von": "2027-01-01", "bis": "2028-12-31",
 "team": [{"name": "Carla M.", "halb": "", "von": "2027-02-08", "bis": "2027-02-12"}],
 "lehr": [{"name": "Paul R.", "art": "PJ", "von": "2027-09-20", "bis": "2027-11-12"}],
 "knapp": ["2027-02-08"]}
```

- `stand` = heute (steht in den ersten 80 Byte), `von` und `bis` = laufendes und nächstes Kalenderjahr.
- `team`: genehmigte Abwesenheiten, je Person zusammengefasst; `halb` = `""` (ganzer Tag), `vm` oder `nm`. Offene Anträge und Praxisurlaub fehlen. Heißen zwei Personen kurz gleich, steht der volle Name da.
- `lehr`: geplante und geleistete Zeiträume der Lehrpraxis, `art` = `Block`, `Famulatur` oder `PJ`. Anfragen fehlen.
- `knapp`: Tage unter der Mindestbesetzung ab heute, gerechnet wie in `besetzung.json`, hier bis `bis`.

Der Kalender prüft jeden Eintrag einzeln und lässt Unlesbares weg; eine Datei mit `stand` älter als sieben Tage oder über 1 MB beachtet er nicht. Fehlt sie (kein oder ein älteres Modul Personal), fehlen nur diese Angaben.
Beispiel: `modules/personal/tests/plan-beispiel.json`.

## Aus anderen Modulen in „Mein Tag“ (Telefon, Dokumente, Doku, QM → Aufgaben)

Seit Basis 0.22.0-beta.373 (Wunsch des Nutzers 17.12.2026: Aufgaben nicht doppelt führen). Wiedervorlagen im Telefon, Aufgaben zu Dokumenten, Aufgaben aus dem Sprechzimmer in Doku und
Lesepflichten und Aufgaben aus der Teambesprechung im QM bleiben in ihrem Modul und werden dort erledigt; Aufgaben zeigt in „Mein Tag“ nur Zahlen mit Link dorthin.

Austauschordner `tasks_telefon`, `dokumente_tasks`, `doku_tasks`, `qm_tasks` (beide Module melden ihn mit `[[exchange]]` an). Dateien 0660, erst unter `<name>.neu`
schreiben, dann umbenennen. Aufgaben schreibt in jeden vorhandenen Ordner `plaetze.json` (`{"format": 1, "plaetze": [{"id", "name"}]}`) – Telefon und
Dokumente bieten die Arbeitsplätze als Ziel an. Das Modul schreibt `fuer-aufgaben.json`:

```json
{"format": 1, "eintraege": [{"ab": "JJJJ-MM-TT", "fuer": "", "art": "wiedervorlage", "n": 2}]}
```

- `ab`: ab diesem Tag zählt der Eintrag (Wiedervorlage: Tag der Wiedervorlage; Aufgabe: Fälligkeit, sonst Tag des Anlegens, bei der Teambesprechung der Tag der Besprechung; Lesepflicht: Tag der Vorlage).
- `fuer`: `""` = alle, `p:<id>` = Arbeitsplatz aus `plaetze.json`, `u:<anmeldename>` = eine Person.
- `art`: `wiedervorlage` | `aufgabe` | `lesen`; `n`: Zahl (1–99999).
- **Nie Inhalte:** kein Text, kein Titel, kein Patient, kein Absender. Titel, Wortlaut und Links stehen fest im Modul Aufgaben (`AndereModule::MODULE|ARTEN|LINKS`).

Aufgaben zählt je Modul, Art und Ziel, was heute fällig ist und die Person selbst, einen ihrer heutigen Arbeitsplätze oder alle betrifft.
Fehlt ein Modul, fehlt sein Ordner; dann geschieht auf beiden Seiten nichts.

## Erinnerungen abbestellen (Briefkasten → Fragebogen → Basis, Basis ab 0.22.0-beta.469)

Der Fragebogen legt nach jedem gelungenen Abgleich im Ordner der Verbindung `arbeitsplatz` ab (0660, zuerst als Punktdatei, dann umbenannt):

- `recall-briefkasten.json`: `{"format": 1, "url": "https://…", "abbestellen": true, "zeit": 1790000000}` – `abbestellen` nur, wenn der Briefkasten die Seite
  `/a/<Kennung>` kann (Feld `abbestellt` in der Antwort auf `/v1/abgleich`). Ist die Meldung älter als 15 Minuten, verschickt der Recall nichts.
- `recall-abbestellt-<Kennung>.json`: `{"format": 1, "kennung": "<22 Zeichen>", "stand": "weg"|"doch", "zeit": …}`. Die Basis kennt den Patienten zur
  Kennung, setzt „Erinnerungen“ auf Nein (bzw. zurück) und löscht die Datei. Quittiert wird beim nächsten Abgleich mit `abbestellt_quittung: [[Kennung, Stand]]`.

## Kontrolle für den Recall (Sono → Basis)

Beim Abschluss einer Untersuchung legt Sono im Ordner der Verbindung `arbeitsplatz` (`/var/spool/praxisherz/arbeitsplatz/sono`) höchstens eine Datei ab
(0660, zuerst als Punktdatei, dann umbenannt): `recall-<Kennung>.json`, höchstens 2 KB.

```json
{"format": 1, "kennung": "0123456789abcdef", "nummer": "4711", "geburt": "1970-04-01", "art": "schilddruese", "untersucht": "2026-12-23", "termin": "2027-06-23", "zeit": 1798000000}
```

- `kennung`: 16 Hex-Zeichen, zufällig, bleibt bei derselben Untersuchung gleich (wieder geöffnet und neu abgeschlossen ⇒ ersetzt den eigenen Eintrag); sie steht auch im Dateinamen.
- `art`: `abdomen` | `urogenital` | `carotis` | `echo` | `venen` | `schilddruese` | `thorax` | `aorta` | `frei`. Den Namen für Patienten führt die Basis
  (`Recall::SONO_ARTEN`, gleich mit `Recall::NAMEN` in Sono). Eine neue Untersuchungsart gehört an beide Stellen.
- `termin`: Tag der Kontrolle, nach `untersucht`; `""` = keine Kontrolle (mehr). Das schickt Sono nur, wenn bei der Basis noch eine frühere stehen kann.
- Untersuchung gelöscht: `{"format": 1, "kennung": "…", "geloescht": true}` (nur die Kennung). Zieht den eigenen Eintrag zurück, erledigt aber nichts anderes.
  Wird eine Untersuchung gelöscht oder ihre Art berichtigt, meldet Sono die Kontrolle der jüngsten übrigen Untersuchung der alten Art noch einmal; die Basis nimmt sie wieder auf.
- Kein Name, kein Befund, kein freier Text.

Die Basis (`Recall::sonoMeldungen`, jede Minute im Dienst `praxisherz-recall` und beim Öffnen der Seite) prüft jeden Wert, sucht den Patienten über
Patientennummer **und** Geburtsdatum im Verzeichnis, trägt den Termin ein (`recall.sqlite`, Anlass mit `quelle = sono`, `zusatz` = Art) und löscht die Datei.
Vor dem Lesen benennt sie jede Datei in `recall-<Kennung>.arbeit` um; was Sono inzwischen neu schreibt, liegt daneben und zählt beim nächsten Lauf. Zurückgezogen wird allein
über die Kennung, auch wenn das Verzeichnis Nummer oder Geburtsdatum inzwischen anders führt; ist eine Nachricht dazu gerade unterwegs, wartet die Datei.
Eine Untersuchung derselben Art mit späterem oder gleichem Tag erledigt den alten Eintrag; `frei` steht immer für sich. Steht der Patient nicht so im Verzeichnis, wartet
die Datei 7 Tage und verfällt dann; die Recall-Seite zeigt beides mit Zahl und Patientennummer. Angelegt wird dabei nie ein Patient, verschickt wird nichts.

## Kontrolle aus einem Brief für den Recall (Dokumente → Basis)

„Patient erinnern“ in Dokumente. **Eine Meldung entsteht nur, wenn eine Person auf „Vormerken“ klickt**; KI, Regeln, Stapel, „Gesehen“ und Hintergrunddienste
schreiben nie eine (Test `modules/dokumente/tests/erinnern.php`). Ordner der Verbindung `arbeitsplatz` von Dokumente:

- `erinnerung-anlaesse.json` (Basis → Dokumente, 0644): `{"format": 1, "anlaesse": [{"id": 0, "name": "Kontrolltermin", "vorlauf": 2, "wann": "einmal"}, …]}` = Auswahl der
  Anlässe, ohne Patienten; `vorlauf` in Wochen. `id` 0 = „Kontrolltermin“, solange die Basis ihn noch nicht angelegt hat. Fehlt die Datei (ältere Basis), zeigt Dokumente den Knopf nicht.
- `recall-<Kennung>.json` (Dokumente → Basis, 0660, zuerst als Punktdatei, dann umbenannt, höchstens 2 KB):
  `{"format": 1, "kennung": "<16 Hex>", "nummer": "4711", "geburt": "1970-04-01", "anlass": 0, "termin": "2027-06-01", "zeit": 1790000000}` bzw. zum Zurücknehmen
  `{"format": 1, "kennung": "<16 Hex>", "geloescht": true}`. **Nie Name, Art des Dokuments, Diagnose oder Text aus dem Brief.**

Die Basis (`Recall::briefMeldungen`) liest wie bei Sono: Patient nur über Nummer **und** Geburtsdatum, sonst wartet die Meldung 7 Tage und steht so lange auf der Recall-Seite.
Jede Meldung ist ein eigener Eintrag. Verschickt wird dadurch nichts; dafür gelten Klick, Einstellung und Einwilligung im Recall.

## Termin aus dem Recall (Basis ↔ Kalender)

Alles im Ordner der Verbindung `arbeitsplatz` des Kalenders (0660, zuerst als Punktdatei, dann umbenannt, höchstens 2 KB). Anlass, Name und Nachricht gehen nie an den
Kalender, die Uhrzeit nie an die Basis; Terminart und Tag nur bei einem Termin über die Warteliste (unten).

- `terminzeiten.json`: je Terminart zusätzlich `link` (true = ein persönlicher Terminlink ist möglich). Nur solche lassen sich am Anlass wählen.
- `recall-link-<32 Hex>.json` (Basis → Kalender): `{"format": 1, "kennung": "<32 Hex>", "art": "<Kennung der Terminart>", "nummer": "4711", "geburt": "1970-04-01", "zeit": …}` –
  bitte einen persönlichen Terminlink anlegen. Der Kalender schickt dafür nie eine SMS; der Link steht in der Nachricht des Recalls.
  Beim Anlass für DMP-Patienten fragt die Basis auch ohne Terminart (`"art": ""`): Terminart, erster und letzter Tag kommen dann aus der Einladung (unten).
- `recall-bogen-<32 Hex>.json` (Basis → Kalender): `{"format": 1, "kennung": "<32 Hex>", "mit": true, "zeit": …}`, nur wenn ein Link zum Fragebogen gemeldet war: Stand er in der Nachricht? In eine SMS passt er oft nicht
  (höchstens 320 Zeichen); dann geht nur der Terminlink hinaus, und der Fragebogen folgt nach der Buchung. Solange die Praxis keinen eigenen SMS-Text hat, nimmt die Basis vorher einen kürzeren, in den beide Links meist passen.
  `true` kommt mit der Übergabe an den Versand. Geht die Nachricht nicht hinaus, wird sie zurückgeholt oder kommt die E-Mail zurück, folgt dieselbe Datei mit `false`: Der Patient hat den Fragebogen nicht.
- `recall-<16 Hex>.json` (Kalender → Basis), zwei Arten:
  - `{"was": "link", "link": "<32 Hex>", "adresse": "https://…"}` – leere Adresse = es geht nicht (keine freie Zeit, schon ein Termin dieser Art). Kommt 15 Minuten keine Antwort,
    geht die Nachricht ohne eigenen Link hinaus. Freiwillig dazu `"bogen": "https://…"` (höchstens 200 Zeichen, auch bei leerer `adresse`) = Link zum Fragebogen für den Platzhalter `{{fragebogen}}`.
    Der Kalender wartet darauf höchstens 8 Minuten.
  - `{"was": "termin", "stand": "vergeben"|"verlegt"|"abgesagt", "tag": "JJJJ-MM-TT", …}` mit genau einem Verweis: `link` (32 Hex), `posten` (Nummer der Erinnerung) oder `sono` (Kennung aus der Meldung von
    Sono); bei `posten` und `sono` dazu `nummer` und `geburt`, die zum Eintrag passen müssen. „vergeben“ erledigt die Erinnerung, „abgesagt“ holt sie zurück
    („abgesagt“ heißt auch: nicht erschienen, bis 7 Tage nach dem Termin). `tag` (nicht bei „abgesagt“, ab Kalender beta.13) = Tag des Termins: Von ihm aus rechnet die Basis die nächste Erinnerung, ohne ihn von heute.
    „verlegt“ = nur ein neuer Tag, hakt nie ab; hat die Basis „vergeben“ noch nicht gelesen, kommt „vergeben“ mit dem neuen Tag.
  - **Termin über die Warteliste:** `{"was": "termin", "warteliste": true, "stand": "vergeben", "nummer": "4711", "geburt": "1970-04-01", "art": "<Kennung der Terminart>", "tag": "JJJJ-MM-TT"}`, sobald ein Patient
    ein Angebot annimmt oder als Wartender einen Termin dieser Terminart bekommt. Der Kalender weiß nicht, ob jemand im Recall steht, und schickt es deshalb für jeden mit Patientennummer. Neuer Tag oder andere Terminart: dieselbe
    `kennung` noch einmal; weg: `{…, "warteliste": true, "stand": "abgesagt"}` ohne Patient. Die Basis (`Recall::wartelisteMeldung`) hakt nur ab, wenn genau eine offene Erinnerung des Patienten einen Anlass mit
    dieser Terminart hat und spätestens vier Wochen nach dem Termin fällig wird. Ohne Terminart am Anlass oder bei mehreren passenden steht dort nur „Hat Termin am …“. Gespeichert wird allein der Tag.
    Ist die Erinnerung schon wegen eines anderen Termins erledigt, bleibt sie es, bis beide abgesagt sind (`posten.termin_ab` = 2).
  Liegt die Nachricht zu einer vergebenen Erinnerung noch im Ausgang, holt die Basis sie zurück (`<auftrag>.zurueck` statt `.json`); steht mehr darin, geht der Rest nach fünf Minuten neu hinaus.

**Adresse zum Vergeben:** `/kalender/vergeben?recall=posten:<Nummer>|sono:<16 Hex>&fuer=sono-<Untersuchungsart>&wunsch=JJJJ-MM-TT` (alles freiwillig). Nie Name, Nummer oder
Geburtsdatum in der Adresse: Es gilt der Patient des Tabs. `fuer` = der Kalender merkt sich die zuletzt gewählte Terminart und wählt sie beim nächsten Mal vor. Die offenen Vorgaben
bekommt die Seite im Browser über das Ereignis `ph-recall` der Patientenkarte (nur mit dem Recht „Recall“).

## Vertretungsanfrage (Basis → Fragebogen → Basis, Basis ab 0.22.0-beta.377)

Die Basis fragt für ihre Urlaube bei Vertretungspraxen an (Praxis → Öffnungszeiten → Vertretung). Hat das Modul Fragebogen die Verbindungen
`zeiten` und `arbeitsplatz`, schickt es die E-Mail mit einem Link zu einer Antwortseite im Briefkasten (ohne Geburtsdatum); sonst schreibt die
Basis selbst (Antwort per E-Mail, Eintrag von Hand).

- **Auftrag:** im Paket `zeiten` das Feld `anfragen` (höchstens 8, je höchstens 3 Tage lang): `kennung` (16 Hex), `email`, `name`/`praxis`
  (Name der angefragten Praxis), `von` (unsere Praxis), `betreff`, `text` (Anschreiben ohne Link), `text_online` (mit Platzhalter `{{link}}`),
  `urlaube` [{`id` (16 Hex, Kennung des Urlaubs der Basis), `titel`, `zeitraum` (Text), `notiz`, `tage` = Praxistage JJJJ-MM-TT}]. Keine Patientendaten.
- **Fragebogen:** je Kennung einmal (Merkliste `vt_erledigt`): Einladung (Spalte `vertretung`, nie in den Listen) mit Antwortseite – je Urlaub
  `vu<i>` Auswahl ganz | an einzelnen Tagen | leider nicht, `vt<i>` Tage (bei „an einzelnen Tagen“), `vnotiz`, `vname` –, E-Mail über den
  Nachrichten-Ausgang. Ohne Briefkasten geht `text` hinaus.
- **Rückmeldung** in den Ordner der Verbindung `arbeitsplatz` (`/var/spool/praxisherz/arbeitsplatz/fragebogen`, Dateien 0660):
  `vertretung-<kennung>.stand.json` {format 1, kennung, ok, online, meldung, zeit} und nach dem Ausfüllen `vertretung-<kennung>.json`
  {format 1, kennung, antworten [{urlaub, stand ganz|teil|nein, tage}], notiz, name, zeit}. Die Basis liest und löscht beide beim Öffnen der
  Öffnungszeiten und der Startseite (`Vertretungsanfrage::einsammeln`) und trägt die Antwort in den Urlaub ein (nur Tage, die noch Praxistage sind).

## Patientenübergabe zwischen Modulen

Ein Patient, der in einem Modul aus T2med geöffnet wurde (mit T2med-Kontext und Zugriffstoken), lässt sich an ein anderes Modul
weitergeben, damit dieses ebenfalls in die Akte schreiben kann (z. B. Signatur → Kasse: Zahlung dokumentieren). Weg und Regeln:

- **Gemeinsamer Austauschordner** beider Module (`[[exchange]]` in beiden `module.toml`, z. B. `/var/spool/praxisherz/austausch/kasse_signatur`).
  Nur die beiden Modulbenutzer haben Zugriff (ACL der Basis).
- Das abgebende Modul würfelt `code` = 32 Hex-Zeichen (16 zufällige Bytes). Der Code steht **nur** in der Adresse des Browsers, nie in
  einer Datei. Es schreibt `uebergabe-<ziel>/<name>.json` (**Fassung 2**) mit
  - `name` = 32 Hex-Zeichen = `sodium_crypto_generichash('praxisherz-uebergabe-v2|datei', <16 Bytes des Codes als Schlüssel>, 16)`,
  - Inhalt `{"v": 2, "von", "zeit", "daten"}`; `daten` = Base64 von Nonce (24 Bytes) + `sodium_crypto_secretbox` über das JSON
    `{"kontext", "token", "bis", "zeit", "von"}` mit dem Schlüssel
    `sodium_crypto_generichash('praxisherz-uebergabe-v2|schluessel', <16 Bytes des Codes als Schlüssel>, 32)`.
  Die Datei allein (z. B. in einer Sicherung des Ordners) gibt damit weder Kontext noch Token her. Dateirechte 0660 (das Ziel muss lesen
  und löschen), erst unter einem Punktnamen (`.<name>.tmp`) schreiben, dann umbenennen.
- Der Browser geht **im selben Tab** zu `/<ziel>/#uebergabe=<code>` (Fragment, geht nicht an den Server und nicht ins Protokoll).
- Das Zielmodul löst einmalig ein: Datei lesen und **sofort löschen** (auch wenn sie sich nicht öffnen lässt), nur annehmen, wenn `v` = 2
  ist, die Entschlüsselung gelingt und das innere `zeit` höchstens **2 Minuten** alt ist; dann wie beim Aufruf aus T2med den Patienten
  über FHIR lesen (prüft Kontext und Token) und einen eigenen Vorgang anlegen. Der Zugang endet spätestens zu `bis` (ursprünglicher Aufruf
  plus 4 Stunden). Eine unbekannte Fassung wird abgelehnt, nie geraten.
- **Aufräumen von beiden Seiten:** Nicht eingelöste Dateien (Tab geschlossen) verfallen nach 2 Minuten. Das abgebende Modul löscht sie bei
  jeder neuen Übergabe, bei seinen Seitenaufrufen und in seinem Dauerdienst (Signatur: `Uebergabe::aufraeumen`, `paddienst.py`); das
  Zielmodul löscht bei jedem Einlösen alles im Ordner, was älter als 5 Minuten ist.
- Dateien ohne `v` werden nicht angenommen.
- Ohne T2med-Zugang (Patient von Hand) gibt es keine Übergabe mit Token; dann reicht die Übergabe der Angaben (z. B. Kasse → Signatur mit
  `#uebergabe=<base64url-JSON>`). Positionen in `leistungen` tragen freiwillig `id` (32 Hex, nur bei Leistungen mit „Unterschrift erforderlich“) und
  `fertig: 1` (schon unterschrieben; zählt für die Wahl der Vorlage nicht mehr). Rückweg `kasse_signatur/an-kasse/<Vorgang>.json` mit freiwilligem
  `deckt` = Liste aus {`id`?, `code`, `label`}: für diese Leistungen gilt das Dokument. Fehlt `deckt`, gilt es für alle; eine leere Liste heißt für keine.
  Zum Nachsehen nach einem Abbruch (Kasse und Signatur je ab core_api 20): Die Kasse hält „wird geschrieben“ in `an-kasse/<Vorgang>.marke` fest und antwortet in `von-kasse/<Vorgang>.json` mit `marke` (Text der
  `PraxisherzMarke`); die Frage „Steht der Eintrag in T2med?“ stellt die Signatur und gibt die Antwort als `marke` im nächsten Auftrag mit. Ohne das Feld bleibt es beim bisherigen Ablauf.

Umgesetzt: Signatur → Kasse (Knopf „Zur Kasse“ in der Patientenkarte, Signatur `src/Uebergabe.php`, Kasse `App::uebergabeEinloesen`).

### Patient für alle Module im selben Tab (Basis ab 0.22.0-beta.254)

**Patient aus GDT (Basis ab 0.22.0-beta.360, Wunsch des Nutzers 17.12.2026):** Kam der Patient über das GDT-Gerät in ein Modul (Kontext `gdt-…`),
gibt `PraxisherzUebergabe::schreiben(…, $daten)` mit dem Datenordner des abgebenden Moduls Patient, Arbeitsplatz und Frist des Auftrags weiter
(ohne Zugang zu T2med; `lesen()` liefert `art = gdt`, `patient`, `platz`). Das Zielmodul legt mit `PraxisherzGdt::uebernehmen($k, $daten, $d)` einen
eigenen Kontext mit seiner Aktion an und schreibt das Ergebnis als **Ergebnis ohne Messauftrag** an sein GDT-Gerät zurück (in T2med „Annahme ohne
Messauftrag“, so in den Gerätedateien der Basis). Dafür muss GDT im Zielmodul an sein; sonst meldet es, den Patienten dort aus T2med zu öffnen.
Eine FHIR-Übergabe kann zusätzlich `patient` (Nummer, Name, Geburtsdatum, Geschlecht) tragen: Hat das Zielmodul GDT, aber kein FHIR, übernimmt es
ihn genauso (`PraxisherzGdt::alsGdt($k, $d)` entscheidet das für alle Module)
(Sono, Fragebogen, Telefon und Kasse geben ihn mit). Dokumente bietet den Patienten des Tabs im Patientenfeld mit einem Klick an.

Kasse, Signatur, Sono, Fragebogen, (seit 0.22.0-beta.257) Telefon und (seit 0.22.1-beta.4) Doku teilen sich den Patienten eines Browser-Tabs. Im Telefon gilt er zusätzlich nur
für diesen Browser (Cookie `tf_platz`), nicht für die Person an einem anderen Browser. Gemeinsame Teile der Basis:

- **Browser:** `Praxisherz.patient` (`core.js`), gespeichert im `sessionStorage` `ph-patient` = `{id, zeit, modul, pfad, ref, csrf, name, geburtsdatum, nummer}`
  (nie ein Token; `ref` = Besuch der Kasse bzw. T2med-Kontext, `csrf` = Marke des abgebenden Moduls). Nach 4 Stunden vergessen.
  - `merken({...})` nur beim **Aufruf aus T2med** (neue `id`; gleiche `modul` + `ref` behalten die `id`). Übernahmen merken nie neu.
  - `holen(modul, schon)` fragt beim abgebenden Modul eine Übergabe an (Kasse: `api.php` Aktion `patient_uebergabe` {visit_id, ziel} mit `X-Praxisherz-Csrf`;
    sonst `POST /<pfad>/patient-uebergabe` {praxisherz-csrf, kontext, ziel}) und liefert `{code, von, id}`. Fehler ⇒ `vergessen()`.
  - Jedes Modul speichert an seinem Patienten die Kennung `ph`. Gilt sie nicht mehr (`gilt(ph)` falsch: anderswo „Entfernen“ = `vergessen()` oder neuer
    Aufruf aus T2med), entfernt es seinen Patienten und holt ggf. den neuen.
- **Server:** `PraxisherzUebergabe` in der Modulhilfe: `schreiben(von, ziel, kontext, token, bis, fhirBasis)` → Code, `lesen(von, ziel, code)` →
  `{kontext, token, bis, basis, von}`. Ordner = Austauschordner des Paars (`uebergabe-<ziel>/`), Format Fassung 2 wie oben, inneres JSON zusätzlich mit
  `basis` (FHIR-Adresse; leer = die der Basis). Gültig 120 s; der übernommene Zugang endet spätestens zu `bis`.
- **Ziel:** Kasse `uebergabe_einloesen` {code, von}; Signatur, Sono, Fragebogen, Telefon `POST /<pfad>/uebergabe-einloesen` {praxisherz-csrf, code, von}: wie ein Aufruf
  aus T2med (Patient sofort per FHIR gelesen), Antwort wie `start-einloesen`. Ausnahme Telefon: Es hat kein `start-einloesen` und antwortet `{ok, name}`
  (der Patient gilt dort für den Akteneintrag, je Browser oder je Person nach Einstellung). Ausnahme Doku: Es antwortet `{patient}` und legt kein Gespräch an;
  der Kontext geht mit der ersten Aufnahme an `POST /doku/neu`. Einem vorhandenen Gespräch ohne Patient ordnet Doku den Patienten des Tabs nie von selbst zu.
- Jedes Paar braucht einen Austauschordner (`[[exchange]]` in beiden `module.toml`). Ein neues Modul mit Patient: in `PraxisherzUebergabe::MODULE` aufnehmen
  und mit allen anderen anmelden.
- **Patient aus dem Telefonbuch oder von Hand (Basis ab 0.22.0-beta.264):** `Praxisherz.patient.waehlen({quelle: telefonbuch|hand, vorname, nachname,
  geburtsdatum JJJJ-MM-TT, nummer, geschlecht male|female|other|''})` speichert in `ph-patient` zusätzlich `quelle`, `vorname`, `nachname` (ohne `modul`, `pfad`, `ref`, `csrf`); `holen()` übergibt
  so einen Patienten nie. Die Suche fragt seit Basis 0.22.0-beta.358 die Basis: `GET /patienten/wahl?q=<Text>` (Recht der Basis „Patienten“, sonst 403 mit `fehler`)
  → `{treffer: [{nummer, vorname, nachname, geburt, geschlecht}], verzeichnis}` (höchstens 10, nur Patienten, nie Telefonnummern; jedes Wort muss passen). Ob es ein Verzeichnis
  gibt, sagt `body[data-verzeichnis]`. Mit Patientennummer legen Signatur (`vorgaenge.nummer`, DB 16) und Fragebogen
  (`einladungen.nummer`, DB 12) mit einem Zugang ohne Aufruf über `PraxisherzFhir::kontextOhneAkte` ab (Suche nach Nachname + Geburtsdatum, die
  Patientennummer muss genau passen); Sono übernimmt sie in den Auftrag.

## Schlüssel für Stiftdaten (Signatur ab `core_api = "26"`, Fragebogen ab `"27"`)

`/var/lib/praxisherz/sicherung/stiftdaten.json` (nur lesbar, 0644): `schluessel` (öffentlicher Punkt P-256, 65 Byte, base64) und `kennung` (`XXXX-XXXX`, Hex).
Die Datei fehlt, solange die Datensicherung nicht eingerichtet ist. Der geheime Teil steht nur auf dem Schlüsselblatt (`core/lib/praxisherz/stiftschluessel.py`).
Das Format im PDF beschreibt `modules/signatur/lib/padnachweis.py`; der Fragebogen (`src/Stiftdaten.php`) legt darin statt der Pad-Datei den Strichverlauf aus dem Browser ab (`art: "strichverlauf"`).

## Gemeinsame Symbole, T2med-Marke und Datumstasten (core_api 3, Basis ab 0.22.0-beta.115)

- `PraxisherzModul::symbol(string $name, string $klasse = 'ico'): string` liefert ein Symbol aus der Tabelle der Basis (`core/php/Symbole.php`), unbekannte Namen ergeben eine leere Zeichenkette.
- `PraxisherzModul::t2medMarke(string $titel = 'Patient aus T2med übergeben'): string` liefert die Marke mit rotem Herz und „T2med“. In allen Modulen gleich; nur für Patienten, die per FHIR aus T2med kamen.
- Im Browser (Seiten im Rahmen, `core.js`): `Praxisherz.symbol(name, klasse)` und `Praxisherz.t2medMarke(titel)` liefern fertige Elemente. Eingebettete Seiten ohne `core.js` nutzen `/assets/symbole.svg#<name>`.
- Datumsfelder (`input type="date"`) verstehen auf allen Seiten im Rahmen die Tasten **h** (heute), **g** (gestern), **m** (morgen), **+** und **−** (ein Tag vor bzw. zurück). Module müssen dafür nichts tun; `min`/`max` werden beachtet, `input` und `change` werden ausgelöst.
- `PraxisherzModul::hilfe(string $text): string` liefert den „?“-Knopf; die Erklärung erscheint beim Klick direkt darunter (core.js). `Praxisherz.meldung(text, ok, bei)` zeigt eine Meldung an Ort und Stelle; `data-frage="…?"` an Knopf oder Formular stellt eine Rückfrage ohne Browser-Fenster.
- `PraxisherzModul::wann(int $zeit, bool $uhr = true, ?int $jetzt = null): string` (Basis ab 0.22.0-beta.270) schreibt eine Zeit so, wie Listen sie überall zeigen: „heute 14:30“, „gestern 14:30“, „03.12. 14:30“, in einem anderen Jahr „03.12.2025 14:30“; `$uhr = false` lässt die Uhrzeit weg. Module, die mit einer älteren Basis laufen müssen, halten in einer eigenen Hilfsfunktion dasselbe Format.
- `PraxisherzModul::leer(string $symbol, string $text, string $knopf = ''): string` liefert den Leerzustand einer Liste (`p.muted.leerstand` mit Symbol).
- Bauteil `nav.unter-reiter` (Basis ab 0.22.0-beta.270): zweite Reiterzeile unter dem Seitenkopf mit `<a>`-Pillen, aktuelle mit `aria-current="page"`, Zähler als `<span class="n">`; Regeln in `docs/MODUL-GESTALTUNG.md`.

## Feste Dateien der Module (core_api 6, Basis ab 0.22.0-beta.263)

Jede Anfrage an ein Modul läuft durch die Anmeldeprüfung der Basis und durch PHP – auch CSS und Skripte. Der Browser soll sie deshalb möglichst
nicht erneut holen. Die Modulhilfe enthält dafür `PraxisherzDatei`; im Router ganz an den Anfang, gleich nach dem Laden der Modulhilfe und vor
Rechten, Datenbank und Seiten (wer keinen Zugang zum Modul hat, hat die Basis schon abgewiesen):

```php
$k = xx_modul();
if (preg_match('#^/assets/([A-Za-z0-9][A-Za-z0-9_.-]{0,80})$#D', $rel, $m)) PraxisherzDatei::senden($root . '/public/assets', $m[1], ['css', 'js']);
```

- Adressen in den Seiten mit `?v=<PraxisherzDatei::pruefsumme($datei)>` (erste 8 Zeichen MD5; die Kasse hängt ihre Version an und übergibt sie
  als viertes Argument): dann ein Jahr gültig und unveränderlich (`private, max-age=31536000, immutable`), sonst eine Stunde.
- ETag je Datei; gleicher ETag ⇒ 304 ohne Inhalt. CSS, Skripte, JSON und SVG ab 1 KB gepackt (gzip), wenn der Browser es kann – nur diese
  festen Dateien, nie Seiten oder JSON mit Sitzungsmarken.
- Nur die übergebenen Endungen (Teilmenge von `PraxisherzDatei::TYPEN`), nur Namen ohne Pfad; `ppd` als Anhang. Test: `tests/php/modul_datei.php`.

## Gemeinsamer T2med-Zugriff (core_api 4, Basis ab 0.22.0-beta.211)

Die Modulhilfe (`core/php/modul/Praxisherz.php`) enthält die Klasse `PraxisherzFhir`. Module mit T2med-Zugriff erben davon
(`class Fhir extends \PraxisherzFhir`) und schreiben nur ihre eigenen Ressourcen; Anfragen, Zertifikatsprüfung und Antwortprüfung sind
dann an einer Stelle. Erzeugt wird sie mit der Verbindung „t2med“ der Basis und dem Zertifikat daraus: `new Fhir($v, $caDatei)`.

- `erlaubt($url)` – Adresse aus dem Aufruf von T2med nur, wenn sie in der Basis hinterlegt ist (nur https); `basisUrl()`, `ohneSchluessel()`, `kontextPruefen($kontext)`.
- `patient($kontext, $token)` – Patient zum Kontext (id, nummer, name, vorname, nachname, geschlecht, geburtsdatum, telefon, email, adresse); `patientLesen($ressource)` für eine schon geladene Ressource.
- `kontaktSchreiben($id, $token, $telefon, $email, $zusatz = [], $bestaetigt = [], $nurLeer = [])` – nur Telefon/E-Mail ersetzen bzw. mit `$zusatz` ergänzen, PUT mit If-Match; Rückfrage ohne Versionsnummer siehe „Kontaktdaten in T2med“; `$nurLeer` = Felder, die nur ohne Rückfrage geschrieben werden, solange in T2med dazu nichts steht. Ersetzt wird nur Gleiches: eine Handynummer nie anstelle einer Festnetznummer
  (dann kommt sie dazu) und umgekehrt. `patient()` und `patientLesen()` liefern zusätzlich `telefone` und `emails` (alle Einträge).
- `dokumentAblegen($kontext, $token, $pdf, $titel, $zeit)` – DocumentReference „Anhang“; die Beschreibung setzt das Modul, indem es `dokumentRessource` überschreibt (Hilfen `anhangRessource`, `titel`, `dateiname`).
- `transaktionSenden($token, $bundle)` – Transaktion an die FHIR-Adresse; jeder Teil muss angenommen sein.
- `antwortPruefen($status, $body)`, `fehlerText($body)` – Fehler mit verständlicher Meldung, höchstens 160 Zeichen von T2med, nie Zugangsdaten.
- `anfrage($url, $token, $methode, $body, $mehr, $profil)` (geschützt) – die eine Stelle mit cURL: nur HTTPS, keine Weiterleitungen,
  Zertifikat der Basis oder Bindung an dessen Schlüssel, Antwort höchstens `GRENZE` Bytes. Einstellbar je Modul über die Konstanten
  `AGENT`, `GRENZE`, `ZEIT_LESEN`, `ZEIT_SCHREIBEN`, `PREFER_LESEN`. Tests überschreiben `anfrage`.

Nur dokumentierte Funktionen von T2med; neue Aufrufe erst nach Abgleich mit fhir.t2med.de/funktionsumfang. Die Kasse hat einen eigenen
Aufbau (`FhirClient`) und nutzt die Klasse nicht. Module laden die Klasse über ihren Autoloader aus der Modulhilfe, falls sie noch nicht geladen ist.

## Geräteprofil des Moduls Sono (`praxisherz-sono-profil`)

Sonogeräte schicken Messwerte als Messbericht (DICOM SR) mit eigenen Bezeichnungen. Das Geräteprofil ordnet sie den Standardwerten von Praxisherz zu
(`Messwerte::STANDARD`, z. B. `lvedd`, `ef`, `leber_mcl` – nur ergänzen, nie umbenennen). Es lässt sich unter Sono → Einstellungen → Messwerte
exportieren und an einem anderen Gerät oder in einer anderen Praxis einlesen. Die Datei ist JSON (UTF-8, höchstens 512 KB) und enthält nie Patientendaten
oder Messwerte. Beim Einlesen ersetzt sie die Zuordnung des Geräts; unlesbare Zeilen werden übergangen und gezählt.

```json
{"format": "praxisherz-sono-profil", "version": 1, "name": "Beispielgerät Echo", "hersteller": "Beispiel",
 "zuordnung": [{"schema": "99BEISPIEL", "code": "L-1", "bedeutung": "LVIDd", "pfad": "Left Ventricle", "ziel": "lvedd", "faktor": 10}]}
```

`schema`, `code`, `bedeutung` und `pfad` bezeichnen den Messwert des Geräts (wie empfangen), `ziel` den Standardwert, `faktor` die Umrechnung in dessen
Einheit (cm → mm: 10).

Genormte Kennungen der Echokardiographie (`Messwerte::GENORMT`, Schema `LN` bzw. `SCT`/`SRT`) gelten auch ohne Zeile im Profil; eine Zeile des
Profils für dieselbe Kennung geht vor. Ohne Zeile muss die Einheit bekannt sein und zum Standardwert passen (`Messwerte::faktor`); sonst fragt der
Befund nach, statt den Wert zu übernehmen. Eine Zeile im Profil gilt mit ihrem Faktor immer;
unveränderte genormte Zeilen schreibt „Zuordnung speichern“ deshalb nicht ins Profil.

## Score-Datei des Moduls Fragebogen (`praxisherz-score`)

Praxen legen Scores an und tauschen sie als Datei (Vorlagen → Scores → Export/Import); die mitgelieferten Scores liegen im selben Format im Ordner
`modules/fragebogen/scores` (je Datei ein Score, Dateiname = Kennung; angelegt werden sie ausgeschaltet und nur einmal, `Scores::musterAnlegen`). Die Datei ist JSON (UTF-8, höchstens 2 MB)
und enthält nie Patientendaten. Beim Import gilt „alles oder nichts“; übernommene Scores sind ausgeschaltet, bis sie geprüft und eingeschaltet wurden.

```json
{"format": "praxisherz-score", "version": 1, "hinweis": "Ohne Gewähr. …",
 "scores": [{"titel": "Beispiel-Score", "kurz": "erfundenes Beispiel", "hinweis": "…", "quelle": "…", "verfasser": "…", "kategorien": ["Beispiel"],
   "felder": [
     {"id": "sturz", "typ": "janein", "frage": "Sturz im letzten Jahr", "punkte": 2, "punkte_nein": 0},
     {"id": "gehen", "typ": "auswahl", "frage": "Gehen", "optionen": [{"text": "sicher", "punkte": 0}, {"text": "unsicher", "punkte": 1}]},
     {"id": "gewicht", "typ": "zahl", "frage": "Gewicht", "angabe": "gewicht"},
     {"id": "schritte", "typ": "zahl", "frage": "Schritte am Tag", "einheit": "Schritte", "min": 0, "max": 100000, "freiwillig": true}],
   "ergebnisse": [{"id": "punkte", "titel": "Punkte", "formel": "summe + wenn(alter >= 75; 2; 0)", "einheit": "Punkte", "stellen": 0,
     "stufen": [{"ab": 0, "text": "gering", "art": "ok"}, {"ab": 3, "text": "hoch", "art": "err"}]}],
   "ausgabe": "{{titel}} vom {{datum}}: {{ergebnis}} ({{stufe}})"}]}
```

- **Felder** (höchstens 60): `typ` = `janein` (Punkte bei Ja, Vorgabe 1, und bei Nein, Vorgabe 0), `auswahl` (eine Antwort), `mehrfach` (Punkte der
  gewählten Antworten zusammen), `zahl` (mit `einheit`, `min`, `max`). `id` = Kennung für Formeln (Kleinbuchstaben, Ziffern, `_`). `freiwillig` = ohne Antwort zählt 0.
  `angabe` verbindet das Feld mit einer gemeinsamen Angabe des Patienten (feste Liste `Scores::ANGABEN`, z. B. `groesse`, `gewicht`, `kreatinin`,
  `blutdruck_sys`, `diabetes`, `hypertonie`); Einheit und Grenzen kommen dann von dort.
- **Ergebnisse** (höchstens 8): `formel` in der Formelsprache des Moduls (`src/Formel.php`): Zahlen mit Komma oder Punkt, `+ - * / ^`, Klammern, Vergleiche
  `< <= > >= = <>`, `und`, `oder`, `nicht`, Funktionen mit Semikolon `wenn(bedingung; dann; sonst)`, `min`, `max`, `runden(x; stellen)`, `aufrunden`, `abrunden`,
  `abs`, `wurzel`, `ln`, `log10`, `exp`, `summe(…)`. Namen: Kennungen der Felder und früherer Ergebnisse, dazu fest `alter`, `weiblich`, `maennlich` (1 oder 0)
  und `summe` (Punkte aller Felder außer Zahlenfeldern). Es wird kein Programmcode ausgeführt. `stufen`: gilt ab dem Wert `ab`; `art` = `ok`, `warn`, `err` oder leer.
- **Ausgabe:** Text für Akteneintrag und Zwischenablage mit Platzhaltern `{{titel}}`, `{{datum}}`, `{{ergebnis}}`, `{{stufe}}` (erstes Ergebnis), `{{angaben}}`
  (alle Antworten), `{{alter}}`, `{{geschlecht}}`, `{{patient}}`, `{{<kennung>}}` (Antwort bzw. Ergebnis), `{{<kennung>.stufe}}` und `{{kommentar}}` (freier Kommentar beim
  Ausfüllen, höchstens 500 Zeichen; ohne diesen Platzhalter steht er als Zeile „Kommentar: …“ am Ende).

## Rückweg in die Akte: `PraxisherzRueckweg` (core_api 17)

Alles, was ein Modul in die Akte schreibt, geht über **eine** Stelle (Entscheidung des Nutzers 21.12.2026):
`PraxisherzRueckweg::ablegen($k, $a)`. Reihenfolge: gültiger FHIR-Kontext des Aufrufs (4 Stunden) → Device Flow (nur mit Freigabe) → GDT (wenn
eingeschaltet und Patientennummer bekannt). **Neue Ablagen nie an dieser Kette vorbei bauen.**

- Ein abgelaufener Kontext (oder einer, der in weniger als `PUFFER` = 180 Sekunden abläuft, wenn es einen Ersatz gibt) wird nicht erst versucht.
- Weiter geht es nur, wenn **sicher nichts geschrieben** wurde (abgelaufen, abgelehnt mit 4xx, keine Verbindung). Bei ungeklärtem Ausgang (Zeitablauf
  nach dem Senden, 408, 5xx, unverständliche Antwort) wirft der FHIR-Zugriff `PraxisherzUnklar`; die Kette bricht ab, ein Mensch sieht in der Akte nach.
  Module vermerken den ungeklärten Teil und fragen „Steht der Eintrag in T2med?“ (`PraxisherzMarke`, siehe unten; Dokumente: `Akte::unklar|steht`).
  Hintergrunddienste wiederholen danach nicht von selbst – auch nicht, wenn der Versuch von Hand kam (am Vorgang merken). Der Code der Ausnahme ist der HTTP-Status bzw. `PraxisherzFhir::KEINE_VERBINDUNG`.
- Zugang abgelehnt (401/403) oder keine Verbindung beendet einen FHIR-Weg für alle offenen Teile. Lehnt T2med nur **einen** Teil inhaltlich ab (z. B. 413,
  422), sucht nur dieser Teil einen anderen Weg, die übrigen gehen weiter über FHIR. Meldungen nennen, was nicht in der Akte ist.
- Eine Transaktion, von der T2med nur einen Teil annimmt, gilt als ungeklärt (`PraxisherzUnklar`).
- Passt der Patient in T2med nicht (nicht gefunden, nicht eindeutig, andere Nummer, anderes Geburtsdatum), wirft der Device Flow
  `PraxisherzPatientUnpassend`: Es geht **nichts** per GDT hinaus. Einzige Ausnahme ist die Antwort auf einen gültigen GDT-Auftrag, dessen Patient
  von T2med selbst stammt. Technische Gründe (keine Arztrolle, Kontext abgelehnt, keine Verbindung) dürfen auf GDT ausweichen.
- Mehrteilige Ablagen geben jeden Teil einzeln mit; was steht (`gesichert` wird sofort nach dem Schreiben gerufen), geht nie ein zweites Mal hinaus.
- Der Patient ist immer derselbe: T2med-ID und Nummer aus dem Aufruf bzw. dem Verzeichnis, nie geraten. Module merken deshalb die Patientennummer
  des FHIR-Aufrufs am Vorgang.

| Feld in `$a` | Bedeutung |
|---|---|
| `kontext`, `token`, `bis` | Aufruf aus T2med (oder GDT-Kontext `gdt-…`); leer = kein Aufruf |
| `patient` | `pid`, `nummer`, `nachname`, `vorname` (oder `name`), `geburtsdatum`, `geschlecht` |
| `teile` | Liste `{name, fhir: fn($fhir, $kontext, $token), gdt: {text, pdf} oder null, nicht, steht, gesichert: fn($weg, $kontext), zusatz, haupt}`; `nicht` = was per GDT wegfällt (z. B. kodierte Diagnosen), `zusatz` = Fehler nur als Hinweis, `haupt` = ohne diesen Teil geht kein anderer hinaus (für Module, die nach einem Fehler alles noch einmal schicken) |
| `fhir`, `daten`, `aktion`, `titel` | FHIR-Klasse des Moduls, Datenordner, Einstieg (Gerät) und Titel für GDT |
| `platz` | PC für die GDT-Datei: Kennung oder Closure, die mit verständlicher Meldung wirft; ein GDT-Auftrag behält seinen PC; ohne Angabe `PraxisherzGdt::platzHier($k)` = erkannter und verbundener PC dieses Browsers. Unbekannt = Fehler, nie irgendein Agent. Hintergrunddienste merken den PC beim Anlegen des Vorgangs |
| `abgelaufen`, `kein_weg` | eigene Meldungen |

Ergebnis: `weg` (fhir, geraet, gdt), `satz` („per GDT, weil der Zugang aus T2med abgelaufen war“), `grund`, `nicht`, `hinweise` und `text` – leer, wenn alles
einfach über den Aufruf ging, sonst der Satz für die Anzeige am Vorgang. Geht kein Weg, wirft die Kette eine `RuntimeException` mit allen Gründen.
`PraxisherzRueckweg::moeglich($k, $a)` sagt ohne Anfrage an T2med, welche Wege gerade gehen (für Knöpfe). `PraxisherzRueckweg::teile($text, $pdf, …)`
baut die üblichen zwei Teile.

### Nie doppelt nach einem Abbruch: `PraxisherzMarke` (core_api 20, Entscheidung des Nutzers 25.12.2026)

Gibt das Modul in `$a` zusätzlich `marke` mit, hält die Kette **vor** jedem FHIR-Aufruf fest: „dieser Teil wird jetzt geschrieben“, und danach, ob er steht. Bricht der Vorgang irgendwo
ab (Absturz, Neustart, keine Antwort), bleibt das stehen, und nichts geht mehr von selbst hinaus, bis jemand in T2med nachgesehen hat. **Jedes Modul, das in die Akte schreibt, gibt eine Marke mit.**

- `new \PraxisherzMarke($text, $sichern)`: `$text` = Spalte `marke` am Vorgang (keine Inhalte, nur Teilnamen, Stand und Zeit), `$sichern(string $neu, string $alt): bool` speichert **nur**, wenn noch
  `$alt` dasteht (`UPDATE … WHERE marke = alt`). Sonst wirft die Marke „läuft noch“ (`LAEUFT`) – so schreiben zwei Vorgänge nie gleichzeitig.
- Stände je Teil: `laeuft` (höchstens `FRIST` 5 Minuten, danach wie `unklar`), `unklar`, `ok`, `aus` (sicher nicht gespeichert). Was `ok` ist, überspringt die Kette und ruft dafür `gesichert('steht', …)`:
  `gesichert` muss sich deshalb wiederholen lassen. `ohne_marke` am Teil = der Teil schreibt nichts, was doppelt sein könnte.
- Fängt das Modul einen Fehler: `abgebrochen($jetzt)` macht aus „wird geschrieben“ eine offene Frage und nennt alles Ungeklärte.
- **Frage überall mit demselben Wortlaut:** `FRAGE` „Steht der Eintrag in T2med?“ mit den Knöpfen `JA` „Ja“ und `NEIN` „Nein, erneut schreiben“, dazu `HINWEIS` und `unklar($jetzt)` (welche Teile). Die Seite
  schickt `kennung()` mit, `beantworten($steht, $kennung)` lehnt eine Antwort zu einem anderen Stand ab. „Nein“ gibt nur diese Teile wieder frei.
- **Von selbst wiederholt** wird nur, was sicher nicht gespeichert wurde: `faellig($jetzt)` (10 Minuten, dann jedes Mal doppelt so lange, höchstens 6 Stunden) und `versuch($jetzt)`, höchstens `VERSUCHE` 10,
  danach `AUFGEHOERT` an der Zeile. Der Knopf am Vorgang ruft `vonVorn()`.
- Umgesetzt: Signatur (`Ablage`), Fragebogen (`Uebertragung`), Sono (`Uebertragung::marke|nachgesehen`), Telefon (`Vorgaenge::akteMarke`, `Akte::nachgesehen`), Kasse (unterschriebene Dokumente; Zahlungen und
  Dokumente haben ihre eigene, gleich lautende Rückfrage).

## GDT-Weg zu T2med (core_api 9, Basis ab 0.22.0-beta.321)

Unter Einrichtung → T2med → Zugang je Modul schaltet die Praxis GDT je Modul ein, auch neben FHIR und Device Flow. Das Modul bekommt dann in
`t2med_zugang` `gdt = true` und `ordner` (Ergebnisordner `/var/spool/praxisherz/arbeitsplatz/<modul>`, Gruppe des Moduls,
von der Basis angelegt; Hintergrunddienste brauchen ihn in `ReadWritePaths`).

**Hin (Aufruf):** T2med schreibt `C:\Praxisherz\GDT\<Kürzel>T2MD.gdt` (Satzart 6302). Der Agent (ab 2.10.0, im Prozess des Symbols) nimmt
die Datei, schickt sie an `POST /starter/<modul>` mit `{action: "launch", aktion, gdt: <Base64>, arbeitsplatz: <16 Hex>}` und dem Kopf
`X-Praxisherz-Weg: gdt` und öffnet den Link der Antwort. Die Basis lässt den Aufruf nur zu, wenn GDT für
das Modul an ist. Der Aufruf über `praxisherz://` geht daneben weiter; jeder Start merkt an seinem Kontext, über welchen Weg er kam.

**Links `tel:` (Basis ab 0.22.0-beta.412, Agent ab 2.17.0):** Mit installiertem Telefon-Modul nennt der Sollzustand `tel` = `/starter/telefon`;
der Agent meldet sich dann am PC für `tel:`-Links an und schickt beim Klick `{action: "waehlen", nummer, arbeitsplatz}` mit dem Kopf
`X-Praxisherz-Weg: tel` dorthin. Die Basis lässt diesen Weg nur für das Telefon-Modul zu (unabhängig vom Zugang zu T2med – es ist kein Aufruf
mit Patientenkontext). Antwort `{ok: true}` (das Telefon des Arbeitsplatzes wählt) oder `{url}` (PC ohne Telefon: Seite mit der Nummer im
Wählfeld). Die Nummer steht in keinem Protokoll.

**Wählen am Symbol des Agenten (Basis ab 0.22.0-beta.415, Agent ab 2.18.0, nur Windows):** Derselbe Weg mit `{action: "favoriten",
arbeitsplatz}` liefert `{kurztaste: true|false, favoriten: [{name, nummer}]}` (höchstens 20 werden angenommen, Name ≤ 40 Zeichen, Nummer
`+?[0-9]{3,20}`; keine Patienten). Der Agent fragt alle fünf Minuten; gewählt wird wie oben mit `waehlen`.

**PHP (`\PraxisherzGdt`):**

| Aufruf | Zweck |
|---|---|
| `haken($k)` / `an($k)` | `{gdt, fhir}` = was für dieses Modul an ist (GDT-Datei, Aufruf über FHIR) / nur GDT |
| `istAufruf($k, $eingabe)` | true = GDT-Aufruf; wirft, wenn dieser Weg für das Modul aus ist |
| `alsGdt($k, $d)` | Übergabe aus einem anderen Modul als GDT-Kontext annehmen? |
| `anlegen($k, $daten, $eingabe)` | liest den Auftrag, merkt Patient, Aktion, Arbeitsplatz 24 Stunden unter `<daten>/gdt/`; liefert `kontext` (`gdt-<32 Hex>`) und `patient` (wie `PraxisherzFhir::patientLesen`, ohne T2med-ID) |
| `istKontext($kontext)` / `holen($daten, $kontext)` | Kontext erkennen bzw. den gemerkten Auftrag lesen |
| `ablegen($k, $daten, $kontext, $text, $pdf, $titel)` | Ergebnis an den Auftrag zurück (gleicher Arbeitsplatz) |
| `senden($k, $aktion, $patient, $text, $pdf, $titel, $platz)` | Ergebnis ohne Auftrag nach Patientennummer, über die Kette (Device Flow vor GDT; Nummer und Nachname nötig; `$platz` '' = nur, wenn es genau einen verbundenen Arbeitsplatz gibt – sonst bleibt das Ergebnis liegen und steht im Protokoll) |
| `zurueck(…)` | `ablegen` bei GDT-Kontext, sonst `senden` |
| `schreiben(…)` | nur die GDT-Datei schreiben (benutzt die Kette) |
| `aktiv($k)` | GDT an und Ergebnisordner vorhanden |
| `quittung($k, $kennung)` | was am PC aus der Datei wurde: `stand` liegt, unterwegs, wartet, ok, fehler (`text`) oder weg |
| `quittungWeg($k, $kennung)` / `zurueckziehen($k, $kennung)` | gelesene Quittung löschen / eine noch nicht abgeholte Datei zurückziehen |

Ein GDT-Kontext ist nie ein FHIR-Kontext: kein Token, keine Übergabe an andere Module (`PraxisherzUebergabe::schreiben` lehnt ab).

**Zurück (Ergebnis):** `senden` legt `gdt-<16 Hex>.json` in den Ergebnisordner: `{format 1, art "gdt", aktion, platz, zeit, patient {nummer,
nachname, vorname, geburtsdatum, geschlecht}, titel, text, pdf (Base64)}` (Text ≤ 20 000 Zeichen, PDF ≤ 8 MB). Die Basis holt die Datei beim
nächsten Abruf eines passenden Agents (ab 2.10.0) ab und schickt Satz 6310 (CP-1252) mit dem PDF als Anhang (Felder 6302–6305); der Agent schreibt
`T2MD<Kürzel>.gdt` und das PDF nach `C:\Praxisherz\GDT`. Liegt die vorige Datei noch dort, wartet der Auftrag (bis zu einem Tag).
Mit T2med unter Windows im Praxisbetrieb erprobt (Stand 29.12.2026).

**Quittung (freiwillig):** Eine übergebene Datei ist noch nicht am PC. Wer darauf angewiesen ist (Dokumente: „erledigt“ erst, wenn die Datei
geschrieben ist), übergibt `quittung => true` an `PraxisherzRueckweg::ablegen` bzw. als letztes Argument an `schreiben`. Dann legt die Basis
`quittung-<16 Hex>.json` neben die Ergebnisse: `{format 1, stand unterwegs|wartet|ok|fehler, text, zeit}`, nie Patientendaten. `wartet` heißt: T2med
hat am PC das vorige Ergebnis noch nicht übernommen (die Basis versucht es alle 30 Sekunden, höchstens einen Tag). Das Modul liest und löscht die Datei.
Eine ältere Basis kennt das nicht: mit `method_exists('PraxisherzGdt', 'quittung')` prüfen.

## Praxiskalender: Ebenen aus Modulen (Basis ab 0.22.0-beta.389)

Der Kalender unter Praxis → Öffnungszeiten zeigt Ebenen, die ein Modul liefert. Das Modul Personal (ab 0.1.0-beta.60) schreibt dafür
`kalender.json` in seinen Ordner der Verbindung `arbeitsplatz` (`/var/spool/praxisherz/arbeitsplatz/personal`, Datei 0660); die Basis liest nur,
prüft jede Angabe und speichert nichts.

```json
{"format": 1, "von": "2026-10-18", "bis": "2028-12-18",
 "personen": [{"name": "Carla Beispiel", "login": "carla"}],
 "team": [{"name": "Carla Beispiel", "login": "carla", "art": "urlaub", "halb": "", "von": "2027-02-08", "bis": "2027-02-19"}],
 "lehr": [{"name": "Mia Beispiel", "art": "Famulatur", "von": "2027-03-01", "bis": "2027-03-26"}]}
```

- `personen` (ab Personal 0.1.0-beta.61, darf fehlen): alle aktiven Personen, damit der Monat je Person eine Zeile zeigt.
- `team`: genehmigte Abwesenheiten aktiver Personen; `art` nur `urlaub` oder `abwesend` (alles andere, auch krank, heißt „abwesend“ – krank im
  Urlaub bleibt „urlaub“), `halb` leer, `vm` oder `nm`, `login` für die Farbe der Person (darf leer sein). Praxisurlaub fehlt.
- `lehr`: geplante und geleistete Zeiten der Lehrpraxis mit der Art im Klartext.
- `dienste` (ab Personal 0.1.0-beta.62, darf fehlen): Dienste veröffentlichter Wochen, je Block zwischen den Pausen
  `{"name", "login", "art": "mfa", "tag": "2027-02-08", "von": 450, "bis": 780, "platz": "Empfang"}` (Minuten seit Mitternacht).
- `mindest` (darf fehlen): Mindestbesetzung `[{"art": "mfa", "name": "MFA", "zahl": 2}]`, `art` leer = alle zusammen.
- `offen` (darf fehlen): beantragte, noch nicht entschiedene Abwesenheiten ab heute, Form wie `team`. Sie stehen getrennt, damit niemand sie für
  abwesend hält; der Kalender zeichnet sie gestrichelt bzw. nur umrandet und nennt sie „beantragt“.
- `knapp` (darf fehlen): Tage bis ein Jahr voraus, an denen genehmigte Abwesenheiten die Mindestbesetzung unterschreiten, `[{"tag": "2027-02-15", "text":
  "MFA 1 von 2"}]` – nie Namen oder Gründe. Für Tage mit veröffentlichtem Dienstplan rechnet die Basis selbst aus `dienste` und `mindest`.
- Höchstens 512 KB und 3000 Zeilen je Ebene; ungültige Zeilen fallen weg, ein anderes `format` wird nicht gelesen.

## Ausdrucke für den Hausbesuch (Dokumente → Basis)

Was am Drucker „Hausbesuch“ ankommt, gibt das Modul Dokumente im Ordner der Verbindung `arbeitsplatz` an die Basis (`Besuchsdruck` auf beiden Seiten):

- `dokumente/besuchsdruck-schluessel.json` (Basis → Modul, 0644): `{"format": 1, "schluessel": "<Base64, 32 Byte>"}` – öffentlicher Schlüssel (X25519). Fehlt er, wartet der Ausdruck höchstens 7 Tage beim Modul.
- `dokumente/besuchsdruck-<32 Hex>.box` (Modul → Basis): `sodium_crypto_box_seal` über JSON `{"format": 1, "kennung": "<32 Hex>", "gedruckt": <Unix>, "seiten": 2, "ganz": true, "fehler": "", "texte": ["…"], "bilder": ["<Base64 PNG oder JPEG>"]}`,
  höchstens 8 MB. `kennung` ist zufällig und steht auch im Dateinamen; `ganz` = Text aller Seiten gelesen; `fehler` = `zu_lang` | `zu_gross` | `unlesbar`, dann höchstens die erste Seite. Atomar schreiben, kein Verweis.

Die Basis liest beim Öffnen der Hausbesuche und der Übersicht, sonst jede Minute (`praxisherz-recall`), prüft alles neu und löscht den Umschlag. **Nie Name, Titel des Druckauftrags oder Text außerhalb des Umschlags**, auch nicht im Protokoll. Es gibt keine Antwort an das Modul.

## Dokumentation eines Hausbesuchs in die Akte (Basis → Telefon, im Browser)

Die Seite Praxis → Hausbesuche (`core.js`, `data-hb-doku`) ruft `POST /telefon/besuch-akte` mit JSON und dem Kopf `X-Praxisherz-Csrf` des Moduls (Recht `vorgaenge`):

- `{"befehl": "schreiben", "kennung": "<16 Hex>", "n": 3, "rid": 12, "geb": "1940-02-01", "zeit": 1798190000, "kopf": "Hausbesuch 24.12.2026 10:30", "texte": {"anamnese": "…", "befund": "…", "therapie": "…", "notiz": "…"}}`
  – den Patienten liest das Modul mit `rid` selbst aus dem Verzeichnis und vergleicht `geb`. Anamnese und Befund gehen als Observation, Therapie als Procedure (Therapie),
  je mit der eigenen Eintragsart von T2med, Notiz als Freitext mit dem Kürzel „n“, alles in einer Transaktion; per GDT je Teil eine Zeile.
- `{"befehl": "stand" | "ja" | "nein", "kennung": …}` – Stand abfragen bzw. „Steht der Eintrag in T2med?“ beantworten.
- Antwort immer `{"stand": "fertig" | "unterwegs" | "schreibt" | "unklar" | "offen", "text": "…"}`; `offen` heißt: sicher nicht geschrieben, `text` nennt den Grund. HTTP 4xx mit `error` = nichts geschrieben.

Dieselbe Kennung wird nie zweimal geschrieben; `n` ist ihr Stand in der Basis. Steht schon ein anderer Stand in der Akte, sagt `text` das. Die Seite meldet den Stand an die Basis (`doku-stand`); bleibt die Antwort aus, fragt sie beim nächsten Öffnen nach.

## Qualifikationen für Hausbesuche (Personal → Basis)

NäPa, VERAH, Palliativmedizin und Geriatrie trägt die Praxisleitung in der Personalakte ein (Team → Akte → Stammdaten → Qualifikationen, Recht `akte`). Das Modul Personal schreibt
sie als `qualifikationen.json` in seinen Ordner der Verbindung `arbeitsplatz` (`/var/spool/praxisherz/arbeitsplatz/personal`, Datei 0660, über eine Zwischendatei); die Basis liest nur
und prüft jede Angabe. Nie Name, Personalnummer, Fortbildungen oder anderes aus der Akte:

```json
{"format": 1, "stand": "2027-02-01T09:15:00", "personen": [
  {"login": "carla", "art": "mfa", "naepa": "2024-02-01", "verah": "2023-03-01", "tele": "", "geri": false, "palli_zusatz": false, "palli_kvb": "", "kurs40": false}]}
```

- Nur aktive Akten (bis einschließlich Austrittstag) mit Konto und mindestens einer Angabe. `personen` leer heißt: Das Modul ist da, niemand hat etwas eingetragen. Fehlt die Datei, gibt
  es das Modul nicht (beim Entfernen löscht es sie). Zusätzlich nur lesen, solange das Modul installiert ist:
  Eine Seite, die während des Entfernens offen ist, kann die Datei noch einmal schreiben.
- `art`: `mfa`, `azubi`, `arzt` oder `sonst` (Beschäftigung in der Akte). Angaben, die nicht dazu passen, sind leer: `naepa`, `verah`, `tele` nur bei `mfa` und `sonst`, die übrigen nur bei
  `arzt`; `azubi` steht deshalb nie darin.
- `naepa` = Genehmigung der KVB, `verah` = VERAH seit, `tele` = Telemedizin gemeldet, `palli_kvb` = Genehmigung der KVB nach Anlage 30: Datum `JJJJ-MM-TT` oder leer, nie in der Zukunft.
  `geri` = Qualifikation Geriatrie gemeldet (HZV), `palli_zusatz` = Zusatzbezeichnung, `kurs40` = 40-Stunden-Kurs (HZV): `true` oder `false`. Bedeutung wie `Besuchsdaten::PERSON` der Basis.
- `stand` = letzte Änderung einer Angabe. Geschrieben wird sofort bei Änderung von Angaben, Beschäftigung, Konto oder Austritt und beim Löschen der Akte, dazu einmal am Tag geprüft
  (die Zeit der Datei zeigt es).
- Basis (`core/php/Qualifikationen.php`): Solange es die Datei gibt, gelten nur die Akten. Die Angaben am Benutzerkonto sind dann nur Anzeige mit Link in die Akte
  (`/personal/team?konto=<Anmeldename>`); von Hand bleibt dort die Rolle für „Besucht von“, soweit die Akte ihr nicht widerspricht. Wer ausgeschieden ist, steht nicht mehr in der Datei; ist sie
  seit 14 Tagen nicht geprüft, gilt keine Angabe daraus. Ohne das Modul gelten wieder die Angaben am Benutzerkonto.

## Ausgestempelt (Personal → Basis)

Nach dem Ausstempeln verlangt die Mitarbeiterkarte wieder das Passwort (`docs/KARTENANMELDUNG.md`). Das Modul Personal schreibt dafür `ausgestempelt.json` in seinen Ordner der
Verbindung `arbeitsplatz` (0660, über eine Zwischendatei, nur beim Stempeln von Kommen und Gehen):

```json
{"format": 1, "personen": [{"login": "carla", "geht": 1804500020, "da": false}]}
```

- Nur Personen mit Konto, die heute oder gestern gestempelt haben. `geht` = letztes Ausstempeln (Unix-Zeit), `da` = inzwischen wieder eingestempelt oder in der Pause. Korrekturen
  und Nachträge stehen nie darin, auch keine Namen, Arbeitszeiten oder Gründe.
- Die Basis (`core/php/Kartensperre.php`) sperrt nur, was vor `geht` freigegeben wurde; dieselbe Datei zweimal zu lesen ändert nichts. Kaputte Einträge lässt sie weg.
  Ohne Datei gelten die Regeln nach Dienstplan (`dienste` in `kalender.json`) und Aktivität.

## Terminzeiten (Kalender → Basis)

Das Modul Kalender meldet seine Terminzeiten, damit Praxis → Öffnungszeiten → Zeiten sie neben den Sprechzeiten zeigt. Geändert werden sie nur im
Kalender (`/kalender/einstellungen?art=<kennung>#zeiten`). Datei `terminzeiten.json` im Ordner der Verbindung `arbeitsplatz` (0660, nur bei Änderung,
über eine Zwischendatei). Nie Termine, Patienten oder freie Plätze:

```json
{"format": 1, "arten": [{"kennung": "akut", "name": "Akuttermin", "dauer": 5, "symbol": "thermometer", "farbe": 7,
  "tage": {"mo": ["10:00-11:00"], "mi": ["08:00-09:00"]}}]}
```

- Nur Terminarten, die gerade angeboten werden. `dauer` in Minuten, `farbe` 1–20 (Farben der Personen), `symbol` aus `Symbole::ALLE`.
- `tage`: Schlüssel `mo` … `so`, je Tag bis sechs Zeiträume; ein Tag ohne Termine fehlt.
- Die Basis prüft jede Angabe (`core/php/Terminzeiten.php`), Unbekanntes lässt sie weg. Ohne Datei fehlt die Karte.

## Stand der Schließungen (Telefon, Homepage → Basis)

Praxis → Öffnungszeiten zeigt an jeder Schließung, ob sie in Telefonansage, Homepage und Google angekommen ist. Die Module schreiben dafür eine Datei in ihren
Ordner der Verbindung `arbeitsplatz` (Datei 0640, die Basis liest nur, ersetzt über eine Zwischendatei): `telefon/ansagen.json` und `homepage/homepage.json`. Google kennt die Basis selbst.

```json
{"format": 1, "ereignisse": {"0a1b2c3d4e5f6071": {"pruef": "9f86d081884c7d65", "stand": "fehlt", "grund": "stimme", "seit": 1804060800}}}
```

- Schlüssel = `id` des Eintrags aus dem Paket `zeiten`.
- `pruef` = die ersten 16 Zeichen von SHA-256 über die JSON-Liste aus `id, von, bis, stunden, ansage, satz, hinweis, vertretung`. Rechnen müssen alle drei gleich:
  `Schliessungsstand::pruef` (Basis), `Ansagenstand::pruef` (Telefon), `Zeiten::pruef` (Homepage); ein Test vergleicht sie. Passt der Wert nicht, gilt der Stand als „wird erzeugt“.
- `stand`: `fertig`, `laeuft`, `spaeter` (die Ansage entsteht erst kurz vorher), `aus` (dort nicht eingeschaltet), `fehlt` mit `grund` (`stimme`, `menue`, `fehler`; bei `aus` auch `verbindung`). `seit` (nur Telefon) = Beginn dieses Stands.
- Beide Module melden mindestens jede Minute aus ihren Hintergrunddiensten. Ist die Datei älter als eine Stunde, zeigt die Basis „Stand unbekannt“.
- „Anhören“ lädt `GET /telefon/ansage-schliessung/<id>.wav` (alle mit Zugang zum Telefon).
- Die Startseite meldet nur `fehlt`, ab zwei Praxistagen vorher bis zum letzten Tag, für Admins und Personen mit dem Recht Öffnungszeiten. Während des Erzeugens gibt es keinen Alarm.

## Summen aus der T2med-Sicherung (Agent ↔ Basis ↔ Auswertung)

Zwei weitere Lieferungen, Patientenverzeichnis und Hinweise je Patient, stehen darunter in einem eigenen Abschnitt; dieser hier gilt nur für die Summen.

Der Praxisherz-Agent auf dem T2med-Server liest eine fertige Datensicherung, zählt dort und schickt nur Summen. Er verbindet sich nie mit der laufenden Datenbank,
ändert nichts und überträgt die Sicherung nicht. Ab Werk aus. Es läuft nur, wenn ein Administrator **am T2med-Server** die Zuordnung eingespielt hat **und** ein Admin
es in Praxisherz für genau diesen Rechner einschaltet. Namen, Geburtsdaten, Diagnosen, Patientennummern, LANR und BSNR verlassen den T2med-Server nicht und stehen in
keinem Protokoll.

| Datei | Inhalt |
|---|---|
| `modules/auswertung/lib/summen.schema.json` | Summen: vom Agent geschickt oder als Datei eingelesen, dasselbe Format |
| `modules/auswertung/lib/vorgaben.schema.json` | was der Agent zusätzlich zu den Ziffern zählt |
| `modules/auswertung/tests/beispiele/sicherung/` | Beispiele, Testfall der Verschlüsselung (`huelle.json`), Fälle für die Muster der Ziffern (`muster.json`) |
| `core/client/starter/testdaten/` | Schema der Zuordnung, dazu erfundene Zuordnung und erfundener Aufbau für Tests |

Das Modul liest beide Wege mit `Lieferung::lesen` (Schema und Rechenregeln, alles oder nichts) und öffnet Pakete mit `Huelle::oeffnen`. Meldungen nennen nie einen
gelieferten Wert. Tabellen, Spalten und Kennzahlen von T2med gehören nie ins Repository.

### Summen

Ein Dokument mit bis zu neun Quartalen. Beträge sind ganze Milliardstel Euro (64 Bit, nie über Kommazahlen rechnen).

- **`zeilen`**: je Bereich `b` (`ebm`, `hzv`, `goae`, `bg`), Vertrag `v` (HZV, mit Fassung), Ziffer `z` und Abrechnungsart `a` (Privat) die Anzahl `n`, der Betrag `s`, die
  Punkte `p` (EBM) und die Anzahl je Arztkürzel. Beträge je Arzt gibt es bewusst nicht, wie bei der Statistik-Datei. Gezählt wird nach dem Tag der Leistung in deutscher
  Zeit und wie in der Statistik auch, was als nicht abzurechnen gekennzeichnet ist.
- **`o`** = Leistungen ohne berechenbaren Betrag. Ist `o` größer als 0, ist `s` unvollständig und so zu kennzeichnen. Passen mehrere Beträge, wird nie geraten, sondern `o` gezählt.
- Was nicht wie eine Ziffer aussieht (freie Kürzel der Praxis, die ein Name sein könnten), steht zusammen unter `EIGENE`. Ein Vergleich mit der Statistik-Datei muss
  deren Zeilen genauso zusammenfassen.
- **`faelle`**: Fälle und Patienten mit mindestens einer Leistung im Quartal, Verträge hier und in allem Folgenden ohne Fassung (`AOK_BY_HZV`, nicht `…_S15`).
  `hzv` = KV-Fälle von Patienten, die in die HZV eingeschrieben sind. `schein` teilt die Fälle nach Scheinart auf und fehlt, wenn die Zuordnung sie nicht kennt.
- **`kasse`**: Kassenpatienten mit Leistung, jeder einmal. **`hzv`**: Eingeschriebene je Vertrag ohne Vertretungsfälle, mit Zu- und Abgängen gegenüber dem Quartal davor.
- **`gruppen`**: Antwort auf die Vorgaben. Im EBM eine Zeile mit leerem `v`, in der HZV eine je Vertrag mit Leistungen im Quartal, ohne Vertretungsfälle; auch 0 wird geschickt.
- **`zeit`**: Zahl der Tage je Arzt über der Grenze, nie Tag oder Minuten. Fehlt ab Werk (Leistungskontrolle).
- **`dmp`**: Dokumentationen in Behandlungsprogrammen, je Programm `p` (`dm1` … `brust`, sonst `andere`) eine Zeile. Derselbe Patient zählt je Programm und Quartal einmal; die
  Erstdokumentation geht vor, bei gleicher Art die zuerst verschickte. Es gilt das Dokumentationsquartal, ohne Angabe das Quartal des Tages.
  - `erst`, `folge`; `unklar` = ohne Angabe, welche von beiden, und in keiner anderen Zahl enthalten.
  - `abstand`: Folgedokumentationen nach Quartalen seit der vorigen Dokumentation (`1`, `2`, `3`, `4`, `mehr`, `keine`), zusammen `folge`. `beide_davor` = Folgedokumentationen, denen in jedem der
    zwei Quartale davor eine vorausging. Ob die vorige rechtzeitig verschickt war, sagt das nicht.
  - `abstand_versandt` (nur mit bekanntem Export und `zaehlt` in den Vorgaben): wie `abstand`, aber eine vorige zählt nur, wenn sie bis zur Frist aus `zaehlt` verschickt war, diese Frist am Stand noch läuft
    oder der Tag des Exports unstimmig ist. War keine rechtzeitig, zählt der Abstand ab dem Quartal vor der ersten bekannten. `keine` = es gibt keine frühere, gleich wie bei `abstand`.
  - Nur wenn die Zuordnung den Export kennt: `nicht_versandt`, `nicht_versandt_erst` (davon Erstdokumentationen), `versand_unklar` (Tag des Exports vor dem Dokumentationsquartal oder nach der Sicherung)
    und je Frist der Vorgaben `fristen` = `{id, erst, folge}`, bis dahin verschickt. Die Fristen überschneiden sich, es wird also nie addiert. Später verschickt = `erst` + `folge` − Frist −
    `nicht_versandt` − `versand_unklar`. Das Exportdatum ist nicht der Eingang bei der Datenstelle.
  - Fehlt das Feld: Das Modul fragt nicht danach, die Zuordnung nennt `dmp` oder die Spalte `erst` nicht, die Tabelle passt nicht mehr, ist beschädigt oder nicht lesbar,
    oder bei zu vielen Zeilen (mehr als 20 und mehr als 0,5 %, oder alle) fehlt Patient oder Quartal. Die übrigen Summen kommen trotzdem.
  - Im Modul steht es unverändert in Tabelle `sicherung`, Spalte `daten`, Feld `dmp` (`Sicherung::quartal($q)['dmp']`). Daneben `dmp_stand` = Tag der Sicherung dazu; er rückt nur weiter,
    wenn sich die Zahlen ändern oder seitdem eine Frist abgelaufen ist.
- **Fehlt ein freiwilliges Feld oder eine Gruppe, ist die Zahl nicht bekannt** und wird als „fehlt“ gezeigt, nie als 0. Ein Bereich ohne Zeilen hatte keine Leistungen.
- Nicht dabei, weil das Modul es selbst rechnet: ob das Quartal zu Ende war (`stand`), Prüfminuten im Quartal (Anzahl je Arzt × Prüfzeit), Leistungstexte.

**Eine Quelle je Quartal und Bereich:** Gibt es für dasselbe Quartal und denselben Bereich auch eine Statistik-Datei, gilt die Datei; die Summen aus der Sicherung dienen
dann nur dem Vergleich. Einzige Ausnahme: Ein Zwischenstand aus einer Datei weicht einer jüngeren Sicherung, bis die Datei für das ganze Quartal da ist. Nie wird beides
zusammengezählt (`Einlesen::ordnen`; höchstens eine aktive Zeile je Quartal und Bereich). Bis der Vergleich stimmt, steht „noch nicht geprüft“; er gilt für einen Wert von `zuordnung` und ist bei einem
neuen Wert zu wiederholen.

### Vorgaben

Nur Ziffern und Zahlen: Sie können nie ein neues Feld erzeugen. `vorgaben` und `zuordnung` in den Summen sind die ersten 16 Zeichen von SHA-256 über genau die Bytes, die der
Agent bekommen hat.

- `quartale`: welche Quartale geliefert werden sollen.
- `gruppen`: gezählt werden verschiedene Patienten mit mindestens einer der Ziffern im Quartal. Muster wie im Regelstand (`03220`, `03001-03005`, `89*`), Regeln in der Klasse
  `Zaehler`, gemeinsame Fälle in `muster.json`. `alter` (von, bis einschließlich) gilt am Tag der ersten passenden Leistung.
- `zeit`: nur, wenn die Praxis es eingeschaltet hat; Prüfzeiten der Ziffern im Tagesprofil und die Grenze in Minuten.

- `dmp`: nur an einen Agent, der in `bereit` `"kann": ["dmp"]` sagt (ein älterer lehnte die Vorgaben ab). Nur dann schickt er das Feld `dmp`, ein älteres Modul bekommt es also nie.
  `fristen` = `{id, tage}` (Tage nach Ende des Dokumentationsquartals) oder `{id, monat, tag}` (1 = erster Monat des Dokumentationsquartals, 4 = erster danach). Sie kommen aus dem KV-Paket.
  `zaehlt` = `{erst, folge}` (freiwillig): Kennungen der Fristen, nach denen eine Dokumentation für die Kasse sicher fehlt (`verfallen` im KV-Paket).

| Kennung | Bereich | wofür |
|---|---|---|
| `kontakt`, `kontakt_1` … `kontakt_3` | hzv | Patienten mit Kontakt (0000), auch nach den Altersstufen eines Vertrags |
| `grund` | hzv | Patienten mit 0000, 0001 oder 0002 (Obergrenze der Psychosomatik) |
| `chronisch_hzv`, `chronisch_kv` | hzv, ebm | Chroniker |
| `impfung` | ebm | mit `n_hzv` = Impfungen bei Eingeschriebenen (zählen bei der Vorhaltepauschale nicht) |

### Weg

1. Die Basis schickt nur dem gewählten Rechner in der Antwort auf `POST /agent/abholen` das Feld `"auswertung": {"pfad": "/agent/auswertung", "marke": "5f0c1a2b"}` (neben `notruf`,
   nicht im Sollzustand). Eine neue `marke` heißt „Jetzt lesen“. Fehlt das Feld, bricht der Agent einen laufenden Lauf ab und schickt nichts.
2. `POST /agent/auswertung` am Zertifikats-Port wie beim Telefonieren im Agent: Zugang **und** eingetragenes Zertifikat. Die Basis lässt nur den gewählten Rechner durch; welcher es
   ist, sagt allein ihre Prüfung (`PRAXISHERZ_ARBEITSPLATZ`), nie der Körper. Körper höchstens 1 MB.

Eingeschaltet wird unter Einrichtung → T2med → Zahlen aus T2med (`core/php/SicherungsWeg.php`, nur Admin, genau ein Rechner, Warnung bestätigt). Das Modul sieht den Stand in
`PRAXISHERZ_ARBEITSPLATZ` als `t2med_zahlen`: `{"an": false}` oder `{an, pc, da, online, zuletzt, system, version, neu, alt, marke, lesen, seit}` (`alt` = Agent dort älter als der auf dem Server, `lesen` =
letztes „Jetzt lesen“). Knopf und Stand sind auf allen Seiten derselbe Kasten „Lesen“ der Basis (`core/php/T2medLesen.php`): Das Modul setzt nur `<div data-t2-holen="/arbeitsplatz/auswertung-stand?seite=sicherung|patienten&html=1[&haupt=1]">` mit einem Ersatztext,
`core.js` holt ihn (jede Person mit Zugang zum Modul) und fragt danach ohne `html` nur nach dem, was sich ändert. Gelesen wird über `POST /arbeitsplatz/auswertung-lesen` {`praxisherz-csrf`, `seite`, `art`} mit dem Recht `einlesen`; `art` leer = alle Bereiche dieser Seite.
Das Patientenverzeichnis gehört der Basis und steht nur unter Einrichtung → T2med (`POST /verwaltung/t2med/lesen`, Admin).

| `action` | Agent | Modul |
|---|---|---|
| `bereit` | `zuordnung`, `sicherung` (Kennung: SHA-256 aus Name, Größe und Zeit der Datei), `stand`, `marke`, `kann` | `{"weiter": false}` (nichts Neues) oder `{"weiter": true, "lauf": "<32 hex>", "platz", "schluessel", "vorgaben"}` |
| `summen` | `lauf`, `paket` | `{"ok": true}`, auch wenn dasselbe Paket noch einmal kommt, sonst `{"ok": false}` |
| `abbruch` | `grund` | `{"ok": true}` |

`vorgaben` ist JSON als Text, damit der Prüfwert auf beiden Seiten über dieselben Bytes geht. Ein Lauf ist genau ein Paket; ein halber Lauf ist damit ausgeschlossen. Alte Zahlen
bleiben bei jedem Fehler stehen und tragen ihr Datum. Im Modul: `src/Empfang.php` (Gespräch), `src/Sicherung.php` (Vorgaben, Speichern nur bei Änderung, Angaben für die Zuschläge),
`src/Abgleich.php` (Vergleich, immer neu gerechnet), Seite `/auswertung/sicherung`. Von Hand: Summen-Datei roh an `POST /auswertung/einlesen/summen` (Kopf `X-Praxisherz-Csrf`, Recht `einlesen`).

`grund` ist immer ein Kennwort, nie ein Text:

| Kennwort | Lage | erneut |
|---|---|---|
| `keine` | keine passende Datei | von selbst |
| `alt` | neueste Sicherung älter als 7 Tage | von selbst |
| `beschaedigt` | Datei unvollständig, auch die davor | von selbst |
| `werkzeug` | Leseprogramm fehlt oder darf von Benutzern geändert werden | erst nach neuer Zuordnung oder „Jetzt lesen“ |
| `aufbau` | Tabelle fehlt oder ihre Spalten haben sich geändert (Prüfwert `aufbau`) | erst nach neuer Zuordnung |
| `werte` | zu viele unbekannte Kennzahlen oder unpassende Werte (über 0,5 % der Leistungen) | erst nach neuer Zuordnung |
| `grenze` | zu viel Speicher, Zeit oder Umfang | erst bei „Jetzt lesen“ |

### Paket

`{"epk", "iv", "ct"}`, je base64url ohne Auffüllzeichen, `ct` höchstens 700 000 Zeichen, entpackt höchstens 8 MB:

```
z   = X25519(Einmalschlüssel, schluessel)          epk = öffentlicher Teil des Einmalschlüssels (32 Byte)
k   = HKDF-SHA-256(z, Salz = epk ‖ schluessel, Info = "praxisherz-auswertung-v1", 32 Byte)
ct  = AES-256-GCM(k, iv = 12 zufällige Byte, gzip(Summen), Zusatz = "praxisherz-auswertung-v1|<platz>|<lauf>") mit der Marke am Ende
```

Der geheime Schlüssel liegt nur im Modul. So liest niemand in Basis, Webserver oder Zwischendateien mit; gegen root auf dem Praxisserver hilft es nicht.

### Summen-Datei (Nebenweg)

Derselbe JSON-Text als Datei `praxisherz-summen-<JJJJMMTT>.json`, die jemand unter Auswertung → Übersicht → Einlesen hineinzieht. Unverschlüsselt wie die Statistik-Datei, weil nur Summen
darin stehen. Der Agent nimmt dafür die zuletzt erhaltenen Vorgaben. Ohne Vorgaben sind `vorgaben` und `gruppen` leer, `zeit` fehlt und es kommen das laufende und die acht Quartale davor.

### Zuordnung

Sagt dem Agent, welche Tabelle und Spalte welche Angabe enthält (`tabellen`), was Kennzahlen bedeuten (`werte`), welche Zeilen zählen (`nur`), wie ein Quartal als Zahl
dasteht (`quartalszahl`) und wo die Sicherung liegt. **Nie Befehle oder Abfragen**; unbekannte Felder werden abgelehnt. Sie wird nur am T2med-Server als Administrator eingespielt
und liegt dort nur für System und Administratoren lesbar. Woher sie kommt und wer sie unterschreibt: `docs/LIZENZ.md`, „Zuordnungsdatei“.

- Weitergabe an den Agent: Er schickt bei jeder Abfrage (`/agent/abholen`) `zuordnung {pruef, nummer, bereit, fehler?}` = eingespielt (SHA-256, Nummer; leer und 0 = keine), bereitliegende Nummer
  und `unterschrift` oder `aufbau`, wenn er ein Paket ablehnt. Fehlt das Feld, ist er zu alt. Der gewählte T2med-Server bekommt `zuordnung {pfad, nummer, pruef}` zurück und holt das
  Paket mit `POST /agent/zuordnung` (nur mit eingetragenem Zertifikat, nur solange einer der vier Schalter für ihn an ist).
- Neue Fassung des Agents: Der Sollzustand nennt neben `programme` (Prüfsummen) die `agent_version` dazu. Mit eingespielter Zuordnung zeigt der Agent eine neuere nur an (`agent_neu {version, pruef, noetig}` in seiner `status.json`) und spielt sie erst nach
  der Zustimmung an diesem Rechner ein (`docs/LIZENZ.md`). Danach holt er eine vorher als `aufbau` abgelehnte Zuordnung gleich nach dem Neustart. Neue Teile im Schema: die nötige Version in `ZuordnungDatei::brauchtAgent` eintragen, sonst sagt die Seite es
  erst, wenn der Agent abgelehnt hat.
- Schalter dort (ab Agent 2.39.0, `docs/LIZENZ.md`): Er meldet in `zuordnung` zusätzlich `auto {agent, zuordnung}` (was er ohne Bestätigung einspielt) und `auto_grund`, wenn eine Zuordnung trotzdem auf Zustimmung wartet: `hand`, `erste`, `handalt`,
  `aelter`, `umfang`, `ort`, `unlesbar`, `fehler`. Fehlt `auto`, ist der Agent älter; dann gilt beides als aus. In der Antwort gibt es dazu nichts: Praxisherz kann die Schalter nicht setzen.
- Selbst hochgeladene Datei (`docs/LIZENZ.md`, „Von Hand hochgeladen“): Der Agent meldet zusätzlich `hand: true` (kennt den Weg) und `bereit_pruef` (SHA-256 der bereitliegenden); `fehler` auch `abgelehnt`, `pause`, `gesperrt`. Er bekommt dann
  `zuordnung {pfad, nummer: 0, pruef, hand: true}` und als Paket `{format: "praxisherz-zuordnung-hand-1", inhalt}` ohne Unterschrift. Ohne `hand` in der Meldung wird nichts angeboten.

- `erlaubt` ist die Obergrenze dieses Rechners: `summen`, `verzeichnis`, `hinweise`, einzeln wählbar. Mehr liest der Agent nie, auch wenn Praxisherz danach fragt. Fehlt einer erlaubten Lieferung eine
  Tabelle, wird die Zuordnung abgelehnt (`sPflicht` in `sicherung_zuordnung.go`).
- `aufbau` je Tabelle = SHA-256 über alle Spaltennamen in der Reihenfolge der Sicherung, ohne Anführungszeichen, mit Komma verbunden. Jede Abweichung hält die Lieferung an, die die Tabelle braucht (`aufbau`), die anderen nicht. Geänderte Datentypen oder
  Bedeutungen bei gleichen Spalten erkennt nur der Vergleich mit einer Statistik-Datei.
- Freiwillig sind für die Summen `patient` (nur das Geburtsdatum für Altersstufen) und `schein`. Fehlen sie, fehlen die Gruppen mit `alter` bzw. die Aufteilung nach Scheinart.
- Eine Kennzahl ohne Eintrag in `werte` wird nicht geraten: Klasse des Falls ⇒ `offen`, Scheinart ⇒ `unklar`, Einheit einer Bewertung ⇒ `o`; Zusätze anderer Art liest der Agent nicht.

### Datensicherung je T2med-Server

Ordner der Sicherungen, Leseprogramm und Uhrzeiten sind in jeder Praxis anders. Ein Admin trägt sie unter Einrichtung → T2med → Zahlen aus T2med ein (`core/php/T2medDatensicherung.php`,
Einstellung `t2med.datensicherung.<Arbeitsplatz>`). Leer = Angabe aus der Zuordnung; fehlt sie dort auch, liest der Agent nichts (`werkzeug`).

- **Ordner und Programm bestimmen, was mit Systemrechten gelesen und gestartet wird.** Von Praxisherz kommt deshalb nur ein Wunsch (`sicherung-wunsch.json`). Er gilt erst, wenn ein Administrator am
  T2med-Server zustimmt, im selben Fenster wie bei der Zuordnung und zusammen mit ihr, wenn beides neu ist; es zeigt alt und neu. Danach steht er in `sicherung-server.json` (nur System und
  Administratoren). Uhrzeiten gelten sofort. **Diese Regel nie lockern**, sonst könnte ein übernommener Praxisserver ein fremdes Programm starten lassen.
- Angenommen wird nur: fester Pfad ohne „..“, Netzwerkadresse und unsichtbare Zeichen, kein ganzes Laufwerk, keine Verknüpfung auf dem Weg dorthin, Ordner vorhanden, Programm heißt `pg_restore` oder wie
  in der Zuordnung. Das Programm liegt nie auf einem Netzlaufwerk. Linux: nur von root änderbar; Windows: sonst geschützte Kopie, das Fenster warnt davor. Geprüft wird vor dem Anzeigen und noch einmal nach dem Ja. Der bestätigte Ordner darf auch
  später keine Verknüpfung werden (`fest`), sonst liest der Agent nicht mehr. Nur über die Verbindung mit eigenem Zertifikat.
- Anfrage des Agents (`/agent/abholen`), Feld `datensicherung`: leer, solange er nicht gefragt ist; sonst `{kennung, stand, fehler?, programm?, ordner, werkzeug, zeiten, seit, eigen, zahl, neueste, fund?}`.
  `stand` = `zuordnung` (keine eingespielt) | `fehlt` | `fehler` (Kennwort in `fehler`, `sOrtText`) | `wartet` | `gilt`; `programm` = `fehlt` | `alt`; `eigen` = Angaben der Zuordnung; `zahl` und `neueste` = Zahl
  der Sicherungen und Zeit der letzten. Nie ein Dateiname. Fehlt das Feld, ist der Agent zu alt.
- Antwort nur an den gewählten T2med-Server: `datensicherung {ordner, werkzeug, zeiten, kennung, suchen?}`. `kennung` leer = nie gespeichert, dann ändert der Agent nichts. Kommt das Feld nicht mehr
  (ausgeschaltet), verfällt, was noch wartet.
- **Suchen** (`suchen` = Marke; auf Knopfdruck und einmal nach dem Einschalten): Der Agent sieht einmal nach und meldet `fund {marke, programme, ordner: [{ordner, zahl, neueste, zeiten}]}`, höchstens drei je Art.
  Er sucht das Programm neben dem Datenbankdienst von T2med und Ordner, deren Name nach T2med oder Sicherung klingt, auf fest eingebauten Laufwerken, höchstens vier Ebenen und eine Minute; nie im Netzwerk,
  nie den ganzen Datenträger (`sicherung_suche*.go`). Uhrzeiten rechnet er aus den Änderungszeiten der letzten zwei Wochen. Er arbeitet dabei höchstens die halbe Zeit,
  wartet, solange T2med sichert, und sucht frühestens nach einer Minute wieder. Ein Fund ist nur ein Vorschlag im Formular.

## Patientenverzeichnis und Hinweise je Patient aus der T2med-Sicherung

Zwei Lieferungen neben den Summen, **mit Angaben zu einzelnen Patienten**. Festgelegt sind Format, Prüfung und Zuordnung; das Patientenverzeichnis empfängt die Basis, die Hinweise das Modul Auswertung (beides unten).

| Lieferung | Empfänger | Format | Prüfung |
|---|---|---|---|
| `verzeichnis` | Basis (einzige Stelle mit Stammdaten) | `core/t2med/verzeichnis.schema.json` | `core/php/VerzeichnisLieferung.php` |
| `hinweise` | Modul Auswertung | `modules/auswertung/lib/hinweise.schema.json`, Vorgaben `hinweise-vorgaben.schema.json` | `src/HinweisLieferung.php`, gerechnet von `src/Patientenhinweise.php` |

Beispiele: `tests/php/t2med-verzeichnis.json`, `modules/auswertung/tests/beispiele/sicherung/hinweise.json` und `hinweise-vorgaben.json`. Sie sind von Hand aus der erfundenen Sicherung in
`core/client/starter/testdaten/` abgeleitet (Stand 20.12.2026, 19 Uhr UTC) und sagen, was der Agent daraus liefern soll. `core/php/Schema.php` ist eine Kopie des Prüfers im Modul (Test).

**Regeln für beide**

- Ab Werk aus. Vier getrennte Schalter (Summen, Patientenverzeichnis, Hinweise je Patient, Rechnungen), nur Admin, je mit eigener Warnung; jede Lieferung braucht zusätzlich ihren Eintrag in `erlaubt` am T2med-Server.
- Nur lesend, nur aus der Sicherungsdatei, immer verschlüsselt. Kein Weg über eine Datei. Nichts davon in Protokoll, Adresse, Hinweis-Zähler, Aufgaben oder Meldungen; die Prüfer nennen nie einen Wert.
- Was nicht sicher zu deuten ist, fehlt. Eine leere Liste heißt „nichts da“, ein fehlendes Feld „nicht bekannt“.
- **In Teilen:** `nr` von `von`, höchstens 2000 bzw. 400 Patienten je Teil, jeder Teil ein eigenes Paket nach „Paket“. Der Zusatz trägt dabei auch den Platz: `praxisherz-auswertung-v1|<platz>|<lauf>|<verzeichnis oder hinweise>|<nr>|<von>`
  (`Huelle::oeffnen(…, 'hinweise|1|3')`). Jeder Teil geht durch `lesen`, alle zusammen durch `zusammen`; fehlt einer oder gehört einer nicht dazu, bleibt der alte Stand.
- **Hinweise speichern:** eigene verschlüsselte Datenbank im Modul, nicht in der Datensicherung, nur der letzte Stand. Weg nach 30 Tagen ohne neue Lieferung und sofort beim Ausschalten, beim Wechsel des Rechners und ohne
  Zuordnung. Name, Alter und Geschlecht kommen erst bei der Anzeige aus dem Patientenverzeichnis.

### Lieferung „verzeichnis“

Je Patient: Nummer, Name, Geburtsdatum, Geschlecht, Telefon mit Art, E-Mail, Anschrift, `versicherung` (gesetzlich oder privat), `hzv`, `chronisch`, `gestorben`, `pflegegrad` (nur wenn eingetragen). Schlüssel im Verzeichnis ist die Nummer;
Patienten ohne Nummer fehlen. Zone und Kilometer kennt das Format nicht, ebenso wenig Kasse, Versichertennummer und Bemerkungen. Verstorbene kommen mit, damit das Verzeichnis sie kennzeichnen kann.

- Fehlt ein Feld, ändert sich im Verzeichnis nichts: Es löscht nie eine eingetragene Nummer oder Adresse. Texte sind bereinigt (keine Umbrüche, Leerzeichen am Rand weg, zu Langes fehlt).
- Eine Nummer mit anderem Text als Ziffern und Trennzeichen geht nicht mit, eine unbekannte Bezeichnung nur ohne `art`.
- `versicherung`: aus dem neuesten gültigen Verhältnis; ein laufender HZV-Vertrag heißt gesetzlich, eine private Abrechnungsart ohne bekannte Klasse privat. Laufen gesetzlich und privat nebeneinander oder ist nichts davon sicher, fehlt die Angabe.
- `vertraege` = Verträge, an denen die Praxis teilnimmt, als Auswahlliste.

| `hzv`, Stand | heißt | im Verzeichnis |
|---|---|---|
| `aktiv` | für das laufende Quartal bestätigt | Vertrag eintragen |
| `vertretung` | bei einer anderen Praxis eingeschrieben | anzeigen, nicht als eigene Teilnahme |
| `bestaetigt` | Vertrag läuft, für das laufende Quartal steht nichts da | „zuletzt bestätigt 3/2026“ |
| `nicht` | beendet oder abgelehnt | Vertrag leeren |
| `hzv` leer | kein HZV-Vertrag | Vertrag leeren |
| `hzv` fehlt | beantragt oder nicht zu deuten | nichts ändern |

Ein laufender Vertrag allein ist keine Teilnahme; es zählt nur der gespeicherte Stand je Quartal.

### Patientenverzeichnis: Empfang

Umgesetzt in `core/php/VerzeichnisAbgleich.php` (Seite `VerzeichnisAbgleichSeite`, Einrichtung → T2med → Zahlen aus T2med). Eigener Schalter mit eigener Warnung und eigenem Rechner, unabhängig vom Modul Auswertung.
`POST /agent/abholen` nennt dem gewählten Rechner `verzeichnis: {"pfad": "/agent/verzeichnis", "marke"}`. `POST /agent/verzeichnis` nimmt nur ein eingetragenes Zertifikat und nur diesen Rechner an (sonst 403), höchstens 1 MB.

| `action` | Felder | Antwort |
|---|---|---|
| `bereit` | `zuordnung`, `sicherung`, `marke` wie bei den Summen | `{"weiter": false}` oder `{"weiter": true, "lauf", "platz", "schluessel"}` |
| `teil` | `lauf`, `nr`, `von` (Zahlen, höchstens 200 Teile), `paket` | `{"ok": true}`; `{"ok": false}` = nicht angenommen, diesen Lauf nicht weiter senden |
| `abbruch` | `grund` wie bei den Summen, dazu `verboten` (in der Zuordnungsdatei nicht erlaubt) | `{"ok": true}` |

- Die Teile dürfen in beliebiger Reihenfolge und doppelt kommen. Sie warten verschlüsselt, wie sie kamen, im Ordner `abgleich` des Verzeichnisses (nicht in der Datensicherung), höchstens 14 Tage, nur die jüngste Lieferung.
  Mit dem letzten Teil rechnet die Basis, was sich ändern würde. Der Agent wartet dabei auf die Antwort.
- **Entscheidung:** Beim ersten Mal immer ein Mensch, mit Zahlen und Beispielen. Danach auf Wunsch jede Nacht von selbst nach den Regeln des Einlesens (`Verzeichnis::REGELN`); bei „fragen“ bleibt von Hand Geändertes unberührt und wartet auf
  die Entscheidung. Angehalten wird bei neuer Zuordnungsdatei, deutlich weniger Patienten, auffällig vielen Fehlenden, Neuen, Änderungen, Sterbedaten oder anderen Personen hinter einer Nummer (`VerzeichnisAbgleich::STOPP`).
- **Eine Richtung:** nie etwas nach T2med. Ein fehlendes Feld ändert nie etwas. Steht hinter einer Patientennummer jemand anderes, gilt dasselbe wie beim Einlesen: neuer Eintrag, von der früheren Person bleibt nichts.
- **HZV:** Der Vertrag steht in den Angaben zum Hausbesuch (`Besuchsdaten`: `hzv`, dazu `hzv_stand` aktiv | bestaetigt | vertretung, `hzv_quartal`, `hzv_name`, `hzv_quelle`), die Versicherung im Verzeichnis. Eine unbekannte Kennung eines
  Vertrags bleibt nur als Name stehen. `chronisch` und ein eingetragener Pflegegrad (Grad unbekannt) liegen ebenfalls dort, nie im Verzeichnis, das Module lesen.
- **Verstorben:** `$e['gestorben']` (JJJJ-MM-TT, sonst ''). `Verzeichnis::fremderKontakt()` liefert dann `fest = true` mit dem Satz „Der Patient ist verstorben.“: kein Versand, keine Terminerinnerung, kein Anruf von selbst. Kein Recall, keine
  Bitte um Daten, kein Fragebogen zur Einwilligung. Die Patientenkarte zeigt es (Feld `lage`, von `core.js` selbst ergänzt).
- Das Protokoll und die Einstellungen enthalten nur Zahlen, der Verlauf am Patienten nur, welche Angabe sich geändert hat.

**Pins (freiwillig):** Einrichtung → T2med → Zahlen aus T2med, Bereich „Pins“; ab Werk aus, nur Admin.

1. Das Feld `pins` am Weg des Agents (`verzeichnis: {"pfad", "marke", "pins": []}`) schaltet ein. Fehlt es, liest der Agent keine Pins; eine leere Liste fragt nur nach den Namen.
2. Im ersten Teil steht dann `pins` = `[{"k": "<16 Hex>", "name", "n"}]`: Namen der Pins mit der Zahl der Patienten, nur ab 5 Patienten.
3. Der Admin wählt, welche „nicht mehr bei uns“ bedeuten. Vorgewählt ist nie etwas, auch nicht ein Pin mit dem Namen „Stop“. Die Auswahl geht als Liste der Kennungen an den Agent.
4. Danach trägt ein Patient mit einem gewählten Pin `"pin": true`, sonst nichts. `pinwahl` im Kopf nennt die Auswahl, nach der gefragt war; passt sie nicht mehr, ändert die Basis kein Kennzeichen.

Im Verzeichnis steht das Kennzeichen in `weg` (`''`, `hand`, `pin`, `beide`; `Verzeichnis::nichtMehrDa()`). Mit dem Pin verschwindet nur der Teil aus T2med, eine Eintragung von Hand bleibt. Es sperrt Recall, Vorschläge,
Anrufliste und Erinnerungen an neue Vorsorge, nicht aber vereinbarte Termine, Rechnungen und Befundmitteilungen.

**Auswahl der Patienten (freiwillig):** gleiche Seite, Bereich „Welche Patienten?“; ab Werk alle (`Patientenauswahl`, im Agent `sicherung_auswahl.go`).

1. Das Feld `auswahl` am Weg des Agents: `{"an", "seit", "aerzte", "liste"}`. Es fehlt, solange alle mitkommen und niemand nach den Kürzeln fragt. Mit `an` liefert der Agent nur Patienten mit mindestens einer
   Abrechnungsziffer, ab dem Tag `seit` (er zählt mit, leer = egal wann) und von einem der `aerzte` (leer = alle, `-` = ohne gültiges Kürzel). Beides zusammen heißt: eine Ziffer, für die beides gilt.
2. Es zählen Ziffern aller Bereiche. Einträge ohne Ziffer und Tage nach der Sicherung zählen nicht. Ein Eintrag ohne Tag gilt am Ende des Quartals seines Falls.
3. **Immer dabei:** künftiger Termin (nur mit `termin` in der Zuordnung), bestätigte HZV-Teilnahme oder ein laufender eigener Vertrag ohne klaren Stand, oder ein Fall im laufenden oder vorigen Quartal.
   Im Zweifel auch: Fall ohne Quartal und Beginn, Tag oder Termin nicht lesbar.
4. Ausgelassene verlassen den T2med-Server nicht. Der Kopf nennt in `auswahl` die Wahl und nur Zahlen: `alle`, `weg`, `ohne` (nie eine Ziffer), `trotzdem` (nur wegen Punkt 3 dabei), `termine`.
5. `liste` fragt einmal nach `kuerzel` = `[{"a": "AB", "n": 60}]` im ersten Teil: Kürzel mit der Zahl ihrer Patienten, nur ab 5 Patienten. Lässt es sich nicht zählen, kommt die Liste leer, und das Verzeichnis geht trotzdem.
6. Der Agent sagt in `bereit` `"kann": ["auswahl"]`. Ohne das nimmt die Basis bei gewählter Auswahl nichts an (Grund `agent`), denn ein älterer Agent schickte alle. Eine Lieferung nach einer anderen Wahl verwirft sie (Grund `wahl`).

Eine geänderte Wahl hält einmal an und fragt (`wahl`), dafür nicht wegen weniger, fehlender oder neuer Patienten. Danach gelten die Grenzen wieder. Mit Auswahl entfernt der Abgleich nie jemanden, auch nicht nach der Regel
„entfernen“: Ausgelassene und in T2med Gelöschte lassen sich nicht unterscheiden. Das geht nur mit dem Knopf „Altpatienten entfernen“; er behält jeden, an dem etwas hängt: von Hand Geändertes, Wünsche, Einwilligungen, Heim, Notizen,
Auskunftspersonen, Meldungen von Modulen und jede Zeile mit seiner Kennung (`rid`) in einer Datenbank der Basis, etwa Recall, Hausbesuch oder Rückruf. Was ein Modul nur in der eigenen Datenbank hat, sieht die Basis nicht.

### Lieferung „hinweise“

Nur lebende Patienten mit Nummer, die seit `ab` eine Leistung oder eine laufende Teilnahme (`aktiv`, `bestaetigt`) haben. Einziger Bezug ist die Patientennummer. **Nie:** Name, Geburtsdatum, Geschlecht, Kasse,
Betrag, Uhrzeit, Diagnosetext, BG-Fälle, freie Kürzel der Praxis. Das Arztkürzel steht nur an einer DMP-Dokumentation (`dmp2`).

- **`faelle`**: je Fall und Quartal der Leistungstage die Einträge `l` als `[Tag, Nr. des Kontakts, Ziffern, Kontaktart]`, Scheinart (EBM), `raus`. Tage nach dem Stand fehlen.
- **Nr. des Kontakts:** Einträge eines Tages mit weniger als 30 Minuten Abstand zum vorigen sind ein Kontakt, über alle Fälle des Patienten gezählt ab 1. Ohne Uhrzeit (0:00) ist die Nummer 0; „nicht nebeneinander“ bleibt dann still.
- **Kontaktart:** `persoenlich` = Karte an dem Tag eingelesen (keine Ersatzbescheinigung) oder eine Besuchsziffer; `video` = Videoziffer oder Videotermin beim selben Kontakt, geht vor; `termin` = nur ein Termin an dem Tag, zählt in den Regeln
  wie unbekannt; sonst fehlt sie. Texte der Kartei wertet niemand aus.
- **Diagnosen:** Codes mit einem Anfang aus `icd` der Vorgaben, dazu Dauerdiagnosen, die zu einer Zuschlagsziffer passen. `d` = am Fall, `dauer` = Dauerdiagnosen ohne Ende (anamnestische nicht), `gesichert` = am Fall steht irgendeine gesicherte.
  Verdacht, Ausschluss und Zustand nach gehen mit Kennzeichen mit, weil Regeln danach still bleiben. **`gesperrt` (Sucht außer Tabak) geht nie mit**, auch nicht über das Vertragsverzeichnis; der Prüfer lehnt sonst alles ab.
- **`letzte`**: je Vorsorgeziffer der Vorgaben die letzten zwei Monate, auch aus älteren Jahren (`seit` sagt, wie weit die Sicherung reicht).
- **`hzv`**: `[Vertrag, Stand, Quartal]`, bei `aktiv` das erste Quartal der ununterbrochenen Reihe. Fragen nach Ziffern nur bei `aktiv`. `bestaetigt` steht höchstens unter „noch nicht da“, mit dem Quartal; `vertretung` und `bestaetigt` unterdrücken EBM-Hinweise.
- **`vertretung`** (freiwillig): `[[Vertrag, Quartal], …]`, für welche Verträge und Quartale seit `ab` hier die HZV-Vertretung eingetragen ist. Sagt nicht, dass jemand woanders eingeschrieben ist (das sagt `hzv`), sondern nur, ob das Eintragen
  vergessen wurde. Der Agent nennt `vertretung` in `kann`, erst dann steht `"vertretung": true` in den Vorgaben. Eine neue Zuordnung braucht es nicht.
- **`kasse_hzv`**: Die gesetzliche Kasse steht in der Kassenliste eines Vertrags der Praxis, und der Eintrag gilt überall oder im Gebiet der Praxis. Verglichen werden die letzten sieben Stellen der Kassennummer, erst die Kasse, dann die Hauptkasse.
- **`dmp`**: je Programm das Quartal der letzten Dokumentation; unbekannte Programme als `andere`.
- **`dmp2`** (freiwillig): Stand der letzten Dokumentationen, eigener Abschnitt unten.
- **`zuschlag`** (nur im ersten Teil, keine Patientendaten): welche Diagnosen eine Zuschlagsziffer erlauben, aus dem Vertragsverzeichnis der Sicherung, nur heute gültige Einträge. Damit lässt sich fragen, ob statt der 0003 eine 0001A bis 0001F passt.
  Höchstalter und „nur als Dauerdiagnose“ stehen dabei; andere Bedingungen des Vertrags (Vorquartal, Kontakte, Ausschlüsse) stehen nicht darin und gehören in die Frage. Fehlt eine Ziffer, ist nichts bekannt.

- **`naechster_termin`** (freiwillig, ab Werk aus): nur der Tag des nächsten Termins ab dem Tag nach dem Stand, nur Termine mit Patient. Der Agent meldet bei `bereit` in `kann` das Wort `termine`; ist das Lesen eingeschaltet, steht dann in den
  Vorgaben `"termine": {"aus": ["<16 Hex>", …]}` mit den abgewählten Terminarten. Im ersten Teil stehen `"termine": true` und `terminarten` `[{"k", "name", "n"}]` nur für diese Auswahl. Uhrzeit, Art und Text eines Termins gehen nie mit.

Hinweise sind Fragen. Sie schlagen nie eine Diagnose vor und fordern nie zu etwas auf, das nicht erbracht wurde. Vorgaben entstehen in `Patientenhinweise::vorgaben` aus dem Regelpaket (`letzte`, `zuschlag`, `kontaktart`, `gesperrt`).

#### Feld `dmp2`: Stand der DMP-Dokumentationen (ab Agent 2.36.0)

Beantwortet je Patient und Programm: Was ist die letzte Dokumentation, ist sie unterschrieben, verschickt und angekommen? Schemastücke zum Einsetzen in die beiden Schemas des Moduls: `core/client/starter/testdaten/dmp2.schema.json`.

**Fragen:** Das Modul setzt in den Vorgaben `"dmp2": true` (nie `false`), aber nur, wenn der Agent in `bereit` `"kann": ["termine", "vertretung", "dmp2"]` sagt. Ein älterer Agent lehnt die Vorgaben mit dem Feld ab. `dmp2` nennt er erst, wenn an beiden Seiten
jemand dem neuen Wortlaut zugestimmt hat:

1. am T2med-Server: Eingespielt ist eine Zuordnung, die eine der neuen Spalten oder `dmp_versand` nennt (das Fenster dort zählt die Angaben auf);
2. in Praxisherz: Der Warntext des Schalters „Hinweise je Patient“ ist in der jetzigen Fassung bestätigt. Die Basis sagt es dem Agent (Feld `dmp` am Weg `hinweise`) und dem Modul (`t2med_zahlen.hinweise_neu` = `true`, solange die Bestätigung
   fehlt). Bis dahin läuft alles wie vorher, nur ohne `dmp2`.

Fehlt eine Zustimmung, lässt der Agent das Feld auch dann weg, wenn die Vorgaben danach fragen; die übrige Lieferung geht weiter.

**Kopf** (in jedem Teil): `"dmp2": ["abstand", "arzt", "fehler", "pruefung", "quittung", "versand"]` = was diese Sicherung überhaupt sagen kann. Fehlt ein Wort, ist die Angabe bei allen unbekannt, nicht „nein“. Ohne `quittung` heißt `verschickt` also nur
„verschickt, Ankunft nicht bekannt“. Fehlt das Feld trotz Nachfrage, war nichts lesbar.

**Je Patient** eine Liste, höchstens zwei Einträge je Programm, die neueste zuerst, ohne Altersgrenze:

```json
"dmp2": [{"p": "khk", "q": "2026-4", "erst": false, "tag": "2026-11-10", "stand": "quittiert", "stand_tag": "2026-11-24", "quittung": "ok", "abstand": 1, "arzt": "AB"},
         {"p": "khk", "q": "2026-3", "erst": false, "tag": "2026-08-10", "stand": "verschickt", "stand_tag": "2026-08-20", "fehler": "2026-08-21", "abstand": 1, "arzt": "AB"}]
```

| Feld | Werte | fehlt heißt |
|---|---|---|
| `p`, `q` | Programm wie in `dmp`, Dokumentationsquartal | nie |
| `erst` | `true` = Erstdokumentation | nicht bekannt |
| `tag` | Tag der Dokumentation | nicht lesbar |
| `stand` | `angefangen` = Prüfung oder Unterschrift fehlt; `fertig` = geprüft und unterschrieben, nicht verschickt; `offen` = nicht verschickt, ob fertig ist nicht bekannt; `verschickt`; `quittiert` | nicht bekannt |
| `stand_tag` | Tag dazu: Unterschrift, letzter Versand oder Quittung | Tag nicht bekannt |
| `quittung` | `ok`, `nein` (nicht angenommen), `unklar` (Text nicht übersetzt); immer bei `quittiert`, sonst nie | nicht quittiert |
| `fehler` | Tag des Fehlers oder `unklar` (Fehler ohne lesbaren Tag); nie bei `quittiert` | keiner bekannt |
| `abstand` | `1` jedes Quartal, `2` jedes 2. Quartal, wie zuletzt an dieser Dokumentation vereinbart | nicht bekannt |
| `arzt` | Kürzel, höchstens fünf Buchstaben oder Ziffern, wie bei den Summen | kein gültiges Kürzel |

**Mehrmals gesendet:** Einmal angenommen (`ok`) bleibt angenommen, mit dem ersten Tag; spätere Fehler oder Ablehnungen zählen nicht. Sonst gilt, was zuletzt geschah, über alle Sendungen und die Angaben an der Dokumentation selbst. Zur
gleichen Zeit gilt Fehler vor `nein` vor `unklar` vor `verschickt`. Eine neue Sendung nach einer Ablehnung ist also wieder `verschickt`. Ein nicht übersetzter Stand ohne Quittungstag zählt nicht. Im Zweifel nie Entwarnung:

- **Nur ein Tag, keine Uhrzeit** (auch 0:00): Fehler und Ablehnung gelten bis zum Ende dieses Tages. Export und Fehler am selben Tag ergeben also `verschickt` mit `fehler`. Zeitpunkte ohne Zeitzone gelten als Ortszeit.
- **Dieselbe Sendung:** Fehler und Quittung gelten nie als älter als ihr Versand. Ist dessen Zeit nicht bekannt, gilt eine Quittung ohne Tag als so spät wie der Export an der Dokumentation.
- **Ganz ohne Zeit** gelten Fehler und `nein` als letztes, alles andere als erstes. Tage vor dem Dokumentationsquartal oder nach der Sicherung gelten als unbekannt.

**Mehrere im selben Quartal:** Zuerst zählt die angekommene oder unterwegs befindliche, dann die Erstdokumentation, dann die neueste. **Welche zwei:** die neueste und die davor. Ist auch die davor nicht angekommen und älter als das vorige Quartal,
kommt an ihrer Stelle die letzte, die zählt: Daran sieht das Modul die Lücke.

**`andere`** fasst alle unbekannten Programme zusammen. Je Quartal geht von ihnen das noch Offene oder Gescheiterte hinaus. Welches Programm es ist, ist nicht bekannt; das Modul darf daraus keine Frist berechnen.

Wer gefragt ist, bekommt auch Patienten mit einer Dokumentation seit `ab`, aber ohne Leistung (`faelle` leer).

**Zuordnung:** neue freiwillige Spalten der Tabelle `dmp`: `id`, `arzt`, `intervall`, `geprueft`, `unterschrift`, `versandfehler`; neue freiwillige Tabellen `dmp_versand` {`id`, `bestaetigung`, `fehler`, `quittung`, `status`} und `dmp_versand_dok`
{`versand`, `dok`}. `geprueft` und `unterschrift` dürfen Zeitpunkt oder Wahrheitswert sein. Werte: `dmp.intervall` → `1`, `2` und `dmp_versand.status` → `ok`, `nein`; der Schlüssel ist der Text der Spalte ohne Leerzeichen am Rand (höchstens 50 Zeichen: Buchstaben, Ziffern, Leer- und Satzzeichen). Unbekannte
Texte gehen nie hinaus. Fehlen diese Tabellen oder `arzt` oder haben sie sich geändert, fehlt nur ihre Angabe; die Lieferung hält das nie an. Eine Zuordnung mit einem dieser Teile braucht Agent 2.36.0 (`ZuordnungDatei::brauchtAgent`).

**Welche Texte gibt es?** Am T2med-Server, nur als Administrator: `praxisherz-starter --sicherung-werte [Datei]` schreibt eine Textdatei mit den Häufigkeiten von `dmp.intervall` und `dmp_versand.status`, nur Werte ab zehnmal, höchstens 50 Zeichen, ohne
Datum, mit höchstens fünf Ziffern und ohne besondere Zeichen, nichts je Patient. Jeder gezeigte Wert lässt sich so in die Zuordnung übernehmen. Sie bleibt dort, bis jemand sie weitergibt. Die Spalten müssen in der Zuordnung stehen, die Werte noch nicht.

### Stand der Lieferungen (Kasten „Lesen“ über den Karten unter „Zahlen aus T2med“)

`core/php/T2medLieferstand.php` rechnet je Lieferung (`auswertung`, `verzeichnis`, `hinweise`, `rechnungen`) einen Zustand mit einem Satz und höchstens einem nächsten Schritt: wartet, liest gerade, gelesen (Zeit und Zahl),
nicht geklappt, nicht verbunden, Zustimmung fehlt, nicht erlaubt, T2med sichert gerade, nach zehn Minuten keine Antwort. Er kommt aus vier Quellen, jeder Wert wird geprüft:

- **Schalter:** `SicherungsWeg` merkt mit jeder neuen Marke `gestellt` (Zeit der Bitte).
- **Agent:** Feld `datensicherung` der Abfrage, ab Agent 2.33.0 dazu `erlaubt` (Liste der Lieferungen aus der gültigen Zuordnung), `liest` {Lieferung: Unixzeit} und `haelt: true` (wartet auf die Sicherung von T2med). `liest` gilt vom ersten Lesen bis nach dem Senden; meldet er `erlaubt`, zählt ein begonnener `lauf` des Moduls nicht mehr (abgebrochen, ausgeschaltet). Ohne diese Felder gilt, was sich sonst ergibt.
- **Modul Auswertung:** `t2med-stand.json` im Austauschordner `arbeitsplatz/auswertung` (`src/Lieferstand.php`), geschrieben nur bei Änderung: `{"format": 1, "hinweise": {"zuletzt": {zeit, marke, stand, zahl}|null, "fehler": {zeit, marke, grund}|null, "lauf": {zeit, marke}|null}, …}` (Schlüssel `summen`, `hinweise`, `rechnungen`).
  Nur Zeiten, Marken, Anzahlen und Kennwörter, nie etwas zu Patienten.
- **Basis:** `VerzeichnisAbgleich` für das Patientenverzeichnis.

**Nie zweimal:** Ob gelesen wird, entscheidet allein `T2medLesen::bitte()` in einer Schreibsperre der Datenbank. `gesperrt` = liest, wartet, T2med sichert, oder seit weniger als zehn Minuten getrennt; dann gibt es keine neue Marke, gleich wer klickt.
„Alles jetzt lesen“ ist gesperrt, solange irgendein Bereich läuft. Nach zehn Minuten ohne Antwort ist wieder frei. Hält die Sicherung von T2med das Lesen drei Stunden auf, ebenso (mit nächstem Schritt).
Eine Antwort zählt nur mit der Marke der jetzigen Bitte; ohne Marke entscheidet die Uhrzeit. Ist ein Bereich auf demselben Rechner schon eingeschaltet, gibt „Einschalten“ keine neue Marke. Der Agent liest nacheinander (`sReihenfolge`: die kurzen zuerst); wer noch in der Reihe steht, bleibt auf „wartet“.

Die Seite fragt `GET /verwaltung/t2med/stand` (nur Admin, mit `X-Praxisherz-Hintergrund: 1`, schreibt nichts): alle 3 s, solange etwas läuft, sonst jede Minute; Antwort {`stand`, `knopf`, `marke`} je Bereich. Dem Modul gibt die Basis denselben Stand in `t2med_zahlen.hinweise_stand`
{tag, klasse, text, schritt, link, laeuft, sofort} mit, dazu `hinweise_marke` und `rechnungen_marke` und `hinweise_neu` (der Wortlaut des Schalters muss neu bestätigt werden, Einrichtung → T2med → Zahlen aus T2med, `#hinweise-neu`); „Patienten“ erneuert sich damit über `GET /auswertung/patienten/stand` von selbst.

### Hinweise je Patient: Empfang

Derselbe Weg wie bei den Summen (`POST /agent/auswertung`, Zugang, Zertifikat und Rechner prüft die Basis), jede Anfrage mit `"lieferung": "hinweise"`; ohne das Feld geht es um die Summen.

| `action` | Felder | Antwort |
|---|---|---|
| `bereit` | `lieferung`, `zuordnung`, `sicherung`, `marke` wie bei den Summen | `{"weiter": false}` oder `{"weiter": true, "lauf", "platz", "schluessel", "vorgaben"}` |
| `teil` | `lieferung`, `lauf`, `nr`, `von` (Zahlen, höchstens 200 Teile), `paket` | `{"ok": true, "fertig": false}`, beim letzten `"fertig": true`; `{"ok": false}` = nicht angenommen, diesen Lauf nicht weiter senden |
| `abbruch` | `lieferung`, `grund` wie bei den Summen, dazu `verboten` (in der Zuordnungsdatei nicht erlaubt; ältere Agents senden dafür `werkzeug`, und der Agent weicht darauf aus, wenn ein älteres Modul `verboten` ablehnt) | `{"ok": true}` |

- **Einschalten:** Einrichtung → T2med → Zahlen aus T2med, dritter Schalter (`HinweiseSeite`, `SicherungsWeg` mit `hinweise`), mit eigener Warnung und eigenem Rechner. Der Agent bekommt das Feld `hinweise` {pfad, marke} neben `auswertung`.
  Sind die Summen aus oder liefert sie ein anderer Rechner, steht in `t2med_zahlen.an` beim Eingang `false`; dann nimmt das Modul von diesem Rechner keine Summen an.
- **Schalter:** Die Basis nennt dem Modul in `t2med_zahlen.hinweise` (Kopfzeile Arbeitsplatz, bei Seiten und beim Agent) die Kennung des Rechners, der liefern darf, sonst `''`. Steht dort nichts oder ein anderer Rechner,
  antwortet das Modul mit `{"weiter": false}` und löscht den gespeicherten Stand bei der nächsten Seite oder Abfrage. Ein Rechnerwechsel löscht ihn also sofort.
- Die Teile dürfen in beliebiger Reihenfolge und doppelt kommen. Sie warten so verschlüsselt, wie sie kamen, im Arbeitsspeicher (`/run/praxisherz/auswertung/lauf`), höchstens eine Stunde. Übernommen wird nur das Ganze.
- Sind es weniger als 80 % der bisherigen Patienten, übernimmt das Modul nichts und fragt auf der Seite „Patienten“ nach.
- Welche Ziffern in `letzte` stehen, bestimmt `letzte` im Regelpaket `modules/auswertung/pakete/hinweise/`. Nach einer Änderung gelten Regeln, die weiter zurückschauen, erst mit der nächsten Lieferung; bis dahin steht dort „wartet auf die nächste Sicherung“.
- Gespeichert in `patient/patient.db` (eigene Datei, verschlüsselt je Patient, nicht in der Datensicherung), nur der letzte Stand, 30 Tage nach der letzten Lieferung gelöscht (`praxisherz-auswertung-pflege.timer`).
- Beim Übernehmen rechnet das Modul daraus zwei Summen für die Übersicht: Prüfzeit der ganzen Praxis je Tag (nur KV, ohne Notdienst) und Patienten je Quartal, Altersgruppe und Geschlecht. Gruppen unter fünf Patienten werden schon dort ohne Zahl gespeichert.

### Lieferung „rechnungen“

Vierter Schalter mit eigener Warnung und eigenem Rechner (`RechnungenSeite`, `SicherungsWeg` mit `rechnungen`), ab Werk aus. Derselbe Weg wie bei den Hinweisen mit `"lieferung": "rechnungen"`, ohne `vorgaben`.
Format: `modules/auswertung/lib/rechnungen.schema.json`, Prüfung `modules/auswertung/src/Rechnungen.php`, höchstens 5000 Rechnungen je Teil.

Je Privatrechnung der letzten 24 Monate `nr`, `zusatz` (nur wenn vorhanden), `cent`, `datum`, `stand` (`bezahlt`, `teilweise`, `offen`, `storniert`), `bezahlt_am` (Tag der letzten Zahlung), bei `teilweise` auch `rest` (was fehlt, in Cent).
Bis zu einem Cent Unterschied gilt als bezahlt. **Nie:** Name, Patientennummer, Ziffern, Zahlungsweg. Eine Nummer ohne Ziffer oder mit unerwarteten Zeichen geht nicht mit.

- Das Modul behält nur Summen je Quartal (`Rechnungen::summen('2026-4')`: `gestellt`, `bezahlt`, `offen` mit Anzahl, dazu `teilweise_n`, `storniert_n`; Stornierte zählen in keinem Betrag). Der Tag der Rechnung bestimmt das Quartal.
- `rechnungen.json` (Auswertung → Kasse, Austauschordner `auswertung_kasse`, 0660, jede Lieferung ersetzt sie): `{"format": 1, "stand": <Zeit>, "ab": "2024-12-01", "rechnungen": [ … wie oben … ]}`. Ausgeschaltet ist sie weg.
- Die Kasse (`src/T2medBezahlt.php`, Einstellung `invoice_inbox.bezahlt_abhaken`, ab Werk aus) hakt nur ab, wenn Nummer samt Zusatz **und** Betrag gleich sind und die Rechnung ganz bezahlt ist. Fehlt der
  Zusatz auf dem Druck, muss auch der Tag der Rechnung gleich sein; passt mehr als eine, gilt sie als nicht eindeutig. Es entsteht keine Zahlung und keine Einnahme, nur ein Vermerk;
  ein Klick macht es rückgängig, und dabei bleibt es. Teilzahlung, Storno und anderer Betrag stehen nur in den Vorgängen. Vor dem Kassieren und vor einem Versand gibt es keine zusätzliche Prüfung.

### Nächster Termin aus dem Kalender (Kalender → Auswertung)

`termine.json` im Austauschordner `auswertung_kalender` (0660): `{"format": 1, "zeit": 1790000000, "termine": {"4711": "2027-01-12"}}` = je Patientennummer nur der Tag des nächsten Termins ab heute. Der Kalender schreibt
sie nur, solange die Auswertung dort die leere Datei `gewuenscht` liegen hat (Lesen der Termine eingeschaltet, ab Werk aus); ausgeschaltet verschwindet beides. Geschrieben stündlich bei einer Änderung, sonst
einmal am Tag; älter als drei Tage zählt nicht. Die Auswertung nimmt den früheren Tag aus T2med und Kalender.

### Einladung zum Kontrolltermin (Auswertung ↔ Kalender, Kalender ab 0.1.0-beta.16)

Derselbe Austauschordner `auswertung_kalender` (0660, zuerst als Punktdatei, dann umbenannt). Die Basis erfährt davon weder Programm noch Fragebogen; der Kalender erfährt nie das Programm.
Reihenfolge: zuerst je Patient die Einladung ablegen, danach `recall-auswahl-….json` an die Basis. Der Kalender verbindet beides über Nummer **und** Geburtsdatum mit `recall-link-….json`.

- `schluessel.json` (Kalender → Auswertung): `{"format": 1, "schluessel": "<Base64, X25519>"}`. Fehlt sie, gibt es keinen passenden Kalender: Dann nur in den Recall geben, ohne diese Datei.
- `arten.json` (Kalender → Auswertung, neben `schluessel.json`): `{"format": 1, "arten": [{"kennung": "t0123456789", "name": "DMP-Kontrolle", "dauer": 20}]}` = eingeschaltete Terminarten in der eingestellten Reihenfolge,
  ohne dringende (Akuttermin) und ohne die für neue Patienten. `kennung` ist genau der Wert für `art` und `vor.art`; `name` höchstens 60 Zeichen, `dauer` in Minuten. Geschrieben nur bei einer Änderung, gleich nach dem Speichern
  und aus der Pflege. Ob es zu einer Terminart einen Link zum Selbstbuchen gibt, steht hier nicht.
- `einladung-<32 Hex>.json` (Auswertung → Kalender, höchstens 8 KB, je Patient eine): `{"format": 1, "box": "<Base64>"}`, `box` = sealed box (`sodium_crypto_box_seal`) mit diesem Schlüssel. Inhalt:

```json
{"nummer": "4711", "geburt": "1970-04-01", "art": "<Kennung der Terminart>", "boegen": [8, 9],
 "vor": {"art": "<Kennung der Terminart>", "von": 5, "bis": 9}, "von": "2027-01-04", "bis": "2027-03-19", "zeit": 1790000000}
```

- `art` = `kennung` aus `arten.json`; leer oder unbekannt ⇒ kein Terminlink. `boegen` = Nummern aus `boegen.json` (unten; höchstens 6), `[]` = keiner. `vor` = Termin davor (zum Beispiel Blutabnahme) mit Abstand in
  Kalendertagen, `null` = keiner. Bei Abstand 0 (Lungenfunktion am Arzttermin) kein `vor`, sondern als `art` die eigene Terminart mit Gerät. `von`/`bis` = erster und letzter Tag für den Termin. Mit `vor` beginnt `von` erst so spät, dass der Termin davor noch passt. `zeit` = jetzt (Unix).
- **Leere `art`:** Ein Termin gehört dann nie von selbst dazu (es könnte irgendeiner sein), `termin` bleibt leer, ein ausgefüllter Bogen steht unter „Bitte klären“. Fehlt die Terminart, deshalb besser nur in den Recall geben, ohne diese Datei.
- **Je Patient und Quartal eine, die neueste;** es zählt das Quartal, in dem `bis` liegt. Kommt für dasselbe Quartal noch eine, ist sie ein Nachtrag, auch mit anderem `bis`: Fragebogen, Termin und „nicht nötig“ bleiben. Andere `boegen` gelten nur,
  solange der Patient den Link noch nicht hat. Eine für ein anderes Quartal steht daneben; dieselben Bögen muss er nicht noch einmal ausfüllen, wenn er sie ausgefüllt und dazu keinen Termin bekommen hat.
- `von`/`bis` begrenzen den Terminlink. Vergibt das Team später, aber im selben Quartal, gehört der Termin trotzdem dazu; der Kalender nennt es beim Vergeben. So lange gilt auch der Link zum Fragebogen.
- Dateien, die älter als 7 Tage sind, zählen nicht. Der Kalender löscht jede, sobald sie übernommen ist, ungültige gleich.
- **Reihenfolge:** Es zählt `zeit` im Inhalt, die älteste zuerst; bei gleicher `zeit` kommt `weg` zuletzt. Dateiname und Dateizeit zählen nicht.
- **Mehrere Programme = eine Einladung:** ein Sprechstundentermin (eine `art`, bei Asthma oder COPD die mit Lungenfunktion), alle `boegen` hinter einem Link und höchstens ein `vor`. Nie je Programm eine Datei: Für dasselbe Quartal gilt nur die neueste.
- **Zurücknehmen:** Inhalt `{"nummer", "geburt", "weg": true, "zeit"}`. Verschicktes, Ausgefülltes und Termine bleiben.
- `einladungen.json` (Kalender → Auswertung, nur bei einer Änderung neu): `{"format": 1, "zeit": …, "einladungen": {"4711": {"bogen": "offen", "termin": "2027-02-02", "vor": "fehlt"}}}`. `bogen` = `''` | `offen` (hinaus, noch leer) | `da`;
  `termin` = Tag oder `''`; `vor` = `''` (keine nötig oder noch kein Termin) | `fehlt` | `ohne` (nicht nötig) | Tag. Nie Terminart, Uhrzeit, Name oder Antworten.
  Höchstens eine Zeile je Patient, bei zwei Einladungen die zuletzt geschickte. `offen` kann wieder `''` werden, wenn die Nachricht nicht ankam. Nach dem Ende des Quartals von `bis` fehlt der Patient; ein ausgefüllter Bogen ohne Termin steht noch höchstens 90 Tage da.
- Der Fragebogen hängt zuerst am Terminlink und zieht mit der Buchung an den Termin um. Der Bogen der Terminart geht dann nicht zusätzlich hinaus.

### Bögen zur Auswahl für die Einladung (Fragebogen → Auswertung, Fragebogen ab 0.1.0-beta.122)

`boegen.json` im Austauschordner `auswertung_fragebogen` (0660, erst Punktdatei, dann umbenannt): `{"format": 1, "boegen": [{"id": 12, "titel": "DMP KHK – Verlaufsbogen", "an": true}]}`.

- `an: true` = Bögen, die der Kalender mitschicken kann; `id` und `titel` wie in seiner `kurzboegen.json`, die `id` gehört in `boegen` der Einladung. Ohne Briefkasten gibt es keine. Mit „Code per SMS für jeden Fragebogen“ stehen sie
  trotzdem da: Dann geht kein Link in der Einladung mit, der Bogen folgt nach der Buchung per SMS.
- `an: false` = ausgeschaltete DMP-Bögen (mitgelieferte Muster und Bögen, deren Titel mit „DMP“ beginnt), nur zum Durchsehen. Andere ausgeschaltete stehen nicht da. Die Auswertung erkennt das Muster am Titel.
- Sie liegt auch ohne `gewuenscht` da (keine Patientendaten). Geschrieben nur bei einer Änderung: nach jedem Speichern, Schalten und Löschen eines Bogens und jede Minute aus dem Abgleich. Die Auswertung löscht sie nie.

### Vorarzt und Vorsorge aus dem Aufnahmebogen (Fragebogen → Auswertung)

Je ausgefülltem Bogen eine Datei `<16 Hex>.json` (aus der Kennung des Bogens) im Austauschordner `auswertung_fragebogen` (0660, erst `.tmp`, dann umbenannt; derselbe Bogen ersetzt seine Datei):
`{"format": 1, "nummer": "4711", "tag": "2026-12-20", "vorarzt": "quartale", "checkup": "2025", "haut": "-2023", "darm": "nein", "spiegelung": "10jahre", "aorta": "ja"}`.

- `nummer` = Patientennummer ohne führende Null, `tag` = Tag des Ausfüllens. Alle übrigen Felder fehlen, wenn nichts oder „weiß nicht“ angegeben ist.
- `vorarzt` = `quartale` (etwa alle drei Monate oder öfter) | `seltener` | `nein`; gemeint sind die 12 Monate vor `tag`.
- `checkup` und `haut` = letzte Gesundheitsuntersuchung und Hautkrebs-Vorsorge: `JJJJ` | `-JJJJ` (in diesem Jahr oder früher) | `nie`.
- `darm` = zur Darmkrebs-Früherkennung beraten, `aorta` = Bauchschlagader mit Ultraschall untersucht: `ja` | `nein`. `spiegelung` = `10jahre` | `aelter` | `nein`.
- `{"format": 1, "weg": true}`: Der Bogen wurde vor der Ablage gelöscht, seine Angaben gelten nicht mehr. Kommt derselbe Bogen mit einer anderen Nummer, ziehen seine Angaben dorthin um.
- Nie Name, Geburtsdatum, Krankheit, Name des Vorarztes oder freier Text. Gemeldet wird nur bei richtigem Geburtsdatum und bekannter Patientennummer: aus der Einladung, beim Ablegen aus T2med, am Bogen gewählt oder bei
  genau einem Treffer im Patientenverzeichnis. Fehlt sie noch, merkt sich der Fragebogen nur die Kennung des Bogens und sieht stündlich nach, solange es den Bogen gibt.
- Diese Dateien schreibt der Fragebogen nur, solange die Auswertung dort die leere Datei `gewuenscht` liegen hat (Hinweise je Patient sind eingeschaltet). Die Auswertung löscht jede dieser Dateien beim Lesen, auch ungültige, und speichert die
  Angaben verschlüsselt (`Bogenangaben`): je Feld gilt, was dort von Hand eingetragen ist, sonst der neueste Bogen. Werden die Hinweise je Patient ausgeschaltet, ist alles weg.

### Auswahl für Recall und Anrufliste (Auswertung → Basis)

Ordner der Verbindung `arbeitsplatz` der Auswertung. Die Anlässe kommen in `erinnerung-anlaesse.json` wie bei Dokumente; ohne diese Datei oder ohne das Recht für den Recall gibt es keine Knöpfe.
Nur hier gibt es dazu `"fuer": "dmp"` an dem Anlass für DMP-Patienten ohne Termin („DMP-Kontrolle“, nach außen „Kontrolltermin“). `id` -1 heißt: Die Basis legt ihn bei der ersten Auswahl an, wie 0 den „Kontrolltermin“.
`recall-auswahl-<Kennung>.json` (0660, höchstens 1 MB): `{"format": 1, "kennung": "<16 Hex>", "ziel": "recall", "anlass": 7, "wer": "Carla Muster", "zeit": 1790000000, "nummern": ["4711"]}`, `ziel` `recall`, `anruf` oder `beide`, höchstens 200 angehakte Nummern, bei „für alle eingeschriebenen“ 5000 je Datei.

Nur beim Anlass `dmp`, freiwillig `"quartal": "2027-1"` (`JJJJ-Q`): das Quartal, für das eingeladen wird. In diesem Quartal schon angeschrieben ⇒ `kuerzlich`; ein offener Eintrag für ein früheres Quartal macht Platz. Ohne `quartal`
gelten wie bisher die Tage seit der letzten Nachricht. Nachgefasst wird bei diesem Anlass nach 2 Wochen (einstellbar), danach steht er auf „Bitte anrufen“.
**Zurücknehmen:** `"ziel": "weg"` mit denselben Feldern (`anlass`, `nummern`, freiwillig `quartal` = nur dieses). Offene Einträge aus der Auswertung verschwinden; Verschicktes, von Hand Eingetragenes und Termine bleiben.
**Reihenfolge:** Es zählt `zeit` im Inhalt, die älteste zuerst, je Lauf höchstens 50 Dateien; bei gleicher `zeit` kommt `weg` zuletzt. Ungültige Dateien werden gleich gelöscht.
Rückmeldung wie immer in `recall-ergebnis.json`, `zahlen` dann `{"zurueck": 12, "bleibt": 3, "hand": 1}`; `hand` = von Hand eingetragen, steht noch da.

Freiwillig, nur bei Anlässen mit `fuer` (`gu` | `haut`, steht mit `auto` in `erinnerung-anlaesse.json`) und Ziel `recall`: `"abstand": {"4711": ["2j", "2025-09-14", "hzv"]}` = je Nummer Abstand (`1j` bis `20j` = jedes n-te Kalenderjahr,
`24m` = Monate, `einmal`), letzte Untersuchung (Tag, Monat `JJJJ-MM` oder leer) und `hzv` oder `kv`. **Nie der Vertrag.** Die Basis merkt daraus vor: fällig am 1. Januar des Jahres, in dem sie wieder zusteht; ohne letzte heute; `einmal` mit bekannter letzter wird nicht vorgemerkt. Wurde in der Praxis seither abgehakt, zählt der Tag des Abhakens, außer die gelieferte Untersuchung liegt höchstens 90 Tage davor und war beim Vormerken noch nicht bekannt (nachgetragen).
Ist jemand schon vorgemerkt, gilt der neue Abstand. Verschoben wird nur ein Eintrag, der erst später fällig ist und noch keinen Termin hat („x Abstände angepasst“); von Hand gewählter Abstand und von Hand gesetztes Datum bleiben.
`"nur": ["4712"]` = diese Nummern höchstens anpassen, nicht neu vormerken (nicht mehr eingeschrieben). Aus der Datei der Basis darf das Modul schließen, ob ein Anlass von selbst verschickt; Patienten stehen dort nie.

`beide` = die Basis teilt auf: Wer Erinnerungen zugestimmt hat und E-Mail oder Handynummer hat, wird vorgemerkt, alle anderen kommen auf die Liste „Bitte anrufen“. Wer Erinnerungen abgelehnt hat, kommt wie bei den anderen Zielen auf keine von beiden.
**Nie Name, Ziffer oder Grund.** Die Basis (`Recall::auswahlMeldungen`) trägt nur Patienten aus dem Verzeichnis ein, jeden Anlass einmal; Verstorbene, „nicht mehr bei uns“ und Vertretungspatienten bleiben weg. Die Recall-Seite nennt Zahl und Gründe. Verschickt wird dadurch nichts; steht der Anlass auf „von selbst“, kommen die Fälligen wie alle anderen auf die Tagesliste.
Rückmeldung `recall-ergebnis.json` (Basis → Auswertung, 0644, nur Zahlen, die letzten 60): `{"format": 1, "ergebnisse": [{"kennung": "<16 Hex>", "zeit": 1790000060, "ziel": "beide", "zahlen": {"neu": 19, "anruf": 7, "schon": 2, "nein": 1}, "nicht": [4]}]}`.
`neu` = eingetragen, bei `beide` davon `anruf` auf der Anrufliste; `schon`, `kuerzlich`, `nein`, `weg`, `fehlen` = nicht eingetragen. Null fehlt. `nicht` = Plätze (ab 0) in `nummern`, die nirgends dazukamen, ohne den Grund; `schon` gehört nicht dazu. Die Auswertung zeigt diese Patienten wieder als offen.

### Zuordnung für diese Lieferungen

| Tabellen | wofür | nötig für |
|---|---|---|
| `patient` (weitere Spalten), `teilnahme` | Stammdaten, Stand der Teilnahme je Quartal | beide |
| `telefon`, `patient_telefon`, `email`, `patient_email` | Erreichbarkeit | – |
| `diagnose`, `diagnose_im_fall` | Diagnosen | hinweise |
| `karte`, `termin`, `videotermin` | Kontaktart | – |
| `dmp` | letzte Dokumentation | – |
| `hzvkasse`, `hzvkasse_gebiet` | Kasse mit HZV-Vertrag | – |
| `pin`, `kartei_pin` | Pins | – |
| `arzt`, `fall`, `tag`, `leistung`, freiwillig `termin` | Auswahl der Patienten, nur solange sie gewählt ist | – |
| `terminart` | Auswahl der Terminarten | – |
| `privatrechnung`, `zahlung` | Stand der Rechnungen | rechnungen |
| `hzvregel`, `hzvregel_diagnose` | erlaubte Diagnosen je Zuschlagsziffer | – |

Fehlt eine Tabelle ohne Eintrag in der letzten Spalte, fehlt die Angabe. Kennzahlen ohne Eintrag in `werte`: Stand der Teilnahme ⇒ `hzv` fehlt; Sicherheit ⇒ Diagnose geht nicht mit; Art der Diagnose ⇒ keine Dauerdiagnose;
Geschlecht und Telefonart ⇒ fehlen; Programm ⇒ `andere`.

## Fenster „Offene Ziffern“ (Agent ↔ Basis ↔ Auswertung)

Ein Klick in T2med zeigt am selben PC ein Fenster mit den offenen Fragen zum Patienten, statt den Browser zu öffnen. Ab Werk aus: Es braucht „Hinweise je Patient“ (Einrichtung → T2med → Zahlen aus T2med) und GDT oder
FHIR mit Aufruf für die Auswertung (Zugang je Modul; Vorgabe hier beides aus, `T2medZugang::AUS` = `ZUGANG_AUS`).

**Aufruf:** Aktion `auswertung-offen`, GDT-Gerät `PHAO` (Datei `PHAOT2MD.gdt`, reiner Hinweg, `T2medZugang::NUR_HIN`) oder `praxisherz://?aktion=auswertung-offen&…`. Der Sollzustand des Agents nennt
`fenster: {pfad: "/agent/auswertung/fenster", aktionen: ["auswertung-offen"]}`. Für diese Aktionen gibt das Programm am Symbol den Aufruf über den lokalen Kanal an den Dienst; nur der Dienst fragt den Server.
Ein älterer Agent landet bei `POST /starter/auswertung` und bekommt nur einen Satz (HTTP 409), nie Daten: Den Starter-Schlüssel haben alle PCs.

**Anfrage:** `POST /agent/auswertung/fenster` am Zertifikats-Port, `Authorization: Bearer <Zugang des PCs>` und das eingetragene Zertifikat. nginx fragt zuerst die Basis (`/_agent-pruefen/auswertung-fenster`).

| Körper | Antwort |
| --- | --- |
| `{"art": "gdt", "aktion": "auswertung-offen", "gdt": "<Datei von T2med, Base64>"}` | `{"fenster": {…}}` |
| `{"art": "fhir", "aktion": "auswertung-offen", "context_id", "fhir_base_url", "oauth_token"}` | `{"fenster": {…}}` |
| `{"art": "angebot", "kennung": "<16 Hex aus /agent/abholen>"}` (ohne Klick) | `{"fenster": {…}}` oder `{"fenster": null}` |
| `{"art": "noch", "person": "<Kennung>"}` alle 4 Sekunden | `{"noch": true\|false}`; bei `false` oder ohne Antwort geht das Fenster zu |

`fenster`: `patient` (bool), `titel`, `unter`, `hinweis`, `stand`, `abschnitte` = `[{titel, zeilen: [{art: potenzial\|nachtrag\|pruefen\|gestrichen, marke, ziffer, text}]}]`, `oeffnen` und `aufgabe` (Pfade auf dem Server, mit der Kennung
aus der Auswertung, nie mit der Patientennummer), `person`. Mit `patient: true` nimmt der Agent es nur mit `person` an.

**Wer sitzt am PC?** Der Agent weiß es nicht und behauptet es nicht. Die Basis (`core/php/OffeneZiffern.php`) merkt je PC im Arbeitsspeicher den Prüfwert der Sitzung, wenn ein Browser mit derselben Adresse wie der Agent als dieser PC
erkannt ist. Bei jeder Frage prüft sie in der Datenbank, ob die Sitzung noch gilt; sie zählt 5 Minuten nach der letzten Anfrage nicht mehr. Liegt eine Mitarbeiterkarte auf, zählt nur diese Person; sind zwei angemeldet, zählt,
was beide dürfen. Das Modul bekommt in `PRAXISHERZ_ARBEITSPLATZ` nur `fenster: {hinweise, angebot, person, darf, aufgaben}` (`person` = Kennung ohne Namen). Ohne Person oder ohne Recht liest es den Aufruf nicht einmal.

**Ohne Klick** (Haken unter Hinweise je Patient → Fenster, ab Werk aus): Die Patientenkarte schickt nach einem Aufruf aus T2med einmal `frisch: true` an `/patienten/karte`, der Kalender legt bei „Ist da“ `offen-<16 Hex>.json` ab.
Die Basis hält Nummer und eine Kennung 45 Sekunden im Arbeitsspeicher, `/agent/abholen` nennt nur die Kennung (`offen`). Ohne Fragen kommt kein Fenster.

**Am PC:** Der Inhalt steht nur im Speicher des Dienstes, in `offen.json` nur eine zufällige Kennung. Weg nach 60 Sekunden, bei Sperren, Sichtschutz, Abmeldung, anderer Person am Bildschirm und beim nächsten Aufruf aus T2med. Dass in
T2med der Patient gewechselt wurde, kann der Agent nicht sehen. Das Modul zählt höchstens 40 Aufrufe je PC in 10 Minuten.
