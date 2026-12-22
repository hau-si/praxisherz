package main

// Fenster „Praxisherz“ am Symbol (Wahl des Nutzers 21.12.2026: Entwurf A): Alles Grüne ist ein Punkt „alles in Ordnung“, nur Gelbes und
// Rotes steht als Zeile da, „Details“ klappt die bisherigen Zeilen und Knöpfe auf. Darunter wählen („Name oder Nummer“) und die letzten
// Anrufer mit Akte und Rückruf. Hier steht alles, was nicht vom System abhängt: Abfragen beim Telefon-Modul, Inhalt und Lage der Teile.
// Gezeichnet wird in tray_windows.go, symbol-linux.py und symbol-macos.js (die beiden Skripte fragen über „--telefon …“).
//
// Datenschutz: Namen, Nummern und Suchtexte gibt es nur im Speicher, solange das Fenster offen ist – nie in Dateien, Protokollen oder
// Programmaufrufen (Kennungen ja, Suchtexte nur über die Standardeingabe). Der Server gibt mit dem Starter-Schlüssel nur Anrufer des
// Tages und feste Einträge heraus; andere Patienten nur über „In Praxisherz suchen“ (Seite im Browser, mit Anmeldung).

import (
	"encoding/json"
	"errors"
	"fmt"
	"io"
	"net/http"
	"net/url"
	"path/filepath"
	"regexp"
	"strconv"
	"strings"
	"time"
	"unicode"
)

const (
	anruferTakt  = 15 * time.Second // so oft fragt das offene Fenster nach
	anruferMax   = 40
	fensterZahl  = 7 // so viele Anrufer zeigt das Fenster höchstens auf einmal (Mausrad blättert), mit „Details“ nur drei
	fensterWeite = 372
)

var anruferRe = regexp.MustCompile(`^[0-9a-f]{16}$`)

// Anrufer: eine Zeile „Letzte Anrufer“. Akten = Namen zur Auswahl (Patienten mit dieser Nummer), nie Patientennummern.
type Anrufer struct {
	ID      string   `json:"id"`
	Zeit    string   `json:"zeit"`
	Name    string   `json:"name"`
	Text    string   `json:"text"`
	Ton     string   `json:"ton"` // gut | rot | grau
	Waehlen bool     `json:"waehlen"`
	Akten   []string `json:"akten"`
}

// TelAnschluss: das Telefon dieses PCs.
type TelAnschluss struct {
	Nummer   string `json:"nummer"`
	Name     string `json:"name"`
	Schlange string `json:"schlange"` // an | ab | …
}

// TelStand: Antwort des Telefon-Moduls. Alt = das Modul kennt die Abfrage noch nicht (dann nur das Wählfeld wie bisher).
type TelStand struct {
	An      bool          `json:"an"`
	Alt     bool          `json:"alt"`
	Telefon *TelAnschluss `json:"telefon"`
	Anrufer []Anrufer     `json:"anrufer"`
}

func telText(s string, n int) string {
	s = strings.TrimSpace(strings.Map(func(r rune) rune {
		if r < 0x20 || r == 0x7f {
			return -1
		}
		return r
	}, s))
	if r := []rune(s); len(r) > n {
		s = string(r[:n])
	}
	return s
}

