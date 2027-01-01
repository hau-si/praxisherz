# Regelpakete für die Auswertung

Stand: 01.01.2027. Diese Anleitung ist für Praxen und Verbände, die Abrechnungsregeln für ihr Bundesland, ihren HZV-Vertrag oder ihre Fachrichtung beisteuern oder die Rechnung selbst nachbauen wollen. Programmieren muss man dafür nicht: Ein Paket ist eine Textdatei im Format JSON.

**Stand der Technik:** Alles hier beschreibt, wie Praxisherz rechnet. Nur Einreichen und Herunterladen gibt es noch nicht (Abschnitt 10). Mitgeliefert sind die Bundesregeln für Hausärzte und die KVen aller Länder außer Bayern (`modules/auswertung/pakete`). Die KV Bayern und alle HZV-Verträge sind Zusatzinhalte: Sie liegen nicht im Repository und kommen über Einrichtung → Verbindungen → Freischaltung, „Zusatzinhalte laden“. Ein Test lädt jedes JSON-Beispiel dieser Anleitung durch die echte Prüfung.

Alle Beispiele sind erfunden, auch Ziffern, Beträge und Diagnosen. Bitte nicht zum Abrechnen verwenden.

## 1. Aufbau in Schichten

| Schicht | Datei | Inhalt |
|---|---|---|
| Bund | `bund/<fach>/<ab-quartal>.json` | EBM, GOÄ, Vorsorge- und Impfregeln, die überall gelten |
| KV | `kv/<LAND>/<fach>/<ab-quartal>.json` | regionale Ziffern, Honorarverteilung, Prüfschwellen |
| HZV | `hzv/<LAND>/<vertrag>/<fach>/<ab-quartal>.json` | genau ein Vertrag mit Regeln, Beträgen und Diagnoselisten |
| Ziffernkranz | `kranz/<LAND>/<vertrag>/<ab-quartal>.json` | welche Ziffern der KV zu diesem HZV-Vertrag gehören; für jedes Fach gleich (Abschnitt 5) |
| Praxis | nur in der Praxis | ausgeschaltete Regeln, eigene Beträge, Qualifikationen |

- Gelesen wird von oben nach unten. Ein KV-Paket darf eine Bundesregel ersetzen, indem es eine Regel mit derselben Kennung mitbringt. Mit `"an": false` schaltet es sie aus. Mit `dazu` hängt es nur einen Satz an die Begründung an.
- Ein HZV-Paket ersetzt nichts, es ergänzt nur Regeln seines Vertrags.
- Ein HZV-Paket kennt keinen anderen Vertrag. Gemeinsames steht in „Bund“ oder „KV“.
- Angeboten werden nur Pakete für das Bundesland und das Fach der Praxis (Auswertung → Einstellungen → Regelpakete). Das Bundesland kommt aus Praxis → Öffnungszeiten, Feiertage. HZV-Verträge lassen sich einzeln wählen.
- **Fehlt ein Paket, wird nichts ersetzt.** Eine Praxis in Hessen ohne hessisches HZV-Paket bekommt die Bundesregeln und keine HZV-Regeln, niemals die bayerischen.

`<LAND>` ist das Kürzel des Bundeslands: BW, BY, BE, BB, HB, HH, HE, MV, NI, NW, RP, SL, SN, ST, SH, TH. Nordrhein-Westfalen hat zwei Kassenärztliche Vereinigungen. Deren Pakete liegen unter `kv/NW-NO` (Nordrhein) und `kv/NW-WL` (Westfalen-Lippe). Gibt es in einem Land mehrere KVen, wählt ein Admin unter Einstellungen → Regelpakete; ohne Wahl gilt keine. HZV-Pakete liegen immer unter dem Land (`hzv/NW/…`).

## 2. Kopf jeder Datei

```json
{
  "format": 2,
  "art": "hzv",
  "land": "HE",
  "fach": ["hausarzt"],
  "vertrag": "BEISPIEL_HZV",
  "name": "Beispielkasse Hessen, Hausarztvertrag",
  "kurz": "Beispielkasse",
  "stand": "01.01.2027",
  "fassung": 1,
  "von": "2027-1",
  "geprueft_bis": "2027-1",
  "geprueft_am": "2026-12-20",
  "modul_ab": "0.1.0-beta.1",
  "braucht": { "bund/hausarzt": 1 },
  "quellen": {
    "anlage": { "name": "Honoraranlage, gültig ab 01.01.2027", "url": "https://example.org/honoraranlage.pdf" }
  },
  "kontakte": ["9000"],
  "chroniker": ["9003"],
  "diagnosegruppen": { "chronisch": ["I10.90", "E11*"] },
  "gruppen": { "palliativ": ["9040", "9041"] },
  "ziffern": {},
  "regeln": [],
  "posten": []
}
```

- `von`: erstes Quartal, für das die Datei gilt. Sie gilt, bis eine neuere beginnt.
- `bis` (nur HZV, freiwillig): letztes Quartal, in dem ein gekündigter oder ausgelaufener Vertrag gilt, zum Beispiel `"bis": "2027-2"`. Danach fallen seine Regeln, Beträge und Fragen weg; nichts springt dafür ein. Frühere Quartale, Bescheide und der Name des Vertrags bleiben. Es zählt die jüngste Datei der Reihe, eine neuere erbt die Angabe. Geht der Vertrag doch weiter, steht dort `"bis": null`.
- `geprueft_bis`: So weit wurden die Quellen angesehen. Danach rechnet das Programm weiter, warnt aber.
- `fassung`: bei jeder Berichtigung um eins erhöhen.
- `braucht`: auf welchen Paketen es aufbaut, je mit der Mindestfassung. Fehlt eines, wird die Datei nicht benutzt.
- `modul_ab`: älteste Version des Moduls Auswertung, die das Paket versteht.
- `kurz` und `stand` gibt es nur beim HZV-Vertrag: kurzer Name für Listen und Gültigkeitsdatum der Honoraranlage. Dort muss eine der Quellen `anlage` heißen.
- `kontakte` und `chroniker` (nur HZV): mit welchen Ziffern der Vertrag Kontakte und Chroniker zählt. Hat die Chronikerpauschale keine Ziffer, bleibt `chroniker` leer; dann fragt Praxisherz nach der Zahl.
- `zuordnung` (nur HZV, freiwillig): Wörter in Großbuchstaben, zum Beispiel `["BEISPIEL"]`. Nur nötig, wenn nicht belegt ist, wie T2med den Vertrag nennt; `vertrag` ist dann ein Platzhalter. Das Paket gilt, wenn ein sonst unbekannter Vertragsname eines dieser Wörter enthält und sonst nur Teile des Platzhalters, `HZV` und das eigene Land (`BEISPIEL_BY_HZV`). Ein Wort hat mindestens zwei Zeichen; eines mit genau zwei (`TK`) muss im Namen für sich stehen (`TK_HZV`). Steht etwas anderes dabei, zum Beispiel ein anderes Land oder eine andere Kasse, bleibt er ein unbekannter Vertrag. Solange die Praxis keine Verträge gewählt hat, zählt es erst, wenn der Vertrag in ihren Zahlen vorkommt. Ist die Kennung bekannt, entfällt der Abschnitt.
- Ein unbekannter Abschnitt ist ein Fehler, damit ein Tippfehler auffällt.
- Quartale schreibt man `JJJJ-Q`, also `2027-1`.
- **Ändern sich Beträge oder Regeln zu einem neuen Quartal: neue Datei anlegen, die alte nicht überschreiben.** Sonst rechnen alte Quartale falsch. Die neue Datei braucht nur die Abschnitte, die sich ändern; alle anderen gelten aus der vorigen Datei weiter.

Weitere Abschnitte, alle freiwillig. Beispiele stehen in den mitgelieferten Paketen:

| Abschnitt | Wofür |
|---|---|
| `leistungsgruppen` | Gruppen für den Vergleich der Quartale, je mit `id`, `name` und Ziffern. Gleiche `id` in mehreren Paketen ergibt eine gemeinsame Zeile |
| `chronikerregel` | Voraussetzung der Chronikerpauschale für die Übersicht bei der Chronikerliste, siehe unten |
| `neu` | Leistungen, die die Praxis noch nie abgerechnet hat; aufgebaut wie Regeln |
| `gestrichen` | nur im Bundespaket: Ziffern, die es ab diesem Quartal im EBM nicht mehr gibt (siehe „Ziffernkranz“) |
| `letzte` | Ziffern, deren letztes Datum auch nach fünf Quartalen noch gebraucht wird; mit allen Paketen zusammen höchstens 40. Führende Nullen zählen in der HZV nicht, `01640` deckt also auch `1640` ab |
| `kein_kontakt` | Ziffern, die allein keinen Arztkontakt belegen. Der Anfang genügt; `?` steht für genau ein Zeichen. Beispiel: `95???` meint alle fünfstelligen Ziffern mit 95, aber nicht die vierstellige 9550 |
| `kontaktart` | Ziffern, die einen Besuch (`besuch`) oder eine Videosprechstunde (`video`) belegen |
| `suche` | Ziffern dieses Vertrags für die Schnellsuche, zum Beispiel unter `vorsorge` |
| `ergaenzt` | hängt eigene Ziffern an eine Zifferngruppe aus „Bund“ oder „KV“ an, zum Beispiel an `aorta`, was ein Vertrag statt der 01747 kennt: Nach einem Wechsel gilt die Untersuchung dann als erledigt |
| `dmp` | nur KV: Fristen für den Export von DMP-Dokumentationen und bis wann bezahlt wird, siehe unten |
| `dmp_programme` | nur Bund und KV: welche Diagnosen zu einem DMP passen und ab welchem Alter, siehe unten |
| `nachweis` | nur HZV: Bezeichnungen im Abrechnungsnachweis der HÄVG, siehe unten |
| `versorgungsregel` | nur Bund: Voraussetzungen der 03100, siehe unten |
| `qualifikationen` | Genehmigungen, Qualifikationen und Merkmale der Praxis, siehe unten |
| `merkmale` | nur HZV: welche davon für diesen Vertrag zählen, siehe unten |
| `bescheid` | nur KV: Überschriften und Bezeichnungen im Honorarbescheid, siehe unten |
| `nicht` | was nicht gerechnet wird, je mit Grund |
| `frueher` | Vergütung vor `von`, nur in der ältesten Datei einer Reihe |

