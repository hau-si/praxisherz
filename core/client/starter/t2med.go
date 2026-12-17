package main

import (
	"encoding/json"
	"fmt"
	"os"
	"path/filepath"
	"strings"
	"sync"
	"time"
	"unicode"
)

// Anmeldung in T2med mit der Mitarbeiterkarte (freiwillig, Vorgabe aus; Einstellung auf dem Server).
//
// Erkennt der Server die Karte und hat die Person sich heute mit Passwort angemeldet, schickt er mit der Antwort auf /agent/karte
// (eigene Verbindung mit Zertifikat) Benutzername und Passwort für T2med. Der Dienst (SYSTEM) hält sie nur im Arbeitsspeicher,
// solange die Karte liegt, höchstens bis Mitternacht. In die Datei t2med.json schreibt er nur, ob gerade etwas bereitliegt und woran
// das Anmeldefenster zu erkennen ist – nie Benutzername oder Passwort.
//
// Das Symbol (läuft in der Windows-Sitzung der Person) sieht nach, ob das Anmeldefenster von T2med vorn ist, holt die Daten dann
// über eine lokale Pipe, die nur das eigene Programm in der Sitzung am Bildschirm bedienen kann, und tippt sie ein. Kommt dabei ein
// anderes Fenster nach vorn, hört es sofort auf. Nichts davon steht im Protokoll.

// T2medVorgabe: was der Server mitschickt.
type T2medVorgabe struct {
	Benutzer string `json:"benutzer"`
	Passwort string `json:"passwort"`
	Titel    string `json:"titel"`
	Programm string `json:"programm"`
	Bis      int64  `json:"bis"`
}

// T2medFenster: Inhalt von t2med.json (ohne Geheimnisse).
type T2medFenster struct {
	An       bool   `json:"an"`
	Nr       int64  `json:"nr"` // je Auflegen neu: ein schon behandeltes Fenster gilt beim nächsten Auflegen wieder als neu
	Titel    string `json:"titel"`
	Programm string `json:"programm"`
	Bis      int64  `json:"bis"`
}

// t2medTippenFrei: Erst einschalten, wenn die Anmeldemaske von T2med sicher erkannt wird (Titel „T2med“ wie das Hauptfenster,
// Sperrmaske mit vorgewähltem Benutzer; Stand 17.12.2026 in Klärung). Bis dahin tippt das Symbol nie.
const t2medTippenFrei = false

const (
	t2medDatei       = "t2med.json"
	t2medPipe        = `\\.\pipe\PraxisherzT2med`
	t2medAbgabenMax  = 3                // so oft je Auflegen (mehr Versuche könnten das Konto in T2med sperren)
	t2medAbstand     = 10 * time.Second // Mindestabstand zwischen zwei Abgaben
	t2medTextMax     = 128
	t2medPruefFrist  = 15 * time.Second // so lange gilt ein Fenster nach dem Tippen als behandelt (danach: gescheitert, nicht wieder)
	t2medFensterMerk = 200
)

// t2medText: tippbar? (keine Steuerzeichen, nicht leer, nicht zu lang)
func t2medText(s string) bool {
	if s == "" || len([]rune(s)) > t2medTextMax {
		return false
	}
	for _, r := range s {
		if unicode.IsControl(r) {
			return false
		}
	}
	return true
}

// t2medGueltig: Vorgabe vollständig und noch nicht abgelaufen?
func t2medGueltig(v *T2medVorgabe, jetzt time.Time) bool {
	return v != nil && t2medText(v.Benutzer) && t2medText(v.Passwort) && len([]rune(strings.TrimSpace(v.Titel))) >= 3 && t2medText(v.Titel) &&
		(v.Programm == "" || t2medText(v.Programm)) && v.Bis > jetzt.Unix()
}

// t2medFensterSchreiben: v = nil = nichts liegt bereit.
func t2medFensterSchreiben(ordner string, v *T2medVorgabe, nr int64) error {
	f := T2medFenster{}
	if v != nil {
		f = T2medFenster{An: true, Nr: nr, Titel: v.Titel, Programm: v.Programm, Bis: v.Bis}
	}
	data, _ := json.Marshal(f)
	return schreibeAtomar(filepath.Join(ordner, t2medDatei), data, 0o644)
}

// T2medFensterLesen: fehlt, kaputt oder abgelaufen = nichts liegt bereit.
func T2medFensterLesen(ordner string, jetzt time.Time) T2medFenster {
	var f T2medFenster
	b, err := os.ReadFile(filepath.Join(ordner, t2medDatei))
	if err != nil || json.Unmarshal(b, &f) != nil || !f.An || f.Bis <= jetzt.Unix() || len([]rune(strings.TrimSpace(f.Titel))) < 3 {
		return T2medFenster{}
	}
	return f
}

