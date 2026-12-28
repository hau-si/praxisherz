package main

import (
	"strings"
	"sync"
	"time"
)

// Tippen in die Anmeldemaske von T2med: Ablauf, Prüfungen, Abbruch und Aufräumen, ohne Windows-Aufrufe (die stehen hinter t2medHand in
// t2med_tippen_windows.go), damit sich jeder Zwischenfall mit einer nachgestellten Maske prüfen lässt (t2med_tippen_test.go).
//
// Anlass (Meldung des Nutzers 23.12.2026): Klickt oder tippt jemand kurz vorher oder währenddessen, stünde das Passwort lesbar im Feld
// Benutzername. Deshalb gilt:
//   - Solange jemand klickt oder tippt, fängt der Agent gar nicht erst an (t2medRuhe).
//   - Während er tippt, nimmt der PC für höchstens t2medSperreMax keine Klicks und Tasten an (t2medSperre). Geht das nicht: kein Tippen.
//   - Das Passwort kommt erst, wenn nachgewiesen ist, wo der Cursor steht: Der Benutzername lässt sich aus dem Feld wieder herauskopieren;
//     im Feld danach steht ein harmloses Probezeichen, das sich nicht herauskopieren lässt; und ein Feld zurück steht der Benutzername
//     unverändert. „Es lässt sich nichts kopieren“ allein genügt nicht: Das gilt auch für ein leeres, lesbares Feld.
//   - Vor jedem Zeichen: T2med vorn, Sperre wirkt, keine Eingabe durchgerutscht. Sonst sofort Schluss.
//   - Vor „Anmelden“ noch einmal: Im Feld Benutzername steht genau der Benutzername (also nichts vom Passwort). Das Passwort selbst wird nie
//     kopiert; stünde es doch lesbar da, käme es sonst in die Zwischenablage und in deren Verlauf.
//   - Im Zweifel hört der Agent auf und bittet die Person, sich selbst anzumelden. Kein zweiter Versuch (Gefahr der Kontosperre).

const (
	t2medRuhe        = 500 * time.Millisecond // so lange darf vor dem Beginn niemand geklickt oder getippt haben
	t2medSperreMax   = 5 * time.Second        // nie länger sperren (Regelfall: 3 s, siehe t2medSperrzeit)
	t2medWegMax      = 2 * time.Second        // Sperre für „Benutzer wechseln“
	t2medWegLang     = 3 * time.Second        // danach, solange die Person noch tippt
	t2medMaskeMax    = 6 * time.Second        // so lange auf die Maske mit Benutzername und Passwort warten
	t2medMaskeRuhig  = 400 * time.Millisecond // so lange muss sie dann unverändert vorn stehen
	t2medReaktion    = 800 * time.Millisecond // so lange darf T2med für Strg+C brauchen
	t2medStillMin    = 200 * time.Millisecond // so lange muss die Zwischenablage im Passwortfeld unverändert bleiben (mindestens)
	t2medStartProbe  = 500 * time.Millisecond // so lange bei der Probe am Anfang (Sperrmaske oder schon die Maske mit Benutzername?)
	t2medAufraeumMax = time.Second            // Sperre zum Aufräumen nach einem Abbruch
	t2medNachlauf    = 300 * time.Millisecond // Sperre erst lösen, wenn so lange nichts mehr geklickt oder getippt wurde
	t2medProbe       = "x"
	t2medMarke       = "Praxisherz: Anmeldung in T2med" // steht während der Prüfungen in der Zwischenablage
)

// t2medSperrzeit: längste Sperre beim Tippen von Benutzername und Passwort.
func t2medSperrzeit(benutzer, passwort string) time.Duration {
	d := 3 * time.Second
	if n := len([]rune(benutzer)) + len([]rune(passwort)); n > 40 {
		d += time.Duration(n-40) * 20 * time.Millisecond
	}
	return min(d, t2medSperreMax)
}

