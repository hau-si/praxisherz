package main

import (
	"encoding/hex"
	"encoding/json"
	"errors"
	"fmt"
	"io"
	"net/http"
	"net/http/httptest"
	"strings"
	"testing"
	"time"
)

// Ersatz für Leser und Karte: merkt sich die Befehle und antwortet wie vorgegeben.
type testLeser struct {
	staende  []Leserstand
	befehle  []string
	antwort  map[string]string // Befehl (Hex) → Antwort (Hex)
	kaputt   bool
	offen    int
	verbunde int
}

func (t *testLeser) Lesen() ([]Leserstand, error) {
	if t.kaputt {
		return nil, errors.New("kein Kartendienst")
	}
	return t.staende, nil
}

func (t *testLeser) Verbinden(string) (Kartenverbindung, error) {
	t.offen++
	t.verbunde++
	return t, nil
}

func (t *testLeser) Senden(apdu []byte) ([]byte, error) {
	h := hex.EncodeToString(apdu)
	t.befehle = append(t.befehle, h)
	a, ok := t.antwort[h]
	if !ok {
		return nil, errors.New("Karte antwortet nicht")
	}
	return hex.DecodeString(a)
}

func (t *testLeser) Schliessen() { t.offen-- }

var testATR = []byte{0x3b, 0x81, 0x80, 0x01, 0x80, 0x80}

func waechter(l *testLeser, server func(KartenAnfrage) (KartenAntwort, error), gesperrt *int) *Kartenwaechter {
	return &Kartenwaechter{Leser: l, Server: server, Sperren: func() error { *gesperrt++; return nil }}
}

func TestKarteAuflegenUndAbnehmen(t *testing.T) {
	l := &testLeser{antwort: map[string]string{"ffca000000": "041122334455669000", "90aa0000010000": "00112233445566778899aabbccddeeff91af", "90af000000": "9100"}}
	var anfragen []KartenAnfrage
	server := func(a KartenAnfrage) (KartenAntwort, error) {
		anfragen = append(anfragen, a)
		switch {
		case a.Ereignis == "aufgelegt":
			return KartenAntwort{Vorgang: "v1", Apdus: []string{"ffca000000", "90aa0000010000"}}, nil
		case a.Ereignis == "antwort" && len(a.Antworten) == 2:
			return KartenAntwort{Vorgang: "v1", Apdus: []string{"90af000000"}}, nil
		case a.Ereignis == "antwort":
			return KartenAntwort{Fertig: true, Ok: true, Sperren: true, Meldung: "Carla"}, nil
		}
		return KartenAntwort{Fertig: true, Ok: true}, nil
	}
	gesperrt := 0
	k := waechter(l, server, &gesperrt)
	k.Schritt()
	if len(anfragen) != 0 || k.Liegt() {
		t.Fatal("ohne Karte darf nichts geschehen")
	}
	l.staende = []Leserstand{{Name: "Kontakt", Karte: false}, {Name: "Leser PICC 0", ATR: testATR, Karte: true}}
	k.Schritt()
	if !k.Liegt() || len(anfragen) != 3 || anfragen[0].ATR != "3b8180018080" || anfragen[1].Vorgang != "v1" ||
		strings.Join(anfragen[1].Antworten, ",") != "041122334455669000,00112233445566778899aabbccddeeff91af" || anfragen[2].Antworten[0] != "9100" {
		t.Fatalf("Gespräch falsch: %+v", anfragen)
	}
	if l.offen != 0 || l.verbunde != 1 {
		t.Fatalf("Verbindung zur Karte nicht genau einmal geöffnet und wieder geschlossen: %d/%d", l.offen, l.verbunde)
	}
	// Karte bleibt liegen: keine weiteren Anfragen
	for i := 0; i < 5; i++ {
		k.Schritt()
	}
	if len(anfragen) != 3 {
		t.Fatal("aufliegende Karte wird nicht erneut geprüft")
	}
	// Ein einzelner Aussetzer ist kein Abnehmen
	l.staende = nil
	k.Schritt()
	l.staende = []Leserstand{{Name: "Leser PICC 0", ATR: testATR, Karte: true}}
	k.Schritt()
	if !k.Liegt() || gesperrt != 0 || len(anfragen) != 3 {
		t.Fatal("kurzer Aussetzer darf nicht abmelden")
	}
	// Abnehmen: sperren und melden; auch wenn der Leser dabei ganz verschwindet
	l.kaputt = true
	k.Schritt()
	k.Schritt()
	if k.Liegt() || gesperrt != 1 || len(anfragen) != 4 || anfragen[3].Ereignis != "entfernt" {
		t.Fatalf("Abnehmen: liegt=%v gesperrt=%d anfragen=%+v", k.Liegt(), gesperrt, anfragen)
	}
	k.Schritt()
	if gesperrt != 1 || len(anfragen) != 4 {
		t.Fatal("nur einmal sperren und melden")
	}
}

