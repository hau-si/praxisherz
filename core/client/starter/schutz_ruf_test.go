package main

import (
	"os"
	"strings"
	"sync"
	"sync/atomic"
	"testing"
	"time"
)

// Lage der Rufknöpfe auf jeder Bildschirmgröße: ganz im Bild, neben- und nicht übereinander, frei von Uhr und Anmeldefeld.
func TestSchutzRufLage(t *testing.T) {
	for _, b := range [][3]float64{{1920, 1080, 1}, {1920, 1080, 1.5}, {1920, 1080, 2}, {1366, 768, 1}, {1366, 768, 1.25}, {1366, 768, 1.5}, {3840, 2160, 2},
		{3840, 2160, 3}, {1280, 720, 1}, {1024, 600, 1}, {1024, 600, 1.5}, {1080, 1920, 1.5}, {800, 600, 1}, {640, 480, 1}, {300, 800, 1}} {
		w, h := int32(b[0]), int32(b[1])
		m := schutzMass(h, b[2])
		fl, z := schutzRufFlaechen(1280, 40, w, h, m) // Hauptbildschirm rechts von einem anderen
		if len(fl) != 2 || fl[0].ID != "laut" || fl[1].ID != "leise" {
			t.Fatalf("%v: %+v", b, fl)
		}
		for _, f := range append(append([]SchutzFlaeche{}, fl...), z) {
			if f.X < 1280 || f.X+f.W > 1280+w || f.Y < 40 || f.Y+f.H > 40+h || f.W <= 0 || f.H <= 0 {
				t.Fatalf("%v: außerhalb %+v", b, f)
			}
			if f.ID != "" && schutzTreffer(fl, f.X+f.W/2, f.Y+f.H/2) != f.ID {
				t.Fatalf("%v: Treffer %+v", b, f)
			}
		}
		if fl[1].X+fl[1].W >= fl[0].X || schutzTreffer(fl, fl[0].X-2, fl[0].Y+5) != "" || z.Y < fl[0].Y+fl[0].H || z.X+z.W != fl[0].X+fl[0].W {
			t.Fatalf("%v: %+v %+v", b, fl, z)
		}
		unten := z.Y + z.H - 40
		if float64(unten) > b[1]/2-190*m { // die Uhr beginnt 190 Einheiten über der Mitte
			t.Fatalf("%v: Uhr verdeckt (%d)", b, unten)
		}
		if a := schutzAnmeldeMass(h, unten, b[2]); a > b[2] || a < min(b[2], 1)*.55 || b[1]/2-anmeldeHalb*a < float64(unten)-1 {
			t.Fatalf("%v: Anmeldefeld %v, Rufknöpfe bis %d", b, a, unten)
		}
	}
	if fl, _ := schutzRufFlaechen(0, 0, 1366, 768, 1); fl[0].X != 1174 || fl[0].W != 164 || fl[1].X != 1074 || fl[0].Y != 28 { // wie im Entwurf
		t.Fatalf("Entwurf: %+v", fl)
	}
}

// halten: Takte wie vom Fenster, liefert den ausgelösten Ruf.
func halten(r *SchutzHalten, ab time.Time, dauer time.Duration) (was string) {
	for d := time.Duration(0); d <= dauer; d += 30 * time.Millisecond {
		if w := r.Takt(ab.Add(d)); w != "" {
			was += w
		}
	}
	return
}

