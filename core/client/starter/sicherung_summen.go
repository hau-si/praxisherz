package main

// Summen je Quartal aus der Datensicherung (Stufe A). Alles bleibt im Speicher dieses Prozesses; hinaus gehen nur die Summen am Ende
// (Format: modules/auswertung/lib/summen.schema.json). Es wird nie geraten: Lässt sich ein Betrag nicht sicher bestimmen, zählt die
// Leistung unter „o“. Beträge sind ganze Milliardstel Euro.

import (
	"context"
	"encoding/json"
	"math/big"
	"regexp"
	"slices"
	"sort"
	"strings"
	"time"
)

type sErgebnis struct {
	Format    int             `json:"format"`
	Art       string          `json:"art"`
	Stufe     string          `json:"stufe"`
	Stand     string          `json:"stand"`
	Zuordnung string          `json:"zuordnung"`
	Vorgaben  string          `json:"vorgaben"`
	Quartale  []*sQuartalForm `json:"quartale"`
}

type sQuartalForm struct {
	Q       string         `json:"q"`
	Zeilen  []*sSumme      `json:"zeilen"`
	Faelle  []*sFaelle     `json:"faelle"`
	Kasse   sKasse         `json:"kasse"`
	Hzv     []sTeilnahme   `json:"hzv"`
	Gruppen []sGruppenZahl `json:"gruppen"`
	Zeit    *[]sZeitTage   `json:"zeit,omitempty"`
	Dmp     *[]*sDmpZahl   `json:"dmp,omitempty"`
	Offen   int64          `json:"offen"`
}

type sSumme struct {
	B    string           `json:"b"`
	V    string           `json:"v"`
	Z    string           `json:"z"`
	A    string           `json:"a"`
	N    int64            `json:"n"`
	S    int64            `json:"s"`
	O    int64            `json:"o"`
	P    int64            `json:"p"`
	Arzt map[string]int64 `json:"arzt"`
	p    int64            // Punkte in Milliardsteln
}

type sFaelle struct {
	B         string           `json:"b"`
	V         string           `json:"v"`
	Faelle    int64            `json:"faelle"`
	Patienten int64            `json:"patienten"`
	Raus      int64            `json:"raus"`
	Hzv       *int64           `json:"hzv,omitempty"`
	Schein    map[string]int64 `json:"schein,omitempty"`
	pat       map[int32]bool
}

type sKasse struct {
	NurKV  int64 `json:"nur_kv"`
	NurHzv int64 `json:"nur_hzv"`
	Beide  int64 `json:"beide"`
}
type sTeilnahme struct {
	V     string `json:"v"`
	Aktiv int64  `json:"aktiv"`
	Neu   int64  `json:"neu"`
	Weg   int64  `json:"weg"`
}
type sGruppenZahl struct {
	ID        string `json:"id"`
	V         string `json:"v"`
	Patienten int64  `json:"patienten"`
	NHzv      *int64 `json:"n_hzv,omitempty"`
}
type sZeitTage struct {
	Arzt string `json:"arzt"`
	Tage int64  `json:"tage"`
}

var (
	sZifferFormRe  = regexp.MustCompile(`^[A-Za-z0-9._/*-]*[0-9][A-Za-z0-9._/*-]*$`)
	sZifferNieRe   = regexp.MustCompile(`[0-9]{6}|[A-Za-z]{5}|[0-9][.][0-9]+[.][0-9]|[0-9]-[0-9]{2}-[0-9]|^[A-Za-z][0-9]{2}[.]`)
	sVertragRe     = regexp.MustCompile(`^[A-Z0-9]+(_[A-Z0-9]+)+$`)
	sFassungRe     = regexp.MustCompile(`_S[0-9]{1,3}$`)
	sKuerzelRe     = regexp.MustCompile(`^[A-Za-zÄÖÜäöüß0-9]{1,5}$`)
	sArtRe         = regexp.MustCompile(`^[A-Za-zÄÖÜäöüß0-9 .,()/+&_-]{1,40}$`)
	sLangeNummerRe = regexp.MustCompile(`[0-9]{6}`)
)

const (
	sEigene    = "EIGENE"            // Ziffern in freier Form (könnten ein Name sein) stehen zusammen
	sAndere    = "andere"            // Abrechnungsart, die in keinem Verzeichnis steht (könnte ein Name sein)
	sAnzahl    = 10_000              // größte glaubhafte Anzahl je Leistung
	sBetragMax = 100_000 * milliarde // größter glaubhafter Betrag (Euro) und größte Punktzahl je Leistung
)

// sFehlMin: so viele unpassende Angaben sind immer erlaubt, darüber 0,5 % der Leistungen. Veränderlich nur für Tests.
var sFehlMin int64 = 20

func zifferForm(z string) string {
	if len(z) <= 12 && sZifferFormRe.MatchString(z) && !sZifferNieRe.MatchString(z) {
		return z
	}
	return sEigene
}

type (
	sVertrag struct {
		patient, hzv, beginn, ende, art int32
		kasse, hauptkasse               int32  // letzte sieben Stellen, 0 = ohne; nur mit „kassen“
		klasse                          string // Bedeutung laut Zuordnung; nur mit „kassen“
		vertretung                      bool
		faktor                          int64
	}
	sFall struct {
		bereich, schein string
		vertrag, q      int32
		raus            bool
		faktor          int64
		zettel          sKennung
	}
	sTermin struct {
		fall, tag, rechnung int32
		q                   int
		arzt                string
	}
	sLeistung struct {
		termin, ziffer int32
		n              int64
		faktor, betrag int64 // −1 = nicht angegeben
	}
	sHzvVertrag struct{ name, stamm, liste string }
	sWert       struct {
		euro bool
		wert int64
	}
	sEintrag struct { // Ziffer in einem Verzeichnis
		von, bis int32
		werte    []sWert // EBM: Punkte oder Euro, ohne doppelte
		unklar   bool    // es gibt Bewertungen, die die Zuordnung nicht deutet oder ausschließt
	}
	sFassung struct {
		eintrag int32
		ueblich bool
		betrag  []struct {
			ab   int32
			wert int64
		}
	}
	sGoae struct {
		teil                       string
		punkte, preis, fest, fakto int64 // −1 = ohne
	}
	sArt struct {
		cent     int64
		faktoren map[string]int64
	}
	sPosten struct{ rechnung, ziffer, tag int32 }
)

