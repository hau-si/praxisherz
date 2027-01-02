# Gestaltung der Module

Gemeinsame Regeln für die Oberfläche aller Module Praxisherz. Sie gelten zusätzlich zu den Grundbausteinen der Basis
(`core/public/assets/core.css`: Karten, `details.fold`, `tag ok/warn/err`, `mark-icon`) und zur Modul-Schnittstelle
(`docs/MODUL-SCHNITTSTELLE.md`). Neue Gestaltungen zeigt man zuerst als drei Entwürfe; was der Nutzer wählt, kommt hierher.

## Für alle Seiten (Stand 28.11.2026, Vorbild Kasse, Signatur, Fax und Telefon)

### Seitenbreite

- `main.modul { max-width: 1400px; margin: 0; padding: 32px 40px 48px; }` in der Stildatei des Moduls, auf **allen** Seiten gleich
  (Start, Listen, Einstellungen). Unter 900 px: `padding: 20px 16px 40px`.
- Schmale Formulare begrenzt man innen (z. B. `max-width: 620px` am Formular), nicht über `main.modul`.

### Seitenkopf

```html
<header class="seitenkopf">
  <div><p class="eyebrow">Telefon</p><h1>Vorgänge</h1></div>
  <nav class="start-tools" aria-label="Telefon">
    <a class="button secondary mit-icon" href="/telefon/"><svg …/>Übersicht</a>
    <a class="button primary mit-icon" href="/telefon/vorgaenge" aria-current="page"><svg …/>Vorgänge<span class="zaehler">3</span></a>
    <a class="button secondary mit-icon" href="/telefon/einstellungen"><svg …/>Einstellungen</a>
  </nav>
</header>
```

- **Links** die Zeile `eyebrow` mit dem Modulnamen (in Großbuchstaben durch CSS), darunter `<h1>` mit dem Namen der aktuellen Seite.
- **Rechts** die Knopfleiste mit allen Unterseiten des Moduls, die der Benutzer sehen darf:
  - **Auf jeder Seite dieselben Knöpfe in derselben Reihenfolge.** Kein „← Zurück“/„← Übersicht“ statt der Leiste.
  - Jeder Knopf hat **Symbol links und Text**: `class="button secondary mit-icon"` (weiß mit feinem Rand); die aktuelle Seite `primary` mit
    `aria-current="page"`.
  - Die Startseite des Moduls heißt im Knopf „Start“ oder „Übersicht“ und hat das Haus-Symbol.
  - **„Einstellungen“ steht immer zuletzt** (Zahnrad + Text); nur zeigen, wenn der Benutzer das Recht dafür hat.
    Sind schon fünf Knöpfe da (QM), steht es als rundes Zahnrad (`.ib`) am Ende und zählt wie das runde „+“ nicht mit.
  - Zähler (offene Vorgänge, ungelesene Faxe, rote Einrichtungspunkte) als `<span class="zaehler">N</span>` im Knopf, rot; kein
    „(N)“ im Text. Bei 0 kein Zähler.
  - Knöpfe für Unterseiten, die der Benutzer nicht darf oder die ausgeschaltet sind, fehlen ganz (nicht ausgegraut).
  - **Höchstens vier bis fünf Knöpfe.** Was man selten braucht (Einrichtung, Zustand, Sprachmenü …), steht hinter „Einstellungen“ als
    Reiterzeile direkt unter dem Seitenkopf (`nav.unter-reiter`, im Telefon aus `Ansicht::EINRICHTUNG`); „Einstellungen“ führt zur
    ersten erlaubten Unterseite und bleibt auf allen hervorgehoben.
- Ein Suchfeld des Moduls (z. B. Patientensuche im Telefon) steht rechts hinter der Knopfleiste.
- Weitere Angaben (Tageswerte der Kasse, Testmodus) stehen vor den Knöpfen in derselben Leiste.
- Eine Funktion `kopfzeile(string $route)` je Modul baut den Kopf aus **einer** Tabelle der Seiten (Pfad → Titel), damit Titel, Knöpfe
  und Rechte nicht auseinanderlaufen (Beispiele: `Ansicht::SEITEN` in Fax und Telefon, `Kopf::knoepfe` in der Kasse).

- **Protokolle** stehen nicht unten auf der Seite, sondern in einem eigenen Reiter „Protokoll“ rechts oben (`?ansicht=protokoll`).
- **Zweite Reiterzeile (seit Basis 0.22.0-beta.270):** Unterseiten einer Seite (Fax: Eingang | Sendeprotokoll; Telefon: Anrufe | Statistik;
  Aufgaben: Bestellung | Vorrat | Gerätebuch; Personal: Reiter einer Akte) immer als `<nav class="unter-reiter" aria-label="…">` mit
  `<a>`-Pillen direkt unter dem Seitenkopf, aktuelle mit `aria-current="page"`, Zähler als `<span class="n">`. Unterbereiche **innerhalb
  einer Karte oder Spalte** (Fassungen, Filter) als `nav.vg-reiter` mit `a.vg-tab` (Bauteil der Vorgangsspalte, aktiv = `on`
  oder `aria-current`). Keine eigenen Reiter-Stile je Modul mehr (`tf-reiter`, `fx-reiter`, `tk-reiter`, `pe-unter` sind entfallen).
- **Aktualisieren/Nach Updates sehen** ist ein runder Drehpfeil ganz rechts in der Knopfleiste (`button.dreh`, Titel und `aria-label`
  sagen, was er tut), kein Textknopf am Seitenende.
- **Basis-Seiten** bekommen denselben Kopf über `V::page($titel, $inhalt, $nav, $praxis, $gruppe, ['werkzeuge' => …])` mit
  `V::reiter($href, $text, $symbol, $aktuell, $zaehler)` und `V::drehpfeil($action, $aktion, $titel, $csrf)`; die Seite wird dann
  1400 px breit (`main.breit`). Vorbild: Einrichtung → Module und Updates (Basis 0.22.0-beta.59).

CSS (Basis: in `core.css`; Module tragen es bis auf Weiteres in ihrer eigenen Stildatei):

```css
.seitenkopf { display: flex; justify-content: space-between; align-items: flex-end; gap: 12px; flex-wrap: wrap; margin-bottom: 8px; }
.seitenkopf h1 { margin: 6px 0 0; }
.start-tools { display: flex; gap: 8px; flex-wrap: wrap; }
.button.mit-icon { display: inline-flex; align-items: center; gap: 8px; }
.zaehler { display: inline-block; min-width: 18px; padding: 0 6px; border-radius: 9px; background: #c0392b; color: #fff; font-size: 12px; text-align: center; }
```

### Symbole

- **Eine Tabelle für alle** (seit Basis 0.22.0-beta.115): `core/php/Symbole.php` (`Symbole::ALLE`, geordnet in `Symbole::GRUPPEN`). Module zeichnen nichts selbst.
  - PHP im Modul: `PraxisherzModul::symbol('loeschen')` (braucht `core_api = "3"`), Basis: `V::icon(…)` bzw. `Symbole::svg(…)`.
  - JavaScript: `Praxisherz.symbol('loeschen')` (liefert ein `<svg>`-Element; `core.js`), in Seiten ohne `core.js` `<svg class="ico"><use href="/assets/symbole.svg#loeschen"></use></svg>`.
  - Fehlt ein Symbol, in `Symbole::ALLE` **und** in einer Gruppe ergänzen und die Sammlung neu erzeugen:
    `php -r 'require "core/php/bootstrap.php"; file_put_contents("core/public/assets/symbole.svg", Praxisherz\Core\Symbole::sammlung());'`
- Liniensymbole im 24er-Raster, 18 × 18 px, Strichstärke immer 2, `aria-hidden="true"`. Keine Emojis und keine Zeichen wie Stern oder Zahnrad als Symbol, keine Bilddateien.
- Gleiche Bedeutung, gleiches Symbol in allen Modulen (Auswahl; alle Namen stehen in `Symbole::GRUPPEN`): `start`, `liste` (Vorgänge, Listen, Protokolle), `einstellungen` (immer zuletzt),
  `statistik`, `ki` (alles, was die KI macht), `griff` (Ziehen), `bearbeiten`, `loeschen`, `ansehen`, `aktualisieren`, `archiv`, `senden`, `drucken`, `telefon`, `auflegen`, `weiterverbinden`, `mikrofon`/`mikrofon-aus`, `headset` (Telefonfenster), `fax`, `mail`, `sms`, `karte`, `bar`, `ueberweisung`, `stern`/`stern-voll` (Favorit).
  Untersuchungsarten der Sonographie: `sono-abdomen`, `sono-urogenital`, `sono-carotis`, `sono-echo`, `sono-venen`, `sono-schilddruese`, `sono-thorax`, `sono-aorta`. Organe: `leber`, `gallenblase`, `gallenwege`, `pankreas`, `milz`, `darm`, `harnblase`, `prostata`, `uterus` (dazu `niere`, `lunge`, `magen`).
  Einrichtungen (Gruppe „Einrichtungen“, seit Basis 0.22.0-beta.370, z. B. für feste Nummern im Verzeichnis): `arztpraxis`, `krankenhaus`, `apotheke`, `pflegeheim`, `labor`.
- Medizinische Symbole (Gruppe „Medizin“, seit Basis 0.22.0-beta.243, u. a. für die Fragebögen): `herz`, `puls`, `lunge`, `magen`, `niere`, `gehirn`, `knochen`, `tropfen`,
  `spritze`, `tablette`, `virus`, `thermometer`, `schmerz`, `waage`, `ernaehrung`, `bewegung`, `schlaf`, `rauchen`, `glas`, `stimmung`, `kind`, `reise`, `schutz`; Unfälle:
  `pflaster` (Verbandbuch), `schere`, `sturz`.
