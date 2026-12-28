package main

// Lieferung „hinweise“: Leistungen, Kontaktart und ausgewählte Diagnosen je Patientennummer, damit das Modul fragen kann, ob etwas fehlt. Nie Name, Geburtsdatum, Geschlecht,
// Kasse, Betrag oder Uhrzeit; ein Arztkürzel nur an einer DMP-Dokumentation (sicherung_dmp2.go). Was gebraucht wird, sagen die Vorgaben des Moduls; gesperrte Diagnosen gehen auch dann nicht mit, wenn ein Vertragsverzeichnis sie nennt.

import (
	"bytes"
	"cmp"
	"context"
	"encoding/json"
	"errors"
	"fmt"
	"io"
	"regexp"
	"slices"
	"strings"
	"time"
)

type hJe struct {
	Ebm  []string `json:"ebm"`
	Hzv  []string `json:"hzv"`
	Goae []string `json:"goae"`
}
type hZuschlagWunsch struct {
	V string   `json:"v"`
	Z []string `json:"z"`
}
type hVorgaben struct {
	Format     int               `json:"format"`
	Ab         string            `json:"ab"`
	Icd        []string          `json:"icd"`
	Gesperrt   []string          `json:"gesperrt"`
	Letzte     []string          `json:"letzte"`
	Zuschlag   []hZuschlagWunsch `json:"zuschlag"`
	Besuch     *hJe              `json:"besuch"`
	Video      *hJe              `json:"video"`
	Termine    *hTerminwahl      `json:"termine"`    // fehlt: Termine werden nicht gebraucht
	Dmp2       *bool             `json:"dmp2"`       // fehlt: Der Stand der DMP-Dokumentation wird nicht gebraucht
	Vertretung *bool             `json:"vertretung"` // fehlt: Ob die HZV-Vertretung eingetragen ist, wird nicht gebraucht
	Pruef      string            `json:"-"`
}

// hTerminwahl: Terminarten, die nicht als Termin zählen (zum Beispiel Notizen)
type hTerminwahl struct {
	Aus []string `json:"aus"`
}

var (
	hAnfangRe    = regexp.MustCompile(`^[A-Z][0-9]{2}([.][0-9]{0,2})?$`)
	hZifferRe    = regexp.MustCompile(`^[0-9]{1,5}[A-Z]?$`)
	hIcdRe       = regexp.MustCompile(`^[A-Z][0-9]{2}([.][0-9]{1,2})?$`)
	hEbmZusatzRe = regexp.MustCompile(`^[0-9]{5}[A-Z]$`)
)

// hinweisVorgabenLesen: gleiche Regeln wie modules/auswertung/lib/hinweise-vorgaben.schema.json (der Test vergleicht beide).
func hinweisVorgabenLesen(roh []byte) (*hVorgaben, error) {
	falsch := errors.New("Vorgaben ungültig")
	d := json.NewDecoder(bytes.NewReader(roh))
	d.DisallowUnknownFields()
	var v hVorgaben
	if len(roh) > 256*1024 || d.Decode(&v) != nil || v.Format != 1 || !sQuartalRe.MatchString(v.Ab) || v.Besuch == nil || v.Video == nil || v.Zuschlag == nil || len(v.Zuschlag) > 10 || len(v.Gesperrt) == 0 {
		return nil, falsch
	}
	if _, err := d.Token(); err != io.EOF {
		return nil, falsch
	}
	passt := func(l []string, re *regexp.Regexp, max int) bool {
		return l != nil && len(l) <= max && !slices.ContainsFunc(l, func(s string) bool { return !re.MatchString(s) })
	}
	ok := passt(v.Icd, hAnfangRe, 300) && passt(v.Gesperrt, hAnfangRe, 60)
	ziffern := [][]string{v.Letzte, v.Besuch.Ebm, v.Besuch.Hzv, v.Besuch.Goae, v.Video.Ebm, v.Video.Hzv, v.Video.Goae}
	for _, z := range v.Zuschlag {
		ok = ok && len(z.V) <= 40 && sVertragRe.MatchString(z.V)
		ziffern = append(ziffern, z.Z)
	}
	for _, l := range ziffern {
		ok = ok && passt(l, hZifferRe, 40)
	}
	if v.Termine != nil {
		ok = ok && passt(v.Termine.Aus, sKurzRe, 60)
	}
	if !ok || v.Dmp2 != nil && !*v.Dmp2 || v.Vertretung != nil && !*v.Vertretung {
		return nil, falsch
	}
	v.Pruef = pruef16(roh)
	return &v, nil
}

