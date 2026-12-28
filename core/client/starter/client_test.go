package main

import (
	"crypto/sha256"
	"encoding/hex"
	"encoding/json"
	"io"
	"net/http"
	"net/http/httptest"
	"net/url"
	"os"
	"path/filepath"
	"strings"
	"testing"
)

func testConfig(t *testing.T, srv *httptest.Server) *Config {
	t.Helper()
	sum := sha256.Sum256(srv.Certificate().Raw)
	return &Config{ServerAdresse: srv.URL, StarterSchluessel: "0123456789abcdef0123456789abcdef", CertSHA256: hex.EncodeToString(sum[:]),
		Aktionen: map[string]string{"kasse": "/starter/kasse", "signatur": "/starter/signatur"}}
}

func TestStartMitAktionUndPfad(t *testing.T) {
	var gotPath, gotAuth string
	var gotBody map[string]any
	srv := httptest.NewTLSServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		gotPath, gotAuth = r.URL.Path, r.Header.Get("Authorization")
		b, _ := io.ReadAll(r.Body)
		_ = json.Unmarshal(b, &gotBody)
		w.Write([]byte(`{"url":"https://` + r.Host + `/#launch=` + strings.Repeat("a", 64) + `"}`))
	}))
	defer srv.Close()
	cfg := testConfig(t, srv)
	link, err := run(cfg, "praxisherz://?aktion=signatur&kontextId=ctx-1&FHIRBasisUrl=https%3A%2F%2Ft2.example.org%2Ffhir&oAuthToken=tok&dokument=igel", srv.Client())
	if err != nil {
		t.Fatal(err)
	}
	if gotPath != "/starter/signatur" || gotAuth != "Bearer "+cfg.StarterSchluessel {
		t.Fatalf("Pfad %q, Kopf %q", gotPath, gotAuth)
	}
	if gotBody["aktion"] != "signatur" || gotBody["schema"] != nil {
		t.Fatalf("Aktion fehlt im Aufruf: %v", gotBody)
	}
	if extra, _ := gotBody["extra"].(map[string]any); extra["aktion"] != nil || extra["FHIRBasisUrl"] != nil {
		t.Fatalf("bekannte Namen gehören nicht in Extra: %v", gotBody)
	}
	if gotBody["context_id"] != "ctx-1" || gotBody["oauth_token"] != "tok" || gotBody["action"] != "launch" || gotBody["fhir_base_url"] != "https://t2.example.org/fhir" {
		t.Fatalf("Inhalt: %v", gotBody)
	}
	if extra, _ := gotBody["extra"].(map[string]any); extra["dokument"] != "igel" {
		t.Fatalf("Extra fehlt: %v", gotBody)
	}
	if !strings.Contains(link, "#launch=") {
		t.Fatal(link)
	}
	// Kasse; frühere Schreibweise fhirBasisUrl und Reihenfolge der Parameter egal
	if _, err := run(cfg, "praxisherz://?kontextId=ctx-2&fhirBasisUrl=x&oAuthToken=y&aktion=kasse", srv.Client()); err != nil || gotPath != "/starter/kasse" || gotBody["fhir_base_url"] != "x" {
		t.Fatalf("Kasse: %v %q %v", err, gotPath, gotBody)
	}
}

// Ohne Aktion (Eintrag „Praxisherz“ in T2med): Startseite, kein Aufruf an den Server.
func TestOhneAktionStartseite(t *testing.T) {
	aufrufe := 0
	srv := httptest.NewTLSServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) { aufrufe++ }))
	defer srv.Close()
	cfg := testConfig(t, srv)
	link, err := run(cfg, "praxisherz://?kontextId=ctx-1&FHIRBasisUrl=x&oAuthToken=y", srv.Client())
	if err != nil || link != srv.URL+"/" || aufrufe != 0 {
		t.Fatalf("Startseite: %v %q %d", err, link, aufrufe)
	}
	// Knopf „Diesen PC erkennen“: praxisherz://?weiter=<Pfad> öffnet diese Seite; fremde Ziele gelten nicht.
	for roh, ziel := range map[string]string{
		"praxisherz://?weiter=%2Fkonto%23arbeitsplatz":   "/konto#arbeitsplatz",
		"praxisherz://?weiter=%2F%2Fexample.org%2F":      "/",
		"praxisherz://?weiter=https%3A%2F%2Fexample.org": "/",
		"praxisherz://?weiter=%2Fa%20b":                  "/",
	} {
		if link, err := run(cfg, roh, srv.Client()); err != nil || link != srv.URL+ziel || aufrufe != 0 {
			t.Fatalf("%s: %v %q", roh, err, link)
		}
	}
}

