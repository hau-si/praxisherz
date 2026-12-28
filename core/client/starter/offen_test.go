package main

import (
	"encoding/json"
	"net/http"
	"net/http/httptest"
	"os"
	"path/filepath"
	"strings"
	"sync"
	"sync/atomic"
	"testing"
	"time"
)

const offenTestPerson = "0123456789abcdef"

func offenTestFenster() map[string]any {
	z := func(art, marke, ziffer, text string) map[string]any {
		return map[string]any{"art": art, "marke": marke, "ziffer": ziffer, "text": text}
	}
	return map[string]any{"patient": true, "titel": "Muster, Hanna", "unter": "geb. 14.02.1954 · HZV", "person": offenTestPerson,
		"abschnitte": []any{
			map[string]any{"titel": "Heute ansprechen", "zeilen": []any{z("potenzial", "Möglich", "01732", "Gesundheitsuntersuchung ansprechen?")}},
			map[string]any{"titel": "Zur Abrechnung", "zeilen": []any{z("nachtrag", "Vergessen?", "03220", "Chronikerziffer vergessen?"), z("pruefen", "Prüfen", "03230", "Diagnose zum 12.11. belegt?")}}},
		"stand": "Stand der T2med-Sicherung: heute, 02:10 Uhr. Heutiges ist noch nicht dabei.", "oeffnen": "/auswertung/patienten?q=2026-4&p=0123456789abcdef0123#aw-patient", "aufgabe": "/auswertung/patienten?q=2026-4&p=0123456789abcdef0123&aufgabe=1#aw-patient"}
}

type offenTestServer struct {
	mu      sync.Mutex
	fragen  []map[string]any
	fenster any
	noch    bool
	code    int
	warten  time.Duration
}

func (s *offenTestServer) ServeHTTP(w http.ResponseWriter, r *http.Request) {
	var d map[string]any
	_ = json.NewDecoder(r.Body).Decode(&d)
	s.mu.Lock()
	d["_"] = r.Method + " " + r.URL.Path + " " + r.Header.Get("Authorization")
	s.fragen = append(s.fragen, d)
	antwort, code, warten := map[string]any{"fenster": s.fenster}, s.code, s.warten
	if d["art"] == "noch" {
		antwort = map[string]any{"noch": s.noch}
	}
	s.mu.Unlock()
	time.Sleep(warten)
	if code != 0 {
		w.WriteHeader(code)
	}
	_ = json.NewEncoder(w).Encode(antwort)
}

func offenProbe(t *testing.T) (*offenTestServer, *OffenHalter, *atomic.Uint32, string) {
	t.Helper()
	s := &offenTestServer{fenster: offenTestFenster(), noch: true}
	srv := httptest.NewServer(s)
	t.Cleanup(srv.Close)
	var person atomic.Uint32
	person.Store(testPerson())
	ordner := t.TempDir()
	h := &OffenHalter{ordner: ordner, person: func() (uint32, bool) { return person.Load(), true }}
	k := &TelefonKanal{person: h.person, ziffer: h}
	l, err := kanalOeffnen(telefonSocket(ordner))
	if err != nil {
		t.Skip(err)
	}
	stop := make(chan struct{})
	t.Cleanup(func() { close(stop) })
	k.starten(l, stop)
	h.Setzen(&offenZiel{adresse: srv.URL + "/agent/auswertung/fenster", token: "marke", client: srv.Client()})
	return s, h, &person, ordner
}

func offenRufen(ordner string) error {
	return offenRuf(ordner, "POST", "/offen/aufruf", map[string]string{"aktion": "auswertung-offen", "gdt": "eA=="}, nil)
}

func TestOffenZeigen(t *testing.T) {
	s, h, person, ordner := offenProbe(t)
	if err := offenRufen(ordner); err != nil {
		t.Fatal(err)
	}
	if f := s.fragen[0]; f["art"] != "gdt" || f["gdt"] != "eA==" || f["_"] != "POST /agent/auswertung/fenster Bearer marke" {
		t.Fatal(f)
	}
	b, err := os.ReadFile(offenMarke(ordner))
	k := offenKennung(ordner)
	if err != nil || k == "" || strings.Contains(string(b), "Muster") || len(b) > 40 {
		t.Fatalf("auf der Platte nur die Kennung: %s", b)
	}
	a, err := offenHolen(ordner)
	if err != nil || a.Kennung != k || a.Flaeche == nil || !strings.Contains(a.Aufgabe, "aufgabe=1") {
		t.Fatal(a, err)
	}
	person.Store(testPerson() + 1) // andere Person am Bildschirm: nichts, und es geht zu
	if a, err = offenHolen(ordner); err == nil || a.Kennung != "" {
		t.Fatal("fremde Person sieht den Inhalt")
	}
	person.Store(testPerson())
	h.mu.Lock()
	h.uid++
	h.mu.Unlock()
	if a, _ = offenHolen(ordner); a.Kennung != "" {
		t.Fatal("Inhalt gehört einer anderen Person")
	}
	h.takt(time.Now())
	if offenKennung(ordner) != "" || h.inhalt != nil {
		t.Fatal("andere Person: zu")
	}
}