// t2medPasst: Ist dieses Fenster das Anmeldefenster? Titel enthält den eingestellten Text (ohne Rücksicht auf Groß-/Kleinschreibung),
// und – wenn eingestellt – das Programm hat genau diesen Dateinamen.
func t2medPasst(f T2medFenster, titel, programmPfad string) bool {
	if !f.An || titel == "" || !strings.Contains(strings.ToLower(titel), strings.ToLower(strings.TrimSpace(f.Titel))) {
		return false
	}
	if f.Programm == "" {
		return true
	}
	name := programmPfad
	if i := strings.LastIndexAny(name, `\/`); i >= 0 {
		name = name[i+1:]
	}
	return strings.EqualFold(name, strings.TrimSpace(f.Programm))
}

// T2medAblage: Zugangsdaten im Arbeitsspeicher des Dienstes.
type T2medAblage struct {
	mu      sync.Mutex
	v       *T2medVorgabe
	nr      int64
	abgaben int
	letzte  time.Time
}

// Setzen: neue Vorgabe (oder nil = weg). Liefert die Nummer dieses Auflegens.
func (a *T2medAblage) Setzen(v *T2medVorgabe, jetzt time.Time) int64 {
	a.mu.Lock()
	defer a.mu.Unlock()
	a.leeren()
	a.nr++
	if t2medGueltig(v, jetzt) {
		c := *v
		a.v = &c
	}
	return a.nr
}

func (a *T2medAblage) leeren() {
	if a.v != nil {
		// Go kann Zeichenketten nicht überschreiben; die Kopie wird hier nur losgelassen. Kurz im Speicher bleibt sie ohnehin.
		a.v = nil
	}
	a.abgaben, a.letzte = 0, time.Time{}
}

// Bereit: Liegt etwas bereit?
func (a *T2medAblage) Bereit(jetzt time.Time) bool {
	a.mu.Lock()
	defer a.mu.Unlock()
	return a.v != nil && a.v.Bis > jetzt.Unix()
}

// Abgeben: Daten für das Symbol (nur Benutzername und Passwort), höchstens t2medAbgabenMax-mal je Auflegen und mit Abstand.
func (a *T2medAblage) Abgeben(jetzt time.Time) ([]byte, bool) {
	a.mu.Lock()
	defer a.mu.Unlock()
	if a.v == nil || a.v.Bis <= jetzt.Unix() || a.abgaben >= t2medAbgabenMax || (!a.letzte.IsZero() && jetzt.Sub(a.letzte) < t2medAbstand) {
		return nil, false
	}
	a.abgaben++
	a.letzte = jetzt
	b, _ := json.Marshal(struct {
		Benutzer string `json:"benutzer"`
		Passwort string `json:"passwort"`
		Nr       int64  `json:"nr"`
	}{a.v.Benutzer, a.v.Passwort, a.nr})
	return b, true
}

// T2medTipper: Merkt sich im Symbol, welches Fenster schon behandelt wurde (je Auflegen und Fenster nur einmal).
type T2medTipper struct {
	erledigt map[string]time.Time
}

func t2medSchluessel(nr int64, fenster uintptr) string { return fmt.Sprintf("%d:%x", nr, fenster) }

// Soll: Jetzt in dieses Fenster tippen?
func (t *T2medTipper) Soll(f T2medFenster, fenster uintptr, titel, programmPfad string) bool {
	if fenster == 0 || !t2medPasst(f, titel, programmPfad) {
		return false
	}
	_, schon := t.erledigt[t2medSchluessel(f.Nr, fenster)]
	return !schon
}

// Erledigt: dieses Fenster nicht noch einmal (auch wenn die Anmeldung scheiterte – sonst droht eine Sperre in T2med).
func (t *T2medTipper) Erledigt(nr int64, fenster uintptr, jetzt time.Time) {
	if t.erledigt == nil {
		t.erledigt = map[string]time.Time{}
	}
	if len(t.erledigt) >= t2medFensterMerk {
		for k, z := range t.erledigt {
			if jetzt.Sub(z) > time.Hour {
				delete(t.erledigt, k)
			}
		}
	}
	t.erledigt[t2medSchluessel(nr, fenster)] = jetzt
}

// t2medTaste: ein Schritt beim Tippen. Text = Zeichen einzeln (Unicode), sonst eine Taste.
type t2medTaste struct {
	Text  string
	Taste string // "alles" (Strg+A), "tab", "enter"
}

// t2medFolge: Feld leeren, Benutzername, Tab, Feld leeren, Passwort, Enter.
func t2medFolge(benutzer, passwort string) []t2medTaste {
	return []t2medTaste{{Taste: "alles"}, {Text: benutzer}, {Taste: "tab"}, {Taste: "alles"}, {Text: passwort}, {Taste: "enter"}}
}

// t2medDaten: Antwort der Pipe lesen.
func t2medDaten(b []byte) (benutzer, passwort string, nr int64, ok bool) {
	var d struct {
		Benutzer string `json:"benutzer"`
		Passwort string `json:"passwort"`
		Nr       int64  `json:"nr"`
	}
	if json.Unmarshal(b, &d) != nil || !t2medText(d.Benutzer) || !t2medText(d.Passwort) {
		return "", "", 0, false
	}
	return d.Benutzer, d.Passwort, d.Nr, true
}
