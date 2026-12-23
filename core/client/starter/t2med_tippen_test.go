package main

import (
	"fmt"
	"strings"
	"testing"
	"time"
)

// Nachgestelltes T2med: Sperrmaske, Maske mit Benutzername und Passwort, Hauptfenster, dazu ein fremdes Programm, eine Zwischenablage und eine
// Person, die an jeder beliebigen Stelle klickt oder tippt. Tasten und Klicks verarbeitet T2med auf Wunsch verzögert, aber in der Reihenfolge,
// in der sie kamen – wie unter Windows. Dass Windows sich so verhält, zeigt dieser Test nicht (dafür t2med_tippen_windows_test.go).

const (
	fT2    = uintptr(0x10) // Fenster von T2med
	fNeu   = uintptr(0x20) // neue Maske desselben Programms
	fFremd = uintptr(0x99)

	// Kein Zeichen des Passworts kommt sonst irgendwo vor (Benutzername, Probe, Marke, Eingaben der Person).
	tName, tPasswort = "cBeispiel", "Q7#WÄ9 Y"
)

type t2Feld struct {
	art      string // name, passwort, knopf
	was      string // Knopf: anmelden, wechseln, abbrechen
	text     string
	markiert bool
}

type t2Nachbau struct {
	uhr   time.Time
	start time.Time
	// T2med
	ansicht  string // sperrmaske, namensmaske, haupt
	fenster  uintptr
	felder   []*t2Feld
	cursor   int
	haupt    string // was im Hauptfenster an Tasten ankam
	neu      bool   // Benutzerwechsel zeigt ein neues Fenster
	lesbar   bool   // „Passwortfeld“ zeigt Klartext
	starr    bool   // Strg+Umschalt+Q bleibt ohne Wirkung
	gross    bool   // Feld Benutzername schreibt alles groß
	kennwort string // richtiges Passwort
	anmelden []string
	// Fremdes Programm
	vorn  uintptr
	fremd string
	alt   string // was noch an das alte Fenster ging, nachdem T2med ein neues gezeigt hat
	// Warteschlange
	traege   time.Duration
	schlange []struct {
		ab time.Time
		tu func()
	}
	// Zwischenablage
	ablage, gemerkt string
	ablageZu        bool
	verlauf         []string
	// Eingaben der Person
	hakenGeht      bool
	hakenLeben     bool
	durchlaessig   bool // die Sperre hält nichts auf, bemerkt es aber
	bis            time.Time
	tasten, klicks int
	grund0         int
	letzte         time.Time
	unten          int // so viele Abfragen lang ist Umschalt gedrückt
	feststell      bool
	umgekehrt      bool
	laengste       time.Duration
	endeRufe       int
	// Ereignis
	schritt  int
	bei      int
	beiName  string
	tu       func(*t2Nachbau)
	letzter  string // letzter Aufruf
	traf     string // Aufruf, vor dem das Ereignis lag
	getippt  int    // Zeichen des Passworts, die der Ablauf geschickt hat
	panikBei int
	sichtbar []string
	geheim   string
	klartext int
	namen    []string         // alles, was je im Feld Benutzername stand
	takt     func(*t2Nachbau) // läuft bei jedem Schritt der Uhr
	seitMaske, zeitpunkt,
	sperreNach time.Time
	hauptFrei bool // Tasten der Person im Hauptfenster stören die Prüfung nicht
}

func neuerNachbau(ansicht string) *t2Nachbau {
	n := &t2Nachbau{uhr: time.Unix(1_800_000_000, 0), vorn: fT2, fenster: fT2, hakenGeht: true, hakenLeben: true, bei: -1, panikBei: -1,
		ablage: "vorher kopiert", kennwort: tPasswort, geheim: strings.ReplaceAll(tPasswort, " ", "")}
	n.start = n.uhr
	n.zeigen(ansicht)
	return n
}

func (n *t2Nachbau) zeigen(ansicht string) {
	n.ansicht, n.cursor, n.seitMaske = ansicht, 0, n.uhr
	switch ansicht {
	case "sperrmaske":
		n.felder = []*t2Feld{{art: "passwort"}, {art: "knopf", was: "anmelden"}, {art: "knopf", was: "wechseln"}}
	case "namensmaske":
		n.felder = []*t2Feld{{art: "name", text: "alter.name", markiert: true}, {art: "passwort"}, {art: "knopf", was: "anmelden"}, {art: "knopf", was: "abbrechen"}}
	default:
		n.felder = nil
	}
}

// punkt: Jeder Aufruf ist eine Stelle, an der die Person dazwischenkommen kann.
func (n *t2Nachbau) punkt(name string) {
	if n.beiName == name && n.tu != nil {
		n.beiName = ""
		n.tu(n)
	}
	if n.schritt == n.bei && n.tu != nil {
		n.traf = name
		n.tu(n)
	}
	if n.schritt == n.panikBei {
		n.schritt++
		panic("nachgestellt: " + tPasswort)
	}
	n.schritt++
	n.letzter = name
	n.uhr = n.uhr.Add(time.Millisecond)
	n.abarbeiten()
	n.pruefen()
}