- **Patient aus T2med:** überall dieselbe Marke mit rotem Herz und „T2med“: `PraxisherzModul::t2medMarke()` bzw. `Praxisherz.t2medMarke()` (`.tag.t2med`). Nur zeigen, wenn der Patient wirklich per FHIR aus T2med kam.
- Reine Symbolknöpfe (ohne Text, z. B. Löschen in Tabellenzeilen) brauchen `title` und `aria-label`.
- `tests/core/test_symbole.py` lehnt eigene Zeichnungen, Emoji und andere Strichstärken in Modulen ab (Ausnahmen mit Grund dort in `AUSNAHMEN`).

### Knöpfe für Aktionen (Entwurf A, gewählt am 28.11.2026)

- **Hauptaktion** einer Zeile oder Karte: Knopf mit Symbol und Text (`class="button primary mit-icon"`, klein: zusätzlich `small`),
  z. B. „Öffnen“, „Ans Pad schicken“.
- **Alle weiteren Aktionen** sind runde Symbolknöpfe: `class="ib"` (34 × 34 px, weiß mit Rand, Symbol 18 px). `title` und `aria-label`
  sind Pflicht, weil kein Text daneben steht. Kleine Fassung für enge Listen: `ib klein` (28 px).

| Aktion | Klasse | Symbol (Pfad) |
|---|---|---|
| Aktualisieren, neu laden, suchen | `ib` (im Seitenkopf `button.dreh`) | `M21 12a9 9 0 01-15.5 6.2M3 12A9 9 0 0118.5 5.8` + `M18 2v4h-4M6 22v-4h4` |
| Archivieren | `ib` | `rect 3/4 18×5` + `M5 9v10a1 1 0 001 1h12a1 1 0 001-1V9M10 13h4` |
| Bearbeiten | `ib` | Stift `M4 20h4L19 9l-4-4L4 16z` + `M13.5 6.5l4 4` |
| Ansehen, öffnen | Hauptknopf oder `ib` | Auge `M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z` + Kreis 12/12/3 |
| Abbrechen | `ib` | Kreuz `M6 6l12 12M18 6L6 18` |
| Löschen, entfernen | `ib rot` + `data-loeschen` | Mülleimer `M4 7h16M10 11v6M14 11v6M5 7l1 13h12l1-13M9 7V4h6v3` |

- **Wortwahl der Knöpfe:** „Anlegen“ = etwas Eigenes mit eigener Karte oder Seite entsteht (Vorlage, Artikel, Pad, Dokument, Ordner);
  „Hinzufügen“ = ein Eintrag kommt in eine Liste, Gruppe oder einen Bogen (Baustein, Arbeitsplatz, Zeile); „Eintragen“ = ein Ereignis
  oder eine Zeit wird festgehalten (Nachweis, Dienst, Stempelzeit). Das Gegenstück zu „Speichern“ heißt „Abbrechen“, nie „Schließen“.
- **Löschen ist immer doppelt abgesichert.** Der Knopf trägt `data-loeschen="Kurze Frage?"` (z. B. „Fax endgültig löschen?“,
  höchstens etwa 30 Zeichen). `core.js` ersetzt ihn beim ersten Klick durch „Frage ✓ ✕“; erst ✓ führt die Aktion aus, ✕ oder Esc
  bricht ab. Das gilt für Formular-Knöpfe (`type="submit"`) und für Knöpfe mit eigenem Skript (`onclick`).
  - Verschickt ein Knopf etwas an einen Patienten: gehört Nummer oder Adresse einem Heim oder einer Auskunftsperson, steht das davor (`.ph-fremd`, `PraxisherzPatienten::fremdHinweis`), ans Heim mit `data-frage` (`docs/MODUL-SCHNITTSTELLE.md`, „Fremde Nummern und Adressen“).
  - Kein `window.confirm`, `alert` oder `prompt` (Test `tests/core/test_symbole.py`). Andere folgenreiche Knöpfe (kein Löschen): `data-frage="…?"` am Knopf oder am Formular – gleiche Rückfrage in neutraler Farbe. Meldungen aus Skripten: `Praxisherz.meldung(text, ok, bei)`.
  - Lange Erklärungen („bestehende Vorgänge behalten ihren Text“) gehören in `title`, nicht in die Frage.
  - Folgenschweres (Modul samt Daten entfernen, Schlüssel erneuern) braucht zusätzlich die Eingabe des Namens bzw. einen Haken.
- Seiten ohne den Rahmen der Basis (eingebettete Ansichten im `iframe`) laden `core.js` nicht; dort bis zur Umstellung `confirm`.
- Andere Rückfragen (Stornieren, erneut senden) dürfen eine eigene Rückfrage behalten; neue bitte ebenfalls an der Stelle statt als
  Browserfenster.

### Hilfe, Einstellungen, Zähler, Meldungen (seit Basis 0.22.0-beta.115)

- **Hilfe an Ort und Stelle:** `PraxisherzModul::hilfe('Text')` (Basis `V::hilfe`) neben Überschrift oder Beschriftung; kein langer grauer Erklärtext über Formularen.
- **Einstellungsseiten:** Bereiche als `details.fold` (mit `id`, Überschrift im `summary`, Zustand als `tag ok|warn|err`) in einem Behälter `<div data-einst>`. `core.js` zeigt sie als Liste links (Symbol, dazu ein gelber oder roter Punkt nur bei Handlungsbedarf; die Reihenfolge bleibt immer gleich) und Inhalt rechts.
- **Ordnung nach Thema (Wahl des Nutzers 23.12.2026, Weg A; „denke immer aus Anwendersicht, was erwarte ich wo“):** Links steht das Thema, unter dem MFA oder Arzt den Punkt suchen würden,
  nicht, wie er technisch entstanden ist. Gehören mehrere Bereiche zusammen, stehen sie in einem Thema untereinander:
  `<section class="einst-thema" id="g-akte" data-titel="In die Akte" data-symbol="herz">` mit den bisherigen `details.fold`/`section.card` (ihre `id` bleiben, damit alle Links gelten).
  Ab drei Teilen zeigt `core.js` oben deren Namen zum Anspringen. **Gleiches heißt in jedem Modul gleich:** „In die Akte“ (T2med, Kürzel, automatische Ablage), „Drucken“, „Versand“,
  „Einwilligung(en)“. Eine Einstellung steht nur an einer Stelle.
- **Löschfristen** stellt ein Modul nie selbst ein: Sie stehen alle in der Basis unter Einrichtung → Übersichten (`fristen.json`, `docs/MODUL-SCHNITTSTELLE.md`, „Löschfristen“). Nennt eine Seite eine Frist,
  liest sie den geltenden Wert (`$k->fristen()->text(…)`) und schreibt nie eine feste Zahl. Ein Bereich „Aufbewahrung“ steht nur noch dort, wo es dazu etwas zu sehen gibt: geltende Frist, Stand und der Weg.
  Liegen die Bereiche auf mehreren Seiten (Telefon), baut das Modul dieselbe Leiste selbst: `<div class="einst-an"><nav class="einst-nav">` mit Links (ohne Zwischenüberschriften, acht Themen) `<a class="an"><i class="einst-pkt rot|gelb|grau"></i>Titel</a>`, daneben `<div class="einst-inhalt">` mit genau einem Bereich (`?b=<id>`).
- **Zähler:** `.zaehler` bzw. `.badge` (rot = jetzt handeln), `.zaehler.leise` (grau = zur Kenntnis). Keine eigenen Zähler-Stile im Modul.
- **Meldungen:** `<p class="notice" role="status">` (erledigt) und `<p class="error" role="alert">` (Fehler) – in Basis und allen Modulen dieselben
  Klassen; aus Skripten `Praxisherz.meldung(text, ok, bei)`,
  ein eigener Kasten im Modul trägt dieselben Klassen `notice`/`error`. Fehler bleiben stehen, Erfolgsmeldungen dürfen verschwinden.
  `core.js` rückt `p.notice`/`p.error` ans Ende des Kastens, in dem geklickt wurde (nächster `section.card` oder `[data-meldung-hier]`), und hält die Seite an
  ihrer Stelle. Zeigt die Seite nach dem Knopfdruck schon etwas anderes (nächster Vorgang), die Meldung als `div.notice` mit `data-stelle-neu` darüber setzen:
  Dann beginnt die Seite dort.
- Wandert ein Eintrag beim Abhaken in einen anderen Abschnitt (Einrichtung: „Noch nötig“ → „Erledigt“), tragen alle Abschnitte eine `id` und `data-wandert`: Die Seite bleibt dann stehen und springt nicht hinterher.
- **Suchfelder:** `<input type="search">` mit Platzhalter nach dem Muster „Name oder Nummer suchen“ (was gesucht wird + „suchen“), ohne
  Doppelpunkt-Form („Suchen: …“); bei Sofortsuche im Browser kein Knopf „Suchen“ daneben. Parameter neuer Suchfelder: `suche`
  (Kasse, Signatur, Fax, Telefon-Anliegen, Aufgaben; Sono, QM und Telefonbuch haben historisch `q`).
- **Leerzustände:** `<p class="muted leerstand">` bzw. `PraxisherzModul::leer(symbol, text, knopf)` für leere Listen, nie ein nackter grauer Satz.
- **Zeitangaben in Listen:** „heute 14:30“, „gestern 14:30“, „03.12. 14:30“, in einem anderen Jahr „03.12.2025 14:30“ – `PraxisherzModul::wann($zeit)`
  (Basis ab 0.22.0-beta.270; Module mit eigener Hilfsfunktion halten dasselbe Format).
