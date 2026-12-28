package main

import (
	"cmp"
	"fmt"
	"slices"
	"strings"
	"unsafe"
)

// Welche Angaben passen nicht zur Zuordnung? Gezählt je Stelle (logischer Name der Zuordnung) und Form des Wertes (Ziffern als 9, Buchstaben
// als A) – nie der Wert selbst. Bricht das Lesen deshalb ab, stehen die häufigsten im Protokoll und im Fenster; an Praxisherz geht nur das Kennwort.

const sStellenMax = 12

// sNichtPassend: Abbruch mit sWerte und den Stellen dazu
type sNichtPassend struct{ stellen []string }

func (e *sNichtPassend) Error() string { return stellenText(sWerte.Error(), e.stellen) }
func (e *sNichtPassend) Unwrap() error { return sWerte }

func stellenText(anfang string, stellen []string) string {
	if len(stellen) == 0 {
		return anfang
	}
	return anfang + "\n\nNicht passend (Zahl × Stelle):\n" + strings.Join(stellen, "\n")
}

// wertForm: „-12.50“ → „-99.99“, „AbC1“ → „AAA9“; höchstens 24 Zeichen
func wertForm(b []byte) string {
	if b == nil {
		return "leer"
	}
	var s strings.Builder
	for i, c := range []rune(string(b)) {
		if i == 24 {
			s.WriteString("…")
			break
		}
		switch {
		case c >= '0' && c <= '9':
			s.WriteByte('9')
		case strings.ContainsRune(" .,;:+-/_*", c):
			s.WriteRune(c)
		default:
			s.WriteByte('A')
		}
	}
	return "„" + s.String() + "“"
}

// falsch zählt eine unpassende Angabe
func (r *sRechner) falsch(stelle string) {
	r.fehl++
	r.vermerken(stelle)
}

func (r *sRechner) vermerken(stelle string) {
	if r.stellen == nil {
		r.stellen = map[string]int64{}
	}
	if _, da := r.stellen[stelle]; da || len(r.stellen) < 500 {
		r.stellen[stelle]++
	}
}

// zuViele: Passt zu vieles nicht? Unglaubwürdige Quartale von Fällen zählen gegen alle Fälle (darunter sehr alte), alles andere gegen gesamt.
func (r *sRechner) zuViele(fehl, gesamt int64) bool {
	return fehl > sFehlMin && fehl*200 > gesamt || r.quartalFehl > sFehlMin && r.quartalFehl*50 > r.fallZahl
}

// falschWert: wie falsch, die Spalte ergibt sich aus der Zeile, die gerade gelesen wird
func (r *sRechner) falschWert(b []byte) {
	r.fehl++
	r.vermerkenWert(b)
}

func (r *sRechner) vermerkenWert(b []byte) {
	spalte := "?"
	if r.zeile != nil && len(b) > 0 {
		for i := range r.zeile.spalten {
			if f := r.zeile.b(i); len(f) > 0 && unsafe.SliceData(f) == unsafe.SliceData(b) && i < len(r.spalten) {
				spalte = r.spalten[i]
				break
			}
		}
	}
	r.vermerken(r.wo + "." + spalte + " " + wertForm(b))
}

// nichtPassend: der Abbruch mit den häufigsten Stellen
func (r *sRechner) nichtPassend(gesamt int64, mehr ...string) error {
	type eine struct {
		text string
		zahl int64
	}
	liste := []eine{}
	for t, n := range r.stellen {
		liste = append(liste, eine{t, n})
	}
	slices.SortFunc(liste, func(a, b eine) int {
		return cmp.Or(cmp.Compare(b.zahl, a.zahl), strings.Compare(a.text, b.text))
	})
	aus := []string{}
	for _, x := range liste[:min(len(liste), sStellenMax)] {
		aus = append(aus, fmt.Sprintf("%d × %s", x.zahl, x.text))
	}
	aus = append(aus, mehr...)
	return &sNichtPassend{append(aus, fmt.Sprintf("bei %d Angaben insgesamt", gesamt))}
}
