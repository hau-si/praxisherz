package main

// Anruf am Telefon dieses Arbeitsplatzes (Wunsch des Nutzers 14.12.2026): Klingelt das Telefon, das in Praxisherz zu diesem PC gehört,
// und passt die Nummer zu einem bis drei Patienten, meldet Praxisherz das bei der Abfrage (/agent/abholen, Feld „anruf“). Der Dienst legt
// für das Symbol anruf.json ab (nur Kennung und Anzeigetexte, nie die GDT-Sätze); ein Klick im Fenster des Symbols legt
// anstoss/akte ab („<Kennung> <Nr>“), und der Dienst schreibt den GDT-Satz dieses Patienten wie bei „Akte öffnen“.
// „In Praxisherz öffnen“ läuft nicht über den Dienst: Das Fenster fragt das Telefon-Modul mit Kennung und Stelle (telAuftrag, fenster.go).
// Mehr als drei passende Patienten: „Alle anzeigen“ öffnet eine Liste mit Suchfeld (anrufliste.go). Dann kommt kein GDT-Satz mit (server),
// auch „In T2med öffnen“ fragt das Telefon-Modul mit Kennung und Stelle.
// Steht am Platz ein Tischtelefon, meldet Praxisherz dazu dessen Lage (telefon): Annehmen, Ablehnen und Auflegen gehen ebenfalls über das
// Telefon-Modul (telLeitung). Das Fenster kommt dann auch bei unbekannter Nummer, wenn „Annehmen“ für dieses Telefon eingeschaltet ist.

import (
	"encoding/json"
	"fmt"
	"os"
	"path/filepath"
	"regexp"
	"strconv"
	"strings"
	"time"
	"unicode"
	"unicode/utf8"
)

const (
	// AnrufMax: höchstens so viele Patienten in der Liste (gleich Arbeitsplaetze::ANRUF_LISTE der Basis).
	AnrufMax = 50
	// AnrufDirekt: so viele stehen gleich mit ihren Knöpfen da und haben ihren GDT-Satz dabei (gleich ANRUF_MAX der Basis).
	AnrufDirekt = 3
)

// anrufNachlauf: So lange nach dem Ende des Anrufs öffnet ein später Klick noch die Akte.
const anrufNachlauf = 2 * time.Minute

var anrufKennungRe = regexp.MustCompile(`^[0-9a-f]{16}$`)

// AnrufPatient: Anzeigetext („Mustermann, Max · geb. 01.02.1960“) und fertiger GDT-Satz aus Praxisherz.
type AnrufPatient struct {
	Text string `json:"text"`
	GDT  string `json:"gdt"`
	// T2med: nur in der langen Liste (Server) – „In T2med öffnen“ geht, der GDT-Satz kommt erst nach dem Klick
	T2med bool `json:"t2med"`
}

// AnrufTelefon: Tischtelefon dieses Platzes.
type AnrufTelefon struct {
	Lage     string `json:"lage"`     // klingelt | gespraech
	Annehmen bool   `json:"annehmen"` // „Annehmen“ ist für dieses Telefon eingeschaltet
}

// Anruf: Meldung aus Praxisherz.
type Anruf struct {
	Kennung   string         `json:"kennung"`
	Titel     string         `json:"titel"`
	Patienten []AnrufPatient `json:"patienten"`
	// Praxisherz: Der Server kennt „In Praxisherz öffnen“; nur dann darf ein GDT-Satz fehlen (Patient ohne Patientennummer).
	Praxisherz bool          `json:"praxisherz"`
	Server     bool          `json:"server"` // lange Liste: Klicks gehen über das Telefon-Modul
	Telefon    *AnrufTelefon `json:"telefon"`
	// Zeile: kleiner Satz im Fenster. Ohne Telefon wartet der Anrufer in der Warteschlange, hier klingelt noch nichts; mit Telefon nennt er einen weiteren.
	Zeile string `json:"zeile"`
}

// AnrufAnzeige: was das Symbol liest (anruf.json).
type AnrufAnzeige struct {
	Kennung   string   `json:"kennung"`
	Titel     string   `json:"titel"`
	Patienten []string `json:"patienten"`
	T2med     []bool   `json:"t2med"` // je Patient: „In T2med öffnen“ geht
	// Praxisherz: „In Praxisherz öffnen“ anbieten
	Praxisherz bool          `json:"praxisherz"`
	Server     bool          `json:"server"`
	Telefon    *AnrufTelefon `json:"telefon,omitempty"`
	Zeile      string        `json:"zeile,omitempty"`
}