func TestUnbekanntesSchemaUndFehler(t *testing.T) {
	srv := httptest.NewTLSServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		w.WriteHeader(401)
		w.Write([]byte(`{"error":"Starter nicht autorisiert."}`))
	}))
	defer srv.Close()
	cfg := testConfig(t, srv)
	if _, err := run(cfg, "praxisherz://?aktion=fremd&kontextId=a", srv.Client()); err == nil || !strings.Contains(err.Error(), "nicht installiert") {
		t.Fatalf("unbekannte Aktion: %v", err)
	}
	if _, err := run(cfg, "praxisherz://?aktion=../x&kontextId=a", srv.Client()); err == nil || !strings.Contains(err.Error(), "ungültig") {
		t.Fatalf("ungültige Aktion: %v", err)
	}
	if _, err := run(cfg, "praxisherz-kasse://?kontextId=a", srv.Client()); err == nil || !strings.Contains(err.Error(), "Adressformat") {
		t.Fatalf("frühere Schemata gelten nicht mehr: %v", err)
	}
	if _, err := run(cfg, "praxisherz://?aktion=kasse&fhirBasisUrl=x", srv.Client()); err == nil {
		t.Fatal("ohne Kontext muss es scheitern")
	}
	if _, err := run(cfg, "praxisherz://?aktion=kasse&kontextId=a", srv.Client()); err == nil || !strings.Contains(err.Error(), "Starter nicht autorisiert") {
		t.Fatalf("Serverfehler: %v", err)
	}
}

func TestFremderLinkWirdNichtGeoeffnet(t *testing.T) {
	srv := httptest.NewTLSServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		w.Write([]byte(`{"url":"https://boese.example.org/#launch=` + strings.Repeat("a", 64) + `"}`))
	}))
	defer srv.Close()
	if _, err := run(testConfig(t, srv), "praxisherz://?aktion=kasse&kontextId=a", srv.Client()); err == nil {
		t.Fatal("Link auf fremden Server muss abgelehnt werden")
	}
}

func TestZertifikatPruefung(t *testing.T) {
	srv := httptest.NewTLSServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) { w.Write([]byte(`{}`)) }))
	defer srv.Close()
	cfg := testConfig(t, srv)
	cfg.CertSHA256 = strings.Repeat("0", 64)
	if _, err := run(cfg, "praxisherz://?aktion=kasse&kontextId=a", nil); err == nil || !strings.Contains(err.Error(), "stimmt nicht") {
		t.Fatalf("falscher Fingerabdruck muss scheitern: %v", err)
	}
}

func TestConfigPruefung(t *testing.T) {
	dir := t.TempDir()
	write := func(s string) string {
		p := filepath.Join(dir, "c.json")
		os.WriteFile(p, []byte(s), 0o600)
		return p
	}
	key := strings.Repeat("a", 24)
	hash := strings.Repeat("b", 64)
	// client.json eines älteren Pakets (Zuordnung hieß „kontexte“): Der Agent muss sich trotzdem verbinden, sonst holt er nie
	// den Sollzustand mit den Aktionen. Ein Aufruf aus T2med scheitert bis dahin mit klarer Meldung.
	alt, err := loadConfig(write(`{"server_url":"https://s.example.org","launcher_key":"` + key + `","certificate_sha256":"` + hash + `","kontexte":{"praxisherz-kasse":"/starter/kasse"}}`))
	if err != nil {
		t.Fatalf("Konfiguration ohne Aktionen abgelehnt: %v", err)
	}
	if _, _, err := parseLaunch("praxisherz://?aktion=kasse&kontextId=k&FHIRBasisUrl=https://f.example.org&oAuthToken=t", alt); err == nil || !strings.Contains(err.Error(), "noch nicht bekannt") {
		t.Fatalf("Aufruf ohne bekannte Aktion: %v", err)
	}
	// client.json von Agent 2.10.0 mit vertauschten GDT-Namen: falsche Einträge fallen weg, der Agent verbindet sich trotzdem.
	gdtAlt, err := loadConfig(write(`{"server_url":"https://s.example.org","launcher_key":"` + key + `","certificate_sha256":"` + hash + `","gdt":{"T2MDPHFB.gdt":"fragebogen","PHSOT2MD.gdt":"sono"}}`))
	if err != nil || len(gdtAlt.GDT) != 1 || gdtAlt.GDT["PHSOT2MD.gdt"] != "sono" {
		t.Fatalf("alte GDT-Einträge: %v %v", err, gdtAlt)
	}
	bad := []string{
		`{"server_url":"http://s.example.org","launcher_key":"` + key + `","certificate_sha256":"` + hash + `"}`,
		`{"server_url":"https://s.example.org/x","launcher_key":"` + key + `","certificate_sha256":"` + hash + `"}`,
		`{"server_url":"https://s.example.org","launcher_key":"kurz","certificate_sha256":"` + hash + `"}`,
		`{"server_url":"https://s.example.org","launcher_key":"` + key + `","certificate_sha256":"zz"}`,
		`{"server_url":"https://s.example.org","launcher_key":"` + key + `","certificate_sha256":"` + hash + `","aktionen":{"Fremd":"/a"}}`,
		`{"server_url":"https://s.example.org","launcher_key":"` + key + `","certificate_sha256":"` + hash + `","aktionen":{"x":"/../a"}}`,
	}
	for i, b := range bad {
		if _, err := loadConfig(write(b)); err == nil {
			t.Errorf("ungültige Konfiguration %d wurde akzeptiert", i)
		}
	}
}