// T2medLage: Momentaufnahme unmittelbar vor einem Tastendruck.
type T2medLage struct {
	Vorn     bool // das Fenster ist vorn
	Gesperrt bool // Klicks und Tasten der Person kommen gerade nirgends an (und die Haken leben)
	Beruehrt bool // seit Beginn der Sperre ist doch eine fremde Eingabe durchgekommen
}

// t2medHand: was der Ablauf vom PC braucht.
type t2medHand interface {
	// Eingaben der Person. Beobachten setzt die Haken (false = geht nicht); erst Sperren hält Eingaben auf, höchstens so lange wie angegeben.
	Beobachten() bool
	Sperren(hoechstens time.Duration)
	Freigeben()
	Ende()                       // Haken lösen; muss jederzeit und mehrfach aufrufbar sein
	Eingaben() (tasten, all int) // seit Beobachten angekommen, also nicht aufgehalten
	Ruhe() time.Duration         // seit der letzten Eingabe der Person, auch einer aufgehaltenen
	Gedrueckt() bool             // Maustaste, Umschalt, Strg, Alt oder Windows-Taste ist unten
	Lage(fenster uintptr) T2medLage
	// Fenster
	Maske(fenster uintptr) bool
	NeueMaske(alt uintptr) uintptr // anderes Fenster von T2med mit Anmeldemaske vorn (0 = keins)
	Klartextfeld(fenster uintptr) bool
	// Tasten: false = kam nicht an oder die Haken leben nicht mehr. Ein Zeichen gilt als ein Schritt.
	Taste(name string) bool
	Zeichen(r rune) bool
	Umkehren() // Zeichen kamen vertauscht an (Feststelltaste): ab jetzt so senden, dass sie nicht wirkt
	// Zwischenablage
	AblageSichern() bool
	AblageSetzen(text string) bool
	AblageText() (string, bool)
	AblageZurueck()

	Warten(d time.Duration)
	Jetzt() time.Time
}

// Gründe, warum der Agent nicht (weiter) getippt hat.
type t2medGrund string

const (
	t2medGut         t2medGrund = ""
	t2medUnruhe      t2medGrund = "unruhe"      // noch nicht begonnen: Es wird gerade geklickt oder getippt
	t2medOhneDaten   t2medGrund = "pipe"        // Zugangsdaten nicht erhalten
	t2medEingabe     t2medGrund = "eingabe"     // Klick oder Taste der Person
	t2medAnderes     t2medGrund = "fenster"     // anderes Fenster vorn
	t2medKeineMaske  t2medGrund = "maske"       // Anmeldemaske nicht (mehr) da
	t2medFeldName    t2medGrund = "feld-name"   // Cursor steht nicht im Feld Benutzername
	t2medFeldPw      t2medGrund = "feld-pw"     // Cursor steht nicht nachweislich im Passwortfeld
	t2medZeitUm      t2medGrund = "zeit"        // Sperre abgelaufen
	t2medOhneHaken   t2medGrund = "haken"       // Eingaben lassen sich nicht aufhalten
	t2medOhneAblage  t2medGrund = "ablage"      // Zwischenablage nicht verfügbar
	t2medInnerFehler t2medGrund = "fehler"      // Programmfehler
	t2medTippFehler  t2medGrund = "tasten-aus"  // Tastendruck kam nicht an
	t2medBelegt      t2medGrund = "taste-unten" // Umschalt, Strg o. Ä. bleibt gedrückt
)