- **Ladezustand:** POST-Formulare bekommen ihn von selbst; eigene Abfragen setzen `aria-busy="true"` am Knopf.
- **Geld-Rückfragen (Kasse):** Aufklappfeld unter der Zeile mit Patient, Betrag, Folge (`window.ksRueckfrage`).

### Formulare mit mehreren Aktionen (Basis)

- `div.verb-block` um `<form class="box">` und `<div class="actions">`: „Speichern“, Prüfen, Test und Entfernen stehen in einer Reihe, obwohl
  es getrennte Formulare sind; Entfernen rückt nach rechts, die Rückmeldung (`p`) steht darunter.
- `div.form-zwei` = zwei Spalten, `div.form-zwei.drei` = drei ab 1200 px Fensterbreite.
- `h3.abschnitt` = Abschnitt in einer Karte mit feiner Linie darüber.
- Mehr als fünf Bereiche einer Seite: Liste links vom Server (`div.einst-an` > `nav.einst-nav` mit `a.an[aria-current]` + `div.einst-inhalt`,
  Beispiel Einrichtung → Sicherheit), nicht mehr Knöpfe im Seitenkopf.

### Symbole in den Einstellungen

Jeder Bereich in `[data-einst]` zeigt links sein Symbol (18 px, grau; im gewählten Bereich grün). Angabe am Bereich:
`<details class="fold" id="ki" data-symbol="ki">` bzw. `<section class="card" id="…" data-symbol="…">`. Ohne Angabe sucht `core.js`
(`EINST_SYMBOLE`) das Symbol nach der Überschrift: der erste Eintrag, von dem ein Wort darin vorkommt (`^` = am Wortanfang). **Gleiches Thema =
gleiches Symbol**, auch wenn die Bereiche in den Modulen verschieden heißen. Neues Thema ⇒ hier **und** in `EINST_SYMBOLE` eintragen;
`tests/core/test_einst_symbole.py` meldet fehlende, unbekannte und widersprüchliche Symbole.

| Thema | Symbol | Wörter |
|---|---|---|
| Einrichtungs-Überblick, Checklisten | `checkliste` | `überblick`, `checkliste`, `^aufgaben `, `^danach ` |
| Künstliche Intelligenz | `ki` | `^ki `, `künstliche intelligenz` |
| Ablauf an der Kasse | `karte` | `zahlung und druck`, `bezahlen` |
| Drucker und Drucken | `drucken` | `drucke`, `etikett` |
| Vidieren, Aufbewahrung, Löschfristen | `archiv` | `aufbewahr`, `löschfrist`, `archiv` |
| Verschlüsselte Stiftdaten | `schluessel` | `stiftdaten`, `strichverlauf` |
| Einwilligung und Unterschrift | `unterschrift` | `einwilligung`, `^unterschrift ` |
| Zahlung, Gehalt, Tarif | `euro` | `zahlung`, `sumup`, `tarif`, `gehalt`, `zuschläge` |
| Eigene Rechnungen | `beleg` | `eigene rechnung` |
| Rechnungen | `rechnung` | `rechnungen aus`, `hzv pauschale` |
| Knöpfe (Gesehen mit einem Tipp), Bestätigungen | `haken` | `^knöpfe `, `^bestätigungen ` |
| Arzt, Vidieren | `arzt` | `vidier`, `arzt und`, `ärzte und quali` |
| T2med und Patientenakte | `herz` | `t2med`, `^akte `, `4 stunden` |
| Ordner, Ablage im Netzwerk | `ordner` | `ordner und`, `mail ordner`, `netzwerkspeicher` |
| E-Mail, KIM und Postfächer | `mail` | `e mail`, `postf`, `^kim ` |
| SMS | `sms` | `^sms ` |
| Texte und Vorlagen | `bearbeiten` | `texte`, `antworten`, `vorlage`, `^anweisung ` |
| Fax | `fax` | `fax` |
| Eingänge und Anfragen | `eingang` | `eingang`, `eingänge`, `anfrage` |
| Schutz und Sicherheit | `schloss` | `schutz`, `sicherheit`, `sperren`, `gesperrt` |
| Zeitmodelle | `wartet` | `zeitmodell` |
| Zeiten, Zeiterfassung, Zeitfenster, Verzug | `uhr` | `zeiterfassung`, `zeitfenster`, `öffnungszeit`, `liegen zurück`, `^zeiten ` |
| Benachrichtigung und Erinnerung | `glocke` | `erinner`, `vormerk`, `benachrichtig`, `^töne `, `^hinweise ` |
| Urlaub | `reise` | `urlaub` |
| Verpasste Termine | `flagge` | `verpasst` |
| Dienstplan, Wochenplan, Termine | `kalender` | `plan `, `termin` |
| Anlässe für Termine | `liste` | `anlässe`, `ziffergruppen`, `^wörterliste ` |
| TIRADS-Rechner | `sono-schilddruese` | `tirads` |
| Buchhaltung, Messwerte, Rechner | `tabelle` | `buchhaltung`, `messwert`, `rechner`, `beträge` |
| Benutzer, Funktionen, Bewerbungen | `team` | `benutzer`, `personen`, `funktionen`, `zuständigkeit`, `bewerbung`, `rufgruppen` |
| Protokoll, Zustand, eingelesene Dateien | `verlauf` | `protokoll`, `zustand`, `eingelesene` |
| Auswertung und Scores | `statistik` | `auswertung`, `scores`, `statistik`, `^übersicht` |
| Bewertung | `stern` | `bewert` |
| Benennung | `etikett` | `benennung` |
| Regeln und Filter | `filter` | `regeln` |
| PDF und Aufbereitung | `pdf` | `pdf`, `aufbereitung` |
| Übernahme alter Daten, Software einspielen | `import` | `übernehmen`, `import`, `wordpress`, `pad software` |
| Bilder | `bild` | `bilder` |
| Unterschriftenpads und Tablets | `pad` | `^pad `, `pads`, `tablet` |
| Arbeitsplätze, Online buchen | `bildschirm` | `arbeitspl`, `online buchen` |
| Notfallwörter | `warnung` | `notfall` |
| Kühlschränke | `thermometer` | `kühlschr` |
| Geräte | `geraet` | `gerät` |
| Google-Unternehmensprofil, Fachrichtung | `arztpraxis` | `google`, `praxis und`, `zur praxis`, `fachrichtung`, `regelpaket` |
| Versand | `senden` | `versand` |
| Verbindung ins Internet, Homepage | `link` | `feste links`, `direktlinks`, `verbindung`, `briefkasten` |
| Fortbildungen | `dokument` | `fortbildung`, `nachweis` |
| Telefon | `telefon` | `^telefon` |
| Anzeige (was mit angezeigt wird) | `ansehen` | `^anzeige ` |
| Verbandbuch | `pflaster` | `verbandbuch`, `unfall` |
| Behandlungsprogramme (DMP) | `puls` | `^dmp ` |
| Aufnahme (Doku) | `mikrofon` | `^aufnahme starten ` |
| Alles andere | `einstellungen` | `einrichten` |

### Knöpfe, Reiter, Abstände (Basis, seit 22.12.2026)

- **Ein grüner Knopf je Karte** = der nächste Schritt; alle anderen `secondary` (weiß mit Rand). Rundes grünes „+“ (`.ib.haupt`) = Neu.
- **Unterseiten** = `nav.unter-reiter`, gewählt hellgrün mit `aria-current="page"`, am Handy umbrochen und gleich hoch: alle sind sofort sichtbar (Wunsch des Nutzers 22.12.2026: nie mehr Klicks als vorher).
- **Zeitraum** = `<p class="zeitwahl" role="group" aria-label="Zeitraum">` mit Links in der Reihenfolge Woche, Monat, Jahr; gewählt `aria-current="true"`.
- **Kopf einer Zeitansicht** (Basis `.zeitkopf`, Personal `.pe-plan-kopf`): Titel links, rechts Umschalter, runder Pfeil zurück, „Heute“ (nur wenn heute nicht zu sehen ist), runder Pfeil weiter. Der heutige Tag liegt auf hellgrünem Grund, ohne Bogen oder Strich.
- **Schmale Fenster (761–1200 px):** Titel oben, Knopfleiste einzeilig darunter (bis 900 px bricht sie um, wenn sie nicht passt); „Einstellungen“ ist dort nur das Zahnrad (`core.js`, `data-nur-symbol`), am Handy ebenso, wenn die Leiste ein „+“ hat; das „+“ bleibt dort beim Wischen rechts stehen. `header.seitenkopf` steht auf jeder Seite, damit der Inhalt überall an derselben Stelle beginnt.
- **Zum Wischen in einer Zeile** sind am Handy nur die Knopfleiste im Seitenkopf und die Filterblasen (`.vg-chips`). Unterseiten (`nav.unter-reiter`) und Reiter (`.vg-reiter`) brechen um; keine eigenen Regeln mit `nowrap` dafür im Modul.
- **Aufklappzeilen:** fetter Titel, Pfeil rechts; keine Dreiecke des Browsers. **Kontrast** von Text mindestens 4,5 : 1 (grauer Text `#5c6e69`), keine Schrift über `opacity` abschwächen.
- **Höchstens ein Rahmen:** `.box` und `fieldset` in einer Karte haben keinen eigenen Rahmen, zwei `.box` hintereinander trennt eine feine Linie.
- **Aufklappzeilen** (`details.fold`, `details.how`): Titel links, Zustand und Pfeil rechts. Direkt in `main` bilden sie zusammen eine weiße Karte.
- **Abstände:** 20 px vor „Speichern“, 28 px vor einer neuen Überschrift in der Karte.
- **Feldbreiten:** `feld-kurz` (12 rem: Anzahl, PLZ, Datum), `feld-mittel` (26 rem: Name, Telefon, E-Mail), sonst volle Breite.
- **Punkte** in Einstellungen nur, wenn etwas zu tun ist: gelb = noch offen, rot = jetzt. Kein grüner Punkt für „alles gut“.
- **Patientenkarte:** Name „Mustermann, Max“ (`nachname` und `vorname` übergeben), darunter „geb. 01.04.1970 · Nr. 4711“, Etikett „Verzeichnis“.

