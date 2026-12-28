package main

import (
	"strings"
	"testing"
	"time"
)

func anrufTexte(t []AnrufTeil) string {
	s := ""
	for _, k := range t {
		s += "|" + k.Text
	}
	return s
}

// Gespräch an diesem Rechner im Fenster „Anruf“: klingeln, sprechen, verbinden, Ende.
func TestTonAnruf(t *testing.T) {
	jetzt := time.Unix(1700000075, 0)
	d := &AnrufAnzeige{Kennung: strings.Repeat("a", 16), Titel: "Anruf 030 1", Patienten: []string{"Beispiel, Jonas · geb. 12.03.1978"}, T2med: []bool{true}, Praxisherz: true}
	g := &TonGespraech{ID: strings.Repeat("b", 16), Richtung: "ein", Nummer: "0301234568"}
	m := &AnrufMischer{}
	i := m.Mischen(d, TonStand{Lage: "klingelt", Gespraech: g})
	teile, w, h := AnrufInhaltTeile(*i, false, TonKlapp{}, jetzt)
	if s := anrufTexte(teile); s != "|0301234568|klingelt an diesem Rechner|Annehmen|Ablehnen||Beispiel, Jonas|geb. 12.03.1978|"+knopfT2med+"|"+knopfPraxisherz || w != anrufWeite || i.BeimServer != d.Kennung {
		t.Fatal(s)
	}
	innen := func(teile []AnrufTeil, w, h float64) {
		t.Helper()
		for n, k := range teile {
			for _, b := range teile[n+1:] {
				if k.X < b.X+b.W && b.X < k.X+k.W && k.Y < b.Y+b.H && b.Y < k.Y+k.H {
					t.Fatalf("überlappen: %+v %+v", k, b)
				}
			}
			if k.X < 0 || (k.Art != "linie" && k.X+k.W > w-anrufRand) || k.Y+k.H > h || (k.Aktion == "ton" && k.Befehl.Gespraech != g.ID) {
				t.Fatal("außerhalb oder ohne Kennung:", k, w, h)
			}
		}
	}
	innen(teile, w, h)
	bild := i.Bild()
	g.Seit, g.Stumm = 1700000000, true
	i = m.Mischen(d, TonStand{Lage: "gespraech", Gespraech: g})
	if i.Bild() == bild || i.Satz(jetzt) != "Stumm · 1:15" || i.Satz(jetzt.Add(time.Hour)) != "Stumm · 1:01:15" {
		t.Fatal(i.Satz(jetzt))
	}
	k := TonKlapp{}
	if !k.Klick("verbinden") {
		t.Fatal("Telefone nicht geholt")
	}
	for n := 0; n < 8; n++ {
		k.Ziele = append(k.Ziele, TonZiel{Nummer: "21" + string(rune('0'+n)), Name: "Labor", Frei: n != 1})
	}
	k.Geholt, k.Meldung = true, "Dort ist gerade besetzt oder niemand erreichbar. Der Anrufer bleibt hier."
	teile, w, h = AnrufInhaltTeile(*i, false, k, jetzt)
	innen(teile, w, h)
	if s := anrufTexte(teile); strings.Count(s, "Erst fragen") != 5 || !strings.Contains(s, "○ Labor – besetzt oder aus") || !strings.Contains(s, "|Stumm|Halten|Verbinden|Tasten") || !strings.Contains(s, "Weitere Telefone (8)") {
		t.Fatal(s)
	}
	for _, r := range teile { // eingeschaltet: Stumm und das aufgeklappte „Verbinden“, sonst nichts
		if r.Art == "rund" && r.An != (r.Text == "Stumm" || (r.Text == "Verbinden" && r.Aktion == "klappen")) {
			t.Fatal("eingeschaltet:", r.Text, r.An)
		}
	}
	k.Weiter()
	if k.Ab != 6 {
		t.Fatal(k.Ab)
	}
	if k.Weiter(); k.Ab != 0 || k.Klick("verbinden") || k.Teil != "" || k.Klick("tasten") {
		t.Fatal(k)
	}
	teile, w, h = AnrufInhaltTeile(*i, false, k, jetzt)
	innen(teile, w, h)
	if !strings.Contains(anrufTexte(teile), "|7|8|9|*|0|#|") {
		t.Fatal(anrufTexte(teile))
	}
	g.Rueck, g.RueckName = "gespraech", "Labor"
	i = m.Mischen(d, TonStand{Lage: "gespraech", Gespraech: g})
	if teile, _, _ = AnrufInhaltTeile(*i, false, k, jetzt); !strings.Contains(anrufTexte(teile), "|Rückfrage mit Labor|Jetzt verbinden|Zurück zum Anrufer||Beispiel, Jonas|geb.") {
		t.Fatal(anrufTexte(teile))
	}
	// Ende: kurze Meldung, danach weg – auch wenn anruf.json noch einen Augenblick liegt
	if i = m.Mischen(d, TonStand{Lage: "bereit", Text: "Beendet"}); i == nil || i.Satz(jetzt) != "Beendet" || len(i.Patienten) != 0 {
		t.Fatal(i)
	}
	if i = m.Mischen(d, TonStand{Lage: "bereit"}); i != nil {
		t.Fatal(i)
	}
	if m.Mischen(nil, TonStand{}); m.Mischen(d, TonStand{}) == nil {
		t.Fatal("neuer Anruf am Tischtelefon fehlt")
	}
}