// telAnrufer holt die letzten Anrufer dieses PCs. Ungültige Zeilen fallen weg.
func telAnrufer(cfg *Config, client *http.Client) (TelStand, error) {
	code, roh, err := telAnfrage(cfg, map[string]any{"action": "anrufer"}, client)
	if err != nil {
		return TelStand{}, err
	}
	if code == http.StatusNotFound || code == http.StatusUnprocessableEntity { // älteres Telefon-Modul: „Unbekannte Aktion“
		return TelStand{Alt: true}, nil
	}
	var e struct {
		Ok bool `json:"ok"`
		TelStand
	}
	if code != http.StatusOK || json.Unmarshal(roh, &e) != nil || !e.Ok {
		return TelStand{}, fmt.Errorf("Telefon: Antwort %d", code)
	}
	aus := TelStand{An: e.An}
	if e.Telefon != nil {
		aus.Telefon = &TelAnschluss{telText(e.Telefon.Nummer, 8), telText(e.Telefon.Name, 40), telText(e.Telefon.Schlange, 12)}
	}
	for _, a := range e.Anrufer {
		if !anruferRe.MatchString(a.ID) || telText(a.Name, 60) == "" || len(aus.Anrufer) >= anruferMax {
			continue
		}
		z := Anrufer{ID: a.ID, Zeit: telText(a.Zeit, 12), Name: telText(a.Name, 60), Text: telText(a.Text, 40), Ton: a.Ton, Waehlen: a.Waehlen, Akten: []string{}}
		for i, n := range a.Akten {
			if i < 3 {
				z.Akten = append(z.Akten, telText(n, 80))
			}
		}
		aus.Anrufer = append(aus.Anrufer, z)
	}
	return aus, nil
}

// telAuftrag: Rückruf oder Akte zu einem Eintrag der Liste (nur die Kennung). Liefert bei „waehlen“ gegebenenfalls einen Link für den Browser.
func telAuftrag(cfg *Config, aktion, id string, nr int, client *http.Client) (string, error) {
	if !anruferRe.MatchString(id) || (aktion != "waehlen" && aktion != "akte") || nr < 0 || nr > 2 {
		return "", errors.New("unbekannter Eintrag")
	}
	return telErgebnis(cfg, map[string]any{"action": aktion, "id": id, "nr": nr}, client)
}

// sucheLink: „In Praxisherz suchen“ – das Patientenverzeichnis im Browser. Dort gilt die Anmeldung mit ihren Rechten.
func sucheLink(cfg *Config, q string) string {
	return strings.TrimRight(cfg.ServerAdresse, "/") + "/verwaltung/patienten?q=" + url.QueryEscape(telText(q, 60))
}

// ---- Zustand kurz: ein Punkt, dazu nur, was nicht stimmt ----------------------------------------------------------------------------

// Kurzfassung der Ansicht: Farbe und Text neben „Praxisherz“, darunter nur die gelben, roten und blauen Zeilen.
type Kurzfassung struct {
	Farbe  int
	Text   string
	Zeilen []Zeile
}

func AnsichtKurz(v Ansicht) Kurzfassung {
	k := Kurzfassung{Farbe: v.Farbe, Text: "alles in Ordnung", Zeilen: []Zeile{}}
	for _, z := range v.Zeilen {
		if z.Farbe == Gelb || z.Farbe == Rot || z.Farbe == Blau {
			k.Zeilen = append(k.Zeilen, z)
		}
	}
	switch {
	case v.Farbe == Blau || v.Kopf != "verbunden":
		k.Text = v.Kopf
	case len(k.Zeilen) == 1:
		k.Text = "1 Hinweis"
	case len(k.Zeilen) > 1:
		k.Text = strconv.Itoa(len(k.Zeilen)) + " Hinweise"
	}
	return k
}

// ---- Inhalt und Lage der Teile (für das Fenster unter Windows; hier testbar) ---------------------------------------------------------

// Teil: ein gezeichnetes Stück des Fensters in Punkten (vor der Skalierung). Mit Aktion ist es anklickbar.
type Teil struct {
	Art        string // kasten | rahmen | text | linie | punkt | symbol | feld
	X, Y, W, H float64
	Rund       float64
	Text       string  // text: Inhalt; symbol: hoerer | ordner
	Gr         float64 // Schriftgröße
	Fett       bool
	Lage       string // links | rechts | mitte
	Umbruch    bool
	Farbe      uint32 // 0xRRGGBB
	Aktion     string
	ID         string
	Nr         int
}

// Fenster: alles, was es zeigt. Namen und Nummern darin leert das Fenster beim Schließen (Leeren).
type Fenster struct {
	Ansicht Ansicht
	Telefon bool // der Server hat ein Telefon-Modul
	Details bool
	Stand   *TelStand // nil = noch nicht geholt
	Such    string
	Gesucht bool // die Antwort zu Such ist da
	Treffer []Treffer
	Wahl    int     // gewählter Treffer (Pfeiltasten)
	Ab      int     // erste gezeigte Zeile (Mausrad)
	Platz   float64 // Höhe des Bildschirms in Punkten (0 = egal): passt nicht alles, zeigt das Fenster weniger Anrufer
	zahl    int
	Namen   string // Kennung des Eintrags, bei dem gerade ein Name zu wählen ist
	Meldung string
}

