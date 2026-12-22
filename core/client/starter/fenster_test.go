package main

import (
	"encoding/json"
	"io"
	"net/http"
	"net/http/httptest"
	"os"
	"path/filepath"
	"strings"
	"testing"
)

// Nachgestelltes Telefon-Modul; antwort liefert (Code, Text) zu einer Anfrage.
func telServer(t *testing.T, antwort func(map[string]any) (int, string)) (*httptest.Server, *Config, *[]map[string]any) {
	t.Helper()
	gesehen := &[]map[string]any{}
	srv := httptest.NewTLSServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		roh, _ := io.ReadAll(r.Body)
		var d map[string]any
		_ = json.Unmarshal(roh, &d)
		*gesehen = append(*gesehen, d)
		code, text := antwort(d)
		w.WriteHeader(code)
		_, _ = w.Write([]byte(text))
	}))
	t.Cleanup(srv.Close)
	return srv, &Config{ServerAdresse: srv.URL, StarterSchluessel: strings.Repeat("a", 64), Tel: "/starter/telefon", Arbeitsplatz: "0123456789abcdef"}, gesehen
}

const zweiAnrufer = `{"ok":true,"an":true,"telefon":{"nummer":"201","name":"Empfang 1","schlange":"an"},"anrufer":[
 {"id":"aaaaaaaaaaaaaaaa","zeit":"09:41","name":"Beispiel,\n Berta","text":"angenommen","ton":"gut","waehlen":true,"akten":["Beispiel, Berta, 12.05.1985"]},
 {"id":"bbbbbbbbbbbbbbbb","zeit":"09:32","name":"0305550143","text":"hat aufgelegt","ton":"rot","waehlen":true,"akten":["Muster, Erik","Muster, Erika"]},
 {"id":"../boese","zeit":"09:31","name":"Falsch","text":"","ton":"","waehlen":true,"akten":[]},
 {"id":"cccccccccccccccc","zeit":"09:20","name":"Nummer unterdrückt","text":"hat aufgelegt","ton":"rot","waehlen":false,"akten":[]}]}`

func TestTelAnrufer(t *testing.T) {
	code, text := 200, zweiAnrufer
	srv, cfg, gesehen := telServer(t, func(map[string]any) (int, string) { return code, text })
	s, err := telAnrufer(cfg, srv.Client())
	if err != nil || !s.An || len(s.Anrufer) != 3 || s.Anrufer[0].Name != "Beispiel, Berta" || len(s.Anrufer[1].Akten) != 2 || (*gesehen)[0]["arbeitsplatz"] != "0123456789abcdef" {
		t.Fatalf("Anrufer: %+v %v", s, err)
	}
	if s.TelefonText() != "Telefon Empfang 1 · nehme Anrufe an" {
		t.Fatal(s.TelefonText())
	}
	// Älteres Telefon-Modul kennt die Abfrage nicht: nur das Wählfeld, kein Fehler
	code, text = 404, `{"error":"Unbekannte Aktion aus T2med."}`
	if s, err = telAnrufer(cfg, srv.Client()); err != nil || !s.Alt || s.TelefonText() != "" {
		t.Fatalf("alter Server: %+v %v", s, err)
	}
	code, text = 401, `{}`
	if _, err = telAnrufer(cfg, srv.Client()); err == nil {
		t.Fatal("401 ist ein Fehler")
	}
	// ausgeschaltet bzw. ohne Telefon
	code, text = 200, `{"ok":true,"an":false,"anrufer":[]}`
	s, _ = telAnrufer(cfg, srv.Client())
	if s.An || s.TelefonText() != "Letzte Anrufer sind an diesem PC aus" {
		t.Fatalf("aus: %+v", s)
	}
	text = `{"ok":true,"an":true,"telefon":null,"anrufer":[]}`
	s, _ = telAnrufer(cfg, srv.Client())
	if f := (Fenster{Telefon: true, Stand: &s}); f.Feld() || s.TelefonText() != "Diesem PC ist kein Telefon zugeordnet" {
		t.Fatalf("ohne Telefon: %+v", s)
	}
}

func TestTelAuftrag(t *testing.T) {
	srv, cfg, gesehen := telServer(t, func(d map[string]any) (int, string) {
		if d["action"] == "akte" {
			return 422, `{"error":"Dieser Anrufer steht nicht mehr in der Liste."}`
		}
		return 200, `{"ok":true}`
	})
	if link, err := telAuftrag(cfg, "waehlen", "aaaaaaaaaaaaaaaa", 0, srv.Client()); err != nil || link != "" {
		t.Fatal(link, err)
	}
	if d := (*gesehen)[0]; d["id"] != "aaaaaaaaaaaaaaaa" || d["nummer"] != nil {
		t.Fatalf("nur die Kennung: %v", d)
	}
	if _, err := telAuftrag(cfg, "akte", "aaaaaaaaaaaaaaaa", 1, srv.Client()); err == nil || !strings.Contains(err.Error(), "nicht mehr in der Liste") || (*gesehen)[1]["nr"] != float64(1) {
		t.Fatal(err)
	}
	for _, falsch := range []func() (string, error){
		func() (string, error) { return telAuftrag(cfg, "akte", "x", 0, srv.Client()) },
		func() (string, error) { return telAuftrag(cfg, "anrufer", "aaaaaaaaaaaaaaaa", 0, srv.Client()) },
		func() (string, error) { return telAuftrag(cfg, "akte", "aaaaaaaaaaaaaaaa", 3, srv.Client()) },
	} {
		if _, err := falsch(); err == nil {
			t.Fatal("angenommen")
		}
	}
	if len(*gesehen) != 2 {
		t.Fatal("Ungültiges ging hinaus")
	}
	if l := sucheLink(cfg, "Müster & Söhne"); l != srv.URL+"/verwaltung/patienten?q=M%C3%BCster+%26+S%C3%B6hne" {
		t.Fatal(l)
	}
}

