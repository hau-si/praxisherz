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
		s.Marke = ""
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