func (n *t2Nachbau) einreihen(tu func()) {
	n.schlange = append(n.schlange, struct {
		ab time.Time
		tu func()
	}{n.uhr.Add(n.traege), tu})
}

func (n *t2Nachbau) abarbeiten() {
	if n.takt != nil {
		n.takt(n)
	}
	for len(n.schlange) > 0 && !n.schlange[0].ab.After(n.uhr) {
		tu := n.schlange[0].tu
		n.schlange = n.schlange[1:]
		tu()
		n.pruefen()
	}
}

// pruefen: Ist gerade irgendwo ein Zeichen des Passworts lesbar?
func (n *t2Nachbau) pruefen() {
	ort := func(name, text string) {
		if text == "" || !strings.ContainsAny(text, n.geheim) {
			return
		}
		zahl := 0
		for _, r := range text {
			if strings.ContainsRune(n.geheim, r) {
				zahl++
			}
		}
		n.klartext = max(n.klartext, zahl)
		n.sichtbar = append(n.sichtbar, name)
	}
	ort("Hauptfenster", n.haupt)
	ort("fremdes Programm", n.fremd)
	ort("altes Fenster", n.alt)
	ort("Zwischenablage", n.ablage)
	for _, f := range n.felder {
		if f.art == "name" && f.text != "" && (len(n.namen) == 0 || n.namen[len(n.namen)-1] != f.text) {
			n.namen = append(n.namen, f.text)
		}
		if f.art == "name" || f.art == "passwort" && n.lesbar {
			ort("Feld "+f.art, f.text)
		}
	}
}

// taste kommt bei dem Fenster an, das beim Drücken vorn war.
func (n *t2Nachbau) taste(ziel uintptr, name, zeichen string) {
	n.einreihen(func() {
		if ziel == fT2 && n.fenster == fNeu { // altes, schon ersetztes Fenster von T2med
			n.alt += name + zeichen
			return
		}
		if ziel != n.fenster {
			n.fremd += name + zeichen
			return
		}
		if n.ansicht == "haupt" {
			if name == "wechseln" {
				if !n.starr {
					if n.neu {
						n.fenster = fNeu
						if n.vorn == fT2 {
							n.vorn = fNeu
						}
					}
					n.zeigen("namensmaske")
				}
				return
			}
			n.haupt += name + zeichen
			return
		}
		f := n.felder[n.cursor]
		switch {
		case zeichen != "" && !(zeichen == " " && f.art == "knopf"):
			if f.art == "knopf" {
				return
			}
			if f.markiert {
				f.text = ""
			}
			if n.gross && f.art == "name" {
				zeichen = strings.ToUpper(zeichen)
			}
			f.text, f.markiert = f.text+zeichen, false
		case name == "alles":
			f.markiert = f.art != "knopf"
		case name == "entf":
			if f.markiert {
				f.text, f.markiert = "", false
			}
		case name == "kopieren":
			if f.markiert && f.text != "" && (f.art == "name" || n.lesbar) && !n.ablageZu {
				n.ablage = f.text
				n.verlauf = append(n.verlauf, f.text)
			}
		case name == "tab":
			n.cursor = (n.cursor + 1) % len(n.felder)
		case name == "zurueck":
			n.cursor = (n.cursor + len(n.felder) - 1) % len(n.felder)
		case name == "leer" || zeichen == " ":
			if f.art == "knopf" {
				n.druecken(f.was)
			} else {
				f.text += " "
			}
		}
	})
}

func (n *t2Nachbau) druecken(was string) {
	switch was {
	case "wechseln":
		if n.neu {
			n.fenster = fNeu
			if n.vorn == fT2 {
				n.vorn = fNeu
			}
		}
		n.zeigen("namensmaske")
	case "abbrechen":
		n.zeigen("sperrmaske")
	case "anmelden":
		name, pw := "(gezeigte Person)", ""
		for _, f := range n.felder {
			if f.art == "name" {
				name = f.text
			}
			if f.art == "passwort" {
				pw = f.text
			}
		}
		n.anmelden = append(n.anmelden, name+"|"+pw)
		if name == tName && pw == n.kennwort {
			n.zeigen("haupt")
		}
	}
}

// ---- Person ---------------------------------------------------------------------------------------------------------
// eingabe: true = kommt an (sonst hat die Sperre sie aufgehalten).
func (n *t2Nachbau) eingabe(klick bool) bool {
	n.letzte = n.uhr
	if n.uhr.Before(n.bis) && !n.durchlaessig {
		return false
	}
	if klick {
		n.klicks++
	} else {
		n.tasten++
	}
	return true
}

func klickAuf(art, was string) func(*t2Nachbau) {
	return func(n *t2Nachbau) {
		if !n.eingabe(true) {
			return
		}
		n.vorn = n.fenster
		n.einreihen(func() {
			for i, f := range n.felder {
				if f.art == art && f.was == was {
					n.cursor, f.markiert = i, false
					if f.art == "knopf" {
						n.druecken(f.was)
					}
					return
				}
			}
		})
	}
}

