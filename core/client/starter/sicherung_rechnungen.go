package main

// Lieferung „rechnungen“: Zahlungsstand der Privatrechnungen der letzten 24 Monate. Nie Name, Patientennummer, Empfänger oder Leistungen.
// Format: modules/auswertung/lib/rechnungen.schema.json. Die Bedeutung der Zahlungsart ist nicht bekannt und geht deshalb nicht mit.

import (
	"cmp"
	"context"
	"encoding/json"
	"regexp"
	"slices"
	"strings"
	"time"
)

type rRechnung struct {
	Nr      string `json:"nr"`
	Zusatz  int64  `json:"zusatz,omitempty"`
	Cent    int64  `json:"cent"`
	Datum   string `json:"datum"`
	Stand   string `json:"stand"`
	Bezahlt string `json:"bezahlt_am,omitempty"` // Tag der letzten Zahlung
	Rest    int64  `json:"rest,omitempty"`       // was bei einer Teilzahlung noch fehlt, in Cent
	betrag  int64
	summe   int64
	zuletzt int32
	weg     bool // storniert
}

// Eine Rechnungsnummer enthält immer eine Ziffer; alles andere könnte ein Name sein.
var rNummerRe = regexp.MustCompile(`^[A-Za-z0-9][A-Za-z0-9 ._/#-]{0,31}$`)

// rechnungenRechnen: Zahlungen je Rechnung zusammengezählt; bezahlt = höchstens ein Cent fehlt.
func rechnungenRechnen(ctx context.Context, werkzeug, datei string, z *sZuordnung, stand time.Time) (*sLieferung, error) {
	r := neuerRechner(ctx, werkzeug, datei, z, stand)
	if err := r.pruefen("rechnungen"); err != nil {
		return nil, err
	}
	ab := (r.heute-2_00_00)/100*100 + 1 // ab Monatsanfang, damit nicht jeder Tag als Änderung gilt
	je, liste := map[sKennung]int32{}, []rRechnung{}
	zahl := int64(0)
	if err := r.lesen("privatrechnung", "id nummer zusatz betrag datum ungueltig", func(z *sZeile) {
		tag, ok := sTag(z.b(4))
		if z.b(1) == nil || ok && tag < ab {
			return // ohne Nummer noch nicht gestellt
		}
		zahl++
		x := rRechnung{Nr: strings.TrimSpace(z.text(1)), Datum: tagText(tag), weg: z.wahr(5)}
		betrag, da := sDezimal(z.b(3))
		n, _, lesbar := z.ganz(2)
		if !ok || tag > r.heute || !da || z.b(3) == nil || betrag < 0 || betrag > sBetragMax || !lesbar || n < 0 || n > 999_999 || !rNummerRe.MatchString(x.Nr) || !strings.ContainsAny(x.Nr, "0123456789") {
			r.falsch("privatrechnung.nummer " + wertForm(z.b(1)) + ", betrag " + wertForm(z.b(3)) + ", datum " + wertForm(z.b(4)))
			return
		}
		x.betrag, x.Cent, x.Zusatz = betrag, (betrag+cent/2)/cent, n
		if k, da := kennungAus(z.b(0)); da {
			je[k] = int32(len(liste))
			liste = append(liste, x)
		}
	}); err != nil {
		return nil, err
	}
	if err := r.lesen("zahlung", "rechnung betrag zeit", func(z *sZeile) {
		k, _ := kennungAus(z.b(0))
		i, da := je[k]
		if !da {
			return
		}
		x := &liste[i]
		betrag, ok := sDezimal(z.b(1))
		if !ok || z.b(1) == nil {
			r.falschWert(z.b(1))
			x.weg, x.Nr = false, "" // unlesbar: über diese Rechnung ist nichts sicher
			return
		}
		x.summe += betrag
		if t := hTag(z.b(2)); t > x.zuletzt && t <= r.heute {
			x.zuletzt = t
		}
	}); err != nil {
		return nil, err
	}
	if zahl == 0 || r.fehl > sFehlMin && r.fehl*200 > zahl {
		return nil, r.nichtPassend(zahl)
	}
	liste = slices.DeleteFunc(liste, func(x rRechnung) bool { return x.Nr == "" })
	slices.SortFunc(liste, func(a, b rRechnung) int {
		return cmp.Or(strings.Compare(a.Datum, b.Datum), strings.Compare(a.Nr, b.Nr), cmp.Compare(a.Zusatz, b.Zusatz), cmp.Compare(a.Cent, b.Cent), cmp.Compare(a.zuletzt, b.zuletzt), cmp.Compare(a.summe, b.summe))
	})
	l := &sLieferung{art: "rechnungen", feld: "rechnungen", jeTeil: 5000, kopf: map[string]any{"format": 1, "art": "praxisherz-auswertung-rechnungen", "stand": standText(stand), "zuordnung": z.Pruef, "ab": tagText(ab)}}
	for i := range liste {
		x := &liste[i]
		switch {
		case x.weg:
			x.Stand = "storniert"
		case x.summe >= x.betrag-cent && (x.summe > 0 || x.betrag == 0): // auch ein Betrag von einem Cent muss bezahlt sein
			x.Stand = "bezahlt"
		case x.summe > 0:
			x.Stand, x.Rest = "teilweise", max((x.betrag-x.summe+cent/2)/cent, 1)
		default:
			x.Stand = "offen"
		}
		if x.zuletzt >= 2000_00_00 && x.summe > 0 {
			x.Bezahlt = tagText(x.zuletzt)
		}
		b, _ := json.Marshal(x)
		l.patienten = append(l.patienten, b)
	}
	return l, nil
}