// t2medGrundText: fürs Protokoll (nie Inhalte) und für die Sprechblase ("" = keine).
func t2medGrundText(g t2medGrund) (protokoll, person string) {
	const selbst = "T2med: Bitte selbst anmelden – "
	switch g {
	case t2medUnruhe:
		return "Es wird gerade geklickt oder getippt, der Agent wartet", ""
	case t2medOhneDaten:
		return "Zugangsdaten vom Agent-Dienst nicht erhalten", ""
	case t2medEingabe, t2medBelegt:
		return "Es wurde geklickt oder getippt", selbst + "es wurde gerade geklickt oder getippt."
	case t2medAnderes:
		return "ein anderes Fenster kam nach vorn", selbst + "ein anderes Fenster kam dazwischen."
	case t2medKeineMaske:
		return "keine Anmeldemaske erkannt", selbst + "die Anmeldemaske war nicht zu erkennen."
	case t2medFeldName:
		return "Der Cursor stand nicht im Feld Benutzername", selbst + "der Cursor stand nicht im Feld Benutzername."
	case t2medFeldPw:
		return "Der Cursor stand nicht nachweislich im Passwortfeld", selbst + "der Cursor stand nicht im Passwortfeld."
	case t2medZeitUm:
		return "T2med antwortete zu langsam", selbst + "T2med antwortet gerade zu langsam."
	case t2medOhneHaken:
		return "Klicks und Tasten ließen sich nicht aufhalten", selbst + "das Eintippen ging gerade nicht."
	case t2medOhneAblage:
		return "Die Zwischenablage war belegt", selbst + "das Eintippen ging gerade nicht."
	case t2medTippFehler:
		return "Ein Tastendruck kam nicht an", selbst + "das Eintippen ging gerade nicht."
	case t2medInnerFehler:
		return "Programmfehler", selbst + "das Eintippen ging gerade nicht."
	}
	return "", ""
}

// T2medErgebnis: was der Ablauf hinterlässt (ohne Inhalte).
type T2medErgebnis struct {
	Grund    t2medGrund
	Fehler   string  // nur bei t2medOhneDaten: Grund der Pipe
	Fenster  uintptr // zuletzt benutztes Fenster (nach dem Benutzerwechsel vielleicht ein neues)
	Neu      bool    // Maske war ein neues Fenster
	Daten    bool    // Zugangsdaten abgeholt
	Kennung  string  // Prüfwert der Person
	Passwort bool    // mindestens ein Zeichen des Passworts getippt
	Fertig   bool    // „Anmelden“ gedrückt
}

type t2medAblauf struct {
	h        t2medHand
	art      string // "maske" oder "wechseln"
	fenster  uintptr
	holen    func() (benutzer, passwort, fehler string)
	benutzer string
	passwort string
	e        T2medErgebnis
	gesichert,
	umgekehrt bool
	reaktion time.Duration // gemessen: so lange braucht T2med für Strg+C
}

// Lauf: einmal anmelden. Haken sind danach immer gelöst und die Zwischenablage ist zurückgegeben – auch nach einem Programmfehler.
func (a *t2medAblauf) Lauf() (e T2medErgebnis) {
	defer func() {
		if recover() != nil { // nichts daraus ins Protokoll: Der Text könnte Inhalte enthalten
			a.e.Grund, a.e.Fertig = t2medInnerFehler, false
		}
		a.e.Fenster = a.fenster
		a.benutzer, a.passwort = "", ""
		e = a.e
	}()
	defer a.h.Ende()
	defer a.nachlauf(0)
	defer a.ablageZurueck()
	if !a.beginnen() || !a.zurMaske() || !a.benutzerTippen() || !a.passwortfeld() || !a.passwortTippen() {
		return
	}
	a.anmelden()
	return
}

func (a *t2medAblauf) ende(g t2medGrund) bool {
	if a.e.Grund == t2medGut {
		a.e.Grund = g
	}
	return false
}

// nachlauf: Wer gerade noch tippt, soll nicht mitten im Wort irgendwo landen: Sperre erst lösen, wenn kurz Ruhe war (oder die Zeit um ist).
// laenger > 0: Tippt sie noch, die Sperre einmal um so viel verlängern.
func (a *t2medAblauf) nachlauf(laenger time.Duration) {
	for a.h.Lage(a.fenster).Gesperrt && a.h.Ruhe() < t2medNachlauf {
		if laenger > 0 {
			a.h.Sperren(laenger)
			laenger = 0
		}
		a.h.Warten(20 * time.Millisecond)
	}
	a.h.Freigeben()
}

func (a *t2medAblauf) ablageZurueck() {
	if a.gesichert {
		a.gesichert = false
		a.h.AblageZurueck()
	}
}