### Bedienung über die Tastatur (seit 20.12.2026, `core.js`; angelehnt an die Kürzel von T2med)

- Überall dieselben Tasten: `Strg+F` Suche der Seite, `Strg+Leertaste` Menü durchsuchen, `Strg+S` Speichern, `Strg+D` Drucken, `Alt+N` Neu („+“),
  `Alt+1…0` Knopf der Knopfleiste (Reihenfolge der Leiste, 1 = Start; Ziffern erscheinen bei gedrücktem Alt), `Alt+Bild↓/↑` nächster/voriger Eintrag der
  Liste links, `Esc` Feld verlassen/schließen, zweimal `Strg`, `F1` oder `?` Übersicht. Alt steht dort, wo T2med Strg+N, Strg+Ziffer und Strg+Bild
  benutzt – der Browser gibt diese Tasten nicht her. Zusätzlich ohne Strg (abschaltbar): `/`, `J`/`K`, `N` und `+`/`−` (blättern: genau ein Paar Pfeile mit `aria-label` „Tag|Woche|Monat|Jahr davor“ und „… danach“).
- **Damit eine neue Seite mitmacht:** Liste links als `.vg-liste` mit `.vg-zeile` (Zeile als Link, sonst mit `button.vg-zeile-kopf`; andere Listen mit
  `data-tasten-liste` am Behälter), „Neu“ als `.ib.haupt` im Spalten- oder Kartenkopf (sonst `data-tasten-neu`), Suchfeld als `input[type=search]` oder mit
  Platzhalter „… suchen“, Knopfleiste in `.seitenkopf .start-tools`, Speichern-Knopf mit dem Wort „Speichern“ (sonst `data-tasten-speichern`),
  Drucker-Knopf `.dw-p` oder `data-tasten-druck`.
- Eigene Tasten eines Moduls: Abhörer am `document`, bei Treffer `preventDefault()` – dann hält sich die Basis zurück. Einzeltasten nie während einer Eingabe;
  eigene Tasten in der Übersicht nennen (`data-tasten-hinweis="…"` an einem Element der Seite). Keine Kürzel auf `Strg+N|T|W|Tab|Ziffer|Bild` legen.
- Seiten, auf denen ein Scanner „tippt“, tragen `data-scan-warte`: dort gibt es keine Einzeltasten.

### Schreibfeld „Antworten“ mit Auswahl der Wege (gewählt am 02.01.2027, `core_api = "31"`)

Überall heißt der Knopf „Antworten“. Er öffnet `section.ph-antwort` rechts neben dem Inhalt (bis 900 px Breite bildschirmfüllend); der passende Weg ist vorgewählt, ein anderer ein Klick daneben.

```html
<button type="button" data-antwort-auf="antwort" aria-expanded="false">Antworten</button>
<section class="ph-antwort" id="antwort" aria-label="Antworten" hidden>
  <header><h3>Antworten</h3><button type="button" class="ph-aw-zu">✕ schließen</button></header>
  <div class="ph-aw-wege" role="group" aria-label="Weg"><button type="button" data-weg="kim" aria-pressed="true">KIM</button><button type="button" data-weg="fax" aria-pressed="false">Fax</button></div>
  <form …><input type="hidden" name="weg" data-weg-wahl value="kim">
    <div class="ph-aw-an" data-weg-teil="kim"><strong>Name</strong><small>Adresse</small></div> … <textarea name="text"></textarea>
    <div class="ph-aw-signatur">…</div><ul class="ph-aw-anhang" data-weg-teil="kim">…</ul><div class="ph-aw-senden">…</div></form>
</section>
```

- Reihenfolge der Wege: KIM, Fax, SMS, E-Mail, Anrufen. Gezeigt wird nur, was hinterlegt **und** eingerichtet ist. Gibt es nur einen, steht die Auswahl trotzdem da (man sieht, womit es hinausgeht).
- Vorwahl nur über `\PraxisherzPatienten::antwortWeg($angeboten, $wunsch)`; `$wunsch` ist der Standardweg aus dem Verzeichnis.
- Beim Wechsel bleibt der Text stehen. Der Server prüft den Weg, den Empfänger und was darin stehen darf, selbst noch einmal.
- „Zurückrufen“ (Telefon) und „Mitteilen“ (Dokumente, an den Patienten) bleiben eigene Knöpfe; „Antworten“ geht immer an den Absender.

### Ziehen und Ablegen (`Praxisherz.ziehen` in `core.js`)

- Listen ordnen nur über das Bauteil: `Praxisherz.ziehen(behaelter, {zeile, …})` (Beschreibung am Bauteil), Griff `Praxisherz.griff()` (Symbol, links in der Zeile). Es kann
  Maus, Finger und Stift, rollt am Rand mit, zeigt die Einfügestelle und ordnet mit Alt + Pfeil. Nie das `draggable` des Browsers (geht am Tablet nicht).
- Pläne mit Feldern (Tag × Person) mit `raster: true`: ohne Reihenfolge im Feld; Alt + Pfeil markiert das Zielfeld, Enter legt ab, Esc bricht ab (ein Schritt, ein „Rückgängig“; Beispiel: Dienstplan, `dienstplan.js` im Modul Personal).
  `darf()` nennt den Grund, warum ein Feld gesperrt ist; er steht schon beim Ziehen an der Karte.
- Ziehen ist immer nur ein zweiter Weg: Es gibt daneben Knöpfe oder ein Formular. Danach `Praxisherz.rueckgaengig(text, zurueck)`; scheitert das Speichern, springt die Zeile
  zurück und eine Meldung nennt den Grund.
- **Nie ziehen lassen**, was sich nicht gefahrlos zurücknehmen lässt: Zahlung, Akteneintrag, Versand, Löschen, Patientenwahl, Urlaub.
- Dateien: Ablageflächen tragen `data-ablage` (mit einem Datei-Feld darin) oder das eigene Skript nimmt die Datei. Daneben abgelegte Dateien fängt `core.js` ab, die Seite geht nie verloren;
  direkt auf einem gewöhnlichen Datei-Feld legt der Browser sie selbst hinein.

### Formulare und lange Listen

- **Enter löst immer den ersten Absendeknopf eines Formulars aus.** Zwei gegensätzliche Entscheidungen (Genehmigen, Ablehnen) nie in ein gemeinsames Formular mit einem Eingabefeld;
  Auswahl mit Folgen (z. B. „Krank“) als Pflicht-Auswahl plus eigener Knopf, nicht als mehrere Absendeknöpfe neben einem Feld.
- **Pflichtfelder:** nur das Attribut `required` setzen. `core.js` macht daraus überall dasselbe Zeichen: roter Stern hinter dem Wort des Felds und die Zeile „* Pflichtfeld“ am
  Ende des Formulars, auch in später eingefügten Formularen und wenn ein Feld erst durch eine Auswahl nötig wird. Kein eigener Stern, kein „(Pflicht)“ im Text und kein eigenes
  Stylesheet dafür. Freiwilliges braucht keinen Zusatz; „(freiwillig)“ nur, wo man sonst zögert. Ohne Zeichen: Formulare mit nur einem Feld, die Anmeldung, `form[data-ohne-pflicht]`
  und in Einstellungen (`[data-einst]`, `…/einstellungen`, `/verwaltung/…`) Zahlenfelder, wenn dort alle nötigen Zahlen vorbelegt sind.
  Prüft erst das Skript oder der Server ein Feld, das man ausfüllen muss, gehört trotzdem `required` daran (bzw. `class="pflicht"` an die Beschriftung).
  Eingebettete Kassenansicht (ohne `core.js`): `class="pflicht"` an der Beschriftung und `<p class="pflicht-zeile">* Pflichtfeld</p>` von Hand. Seiten für Patienten
  (Homepage, Briefkasten) kennzeichnen umgekehrt das Freiwillige, weil dort fast alles nötig ist. Test `tests/browser/test_pflicht.py`.
- Listen ab etwa zehn Einträgen bekommen `<input type="search" data-filtert="#liste">`: `core.js` blendet beim Tippen aus, was nicht passt.
- Unterseiten = `nav.unter-reiter`, Zeitraum = `.zeitwahl` (Woche | Monat | Jahr), Blasen (`vg-chip`) nur zum Filtern und Auswählen.

### Menüwege in Texten

- Wege immer so schreiben: „Einrichtung → Verbindungen“, „Einrichtung → Drucker“, „Einstellungen → Zeiterfassung“. `core.js` (`Praxisherz.wege`) macht daraus Links, wenn die Person den Bereich
  öffnen darf, auch in später eingefügten Meldungen. Neuer Einstellungsbereich eines Moduls ⇒ in der Tabelle `MODUL` dort eintragen.
- Ein grauer Knopf braucht zusätzlich eine lesbare Zeile, was fehlt und wo man es einstellt; ein Hinweis nur beim Darüberfahren genügt nicht.

### Drucken vor oder nach einem Vorgang (gewählt am 19.12.2026, ein Drucker-Knopf `.dw`)

- **Ein runder Drucker-Knopf** (`.dw-p`): Klick **druckt sofort** (Rechnung vor dem Bezahlen, Dokument zum Mitlesen). Daneben zwei Zeilen (`.dw-txt`):
  „Jetzt drucken“ / „Gedruckt 14:32“ und darunter, was sonst geschieht („sonst danach von selbst“, „danach kein Ausdruck“, „danach nicht noch einmal“).