// sRechner hält alles, was ein Lauf braucht.
type sRechner struct {
	l     *sLeser
	z     *sZuordnung
	v     *sVorgaben
	stand time.Time
	heute int32

	quartale              []int32
	qNr                   map[int32]int
	patient               map[sKennung]int32
	hzv                   []sHzvVertrag
	vertrag               []sVertrag
	arten                 []string
	fall                  []sFall
	termin                []sTermin
	ziffer                []string
	leistung              []sLeistung
	posten                map[sPosten]int64
	ebm                   map[string][]*sEintrag
	punkt                 map[int32]int64
	hzvZ                  map[string][]*sEintrag // Liste + Tab + Ziffer ohne führende Nullen
	hzvB                  map[*sEintrag][]*sFassung
	goae                  map[string][]sGoae
	art                   map[string]*sArt
	geburt                map[int32]int32
	fehl                  int64            // unpassende Angaben
	quartalFehl, fallZahl int64            // Fälle mit unglaubwürdigem Quartal, alle Fälle
	stellen               map[string]int64 // welche (sicherung_stellen.go)
	wo                    string           // Tabelle und Zeile, die gerade gelesen werden
	spalten               []string
	zeile                 *sZeile
	da                    map[string]bool // Tabellen der Sicherung, „schema.tabelle“
	dmp                   *sDmpZaehler    // nil = nicht bekannt

	kassen                          bool // auch Klasse und Kasse der Verhältnisse lesen (Verzeichnis, Hinweise)
	mitSchein                       bool
	vertragNr, terminNr, rechnungNr map[sKennung]int32 // nur während des Lesens
}

// summenRechnen liest eine Sicherung und liefert die Summen als JSON. Fehler sind Kennwörter (sGrund) oder das Ende von ctx.
func summenRechnen(ctx context.Context, werkzeug, datei string, z *sZuordnung, v *sVorgaben, stand time.Time) ([]byte, error) {
	if v == nil { // Summen-Datei ohne Vorgaben: laufendes Quartal und acht davor
		v = &sVorgaben{}
		for q := quartalVon(deutscherTag(stand)); len(v.Quartale) < 9; q-- {
			v.Quartale = append(v.Quartale, quartalText(q))
		}
	}
	r := neuerRechner(ctx, werkzeug, datei, z, stand)
	r.v = v
	for _, t := range v.Quartale {
		if q := quartalAus(t); quartalBeginn(q) <= r.heute {
			r.quartale = append(r.quartale, q)
		}
	}
	slices.Sort(r.quartale)
	if len(r.quartale) == 0 {
		return nil, sAlt
	}
	for i, q := range r.quartale {
		r.qNr[q] = i
	}
	if err := r.pruefen("summen"); err != nil {
		return nil, err
	}
	for _, schritt := range []func() error{r.stammdaten, r.faelleLesen, r.leistungenLesen, r.rechnungenLesen, r.verzeichnisse, r.privatLesen, r.geburtLesen, r.dmpLesen} {
		if err := schritt(); err != nil {
			return nil, err
		}
	}
	e := &sErgebnis{Format: 1, Art: "praxisherz-auswertung-summen", Stufe: "a", Stand: stand.UTC().Format("2006-01-02T15:04:05Z"), Zuordnung: z.Pruef, Vorgaben: v.Pruef}
	if err := r.summieren(e); err != nil {
		return nil, err
	}
	roh, err := json.Marshal(e)
	if err == nil && len(roh) > sKlarMax {
		err = sGrenze
	}
	return roh, err
}

func neuerRechner(ctx context.Context, werkzeug, datei string, z *sZuordnung, stand time.Time) *sRechner {
	return &sRechner{l: &sLeser{ctx: ctx, werkzeug: werkzeug, datei: datei, schema: z.Schema}, z: z, stand: stand, heute: deutscherTag(stand), qNr: map[int32]int{},
		patient: map[sKennung]int32{}, posten: map[sPosten]int64{}, ebm: map[string][]*sEintrag{}, punkt: map[int32]int64{}, hzvZ: map[string][]*sEintrag{},
		hzvB: map[*sEintrag][]*sFassung{}, goae: map[string][]sGoae{}, art: map[string]*sArt{}, geburt: map[int32]int32{}}
}

// Nur diese Tabellen halten eine Lieferung an, wenn T2med sie ändert; mehr liest sie nicht. Ausnahmen: Die Summen lesen „dmp“ freiwillig mit (sicherung_dmp.go), die Hinweise „arzt“, „dmp_versand“ und „dmp_versand_dok“ (sicherung_dmp2.go).
var sLieferTabellen = map[string][]string{
	"summen":      strings.Fields("arzt patient hzvvertrag hzvname vertrag fall schein tag leistung zusatz rechnung position ebm ebm_wert ebm_punktwert hzv hzv_fassung hzv_betrag goae goae_eigen art art_eigen art_faktor art_eigen_faktor"),
	"verzeichnis": strings.Fields("patient hzvvertrag hzvname vertrag teilnahme telefon patient_telefon email patient_email pin kartei_pin"),
	"auswahl":     strings.Fields("patient hzvvertrag hzvname vertrag teilnahme telefon patient_telefon email patient_email pin kartei_pin arzt fall tag leistung termin"), // Verzeichnis mit Auswahl der Patienten
	"hinweise":    strings.Fields("patient hzvvertrag hzvname vertrag fall schein tag leistung zusatz teilnahme karte termin videotermin terminart diagnose diagnose_im_fall dmp hzvkasse hzvkasse_gebiet hzv hzvregel hzvregel_diagnose"),
	"rechnungen":  strings.Fields("privatrechnung zahlung"),
}

