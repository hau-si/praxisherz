package main

import (
	"encoding/hex"
	"encoding/json"
	"errors"
	"net/http"
	"regexp"
	"sync/atomic"
	"time"
)

// Anmeldung mit Mitarbeiterkarte: Der Agent beobachtet den Kartenleser des PCs. Liegt eine Karte auf, reicht er nur die
// Befehle des Servers an die Karte durch und die Antworten zurück (/agent/karte); geprüft wird auf dem Server, hier liegt
// kein Schlüssel. Wird eine anerkannte Karte abgenommen, meldet er das und sperrt auf Wunsch den Rechner.

// KartenTakt: Abstand zwischen zwei Blicken auf den Leser.
var KartenTakt = 500 * time.Millisecond

// kartenWiederholung: Pause, bevor nach einem Fehler (Server nicht erreichbar) dieselbe Karte erneut gemeldet wird.
var kartenWiederholung = 5 * time.Second

// kartenNeuVersuch: Pause, bevor eine Karte erneut geprüft wird, deren Lesen gestört war. Windows setzt eine frisch aufgelegte Karte
// oft kurz zurück; antwortet sie gerade dann nicht, lehnt der Server ab („Bitte neu auflegen“). Ohne neuen Versuch bliebe der
// Sichtschutz liegen, bis die Karte abgenommen und neu aufgelegt wird.
var kartenNeuVersuch = time.Second

// kartenUhr: in Tests ersetzbar.
var kartenUhr = time.Now

const (
	kartenSperrenMax = 1800 // Sekunden: längste Verzögerung, die der Agent annimmt
	kartenRunden     = 12   // höchstens so viele Antworten an den Server je Auflegen
	kartenBefehle    = 8    // höchstens so viele Befehle je Runde
	kartenLaenge     = 300  // Byte je Befehl
	kartenVersuche   = 4    // so oft je Auflegen neu versuchen, wenn das Lesen gestört war
)

// Leserstand: ein Leser mit dem, was gerade in ihm steckt oder auf ihm liegt.
type Leserstand struct {
	Name  string
	ATR   []byte
	Karte bool
	// Zaehler: Zahl der Karten-Ereignisse (Auflegen, Abnehmen) des Lesers, soweit das System sie meldet (Windows), sonst 0.
	// Alle DESFire-Karten melden dieselbe ATR; nur daran sieht der Agent einen schnellen Wechsel von einer Karte zur nächsten.
	Zaehler uint16
}

// Kartenverbindung zur Karte in einem Leser.
type Kartenverbindung interface {
	Senden(apdu []byte) ([]byte, error)
	Schliessen()
}

// Kartenleser kapselt PC/SC (Windows: karte_windows.go; Tests: Ersatz).
type Kartenleser interface {
	Lesen() ([]Leserstand, error)
	Verbinden(leser string) (Kartenverbindung, error)
}

// KartenAnfrage und KartenAntwort: Gespräch mit dem Server.
type KartenAnfrage struct {
	Ereignis  string   `json:"ereignis"`
	ATR       string   `json:"atr,omitempty"`
	Vorgang   string   `json:"vorgang,omitempty"`
	Antworten []string `json:"antworten,omitempty"`
}

type KartenAntwort struct {
	Vorgang string   `json:"vorgang"`
	Apdus   []string `json:"apdus"`
	Fertig  bool     `json:"fertig"`
	Ok      bool     `json:"ok"`
	Sperren bool     `json:"sperren"`
	// SperrenNach: Sekunden zwischen Abnehmen und Sperren (0 = sofort). In dieser Zeit kann die nächste Person ihre Karte auflegen.
	SperrenNach int `json:"sperren_nach"`
	// Schutz: Beim Abnehmen den Bildschirm abdecken (Sichtschutz); nil = nicht.
	Schutz *SchutzVorgabe `json:"schutz"`
	// T2med: Zugangsdaten für das Anmeldefenster von T2med (nur wenn eingeschaltet); nie protokollieren.
	T2med *T2medVorgabe `json:"t2med"`
	// Angelernt: Die Karte wurde gerade angelernt (Erfolg, aber keine Anmeldung).
	Angelernt bool   `json:"angelernt"`
	Meldung   string `json:"meldung"`
}