func klickFremd(n *t2Nachbau) {
	if n.eingabe(true) {
		n.vorn = fFremd
	}
}

func meldungVorn(n *t2Nachbau) { n.vorn = fFremd } // Fenster springt von selbst nach vorn

func person(name, zeichen string) func(*t2Nachbau) {
	return func(n *t2Nachbau) {
		if n.eingabe(false) {
			n.hauptFrei = true
			n.taste(n.vorn, name, zeichen)
		}
	}
}

// ---- t2medHand ------------------------------------------------------------------------------------------------------
func (n *t2Nachbau) Beobachten() bool { n.punkt("Beobachten"); return n.hakenGeht }
func (n *t2Nachbau) Sperren(d time.Duration) {
	n.punkt("Sperren")
	n.laengste = max(n.laengste, d)
	n.bis, n.grund0 = n.uhr.Add(d), n.tasten+n.klicks
}
func (n *t2Nachbau) Freigeben() { n.punkt("Freigeben"); n.bis = time.Time{} }
func (n *t2Nachbau) Ende()      { n.bis = time.Time{}; n.endeRufe++ }
func (n *t2Nachbau) Eingaben() (int, int) {
	n.punkt("Eingaben")
	return n.tasten, n.tasten + n.klicks
}
func (n *t2Nachbau) Ruhe() time.Duration { n.punkt("Ruhe"); return n.uhr.Sub(n.letzte) }
func (n *t2Nachbau) Gedrueckt() bool {
	n.punkt("Gedrueckt")
	if n.unten > 0 {
		n.unten--
		return true
	}
	return false
}
func (n *t2Nachbau) Lage(f uintptr) T2medLage {
	n.punkt("Lage")
	return T2medLage{Vorn: n.vorn == f, Gesperrt: n.uhr.Before(n.bis) && n.hakenLeben, Beruehrt: n.tasten+n.klicks != n.grund0}
}
func (n *t2Nachbau) Maske(f uintptr) bool {
	n.punkt("Maske")
	n.uhr = n.uhr.Add(80 * time.Millisecond)
	return f == n.fenster && n.vorn == f && n.ansicht != "haupt"
}
func (n *t2Nachbau) NeueMaske(alt uintptr) uintptr {
	n.punkt("NeueMaske")
	if n.vorn == alt || n.vorn != n.fenster || n.ansicht == "haupt" {
		return 0
	}
	return n.vorn
}
func (n *t2Nachbau) Klartextfeld(uintptr) bool { n.punkt("Klartextfeld"); return false }
func (n *t2Nachbau) Taste(name string) bool {
	n.punkt("Taste")
	n.taste(n.vorn, name, "")
	return n.hakenLeben
}
func (n *t2Nachbau) Zeichen(r rune) bool {
	n.punkt("Zeichen")
	z := string(r)
	if strings.ContainsAny(z, n.geheim) {
		n.getippt++
	}
	if n.feststell && !n.umgekehrt { // Feststelltaste, die der Agent nicht kennt
		if g := strings.ToUpper(z); g != z {
			z = g
		} else {
			z = strings.ToLower(z)
		}
	}
	n.taste(n.vorn, "", z)
	return n.hakenLeben
}
func (n *t2Nachbau) Umkehren() { n.punkt("Umkehren"); n.umgekehrt = true }
func (n *t2Nachbau) AblageSichern() bool {
	n.punkt("AblageSichern")
	n.gemerkt = n.ablage
	return !n.ablageZu
}
func (n *t2Nachbau) AblageSetzen(t string) bool {
	n.punkt("AblageSetzen")
	if n.ablageZu {
		return false
	}
	n.ablage = t
	return true
}
func (n *t2Nachbau) AblageText() (string, bool) { n.punkt("AblageText"); return n.ablage, !n.ablageZu }
func (n *t2Nachbau) AblageZurueck()             { n.punkt("AblageZurueck"); n.ablage = n.gemerkt }
func (n *t2Nachbau) Warten(d time.Duration) {
	n.punkt("Warten")
	for ende := n.uhr.Add(d); n.uhr.Before(ende); {
		n.uhr = n.uhr.Add(min(10*time.Millisecond, ende.Sub(n.uhr)))
		n.abarbeiten()
	}
}
func (n *t2Nachbau) Jetzt() time.Time { return n.uhr }

func (n *t2Nachbau) lauf(art string) T2medErgebnis {
	a := t2medAblauf{h: n, art: art, fenster: fT2, holen: func() (string, string, string) { return tName, tPasswort, "" }}
	e := a.Lauf()
	n.traege = 0
	for i := 0; i < 100; i++ { // T2med arbeitet den Rest ab
		n.uhr = n.uhr.Add(50 * time.Millisecond)
		n.abarbeiten()
	}
	return e
}

