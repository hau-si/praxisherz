package main

// Gespräch an diesem Rechner im Fenster „Anruf“ (Windows; die Skripte zeichnen dasselbe, Klasse Anruf in symbol-linux.py): Knöpfe kommen vom Telefon im
// Agent (ton.go), die Patienten zur Nummer weiter aus anruf.json. Hier nur Inhalt und Lage der Teile, gezeichnet in anruf_windows.go.

import (
	"fmt"
	"strings"
	"time"
)

const (
	anrufWeiteTon = 456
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
			i.BeimServer = d.Kennung
			if g.Richtung != "aus" {
				i.Patienten, i.T2med, i.Praxisherz, i.Server = d.Patienten, d.T2med, d.Praxisherz, d.Server
			}
		}
		return i
	}
	if m.letzter != nil && m.letzter.IstTon { // Gespräch zu Ende: „Besetzt“ und Ähnliches bleibt kurz stehen
		if d != nil {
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
	b := fmt.Sprint(i.Kennung, i.Lage, i.Ende, len(i.Patienten))
	if i.Telefon != nil {
		b += fmt.Sprint(i.Telefon.Lage, i.Telefon.Annehmen)
	}
	if g := i.Ton; g != nil {
		b += fmt.Sprint(g.Name, g.Stumm, g.Gehalten, g.Annehmend, g.Rueck, g.RueckName)
	}
	return b
}

// Satz: Zeile unter dem Namen.
func (i *AnrufInhalt) Satz(jetzt time.Time) string {
	g := i.Ton
	switch {
	case g == nil:
		return i.Ende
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
	const rand, breit = 14.0, anrufWeiteTon - 28.0
	t := []AnrufTeil{{Art: "titel", X: rand, Y: rand, W: breit, H: 24, Text: i.Titel}, {Art: "satz", X: rand, Y: rand + 26, W: breit, H: 20, Text: i.Satz(jetzt)}}
	y, x := rand+54, rand
	g := i.Ton
	if g == nil {
		return t, anrufWeiteTon, y + rand - 8
	}
	knopf := func(w float64, text string, b TonBefehl) {
		b.Gespraech = g.ID
		t = append(t, AnrufTeil{Art: "knopf", X: x, Y: y, W: w, H: 34, Text: text, Aktion: "ton", Befehl: b})
		x += w + 6
	}
	klapp := func(w float64, text, teil string) {
		t = append(t, AnrufTeil{Art: "knopf", X: x, Y: y, W: w, H: 34, Text: text, Aktion: "klappen", Befehl: TonBefehl{Was: teil}})
		x += w + 6
	}
	haken := func(an bool, s string) string {
		if an {
			return "✓ " + s
		}
		return s
	}
	frei := i.Lage == "gespraech" && g.Rueck == ""
	switch {
	case i.Lage == "klingelt" && g.Annehmend:
		y -= 42
	case i.Lage == "klingelt":
		knopf(170, "Annehmen", TonBefehl{Was: "annehmen"})
		knopf(170, "Ablehnen", TonBefehl{Was: "ablehnen"})
	case g.Rueck != "":
		if g.Rueck == "gespraech" {
			knopf(170, "Jetzt verbinden", TonBefehl{Was: "verbinden", Wie: "fertig"})
		}
		knopf(170, "Zurück zum Anrufer", TonBefehl{Was: "verbinden", Wie: "zurueck"})
	case frei:
		knopf(84, "Auflegen", TonBefehl{Was: "auflegen"})
		knopf(82, haken(g.Stumm, "Stumm"), TonBefehl{Was: "stumm", An: !g.Stumm})
		knopf(82, haken(g.Gehalten, "Halten"), TonBefehl{Was: "halten", An: !g.Gehalten})
		klapp(84, "Verbinden", "verbinden")
		klapp(70, "Tasten", "tasten")
	default:
		knopf(110, "Auflegen", TonBefehl{Was: "auflegen"})
	}
	y += 34 + 12
	if frei && k.Teil == "tasten" {
		for n, z := range strings.Split("123456789*0#", "") {
			t = append(t, AnrufTeil{Art: "knopf", X: rand + float64(n%3)*68, Y: y + float64(n/3)*38, W: 64, H: 34, Text: z, Aktion: "ton",
				Befehl: TonBefehl{Was: "taste", Taste: z, Gespraech: g.ID}})
		}
		y += 4*38 + 8
	}
	if frei && k.Teil == "verbinden" {
		zeile := func(s string) {
			t = append(t, AnrufTeil{Art: "text", X: rand, Y: y, W: breit, H: 20, Text: s})
			y += 28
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
				t = append(t, AnrufTeil{Art: "text", X: rand, Y: y + 6, W: breit, H: 20, Text: "○ " + z.Name + " – besetzt oder aus"})
			} else {
				t = append(t, AnrufTeil{Art: "text", X: rand, Y: y + 6, W: breit - 206, H: 20, Text: "● " + z.Name})
				for m, w := range [][2]string{{"Verbinden", "direkt"}, {"Erst fragen", "ankuendigen"}} {
					t = append(t, AnrufTeil{Art: "knopf", X: rand + breit - 198 + float64(m)*102, Y: y, W: 96, H: 30, Text: w[0], Aktion: "ton",
						Befehl: TonBefehl{Was: "verbinden", Wie: w[1], Nummer: z.Nummer, Gespraech: g.ID}})
				}
			}
			y += 34
		}
		if len(k.Ziele) > tonZielSeite {
			t = append(t, AnrufTeil{Art: "knopf", X: rand, Y: y, W: 170, H: 30, Text: fmt.Sprintf("Weitere Telefone (%d)", len(k.Ziele)), Aktion: "weiter"})
			y += 34
		}
		y += 8
	}
	if k.Meldung != "" {
		h := 20 * float64(1+len([]rune(k.Meldung))/56)
		t = append(t, AnrufTeil{Art: "meldung", X: rand, Y: y, W: breit, H: h, Text: k.Meldung})
		y += h + 10
	}
	// Patienten zur Nummer wie sonst, ohne Titel und ohne „Schließen“ (erst auflegen)
	rest, h := AnrufTeile(i.AnrufAnzeige, alle)
	ab := y - (rand + 32)
	for _, r := range rest[1:] {
		if r.Aktion == "zu" {
			continue
		}
		r.Y += ab
		t = append(t, r)
	}
	if len(i.Patienten) <= AnrufDirekt || alle { // die Zeile von „Schließen“ entfällt
		h -= 30
	}
	return t, anrufWeiteTon, h + ab - 6
}
