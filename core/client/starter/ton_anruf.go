package main

// Gespräch an diesem Rechner im Fenster „Anruf“ (Windows; die Skripte zeichnen dasselbe, Klasse Anruf in symbol-linux.py): Knöpfe kommen vom Telefon im
// Agent (ton.go), die Patienten zur Nummer weiter aus anruf.json. Hier nur Inhalt und Lage der Teile, gezeichnet in anruf_windows.go.

import (
	"fmt"
	"strings"
	"time"
)

const (
	anrufWeiteTon = anrufWeite
	tonZielSeite  = 6 // so viele Telefone zum Verbinden stehen gleichzeitig da
)

// AnrufInhalt: was das Fenster „Anruf“ zeigt.
type AnrufInhalt struct {
	AnrufAnzeige
	IstTon     bool          // Gespräch an diesem Rechner
	Ton        *TonGespraech // nil mit IstTon = gerade beendet (Ende)
	Lage       string
	Ende       string // „Besetzt“
	BeimServer string // Kennung des Anrufs beim Server (für die Herzen)
}

// AnrufMischer merkt, welcher Anruf nach dem Gespräch nicht wieder erscheint.
type AnrufMischer struct {
	letzter *AnrufInhalt
	Weg     string // beendet oder mit „Schließen“ ausgeblendet
}

// Mischen: Meldung aus Praxisherz (nil = keine) und Stand des Telefons im Agent; nil = nichts anzuzeigen.
func (m *AnrufMischer) Mischen(d *AnrufAnzeige, s TonStand) *AnrufInhalt {
	i := m.mischen(d, s)
	if i == nil {
		if d == nil {
			m.Weg = ""
		}
		m.letzter = nil
		return nil
	}
	if i.Kennung == m.Weg {
		m.letzter = nil
		return nil
	}
	m.letzter = i
	return i
}

func (m *AnrufMischer) mischen(d *AnrufAnzeige, s TonStand) *AnrufInhalt {
	if g := s.Gespraech; g != nil {
		i := &AnrufInhalt{IstTon: true, Ton: g, Lage: s.Lage}
		i.Kennung, i.Titel = "ton-"+g.ID, g.Name
		if i.Titel == "" {
			i.Titel = g.Nummer
		}
		if i.Titel == "" {
			i.Titel = "Unbekannte Nummer"
		}
		if d != nil {
			i.Zeile = d.WartetZeile()
			if !d.WartetNur() {
				i.BeimServer = d.Kennung
			}
			if g.Richtung != "aus" && !d.WartetNur() {
				i.Patienten, i.T2med, i.Praxisherz, i.Server = d.Patienten, d.T2med, d.Praxisherz, d.Server
			}
		}
		return i
	}
	if m.letzter != nil && m.letzter.IstTon { // Gespräch zu Ende: „Besetzt“ und Ähnliches bleibt kurz stehen
		if d != nil && !d.WartetNur() {
			m.Weg = d.Kennung
		}
		if s.Text != "" {
			return &AnrufInhalt{AnrufAnzeige: AnrufAnzeige{Kennung: m.letzter.Kennung, Titel: m.letzter.Titel}, IstTon: true, Ende: s.Text}
		}
	}
	if d == nil {
		return nil
	}
	return &AnrufInhalt{AnrufAnzeige: *d, BeimServer: d.Kennung}
}

// Bild: ändert sich dieser Text, wird das Fenster neu gezeichnet (die Dauer läuft ohne Neuzeichnen weiter).
func (i *AnrufInhalt) Bild() string {
	b := fmt.Sprint(i.Kennung, i.Lage, i.Ende, i.Zeile, len(i.Patienten))
	if i.Telefon != nil {
		b += fmt.Sprint(i.Telefon.Lage, i.Telefon.Annehmen)
	}
	if g := i.Ton; g != nil {
		b += fmt.Sprint(g.Name, g.Stumm, g.Gehalten, g.Annehmend, g.Getrennt, g.Rueck, g.RueckName)
	}
	return b
}

