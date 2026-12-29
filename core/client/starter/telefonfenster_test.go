package main

import (
	"encoding/json"
	"errors"
	"io"
	"net/http"
	"net/http/httptest"
	"os"
	"path/filepath"
	"strings"
	"testing"
)

func TestEigenesFenster(t *testing.T) {
	for link, soll := range map[string]bool{
		"https://praxisherz.example/doku/?s=abc": true, "https://praxisherz.example/doku/t2med?c=x": true,
		"https://praxisherz.example/": false, "https://praxisherz.example/dokumente/": false, "https://praxisherz.example/sono/?von=/doku/": false,
		"https://praxisherz.example/arbeitsplatz/koppeln?weiter=/doku/": false, "::": false,
	} {
		if eigenesFenster(link) != soll {
			t.Errorf("%s: soll %v", link, soll)
		}
	}
}

func TestTelefonfenster(t *testing.T) {
	antwort, code := `{"ok":true,"fenster":""}`, 200
	var gesehen map[string]string
	srv := httptest.NewTLSServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		roh, _ := io.ReadAll(r.Body)
		_ = json.Unmarshal(roh, &gesehen)
		w.WriteHeader(code)
		_, _ = w.Write([]byte(antwort))
	}))
	defer srv.Close()
	cfg := &Config{ServerAdresse: srv.URL, StarterSchluessel: strings.Repeat("a", 64), Tel: "/starter/telefon", Arbeitsplatz: "abc123"}
	if l, err := telFensterFragen(cfg, srv.Client()); err != nil || l != "" || gesehen["action"] != "fenster" || gesehen["arbeitsplatz"] != "abc123" {
		t.Fatalf("kein Telefon: %q %v %v", l, err, gesehen)
	}
	antwort = `{"ok":true,"fenster":"/telefon/fenster"}`
	if l, _ := telFensterFragen(cfg, srv.Client()); l != srv.URL+"/telefon/fenster" {
		t.Fatalf("Adresse: %q", l)
	}
	for _, f := range []string{"//boese.example.org", "https://boese.example.org", "/x\\y", "/a?b"} {
		roh, _ := json.Marshal(map[string]any{"ok": true, "fenster": f})
		antwort = string(roh)
		if l, _ := telFensterFragen(cfg, srv.Client()); l != "" {
			t.Fatalf("fremde Adresse angenommen: %q", l)
		}
	}
	antwort = `{"ok":true,"fenster":"","tisch":"/telefon/fenster"}` // Platz mit Tischtelefon: nur im Menü
	if l, tisch, err := telFensterHolen(cfg, srv.Client()); l != "" || tisch != srv.URL+"/telefon/fenster" || err != nil {
		t.Fatalf("Tischtelefon: %q %q %v", l, tisch, err)
	}
	code, antwort = 422, `{"error":"Unbekannte Aktion"}` // älteres Telefon-Modul
	if l, err := telFensterFragen(cfg, srv.Client()); l != "" || err != nil {
		t.Fatalf("älteres Modul: %q %v", l, err)
	}

	// Wache: erst Fehler, dann genau einmal öffnen; nach einem Wegfall und neuer Zuordnung wieder
	ordner := t.TempDir()
	roh, _ := json.Marshal(cfg)
	var voll map[string]any
	_ = json.Unmarshal(roh, &voll)
	if err := os.WriteFile(filepath.Join(ordner, "client.json"), roh, 0o600); err != nil {
		t.Fatal(err)
	}
	if _, err := loadConfig(filepath.Join(ordner, "client.json")); err != nil {
		t.Skipf("Testeinstellung nicht lesbar: %v", err)
	}
	geoeffnet, da, geht := 0, false, false
	w := telFensterWache{}
	schritt := func() bool {
		return w.schritt(ordner, srv.Client(), func(*Config, string) error {
			if !geht {
				return errors.New("kein Browser")
			}
			geoeffnet++
			return nil
		}, func(an bool) { da = an }) == telFensterTakt
	}
	code = 502
	if schritt() || geoeffnet != 0 {
		t.Fatal("Server noch nicht da: bald wieder fragen")
	}
	code, antwort = 200, `{"ok":true,"fenster":"/telefon/fenster"}`
	if schritt() || !da {
		t.Fatal("Browser startet nicht: noch einmal versuchen")
	}
	geht = true
	if !schritt() || !schritt() || geoeffnet != 1 {
		t.Fatalf("genau einmal öffnen, war %d", geoeffnet)
	}
	antwort = `{"ok":true,"fenster":""}`
	if !schritt() || da {
		t.Fatal("kein Telefon mehr")
	}
	antwort = `{"ok":true,"fenster":"/telefon/fenster"}`
	if !schritt() || geoeffnet != 2 {
		t.Fatal("neu zugeordnet: wieder öffnen")
	}
}

func TestStandardbrowser(t *testing.T) {
	if m := progIdRe.FindStringSubmatch("\r\n    ProgId    REG_SZ    MSEdgeHTM\r\n"); m == nil || m[1] != "MSEdgeHTM" {
		t.Fatal("ProgId")
	}
	for text, soll := range map[string]string{
		`    (Standard)    REG_SZ    "C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe" --single-argument %1`: `C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe`,
		`    (Standard)    REG_SZ    "C:\Program Files\Google\Chrome\Application\chrome.exe" --single-argument %1`:        `C:\Program Files\Google\Chrome\Application\chrome.exe`,
		`    (Standard)    REG_SZ    "C:\Program Files\Mozilla Firefox\firefox.exe" -osint -url "%1"`:                     ``,
	} {
		ist := ""
		if m := browserExeRe.FindStringSubmatch(text); m != nil {
			ist = m[1]
		}
		if ist != soll {
			t.Fatalf("%s: %q", text, ist)
		}
	}
	mac := "(\n {\n LSHandlerRoleAll = \"com.apple.safari\";\n LSHandlerURLScheme = http;\n },\n {\n LSHandlerRoleAll = \"com.google.chrome\";\n LSHandlerURLScheme = https;\n }\n)"
	if macAppBrowser(mac) != "Google Chrome" || macAppBrowser(strings.ReplaceAll(mac, "com.google.chrome", "org.mozilla.firefox")) != "" {
		t.Fatal("Mac")
	}
	if linuxAppBrowser("google-chrome.desktop\n") != "google-chrome" || linuxAppBrowser("firefox_firefox.desktop") != "" {
		t.Fatal("Linux")
	}
}
