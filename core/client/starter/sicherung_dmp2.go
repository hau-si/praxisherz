package main

// Stand der DMP-Dokumentation je Patient, Teil der Lieferung „hinweise“ (Feld „dmp2“, docs/MODUL-SCHNITTSTELLE.md). Freiwillig: nur, wenn das Modul danach fragt und
// am T2med-Server eine Zuordnung mit den Angaben dafür eingespielt ist; mit ihr hat ein Administrator hier dem neuen Wortlaut zugestimmt (sWarnung). Fehlt eine Spalte
// oder Tabelle, fehlt nur diese Angabe. Texte aus T2med (Abstand, Stand der Quittung) werden nur übersetzt und gehen nie hinaus.

import (
	"cmp"
	"errors"
	"runtime"
	"slices"
	"strings"
	"time"
)

// hDmp2: eine Dokumentation, höchstens zwei je Programm
type hDmp2 struct {
	P        string `json:"p"`
	Q        string `json:"q"`
	Erst     *bool  `json:"erst,omitempty"`
	Tag      string `json:"tag,omitempty"`
	Stand    string `json:"stand,omitempty"` // angefangen | fertig | offen | verschickt | quittiert; fehlt: nicht bekannt
	StandTag string `json:"stand_tag,omitempty"`
	Quittung string `json:"quittung,omitempty"` // nur bei quittiert: ok | nein | unklar
	Fehler   string `json:"fehler,omitempty"`   // Tag oder „unklar“ (Fehler, Tag nicht bekannt)
	Abstand  int    `json:"abstand,omitempty"`  // 1 = jedes Quartal, 2 = jedes 2. Quartal
	Arzt     string `json:"arzt,omitempty"`     // Kürzel, wie bei den Summen
}

// Was mit einer Dokumentation beim Versand geschah. Bei gleicher Zeit gilt das größere, im Zweifel also der Fehler.
const (
	eVerschickt uint8 = iota + 1
	eUnklar           // Quittung, deren Stand die Zuordnung nicht nennt
	eNein             // Quittung: nicht angenommen
	eFehler
	eOk
)

const (
	eFrueh = int64(-1)      // Zeit unbekannt: gilt als frühestes
	eSpaet = int64(1) << 62 // Fehler oder Ablehnung ganz ohne Zeit: gilt als letztes
	eTag   = 86400
)

type hEreignis struct {
	art   uint8
	genau bool  // Uhrzeit bekannt
	tag   int32 // 0 = unbekannt
	zeit  int64
}

type hDoku struct {
	patient        int32
	p              string // Programm; unbekannte als „andere <Kennzahl>“, hinaus geht nur „andere“
	q, tag         int32
	art            int8 // dArtUnklar | dFolge | dErst
	abstand        int8
	arzt           string
	offen, fertig  bool // Prüfung oder Unterschrift fehlt sicher; beides sicher da
	fertigTag      int32
	ok, verschickt bool
	okTag          int32 // erste angenommene Quittung
	schickTag      int32 // letzter Versand
	export         int64 // Zeit des Exports laut Dokumentation
	letztes        hEreignis
}

// dazu: Reihenfolge egal. Eine Dokumentation kann mehrmals gesendet sein: Einmal angenommen bleibt angenommen, sonst gilt, was zuletzt geschah.
func (d *hDoku) dazu(e hEreignis) {
	switch e.art {
	case eOk:
		if e.tag > 0 && (d.okTag == 0 || e.tag < d.okTag) {
			d.okTag = e.tag
		}
		d.ok = true
		return
	case eVerschickt:
		d.verschickt, d.schickTag = true, max(d.schickTag, e.tag)
	}
	if d.letztes.art == 0 || cmp.Or(cmp.Compare(e.zeit, d.letztes.zeit), cmp.Compare(e.art, d.letztes.art)) > 0 {
		d.letztes = e
	}
}

// hDokuMax: Eine Praxis hat Zehntausende. Bei mehr fehlt nur dieses Feld, statt dass der Speicher für alle Hinweise nicht reicht.
var hDokuMax = 500_000