func TestKarteNichtAnerkannt(t *testing.T) {
	l := &testLeser{antwort: map[string]string{}, staende: []Leserstand{{Name: "L", ATR: testATR, Karte: true}}}
	n := 0
	server := func(a KartenAnfrage) (KartenAntwort, error) {
		n++
		return KartenAntwort{Fertig: true, Ok: false, Meldung: "Diese Karte gehört schon zu „carla“."}, nil
	}
	gesperrt := 0
	var zeilen []string
	k := waechter(l, server, &gesperrt)
	k.Protokoll = func(f string, a ...any) { zeilen = append(zeilen, fmt.Sprintf(f, a...)) }
	k.Schritt()
	k.Schritt()
	l.staende = nil
	k.Schritt()
	k.Schritt()
	if n != 1 || gesperrt != 0 || k.Liegt() || l.verbunde != 0 {
		t.Fatalf("fremde Karte: einmal fragen, nie sperren, nichts melden (n=%d, gesperrt=%d)", n, gesperrt)
	}
	if len(zeilen) != 1 || !strings.Contains(zeilen[0], "nicht anerkannt") || strings.Contains(zeilen[0], "carla") {
		t.Fatalf("Protokoll: %v", zeilen)
	}
	// Neu auflegen fragt wieder
	l.staende = []Leserstand{{Name: "L", ATR: testATR, Karte: true}}
	k.Schritt()
	if n != 2 {
		t.Fatal("nach dem Abnehmen wird eine Karte neu gemeldet")
	}
}

func TestKarteAnlernenSperrtNicht(t *testing.T) {
	l := &testLeser{staende: []Leserstand{{Name: "L", ATR: testATR, Karte: true}}}
	var ereignisse []string
	server := func(a KartenAnfrage) (KartenAntwort, error) {
		ereignisse = append(ereignisse, a.Ereignis)
		return KartenAntwort{Fertig: true, Ok: true, Angelernt: true, Meldung: "Karte angelernt."}, nil
	}
	gesperrt := 0
	k := waechter(l, server, &gesperrt)
	k.Schritt()
	l.staende = nil
	k.Schritt()
	k.Schritt()
	if k.Liegt() || gesperrt != 0 || len(ereignisse) != 1 {
		t.Fatalf("Anlernen ist keine Anmeldung: %v, gesperrt=%d", ereignisse, gesperrt)
	}
}

