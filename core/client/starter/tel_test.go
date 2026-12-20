package main

import (
	"encoding/json"
	"io"
	"net/http"
	"net/http/httptest"
	"strings"
	"testing"
)

func TestTelNummer(t *testing.T) {
	gut := map[string]string{"tel:+49301234567": "+49301234567", "TEL:030%201234-567": "0301234567", "tel:(030) 12 34 567;ext=1": "0301234567",
		"tel://0170.1234567": "01701234567", "tel:+49 (30) 123/45": "+493012345"}
	for ein, soll := range gut {
		if n, err := telNummer(ein); err != nil || n != soll {
			t.Errorf("%q: %q %v, erwartet %q", ein, n, err, soll)
		}
	}
	for _, ein := range []string{"tel:", "tel:12", "tel:*21*030123#", "tel:0301234abc", "tel:030+1234", "praxisherz://?aktion=kasse", "tel:" + strings.Repeat("1", 25)} {
		if n, err := telNummer(ein); err == nil {
			t.Errorf("%q angenommen als %q", ein, n)
		}
	}
}

func TestTelWaehlen(t *testing.T) {
	var gesehen map[string]string
	var kopf http.Header
	antwort := `{"ok":true}`
	srv := httptest.NewTLSServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		kopf = r.Header
		roh, _ := io.ReadAll(r.Body)
		_ = json.Unmarshal(roh, &gesehen)
		if r.URL.Path != "/starter/telefon" {
			w.WriteHeader(404)
			return
		}
		_, _ = w.Write([]byte(antwort))
	}))
	defer srv.Close()
	cfg := &Config{ServerAdresse: srv.URL, StarterSchluessel: strings.Repeat("a", 64), Tel: "/starter/telefon", Arbeitsplatz: "abc123"}
	link, err := telWaehlen(cfg, "tel:030 1234567", srv.Client())
	if err != nil || link != "" {
		t.Fatalf("gewählt: %q %v", link, err)
	}
	if gesehen["action"] != "waehlen" || gesehen["nummer"] != "0301234567" || gesehen["arbeitsplatz"] != "abc123" || kopf.Get("X-Praxisherz-Weg") != "tel" || !strings.HasPrefix(kopf.Get("Authorization"), "Bearer ") {
		t.Fatalf("Anfrage falsch: %v %v", gesehen, kopf)
	}
	antwort = `{"url":"` + srv.URL + `/telefon/?waehlen=0301234567"}`
	if link, err = telWaehlen(cfg, "tel:0301234567", srv.Client()); err != nil || !strings.HasSuffix(link, "/telefon/?waehlen=0301234567") {
		t.Fatalf("Link zur Seite: %q %v", link, err)
	}
	antwort = `{"url":"https://example.org/x"}`
	if _, err = telWaehlen(cfg, "tel:0301234567", srv.Client()); err == nil {
		t.Fatal("fremder Link angenommen")
	}
	antwort = `{"error":"Die Telefonanlage hat das Wählen abgelehnt."}`
	if _, err = telWaehlen(cfg, "tel:0301234567", srv.Client()); err == nil || strings.Contains(err.Error(), "0301234567") {
		t.Fatalf("Fehler erwartet, ohne Nummer: %v", err)
	}
	cfg.Tel = ""
	if _, err = telWaehlen(cfg, "tel:0301234567", srv.Client()); err == nil {
		t.Fatal("ohne Telefon-Modul gewählt")
	}
}

func TestNummerAusText(t *testing.T) {
	gut := map[string]string{"030 1234567": "0301234567", " +49 (0) 30 / 12 34-567 ": "+49301234567", "Tel.: 0861/98765": "086198765", "Mobil 0151 23456789": "015123456789",
		"(030) 12345": "03012345", "0301234567\r\n": "0301234567", "Fax: 030.123.456": "030123456"}
	for ein, soll := range gut {
		if nr, ok := nummerAusText(ein); !ok || nr != soll {
			t.Errorf("%q → %q %v, erwartet %q", ein, nr, ok, soll)
		}
	}
	for _, ein := range []string{"", "1234", "Herr Mustermann 030 1234567", "12.03.2026 um 10 Uhr", "030 1234567 oder 030 7654321 und noch viel mehr Text dahinter, der zu lang ist", "49+301234567", "*21*0301234567#", "19,99 €"} {
		if nr, ok := nummerAusText(ein); ok {
			t.Errorf("%q als Nummer angenommen: %q", ein, nr)
		}
	}
}

func TestTelFavoriten(t *testing.T) {
	var gesehen map[string]string
	antwort := `{"favoriten":[{"name":"Klinik Beispiel, Pforte","nummer":"0301234567"},{"name":"","nummer":"030"},{"name":"Apotheke","nummer":"030 12"},{"name":"Labor\u0007","nummer":"+49301234568"}],"kurztaste":false}`
	code := 200
	srv := httptest.NewTLSServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		roh, _ := io.ReadAll(r.Body)
		_ = json.Unmarshal(roh, &gesehen)
		w.WriteHeader(code)
		_, _ = w.Write([]byte(antwort))
	}))
	defer srv.Close()
	cfg := &Config{ServerAdresse: srv.URL, StarterSchluessel: strings.Repeat("a", 64), Tel: "/starter/telefon", Arbeitsplatz: "abc123"}
	f, taste, err := telFavoriten(cfg, srv.Client())
	if err != nil || taste || len(f) != 2 || f[0] != (Favorit{"Klinik Beispiel, Pforte", "0301234567"}) || f[1] != (Favorit{"Labor", "+49301234568"}) {
		t.Fatalf("Favoriten: %v %v %v", f, taste, err)
	}
	if gesehen["action"] != "favoriten" || gesehen["arbeitsplatz"] != "abc123" {
		t.Fatalf("Anfrage falsch: %v", gesehen)
	}
	antwort = `{"favoriten":[]}`
	if f, taste, err = telFavoriten(cfg, srv.Client()); err != nil || !taste || len(f) != 0 {
		t.Fatalf("ohne Angabe gilt das Tastenkürzel: %v %v %v", f, taste, err)
	}
	code, antwort = 404, `{"error":"Unbekannte Aktion aus T2med."}`
	if f, _, err = telFavoriten(cfg, srv.Client()); err == nil || len(f) != 0 {
		t.Fatal("älteres Telefon-Modul: Fehler erwartet")
	}
	if link, err := telSenden(cfg, "abc", srv.Client()); err == nil || link != "" {
		t.Fatal("ungültige Nummer gesendet")
	}
}