func TestURLArgument(t *testing.T) {
	if urlArgument([]string{"--url", "praxisherz://?a=1"}) != "praxisherz://?a=1" || urlArgument([]string{"praxisherz://x"}) != "praxisherz://x" || urlArgument(nil) != "" {
		t.Fatal("Argumente")
	}
}

func TestPinnedClientMitRichtigemFingerabdruck(t *testing.T) {
	srv := httptest.NewTLSServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		w.Write([]byte(`{"url":"https://` + r.Host + `/#launch=` + strings.Repeat("a", 64) + `"}`))
	}))
	defer srv.Close()
	if _, err := run(testConfig(t, srv), "praxisherz://?aktion=kasse&kontextId=a", nil); err != nil {
		t.Fatalf("richtiger Fingerabdruck muss gehen: %v", err)
	}
}

// Nur das Schema praxisherz:// (Groß-/Kleinschreibung egal), fremde Schemata werden abgelehnt.
func TestNurPraxisherzAdressen(t *testing.T) {
	var pfade []string
	srv := httptest.NewTLSServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		pfade = append(pfade, r.URL.Path)
		w.Write([]byte(`{"url":"https://` + r.Host + `/#launch=` + strings.Repeat("b", 64) + `"}`))
	}))
	defer srv.Close()
	cfg := testConfig(t, srv)
	for _, u := range []string{"praxisherz://?aktion=signatur&kontextId=a", "PRAXISHERZ://?Aktion=Signatur&KontextId=a"} {
		if _, err := run(cfg, u, srv.Client()); err != nil {
			t.Fatalf("%s: %v", u, err)
		}
	}
	if len(pfade) != 2 || pfade[0] != "/starter/signatur" || pfade[1] != "/starter/signatur" {
		t.Fatalf("Pfade: %v", pfade)
	}
	if _, err := run(cfg, "fremd://?aktion=signatur&kontextId=a", srv.Client()); err == nil {
		t.Fatal("fremdes Schema angenommen")
	}
}

// Vor dem Öffnen des Browsers: einmaliger Code für den Arbeitsplatz, dann über /arbeitsplatz/koppeln zur eigentlichen Seite.
func TestArbeitsplatzLink(t *testing.T) {
	var gotAuth string
	var gotBody map[string]string
	antwort := `{"code":"0123456789abcdef0123456789abcdef"}`
	srv := httptest.NewTLSServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		if r.URL.Path != "/starter-arbeitsplatz" || r.Method != http.MethodPost {
			w.WriteHeader(http.StatusNotFound)
			return
		}
		gotAuth = r.Header.Get("Authorization")
		b, _ := io.ReadAll(r.Body)
		_ = json.Unmarshal(b, &gotBody)
		w.Write([]byte(antwort))
	}))
	defer srv.Close()
	cfg := testConfig(t, srv)
	link := srv.URL + "/kasse/#launch=" + strings.Repeat("a", 64) + "&m=kasse"
	if got := arbeitsplatzLink(cfg, link, srv.Client()); got != link {
		t.Fatalf("ohne Arbeitsplatz-Kennung unverändert: %s", got)
	}
	cfg.Arbeitsplatz = "0123456789abcdef"
	got := arbeitsplatzLink(cfg, link, srv.Client())
	u, err := url.Parse(got)
	if err != nil || u.Path != "/arbeitsplatz/koppeln" || u.Host != strings.TrimPrefix(srv.URL, "https://") || u.Query().Get("code") != "0123456789abcdef0123456789abcdef" {
		t.Fatalf("Link: %s", got)
	}
	if w := u.Query().Get("weiter"); w != "/kasse/#launch="+strings.Repeat("a", 64)+"&m=kasse" {
		t.Fatalf("weiter: %q", w)
	}
	if gotAuth != "Bearer "+cfg.StarterSchluessel || gotBody["arbeitsplatz"] != "0123456789abcdef" {
		t.Fatalf("Anfrage: %q %v", gotAuth, gotBody)
	}
	if got := arbeitsplatzLink(cfg, "https://andere.example.org/#x", srv.Client()); got != "https://andere.example.org/#x" {
		t.Fatalf("fremder Link geändert: %s", got)
	}
	for _, a := range []string{`{"code":"kurz"}`, `{"error":"Arbeitsplatz nicht erkannt."}`, `kaputt`} {
		antwort = a
		if got := arbeitsplatzLink(cfg, link, srv.Client()); got != link {
			t.Fatalf("Antwort %s: Link geändert: %s", a, got)
		}
	}
	srv.Close()
	if got := arbeitsplatzLink(cfg, link, srv.Client()); got != link {
		t.Fatalf("Server nicht erreichbar: Link geändert: %s", got)
	}
}