### Chronikerregeln

Bei der Chronikerliste steht zum Aufklappen, was der EBM und jeder benutzte HZV-Vertrag verlangen. Alles kommt aus `chronikerregel`:

```text
"chronikerregel": {
  "kontakte": "Ein Kontakt im Quartal, auch per Telefon oder Video.",
  "diagnose": "Chronisch krank laut § 3 des Vertrags.",
  "besonderheit": "Höchstens viermal im Teilnahmejahr.",
  "quelle": "anlage", "stelle": "S. 2"
}
```

- `quelle` ist eine Kennung aus `quellen`, `stelle` die Seite. Weitere Fundstellen stehen unter `dazu` als Liste aus `quelle` und `stelle`.
- `ausnahmen` ist freiwillig. Im Paket „Bund“ bilden `kontakte` und `ausnahmen` den Satz zur Regel über vier Quartale. Er steht wortgleich im `warum` der Regeln und in der Hilfe; ein Test prüft das.
- Eine KV ergänzt nur `besonderheit`, `quelle` und `stelle`, zum Beispiel wie lange das H an der Ziffer bleibt.

### Nur eine Dauerkrankheit (03100)

`versorgungsregel` steht nur im Paket „Bund“ und ergibt eine eigene Zeile unter den Chronikerregeln:

- `name`, `kontakte`, `diagnose`, `besonderheit`, `quelle`, `stelle` und `dazu` wie bei `chronikerregel`.
- `krankheiten`: die Krankheiten der Liste in Worten. Welche Codes dazugehören, steht in der Diagnosegruppe `versorgung`.
- `punkte`: Alter und Punkte, zum Beispiel `{"18 bis 53 Jahre": 356}`. Den Betrag rechnet Praxisherz mit dem Punktwert der KV aus.
- `hzv`: ein Satz dazu, was in der HZV gilt.

Ob es wirklich nur eine Dauerkrankheit ist, prüfen die Diagnosegruppen `dauer_schilddruese`, `dauer_fett`, `dauer_hochdruck`, `dauer_gicht` und `dauer_andere`. Die letzte nennt häufige andere Dauerkrankheiten, nicht alle. `dauer_unklar` nennt, was oft vorübergeht oder nur ein zweiter Schlüssel für dieselbe Krankheit ist: Es hält die Frage nach der 03100 zurück, gilt neben einer abgerechneten 03100 aber nicht als zweite Krankheit. Dafür zählen `hochdruck_alle` und `schilddruese_alle` verwandte Schlüssel als eine. Was hier steht, holt der Agent mit; höchstens 300 Anfänge gehen, nehmen Sie deshalb nur Nötiges auf. Medikamente und Suchtkrankheiten kommen nie mit. Deshalb bleibt es eine Frage.

### Bezeichnungen in Bescheiden

Die Seite „Bescheide“ liest PDFs der HÄVG und der KV. Sie übernimmt nur, was hier steht; alles andere wird höchstens gezählt, nie gespeichert oder gezeigt. Auf den Papieren stehen Namen von Patienten: Nehmen Sie deshalb nur Bezeichnungen auf, die für jede Praxis gleich lauten.

`nachweis` im Paket eines HZV-Vertrags:

```text
"nachweis": {
  "geprueft": true,
  "erkennung": ["Beispielkasse Musterland", "BK ML"],
  "kassen": ["Beispielkasse", "Musterkasse"],
  "zeilen": [
    {"id": "p2", "texte": ["P2 Kontaktabhängige Grundpauschale"], "posten": "p2"},
    {"id": "besuch", "texte": ["Besuch"], "ziffern": ["1410"]},
    {"id": "p3", "texte": ["Besondere Betreuungspauschale für chronisch Erkrankte"], "ziffern": ["0003"], "zaehlt": "c"}
  ],
  "gruende": [ {"id": "doppelt", "name": "am selben Tag schon abgerechnet", "text": "maximal einmal pro Arzt / Versicherter / Tag abrechenbar"} ]
}
```

- `geprueft`: Die Bezeichnungen sind mit einem echten Nachweis dieses Vertrags verglichen. Sonst sagt die Seite, dass Zeilen fehlen können.
- `erkennung`: Woran der Vertrag erkannt wird, in der Zeile „Hausarztzentrierte Versorgung …“ oder in den Buchungen. Der längste Treffer gilt.
- `kassen` (freiwillig): Namen der Kassen, wenn der Nachweis je Kasse eine eigene Obergrenze nennt.
- `zeilen`: je Leistung eine `id`, alle Schreibweisen und höchstens eins von beiden: `posten` (Pauschale dieses Pakets) oder `ziffern` (Ziffern in der Statistik). Ohne Beleg beides weglassen; dann steht die Zeile ohne Vergleich da. Gleiche `id` in zwei Verträgen heißt gleiche Leistung.
- `zaehlt` (freiwillig): welche Zahl die Versicherten dieser Zeile sind: `k` Patienten mit Kontakt, `k1`, `k2`, `k3` je Altersstufe in der Reihenfolge des Pakets, `c` Chroniker. Bei den Posten `p2` (`k`) und `p3` (`c`) ist das schon so.
- `gruende`: Teil der Begründung unter einer beanstandeten Leistung und ein kurzer Name dafür. Diese Kennungen haben eine feste Bedeutung für die Aufgaben unter „Nachmelden“: `definition` (Diagnose nicht anerkannt), `zu_wenig` (zu wenige Kontakte), `doppelt`, `nicht_dabei` und `ausgeschrieben` (Einschreibung prüfen), `pruefung` (keine Aufgabe). Jede andere Kennung zeigt ihren `name`.
- Eine Aufgabe entsteht für jede bekannte Leistung mit `posten`, mit einer Ziffer außer `0000` oder mit einem Betrag in der Zeile. Den reinen Kontakt deshalb ohne `posten` lassen.
- Die Seite „Qualitätsmerkmale“ des Nachweises wird mit `merkmale` des Vertrags gelesen, siehe „Qualifikationen“.

Die eigenen Bezeichnungen gehen vor. Dazu kommen die der anderen Verträge im selben Land, denn die HÄVG benutzt viele mehrfach: `gruende` und `zeilen`, diese aber nur mit `ziffern`, nie mit `posten`. So muss jede Begründung nur einmal irgendwo stehen.

`bescheid` im Paket der KV nennt unter `honorar` den Titel des Blatts, die Überschriften der Listen für gesetzliche Kassen (`gkv`) und sonstige Kostenträger (`sonst`), der Auszahlungsquoten, die fünf Zeilen der Zusammenfassung (`summen`) und die Leistungsarten (`arten`). `ziffern` (freiwillig, fünfstellig oder mit Stern: `"32*"`) nennt Ziffern, die sonst in keinem Paket stehen. Eine andere Zahl am Zeilenanfang könnte eine Postleitzahl sein: Sie zählt nur mit, solange sie weder in einem Paket noch in den eigenen Statistiken vorkommt. `napa` nennt Titel und Posten der Bewertung des NäPa-Zuschlags.

`richtig` (freiwillig) beschreibt die Richtigstellungsmitteilung. Kennungen der Regeln stehen hier nie: Sie sind je Kasse verschieden, erkannt wird am Text.

- `titel`: Überschrift des Blatts.
- `eingeschrieben`: Textteile einer Regel, die sagen, dass der Patient in der HZV ist und nicht über die KV abgerechnet werden darf. Einer genügt.
- `alles`: Satz über der Liste der ganz gestrichenen Fälle.
- `chroniker`: Ziffern der Chronikerpauschale. Zuschläge, die ihr folgen, gehören nicht hinein.
- `worte`: woran eine Regel ohne Patientenzeilen zu erkennen ist, in der Reihenfolge `ersetzt`, `weg`, `dazu`. Sonst entscheidet das Vorzeichen.
- `kassen`: Wörter, an denen der Name einer Kasse zu erkennen ist. Alles andere in dieser Spalte wird verworfen, es könnte ein Mensch sein.
- `faelle`: Zeilen der Fallzahlaufstellung mit eigener Kennung.
- `nachreichen` (freiwillig): `quartale` je HZV-Vertrag, bis wie viele Quartale nach dem Leistungsquartal nachgereicht werden kann, dazu `quelle` und `url`. Ohne Beleg weglassen; dann steht „Frist bitte im Vertrag nachsehen“ da.

### DMP-Programme

