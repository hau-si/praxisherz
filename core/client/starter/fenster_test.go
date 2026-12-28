package main

import (
	"encoding/json"
	"fmt"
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
 {"id":"aaaaaaaaaaaaaaaa","zeit":"09:41","name":"Beispiel,\n Berta","text":"angenommen","ton":"gut","waehlen":true,"patienten":[{"name":"Beispiel, Berta, 12.05.1985","t2med":true,"pruef":"1111111111111111"}]},
 {"id":"bbbbbbbbbbbbbbbb","zeit":"09:32","name":"0305550143","text":"hat aufgelegt","ton":"rot","waehlen":true,"patienten":[{"name":"Muster, Erik","t2med":true,"pruef":"1111111111111111"},{"name":"Muster, Erika","t2med":true,"pruef":"2222222222222222"}]},
 {"id":"../boese","zeit":"09:31","name":"Falsch","text":"","ton":"","waehlen":true,"patienten":[]},
 {"id":"cccccccccccccccc","zeit":"09:20","name":"Nummer unterdrückt","text":"hat aufgelegt","ton":"rot","waehlen":false,"patienten":[]}]}`

const mitPatienten = `{"ok":true,"an":true,"telefon":{"nummer":"201","name":"Empfang 1","schlange":"an"},"anrufer":[
 {"id":"aaaaaaaaaaaaaaaa","zeit":"09:41","name":"Beispiel, Berta","text":"angenommen","ton":"gut","waehlen":true,"patienten":[{"name":"Beispiel, Berta","t2med":true,"pruef":"1111111111111111"}]},
 {"id":"bbbbbbbbbbbbbbbb","zeit":"09:32","name":"0305550143","text":"hat aufgelegt","ton":"rot","waehlen":true,"patienten":[{"name":"Muster, Erik, 01.02.1960","t2med":true,"pruef":"1111111111111111"},{"name":"Muster, Erika, 02.03.1961","t2med":false,"pruef":"2222222222222222"}]},
 {"id":"cccccccccccccccc","zeit":"09:20","name":"Nummer unterdrückt","text":"hat aufgelegt","ton":"rot","waehlen":false,"patienten":[]}]}`

func TestTelAnrufer(t *testing.T) {
	code, text := 200, zweiAnrufer
	srv, cfg, gesehen := telServer(t, func(map[string]any) (int, string) { return code, text })
	s, err := telAnrufer(cfg, srv.Client())
	if err != nil || !s.An || len(s.Anrufer) != 3 || s.Anrufer[0].Name != "Beispiel, Berta" || len(s.Anrufer[1].Patienten) != 2 || !s.Anrufer[1].Patienten[1].T2med || !s.Anrufer[1].Patienten[1].Praxisherz || (*gesehen)[0]["arbeitsplatz"] != "0123456789abcdef" {
		t.Fatalf("Anrufer: %+v %v", s, err)
	}
	if s.TelefonText() != "Empfang 1 · Warteschlange" {
		t.Fatal(s.TelefonText())
	}
	// Einer ohne Patientennummer
	text = mitPatienten
	if s, err = telAnrufer(cfg, srv.Client()); err != nil || s.Anrufer[0].Patienten[0] != (AnruferPatient{"Beispiel, Berta", true, true, "1111111111111111"}) || s.Anrufer[1].Patienten[1] != (AnruferPatient{"Muster, Erika, 02.03.1961", false, true, "2222222222222222"}) || len(s.Anrufer[2].Patienten) != 0 {
		t.Fatalf("Patienten: %+v %v", s, err)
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
	if link, err := telAuftrag(cfg, "waehlen", "aaaaaaaaaaaaaaaa", 0, "", srv.Client()); err != nil || link != "" {
		t.Fatal(link, err)
	}
	if d := (*gesehen)[0]; d["id"] != "aaaaaaaaaaaaaaaa" || d["nummer"] != nil {
		t.Fatalf("nur die Kennung: %v", d)
	}
	if _, err := telAuftrag(cfg, "akte", "aaaaaaaaaaaaaaaa", 1, "", srv.Client()); err == nil || !strings.Contains(err.Error(), "nicht mehr in der Liste") || (*gesehen)[1]["nr"] != float64(1) {
		t.Fatal(err)
	}
	for _, falsch := range []func() (string, error){
		func() (string, error) { return telAuftrag(cfg, "akte", "x", 0, "", srv.Client()) },
		func() (string, error) { return telAuftrag(cfg, "anrufer", "aaaaaaaaaaaaaaaa", 0, "", srv.Client()) },
		func() (string, error) { return telAuftrag(cfg, "akte", "aaaaaaaaaaaaaaaa", 50, "", srv.Client()) },
		func() (string, error) { return telAuftrag(cfg, "akte", "aaaaaaaaaaaaaaaa", 0, "4711", srv.Client()) },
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
	if strings.Contains(tx, "alles in Ordnung") || strings.Contains(tx, "Zertifikat") || !strings.Contains(tx, "Beispiel, Berta|09:41 · angenommen|") || ak["zurueck"] != 2 || ak["akte"] != 1 || ak["schlange"] != 1 || !strings.Contains(tx, "Empfang 1 · Warteschlange|") || h > 250 {
		t.Fatalf("Entwurf A: %s %v", tx, ak)
	}
	for _, k := range teile {
		if k.X < 0 || k.X+k.W > fensterWeite || k.Y+k.H > h+1 {
			t.Fatalf("Teil außerhalb des Fensters: %+v", k)
		}
	}
	// Mehrere Patienten mit dieser Nummer: aufklappen, dann hat jeder seine Herzen
	f.NamenZeigen("bbbbbbbbbbbbbbbb")
	teile, _ = f.Teile()
	if ak = aktionen(teile); ak["akte"] != 3 || ak["namen"] != 1 || !strings.Contains(texte(teile), "2 ▴|") || !strings.Contains(texte(teile), "Muster, Erika|") {
		t.Fatalf("Auswahl der Namen fehlt: %v", ak)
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

func ueberlappt(t *testing.T, teile []Teil) {
	t.Helper()
	for i, a := range teile {
		for _, b := range teile[i+1:] {
			if a.Aktion != "" && b.Aktion != "" && a.X < b.X+b.W && b.X < a.X+a.W && a.Y < b.Y+b.H && b.Y < a.Y+a.H {
				t.Fatalf("Knöpfe überlappen: %+v und %+v", a, b)
			}
		}
	}
}

// „In T2med öffnen“ und „In Praxisherz öffnen“ (Wunsch des Nutzers 22.12.2026)
func TestFensterPatientOeffnen(t *testing.T) {
	srv, cfg, _ := telServer(t, func(map[string]any) (int, string) { return 200, mitPatienten })
	s, _ := telAnrufer(cfg, srv.Client())
	f := &Fenster{Telefon: true, Stand: &s}
	teile, h := f.Teile()
	ueberlappt(t, teile)
	if ak := aktionen(teile); ak["akte"] != 1 || ak["praxisherz"] != 1 || ak["namen"] != 1 || ak["zurueck"] != 2 || !strings.Contains(texte(teile), "2 ▾|") {
		t.Fatalf("%v %s", ak, texte(teile))
	}
	for _, k := range teile {
		if k.X < 0 || k.X+k.W > fensterWeite || k.Y+k.H > h+1 {
			t.Fatalf("Teil außerhalb des Fensters: %+v", k)
		}
	}
	f.NamenZeigen("bbbbbbbbbbbbbbbb") // der zweite ohne Patientennummer: nur Praxisherz
	teile, _ = f.Teile()
	ueberlappt(t, teile)
	n := 0
	for _, k := range teile {
		if k.ID == "bbbbbbbbbbbbbbbb" && k.Aktion == "praxisherz" && k.Nr == 1 && k.Pruef == "2222222222222222" {
			n++
		}
		if k.ID == "bbbbbbbbbbbbbbbb" && k.Aktion == "akte" && k.Nr == 1 {
			t.Fatal("T2med ohne Patientennummer")
		}
	}
	if n != 1 {
		t.Fatal("In Praxisherz öffnen fehlt")
	}
	// Neue Liste: gleiche Namen behalten die Wahl, geänderte nicht
	gleich, _ := telAnrufer(cfg, srv.Client())
	if f.StandSetzen(&gleich); f.Namen != "bbbbbbbbbbbbbbbb" {
		t.Fatal("Wahl verloren")
	}
	anders, _ := telAnrufer(cfg, srv.Client())
	anders.Anrufer[1].Patienten = anders.Anrufer[1].Patienten[:1]
	if f.StandSetzen(&anders); f.Namen != "" {
		t.Fatal("Wahl gilt für einen anderen Patienten")
	}
}

// Kleiner Bildschirm: Der Eintrag, den man aufklappt, bleibt zu sehen – mit seinen Namen und Knöpfen.
func TestFensterKleinerBildschirm(t *testing.T) {
	s := TelStand{An: true, Telefon: &TelAnschluss{Nummer: "201"}}
	for i := 0; i < 12; i++ {
		s.Anrufer = append(s.Anrufer, Anrufer{ID: fmt.Sprintf("%016x", i), Name: "0305550100", Waehlen: true, Patienten: []AnruferPatient{{Name: "A", T2med: true, Praxisherz: true}, {Name: "B", Praxisherz: true}, {Name: "C", Praxisherz: true}}})
	}
	for _, platz := range []float64{0, 300, 340, 400, 576, 1000} {
		for _, alle := range []bool{false, true} {
			f := &Fenster{Telefon: true, Stand: &s, Platz: platz, Alle: alle}
			f.Teile()
			for i := 0; i < f.zahl; i++ {
				g := &Fenster{Telefon: true, Stand: &s, Platz: platz, Alle: alle}
				g.NamenZeigen(s.Anrufer[i].ID)
				teile, h := g.Teile()
				ueberlappt(t, teile)
				namen, knoepfe := 0, 0
				for _, k := range teile {
					if k.ID == s.Anrufer[i].ID && k.Aktion == "namen" {
						namen++
					}
					if k.ID == s.Anrufer[i].ID && k.Aktion == "praxisherz" {
						knoepfe++
					}
				}
				if namen != 1 || knoepfe != len(s.Anrufer[i].Patienten) || (platz > 0 && h > platz) || g.Ab != 0 {
					t.Fatalf("Platz %v, alle %v, Eintrag %d: %d Namen, %d Knöpfe, Höhe %v", platz, alle, i, namen, knoepfe, h)
				}
			}
		}
	}
	// Schon drei Einträge passen nicht: Der dritte ist trotzdem erreichbar
	s.Anrufer = s.Anrufer[:3]
	f := &Fenster{Telefon: true, Stand: &s, Platz: 200}
	if teile, _ := f.Teile(); aktionen(teile)["mehr"] != 1 || !strings.Contains(texte(teile), "Alle 3 ▾") {
		t.Fatal(texte(teile))
	}
}

// Wessen Akte? Steht der Anrufer nicht mit dem Namen des Patienten da, nennt die Zeile ihn; das Geburtsdatum hat ein eigenes Feld.
func TestFensterNamen(t *testing.T) {
	lang := "Freifrau von Musterhausen-Beispielberg, Maximiliane Alexandra"
	s := TelStand{An: true, Telefon: &TelAnschluss{Nummer: "201"}, Anrufer: []Anrufer{
		{ID: "aaaaaaaaaaaaaaaa", Name: "0305550100", Patienten: []AnruferPatient{{Name: "Heimbewohner, Paula", T2med: true, Praxisherz: true}}},
		{ID: "bbbbbbbbbbbbbbbb", Name: "Beispiel, Berta", Patienten: []AnruferPatient{{Name: "Beispiel, Berta", T2med: true, Praxisherz: true}}},
		{ID: "cccccccccccccccc", Name: "0305550101", Patienten: []AnruferPatient{{Name: lang + ", 01.02.1960"}, {Name: lang + ", 03.04.1990"}}}}}
	f := &Fenster{Telefon: true, Stand: &s, Namen: "cccccccccccccccc"}
	teile, _ := f.Teile()
	ueberlappt(t, teile)
	tx := texte(teile)
	if ak := aktionen(teile); !strings.Contains(tx, "0305550100|") || !strings.Contains(tx, "|Heimbewohner, Paula|") || strings.Count(tx, "Beispiel, Berta|") != 1 || !strings.Contains(tx, "|01.02.1960|") || !strings.Contains(tx, "|03.04.1990|") || ak["akte"] != 2 || ak["praxisherz"] != 2 {
		t.Fatal(tx)
	}
	for text, soll := range map[string][2]string{"Muster, Max · geb. 01.02.1960": {"Muster, Max", "01.02.1960"}, "Muster, Max": {"Muster, Max", ""}, "Muster, Max, 01.02.1960": {"Muster, Max", "01.02.1960"}} {
		if n, g := nameGeburt(text); n != soll[0] || g != soll[1] {
			t.Fatal(text, n, g)
		}
	}
	for _, k := range func() []AnrufTeil {
		a, _ := AnrufTeile(AnrufAnzeige{Patienten: []string{lang + " · geb. 01.02.1960"}}, false)
		return a
	}() {
		if k.Text == "geb. 01.02.1960" {
			return
		}
	}
	t.Fatal("Geburtsdatum im Fenster „Anruf“")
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
	teile, klein := f.Teile()
	if ak := aktionen(teile); ak["mehr"] != 1 || ak["alle"] != 0 || strings.Count(texte(teile), "Beispiel|") != 3 || !strings.Contains(texte(teile), "Alle 12 ▾") {
		t.Fatalf("nur drei Anrufer, Rest auf Klick: %v %s", ak, texte(teile))
	}
	f.Alle = true
	teile, gross := f.Teile()
	if ak := aktionen(teile); ak["mehr"] != 1 || ak["alle"] != 1 || strings.Count(texte(teile), "Beispiel|") != 10 || gross <= klein {
		t.Fatalf("aufgeklappt: %v %s", ak, texte(teile))
	}
	if !f.Blaettern(1) || f.Ab != 1 || !f.Blaettern(99) || f.Ab != 2 || f.Blaettern(1) || !f.Blaettern(-99) || f.Ab != 0 {
		t.Fatal(f.Ab)
	}
	f.Platz = 300
	if _, h := f.Teile(); h > 300 {
		t.Fatalf("zu hoch: %v", h)
	}
}

// Schalter der Warteschlange (Wunsch des Nutzers 22.12.2026)
func TestFensterWarteschlange(t *testing.T) {
	for stand, soll := range map[string][2]bool{"an": {true, true}, "ab": {true, false}, "aus": {true, false}, "getrennt": {}, "": {}} {
		a := &TelAnschluss{Nummer: "201", Name: "Empfang 1", Schlange: stand}
		if geht, an := a.Schalten(); geht != soll[0] || an != soll[1] {
			t.Fatalf("%q: %v %v", stand, geht, an)
		}
		f := &Fenster{Telefon: true, Stand: &TelStand{An: true, Telefon: a}}
		teile, _ := f.Teile()
		if (aktionen(teile)["schlange"] == 1) != soll[0] {
			t.Fatalf("%q: Schalter", stand)
		}
	}
	if geht, _ := (*TelAnschluss)(nil).Schalten(); geht {
		t.Fatal("ohne Telefon")
	}
	// Auch wenn die Anruferliste an diesem PC aus ist; Titel unter der Maus, Meldungen gehen vor
	f := &Fenster{Telefon: true, Stand: &TelStand{Telefon: &TelAnschluss{Nummer: "201", Schlange: "an"}}}
	teile, _ := f.Teile()
	titel := ""
	for _, k := range teile {
		if k.Aktion == "schlange" {
			titel = TitelAuf(teile, k.X+20, k.Y+5)
		}
	}
	if titel != "Von der Warteschlange abmelden" || TitelAuf(teile, 1, 1) != "" {
		t.Fatal(titel)
	}
	f.Zeigt = titel
	if teile, _ = f.Teile(); !strings.Contains(texte(teile), titel) {
		t.Fatal("Titel fehlt")
	}
	f.Meldung = "Telefon 201 gehört nicht zur Warteschlange oder die Telefonanlage hat abgelehnt."
	if teile, _ = f.Teile(); !strings.Contains(texte(teile), f.Meldung) {
		t.Fatal("Meldung fehlt")
	}
	srv, cfg, gesehen := telServer(t, func(d map[string]any) (int, string) {
		if d["an"] == true {
			return 422, `{"error":"Telefon 201 ist nicht zugelassen."}`
		}
		return 200, `{"ok":true,"schlange":"ab"}`
	})
	if err := telSchlange(cfg, false, srv.Client()); err != nil || (*gesehen)[0]["action"] != "schlange" || (*gesehen)[0]["an"] != false || (*gesehen)[0]["arbeitsplatz"] != "0123456789abcdef" {
		t.Fatal(err, *gesehen)
	}
	if err := telSchlange(cfg, true, srv.Client()); err == nil || !strings.Contains(err.Error(), "nicht zugelassen") {
		t.Fatal(err)
	} else if s := telFehlertext(err); s != "Telefon 201 ist nicht zugelassen." {
		t.Fatal(s)
	}
	// Die lange Meldung passt ganz ins Fenster (je Zeile rund 27 Zeichen)
	f.Meldung = "Telefon 201 ist für die Gruppe „Normal“ nicht zugelassen. Ein Admin nimmt es unter Telefon → Rufgruppen bei den Standards auf."
	teile, h := f.Teile()
	for _, k := range teile {
		if k.Text == f.Meldung && (!k.Umbruch || k.H < 16*5 || k.Y+k.H > h) {
			t.Fatalf("Meldung abgeschnitten: %+v", k)
		}
	}
	ueberlappt(t, teile)
}

func TestTelSkript(t *testing.T) {
	link := ""
	srv, cfg, gesehen := telServer(t, func(d map[string]any) (int, string) {
		switch d["action"] {
		case "anrufer":
			return 200, zweiAnrufer
		case "suche":
			return 200, `{"treffer":[]}`
		case "praxisherz":
			return 200, `{"ok":true,"url":"` + link + `"}`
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
	if r := ruf("", "anrufer"); r["schalter"] != true || r["schlange"] != true || r["fuss"] != "Empfang 1 · Warteschlange" {
		t.Fatalf("%v", r)
	}
	if r := ruf("", "schlange", "ab"); r["ok"] != true || (*gesehen)[len(*gesehen)-1]["an"] != false {
		t.Fatalf("%v", r)
	}
	*gesehen = (*gesehen)[:1]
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
	if r := ruf("", "praxisherz", "aaaaaaaaaaaaaaaa", "1"); r["ok"] != false || auf != "" { // Server ohne Link
		t.Fatalf("%v %s", r, auf)
	}
	link = srv.URL + "/telefon/anrufer/oeffnen/0123"
	if r := ruf("", "praxisherz", "aaaaaaaaaaaaaaaa", "1", "1111111111111111"); r["ok"] != true || r["text"] != "" || auf != link || (*gesehen)[len(*gesehen)-1]["nr"] != float64(1) || (*gesehen)[len(*gesehen)-1]["pruef"] != "1111111111111111" {
		t.Fatalf("%v %s", r, auf)
	}
	auf, link = "", "https://fremd.example.org/x"
	if r := ruf("", "praxisherz", "aaaaaaaaaaaaaaaa", "0"); r["ok"] != false || auf != "" {
		t.Fatalf("fremder Link: %v %s", r, auf)
	}
	ruf("Muster", "suchen")
	if !strings.HasSuffix(auf, "/verwaltung/patienten?q=Muster") {
		t.Fatal(auf)
	}
	for _, a := range [][]string{{}, {"x"}, {"akte"}, {"akte", "aaaaaaaaaaaaaaaa", "x"}, {"zurueck", "../x"}, {"schlange"}, {"schlange", "x"}} {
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

// Der Knopf unter der Maus wird hervorgehoben, die Liste für Klicks bleibt unverändert.
func TestSchwebt(t *testing.T) {
	f := &Fenster{Telefon: true, Ton: TonStand{Moeglich: true, Aktiv: "rechner", Tisch: "201"}, Stand: &TelStand{An: true, Telefon: &TelAnschluss{Nummer: "201", Schlange: "an"},
		Anrufer: []Anrufer{{ID: "a", Name: "Pflegeheim Beispiel", Zeit: "10:00", Waehlen: true, Patienten: []AnruferPatient{{Name: "Muster, Erika"}, {Name: "Mustermann, Max"}}}}}}
	teile, _ := f.Teile()
	vorher := fmt.Sprint(teile)
	gesehen := map[string]bool{}
	for i, k := range teile {
		if k.Aktion == "" {
			continue
		}
		neu, nr := Schwebt(teile, k.X+k.W/2, k.Y+k.H/2)
		if nr != i || fmt.Sprint(neu) == vorher || fmt.Sprint(teile) != vorher {
			t.Fatal(k.Aktion, nr, i)
		}
		gesehen[k.Aktion] = true
		if k.Aktion == "zurueck" && (neu[i-1].Farbe != schwebeFarbe(fHell) || len(neu) != len(teile)) {
			t.Fatal("runder Knopf", neu[i-1])
		}
		if k.Aktion == "details" && (len(neu) != len(teile)+1 || neu[i].Art != "kasten" || neu[i+1].Aktion != "details") {
			t.Fatal("Schrift ohne Fläche")
		}
	}
	for _, a := range []string{"oeffnen", "start", "zurueck", "namen", "details", "geraet", "schlange"} {
		if !gesehen[a] {
			t.Fatal("fehlt:", a)
		}
	}
	if neu, nr := Schwebt(teile, -1, -1); nr != -1 || len(neu) != len(teile) {
		t.Fatal("ohne Maus")
	}
	if schwebeFarbe(fGruen) != 0x0e544a || schwebeFarbe(fWeiss) != 0xbfe0d2 || schwebeFarbe(fHerzRot) != 0x992d22 {
		t.Fatalf("%06x", schwebeFarbe(fGruen))
	}
}