func (n *t2Nachbau) angemeldet() bool {
	return n.ansicht == "haupt" && len(n.anmelden) == 1 && n.anmelden[0] == tName+"|"+tPasswort
}

// ---- Tests ----------------------------------------------------------------------------------------------------------
type t2Fall struct {
	name, ansicht, art string
	neu                bool
	cursor             int
}

var t2Faelle = []t2Fall{
	{"Sperrmaske", "sperrmaske", "maske", false, 0},
	{"Sperrmaske, neues Fenster", "sperrmaske", "maske", true, 0},
	{"Maske mit Benutzername", "namensmaske", "maske", false, 0},
	{"Benutzerwechsel", "haupt", "wechseln", false, 0},
	{"Benutzerwechsel, neues Fenster", "haupt", "wechseln", true, 0},
}

func (f t2Fall) bauen() *t2Nachbau {
	n := neuerNachbau(f.ansicht)
	n.neu, n.cursor = f.neu, f.cursor
	return n
}

func TestT2medTippenGelingt(t *testing.T) {
	for _, f := range t2Faelle {
		for _, traege := range []time.Duration{0, 30 * time.Millisecond, 150 * time.Millisecond} {
			n := f.bauen()
			n.traege = traege
			e := n.lauf(f.art)
			if !e.Fertig || e.Grund != t2medGut || !n.angemeldet() || e.Kennung != t2medKennung(tName) {
				t.Fatalf("%s (%v): %+v, angemeldet %q", f.name, traege, e, n.anmelden)
			}
			if n.ablage != "vorher kopiert" || n.klartext > 0 || n.haupt != "" || n.fremd != "" || n.endeRufe != 1 {
				t.Fatalf("%s: Ablage %q, lesbar %v, Hauptfenster %q, fremd %q", f.name, n.ablage, n.sichtbar, n.haupt, n.fremd)
			}
			if f.neu && (!e.Neu || e.Fenster != fNeu) {
				t.Fatalf("%s: neues Fenster nicht übernommen: %+v", f.name, e)
			}
			if n.laengste > t2medSperreMax {
				t.Fatalf("Sperre zu lang: %v", n.laengste)
			}
		}
	}
}

var t2Zwischenfaelle = []struct {
	name string
	tu   func(*t2Nachbau)
}{
	{"Klick ins Feld Benutzername", klickAuf("name", "")},
	{"Klick ins Passwortfeld", klickAuf("passwort", "")},
	{"Klick auf Benutzer wechseln", klickAuf("knopf", "wechseln")},
	{"Klick auf Abbrechen", klickAuf("knopf", "abbrechen")},
	{"Klick in ein fremdes Fenster", klickFremd},
	{"Fenster springt nach vorn", meldungVorn},
	{"Taste k", person("", "k")},
	{"Tabulator", person("tab", "")},
	{"Tabulator zurück", person("zurueck", "")},
	{"Leertaste", person("leer", "")},
	{"Strg+A", person("alles", "")},
}

// Die Sperre wirkt: An JEDER Stelle des Ablaufs kommt jemand dazwischen (auch zwischen Prüfung und Tastendruck). Kein Zeichen des Passworts ist je
// lesbar, keins landet woanders, „Anmelden“ wird nur mit genau den richtigen Daten gedrückt.
func TestT2medZwischenfallAnJederStelle(t *testing.T) {
	laeufe, gelungen := 0, 0
	for _, f := range t2Faelle {
		for _, z := range t2Zwischenfaelle {
			for _, traege := range []time.Duration{0, 150 * time.Millisecond, 600 * time.Millisecond} {
				for bei := 0; ; bei++ {
					n := f.bauen()
					n.traege, n.bei, n.tu = traege, bei, z.tu
					e := n.lauf(f.art)
					if n.traf == "" {
						break // Ablauf war vorher zu Ende
					}
					laeufe++
					wo := fmt.Sprintf("%s, %s vor Aufruf %d (%s), träge %v: %+v", f.name, z.name, bei, n.traf, traege, e)
					von := z.name == "Fenster springt nach vorn" // das hält keine Sperre auf; siehe unten
					if n.klartext > 0 && !(von && n.traf == "Zeichen" && n.klartext == 1) {
						t.Fatalf("Passwort lesbar (%v): %s", n.sichtbar, wo)
					}
					if n.fremd != "" && !(von && (n.traf == "Zeichen" || n.traf == "Taste")) && !strings.HasPrefix(z.name, "Ta") {
						t.Fatalf("im fremden Fenster getippt (%q): %s", n.fremd, wo)
					}
					if n.haupt != "" && !n.hauptFrei {
						t.Fatalf("im Hauptfenster getippt (%q): %s", n.haupt, wo)
					}
					for _, a := range n.anmelden {
						if a != tName+"|"+tPasswort {
							t.Fatalf("„Anmelden“ mit %q: %s", a, wo)
						}
					}
					if len(n.anmelden) > 1 || n.endeRufe != 1 || n.uhr.Before(n.bis) {
						t.Fatalf("Anmeldungen %d, Haken gelöst %d: %s", len(n.anmelden), n.endeRufe, wo)
					}
					// Antwortet T2med erst nach dem Abbruch auf Strg+C, stehen dort die Probe oder der Benutzername (nie das Passwort, siehe oben)
					if n.ablage != "vorher kopiert" && !(traege > 500*time.Millisecond && (n.ablage == t2medProbe || n.ablage == tName)) {
						t.Fatalf("Zwischenablage %q: %s", n.ablage, wo)
					}
					if e.Fertig {
						gelungen++
					} else if _, p := t2medGrundText(e.Grund); p == "" && e.Grund != t2medUnruhe {
						t.Fatalf("Abbruch ohne Meldung: %s", wo)
					}
				}
			}
		}
	}
	t.Logf("%d Läufe, davon %d trotzdem angemeldet", laeufe, gelungen)
	if laeufe < 5000 || gelungen < laeufe/3 {
		t.Fatal("zu wenige Stellen geprüft oder zu oft abgebrochen")
	}
}