`dmp_programme` sagt, bei wem „Teilnahme am DMP besprechen“ vorgeschlagen wird. Das Paket der KV ergänzt oder ersetzt einzelne Felder des Bundes. Praxisherz fragt nur, ob es passt; die Voraussetzungen prüft die Praxis.

```text
"dmp_programme": {
  "asthma": {"icd": ["J45*"], "alter_ab": 1, "erwachsen_ab": 18, "aus": ["copd"], "pruefen": "Beschwerden und Lungenfunktion", "quelle": "dmp_icd"}
}
```

- `icd`: Diagnosen, `*` steht für beliebige weitere Zeichen.
- `alter_ab`: Mindestalter in Jahren. `erwachsen_ab`: Jüngere nur, wenn ein Arzt die Genehmigung auch für Kinder hat. `frauen_ab`, `maenner_ab`: Mindestalter je Geschlecht.
- `aus`: Programme, die sich mit diesem ausschließen.
- `pruefen`: was die Praxis vor der Einschreibung nachsehen soll, ein kurzer Satz.

### Qualifikationen

`qualifikationen` nennt jede Sache einmal, im Paket des Bundes, sonst im Paket der KV. Daraus entsteht die Karte „Ärzte und Qualifikationen“.

```text
"qualifikationen": {
  "haut": {"name": "Hautkrebs-Screening", "ziffern": ["01745", "01746"], "quelle": "ebm", "stelle": "S. 100"},
  "belastungs_ekg": {"name": "Belastungs-EKG", "ziffern": [], "geraet": true}
}
```

- `ziffern`: Ziffern der KV, die eine Genehmigung brauchen. Nur mit Beleg: `quelle` (Name unter `quellen`) und `stelle`. Leer heißt: Es gibt keinen Haken für die KV.
- `ebene`: `arzt` (Vorgabe) oder `praxis`.
- `geraet`: `true`, wenn der Nachweis eine Gerätegemeinschaft kennt.
- `hinweis`: ein kurzer Satz unter der Zeile.
- `angabe`: Name der Angabe bei den Zuschlägen, die sich aus dem Haken ergibt, zum Beispiel `napa`.
- `programme`: DMP, für die diese Genehmigung gilt, zum Beispiel `["asthma", "copd"]`. `kinder`: `true`, wenn es dafür einen eigenen Haken „auch Kinder“ gibt.

`merkmale` im Paket eines HZV-Vertrags sagt, was dort zählt:

```text
"merkmale": [
  {"ist": "haut", "texte": ["Hautkrebs-Screening"]},
  {"ist": "telemedizin", "texte": ["Telemedizinische Ausstattung"], "angabe": "telemedizin", "ab": "folge"}
]
```

- `ist`: Kennung aus `qualifikationen`. `texte`: Bezeichnungen im Nachweis, ohne „(persönlich)“, „(Praxispartner)“ und „(Gerätegemeinschaft)“.
- `angabe`: Angabe dieses Vertrags, die daraus folgt. Bei einer Angabe mit ja oder nein genügt ein Haken. Bei einer Zahl nennt `zaehlt`, wie viel der Haken beiträgt; alle zusammen ergeben die Zahl.
- `ab`: `folge`, wenn der Vertrag erst ab dem Quartal nach der Meldung zahlt. Nur mit Beleg.
- `je_arzt`: `true`, wenn es nur für die Eingeschriebenen des Arztes gilt, der es hat. Praxisherz zeigt das an und rechnet mit allen.
- `partner`: `true`, wenn es genügt, dass ein Praxispartner es hat, der selbst nicht am Vertrag teilnimmt. Nur mit Beleg: im Vertrag oder als Zeile „(Praxispartner)“ im Nachweis. Sonst zählt ein Haken nur bei einem Arzt, der teilnimmt.
- `fremd`: `true`, wenn die Zeile auf dem Nachweis eines anderen Vertrags steht.

### Fristen für DMP-Dokumentationen

Der Agent am T2med-Server zählt, wie viele Dokumentationen bis zu einer Frist verschickt waren. Die Fristen nennt das KV-Paket (`dmp` → `fristen`):

```text
"dmp": { "fristen": [
  { "id": "puenktlich", "name": "bis 10 Tage nach Quartalsende", "tage": 10, "quelle": "vereinbarung" },
  { "id": "frueh", "name": "bis zum 20. des zweiten Quartalsmonats", "monat": 2, "tag": 20, "programme": ["asthma"], "quelle": "vereinbarung" }
] }
```

- `tage`: Tage nach Ende des Dokumentationsquartals. Oder `monat` und `tag`: 1 ist der erste Monat des Dokumentationsquartals, 4 der erste Monat danach.
- `programme`: für welche Programme die Frist gilt (`dm1`, `dm2`, `khk`, `asthma`, `copd`, `herz`, `osteo`, `brust`). Ohne Angabe für alle. Gezählt wird immer für alle.
- `hinweis` (freiwillig): was dazu noch unsicher ist. Höchstens acht Fristen.

Neben `fristen` stehen vier Angaben, die sagen, was die Fristen bedeuten:

- `bezahlt_bis`: Kennung der Frist, bis zu der eine verschickte Dokumentation sicher zählt. Nötig, sobald es einen Posten der Art `dmp` gibt.
- `verfallen` (freiwillig): `{"erst": "…", "folge": "…"}`, die Fristen, nach denen sicher nichts mehr bezahlt wird. Dazwischen schreibt das Programm „nicht belegt“ und rechnet nichts.
- `ziffern` (freiwillig): alle Ziffern, die Dokumentationen sein können, zum Beispiel `["92*"]`. Steht eine davon mit Betrag in der Datei und gehört zu keinem Posten, bittet das Programm um Prüfung.
- `keine` (freiwillig): Ziffern aus diesem Bereich, die sicher keine Dokumentation sind, zum Beispiel Schulungen. Nach ihnen fragt das Programm nicht.

Den Betrag rechnet ein Posten der Art `dmp`:

```text
{ "id": "dmp_lunge", "gruppe": "Behandlungsprogramme (DMP)", "ziffer": "99701 / 99702", "ziffern": ["99701E", "99701F", "99702E", "99702F"], "name": "DMP Asthma und COPD",
  "art": "dmp", "programme": ["asthma", "copd"], "zusatz": { "name": "Mehraufwand", "frist": "frueh" }, "quelle": "vereinbarung", "sicher": "naeherung" }
```

- `programme`: welche Programme der Agent dafür zählt. Jedes Programm steht nur in einem Posten.
- `ziffern`: genau die Ziffern der Dokumentationen und des Zusatzes. Mit Buchstaben, zum Beispiel `"99701E"`, gilt nur diese eine; ohne Buchstaben gelten auch alle mit einem Buchstaben dahinter, also auch
  Schulungen. Steht eine davon mit Betrag in der Datei, wird der ganze Posten nicht gerechnet, damit nichts doppelt ist. Die Hinweise zum Verschicken bleiben.
- Beträge stehen unter `betraege` als `<id>.erst`, `<id>.folge` und mit `zusatz` als `<id>.zusatz`. `"wert": null` heißt: kein Betrag belegt. Dann steht er unter „fehlt“, bis die Praxis einen einträgt.
- `zusatz`: ein Betrag je Dokumentation obendrauf. Ohne `frist` für jede bezahlte, mit `frist` nur für die bis dahin verschickten.

Bezahlt zählt nur, was bis `bezahlt_bis` verschickt war. Solange diese Frist läuft und noch etwas nicht verschickt ist, bleibt der Posten beim Vergleich mit anderen Quartalen auf beiden Seiten draußen. Alles andere nennt das Programm mit Betrag daneben: noch zu verschicken, zu spät oder verfallen. Fehlt das Exportdatum, wird nichts gerechnet.

### Voraussetzungen der Vorhaltepauschale: Kennnummern

Unter `zuschlaege` nennt das Paket der KV die zehn `kriterien`. Bei Qualitätszirkel und Randzeiten hängt es vom Land ab, wer etwas melden muss:

- `ziffern`: Kennnummern, mit denen die Praxis meldet, dass sie es **erfüllt**. Steht eine in der Statistik, gilt der Punkt als erfüllt.
- `verneint`: Kennnummern, mit denen die Praxis meldet, dass sie es **nicht erfüllt**, weil die KV es sonst annimmt. Steht eine im Quartal in der Statistik, gilt der Punkt als nicht erfüllt, auch wenn in den Einstellungen etwas anderes steht.

### Frühere Quartale

`frueher` beschreibt, was vor dem ersten Quartal der Datei bezahlt wurde. So rechnet das Programm den Verlauf mit den Beträgen von damals. Jeder Eintrag nennt nur, was anders war; alles andere gilt wie in der Datei. Die Regeln je Patient ändert er nicht.

```text
"frueher": [
  { "ab": "2025-1", "bis": "2025-4", "stand": "01.01.2025", "stelle": "S. 1 bis 3",
    "quellen": { "anlage": "anlage_2501" },
    "posten": { "p2": { "betrag": 42.0 }, "p5": null },
    "naeherung": { "p4": "2027-1" } }
]
```