func anzeigeText(s string, max int) bool {
	if s == "" || !utf8.ValidString(s) || utf8.RuneCountInString(s) > max {
		return false
	}
	for _, r := range s {
		if unicode.IsControl(r) {
			return false
		}
	}
	return true
}

// Gueltig prüft die Meldung, bevor sie angezeigt wird.
func (a *Anruf) Gueltig() bool {
	if a == nil || !anrufKennungRe.MatchString(a.Kennung) || !anzeigeText(a.Titel, 120) || len(a.Patienten) > AnrufMax || (len(a.Patienten) > AnrufDirekt && !a.Server) || (len(a.Patienten) == 0 && a.Telefon == nil && a.Zeile == "") || (a.Zeile != "" && !anzeigeText(a.Zeile, 120)) {
		return false
	}
	if a.Telefon != nil && a.Telefon.Lage != "klingelt" && a.Telefon.Lage != "gespraech" {
		return false
	}
	for _, p := range a.Patienten {
		if !anzeigeText(p.Text, 120) || (p.GDT == "" && !a.Praxisherz && !a.Server) || len(p.GDT) > 4096 || !istASCII(p.GDT) {
			return false
		}
	}
	return true
}

func (a *Anruf) anzeige() AnrufAnzeige {
	v := AnrufAnzeige{Kennung: a.Kennung, Titel: a.Titel, Patienten: []string{}, T2med: []bool{}, Praxisherz: a.Praxisherz, Server: a.Server, Telefon: a.Telefon, Zeile: a.Zeile}
	for _, p := range a.Patienten {
		v.Patienten = append(v.Patienten, p.Text)
		v.T2med = append(v.T2med, p.GDT != "" || (a.Server && p.T2med))
	}
	return v
}

// WartetNur: Dieser Anrufer steht in der Warteschlange, hier klingelt sein Anruf (noch) nicht.
func (v AnrufAnzeige) WartetNur() bool { return v.Zeile != "" && v.Telefon == nil }

// WartetZeile: Zeile neben einem anderen Gespräch an diesem Rechner. Gleich in symbol-linux.py (anruf_wartet) und symbol-macos.js (anrufWartet).
func (v AnrufAnzeige) WartetZeile() string {
	if !v.WartetNur() {
		return v.Zeile
	}
	if len(v.Patienten) == 1 {
		name, _ := nameGeburt(v.Patienten[0])
		return "Wartet: " + name
	}
	return "Wartet: " + strings.TrimPrefix(strings.TrimPrefix(v.Titel, "Anruf von "), "Anruf – ")
}

func anrufDatei(ordner string) string { return filepath.Join(ordner, "anruf.json") }

// anrufMelden: anruf.json für das Symbol schreiben bzw. entfernen (nil).
func anrufMelden(ordner string, a *Anruf) error {
	if a == nil {
		err := os.Remove(anrufDatei(ordner))
		if os.IsNotExist(err) {
			return nil
		}
		return err
	}
	data, _ := json.Marshal(a.anzeige())
	return schreibeAtomar(anrufDatei(ordner), data, 0o644)
}

// AnrufLesen: für das Symbol; ok=false, wenn gerade kein Anruf angezeigt werden soll.
func AnrufLesen(ordner string) (AnrufAnzeige, bool) {
	var v AnrufAnzeige
	data, err := os.ReadFile(anrufDatei(ordner))
	if err != nil || len(data) > 65536 || json.Unmarshal(data, &v) != nil || !anrufKennungRe.MatchString(v.Kennung) || (len(v.Patienten) == 0 && v.Telefon == nil && v.Zeile == "") || len(v.Patienten) > AnrufMax {
		return AnrufAnzeige{}, false
	}
	return v, true
}

