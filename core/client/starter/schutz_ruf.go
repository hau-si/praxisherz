package main

import (
	"sync/atomic"
	"time"
)

// Notfallruf am Sichtschutz (Wunsch des Nutzers 23.12.2026): oben rechts „Notfall“ und „Leise“, sobald der Notfallruf eingeschaltet und der Raum
// dieses PCs bekannt ist – unabhängig von den übrigen Schaltflächen, ohne Karte und ohne Anmeldung. Gerufen wird erst nach einer Sekunde Halten,
// auf demselben Weg wie im Menü des Symbols (NotrufTun). Hier stehen Maße, Farben und das Halten; gezeichnet wird in schutz_ruf_windows.go,
// symbol-linux.py und symbol-macos.js (dorthin gehen die Knöpfe mit „--schutz“). Der Sichtschutz bleibt dabei zu.

const (
	rufRand, rufLuecke = 28.0, 12.0 // Abstand vom Bildschirmrand; zwischen beiden Knöpfen
	rufHoch            = 60.0
	rufZeileAb         = 6.0 // Zeile „1 Sekunde halten“ unter den Knöpfen
	rufZeileHoch       = 20.0
	rufZeileBreit      = 400.0 // lange Raumnamen werden dahinter gekürzt
	rufSymbol          = 23.0
	anmeldeHalb        = 190.0 // halbe Höhe des Anmeldefelds

	rufDauer  = time.Second
	rufSchub  = 100 * time.Millisecond // so viel zählt ein Takt höchstens: Stockt das Programm, zählt die verlorene Zeit nicht als Halten
	rufBetont = 3 * time.Second
	rufHinaus = 8 * time.Second // länger als die Frist der Anfrage
	rufHalten = "1 Sekunde halten"
)

// SchutzRufKnopf: Maße in Einheiten wie bei den Kacheln, Farben 0xRRGGBB. Voll = Fläche, die beim Halten von links wächst.
type SchutzRufKnopf struct {
	ID, Text                   string // laut | leise
	W, H, Gr                   float64
	Rand, Grund, Voll, Schrift uint32
	Striche                    [][]float64 // Glocke im 24er-Raster
}

// schutzRufKnoepfe auf dem Grund der Seite, von rechts nach links: „Notfall“ dunkelrot, „Leise“ unauffällig grau.
func schutzRufKnoepfe(grund uint32) []SchutzRufKnopf {
	return []SchutzRufKnopf{
		{"laut", "Notfall", 164, rufHoch, 19, 0xd9695c, 0x7d1a10, 0xb83427, 0xffffff, [][]float64{{12, 8, 6, 180, 360, 2}, {6, 8, 5.2, 13, 2}, {5.2, 13, 3, 17, 2},
			{3, 17, 21, 17, 2}, {21, 17, 18.8, 13, 2}, {18.8, 13, 18, 8, 2}, {12, 19.6, 2, 30, 150, 2}}},
		{"leise", "Leise", 88, rufHoch, 17, mischen(grund, 0xc9d3d0, .48), mischen(grund, 0, .28), mischen(grund, 0xffffff, .26), 0xc9d3d0, nil},
	}
}

// schutzRufFlaechen: beide Knöpfe oben rechts auf dem Hauptbildschirm (ox, oy, w, h im Fenster) und die Zeile darunter.
func schutzRufFlaechen(ox, oy, w, h int32, massstab float64) (fl []SchutzFlaeche, zeile SchutzFlaeche) {
	knoepfe := schutzRufKnoepfe(0)
	breit := 2*rufRand + rufLuecke + knoepfe[0].W + knoepfe[1].W
	if massstab <= 0 {
		massstab = 1
	}
	e := min(massstab, float64(w)/breit)
	px := func(v float64) int32 { return int32(v*e + 0.5) }
	x := ox + w - px(rufRand)
	for _, k := range knoepfe {
		x -= px(k.W)
		fl = append(fl, SchutzFlaeche{SchutzKnopf{k.ID, k.Text}, x, oy + px(rufRand), px(k.W), px(k.H), e})
		x -= px(rufLuecke)
	}
	b := min(px(rufZeileBreit), w-2*px(rufRand))
	return fl, SchutzFlaeche{SchutzKnopf{}, ox + w - px(rufRand) - b, oy + px(rufRand+rufHoch+rufZeileAb), b, px(rufZeileHoch), e}
}

// schutzAnmeldeMass: Bildpunkte je Einheit des Anmeldefelds; auf niedrigen Bildschirmen bleibt es unter der Zeile der Rufknöpfe (unten, ab Oberkante).
func schutzAnmeldeMass(h, unten int32, skala float64) float64 {
	return min(skala, (float64(h)/2-float64(unten))/anmeldeHalb)
}