// Satz: Zeile unter dem Namen.
func (i *AnrufInhalt) Satz(jetzt time.Time) string {
	g := i.Ton
	switch {
	case g == nil:
		return i.Ende
	case g.Getrennt:
		return "Headset getrennt – der Ton ist aus"
	case g.Rueck == "gespraech":
		return "Rückfrage mit " + g.RueckName
	case g.Rueck != "":
		return "Rückfrage: ruft " + g.RueckName
	case i.Lage == "gespraech":
		s := max(0, jetzt.Unix()-g.Seit)
		dauer := fmt.Sprintf("%d:%02d", s/60, s%60)
		if s >= 3600 {
			dauer = fmt.Sprintf("%d:%02d:%02d", s/3600, s/60%60, s%60)
		}
		if g.Gehalten {
			return "Gehalten · " + dauer
		}
		if g.Stumm {
			return "Stumm · " + dauer
		}
		return dauer
	case g.Annehmend:
		return "Wird verbunden …"
	case i.Lage == "klingelt":
		return "klingelt an diesem Rechner"
	}
	return "Wählt …"
}

// TonKlapp: was unter den Knöpfen aufgeklappt ist.
type TonKlapp struct {
	Teil    string    // '' | tasten | verbinden
	Ziele   []TonZiel // Telefone zum Verbinden
	Geholt  bool
	Ab      int
	Meldung string
}

// Klick auf „Verbinden“ oder „Tasten“: auf und wieder zu. true = Telefone holen.
func (k *TonKlapp) Klick(teil string) bool {
	if k.Teil == teil {
		teil = ""
	}
	*k = TonKlapp{Teil: teil}
	return teil == "verbinden"
}

// Weiter: nächste Seite der Telefone, nach der letzten wieder die erste.
func (k *TonKlapp) Weiter() {
	if k.Ab += tonZielSeite; k.Ab >= len(k.Ziele) {
		k.Ab = 0
	}
}