func TestOffenEndet(t *testing.T) {
	s, h, _, ordner := offenProbe(t)
	auf := func() {
		t.Helper()
		if err := offenRufen(ordner); err != nil || offenKennung(ordner) == "" {
			t.Fatal("geht nicht auf", err)
		}
	}
	zu := func(was string) {
		t.Helper()
		if offenKennung(ordner) != "" || h.inhalt != nil {
			t.Fatal(was)
		}
	}
	auf()
	h.takt(time.Now().Add(OffenNoch + time.Second))
	if h.inhalt == nil || s.fragen[len(s.fragen)-1]["person"] != offenTestPerson {
		t.Fatal("noch angemeldet: bleibt")
	}
	h.takt(time.Now().Add(OffenDauer + time.Second))
	zu("nach 60 Sekunden")
	auf()
	s.noch = false
	h.takt(time.Now().Add(OffenNoch + time.Second))
	zu("in Praxisherz abgemeldet")
	s.noch = true
	auf()
	s.code = 500
	h.takt(time.Now().Add(OffenNoch + time.Second))
	zu("Server antwortet nicht: im Zweifel zu")
	s.code = 0
	auf()
	if err := sichtschutzSchreiben(ordner, &SchutzVorgabe{}, "PC", time.Now()); err != nil {
		t.Fatal(err)
	}
	h.takt(time.Now())
	zu("Sichtschutz")
	if offenRufen(ordner); offenKennung(ordner) != "" {
		t.Fatal("hinter dem Sichtschutz nichts Neues")
	}
	_ = sichtschutzSchreiben(ordner, nil, "", time.Now())
	auf()
	offenSchliessen(ordner)
	zu("nächster Aufruf aus T2med")
	auf()
	h.Setzen(nil)
	zu("ausgeschaltet")
	if err := offenRufen(ordner); err == nil {
		t.Fatal("ausgeschaltet")
	}
}

// Die Antwort auf einen früheren Aufruf darf das Fenster zum nächsten Patienten nie ersetzen.
func TestOffenUeberholt(t *testing.T) {
	s, h, _, ordner := offenProbe(t)
	s.warten = 150 * time.Millisecond
	fertig := make(chan struct{})
	go func() { _ = offenRufen(ordner); close(fertig) }()
	time.Sleep(50 * time.Millisecond)
	h.Zu()
	<-fertig
	if offenKennung(ordner) != "" || h.inhalt != nil {
		t.Fatal("überholte Antwort gezeigt")
	}
}

func TestOffenOhneKlickUndFehler(t *testing.T) {
	s, h, _, ordner := offenProbe(t)
	s.fenster = nil
	h.Angebot("aaaaaaaaaaaaaaaa")
	h.Angebot("aaaaaaaaaaaaaaaa")
	h.Angebot("../x")
	time.Sleep(200 * time.Millisecond)
	s.mu.Lock()
	n := len(s.fragen)
	s.mu.Unlock()
	if n != 1 || offenKennung(ordner) != "" {
		t.Fatal("jedes Angebot einmal, ohne Fragen kein Fenster", n)
	}
	s.code = 502
	_ = h.Aufruf(testPerson(), map[string]any{"art": "angebot"}, true)
	if offenKennung(ordner) != "" {
		t.Fatal("ohne Klick keine Fehlermeldung")
	}
	_ = offenRufen(ordner)
	a, _ := offenHolen(ordner)
	if a.Flaeche == nil || a.Oeffnen != "" || !strings.Contains(offenTexte(a), "antwortet nicht") {
		t.Fatal("nach dem Klick eine Meldung")
	}
	(*OffenHalter)(nil).Angebot("aaaaaaaaaaaaaaaa")
	(*OffenHalter)(nil).Zu()
}

func offenTexte(a OffenAnzeige) string {
	var t []string
	for _, k := range a.Flaeche.Teile {
		t = append(t, k.Text)
	}
	return strings.Join(t, "|")
}