func TestKarteGrenzenUndFehler(t *testing.T) {
	alt := kartenWiederholung
	kartenWiederholung = 20 * time.Millisecond
	defer func() { kartenWiederholung = alt }()
	l := &testLeser{antwort: map[string]string{"ffca000000": "9000"}, staende: []Leserstand{{Name: "L", ATR: testATR, Karte: true}}}
	// Server nicht erreichbar: später erneut versuchen, die Karte gilt nicht als behandelt
	n := 0
	fehler := true
	var letzte KartenAnfrage
	server := func(a KartenAnfrage) (KartenAntwort, error) {
		n++
		letzte = a
		if fehler {
			return KartenAntwort{}, errors.New("kein Netz")
		}
		if a.Ereignis == "aufgelegt" {
			// Zu viele Befehle auf einmal, ein Befehl zu lang oder kein Hex: Der Agent reicht nichts davon durch.
			return KartenAntwort{Vorgang: "v", Apdus: []string{"ffca000000", "zz", "ffca000000"}}, nil
		}
		if n > 40 {
			return KartenAntwort{Fertig: true}, nil
		}
		return KartenAntwort{Vorgang: "v", Apdus: []string{"ffca000000"}}, nil // endet nie von selbst
	}
	gesperrt := 0
	k := waechter(l, server, &gesperrt)
	k.Schritt()
	k.Schritt()
	if n != 1 {
		t.Fatalf("nach einem Fehler nicht sofort wieder fragen (n=%d)", n)
	}
	time.Sleep(30 * time.Millisecond)
	fehler = false
	k.Schritt()
	if len(l.befehle) < 1 || l.befehle[0] != "ffca000000" || len(letzte.Antworten) > 1 {
		t.Fatalf("Befehle: %v, letzte Antworten: %v", l.befehle, letzte.Antworten)
	}
	if n > kartenRunden+3 || k.Liegt() {
		t.Fatalf("Gespräch ohne Ende muss abbrechen (n=%d)", n)
	}
	// Ausschalten: aufliegende, anerkannte Karte wird abgemeldet, ohne zu sperren
	l2 := &testLeser{staende: []Leserstand{{Name: "L", ATR: testATR, Karte: true}}}
	var ereignisse []string
	k2 := waechter(l2, func(a KartenAnfrage) (KartenAntwort, error) {
		ereignisse = append(ereignisse, a.Ereignis)
		return KartenAntwort{Fertig: true, Ok: true, Sperren: true}, nil
	}, &gesperrt)
	k2.Schritt()
	k2.Abmelden()
	if k2.Liegt() || gesperrt != 0 || strings.Join(ereignisse, ",") != "aufgelegt,entfernt" {
		t.Fatalf("Ausschalten: %v, gesperrt=%d", ereignisse, gesperrt)
	}
}

// Der Agent schickt das Lebenszeichen „karte“ und spricht /agent/karte mit seinem Zugang an.
func TestKarteImAgent(t *testing.T) {
	var abholen map[string]any
	var auth string
	srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		body, _ := io.ReadAll(r.Body)
		switch r.URL.Path {
		case "/agent/abholen":
			_ = json.Unmarshal(body, &abholen)
			_, _ = w.Write([]byte(`{"auftraege":[],"stand":"s","name":"PC"}`))
		case "/agent/karte":
			auth = r.Header.Get("Authorization")
			_, _ = w.Write([]byte(`{"fertig":true,"ok":true,"sperren":false,"meldung":"Carla"}`))
		}
	}))
	defer srv.Close()
	l := &testLeser{staende: []Leserstand{{Name: "L", ATR: testATR, Karte: true}}}
	a := &Agent{Ordner: t.TempDir(), Client: srv.Client(), Plattform: &testPlattform{}, Kartenleser: l}
	a.cfg = &Config{ServerAdresse: srv.URL}
	a.ac = AgentConfig{ID: "0123456789abcdef", Token: strings.Repeat("a", 64)}
	a.stand = "s"
	if err := a.Schritt(); err != nil {
		t.Fatal(err)
	}
	if _, da := abholen["karte"]; da {
		t.Fatal("ohne Wächter kein Feld karte")
	}
	stop := make(chan struct{})
	close(stop) // Schleife läuft genau einmal
	a.karteAn.Store(true)
	a.kartenStarten(stop)
	for i := 0; i < 100 && !a.karten.Liegt(); i++ {
		time.Sleep(10 * time.Millisecond)
	}
	if !a.karten.Liegt() || auth != "Bearer "+strings.Repeat("a", 64) {
		t.Fatalf("Karte nicht gemeldet (auth=%q)", auth)
	}
	if err := a.Schritt(); err != nil {
		t.Fatal(err)
	}
	if abholen["karte"] != true {
		t.Fatalf("Lebenszeichen fehlt: %v", abholen)
	}
	var s Soll
	if json.Unmarshal([]byte(`{"karte":{"an":true}}`), &s) != nil || !s.Karte.An {
		t.Fatal("Sollzustand mit Karte nicht gelesen")
	}
}

