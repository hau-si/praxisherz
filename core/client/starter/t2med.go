package main

import (
	"crypto/sha256"
	"encoding/hex"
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
// über eine lokale Pipe, die nur das eigene Programm in der Sitzung am Bildschirm bedienen kann, und tippt sie ein (Ablauf und Prüfungen in
// t2med_tippen.go: das Passwort nur, wenn der Cursor nachweislich im Passwortfeld steht). Nichts davon steht im Protokoll.

// T2medVorgabe: was der Server mitschickt.
type T2medVorgabe struct {
	Benutzer string `json:"benutzer"`
	Passwort string `json:"passwort"`
	Titel    string `json:"titel"`
	Programm string `json:"programm"`
	// Wechseln: Auch wechseln, wenn T2med angemeldet ist und der Agent nicht weiß, wer (von Hand angemeldet, Symbol neu gestartet).
	Wechseln bool `json:"wechseln"`
	// Vorn: Beim Auflegen das T2med-Fenster selbst nach vorn holen (Einstellung je PC).
	Vorn bool  `json:"vorn"`
	Bis  int64 `json:"bis"`
}

// T2medFenster: Inhalt von t2med.json (ohne Geheimnisse).
type T2medFenster struct {
	An       bool   `json:"an"`
	Nr       int64  `json:"nr"` // je Auflegen neu: ein schon behandeltes Fenster gilt beim nächsten Auflegen wieder als neu
	Titel    string `json:"titel"`
	Programm string `json:"programm"`
	Wechseln bool   `json:"wechseln"`
	Vorn     bool   `json:"vorn,omitempty"`
	Bis      int64  `json:"bis"`
	// Kennung: Prüfwert des T2med-Benutzernamens der aufgelegten Karte (t2medKennung, nie der Name selbst). Daran erkennt das Symbol,
	// ob in T2med schon diese Person angemeldet ist.
	Kennung string `json:"kennung"`
}

// t2medKennung: Prüfwert eines T2med-Benutzernamens (ohne Rücksicht auf Groß-/Kleinschreibung und Leerzeichen am Rand).
func t2medKennung(benutzer string) string {
	h := sha256.Sum256([]byte("praxisherz-t2med-benutzer|" + strings.ToLower(strings.TrimSpace(benutzer))))
	return hex.EncodeToString(h[:12])
}

// t2medTippenFrei: Das Symbol darf tippen (sonst nie). Die Maske wird an Titel und Aussehen erkannt (Bilder des Nutzers 17.12.2026).
const t2medTippenFrei = true

const (
	t2medDatei       = "t2med.json"
	t2medPipe        = `\\.\pipe\PraxisherzT2med`
	t2medAbgabenMax  = 3                // so oft je Auflegen (mehr Versuche könnten das Konto in T2med sperren)
	t2medAbstand     = 10 * time.Second // Mindestabstand zwischen zwei Abgaben
	t2medTextMax     = 128
	t2medPruefFrist  = 15 * time.Second // so lange gilt ein Fenster nach dem Tippen als behandelt (danach: gescheitert, nicht wieder)
	t2medFensterMerk = 200
	t2medHolenPause  = 3 * time.Second  // nach „nichts erhalten“ von der Pipe
	t2medHauptFrist  = 3 * time.Second  // so lange muss das Hauptfenster zu sehen sein, bevor bei diesem Auflegen erneut getippt werden darf
	t2medHauptLuecke = 2 * time.Second  // länger nicht gesehen (anderes Programm vorn): die Frist beginnt neu
	t2medVornFrist   = 15 * time.Second // so lange nach dem Auflegen ein T2med-Fenster zum Nach-vorn-Holen suchen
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
		f = T2medFenster{An: true, Nr: nr, Titel: v.Titel, Programm: v.Programm, Wechseln: v.Wechseln, Vorn: v.Vorn, Bis: v.Bis, Kennung: t2medKennung(v.Benutzer)}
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

// t2medPasst: Ist dieses Fenster T2med? Titel genau wie eingestellt (ohne Rücksicht auf Groß-/Kleinschreibung; ein Browser-Reiter
// „T2med – …“ passt also nicht), und – wenn eingestellt – das Programm hat genau diesen Dateinamen. Ob es die Anmeldemaske oder das
// Hauptfenster ist (beide heißen „T2med“), entscheidet erst das Aussehen (t2medMaske).
// t2medTitelVorgabe: Titel des Hauptfensters von T2med, solange in Praxisherz kein anderer eingestellt ist (wie T2medKarte::TITEL_VORGABE).
const t2medTitelVorgabe = "T2med"

// t2medVornZiel: Welches Fenster nach einem Klick auf das rote Herz nach vorn kommt. Liegt eine Karte mit eingestelltem Titel und
// Programm bereit, gilt das; sonst das Fenster mit dem üblichen Titel.
func t2medVornZiel(f T2medFenster) T2medFenster {
	if f.An && len([]rune(strings.TrimSpace(f.Titel))) >= 3 {
		return T2medFenster{An: true, Titel: f.Titel, Programm: f.Programm}
	}
	return T2medFenster{An: true, Titel: t2medTitelVorgabe}
}

func t2medPasst(f T2medFenster, titel, programmPfad string) bool {
	if !f.An || titel == "" || !strings.EqualFold(strings.TrimSpace(titel), strings.TrimSpace(f.Titel)) {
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

// Messpunkte für das Aussehen der Anmeldemaske, als Anteil von Breite und Höhe der Fensterfläche. Sie liegen neben Bild, Feldern und
// Knöpfen der Maske; im Hauptfenster liegen sie auf weißen oder hellgrauen Flächen (Kopf der Akte, Karteikarte, rechte Spalte).
var t2medMesspunkte = [][2]float64{{0.25, 0.20}, {0.75, 0.20}, {0.25, 0.50}, {0.80, 0.50}, {0.25, 0.85}, {0.75, 0.85}, {0.92, 0.30}, {0.92, 0.80}}

// t2medBlau: Farbe des Hintergrunds der Maske (Verlauf von dunkel- nach hellblau).
func t2medBlau(r, g, b uint8) bool {
	return b >= 110 && int(b)-int(r) >= 45 && g < b && r < 160
}

// t2medMaske: alle Messpunkte blau = Anmeldemaske von T2med.
func t2medMaske(farben [][3]uint8) bool {
	if len(farben) != len(t2medMesspunkte) {
		return false
	}
	for _, f := range farben {
		if !t2medBlau(f[0], f[1], f[2]) {
			return false
		}
	}
	return true
}

// T2medTipper: Merkt sich im Symbol, was schon getippt wurde und wer in T2med angemeldet ist.
//   - Anmeldemaske: einmal, bis sie verschwindet (Anmeldung gelungen). Scheitert die Anmeldung, bleibt die Maske – kein zweiter Versuch
//     (sonst droht eine Kontosperre in T2med). Sperrt T2med später wieder, wird erneut getippt, solange die Karte liegt.
//   - Hauptfenster: Wer angemeldet ist, weiß das Symbol aus dem eigenen Verlauf (zuletzt selbst angemeldet, danach keine Maske mehr).
//     Liegt die Karte einer anderen Person (Kartenwechsel am Leser), wechselt es mit Strg+Umschalt+Q auf sie – einmal je Auflegen.
//     Ist unbekannt, wer angemeldet ist (von Hand angemeldet, Symbol oder T2med neu gestartet), nur mit der Einstellung Wechseln.
type T2medTipper struct {
	erledigt map[string]time.Time
	wer      string    // Kennung der Person, die das Symbol in T2med angemeldet hat ("" = unbekannt oder abgemeldet)
	pid      uint32    // Prozess von T2med, zu dem wer gehört
	getippt  string    // Kennung der zuletzt eingetippten Person, bis das Hauptfenster erscheint
	seit     time.Time // Zeitpunkt dieses Tippens
	// Abgeschlossen: Bei diesem Auflegen (Nr) wurde das Passwort getippt oder der Versuch abgebrochen. Kein weiterer, egal in welchem Fenster
	// (T2med zeigt die Maske nach einer gescheiterten Anmeldung vielleicht als neues), bis das Hauptfenster t2medHauptFrist lang zu sehen war.
	fertigNr  int64
	fertig    bool
	hauptSeit time.Time // Hauptfenster ununterbrochen zu sehen seit
	hauptZul  time.Time // zuletzt gesehen
	titel     T2medFenster
	// Protokoll: je Auflegen jeden Grund nur einmal (das Symbol sieht zweimal je Sekunde hin).
	gemeldet   map[string]bool
	gemeldetNr int64
	// Pause: nach einem gescheiterten Abholen der Zugangsdaten nicht sofort wieder an die Pipe.
	pauseBis time.Time
	// Nach vorn holen: je Auflegen einmal, höchstens t2medVornFrist lang suchen.
	vornNr     int64
	vornBis    time.Time
	vornFertig bool
}

// VornFaellig: Soll das Symbol T2med jetzt nach vorn holen? Je Auflegen (Nr) einmal; findet es kein Fenster, sucht es
// t2medVornFrist lang weiter (T2med startet vielleicht gerade).
func (t *T2medTipper) VornFaellig(f T2medFenster, jetzt time.Time) bool {
	if !f.An || !f.Vorn {
		return false
	}
	if t.vornNr != f.Nr {
		t.vornNr, t.vornBis, t.vornFertig = f.Nr, jetzt.Add(t2medVornFrist), false
	}
	return !t.vornFertig && jetzt.Before(t.vornBis)
}

// VornErledigt: Fenster gefunden und nach vorn geholt (oder war schon vorn).
func (t *T2medTipper) VornErledigt() { t.vornFertig = true }

// Melden: true = diesen Grund für dieses Auflegen (nr) noch nicht gemeldet; ins Protokoll schreibt der Aufrufer.
func (t *T2medTipper) Melden(nr int64, grund string) bool {
	if t.gemeldet == nil || t.gemeldetNr != nr {
		t.gemeldet, t.gemeldetNr = map[string]bool{}, nr
	}
	if t.gemeldet[grund] || len(t.gemeldet) >= 20 {
		return false
	}
	t.gemeldet[grund] = true
	return true
}

// Pause: Zugangsdaten gerade nicht erhalten; erst nach t2medHolenPause wieder fragen. Wartet: Pause läuft noch.
func (t *T2medTipper) Pause(jetzt time.Time)       { t.pauseBis = jetzt.Add(t2medHolenPause) }
func (t *T2medTipper) Wartet(jetzt time.Time) bool { return jetzt.Before(t.pauseBis) }

// t2medFarbenText: gemessene Farben an den Messpunkten fürs Protokoll (keine Inhalte, nur Farbwerte), z. B. „#1E4F9C #FFFFFF …“.
func t2medFarbenText(farben [][3]uint8) string {
	teile := make([]string, 0, len(farben))
	for _, f := range farben {
		teile = append(teile, fmt.Sprintf("#%02X%02X%02X", f[0], f[1], f[2]))
	}
	return strings.Join(teile, " ")
}

func t2medSchluessel(art string, nr int64, fenster uintptr) string {
	return fmt.Sprintf("%s:%d:%x", art, nr, fenster)
}

// Merken: Erkennungsmerkmale (Titel, Programm) für Zeiten ohne Karte, damit das Symbol Abmelden und Anmelden von Hand weiter bemerkt.
func (t *T2medTipper) Merken(f T2medFenster) {
	if f.An {
		t.titel = T2medFenster{An: true, Titel: f.Titel, Programm: f.Programm}
	}
}

// Erkennung: Merkmale aus der Datei oder – ohne Karte – die zuletzt bekannten.
func (t *T2medTipper) Erkennung(f T2medFenster) T2medFenster {
	if f.An {
		return f
	}
	return t.titel
}

// Wer: Kennung der angemeldeten Person laut Verlauf ("" = unbekannt).
func (t *T2medTipper) Wer() string { return t.wer }

// Sehen: T2med-Fenster vorn (pid = Prozess, maske = Anmeldemaske). Hält den Verlauf aktuell, auch ohne Karte.
func (t *T2medTipper) Sehen(pid uint32, maske bool, jetzt time.Time) {
	if pid != t.pid {
		t.wer, t.pid = "", pid // T2med neu gestartet: unbekannt
	}
	if maske {
		t.wer = "" // gesperrt oder abgemeldet
		t.hauptSeit = time.Time{}
		return
	}
	luecke := jetzt.Sub(t.hauptZul) > t2medHauptLuecke
	t.hauptZul = jetzt
	if t.hauptSeit.IsZero() || luecke {
		t.hauptSeit = jetzt
	} else if jetzt.Sub(t.hauptSeit) >= t2medHauptFrist {
		t.fertig = false
	}
	if t.getippt != "" {
		if jetzt.Sub(t.seit) <= t2medPruefFrist {
			t.wer = t.getippt // eigene Anmeldung gelungen
		}
		t.getippt = ""
	}
}

// Getippt: Benutzername und Passwort dieser Person sind eingetippt (ob es geklappt hat, zeigt erst das Hauptfenster).
func (t *T2medTipper) Getippt(kennung string, jetzt time.Time) {
	t.getippt, t.seit, t.wer = kennung, jetzt, ""
}

// Abschliessen: Versuch mit diesen Zugangsdaten ist zu Ende (getippt oder abgebrochen); siehe fertigNr.
func (t *T2medTipper) Abschliessen(nr int64) {
	t.fertig, t.fertigNr, t.hauptSeit = true, nr, time.Time{}
}

// Was: "" = nichts, "maske" = Anmeldemaske ausfüllen, "wechseln" = Strg+Umschalt+Q, dann ausfüllen.
func (t *T2medTipper) Was(f T2medFenster, fenster uintptr, titel, programmPfad string, maske bool) string {
	if fenster == 0 || !t2medPasst(f, titel, programmPfad) {
		return ""
	}
	if t.fertig && t.fertigNr == f.Nr {
		return ""
	}
	m := t2medSchluessel("m", f.Nr, fenster)
	if maske {
		if _, schon := t.erledigt[m]; !schon {
			return "maske"
		}
		return ""
	}
	delete(t.erledigt, m) // Maske weg: angemeldet
	if _, schon := t.erledigt[t2medSchluessel("w", f.Nr, 0)]; schon || t.getippt != "" {
		return ""
	}
	switch {
	case f.Kennung != "" && t.wer == f.Kennung:
		return "" // diese Person ist schon angemeldet
	case t.wer != "":
		return "wechseln" // eine andere Person ist angemeldet (Kartenwechsel)
	case f.Wechseln && t.fertigNr != f.Nr: // nach einem Versuch bei diesem Auflegen ist es wohl diese Person (langsam oder von Hand angemeldet)
		return "wechseln" // unbekannt, wer angemeldet ist
	}
	return ""
}

// Erledigt: gilt auch bei Fehlschlag. art "m" (Maske in diesem Fenster) oder "w" (Wechsel, je Auflegen einmal, egal in welchem Fenster).
func (t *T2medTipper) Erledigt(art string, nr int64, fenster uintptr, jetzt time.Time) {
	if t.erledigt == nil {
		t.erledigt = map[string]time.Time{}
	}
	if art == "w" {
		fenster = 0
	}
	if len(t.erledigt) >= t2medFensterMerk {
		for k, z := range t.erledigt {
			if jetzt.Sub(z) > time.Hour {
				delete(t.erledigt, k)
			}
		}
	}
	t.erledigt[t2medSchluessel(art, nr, fenster)] = jetzt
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
