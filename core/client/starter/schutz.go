package main

import (
	"encoding/json"
	"errors"
	"fmt"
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
}

const (
	schutzFrageZeit   = 12 * time.Second
	schutzMeldungZeit = 20 * time.Second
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
	if !erlaubt || a.Wartet {
		return ""
	}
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

// SchutzFlaeche: Lage einer Schaltfläche im Fenster (Bildpunkte).
type SchutzFlaeche struct {
	SchutzKnopf
	X, Y, W, H int32
}

// schutzFlaechen legt die Schaltflächen nebeneinander mittig an den unteren Rand des Hauptbildschirms (ox, oy, w, h im Fenster);
// massstab = Bildpunkte je Einheit (1 bei 96 dpi). Passen sie nicht, werden sie schmaler.
func schutzFlaechen(knoepfe []SchutzKnopf, ox, oy, w, h int32, massstab float64) []SchutzFlaeche {
	n := int32(len(knoepfe))
	if n == 0 || w <= 0 || h <= 0 {
		return nil
	}
	if massstab <= 0 {
		massstab = 1
	}
	px := func(v float64) int32 { return int32(v*massstab + 0.5) }
	breit, hoch, abstand := px(210), px(48), px(16)
	if gesamt := n*breit + (n-1)*abstand; gesamt > w-2*abstand {
		breit = (w - 2*abstand - (n-1)*abstand) / n
	}
	links := ox + (w-(n*breit+(n-1)*abstand))/2
	oben := oy + h - px(150)
	out := make([]SchutzFlaeche, 0, n)
	for i, k := range knoepfe {
		out = append(out, SchutzFlaeche{k, links + int32(i)*(breit+abstand), oben, breit, hoch})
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
