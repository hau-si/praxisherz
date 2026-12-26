package main

// Lieferung „verzeichnis“: Stammdaten, Erreichbarkeit und HZV-Teilnahme für das Patientenverzeichnis der Basis. Was fehlt oder nicht sicher zu deuten ist, geht nicht mit;
// Versichertennummer, Kasse und Bemerkungen liest niemand.

import (
	"cmp"
	"context"
	"encoding/json"
	"errors"
	"fmt"
	"maps"
	"regexp"
	"slices"
	"strings"
	"time"
)

type vTelefon struct {
	Nummer string `json:"nummer"`
	Art    string `json:"art,omitempty"`
}
type vAnschrift struct {
	Strasse    string `json:"strasse,omitempty"`
	Hausnummer string `json:"hausnummer,omitempty"`
	Zusatz     string `json:"zusatz,omitempty"`
	Plz        string `json:"plz,omitempty"`
	Ort        string `json:"ort,omitempty"`
	Land       string `json:"land,omitempty"`
}
type vHzv struct {
	V       string `json:"v"`
	Stand   string `json:"stand"`
	Quartal string `json:"quartal"`
	Beginn  string `json:"beginn,omitempty"`
	Ende    string `json:"ende,omitempty"`
}
type vPatient struct {
	Nr           string      `json:"nr"`
	Titel        string      `json:"titel,omitempty"`
	Vorname      string      `json:"vorname,omitempty"`
	Vorsatz      string      `json:"vorsatz,omitempty"`
	Nachname     string      `json:"nachname"`
	Nachsatz     string      `json:"nachsatz,omitempty"`
	Geburt       string      `json:"geburt,omitempty"`
	Geschlecht   string      `json:"geschlecht,omitempty"`
	Telefon      []vTelefon  `json:"telefon,omitempty"`
	Email        []string    `json:"email,omitempty"`
	Anschrift    *vAnschrift `json:"anschrift,omitempty"`
	Versicherung string      `json:"versicherung,omitempty"`
	Hzv          *[]vHzv     `json:"hzv,omitempty"` // leer = kein HZV-Vertrag, fehlt = nicht bekannt
	Chronisch    bool        `json:"chronisch,omitempty"`
	Gestorben    string      `json:"gestorben,omitempty"`
	Pflegegrad   int64       `json:"pflegegrad,omitempty"`
	Pin          bool        `json:"pin,omitempty"` // trägt einen der gewählten Pins
}

var (
	vNummerRe = regexp.MustCompile(`^[+0-9(][0-9 ()/.+-]{2,31}$`)
	vMailRe   = regexp.MustCompile(`^[^\s@<>",;]+@[^\s@<>",;]+[.][A-Za-z]{2,24}$`)
	vPlzRe    = regexp.MustCompile(`^[A-Z0-9][A-Z0-9 -]{0,15}$`)
	vLandRe   = regexp.MustCompile(`^[A-Z]{1,3}$`)
)