// pruefen: vollständig, alt genug und alle Tabellen für diese Lieferung da? Die letzte Tabelle wird bis zum Ende gelesen und verworfen.
func (r *sRechner) pruefen(lieferung string) error {
	tabellen, stand, err := r.l.inhalt()
	if err != nil {
		return err
	}
	if !stand.IsZero() && r.stand.Sub(stand) > sAltNach {
		return sAlt // alte Sicherung, nur neu kopiert
	}
	letzte := tabellen[len(tabellen)-1]
	if err := r.l.durchlesen(letzte[0], letzte[1]); err != nil {
		return err
	}
	r.da = map[string]bool{}
	for _, t := range tabellen {
		r.da[t[0]+"."+t[1]] = true
	}
	for name, t := range r.z.Tabellen {
		if slices.Contains(sLieferTabellen[lieferung], name) && !r.da[r.z.Schema+"."+t.Tabelle] {
			return sAufbau
		}
	}
	return nil
}

func (r *sRechner) lesen(name, spalten string, fn func(*sZeile)) error {
	r.wo, r.spalten = name, strings.Fields(strings.ReplaceAll(spalten, "?", ""))
	return r.l.tabelle(r.z.Tabellen[name], spalten, false, func(z *sZeile) { r.zeile = z; fn(z) })
}

func (r *sRechner) tag(b []byte) int32 {
	t, ok := sTag(b)
	if !ok {
		r.falschWert(b)
	}
	return t
}

// dez: −1 = ohne Wert
func (r *sRechner) dez(b []byte) int64 {
	if b == nil {
		return -1
	}
	n, ok := sDezimal(b)
	if !ok || n < 0 {
		r.falschWert(b)
		return -1
	}
	return n
}

// ---- Lesen ----

func (r *sRechner) stammdaten() error {
	name := map[string]string{}
	if err := r.lesen("hzvname", "nummer name", func(z *sZeile) { name[z.text(0)] = z.text(1) }); err != nil {
		return err
	}
	hzvNr := map[sKennung]int32{}
	if err := r.lesen("hzvvertrag", "id nummer liste", func(z *sZeile) {
		k, _ := kennungAus(z.b(0))
		v := sHzvVertrag{name: name[z.text(1)], liste: z.text(2)}
		if len(v.name) > 40 || !sVertragRe.MatchString(v.name) || !sVertragRe.MatchString(sFassungRe.ReplaceAllString(v.name, "")) {
			v.name = "" // unbekannter Vertrag: seine Leistungen stehen unter „offen“
		}
		v.stamm = sFassungRe.ReplaceAllString(v.name, "")
		hzvNr[k] = int32(len(r.hzv))
		r.hzv = append(r.hzv, v)
	}); err != nil {
		return err
	}
	artNr := map[string]int32{}
	r.vertragNr = map[sKennung]int32{}
	spalten := "id patient hzvvertrag beginn ende vertretung abrechnungsart faktor"
	if r.kassen {
		spalten += " klasse kasse hauptkasse"
	}
	if err := r.lesen("vertrag", spalten, func(z *sZeile) {
		v := sVertrag{patient: -1, hzv: -1, art: -1, beginn: r.tag(z.b(3)), ende: r.tag(z.b(4)), vertretung: z.wahr(5), faktor: r.dez(z.b(7))}
		if k, da := kennungAus(z.b(1)); da {
			v.patient = r.patientNr(k)
		}
		if r.kassen {
			v.klasse, v.kasse, v.hauptkasse = r.z.Werte["vertrag.klasse"][z.text(8)], kasse7(z.b(9)), kasse7(z.b(10))
		}
		if k, da := kennungAus(z.b(2)); da {
			if n, bekannt := hzvNr[k]; bekannt {
				v.hzv = n
			}
		}
		if b := z.b(6); b != nil {
			n, bekannt := artNr[string(b)]
			if !bekannt {
				n = int32(len(r.arten))
				artNr[string(b)] = n
				r.arten = append(r.arten, z.text(6))
			}
			v.art = n
		}
		k, _ := kennungAus(z.b(0))
		r.vertragNr[k] = int32(len(r.vertrag))
		r.vertrag = append(r.vertrag, v)
	}); err != nil {
		return err
	}
	return nil
}

// patientNr: laufende Nummer eines Patienten in diesem Lauf
func (r *sRechner) patientNr(k sKennung) int32 {
	n, da := r.patient[k]
	if !da {
		n = int32(len(r.patient))
		r.patient[k] = n
	}
	return n
}

func (r *sRechner) faelle() (map[sKennung]int32, error) {
	klasse := r.z.Werte["fall.klasse"]
	fallNr := map[sKennung]int32{}
	return fallNr, r.lesen("fall", "id klasse vertrag quartal beginn raus schein faktor", func(z *sZeile) {
		f := sFall{bereich: klasse[z.text(1)], vertrag: -1, raus: z.wahr(5), faktor: r.dez(z.b(7)), schein: "unklar"}
		if k, da := kennungAus(z.b(2)); da {
			if n, bekannt := r.vertragNr[k]; bekannt {
				f.vertrag = n
			}
		}
		f.q = r.quartalszahl(z)
		f.zettel, _ = kennungAus(z.b(6))
		k, _ := kennungAus(z.b(0))
		fallNr[k] = int32(len(r.fall))
		r.fall = append(r.fall, f)
	})
}