func TestSchutzRufHalten(t *testing.T) {
	ab := time.Now()
	r := &SchutzHalten{}
	if z, hell := r.Zeile("Empfang", ab); z != "1 Sekunde halten · Empfang" || hell {
		t.Fatal(z)
	}
	// kurzer Klick: kein Ruf, nur die Zeile
	r.Druck("laut", ab)
	if was := halten(r, ab, 900*time.Millisecond); was != "" || r.Anteil() < .8 {
		t.Fatalf("zu früh: %q %v", was, r.Anteil())
	}
	r.Los(ab.Add(910 * time.Millisecond))
	if was := halten(r, ab.Add(920*time.Millisecond), 3*time.Second); was != "" {
		t.Fatal("nach dem Loslassen gerufen")
	}
	if z, hell := r.Zeile("Empfang", ab.Add(time.Second)); z != "1 Sekunde halten · Empfang" || !hell {
		t.Fatalf("Hinweis: %q %v", z, hell)
	}
	if _, hell := r.Zeile("Empfang", ab.Add(time.Minute)); hell {
		t.Fatal("Hinweis bleibt hell")
	}
	// Verlassen bricht ab, auch hinüber zum anderen Knopf; jeder Versuch beginnt von vorn
	for _, nach := range []string{"", "leise"} {
		r.Druck("laut", ab)
		halten(r, ab, 800*time.Millisecond)
		if !r.Ueber("laut", ab) || r.Ueber(nach, ab) || r.Ueber("laut", ab) || halten(r, ab.Add(time.Second), 2*time.Second) != "" {
			t.Fatalf("Verlassen nach %q bricht nicht ab", nach)
		}
	}
	// eine Sekunde: genau ein Ruf, auch wenn weiter gehalten wird
	r.Druck("laut", ab)
	if was := halten(r, ab, 5*time.Second); was != "laut" || r.ID != "" {
		t.Fatalf("laut: %q", was)
	}
	if z, _ := r.Zeile("Empfang", ab.Add(2*time.Second)); z != "Ruf geht hinaus …" {
		t.Fatal(z)
	}
	r.Los(ab.Add(5 * time.Second))
	r.Fertig()
	if z, hell := r.Zeile("Empfang", ab.Add(2*time.Second)); z != "1 Sekunde halten · Empfang" || hell {
		t.Fatalf("nach der Antwort: %q %v", z, hell)
	}
	// leise: am eigenen Bildschirm ändert sich hier nichts
	r = &SchutzHalten{}
	r.Druck("leise", ab)
	if was := halten(r, ab, 1100*time.Millisecond); was != "leise" {
		t.Fatalf("leise: %q", was)
	}
	if z, hell := r.Zeile("Empfang", ab.Add(1100*time.Millisecond)); z != "1 Sekunde halten · Empfang" || hell {
		t.Fatalf("leise verrät sich: %q %v", z, hell)
	}
	// Programm stockt: Die verlorene Zeit zählt nicht als Halten
	r.Druck("laut", ab)
	if r.Takt(ab.Add(3*time.Second)) != "" || r.Anteil() > .11 {
		t.Fatalf("ein später Takt ruft: %v", r.Anteil())
	}
}

// Kürzel: eine Sekunde halten ruft genau einmal, auch wenn die Taste sich wiederholt; losgelassen und neu gedrückt ruft es wieder.
func TestSchutzTasteHalten(t *testing.T) {
	var halten TasteHalten
	var mal, gefragt atomic.Int32
	lauf := func(takte int32) {
		gefragt.Store(0)
		var alle sync.WaitGroup
		for i := 0; i < 5; i++ {
			alle.Add(1)
			go func() {
				defer alle.Done()
				halten.Lauf(func() bool { return gefragt.Add(1) <= takte }, 100*time.Microsecond, func() { mal.Add(1) })
			}()
			time.Sleep(3 * time.Millisecond)
		}
		alle.Wait()
	}
	if lauf(400); mal.Load() != 1 {
		t.Fatalf("gehalten: %d Rufe", mal.Load())
	}
	if lauf(45); mal.Load() != 1 {
		t.Fatalf("zu kurz: %d Rufe", mal.Load())
	}
	if lauf(400); mal.Load() != 2 {
		t.Fatalf("zum zweiten Mal gehalten: %d Rufe", mal.Load())
	}
}

// Tastatur-Haken: Die Kürzel des Notfallrufs kommen immer durch, sonst nichts.
func TestSchutzTasteWeg(t *testing.T) {
	an, aus := [2]bool{true, true}, [2]bool{}
	for _, f := range []struct {
		vk                                uint32
		strg, alt, hoch, kuenstlich, vorn bool
		kuerzel                           [2]bool
		weg                               bool
		was                               string
	}{
		{0x4E, true, true, false, false, false, an, false, "Strg+Alt+N, nicht vorn"},
		{0x4C, true, true, false, false, false, an, false, "Strg+Alt+L, nicht vorn"},
		{0x4E, true, true, false, false, true, an, false, "Strg+Alt+N, vorn"},
		{0x4E, true, true, false, false, false, [2]bool{false, true}, true, "Strg+Alt+N gehört einem anderen Programm"},
		{0x4E, true, true, false, false, false, aus, true, "Notfallruf aus"},
		{0x4E, false, false, false, false, false, an, true, "N allein"},
		{0x4E, true, false, false, false, false, an, true, "Strg+N"},
		{0x4E, false, false, true, false, false, an, false, "N losgelassen"},
		{0xA2, false, false, false, false, false, an, false, "Strg"},
		{0xA4, false, true, false, false, false, an, false, "Alt"},
		{0xA2, false, false, false, false, false, aus, true, "Strg, Notfallruf aus"},
		{0x4D, true, true, false, false, false, an, true, "Strg+Alt+M"},
		{0x09, false, true, false, false, true, an, true, "Alt+Tab"},
		{0x09, true, true, false, false, true, an, true, "Strg+Alt+Tab"},
		{0x1B, true, false, false, false, true, an, true, "Strg+Esc"},
		{0x73, false, true, false, true, true, an, true, "Alt+F4 künstlich"},
		{0x5B, false, false, false, false, true, an, true, "Windows-Taste"},
		{0x41, false, false, false, false, true, an, false, "A im Anmeldefeld"},
		{0x41, false, false, false, false, false, an, true, "A, nicht vorn"},
		{0x12, false, false, false, true, false, aus, false, "eigener Druck auf Alt"},
	} {
		if schutzTasteWeg(f.vk, f.strg, f.alt, f.hoch, f.kuenstlich, f.vorn, f.kuerzel) != f.weg {
			t.Errorf("%s: geschluckt = %v erwartet", f.was, f.weg)
		}
	}
}