func verzeichnisRechnen(ctx context.Context, werkzeug, datei string, z *sZuordnung, stand time.Time, wahl *[]string, auswahl *sAuswahl) (*sLieferung, error) {
	r := neuerRechner(ctx, werkzeug, datei, z, stand)
	r.kassen = true
	was := "verzeichnis"
	if auswahl != nil {
		was = "auswahl"
	}
	err := r.pruefen(was)
	zaehlen := auswahl == nil || auswahl.An // sonst nur die Liste der Kürzel: Sie hält das Verzeichnis nie auf
	if err == sAufbau && !zaehlen {
		auswahl, err = nil, r.pruefen("verzeichnis")
	}
	if err != nil {
		return nil, err
	}
	if err := r.stammdaten(); err != nil {
		return nil, err
	}
	teilnahme, err := r.teilnahmenLesen()
	if err != nil {
		return nil, err
	}
	fehl, stellen, quartale, faelle := r.fehl, maps.Clone(r.stellen), r.quartalFehl, r.fallZahl
	gewaehlt, err := r.auswahlLesen(auswahl, teilnahme)
	if errors.Is(err, sWerte) && !zaehlen {
		gewaehlt, err, r.fehl, r.stellen, r.quartalFehl, r.fallZahl = nil, nil, fehl, stellen, quartale, faelle
	}
	if err != nil {
		return nil, err
	}
	telefon, err := sZugeordnet(r, "telefon", "id nummer art", "patient_telefon", "patient telefon folge", func(z *sZeile) (vTelefon, bool) {
		t := vTelefon{Nummer: saubererText(z.text(1), 32), Art: r.z.Werte["telefon.art"][strings.TrimSpace(z.text(2))]}
		return t, vNummerRe.MatchString(t.Nummer)
	})
	if err != nil {
		return nil, err
	}
	email, err := sZugeordnet(r, "email", "id adresse", "patient_email", "patient email folge", func(z *sZeile) (string, bool) {
		a := strings.TrimSpace(z.text(1))
		return a, len(a) <= 128 && vMailRe.MatchString(a) && saubererText(a, 128) == a
	})
	if err != nil {
		return nil, err
	}

	pins, err := r.pinsLesen(wahl)
	if err != nil {
		return nil, err
	}

	fertig := map[int32]json.RawMessage{}
	nummern := neueNummern()
	datum := func(t int32) string {
		if t < 1800_00_00 || t > r.heute {
			return ""
		}
		return tagText(t)
	}
	if err := r.lesen("patient", "id nummer titel vorname vorsatz nachname nachsatz geburt geschlecht strasse hausnummer adresszusatz plz ort land chronisch gestorben pflegegrad", func(z *sZeile) {
		k, _ := kennungAus(z.b(0))
		nr := r.patientNr(k)
		if !nummern.dazu(nr, z, 1) {
			return
		}
		text := func(i int) string { return saubererText(z.text(i), 64) }
		p := vPatient{Nr: string(z.b(1)), Titel: text(2), Vorname: text(3), Vorsatz: text(4), Nachname: text(5), Nachsatz: text(6), Geburt: datum(r.tag(z.b(7))),
			Geschlecht: r.z.Werte["patient.geschlecht"][z.text(8)], Telefon: telefon[nr], Email: email[nr], Versicherung: r.versicherung(teilnahme.vertrage[nr]), Chronisch: z.wahr(15), Pin: pins.gewaehlt(nr)}
		if p.Nachname == "" {
			r.falsch("Patient ohne Nachnamen")
			return
		}
		if len(p.Telefon) > 10 {
			p.Telefon = p.Telefon[:10]
		}
		if len(p.Email) > 5 {
			p.Email = p.Email[:5]
		}
		a := vAnschrift{Strasse: text(9), Hausnummer: text(10), Zusatz: text(11), Plz: text(12), Ort: text(13), Land: text(14)}
		if !vPlzRe.MatchString(a.Plz) {
			a.Plz = ""
		}
		if !vLandRe.MatchString(a.Land) {
			a.Land = ""
		}
		if a != (vAnschrift{}) {
			p.Anschrift = &a
		}
		if p.Gestorben = datum(r.tag(z.b(16))); p.Gestorben < p.Geburt {
			p.Gestorben = ""
		}
		if n, da, ok := z.ganz(17); da && ok && n >= 1 && n <= 5 {
			p.Pflegegrad = n
		}
		if liste, ok := teilnahme.fuer(nr); ok {
			h := vHzvListe(liste)
			p.Hzv = &h
		}
		fertig[nr], _ = json.Marshal(&p)
	}); err != nil {
		return nil, err
	}
	if fehl := r.fehl + nummern.fehl; len(fertig) == 0 || r.zuViele(fehl, nummern.zahl) {
		return nil, r.nichtPassend(nummern.zahl, nummern.fehlText(), fmt.Sprintf("%d Patienten fertig", len(fertig)))
	}
	vertraege := []string{}
	for _, h := range r.hzv {
		if h.stamm != "" {
			vertraege = append(vertraege, h.stamm)
		}
	}
	slices.Sort(vertraege)
	vertraege = slices.Compact(vertraege)
	if len(vertraege) > 30 {
		return nil, sWerte
	}
	l := &sLieferung{art: "verzeichnis", jeTeil: 2000, kopf: map[string]any{"format": 1, "art": "praxisherz-verzeichnis", "stand": standText(stand), "zuordnung": z.Pruef, "vertraege": vertraege}}
	if pins != nil {
		l.kopf["pinwahl"] = pins.wahl
		l.erster = map[string]any{"pins": pins.liste(nummern)}
	}
	if gewaehlt == nil && !zaehlen {
		l.zusatz("kuerzel", []sKuerzelZahl{}) // ließ sich nicht zählen
	}
	gewaehlt.anwenden(l, nummern, fertig)
	l.patienten = nachNummer(nummern, fertig)
	return l, nil
}