func (r *sRechner) faelleLesen() error {
	fallNr, err := r.faelle()
	if err != nil {
		return err
	}
	r.vertragNr = nil
	kuerzel := map[sKennung]string{}
	if err := r.lesen("arzt", "id kuerzel", func(z *sZeile) {
		k, _ := kennungAus(z.b(0))
		if t := z.text(1); sKuerzelRe.MatchString(t) {
			kuerzel[k] = t
		}
	}); err != nil {
		return err
	}
	rechnungNr := map[sKennung]int32{}
	terminNr := map[sKennung]int32{}
	if err := r.lesen("tag", "id fall arzt zeit rechnung", func(z *sZeile) {
		t := sTermin{fall: -1, rechnung: -1, arzt: "-"}
		if k, da := kennungAus(z.b(1)); da {
			if n, bekannt := fallNr[k]; bekannt {
				t.fall = n
			}
		}
		q := int32(0)
		if b := z.b(3); b != nil {
			var ok bool
			if t.tag, ok = sZeitTag(b); !ok {
				r.falschWert(b)
			}
			q = quartalVon(t.tag)
		} else if t.fall >= 0 {
			q = r.fall[t.fall].q // ohne Tag: nur als „offen“ im Quartal des Falls
		}
		nr, da := r.qNr[q]
		if !da || t.tag > r.heute && t.tag != 0 {
			return
		}
		t.q = nr
		if k, da := kennungAus(z.b(2)); da {
			if x := kuerzel[k]; x != "" {
				t.arzt = x
			}
		}
		if k, da := kennungAus(z.b(4)); da {
			n, bekannt := rechnungNr[k]
			if !bekannt {
				n = int32(len(rechnungNr))
				rechnungNr[k] = n
			}
			t.rechnung = n
		}
		k, _ := kennungAus(z.b(0))
		terminNr[k] = int32(len(r.termin))
		r.termin = append(r.termin, t)
	}); err != nil {
		return err
	}
	r.terminNr, r.rechnungNr = terminNr, rechnungNr
	da := map[int32]bool{}
	for i := range r.termin {
		if f := r.termin[i].fall; f >= 0 {
			da[f] = true
		}
	}
	return r.scheinLesen(da)
}

// scheinLesen: Scheinart dieser Fälle; läuft nur mit, wenn die Zuordnung sie deutet.
func (r *sRechner) scheinLesen(faelle map[int32]bool) error {
	if r.z.Tabellen["schein"] == nil || len(r.z.Werte["schein.art"]) == 0 || r.z.Tabellen["fall"].Spalten["schein"] == "" {
		return nil
	}
	r.mitSchein = true
	zettel := map[sKennung][]int32{}
	for f := range faelle {
		if r.fall[f].bereich == "ebm" {
			zettel[r.fall[f].zettel] = append(zettel[r.fall[f].zettel], f)
		}
	}
	return r.lesen("schein", "id art", func(z *sZeile) {
		k, _ := kennungAus(z.b(0))
		for _, f := range zettel[k] {
			if a := r.z.Werte["schein.art"][z.text(1)]; a != "" {
				r.fall[f].schein = a
			}
		}
	})
}

// quartalszahl: Quartal des Falls; leer, solange nicht abgerechnet, dann der Beginn
// oder wenn dort kein glaubwürdiges Jahr steht (alte Fälle tragen teils einen Platzhalter).
func (r *sRechner) quartalszahl(z *sZeile) int32 {
	r.fallZahl++
	if q, ok := r.quartalLesen(z, 3); q > 0 {
		return q
	} else if !ok {
		r.quartalFehl++
		r.vermerkenWert(z.b(3))
	}
	return quartalVon(r.tag(z.b(4)))
}

func (r *sRechner) leistungenLesen() error {
	zifferNr := map[string]int32{}
	nr := map[sKennung]int32{}
	if err := r.lesen("leistung", "id tag ziffer", func(z *sZeile) {
		k, _ := kennungAus(z.b(1))
		t, da := r.terminNr[k]
		if !da {
			return
		}
		b := z.b(2)
		zi, bekannt := zifferNr[string(b)]
		if !bekannt {
			zi = int32(len(r.ziffer))
			zifferNr[string(b)] = zi
			r.ziffer = append(r.ziffer, z.text(2))
		}
		k, _ = kennungAus(z.b(0))
		nr[k] = int32(len(r.leistung))
		r.leistung = append(r.leistung, sLeistung{termin: t, ziffer: zi, n: 1, faktor: -1, betrag: -1})
	}); err != nil {
		return err
	}
	r.terminNr = nil
	typ := r.z.Werte["zusatz.typ"]
	return r.lesen("zusatz", "leistung typ ganz dezimal", func(z *sZeile) {
		was := typ[string(z.b(1))]
		if was == "" {
			return // andere Zusätze (auch Text) liest niemand
		}
		k, _ := kennungAus(z.b(0))
		i, da := nr[k]
		if !da {
			return
		}
		l := &r.leistung[i]
		w := z.b(3)
		if w == nil {
			w = z.b(2)
		}
		switch was {
		case "anzahl":
			if n, da, ok := z.ganz(2); da && ok && n > 0 && n <= sAnzahl {
				l.n = n
			} else if da {
				r.falschWert(z.b(2))
			}
		case "faktor":
			l.faktor = r.dez(w)
		case "betrag":
			l.betrag = r.dez(w)
		}
	})
}

// rechnungenLesen: Beträge gestellter Rechnungen je Ziffer und Tag; ungültige zählen wie „noch nicht gestellt“.
func (r *sRechner) rechnungenLesen() error {
	mappe := map[sKennung]int32{}
	gueltig := make([]bool, len(r.rechnungNr))
	if err := r.lesen("rechnung", "id positionen ungueltig", func(z *sZeile) {
		k, _ := kennungAus(z.b(0))
		n, da := r.rechnungNr[k]
		if !da || z.wahr(2) {
			return
		}
		gueltig[n] = true
		if k, da := kennungAus(z.b(1)); da {
			mappe[k] = n
		}
	}); err != nil {
		return err
	}
	r.rechnungNr = nil
	for i := range r.termin {
		if n := r.termin[i].rechnung; n >= 0 && !gueltig[n] {
			r.termin[i].rechnung = -1
		}
	}
	zifferNr := map[string]int32{}
	for i, t := range r.ziffer {
		zifferNr[t] = int32(i)
	}
	return r.lesen("position", "positionen ziffer zeit betrag", func(z *sZeile) {
		k, _ := kennungAus(z.b(0))
		n, da := mappe[k]
		if !da {
			return
		}
		zi, da := zifferNr[z.text(1)]
		tag, ok := sZeitTag(z.b(2))
		betrag, lesbar := sDezimal(z.b(3))
		if !ok || !lesbar {
			r.falsch("position.zeit " + wertForm(z.b(2)) + ", betrag " + wertForm(z.b(3)))
			return
		}
		if da {
			r.posten[sPosten{n, zi, tag}] += betrag
		}
	})
}