// Aussehen: „Notfall“ dunkelrot mit Glocke, „Leise“ grau ohne; der Fortschritt füllt von links.
func TestSchutzRufBild(t *testing.T) {
	rot := func(c uint32) bool { return c>>16 > 2*(c>>8&0xFF) && c>>16 > 2*(c&0xFF) }
	for _, grund := range []uint32{0, 0x0b453d, 0x12695d} {
		k := schutzRufKnoepfe(grund)
		if len(k) != 2 || !rot(k[0].Grund) || k[0].Grund>>16 > 0xa0 || len(k[0].Striche) == 0 || rot(k[1].Rand) || rot(k[1].Grund) || rot(k[1].Voll) || len(k[1].Striche) != 0 {
			t.Fatalf("%06x: %+v", grund, k)
		}
		fl, _ := schutzRufFlaechen(0, 0, 1920, 1080, 1.5)
		f := fl[0]
		b := schutzKnopfBild(f, grund, k[0].Rand, k[0].Grund, k[0].Voll, .5, SchutzBild{k[0].Striche, k[0].Schrift, rufSymbol, 35, (rufHoch - rufSymbol) / 2})
		an := func(x, y float64) uint32 { return b[int(y*1.5)*int(f.W)+int(x*1.5)] }
		if b[0] != grund || an(10, 30) != k[0].Voll || an(150, 30) != k[0].Grund || an(82, .3) != k[0].Rand || an(35+12*rufSymbol/24, 18.5+2*rufSymbol/24) != k[0].Schrift {
			t.Fatalf("%06x: %06x %06x %06x %06x", grund, b[0], an(10, 30), an(150, 30), an(82, .3))
		}
	}
	if v := schutzAnsicht(t.TempDir(), time.Now()); v.Ruf != nil {
		t.Fatal("ohne Sichtschutz keine Knöpfe")
	}
	ordner := t.TempDir()
	_ = sichtschutzSchreiben(ordner, &SchutzVorgabe{Aussehen: "c"}, "Empfang 1", time.Now()) // ohne Marke, ohne alle Schalter: rufen geht trotzdem
	if v := schutzAnsicht(ordner, time.Now()); len(v.Ruf) != 2 || len(v.Kacheln) != 0 || !strings.HasPrefix(v.Ruf[0].Text, "Notfall") || v.Ruf[1].Grund != mischen(0x12695d, 0, .28) {
		t.Fatalf("%+v", v)
	}
}

// Neustart des Symbols, während „Der Ruf ging nicht hinaus“ dasteht: Das große Fenster läuft von selbst ab, dafür muss das Symbol weiter nachsehen.
func TestSchutzRufFehlerNachNeustart(t *testing.T) {
	jetzt := time.Now()
	e := notrufEigen{Fehler: "Der Ruf ging nicht hinaus.", FehlerArt: "laut", FehlerBis: jetzt.Add(time.Second).UnixMilli()}
	if v := notrufZeichnen(&Notruf{An: true}, e, jetzt); v.Gross == nil || !v.Steht() {
		t.Fatalf("%+v", v)
	}
	if v := notrufZeichnen(&Notruf{An: true}, e, jetzt.Add(2*time.Second)); v.Gross != nil || v.Steht() {
		t.Fatalf("läuft nicht ab: %+v", v)
	}
}

// Geht der Sichtschutz auf, während ein Ruf läuft, holt er dessen Fenster danach selbst nach oben (unter Wine nachgestellt: sonst lagen sie darunter).
func TestSchutzRufDarueber(t *testing.T) {
	data, err := os.ReadFile("schutz_windows.go")
	if err != nil {
		t.Fatal(err)
	}
	auf, rest, da := strings.Cut(string(data), "// SWP_SHOWWINDOW\n")
	if !da || !strings.HasSuffix(auf[:strings.LastIndex(auf, "	pSetWindowPos.Call(")], "f.zuoberst = true\n") || !strings.HasPrefix(rest, "	f.zuoberst = false\n	notrufNachVorn()") {
		t.Fatal("beim Aufgehen des Sichtschutzes fehlt notrufNachVorn")
	}
}