// AnrufTeil: Text oder Knopf im Fenster „Anruf“ (Punkte vor der Skalierung; gezeichnet in anruf_windows.go).
type AnrufTeil struct {
	Art        string // titel | text | klein | satz | meldung | knopf | rund | linie | feld | liste
	X, Y, W, H float64
	Text       string // rund: was der Knopf tut (steht da, solange die Maus darauf zeigt)
	Symbol     string // rund: hoerer | auflegen | mikro | pause | verbinden | tasten | herz | zu
	Grund      uint32 // rund: Farbe der Fläche (0xRRGGBB)
	Farbe      uint32 // rund: Farbe des Zeichens
	Rand       bool   // rund: weiße Fläche mit dünnem Rand
	An         bool   // rund: gerade eingeschaltet (Stumm, Halten, aufgeklappt)
	Aktion     string // akte | praxisherz | annehmen | ablehnen | auflegen | alle | zu; Telefon im Agent: ton | klappen | weiter
	Nr         int    // Stelle des Patienten; -1 = der in der Liste gewählte
	Befehl     TonBefehl
}

// Fenster „Anruf“ (Wahl des Nutzers 23.12.2026: Entwurf A, schmale Karte mit runden Symbolen): so breit wie das Fenster am Symbol.
// Gleich in symbol-linux.py (ANRUF_BREITE) und symbol-macos.js (ANRUF_B).
const (
	anrufWeite = 264
	anrufRand  = 12.0
	anrufRund  = 36.0 // Knöpfe des Gesprächs
	anrufHerz  = 28.0 // Herzen am Patienten
)

// anrufRundTeil: runder Knopf mit Zeichen. stil: gruen | rot | an | herzrot | herzgruen | ” (weiß mit Rand).
func anrufRundTeil(x, y, gr float64, symbol, titel, stil, aktion string, nr int) AnrufTeil {
	k := AnrufTeil{Art: "rund", X: x, Y: y, W: gr, H: gr, Text: titel, Symbol: symbol, Grund: fWeiss, Farbe: 0x315f53, Rand: true, Aktion: aktion, Nr: nr}
	switch stil {
	case "gruen":
		k.Grund, k.Farbe, k.Rand = fGruen, fWeiss, false
	case "rot":
		k.Grund, k.Farbe, k.Rand = fHerzRot, fWeiss, false
	case "an":
		k.Grund, k.Farbe, k.An = 0xdcebe5, fGruen, true
	case "herzrot":
		k.Farbe = fHerzRot
	case "herzgruen":
		k.Farbe = fHerzGruen
	}
	return k
}

// AnrufTeile: Name, darunter die runden Knöpfe des Tischtelefons, dann je Patient eine Zeile mit den beiden Herzen (rot = T2med, grün =
// Praxisherz); bei mehr als dreien drei und „Alle anzeigen“ bzw. (alle) Suchfeld und Liste. Liefert auch die Höhe des Inhalts.
func AnrufTeile(a AnrufAnzeige, alle bool) ([]AnrufTeil, float64) {
	const rand = anrufRand
	t := []AnrufTeil{{Art: "titel", X: rand, Y: rand, W: anrufWeite - 2*rand - 30, H: 22, Text: a.Titel},
		anrufRundTeil(anrufWeite-rand-24, rand-2, 24, "zu", "Schließen", "", "zu", 0)}
	y := rand + 30
	if a.Zeile != "" {
		t = append(t, AnrufTeil{Art: "klein", X: rand, Y: rand + 23, W: anrufWeite - 2*rand, H: 18, Text: a.Zeile})
		y += 18
	}
	if a.Telefon != nil {
		x := rand
		knopf := func(symbol, titel, stil, aktion string) {
			t = append(t, anrufRundTeil(x, y, anrufRund, symbol, titel, stil, aktion, 0))
			x += anrufRund + 8
		}
		switch {
		case a.Telefon.Lage == "gespraech":
			knopf("auflegen", "Auflegen", "rot", "auflegen")
		case a.Telefon.Annehmen:
			knopf("hoerer", "Annehmen", "gruen", "annehmen")
			knopf("auflegen", "Ablehnen", "rot", "ablehnen")
		default:
			knopf("auflegen", "Ablehnen", "rot", "ablehnen")
			t = append(t, AnrufTeil{Art: "klein", X: x + 2, Y: y + 9, W: anrufWeite - rand - x - 2, H: 18, Text: "Am Telefon abheben."})
		}
		y += anrufRund + 10
	}
	rest, h := anrufPatienten(a, alle, y)
	return append(t, rest...), h
}