- Ohne Klick druckt das Modul **danach von selbst**, wenn das in den **Einstellungen des Moduls vorgewählt** ist; der kleine Textknopf rechts (`.dw-x`,
  „nicht drucken“ / „danach drucken“) ändert das für diesen einen Vorgang.
- **Kasse:** dieselbe Wirkung ohne `.dw`: Knopf „Rechnung drucken“ an der Rechnung und der Haken „Rechnung nach der Zahlung drucken“ bei der Zahlung (nach
  einem Druck gesperrt, „Gedruckt um … Uhr“). Dort liegen „Karte“, „Bar“, „Rechnung drucken“ und „Verschicken“ immer direkt sichtbar, je ein Klick.
- **Vorher gedruckt ⇒ danach nicht von selbst noch einmal. Vor jedem zweiten Druck wird nachgefragt.**
- Die Stile von `.dw` stehen in `modules/signatur/public/assets/style.css`. Druckaufträge nie mit Patientendaten im Titel.

### Vorgangsspalte links (gewählt am 28.11.2026, Bauteil `vg-*` in `core.css`)

Gilt für Arbeitsseiten mit einer Liste von Vorgängen links (Kasse: Rechnungen, Signatur: Unterschriften, Telefon: Anliegen) und für künftige Module.
Die Zeilen dürfen Links sein (`a.vg-zeile`, Auswahl über `?id=`, so im Telefon), wenn die Liste serverseitig je Reiter geladen wird.

- **Ein Maß in allen Modulen:** `grid-template-columns: var(--liste, 340px) minmax(0, 1fr)`; `--liste` ist 340 px, bis 1500 px Fensterbreite 300 px, bis 1150 px 280 px.
- **Reiter einzeilig:** oben nur die Arbeitsreiter (Offen, Fertig …), Abgelegtes darunter als `p.vg-ablage` („Ablage: Bezahlt · Alle“, Links oder Knöpfe,
  gewählter Eintrag `on`). Jeder Eintrag bleibt ein Klick.
- **Aufbau von oben nach unten:** Kopf (Überschrift, „+“, weitere runde Knöpfe, Aktualisieren ganz rechts; 34 px hoch, am Handy 40 px) ·
  Reiter mit Anzahl (zuerst „Offen“, dann „Erledigt“) · Zeile „Ablage: …“ (`p.vg-ablage`) · Suchfeld · Filterchips (Art) ·
  Hinweis „… fehlt heute“ · die Liste. Seiten „Vorgänge“: Tag/Woche/Monat/Jahr/Alle, Pfeile, Datum, „Heute“, Filterchips, Suche beim Tippen.
  Chips sehen in allen Modulen gleich aus: gefüllt und rund (hellgrau-grün), die Auswahl dunkelgrün mit weißer Schrift; keine umrandeten oder eckigen Chips.
- **Zeile:** farbiger Seitenstreifen links für den Zustand (`gruen` = offen/in Ordnung, `gelb` = wartet/zurückgestellt, `blau` = in
  Arbeit, `rot` = Fehler/storniert, `grau` = erledigt), Name fett, darunter klein Dokument bzw. Rechnungsnummer und Zeit, rechts Betrag oder
  Zustand. Die gewählte Zeile ist hellgrün hinterlegt (`aktiv`).
- **Aktionen** unten rechts in der Zeile als runde Symbolknöpfe (`.ib`, in der Kasse `.ib klein`); die eine Hauptaktion grün
  (`.ib.haupt`, z. B. „Ans Pad schicken“). Löschen immer `ib rot` mit `data-loeschen`.
- **Akte in T2med öffnen** aus einer Liste: runder Knopf ganz rechts in der Zeile in `form.akte-zeile` (Auswertung `Ansicht::akte`), nie in einem Menü.
  `core.js` zeigt Haken oder Warnung am Knopf und eine schwebende Meldung; Liste und Bildlauf bleiben. Ohne Verzeichniseintrag gesperrt mit Erklärung.
- Reiter, Suche und Chips filtern im Browser; der gewählte Reiter darf im `sessionStorage` des Tabs stehen.

```html
<aside class="vg-spalte">
  <div class="vg-kopf"><h2>Vorgänge</h2><button class="ib" title="Liste aktualisieren" aria-label="Liste aktualisieren">…</button></div>
  <div class="vg-reiter" role="tablist"><button class="vg-tab on" role="tab">Offen<span class="n">2</span></button>…</div>
  <input type="search" placeholder="Name suchen">
  <div class="vg-chips"><button class="vg-chip on">Alle</button>…</div>
  <div class="vg-liste">
    <div class="vg-zeile gelb aktiv">
      <div class="vg-zeile-kopf"><span><strong>Mustermann, Max</strong><small>IGeL-Vertrag · 17:33</small></span><span class="vg-wert">75,88 €</span></div>
      <div class="vg-fuss"><span class="vg-marken">…</span><span class="vg-aktionen">…</span></div>
    </div>
  </div>
</aside>
```

### Seitenleiste, Suche und offene Punkte (Basis 0.22.0-beta.71)

- **Gruppen:** „Praxis“ = was täglich gebraucht wird; „Einrichtung“ = selten Gebrauchtes mit Zwischenüberschriften (Praxis und Geräte,
  Anbindungen, System). Neue Seiten der Basis kommen in `View::MENU` an die passende Stelle.
- **Zwei Ansichten:** Alltag (Anwendungen und Praxis) und Einrichtung; umgeschaltet wird mit einem Klick an derselben Stelle. Beides muss bei 940 px Höhe
  ohne Rollen passen, breit und schmal (nur Symbole, Pfeil im Fuß der Leiste). Jeder Eintrag braucht deshalb ein eigenes, unterscheidbares Symbol.
- **Suche:** Jede neue Seite, jeder Reiter und jede wichtige Einstellung bekommt einen Eintrag in `View::SUCHE_BASIS` bzw.
  `View::SUCHE_MODULE` (Titel, Ziel, Ort, Suchwörter). Module mit eigener Suche nennen dort ihr Ziel mit `%s` für den Suchtext
  (`?suche=…`); das Modul füllt damit sein Suchfeld vor. Alltagswörter, die zur ersten Seite eines Moduls führen sollen („kassieren“), stehen mit dem
  nötigen Recht in `View::SUCHE_START`. Ganze Wörter im Titel stehen vorn, Anleitungen nie vor der Seite selbst; den Modulnamen setzt die Basis vor den Titel.
  Neue Alltagsaufgabe ⇒ Zeile in `ALLTAG` in `tests/core/test_suche_js.py`.
- **Offene Einrichtungspunkte:** Die Seitenleiste zeigt die Anzahl; die Seite selbst sagt im Kasten „Auf dieser Seite noch offen“,
  was fehlt. Ein Punkt braucht deshalb einen `link` genau auf die Stelle (Reiter `?bereich=…`, Anker `#id`) und einen `hint`, der in
  einem Satz sagt, was zu tun ist. Handpunkte lassen sich im Kasten bestätigen.

### Inhalt

- Inhalte in Karten (`section.card` mit `<h2>`), Einstellungen als Ausklappzeilen (`details.fold`), Rotes (Handlungsbedarf) zuerst.
- Zustände als `tag ok|warn|err`. Meldungen nach einer Aktion: `Web::flash` bzw. `<p class="notice" role="status">` /
  `<p class="error" role="alert">` direkt unter dem Seitenkopf.
- Keine Inline-Styles (die CSP der Module verbietet sie); Stufen und Farben als CSS-Klassen.
- Nach Änderungen an der Stildatei die Versionsangabe der Datei erneuern (`?v=` aus der Prüfsumme, wie in `Ansicht::kopf`).

### Quelle der Daten (Wunsch des Nutzers 26.12.2026)

- Jede Einstellungskarte, die Daten aus T2med holt oder dorthin schreibt, nennt gleich unter der Überschrift ihre Quelle. Es gibt genau fünf (`Symbole::QUELLEN`):
  „aus der T2med-Sicherung“ (`sicherung`), „per FHIR“ (`fhir`), „per GDT“ (`gdt`), „aus einer Datei“ (`datei`: CSV, Statistik, PDF, Druck), „von Hand“ (`hand`).
- Zeile mit „?“: Basis `V::quellen('sicherung')`, `V::quellen(['fhir', 'gdt'], 'Wege')`; Module `\PraxisherzModul::quellen(…)` (core_api 22). Nur die Marke: `quelle('fhir')`. Den Hilfetext gibt es nur einmal (`Symbole::QUELLEN_HILFE`).
- Schreibt ein Modul in die Akte, steht dort `$k->akteQuellen()`: Es nennt nur die Wege, die für dieses Modul wirklich eingeschaltet sind. `$k->ohneAufrufZeile()` bringt die Zeile schon mit.
- Nie zwei Quellen unter einer Überschrift vermischen, ohne beide zu nennen. In der Kasse-Einstellung (ohne PHP je Karte) kommt die Zeile fertig aus `SettingsPage::view()['quellen']`.
- Die Übersicht „Was kommt woher?“ steht oben auf Einrichtung → T2med (`Web::t2medWoher`). Neue Lieferung oder neuer Weg ⇒ dort eine Zeile.

### Hinweise auf fehlende Einstellungen (Wunsch des Nutzers 21.12.2026)

- Ein Hinweis nennt in Alltagssprache, was fehlt, und danach in Klammern den Weg zum Feld, **genau so geschrieben wie in `core/php/Ziele.php`**
  (`Ziele::ALLE`), z. B. „SMS ist noch nicht eingerichtet (Einrichtung → Verbindungen → SMS).“ core.js macht daraus auf jeder Seite einen Link; wer
  das Recht nicht hat, liest „Bitte den Admin fragen“. In eingebetteten Seiten ohne core.js: `parent.Praxisherz.verlinken(element)`.