func texte(teile []Teil) string {
	s := ""
	for _, k := range teile {
		if k.Art == "text" {
			s += k.Text + "|"
		}
	}
	return s
}

func aktionen(teile []Teil) map[string]int {
	m := map[string]int{}
	for _, k := range teile {
		if k.Aktion != "" {
			m[k.Aktion]++
		}
	}
	return m
}

func TestFensterInhalt(t *testing.T) {
	gut := Ansicht{Farbe: Gruen, Kopf: "verbunden", Zeilen: []Zeile{{"Drucker", "vKasse", Gruen}, {"Zertifikat", "vertrauenswürdig", Gruen}, {"Telefon", "Rechtsklick", Grau}}, Unter: "Arbeitsplatz „Empfang“"}
	var s TelStand
	srv, cfg, _ := telServer(t, func(map[string]any) (int, string) { return 200, zweiAnrufer })
	s, _ = telAnrufer(cfg, srv.Client())
	f := &Fenster{Ansicht: gut, Telefon: true, Stand: &s}
	teile, h := f.Teile()
	tx, ak := texte(teile), aktionen(teile)
	if !strings.Contains(tx, "alles in Ordnung|") || strings.Contains(tx, "Zertifikat") || !strings.Contains(tx, "Beispiel, Berta|09:41 · angenommen|") || ak["zurueck"] != 2 || ak["akte"] != 1 || ak["namen"] != 1 || ak["start"] != 1 {
		t.Fatalf("Entwurf A: %s %v", tx, ak)
	}
	for _, k := range teile {
		if k.X < 0 || k.X+k.W > fensterWeite || k.Y+k.H > h+1 {
			t.Fatalf("Teil außerhalb des Fensters: %+v", k)
		}
	}
	// Mehrere Namen: erst wählen
	f.Namen = "bbbbbbbbbbbbbbbb"
	teile, _ = f.Teile()
	if aktionen(teile)["akte"] != 3 || !strings.Contains(texte(teile), "Akte: Muster, Erika|") {
		t.Fatal("Auswahl der Namen fehlt")
	}
	for i := range teile {
		if teile[i].Aktion == "akte" && teile[i].Nr == 1 {
			if k := TrefferAuf(teile, teile[i].X+5, teile[i].Y+5); k == nil || k.ID != "bbbbbbbbbbbbbbbb" || k.Nr != 1 {
				t.Fatalf("Klick auf den zweiten Namen: %+v", k)
			}
		}
	}
	// Details klappen alles auf
	f.Details = true
	teile, _ = f.Teile()
	if tx = texte(teile); !strings.Contains(tx, "Zertifikat|vertrauenswürdig|") || aktionen(teile)["pruefen"] != 1 {
		t.Fatal(tx)
	}
	// Fehlerfall: nur die gelbe Zeile
	gelb := gut
	gelb.Farbe, gelb.Zeilen = Gelb, []Zeile{{"Drucker", "vTermine wird noch eingerichtet", Gelb}, {"Zertifikat", "vertrauenswürdig", Gruen}}
	f = &Fenster{Ansicht: gelb, Telefon: true, Stand: &s}
	teile, _ = f.Teile()
	if tx = texte(teile); !strings.Contains(tx, "1 Hinweis|") || !strings.Contains(tx, "Drucker: vTermine wird noch eingerichtet|") || strings.Contains(tx, "Zertifikat") {
		t.Fatal(tx)
	}
	if k := AnsichtKurz(Ansicht{Farbe: Rot, Kopf: "Agent läuft nicht", Zeilen: []Zeile{{"Praxisherz-Agent", "keine Rückmeldung", Rot}}}); k.Text != "Agent läuft nicht" || len(k.Zeilen) != 1 {
		t.Fatalf("%+v", k)
	}
	// Ohne Telefon-Modul: nur der Zustand
	f = &Fenster{Ansicht: gut}
	teile, _ = f.Teile()
	if ak = aktionen(teile); ak["start"] != 0 || ak["pruefen"] != 1 || strings.Contains(texte(teile), "Letzte Anrufer") {
		t.Fatalf("ohne Telefon: %v", ak)
	}
	// Älterer Server: Feld ja, Liste nein
	f = &Fenster{Ansicht: gut, Telefon: true, Stand: &TelStand{Alt: true}}
	teile, _ = f.Teile()
	if aktionen(teile)["start"] != 1 || strings.Contains(texte(teile), "Letzte Anrufer") {
		t.Fatal("alter Server")
	}
}

