package main

// Fenster „Praxisherz“ am Symbol (Wahl des Nutzers 22.12.2026: schmal, Entwurf A): Alles Grüne ist nur ein Punkt, Gelbes und Rotes steht
// als Zeile da, „Details“ klappt Zustand und Knöpfe auf. Darunter wählen („Name oder Nummer“) und die letzten Anrufer: zwei Zeilen Text,
// daneben rotes Herz (T2med), grünes Herz (Praxisherz) und Hörer; unten der Schalter für die Warteschlange. Hier steht alles, was nicht vom System abhängt: Abfragen beim Telefon-Modul, Inhalt und Lage der Teile.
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
	fensterZahl  = 3  // so viele Anrufer zeigt das Fenster (Wunsch des Nutzers 22.12.2026: sonst zu groß); „Alle anzeigen“ klappt auf
	fensterAlle  = 10 // aufgeklappt höchstens so viele auf einmal, das Mausrad blättert
	fensterWeite = 264
)

// Beschriftung der beiden Knöpfe am Patienten (gleich in symbol-linux.py und symbol-macos.js).
const (
	knopfT2med      = "In T2med öffnen"
	knopfPraxisherz = "In Praxisherz öffnen"
)

var anruferRe = regexp.MustCompile(`^[0-9a-f]{16}$`)

var geburtRe = regexp.MustCompile(`^(.+?)(?:, | · geb\. )(\d{2}\.\d{2}\.\d{4})$`)

// nameGeburt trennt „Muster, Erika, 01.02.1960“ bzw. „… · geb. 01.02.1960“: Gekürzt wird nur der Name, das Geburtsdatum bleibt immer lesbar.
func nameGeburt(s string) (name, geburt string) {
	if m := geburtRe.FindStringSubmatch(s); m != nil {
		return m[1], m[2]
	}
	return s, ""
}

// AnruferPatient: Patient zu einem Anrufer – nur der Name; gewählt wird über die Kennung des Eintrags, die Stelle in der Liste und den Prüfwert
// des Servers. Damit öffnet sich der angezeigte Patient, auch wenn sich das Verzeichnis inzwischen geändert hat.
type AnruferPatient struct {
	Name       string `json:"name"`
	T2med      bool   `json:"t2med"`      // „In T2med öffnen“ geht (Patientennummer vorhanden)
	Praxisherz bool   `json:"praxisherz"` // „In Praxisherz öffnen“ geht (nicht bei älterem Server)
	Pruef      string `json:"pruef"`
}

// Anrufer: eine Zeile „Letzte Anrufer“. Akten = Antwort älterer Server (Namen, nur für T2med), wird zu Patienten; nie Patientennummern.
type Anrufer struct {
	ID      string   `json:"id"`
	Zeit    string   `json:"zeit"`
	Name    string   `json:"name"`
	Text    string   `json:"text"`
	Ton     string   `json:"ton"` // gut | rot | grau
	Waehlen bool     `json:"waehlen"`
	Akten   []string `json:"akten,omitempty"`

	Patienten []AnruferPatient `json:"patienten"`
}

// TelAnschluss: das Telefon dieses PCs.
type TelAnschluss struct {
	Nummer   string `json:"nummer"`
	Name     string `json:"name"`
	Schlange string `json:"schlange"` // an | ab | …
}

// Schalten: Lässt sich das Telefon hier an der Warteschlange an- und abmelden? an = es nimmt gerade Anrufe an.
func (a *TelAnschluss) Schalten() (geht, an bool) {
	return a != nil && (a.Schlange == "an" || a.Schlange == "ab" || a.Schlange == "aus"), a != nil && a.Schlange == "an"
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
		z := Anrufer{ID: a.ID, Zeit: telText(a.Zeit, 12), Name: telText(a.Name, 60), Text: telText(a.Text, 40), Ton: a.Ton, Waehlen: a.Waehlen, Patienten: []AnruferPatient{}}
		if a.Patienten == nil { // älterer Server: nur die Akte in T2med
			for _, n := range a.Akten {
				z.Patienten = append(z.Patienten, AnruferPatient{Name: telText(n, 80), T2med: true})
			}
		}
		for _, p := range a.Patienten {
			if !anruferRe.MatchString(p.Pruef) {
				continue
			}
			z.Patienten = append(z.Patienten, AnruferPatient{Name: telText(p.Name, 80), T2med: p.T2med, Praxisherz: true, Pruef: p.Pruef})
		}
		if len(z.Patienten) > 3 {
			z.Patienten = z.Patienten[:3]
		}
		aus.Anrufer = append(aus.Anrufer, z)
	}
	return aus, nil
}

