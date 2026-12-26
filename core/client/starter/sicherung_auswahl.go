package main

// Lieferung „verzeichnis“, Auswahl der Patienten: alle oder nur mit mindestens einer Abrechnungsziffer, auf Wunsch seit einem Tag und nur von bestimmten Ärzten.
// Wer ausgelassen wird, verlässt diesen Rechner nicht; Praxisherz erfährt nur Zahlen. Gelesen werden die Leistungen nur, wenn Praxisherz danach fragt.

import (
	"cmp"
	"encoding/json"
	"maps"
	"slices"
	"strings"
	"time"
)

const sOhneKuerzel = "-" // Leistungen ohne Arzt oder mit einem Kürzel, das keines ist (könnte ein Name sein)

// sAuswahl kommt mit dem Weg wie die Pins.
type sAuswahl struct {
	An     bool     `json:"an"`
	Seit   string   `json:"seit"`   // JJJJ-MM-TT, dieser Tag zählt mit; leer = ohne Grenze
	Aerzte []string `json:"aerzte"` // Kürzel; leer = alle
	Liste  bool     `json:"liste"`  // Kürzel mit Zahl der Patienten mitschicken
}

func (a *sAuswahl) text() string {
	if a == nil {
		return ""
	}
	b, _ := json.Marshal(a)
	return "|" + string(b)
}

// merker: womit gelesen wurde, für den Stand der Wache. Das einmalige Zählen der Kürzel ändert eine Wahl nicht.
func (a *sAuswahl) merker() string {
	switch {
	case a == nil || !a.An && !a.Liste:
		return ""
	case !a.An:
		return "liste"
	}
	b := *a
	b.Liste = false
	return b.text()
}

// tag: 0 = ohne Grenze. Unlesbares ist ein Fehler: Übergangen gingen mehr Patienten hinaus als gewünscht.
func (a *sAuswahl) tag() (int32, error) {
	for _, k := range a.Aerzte {
		if k != sOhneKuerzel && !sKuerzelRe.MatchString(k) {
			return 0, sGrenze
		}
	}
	if len(a.Aerzte) > 100 {
		return 0, sGrenze
	}
	if a.Seit == "" {
		return 0, nil
	}
	t, err := time.Parse("2006-01-02", a.Seit)
	if err != nil {
		return 0, sGrenze
	}
	return tagZahl(t), nil
}

type sKuerzelZahl struct {
	A string `json:"a"`
	N int64  `json:"n"`
}

type sAusgewaehlt struct {
	wahl    *sAuswahl
	termine bool           // gibt die Zuordnung Termine her?
	passt   map[int32]bool // mindestens eine Ziffer nach Wunsch
	je      map[int32]bool // überhaupt eine Ziffer
	immer   map[int32]bool // Fall im laufenden oder vorigen Quartal, HZV läuft, Termin steht an
	arzt    []string       // laufende Nummer → Kürzel
	wer     map[sArztPatient]bool
}
type sArztPatient struct{ arzt, patient int32 }

