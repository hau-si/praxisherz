package main

import (
	"encoding/json"
	"net/http"
	"net/http/httptest"
	"os"
	"path/filepath"
	"strconv"
	"strings"
	"testing"
	"time"
)

func testAnruf() *Anruf {
	return &Anruf{Kennung: "a1b2c3d4e5f60718", Titel: "Anruf von +4930123456", Patienten: []AnrufPatient{
		{Text: "Mustermann, Max · geb. 01.02.1960", GDT: "01380006301\r\n"}, {Text: "Mustermann, Erika", GDT: "01380006302\r\n"}}}
}

func TestAnrufGueltig(t *testing.T) {
	if !testAnruf().Gueltig() {
		t.Fatal("gültige Meldung abgelehnt")
	}
	falsch := []func(a *Anruf){
		func(a *Anruf) { a.Kennung = "xyz" },
		func(a *Anruf) { a.Patienten = nil },
		func(a *Anruf) { a.Patienten = append(a.Patienten, a.Patienten...) },
		func(a *Anruf) { a.Patienten[0].Text = "A\nB" },
		func(a *Anruf) { a.Patienten[1].GDT = "ä" },
		func(a *Anruf) { a.Titel = strings.Repeat("x", 121) },
	}
	for i, f := range falsch {
		a := testAnruf()
		f(a)
		if a.Gueltig() {
			t.Errorf("Fall %d angenommen", i)
		}
	}
	var leer *Anruf
	if leer.Gueltig() {
		t.Error("nil angenommen")
	}
}

func TestAnrufAnzeigeUndKlick(t *testing.T) {
	dir := t.TempDir()
	a := &Agent{Ordner: dir, Plattform: &testPlattform{ordner: dir}}
	a.anrufSetzen(testAnruf())
	v, ok := AnrufLesen(dir)
	if !ok || v.Kennung != "a1b2c3d4e5f60718" || len(v.Patienten) != 2 || v.Patienten[1] != "Mustermann, Erika" {
		t.Fatalf("Anzeige: %+v %v", v, ok)
	}
	roh, _ := os.ReadFile(filepath.Join(dir, "anruf.json"))
	if strings.Contains(string(roh), "6301") {
		t.Error("GDT-Satz gehört nicht in die Datei für das Symbol")
	}
	// Klick auf den zweiten Patienten: genau dessen GDT-Satz
	if err := AnrufWahlSchreiben(dir, "a1b2c3d4e5f60718", 1); err != nil {
		t.Fatal(err)
	}
	a.anrufWahl()
	gdt, err := os.ReadFile(filepath.Join(dir, "gdt", "AUFRUFi.gdt"))
	if err != nil || string(gdt) != "01380006302\r\n" || !a.status.AkteOk {
		t.Fatalf("GDT: %q %v", gdt, err)
	}
	if _, err := os.Stat(anrufWahlDatei(dir)); !os.IsNotExist(err) {
		t.Error("Anstoß nicht gelöscht")
	}
	// Anruf vorbei: Anzeige weg, ein später Klick wirkt noch kurz, ein fremder nie
	a.anrufSetzen(nil)
	if _, ok := AnrufLesen(dir); ok {
		t.Error("Anzeige nach dem Anruf nicht entfernt")
	}
	_ = os.Remove(filepath.Join(dir, "gdt", "AUFRUFi.gdt"))
	_ = AnrufWahlSchreiben(dir, "a1b2c3d4e5f60718", 0)
	a.anrufWahl()
	if gdt, _ := os.ReadFile(filepath.Join(dir, "gdt", "AUFRUFi.gdt")); string(gdt) != "01380006301\r\n" {
		t.Errorf("später Klick: %q", gdt)
	}
	_ = os.Remove(filepath.Join(dir, "gdt", "AUFRUFi.gdt"))
	a.anrufEnde = time.Now().Add(-anrufNachlauf - time.Second)
	_ = AnrufWahlSchreiben(dir, "a1b2c3d4e5f60718", 0)
	a.anrufWahl()
	_ = AnrufWahlSchreiben(dir, "ffffffffffffffff", 0)
	a.anrufWahl()
	if _, err := os.Stat(filepath.Join(dir, "gdt", "AUFRUFi.gdt")); !os.IsNotExist(err) {
		t.Error("abgelaufener oder fremder Klick öffnete eine Akte")
	}
	// Ungültige Meldung aus Praxisherz: nichts anzeigen
	b := testAnruf()
	b.Patienten = append(b.Patienten, b.Patienten...)
	a.anrufSetzen(b)
	if _, ok := AnrufLesen(dir); ok {
		t.Error("mehr als drei Patienten angezeigt")
	}
}