- `ab`, `bis`: erstes und letztes Quartal. Zeiträume dürfen sich nicht überschneiden und enden vor `von`. Für Quartale dazwischen ohne Eintrag wird nichts gerechnet.
- `posten`, `betraege`: je Kennung nur die geänderten Angaben, `null` heißt: Das gab es damals nicht. Ein Posten, den es nur damals gab, steht hier vollständig mit `name` und `art`. `zuschlaege` und `sicherstellung` ersetzen einzelne Teile im KV- und Bundespaket.
- `quellen`: Welche Quelle an die Stelle welcher tritt. Beide stehen im Kopf der Datei. `stelle` nennt die Seiten.
- `naeherung`: Was für diese Zeit nicht belegt ist, mit dem Quartal, dessen Betrag benutzt wird. Das Programm schreibt „Näherung“ und das Quartal dazu.
- `mit_stand` (an einem Betrag, freiwillig): das Quartal, aus dem ein nur genäherter Betrag stammt, zum Beispiel `"2025-4"`. Auch in der Datei selbst erlaubt.
- `stand`: Gültigkeitsdatum der damaligen Honoraranlage (nur HZV).

## 3. Was in ein Paket gehört und was nicht

**Hinein:** Ziffern, Diagnosecodes, Altersgrenzen, Zeiträume, Beträge, eigene kurze Sätze und zu jeder Regel die Quelle.

**Nicht hinein:**
- Patientendaten, Praxisdaten, LANR oder BSNR
- abgeschriebene Vertragstexte oder Listen aus anderen Programmen. Erklären Sie die Regel mit eigenen Worten und nennen Sie die Seite der Quelle
- Aufforderungen, etwas abzurechnen, das nicht erbracht wurde
- Vorschläge für Diagnosen

## 4. Welche Daten zur Verfügung stehen

Wer die Rechnung nachbauen will, braucht je Patient:

| Angabe | Beispiel | Bemerkung |
|---|---|---|
| Fälle je Quartal | `ebm`, `hzv` (mit Vertrag) oder `goae` | werden nie gemischt |
| Leistungen | Tag, Nummer des Kontakts, Ziffern, Kontaktart | Nummer 0 = Uhrzeit unbekannt |
| Kontaktart | persönlich, Video, Termin | „Termin“ oder keine Angabe gilt als „unbekannt“; Telefon und Angehörige kennt die Regel, die Daten nennen sie noch nicht |
| Diagnosen | ICD-Code und Sicherheit | G gesichert, V Verdacht, A Ausschluss, Z Zustand nach |
| Dauerdiagnosen | wie oben | gelten in jedem Quartal |
| Letzte Leistung | je Ziffer die letzten Monate | für „alle zwei Jahre“ und Ähnliches |
| Einschreibung | Vertrag, Stand, Quartal | aktiv, Vertretung oder zuletzt bestätigt |
| Stammdaten | Geburtsdatum, Geschlecht, Pflegeheim | |

**Grundregeln der Rechnung**
1. Alle Bedingungen einer Regel müssen zutreffen (UND).
2. **Fehlt eine nötige Angabe, bleibt die Regel still.** Es wird nicht geraten.
3. Wer eingeschrieben ist oder es wahrscheinlich ist, bekommt keine EBM-Hinweise, sondern die des Vertrags.
4. Wird ein Kontakt verlangt, zählen nur sichere Kontakte. Darf keiner da sein, zählen auch unsichere.
5. Das Alter gilt am Tag der Leistung, sonst am Stichtag des Quartals.

## 5. Gleiche Ziffer, anderer Vertrag

**Eine Ziffer ist nur zusammen mit ihrem Vertrag eindeutig.** Dieselbe Ziffer kann in jedem HZV-Vertrag etwas anderes heißen, etwas anderes kosten und andere Bedingungen haben. Auch im EBM kann es sie mit wieder anderer Bedeutung geben. Deshalb beschreibt jedes HZV-Paket seine Ziffern selbst (Abschnitt `ziffern`):

```json
"vertrag": "BEISPIEL_A_HZV",
"ziffern": {
  "9003": { "name": "Chronikerpauschale", "betrag": 30.0, "je": "quartal", "quelle": "anlage" },
  "9035": { "name": "Psychosomatisches Gespräch", "betrag": 20.0, "je": "leistung", "quelle": "anlage" }
}
```

```json
"vertrag": "BEISPIEL_B_HZV",
"ziffern": {
  "9003": { "name": "Betreuungszuschlag ab 65 Jahren", "betrag": 12.5, "je": "kontakt", "quelle": "anlage" },
  "9035": { "name": "Gespräch, in der Pauschale enthalten", "betrag": 0, "je": "leistung", "quelle": "anlage" }
}
```

| | Vertrag A | Vertrag B |
|---|---|---|
| 9003 | Chronikerpauschale, 30,00 € je Quartal | Betreuungszuschlag, 12,50 € je Kontakt |
| 2 Kontakte im Quartal | 30,00 € | 25,00 € |

Daraus folgt:
- **Schlüssel ist immer Vertrag und Ziffer**, nie die Ziffer allein. Beim EBM und bei der GOÄ steht an der Stelle des Vertrags `ebm` oder `goae`.
- **Nie über Verträge zusammenzählen**, auch wenn die Ziffer gleich geschrieben ist. Eine gemeinsame Zeile, zum Beispiel „Chronikerpauschalen aller Verträge“, entsteht nur über eine Gruppe, in der jedes Paket seine eigene Ziffer nennt.
- **Name und Betrag kommen aus dem Paket des Vertrags.** Fehlt dort eine Ziffer, zeigt das Programm sie ohne Namen und ohne Betrag und übernimmt nichts aus einem anderen Vertrag oder dem EBM.
- **Eine Regel gilt nur in ihrem Vertrag.** Ist sie in zwei Verträgen gleich, steht sie in beiden Paketen, jeweils mit eigener Quelle.
- **`je`** sagt, wie oft gezahlt wird: `leistung`, `kontakt`, `tag`, `quartal` oder `jahr`.
- **Schreibweise wie im Vertrag:** `1410` und `01410` können dieselbe Leistung meinen. Dann trägt das Paket die zweite Schreibweise unter `auch` ein: `"1410": { "name": "Hausbesuch", "auch": ["01410"] }`.
- **Ändert der Vertrag Namen oder Betrag,** gibt es eine neue Datei ab diesem Quartal. Alte Quartale behalten ihre Werte.

### Ziffernkranz

Der Ziffernkranz sagt, welche Ziffern der KV ein HZV-Vertrag umfasst. Er steht in einer eigenen Datei ohne `fach`, `kurz` und `braucht`. Unter `quellen` heißt eine Quelle `kranz`. Das HZV-Paket nennt ihn unter `braucht`, zum Beispiel `"kranz/HE/BEISPIEL_HZV": 1`.

- `ziffern`: je Ziffer eine Liste von Zeiträumen, zum Beispiel `"95002": [{"art": "einzel", "hzv": "9002", "von": "2027-01-01", "seite": 1}]`.
  - `art`: `pauschale` (in der Pauschale enthalten), `zuschlag` (mit einem Zuschlag abgegolten), `einzel` (Einzelleistung unter der Ziffer `hzv`) oder `enthalten` (in der Leistung `hzv` enthalten).
  - `hzv` nennt eine Ziffer oder mehrere zur Wahl, `mit` eine zusätzliche, `seite` die Seite der Quelle.
  - `von` und `bis` sind Tage; fehlen sie, ist der Zeitraum offen. Es zählt nur, was im ganzen Quartal gilt. Wechselt eine Ziffer mitten im Quartal, bleibt sie still.
  - `unklar`: ein Satz, warum offen ist, ob die Ziffer überhaupt zur HZV gehört. Solche Ziffern meldet Praxisherz nie.
  - `strittig`: Alle Quellen ordnen sie der HZV zu, nennen aber verschiedene Plätze. Hier steht der zweite: eine HZV-Ziffer oder `Pauschale`. Der Hinweis nennt dann beide und entscheidet nicht.
- Hängt der Platz davon ab, wer versichert ist (SVLFG: bei Altenteilern in der Pauschale, bei Mitgliedern ein Zuschlag), steht `zuschlag` da und der Unterschied im Satz `warum` der Regel.
- `eigene`: Ziffern des Vertrags, zu denen es keine der KV gibt.
- `kv`: Ziffern, die auch bei eingeschriebenen Patienten über die KV laufen. Nur aufnehmen, was eine Quelle so nennt.

Daraus entstehen von selbst zwei Gruppen für die Regeln dieses Vertrags: `@kranz` und `@kranz_kv`. Ziffern, die die KV selbst zusetzt (`nie`), fehlen in `@kranz`.

Ziffern, die es im EBM nicht mehr gibt, nennt das Bundespaket ab dem Quartal unter `gestrichen`. Sie fehlen dann in beiden Gruppen, ohne dass jeder Ziffernkranz geändert werden muss. Nach ihnen fragen zwei Regeln des Bundespakets, eine für Patienten der KV und eine mit `eingeschrieben`.

## 6. Eine Regel

```json
{
  "kennung": "he-beispiel-chroniker-fehlt",
  "art": "vergessen",
  "wichtigkeit": 2,
  "bereich": "Chroniker",
  "versorgung": "hzv",
  "vertrag": ["BEISPIEL_HZV"],
  "wenn": {
    "zeitraum": "quartal",
    "kontakte_persoenlich_min": 1,
    "diagnose": "chronisch",
    "diagnose_sicherheit": "G",
    "hat_nicht": ["9003"],
    "vorher": { "hat": ["9003"], "zeitraum": "4quartale" },
    "eingeschrieben": true
  },
  "braucht": ["einschreibung", "kontaktart", "diagnosen"],
  "um": ["9003"],
  "frage": "Früher mit 9003 abgerechnet, in diesem Quartal noch nicht. Fehlt sie?",
  "warum": "Die 9003 gibt es einmal im Quartal bei persönlichem Kontakt und gesicherter Dauerdiagnose.",
  "quelle": "Honoraranlage ab 01.01.2027, S. 4",
  "sicher": "belegt",
  "an": true,
  "ab": "2027-1",
  "bis": ""
}
```