func (r *sRechner) verzeichnisse() error {
	// nur Ziffern, die vorkommen
	da := map[string]bool{}
	for _, t := range r.ziffer {
		da[t], da["0\t"+sKern("hzv", t)] = true, true
	}
	id := map[sKennung]*sEintrag{}
	if err := r.lesen("ebm", "id ziffer beginn ende", func(z *sZeile) {
		if t := z.text(1); da[t] {
			e := &sEintrag{von: r.tag(z.b(2)), bis: r.tag(z.b(3))}
			r.ebm[t] = append(r.ebm[t], e)
			k, _ := kennungAus(z.b(0))
			id[k] = e
		}
	}); err != nil {
		return err
	}
	einheit := r.z.Werte["ebm_wert.einheit"]
	r.wo, r.spalten = "ebm_wert", strings.Fields("ebm einheit wert")
	if err := r.l.tabelle(r.z.Tabellen["ebm_wert"], "ebm einheit wert", true, func(z *sZeile) {
		r.zeile = z
		k, _ := kennungAus(z.b(0))
		e := id[k]
		if e == nil {
			return
		}
		w := r.dez(z.b(2))
		art := einheit[z.text(1)]
		if !z.passt || art == "" || w < 0 {
			e.unklar = e.unklar || !z.passt || art == "" // ausgeschlossen oder nicht gedeutet
			if z.passt {
				e.werte = append(e.werte, sWert{wert: -1}) // nicht gedeutet: nie raten
			}
			return
		}
		e.werte = append(e.werte, sWert{euro: art == "euro", wert: w})
	}); err != nil {
		return err
	}
	if err := r.lesen("ebm_punktwert", "jahr cent", func(z *sZeile) {
		if j, da, ok := z.ganz(0); da && ok {
			if c := r.dez(z.b(1)); c > 0 {
				r.punkt[int32(j)] = c
			}
		}
	}); err != nil {
		return err
	}
	hid := map[sKennung]*sEintrag{}
	if err := r.lesen("hzv", "id liste ziffer beginn ende", func(z *sZeile) {
		if t := sKern("hzv", z.text(2)); da["0\t"+t] {
			e := &sEintrag{von: r.tag(z.b(3)), bis: r.tag(z.b(4))}
			n := z.text(1) + "\t" + t
			r.hzvZ[n] = append(r.hzvZ[n], e)
			k, _ := kennungAus(z.b(0))
			hid[k] = e
		}
	}); err != nil {
		return err
	}
	fid := map[sKennung]*sFassung{}
	if err := r.lesen("hzv_fassung", "id hzv ueblich", func(z *sZeile) {
		k, _ := kennungAus(z.b(1))
		if e := hid[k]; e != nil {
			f := &sFassung{ueblich: z.wahr(2)}
			r.hzvB[e] = append(r.hzvB[e], f)
			k, _ = kennungAus(z.b(0))
			fid[k] = f
		}
	}); err != nil {
		return err
	}
	return r.lesen("hzv_betrag", "fassung betrag ab", func(z *sZeile) {
		k, _ := kennungAus(z.b(0))
		if f := fid[k]; f != nil {
			if w := r.dez(z.b(1)); w >= 0 {
				f.betrag = append(f.betrag, struct {
					ab   int32
					wert int64
				}{r.tag(z.b(2)), w})
			}
		}
	})
}

func (r *sRechner) privatLesen() error {
	da := map[string]bool{}
	for _, t := range r.ziffer {
		da[t] = true
	}
	eigen := map[string][]sGoae{}
	for _, t := range []string{"goae", "goae_eigen"} {
		ziel := r.goae
		if t == "goae_eigen" {
			ziel = eigen
		}
		if err := r.lesen(t, "ziffer teil punkte preis fest faktor", func(z *sZeile) {
			n := z.text(0)
			if !da[n] {
				return
			}
			teil := z.text(1)
			if x := r.z.Werte["goae.teil"][teil]; x != "" {
				teil = x
			}
			ziel[n] = append(ziel[n], sGoae{teil: teil, punkte: r.dez(z.b(2)), preis: r.dez(z.b(3)), fest: r.dez(z.b(4)), fakto: r.dez(z.b(5))})
		}); err != nil {
			return err
		}
	}
	for n, l := range eigen {
		r.goae[n] = l // eigene Ziffern der Praxis gehen vor
	}
	for _, t := range []string{"art", "art_eigen"} {
		id := map[sKennung]*sArt{}
		if err := r.lesen(t, "id name cent", func(z *sZeile) {
			a := &sArt{cent: r.dez(z.b(2)), faktoren: map[string]int64{}}
			r.art[z.text(1)] = a
			k, _ := kennungAus(z.b(0))
			id[k] = a
		}); err != nil {
			return err
		}
		if err := r.lesen(t+"_faktor", "art teil faktor", func(z *sZeile) {
			k, _ := kennungAus(z.b(0))
			if a := id[k]; a != nil {
				if f := r.dez(z.b(2)); f > 0 {
					a.faktoren[z.text(1)] = f
				}
			}
		}); err != nil {
			return err
		}
	}
	return nil
}

// geburtLesen: nur, wenn eine Gruppe nach dem Alter fragt; sonst läuft die Tabelle gar nicht durch den Speicher.
func (r *sRechner) geburtLesen() error {
	if r.z.Tabellen["patient"] == nil || !slices.ContainsFunc(r.v.Gruppen, func(g sGruppe) bool { return g.Alter != nil }) {
		return nil
	}
	return r.lesen("patient", "id geburt", func(z *sZeile) {
		k, _ := kennungAus(z.b(0))
		if n, da := r.patient[k]; da {
			if t := r.tag(z.b(1)); t > 0 {
				r.geburt[n] = t
			}
		}
	})
}

// ---- Beträge ----

// sMal: a × b in Milliardsteln, kaufmännisch gerundet; −1 = zu groß
func sMal(a, b int64) int64 {
	x := new(big.Int).Mul(big.NewInt(a), big.NewInt(b))
	x.Add(x, big.NewInt(milliarde/2)).Quo(x, big.NewInt(milliarde))
	if !x.IsInt64() {
		return -1
	}
	return x.Int64()
}

const cent = milliarde / 100

func (e *sEintrag) gilt(tag int32) bool { return e.von <= tag && (e.bis == 0 || tag <= e.bis) }