type hDmpStand struct {
	doku []hDoku
	nr   map[sKennung]int32 // Kennung der Dokumentation → Stelle
	// was diese Sicherung sagen kann
	arzt, abstand, pruefung, versand, fehler, quittung bool
	je                                                 map[int32][]hDmp2
	neueste                                            map[int32]int32 // Patient → Quartal der letzten Dokumentation
}

func (s *hDmpStand) kennt() []string {
	aus := []string{}
	for _, x := range []struct {
		da   bool
		name string
	}{{s.abstand, "abstand"}, {s.arzt, "arzt"}, {s.fehler, "fehler"}, {s.pruefung, "pruefung"}, {s.quittung, "quittung"}, {s.versand, "versand"}} {
		if x.da {
			aus = append(aus, x.name)
		}
	}
	return aus
}

// hDmp2Spalten: Reihenfolge der ersten sechs wie in dmpLesen (dmpQuartal). „?“ = darf fehlen
const hDmp2Spalten = "patient programm zeit erst? quartal? versand? id? arzt? intervall? geprueft? unterschrift? versandfehler?"

// dmp2Da: Nennt die Zuordnung etwas davon, was erst Agents ab 2.36.0 lesen? Nur dann hat jemand an diesem Rechner dem Wortlaut dafür zugestimmt.
func (z *sZuordnung) dmp2Da() bool {
	t := z.Tabellen["dmp"]
	if t == nil || !z.darf("hinweise") {
		return false
	}
	return z.Tabellen["dmp_versand"] != nil || slices.ContainsFunc([]string{"id", "arzt", "intervall", "geprueft", "unterschrift", "versandfehler"}, func(s string) bool { return t.Spalten[s] != "" })
}

// freiwillig: Lässt sich eine Zusatztabelle nicht lesen, fehlt nur, was in ihr steht. da = gelesen
func (r *sRechner) freiwillig(name, spalten string, fn func(*sZeile)) (da bool, err error) {
	t := r.z.Tabellen[name]
	if t == nil || !r.da[r.z.Schema+"."+t.Tabelle] {
		return false, nil
	}
	err = r.lesen(name, spalten, fn)
	if errors.Is(err, sAufbau) || errors.Is(err, sGrenze) || errors.Is(err, sBeschaedigt) {
		return false, nil
	}
	return err == nil, err
}

// gesetzt: Steht in dem Feld etwas? Wahrheitswert, Zeitpunkt oder Kennzahl; „f“, „0“ und Leeres heißen nein.
func gesetzt(b []byte) bool {
	s := strings.TrimSpace(string(b))
	return s != "" && s != "f" && s != "0"
}

// ereignis: Zeitpunkt aus der Spalte, ohne Zeitzone in Ortszeit; ein Tag vor dem Quartal der Dokumentation oder nach der Sicherung ist nicht möglich.
// Ohne Uhrzeit (nur ein Tag oder 0:00) lässt sich nicht sagen, was am selben Tag zuerst war: Dann gelten Fehler und Ablehnung als letztes des Tages, sonst hieße Gescheitertes „verschickt“.
func (r *hRechner) ereignis(art uint8, b []byte, q int32) hEreignis {
	tag, sek, genau := sZeitpunkt(b)
	if !genau {
		if t, err := time.Parse("2006-01-02 15:04:05", string(b)); err == nil {
			tag, sek, genau = tagZahl(t), int32(t.Hour()*3600+t.Minute()*60+t.Second()), true
		} else {
			tag = hTag(b)
		}
	}
	if tag < quartalBeginn(q) || tag > r.heute {
		if art == eFehler {
			return hEreignis{art: art, zeit: eSpaet}
		}
		return hEreignis{art: art, zeit: eFrueh}
	}
	genau = genau && sek > 0
	if !genau && (art == eFehler || art == eNein) {
		sek = eTag - 1
	}
	return hEreignis{art, genau, tag, int64(tag)*eTag + int64(sek)}
}