func (f *Fenster) Leeren() {
	f.Stand, f.Treffer, f.Such, f.Gesucht, f.Wahl, f.Ab, f.Namen, f.Meldung, f.Details = nil, nil, "", false, 0, 0, "", "", false
}

// Feld: Gibt es das Wählfeld? Nur mit Telefon-Modul und einem Telefon an diesem PC (bis zur ersten Antwort schon sichtbar).
func (f *Fenster) Feld() bool {
	if !f.Telefon {
		return false
	}
	return f.Stand == nil || f.Stand.Alt || !f.Stand.An || f.Stand.Telefon != nil
}

// Blaettern: Mausrad über der Liste. true = es hat sich etwas geändert.
func (f *Fenster) Blaettern(n int) bool {
	if f.Stand == nil || f.suchtText() {
		return false
	}
	neu := f.Ab + n
	if f.zahl == 0 {
		f.zahl = fensterZahl
	}
	if ende := len(f.Stand.Anrufer) - f.zahl; neu > ende {
		neu = ende
	}
	if neu < 0 {
		neu = 0
	}
	if neu == f.Ab {
		return false
	}
	f.Ab, f.Namen = neu, ""
	return true
}

// suchtText: Im Feld steht etwas – dann zeigt die Liste Treffer statt der letzten Anrufer.
func (f *Fenster) suchtText() bool { return strings.TrimSpace(f.Such) != "" }

func mitBuchstaben(q string) bool {
	n := 0
	for _, r := range q {
		if unicode.IsLetter(r) {
			n++
		}
	}
	return n >= 2
}

// Eingabe: Was macht Enter bzw. der Hörer neben dem Feld? nummer = wählen; suchen = Seite in Praxisherz öffnen; sonst nichts.
func (f *Fenster) Eingabe() (nummer string, suchen bool) {
	if n, ok := nummerAusText(f.Such); ok {
		return n, false
	}
	if f.Gesucht && f.Wahl >= 0 && f.Wahl < len(f.Treffer) {
		return f.Treffer[f.Wahl].Nummer, false
	}
	return "", f.Gesucht && len(f.Treffer) == 0 && mitBuchstaben(f.Such)
}

// TelefonText: „Telefon Empfang 1 · nehme Anrufe an“.
func (s *TelStand) TelefonText() string {
	if s == nil || s.Alt {
		return ""
	}
	if !s.An {
		return "Letzte Anrufer sind an diesem PC aus"
	}
	if s.Telefon == nil {
		return "Diesem PC ist kein Telefon zugeordnet"
	}
	t := "Telefon " + s.Telefon.Nummer
	if s.Telefon.Name != "" {
		t = "Telefon " + s.Telefon.Name
	}
	switch s.Telefon.Schlange {
	case "an":
		t += " · nehme Anrufe an"
	case "ab":
		t += " · abgemeldet"
	case "getrennt":
		t += " · nicht verbunden"
	}
	return t
}

// Farben aus den Farbstufen der Basis (core.css).
const (
	fDunkel   = 0x1d3b36
	fGrau     = 0x5c6e69
	fGruen    = 0x12695d
	fWeiss    = 0xffffff
	fLinie    = 0xe5ebe8
	fRot      = 0x993d2b
	fGelbText = 0x6b4d00
	fRand     = 0xc9d6d2
	fHell     = 0xeef4f1
)

func punktFarbe(f int) uint32 {
	switch f {
	case Gelb:
		return 0xd99a00
	case Rot:
		return 0xc0392b
	case Grau:
		return 0x9aa5a2
	case Blau:
		return 0x2d6aa8
	}
	return 0x2e9a6b
}

