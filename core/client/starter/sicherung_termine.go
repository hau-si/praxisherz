package main

// Freiwillige Teile der Lieferungen: Pins („verzeichnis“) und der nächste Termin („hinweise“). Namen von Pins und Terminarten gehen nur für die Auswahl in Praxisherz mit
// und nur, wenn sie bei mindestens sAbZahl Patienten bzw. Terminen vorkommen: Was nur einmal vorkommt, könnte ein Name sein.

import (
	"bytes"
	"cmp"
	"regexp"
	"slices"
	"strings"
)

const sAbZahl = 5

var sKurzRe = regexp.MustCompile(`^[0-9a-f]{16}$`)

// sWahlName: ein Eintrag der Auswahl
type sWahlName struct {
	K    string `json:"k"`
	Name string `json:"name"`
	N    int64  `json:"n"`
}

func sNachName(l []sWahlName) []sWahlName {
	slices.SortFunc(l, func(a, b sWahlName) int { return cmp.Or(strings.Compare(a.Name, b.Name), strings.Compare(a.K, b.K)) })
	return l[:min(len(l), 200)]
}

// ---- Pins ----

type sPinZeile struct{ patient, pin int32 }

type sPins struct {
	wahl   []string // gewählte Kennungen, geordnet
	k      []string
	name   []string
	an     []bool // gewählt
	traegt map[sPinZeile]bool
	ja     map[int32]bool
}

func (s *sPins) gewaehlt(p int32) bool { return s != nil && s.ja[p] }

func pinText(w *[]string) string {
	if w == nil {
		return ""
	}
	return "|" + strings.Join(*w, ",")
}

// pinsLesen: nil = nicht gefragt oder nicht in der Zuordnung. Ein entfernter Pin steht nicht mehr in der Zeile; ein Enddatum gibt es nicht.
func (r *sRechner) pinsLesen(wahl *[]string) (*sPins, error) {
	if wahl == nil || r.z.Tabellen["pin"] == nil || r.z.Tabellen["kartei_pin"] == nil {
		return nil, nil
	}
	s := &sPins{wahl: []string{}, traegt: map[sPinZeile]bool{}, ja: map[int32]bool{}}
	for _, k := range *wahl {
		if sKurzRe.MatchString(k) && !slices.Contains(s.wahl, k) && len(s.wahl) < 40 {
			s.wahl = append(s.wahl, k)
		}
	}
	slices.Sort(s.wahl)
	nr := map[string]int32{}
	if err := r.lesen("pin", "id name", func(z *sZeile) {
		id := z.text(0)
		if _, da := nr[id]; da || id == "" {
			return
		}
		k := pruef16([]byte(id))
		nr[id] = int32(len(s.k))
		s.k, s.name, s.an = append(s.k, k), append(s.name, saubererText(z.text(1), 64)), append(s.an, slices.Contains(s.wahl, k))
	}); err != nil {
		return nil, err
	}
	// Die Kartei hat Millionen Zeilen: Nur, was einen Pin trägt, bleibt im Speicher.
	return s, r.lesen("kartei_pin", "patient pins", func(z *sZeile) {
		b := z.b(1)
		if len(b) < 3 {
			return
		}
		k, da := kennungAus(z.b(0))
		p, bekannt := r.patient[k]
		if !da || !bekannt {
			return
		}
		sListe(b, func(id string) {
			if n, da := nr[id]; da {
				s.traegt[sPinZeile{p, n}] = true
				if s.an[n] {
					s.ja[p] = true
				}
			}
		})
	})
}

func (s *sPins) liste(n *sNummern) []sWahlName {
	zahl := make([]int64, len(s.k))
	for t := range s.traegt {
		if n.nr[t.patient] > 0 {
			zahl[t.pin]++
		}
	}
	l := []sWahlName{}
	for i, k := range s.k {
		if zahl[i] >= sAbZahl && s.name[i] != "" {
			l = append(l, sWahlName{k, s.name[i], zahl[i]})
		}
	}
	return sNachName(l)
}

// sListe: Einträge eines Listenfelds der Ausgabe ({a,b,"c d"})
func sListe(b []byte, fn func(string)) {
	if len(b) < 3 || b[0] != '{' || b[len(b)-1] != '}' {
		return
	}
	b = b[1 : len(b)-1]
	if bytes.IndexByte(b, '"') < 0 && bytes.IndexByte(b, '\\') < 0 {
		for _, x := range bytes.Split(b, []byte(",")) {
			if string(x) != "NULL" {
				fn(string(x))
			}
		}
		return
	}
	var x []byte
	in, war := false, false
	ende := func() {
		if war || string(x) != "NULL" {
			fn(string(x))
		}
		x, war = nil, false
	}
	s := sEntschluesselt(b)
	for i := 0; i < len(s); i++ {
		switch c := s[i]; {
		case c == '\\' && i+1 < len(s):
			i++
			x = append(x, s[i])
		case c == '"':
			in, war = !in, true
		case c == ',' && !in:
			ende()
		default:
			x = append(x, c)
		}
	}
	ende()
}

// ---- Nächster Termin ----

type hTerminart struct {
	k, name string
	aus     bool
	n       int64
}
type hTerminarten struct{ je map[sKennung]*hTerminart }

func (a *hTerminarten) liste() []sWahlName {
	l := []sWahlName{}
	for _, x := range a.je {
		if x.n >= sAbZahl && x.name != "" {
			l = append(l, sWahlName{x.k, x.name, x.n})
		}
	}
	return sNachName(l)
}

func (r *hRechner) terminartenLesen() error {
	if r.h.Termine == nil {
		return nil
	}
	r.arten, r.naechster = &hTerminarten{je: map[sKennung]*hTerminart{}}, map[int32]int32{}
	if r.z.Tabellen["terminart"] == nil {
		return nil
	}
	return r.lesen("terminart", "id name", func(z *sZeile) {
		if id, da := kennungAus(z.b(0)); da {
			k := pruef16(z.b(0))
			r.arten.je[id] = &hTerminart{k: k, name: saubererText(z.text(1), 64), aus: slices.Contains(r.h.Termine.Aus, k)}
		}
	})
}

// terminDazu merkt je Patient nur den Tag des nächsten Termins ab morgen; ein abgesagter Termin steht nicht mehr in der Sicherung.
func (r *hRechner) terminDazu(p, tag int32, art []byte) {
	if r.arten == nil {
		return
	}
	if k, da := kennungAus(art); da {
		if a := r.arten.je[k]; a != nil {
			a.n++
			if a.aus {
				return
			}
		}
	}
	if tag > r.heute && tag < 2100_00_00 && (r.naechster[p] == 0 || tag < r.naechster[p]) {
		r.naechster[p] = tag
	}
}