// AnrufInhaltTeile: alle Teile des Fensters, Breite und Höhe.
func AnrufInhaltTeile(i AnrufInhalt, alle bool, k TonKlapp, jetzt time.Time) ([]AnrufTeil, float64, float64) {
	if !i.IstTon {
		t, h := AnrufTeile(i.AnrufAnzeige, alle)
		return t, anrufWeite, h
	}
	const rand, breit = anrufRand, anrufWeiteTon - 2*anrufRand
	t := []AnrufTeil{{Art: "titel", X: rand, Y: rand, W: breit, H: 22, Text: i.Titel}, {Art: "satz", X: rand, Y: rand + 22, W: breit, H: 18, Text: i.Satz(jetzt)}}
	y, x := rand+48, rand
	if i.Zeile != "" {
		t = append(t, AnrufTeil{Art: "klein", X: rand, Y: rand + 42, W: breit, H: 18, Text: i.Zeile})
		y += 20
	}
	g := i.Ton
	if g == nil {
		return t, anrufWeiteTon, y + rand - 8
	}
	rund := func(symbol, titel, stil string, b TonBefehl) {
		b.Gespraech = g.ID
		r := anrufRundTeil(x, y, anrufRund, symbol, titel, stil, "ton", 0)
		r.Befehl = b
		t = append(t, r)
		x += anrufRund + 8
	}
	klapp := func(symbol, titel, teil string) {
		stil := ""
		if k.Teil == teil {
			stil = "an"
		}
		r := anrufRundTeil(x, y, anrufRund, symbol, titel, stil, "klappen", 0)
		r.Befehl = TonBefehl{Was: teil}
		t = append(t, r)
		x += anrufRund + 8
	}
	breiter := func(text string, b TonBefehl) { // seltene Schritte der Rückfrage: mit Worten, untereinander
		b.Gespraech = g.ID
		t = append(t, AnrufTeil{Art: "knopf", X: rand, Y: y, W: breit, H: 30, Text: text, Aktion: "ton", Befehl: b})
		y += 34
	}
	an := func(ja bool) string {
		if ja {
			return "an"
		}
		return ""
	}
	if g.Getrennt { // nie von selbst laut
		breiter("Über Lautsprecher weiter", TonBefehl{Was: "weiter"})
		y += 4
	}
	frei := i.Lage == "gespraech" && g.Rueck == ""
	switch {
	case i.Lage == "klingelt" && g.Annehmend:
		y -= anrufRund + 10
	case i.Lage == "klingelt":
		rund("hoerer", "Annehmen", "gruen", TonBefehl{Was: "annehmen"})
		rund("auflegen", "Ablehnen", "rot", TonBefehl{Was: "ablehnen"})
	case g.Rueck != "":
		if g.Rueck == "gespraech" {
			breiter("Jetzt verbinden", TonBefehl{Was: "verbinden", Wie: "fertig"})
		}
		breiter("Zurück zum Anrufer", TonBefehl{Was: "verbinden", Wie: "zurueck"})
		y -= anrufRund + 10 - 6
	case frei:
		rund("auflegen", "Auflegen", "rot", TonBefehl{Was: "auflegen"})
		rund("mikro", "Stumm", an(g.Stumm), TonBefehl{Was: "stumm", An: !g.Stumm})
		rund("pause", "Halten", an(g.Gehalten), TonBefehl{Was: "halten", An: !g.Gehalten})
		klapp("verbinden", "Verbinden", "verbinden")
		klapp("tasten", "Tasten", "tasten")
	default:
		rund("auflegen", "Auflegen", "rot", TonBefehl{Was: "auflegen"})
	}
	y += anrufRund + 10
	if frei && k.Teil == "tasten" {
		for n, z := range strings.Split("123456789*0#", "") {
			t = append(t, AnrufTeil{Art: "knopf", X: rand + float64(n%3)*82, Y: y + float64(n/3)*34, W: 76, H: 30, Text: z, Aktion: "ton",
				Befehl: TonBefehl{Was: "taste", Taste: z, Gespraech: g.ID}})
		}
		y += 4*34 + 6
	}
	if frei && k.Teil == "verbinden" {
		zeile := func(s string) {
			t = append(t, AnrufTeil{Art: "klein", X: rand, Y: y, W: breit, H: 18, Text: s})
			y += 26
		}
		switch {
		case !k.Geholt:
			zeile("Telefone werden geholt …")
		case len(k.Ziele) == 0:
			zeile("Kein weiteres Telefon eingerichtet.")
		}
		for n := k.Ab; n < len(k.Ziele) && n < k.Ab+tonZielSeite; n++ {
			z := k.Ziele[n]
			if !z.Frei {
				t = append(t, AnrufTeil{Art: "klein", X: rand, Y: y + 6, W: breit, H: 18, Text: "○ " + z.Name + " – besetzt oder aus"})
			} else {
				t = append(t, AnrufTeil{Art: "text", X: rand, Y: y + 6, W: breit - 2*anrufHerz - 12, H: 18, Text: "● " + z.Name})
				for m, w := range [][3]string{{"Verbinden", "direkt", "verbinden"}, {"Erst fragen", "ankuendigen", "hoerer"}} {
					r := anrufRundTeil(anrufWeiteTon-rand-float64(2-m)*anrufHerz-float64(1-m)*4, y+1, anrufHerz, w[2], w[0], "", "ton", 0)
					r.Befehl = TonBefehl{Was: "verbinden", Wie: w[1], Nummer: z.Nummer, Gespraech: g.ID}
					t = append(t, r)
				}
			}
			y += 32
		}
		if len(k.Ziele) > tonZielSeite {
			t = append(t, AnrufTeil{Art: "knopf", X: rand, Y: y, W: 170, H: 26, Text: fmt.Sprintf("Weitere Telefone (%d)", len(k.Ziele)), Aktion: "weiter"})
			y += 30
		}
		y += 6
	}
	if k.Meldung != "" {
		h := 18 * float64(1+len([]rune(k.Meldung))/34)
		t = append(t, AnrufTeil{Art: "meldung", X: rand, Y: y, W: breit, H: h, Text: k.Meldung})
		y += h + 8
	}
	// Patienten zur Nummer wie sonst (ohne „Schließen“: erst auflegen)
	rest, h := anrufPatienten(i.AnrufAnzeige, alle, y)
	if len(i.Patienten) == 0 {
		h = y + rand - 8
	}
	return append(t, rest...), anrufWeiteTon, h
}