- Eigener Link mit Text: `PraxisherzModul::ziel('sms')`, in der Basis `V::ziel('sms')`. Neues Ziel ⇒ in `Ziele::ALLE` eintragen und den Anker
  (`id`) auf der Seite setzen; `tests/php/ziele.php` prüft, dass es ihn gibt.
- Anmeldung und Bestätigung führen mit Reiter, Abfrage und Anker zurück an die Stelle.

### Hilfeseiten (`core/hilfe/*.md`)

- Eine Datei je Thema ist die einzige Quelle: Das Programm zeigt sie unter `/hilfe/<name>` (Übersicht und Suche `/hilfe`), `python3 scripts/hilfe-seite.py <Ordner>` macht
  daraus WordPress-Blöcke für die Internetseite und eine reine Textfassung für KI-Agenten. Immer nur die aktuelle Fassung, keine Versionen, kein Archiv.
- Kopf (Titel, Kurztext, Gruppe, Reihe, Suchwörter, zugehörige Programmseite, Symbol, Stand) und erlaubte Auszeichnung stehen am Anfang von `core/php/Hilfe.php`. HTML gibt es nicht.
  Neue Datei ⇒ sie erscheint von selbst in Übersicht, Suche und Seitenleiste; `php tests/php/hilfe.php` prüft Kopf, Sprungziele, Bilder, Menüwege und Knopfnamen.
- Eine Seite je Modul oder Thema, darin je Aufgabe ein Abschnitt (`## Tun {#kennung}`, 3 bis 5 Schritte). Die Übersicht zeigt jede Aufgabe einzeln; bei langen Anleitungen
  am Stück `aufgaben: nein` in den Kopf.
- „?“ neben dem Titel jeder Seite (Basis und Module, von selbst über `View::page`) öffnet in einem neuen Tab die passende Hilfe: `programm:` und `seiten:` im Kopf der Hilfedatei,
  der genaueste Eintrag gilt (`Hilfe::zurSeite`), sonst die Übersicht. Neue Programmseite ⇒ dort eintragen, wenn es eine Anleitung dazu gibt.
- Schreiben für Menschen ohne Technikwissen: ein Schritt = eine Handlung, genauer Knopfname in `[[…]]`, darunter `> Danach:`. Fachwörter beim ersten Mal in einem Halbsatz erklären.
  Menüwege fett und genau wie in `Ziele::ALLE` („**Einrichtung → Server**“); core.js macht daraus Links für alle, die dort ein Recht haben.
- Bilder: `core/public/assets/hilfe/`, erzeugt mit `python3 scripts/hilfe-bilder.py` aus der Testumgebung (Module: `MODULE` dort, aus der Modul-Vorschau), wichtige Stelle umrandet, höchstens 120 KB. Von fremden Programmen keine nachgemachten Bilder.
  Ändert sich eine gezeigte Seite, Text und Bild mitziehen.

### Prüfen vor dem Push

- Bildschirmfoto mit `scripts/modul-vorschau` (Port 8098) und neben ein anderes Modul legen: gleiche Breite, gleicher Kopf.
- Tests prüfen die Knopfleiste (Symbol vorhanden, aktuelle Seite `aria-current`, fehlende Rechte = kein Knopf).

## Arbeitsseiten mit Patient (schmale Patientenleiste, Wunsch vom 25.12.2026)

Gilt für Module, die mit einem Patienten arbeiten (Kasse, Signatur und künftige):

- **Oben der Patient als eine schmale Leiste über die ganze Breite, darunter links die Vorgänge und rechts die Arbeitsfläche.** Die Leiste (`.patient-karte`) steht direkt
  unter dem Seitenkopf, **vor** Liste und Arbeitsfläche, in jedem Modul an derselben Stelle und gleich breit. Ohne Patienten steht dort die leere Karte (Patientenwahl).
  Dafür gibt es genau eine Regel der Basis: `<div class="pk-platz">…Karte…</div>` gleich hinter `.seitenkopf` (Meldungen der Seite dürfen dazwischen stehen). Module geben der Karte
  weder Breite noch Höhe noch Abstand noch einen Platz in ihrem Raster; sie ist überall gleich schmal, auch leer.
  Baut erst das Skript die Karte in ein leeres Element, bekommt dieses die Klasse `pk-gleich`: Dann ist ihr Platz beim Laden schon frei, und die Seite rutscht nicht.
  Wo eine Seite selbst niemanden wählt (Kalender, „Woche“), steht der Kopf nur, wenn schon jemand gewählt ist, nie leer. Der wichtigste Knopf der Seite bleibt
  ohne Rollen im Bild (Kalender: `.kal-fuss`); Hinweise zum Patienten stehen darüber, nie darunter verborgen.
  Die Lage in allen Modulen prüft `tests/browser/test_patientenkopf_lage.py`; **eine neue Seite mit Patient dort eintragen.**
- **Patientenleiste** (Bauteil der Basis, Klassen in `core.css`):
  - **Links das Zeichen der Quelle**, in allen Modulen gleich, das Wort steht im Hinweis:
    - **T2med** (per FHIR aus der Akte aufgerufen): rotes Herz (`'t2med' => true`).
    - **Verzeichnis** (in der Suche gewählt): blaues Buch (`'quelle' => 'telefonbuch'`, `.pk-marke.neutral.buch`).
    - **Von Hand** oder anderer Stand: graue Person (`'quelle' => 'hand'` bzw. `etikett`). Muss der Stand zu lesen sein („Von der KI“), gehört er vor die Angaben (`info`).
    - Mit Patientennummer öffnet ein Klick auf Zeichen oder Namen die Akte. Ein eigener Knopf „Akte öffnen“ daneben entfällt.
    - Ohne Patienten zeigt das Feld eine Lupe, daneben das Suchfeld im Verzeichnis, der Satz „Oder in T2med beim Patienten
      aufrufen.“ und rechts „Von Hand“ (`Praxisherz.patientWahl`).
    - Zurück an T2med geht ein Patient aus dem Verzeichnis über den automatischen Abgleich (`PraxisherzFhir::kontextOhneAkte` mit
      Patientennummer und Geburtsdatum), nur, wenn die Basis dem Modul einen Zugang ohne Aufruf gibt.
  - Daneben der Name, dahinter klein die Versicherung („Privat“, „HZV“, „Gesetzlich“; ein Klick ändert sie), darunter Geburtsdatum, Alter (ergänzt core.js) und Patientennummer.
  - **Die Farbe der ganzen Leiste sagt die Versicherung:** Privat blau, HZV orange, Gesetzlich grün, alles Pastell (`.v-privat|.v-hzv|.v-gesetzlich`, setzt core.js). Einen eigenen Knopf dafür gibt es
    nicht. Nur solange sie unbekannt ist, bleibt die Leiste weiß, und vor dem Namen steht ein gelbes „?“ zum Anklicken. Icons, Marken und Knöpfe haben deshalb immer einen eigenen weißen oder
    farbigen Grund; der Stand (grün, gelb, rot) muss auf allen drei Tönen zu lesen sein.
  - Rechts die Knöpfe:
    - **„Zum Patienten“** holt ihn zurück, wenn gerade etwas anderes offen ist.
    - **„Zur Kasse“** bzw. ein anderes Modul führt in das Modul, aus dem der Patient kam.
    - **„Anderer Patient“** ist eine Lupe (Telefon, Dokumente). Ein Stift heißt in der Leiste immer „Patientendaten ändern“.
    - **Entfernen** steht immer ganz rechts, rote Mülltonne ohne Wort (`pk-knopf pk-weg pk-symbol`), und nimmt ihn heraus.
  - Ein Klick auf Name oder T2med-Etikett öffnet die Akte in T2med (`POST /arbeitsplatz/akte` mit der Patientennummer, GDT über den
    Praxisherz-Agent), wenn die Patientennummer bekannt ist.
  - Hat ein Modul zwei Arbeitsflächen für den Patienten (Kasse: offene T2med-Rechnung und IGeL-Liste), stehen kompakte Umschalter in der
    obersten Zeile der Karte vor „Entfernen“ (`.pk-tabs`: „T2m-Rechnung“, „IGeL“; ist es zu eng, nur das Symbol mit Hinweis). Die Mitte wechselt, das Bezahl- bzw. Abschlussfeld bleibt rechts an derselben Stelle.
  - Der Name hat Vorrang: Er wird nicht gekürzt; ist zu wenig Platz, rücken die Icons in eine zweite Zeile.
  - Ohne Patient darf die Karte das Eingabefeld für den Namen tragen.
  - **Der Patient steht nur in dieser Karte, nie ein zweites Mal als Formular** (Durchsicht vom 19.12.2026). Braucht ein Modul weitere
    Angaben zum Patienten (Fragebogen: Handynummer, E-Mail, fehlendes Geburtsdatum oder Geschlecht), hängen sie als schmaler Streifen unten
    an der Karte (`.pk-anhang` hinter der Karte im selben `pk-platz`) und erscheinen erst, wenn ein Patient gewählt ist. Ohne Patienten meldet die Aktion „Bitte oben einen Patienten wählen.“
  - **Raster:** oben die Karte über die ganze Breite, darunter links die Spalte mit der Liste des Moduls (`--liste`, 340 bzw. 300 px) und rechts die Arbeitsfläche – auch
    dort, wo links keine Vorgänge stehen (Scores: links die Liste der Scores).
  - **„Neu“ in der linken Spalte** ist ein rundes grünes „+“ (`.ib.haupt`, mit `title` und `aria-label`) im Spaltenkopf, in
    `span.vg-kopf-knoepfe` vor dem Drehpfeil. Keine breiten Knöpfe und keine gestrichelten Zeilen über der Liste.
  - **Knöpfe an einem Vorgang:** die Hauptschritte mit Symbol und Text in einer Zeile unter dem Kopf des Vorgangs; Nebenaktionen
    (Übernehmen, Dringend, Löschen) als runde Symbolknöpfe oben rechts neben dem Namen (Telefon-Anliegen, Entwurf B vom 19.12.2026).
  - **Ohne Patienten aus T2med: Patientenwahl der Basis** (Entwurf A, gewählt am 11.12.2026; Basis ab 0.22.0-beta.264), in allen Modulen gleich:
    `Praxisherz.patientWahl(ziel, {modul, csrf, ablage, waehlen(p, beimLaden), geschlecht(p), entfernen()})`. `p.geschlecht` = male|female|other|''
    aus dem Verzeichnis; `geschlecht(p)` (freiwillig) kommt, wenn es erst nachgesehen werden musste – dann nur ein leeres Feld füllen. Für schmale Plätze (freiwillig):
    `platzhalter` = kurzer Text im Suchfeld, der lange steht dann im `title`; `auslassen(p)` = true: diesen Patienten des Tabs nicht von selbst zeigen (Kalender nach dem Vergeben). Die leere Karte ist selbst das Suchfeld
    (Name, Geburtsdatum TT.MM.JJJJ oder Patientennummer), die Treffer aus dem Patientenverzeichnis der Basis (Praxis → Verzeichnis) klappen darunter auf
    (Pfeiltasten, Enter), daneben „Von Hand“ (Nachname, Vorname, Geburtsdatum, Patientennummer freiwillig). Nach der Wahl steht die Karte
    mit Etikett „Verzeichnis“ bzw. „Von Hand“ da; mit Patientennummer öffnet ein Klick die Akte. `ablage` = Satz unter der Karte, wenn das
    Modul mit Nummer und Geburtsdatum auch ohne Aufruf aus der Akte ablegen kann (Zugang ohne Aufruf unter Einrichtung → T2med → Zugang je Modul). Der gewählte Patient gilt für
    alle Module des Tabs (`Praxisherz.patient.waehlen`), bekommt aber nie einen T2med-Zugang. `waehlen(p, true)` = beim Laden schon gewählt
    (nicht von selbst weiterspringen). Genutzt in Signatur, Sono, Fragebogen (Schicken und Scores), Kasse (freie Eingabe) und Telefon (SMS).