func TestFensterSuchen(t *testing.T) {
	f := &Fenster{Telefon: true, Such: "030 5550142"}
	if n, s := f.Eingabe(); n != "0305550142" || s {
		t.Fatal(n, s)
	}
	f.Such = "muster"
	if n, s := f.Eingabe(); n != "" || s {
		t.Fatal("ohne Antwort nichts wählen")
	}
	f.Gesucht, f.Treffer = true, []Treffer{{"Muster, Max", "0305550101", "hat angerufen 10:32"}, {"Musterklinik", "0305550102", ""}}
	f.Wahl = 1
	if n, _ := f.Eingabe(); n != "0305550102" {
		t.Fatal(n)
	}
	teile, _ := f.Teile()
	if ak := aktionen(teile); ak["treffer"] != 2 || ak["suchen"] != 1 {
		t.Fatalf("%v", ak)
	}
	f.Treffer = nil
	if n, s := f.Eingabe(); n != "" || !s {
		t.Fatal("kein Treffer: Enter sucht in Praxisherz")
	}
	f.Leeren()
	if f.Such != "" || f.Stand != nil || f.Treffer != nil {
		t.Fatal("beim Schließen bleibt nichts")
	}
	// Blättern und kleiner Bildschirm
	s := &TelStand{An: true, Telefon: &TelAnschluss{Nummer: "201"}}
	for i := 0; i < 12; i++ {
		s.Anrufer = append(s.Anrufer, Anrufer{ID: strings.Repeat("a", 16), Name: "Beispiel", Zeit: "10:00"})
	}
	f = &Fenster{Telefon: true, Stand: s}
	f.Teile()
	if !f.Blaettern(1) || f.Ab != 1 || !f.Blaettern(99) || f.Ab != 5 || f.Blaettern(1) || !f.Blaettern(-99) || f.Ab != 0 {
		t.Fatal(f.Ab)
	}
	f.Platz = 400
	if _, h := f.Teile(); h > 400 {
		t.Fatalf("zu hoch: %v", h)
	}
}

func TestTelSkript(t *testing.T) {
	srv, cfg, gesehen := telServer(t, func(d map[string]any) (int, string) {
		switch d["action"] {
		case "anrufer":
			return 200, zweiAnrufer
		case "suche":
			return 200, `{"treffer":[]}`
		}
		return 200, `{"ok":true}`
	})
	ordner := t.TempDir()
	data, _ := json.Marshal(cfg)
	_ = os.WriteFile(filepath.Join(ordner, "client.json"), data, 0o644)
	auf := ""
	ruf := func(ein string, args ...string) map[string]any {
		return telSkript(ordner, args, strings.NewReader(ein), func(_ *Config, l string) error { auf = l; return nil }, srv.Client())
	}
	if r := ruf("", "anrufer"); r["ok"] != true || r["an"] != true || r["feld"] != true || len(r["anrufer"].([]Anrufer)) != 3 {
		t.Fatalf("%v", r)
	}
	if r := ruf("030 5550142", "waehlen"); r["text"] != "Ihr Telefon wählt." || (*gesehen)[1]["nummer"] != "0305550142" {
		t.Fatalf("%v", r)
	}
	if r := ruf("Muster", "waehlen"); r["ok"] != false {
		t.Fatalf("%v", r)
	}
	if r := ruf("Muster", "suche"); r["ok"] != true || r["suchen"] != true || r["text"] == "" {
		t.Fatalf("%v", r)
	}
	if r := ruf("0305550142", "suche"); r["nummer"] != "0305550142" {
		t.Fatalf("%v", r)
	}
	if r := ruf("", "akte", "aaaaaaaaaaaaaaaa", "0"); r["ok"] != true {
		t.Fatalf("%v", r)
	}
	if r := ruf("", "zurueck", "aaaaaaaaaaaaaaaa"); r["ok"] != true || r["text"] != "Ihr Telefon wählt." {
		t.Fatalf("%v", r)
	}
	ruf("Muster", "suchen")
	if !strings.HasSuffix(auf, "/verwaltung/patienten?q=Muster") {
		t.Fatal(auf)
	}
	for _, a := range [][]string{{}, {"x"}, {"akte"}, {"akte", "aaaaaaaaaaaaaaaa", "x"}, {"zurueck", "../x"}} {
		if r := ruf("", a...); r["ok"] != false {
			t.Fatalf("%v: %v", a, r)
		}
	}
	// Nichts davon in Dateien
	_ = filepath.Walk(ordner, func(p string, i os.FileInfo, _ error) error {
		if !i.IsDir() {
			if b, _ := os.ReadFile(p); strings.Contains(string(b), "5550142") || strings.Contains(string(b), "Muster") {
				t.Fatalf("Spur in %s", p)
			}
		}
		return nil
	})
}