// dmp2Zeile: dieselbe Zeile, aus der auch das Feld „dmp“ entsteht, damit die Tabelle nur einmal gelesen wird
func (r *hRechner) dmp2Zeile(z *sZeile, p int32, programm string, q int32) {
	s := r.dmp2
	d := hDoku{patient: p, p: programm, q: q, export: eFrueh}
	if t := hTag(z.b(2)); t >= 2000_00_00 && t <= r.heute {
		d.tag = t
	}
	switch b := z.b(3); string(b) {
	case "t":
		d.art = dErst
	case "f":
		d.art = dFolge
	}
	if k, da := kennungAus(z.b(7)); da {
		d.arzt = r.aerzte[k]
	}
	switch r.z.Werte["dmp.intervall"][strings.TrimSpace(z.text(8))] {
	case "1":
		d.abstand = 1
	case "2":
		d.abstand = 2
	}
	g, u := z.hat(9), z.hat(10)
	d.offen = g && !gesetzt(z.b(9)) || u && !gesetzt(z.b(10))
	if d.fertig = g && u && !d.offen; d.fertig {
		d.fertigTag = r.ereignis(eVerschickt, z.b(10), q).tag
	}
	if gesetzt(z.b(5)) {
		e := r.ereignis(eVerschickt, z.b(5), q)
		d.export = e.zeit
		d.dazu(e)
	}
	if gesetzt(z.b(11)) {
		d.dazu(r.ereignis(eFehler, z.b(11), q))
	}
	s.abstand, s.pruefung = z.hat(8) && len(r.z.Werte["dmp.intervall"]) > 0, g || u
	s.arzt, s.versand, s.fehler = z.hat(7) && len(r.aerzte) > 0, z.hat(5), z.hat(11)
	if k, da := kennungAus(z.b(6)); da && r.z.Tabellen["dmp_versand_dok"] != nil {
		s.nr[k] = int32(len(s.doku))
	}
	s.doku = append(s.doku, d)
}

// dmp2Aerzte: Kürzel zuerst, damit je Dokumentation keine Kennung liegen bleibt
func (r *hRechner) dmp2Aerzte() error {
	r.aerzte = map[sKennung]string{}
	if r.z.Tabellen["dmp"].Spalten["arzt"] == "" {
		return nil
	}
	da, err := r.freiwillig("arzt", "id kuerzel", func(z *sZeile) {
		if t := z.text(1); sKuerzelRe.MatchString(t) {
			k, _ := kennungAus(z.b(0))
			r.aerzte[k] = t
		}
	})
	if !da {
		r.aerzte = nil
	}
	return err
}

// dmp2Versand: Sendungen und Quittungen. Erst, welche Sendung welche Dokumentation enthält, dann nur diese Sendungen.
func (r *hRechner) dmp2Versand() error {
	s := r.dmp2
	if len(s.nr) == 0 || r.z.Tabellen["dmp_versand"] == nil {
		return nil
	}
	inhalt := map[sKennung][]int32{}
	da, err := r.freiwillig("dmp_versand_dok", "versand dok", func(z *sZeile) {
		dok, _ := kennungAus(z.b(1))
		if n, bekannt := s.nr[dok]; bekannt {
			if k, da := kennungAus(z.b(0)); da {
				inhalt[k] = append(inhalt[k], n)
			}
		}
	})
	s.nr = nil
	if !da {
		return err
	}
	type fund struct {
		dok int32
		e   hEreignis
	}
	funde := []fund{} // erst übernehmen, wenn die Tabelle ganz gelesen ist: Eine halbe hieße „nie angenommen“
	kennt := [3]bool{}
	da, err = r.freiwillig("dmp_versand", "id bestaetigung? fehler? quittung? status?", func(z *sZeile) {
		k, _ := kennungAus(z.b(0))
		kennt = [3]bool{z.hat(1), z.hat(2), z.hat(3) || z.hat(4)}
		dok := inhalt[k]
		if len(dok) == 0 {
			return
		}
		quittung := uint8(0)
		switch r.z.Werte["dmp_versand.status"][strings.TrimSpace(z.text(4))] {
		case "ok":
			quittung = eOk
		case "nein":
			quittung = eNein
		default: // ohne Quittung heißt ein unbekannter Stand nichts
			if gesetzt(z.b(3)) {
				quittung = eUnklar
			}
		}
		for _, n := range dok {
			q := s.doku[n].q
			raus := hEreignis{zeit: eFrueh}
			if gesetzt(z.b(1)) {
				raus = r.ereignis(eVerschickt, z.b(1), q)
				funde = append(funde, fund{n, raus})
			}
			if quittung > 0 { // nie älter als der Versand derselben Sendung; ist der nicht bekannt, als der Export
				e, ab := r.ereignis(quittung, z.b(3), q), raus.zeit
				if x := s.doku[n].export; ab == eFrueh && (e.tag == 0 || !e.genau && e.tag == int32(x/eTag)) {
					ab = x
				}
				if e.zeit = max(e.zeit, ab); quittung == eNein && e.zeit == eFrueh {
					e.zeit = eSpaet
				}
				funde = append(funde, fund{n, e})
			}
			if gesetzt(z.b(2)) {
				e := r.ereignis(eFehler, z.b(2), q)
				e.zeit = max(e.zeit, raus.zeit)
				funde = append(funde, fund{n, e})
			}
		}
	})
	if !da {
		return err
	}
	for _, f := range funde {
		s.doku[f.dok].dazu(f.e)
	}
	s.versand, s.fehler, s.quittung = s.versand || kennt[0], s.fehler || kennt[1], kennt[2]
	return nil
}

