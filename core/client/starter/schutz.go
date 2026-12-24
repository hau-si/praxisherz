package main

import (
	"encoding/json"
	"errors"
	"fmt"
	"math"
	"net/http"
	"os"
	"path/filepath"
	"regexp"
	"strings"
	"time"
	"unicode"
)

// Sichtschutz: Wird die Mitarbeiterkarte abgenommen, deckt das Symbol-Programm (--tray, läuft als angemeldeter Benutzer) alle
// Bildschirme mit einer ruhigen Seite ab. Windows bleibt angemeldet, die Programme laufen weiter. Die Seite verschwindet, sobald
// der Agent eine Karte anerkannt hat – oder nach Anmeldename und Passwort, die der Server prüft.
//
// Der Agent (Dienst) schreibt dafür sichtschutz.json in den Datenordner; das Symbol-Programm liest sie zweimal je Sekunde.
// Das ist ein Schutz vor Blicken und schnellem Zugriff, kein Ersatz für die Windows-Sperre (Strg+Alt+Entf lässt sich nicht
// abfangen). Dieser Teil ist reine Logik und getestet; das Fenster selbst steht in schutz_windows.go.

// Sichtschutz: Inhalt von sichtschutz.json (für alle Benutzer lesbar; die Marke weist nur den PC aus, kein Geheimnis einer Person).
type Sichtschutz struct {
	An       bool   `json:"an"`
	Aussehen string `json:"aussehen,omitempty"` // "a" schwarz mit Uhrzeit, "c" Praxisfarbe mit Praxisname
	Marke    string `json:"marke,omitempty"`
	Praxis   string `json:"praxis,omitempty"`
	Platz    string `json:"platz,omitempty"`
	Seit     int64  `json:"seit,omitempty"`
	// Knoepfe: Schaltflächen „Abmelden“ und „Herunterfahren“ (je PC einstellbar, Vorgabe aus).
	Knoepfe bool `json:"knoepfe,omitempty"`
	// Stempel: Schaltflächen „Pause beginnen“ und „Ausstempeln“ (Modul Personal; braucht die Marke).
	Stempel bool `json:"stempel,omitempty"`
}

const sichtschutzDatei = "sichtschutz.json"

var schutzMarkeRe = regexp.MustCompile(`^[0-9a-f]{32}$`)

// sichtschutzSchreiben: v = nil nimmt den Sichtschutz weg.
func sichtschutzSchreiben(ordner string, v *SchutzVorgabe, platz string, jetzt time.Time) error {
	s := Sichtschutz{}
	if v != nil {
		s = Sichtschutz{An: true, Aussehen: "a", Praxis: kuerzen(einzeilig(v.Praxis), 80), Platz: kuerzen(einzeilig(platz), 40), Seit: jetzt.Unix()}
		if v.Aussehen == "c" {
			s.Aussehen = "c"
		}
		if schutzMarkeRe.MatchString(v.Marke) {
			s.Marke = v.Marke
		}
		s.Knoepfe, s.Stempel = v.Knoepfe, v.Stempel && s.Marke != ""
	}
	data, _ := json.Marshal(s)
	return schreibeAtomar(filepath.Join(ordner, sichtschutzDatei), data, 0o644)
}

// SichtschutzLesen: fehlende oder kaputte Datei = kein Sichtschutz.
func SichtschutzLesen(ordner string) Sichtschutz {
	var s Sichtschutz
	b, err := os.ReadFile(filepath.Join(ordner, sichtschutzDatei))
	if err != nil || json.Unmarshal(b, &s) != nil || !s.An {
		return Sichtschutz{}
	}
	if s.Aussehen != "c" {
		s.Aussehen = "a"
	}
	if !schutzMarkeRe.MatchString(s.Marke) {
		s.Marke, s.Stempel = "", false
	}
	s.Praxis, s.Platz = kuerzen(einzeilig(s.Praxis), 80), kuerzen(einzeilig(s.Platz), 40)
	return s
}

func einzeilig(s string) string {
	return strings.TrimSpace(strings.Map(func(r rune) rune {
		if unicode.IsControl(r) {
			return ' '
		}
		return r
	}, s))
}