Gelesen heißt das: *Der Patient ist eingeschrieben, war dieses Quartal persönlich da, hat eine gesicherte Diagnose aus der Liste „chronisch“ und bekam die 9003 in den letzten vier Quartalen, aber noch nicht in diesem.*

### Felder

| Feld | Bedeutung |
|---|---|
| `kennung` | eindeutig, Kleinbuchstaben und Bindestriche; später nie ändern |
| `art` | siehe nächste Tabelle |
| `wichtigkeit` | 0 Warnung (nur mit `wenn.fremd`: rot, vor allen Fragen, eigener Hinweis des Moduls), 1 wichtig, 2 mittel, 3 zur Übersicht, 4 kann warten; danach richtet sich die Reihenfolge, auch im Fenster am PC |
| `versorgung` | `ebm`, `hzv`, `kasse` (beide) oder `privat` |
| `um` | Ziffern, um die es geht; danach sucht die Ziffernsuche |
| `braucht` | Angaben, ohne die die Regel still bleibt |
| `nur_mit` | nötige Genehmigung oder Qualifikation, zum Beispiel `ultraschall` |
| `teile` | mehrere Leistungen in einer Frage, jede mit eigener Bedingung; siehe unten |
| `unter` | Kennungen, neben denen diese Regel nicht erscheint. Mit `grenzen` nur dann, wenn die andere schon alle betroffenen Ziffern nennt |
| `nach` | Kennungen, auf die diese Frage wartet: Sie erscheint erst, wenn jene beantwortet sind (für Ziffern, die sich ausschließen) |
| `um_diagnose` | welche Ziffer zu welcher Diagnosegruppe gehört |
| `um_vorher` | wie `um`, gezeigt wird die zuletzt abgerechnete Ziffer |
| `statt` | Ziffern, die dafür wegfallen; davon hängt der gezeigte Betrag ab. Fragt eine andere Regel nur nach solchen Ziffern, wartet sie, bis diese Frage erledigt ist |
| `frage`, `warum` | ein kurzer Satz als Frage, darunter die Begründung |
| `sicher` | `belegt` oder `unklar`; Unklares bleibt ausgeschaltet |
| `kurz` | freiwillig: kurze Frage für das Fenster am PC, höchstens 60 Zeichen, ohne Diagnose |
| `wohin` | nur mit der Gruppe `@kranz` und genau einem aktiven Vertrag: Der Hinweis nennt je Ziffer, ob sie in der Pauschale steckt oder als welche HZV-Ziffer sie abgerechnet wird |
| `tun` | freiwillig: ein Satz, was in T2med zu tun ist; steht ohne Aufklappen unter der Frage |
| `nur_arzt` | freiwillig: Die Frage entscheidet nur der Arzt, das Fenster am PC zeigt sie nicht |
| `an` | ab Werk eingeschaltet |
| `ab`, `bis` | gültig von und bis Quartal; `bis` leer = offen |

### Arten

| `art` | Anzeige | Beispiel |
|---|---|---|
| `vergessen` | Nachtrag | Leistung erbracht, Ziffer fehlt |
| `diagnose` | Bitte prüfen | passende Diagnose fehlt oder ist nicht gesichert |
| `gestrichen` | Wird gestrichen | zwei Ziffern schließen sich aus |
| `moeglich` | Potenzial, ohne Betrag | Vorsorge steht zu |
| `chroniker`, `hzv` | Potenzial | noch nicht da gewesen |
| `privat` | Bitte prüfen | GOÄ |

### Abstände (`abstaende`)

Wie oft eine Vorsorgeuntersuchung zusteht, steht einmal im Paket (Bund = KV, dazu jeder HZV-Vertrag, der es anders regelt). Daraus rechnen die Regeln und der Recall.

```
"abstaende": {
 "gu": {"fuer": "gu", "ziffern": ["@checkup"], "alter_ab": 35, "zeitraum": "2kalenderjahre", "quelle": "anlage", "stelle": "S. 9"}
}
```

- `fuer`: `gu` (Gesundheitsuntersuchung) oder `haut` (Hautkrebs-Screening). `alter_bis` ist freiwillig. Mehrere Einträge für dieselbe Untersuchung, zum Beispiel 18 bis 34 Jahre, bekommen verschiedene Namen.
- `zeitraum`: `kalenderjahr`, `2kalenderjahre`, `3kalenderjahre`, `24monate`, `36monate` oder `jemals` (einmal). `quelle` muss unter `quellen` stehen, `stelle` sagt, wo.
- Eine Regel schreibt `"zeitraum": "abstand:gu"` und bekommt Zeitraum und Alter von dort. Ein eigenes `alter_ab` in der Regel geht vor.
- **Kalenderjahre:** War die letzte im September 2025, steht die nächste ab 1. Januar zu: bei `kalenderjahr` 2026, bei `2kalenderjahre` 2027, bei `3kalenderjahre` 2028.

### Bedingungen in `wenn`

**Zeitraum** (`zeitraum`): `tag`, `quartal`, `4quartale`, `5quartale`, `kalenderjahr`, `2kalenderjahre`, `3kalenderjahre`, `24monate`, `36monate`, `saison`, `vorsaison`, `jemals`. Oder `abstand:<Name>` (siehe „Abstände“).

