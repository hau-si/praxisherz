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
	if a == nil || !anrufKennungRe.MatchString(a.Kennung) || !anzeigeText(a.Titel, 120) || len(a.Patienten) > AnrufMax || (len(a.Patienten) > AnrufDirekt && !a.Server) || (len(a.Patienten) == 0 && a.Telefon == nil) {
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
	v := AnrufAnzeige{Kennung: a.Kennung, Titel: a.Titel, Patienten: []string{}, T2med: []bool{}, Praxisherz: a.Praxisherz, Server: a.Server, Telefon: a.Telefon}
	for _, p := range a.Patienten {
		v.Patienten = append(v.Patienten, p.Text)
		v.T2med = append(v.T2med, p.GDT != "" || (a.Server && p.T2med))
	}
	return v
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
	if err != nil || len(data) > 65536 || json.Unmarshal(data, &v) != nil || !anrufKennungRe.MatchString(v.Kennung) || (len(v.Patienten) == 0 && v.Telefon == nil) || len(v.Patienten) > AnrufMax {
		return AnrufAnzeige{}, false
	}
	return v, true
}

// AnrufTeil: Text oder Knopf im Fenster „Anruf“ (Punkte vor der Skalierung; gezeichnet in anruf_windows.go).
type AnrufTeil struct {
	Art        string // titel | text | satz | meldung | knopf | feld | liste
	X, Y, W, H float64
	Text       string
	Aktion     string // akte | praxisherz | annehmen | ablehnen | auflegen | alle | zu; Telefon im Agent: ton | klappen | weiter
	Nr         int    // Stelle des Patienten; -1 = der in der Liste gewählte
	Befehl     TonBefehl
}

const anrufWeite = 380

// AnrufTeile: oben die Knöpfe des Tischtelefons, dann je Patient der Name und darunter die beiden Knöpfe; bei mehr als dreien drei und
// „Alle anzeigen“ bzw. (alle) Suchfeld und Liste mit einem Knopfpaar. Liefert auch die Höhe des Inhalts.
func AnrufTeile(a AnrufAnzeige, alle bool) ([]AnrufTeil, float64) {
	const rand = 14.0
	t := []AnrufTeil{{Art: "titel", X: rand, Y: rand, W: anrufWeite - 2*rand, H: 24, Text: a.Titel}}
	y := rand + 32
	x := rand
	knopf := func(text, aktion string, nr int) {
		t = append(t, AnrufTeil{Art: "knopf", X: x, Y: y, W: 170, H: 34, Text: text, Aktion: aktion, Nr: nr})
		x += 170 + 8
	}
	if a.Telefon != nil {
		switch {
		case a.Telefon.Lage == "gespraech":
			knopf("Auflegen", "auflegen", 0)
		case a.Telefon.Annehmen:
			knopf("Annehmen", "annehmen", 0)
			knopf("Ablehnen", "ablehnen", 0)
		default:
			knopf("Ablehnen", "ablehnen", 0)
			t = append(t, AnrufTeil{Art: "text", X: x, Y: y + 8, W: anrufWeite - rand - x, H: 20, Text: "Am Telefon abheben."})
		}
		y += 34 + 14
	}
	alle = alle && len(a.Patienten) > AnrufDirekt
	if alle {
		breit := anrufWeite - 2*rand
		t = append(t, AnrufTeil{Art: "text", X: rand, Y: y, W: breit, H: 20, Text: "Name oder Geburtsdatum"},
			AnrufTeil{Art: "feld", X: rand, Y: y + 22, W: breit, H: 28}, AnrufTeil{Art: "liste", X: rand, Y: y + 56, W: breit, H: 220})
		x, y = rand, y+56+220+8
		knopf(knopfT2med, "akte", -1)
		if a.Praxisherz {
			knopf(knopfPraxisherz, "praxisherz", -1)
		}
		y += 34 + 12
	}
	for i, p := range a.Patienten {
		if alle || i >= AnrufDirekt {
			break
		}
		name, geburt := nameGeburt(p)
		breit := anrufWeite - 2*rand
		if geburt != "" { // eigenes Feld: ein langer Name darf das Geburtsdatum nicht verdrängen
			breit -= 138
			t = append(t, AnrufTeil{Art: "text", X: rand + breit + 8, Y: y, W: 130, H: 20, Text: "geb. " + geburt})
		}
		t = append(t, AnrufTeil{Art: "text", X: rand, Y: y, W: breit, H: 20, Text: name})
		y += 24
		x = rand
		if i >= len(a.T2med) || a.T2med[i] {
			knopf(knopfT2med, "akte", i)
		}
		if a.Praxisherz {
			knopf(knopfPraxisherz, "praxisherz", i)
		}
		y += 34 + 12
	}
	if n := len(a.Patienten); n > AnrufDirekt && !alle {
		t = append(t, AnrufTeil{Art: "knopf", X: rand, Y: y, W: 170, H: 30, Text: fmt.Sprintf("Alle anzeigen (%d)", n), Aktion: "alle"})
	}
	t = append(t, AnrufTeil{Art: "knopf", X: anrufWeite - rand - 110, Y: y, W: 110, H: 30, Text: "Schließen", Aktion: "zu"})
	return t, y + 30 + rand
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