// SchutzTexte: was die ruhige Seite zeigt.
type SchutzTexte struct {
	Uhr, Datum, Kopf, Zeile, Hinweis string
}

var (
	wochentage = [...]string{"Sonntag", "Montag", "Dienstag", "Mittwoch", "Donnerstag", "Freitag", "Samstag"}
	monate     = [...]string{"Januar", "Februar", "März", "April", "Mai", "Juni", "Juli", "August", "September", "Oktober", "November", "Dezember"}
)

func schutzTexte(s Sichtschutz, jetzt time.Time) SchutzTexte {
	t := SchutzTexte{
		Uhr:     jetzt.Format("15:04"),
		Datum:   fmt.Sprintf("%s, %d. %s", wochentage[jetzt.Weekday()], jetzt.Day(), monate[jetzt.Month()-1]),
		Kopf:    "Praxisherz",
		Zeile:   "Karte auf den Leser legen",
		Hinweis: "Ohne Karte anmelden: beliebige Taste drücken",
	}
	if s.Platz != "" {
		t.Kopf += " · " + s.Platz
	}
	if s.Aussehen == "c" {
		t.Kopf = s.Praxis
		if t.Kopf == "" {
			t.Kopf = "Praxisherz"
		}
		t.Zeile = "Einen Moment bitte – wir sind gleich für Sie da."
		t.Hinweis = "Team: Karte auflegen oder beliebige Taste zum Anmelden"
	}
	if s.Marke == "" {
		t.Hinweis = "" // ohne Marke kann der Server keine Anmeldung mit Passwort annehmen
	}
	return t
}

// SchutzEingabe: das Anmeldefeld der Seite (zweiter Weg ohne Karte). Tasten kommen als Zeichen aus der Nachrichtenschleife.
type SchutzEingabe struct {
	Offen    bool
	Feld     int // 0 Anmeldename, 1 Passwort
	Name     []rune
	Passwort []rune
	Meldung  string
	Wartet   bool // Anfrage an den Server läuft
	Zuletzt  time.Time
}

const (
	schutzNameMax     = 60
	schutzPasswortMax = 200
	// schutzRuhe: so lange ohne Taste bleibt das Anmeldefeld stehen, dann wieder die ruhige Seite (Eingaben gelöscht).
	schutzRuhe = 30 * time.Second
)

// Zeichen verarbeitet eine Taste; true = jetzt beim Server prüfen.
func (e *SchutzEingabe) Zeichen(r rune, jetzt time.Time) bool {
	if e.Wartet {
		return false
	}
	e.Zuletzt = jetzt
	if !e.Offen {
		if r == 27 {
			return false
		}
		*e = SchutzEingabe{Offen: true, Zuletzt: jetzt}
		if r == '\r' || r == '\t' || r == ' ' || r == '\b' || unicode.IsControl(r) {
			return false // die Taste, die das Feld öffnet, zählt nur als Zeichen, wenn sie eines ist
		}
	}
	feld, max := &e.Name, schutzNameMax
	if e.Feld == 1 {
		feld, max = &e.Passwort, schutzPasswortMax
	}
	switch {
	case r == 27: // Esc: zurück zur ruhigen Seite
		e.Schliessen()
	case r == '\t':
		e.Feld = 1 - e.Feld
	case r == '\b':
		if n := len(*feld); n > 0 {
			*feld = (*feld)[:n-1]
		}
	case r == '\r':
		if e.Feld == 0 {
			e.Feld = 1
			return false
		}
		if len(e.Name) == 0 || len(e.Passwort) == 0 {
			e.Meldung = "Bitte Anmeldename und Passwort eingeben."
			return false
		}
		e.Wartet, e.Meldung = true, "Wird geprüft …"
		return true
	case unicode.IsControl(r):
	default:
		if len(*feld) < max {
			*feld = append(*feld, r)
			e.Meldung = ""
		}
	}
	return false
}