// Die Sperre hält nichts auf (z. B. Berührung am Bildschirm), die Eingabe wird aber bemerkt: Vor jedem Zeichen fällt es auf. Höchstens das eine
// Zeichen, das genau zwischen Prüfung und Tastendruck fällt, landet daneben; mehr als dieses eine nie.
func TestT2medDurchgerutschteEingabe(t *testing.T) {
	for _, f := range t2Faelle {
		for _, z := range t2Zwischenfaelle {
			for bei := 0; ; bei++ {
				n := f.bauen()
				n.durchlaessig, n.bei, n.tu = true, bei, z.tu
				e := n.lauf(f.art)
				if n.traf == "" {
					break
				}
				wo := fmt.Sprintf("%s, %s vor Aufruf %d (%s): %+v", f.name, z.name, bei, n.traf, e)
				if erlaubt := map[bool]int{true: 1}[n.traf == "Zeichen"]; n.klartext > erlaubt {
					t.Fatalf("%d Zeichen lesbar (%v): %s", n.klartext, n.sichtbar, wo)
				}
				for _, a := range n.anmelden {
					if e.Fertig && a != tName+"|"+tPasswort && n.traf != "Taste" {
						t.Fatalf("„Anmelden“ mit %q: %s", a, wo)
					}
				}
				if n.endeRufe != 1 || n.uhr.Before(n.bis) {
					t.Fatalf("Haken nicht gelöst: %s", wo)
				}
			}
		}
	}
}

// Der Cursor steht schon vorher falsch: nie ein Passwort an der falschen Stelle, nie „Anmelden“ mit einem Passwort für ein anderes Konto.
func TestT2medFalschesStartfeld(t *testing.T) {
	for _, c := range []struct {
		ansicht string
		cursor  int
		fertig  bool
	}{{"sperrmaske", 1, false}, {"sperrmaske", 2, false}, {"namensmaske", 1, false}, {"namensmaske", 2, false}, {"namensmaske", 3, false}} {
		n := neuerNachbau(c.ansicht)
		n.cursor = c.cursor
		for _, f := range n.felder {
			if f.art == "passwort" {
				f.text = "halbes" // von Hand angefangen
			}
		}
		e := n.lauf("maske")
		if n.klartext > 0 {
			t.Fatalf("%+v: Passwort lesbar (%v)", c, n.sichtbar)
		}
		for _, a := range n.anmelden {
			if a != tName+"|"+tPasswort && !strings.HasSuffix(a, "|") {
				t.Fatalf("%+v: „Anmelden“ mit %q", c, a)
			}
		}
		if e.Fertig != n.angemeldet() {
			t.Fatalf("%+v: %+v, %q", c, e, n.anmelden)
		}
		t.Logf("%s, Cursor %d: %+v, Anmelden %q", c.ansicht, c.cursor, e.Grund, n.anmelden)
	}
}

// Das vermeintliche Passwortfeld zeigt Klartext (oder ist ein anderes, leeres Textfeld): kein einziges Zeichen des Passworts.
func TestT2medLesbaresFeldNiePasswort(t *testing.T) {
	for _, f := range t2Faelle {
		if f.ansicht == "sperrmaske" {
			continue
		}
		n := f.bauen()
		n.lesbar = true
		if e := n.lauf(f.art); e.Grund != t2medFeldPw || e.Passwort || n.getippt > 0 || len(n.anmelden) > 0 {
			t.Fatalf("%s: %+v, %d Zeichen getippt", f.name, e, n.getippt)
		}
	}
}