// hNorm: gleiche Schreibweise wie Patientenhinweise::norm: HZV ohne führende Nullen, EBM ohne den Buchstaben am Ende.
func hNorm(bereich, z string) string {
	z = strings.ToUpper(z)
	if bereich == "ebm" && hEbmZusatzRe.MatchString(z) {
		return z[:5]
	}
	return sKern(bereich, z)
}

type (
	hFall struct {
		Q         string  `json:"q"`
		B         string  `json:"b"`
		V         string  `json:"v"`
		Schein    string  `json:"schein,omitempty"`
		Raus      bool    `json:"raus,omitempty"`
		L         [][]any `json:"l"`
		D         []hDiag `json:"d"`
		Gesichert bool    `json:"gesichert"`
	}
	hDiag    [2]string
	hPatient struct {
		Nr         string              `json:"nr"`
		Faelle     []hFall             `json:"faelle"`
		Dauer      []hDiag             `json:"dauer"`
		Letzte     map[string][]string `json:"letzte"`
		Hzv        *[][3]string        `json:"hzv,omitempty"`
		Vertretung [][2]string         `json:"vertretung,omitempty"`
		KasseHzv   *bool               `json:"kasse_hzv,omitempty"`
		Dmp        *[][2]string        `json:"dmp,omitempty"`
		Dmp2       []hDmp2             `json:"dmp2,omitempty"`
		Termin     string              `json:"naechster_termin,omitempty"`
	}
	hRegelCode struct {
		code, grad string // code ohne Stern
		gruppe     bool
	}
	hPatTag struct{ patient, tag int32 }
	// hBesuch: ein Eintrag der Kartei an einem Tag eines Falls
	hBesuch struct {
		fall, tag, sek, kontakt int32 // kontakt 0 = Uhrzeit unbekannt
		ziffern                 map[string]int64
	}
)

type hRechner struct {
	*sRechner
	h         *hVorgaben
	fallNr    map[sKennung]int32
	ab        int32
	nummern   *sNummern
	besuche   map[int32][]*hBesuch // je Patient
	letzte    map[int32]map[int][2]int32
	monate    map[int32]int32 // Monat JJJJMM → erster Tag mit einem Eintrag
	karte     map[hPatTag]bool
	termin    map[hPatTag]bool
	video     map[hPatTag][]int32
	naechster map[int32]int32 // Tag des nächsten Termins ab morgen
	arten     *hTerminarten   // nil = nicht verlangt
	fallDiag  map[int32]map[hDiag]bool
	gesichert map[int32]bool
	dauer     map[int32]map[hDiag]bool
	dmp       map[int32]map[string]int32
	dmp2      *hDmpStand          // nil = nicht gefragt oder nicht bekannt
	aerzte    map[sKennung]string // Kürzel, nur für dmp2
	regel     []hRegelCode
	zuschlag  []map[string]any
	codes     map[string]string // roher Code → Code, der mitgehen darf; leer = nie oder nur als Zuschlag (dann in „rest“)
	rest      map[string]string
}