// ebmWert: Betrag und Punkte einer Ziffer an einem Tag; nur, wenn genau einer passt. Eine Ziffer ohne jede Bewertung (Kennnummer) ist 0 wert.
func (r *sRechner) ebmWert(ziffer string, tag int32) (betrag, punkte int64, ok bool) {
	gefunden, unklar := false, false
	var w *sWert
	for _, e := range r.ebm[ziffer] {
		if !e.gilt(tag) {
			continue
		}
		gefunden, unklar = true, unklar || e.unklar
		for i := range e.werte {
			if e.werte[i].wert < 0 || w != nil && *w != e.werte[i] {
				return 0, 0, false
			}
			w = &e.werte[i]
		}
	}
	switch {
	case w == nil:
		return 0, 0, gefunden && !unklar
	case w.euro:
		return w.wert, 0, true
	}
	pw := r.punkt[tag/10000]
	if pw == 0 && w.wert != 0 {
		return 0, 0, false
	}
	betrag = sMal(w.wert, pw/100)
	if pw%100 != 0 {
		betrag = sMal(w.wert, pw) / 100
	}
	return betrag, w.wert, betrag >= 0
}

// hzvWert: der jüngste Betrag der üblichen Fassung; mehrere verschiedene = nicht berechenbar
func (r *sRechner) hzvWert(liste, ziffer string, tag int32) (int64, bool) {
	wert, da, gefunden, leer := int64(0), false, false, true
	for _, e := range r.hzvZ[liste+"\t"+sKern("hzv", ziffer)] {
		if !e.gilt(tag) {
			continue
		}
		gefunden = true
		alle := !slices.ContainsFunc(r.hzvB[e], func(f *sFassung) bool { return f.ueblich })
		for _, f := range r.hzvB[e] {
			if len(f.betrag) > 0 {
				leer = false
			}
			if !alle && !f.ueblich {
				continue
			}
			ab, w := int32(-1), int64(0)
			for _, b := range f.betrag {
				if b.ab > tag || b.ab < ab {
					continue
				}
				if b.ab == ab && b.wert != w {
					return 0, false
				}
				ab, w = b.ab, b.wert
			}
			if ab < 0 {
				continue
			}
			if da && w != wert {
				return 0, false
			}
			wert, da = w, true
		}
	}
	return wert, da || gefunden && leer
}

// goaeWert: noch nicht berechnete Privatleistung. Festbetrag oder Preis gehen vor, sonst Punkte × Punktwert × Faktor, auf den Cent gerundet.
func (r *sRechner) goaeWert(l *sLeistung, f *sFall) (int64, bool) {
	if f.vertrag < 0 {
		return 0, false
	}
	v := &r.vertrag[f.vertrag]
	var a *sArt
	if v.art >= 0 {
		a = r.art[r.arten[v.art]]
	}
	wert, da := int64(0), false
	for _, g := range r.goae[r.ziffer[l.ziffer]] {
		w := int64(-1)
		switch {
		case g.fest > 0:
			w = g.fest
		case g.preis > 0:
			w = g.preis
		case g.punkte > 0 && a != nil && a.cent > 0:
			faktor := l.faktor
			if faktor <= 0 {
				eigener := f.faktor
				if eigener <= 0 {
					eigener = v.faktor
				}
				if eigener > 0 && strings.ContainsAny(g.teil, "AEOMaeom") {
					return 0, false // technische und Laborleistungen haben am Fall einen eigenen Faktor, den die Zuordnung nicht kennt
				}
				if faktor = eigener; faktor <= 0 {
					faktor = g.fakto
				}
				if faktor <= 0 {
					faktor = a.faktoren[g.teil]
				}
			}
			if faktor > 0 {
				x := new(big.Int).Mul(big.NewInt(g.punkte), big.NewInt(a.cent))
				x.Mul(x, big.NewInt(faktor))
				eins := new(big.Int).Exp(big.NewInt(10), big.NewInt(27), nil) // Punkte × Cent × Faktor je Milliardstel = ganze Cent
				x.Add(x, new(big.Int).Quo(eins, big.NewInt(2))).Quo(x, eins)
				if x.IsInt64() && x.Int64() < milliarde {
					w = x.Int64() * cent
				}
			}
		}
		if w < 0 || da && w != wert {
			return 0, false
		}
		wert, da = w, true
	}
	return wert, da
}

// ---- Zusammenzählen ----

type sTeil struct {
	b, v, z, a string
	q          int
}