// Schliessen: zurück zur ruhigen Seite; Eingaben werden überschrieben und verworfen.
func (e *SchutzEingabe) Schliessen() {
	for i := range e.Passwort {
		e.Passwort[i] = 0
	}
	*e = SchutzEingabe{}
}

// Ablauf: nach schutzRuhe ohne Taste zurück zur ruhigen Seite. true = Ansicht hat sich geändert.
func (e *SchutzEingabe) Ablauf(jetzt time.Time) bool {
	if !e.Offen || e.Wartet || jetzt.Sub(e.Zuletzt) < schutzRuhe {
		return false
	}
	e.Schliessen()
	return true
}

// Ergebnis der Prüfung beim Server: nil = Sichtschutz aufheben.
func (e *SchutzEingabe) Ergebnis(err error, jetzt time.Time) {
	e.Wartet, e.Zuletzt = false, jetzt
	for i := range e.Passwort {
		e.Passwort[i] = 0
	}
	e.Passwort = nil
	if err == nil {
		e.Schliessen()
		return
	}
	e.Feld, e.Meldung = 1, kuerzen(strings.TrimPrefix(err.Error(), "Server: "), 120)
}

// Punkte: Passwort als Punkte.
func (e *SchutzEingabe) Punkte() string { return strings.Repeat("•", len(e.Passwort)) }

// schutzPruefen fragt den Server, ob Anmeldename und Passwort stimmen (POST /agent/sichtschutz, mit der Marke des PCs).
// Das Passwort geht nur an den Server (Zertifikat wie beim Starter geprüft) und wird nirgends abgelegt.
func schutzPruefen(client *http.Client, serverURL, marke, name, passwort string) error {
	if marke == "" {
		return errors.New("Hier nicht möglich. Bitte die Karte auflegen.")
	}
	body, _ := json.Marshal(map[string]string{"marke": marke, "login": name, "passwort": passwort})
	var r struct {
		Ok bool `json:"ok"`
	}
	if err := anfrage(client, http.MethodPost, serverURL+"/agent/sichtschutz", "", body, &r); err != nil {
		return err
	}
	if !r.Ok {
		return errors.New("Anmeldung nicht möglich.")
	}
	return nil
}

// ---- Schaltflächen der ruhigen Seite --------------------------------------------------------------------------------------
// „Pause beginnen“ und „Ausstempeln“ (Modul Personal, gelten für die zuletzt anerkannte Karte dieses PCs) wirken sofort;
// „Abmelden“ und „Herunterfahren“ (Windows) erst nach einer Rückfrage, die nach schutzFrageZeit von selbst verschwindet.

// SchutzKnopf: eine Schaltfläche. ID: pause | geht | abmelden | aus | ja | nein.
type SchutzKnopf struct {
	ID, Text string
}

// SchutzAktion: Zustand der Schaltflächen, solange der Sichtschutz liegt.
type SchutzAktion struct {
	Frage      string // "" | abmelden | aus: Rückfrage steht
	FrageBis   time.Time
	Meldung    string
	MeldungBis time.Time
	Wartet     bool            // Anfrage an den Server läuft (Stempeln)
	Erledigt   map[string]bool // pause, geht: schon gemerkt
	Ruhe       time.Time       // bis dahin zählt kein Klick (schutzKlickruhe)
}

const (
	schutzFrageZeit   = 12 * time.Second
	schutzMeldungZeit = 20 * time.Second
	// Nach jedem Wechsel liegen andere Knöpfe an derselben Stelle: Der zweite Klick eines Doppelklicks darf sie nicht treffen.
	schutzKlickruhe = 600 * time.Millisecond
)

// Knoepfe: was jetzt zu sehen ist (von links nach rechts).
func (a *SchutzAktion) Knoepfe(s Sichtschutz) []SchutzKnopf {
	switch a.Frage {
	case "abmelden":
		return []SchutzKnopf{{"ja", "Ja, abmelden"}, {"nein", "Abbrechen"}}
	case "aus":
		return []SchutzKnopf{{"ja", "Ja, herunterfahren"}, {"nein", "Abbrechen"}}
	}
	var k []SchutzKnopf
	if s.Stempel && s.Marke != "" && !a.Erledigt["geht"] {
		if !a.Erledigt["pause"] {
			k = append(k, SchutzKnopf{"pause", "Pause beginnen"})
		}
		k = append(k, SchutzKnopf{"geht", "Ausstempeln"})
	}
	if s.Knoepfe {
		k = append(k, SchutzKnopf{"abmelden", "Abmelden"}, SchutzKnopf{"aus", "Herunterfahren"})
	}
	return k
}