- **Patient wählen – gemeinsame Regeln** (Basis ab 0.22.0-beta.314; Wunsch des Nutzers 14.12.2026: überall gleich, zuerst in Dokumente und
  Telefon-Anliegen). Gilt überall, wo ein Patient zu einem Dokument, Anliegen oder Vorgang gesucht wird:
  1. **Automatisch** gilt ein Patient aus dem Verzeichnis nur, wenn genau ein Treffer zwei Merkmale erfüllt (Telefonnummer, Name,
     Geburtsdatum); sonst wählt ein Mensch.
  2. **Ein Suchfeld** über das Patientenverzeichnis der Basis, immer das Bauteil der Basis `Praxisherz.telefonbuchSuche(feld, {waehlen(t),
     ohne(satz), nichts, leer, nach, liste})` (core.js; Anfrage `GET /patienten/wahl?q=` an die Basis, Recht der Basis „Patienten“). Gesucht wird nach
     Namensteilen, Geburtsdatum (TT.MM.JJJJ) und Patientennummer, vorbelegt mit dem bekannten Namen.
  3. **Treffer** zeigen Name, Geburtsdatum und Patientennummer, **nie Telefonnummern**. Wählen mit Klick oder Pfeiltasten und Enter; die
     Wahl wird sofort gespeichert (kein zweiter Knopf). Vorhandene Kandidaten stehen als Zeilen mit „Diesen wählen“ darüber.
  4. **Gespeichert** wird die Patientennummer am Dokument bzw. Anliegen, mit wer und wann; Anliegen des Telefons haben einen Klartext-Stand,
     dort steht die Nummer nur verschlüsselt. Danach steht der Patient als Patientenkarte „Verzeichnis“ da; die Mülltonne rechts hebt die
     Wahl auf, „Anderen Patienten wählen“ ändert sie.
  5. **Die Patientennummer entscheidet** den Abgleich mit T2med: ohne Aufruf aus der Akte sucht das Modul mit Name und Geburtsdatum und nimmt nur
     den einen Treffer mit derselben Nummer; ist in T2med eine Akte geöffnet, muss deren Nummer gleich sein. Ohne gewählten Patienten gelten
     Name und Geburtsdatum.
  6. **Nichts gefunden:** Module mit eigenen Patientenangaben bieten „Von Hand eintragen“ an (Nachname, Vorname, Geburtsdatum, Nummer
     freiwillig; ohne Nummer kein Abgleich ohne Auftrag). Das Telefon verweist auf die Akte in T2med. Ohne Modul Telefon gibt es nur „Von Hand“.
  Genutzt in Dokumente (Patient je Dokument), Telefon (Patient je Anliegen) und in `Praxisherz.patientWahl` (Patient des Tabs).
- **Der Patient bleibt erhalten,** bis er entfernt wird: beim Öffnen anderer Vorgänge, beim Wechsel auf andere Seiten des Moduls
  und beim Wechsel zwischen Modulen im selben Browser-Tab.
  - Gespeichert wird im `sessionStorage` des Tabs, nie auf dem Server und nie in `localStorage`. Mit dem Schließen des Tabs ist er weg.
  - Kasse: Schlüssel `ks-patient` (Besuch, Name, Geburtsdatum). Signatur: `sg-patient` (Übergabedaten).
  - Kasse, Signatur, Sono, Fragebogen und Telefon teilen sich den Patienten des Tabs über `Praxisherz.patient` (`ph-patient`, Beschreibung in
    `docs/MODUL-SCHNITTSTELLE.md`): Öffnen eines anderen dieser Module übernimmt ihn samt T2med-Zugang, „Entfernen“ nimmt ihn überall heraus,
    ein neuer Aufruf aus T2med ersetzt ihn überall.
  - Läuft der T2med-Zugang ab (4 Stunden), bleibt der Patient mit Namen, Geburtsdatum und Nummer gewählt, aber ohne Zugang („Bitte neu aus T2med
    öffnen“). Nach höchstens 12 Stunden, beim Abmelden und beim Benutzerwechsel ist er weg.
  - **Wer einen Patienten öffnet, wählt ihn** (Wunsch des Nutzers 21.12.2026): Zeigt eine Seite genau einen Patienten (Verzeichnis, Untersuchung in Sono,
    ausgefüllter Fragebogen), trägt ein Element `data-ph-oeffnet='{"vorname":…,"nachname":…,"geburtsdatum":"JJJJ-MM-TT","nummer":…,"quelle":"telefonbuch"}'`;
    core.js wählt ihn für den Tab (`Praxisherz.patient.oeffnen`). Ist es derselbe wie bisher, bleibt sein T2med-Zugang erhalten. Bewusst nicht so: eine
    Rechnung im Eingang der Kasse. `data-ph-weg` an einem Knopf entfernt den Patienten des Tabs. Im Telefon gilt es nur für das **angeklickte** Anliegen mit
    selbst gewähltem oder sicher zugeordnetem Patienten, nie für das beim Öffnen vorgewählte; `data-ph-klick` am selben Element heißt: nicht bei „Neu laden“ oder „Zurück“.
- **Leere und gefüllte Karte sind gleich hoch** (94 px ab 641 px Breite, `core.css`) und stehen oben rechts über der Arbeitsfläche; die Mülltonne ist
  immer der letzte Knopf. Eigene Maße je Modul nicht einführen. Ausnahmen: Sono (linke Spalte 330 px), Kasse (Umschalter vor den Knöpfen),
  Fragebogen (Kontaktstreifen unter der Karte), SMS im Telefon (volle Breite).
- **Wechsel zwischen Modulen im selben Tab** (nicht in neuen Tabs), damit der Patient erhalten bleibt und der Rückweg stimmt:
  - Kasse → Signatur: „Zur Unterschrift“ öffnet Signatur im selben Tab mit `#uebergabe=…`. Darin stehen der Rückweg `zurueck`
    (Pfad der Kasse) und `t2med`.
  - Signatur → Kasse: Nach der Unterschrift eines Vorgangs aus der Kasse springt Signatur von selbst zurück zur Kasse, damit gleich
    bezahlt werden kann. Der Patient steht dort noch oben.
- **Seitenbreite:** Alle Seiten eines Moduls sind gleich breit, `main.modul { max-width: 1400px; }`, auch Einstellungen und Listen.
  Ist die Seitenleiste eingeklappt, macht `core.css` den Arbeitsbereich überall um den frei gewordenen Platz breiter; im Modul ist dafür nichts zu tun.
  Einzige Ausnahme: Seiten, auf denen ein Dokument gelesen wird (Posteingang in Dokumente, `main.dk-weit`, bis 1900 px), damit die Seite groß bleibt.
- **Symbole statt Emojis:** einfache Liniensymbole (24er-Raster, Strich 2, `stroke="currentColor"`), z. B. für Zahlungsarten Karte,
  Geldschein, Bank, Brief.

### Markup der Patientenleiste

