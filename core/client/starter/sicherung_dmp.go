package main

// Dokumentationen in Behandlungsprogrammen je Quartal, Teil der Summen (Feld „dmp“). Nur Zahlen, nie Patienten. Der Agent kennt keine Regel eines
// Landes: Fristen kommen aus den Vorgaben, der Abstand zur vorigen Dokumentation wird nur gezählt. Was sie wert sind, rechnet das Modul Auswertung.

import (
	"cmp"
	"errors"
	"runtime"
	"slices"
	"time"
)

// sFrist: letzter Tag, bis zu dem ein Export rechtzeitig ist. Entweder Tage nach Ende des Dokumentationsquartals oder ein Kalendertag:
// Monat 1 = erster Monat des Dokumentationsquartals, 4 = erster Monat danach.
type sFrist struct {
	ID    string `json:"id"`
	Tage  *int   `json:"tage"`
	Monat *int   `json:"monat"`
	Tag   *int   `json:"tag"`
}

type sDmpVorgabe struct {
	Fristen []sFrist `json:"fristen"`
	// Zaehlt: Fristen, nach denen eine Dokumentation für die Kasse sicher fehlt; ohne Angabe gibt es kein „abstand_versandt“
	Zaehlt *struct {
		Erst  string `json:"erst"`
		Folge string `json:"folge"`
	} `json:"zaehlt"`
}

func (d *sDmpVorgabe) gueltig() bool {
	if d.Fristen == nil || len(d.Fristen) > 8 {
		return false
	}
	da := map[string]bool{}
	in := func(n *int, von, bis int) bool { return n != nil && *n >= von && *n <= bis }
	for _, f := range d.Fristen {
		tage := in(f.Tage, 0, 366) && f.Monat == nil && f.Tag == nil
		tag := f.Tage == nil && in(f.Monat, 1, 9) && in(f.Tag, 1, 28)
		if !sGruppeRe.MatchString(f.ID) || da[f.ID] || !tage && !tag {
			return false
		}
		da[f.ID] = true
	}
	return d.Zaehlt == nil || da[d.Zaehlt.Erst] && da[d.Zaehlt.Folge]
}

func (d *sDmpVorgabe) frist(id string) *sFrist {
	return &d.Fristen[slices.IndexFunc(d.Fristen, func(f sFrist) bool { return f.ID == id })]
}

func (f *sFrist) letzterTag(q int32) int32 {
	datum := func(q int32, monat, tag int) time.Time {
		return time.Date(int(q/4), time.Month(int(q%4)*3+monat), tag, 0, 0, 0, 0, time.UTC)
	}
	if f.Tage != nil {
		return tagZahl(datum(q+1, 1, *f.Tage)) // Tag 0 = letzter Tag des Quartals
	}
	return tagZahl(datum(q, *f.Monat, *f.Tag))
}

type sFristZahl struct {
	ID    string `json:"id"`
	Erst  int64  `json:"erst"`
	Folge int64  `json:"folge"`
}

type sDmpZahl struct {
	P      string `json:"p"`
	Erst   int64  `json:"erst"`
	Folge  int64  `json:"folge"`
	Unklar int64  `json:"unklar"` // weder Erst- noch Folgedokumentation angegeben; steht in keiner anderen Zahl
	// Folgedokumentationen nach dem Abstand zur vorigen Dokumentation in Quartalen
	Abstand map[string]int64 `json:"abstand"`
	Beide   int64            `json:"beide_davor"`
	// nur, wenn die Zuordnung den Export kennt. AbstandVersandt: wie Abstand, aber eine vorige zählt nur, wenn sie rechtzeitig verschickt war oder noch werden kann
	AbstandVersandt   map[string]int64 `json:"abstand_versandt,omitempty"`
	NichtVersandt     *int64           `json:"nicht_versandt,omitempty"`
	NichtVersandtErst *int64           `json:"nicht_versandt_erst,omitempty"`
	VersandUnklar     *int64           `json:"versand_unklar,omitempty"`
	Fristen           []sFristZahl     `json:"fristen,omitempty"`
}

const (
	dArtUnklar = iota
	dFolge
	dErst
)

// Stand des Exports; ein echter Tag ist größer als beide
const (
	dNicht         = 0 // noch nicht verschickt
	dVersandUnklar = 1 // Angabe unmöglich
)