// form: die Dokumentation, wie sie hinausgeht
func (s *hDmpStand) form(d *hDoku) hDmp2 {
	tag := func(t int32) string {
		if t == 0 {
			return ""
		}
		return tagText(t)
	}
	p, _, _ := strings.Cut(d.p, " ")
	x := hDmp2{P: p, Q: quartalText(d.q), Tag: tag(d.tag), Abstand: int(d.abstand), Arzt: d.arzt}
	if d.art != dArtUnklar {
		erst := d.art == dErst
		x.Erst = &erst
	}
	switch l := d.letztes; {
	case d.ok:
		x.Stand, x.StandTag, x.Quittung = "quittiert", tag(d.okTag), "ok"
		return x
	case l.art == eNein:
		x.Stand, x.StandTag, x.Quittung = "quittiert", tag(l.tag), "nein"
		return x
	case l.art == eUnklar:
		x.Stand, x.StandTag, x.Quittung = "quittiert", tag(l.tag), "unklar"
		return x
	case l.art == eFehler:
		if x.Fehler = tag(l.tag); x.Fehler == "" {
			x.Fehler = "unklar"
		}
	}
	switch {
	case d.verschickt:
		x.Stand, x.StandTag = "verschickt", tag(d.schickTag)
	case d.offen:
		x.Stand = "angefangen"
	case !s.versand: // Ob sie verschickt ist, steht nirgends
	case d.fertig:
		x.Stand, x.StandTag = "fertig", tag(d.fertigTag)
	default:
		x.Stand = "offen"
	}
	return x
}

// zaehlt: angekommen, wohl angekommen oder nichts darüber bekannt
func (x *hDmp2) zaehlt() bool {
	switch x.Stand {
	case "quittiert":
		return x.Quittung != "nein"
	case "verschickt", "":
		return x.Fehler == ""
	}
	return false
}