func (r *sRechner) summieren(e *sErgebnis) error {
	nq := len(r.quartale)
	form := make([]*sQuartalForm, nq)
	for i, q := range r.quartale {
		form[i] = &sQuartalForm{Q: quartalText(q), Zeilen: []*sSumme{}, Faelle: []*sFaelle{}, Hzv: []sTeilnahme{}, Gruppen: []sGruppenZahl{}}
	}
	e.Quartale = form
	eingeschrieben := r.teilnahme(form)
	zeilen := map[sTeil]*sSumme{}
	fallDa := make([]map[int32]bool, nq)
	kv, hzv := make([]map[int32]bool, nq), make([]map[int32]bool, nq)
	for i := range fallDa {
		fallDa[i], kv[i], hzv[i] = map[int32]bool{}, map[int32]bool{}, map[int32]bool{}
	}
	gruppen := newGruppen(r, nq)
	minuten := map[int]map[string]map[int32]int{}
	verbucht := map[sPosten]bool{}
	var gesamt int64
	for i := range r.leistung {
		l := &r.leistung[i]
		t := &r.termin[l.termin]
		gesamt += l.n
		ziffer := r.ziffer[l.ziffer]
		var f *sFall
		if t.fall >= 0 {
			f = &r.fall[t.fall]
		}
		vert := ""
		if f != nil && f.bereich == "hzv" && f.vertrag >= 0 {
			if h := r.vertrag[f.vertrag].hzv; h >= 0 {
				vert = r.hzv[h].name
			}
		}
		if f == nil || f.bereich == "" || f.vertrag < 0 || f.bereich == "hzv" && vert == "" {
			form[t.q].Offen += l.n
			switch {
			case f == nil:
				r.falsch("Leistung ohne Fall")
			case f.bereich == "":
				r.falsch("Fall mit unbekannter Klasse")
			case f.vertrag < 0:
				r.falsch("Fall ohne Versicherungsverhältnis, " + f.bereich)
			default:
				r.falsch("HZV-Vertrag ohne Namen")
			}
			continue
		}
		if ziffer == "" || t.tag == 0 { // leer oder ohne Tag: in der Praxis üblich, kein Fehler der Zuordnung
			form[t.q].Offen += l.n
			continue
		}
		k := sTeil{b: f.bereich, v: vert, z: zifferForm(ziffer), q: t.q}
		if k.z == sEigene && (k.b == "ebm" || k.b == "hzv") {
			r.falsch("Ziffer in " + k.b + " " + wertForm([]byte(ziffer))) // Kassenziffern haben immer eine Form; viele andere heißen: falsche Spalte
		}
		v := &r.vertrag[f.vertrag]
		if k.b == "goae" && v.art >= 0 {
			if k.a = r.arten[v.art]; r.art[k.a] == nil || len([]rune(k.a)) > 40 || !sArtRe.MatchString(k.a) || sLangeNummerRe.MatchString(k.a) {
				k.a = sAndere
			}
		}
		s := zeilen[k]
		if s == nil {
			s = &sSumme{B: k.b, V: k.v, Z: k.z, A: k.a, Arzt: map[string]int64{}}
			zeilen[k] = s
			form[k.q].Zeilen = append(form[k.q].Zeilen, s)
		}
		s.N += l.n
		s.Arzt[t.arzt] += l.n
		betrag, punkte, ok := int64(0), int64(0), false
		mal := l.n
		switch {
		case (k.b == "goae" || k.b == "bg") && t.rechnung >= 0:
			p := sPosten{t.rechnung, l.ziffer, t.tag}
			if betrag, ok = r.posten[p]; ok {
				if mal = 1; verbucht[p] {
					mal = 0
				}
				verbucht[p] = true
			}
		case l.betrag >= 0:
			betrag, mal, ok = l.betrag, 1, true
		case k.b == "ebm":
			betrag, punkte, ok = r.ebmWert(ziffer, t.tag)
		case k.b == "hzv":
			betrag, ok = r.hzvWert(r.hzv[v.hzv].liste, ziffer, t.tag)
		case k.b == "goae":
			betrag, ok = r.goaeWert(l, f)
		}
		if ok && (betrag > sBetragMax || betrag < -sBetragMax || punkte > sBetragMax) {
			ok = false // unglaubwürdig; schützt auch vor einem Überlauf
			r.falsch("Betrag zu hoch, " + k.b)
		}
		if ok {
			s.S += betrag * mal
			s.p += punkte * mal
		} else {
			s.O += l.n
		}
		if s.S > 1e16 || s.S < -1e16 || s.p > 1e18 || s.N > 1e7 {
			return sGrenze
		}
		fallDa[t.q][t.fall] = true
		if v.patient >= 0 {
			if k.b == "ebm" {
				kv[t.q][v.patient] = true
			} else if k.b == "hzv" {
				hzv[t.q][v.patient] = true
			}
			gruppen.zaehlen(l, t, k.b, sFassungRe.ReplaceAllString(vert, ""), v, k.b == "ebm" && eingeschrieben[t.q][v.patient])
		}
		if r.v.Zeit != nil && k.b == "ebm" {
			if m := r.v.Zeit.Minuten[ziffer]; m > 0 {
				if minuten[t.q] == nil {
					minuten[t.q] = map[string]map[int32]int{}
				}
				if minuten[t.q][t.arzt] == nil {
					minuten[t.q][t.arzt] = map[int32]int{}
				}
				minuten[t.q][t.arzt][t.tag] += m * int(l.n)
			}
		}
	}
	if r.zuViele(r.fehl, gesamt) {
		return r.nichtPassend(gesamt)
	}
	dmp := r.dmpZaehlen()
	for q := range form {
		if dmp != nil {
			form[q].Dmp = &dmp[q]
		}
		r.faelleZaehlen(form[q], fallDa[q], eingeschrieben[q])
		for p := range kv[q] {
			if hzv[q][p] {
				form[q].Kasse.Beide++
			} else {
				form[q].Kasse.NurKV++
			}
		}
		form[q].Kasse.NurHzv = int64(len(hzv[q])) - form[q].Kasse.Beide
		form[q].Gruppen = gruppen.ergebnis(q)
		if z := r.v.Zeit; z != nil {
			liste := []sZeitTage{}
			for arzt, tage := range minuten[q] {
				t := sZeitTage{Arzt: arzt}
				for _, m := range tage {
					if m > z.Grenze {
						t.Tage++
					}
				}
				liste = append(liste, t)
			}
			sort.Slice(liste, func(a, b int) bool { return liste[a].Arzt < liste[b].Arzt })
			form[q].Zeit = &liste
		}
		for _, s := range form[q].Zeilen {
			s.P = (s.p + milliarde/2) / milliarde
			if len(s.Arzt) > 50 {
				return sWerte // so viele Ärzte gibt es nicht: falsche Spalte
			}
		}
		sort.Slice(form[q].Zeilen, func(a, b int) bool {
			x, y := form[q].Zeilen[a], form[q].Zeilen[b]
			return slices.Compare([]string{x.B, x.V, x.Z, x.A}, []string{y.B, y.V, y.Z, y.A}) < 0
		})
		if len(form[q].Zeilen) > 5000 || len(form[q].Faelle) > 40 || len(form[q].Hzv) > 40 || len(form[q].Gruppen) > 800 || form[q].Zeit != nil && len(*form[q].Zeit) > 50 {
			return sGrenze
		}
	}
	return nil
}