func TestKarteSperrenMitVerzoegerung(t *testing.T) {
	jetzt := time.Unix(1000, 0)
	kartenUhr = func() time.Time { return jetzt }
	defer func() { kartenUhr = time.Now }()
	var ereignisse []string
	nach := 20
	server := func(a KartenAnfrage) (KartenAntwort, error) {
		ereignisse = append(ereignisse, a.Ereignis)
		return KartenAntwort{Fertig: true, Ok: true, Sperren: true, SperrenNach: nach, Meldung: "Carla"}, nil
	}
	auf := []Leserstand{{Name: "Leser PICC 0", ATR: testATR, Karte: true}}
	l := &testLeser{staende: auf}
	gesperrt := 0
	k := waechter(l, server, &gesperrt)
	abnehmen := func() {
		l.staende = nil
		k.Schritt()
		k.Schritt()
	}
	k.Schritt()
	abnehmen()
	// sofort abgemeldet, aber noch nicht gesperrt
	if k.Liegt() || gesperrt != 0 || strings.Join(ereignisse, ",") != "aufgelegt,entfernt" {
		t.Fatalf("Abnehmen mit Verzögerung: %v, gesperrt=%d", ereignisse, gesperrt)
	}
	jetzt = jetzt.Add(19 * time.Second)
	k.Schritt()
	if gesperrt != 0 {
		t.Fatal("vor Ablauf der Frist gesperrt")
	}
	// die nächste Person legt rechtzeitig auf: es wird nicht gesperrt, auch später nicht
	l.staende = auf
	k.Schritt()
	jetzt = jetzt.Add(60 * time.Second)
	k.Schritt()
	if !k.Liegt() || gesperrt != 0 {
		t.Fatalf("Wechsel innerhalb der Frist darf nicht sperren (gesperrt=%d)", gesperrt)
	}
	// abnehmen, niemand kommt: nach der Frist genau einmal sperren
	abnehmen()
	jetzt = jetzt.Add(20 * time.Second)
	k.Schritt()
	k.Schritt()
	if gesperrt != 1 {
		t.Fatalf("nach der Frist genau einmal sperren, war %d", gesperrt)
	}
	// Funktion wird während der Frist ausgeschaltet: nicht mehr sperren
	l.staende = auf
	k.Schritt()
	abnehmen()
	k.Abmelden()
	jetzt = jetzt.Add(60 * time.Second)
	k.Schritt()
	if gesperrt != 1 {
		t.Fatal("nach dem Ausschalten darf nicht mehr gesperrt werden")
	}
	// überlange Vorgabe des Servers wird begrenzt
	nach = 99999
	l.staende = nil
	k.Schritt()
	k.Schritt()
	l.staende = auf
	k.Schritt()
	if k.nach != kartenSperrenMax*time.Second {
		t.Fatalf("Verzögerung nicht begrenzt: %v", k.nach)
	}
}

// Windows setzt eine frisch aufgelegte Karte oft kurz zurück: Scheitert das Senden, prüft der Agent dieselbe Karte erneut, statt
// sie als abgelehnt zu behandeln (sonst bliebe der Sichtschutz liegen, bis jemand sie abnimmt und neu auflegt).
func TestKarteGestoertNeuerVersuch(t *testing.T) {
	alt := kartenNeuVersuch
	kartenNeuVersuch = 0
	defer func() { kartenNeuVersuch = alt }()
	l := &testLeser{antwort: map[string]string{}, staende: []Leserstand{{Name: "L", ATR: testATR, Karte: true}}}
	var ereignisse []string
	server := func(a KartenAnfrage) (KartenAntwort, error) {
		ereignisse = append(ereignisse, a.Ereignis)
		if a.Ereignis == "aufgelegt" {
			return KartenAntwort{Vorgang: "v", Apdus: []string{"ffca000000"}}, nil
		}
		if len(a.Antworten) == 0 {
			return KartenAntwort{Fertig: true, Meldung: "Die Karte hat nicht geantwortet. Bitte neu auflegen."}, nil
		}
		return KartenAntwort{Fertig: true, Ok: true, Meldung: "Carla", Schutz: &SchutzVorgabe{Aussehen: "a"}}, nil
	}
	gesperrt := 0
	var schutz []bool
	k := waechter(l, server, &gesperrt)
	k.Schutz = func(v *SchutzVorgabe) { schutz = append(schutz, v != nil) }
	k.Schritt() // Karte antwortet nicht (zurückgesetzt)
	if k.Liegt() || k.leser != "" || len(ereignisse) != 2 {
		t.Fatalf("gestörte Karte darf nicht als behandelt gelten: %v", ereignisse)
	}
	l.antwort["ffca000000"] = "041122334455669000" // jetzt antwortet sie
	k.Schritt()
	if !k.Liegt() || len(ereignisse) != 4 {
		t.Fatalf("zweiter Versuch muss anmelden: %v", ereignisse)
	}
	if len(schutz) == 0 || schutz[len(schutz)-1] {
		t.Fatalf("Sichtschutz muss weg sein: %v", schutz)
	}
	// Bleibt das Lesen gestört, hört der Agent nach kartenVersuche auf, sofort zu wiederholen
	l2 := &testLeser{antwort: map[string]string{}, staende: []Leserstand{{Name: "L", ATR: testATR, Karte: true}}}
	n := 0
	k2 := waechter(l2, func(a KartenAnfrage) (KartenAntwort, error) {
		n++
		if a.Ereignis == "aufgelegt" {
			return KartenAntwort{Vorgang: "v", Apdus: []string{"ffca000000"}}, nil
		}
		return KartenAntwort{Fertig: true}, nil
	}, &gesperrt)
	for i := 0; i < 10; i++ {
		k2.Schritt()
	}
	if n != 2*kartenVersuche || k2.Liegt() {
		t.Fatalf("höchstens %d Versuche ohne Pause, waren %d Anfragen", kartenVersuche, n)
	}
}