// SchutzHalten: ein Knopf wird gehalten. Loslassen, Verlassen oder ein verlorener Zeiger bricht ab.
type SchutzHalten struct {
	ID      string // "" = keiner
	stand   time.Duration
	zuletzt time.Time
	text    string
	textBis time.Time
}

func (r *SchutzHalten) Druck(id string, jetzt time.Time) {
	r.ID, r.stand, r.zuletzt = id, 0, jetzt
}

// Ueber: Der Zeiger ist jetzt über id. false = abgebrochen.
func (r *SchutzHalten) Ueber(id string, jetzt time.Time) bool {
	if r.ID != "" && id != r.ID {
		r.Los(jetzt)
	}
	return r.ID != ""
}

// Los: zu früh losgelassen – es wird nicht gerufen, nur die Zeile hervorgehoben.
func (r *SchutzHalten) Los(jetzt time.Time) {
	if r.ID != "" {
		r.ID, r.text, r.textBis = "", rufHalten, jetzt.Add(rufBetont)
	}
}

// Takt: lang genug gehalten? Liefert dann einmal laut oder leise.
func (r *SchutzHalten) Takt(jetzt time.Time) string {
	if r.ID == "" {
		return ""
	}
	r.stand += max(0, min(jetzt.Sub(r.zuletzt), rufSchub))
	r.zuletzt = jetzt
	if r.stand < rufDauer {
		return ""
	}
	id := r.ID
	r.ID, r.text = "", ""
	if id == "laut" { // der leise Ruf zeigt hier nichts, nur den grünen Punkt
		r.text, r.textBis = "Ruf geht hinaus …", jetzt.Add(rufHinaus)
	}
	return id
}

// Fertig: Die Antwort ist da, das Fenster des Notfallrufs zeigt sie.
func (r *SchutzHalten) Fertig() {
	if r.text != rufHalten {
		r.text = ""
	}
}

func (r *SchutzHalten) Anteil() float64 { return min(1, float64(r.stand)/float64(rufDauer)) }

// Zeile unter den Knöpfen; hell = hervorgehoben.
func (r *SchutzHalten) Zeile(raum string, jetzt time.Time) (text string, hell bool) {
	if hell = r.text != "" && jetzt.Before(r.textBis); hell && r.text != rufHalten {
		return r.text, true
	}
	return rufHalten + " · " + raum, hell
}

// TasteHalten: Strg+Alt+N oder Strg+Alt+L wird gehalten. Einmal halten ist ein Ruf: Kommt die Taste noch einmal (Wiederholung der Tastatur,
// der Sichtschutz geht gerade auf), ruft sie nicht wieder – sonst bestätigte sie auch gleich die Nachfrage nach mehreren Rufen.
type TasteHalten struct{ laeuft atomic.Bool }

func (t *TasteHalten) Lauf(gedrueckt func() bool, schritt time.Duration, rufen func()) {
	if !t.laeuft.CompareAndSwap(false, true) {
		return
	}
	defer t.laeuft.Store(false)
	for i := time.Duration(0); i < rufDauer/(20*time.Millisecond); i++ {
		if !gedrueckt() {
			return
		}
		time.Sleep(schritt)
	}
	rufen()
	for i := 0; i < 1500 && gedrueckt(); i++ { // höchstens eine halbe Minute, falls Windows das Loslassen verpasst
		time.Sleep(schritt)
	}
}

// schutzTasteWeg: Schluckt der Tastatur-Haken diese Taste, solange der Sichtschutz liegt? vorn = er hat die Tastatur; kuerzel = Strg+Alt+N und
// Strg+Alt+L sind für den Notfallruf angemeldet: Sie wirken auch, wenn der Sichtschutz gerade nicht vorn ist. Dafür kommen Strg und Alt immer
// durch (allein bewirken sie nichts), N und L nur mit beiden – oder beim Loslassen, sonst gälten sie weiter als gedrückt.
func schutzTasteWeg(vk uint32, strg, alt, hoch, kuenstlich, vorn bool, kuerzel [2]bool) bool {
	switch {
	case vk == 0x5B || vk == 0x5C || vk == 0x5D: // Windows-Tasten, Menütaste
		return true
	case alt && (vk == 0x09 || vk == 0x1B || vk == 0x73 || vk == 0x20): // Alt+Tab, Alt+Esc, Alt+F4, Alt+Leertaste
		return true
	case strg && vk == 0x1B: // Strg+Esc
		return true
	case kuenstlich || vorn:
		return false
	}
	switch vk {
	case 0x11, 0xA2, 0xA3, 0x12, 0xA4, 0xA5: // Strg, Alt
		return !kuerzel[0] && !kuerzel[1]
	case 0x4E:
		return !(kuerzel[0] && (hoch || strg && alt))
	case 0x4C:
		return !(kuerzel[1] && (hoch || strg && alt))
	}
	return true // nichts in ein verdecktes Programm tippen
}