// teilnahme: Eingeschriebene je Vertrag (gültig an einem Tag des Quartals, ohne Vertretung und ohne noch nicht begonnene) mit Zu- und Abgängen.
func (r *sRechner) teilnahme(form []*sQuartalForm) []map[int32]bool {
	type wer struct {
		patient int32
		stamm   string
	}
	im := func(q int32) map[wer]bool {
		m := map[wer]bool{}
		for i := range r.vertrag {
			v := &r.vertrag[i]
			if v.hzv < 0 || v.patient < 0 || v.vertretung || v.beginn == 0 || v.beginn >= quartalBeginn(q+1) || v.beginn > r.heute || v.ende != 0 && v.ende < quartalBeginn(q) {
				continue
			}
			if s := r.hzv[v.hzv].stamm; s != "" {
				m[wer{v.patient, s}] = true
			}
		}
		return m
	}
	alle := make([]map[int32]bool, len(form))
	for i, q := range r.quartale {
		jetzt, davor := im(q), im(q-1)
		alle[i] = map[int32]bool{}
		zahl := map[string]*sTeilnahme{}
		hole := func(s string) *sTeilnahme {
			if zahl[s] == nil {
				zahl[s] = &sTeilnahme{V: s}
			}
			return zahl[s]
		}
		for w := range jetzt {
			alle[i][w.patient] = true
			hole(w.stamm).Aktiv++
			if !davor[w] {
				hole(w.stamm).Neu++
			}
		}
		for w := range davor {
			if !jetzt[w] {
				hole(w.stamm).Weg++
			}
		}
		for _, t := range zahl {
			form[i].Hzv = append(form[i].Hzv, *t)
		}
		sort.Slice(form[i].Hzv, func(a, b int) bool { return form[i].Hzv[a].V < form[i].Hzv[b].V })
	}
	return alle
}

func (r *sRechner) faelleZaehlen(q *sQuartalForm, da map[int32]bool, eingeschrieben map[int32]bool) {
	zahl := map[[2]string]*sFaelle{}
	for i := range da {
		f := &r.fall[i]
		v := &r.vertrag[f.vertrag]
		k := [2]string{f.bereich, ""}
		if f.bereich == "hzv" {
			k[1] = r.hzv[v.hzv].stamm
		}
		z := zahl[k]
		if z == nil {
			z = &sFaelle{B: k[0], V: k[1], pat: map[int32]bool{}}
			if k[0] == "ebm" {
				z.Hzv = new(int64)
				if r.mitSchein {
					z.Schein = map[string]int64{}
				}
			}
			zahl[k] = z
			q.Faelle = append(q.Faelle, z)
		}
		z.Faelle++
		if f.raus {
			z.Raus++
		}
		if v.patient >= 0 {
			z.pat[v.patient] = true
			if z.Hzv != nil && eingeschrieben[v.patient] {
				*z.Hzv++
			}
		}
		if z.Schein != nil {
			z.Schein[f.schein]++
		}
	}
	for _, z := range q.Faelle {
		z.Patienten = int64(len(z.pat))
	}
	sort.Slice(q.Faelle, func(a, b int) bool {
		return slices.Compare([]string{q.Faelle[a].B, q.Faelle[a].V}, []string{q.Faelle[b].B, q.Faelle[b].V}) < 0
	})
}

// ---- Zifferngruppen der Vorgaben ----

type sGruppenWer struct {
	q, g  int
	stamm string
}
type sGruppenTreffer struct {
	tag    int32 // erste passende Leistung
	n, hzv int64
}
type sGruppenZaehler struct {
	r       *sRechner
	passt   map[int32][]int // Ziffer → Gruppen
	treffer map[sGruppenWer]map[int32]*sGruppenTreffer
	staemme []map[string]bool
}

func newGruppen(r *sRechner, nq int) *sGruppenZaehler {
	g := &sGruppenZaehler{r: r, passt: map[int32][]int{}, treffer: map[sGruppenWer]map[int32]*sGruppenTreffer{}, staemme: make([]map[string]bool, nq)}
	for i := range g.staemme {
		g.staemme[i] = map[string]bool{}
	}
	return g
}

func (g *sGruppenZaehler) zaehlen(l *sLeistung, t *sTermin, bereich, stamm string, v *sVertrag, eingeschrieben bool) {
	if bereich != "ebm" && (bereich != "hzv" || v.vertretung) {
		return
	}
	if stamm != "" {
		g.staemme[t.q][stamm] = true
	}
	gruppen, da := g.passt[l.ziffer]
	if !da {
		for i, x := range g.r.v.Gruppen {
			if slices.ContainsFunc(x.Ziffern, func(m string) bool { return zifferPasst(x.B, g.r.ziffer[l.ziffer], m) }) {
				gruppen = append(gruppen, i)
			}
		}
		g.passt[l.ziffer] = gruppen
	}
	for _, i := range gruppen {
		if g.r.v.Gruppen[i].B != bereich {
			continue
		}
		k := sGruppenWer{t.q, i, stamm}
		if g.treffer[k] == nil {
			g.treffer[k] = map[int32]*sGruppenTreffer{}
		}
		x := g.treffer[k][v.patient]
		if x == nil {
			x = &sGruppenTreffer{tag: t.tag}
			g.treffer[k][v.patient] = x
		}
		x.tag = min(x.tag, t.tag)
		if eingeschrieben {
			x.hzv += l.n
		}
	}
}

func (g *sGruppenZaehler) ergebnis(q int) []sGruppenZahl {
	aus := []sGruppenZahl{}
	var staemme []string
	for s := range g.staemme[q] {
		staemme = append(staemme, s)
	}
	sort.Strings(staemme)
	for _, stamm := range append([]string{""}, staemme...) {
		for i, x := range g.r.v.Gruppen {
			if (stamm == "") != (x.B == "ebm") || x.Alter != nil && g.r.z.Tabellen["patient"] == nil {
				continue // ohne Geburtsdatum ist die Zahl nicht bekannt
			}
			z := sGruppenZahl{ID: x.ID, V: stamm}
			if x.B == "ebm" {
				z.NHzv = new(int64)
			}
			for p, t := range g.treffer[sGruppenWer{q, i, stamm}] {
				if x.Alter != nil {
					geb := g.r.geburt[p]
					if alter := (t.tag - geb) / 10000; geb == 0 || int(alter) < x.Alter[0] || int(alter) > x.Alter[1] {
						continue
					}
				}
				z.Patienten++
				if z.NHzv != nil {
					*z.NHzv += t.hzv
				}
			}
			aus = append(aus, z)
		}
	}
	return aus
}