// Teile: das ganze Fenster von oben nach unten; liefert auch die Höhe.
func (f *Fenster) Teile() ([]Teil, float64) {
	f.zahl = fensterZahl
	if f.Details {
		f.zahl = 3
	}
	for {
		t, h := f.bauen()
		if f.Platz == 0 || h <= f.Platz || f.zahl <= 1 {
			return t, h
		}
		f.zahl--
	}
}

func (f *Fenster) bauen() ([]Teil, float64) {
	const b, rand = float64(fensterWeite), 16.0
	t := []Teil{}
	text := func(x, y, w, h float64, s string, gr float64, fett bool, farbe uint32, lage string) {
		t = append(t, Teil{Art: "text", X: x, Y: y, W: w, H: h, Text: s, Gr: gr, Fett: fett, Farbe: farbe, Lage: lage})
	}
	linie := func(y float64) { t = append(t, Teil{Art: "linie", X: 0, Y: y, W: b, H: 1, Farbe: fLinie}) }
	aktion := func(a, id string, nr int) { t[len(t)-1].Aktion, t[len(t)-1].ID, t[len(t)-1].Nr = a, id, nr }
	knopf := func(x, y float64, symbol, a, id string, nr int) { // runder Knopf mit Ordner oder Hörer
		t = append(t, Teil{Art: "rahmen", X: x, Y: y, W: 32, H: 32, Rund: 16, Farbe: fRand}, Teil{Art: "symbol", X: x, Y: y, W: 32, H: 32, Text: symbol, Gr: 15, Farbe: fGruen})
		aktion(a, id, nr)
	}
	// Kopf: „Praxisherz“ (Klick öffnet die Startseite) und ein Punkt
	k := AnsichtKurz(f.Ansicht)
	text(rand, 0, 120, 46, "Praxisherz", 15, true, fDunkel, "links")
	aktion("oeffnen", "", 0)
	farbe := uint32(fGruen)
	switch k.Farbe {
	case Gelb:
		farbe = fGelbText
	case Rot:
		farbe = fRot
	case Blau:
		farbe = 0x1f4f82
	}
	breit := float64(len([]rune(k.Text)))*6.5 + 6
	if breit > 200 {
		breit = 200
	}
	text(b-rand-breit, 0, breit, 46, k.Text, 13, false, farbe, "rechts")
	t = append(t, Teil{Art: "punkt", X: b - rand - breit - 14, Y: 18, W: 10, H: 10, Farbe: punktFarbe(k.Farbe)})
	y := 46.0
	linie(y)
	// Nur, was nicht stimmt
	for _, z := range k.Zeilen {
		grund, schrift := uint32(0xfff6dd), uint32(fGelbText)
		switch z.Farbe {
		case Rot:
			grund, schrift = 0xfbebe8, fRot
		case Blau:
			grund, schrift = 0xe6eefb, 0x1f4f82
		}
		satz := z.Titel + ": " + z.Wert
		h := 12 + 17*float64(1+len([]rune(satz))/50)
		if h < 34 {
			h = 34
		}
		t = append(t, Teil{Art: "kasten", X: 0, Y: y + 1, W: b, H: h, Farbe: grund}, Teil{Art: "punkt", X: rand, Y: y + 13, W: 9, H: 9, Farbe: punktFarbe(z.Farbe)})
		t = append(t, Teil{Art: "text", X: rand + 18, Y: y + 9, W: b - 2*rand - 18, H: h - 10, Text: satz, Gr: 13, Farbe: schrift, Lage: "links", Umbruch: true})
		if z.Titel == "Alte Drucker" {
			aktion("alte", "", 0)
		}
		y += h + 1
	}
	if f.Feld() {
		y += 14
		t = append(t, Teil{Art: "rahmen", X: rand, Y: y, W: b - 2*rand - 58, H: 46, Rund: 10, Farbe: fGruen, Gr: 2},
			Teil{Art: "feld", X: rand + 12, Y: y + 12, W: b - 2*rand - 58 - 24, H: 22, Text: "Name oder Nummer", Gr: 15},
			Teil{Art: "kasten", X: b - rand - 50, Y: y, W: 50, H: 46, Rund: 10, Farbe: fGruen},
			Teil{Art: "symbol", X: b - rand - 50, Y: y, W: 50, H: 46, Text: "hoerer", Gr: 18, Farbe: fWeiss})
		aktion("start", "", 0)
		y += 46 + 14
		y = f.liste(&t, y, text, linie, aktion, knopf)
	}
	// Fuß: Telefon dieses PCs und „Details“
	linie(y)
	fuss, fett := f.Ansicht.Unter, false
	if f.Telefon {
		if s := f.Stand.TelefonText(); s != "" {
			fuss = s
		}
	}
	if f.Meldung != "" {
		fuss, fett = f.Meldung, true
	}
	pfeil := "▾ Details"
	if f.Details {
		pfeil = "▴ Details"
	}
	text(rand, y, b-2*rand-80, 38, fuss, 12, fett, fGrau, "links")
	text(b-rand-76, y, 76, 38, pfeil, 13, false, fGrau, "rechts")
	aktion("details", "", 0)
	y += 38
	if !f.Details && !f.Feld() { // ohne Telefon bleiben die Knöpfe sichtbar – sonst wäre das Fenster fast leer
		y = f.knoepfe(&t, y, text, aktion)
	}
	if f.Details {
		linie(y)
		for _, z := range f.Ansicht.Zeilen {
			h := 30.0
			t = append(t, Teil{Art: "punkt", X: rand, Y: y + 10, W: 10, H: 10, Farbe: punktFarbe(z.Farbe)})
			text(rand+18, y, 120, 30, z.Titel, 13, false, fDunkel, "links")
			if z.Farbe == Gruen || z.Farbe == Grau {
				text(rand+140, y, b-2*rand-140, 30, z.Wert, 13, false, fDunkel, "rechts")
			} else {
				h = 62
				t = append(t, Teil{Art: "text", X: rand + 18, Y: y + 26, W: b - 2*rand - 18, H: 34, Text: z.Wert, Gr: 12, Farbe: fGelbText, Lage: "links", Umbruch: true})
			}
			y += h
			linie(y - 1)
		}
		for _, s := range []string{f.Ansicht.Unter, f.Ansicht.Fuss} {
			if s != "" {
				text(rand, y+2, b-2*rand, 20, s, 12, false, fGrau, "links")
				y += 20
			}
		}
		y = f.knoepfe(&t, y+6, text, aktion)
	}
	return t, y
}