type (
	dWer struct { // ein Patient in einem Programm
		patient  sKennung
		programm string
	}
	dEine struct {
		art     int8
		versand int32
	}
	sDmpZaehler struct {
		doku        map[dWer]map[int32]dEine
		zeilen, weg int64 // weg = Zeilen, deren Patient oder Quartal sich nicht lesen lässt
	}
)

// dmpLesen: freiwillig. Fragt das Modul nicht danach, kennt die Zuordnung die Art der Dokumentation nicht, passt die Tabelle nicht mehr zur
// Sicherung oder lässt sie sich nicht lesen, bleibt nur das Feld weg; die übrigen Summen gehen ihren Weg.
func (r *sRechner) dmpLesen() error {
	t := r.z.Tabellen["dmp"]
	if r.v.Dmp == nil || t == nil || t.Spalten["erst"] == "" || !r.da[r.z.Schema+"."+t.Tabelle] {
		return nil
	}
	d := &sDmpZaehler{doku: map[dWer]map[int32]dEine{}}
	err := r.lesen("dmp", "patient programm zeit erst quartal versand", func(z *sZeile) {
		patient, da := kennungAus(z.b(0))
		q, ok := r.dmpQuartal(z)
		d.zeilen++
		if !da || !ok {
			d.weg++
			return
		}
		if q < 2000*4 {
			return
		}
		p := r.z.Werte["dmp.programm"][z.text(1)]
		if !slices.Contains(hProgramme, p) {
			p = "andere\t" + z.text(1) // zwei unbekannte Programme sind zwei; hinaus geht nur „andere“
		}
		x := dEine{versand: r.dmpVersand(z.b(5), q)}
		switch b := z.b(3); {
		case len(b) == 1 && b[0] == 't':
			x.art = dErst
		case len(b) == 1 && b[0] == 'f':
			x.art = dFolge
		}
		wer := dWer{patient, p}
		if d.doku[wer] == nil {
			d.doku[wer] = map[int32]dEine{}
		}
		if alt, da := d.doku[wer][q]; !da || x.vor(alt) {
			d.doku[wer][q] = x
		}
	})
	if errors.Is(err, sAufbau) || errors.Is(err, sGrenze) || errors.Is(err, sBeschaedigt) {
		d = nil
		runtime.GC() // Was hier gesammelt ist, darf den übrigen Summen keinen Speicher nehmen
		return nil
	}
	// Lassen sich zu viele Zeilen nicht lesen, passt die Zuordnung nicht: Dann ist die Zahl unbekannt, nicht 0
	if err == nil && (d.weg == 0 || dmpGlaubhaft(d.zeilen, d.weg)) {
		r.dmp = d
	}
	return err
}

// dmpGlaubhaft: Wie viele Zeilen dürfen unlesbar sein, bevor die Zuordnung als falsch gilt?
func dmpGlaubhaft(zeilen, weg int64) bool {
	return weg < zeilen && (weg <= sFehlMin || weg*200 <= zeilen)
}

// vor: Von mehreren Dokumentationen im selben Quartal zählt eine: die Erstdokumentation, bei gleicher Art die zuerst verschickte.
func (x dEine) vor(y dEine) bool {
	rang := func(e dEine) int32 {
		switch e.versand {
		case dNicht:
			return 1<<31 - 1
		case dVersandUnklar:
			return 1<<31 - 2
		}
		return e.versand
	}
	return cmp.Or(cmp.Compare(y.art, x.art), cmp.Compare(rang(x), rang(y))) < 0
}

// dmpQuartal: das Dokumentationsquartal, auch wenn die Zeit nicht lesbar ist; ohne Angabe das Quartal des Tages. ok = false: unlesbar oder unmöglich
func (r *sRechner) dmpQuartal(z *sZeile) (q int32, ok bool) {
	q, ok = r.quartalLesen(z, 4)
	if ok && q == 0 {
		tag := hTag(z.b(2))
		q, ok = quartalVon(tag), tag >= 1900_00_00 && tag <= r.heute
	}
	return q, ok && q <= quartalVon(r.heute)
}

// dmpVersand: Tag des Exports. Vor dem Dokumentationsquartal oder nach der Sicherung kann er nicht liegen.
func (r *sRechner) dmpVersand(b []byte, q int32) int32 {
	if b == nil {
		return dNicht
	}
	if tag := hTag(b); tag >= quartalBeginn(q) && tag <= r.heute {
		return tag
	}
	return dVersandUnklar
}