| Bedingung | Bedeutung | Beispiel |
|---|---|---|
| `hat` | mindestens eine der Ziffern ist da | `["9001"]` |
| `hat_nicht` | keine der Ziffern ist im Zeitraum da | `["9003", "@palliativ"]` |
| `jemals_ohne` | noch nie abgerechnet | `["9010"]` |
| `vorquartal_hat`, `vorquartal_ohne` | dasselbe für das vorige Quartal | `["9100"]` |
| `vorher`, `vorher_ohne` | in den Quartalen davor da bzw. nicht da | `{"hat": ["9003"], "zeitraum": "4quartale"}` |
| `zusammen` | aus jeder Liste kommt eine Ziffer vor | `[["9001"], ["9002"]]` |
| `verschiedene` | mindestens zwei der Einträge kommen vor; senkrechter Strich trennt Gleichwertige | `["9001\|9002", "9005"]` |
| `mehr_als` | häufiger als erlaubt | `{"ziffern": ["9020"], "anzahl": 1}` |
| `quartale_mit_ziffer` | in mindestens (`min`) oder höchstens (`max`) so vielen von fünf Quartalen; mit `quartale` nur in den letzten so vielen | `{"ziffern": ["9001"], "min": 1, "quartale": 2}` |
| `serie` | erste Impfung da, letzte fehlt | `{"erste": ["9500A"], "letzte": ["9500B"], "monate_ab": 2, "monate_bis": 18}` |
| `alter_ab`, `alter_bis` | Alter in Jahren | `70` |
| `alter_monate_ab`, `alter_monate_bis` | Alter in Monaten | `12` |
| `alter_je_ziffer` | jünger als für die Ziffer erlaubt | `{"9030": 35}` |
| `alter_ueber_je_ziffer` | älter als für die Ziffer erlaubt | `{"9031": 17}` |
| `geschlecht` | `m` oder `w` | `"w"` |
| `diagnose`, `diagnose_nicht` | Diagnose aus der Gruppe ist da bzw. nicht da | `"chronisch"` |
| `diagnose_auch` | eine zweite Diagnose muss ebenso dastehen | `"diabetes"` |
| `diagnose_arten` | verschiedene Krankheiten zählen, jede Gruppe ist eine. `hoechstens`: im Zweifel zählt eine Gruppe mit, auch bei einem Verdacht; `mindestens` mit `quartale`: nur, was in so vielen der letzten vier Quartale gesichert ist | `{"gruppen": ["schilddruese", "gicht"], "hoechstens": 1}` |
| `diagnose_neu` | zu `diagnose`: steht erst seit höchstens so vielen Quartalen da; im Quartal davor war der Patient hier und sie stand noch nicht gesichert oder als „Zustand nach“ da (ein Verdacht zählt nicht) | `3` |
| `diagnose_nicht_sicherheit` | zu `diagnose_nicht`: nur eine gesicherte Diagnose schließt aus | `"G"` |
| `diagnose_fehlt` | keine passende Diagnose; `*` = gar keine | `"psyche"` |
| `diagnose_sicherheit` | verlangte Sicherheit | `"G"` |
| `diagnose_vorher` | die Diagnose war in mindestens zwei der drei Quartale davor gesichert; mit `diagnose_zeitraum: "vorquartal"` auch im vorigen | `"chronisch"` |
| `diagnose_dauer` | nur Dauerdiagnosen zählen | `true` |
| `diagnose_zeitraum` | Diagnose im vorigen Quartal statt in diesem | `"vorquartal"` |
| `diagnose_quartale_min` | in so vielen der letzten vier Quartale | `3` |
| `kontakte_min`, `kontakte_max` | Zahl der Kontakte im Quartal | `2` |
| `kontakte_persoenlich_min`, `kontakte_persoenlich_max` | nur persönliche Kontakte | `1` |
| `kontakte_gesehen_min` | mindestens so viele Kontakte persönlich oder per Video, im eigenen Fall und mit bekannter Kontaktart | `1` |
| `kontakte_gesehen_max` | höchstens so viele Kontakte persönlich oder per Video | `0` |
| `kontakte_nur_telefon` | nur telefonischer Kontakt | `true` |
| `quartale_mit_kontakt_min`, `quartale_mit_kontakt_max` | Quartale mit Kontakt in den letzten vier | `3` |
| `neu_hier` | der Patient ist erst seit weniger als vier Quartalen hier und war höchstens in zwei davon da. Reichen Lieferung oder Sicherung nicht so weit zurück, bleibt die Regel still. Nach einer langen Pause trifft es auch zu; die Frage darf deshalb nicht „neu“ behaupten | `true` |
| `quartale_hier_min`, `quartale_hier_max` | Quartale seit dem ersten eigenen Kontakt über die KV in der Lieferung, dieses mitgezählt. War der Patient dort auch über die HZV da, gilt `_min` erst mit drei Quartalen bei der KV | `4` |
| `alter_offen` | zu `alter_ab`: Ist das Geburtsdatum unbekannt, gilt die Bedingung als erfüllt | `true` |
| `zusatz` | Buchstabe hinter einer Ziffer; bis zu drei zur Wahl, zum Beispiel `"HP"`. Alle anderen Bedingungen behandeln `9003H` wie `9003`. `wie`: `mit`, `ohne` (keine mit dem Buchstaben) oder `beides` (teils mit, teils ohne, auch bei zwei verschiedenen der genannten Ziffern); mit `vorher` zählen die drei Quartale davor. Unter `hat_nicht` hilft `9003H` nicht: Es hieße dasselbe wie `9003` | `{"ziffern": ["9003"], "buchstabe": "H", "wie": "ohne"}` |
| `kontakt_ersatz` | zu `kontakte_min`: So viele Besuchstage der Praxisassistenz ersetzen einen Kontakt | `{"ziffern": ["9417"], "anzahl": 2}` |
| `eingeschrieben` | im Vertrag eingeschrieben | `true` |
| `kasse_mit_hzv` | die Kasse bietet einen HZV-Vertrag an | `true` |
| `heim` | wohnt im Pflegeheim | `true` |
| `ganzer_tag` | der ganze Tag zählt statt eines Kontakts | `true` |
| `quartal_fertig` | erst nach Quartalsende fragen | `true` |
| `andere_als` | nur GOÄ: am selben Tag steht noch etwas anderes | `["3"]` |
| `qualifikation_fehlt` | die nötige Genehmigung ist nicht eingetragen | `true` |
| `abgerechnet_ueber` | die Leistung läuft über den HZV-Vertrag (`hzv`) oder die KV (`kv`) | `"hzv"` |
| `schein` | `eigen`: nur eigene Fälle der Praxis, nicht Notfall, Überweisung oder Vertretung; `eigen_vertretung`: dazu Vertretungsscheine | `"eigen"` |
| `fremd` | der Patient ist in diesem Vertrag bei einer **anderen** Praxis (Stand aus T2med im selben Quartal oder von Hand; nie, wenn er laut T2med hier eingeschrieben ist): `aktiv` = die HZV-Vertretung ist hier eingetragen (Angabe `vertretung` des Agents) oder es gibt einen HZV-Fall dieses Vertrags, `fehlt` = weder noch. Regeln mit `versorgung` `hzv` brauchen immer den Fall. Nimmt kein Arzt der Praxis am Vertrag teil, bleibt die Regel still | `"fehlt"` |
| `grenzen` | Höchstzahlen und Ausschlüsse eines Vertrags, siehe unten | `[{"ziffern": ["9004"], "hoechstens": 1, "je": "quartal"}]` |
| `monate`, `tag_von`, `tag_bis` | nur in diesen Monaten oder Tagen | `[9, 10, 11]` |
| `nicht_wenn` | Ausnahme | `{"geschlecht": "m", "alter_ab": 65}` |

**Was `braucht` nennen darf:** `kontaktart`, `diagnosen`, `einschreibung`, `heim`, `qualifikation`, `kasse`, `weg` (Abrechnung über HZV oder KV), `dmp`, `zone` (Wegegeld), `goae_blut` und `goae_weg` (Blutabnahme und Wegegeld in der GOÄ).

Je Regel ist nur eine dieser Bedingungen erlaubt, weil an ihr die gezeigten Tage hängen: `hat`, `zusammen`, `verschiedene`, `mehr_als`, `alter_je_ziffer`, `alter_ueber_je_ziffer`, `serie`, `grenzen`. `andere_als` darf dazukommen.

**`grenzen`** fasst alle Höchstzahlen und Ausschlüsse eines Vertrags in einer Regel zusammen. Der Patient bekommt einen Hinweis, darunter steht jede verletzte Grenze. Je Eintrag `ziffern`, `je` und genau eines davon:

- `hoechstens`: so oft am Tag, im Quartal oder im Kalenderjahr (`tag`, `quartal`, `kalenderjahr`). Mehrere Ziffern zählen zusammen.
- `nicht_mit`: nicht neben diesen Ziffern am selben Tag oder im selben Quartal. Dieselbe Liste wie `ziffern` heißt: nur eine davon.
- `nur_mit`: nur, wenn eine dieser Ziffern am selben Tag oder im selben Quartal steht.

`ausser` nennt eine Ausnahme, die sich nicht prüfen lässt; sie steht dann in Klammern dahinter. Diese Regel arbeitet auch bei Vertretung, weil es nur auf den Vertrag an der Ziffer ankommt. Stehen im Quartal Ziffern aus zwei Verträgen da, bleibt sie still; bei `kalenderjahr` gilt das für das ganze Jahr.

### Eine Frage, mehrere Leistungen: `teile`

Damit ein Patient nicht vier Zeilen bekommt, fasst `teile` zusammen, was zusammengehört. Jeder Teil wird für sich geprüft. Die Frage erscheint, sobald ein Teil zutrifft, und nennt nur die Ziffern, die noch offen sind („offen: Blase (9051), Niere (9054)“).

```json
"wenn": {"zeitraum": "quartal", "kontakte_min": 1},
"um": ["9051", "9054"],
"teile": [
  {"ziffern": ["9051"], "name": "Blase", "wenn": {"diagnose": "diabetes", "diagnose_sicherheit": "G", "zeitraum": "kalenderjahr", "hat_nicht": ["9051"]}},
  {"ziffern": ["9054"], "name": "Niere", "nur_mit": "geraet", "wenn": {"alter_ab": 66, "zeitraum": "kalenderjahr", "hat_nicht": ["9054"]}}
]
```

- Das `wenn` der Regel gilt für alle Teile. In einem Teil erlaubt sind `zeitraum`, `hat_nicht`, `jemals_ohne`, `vorher`, `quartale_mit_ziffer`, `alter_ab`, `alter_bis`, `diagnose`, `diagnose_auch`, `diagnose_neu`, `diagnose_nicht`, `diagnose_nicht_sicherheit` und `diagnose_sicherheit` (nur `G`).
- `nur_mit` an einem Teil: Er zählt erst, wenn die Praxis es angekreuzt hat.
- `um` nennt genau die Ziffern aller Teile.
- „Geprüft“ gilt weiter, wenn eine der Leistungen inzwischen eingetragen ist; kommt eine dazu, steht die Frage wieder da.
- Unter `neu` bleiben mit `teile` die Ziffern stehen, die noch nie dabei waren. In der HZV zählt jeder Vertrag für sich. Ohne `teile` verschwindet der Eintrag, sobald eine seiner Ziffern abgerechnet ist.

### Module und Geräte: erst nach dem Ja

Ein HZV-Paket kann unter `qualifikationen` nennen, was nur für seinen Vertrag zählt: `"abi": {"name": "Gerät für den Knöchel-Arm-Index", "ziffern": [], "erst_ja": true}`. Mit `erst_ja` fragt Praxisherz je Patient erst, wenn die Praxis es unter „Einstellungen“ → „Ärzte und Qualifikationen“ ankreuzt. Unter „noch nie abgerechnet“ steht das Angebot trotzdem. Steht dieselbe Kennung in zwei Verträgen, muss sie gleich heißen.

### Schreibweisen

- **Ziffern als Text**, immer in Anführungszeichen: `"03000"`, nicht `3000`. Führende Nullen zählen.
- **Zifferngruppen** stehen einmal unter `gruppen` und werden mit `@` benutzt: `"gruppen": {"palliativ": ["9040", "9041"]}`, dann `"@palliativ"`.
- **Diagnosegruppen** ebenso, dort ohne `@`: `"diagnosegruppen": {"chronisch": ["I10.90", "E11*"]}`. Der Stern steht für alles, was so beginnt.
- **Gesperrte Diagnosen:** Die Codes F10 bis F16, F18 und F19 (Sucht außer Tabak) werden grundsätzlich nicht übertragen. Eine Regel darauf kann nie zutreffen.

## 7. Vergütung eines HZV-Vertrags

Diese Posten ergänzen, was die Statistik nicht mit Betrag ausweist. Steht eine Ziffer dort schon mit Betrag, wird der Posten nicht noch einmal gerechnet.