// Zeile: Text über den Schaltflächen (Rückfrage oder letzte Meldung).
func (a *SchutzAktion) Zeile() string {
	switch a.Frage {
	case "abmelden":
		return "Von Windows abmelden? Nicht gespeicherte Arbeit kann verloren gehen."
	case "aus":
		return "Diesen PC herunterfahren? Nicht gespeicherte Arbeit kann verloren gehen."
	}
	return a.Meldung
}

// Klick auf eine Schaltfläche. Liefert, was jetzt auszuführen ist: "" | pause | geht | abmelden | aus.
func (a *SchutzAktion) Klick(s Sichtschutz, id string, jetzt time.Time) string {
	erlaubt := false
	for _, k := range a.Knoepfe(s) {
		erlaubt = erlaubt || k.ID == id
	}
	if !erlaubt || a.Wartet || jetzt.Before(a.Ruhe) {
		return ""
	}
	a.Ruhe = jetzt.Add(schutzKlickruhe)
	switch id {
	case "abmelden", "aus":
		a.Frage, a.FrageBis, a.Meldung = id, jetzt.Add(schutzFrageZeit), ""
	case "nein":
		a.Frage = ""
	case "ja":
		was := a.Frage
		a.Frage = ""
		a.melden(map[string]string{"abmelden": "Windows wird abgemeldet …", "aus": "Der PC wird heruntergefahren …"}[was], jetzt)
		return was
	case "pause", "geht":
		a.Wartet = true
		a.melden("Einen Moment …", jetzt)
		return id
	}
	return ""
}

func (a *SchutzAktion) melden(text string, jetzt time.Time) {
	a.Meldung, a.MeldungBis = kuerzen(einzeilig(text), 120), jetzt.Add(schutzMeldungZeit)
}

// Ergebnis einer ausgeführten Aktion: zeit = Uhrzeit vom Server (Stempeln), err = nicht gelungen.
func (a *SchutzAktion) Ergebnis(was, zeit string, err error, jetzt time.Time) {
	if was == "pause" || was == "geht" {
		a.Wartet = false
	}
	if err != nil {
		a.melden(strings.TrimPrefix(err.Error(), "Server: "), jetzt)
		return
	}
	if was != "pause" && was != "geht" {
		return
	}
	if a.Erledigt == nil {
		a.Erledigt = map[string]bool{}
	}
	a.Erledigt[was] = true
	a.Ruhe = jetzt.Add(schutzKlickruhe) // die Kachel fällt weg, die übrigen rücken nach
	if !schutzUhrRe.MatchString(zeit) {
		zeit = jetzt.Format("15:04")
	}
	if was == "pause" {
		a.melden("Pause ab "+zeit+" Uhr gemerkt. Zum Weiterarbeiten die Karte auflegen.", jetzt)
	} else {
		a.melden("Ausstempeln um "+zeit+" Uhr gemerkt.", jetzt)
	}
}

var schutzUhrRe = regexp.MustCompile(`^[0-2][0-9]:[0-5][0-9]$`)

// Ablauf: Rückfrage und Meldung verschwinden von selbst. true = Ansicht hat sich geändert.
func (a *SchutzAktion) Ablauf(jetzt time.Time) bool {
	neu := false
	if a.Frage != "" && !jetzt.Before(a.FrageBis) {
		a.Frage, neu = "", true
	}
	if a.Meldung != "" && !a.Wartet && !jetzt.Before(a.MeldungBis) {
		a.Meldung, neu = "", true
	}
	return neu
}