func TestT2medKeinTippenOhneSicherheit(t *testing.T) {
	for _, c := range []struct {
		name  string
		bau   func(*t2Nachbau)
		grund t2medGrund
	}{
		{"Haken nicht möglich", func(n *t2Nachbau) { n.hakenGeht = false }, t2medOhneHaken},
		{"Zwischenablage belegt", func(n *t2Nachbau) { n.ablageZu = true }, t2medOhneAblage},
		{"Umschalt bleibt unten", func(n *t2Nachbau) { n.beiName, n.tu = "Sperren", func(n *t2Nachbau) { n.unten = 1000 } }, t2medBelegt},
		{"fremdes Fenster vorn", func(n *t2Nachbau) { n.vorn = fFremd }, t2medUnruhe},
		{"T2med reagiert nicht", func(n *t2Nachbau) { n.traege = time.Hour }, t2medFeldName},
		{"Programmfehler", func(n *t2Nachbau) { n.panikBei = 100 }, t2medInnerFehler},
	} {
		n := neuerNachbau("namensmaske")
		c.bau(n)
		e := n.lauf("maske")
		if e.Grund != c.grund || e.Fertig || n.getippt > 0 || n.endeRufe != 1 || n.fremd != "" {
			t.Fatalf("%s: %+v, getippt %d, Ende %d, fremd %q", c.name, e, n.getippt, n.endeRufe, n.fremd)
		}
	}
	// Programmfehler an jeder Stelle: Haken gelöst, Zwischenablage zurück, nichts lesbar
	for bei := 0; ; bei++ {
		n := neuerNachbau("haupt")
		n.panikBei = bei
		e := n.lauf("wechseln")
		if n.schritt <= bei {
			break
		}
		if e.Grund != t2medInnerFehler || n.endeRufe != 1 || n.klartext > 0 {
			t.Fatalf("Aufruf %d: %+v, Ende %d, lesbar %v", bei, e, n.endeRufe, n.sichtbar)
		}
	}
	// Haken sterben mitten im Passwort: sofort Schluss
	n := neuerNachbau("namensmaske")
	for bei := 0; n.getippt == 0; bei++ {
		n = neuerNachbau("namensmaske")
		n.bei, n.tu = bei, func(n *t2Nachbau) { n.hakenLeben = false }
		n.lauf("maske")
	}
	if n.getippt > 1 || len(n.anmelden) > 0 || n.klartext > 0 {
		t.Fatalf("nach dem Tod der Haken weitergetippt: %d", n.getippt)
	}
}

// T2med bleibt nach Strg+Umschalt+Q beim Hauptfenster (z. B. Rückfrage): nichts tippen.
func TestT2medKeineMaskeNachWechsel(t *testing.T) {
	n := neuerNachbau("haupt")
	n.starr = true
	if e := n.lauf("wechseln"); e.Grund != t2medKeineMaske || n.haupt != "" || n.getippt > 0 {
		t.Fatalf("%+v, Hauptfenster %q", e, n.haupt)
	}
}

func TestT2medWartetAufRuhe(t *testing.T) {
	n := neuerNachbau("namensmaske")
	n.bei, n.tu = 1, person("", "k")
	geholt := false
	a := t2medAblauf{h: n, art: "maske", fenster: fT2, holen: func() (string, string, string) { geholt = true; return tName, tPasswort, "" }}
	if e := a.Lauf(); e.Grund != t2medUnruhe || e.Daten || geholt {
		t.Fatalf("Es wird getippt: erst gar nicht anfangen, nichts abholen: %+v", e)
	}
	a = t2medAblauf{h: neuerNachbau("namensmaske"), art: "maske", fenster: fT2, holen: func() (string, string, string) { return "", "", "Pipe belegt" }}
	if e := a.Lauf(); e.Grund != t2medOhneDaten || e.Fehler != "Pipe belegt" || e.Daten {
		t.Fatalf("%+v", e)
	}
}

func TestT2medFeststelltaste(t *testing.T) {
	n := neuerNachbau("namensmaske")
	n.feststell = true
	if e := n.lauf("maske"); !e.Fertig || !n.angemeldet() {
		t.Fatalf("Am Benutzernamen fällt es auf: %+v, %q", e, n.anmelden)
	}
}

// Das Feld Benutzername schreibt selbst groß: Das ist keine Feststelltaste, das Passwort kommt trotzdem richtig an.
func TestT2medFeldSchreibtGross(t *testing.T) {
	for _, feststell := range []bool{false, true} {
		n := neuerNachbau("namensmaske")
		n.gross, n.feststell = true, feststell
		if e := n.lauf("maske"); !e.Fertig || len(n.anmelden) != 1 || n.anmelden[0] != strings.ToUpper(tName)+"|"+tPasswort {
			t.Fatalf("Feststelltaste %v: %+v, %q", feststell, e, n.anmelden)
		}
	}
}