// SchutzVorgabe: was der Server zum Sichtschutz dieses PCs mitgibt.
type SchutzVorgabe struct {
	Aussehen string `json:"aussehen"`
	Marke    string `json:"marke"`
	Praxis   string `json:"praxis"`
	Knoepfe  bool   `json:"knoepfe"` // „Abmelden“ und „Herunterfahren“ zeigen
	Stempel  bool   `json:"stempel"` // „Pause beginnen“ und „Ausstempeln“ zeigen
}

// kartenGenannt: Namen stehen in den Meldungen des Servers in Anführungszeichen („gehört schon zu …“).
var kartenGenannt = regexp.MustCompile(`„[^“]*“`)

// Kartenwaechter hält den Zustand zwischen zwei Blicken auf den Leser.
type Kartenwaechter struct {
	Leser     Kartenleser
	Server    func(KartenAnfrage) (KartenAntwort, error)
	Sperren   func() error
	Protokoll func(format string, args ...any)
	// Schutz legt den Sichtschutz auf (Vorgabe) oder nimmt ihn weg (nil).
	Schutz func(v *SchutzVorgabe)
	// T2med übernimmt die Zugangsdaten für T2med (nil = weg). Nur im Arbeitsspeicher halten.
	T2med func(v *T2medVorgabe)

	leser     string // Leser mit der behandelten Karte ("" = keine)
	atr       string
	ok        bool          // Server hat die Karte anerkannt
	sperren   bool          // beim Abnehmen den Rechner sperren
	nach      time.Duration // … erst nach dieser Zeit
	sperrAb   time.Time     // Karte ist abgenommen, Sperren steht aus (Nullwert = nichts steht aus)
	schutz    *SchutzVorgabe
	bereit    bool        // beim ersten Blick einen liegengebliebenen Sichtschutz behandelt
	geoeffnet atomic.Bool // Server meldet: Sichtschutz mit Passwort aufgehoben
	t2medWeg  atomic.Bool // Server meldet: Zugangsdaten für T2med gelten nicht mehr
	t2medDa   bool        // Zugangsdaten sind übergeben
	fehlt     int         // so oft nacheinander nicht gesehen (ein kurzer Aussetzer ist kein Abnehmen)
	zaehler   uint16      // Ereigniszähler des Lesers beim Auflegen der behandelten Karte
	versuche  int         // gestörte Versuche mit der aufliegenden Karte
	naechste  time.Time
	liegt     atomic.Bool
}

// Liegt: Eine vom Server anerkannte Karte liegt auf (Lebenszeichen für /agent/abholen).
func (k *Kartenwaechter) Liegt() bool { return k.liegt.Load() }

func (k *Kartenwaechter) log(format string, args ...any) {
	if k.Protokoll != nil {
		k.Protokoll(format, args...)
	}
}

// Schritt: ein Blick auf die Leser.
func (k *Kartenwaechter) Schritt() {
	staende, _ := k.Leser.Lesen() // Fehler (kein Leser, Dienst aus) = nichts liegt auf
	if k.geoeffnet.Swap(false) && k.leser == "" {
		// Jemand hat sich am Sichtschutz mit Passwort ausgewiesen und arbeitet ohne Karte: Sichtschutz weg, nicht mehr sperren.
		k.sperrAb = time.Time{}
		k.schutzSetzen(nil)
		k.log("Sichtschutz mit Passwort aufgehoben")
	}
	if k.t2medWeg.Swap(false) && k.t2medDa {
		k.t2medSetzen(nil)
		k.log("T2med-Anmeldung gesperrt, bis sich die Person wieder mit Passwort anmeldet")
	}
	defer k.sperrenWennFaellig()
	if k.leser != "" {
		for _, s := range staende {
			if s.Name == k.leser && s.Karte && hex.EncodeToString(s.ATR) == k.atr {
				if s.Zaehler-k.zaehler >= 2 {
					// Abgenommen und wieder aufgelegt, schneller als ein Blick auf den Leser: Es kann eine andere Karte sein.
					k.log("Kartenwechsel erkannt")
					k.abgenommen()
					return
				}
				k.fehlt = 0
				return
			}
		}
		if k.fehlt++; k.fehlt < 2 {
			return
		}
		k.abgenommen()
		return
	}
	if time.Now().Before(k.naechste) {
		return
	}
	for _, s := range staende {
		if s.Karte && len(s.ATR) > 0 {
			k.aufgelegt(s)
			return
		}
	}
	k.versuche = 0 // keine Karte: Die nächste bekommt wieder alle Versuche
}