// Aussehen der Schaltflächen (Wahl des Nutzers 23.12.2026: große Kacheln mit großem Symbol, jede in ihrer Farbe). Maße in Einheiten bei
// 100 % Skalierung, Striche im 24er-Raster mit runden Enden. Einzige Quelle: Windows zeichnet daraus selbst (schutzKachelBild), die
// Skripte für Linux und macOS bekommen dasselbe mit --schutz.
const (
	kachelBreit, kachelHoch    = 158, 118
	kachelRund, kachelRand     = 14, 2
	kachelSymbol, kachelOben   = 46, 20 // Symbol: Größe und Abstand vom oberen Rand
	kachelSchrift              = 18
	kachelLuecke, gruppeLuecke = 14, 50 // zwischen zwei Kacheln; zwischen Arbeitszeit und PC
	kachelUnten                = 84     // Unterkante über dem unteren Bildschirmrand (darunter steht der Hinweis)
	schutzHoehe                = 720    // so viele Einheiten braucht die ruhige Seite; ist der Bildschirm niedriger, wird alles kleiner
)

// SchutzKachel: Farbe 0xRRGGBB; Gruppe 1 Arbeitszeit, 2 PC. Striche: Linie {x1, y1, x2, y2, Dicke} oder Bogen {x, y, Radius, von, bis,
// Dicke} – Grad im Uhrzeigersinn, 0 = rechts.
type SchutzKachel struct {
	ID, Text string
	Farbe    uint32
	Gruppe   int
	Striche  [][]float64
}

var schutzKachelArt = map[string]SchutzKachel{
	"pause": {Farbe: 0xf2c14e, Gruppe: 1, Striche: [][]float64{{9, 5, 9, 19, 3}, {15, 5, 15, 19, 3}}},
	"geht": {Farbe: 0x4fc08d, Gruppe: 1, Striche: [][]float64{{11, 12, 8, 0, 360, 2}, {11, 7.5, 11, 12, 2}, {11, 12, 14, 14, 2},
		{17, 17.5, 19, 19.5, 2.4}, {19, 19.5, 22.5, 15.5, 2.4}}},
	"abmelden": {Farbe: 0x6db3f2, Gruppe: 2, Striche: [][]float64{{13, 4, 5, 4, 2}, {5, 4, 5, 20, 2}, {5, 20, 13, 20, 2},
		{10, 12, 21, 12, 2}, {17, 8, 21, 12, 2}, {21, 12, 17, 16, 2}}},
	"aus": {Farbe: 0xef6f6c, Gruppe: 2, Striche: [][]float64{{12, 3, 12, 12, 2}, {12, 12.2, 7.5, -46, 226, 2}}},
}

// schutzKacheln: die Schaltflächen der ruhigen Seite für die Skripte (Linux, macOS).
func schutzKacheln(s Sichtschutz) []SchutzKachel {
	var out []SchutzKachel
	for _, k := range (&SchutzAktion{}).Knoepfe(s) {
		a := schutzKachelArt[k.ID]
		a.ID, a.Text = k.ID, k.Text
		out = append(out, a)
	}
	return out
}

// mischen: anteil 0 = a, 1 = b (0xRRGGBB).
func mischen(a, b uint32, anteil float64) uint32 {
	var out uint32
	for i := 0; i < 24; i += 8 {
		x, y := float64(a>>i&0xFF), float64(b>>i&0xFF)
		out |= uint32(x+(y-x)*anteil+0.5) << i
	}
	return out
}

// schutzKnopfFarben: Rand (und Symbol) und Fläche auf dem Grund der Seite. Die Rückfrage trägt die Farbe ihrer Kachel; unter der Maus ist
// die Fläche heller als der Grund, sonst etwas dunkler.
func schutzKnopfFarben(id, frage string, grund uint32, maus bool) (rand, flaeche uint32) {
	if id == "ja" {
		id = frage
	}
	rand = 0xa9b5b1
	if a, da := schutzKachelArt[id]; da {
		rand = a.Farbe
	}
	if maus {
		return rand, mischen(grund, 0xffffff, .12)
	}
	return rand, mischen(grund, 0, .28)
}