func hinweiseRechnen(ctx context.Context, werkzeug, datei string, z *sZuordnung, v *hVorgaben, stand time.Time) (*sLieferung, error) {
	s := neuerRechner(ctx, werkzeug, datei, z, stand)
	s.kassen = true
	r := &hRechner{sRechner: s, h: v, nummern: neueNummern(), besuche: map[int32][]*hBesuch{}, letzte: map[int32]map[int][2]int32{}, monate: map[int32]int32{}, karte: map[hPatTag]bool{}, termin: map[hPatTag]bool{},
		video: map[hPatTag][]int32{}, fallDiag: map[int32]map[hDiag]bool{}, gesichert: map[int32]bool{}, dauer: map[int32]map[hDiag]bool{}, dmp: map[int32]map[string]int32{}, codes: map[string]string{}, rest: map[string]string{}}
	jetzt := quartalVon(s.heute)
	r.ab = max(quartalAus(v.Ab), jetzt-4)
	if r.ab > jetzt {
		return nil, sAlt // neues Quartal, aber noch keine Sicherung daraus
	}
	if err := r.pruefen("hinweise"); err != nil {
		return nil, err
	}
	if err := r.stammdaten(); err != nil {
		return nil, err
	}
	teilnahme, err := r.teilnahmenLesen()
	if err != nil {
		return nil, err
	}
	for _, schritt := range []func() error{r.patienten, r.eintraege, r.kontakte, r.zuschlaege, r.diagnosen, r.programme} {
		if err := schritt(); err != nil {
			return nil, err
		}
	}
	kasse, err := r.kassenHzv()
	if err != nil {
		return nil, err
	}
	fertig := map[int32]json.RawMessage{}
	for p := range r.nummern.nr {
		faelle, ok := r.faelleVon(p)
		stand, bekannt := teilnahme.fuer(p)
		x := hPatient{Nr: r.nummern.text(p), Faelle: faelle, Dauer: hListe(r.dauer[p]), Letzte: map[string][]string{}}
		laeuft := false
		if bekannt {
			h := [][3]string{}
			for _, t := range stand {
				q := t.quartal
				switch t.stand {
				case "nicht":
					continue
				case "aktiv":
					q = t.seit
				}
				laeuft = laeuft || t.stand != "vertretung"
				h = append(h, [3]string{t.v, t.stand, quartalText(q)})
			}
			ok = ok && len(h) <= 5
			x.Hzv = &h
		}
		if v.Vertretung != nil {
			x.Vertretung = teilnahme.inVertretung(p, r.ab)
		}
		if r.dmp2 != nil {
			x.Dmp2 = r.dmp2.je[p]
			laeuft = laeuft || r.dmp2.neueste[p] >= r.ab // dokumentiert, auch ohne Leistung: Sonst fehlte gerade, was noch nicht verschickt ist
		}
		if len(faelle) == 0 && !laeuft {
			continue
		}
		for i, m := range r.letzte[p] {
			l := []string{hMonat(m[0])}
			if m[1] > 0 {
				l = append(l, hMonat(m[1]))
			}
			x.Letzte[v.Letzte[i]] = l
		}
		if t := r.naechster[p]; t > 0 {
			x.Termin = tagText(t)
		}
		x.KasseHzv = kasse(teilnahme.vertrage[p])
		if z.Tabellen["dmp"] != nil {
			d := [][2]string{}
			for _, n := range geordnet(r.dmp[p], strings.Compare) {
				d = append(d, [2]string{n, quartalText(r.dmp[p][n])})
			}
			x.Dmp = &d
		}
		if !ok || len(faelle) > 60 || len(x.Dauer) > 100 {
			r.falsch("zu viele Fälle oder Diagnosen bei einem Patienten") // so viel steht bei niemandem; lieber keine Frage als eine falsche
			continue
		}
		fertig[p], _ = json.Marshal(&x)
	}
	if fehl := r.fehl + r.nummern.fehl; len(fertig) == 0 || r.zuViele(fehl, int64(len(r.leistung))) {
		return nil, r.nichtPassend(int64(len(r.leistung)), r.nummern.fehlText(), fmt.Sprintf("%d Patienten fertig", len(fertig)))
	}
	seit := r.seit()
	ganz := quartalVon(seit*100 + 1) // erstes ganzes Quartal in der Sicherung
	if quartalBeginn(ganz) < seit*100+1 {
		ganz++
	}
	ab := min(max(r.ab, ganz), jetzt)
	l := &sLieferung{art: "hinweise", jeTeil: 400, kopf: map[string]any{"format": 1, "art": "praxisherz-auswertung-hinweise", "stand": standText(stand), "zuordnung": z.Pruef, "vorgaben": v.Pruef, "ab": quartalText(ab), "seit": hMonat(seit)}}
	l.erster = map[string]any{}
	if r.zuschlag != nil {
		l.erster["zuschlag"] = r.zuschlag
	}
	if r.arten != nil {
		l.kopf["termine"] = true
		l.erster["terminarten"] = r.arten.liste()
	}
	if r.dmp2 != nil {
		l.kopf["dmp2"] = r.dmp2.kennt()
	}
	l.patienten = nachNummer(r.nummern, fertig)
	return l, nil
}

func hMonat(m int32) string { return tagText(m*100 + 1)[:7] }

func hListe(m map[hDiag]bool) []hDiag {
	return geordnet(m, func(a, b hDiag) int { return cmp.Or(strings.Compare(a[0], b[0]), strings.Compare(a[1], b[1])) })
}

// patienten: nur lebende mit Nummer
func (r *hRechner) patienten() error {
	return r.lesen("patient", "id nummer gestorben", func(z *sZeile) {
		if z.b(2) == nil {
			k, _ := kennungAus(z.b(0))
			r.nummern.dazu(r.patientNr(k), z, 1)
		}
	})
}

// wen: Patient eines Falls, der mitgehen kann, sonst −1
func (r *hRechner) wen(fall int32) int32 {
	f := &r.fall[fall]
	if f.vertrag < 0 || f.bereich != "ebm" && f.bereich != "hzv" && f.bereich != "goae" || f.bereich == "hzv" && r.stamm(fall) == "" {
		return -1
	}
	if p := r.vertrag[f.vertrag].patient; p >= 0 && r.nummern.nr[p] > 0 {
		return p
	}
	return -1
}

func (r *hRechner) stamm(fall int32) string {
	if v := r.fall[fall].vertrag; r.fall[fall].bereich == "hzv" && r.vertrag[v].hzv >= 0 {
		return r.hzv[r.vertrag[v].hzv].stamm
	}
	return ""
}

