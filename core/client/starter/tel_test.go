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
