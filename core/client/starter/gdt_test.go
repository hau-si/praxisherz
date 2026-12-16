package main

import (
	"encoding/base64"
	"encoding/json"
	"io"
	"net/http"
	"net/http/httptest"
	"os"
	"path/filepath"
	"strings"
	"testing"
)

// Erfundener Auftrag von T2med (Satzart 6302, Zeichensatz 3).
const testAuftrag = "01380006302\r\n014810000123\r\n0158315PRAXHZKA\r\n0148316T2MED_PX\r\n010920630103000999\r\n0153101Beispiel\r\n0123102Erika\r\n017310301021960\r\n"

func TestGDTAufrufAnModul(t *testing.T) {
	var kopf, pfad string
	var body map[string]any
	srv := httptest.NewTLSServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		kopf, pfad = r.Header.Get("X-Praxisherz-Weg"), r.URL.Path
		b, _ := io.ReadAll(r.Body)
		_ = json.Unmarshal(b, &body)
		w.Write([]byte(`{"url":"https://` + r.Host + `/#launch=` + strings.Repeat("b", 64) + `"}`))
	}))
	defer srv.Close()
	cfg := testConfig(t, srv)
	cfg.Arbeitsplatz = "0123456789abcdef"
	if _, err := gdtStarten(cfg, "kasse", []byte(testAuftrag), srv.Client()); err != nil {
		t.Fatal(err)
	}
	roh, _ := base64.StdEncoding.DecodeString(body["gdt"].(string))
	if kopf != "gdt" || pfad != "/starter/kasse" || string(roh) != testAuftrag || body["aktion"] != "kasse" || body["arbeitsplatz"] != cfg.Arbeitsplatz || body["oauth_token"] != nil {
		t.Fatalf("Aufruf: %q %q %v", kopf, pfad, body)
	}
	// Ein Aufruf praxisherz:// trägt den Kopf nie.
	if _, err := run(cfg, "praxisherz://?aktion=kasse&kontextId=a", srv.Client()); err != nil || kopf != "" {
		t.Fatalf("FHIR-Aufruf mit GDT-Kopf: %v %q", err, kopf)
	}
	if _, err := gdtStarten(cfg, "fremd", []byte(testAuftrag), srv.Client()); err == nil {
		t.Fatal("unbekannte Aktion")
	}
}

func TestGDTAuftragUebernehmen(t *testing.T) {
	dir := t.TempDir()
	cfg := &Config{GDT: map[string]string{"PHKAT2MD.gdt": "kasse", "PHSOT2MD.gdt": "sono"}}
	os.WriteFile(filepath.Join(dir, "PHKAT2MD.gdt"), []byte(testAuftrag), 0o644)
	os.WriteFile(filepath.Join(dir, "ANDERS.gdt"), []byte(testAuftrag), 0o644)
	gef := gdtAuftraegeSuchen(cfg, dir)
	if len(gef) != 1 || gef["PHKAT2MD.gdt"] != "kasse" {
		t.Fatalf("gefunden: %v", gef)
	}
	roh, err := gdtUebernehmen(dir, "PHKAT2MD.gdt")
	if err != nil || string(roh) != testAuftrag {
		t.Fatalf("übernehmen: %v", err)
	}
	if _, err := os.Stat(filepath.Join(dir, "PHKAT2MD.gdt")); !os.IsNotExist(err) {
		t.Fatal("Auftragsdatei muss danach weg sein")
	}
	if _, err := gdtUebernehmen(dir, "PHKAT2MD.gdt"); err == nil {
		t.Fatal("zweimal übernommen")
	}
	os.WriteFile(filepath.Join(dir, "PHSOT2MD.gdt"), make([]byte, GDTMax+1), 0o644)
	if _, err := gdtUebernehmen(dir, "PHSOT2MD.gdt"); err == nil {
		t.Fatal("zu große Datei angenommen")
	}
	rest, _ := filepath.Glob(filepath.Join(dir, ".PH*"))
	if len(rest) != 0 {
		t.Fatalf("Arbeitsdateien liegen noch: %v", rest)
	}
}