// eintraege: Tage und Ziffern seit „ab“, dazu die letzten Monate der Vorsorgeziffern aus allen Jahren
func (r *hRechner) eintraege() error {
	var err error
	if r.fallNr, err = r.faelle(); err != nil {
		return err
	}
	// Erst die wenigen Tage mit Vorsorgeziffern: So muss niemand alle Tage aller Jahre im Speicher halten.
	bereiche := []string{"ebm", "hzv", "goae"}
	vorsorge := map[sKennung][3]uint64{}
	if len(r.h.Letzte) > 0 {
		gemerkt := map[string][3]uint64{}
		if err := r.lesen("leistung", "tag ziffer", func(z *sZeile) {
			m, da := gemerkt[string(z.b(1))]
			if !da {
				for b, bereich := range bereiche {
					for i, x := range r.h.Letzte {
						if t := z.text(1); t != "" && hNorm(bereich, t) == hNorm(bereich, x) {
							m[b] |= 1 << i
						}
					}
				}
				gemerkt[string(z.b(1))] = m
			}
			if m != ([3]uint64{}) {
				k, _ := kennungAus(z.b(0))
				alt := vorsorge[k]
				for b := range m {
					alt[b] |= m[b]
				}
				vorsorge[k] = alt
			}
		}); err != nil {
			return err
		}
	}
	sek := []int32{}
	r.terminNr = map[sKennung]int32{}
	faelle := map[int32]bool{}
	if err := r.lesen("tag", "id fall zeit", func(z *sZeile) {
		if z.b(2) == nil {
			return // ohne Tag ist nichts zu fragen
		}
		tag, s, ok := sZeitpunkt(z.b(2))
		if !ok {
			r.falschWert(z.b(2))
			return
		}
		if tag > r.heute {
			return
		}
		if m := tag / 100; r.monate[m] == 0 || tag < r.monate[m] {
			r.monate[m] = tag
		}
		k, da := kennungAus(z.b(1))
		fall, bekannt := r.fallNr[k]
		if !da || !bekannt {
			return
		}
		p := r.wen(fall)
		if p < 0 {
			return
		}
		k, _ = kennungAus(z.b(0))
		if m, da := vorsorge[k]; da {
			r.letzteDazu(p, m[slices.Index(bereiche, r.fall[fall].bereich)], tag/100)
		}
		if quartalVon(tag) >= r.ab {
			r.terminNr[k] = int32(len(sek))
			r.sRechner.termin = append(r.sRechner.termin, sTermin{fall: fall, tag: tag})
			sek = append(sek, s)
			faelle[fall] = true
		}
	}); err != nil {
		return err
	}
	if err := r.scheinLesen(faelle); err != nil {
		return err
	}
	if err := r.leistungenLesen(); err != nil {
		return err
	}
	je := map[int32]*hBesuch{}
	for i := range r.leistung {
		l := &r.leistung[i]
		z := r.ziffer[l.ziffer]
		if zifferForm(z) == sEigene {
			continue
		}
		b := je[l.termin]
		if b == nil {
			t := &r.sRechner.termin[l.termin]
			b = &hBesuch{fall: t.fall, tag: t.tag, sek: sek[l.termin], ziffern: map[string]int64{}}
			je[l.termin] = b
			p := r.wen(t.fall)
			r.besuche[p] = append(r.besuche[p], b)
		}
		b.ziffern[z] += l.n
	}
	return nil
}

func (r *hRechner) letzteDazu(p int32, welche uint64, monat int32) {
	for i := 0; welche != 0; i, welche = i+1, welche>>1 {
		if welche&1 == 0 {
			continue
		}
		if r.letzte[p] == nil {
			r.letzte[p] = map[int][2]int32{}
		}
		switch m := r.letzte[p][i]; {
		case monat > m[0]:
			r.letzte[p][i] = [2]int32{monat, m[0]}
		case monat < m[0] && monat > m[1]:
			r.letzte[p][i] = [2]int32{m[0], monat}
		}
	}
}

// seit: erster ganzer Monat mit Leistungen. Zurück vom Stand, höchstens ein leeres Quartal überspringen: Ein einzelner alter Tag (Tippfehler) darf nicht vortäuschen, die Sicherung reiche weiter zurück.
func (r *hRechner) seit() int32 {
	heute := r.heute / 100
	erster := heute
	for m, leer := heute, 0; leer < 4 && m > 190001; m = hMonatDavor(m) {
		if r.monate[m] > 0 {
			erster, leer = m, 0
		} else {
			leer++
		}
	}
	if r.monate[erster]%100 > 1 && erster < heute {
		if erster++; erster%100 == 13 {
			erster += 88
		}
	}
	return erster
}