func TestAnrufWahlLesen(t *testing.T) {
	dir := t.TempDir()
	_ = os.MkdirAll(filepath.Join(dir, "anstoss"), 0o755)
	for _, roh := range []string{"a1b2c3d4e5f60718 3", "a1b2c3d4e5f60718 -1", "a1b2 0", "a1b2c3d4e5f60718", ""} {
		_ = os.WriteFile(anrufWahlDatei(dir), []byte(roh), 0o644)
		if _, _, ok := anrufWahlLesen(dir); ok {
			t.Errorf("angenommen: %q", roh)
		}
	}
}

// „In Praxisherz öffnen“ im Fenster „Anruf“: nur, wenn der Server es kennt; ohne Patientennummer (kein GDT-Satz) fehlt „In T2med öffnen“.
func TestAnrufTeile(t *testing.T) {
	alt := testAnruf()
	alt.Patienten[1].GDT = ""
	if alt.Gueltig() {
		t.Fatal("älterer Server ohne GDT-Satz")
	}
	knoepfe := func(a AnrufAnzeige) string { return anrufKnoepfe(t, a, false) }
	if s := knoepfe(testAnruf().anzeige()); s != "akte akte+ zu " {
		t.Fatal(s)
	}
	neu := testAnruf()
	neu.Praxisherz, neu.Patienten[1].GDT = true, ""
	if !neu.Gueltig() {
		t.Fatal("ohne Patientennummer abgelehnt")
	}
	dir := t.TempDir()
	a := &Agent{Ordner: dir, Plattform: &testPlattform{ordner: dir}}
	a.anrufSetzen(neu)
	v, ok := AnrufLesen(dir)
	if s := knoepfe(v); !ok || s != "akte praxisherz praxisherz+ zu " {
		t.Fatal(s)
	}
	_ = AnrufWahlSchreiben(dir, neu.Kennung, 1)
	a.anrufWahl()
	if _, err := os.Stat(filepath.Join(dir, "gdt", "AUFRUFi.gdt")); !os.IsNotExist(err) {
		t.Fatal("leerer GDT-Satz geschrieben")
	}
}

// Mehr als drei Patienten: drei direkt, dann Liste mit Suchfeld; ohne GDT-Satz, der Klick fragt das Telefon-Modul.
func TestAnrufListe(t *testing.T) {
	a := &Anruf{Kennung: "a1b2c3d4e5f60718", Titel: "Anruf von +4930123456", Praxisherz: true, Server: true}
	for i := 0; i < 50; i++ {
		a.Patienten = append(a.Patienten, AnrufPatient{Text: "Muster, Anna · geb. 01.02." + strconv.Itoa(1950+i), T2med: i%2 == 0})
	}
	if !a.Gueltig() {
		t.Fatal("lange Liste abgelehnt")
	}
	dir := t.TempDir()
	if err := anrufMelden(dir, a); err != nil {
		t.Fatal(err)
	}
	v, ok := AnrufLesen(dir)
	if !ok || len(v.Patienten) != 50 || !v.Server || v.T2med[1] || !v.T2med[2] {
		t.Fatalf("Anzeige: %v %+v", ok, v)
	}
	if s := anrufKnoepfe(t, v, false); s != "akte praxisherz praxisherz+ akte++ praxisherz++ alle zu " {
		t.Fatal(s)
	}
	if s := anrufKnoepfe(t, v, true); s != "akte praxisherz zu " {
		t.Fatal(s)
	}
	if tr := AnrufTreffer(v, "anna 1999"); len(tr) != 1 || tr[0] != 49 {
		t.Fatalf("Treffer: %v", tr)
	}
	a.Patienten = append(a.Patienten, a.Patienten[0])
	if a.Gueltig() {
		t.Fatal("mehr als 50 angenommen")
	}
}

// Dieselben Beispiele prüfen auch die Skripte und das Telefonfenster (tests/core/test_symbol_skripte.py).
func TestAnrufPasst(t *testing.T) {
	roh, err := os.ReadFile("../../../modules/telefon/tests/filter-faelle.json")
	if err != nil {
		t.Skip("Beispiele fehlen")
	}
	var faelle [][]any
	if err := json.Unmarshal(roh, &faelle); err != nil {
		t.Fatal(err)
	}
	for _, f := range faelle {
		text := f[0].(string)
		if g := f[1].(string); g != "" {
			text += " · geb. " + g
		}
		if AnrufPasst(text, f[2].(string)) != f[3].(bool) {
			t.Errorf("%v", f)
		}
	}
}