// telAuftrag: Rückruf, Akte (T2med) oder Praxisherz zu einem Eintrag der Liste, akte und praxisherz auch zum gerade klingelnden Anruf (nur die Kennung).
// Liefert bei „praxisherz“ und gegebenenfalls bei „waehlen“ einen Link für den Browser; wohin er führt, bestimmt der Server nach der Anmeldung.
func telAuftrag(cfg *Config, aktion, id string, nr int, pruef string, client *http.Client) (string, error) {
	if !anruferRe.MatchString(id) || (aktion != "waehlen" && aktion != "akte" && aktion != "praxisherz") || nr < 0 || nr >= AnrufMax || (pruef != "" && !anruferRe.MatchString(pruef)) {
		return "", errors.New("unbekannter Eintrag")
	}
	daten := map[string]any{"action": aktion, "id": id, "nr": nr}
	if pruef != "" {
		daten["pruef"] = pruef
	}
	link, err := telErgebnis(cfg, daten, client)
	if err == nil && link == "" && aktion == "praxisherz" {
		err = errors.New("Praxisherz lässt sich gerade nicht öffnen")
	}
	return link, err
}

// telFehlertext: der Grund ohne die Vorsätze für das Protokoll.
func telFehlertext(err error) string {
	s := strings.TrimPrefix(strings.TrimPrefix(err.Error(), "Telefon-Link: "), "Telefon: ")
	return kuerzen(strings.TrimPrefix(s, "der Server lehnt ab: "), 200)
}

// telSchlange: das Telefon dieses PCs an der Warteschlange an- oder abmelden.
func telSchlange(cfg *Config, an bool, client *http.Client) error {
	_, err := telErgebnis(cfg, map[string]any{"action": "schlange", "an": an}, client)
	return err
}

// telLeitung: Annehmen, Ablehnen oder Auflegen am Tischtelefon dieses Platzes – nur der gerade angezeigte Anruf (Kennung aus anruf.json).
func telLeitung(cfg *Config, was, id string, client *http.Client) error {
	if !anrufKennungRe.MatchString(id) || (was != "annehmen" && was != "ablehnen" && was != "auflegen") {
		return errors.New("unbekannter Eintrag")
	}
	_, err := telErgebnis(cfg, map[string]any{"action": "telefon", "was": was, "id": id}, client)
	return err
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
	Pruef      string // Prüfwert des Patienten (akte, praxisherz)
	Titel      string // was der Klick tut: steht unten, solange die Maus darauf zeigt
}

// Fenster: alles, was es zeigt. Namen und Nummern darin leert das Fenster beim Schließen (Leeren).
type Fenster struct {
	Ansicht  Ansicht
	Telefon  bool // der Server hat ein Telefon-Modul
	Details  bool
	Alle     bool      // Liste der Anrufer aufgeklappt
	Stand    *TelStand // nil = noch nicht geholt
	Such     string
	Gesucht  bool // die Antwort zu Such ist da
	Treffer  []Treffer
	Wahl     int     // gewählter Treffer (Pfeiltasten)
	Ab       int     // erste gezeigte Zeile (Mausrad)
	Platz    float64 // Höhe des Bildschirms in Punkten (0 = egal): passt nicht alles, zeigt das Fenster weniger Anrufer
	zahl     int
	Namen    string // Kennung des Eintrags, dessen Patienten aufgeklappt sind
	Meldung  string
	Zeigt    string   // Titel des Knopfs unter der Maus
	Schaltet bool     // Warteschlange wird gerade umgeschaltet
	Ton      TonStand // Telefon im Agent (ton.go)
	Geraet   string   // aufgeklappte Auswahl: mik | hoer | kling
}

// tonArten: Auswahl von Mikrofon, Lautsprecher und Klingeln unter „Details“. Gleiche Worte in symbol-linux.py und symbol-macos.js.
var tonArten = [][2]string{{"mik", "Mikrofon"}, {"hoer", "Lautsprecher"}, {"kling", "Klingeln"}}

const tonSystem = "wie im System"

// TonAuswahl: Geräte zu einer Zeile (erstes = Standardgerät des Systems) und das gewählte; fehlt es gerade, steht es trotzdem da.
func (g *TonGeraete) TonAuswahl(was string) (liste []string, wahl string) {
	w := g.Wahl
	wahl = *w.feld(was)
	liste = append(liste, "")
	if was == "mik" {
		liste = append(liste, g.Mik...)
	} else {
		liste = append(liste, g.Hoer...)
	}
	for _, n := range liste {
		if n == wahl {
			return liste, wahl
		}
	}
	return append(liste, wahl), wahl
}