// Headset abgezogen: Frage statt Lautsprecher; die übrigen Knöpfe bleiben.
func TestHeadsetGetrennt(t *testing.T) {
	g := &TonGespraech{ID: strings.Repeat("b", 16), Nummer: "0301234568", Seit: 1700000000}
	m := &AnrufMischer{}
	vorher := m.Mischen(nil, TonStand{Lage: "gespraech", Gespraech: g}).Bild()
	g.Getrennt = true
	i := m.Mischen(nil, TonStand{Lage: "gespraech", Gespraech: g})
	teile, _, _ := AnrufInhaltTeile(*i, false, TonKlapp{}, time.Unix(1700000075, 0))
	if s := anrufTexte(teile); i.Bild() == vorher || !strings.HasPrefix(s, "|0301234568|Headset getrennt – der Ton ist aus|Über Lautsprecher weiter|Auflegen") {
		t.Fatal(s)
	}
	if b := teile[2].Befehl; b.Was != "weiter" || b.Gespraech != g.ID {
		t.Fatalf("%+v", b)
	}
}

// Anrufer in der Warteschlange: eigenes Fenster ohne Knöpfe; neben einem anderen Gespräch nur eine Zeile.
func TestAnrufWartet(t *testing.T) {
	k := strings.Repeat("a", 16)
	a := &Anruf{Kennung: k, Titel: "Anruf – Nummer unterdrückt", Zeile: "Wartet in der Warteschlange"}
	if !a.Gueltig() || (&Anruf{Kennung: k}).Gueltig() || (&Anruf{Kennung: k, Zeile: strings.Repeat("x", 121)}).Gueltig() {
		t.Fatal("Gueltig")
	}
	ordner := t.TempDir()
	if err := anrufMelden(ordner, a); err != nil {
		t.Fatal(err)
	}
	v, ok := AnrufLesen(ordner)
	d := &v
	if !ok || !d.WartetNur() || d.WartetZeile() != "Wartet: Nummer unterdrückt" {
		t.Fatalf("%+v", d)
	}
	teile, _ := AnrufTeile(*d, false)
	if s := anrufTexte(teile); s != "|Anruf – Nummer unterdrückt|Schließen|Wartet in der Warteschlange" {
		t.Fatal(s)
	}
	d.Patienten = []string{"Beispiel, Jonas · geb. 12.03.1978"}
	m := &AnrufMischer{}
	g := &TonGespraech{ID: strings.Repeat("b", 16), Richtung: "ein", Nummer: "0301234568", Seit: 1700000000}
	i := m.Mischen(d, TonStand{Lage: "gespraech", Gespraech: g})
	teile, _, _ = AnrufInhaltTeile(*i, false, TonKlapp{}, time.Unix(1700000075, 0))
	if s := anrufTexte(teile); !strings.Contains(s, "|Wartet: Beispiel, Jonas|") || strings.Contains(s, "geb.") || i.BeimServer != "" {
		t.Fatal(s) // die Herzen des Wartenden gehören nicht in das Gespräch mit jemand anderem
	}
	if i = m.Mischen(d, TonStand{}); i == nil || i.Kennung != k {
		t.Fatalf("nach dem Gespräch steht der Wartende da: %+v", i)
	}
}

func TestFensterGeraete(t *testing.T) {
	f := Fenster{Telefon: true, Stand: &TelStand{An: true, Telefon: &TelAnschluss{"201", "Empfang", "an"}}}
	zeigt := func() string {
		s := ""
		teile, _ := f.Teile()
		for _, k := range teile {
			if k.Aktion == "geraet" {
				s += "|" + k.ID + ":" + k.Titel
				if k.Farbe == fGruen {
					s += "*"
				}
				if k.X < 100 || k.X+k.W > fensterWeite {
					t.Fatal(k)
				}
			}
		}
		return s
	}
	if zeigt() != "" {
		t.Fatal(zeigt())
	}
	f.Ton = TonStand{Moeglich: true, Aktiv: "tisch", Tisch: "Empfang (201)"}
	if zeigt() != "|rechner:An diesem Rechner telefonieren|tisch:Tischtelefon Empfang (201)*" {
		t.Fatal(zeigt())
	}
	f.Ton = TonStand{Moeglich: true, Aktiv: "rechner"}
	if zeigt() != "|rechner:Dieser Rechner ist das Telefon*|tisch:Hier nicht mehr telefonieren" {
		t.Fatal(zeigt())
	}
	// Headset wählen: unter „Details“, je Zeile aufklappbar; ein gewähltes, das nicht steckt, bleibt sichtbar
	f.Ton.Geraete = &TonGeraete{Mik: []string{"Headset A"}, Hoer: []string{"Headset A", "Lautsprecher"}, Wahl: TonWahl{Hoer: "Headset B"}}
	if !strings.HasPrefix(zeigt(), "|rechner:Headset wählen*") {
		t.Fatal(zeigt())
	}
	auswahl := func() (s string) {
		teile, _ := f.Teile()
		for _, k := range teile {
			if k.Aktion == "tongeraet" || (k.Aktion == "tonwahl" && k.Titel != "") {
				s += "|" + k.ID + ":" + k.Text + ":" + k.Pruef
			}
		}
		return s
	}
	if auswahl() != "" {
		t.Fatal(auswahl())
	}
	f.Details, f.Geraet = true, "hoer"
	if s := auswahl(); s != "|mik:wie im System ▾:|hoer:Headset B ▴:|hoer:    wie im System:|hoer:    Headset A:Headset A|hoer:    Lautsprecher:Lautsprecher|hoer:✓ Headset B:Headset B|kling:wie im System ▾:" {
		t.Fatal(s)
	}
	f.Leeren()
	f.Ton = TonStand{Moeglich: true}
	if zeigt() != "|rechner:An diesem Rechner telefonieren" {
		t.Fatal(zeigt())
	}
}