// auswahlLesen nach stammdaten(); nil = nicht gefragt.
func (r *sRechner) auswahlLesen(wahl *sAuswahl, teilnahme *sTeilnahmen) (*sAusgewaehlt, error) {
	if wahl == nil || !wahl.An && !wahl.Liste {
		return nil, nil
	}
	seit, err := wahl.tag()
	if err != nil {
		return nil, err
	}
	fehlVorher, stellenVorher, zeilen := r.fehl, maps.Clone(r.stellen), int64(0)
	quartaleVorher, faelleVorher := r.quartalFehl, r.fallZahl
	s := &sAusgewaehlt{wahl: wahl, termine: r.z.Tabellen["termin"] != nil, passt: map[int32]bool{}, je: map[int32]bool{}, immer: map[int32]bool{}, wer: map[sArztPatient]bool{}}

	// Erst welche Tage eine Ziffer haben, dann wem sie gehören: So bleibt von Millionen Leistungen nur eine Kennung je Tag im Speicher.
	mitZiffer := map[sKennung]struct{}{}
	if err := r.lesen("leistung", "tag ziffer", func(z *sZeile) {
		zeilen++
		if k, da := kennungAus(z.b(0)); da && strings.TrimSpace(z.text(1)) != "" {
			mitZiffer[k] = struct{}{}
		}
	}); err != nil {
		return nil, err
	}
	type fall struct{ patient, bis int32 }
	fallNr := map[sKennung]fall{}
	vorquartal := quartalVon(r.heute) - 1
	if err := r.lesen("fall", "id klasse vertrag quartal beginn", func(z *sZeile) {
		zeilen++
		k, da := kennungAus(z.b(2))
		v, bekannt := r.vertragNr[k]
		if !da || !bekannt || r.vertrag[v].patient < 0 {
			return
		}
		q := r.quartalszahl(z)
		if q >= vorquartal || q <= 0 { // ohne lesbares Quartal und ohne Beginn: im Zweifel mitnehmen
			s.immer[r.vertrag[v].patient] = true
		}
		k, _ = kennungAus(z.b(0))
		fallNr[k] = fall{r.vertrag[v].patient, min(quartalBeginn(q+1)-1, r.heute)}
	}); err != nil {
		return nil, err
	}
	nummer, arztNr := map[string]int32{}, map[sKennung]int32{}
	kuerzel := func(t string) int32 {
		if !sKuerzelRe.MatchString(t) {
			t = sOhneKuerzel
		}
		n, da := nummer[t]
		if !da {
			n = int32(len(s.arzt))
			nummer[t], s.arzt = n, append(s.arzt, t)
		}
		return n
	}
	ohne := kuerzel(sOhneKuerzel)
	if err := r.lesen("arzt", "id kuerzel", func(z *sZeile) {
		k, _ := kennungAus(z.b(0))
		arztNr[k] = kuerzel(z.text(1))
	}); err != nil {
		return nil, err
	}
	gewuenscht := make([]bool, len(s.arzt))
	for i, t := range s.arzt {
		gewuenscht[i] = len(wahl.Aerzte) == 0 || slices.Contains(wahl.Aerzte, t)
	}
	if err := r.lesen("tag", "id fall arzt zeit", func(z *sZeile) {
		zeilen++
		k, _ := kennungAus(z.b(0))
		if _, da := mitZiffer[k]; !da {
			return
		}
		k, _ = kennungAus(z.b(1))
		f, da := fallNr[k]
		if !da {
			return
		}
		tag := f.bis // ohne Tag: spätestens am Ende des Quartals
		if b := z.b(3); b != nil {
			var ok bool
			if tag, ok = sZeitTag(b); !ok {
				r.falschWert(b)
				s.immer[f.patient] = true // im Zweifel mitnehmen, nicht still auslassen
				return
			}
		}
		if tag > r.heute {
			return
		}
		a := ohne
		if k, da := kennungAus(z.b(2)); da {
			if n, bekannt := arztNr[k]; bekannt {
				a = n
			}
		}
		s.je[f.patient], s.wer[sArztPatient{a, f.patient}] = true, true
		if gewuenscht[a] && tag >= seit {
			s.passt[f.patient] = true
		}
	}); err != nil {
		return nil, err
	}
	if s.termine {
		if err := r.lesen("termin", "patient zeit", func(z *sZeile) {
			zeilen++
			k, da := kennungAus(z.b(0))
			p, bekannt := r.patient[k]
			if !da || !bekannt || z.b(1) == nil {
				return
			}
			if tag, ok := sZeitTag(z.b(1)); !ok {
				r.falschWert(z.b(1))
				s.immer[p] = true
			} else if tag >= r.heute {
				s.immer[p] = true
			}
		}); err != nil {
			return nil, err
		}
	}
	for _, p := range r.patient {
		if r.hzvLaeuft(p, teilnahme) {
			s.immer[p] = true
		}
	}
	// Eigene Grenze: Diese Tabellen haben viel mehr Zeilen als Patienten. Ohne jede Ziffer passt die Zuordnung nicht, sonst fielen alle weg.
	if fehl := r.fehl - fehlVorher; len(s.je) == 0 || r.zuViele(fehl, zeilen) {
		return nil, r.nichtPassend(zeilen, "Auswahl der Patienten")
	}
	r.fehl, r.stellen, r.quartalFehl, r.fallZahl = fehlVorher, stellenVorher, quartaleVorher, faelleVorher
	return s, nil
}

// hzvLaeuft: bestätigte Teilnahme oder, solange ihr Stand nicht klar ist, ein eigener Vertrag, der läuft oder erst beginnt. Vertretung und Abgelehntes zählen nicht.
func (r *sRechner) hzvLaeuft(p int32, teilnahme *sTeilnahmen) bool {
	if liste, ok := teilnahme.fuer(p); ok {
		return slices.ContainsFunc(liste, func(h sHzvStand) bool { return h.stand == "aktiv" || h.stand == "bestaetigt" })
	}
	return slices.ContainsFunc(teilnahme.vertrage[p], func(i int32) bool {
		v := &r.vertrag[i]
		return v.hzv >= 0 && !v.vertretung && (v.ende == 0 || v.ende >= r.heute)
	})
}

// anwenden nimmt die Ausgelassenen aus den fertigen Patienten und schreibt die Zahlen in die Lieferung.
func (s *sAusgewaehlt) anwenden(l *sLieferung, n *sNummern, fertig map[int32]json.RawMessage) {
	if s == nil {
		return
	}
	if s.wahl.Liste {
		l.zusatz("kuerzel", s.kuerzel(n))
	}
	if !s.wahl.An {
		return
	}
	var alle, weg, ohne, trotzdem int64
	for p := range fertig {
		if n.nr[p] <= 0 {
			continue
		}
		alle++
		switch {
		case s.passt[p]:
		case s.immer[p]:
			trotzdem++
		default:
			weg++
			if !s.je[p] {
				ohne++
			}
			delete(fertig, p)
		}
	}
	aerzte := append([]string{}, s.wahl.Aerzte...)
	slices.Sort(aerzte)
	l.kopf["auswahl"] = map[string]any{"seit": s.wahl.Seit, "aerzte": slices.Compact(aerzte), "alle": alle, "weg": weg, "ohne": ohne, "trotzdem": trotzdem, "termine": s.termine}
}

// kuerzel: nur ab sAbZahl Patienten
func (s *sAusgewaehlt) kuerzel(n *sNummern) []sKuerzelZahl {
	zahl := make([]int64, len(s.arzt))
	for w := range s.wer {
		if n.nr[w.patient] > 0 {
			zahl[w.arzt]++
		}
	}
	l := []sKuerzelZahl{}
	for i, k := range s.arzt {
		if zahl[i] >= sAbZahl {
			l = append(l, sKuerzelZahl{k, zahl[i]})
		}
	}
	slices.SortFunc(l, func(a, b sKuerzelZahl) int { return cmp.Or(cmp.Compare(b.N, a.N), strings.Compare(a.A, b.A)) })
	return l[:min(len(l), 100)]
}

// zusatz: Angabe nur im ersten Teil
func (l *sLieferung) zusatz(name string, wert any) {
	if l.erster == nil {
		l.erster = map[string]any{}
	}
	l.erster[name] = wert
}