// Die Person tippt auf der Sperrmaske gerade ihr eigenes Passwort, während der Agent auf „Benutzer wechseln“ geht: Der Cursor springt dabei ins
// lesbare Feld Benutzername. Nichts davon darf dort landen; erst nach einer Pause kommen Tasten wieder an.
func TestT2medEigenesPasswortDerPerson(t *testing.T) {
	for bei := 0; ; bei++ {
		n := neuerNachbau("sperrmaske")
		var ende time.Time
		n.bei, n.tu = bei, func(n *t2Nachbau) {
			if n.uhr.Before(n.bis) {
				ende = n.uhr.Add(2200 * time.Millisecond) // ab jetzt alle 120 ms ein Zeichen
			}
		}
		naechste := time.Time{}
		n.takt = func(n *t2Nachbau) {
			if !ende.IsZero() && n.uhr.Before(ende) && !n.uhr.Before(naechste) {
				naechste = n.uhr.Add(120 * time.Millisecond)
				person("", "§")(n)
			}
		}
		e := n.lauf("maske")
		if n.traf == "" {
			break
		}
		if n.traf == "Freigeben" { // begann erst im Augenblick des Freigebens: Beim Warten wird nicht gesperrt
			continue
		}
		for _, text := range n.namen {
			if strings.Contains(text, "§") {
				t.Fatalf("ab Aufruf %d (%s): Eigenes der Person lesbar: %q, %+v", bei, n.traf, text, e)
			}
		}
	}
}

// T2med setzt den Cursor mitten im Passwort von selbst ins Feld Benutzername (dagegen hilft keine Sperre): kein „Anmelden“, danach steht nichts
// mehr da, und in die Zwischenablage kommt nichts davon.
func TestT2medCursorSpringtVonSelbst(t *testing.T) {
	stellen := 0
	for bei := 0; ; bei++ {
		n := neuerNachbau("namensmaske")
		n.bei, n.tu = bei, func(n *t2Nachbau) { n.cursor = 0 }
		e := n.lauf("maske")
		if n.traf == "" {
			break
		}
		if n.klartext > 0 {
			stellen++
		}
		for _, f := range n.felder {
			if f.art == "name" && strings.ContainsAny(f.text, n.geheim) {
				t.Fatalf("Aufruf %d: bleibt lesbar stehen: %q, %+v", bei, f.text, e)
			}
		}
		for _, a := range n.anmelden {
			if a != tName+"|"+tPasswort {
				t.Fatalf("Aufruf %d: „Anmelden“ mit %q", bei, a)
			}
		}
		for _, v := range n.verlauf {
			if strings.ContainsAny(v, n.geheim) {
				t.Fatalf("Aufruf %d: Passwort in der Zwischenablage", bei)
			}
		}
	}
	if stellen == 0 {
		t.Fatal("Fall nicht getroffen")
	}
}

// Kurz vor dem Tippen ein Klick (z. B. in ein träges Programm, das erst Augenblicke später nach vorn kommt): erst nach einer Pause weiter.
func TestT2medKlickBeimWartenBrauchtRuhe(t *testing.T) {
	n := neuerNachbau("haupt")
	getroffen := false
	n.takt = func(n *t2Nachbau) {
		if !getroffen && n.ansicht == "namensmaske" && n.bis.IsZero() && n.uhr.Sub(n.seitMaske) > 300*time.Millisecond {
			getroffen = true
			klickAuf("name", "")(n)
			n.zeitpunkt = n.uhr
		}
		if getroffen && n.sperreNach.IsZero() && n.uhr.Before(n.bis) {
			n.sperreNach = n.uhr
		}
	}
	e := n.lauf("wechseln")
	if !getroffen || !e.Fertig || n.sperreNach.Sub(n.zeitpunkt) < t2medNachlauf {
		t.Fatalf("%v, %+v, weiter nach %v", getroffen, e, n.sperreNach.Sub(n.zeitpunkt))
	}
}

func TestT2medTexteOhneInhalte(t *testing.T) {
	for _, g := range []t2medGrund{t2medUnruhe, t2medOhneDaten, t2medEingabe, t2medAnderes, t2medKeineMaske, t2medFeldName, t2medFeldPw, t2medZeitUm,
		t2medOhneHaken, t2medOhneAblage, t2medInnerFehler, t2medTippFehler, t2medBelegt} {
		p, s := t2medGrundText(g)
		if p == "" || strings.Contains(p+s, tName) || (s != "" && !strings.HasPrefix(s, "T2med: Bitte selbst anmelden – ")) {
			t.Errorf("%s: %q / %q", g, p, s)
		}
	}
	if d := t2medSperrzeit("cbeispiel", "kurz"); d != 3*time.Second {
		t.Error(d)
	}
	if d := t2medSperrzeit(strings.Repeat("a", 128), strings.Repeat("b", 128)); d != t2medSperreMax {
		t.Error(d)
	}
}