**Seit Basis 0.22.0-beta.255 (core_api 5) nicht mehr selbst bauen**, sondern das Bauteil der Basis nehmen:
`PraxisherzModul::patientKarte(['name' => …, 'info' => 'geb. … · Nr. …', 't2med' => true, 'nummer' => …, 'modul' => '<id>', 'csrf' => $k->csrf()], $knoepfe)`
mit `PraxisherzModul::patientWeg('Patient entfernen')` (Mülltonne; `$typ = 'submit'` in einem Formular), im Browser `Praxisherz.patientKarte({…, knoepfe: […]})`
und `Praxisherz.patientWeg()`. Mit Patientennummer, Modul und CSRF öffnet core.js die Akte bei Klick auf Herz oder Name. Die Leiste steht in `pk-platz`
direkt unter dem Seitenkopf, nie klein in einer Seitenkarte. Text eines Knopfs in ein `<span>` setzen: Auf schmalen Leisten bleibt dann nur das Symbol, der Text wird zum Hinweis.
**Anrufen, SMS, Einwilligungen und „Offen für diesen Patienten“ ergänzt die Basis in jeder Karte** (`docs/MODUL-SCHNITTSTELLE.md`, „Patientenkarte“): keine eigenen Knöpfe
dafür in den Modulen; hat eine Seite sie schon (Anliegen im Telefon), mit `ohne` abwählen.

Aufbau (core.js, überall gleich):

1. **Die Leiste** (am PC höchstens 64 px hoch): Quelle | Name, Versicherung, Angaben | Icons | Knöpfe des Moduls | Entfernen.
2. **Icons** (`.pk-raster` > drei `.pk-gruppe`, darin `button|a.pk-k[data-pk-kachel]`): nur Symbole, jedes mit `title` und demselben `aria-label`, der sagt, was es tut und wie es steht.
   Feste Reihenfolge (`GRUPPEN` in core.js): **Kontakt** Anrufen, SMS schreiben | **Akte** Patientendaten ändern, Übersicht, Erinnern, Merkblatt, Auf die Liste, Hausbesuch, Daten prüfen |
   **Wünsche und Einwilligungen** E-Mail, SMS, Erinnerungen, PVS, Datenschutz, Rechnung (✓ grün, ? gelb, ✕ rot, nie Farbe allein). Fehlt Recht oder Modul, entfällt das Icon; fehlt nur
   die Nummer, bleibt es gestrichelt und führt zum Eintragen. Eine Nummer: ein Klick wählt; mehrere: die Auswahl klappt auf. „Daten prüfen“ startet mit einem Klick am Gerät dieses PCs;
   „Anderes Gerät“ ist der kleine Pfeil daneben. **Die Glocke gehört dem Recall, die Einwilligung in Terminerinnerungen ist der Kalender.**
3. **Stift „Patientendaten ändern (Verzeichnis)“** (`.pk-stift`): in jedem Modul das erste Icon der Gruppe „Akte“, ein Klick, auch am Handy ohne Wischen; nur mit dem Recht „Patienten“. Er führt zum
   Eintrag gleich bei den änderbaren Feldern (`/verwaltung/patienten?id=<Kennung>#vz-haupt`; nie Name oder Patientennummer in der Adresse). Dort steht oben „Zurück zu <Modul>“
   (`a[data-ph-rueck]`), und der Patient des Tabs bekommt die neuen Angaben von selbst. Steht jemand noch nicht im Verzeichnis, trägt derselbe Stift ein „+“ und nimmt ihn mit den Angaben der Leiste auf.
   Auf dem Eintrag selbst entfällt er. **Ein Modul baut keinen eigenen Stift.** Je Modul prüft das `tests/browser/test_patientenkarte.py` (`test_stift_…`).
4. **Ein Aufklappfeld** unter der Leiste (`.pk-feld`), immer nur eines offen; Esc oder ein zweiter Klick schließt. Eine Abfrage öffnet das **Frageband** (`.pk-frage`): kurze Frage, Stand
   mit seit wann und woher, Antworten als gleich große Knöpfe, rechts „Allem zugestimmt“. Nach einer Antwort springt es zur nächsten offenen Abfrage. Hat jemand
   inzwischen etwas anderes geöffnet (z. B. eine SMS), bleibt es offen, der Cursor bleibt dort, und die Meldung mit „Rückgängig“ steht unten in der Leiste.
5. **Offenes** (`ul.pk-reihe`): nur, wenn es etwas gibt, und immer genau eine Zeile von etwa 35 px. Reihenfolge: was gerade läuft oder eben passiert ist, Dringendes (rot), Fälliges und Fragen (gelb), dann
   Notiz, Vorgänge, Hausbesuch, Auskunft, Heim. Was nicht hineinpasst, steht hinter „+2“ in der Farbe des Dringendsten dahinter; ein Klick zeigt alles. Neues dort nur über `inZeile(karte, teil, [[li, Stufe]])`,
   nie als eigene Zeile.

core.js setzt nach der Breite der Leiste, nicht des Fensters, `.eng` (unter 1200 px, engere Abstände), `.schmal` (unter 880 px oder wenn kein Platz für den Namen bliebe: Icons in einer zweiten Zeile) und
`.handy` (unter 600 px).

**Am Handy** ist die Leiste zwei knappe Zeilen hoch (98 px), damit die Arbeit ohne Rollen beginnt. Versteckt wird nichts:

- Erste Zeile: Name in 18 px (über 30 Zeichen 16 px, nie gekürzt), darunter die Angaben; rechts die Knöpfe des Moduls und „Entfernen“. Ein Knopf mit wichtigem Wort (`pk-wort`, „Patient stimmt“) bekommt eine eigene Zeile.
- Zweite Zeile: die Icons, 38 px groß mit unsichtbarem Rand (44 px zum Tippen). Passen nicht alle, lassen sie sich wischen; rechts liegt dann ein Pfeil, mit Punkt, wenn dahinter noch etwas zu fragen ist.
  Tastatur und Vorleseprogramm erreichen jedes Icon ohne ihn.
- Die Notiz in der Zeile mit dem Offenen klappt beim Antippen ganz auf, mit Name, Datum und dem Weg zur Übersicht.
- **Nichts rutscht nach:** Icons und die Zeile mit dem Offenen haben ihren Platz schon, bevor die Module geantwortet haben (`freihalten`; der Browser merkt sich je Modul die Zahl der Icons und ob es zuletzt etwas Offenes gab).
  Noch bevor ein Skript läuft, hält core.css ihn frei (`--pk-platz`; `vorab.js` im Kopf der Seite setzt dafür `ph-hat` und `ph-zeile`). Ein Platz, den erst das Skript des Moduls füllt, trägt `pk-gleich`.
  Wer etwas in die Leiste einbaut, das später kommt, hält ihm den Platz genauso frei. Die Höhen prüft `tests/browser/test_patientenkopf_lage.py`.

Nur die Kasse (Umschalter, Rechnung aus dem Eingang)
und Signatur (Namensfeld in der Karte) bauen sie noch selbst, mit denselben Klassen.

```html
<header class="seitenkopf">…</header>
<div class="pk-platz"><section class="patient-karte" aria-label="Patient">
  <div class="pk-marke">            <!-- neutral: class="pk-marke neutral" -->
    <svg class="pk-herz" …>…</svg> <svg class="pk-person" …>…</svg><span>T2med</span>
  </div>
  <div class="pk-text"><strong>Max Mustermann</strong><span>geb. 01.02.1970</span></div>
  <div class="pk-knoepfe">
    <button class="primary pk-knopf">Zum Patienten</button>
    <button class="pk-knopf pk-weg pk-symbol" title="Patient entfernen" aria-label="Patient entfernen"><svg …>…</svg></button>
  </div>
</section></div>
```

Ohne `rahmen()` der Basis (z. B. eingebettete Ansichten in einem `iframe`) steht die Karte auf der umgebenden Seite, nicht doppelt
im eingebetteten Teil.

### Schriftgrößen (seit Basis 0.22.0-beta.120)

Kartenüberschrift `h2` 18 px, Abschnitt `h3` 15 px, Nebentext (`small`) 13 px, 12 px nur für Marken, Zähler und Kleinstangaben.

Am Bildschirm nur diese Stufen: 12 (Kleingedrucktes, Marken), 13 (Hinweise), 14 (Fließtext in Listen), 15/16 (Text, Felder), 18/20 (Überschriften in Karten), 24/28/32 (Seitentitel, große Zahlen).
Nichts unter 12 px. Der Test `tests/core/test_schrift.py` prüft alle Stildateien außer Druck und Etikett.

### Farben (seit Basis 0.22.0-beta.127)

- Es gibt 46 feste Farben. Sie stehen oben in `core/public/assets/core.css` als Variablen: `--weiss`, `--grau-1` … `--grau-12`, `--gruen-1` … `--gruen-10`, `--rot-1` … `--rot-11`, `--gelb-1` … `--gelb-6`,
  `--blau-1` … `--blau-6` (kleine Zahl = hell). Die Namen `--teal`, `--line`, `--soft`, `--muted`, `--error`, `--ok` verweisen darauf.
- Die Basis schreibt Farben nur als `var(--stufe)`. Module schreiben den Hex-Wert der Stufe aus (ein Modul muss auch mit einer älteren Basis und in Seiten ohne `core.css` richtig aussehen).
- Eine neue Farbe gibt es nur, wenn keine Stufe passt; dann zuerst die Liste in `core.css` ergänzen. Der Test `tests/core/test_schrift.py` (`test_farbstufen`) lehnt alles andere ab. Druck- und Etikettenstile sind ausgenommen.

## Warten auf den Server

Läuft im Hintergrund etwas, lädt die Seite nicht im Takt neu. In der Basis: Kasten `V::laeuft(Sekunden, Titel, Text)`, veränderliche Teile mit `data-leise-teil="<name>"`; `core.js` tauscht nur Geändertes aus und lädt am Ende einmal. Nie Symbol und Wartekreis übereinander.