func (f *Fenster) Leeren() {
	f.Stand, f.Treffer, f.Such, f.Gesucht, f.Wahl, f.Ab, f.Namen, f.Meldung, f.Zeigt, f.Geraet, f.Details, f.Alle, f.Schaltet = nil, nil, "", false, 0, 0, "", "", "", "", false, false, false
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

// NamenZeigen: Klick auf „2 ▾“ klappt die Patienten zu dieser Nummer auf oder zu.
func (f *Fenster) NamenZeigen(id string) {
	if f.Namen == id {
		id = ""
	}
	f.Namen = id
}

// StandSetzen: neue Liste vom Server. Haben sich die Namen am aufgeklappten Eintrag geändert, klappt er zu (sonst träfe der Klick einen anderen).
func (f *Fenster) StandSetzen(neu *TelStand) {
	namen := func(s *TelStand) string {
		if s != nil {
			for _, a := range s.Anrufer {
				if a.ID == f.Namen {
					return fmt.Sprint(a.Patienten)
				}
			}
		}
		return ""
	}
	if f.Namen != "" && namen(f.Stand) != namen(neu) {
		f.Namen = ""
	}
	f.Stand = neu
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

// TelefonText: „Empfang 1 · Warteschlange“ (daneben steht der Schalter) oder warum es keinen gibt.
func (s *TelStand) TelefonText() string {
	if s == nil || s.Alt {
		return ""
	}
	if s.Telefon == nil {
		if !s.An {
			return "Letzte Anrufer sind an diesem PC aus"
		}
		return "Diesem PC ist kein Telefon zugeordnet"
	}
	t := "Telefon " + s.Telefon.Nummer
	if s.Telefon.Name != "" {
		t = s.Telefon.Name
	}
	if geht, _ := s.Telefon.Schalten(); geht {
		return t + " · Warteschlange"
	}
	if s.Telefon.Schlange == "getrennt" {
		t += " · nicht verbunden"
	}
	return t
}

// Farben aus den Farbstufen der Basis (core.css).
const (
	fDunkel    = 0x1d3b36
	fGrau      = 0x5c6e69
	fGruen     = 0x12695d
	fWeiss     = 0xffffff
	fLinie     = 0xe5ebe8
	fRot       = 0x993d2b
	fGelbText  = 0x6b4d00
	fRand      = 0xc9d6d2
	fHell      = 0xeef4f1
	fHerzRot   = 0xc0392b
	fHerzGruen = 0x2e9a6b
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
	if f.Alle && !f.Details {
		f.zahl = fensterAlle
	}
	for {
		t, h := f.bauen()
		if f.Platz == 0 || h <= f.Platz || f.zahl <= 1 {
			return t, h
		}
		f.zahl--
	}
}

// ersteZeile: Ab – außer der aufgeklappte Eintrag läge damit außerhalb (kleiner Bildschirm, neuer Anrufer oben): Er bleibt immer zu sehen.
func (f *Fenster) ersteZeile() int {
	if f.Namen != "" && f.Stand != nil {
		for i, a := range f.Stand.Anrufer {
			if a.ID == f.Namen && i < f.Ab {
				return i
			} else if a.ID == f.Namen && i >= f.Ab+f.zahl {
				return i - f.zahl + 1
			}
		}
	}
	return f.Ab
}

func (f *Fenster) bauen() ([]Teil, float64) {
	const b, rand = float64(fensterWeite), 12.0
	t := []Teil{}
	text := func(x, y, w, h float64, s string, gr float64, fett bool, farbe uint32, lage string) {
		t = append(t, Teil{Art: "text", X: x, Y: y, W: w, H: h, Text: s, Gr: gr, Fett: fett, Farbe: farbe, Lage: lage})
	}
	linie := func(y float64) { t = append(t, Teil{Art: "linie", X: 0, Y: y, W: b, H: 1, Farbe: fLinie}) }
	aktion := func(a, id string, nr int) { t[len(t)-1].Aktion, t[len(t)-1].ID, t[len(t)-1].Nr = a, id, nr }
	// Kopf: „Praxisherz“ (Klick öffnet die Startseite) und ein Punkt; Worte stehen nur dabei, wenn etwas nicht stimmt
	k := AnsichtKurz(f.Ansicht)
	text(rand, 0, 90, 30, "Praxisherz", 14, true, fDunkel, "links")
	aktion("oeffnen", "", 0)
	t[len(t)-1].Titel = "Praxisherz öffnen"
	if k.Farbe != Gruen {
		farbe := uint32(fGrau)
		switch k.Farbe {
		case Gelb:
			farbe = fGelbText
		case Rot:
			farbe = fRot
		case Blau:
			farbe = 0x1f4f82
		}
		text(106, 0, b-106-rand-16, 30, k.Text, 12, false, farbe, "rechts")
	}
	t = append(t, Teil{Art: "punkt", X: b - rand - 10, Y: 10, W: 10, H: 10, Farbe: punktFarbe(k.Farbe), Titel: k.Text})
	y := 30.0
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
		if z.Titel == sZeileTitel || z.Titel == agentZeileTitel {
			satz = z.Titel + " " + z.Wert
		}
		h := 10 + 16*float64(1+len([]rune(satz))/34)
		t = append(t, Teil{Art: "kasten", X: 0, Y: y, W: b, H: h, Farbe: grund}, Teil{Art: "punkt", X: rand, Y: y + 9, W: 8, H: 8, Farbe: punktFarbe(z.Farbe)})
		t = append(t, Teil{Art: "text", X: rand + 15, Y: y + 5, W: b - 2*rand - 15, H: h - 5, Text: satz, Gr: 12, Farbe: schrift, Lage: "links", Umbruch: true})
		if z.Titel == "Alte Drucker" {
			aktion("alte", "", 0)
		}
		if z.Titel == sZeileTitel {
			aktion("zuordnung", "", 0)
		}
		if z.Titel == agentZeileTitel {
			aktion("agent", "", 0)
		}
		y += h + 1
	}
	if f.Feld() {
		if len(k.Zeilen) > 0 {
			y += 7
		}
		t = append(t, Teil{Art: "rahmen", X: 10, Y: y, W: b - 20 - 38, H: 32, Rund: 8, Farbe: fGruen, Gr: 1.5},
			Teil{Art: "feld", X: 19, Y: y + 7, W: b - 20 - 38 - 18, H: 19, Text: "Name oder Nummer", Gr: 14},
			Teil{Art: "kasten", X: b - 10 - 34, Y: y, W: 34, H: 32, Rund: 8, Farbe: fGruen},
			Teil{Art: "symbol", X: b - 10 - 34, Y: y, W: 34, H: 32, Text: "hoerer", Gr: 14, Farbe: fWeiss, Titel: "Wählen"})
		aktion("start", "", 0)
		y += 32 + 8
		y = f.liste(&t, y)
	}
	// Klappzeile: alle Anrufer, ganze Liste im Browser, Details
	linie(y)
	pfeil := "Details ▾"
	if f.Details {
		pfeil = "Details ▴"
	}
	if n := f.anrufer(); n > fensterZahl || n > f.zahl {
		if !f.Alle {
			text(rand, y, 80, 28, fmt.Sprintf("Alle %d ▾", n), 12, true, fGruen, "links")
			aktion("mehr", "", 0)
		} else {
			text(rand, y, 70, 28, "Weniger ▴", 12, true, fGruen, "links")
			aktion("mehr", "", 0)
			if n > f.zahl { // mehr, als hier Platz hat: das Mausrad blättert
				text(rand+76, y, 84, 28, "ganze Liste ›", 12, false, fGruen, "mitte")
				aktion("alle", "", 0)
				t[len(t)-1].Titel = "Mausrad blättert, Klick öffnet alle"
			}
		}
	}
	text(b-rand-66, y, 66, 28, pfeil, 12, false, fGrau, "rechts")
	aktion("details", "", 0)
	y += 28
	// Unterste Zeile: Telefon dieses PCs mit dem Schalter der Warteschlange; Meldungen und der Name des Knopfs unter der Maus stehen auch hier
	fuss, fett, geht, an := f.Ansicht.Unter, false, false, false
	if f.Telefon && f.Stand != nil {
		if s := f.Stand.TelefonText(); s != "" {
			fuss = s
			geht, an = f.Stand.Telefon.Schalten()
		}
	}
	breit := b - 2*rand
	rechts := b - rand // Lage der Symbole „dieser Rechner | Tischtelefon“
	if geht {
		breit -= 40
		rechts -= 40
	}
	geraete := f.geraete()
	breit -= 28 * float64(len(geraete))
	if len(geraete) > 0 { // wenig Platz: der Schalter sagt beim Darüberfahren, was er tut
		fuss = strings.TrimSuffix(fuss, " · Warteschlange")
	}
	if f.Ton.Grund != "" {
		fuss = f.Ton.Grund
	}
	switch {
	case f.Schaltet:
		fuss = "Wird umgeschaltet …"
	case f.Meldung != "":
		fuss, fett = f.Meldung, true
	case f.Zeigt != "":
		fuss = f.Zeigt
	}
	linie(y)
	h := 30.0
	if n := len([]rune(fuss)); (fett || (f.Ton.Grund != "" && fuss == f.Ton.Grund)) && float64(n) > breit/6.4 { // Fehlermeldungen brauchen mehr Zeilen: Grund und Abhilfe müssen zu lesen sein
		h = 14 + 16*float64(1+n/int(breit/7.4))
	}
	t = append(t, Teil{Art: "text", X: rand, Y: y + 1, W: breit, H: h - 1, Text: fuss, Gr: 12, Fett: fett, Farbe: fGrau, Lage: "links"})
	if h > 30 {
		t[len(t)-1].Umbruch, t[len(t)-1].Y, t[len(t)-1].H = true, y+7, h-8
	}
	for i, g := range geraete {
		k := Teil{Art: "symbol", X: rechts - 28*float64(len(geraete)-i) + 2, Y: y + (h-22)/2, W: 24, H: 22, Text: g.Text, Gr: 14, Farbe: 0x8a9b96, Titel: g.Titel, Aktion: "geraet", ID: g.ID}
		if g.Fett { // das aktive ist grün
			k.Farbe = fGruen
			t = append(t, Teil{Art: "kasten", X: k.X, Y: k.Y, W: k.W, H: k.H, Rund: 8, Farbe: 0xdcebe5})
		}
		t = append(t, k)
	}
	if geht {
		farbe, knopf := uint32(0x9aa5a2), b-rand-30
		titel := "An der Warteschlange anmelden"
		if an {
			farbe, knopf, titel = fGruen, b-rand-16, "Von der Warteschlange abmelden"
		}
		sy := y + (h-18)/2
		t = append(t, Teil{Art: "kasten", X: b - rand - 32, Y: sy, W: 32, H: 18, Rund: 9, Farbe: farbe, Titel: titel})
		aktion("schlange", "", 0)
		t = append(t, Teil{Art: "punkt", X: knopf, Y: sy + 2, W: 14, H: 14, Farbe: fWeiss})
	}
	y += h
	if !f.Details && !f.Feld() { // ohne Telefon bleiben die Knöpfe sichtbar – sonst wäre das Fenster fast leer
		y = f.knoepfe(&t, y, text, aktion)
	}
	if g := f.Ton.Geraete; f.Details && g != nil {
		for _, a := range tonArten {
			linie(y)
			liste, wahl := g.TonAuswahl(a[0])
			zeigt := func(n string) string {
				if n == "" {
					return tonSystem
				}
				return n
			}
			pfeil := " ▾"
			if f.Geraet == a[0] {
				pfeil = " ▴"
			}
			text(rand, y, 88, 28, a[1], 12, false, fDunkel, "links")
			t[len(t)-1].Aktion, t[len(t)-1].ID = "tonwahl", a[0]
			text(rand+88, y, b-2*rand-88, 28, kuerzen(zeigt(wahl), 24)+pfeil, 12, false, fGruen, "rechts")
			t[len(t)-1].Aktion, t[len(t)-1].ID, t[len(t)-1].Titel = "tonwahl", a[0], a[1]+" wählen"
			y += 28
			for n := 0; f.Geraet == a[0] && n < len(liste); n++ {
				haken := "    "
				if liste[n] == wahl {
					haken = "✓ "
				}
				text(rand+8, y, b-2*rand-8, 26, haken+kuerzen(zeigt(liste[n]), 32), 12, liste[n] == wahl, fDunkel, "links")
				t[len(t)-1].Aktion, t[len(t)-1].ID, t[len(t)-1].Pruef = "tongeraet", a[0], liste[n]
				t[len(t)-1].Titel = zeigt(liste[n]) // ungekürzt
				y += 26
			}
		}
	}
	if f.Details {
		linie(y)
		for _, z := range f.Ansicht.Zeilen {
			t = append(t, Teil{Art: "punkt", X: rand, Y: y + 9, W: 9, H: 9, Farbe: punktFarbe(z.Farbe)})
			text(rand+16, y, 118, 27, z.Titel, 12, false, fDunkel, "links")
			h := 28.0
			if (z.Farbe == Gruen || z.Farbe == Grau) && len([]rune(z.Wert)) <= 16 {
				text(rand+134, y, b-2*rand-134, 27, z.Wert, 12, false, fDunkel, "rechts")
			} else {
				zeilen := float64(1 + len([]rune(z.Wert))/34)
				farbe := uint32(fGelbText)
				if z.Farbe == Gruen || z.Farbe == Grau {
					farbe = fDunkel
				}
				t = append(t, Teil{Art: "text", X: rand + 16, Y: y + 23, W: b - 2*rand - 16, H: 16 * zeilen, Text: z.Wert, Gr: 12, Farbe: farbe, Lage: "links", Umbruch: true})
				h = 28 + 16*zeilen
			}
			y += h
			linie(y - 1)
		}
		for _, s := range []string{f.Ansicht.Unter, f.Ansicht.Fuss} {
			if s != "" {
				text(rand, y+2, b-2*rand, 18, s, 12, false, fGrau, "links")
				y += 18
			}
		}
		y = f.knoepfe(&t, y+6, text, aktion)
	}
	return t, y
}

// geraete: Womit wird telefoniert? Kopfhörer = dieser Rechner, Hörer = Tischtelefon (Fett = gerade aktiv).
func (f *Fenster) geraete() []Teil {
	s := f.Ton
	if !s.Moeglich {
		return nil
	}
	rechner := s.Aktiv == "rechner"
	titel := "An diesem Rechner telefonieren"
	if rechner {
		titel = "Dieser Rechner ist das Telefon"
		if s.Geraete != nil {
			titel = "Headset wählen"
		}
	}
	aus := []Teil{{Text: "kopfhoerer", ID: "rechner", Titel: titel, Fett: rechner}}
	if s.Tisch != "" {
		aus = append(aus, Teil{Text: "hoerer", ID: "tisch", Titel: "Tischtelefon " + s.Tisch, Fett: !rechner})
	} else if rechner {
		aus = append(aus, Teil{Text: "hoerer", ID: "tisch", Titel: "Hier nicht mehr telefonieren"})
	}
	return aus
}

func (f *Fenster) knoepfe(t *[]Teil, y float64, text func(x, y, w, h float64, s string, gr float64, fett bool, farbe uint32, lage string), aktion func(a, id string, nr int)) float64 {
	const breit = float64(fensterWeite) - 24
	knopf := func(x, w float64, s, a string, farbe, schrift uint32) {
		*t = append(*t, Teil{Art: "kasten", X: x, Y: y, W: w, H: 28, Rund: 8, Farbe: farbe})
		text(x, y, w, 28, s, 12, false, schrift, "mitte")
		aktion(a, "", 0)
	}
	knopf(12, breit, "Praxisherz öffnen", "oeffnen", fGruen, fWeiss)
	y += 34
	knopf(12, breit/2-3, "Drucker prüfen", "pruefen", fHell, 0x315f53)
	knopf(12+breit/2+3, breit/2-3, "Protokoll", "protokoll", fHell, 0x315f53)
	y += 28
	if len(f.Ansicht.Entfernen) > 0 {
		y += 6
		knopf(12, breit, "Alte Drucker entfernen …", "alte", 0xfff0ca, fGelbText)
		y += 28
	}
	return y + 12
}

// anrufer: so viele Einträge hat die Liste, die gerade zu sehen ist (0 = Suche, ausgeschaltet oder noch nicht geholt).
func (f *Fenster) anrufer() int {
	if !f.Feld() || f.suchtText() || f.Stand == nil || f.Stand.Alt || !f.Stand.An {
		return 0
	}
	return len(f.Stand.Anrufer)
}

// liste: Treffer der Suche oder die letzten Anrufer.
func (f *Fenster) liste(t *[]Teil, y float64) float64 {
	const b, rand, zeile = float64(fensterWeite), 12.0, 40.0
	text := func(x, y, w, h float64, s string, gr float64, fett bool, farbe uint32, lage string) {
		*t = append(*t, Teil{Art: "text", X: x, Y: y, W: w, H: h, Text: s, Gr: gr, Fett: fett, Farbe: farbe, Lage: lage})
	}
	linie := func(y float64) { *t = append(*t, Teil{Art: "linie", X: 0, Y: y, W: b, H: 1, Farbe: fLinie}) }
	satz := func(s string) {
		linie(y)
		h := 30.0
		if len([]rune(s)) > 38 {
			h = 44
		}
		*t = append(*t, Teil{Art: "text", X: rand, Y: y + 7, W: b - 2*rand, H: h - 8, Text: s, Gr: 12, Farbe: fGrau, Lage: "links", Umbruch: true})
		y += h
	}
	// Runde Knöpfe rechts, von rechts gezählt: 0 Hörer, 1 Praxisherz, 2 T2med – jeder immer an derselben Stelle
	rund := func(stelle int, y, gr float64, grund uint32, symbol string, farbe uint32, titel, a, id string, nr int, pruef string) {
		x := b - 10 - gr - float64(stelle)*31
		*t = append(*t, Teil{Art: "kasten", X: x, Y: y, W: gr, H: gr, Rund: gr / 2, Farbe: grund},
			Teil{Art: "symbol", X: x, Y: y, W: gr, H: gr, Text: symbol, Gr: 14, Farbe: farbe, Titel: titel, Aktion: a, ID: id, Nr: nr, Pruef: pruef})
	}
	herzen := func(y, gr float64, grund uint32, stelle int, id string, nr int, p AnruferPatient) {
		if p.T2med {
			rund(stelle+1, y, gr, grund, "herz", fHerzRot, knopfT2med, "akte", id, nr, p.Pruef)
		}
		if p.Praxisherz {
			rund(stelle, y, gr, grund, "herz", fHerzGruen, knopfPraxisherz, "praxisherz", id, nr, p.Pruef)
		}
	}
	if f.suchtText() {
		_, istNummer := nummerAusText(f.Such)
		for i, tr := range f.Treffer {
			if istNummer && i > 0 {
				break
			}
			if i == f.Wahl && !istNummer {
				*t = append(*t, Teil{Art: "kasten", X: 0, Y: y, W: b, H: zeile, Farbe: fHell})
			}
			linie(y)
			text(rand, y+3, b-2*rand-34, 19, tr.Name, 13, true, fDunkel, "links")
			zusatz := tr.Nummer
			if tr.Art != "" {
				zusatz += " · " + tr.Art
			}
			text(rand, y+20, b-2*rand-34, 17, zusatz, 12, false, fGrau, "links")
			rund(0, y+6, 27, fHell, "hoerer", fGruen, "Anrufen", "treffer", "", i, "")
			y += zeile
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
			text(rand, y, b-2*rand, 30, "In Praxisherz suchen ›", 12, true, fGruen, "links")
			(*t)[len(*t)-1].Aktion = "suchen"
			y += 30
		}
		return y
	}
	if f.Stand == nil {
		satz("Lädt …")
		return y
	}
	if f.Stand.Alt || !f.Stand.An {
		return y
	}
	if len(f.Stand.Anrufer) == 0 {
		satz("Heute hat noch niemand angerufen.")
		return y
	}
	ab := f.ersteZeile()
	for i := ab; i < len(f.Stand.Anrufer) && i < ab+f.zahl; i++ {
		a := f.Stand.Anrufer[i]
		linie(y)
		// Der Anrufer selbst ist der Patient: Herzen gleich in seiner Zeile. Sonst (Pflegeheim, mehrere mit derselben Nummer) steht der Name darunter.
		selbst := false
		if len(a.Patienten) == 1 {
			name, _ := nameGeburt(a.Patienten[0].Name)
			selbst = name == a.Name
		}
		breit := b - rand - 10 - 6
		if a.Waehlen {
			rund(0, y+6, 27, fHell, "hoerer", 0x315f53, "Zurückrufen", "zurueck", a.ID, 0, "")
			breit -= 31
		}
		if selbst {
			herzen(y+6, 27, fHell, 1, a.ID, 0, a.Patienten[0])
			breit = b - rand - 10 - 6 - 3*31
		}
		mehrere := len(a.Patienten) > 1
		if mehrere {
			pfeil := " ▾"
			if f.Namen == a.ID {
				pfeil = " ▴"
			}
			x := b - 10 - 31 - 36
			*t = append(*t, Teil{Art: "rahmen", X: x, Y: y + 8, W: 36, H: 24, Rund: 12, Farbe: fRand})
			text(x, y+8, 36, 24, strconv.Itoa(len(a.Patienten))+pfeil, 12, true, fGruen, "mitte")
			k := &(*t)[len(*t)-1]
			k.Aktion, k.ID, k.Titel = "namen", a.ID, strconv.Itoa(len(a.Patienten))+" Patienten mit dieser Nummer"
			breit = x - rand - 6
		}
		text(rand, y+3, breit, 19, a.Name, 13, true, fDunkel, "links")
		farbe := uint32(fGrau)
		if a.Ton == "rot" {
			farbe = fRot
		}
		text(rand, y+20, breit, 17, a.Zeit+" · "+a.Text, 12, false, farbe, "links")
		y += zeile
		if selbst || (mehrere && f.Namen != a.ID) {
			continue
		}
		for nr, p := range a.Patienten {
			*t = append(*t, Teil{Art: "kasten", X: 0, Y: y, W: b, H: 30, Farbe: fHell})
			name, geburt := nameGeburt(p.Name)
			breit := b - 20 - 10 - 2*31
			if geburt != "" {
				text(b-10-2*31-66, y, 64, 30, geburt, 12, false, fGrau, "rechts")
				breit -= 68
			}
			text(20, y, breit, 30, name, 12, false, 0x315f53, "links")
			(*t)[len(*t)-1].Titel = p.Name
			herzen(y+2, 26, fWeiss, 0, a.ID, nr, p)
			y += 30
		}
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

// TitelAuf: Was tut der Knopf an dieser Stelle? ” = nichts oder selbsterklärend.
func TitelAuf(teile []Teil, x, y float64) string {
	for i := len(teile) - 1; i >= 0; i-- {
		if t := &teile[i]; t.Titel != "" && x >= t.X && x <= t.X+t.W && y >= t.Y && y <= t.Y+t.H {
			return t.Titel
		}
	}
	return ""
}

// schwebeFarbe: Farbe eines Knopfs, solange die Maus darauf steht: Helles wird sichtbar grün, Kräftiges etwas dunkler.
func schwebeFarbe(c uint32) uint32 {
	r, g, b := c>>16&0xFF, c>>8&0xFF, c&0xFF
	if r+g+b > 600 {
		return 0xbfe0d2 // --gruen-4 der Basis
	}
	return r*4/5<<16 | g*4/5<<8 | b*4/5
}

// Schwebt: Teile fürs Zeichnen, der Knopf unter der Maus hervorgehoben (die Liste für Klicks bleibt unverändert); nr = seine Stelle, -1 = keiner.
func Schwebt(teile []Teil, x, y float64) ([]Teil, int) {
	k := TrefferAuf(teile, x, y)
	if k == nil {
		return teile, -1
	}
	nr := 0
	for i := range teile {
		if &teile[i] == k {
			nr = i
		}
	}
	aus := append([]Teil{}, teile...)
	if k.Art == "kasten" { // Schalter der Warteschlange
		aus[nr].Farbe = schwebeFarbe(k.Farbe)
		return aus, nr
	}
	if nr > 0 { // Fläche oder Rand genau dahinter: runder Knopf, Knopf mit Worten, „2 ▾“
		if v := teile[nr-1]; (v.Art == "kasten" || v.Art == "rahmen") && v.X == k.X && v.Y == k.Y && v.W == k.W && v.H == k.H {
			if v.Art == "rahmen" {
				aus[nr-1].Art, aus[nr-1].Farbe = "kasten", schwebeFarbe(fWeiss)
			} else {
				aus[nr-1].Farbe = schwebeFarbe(v.Farbe)
			}
			return aus, nr
		}
	}
	// Nur Schrift oder Zeichen: eine Fläche dahinter
	f := Teil{Art: "kasten", X: k.X, Y: k.Y, W: k.W, H: k.H, Rund: 8, Farbe: 0xe5f3ed}
	if k.Art == "text" && !k.Umbruch {
		f.Y, f.H = k.Y+3, k.H-6
		f.X, f.W = k.X-6, k.W+12
	}
	return append(aus[:nr:nr], append([]Teil{f}, aus[nr:]...)...), nr
}

// ---- Weg der Skripte (Linux, macOS): praxisherz-starter --telefon <was> -------------------------------------------------------------

// telSkript beantwortet eine Anfrage des Symbols als JSON {ok, text, …}. Suchtexte und Nummern kommen über die Standardeingabe.
func telSkript(ordner string, args []string, eingabe io.Reader, oeffnen func(*Config, string) error, client *http.Client) map[string]any {
	fehler := func(err error) map[string]any {
		return map[string]any{"ok": false, "text": telFehlertext(err)}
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
		geht, an := s.Telefon.Schalten()
		return map[string]any{"ok": true, "an": s.An && s.Telefon != nil, "feld": f.Feld(), "fuss": s.TelefonText(), "schalter": geht, "schlange": an, "anrufer": s.Anrufer}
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
		if da, err := tonWaehlen(n, ""); da { // dieser Rechner telefoniert selbst (ton.go)
			return gewaehlt("", err)
		}
		return gewaehlt(telSenden(cfg, n, client))
	case "schlange": // Warteschlange: an | ab
		if len(args) != 2 || (args[1] != "an" && args[1] != "ab") {
			return fehler(errors.New("unbekannter Aufruf"))
		}
		if err := telSchlange(cfg, args[1] == "an", client); err != nil {
			return fehler(err)
		}
		return map[string]any{"ok": true, "text": ""}
	case "zurueck", "akte", "praxisherz":
		if len(args) < 2 {
			return fehler(errors.New("unbekannter Eintrag"))
		}
		nr := 0
		if len(args) > 2 {
			if nr, err = strconv.Atoi(args[2]); err != nil {
				return fehler(errors.New("unbekannter Eintrag"))
			}
		}
		pruef := ""
		if len(args) > 3 {
			pruef = args[3]
		}
		if args[0] == "akte" {
			if _, err := telAuftrag(cfg, "akte", args[1], nr, pruef, client); err != nil {
				return fehler(err)
			}
			return map[string]any{"ok": true, "text": ""}
		}
		if args[0] == "praxisherz" { // Eintrag der Liste oder gerade klingelnder Anruf (Fenster „Anruf“)
			return gewaehlt(telAuftrag(cfg, "praxisherz", args[1], nr, pruef, client))
		}
		if da, err := tonWaehlen("", args[1]); da {
			return gewaehlt("", err)
		}
		return gewaehlt(telAuftrag(cfg, "waehlen", args[1], 0, "", client))
	case "ton": // Telefonieren im Agent (ton_skript.go)
		a, err := tonSkript(args[1:], eingabe)
		if err != nil {
			return fehler(err)
		}
		return a
	case "telefon": // Fenster „Anruf“: <Kennung> <annehmen|ablehnen|auflegen>
		if len(args) != 3 {
			return fehler(errors.New("unbekannter Eintrag"))
		}
		if err := telLeitung(cfg, args[2], args[1], client); err != nil {
			return fehler(err)
		}
		return map[string]any{"ok": true, "text": ""}
	case "suchen":
		_ = oeffnen(cfg, sucheLink(cfg, lesen()))
		return map[string]any{"ok": true, "text": ""}
	}
	return fehler(errors.New("unbekannter Aufruf"))
}