// Alle DESFire-Karten melden dieselbe ATR: Ein Wechsel schneller als ein Blick auf den Leser fällt nur am Ereigniszähler auf.
func TestKarteSchnellerWechsel(t *testing.T) {
	l := &testLeser{staende: []Leserstand{{Name: "L", ATR: testATR, Karte: true, Zaehler: 7}}}
	var ereignisse []string
	k := waechter(l, func(a KartenAnfrage) (KartenAntwort, error) {
		ereignisse = append(ereignisse, a.Ereignis)
		return KartenAntwort{Fertig: true, Ok: true}, nil
	}, new(int))
	k.Schritt()
	l.staende[0].Zaehler = 8 // ein einzelnes Ereignis (z. B. Zurücksetzen) ist kein Wechsel
	k.Schritt()
	if strings.Join(ereignisse, ",") != "aufgelegt" {
		t.Fatalf("kein Wechsel: %v", ereignisse)
	}
	l.staende[0].Zaehler = 9 // abgenommen und neu aufgelegt
	k.Schritt()
	k.Schritt()
	if strings.Join(ereignisse, ",") != "aufgelegt,entfernt,aufgelegt" || !k.Liegt() {
		t.Fatalf("Wechsel: %v", ereignisse)
	}
	l.staende[0].Zaehler = 9
	k.Schritt()
	if len(ereignisse) != 3 {
		t.Fatalf("danach nichts mehr: %v", ereignisse)
	}
}

// Ausgestempelt, während die Karte noch liegt: Die Zugangsdaten für T2med sind sofort weg, die Karte bleibt anerkannt.
func TestKarteT2medVergessen(t *testing.T) {
	l := &testLeser{staende: []Leserstand{{Name: "Leser", Karte: true, ATR: testATR}}}
	server := func(a KartenAnfrage) (KartenAntwort, error) {
		return KartenAntwort{Fertig: true, Ok: true, T2med: &T2medVorgabe{Benutzer: "muster"}}, nil
	}
	gesperrt := 0
	k := waechter(l, server, &gesperrt)
	var folge []bool
	k.T2med = func(v *T2medVorgabe) { folge = append(folge, v != nil) }
	k.T2medVergessen() // Meldung von vor dem Auflegen: gilt nicht für die neue Freigabe
	k.Schritt()
	k.Schritt()
	if fmt.Sprint(folge) != "[true]" {
		t.Fatalf("Freigabe fehlt: %v", folge)
	}
	for i := 0; i < 3; i++ { // der Server wiederholt es mit jeder Abfrage
		k.T2medVergessen()
		k.Schritt()
	}
	if fmt.Sprint(folge) != "[true false]" || !k.Liegt() || gesperrt != 0 {
		t.Fatalf("Vergessen: %v, liegt %v, gesperrt %d", folge, k.Liegt(), gesperrt)
	}
}