// sicher: Darf jetzt getippt werden? Fragt den PC genau einmal, unmittelbar vor dem Tastendruck.
func (a *t2medAblauf) sicher() bool {
	l := a.h.Lage(a.fenster)
	switch {
	case l.Beruehrt:
		return a.ende(t2medEingabe)
	case !l.Vorn:
		return a.ende(t2medAnderes)
	case !l.Gesperrt:
		return a.ende(t2medZeitUm)
	}
	return true
}

// tasten: der Reihe nach, vor jeder die Prüfung.
func (a *t2medAblauf) tasten(namen ...string) bool {
	for _, n := range namen {
		if !a.sicher() {
			return false
		}
		if !a.h.Taste(n) {
			return a.ende(t2medTippFehler)
		}
		pause := 10 * time.Millisecond
		if n == "tab" || n == "zurueck" {
			pause = 40 * time.Millisecond // das nächste Feld bekommt den Cursor
		}
		a.h.Warten(pause)
	}
	return true
}

func (a *t2medAblauf) text(s string) bool {
	for _, r := range s {
		if !a.sicher() {
			return false
		}
		if !a.h.Zeichen(r) {
			return a.ende(t2medTippFehler)
		}
		a.h.Warten(4 * time.Millisecond)
	}
	return true
}

// kopieren: Marke in die Zwischenablage, Strg+A, Strg+C. Liefert den kopierten Text; kopiert = false, wenn die Marke bis zur Frist stehen blieb
// (Passwortfeld, Knopf oder gar kein Feld). ok = false: abgebrochen. Lässt sich die Ablage am Ende nicht lesen, gilt das nie als „nichts kopiert“.
func (a *t2medAblauf) kopieren(frist time.Duration) (text string, kopiert, ok bool) {
	if !a.h.AblageSetzen(t2medMarke) {
		return "", false, a.ende(t2medOhneAblage)
	}
	if !a.tasten("alles", "kopieren") {
		return "", false, false
	}
	beginn := a.h.Jetzt()
	for {
		t, lesbar := a.h.AblageText()
		if lesbar && t != t2medMarke {
			a.reaktion = max(a.reaktion, a.h.Jetzt().Sub(beginn))
			return t, true, true
		}
		if a.h.Jetzt().Sub(beginn) >= frist {
			if !lesbar {
				return "", false, a.ende(t2medOhneAblage)
			}
			return "", false, true
		}
		a.h.Warten(10 * time.Millisecond)
	}
}

// sperren: Eingaben aufhalten, warten bis nichts mehr gedrückt ist (eine gehaltene Umschalttaste änderte sonst unsere Tasten).
func (a *t2medAblauf) sperren(d time.Duration) bool {
	a.h.Sperren(d)
	for i := 0; a.h.Gedrueckt(); i++ {
		if i >= 40 {
			return a.ende(t2medBelegt)
		}
		a.h.Warten(20 * time.Millisecond)
	}
	if !a.sicher() {
		return false
	}
	if !a.gesichert {
		if !a.h.AblageSichern() {
			return a.ende(t2medOhneAblage)
		}
		a.gesichert = true
	}
	return true
}

// beginnen: Haken setzen, Ruhe abwarten, dann erst die Zugangsdaten holen (der Dienst gibt sie nur wenige Male heraus).
func (a *t2medAblauf) beginnen() bool {
	if !a.h.Beobachten() {
		return a.ende(t2medOhneHaken)
	}
	a.h.Warten(t2medRuhe)
	if _, n := a.h.Eingaben(); n > 0 || a.h.Gedrueckt() || !a.h.Lage(a.fenster).Vorn {
		return a.ende(t2medUnruhe)
	}
	var fehler string
	a.benutzer, a.passwort, fehler = a.holen()
	if a.benutzer == "" || a.passwort == "" {
		a.e.Fehler = fehler
		return a.ende(t2medOhneDaten)
	}
	a.e.Daten, a.e.Kennung = true, t2medKennung(a.benutzer)
	if tasten, _ := a.h.Eingaben(); tasten > 0 { // inzwischen meldet sich jemand selbst an
		return a.ende(t2medEingabe)
	}
	return true
}