// dmpZaehlen: Zahlen je Quartal; nil = nicht bekannt
func (r *sRechner) dmpZaehlen() [][]*sDmpZahl {
	if r.dmp == nil {
		return nil
	}
	mitVersand := r.z.Tabellen["dmp"].Spalten["versand"] != ""
	aus := make([][]*sDmpZahl, len(r.quartale))
	for i, q := range r.quartale {
		zahl := map[string]*sDmpZahl{}
		grenze := make([]int32, len(r.v.Dmp.Fristen))
		for n := range grenze {
			grenze[n] = r.v.Dmp.Fristen[n].letzterTag(q)
		}
		zaehlt := mitVersand && r.v.Dmp.Zaehlt != nil
		for wer, doku := range r.dmp.doku {
			x, da := doku[q]
			if !da {
				continue
			}
			p := wer.programm
			if !slices.Contains(hProgramme, p) {
				p = "andere"
			}
			s := zahl[p]
			if s == nil {
				s = &sDmpZahl{P: p, Abstand: map[string]int64{"1": 0, "2": 0, "3": 0, "4": 0, "mehr": 0, "keine": 0}}
				if mitVersand {
					s.NichtVersandt, s.NichtVersandtErst, s.VersandUnklar = new(int64), new(int64), new(int64)
					if zaehlt {
						s.AbstandVersandt = map[string]int64{"1": 0, "2": 0, "3": 0, "4": 0, "mehr": 0, "keine": 0}
					}
					for _, f := range r.v.Dmp.Fristen {
						s.Fristen = append(s.Fristen, sFristZahl{ID: f.ID})
					}
				}
				zahl[p] = s
			}
			s.dazu(x, doku, q, grenze)
			if zaehlt && x.art == dFolge {
				s.AbstandVersandt[r.abstandVersandt(doku, q)]++
			}
		}
		aus[i] = []*sDmpZahl{} // gelesen, aber keine Dokumentation: wirklich 0
		for _, p := range hProgramme {
			if zahl[p] != nil {
				aus[i] = append(aus[i], zahl[p])
			}
		}
	}
	return aus
}

func (s *sDmpZahl) dazu(x dEine, doku map[int32]dEine, q int32, grenze []int32) {
	switch x.art {
	case dErst:
		s.Erst++
	case dFolge:
		s.Folge++
		s.Abstand[abstandZu(doku, q)]++
		_, eins := doku[q-1]
		if _, zwei := doku[q-2]; eins && zwei {
			s.Beide++
		}
	default:
		s.Unklar++
		return
	}
	if s.NichtVersandt == nil {
		return
	}
	switch x.versand {
	case dNicht:
		*s.NichtVersandt++
		if x.art == dErst {
			*s.NichtVersandtErst++
		}
	case dVersandUnklar:
		*s.VersandUnklar++
	default:
		for i := range s.Fristen {
			if x.versand > grenze[i] {
				continue
			}
			if x.art == dErst {
				s.Fristen[i].Erst++
			} else {
				s.Fristen[i].Folge++
			}
		}
	}
}

func abstandZu(doku map[int32]dEine, q int32) string {
	davor := int32(0)
	for k := range doku {
		if k < q {
			davor = max(davor, k)
		}
	}
	if davor == 0 {
		return "keine"
	}
	return abstandName(q - davor)
}

func abstandName(n int32) string {
	if n <= 4 {
		return string(rune('0' + n))
	}
	return "mehr"
}

// abstandVersandt: Quartale seit der letzten Dokumentation, die bei der Kasse ankam oder noch ankommen kann. Ein unmöglicher Tag des Exports zählt als verschickt.
// War keine frühere rechtzeitig, zählt der Abstand ab dem Quartal vor der ersten bekannten; „keine“ = es gibt keine frühere.
func (r *sRechner) abstandVersandt(doku map[int32]dEine, q int32) string {
	davor, erste := int32(0), q
	for k, x := range doku {
		if k >= q {
			continue
		}
		erste = min(erste, k)
		id := r.v.Dmp.Zaehlt.Folge
		if x.art != dFolge {
			id = r.v.Dmp.Zaehlt.Erst
		}
		ende := r.v.Dmp.frist(id).letzterTag(k)
		if x.versand == dVersandUnklar || x.versand != dNicht && x.versand <= ende || x.versand == dNicht && r.heute <= ende {
			davor = max(davor, k)
		}
	}
	if erste == q {
		return "keine"
	}
	return abstandName(q - max(davor, erste-1))
}