```json
"posten": [
  { "id": "struktur", "name": "Strukturpauschale", "art": "e", "betrag": 5.0 },
  { "id": "grund", "name": "Grundpauschale", "art": "k", "ziffer": "9000",
    "betrag": { "0 bis 5 Jahre": 40.0, "6 bis 59 Jahre": 35.0, "ab 60 Jahre": 50.0 } },
  { "id": "chronisch", "name": "Chronikerpauschale", "art": "c", "betrag": 30.0, "ziffer": "9003" },
  { "id": "gespraech", "name": "Gespräch", "art": "je", "betrag": 20.0, "zaehler": ["9035"], "anteil": 25 }
]
```

| `art` | Betrag wird gerechnet je … |
|---|---|
| `e` | eingeschriebenem Patienten, auch ohne Kontakt |
| `k` | Patient mit Kontakt im Quartal |
| `c` | Patient mit Chronikerpauschale |
| `je` | erbrachter Leistung aus `zaehler` |
| `angabe` | Zahl, die die Praxis selbst einträgt (`feld`) |

| Grenze | Bedeutung |
|---|---|
| `anteil` | höchstens so viel Prozent der Patienten mit Kontakt, abgerundet |
| `gerundet` | mit `anteil`: kaufmännisch gerundet statt abgerundet |
| `satz` | mit `anteil`: Hinweis zur Ziffer auf der Seite „Grenzen“ |
| `anteil_ab` | mit `anteil`: ab diesem Quartal belegt, wenn früher als `von` |
| `je_patient` | höchstens so oft je Patient |
| `deckel` | höchstens so viele Patienten, gestaffelt nach Wochenstunden: `{"38": 700, "19": 350}` |
| `schalter` | nur, wenn die Praxis die Voraussetzung angehakt hat; Fragen, die nur dieser Vertrag braucht, stehen im Paket unter `angaben` |
| `ohne_betrag` | zählt nur Leistungen, die in der Statistik mit 0 € stehen |
| `stufe` | nur bei `c`: Die Pauschale gibt es nur für diese Stufe aus `ziffern`, zum Beispiel `Mitglieder`; mehr Chroniker als Patienten dieser Stufe zählen nicht |
| `hilfe` | freiwillig: ein Satz, der im Feld „Patienten mit Kontakt“ zusätzlich steht |

### Rechenbeispiel

Eingeschrieben 200, davon mit Kontakt 150 (5 Kinder bis 5 Jahre, 85 von 6 bis 59, 60 ab 60 Jahren), 70 Chroniker, 45 Gespräche.

| Posten | Rechnung | Betrag |
|---|---|---|
| Struktur | 200 × 5,00 € | 1.000,00 € |
| Grundpauschale | 5 × 40 € + 85 × 35 € + 60 × 50 € | 6.175,00 € |
| Chroniker | 70 × 30,00 € | 2.100,00 € |
| Gespräche | höchstens 25 % von 150 = 37, also 37 × 20,00 € | 740,00 € |
| **Summe** | | **10.015,00 €** |

Verwaltungskosten des Vertrags gehen danach als Prozentsatz ab und werden getrennt gezeigt. Der Satz steht im KV-Paket unter `hzv_kosten` oder, wenn er nur für diesen Vertrag gilt, im HZV-Paket:

```json
"betraege": {
  "abzug.mitglied": { "name": "Verwaltungskosten für Mitglieder", "wert": 2.0, "einheit": "%", "quelle": "anlage", "sicher": "belegt" },
  "abzug.andere": { "name": "Verwaltungskosten für andere", "wert": 4.0, "einheit": "%", "quelle": "anlage", "sicher": "belegt" }
}
```

Statt eines Betrags darf bei einem Posten auch die Ziffer stehen (`"betrag": "9003"`). Dann gilt der Betrag aus `ziffern`.

**Obergrenze und Höchstanteile** eines HZV-Vertrags: `obergrenze` = Betrag je Eingeschriebenem und Quartal, der für den Durchschnitt aller Ärzte gilt (`von`, `bis`, `folge`, `quelle`; freiwillig `ohne` mit `posten` und `ziffern`, die der Vertrag nicht mitzählt, und `voll` mit `posten` und `ziffern`, die trotz Obergrenze voll bezahlt werden, laut Vertrag oder Text im Nachweis). Praxisherz stellt nur den eigenen Wert daneben. Abgezogen wird nie nach einer eigenen Formel, sondern was die Praxis aus dem Abrechnungsnachweis übernimmt (Kürzung, Gesamtsumme, Obergrenze); Quartale ohne Nachweis werden daraus geschätzt (`src/Kuerzung.php`); der Betrag im Paket ist nur der Vergleichswert und wird von der Angabe überstimmt. `quoten` = Höchstanteil einer Ziffer an anderen, je Praxis (`name`, `ziffern`, `bezug`, `prozent`, `satz`, `quelle`).

**Preise je Leistung** stehen im HZV- oder KV-Paket im Abschnitt `preise`. Zahlt ein HZV-Vertrag eine Gruppe wie die KV, nennt er sie unter `wie_kv` (`gruppe`, `quelle`, `stelle`): Dort gelten die Preise des KV-Pakets, und wo T2med keinen Betrag kennt, der Betrag der KV aus demselben Jahr. Bei Posten der Art `je_fall` lässt `ohne_video` die Videofälle weg; bei `je_euro` zählt mit `haeufigste` nur die häufigste Ziffer. T2med kennt manche Beträge nicht; mit einem geprüften Preis rechnet Praxisherz sie selbst (Anzahl mal Betrag), auch wenn T2med einen anderen Betrag nennt. Der Betrag aus T2med bleibt gespeichert und steht daneben.

```json
"vertrag": "BEISPIEL_A_HZV",
"preise": {
  "9041": [
    { "ab": "2026-1", "bis": "2026-3", "betrag": 14.5, "je": "leistung", "quelle": "anlage", "stelle": "S. 6" },
    { "ab": "2026-4", "bis": "2027-1", "enthalten": "In der Grundpauschale enthalten.", "quelle": "anlage", "stelle": "S. 5" }
  ]
}
```

- **`ab` und `bis`** sind Quartale, für die der Preis in einer Primärquelle geprüft ist. Außerhalb gilt, was T2med nennt. Zeiträume derselben Ziffer dürfen sich nicht überschneiden.
- **`enthalten`** statt `betrag`: Die Leistung wird nicht einzeln bezahlt. Der Satz erscheint auf der Seite, der Betrag ist 0. Für Ziffern, die im Ziffernkranz eindeutig unter `pauschale` oder `zuschlag` stehen, ist kein Eintrag nötig: Kennt T2med keinen Betrag, nimmt Praxisherz den Kranz (ohne `unklar` und `strittig`, nur bis `geprueft_bis`).
- **`quelle` und `stelle`** (Seite) sind Pflicht. Nie einen Preis aus einem anderen Vertrag oder einer Zusammenfassung übernehmen.
- **Nicht hierher gehört**, was von etwas abhängt, das die Zahlen nicht zeigen (Zone, Altersstufe, Obergrenze, „einmal im Quartal je Patient“). Das ist ein Posten.
- Es gilt immer die jüngste Datei des Vertrags; sie enthält auch die Preise früherer Quartale.
- **Im EBM** sind es die Posten der Art `ohne_betrag` mit `"sicher": "belegt"`. Eine Näherung gilt nicht als geprüft und bleibt bei den Zuschlägen.

## 8. EBM-Beträge

Betrag = Punkte × Punktwert. Der Punktwert steht mit Quelle und Jahr im KV-Paket, weil er regional abweichen kann. Quotierte Leistungen, Laborbudget und Honorarverteilung sind Näherungen und werden als solche gekennzeichnet (`"sicher": "naeherung"`). Maßgeblich bleibt der Honorarbescheid.

Ein KV-Paket darf klein anfangen, zum Beispiel nur mit `pruefung` oder nur mit `regeln`. Erst mit `posten` rechnet das Programm Zuschläge aus. Dann braucht es auch `ti` und unter `betraege` mindestens `punktwert`, `ti`, `vk.mit` und `vk.ohne` (Verwaltungskosten mit und ohne Abrechnung über das Internet). Eine kleine, erfundene Vorlage mit Pauschalen und Schwellen liegt unter `modules/auswertung/tests/beispiel/pakete/kv`.

## 9. Prüfschwellen

Prüfschwellen gehören ins KV-Paket, denn jede Prüfvereinbarung ist anders:

```json
"pruefung": {
  "quelle": "vereinbarung", "stand": "2026-12-20",
  "ziffer": { "abweichung": 150, "betrag": 2000, "praxen": 40, "gelb": 70 },
  "gruppe": { "abweichung": 50, "betrag": 8000, "gelb_abweichung": 35, "gelb_betrag": 5600 }
}
```

- **Je Ziffer rot:** mehr als 150 % über der Fachgruppe **und** mehr als 2.000 € **und** mindestens 40 % der Praxen rechnen sie ab. Gelb ab 70 % dieser Schwellen.
- **Je Leistungsgruppe rot:** ab 50 % darüber **und** ab 8.000 €; gelb nach den beiden eigenen Werten.
- `quelle` nennt einen Eintrag aus `quellen`.
- `statistik` ist freiwillig. Dort steht, welche Stelle die Statistik der Fachgruppe herausgibt und wie die Dateien heißen.

Die Zahlen sind erfunden. Fehlt der Abschnitt, zeigt das Programm keine Warnfarben und sagt, dass die regionalen Regeln fehlen.

