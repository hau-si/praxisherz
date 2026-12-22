package main

// Anruf am Telefon dieses Arbeitsplatzes (Wunsch des Nutzers 14.12.2026): Klingelt das Telefon, das in Praxisherz zu diesem PC gehört,
// und passt die Nummer zu einem bis drei Patienten, meldet Praxisherz das bei der Abfrage (/agent/abholen, Feld „anruf“). Der Dienst legt
// für das Symbol anruf.json ab (nur Kennung und Anzeigetexte, nie die GDT-Sätze); ein Klick im Fenster des Symbols legt
// anstoss/akte ab („<Kennung> <Nr>“), und der Dienst schreibt den GDT-Satz dieses Patienten wie bei „Akte öffnen“.
// „In Praxisherz öffnen“ läuft nicht über den Dienst: Das Fenster fragt das Telefon-Modul mit Kennung und Stelle (telAuftrag, fenster.go).
// Bei mehr als drei passenden Patienten oder unbekannter Nummer meldet Praxisherz nichts.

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

// AnrufMax: höchstens so viele Patienten zur Auswahl (gleich Arbeitsplaetze::ANRUF_MAX der Basis).
const AnrufMax = 3

// anrufNachlauf: So lange nach dem Ende des Anrufs öffnet ein später Klick noch die Akte.
const anrufNachlauf = 2 * time.Minute

var anrufKennungRe = regexp.MustCompile(`^[0-9a-f]{16}$`)

// AnrufPatient: Anzeigetext („Mustermann, Max · geb. 01.02.1960“) und fertiger GDT-Satz aus Praxisherz.
type AnrufPatient struct {
	Text string `json:"text"`
	GDT  string `json:"gdt"`
}

// Anruf: Meldung aus Praxisherz.
type Anruf struct {
	Kennung   string         `json:"kennung"`
	Titel     string         `json:"titel"`
	Patienten []AnrufPatient `json:"patienten"`
	// Praxisherz: Der Server kennt „In Praxisherz öffnen“; nur dann darf ein GDT-Satz fehlen (Patient ohne Patientennummer).
	Praxisherz bool `json:"praxisherz"`
}

// AnrufAnzeige: was das Symbol liest (anruf.json).
type AnrufAnzeige struct {
	Kennung   string   `json:"kennung"`
	Titel     string   `json:"titel"`
	Patienten []string `json:"patienten"`
	T2med     []bool   `json:"t2med"` // je Patient: „In T2med öffnen“ geht
	// Praxisherz: „In Praxisherz öffnen“ anbieten
	Praxisherz bool `json:"praxisherz"`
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
	if a == nil || !anrufKennungRe.MatchString(a.Kennung) || !anzeigeText(a.Titel, 120) || len(a.Patienten) == 0 || len(a.Patienten) > AnrufMax {
		return false
	}
	for _, p := range a.Patienten {
		if !anzeigeText(p.Text, 120) || (p.GDT == "" && !a.Praxisherz) || len(p.GDT) > 4096 || !istASCII(p.GDT) {
			return false
		}
	}
	return true
}

func (a *Anruf) anzeige() AnrufAnzeige {
	v := AnrufAnzeige{Kennung: a.Kennung, Titel: a.Titel, Praxisherz: a.Praxisherz}
	for _, p := range a.Patienten {
		v.Patienten = append(v.Patienten, p.Text)
		v.T2med = append(v.T2med, p.GDT != "")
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
	if err != nil || len(data) > 16384 || json.Unmarshal(data, &v) != nil || !anrufKennungRe.MatchString(v.Kennung) || len(v.Patienten) == 0 || len(v.Patienten) > AnrufMax {
		return AnrufAnzeige{}, false
	}
	return v, true
}

// AnrufTeil: Text oder Knopf im Fenster „Anruf“ (Punkte vor der Skalierung; gezeichnet in anruf_windows.go).
type AnrufTeil struct {
	Art        string // titel | text | knopf
	X, Y, W, H float64
	Text       string
	Aktion     string // akte | praxisherz | zu
	Nr         int
}

const anrufWeite = 380

// AnrufTeile: je Patient der Name und darunter die beiden Knöpfe; liefert auch die Höhe des Inhalts.
func AnrufTeile(a AnrufAnzeige) ([]AnrufTeil, float64) {
	const rand = 14.0
	t := []AnrufTeil{{Art: "titel", X: rand, Y: rand, W: anrufWeite - 2*rand, H: 24, Text: a.Titel}}
	y := rand + 32
	for i, p := range a.Patienten {
		name, geburt := nameGeburt(p)
		breit := anrufWeite - 2*rand
		if geburt != "" { // eigenes Feld: ein langer Name darf das Geburtsdatum nicht verdrängen
			breit -= 138
			t = append(t, AnrufTeil{Art: "text", X: rand + breit + 8, Y: y, W: 130, H: 20, Text: "geb. " + geburt})
		}
		t = append(t, AnrufTeil{Art: "text", X: rand, Y: y, W: breit, H: 20, Text: name})
		y += 24
		x := rand
		knopf := func(text, aktion string) {
			t = append(t, AnrufTeil{Art: "knopf", X: x, Y: y, W: 170, H: 34, Text: text, Aktion: aktion, Nr: i})
			x += 170 + 8
		}
		if i >= len(a.T2med) || a.T2med[i] {
			knopf(knopfT2med, "akte")
		}
		if a.Praxisherz {
			knopf(knopfPraxisherz, "praxisherz")
		}
		y += 34 + 12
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
	if err != nil || nr < 0 || nr >= AnrufMax {
		return "", 0, false
	}
	return teile[0], nr, true
}