// gestoert: Lesen der Karte gestört. Bis kartenVersuche gleich noch einmal, danach mit der üblichen Pause; die Karte gilt nicht
// als behandelt (sonst bliebe der Sichtschutz liegen, bis jemand sie abnimmt und neu auflegt).
func (k *Kartenwaechter) gestoert(grund error) {
	k.versuche++
	if k.versuche < kartenVersuche {
		k.naechste = time.Now().Add(kartenNeuVersuch)
		k.log("Karte nicht vollständig gelesen (%v), neuer Versuch", grund)
		return
	}
	k.naechste = time.Now().Add(kartenWiederholung)
	k.log("Karte nicht lesbar: %v", grund)
}

func (k *Kartenwaechter) abgenommen() {
	war, sperren, nach, schutz := k.ok, k.sperren, k.nach, k.schutz
	k.leser, k.atr, k.ok, k.sperren, k.nach, k.fehlt, k.schutz = "", "", false, false, 0, 0, nil
	k.liegt.Store(false)
	k.t2medSetzen(nil)
	if !war {
		return
	}
	if schutz != nil {
		k.schutzSetzen(schutz) // zuerst: Der Bildschirm soll sofort verdeckt sein
	}
	// Erst sperren, dann melden: Der Bildschirm soll auch ohne Netz sofort zu sein. Mit Verzögerung wird nur vorgemerkt;
	// abgemeldet wird trotzdem sofort.
	if sperren {
		k.sperrAb = kartenUhr().Add(nach)
		k.sperrenWennFaellig()
		if !k.sperrAb.IsZero() {
			k.log("Karte abgenommen: Rechner wird in %d Sekunden gesperrt, wenn keine Karte aufgelegt wird", int(nach/time.Second))
		}
	}
	if _, err := k.Server(KartenAnfrage{Ereignis: "entfernt"}); err != nil {
		k.log("Karte abgenommen, Meldung an den Server gescheitert: %v", err) // das nächste Lebenszeichen holt es nach
	} else {
		k.log("Karte abgenommen: abgemeldet")
	}
}

// sperrenWennFaellig sperrt den Rechner, sobald die Frist nach dem Abnehmen um ist und niemand eine anerkannte Karte aufgelegt hat.
func (k *Kartenwaechter) sperrenWennFaellig() {
	if k.sperrAb.IsZero() || k.ok || kartenUhr().Before(k.sperrAb) {
		return
	}
	k.sperrAb = time.Time{}
	if k.Sperren == nil {
		return
	}
	if err := k.Sperren(); err != nil {
		k.log("Rechner sperren gescheitert: %v", err)
	}
}

func (k *Kartenwaechter) t2medSetzen(v *T2medVorgabe) {
	k.t2medDa = v != nil
	if k.T2med != nil {
		k.T2med(v)
	}
}

func (k *Kartenwaechter) schutzSetzen(v *SchutzVorgabe) {
	if k.Schutz != nil {
		k.Schutz(v)
	}
}

// Oeffnen: Der Server meldet, dass der Sichtschutz mit Passwort aufgehoben wurde (aus der Abfrage des Agents, anderer Thread).
func (k *Kartenwaechter) Oeffnen() { k.geoeffnet.Store(true) }

// T2medVergessen: Der Server gibt die Zugangsdaten für T2med nicht mehr frei (aus der Abfrage des Agents, anderer Thread).
func (k *Kartenwaechter) T2medVergessen() { k.t2medWeg.Store(true) }

// Abmelden: Der Wächter hört auf (Funktion ausgeschaltet): aufliegende Karte gilt als abgenommen, ohne den Rechner zu sperren.
func (k *Kartenwaechter) Abmelden() {
	k.sperrAb = time.Time{}
	if !k.bereit || k.leser != "" {
		k.bereit = true
		k.schutzSetzen(nil) // auch einen Sichtschutz aus einem früheren Lauf wegnehmen
	}
	k.schutz = nil
	if k.leser == "" {
		return
	}
	k.sperren = false
	k.abgenommen()
}