func (f *Fenster) knoepfe(t *[]Teil, y float64, text func(x, y, w, h float64, s string, gr float64, fett bool, farbe uint32, lage string), aktion func(a, id string, nr int)) float64 {
	x := 16.0
	for i, k := range []struct {
		text, aktion string
		breit        float64
	}{{"Praxisherz öffnen", "oeffnen", 136}, {"Drucker prüfen", "pruefen", 116}, {"Protokoll", "protokoll", 72}} {
		farbe, schrift := uint32(fHell), uint32(0x315f53)
		if i == 0 {
			farbe, schrift = fGruen, fWeiss
		}
		*t = append(*t, Teil{Art: "kasten", X: x, Y: y, W: k.breit, H: 32, Rund: 8, Farbe: farbe})
		text(x, y, k.breit, 32, k.text, 13, false, schrift, "mitte")
		aktion(k.aktion, "", 0)
		x += k.breit + 8
	}
	y += 32
	if len(f.Ansicht.Entfernen) > 0 {
		*t = append(*t, Teil{Art: "kasten", X: 16, Y: y + 8, W: fensterWeite - 32, H: 32, Rund: 8, Farbe: 0xfff0ca})
		text(16, y+8, fensterWeite-32, 32, "Alte Drucker entfernen …", 13, false, fGelbText, "mitte")
		aktion("alte", "", 0)
		y += 40
	}
	return y + 14
}