// SchutzFlaeche: Lage einer Schaltfläche im Fenster (Bildpunkte). Einheit = Bildpunkte je Einheit der Maße oben.
type SchutzFlaeche struct {
	SchutzKnopf
	X, Y, W, H int32
	Einheit    float64
}

// schutzMass: Bildpunkte je Einheit der ruhigen Seite. Auf niedrigen Bildschirmen (z. B. 1920 × 1080 bei 200 %) kleiner als die Skalierung
// von Windows, damit sich Uhr, Texte und Schaltflächen nicht überdecken.
func schutzMass(h int32, skala float64) float64 {
	if skala <= 0 {
		skala = 1
	}
	if h > 0 {
		skala = min(skala, float64(h)/schutzHoehe)
	}
	return skala
}

// schutzFlaechen legt die Schaltflächen nebeneinander mittig an den unteren Rand des Hauptbildschirms (ox, oy, w, h im Fenster): Kacheln mit
// einer größeren Lücke zwischen Arbeitszeit und PC, bei einer Rückfrage zwei schlichte Knöpfe. massstab = Bildpunkte je Einheit
// (schutzMass). Passen sie nicht in die Breite, wird alles kleiner.
func schutzFlaechen(knoepfe []SchutzKnopf, ox, oy, w, h int32, massstab float64) []SchutzFlaeche {
	if len(knoepfe) == 0 || w <= 0 || h <= 0 {
		return nil
	}
	if massstab <= 0 {
		massstab = 1
	}
	breit, hoch, unten := 210.0, 48.0, 102.0
	if schutzKachelArt[knoepfe[0].ID].Gruppe > 0 {
		breit, hoch, unten = kachelBreit, kachelHoch, kachelUnten
	}
	luecken, gesamt := make([]float64, len(knoepfe)), breit*float64(len(knoepfe))
	for i := 1; i < len(knoepfe); i++ {
		luecken[i] = kachelLuecke
		if schutzKachelArt[knoepfe[i].ID].Gruppe != schutzKachelArt[knoepfe[i-1].ID].Gruppe && breit == kachelBreit {
			luecken[i] = gruppeLuecke
		}
		gesamt += luecken[i]
	}
	e := min(massstab, float64(w)/(gesamt+2*16))
	px := func(v float64) int32 { return int32(v*e + 0.5) }
	summe := px(breit) * int32(len(knoepfe))
	for _, l := range luecken {
		summe += px(l)
	}
	x, oben := ox+(w-summe)/2, oy+h-int32(unten*massstab+0.5)-px(hoch)
	out := make([]SchutzFlaeche, 0, len(knoepfe))
	for i, k := range knoepfe {
		x += px(luecken[i])
		out = append(out, SchutzFlaeche{k, x, oben, px(breit), px(hoch), e})
		x += px(breit)
	}
	return out
}

// schutzAbstand: Abstand des Punkts (x, y) von der Mittellinie eines Strichs.
func schutzAbstand(s []float64, x, y float64) float64 {
	if len(s) == 6 { // Bogen
		dx, dy := x-s[0], y-s[1]
		w := math.Mod(math.Atan2(dy, dx)*180/math.Pi-s[3]+720, 360)
		if w <= s[4]-s[3] {
			return math.Abs(math.Hypot(dx, dy) - s[2])
		}
		ende := func(grad float64) float64 {
			sin, cos := math.Sincos(grad * math.Pi / 180)
			return math.Hypot(dx-s[2]*cos, dy-s[2]*sin)
		}
		return min(ende(s[3]), ende(s[4]))
	}
	dx, dy := s[2]-s[0], s[3]-s[1]
	t := max(0, min(1, ((x-s[0])*dx+(y-s[1])*dy)/(dx*dx+dy*dy)))
	return math.Hypot(x-s[0]-t*dx, y-s[1]-t*dy)
}