func TestOffenSaubern(t *testing.T) {
	f := OffenFenster{Patient: true, Titel: "Muster, Hanna"}
	if f.saubern() {
		t.Fatal("Patient ohne angemeldete Person")
	}
	for pfad, gut := range map[string]bool{"/auswertung/patienten?q=2026-4&p=0a#aw-patient": true, "/auswertung/patienten": true, "//boese.example/x": false, "https://boese.example": false, "/../etc": false, "/a?x=%0a": false} {
		f = OffenFenster{Titel: "x", Oeffnen: pfad}
		if f.saubern(); (f.Oeffnen != "") != gut {
			t.Fatal(pfad)
		}
	}
	f = OffenFenster{Titel: "x\ny"}
	for i := 0; i < 30; i++ {
		f.Abschnitte = append(f.Abschnitte, OffenAbschnitt{Titel: "A", Zeilen: []OffenZeile{{Text: strings.Repeat("a", 300)}}})
	}
	if !f.saubern() || len(f.Abschnitte) != offenZeilen || len([]rune(f.Abschnitte[0].Zeilen[0].Text)) > 121 || strings.Contains(f.Titel, "\n") {
		t.Fatal(len(f.Abschnitte), f.Titel)
	}
}

func TestOffenFlaeche(t *testing.T) {
	roh, _ := json.Marshal(offenTestFenster())
	var f OffenFenster
	if json.Unmarshal(roh, &f) != nil || !f.saubern() {
		t.Fatal("Beispiel")
	}
	a := OffenFlaeche(f)
	unten := map[string]bool{}
	for _, k := range a.Teile {
		if k.X < 0 || k.Y < 0 || k.X+k.W > a.B || k.Y+k.H > a.H {
			t.Fatalf("ragt hinaus: %+v (%v × %v)", k, a.B, a.H)
		}
		if k.Aktion != "" {
			unten[k.Aktion] = true
		}
	}
	if len(unten) != 3 || !unten["zu"] || !unten["oeffnen"] || !unten["aufgabe"] {
		t.Fatal(unten)
	}
}

func TestOffenTun(t *testing.T) {
	_, _, _, ordner := offenProbe(t)
	testClient(t, ordner)
	if err := offenRufen(ordner); err != nil {
		t.Fatal(err)
	}
	k, link := offenKennung(ordner), ""
	oeffnen := func(_ *Config, l string) error { link = l; return nil }
	if offenTun(ordner, "ffffffffffffffff", "oeffnen", oeffnen) == nil || link != "" {
		t.Fatal("fremde Kennung")
	}
	if err := offenTun(ordner, k, "aufgabe", oeffnen); err != nil || link != "https://praxis.example.org/auswertung/patienten?q=2026-4&p=0123456789abcdef0123&aufgabe=1#aw-patient" {
		t.Fatal(link, err)
	}
	if offenKennung(ordner) != "" {
		t.Fatal("nach dem Klick zu")
	}
}

func testClient(t *testing.T, ordner string) {
	t.Helper()
	data := `{"server_url":"https://praxis.example.org","launcher_key":"abcdefghijklmnopqrstuvwxyz","aktionen":{"auswertung-offen":"/starter/auswertung"},"gdt":{"PHAOT2MD.gdt":"auswertung-offen"},"fenster":["auswertung-offen"]}`
	if err := os.WriteFile(filepath.Join(ordner, "client.json"), []byte(data), 0o644); err != nil {
		t.Fatal(err)
	}
}

func TestOffenLink(t *testing.T) {
	s, _, _, ordner := offenProbe(t)
	testClient(t, ordner)
	cfg, err := loadConfig(filepath.Join(ordner, "client.json"))
	if err != nil {
		t.Fatal(err)
	}
	if da, err := offenAusLink(cfg, ordner, "praxisherz://?aktion=auswertung-offen&kontextId=k1&fhirBasisUrl=https://t2med.example.org/fhir&oAuthToken=geheim"); !da || err != nil {
		t.Fatal(da, err)
	}
	if f := s.fragen[0]; f["art"] != "fhir" || f["context_id"] != "k1" || f["oauth_token"] != "geheim" {
		t.Fatal(f)
	}
	if da, _ := offenAusLink(cfg, ordner, "praxisherz://?weiter=/konto"); da {
		t.Fatal("anderer Aufruf")
	}
}

// Lange Wörter brauchen eine Zeile mehr, als die Länge des Textes sagt; sonst läuft ein Satz in den nächsten.
func TestZeilenZahl(t *testing.T) {
	for text, soll := range map[string]int{"": 1, "Liegt die Genehmigung vor?": 1, "Früherkennung an der Bauchschlagader ansprechen?": 3, "Darmkrebs-Früherkennung ansprechen?": 2, strings.Repeat("x", 45): 2} {
		if ist := zeilenZahl(text, 26); ist != soll {
			t.Errorf("%q: %d statt %d", text, ist, soll)
		}
	}
}