// liste: Treffer der Suche oder die letzten Anrufer.
func (f *Fenster) liste(t *[]Teil, y float64, text func(x, y, w, h float64, s string, gr float64, fett bool, farbe uint32, lage string), linie func(y float64),
	aktion func(a, id string, nr int), knopf func(x, y float64, symbol, a, id string, nr int)) float64 {
	const b, rand = float64(fensterWeite), 16.0
	ueberschrift := func(s string) { text(rand, y, b-2*rand, 22, s, 12, true, fGrau, "links"); y += 26 }
	satz := func(s string) { text(rand, y, b-2*rand, 34, s, 13, false, fGrau, "links"); y += 36 }
	if f.suchtText() {
		_, istNummer := nummerAusText(f.Such)
		for i, tr := range f.Treffer {
			if istNummer && i > 0 {
				break
			}
			if i == f.Wahl && !istNummer {
				*t = append(*t, Teil{Art: "kasten", X: 0, Y: y, W: b, H: 48, Farbe: fHell})
			}
			linie(y)
			text(rand, y+4, b-2*rand-44, 22, tr.Name, 14, true, fDunkel, "links")
			zusatz := tr.Nummer
			if tr.Art != "" {
				zusatz += " · " + tr.Art
			}
			text(rand, y+24, b-2*rand-44, 18, zusatz, 12, false, fGrau, "links")
			knopf(b-rand-32, y+8, "hoerer", "treffer", "", i)
			y += 48
		}
		switch {
		case istNummer:
			satz("Enter wählt diese Nummer.")
		case !telSuchtextOk(f.Such):
			satz("Ab zwei Buchstaben suchen.")
		case !f.Gesucht:
			satz("Suche …")
		case len(f.Treffer) == 0:
			satz("Nicht unter den Anrufern und festen Einträgen.")
		}
		if mitBuchstaben(f.Such) {
			linie(y)
			text(rand, y, b-2*rand, 38, "In Praxisherz suchen  ›", 13, true, fGruen, "links")
			aktion("suchen", "", 0)
			y += 38
		}
		return y
	}
	if f.Stand == nil {
		ueberschrift("Letzte Anrufer")
		satz("Lädt …")
		return y
	}
	if f.Stand.Alt || !f.Stand.An {
		return y
	}
	ueberschrift("Letzte Anrufer")
	if len(f.Stand.Anrufer) == 0 {
		satz("Heute hat noch niemand angerufen.")
		return y
	}
	for i := f.Ab; i < len(f.Stand.Anrufer) && i < f.Ab+f.zahl; i++ {
		a := f.Stand.Anrufer[i]
		linie(y)
		text(rand, y+5, b-2*rand-84, 22, a.Name, 14, true, fDunkel, "links")
		farbe := uint32(fGrau)
		if a.Ton == "rot" {
			farbe = fRot
		}
		text(rand, y+26, b-2*rand-84, 18, a.Zeit+" · "+a.Text, 12, false, farbe, "links")
		if a.Waehlen {
			knopf(b-rand-32, y+10, "hoerer", "zurueck", a.ID, 0)
		}
		if len(a.Akten) == 1 {
			knopf(b-rand-32-42, y+10, "ordner", "akte", a.ID, 0)
		} else if len(a.Akten) > 1 {
			knopf(b-rand-32-42, y+10, "ordner", "namen", a.ID, 0)
		}
		y += 52
		if f.Namen == a.ID && len(a.Akten) > 1 { // mehrere Patienten mit dieser Nummer: erst wählen
			for nr, n := range a.Akten {
				*t = append(*t, Teil{Art: "kasten", X: rand, Y: y, W: b - 2*rand, H: 34, Rund: 8, Farbe: fHell})
				text(rand+10, y, b-2*rand-20, 34, "Akte: "+n, 13, false, 0x315f53, "links")
				aktion("akte", a.ID, nr)
				y += 38
			}
			y += 4
		}
	}
	if n := len(f.Stand.Anrufer); n > f.zahl {
		linie(y)
		text(rand, y, b-2*rand, 32, fmt.Sprintf("%d weitere – Mausrad blättert, hier alle ansehen  ›", n-f.zahl), 12, false, fGruen, "links")
		aktion("alle", "", 0)
		y += 32
	}
	return y
}

