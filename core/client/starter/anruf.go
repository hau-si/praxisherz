package main

// Anruf am Telefon dieses Arbeitsplatzes (Wunsch des Nutzers 14.12.2026): Klingelt das Telefon, das in Praxisherz zu diesem PC gehört,
// und passt die Nummer zu einem bis drei Patienten, meldet Praxisherz das bei der Abfrage (/agent/abholen, Feld „anruf“). Der Dienst legt
// für das Symbol anruf.json ab (nur Kennung und Anzeigetexte, nie die GDT-Sätze); ein Klick im Fenster des Symbols legt
// anstoss/akte ab („<Kennung> <Nr>“), und der Dienst schreibt den GDT-Satz dieses Patienten wie bei „Akte öffnen“.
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
}

// AnrufAnzeige: was das Symbol liest (anruf.json).
type AnrufAnzeige struct {
	Kennung   string   `json:"kennung"`
	Titel     string   `json:"titel"`
	Patienten []string `json:"patienten"`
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
		if !anzeigeText(p.Text, 120) || p.GDT == "" || len(p.GDT) > 4096 || !istASCII(p.GDT) {
			return false
		}
	}
	return true
}

func (a *Anruf) anzeige() AnrufAnzeige {
	v := AnrufAnzeige{Kennung: a.Kennung, Titel: a.Titel}
	for _, p := range a.Patienten {
		v.Patienten = append(v.Patienten, p.Text)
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