func (k *Kartenwaechter) aufgelegt(s Leserstand) {
	antwort, err := k.Server(KartenAnfrage{Ereignis: "aufgelegt", ATR: hex.EncodeToString(s.ATR)})
	if err != nil {
		k.naechste = time.Now().Add(kartenWiederholung)
		k.log("Karte aufgelegt, Server nicht erreichbar: %v", err)
		return
	}
	var v Kartenverbindung
	var stoerung error // Fehler beim Senden an die Karte (dann prüft der Agent die Karte erneut)
	defer func() {
		if v != nil {
			v.Schliessen()
		}
	}()
	for runde := 0; !antwort.Fertig; runde++ {
		if runde >= kartenRunden || len(antwort.Apdus) == 0 || len(antwort.Apdus) > kartenBefehle {
			k.log("Karte: Gespräch mit dem Server abgebrochen")
			antwort = KartenAntwort{Fertig: true}
			break
		}
		if v == nil {
			if v, err = k.Leser.Verbinden(s.Name); err != nil {
				k.gestoert(err)
				return
			}
		}
		antworten := make([]string, 0, len(antwort.Apdus))
		for _, h := range antwort.Apdus {
			apdu, e := hex.DecodeString(h)
			if e != nil || len(apdu) < 4 || len(apdu) > kartenLaenge {
				break
			}
			r, e := v.Senden(apdu)
			if e != nil {
				// Karte weg oder Leserfehler: Der Server bekommt, was bis hierher kam, und bricht ab; danach neuer Versuch.
				stoerung = e
				break
			}
			antworten = append(antworten, hex.EncodeToString(r))
		}
		if antwort, err = k.Server(KartenAnfrage{Ereignis: "antwort", Vorgang: antwort.Vorgang, Antworten: antworten}); err != nil {
			k.naechste = time.Now().Add(kartenWiederholung)
			k.log("Karte: Server nicht erreichbar: %v", err)
			return
		}
	}
	if !antwort.Ok && stoerung != nil {
		k.gestoert(stoerung)
		return
	}
	// Behandelt: Bis diese Karte abgenommen wird, fragt der Agent nicht erneut (auch nicht bei einer fremden Karte).
	k.leser, k.atr, k.fehlt, k.zaehler, k.versuche = s.Name, hex.EncodeToString(s.ATR), 0, s.Zaehler, 0
	// Beim Anlernen meldet der Server Erfolg, aber niemand ist angemeldet.
	k.ok = antwort.Ok && !antwort.Angelernt
	k.sperren = k.ok && antwort.Sperren
	k.nach = time.Duration(min(max(antwort.SperrenNach, 0), kartenSperrenMax)) * time.Second
	k.schutz = nil
	if k.ok {
		k.sperrAb = time.Time{} // die nächste Person hat rechtzeitig aufgelegt
		k.geoeffnet.Store(false)
		k.t2medWeg.Store(false)
		k.schutz = antwort.Schutz
		k.schutzSetzen(nil)
		k.t2medSetzen(antwort.T2med)
	} else {
		k.t2medSetzen(nil)
	}
	k.liegt.Store(k.ok)
	switch {
	case k.ok:
		k.log("Karte anerkannt") // nie, wessen Karte (die Meldung nennt den Namen)
	case antwort.Ok:
		k.log("Karte: %s", antwort.Meldung)
	default:
		k.log("Karte nicht anerkannt: %s", kartenGenannt.ReplaceAllString(antwort.Meldung, "(Name weggelassen)"))
	}
}

// Schleife: läuft bis stop; an() sagt, ob die Kartenanmeldung eingeschaltet ist.
func (k *Kartenwaechter) Schleife(stop <-chan struct{}, an func() bool) {
	for {
		if an() {
			k.Schritt()
		} else {
			k.Abmelden()
		}
		select {
		case <-stop:
			return
		case <-time.After(KartenTakt):
		}
	}
}

// kartenServer: Gespräch über /agent/karte mit dem Zugang des Agents.
func kartenServer(verbindung func() (string, *http.Client), token func() string) func(KartenAnfrage) (KartenAntwort, error) {
	return func(a KartenAnfrage) (KartenAntwort, error) {
		var r KartenAntwort
		adresse, client := verbindung()
		body, err := json.Marshal(a)
		if err != nil {
			return r, err
		}
		if err := anfrage(client, http.MethodPost, adresse+"/agent/karte", "Bearer "+token(), body, &r); err != nil {
			return r, err
		}
		if !r.Fertig && r.Vorgang == "" {
			return r, errors.New("Antwort des Servers unvollständig")
		}
		return r, nil
	}
}