// zurMaske: dafür sorgen, dass die Maske mit Benutzername und Passwort da ist, und sperren.
//
// Hauptfenster: Strg+Umschalt+Q. Anmeldemaske: Die Probe zeigt, ob der Cursor schon in einem lesbaren Feld steht (dann ist es bereits die Maske
// mit dem Benutzernamen). Sonst gilt sie als Sperrmaske (Passwortfeld der zuletzt angemeldeten Person hat den Cursor): Tab, Tab, Leertaste =
// „Benutzer wechseln“ (Enter löst in T2med keine Knöpfe aus). Stand der Cursor nicht im Passwortfeld, träfe die Leertaste etwas anderes;
// deshalb wird jede Station vorher geleert, damit selbst ein „Anmelden“ nur ein leeres Passwort hätte. Ein Passwort ist hier nie im Spiel.
func (a *t2medAblauf) zurMaske() bool {
	if !a.sperren(t2medWegMax) {
		return false
	}
	if a.art == "wechseln" {
		if !a.tasten("wechseln") {
			return false
		}
	} else {
		if _, n := a.h.Eingaben(); n > 0 { // Klick in der Zwischenzeit: Dann ist nicht mehr abzuschätzen, was die Leertaste träfe
			return a.ende(t2medEingabe)
		}
		if !a.h.Maske(a.fenster) {
			return a.ende(t2medKeineMaske)
		}
		if !a.tasten("alles") || !a.text(t2medProbe) {
			return false
		}
		text, kopiert, ok := a.kopieren(t2medStartProbe)
		if !ok {
			return false
		}
		if kopiert {
			if !strings.EqualFold(text, t2medProbe) {
				return a.ende(t2medFeldName) // Feld nimmt nichts an
			}
			if !a.sicher() {
				return false
			}
			a.h.Sperren(t2medSperrzeit(a.benutzer, a.passwort)) // ohne Lücke weiter gesperrt
			return true
		}
		if !a.tasten("alles", "entf", "tab", "alles", "entf", "tab") {
			return false
		}
		if text, lesbar := a.h.AblageText(); !lesbar || text != t2medMarke { // Antwort kam verspätet: doch ein lesbares Feld
			return a.ende(t2medZeitUm)
		}
		if !a.tasten("leer") {
			return false
		}
	}
	// Warten, ohne den PC zu sperren. T2med zeigt die Maske vielleicht als eigenes, neues Fenster (Meldung des Nutzers 17.12.2026).
	// Tippt die Person gerade (auf der Sperrmaske vielleicht ihr eigenes Passwort), erst nach einer Pause freigeben: Der Cursor steht jetzt im
	// lesbaren Feld Benutzername.
	a.ablageZurueck()
	tasten0, _ := a.h.Eingaben()
	a.nachlauf(t2medWegLang)
	getippt := func() bool { t, _ := a.h.Eingaben(); return t > tasten0 } // Klicks prüft später der Nachweis; wer tippt, meldet sich selbst an
	ende := a.h.Jetzt().Add(t2medMaskeMax)
	// Die Maske muss kurz unverändert vorn stehen: Gleich nach „Benutzer wechseln“ ist noch die alte zu sehen. Auch der letzte Klick muss kurz
	// her sein: Ein angeklicktes träges Programm kommt erst Augenblicke später nach vorn.
	for seit := a.h.Jetzt(); ; {
		if getippt() {
			return a.ende(t2medEingabe)
		}
		if a.h.Lage(a.fenster).Vorn && a.h.Maske(a.fenster) {
			if a.h.Jetzt().Sub(seit) >= t2medMaskeRuhig && a.h.Ruhe() >= t2medNachlauf {
				break
			}
		} else {
			if neu := a.h.NeueMaske(a.fenster); neu != 0 {
				a.fenster, a.e.Neu = neu, true
			}
			seit = a.h.Jetzt()
		}
		if !a.h.Jetzt().Before(ende) {
			if a.h.Ruhe() < t2medNachlauf {
				return a.ende(t2medEingabe)
			}
			return a.ende(t2medKeineMaske)
		}
		a.h.Warten(50 * time.Millisecond)
	}
	if !a.sperren(t2medSperrzeit(a.benutzer, a.passwort)) {
		return false
	}
	if getippt() { // zwischen Prüfung und Sperre
		return a.ende(t2medEingabe)
	}
	if !a.h.Maske(a.fenster) {
		return a.ende(t2medKeineMaske)
	}
	return true
}