// nachNummer: die fertigen Patienten in fester Reihenfolge, damit gleicher Inhalt den gleichen Prüfwert hat.
func nachNummer(n *sNummern, fertig map[int32]json.RawMessage) []json.RawMessage {
	wer := make([]int32, 0, len(fertig))
	for p := range fertig {
		if n.nr[p] > 0 {
			wer = append(wer, p)
		}
	}
	slices.SortFunc(wer, func(a, b int32) int { return cmp.Compare(n.nr[a], n.nr[b]) })
	aus := make([]json.RawMessage, len(wer))
	for i, p := range wer {
		aus[i] = fertig[p]
	}
	return aus
}

func vHzvListe(liste []sHzvStand) []vHzv {
	if len(liste) > 8 { // Beendetes zuerst weg, dann das Ältere
		liste = slices.Clone(liste)
		slices.SortStableFunc(liste, func(a, b sHzvStand) int {
			if x, y := a.stand == "nicht", b.stand == "nicht"; x != y {
				if x {
					return 1
				}
				return -1
			}
			return cmp.Compare(b.quartal, a.quartal)
		})
		liste = liste[:8]
		slices.SortFunc(liste, func(a, b sHzvStand) int { return strings.Compare(a.v, b.v) })
	}
	aus := []vHzv{}
	for _, h := range liste {
		x := vHzv{V: h.v, Stand: h.stand, Quartal: quartalText(h.quartal)}
		if h.ende == 0 || h.ende >= h.beginn {
			if h.beginn >= 1800_00_00 && h.beginn < 2100_00_00 {
				x.Beginn = tagText(h.beginn)
			}
			if h.ende >= 1800_00_00 && h.ende < 2100_00_00 { // unbegrenzt steht manchmal als fernes Datum da
				x.Ende = tagText(h.ende)
			}
		}
		aus = append(aus, x)
	}
	return aus
}

// art eines Verhältnisses: gesetzlich, privat oder leer (BG, sonstige, unbekannt)
func (r *sRechner) verhaeltnis(v *sVertrag) string {
	switch {
	case v.hzv >= 0 || v.klasse == "gesetzlich":
		return "gesetzlich"
	case v.klasse == "privat" || v.klasse == "" && v.art >= 0:
		return "privat"
	}
	return ""
}

func (r *sRechner) gueltig(v *sVertrag) bool {
	return v.beginn <= r.heute && (v.ende == 0 || v.ende >= r.heute)
}

// versicherung aus den heute gültigen Verhältnissen. Ein laufender HZV-Vertrag heißt gesetzlich; stehen gesetzlich und privat nebeneinander (Selbstzahler oder
// nicht beendeter Wechsel), ist es nicht zu entscheiden und fehlt.
func (r *sRechner) versicherung(vertraege []int32) (aus string) {
	for _, i := range vertraege {
		v := &r.vertrag[i]
		if !r.gueltig(v) {
			continue
		}
		if v.hzv >= 0 {
			return "gesetzlich"
		}
		if x := r.verhaeltnis(v); x != "" && aus != x {
			if aus != "" {
				aus = "beides"
			} else {
				aus = x
			}
		}
	}
	if aus == "beides" {
		return ""
	}
	return aus
}

// sZugeordnet liest freiwillige Angaben, die über eine zweite Tabelle am Patienten hängen, in der Reihenfolge der Akte und ohne doppelte.
func sZugeordnet[T comparable](r *sRechner, was, spalten, zu, zuSpalten string, fn func(*sZeile) (T, bool)) (map[int32][]T, error) {
	if r.z.Tabellen[was] == nil || r.z.Tabellen[zu] == nil {
		return nil, nil
	}
	wert := map[sKennung]T{}
	if err := r.lesen(was, spalten, func(z *sZeile) {
		if t, ok := fn(z); ok {
			k, _ := kennungAus(z.b(0))
			wert[k] = t
		}
	}); err != nil {
		return nil, err
	}
	type platz struct {
		folge int64
		wert  T
	}
	je := map[int32][]platz{}
	if err := r.lesen(zu, zuSpalten, func(z *sZeile) {
		p, da := kennungAus(z.b(0))
		k, _ := kennungAus(z.b(1))
		if t, bekannt := wert[k]; da && bekannt {
			folge, _, _ := z.ganz(2)
			je[r.patientNr(p)] = append(je[r.patientNr(p)], platz{folge, t})
		}
	}); err != nil {
		return nil, err
	}
	aus := map[int32][]T{}
	for p, l := range je {
		slices.SortStableFunc(l, func(a, b platz) int { return cmp.Compare(a.folge, b.folge) })
		for _, x := range l {
			if !slices.Contains(aus[p], x.wert) {
				aus[p] = append(aus[p], x.wert)
			}
		}
	}
	return aus, nil
}