func hMonatDavor(m int32) int32 {
	if m%100 == 1 {
		return m - 89
	}
	return m - 1
}

// kontakte: Einträge eines Tages mit weniger als 30 Minuten Abstand zum vorigen sind ein Kontakt, gezählt über alle Fälle; dazu Karte und Termine der Tage.
func (r *hRechner) kontakte() error {
	tage := map[hPatTag]bool{}
	for p, l := range r.besuche {
		slices.SortFunc(l, func(a, b *hBesuch) int {
			return cmp.Or(cmp.Compare(a.tag, b.tag), cmp.Compare(a.sek, b.sek), cmp.Compare(a.fall, b.fall))
		})
		tag, vor, nr := int32(0), int32(0), int32(0)
		for _, b := range l {
			tage[hPatTag{p, b.tag}] = true
			if b.tag != tag {
				tag, nr = b.tag, 0
			}
			if b.sek == 0 {
				continue
			}
			if nr == 0 || b.sek-vor >= 30*60 {
				nr++
			}
			vor, b.kontakt = b.sek, nr
		}
	}
	if r.z.Tabellen["karte"] != nil {
		if err := r.lesen("karte", "vertrag tag ersatz", func(z *sZeile) {
			k, _ := kennungAus(z.b(0))
			v, da := r.vertragNr[k]
			if !da || z.wahr(2) {
				return
			}
			if t := (hPatTag{r.vertrag[v].patient, r.tag(z.b(1))}); tage[t] {
				r.karte[t] = true
			}
		}); err != nil {
			return err
		}
	}
	if r.z.Tabellen["termin"] == nil {
		return nil
	}
	video := map[sKennung]bool{}
	if r.z.Tabellen["videotermin"] != nil {
		if err := r.lesen("videotermin", "termin", func(z *sZeile) {
			if k, da := kennungAus(z.b(0)); da {
				video[k] = true
			}
		}); err != nil {
			return err
		}
	}
	if err := r.terminartenLesen(); err != nil {
		return err
	}
	return r.lesen("termin", "id patient zeit art", func(z *sZeile) {
		p, da := kennungAus(z.b(1))
		nr, bekannt := r.patient[p]
		if !da || !bekannt || z.b(2) == nil {
			return
		}
		tag, s, ok := sZeitpunkt(z.b(2))
		if !ok {
			r.falschWert(z.b(2))
			return
		}
		r.terminDazu(nr, tag, z.b(3))
		t := hPatTag{nr, tag}
		if !tage[t] {
			return
		}
		if k, _ := kennungAus(z.b(0)); video[k] {
			r.video[t] = append(r.video[t], s)
		} else {
			r.termin[t] = true
		}
	})
}

func hHat(liste *hJe, bereich, ziffer string) bool {
	l := map[string][]string{"ebm": liste.Ebm, "hzv": liste.Hzv, "goae": liste.Goae}[bereich]
	return len(l) > 0 && slices.ContainsFunc(l, func(x string) bool { return hNorm(bereich, x) == hNorm(bereich, ziffer) })
}

type hKontakt struct{ tag, nr, fall int32 } // fall nur bei nr 0

// kontaktarten eines Patienten: Video vor persönlich vor Termin; ohne Eintrag = nicht bekannt
func (r *hRechner) kontaktarten(p int32) map[hKontakt]string {
	besuch, video := map[hKontakt]bool{}, map[hKontakt]bool{}
	schluessel := func(b *hBesuch) hKontakt {
		if b.kontakt == 0 {
			return hKontakt{b.tag, 0, b.fall}
		}
		return hKontakt{b.tag, b.kontakt, -1}
	}
	jeTag := map[int32][]*hBesuch{}
	for _, b := range r.besuche[p] {
		k, bereich := schluessel(b), r.fall[b.fall].bereich
		for z := range b.ziffern {
			besuch[k] = besuch[k] || hHat(r.h.Besuch, bereich, z)
			video[k] = video[k] || hHat(r.h.Video, bereich, z)
		}
		jeTag[b.tag] = append(jeTag[b.tag], b)
	}
	aus := map[hKontakt]string{}
	for tag, l := range jeTag {
		t := hPatTag{p, tag}
		for _, s := range r.video[t] { // Videotermin: der nächste Eintrag mit weniger als 30 Minuten Abstand
			var wer *hBesuch
			nah := int32(30 * 60)
			for _, b := range l {
				if a := max(b.sek-s, s-b.sek); b.kontakt > 0 && s > 0 && a < nah {
					wer, nah = b, a
				}
			}
			if wer != nil {
				video[schluessel(wer)] = true
			}
		}
		for _, b := range l {
			k := schluessel(b)
			unklar := k.nr == 0 && len(r.video[t]) > 0 // Uhrzeit unbekannt und ein Videotermin am selben Tag
			switch {
			case video[k]:
				aus[k] = "video"
			case besuch[k], r.karte[t] && !unklar:
				aus[k] = "persoenlich"
			case r.termin[t] && !unklar:
				aus[k] = "termin"
			}
		}
	}
	return aus
}