// nameSteht: Lässt sich aus dem Feld mit dem Cursor genau der Benutzername kopieren?
func (a *t2medAblauf) nameSteht() (text string, steht, ok bool) {
	text, kopiert, ok := a.kopieren(t2medReaktion)
	return text, kopiert && text == a.benutzer, ok
}

func (a *t2medAblauf) benutzerTippen() bool {
	for versuch := 0; versuch < 3; versuch++ {
		if !a.tasten("alles") || !a.text(a.benutzer) {
			return a.aufraeumen("alles", "entf")
		}
		text, steht, ok := a.nameSteht()
		if !ok {
			return a.aufraeumen("alles", "entf")
		}
		if steht {
			return true
		}
		// Etwas anderes, aber gleich lang: wohl die Feststelltaste (sie verändert auf der deutschen Tastatur auch Ziffern).
		if !a.umgekehrt && len([]rune(text)) == len([]rune(a.benutzer)) {
			a.umgekehrt = true
			a.h.Umkehren()
			continue
		}
		if a.umgekehrt && strings.EqualFold(text, a.benutzer) { // dann schreibt das Feld selbst groß oder klein
			a.benutzer = text
			return true
		}
		if versuch > 0 {
			break
		}
		a.h.Warten(250 * time.Millisecond) // vielleicht war die Maske noch nicht bereit
	}
	a.ende(t2medFeldName)
	return a.aufraeumen("alles", "entf")
}

// passwortfeld: Nachweis, dass der Cursor im Passwortfeld steht. Am Ende ist das Probezeichen dort markiert; das erste Zeichen ersetzt es.
func (a *t2medAblauf) passwortfeld() bool {
	if !a.tasten("tab", "alles") || !a.text(t2medProbe) || !a.tasten("zurueck") {
		return a.aufraeumen("alles", "entf")
	}
	// Ein Feld zurück steht der Name unverändert: Die Probe ist nicht dort gelandet, und T2med hat alles bis hierher verarbeitet.
	if _, steht, ok := a.nameSteht(); !ok || !steht {
		a.ende(t2medFeldPw)
		return a.aufraeumen("alles", "entf")
	}
	if !a.tasten("tab") {
		return a.aufraeumen("alles", "entf")
	}
	_, kopiert, ok := a.kopieren(min(max(t2medStillMin, 3*a.reaktion), t2medReaktion))
	if !ok {
		return a.aufraeumen("alles", "entf")
	}
	if kopiert || a.h.Klartextfeld(a.fenster) {
		a.ende(t2medFeldPw) // lesbares Feld: hier nie ein Passwort
		return a.aufraeumen("alles", "entf")
	}
	if !a.h.Maske(a.fenster) {
		return a.ende(t2medKeineMaske)
	}
	return true
}

func (a *t2medAblauf) passwortTippen() bool {
	a.e.Passwort = true
	if !a.text(a.passwort) {
		return a.aufraeumen("alles", "entf")
	}
	return true
}

func (a *t2medAblauf) anmelden() bool {
	if !a.tasten("zurueck") {
		return a.aufraeumen("alles", "entf")
	}
	if _, steht, ok := a.nameSteht(); !ok || !steht {
		a.ende(t2medFeldPw)
		return a.aufraeumen("alles", "entf", "tab", "alles", "entf")
	}
	if !a.tasten("tab", "tab", "leer") { // Cursor im Passwortfeld oder auf „Anmelden“
		return a.aufraeumen("alles", "entf", "zurueck", "alles", "entf")
	}
	a.e.Fertig = true
	return true
}