func TestT2medSperreEntscheidet(t *testing.T) {
	jetzt := time.Unix(1_800_000_000, 0)
	var s t2medSperre
	const umschalt, k, maus = 0xA0, 0x4B, t2medMausAb + 1
	if s.Ereignis(umschalt, false, false, false, jetzt) || s.Ereignis(maus, false, false, false, jetzt) {
		t.Fatal("ohne Sperre kommt alles an")
	}
	s.Sperren(jetzt.Add(time.Second))
	if !s.Ereignis(umschalt, false, false, true, jetzt) {
		t.Fatal("Wiederholung einer gehaltenen Taste aufhalten")
	}
	if s.Ereignis(umschalt, true, false, true, jetzt) || s.Ereignis(maus, true, false, true, jetzt) {
		t.Fatal("Loslassen einer vorher gedrückten Taste muss ankommen, sonst bliebe sie hängen")
	}
	if !s.Ereignis(k, false, false, false, jetzt) || !s.Ereignis(k, true, false, false, jetzt) || !s.Ereignis(maus, false, false, false, jetzt) || !s.Rad(jetzt) {
		t.Fatal("während der Sperre aufhalten")
	}
	if s.Ereignis(k, false, true, false, jetzt) || s.Ereignis(k, true, true, false, jetzt) {
		t.Fatal("eigene Tasten kommen an")
	}
	// Obergrenze: danach kommt alles wieder an, nur das Loslassen der aufgehaltenen Maustaste nicht
	spaeter := jetzt.Add(time.Second)
	if s.Aktiv(spaeter) || !s.Ereignis(maus, true, false, false, spaeter) || s.Ereignis(k, false, false, false, spaeter) {
		t.Fatal("nach der Obergrenze")
	}
	tasten, klicks, eigene, letzte := s.Stand()
	if tasten != 2 || klicks != 1 || eigene != 2 || !letzte.Equal(spaeter) {
		t.Fatal(tasten, klicks, eigene, letzte)
	}
	// Umschalt während der Sperre gedrückt und darüber hinaus gehalten: Die Wiederholung kommt an, dann muss auch das Loslassen ankommen
	s.Sperren(jetzt.Add(time.Second))
	if !s.Ereignis(umschalt, false, false, false, jetzt) || s.Ereignis(umschalt, false, false, false, spaeter) || s.Ereignis(umschalt, true, false, true, spaeter) {
		t.Fatal("Umschalt bliebe hängen")
	}
	s.Sperren(jetzt.Add(time.Minute))
	s.Sperren(time.Time{})
	if s.Aktiv(jetzt) {
		t.Fatal("aufgehoben")
	}
}

// Je Auflegen höchstens ein Tippen, auch wenn T2med nach der Anmeldung ein neues Fenster zeigt; erst nach dem Hauptfenster wieder.
func TestT2medNurEinVersuch(t *testing.T) {
	var tp T2medTipper
	jetzt := time.Now()
	f := T2medFenster{An: true, Nr: 5, Titel: "T2med", Kennung: t2medKennung(tName), Wechseln: true}
	if tp.Was(f, 0x10, "T2med", "", false) != "wechseln" {
		t.Fatal("wechseln")
	}
	tp.Erledigt("w", 5, 0x10, jetzt)
	tp.Abschliessen(5)
	tp.Getippt(f.Kennung, jetzt)
	for i := 0; i < 120; i++ { // die Maske steht als neues Fenster eine Minute da: gescheitert oder langsam
		tp.Sehen(100, true, jetzt.Add(time.Duration(i)*500*time.Millisecond))
		if w := tp.Was(f, 0x20, "T2med", "", true); w != "" {
			t.Fatal("zweites Tippen im neuen Fenster:", w)
		}
	}
	// Kurz ein anderes Bild (Fehlermeldung, Ladebild), dann wieder die Maske: immer noch nicht
	jetzt = jetzt.Add(2 * time.Minute)
	tp.Sehen(100, false, jetzt)
	tp.Sehen(100, false, jetzt.Add(time.Second))
	tp.Sehen(100, true, jetzt.Add(2*time.Second))
	if tp.Was(f, 0x30, "T2med", "", true) != "" {
		t.Fatal("Hauptfenster war nicht lange genug da")
	}
	// Zweimal kurz, dazwischen war ein anderes Programm vorn: zählt nicht als Hauptfenster
	tp.Sehen(100, false, jetzt.Add(10*time.Second))
	tp.Sehen(100, false, jetzt.Add(20*time.Second))
	tp.Sehen(100, true, jetzt.Add(21*time.Second))
	if tp.Was(f, 0x30, "T2med", "", true) != "" {
		t.Fatal("Hauptfenster war nicht ununterbrochen zu sehen")
	}
	// Hauptfenster (langsame Anmeldung, daher unbekannt, wer): nicht noch einmal wechseln
	jetzt = jetzt.Add(time.Minute)
	for i := 0; i < 10; i++ {
		tp.Sehen(100, false, jetzt.Add(time.Duration(i)*500*time.Millisecond))
		if w := tp.Was(f, 0x40, "T2med", "", false); w != "" {
			t.Fatal("nach der Anmeldung noch einmal:", w)
		}
	}
	// T2med sperrt später wieder: jetzt darf erneut getippt werden
	tp.Sehen(100, true, jetzt.Add(time.Hour))
	if tp.Was(f, 0x40, "T2med", "", true) != "maske" {
		t.Fatal("nach dem Hauptfenster wieder möglich")
	}
	tp.Abschliessen(5)
	f.Nr = 6
	if tp.Was(f, 0x40, "T2med", "", true) != "maske" {
		t.Fatal("neues Auflegen: neuer Versuch")
	}
}