// faelleVon: Fälle eines Patienten je Quartal der Leistungstage; ok = false: mehr, als das Format fasst
func (r *hRechner) faelleVon(p int32) ([]hFall, bool) {
	type platz struct{ q, fall int32 }
	type zeile struct{ tag, nr int32 }
	je := map[platz]map[zeile]map[string]int64{}
	for _, b := range r.besuche[p] {
		k, z := platz{quartalVon(b.tag), b.fall}, zeile{b.tag, b.kontakt}
		if je[k] == nil {
			je[k] = map[zeile]map[string]int64{}
		}
		if je[k][z] == nil {
			je[k][z] = map[string]int64{}
		}
		for x, n := range b.ziffern {
			je[k][z][x] += n
		}
	}
	art := r.kontaktarten(p)
	aus, ok := []hFall{}, true
	for k, zeilen := range je {
		f := &r.fall[k.fall]
		x := hFall{Q: quartalText(k.q), B: f.bereich, V: r.stamm(k.fall), Raus: f.raus, D: hListe(r.fallDiag[k.fall]), Gesichert: r.gesichert[k.fall]}
		if f.bereich == "ebm" && r.mitSchein {
			x.Schein = f.schein
		}
		ordnung := geordnet(zeilen, func(a, b zeile) int { return cmp.Or(cmp.Compare(a.tag, b.tag), cmp.Compare(a.nr, b.nr)) })
		for _, z := range ordnung {
			ziffern := []string{}
			for _, s := range geordnet(zeilen[z], strings.Compare) {
				for range min(zeilen[z][s], 9) {
					ziffern = append(ziffern, s)
				}
			}
			e := []any{tagText(z.tag), z.nr, ziffern}
			wer := hKontakt{z.tag, z.nr, -1}
			if z.nr == 0 {
				wer.fall = k.fall
			}
			if a := art[wer]; a != "" {
				e = append(e, a)
			}
			ok = ok && z.nr <= 50 && len(ziffern) <= 90
			x.L = append(x.L, e)
		}
		ok = ok && len(x.L) <= 300 && len(x.D) <= 100
		aus = append(aus, x)
	}
	// feste Reihenfolge, damit gleicher Inhalt den gleichen Prüfwert hat
	text := make(map[*hFall]string, len(aus))
	zeiger := make([]*hFall, len(aus))
	for i := range aus {
		b, _ := json.Marshal(&aus[i])
		zeiger[i], text[&aus[i]] = &aus[i], string(b)
	}
	slices.SortFunc(zeiger, func(a, b *hFall) int { return strings.Compare(text[a], text[b]) })
	sortiert := make([]hFall, len(aus))
	for i, f := range zeiger {
		sortiert[i] = *f
	}
	return sortiert, ok
}

// ---- Diagnosen ----

func (r *hRechner) istGesperrt(code string) bool {
	return slices.ContainsFunc(r.h.Gesperrt, func(g string) bool { return strings.HasPrefix(code, g) })
}

// hCode: nur der Code, ohne Zusatzzeichen
func hCode(s string) string {
	return strings.TrimRight(strings.TrimSpace(strings.ToUpper(s)), "+*!#. -")
}

// code: der Code, wenn er mitgehen darf. verlangt = Anfang steht in den Vorgaben; sonst nur als Dauerdiagnose zu einer Zuschlagsziffer.
func (r *hRechner) code(roh []byte) (c string, verlangt bool) {
	if c, da := r.codes[string(roh)]; da {
		return c, true
	}
	if c, da := r.rest[string(roh)]; da {
		return c, false
	}
	c = hCode(sEntschluesselt(roh))
	if !hIcdRe.MatchString(c) || r.istGesperrt(c) {
		c = ""
	} else if slices.ContainsFunc(r.h.Icd, func(a string) bool { return strings.HasPrefix(c, a) }) {
		r.codes[string(roh)] = c
		return c, true
	}
	r.rest[string(roh)] = c
	return c, false
}

func (r *hRechner) zumZuschlag(code, grad string) bool {
	return slices.ContainsFunc(r.regel, func(x hRegelCode) bool {
		return x.grad == grad && (x.code == code || x.gruppe && strings.HasPrefix(code, x.code))
	})
}