// TrefferAuf: anklickbarer Teil an einer Stelle (Punkte vor der Skalierung) oder nil.
func TrefferAuf(teile []Teil, x, y float64) *Teil {
	for i := len(teile) - 1; i >= 0; i-- {
		if t := &teile[i]; t.Aktion != "" && x >= t.X && x <= t.X+t.W && y >= t.Y && y <= t.Y+t.H {
			return t
		}
	}
	return nil
}

// ---- Weg der Skripte (Linux, macOS): praxisherz-starter --telefon <was> -------------------------------------------------------------

// telSkript beantwortet eine Anfrage des Symbols als JSON {ok, text, …}. Suchtexte und Nummern kommen über die Standardeingabe.
func telSkript(ordner string, args []string, eingabe io.Reader, oeffnen func(*Config, string) error, client *http.Client) map[string]any {
	fehler := func(err error) map[string]any {
		return map[string]any{"ok": false, "text": kuerzen(strings.TrimPrefix(strings.TrimPrefix(err.Error(), "Telefon-Link: "), "Telefon: "), 200)}
	}
	cfg, err := loadConfig(filepath.Join(ordner, "client.json"))
	if err != nil {
		return fehler(errors.New("Praxisherz ist auf diesem PC nicht eingerichtet"))
	}
	if len(args) == 0 {
		return fehler(errors.New("unbekannter Aufruf"))
	}
	lesen := func() string {
		roh, _ := io.ReadAll(io.LimitReader(eingabe, 1024))
		return telText(string(roh), 60)
	}
	gewaehlt := func(link string, err error) map[string]any {
		if err != nil {
			return fehler(err)
		}
		if link != "" {
			_ = oeffnen(cfg, link)
			return map[string]any{"ok": true, "text": ""}
		}
		return map[string]any{"ok": true, "text": "Ihr Telefon wählt."}
	}
	switch args[0] {
	case "anrufer":
		s, err := telAnrufer(cfg, client)
		if err != nil {
			return fehler(err)
		}
		if s.Anrufer == nil {
			s.Anrufer = []Anrufer{}
		}
		f := Fenster{Telefon: true, Stand: &s}
		return map[string]any{"ok": true, "an": s.An && s.Telefon != nil, "feld": f.Feld(), "fuss": s.TelefonText(), "anrufer": s.Anrufer}
	case "suche":
		q := lesen()
		nummer, ok := nummerAusText(q)
		if ok {
			return map[string]any{"ok": true, "nummer": nummer, "treffer": []Treffer{}, "text": "Enter wählt diese Nummer."}
		}
		tr, err := telSuche(cfg, q, client)
		if err != nil {
			return fehler(err)
		}
		text := ""
		if !telSuchtextOk(q) {
			text = "Ab zwei Buchstaben suchen."
		} else if len(tr) == 0 {
			text = "Nicht unter den Anrufern und festen Einträgen."
		}
		if tr == nil {
			tr = []Treffer{}
		}
		return map[string]any{"ok": true, "nummer": "", "treffer": tr, "text": text, "suchen": mitBuchstaben(q)}
	case "waehlen":
		n, ok := nummerAusText(lesen())
		if !ok {
			return fehler(errors.New("Bitte eine Nummer eingeben oder einen Eintrag wählen."))
		}
		return gewaehlt(telSenden(cfg, n, client))
	case "zurueck", "akte":
		if len(args) < 2 {
			return fehler(errors.New("unbekannter Eintrag"))
		}
		nr := 0
		if len(args) > 2 {
			if nr, err = strconv.Atoi(args[2]); err != nil {
				return fehler(errors.New("unbekannter Eintrag"))
			}
		}
		if args[0] == "akte" {
			if _, err := telAuftrag(cfg, "akte", args[1], nr, client); err != nil {
				return fehler(err)
			}
			return map[string]any{"ok": true, "text": ""}
		}
		return gewaehlt(telAuftrag(cfg, "waehlen", args[1], 0, client))
	case "suchen":
		_ = oeffnen(cfg, sucheLink(cfg, lesen()))
		return map[string]any{"ok": true, "text": ""}
	}
	return fehler(errors.New("unbekannter Aufruf"))
}