// schutzKachelBild zeichnet eine Schaltfläche ohne Text (0xRRGGBB, zeilenweise von oben).
func schutzKachelBild(f SchutzFlaeche, grund, rand, flaeche uint32) []uint32 {
	return schutzKnopfBild(f, grund, rand, flaeche, flaeche, 0, SchutzBild{schutzKachelArt[f.ID].Striche, rand, kachelSymbol, float64(f.W)/2/f.Einheit - kachelSymbol/2, kachelOben})
}

// SchutzBild: Symbol auf einer Schaltfläche (Größe und Lage in Einheiten).
type SchutzBild struct {
	Striche              [][]float64
	Farbe                uint32
	Groesse, Links, Oben float64
}

// schutzKnopfBild rechnet mit glatten Kanten: Rand mit runden Ecken, Fläche (bis anteil der Breite in der Farbe voll) und Symbol. GDI kann
// Linien und Ecken nur gezackt; deshalb wird wie beim Symbol der Taskleiste selbst gerechnet.
func schutzKnopfBild(f SchutzFlaeche, grund, rand, flaeche, voll uint32, anteil float64, bild SchutzBild) []uint32 {
	b, h := float64(f.W), float64(f.H)
	// Abstand vom abgerundeten Rechteck, das innen um „ein“ kleiner ist (negativ = innen)
	kasten := func(x, y, ein float64) float64 {
		r := max(0, min(kachelRund*f.Einheit, h/2)-ein)
		qx, qy := math.Abs(x-b/2)-(b/2-ein-r), math.Abs(y-h/2)-(h/2-ein-r)
		return math.Hypot(max(qx, 0), max(qy, 0)) + min(max(qx, qy), 0) - r
	}
	deckt := func(abstand float64) float64 { return max(0, min(1, .5-abstand)) }
	dick := max(1, math.Round(kachelRand*f.Einheit))
	raster := bild.Groesse * f.Einheit / 24 // Bildpunkte je Rasterschritt
	links, oben := bild.Links*f.Einheit, bild.Oben*f.Einheit
	out := make([]uint32, int(f.W)*int(f.H))
	for zeile := 0; zeile < int(f.H); zeile++ {
		for spalte := 0; spalte < int(f.W); spalte++ {
			x, y := float64(spalte)+.5, float64(zeile)+.5
			c := mischen(grund, rand, deckt(kasten(x, y, 0)))
			innen := mischen(flaeche, voll, deckt(x-anteil*b))
			c = mischen(c, innen, deckt(kasten(x, y, dick)))
			if u, v := (x-links)/raster, (y-oben)/raster; u > 0 && u < 25 && v > 0 && v < 24 {
				nah := math.Inf(1)
				for _, s := range bild.Striche {
					nah = min(nah, schutzAbstand(s, u, v)-s[len(s)-1]/2)
				}
				c = mischen(c, bild.Farbe, deckt(nah*raster))
			}
			out[zeile*int(f.W)+spalte] = c
		}
	}
	return out
}

// schutzTreffer: welche Schaltfläche liegt unter dem Mauszeiger? "" = keine.
func schutzTreffer(fl []SchutzFlaeche, x, y int32) string {
	for _, f := range fl {
		if x >= f.X && x < f.X+f.W && y >= f.Y && y < f.Y+f.H {
			return f.ID
		}
	}
	return ""
}

// schutzStempeln merkt beim Server „Pause beginnen“ (pause) oder „Ausstempeln“ (geht) für die zuletzt anerkannte Karte dieses PCs
// vor (POST /agent/stempel, mit der Marke des PCs). Liefert die Uhrzeit des Servers.
func schutzStempeln(client *http.Client, serverURL, marke, art string) (string, error) {
	if marke == "" || (art != "pause" && art != "geht") {
		return "", errors.New("Hier nicht möglich.")
	}
	body, _ := json.Marshal(map[string]string{"marke": marke, "art": art})
	var r struct {
		Ok   bool   `json:"ok"`
		Zeit string `json:"zeit"`
	}
	if err := anfrage(client, http.MethodPost, serverURL+"/agent/stempel", "", body, &r); err != nil {
		return "", err
	}
	if !r.Ok {
		return "", errors.New("Stempeln nicht möglich.")
	}
	return r.Zeit, nil
}