// Tischtelefon: Knöpfe je nach Lage; auch ohne bekannten Patienten. Der Klick schickt nur die Kennung des Anrufs.
func TestAnrufTelefon(t *testing.T) {
	a := testAnruf()
	a.Telefon = &AnrufTelefon{Lage: "klingelt", Annehmen: true}
	if s := anrufKnoepfe(t, a.anzeige(), false); s != "annehmen ablehnen akte akte+ zu " {
		t.Fatal(s)
	}
	a.Patienten, a.Telefon.Annehmen = nil, false
	dir := t.TempDir()
	if !a.Gueltig() || anrufMelden(dir, a) != nil {
		t.Fatal("ohne Patienten abgelehnt")
	}
	v, ok := AnrufLesen(dir)
	if s := anrufKnoepfe(t, v, false); !ok || s != "ablehnen zu " {
		t.Fatal(s)
	}
	a.Telefon.Lage = "gespraech"
	if s := anrufKnoepfe(t, a.anzeige(), false); s != "auflegen zu " {
		t.Fatal(s)
	}
	a.Telefon.Lage = "x"
	if a.Gueltig() {
		t.Fatal("unbekannte Lage")
	}
	antwort, code := `{"ok":true}`, 200
	var gesehen map[string]any
	srv := httptest.NewTLSServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		gesehen = nil
		_ = json.NewDecoder(r.Body).Decode(&gesehen)
		w.WriteHeader(code)
		_, _ = w.Write([]byte(antwort))
	}))
	defer srv.Close()
	cfg := &Config{ServerAdresse: srv.URL, StarterSchluessel: strings.Repeat("a", 64), Tel: "/starter/telefon", Arbeitsplatz: "abc123"}
	if err := telLeitung(cfg, "annehmen", "a1b2c3d4e5f60718", srv.Client()); err != nil || gesehen["action"] != "telefon" || gesehen["was"] != "annehmen" || gesehen["id"] != "a1b2c3d4e5f60718" || gesehen["arbeitsplatz"] != "abc123" {
		t.Fatalf("%v %v", err, gesehen)
	}
	gesehen = nil
	if telLeitung(cfg, "halten", "a1b2c3d4e5f60718", srv.Client()) == nil || telLeitung(cfg, "annehmen", "PJSIP/201", srv.Client()) == nil || gesehen != nil {
		t.Fatal("ungültiger Auftrag verschickt")
	}
	if _, err := telAuftrag(cfg, "akte", "a1b2c3d4e5f60718", 49, "", srv.Client()); err != nil || gesehen["nr"] != 49.0 {
		t.Fatalf("Klick in der Liste: %v %v", err, gesehen)
	}
	if _, err := telAuftrag(cfg, "akte", "a1b2c3d4e5f60718", 50, "", srv.Client()); err == nil {
		t.Fatal("Stelle zu groß")
	}
	code, antwort = 422, `{"error":"Dieser Anruf ist schon vorbei."}`
	if err := telLeitung(cfg, "auflegen", "a1b2c3d4e5f60718", srv.Client()); err == nil || !strings.HasSuffix(err.Error(), "Dieser Anruf ist schon vorbei.") {
		t.Fatalf("Grund: %v", err)
	}
}

// anrufKnoepfe: Aktionen der Knöpfe in ihrer Reihenfolge; prüft nebenbei, dass nichts übersteht oder sich überlappt.
func anrufKnoepfe(t *testing.T, a AnrufAnzeige, alle bool) (s string) {
	teile, h := AnrufTeile(a, alle)
	zu := ""
	for i, k := range teile {
		if k.X < 0 || k.X+k.W > anrufWeite || k.Y+k.H > h {
			t.Fatalf("außerhalb: %+v", k)
		}
		for _, b := range teile[i+1:] {
			if k.X < b.X+b.W && b.X < k.X+k.W && k.Y < b.Y+b.H && b.Y < k.Y+k.H {
				t.Fatalf("überlappen: %+v %+v", k, b)
			}
		}
		if k.Aktion == "zu" { // „Schließen“ steht oben rechts; hier zuletzt genannt
			zu = "zu "
		} else if k.Art == "knopf" || k.Art == "rund" {
			s += k.Aktion + strings.Repeat("+", max(k.Nr, 0)) + " "
		}
		if k.Art == "rund" && (k.Text == "" || k.Symbol == "" || k.W != k.H) {
			t.Fatalf("runder Knopf ohne Zeichen oder Erklärung: %+v", k)
		}
	}
	return s + zu
}