// aufraeumen: das eben Getippte wieder löschen – nur, wenn seitdem niemand etwas berührt hat und noch dieselbe Maske vorn ist. Sonst nichts mehr
// tippen: Strg+A und Entf an der falschen Stelle wären schlimmer als ein Rest in einem verdeckten Feld.
func (a *t2medAblauf) aufraeumen(folge ...string) bool {
	if a.e.Grund == t2medTippFehler {
		return false
	}
	_, vorher := a.h.Eingaben()
	if l := a.h.Lage(a.fenster); !l.Vorn || l.Beruehrt {
		return false
	}
	a.h.Sperren(t2medAufraeumMax) // die alte Sperre ist vielleicht gerade abgelaufen
	if _, n := a.h.Eingaben(); n != vorher || !a.h.Maske(a.fenster) {
		return false
	}
	for _, n := range folge {
		if l := a.h.Lage(a.fenster); !l.Vorn || l.Beruehrt || !l.Gesperrt || !a.h.Taste(n) {
			return false
		}
		a.h.Warten(10 * time.Millisecond)
	}
	return false
}

// t2medSperre: entscheidet für jede Taste und jeden Klick, ob sie bei den Programmen ankommen (Haken in t2med_tippen_windows.go).
//   - Eigene Tasten (Kennzeichen in dwExtraInfo) immer. Alles andere gilt als fremd, auch künstliche Eingaben anderer Programme (Fernwartung,
//     Bildschirmtastatur): Sie verschieben den Cursor genauso.
//   - Außerhalb der Sperre kommt alles an und wird nur gezählt.
//   - Loslassen einer Taste, die schon vor der Sperre unten war, kommt immer an (sonst bliebe z. B. Umschalt hängen).
type t2medSperre struct {
	mu     sync.Mutex
	bis    time.Time // bis dahin aufhalten
	unten  map[uint32]bool
	tasten int // angekommen
	klicks int
	eigene int
	letzte time.Time
}

// Ereignis: nr = Taste (Maustasten ab 0x10000), schonUnten = war nach Windows bereits gedrückt (Wiederholung). true = aufhalten.
func (s *t2medSperre) Ereignis(nr uint32, auf, eigen, schonUnten bool, jetzt time.Time) bool {
	s.mu.Lock()
	defer s.mu.Unlock()
	if eigen {
		s.eigene++
		return false
	}
	if auf {
		s.letzte = jetzt
		if s.unten[nr] {
			delete(s.unten, nr)
			return true
		}
		return false
	}
	s.letzte = jetzt
	if jetzt.Before(s.bis) {
		if !schonUnten {
			if s.unten == nil {
				s.unten = map[uint32]bool{}
			}
			s.unten[nr] = true
		}
		return true
	}
	delete(s.unten, nr) // über die Sperre hinaus gehalten: Die Wiederholung kommt an, also auch das Loslassen (sonst hinge die Taste)
	if nr >= t2medMausAb {
		s.klicks++
	} else {
		s.tasten++
	}
	return false
}

const t2medMausAb = 0x10000

// Rad: Mausrad aufhalten? (verstellt manche Auswahlfelder; gilt sonst nicht als Eingabe)
func (s *t2medSperre) Rad(jetzt time.Time) bool { return s.Aktiv(jetzt) }

func (s *t2medSperre) Aktiv(jetzt time.Time) bool {
	s.mu.Lock()
	defer s.mu.Unlock()
	return jetzt.Before(s.bis)
}

// Sperren: bis = Nullzeit hebt die Sperre auf.
func (s *t2medSperre) Sperren(bis time.Time) {
	s.mu.Lock()
	defer s.mu.Unlock()
	s.bis = bis
}

func (s *t2medSperre) Stand() (tasten, klicks, eigene int, letzte time.Time) {
	s.mu.Lock()
	defer s.mu.Unlock()
	return s.tasten, s.klicks, s.eigene, s.letzte
}