// anrufPatienten: die Zeilen der Patienten ab y; liefert auch die Höhe des ganzen Inhalts.
func anrufPatienten(a AnrufAnzeige, alle bool, y float64) ([]AnrufTeil, float64) {
	const rand = anrufRand
	var t []AnrufTeil
	breit := anrufWeite - 2*rand
	herzen := func(y, gr float64, nr int, t2med bool) {
		if t2med {
			t = append(t, anrufRundTeil(anrufWeite-rand-2*gr-4, y, gr, "herz", knopfT2med, "herzrot", "akte", nr))
		}
		if a.Praxisherz {
			t = append(t, anrufRundTeil(anrufWeite-rand-gr, y, gr, "herz", knopfPraxisherz, "herzgruen", "praxisherz", nr))
		}
	}
	alle = alle && len(a.Patienten) > AnrufDirekt
	if alle {
		t = append(t, AnrufTeil{Art: "linie", X: 0, Y: y, W: anrufWeite, H: 1}, AnrufTeil{Art: "klein", X: rand, Y: y + 8, W: breit, H: 18, Text: "Name oder Geburtsdatum"},
			AnrufTeil{Art: "feld", X: rand, Y: y + 28, W: breit, H: 26}, AnrufTeil{Art: "liste", X: rand, Y: y + 60, W: breit, H: 180})
		y += 60 + 180 + 8
		t = append(t, AnrufTeil{Art: "klein", X: rand, Y: y + 9, W: breit - 2*anrufRund - 12, H: 18, Text: "Gewählten öffnen"})
		herzen(y, anrufRund, -1, true)
		return t, y + anrufRund + rand
	}
	for i, p := range a.Patienten {
		if i >= AnrufDirekt {
			break
		}
		name, geburt := nameGeburt(p)
		links := breit - 2*anrufHerz - 12
		t = append(t, AnrufTeil{Art: "linie", X: 0, Y: y, W: anrufWeite, H: 1})
		if geburt != "" { // eigene Zeile: ein langer Name darf das Geburtsdatum nicht verdrängen
			t = append(t, AnrufTeil{Art: "text", X: rand, Y: y + 5, W: links, H: 18, Text: name}, AnrufTeil{Art: "klein", X: rand, Y: y + 23, W: links, H: 16, Text: "geb. " + geburt})
		} else {
			t = append(t, AnrufTeil{Art: "text", X: rand, Y: y + 12, W: links, H: 18, Text: name})
		}
		herzen(y+7, anrufHerz, i, i >= len(a.T2med) || a.T2med[i])
		y += 42
	}
	if n := len(a.Patienten); n > AnrufDirekt {
		t = append(t, AnrufTeil{Art: "linie", X: 0, Y: y, W: anrufWeite, H: 1},
			AnrufTeil{Art: "knopf", X: rand, Y: y + 8, W: 160, H: 26, Text: fmt.Sprintf("Alle anzeigen (%d)", n), Aktion: "alle"})
		y += 8 + 26
	}
	return t, y + rand - 4
}

func anrufWahlDatei(ordner string) string { return filepath.Join(ordner, "anstoss", "akte") }

// AnrufWahlSchreiben: Klick im Fenster des Symbols (nr ab 0).
func AnrufWahlSchreiben(ordner, kennung string, nr int) error {
	if err := os.MkdirAll(filepath.Join(ordner, "anstoss"), 0o775); err != nil {
		return err
	}
	return os.WriteFile(anrufWahlDatei(ordner), []byte(fmt.Sprintf("%s %d", kennung, nr)), 0o664)
}

// anrufWahlLesen: liest und löscht den Anstoß; ok=false ohne gültigen Inhalt.
func anrufWahlLesen(ordner string) (string, int, bool) {
	datei := anrufWahlDatei(ordner)
	if _, err := os.Lstat(datei); err != nil {
		return "", 0, false
	}
	data, err := os.ReadFile(datei)
	_ = os.Remove(datei)
	if err != nil || len(data) > 64 {
		return "", 0, false
	}
	teile := strings.Fields(string(data))
	if len(teile) != 2 || !anrufKennungRe.MatchString(teile[0]) {
		return "", 0, false
	}
	nr, err := strconv.Atoi(teile[1])
	if err != nil || nr < 0 || nr >= AnrufDirekt {
		return "", 0, false
	}
	return teile[0], nr, true
}