func TestGDTEintraegeInClientJSON(t *testing.T) {
	dir := t.TempDir()
	key := strings.Repeat("a", 24)
	p := filepath.Join(dir, "c.json")
	os.WriteFile(p, []byte(`{"server_url":"https://s.example.org","launcher_key":"`+key+`","gdt":{"PHKAT2MD.gdt":"kasse"},"arbeitsplatz":"0123456789abcdef"}`), 0o600)
	if c, err := loadConfig(p); err != nil || c.GDT["PHKAT2MD.gdt"] != "kasse" || c.Arbeitsplatz != "0123456789abcdef" {
		t.Fatalf("gültig abgelehnt: %v", err)
	}
	for _, schlecht := range []string{`"gdt":{"..\\x.gdt":"kasse"}`, `"gdt":{"PHKAT2MD.gdt":"../x"}`} {
		os.WriteFile(p, []byte(`{"server_url":"https://s.example.org","launcher_key":"`+key+`",`+schlecht+`}`), 0o600)
		if c, err := loadConfig(p); err != nil || len(c.GDT) != 0 {
			t.Fatalf("ungültiger Eintrag nicht weggelassen: %s (%v)", schlecht, err)
		}
	}
}

func TestGDTErgebnisSchreiben(t *testing.T) {
	dir := t.TempDir()
	a := &Agent{Ordner: dir, Plattform: &testPlattform{ordner: dir}}
	pdf := []byte("%PDF-1.4 erfunden")
	auftrag := func(datei, pdfName string, pdf []byte) json.RawMessage {
		d := map[string]any{"datei": datei, "inhalt": base64.StdEncoding.EncodeToString([]byte("01380006310\r\n"))}
		if pdf != nil {
			d["anhang"] = map[string]string{"datei": pdfName, "daten": base64.StdEncoding.EncodeToString(pdf)}
		}
		b, _ := json.Marshal(d)
		return b
	}
	ok, text := a.ausfuehren(Auftrag{ID: "1", Typ: "gdt2", Daten: auftrag("T2MDPHKA.gdt", "PHKA_1.pdf", pdf)})
	if !ok {
		t.Fatal(text)
	}
	gdtOrdner := filepath.Join(dir, "gdt")
	if b, _ := os.ReadFile(filepath.Join(gdtOrdner, "PHKA_1.pdf")); string(b) != string(pdf) {
		t.Fatal("PDF fehlt")
	}
	if b, _ := os.ReadFile(filepath.Join(gdtOrdner, "T2MDPHKA.gdt")); !strings.HasPrefix(string(b), "01380006310") {
		t.Fatal("GDT-Datei fehlt")
	}
	// T2med hat das vorige noch nicht übernommen: „belegt“, nichts überschrieben.
	if ok, text := a.ausfuehren(Auftrag{ID: "2", Typ: "gdt2", Daten: auftrag("T2MDPHKA.gdt", "PHKA_2.pdf", pdf)}); ok || !strings.HasPrefix(text, "belegt") {
		t.Fatalf("belegt erwartet: %v %s", ok, text)
	}
	if _, err := os.Stat(filepath.Join(gdtOrdner, "PHKA_2.pdf")); !os.IsNotExist(err) {
		t.Fatal("PDF trotz belegter Datei geschrieben")
	}
	for name, d := range map[string]json.RawMessage{
		"Pfad im Namen": auftrag("../x.gdt", "", nil),
		"Akte öffnen":   auftrag("AUFRUFi.gdt", "", nil),
		"kein PDF":      auftrag("T2MDPHSO.gdt", "PHSO_1.pdf", []byte("MZ kein pdf")),
		"PDF-Name":      auftrag("T2MDPHSO.gdt", "../PHSO.pdf", pdf),
		"kaputtes JSON": json.RawMessage(`{`),
	} {
		if ok, _ := a.ausfuehren(Auftrag{ID: "3", Typ: "gdt2", Daten: d}); ok {
			t.Fatalf("%s angenommen", name)
		}
	}
}