func (r *hRechner) diagnosen() error {
	faelle := map[int32]bool{}
	for _, l := range r.besuche {
		for _, b := range l {
			faelle[b.fall] = true
		}
	}
	am := map[sKennung][]int32{}
	if err := r.lesen("diagnose_im_fall", "diagnose fall", func(z *sZeile) {
		f, da := kennungAus(z.b(1))
		if n, bekannt := r.fallNr[f]; da && bekannt && faelle[n] {
			k, _ := kennungAus(z.b(0))
			am[k] = append(am[k], n)
		}
	}); err != nil {
		return err
	}
	grade, arten := r.z.Werte["diagnose.sicherheit"], r.z.Werte["diagnose.art"]
	dazu := func(m map[int32]map[hDiag]bool, wer int32, d hDiag) {
		if m[wer] == nil {
			m[wer] = map[hDiag]bool{}
		}
		m[wer][d] = true
	}
	return r.lesen("diagnose", "id patient icd sicherheit art beginn ende", func(z *sZeile) {
		grad := grade[string(z.b(3))]
		if grad == "" {
			return
		}
		k, _ := kennungAus(z.b(0))
		stehtAn := am[k]
		if grad == "G" {
			for _, f := range stehtAn {
				r.gesichert[f] = true
			}
		}
		dauer := false
		p := int32(-1)
		if arten[string(z.b(4))] == "dauer" {
			beginn, ende := hTag(z.b(5)), hTag(z.b(6))
			dauer = beginn <= r.heute && (ende == 0 || ende >= r.heute)
			if k, da := kennungAus(z.b(1)); da {
				if n, bekannt := r.patient[k]; bekannt && r.nummern.nr[n] > 0 {
					p = n
				}
			}
		}
		if len(stehtAn) == 0 && (p < 0 || !dauer) {
			return
		}
		c, verlangt := r.code(z.b(2))
		if c == "" || !verlangt && !(arten[string(z.b(4))] == "dauer" && r.zumZuschlag(c, grad)) {
			return
		}
		for _, f := range stehtAn {
			dazu(r.fallDiag, f, hDiag{c, grad})
		}
		if dauer && p >= 0 {
			dazu(r.dauer, p, hDiag{c, grad})
		}
	})
}

// hTag: Tag eines Datums oder eines Zeitpunkts (in deutscher Zeit), 0 = ohne
func hTag(b []byte) int32 {
	if len(b) > 10 {
		if t, ok := sZeitTag(b); ok {
			return t
		}
	}
	t, _ := sTag(b)
	return t
}

// zuschlaege: welche Diagnosen eine Zuschlagsziffer erlauben, laut Vertragsverzeichnis der Sicherung und heute gültig
func (r *hRechner) zuschlaege() error {
	if len(r.h.Zuschlag) == 0 || r.z.Tabellen["hzvregel"] == nil || r.z.Tabellen["hzvregel_diagnose"] == nil {
		return nil
	}
	r.zuschlag = []map[string]any{}
	type wunsch struct{ v, z string }
	liste := map[string][]string{} // Liste des Verzeichnisses → Verträge
	for _, h := range r.hzv {
		if h.stamm != "" && h.liste != "" && !slices.Contains(liste[h.liste], h.stamm) {
			liste[h.liste] = append(liste[h.liste], h.stamm)
		}
	}
	eintrag := map[sKennung][]wunsch{}
	if err := r.lesen("hzv", "id liste ziffer beginn ende", func(z *sZeile) {
		if !r.heuteGueltig(z, 3, 4) {
			return
		}
		for _, v := range liste[z.text(1)] {
			for _, w := range r.h.Zuschlag {
				for _, x := range w.Z {
					if w.V == v && hNorm("hzv", x) == hNorm("hzv", z.text(2)) {
						k, _ := kennungAus(z.b(0))
						eintrag[k] = append(eintrag[k], wunsch{v, x})
					}
				}
			}
		}
	}); err != nil {
		return err
	}
	regel := map[sKennung][]wunsch{}
	if err := r.lesen("hzvregel", "id hzv beginn ende", func(z *sZeile) {
		h, da := kennungAus(z.b(1))
		if w := eintrag[h]; da && w != nil && r.heuteGueltig(z, 2, 3) {
			k, _ := kennungAus(z.b(0))
			regel[k] = append(regel[k], w...)
		}
	}); err != nil {
		return err
	}
	type zeile struct {
		code, grad string
		dauer      bool
		alter      int64 // −1 = ohne Grenze
	}
	je := map[wunsch]map[zeile]bool{}
	if err := r.lesen("hzvregel_diagnose", "regel icd dauer gruppe alter_bis sicherheit", func(z *sZeile) {
		k, da := kennungAus(z.b(0))
		w := regel[k]
		x := zeile{code: hCode(z.text(1)), grad: r.z.Werte["diagnose.sicherheit"][z.text(5)], dauer: z.wahr(2), alter: -1}
		if !da || w == nil || x.grad == "" || !hAnfangRe.MatchString(x.code) || r.istGesperrt(x.code) {
			return
		}
		gruppe := z.wahr(3)
		if gruppe && slices.ContainsFunc(r.h.Gesperrt, func(g string) bool { return strings.HasPrefix(g, x.code) }) {
			return
		}
		if n, da, ok := z.ganz(4); da {
			if !ok || n < 0 || n > 150 {
				r.falschWert(z.b(4))
				return
			}
			x.alter = n
		}
		r.regel = append(r.regel, hRegelCode{x.code, x.grad, gruppe})
		if gruppe {
			x.code += "*"
		}
		for _, w := range w {
			if je[w] == nil {
				je[w] = map[zeile]bool{}
			}
			je[w][x] = true
		}
	}); err != nil {
		return err
	}
	wuensche := geordnet(je, func(a, b wunsch) int { return cmp.Or(strings.Compare(a.v, b.v), strings.Compare(a.z, b.z)) })
	for _, w := range wuensche {
		if len(je[w]) > 2000 || len(r.zuschlag) == 60 {
			continue // dann ist zu dieser Ziffer nichts bekannt
		}
		d := [][]any{}
		for _, x := range geordnet(je[w], func(a, b zeile) int {
			dauer := func(x zeile) int { return map[bool]int{true: 1}[x.dauer] }
			return cmp.Or(strings.Compare(a.code, b.code), strings.Compare(a.grad, b.grad), cmp.Compare(dauer(a), dauer(b)), cmp.Compare(a.alter, b.alter))
		}) {
			e := []any{x.code, x.grad, x.dauer}
			if x.alter >= 0 {
				e = append(e, x.alter)
			}
			d = append(d, e)
		}
		r.zuschlag = append(r.zuschlag, map[string]any{"v": w.v, "z": w.z, "d": d})
	}
	return nil
}