## 10. Vom Entwurf zum Paket

1. **Quellen sammeln:** Vertrag mit Honoraranlage, EBM, Bekanntmachungen der KV. Keine Foren, keine Abrechnungstipps ohne Beleg.
2. **Klein anfangen:** zuerst Pauschalen und klare Ausschlüsse, dann der Rest. Zehn richtige Regeln helfen mehr als hundert unsichere.
3. **Testfälle schreiben:** je Regel mindestens ein erfundener Patient, bei dem sie anschlägt, und einer, bei dem sie knapp nicht anschlägt (ein Tag, ein Jahr, eine Ziffer daneben).
4. **Gegenlesen:** Eine zweite Person vergleicht jede Regel mit der Quelle. Beide Prüfdaten kommen ins Paket.
5. **Selbst prüfen:** `php modules/auswertung/lib/regelstand.php` lädt alle Pakete und nennt jeden Fehler. Mit zwei Dateien dahinter zeigt es, was sich geändert hat.
6. **Einreichen:** Neue Pakete kommen mit einer neuen Version des Moduls oder über den Lizenzserver (Reiter „Regelpakete“). Praxen mit Freischaltung oder gültiger Lizenz laden sie unter Einrichtung → Verbindungen → Freischaltung, „Zusatzinhalte laden“. Dafür `fassung` erhöhen und `modul_ab` auf die älteste Auswertung setzen, die das Paket versteht. Ein geladenes Paket geht dem mitgelieferten nur vor, wenn Unterschrift und Schema stimmen und seine Fassung neuer ist. Sonst gilt eine frühere geladene Fassung, dann der Bestand, dann das mitgelieferte. Einzelheiten: `docs/LIZENZ.md`.
7. **Jedes Quartal prüfen:** Hat sich nichts geändert, nur `geprueft_bis` und `geprueft_am` weitersetzen.

### Ein weiteres Bundesland

Im Programm steht kein Land. Ein Land kommt dazu, sobald seine Pakete geladen sind. KV-Pakete gibt es für alle, HZV-Pakete für alle außer Mecklenburg-Vorpommern und Sachsen-Anhalt. Für neue braucht es Unterlagen, die gelten und die man nennen darf:

| Unterlage | Wofür | Datei |
| --- | --- | --- |
| Honoraranlage des Vertrags (meist Anlage 3) | Pauschalen, Zuschläge, Einzelleistungen, Obergrenzen | `hzv/<Land>/<Vertrag>/<Fach>/<Quartal>.json` |
| Ziffernkranz (Anhang dazu) | was in der Pauschale steckt und was weiter über die KV läuft; ohne ihn gibt es keinen Vergleich KV und HZV | `kranz/<Land>/<Vertrag>/<Quartal>.json` |
| Kennung des Vertrags, wie T2med sie nennt | Zuordnung der Zahlen, sonst über `zuordnung` | Kopf des Pakets, `Verzeichnis::HZV_VERTRAEGE` |
| Punktwert, TI-Pauschale, Verwaltungskosten und Zuschläge der KV | KV-Seite | `kv/<Land>/<Fach>/<Quartal>.json` |

Ein KV-Paket darf klein anfangen: nur Regeln, Gruppen und `preise`, ohne `posten` und `betraege`. Dann stimmen die Fragen je Patient und die Preise im Vergleich KV und HZV; Zuschläge rechnet Praxisherz dort nicht und sagt das. Was fehlt, gehört unter `nicht`.

1. Je Vertrag ein eigenes Paket, auch wenn zwei Verträge fast gleich sind. Ein Land kann mit einem einzigen Vertrag anfangen; die übrigen kommen einzeln dazu.
2. Nichts aus einem anderen Land übernehmen: Gleiche Ziffern bedeuten dort oft etwas anderes. Was die Unterlage nicht sagt, bleibt leer und gilt als „offen“.
3. `pakete/zusatz.json` erst ergänzen, wenn die Pakete auf dem Lizenzserver liegen. Sonst verspricht die Auswertung etwas, das sich nicht laden lässt.
4. HZV-Pakete gehören auf den Lizenzserver, nie in dieses Repository.

### Prüfliste

- [ ] Jede Regel hat eine Quelle mit Datum und Seite
- [ ] Unsicheres steht auf `"sicher": "unklar"` und `"an": false`
- [ ] `frage` ist eine Frage, kein Auftrag
- [ ] Keine Diagnose wird vorgeschlagen
- [ ] Jede Ziffer hat Namen und Betrag aus genau diesem Vertrag
- [ ] Ausschlüsse sagen, ob sie für denselben Kontakt, den Tag oder das Quartal gelten
- [ ] Altersgrenzen einzeln geprüft: „ab 35“ schließt 35 ein, „bis 59“ schließt 59 ein
- [ ] Keine Patienten- oder Praxisdaten, kein übernommener Vertragstext

### Woher ein Paket kommt

| Quelle | Ordner | Unterschrift |
| --- | --- | --- |
| geladen | `/var/lib/praxisherz/lizenz/regelpakete` | nötig |
| Bestand: was eine Installation vor der Umstellung schon hatte | `/var/lib/praxisherz/lizenz/regelpakete-bestand` | keine, aber dieselbe volle Prüfung |
| mitgeliefert | `modules/auswertung/pakete` | keine |

Geladenes geht dem Bestand vor, dieser dem Mitgelieferten. Die Ziffern für Hausbesuche sind kein Regelpaket, siehe unten. Welche Länder Zusatzinhalte haben, steht in `modules/auswertung/pakete/zusatz.json`; fehlen sie, sagt es die Auswertung mit einem Link zum Laden.

**Tests:** `modules/auswertung/tests/beispiel/pakete` enthält einen kleinen erfundenen Satz, mit dem die wichtigsten Wege immer geprüft werden. Tests mit den echten Paketen lesen den Ordner aus `PRAXISHERZ_ZUSATZ` (darin `pakete/…`); fehlt er, melden sie „übersprungen“. Echte Beträge und Listen gehören nie ins Repository.

### Ziffern für Hausbesuche

Was bundesweit gilt (EBM, GOÄ), liegt in `core/ziffern/<gültig ab>.json`. Die Regeln der KV und der Hausarztverträge kommen als Zusatzinhalt `basis/ziffern/<gültig ab>.json` mit demselben Datum. Fehlen sie, rechnet die Basis nur mit EBM und GOÄ und sagt, wo man sie lädt.

```json
{ "format": "praxisherz-ziffern", "version": 1, "gueltig_ab": "2027-01-01", "geprueft": "2026-12-28", "stand": "Beispiel",
  "quellen": {"BSP": "Merkblatt der KV"},
  "nie": {"09999": "Setzt die KV zu."},
  "zonen": {"land": "BY", "stand": "01.01.2027", "quelle": "Merkblatt der KV", "kvb": [[3000, "Z1"], [null, "Z2"]], "hzv": [[4000, "A"], [null, "B"]]},
  "regeln": [
    {"system": "ebm", "land": "BY", "ziffer": "9039", "name": "Weg", "grund": "Beispiel", "wenn": {"von": "arzt"}, "vor": true, "quelle": "BSP"},
    {"system": ["hzv-aok"], "ziffer": "9001", "name": "Besuch", "grund": "Beispiel", "wenn": {"von": "arzt"}, "cent": 100, "vor": true, "quelle": "BSP"}
  ] }
```

- `regeln`: aufgebaut wie in `core/ziffern`. Eine Regel der KV trägt `land` (derzeit nur `BY`) und gilt nur für `ebm`. Sie zählt nur, wenn das Bundesland der Praxis (Praxis → Öffnungszeiten, Feiertage) dazu passt; dasselbe gilt für `zonen`. Ist keines eingestellt, zählt, was geladen ist. Alle anderen gelten nur für Hausarztverträge (`hzv-…`). Stimmt eine Regel nicht, wird die ganze Datei übergangen.
- Hat eine Regel der KV dieselbe Ziffer, Art und Gruppe, denselben Rang und dieselbe Bedingung wie eine bundesweite, tritt sie an deren Stelle. Sonst kommt sie dazu.
- `nie` (freiwillig): Ziffern, die nie eingetragen werden, mit Grund.
- `zonen` (freiwillig): Zonen nach Luftlinie. Je Stufe die Obergrenze in Metern, die noch dazugehört, und der Name; die letzte hat `null`. Die Stufen der GOÄ stehen fest im Programm. Ohne `zonen` zeigt die Basis nur die Kilometer.
- Vor dem Wechsel auf diese Trennung hebt `install.sh` die früher mitgelieferten Regeln auf (`/var/lib/praxisherz/lizenz/zusatz-bestand`), die der KV in einem eigenen Ordner. Was im Geladenen fehlt, kommt weiter von dort.

## 11. Andere Fachrichtung

Der Aufbau bleibt gleich, nur `fach` ändert sich, zum Beispiel `["gynaekologie"]`. Neu zu schreiben sind das Bundespaket mit den Kapiteln des EBM für dieses Fach und das KV-Paket. Gilt eine Regel für mehrere Fächer, werden sie in der Liste genannt: `["hausarzt", "kinderarzt"]`.

## Haftung

**Ohne Gewähr auf Richtigkeit und Aktualität. Keine Haftung für eventuelle Schäden.**

Die Hinweise sind Fragen und ersetzen keine Prüfung. Verantwortlich für die Abrechnung bleibt der Arzt oder die Ärztin.