// dmp2Waehlen: je Programm und Quartal die beste, davon die neueste und eine frühere
func (r *hRechner) dmp2Waehlen() {
	s := r.dmp2
	type platz struct {
		patient int32
		p       string
	}
	rang := strings.Fields("angefangen offen fertig verschickt quittiert")
	ja := func(b bool) int { return map[bool]int{true: 1}[b] }
	erst := func(x *hDmp2) int { return ja(x.Erst != nil && *x.Erst) }
	besser := func(a, b *hDmp2) bool { // die zuletzt genannten Vergleiche halten nur die Reihenfolge fest
		return cmp.Or(cmp.Compare(ja(a.zaehlt()), ja(b.zaehlt())), cmp.Compare(erst(a), erst(b)), strings.Compare(a.Tag, b.Tag), cmp.Compare(slices.Index(rang, a.Stand), slices.Index(rang, b.Stand)),
			strings.Compare(a.StandTag, b.StandTag), strings.Compare(a.Quittung, b.Quittung), strings.Compare(a.Fehler, b.Fehler), cmp.Compare(a.Abstand, b.Abstand), strings.Compare(a.Arzt, b.Arzt)) > 0
	}
	je := map[platz]map[int32]hDmp2{}
	for i := range s.doku {
		d := &s.doku[i]
		k, x := platz{d.patient, d.p}, s.form(d)
		if je[k] == nil {
			je[k] = map[int32]hDmp2{}
		}
		if alt, da := je[k][d.q]; !da || besser(&x, &alt) {
			je[k][d.q] = x
		}
		s.neueste[d.patient] = max(s.neueste[d.patient], d.q)
	}
	s.doku = nil
	// Unbekannte Programme gehen zusammen hinaus: je Quartal das, was noch offen ist, damit es nicht hinter einem anderen verschwindet
	for k, quartale := range je {
		if !strings.HasPrefix(k.p, "andere ") {
			continue
		}
		delete(je, k)
		alle := platz{k.patient, "andere"}
		if je[alle] == nil {
			je[alle] = map[int32]hDmp2{}
		}
		for q, x := range quartale {
			alt, da := je[alle][q]
			if !da || cmp.Or(cmp.Compare(ja(alt.zaehlt()), ja(x.zaehlt())), ja(besser(&x, &alt))) > 0 {
				je[alle][q] = x
			}
		}
	}
	jetzt := quartalVon(r.heute)
	for _, k := range geordnet(je, func(a, b platz) int { return cmp.Or(cmp.Compare(a.patient, b.patient), strings.Compare(a.p, b.p)) }) {
		quartale := geordnet(je[k], func(a, b int32) int { return cmp.Compare(b, a) })
		erste := je[k][quartale[0]]
		s.je[k.patient] = append(s.je[k.patient], erste)
		if len(quartale) == 1 {
			continue
		}
		// Die davor. Zählt keine der beiden und lässt sich die davor kaum noch nachreichen (älter als das vorige Quartal), dann die letzte, die zählt.
		zweite := je[k][quartale[1]]
		if !erste.zaehlt() && !zweite.zaehlt() && quartale[1] < jetzt-1 {
			for _, q := range quartale[2:] {
				if x := je[k][q]; x.zaehlt() {
					zweite = x
					break
				}
			}
		}
		s.je[k.patient] = append(s.je[k.patient], zweite)
	}
}

// programme liest die Behandlungsprogramme einmal: je Programm das letzte Quartal, auf Nachfrage dazu den Stand der letzten Dokumentationen.
func (r *hRechner) programme() error {
	if r.z.Tabellen["dmp"] == nil {
		return nil
	}
	spalten := "patient programm zeit"
	if r.h.Dmp2 != nil && r.z.dmp2Da() {
		r.dmp2 = &hDmpStand{nr: map[sKennung]int32{}, je: map[int32][]hDmp2{}, neueste: map[int32]int32{}}
		spalten = hDmp2Spalten
		if err := r.dmp2Aerzte(); err != nil {
			return err
		}
	}
	zeilen, weg := int64(0), int64(0) // weg = das Dokumentationsquartal lässt sich nicht lesen
	if err := r.lesen("dmp", spalten, func(z *sZeile) {
		k, da := kennungAus(z.b(0))
		p, bekannt := r.patient[k]
		if !da || !bekannt {
			return
		}
		n := r.z.Werte["dmp.programm"][z.text(1)]
		if !slices.Contains(hProgramme, n) {
			n = "andere"
		}
		if r.dmp2 != nil {
			zeilen++
			if q, ok := r.dmpQuartal(z); !ok {
				weg++
			} else if q >= 2000*4 && r.nummern.nr[p] > 0 {
				sorte := n
				if n == "andere" {
					sorte += " " + z.text(1)
				}
				if r.dmp2Zeile(z, p, sorte, q); len(r.dmp2.doku) > hDokuMax {
					r.dmp2 = nil
				}
			}
		}
		t := hTag(z.b(2))
		if t < 2000_00_00 || t > r.heute {
			return
		}
		if r.dmp[p] == nil {
			r.dmp[p] = map[string]int32{}
		}
		r.dmp[p][n] = max(r.dmp[p][n], quartalVon(t))
	}); err != nil {
		return err
	}
	if r.dmp2 == nil {
		return nil
	}
	if weg > 0 && !dmpGlaubhaft(zeilen, weg) {
		r.dmp2 = nil // Die Zuordnung passt nicht: lieber nichts sagen
		return nil
	}
	if err := r.dmp2Versand(); err != nil {
		return err
	}
	r.dmp2Waehlen()
	r.aerzte = nil
	runtime.GC()
	return nil
}