func (r *sRechner) heuteGueltig(z *sZeile, beginn, ende int) bool {
	b, e := r.tag(z.b(beginn)), r.tag(z.b(ende))
	return b <= r.heute && (e == 0 || e >= r.heute)
}

// ---- Behandlungsprogramme und Kassen ----

var hProgramme = strings.Fields("dm1 dm2 khk asthma copd herz osteo brust andere")

// kassenHzv: Hat die gesetzliche Kasse hier einen HZV-Vertrag, an dem die Praxis teilnimmt? nil = nicht bekannt
func (r *hRechner) kassenHzv() (func([]int32) *bool, error) {
	nichts := func([]int32) *bool { return nil }
	if r.z.Tabellen["hzvkasse"] == nil {
		return nichts, nil
	}
	eigene := map[string]bool{}
	if err := r.lesen("hzvvertrag", "nummer", func(z *sZeile) { eigene[z.text(0)] = true }); err != nil {
		return nil, err
	}
	begrenzt, hier := map[sKennung]bool{}, map[sKennung]bool{}
	if r.z.Tabellen["hzvkasse_gebiet"] != nil {
		if err := r.lesen("hzvkasse_gebiet", "hzvkasse gebiet beginn ende", func(z *sZeile) {
			k, _ := kennungAus(z.b(0))
			begrenzt[k] = true
			if r.heuteGueltig(z, 2, 3) && r.z.Werte["hzvkasse.gebiet"][z.text(1)] == "hier" {
				hier[k] = true
			}
		}); err != nil {
			return nil, err
		}
	}
	kasse, haupt := map[int32]bool{}, map[int32]bool{}
	if err := r.lesen("hzvkasse", "id nummer kasse hauptkasse beginn ende", func(z *sZeile) {
		k, _ := kennungAus(z.b(0))
		if !eigene[z.text(1)] || !r.heuteGueltig(z, 4, 5) || begrenzt[k] && !hier[k] {
			return
		}
		kasse[kasse7(z.b(2))], haupt[kasse7(z.b(3))] = true, true
	}); err != nil {
		return nil, err
	}
	return func(vertraege []int32) *bool {
		var wer *sVertrag // das neueste gültige gesetzliche Verhältnis mit Kassennummer
		for _, i := range vertraege {
			if v := &r.vertrag[i]; r.gueltig(v) && r.verhaeltnis(v) == "gesetzlich" && v.kasse > 0 && (wer == nil || v.beginn > wer.beginn) {
				wer = v
			}
		}
		if wer == nil {
			return nil
		}
		ja := kasse[wer.kasse] || wer.hauptkasse > 0 && haupt[wer.hauptkasse]
		return &ja
	}, nil
}
