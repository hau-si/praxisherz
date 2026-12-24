package main

import (
	"bytes"
	"encoding/binary"
	"encoding/json"
	"net/http"
	"net/http/httptest"
	"os"
	"path/filepath"
	"strings"
	"testing"
	"time"
)

const (
	nfA = "a1b2c3d4e5f60718"
	nfB = "00112233445566ff"
)

// notrufUmgebung: Datenordner mit client.json, eigener Ordner des Benutzers und ein Server, der sich die Aufträge merkt.
func notrufUmgebung(t *testing.T) (ordner string, srv *httptest.Server, gesehen *[]map[string]any, antwort *string, code *int) {
	t.Helper()
	ordner = t.TempDir()
	t.Setenv("XDG_CACHE_HOME", t.TempDir())
	t.Setenv("HOME", t.TempDir())
	t.Setenv("LocalAppData", t.TempDir())
	gesehen, antwort, code = &[]map[string]any{}, new(string), new(int)
	*antwort, *code = `{"notruf":{"an":true,"raum":"Labor","rufe":[]}}`, 200
	srv = httptest.NewTLSServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		var d map[string]any
		_ = json.NewDecoder(r.Body).Decode(&d)
		d["pfad"], d["zugang"] = r.URL.Path, r.Header.Get("Authorization")
		*gesehen = append(*gesehen, d)
		w.WriteHeader(*code)
		_, _ = w.Write([]byte(*antwort))
	}))
	t.Cleanup(srv.Close)
	cfg, _ := json.Marshal(map[string]any{"server_url": srv.URL, "launcher_key": strings.Repeat("k", 64), "certificate_sha256": strings.Repeat("a", 64),
		"aktionen": map[string]string{}, "arbeitsplatz": "0123456789abcdef"})
	if err := os.WriteFile(filepath.Join(ordner, "client.json"), cfg, 0o600); err != nil {
		t.Fatal(err)
	}
	if _, err := loadConfig(filepath.Join(ordner, "client.json")); err != nil {
		t.Fatal(err)
	}
	return
}

func notrufAktionen(f *NotrufFlaeche) (s []string) {
	if f != nil {
		for _, k := range f.Teile {
			if k.Aktion != "" {
				s = append(s, strings.SplitN(k.Aktion, ":", 2)[0])
			}
		}
	}
	return
}

func notrufTexte(f *NotrufFlaeche) string {
	s := ""
	if f != nil {
		for _, k := range f.Teile {
			s += k.Text + "|"
		}
	}
	return s
}

// Der Dienst legt den Stand ab, schreibt nur bei Änderungen, behält ihn ohne Verbindung und räumt ihn weg, wenn der Notfallruf aus ist.
func TestNotrufDienst(t *testing.T) {
	ordner, _, _, _, _ := notrufUmgebung(t)
	antwort, code := `{"auftraege":[],"stand":"","notruf":{"an":true,"raum":"Labor","rufe":[{"id":"`+nfA+`","art":"laut","raum":"Empfang","name":"Carla Muster","seit":1,"rest":899,"kommt":[]}]}}`, 200
	srv := httptest.NewTLSServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		w.WriteHeader(code)
		_, _ = w.Write([]byte(antwort))
	}))
	defer srv.Close()
	a := &Agent{Ordner: ordner, Client: srv.Client(), Plattform: &testPlattform{ordner: t.TempDir()}, cfg: &Config{ServerAdresse: srv.URL}, ac: AgentConfig{Token: "x"}}
	if err := a.Schritt(); err != nil {
		t.Fatal(err)
	}
	v := NotrufAnsichtBauen(ordner, time.Now())
	if !v.An || !v.Ton || v.Gross == nil || !strings.Contains(notrufTexte(v.Gross), "Empfang|Carla Muster ruft") || strings.Join(v.Zeigt, "") != nfA {
		t.Fatalf("%+v", v)
	}
	// nur die Sekunden anders: keine neue Datei
	alt := time.Now().Add(-time.Minute)
	_ = os.Chtimes(notrufPfad(ordner), alt, alt)
	antwort = strings.Replace(antwort, `"seit":1,"rest":899`, `"seit":3,"rest":897`, 1)
	_ = a.Schritt()
	if st, _ := os.Stat(notrufPfad(ordner)); time.Since(st.ModTime()) < 30*time.Second {
		t.Fatal("jede Abfrage schreibt")
	}
	code = 500 // Netz weg: der Notfall bleibt stehen
	if a.Schritt() == nil || !NotrufAnsichtBauen(ordner, time.Now()).Ton {
		t.Fatal("ohne Verbindung verschwunden")
	}
	if v = NotrufAnsichtBauen(ordner, time.Now().Add(15*time.Minute)); v.Ton || v.Gross != nil {
		t.Fatal("endet nicht mit seiner Zeit")
	}
	antwort, code = `{"auftraege":[],"stand":""}`, 200
	_ = a.Schritt()
	if _, err := os.Stat(notrufPfad(ordner)); err == nil {
		t.Fatal("ausgeschaltet: Datei bleibt liegen")
	}
	if v = NotrufAnsichtBauen(ordner, time.Now()); v.An || v.Gross != nil || v.Klein != nil {
		t.Fatalf("%+v", v)
	}
}

// Unlesbares verdeckt die gültigen Rufe nicht.
func TestNotrufSaubern(t *testing.T) {
	n := (&Notruf{An: true, Rufe: []NotrufRuf{{ID: "../x", Art: "laut", Rest: 5}, {ID: nfA, Art: "kaffee", Rest: 5}, {ID: nfA, Art: "laut", Rest: 0},
		{ID: nfB, Art: "laut", Raum: "a\nb", Name: strings.Repeat("x", 101), Rest: 9, Kommt: []string{"\x00"}}}}).saubern()
	if len(n.Rufe) != 1 || n.Rufe[0].Raum != "?" || n.Rufe[0].Name != "?" || n.Rufe[0].Kommt[0] != "?" {
		t.Fatalf("%+v", n)
	}
	viele := &Notruf{}
	for i := 0; i < 30; i++ {
		viele.Rufe = append(viele.Rufe, NotrufRuf{ID: nfA, Art: "laut", Rest: 9})
	}
	if len(viele.saubern().Rufe) != notrufMax || (*Notruf)(nil).saubern() != nil {
		t.Fatal("Grenze")
	}
}

// Welche Fenster welcher Ruf zeigt: laut groß mit Ton, leise klein ohne Ton, eigener leiser Ruf nur der Punkt, Probealarm gelb.
func TestNotrufFenster(t *testing.T) {
	jetzt := time.Now()
	zeichnen := func(e notrufEigen, r ...NotrufRuf) NotrufAnsicht {
		for i := range r {
			r[i].Rest, r[i].Seit = 800, 65
		}
		v := notrufZeichnen(&Notruf{An: true, Raum: "Labor", Rufe: r}, e, jetzt)
		for _, f := range []*NotrufFlaeche{v.Gross, v.Klein} { // nichts steht über, kein Knopf liegt über einem anderen
			if f == nil {
				continue
			}
			for i, k := range f.Teile {
				if k.X < 0 || k.Y < 0 || k.X+k.W > f.B || k.Y+k.H > f.H {
					t.Fatalf("außerhalb: %+v (%v × %v)", k, f.B, f.H)
				}
				for _, b := range f.Teile[i+1:] {
					if k.Aktion != "" && b.Aktion != "" && k.X < b.X+b.W && b.X < k.X+k.W && k.Y < b.Y+b.H && b.Y < k.Y+k.H {
						t.Fatalf("überlappen: %+v %+v", k, b)
					}
				}
			}
		}
		return v
	}
	laut := NotrufRuf{ID: nfA, Art: "laut", Raum: "Empfang", Name: "Carla Muster"}
	v := zeichnen(notrufEigen{}, laut)
	if s := strings.Join(notrufAktionen(v.Gross), " "); s != "komme ton-aus beendet" || !v.Ton || v.Klein != nil || !strings.Contains(notrufTexte(v.Gross), "seit 1:05 Minuten|") ||
		!strings.Contains(notrufTexte(v.Gross), "Ersetzt nicht den Notruf 112.") {
		t.Fatal(s, v.Ton, notrufTexte(v.Gross))
	}
	lang := laut
	lang.Raum, lang.Name = "Behandlungszimmer im Untergeschoss neben dem Aufzug", ""
	if v = zeichnen(notrufEigen{}, lang); !strings.Contains(notrufTexte(v.Gross), "Am PC ausgelöst") {
		t.Fatal(notrufTexte(v.Gross))
	}
	still, ich := laut, laut
	still.Still, ich.Still, ich.Ich = true, true, true // „Ich komme“ macht das Gerät auch still (Notruf::komme)
	if v = zeichnen(notrufEigen{}, still); v.Ton || v.Gross != nil || strings.Join(notrufAktionen(v.Klein), " ") != "komme beendet" {
		t.Fatalf("Ton aus: %+v", v)
	}
	if v = zeichnen(notrufEigen{}, ich); v.Ton || strings.Join(notrufAktionen(v.Klein), " ") != "doch-nicht beendet" {
		t.Fatalf("Ich komme: %+v", v)
	}
	leise := NotrufRuf{ID: nfB, Art: "leise", Raum: "Zimmer 1", Name: "Dora Probe"}
	if v = zeichnen(notrufEigen{}, leise); v.Ton || v.Gross != nil || !strings.Contains(notrufTexte(v.Klein), "Bitte leise kommen|Zimmer 1|") || !strings.Contains(notrufTexte(v.Klein), "Bei Gefahr 110 wählen.") {
		t.Fatalf("leise: %+v", v)
	}
	if v = zeichnen(notrufEigen{}, laut, leise); !v.Ton || v.Gross == nil || v.Klein == nil || len(v.Zeigt) != 2 {
		t.Fatalf("beide: %+v", v)
	}
	eigenLeise := leise
	eigenLeise.Eigen = true
	if v = zeichnen(notrufEigen{}, eigenLeise); v.Klein != nil || v.Gross != nil || v.Ton || v.Punkt != "auf:"+nfB || len(v.Zeigt) != 0 {
		t.Fatalf("eigener leiser Ruf: %+v", v)
	}
	if v = zeichnen(notrufEigen{Auf: nfB}, eigenLeise); strings.Join(notrufAktionen(v.Klein), " ") != "beendet zu raeume" {
		t.Fatalf("%+v", v)
	}
	eigen := laut
	eigen.Eigen, eigen.Fertig, eigen.Gesamt, eigen.Erreicht, eigen.Fehlt, eigen.Kommt = true, true, 3, 1, []string{"Labor", "Büro"}, []string{"Dr. Erika Beispiel", "A", "B", "C", "D", "E", "F"}
	v = zeichnen(notrufEigen{}, eigen)
	if s := notrufTexte(v.Klein); v.Ton || v.Gross != nil || !strings.Contains(s, "Dr. Erika Beispiel kommt") || !strings.Contains(s, "und 3 weitere") ||
		!strings.Contains(s, "1 von 3 anderen PCs erreicht. Nicht erreicht: Labor, Büro.") || strings.Join(notrufAktionen(v.Klein), " ") != "beendet fehlalarm raeume" {
		t.Fatal(s, notrufAktionen(v.Klein))
	}
	raeume := make([]string, 40)
	for i := range raeume {
		raeume[i] = "Raum"
	}
	if v = zeichnen(notrufEigen{RaumFuer: nfA, Raeume: raeume}, eigen); len(notrufAktionen(v.Klein)) != 24 {
		t.Fatal(len(notrufAktionen(v.Klein)))
	}
	probe := NotrufRuf{ID: nfA, Art: "probe", Raum: "Probealarm"}
	if v = zeichnen(notrufEigen{}, probe); v.Ton || !v.Probe || len(v.Zeigt) != 1 || !strings.Contains(notrufTexte(v.Klein), "Es ist nichts passiert") {
		t.Fatalf("Probe: %+v", v)
	}
	if v = zeichnen(notrufEigen{Weg: []string{nfA}}, probe); v.Klein != nil {
		t.Fatal("„Gesehen“ wirkt nicht")
	}
}

// Klicks: Auftrag an den Server, die Antwort gilt sofort – auch wenn die Datei des Dienstes noch den alten Stand hat –, danach wieder der Dienst.
func TestNotrufTun(t *testing.T) {
	ordner, srv, gesehen, antwort, code := notrufUmgebung(t)
	letzter := func() map[string]any { return (*gesehen)[len(*gesehen)-1] }
	dienst := func(rufe string, vor time.Duration) {
		_ = os.WriteFile(notrufPfad(ordner), []byte(`{"zeit":`+jsonZahl(time.Now().Add(-vor).UnixMilli())+`,"notruf":{"an":true,"raum":"Labor","rufe":[`+rufe+`]}}`), 0o644)
	}
	eigen := `{"id":"` + nfA + `","art":"laut","raum":"Labor","name":"","seit":0,"rest":900,"eigen":true,"kommt":[],"gesamt":2}`
	dienst("", time.Second)
	*antwort = `{"id":"` + nfA + `","notruf":{"an":true,"raum":"Labor","rufe":[` + eigen + `]}}`
	if err := NotrufTun(ordner, "laut", srv.Client(), time.Now()); err != nil {
		t.Fatal(err)
	}
	if l := letzter(); l["pfad"] != "/starter-notruf" || l["aktion"] != "ausloesen" || l["art"] != "laut" || l["arbeitsplatz"] != "0123456789abcdef" || l["bestaetigt"] != false || !strings.HasPrefix(l["zugang"].(string), "Bearer kkk") {
		t.Fatalf("%v", l)
	}
	if v := NotrufAnsichtBauen(ordner, time.Now()); !strings.Contains(notrufTexte(v.Klein), "Notfall läuft|Labor") {
		t.Fatalf("Antwort gilt nicht sofort: %+v", v)
	}
	if v := NotrufAnsichtBauen(ordner, time.Now().Add(6*time.Second)); v.Klein != nil {
		t.Fatal("Antwort verdrängt den Dienst auf Dauer")
	}
	dienst(eigen, -time.Second)
	// anderer Raum
	*antwort = `{"raeume":["Empfang","Labor: hinten"],"notruf":{"an":true,"raum":"Labor","rufe":[` + eigen + `]}}`
	_ = NotrufTun(ordner, "raeume:"+nfA, srv.Client(), time.Now())
	if v := NotrufAnsichtBauen(ordner, time.Now()); letzter()["raeume"] != true || strings.Join(notrufAktionen(v.Klein), " ") != "raum raum" {
		t.Fatalf("%v %+v", letzter(), v)
	}
	_ = NotrufTun(ordner, "raum:"+nfA+":Labor: hinten", srv.Client(), time.Now())
	if l := letzter(); l["aktion"] != "raum" || l["raum"] != "Labor: hinten" || l["id"] != nfA {
		t.Fatalf("%v", l)
	}
	// beendet: kurz „Rückgängig“
	*antwort = `{"notruf":{"an":true,"raum":"Labor","rufe":[]}}`
	time.Sleep(20 * time.Millisecond)
	dienst(eigen, 10*time.Millisecond) // älter als die Antwort, jünger als die davor
	if err := NotrufTun(ordner, "beendet:"+nfA, srv.Client(), time.Now()); err != nil {
		t.Fatal(err)
	}
	if v := NotrufAnsichtBauen(ordner, time.Now().Add(time.Second)); strings.Join(notrufAktionen(v.Klein), " ") != "weiter" || !strings.Contains(notrufTexte(v.Klein), "Beendet: Labor") {
		t.Fatalf("%+v", notrufTexte(v.Klein))
	}
	dienst("", -time.Minute)
	if v := NotrufAnsichtBauen(ordner, time.Now().Add(11*time.Second)); v.Klein != nil {
		t.Fatal("„Rückgängig“ bleibt stehen")
	}
	// mehrere Rufe: der erste Druck fragt nach, der nächste binnen 15 Sekunden ruft
	*antwort = `{"nachfrage":true,"notruf":{"an":true,"raum":"Labor","rufe":[]}}`
	jetzt := time.Now()
	if err := NotrufTun(ordner, "leise", srv.Client(), jetzt); err == nil || !strings.Contains(err.Error(), "Wirklich noch einmal rufen?") {
		t.Fatal(err)
	}
	*antwort = `{"id":"` + nfB + `","notruf":{"an":true,"raum":"Labor","rufe":[]}}`
	if v := NotrufAnsichtBauen(ordner, jetzt); strings.Join(notrufAktionen(v.Klein), " ") != "leise still" || v.Gross != nil {
		t.Fatalf("Nachfrage: %+v", v)
	}
	if NotrufAnsichtBauen(ordner, jetzt.Add(notrufNochmal+time.Second)).Klein != nil {
		t.Fatal("Nachfrage läuft nicht ab")
	}
	if err := NotrufTun(ordner, "leise", srv.Client(), jetzt.Add(5*time.Second)); err != nil || letzter()["bestaetigt"] != true {
		t.Fatal(err, letzter())
	}
	if v := NotrufAnsichtBauen(ordner, jetzt.Add(5*time.Second)); v.Klein != nil {
		t.Fatal("Nachfrage bleibt stehen")
	}
	if _ = NotrufTun(ordner, "leise", srv.Client(), jetzt.Add(6*time.Second)); letzter()["bestaetigt"] != false {
		t.Fatal("bestätigt gilt nur einmal")
	}
	// Server lehnt ab oder ist weg: klare Sätze, beim leisen Ruf ohne Grund
	*antwort, *code = `{"error":"Der Notfallruf ist nicht eingeschaltet."}`, 409
	if err := NotrufTun(ordner, "laut", srv.Client(), time.Now()); err == nil || !strings.Contains(err.Error(), "ging nicht hinaus. Der Notfallruf ist nicht eingeschaltet. Bitte laut rufen, im Notfall 112") {
		t.Fatal(err)
	}
	if v := NotrufAnsichtBauen(ordner, time.Now()); strings.Join(notrufAktionen(v.Gross), " ") != "laut still" || !strings.Contains(notrufTexte(v.Gross), "im Notfall 112 wählen.") {
		t.Fatalf("misslungener Ruf nicht zu sehen: %+v", v)
	}
	if _ = NotrufTun(ordner, "still", nil, time.Now()); NotrufAnsichtBauen(ordner, time.Now()).Gross != nil {
		t.Fatal("„Schließen“ wirkt nicht")
	}
	client := srv.Client()
	srv.Close()
	if err := NotrufTun(ordner, "laut", client, time.Now()); err == nil || !strings.Contains(err.Error(), "Der Server antwortet nicht.") {
		t.Fatal(err)
	}
	if err := NotrufTun(ordner, "leise", client, time.Now()); err == nil || err.Error() != "Der Ruf ging nicht hinaus. Bei Gefahr 110 wählen." {
		t.Fatal(err)
	}
	if NotrufTun(ordner, "loeschen:"+nfA, client, time.Now()) == nil {
		t.Fatal("unbekannter Auftrag")
	}
}

func jsonZahl(n int64) string { b, _ := json.Marshal(n); return string(b) }

// Weg der Skripte: Ansicht, Klick mit Fehlertext, „gezeigt“ und die Tondateien.
func TestNotrufBefehl(t *testing.T) {
	ordner, srv, gesehen, antwort, code := notrufUmgebung(t)
	var aus bytes.Buffer
	if notrufBefehl(nil, ordner, srv.Client(), &aus) != 0 || !strings.Contains(aus.String(), `"An":false`) {
		t.Fatal(aus.String())
	}
	*antwort, *code = `{"error":"Nein."}`, 409
	aus.Reset()
	if notrufBefehl([]string{"tun", "komme:" + nfA}, ordner, srv.Client(), &aus) != 0 || !strings.Contains(aus.String(), `"Text":"Nein."`) {
		t.Fatal(aus.String())
	}
	*code = 200
	if notrufBefehl([]string{"gezeigt", "1", nfA, nfB}, ordner, srv.Client(), &aus) != 0 {
		t.Fatal("gezeigt")
	}
	if l := (*gesehen)[len(*gesehen)-1]; l["aktion"] != "gezeigt" || l["gesperrt"] != true || len(l["ids"].([]any)) != 2 {
		t.Fatalf("%v", l)
	}
	aus.Reset()
	var pfade map[string]string
	if notrufBefehl([]string{"klang"}, ordner, nil, &aus) != 0 || json.Unmarshal(aus.Bytes(), &pfade) != nil {
		t.Fatal(aus.String())
	}
	if data, err := os.ReadFile(pfade["lang"]); err != nil || len(data) != 44+2*22050 || string(data[:4]) != "RIFF" || binary.LittleEndian.Uint32(data[4:]) != uint32(len(data)-8) || string(data[36:40]) != "data" {
		t.Fatal(err, len(data))
	}
	if notrufBefehl([]string{"unsinn"}, ordner, nil, &aus) == 0 || notrufBefehl([]string{"gezeigt", "0"}, ordner, nil, &aus) == 0 {
		t.Fatal("unbekannter Aufruf")
	}
}

// Die Uhr des PCs wird gestellt: Der laufende Notfall bleibt stehen und endet mit seiner Zeit; eine überholte Antwort gilt nicht mehr.
func TestNotrufUhrUndReihenfolge(t *testing.T) {
	a := &Agent{Ordner: t.TempDir()}
	t.Setenv("XDG_CACHE_HOME", t.TempDir())
	t.Setenv("HOME", t.TempDir())
	t.Setenv("LocalAppData", t.TempDir())
	ruf := func(seit int) *Notruf {
		return &Notruf{An: true, Rufe: []NotrufRuf{{ID: nfA, Art: "laut", Raum: "Labor", Seit: seit, Rest: 900 - seit}}}
	}
	jetzt := time.Now().Round(0)
	a.notrufSetzen(ruf(1), jetzt)
	vor := jetzt.Add(time.Hour)
	a.notrufSetzen(ruf(3), vor)
	if n := notrufLage(a.Ordner, notrufEigen{}, vor); n == nil || len(n.Rufe) != 1 || n.Rufe[0].Seit != 3 {
		t.Fatalf("Uhr vorgestellt: Notfall verschwunden: %+v", n)
	}
	a.notrufSetzen(&Notruf{An: true}, vor.Add(4*time.Second))
	a.notrufSetzen(ruf(5), vor.Add(2*time.Second))
	if n := notrufLage(a.Ordner, notrufEigen{}, vor); len(n.Rufe) != 0 {
		t.Fatal("eine überholte Antwort holt den beendeten Notfall zurück")
	}
	// Antwort auf einen Klick aus der „Zukunft“ (Uhr danach zurückgestellt) verdeckt den Stand des Dienstes nicht
	a.notrufSetzen(ruf(7), vor.Add(6*time.Second))
	e := notrufEigen{notrufDatei: notrufDatei{Zeit: vor.Add(2 * time.Hour).UnixMilli(), Notruf: &Notruf{An: true}}}
	if n := notrufLage(a.Ordner, e, vor.Add(7*time.Second)); len(n.Rufe) != 1 {
		t.Fatal("alter Merkzettel verdeckt den Notfall")
	}
}

// Raum geändert (Still zurückgesetzt): Auch wer schon „Ich komme“ gedrückt hat, bekommt das große Fenster mit Ton wieder.
func TestNotrufNeuerRaumFuerKommende(t *testing.T) {
	v := notrufZeichnen(&Notruf{An: true, Rufe: []NotrufRuf{{ID: nfA, Art: "laut", Raum: "Flur", Rest: 800, Ich: true}}}, notrufEigen{}, time.Now())
	if !v.Ton || v.Gross == nil || !strings.Contains(notrufTexte(v.Gross), "Flur") {
		t.Fatalf("%+v", v)
	}
}

// Der Dienst ist beschäftigt oder wartet nach einem Ausfall: Die Wache holt den Notfall trotzdem, aber nur mit eingerichtetem Notfallruf und nur dann.
func TestNotrufWache(t *testing.T) {
	ordner, srv, gesehen, antwort, _ := notrufUmgebung(t)
	*antwort = `{"notruf":{"an":true,"raum":"Labor","rufe":[{"id":"` + nfA + `","art":"laut","raum":"Empfang","seit":1,"rest":899,"kommt":[]}]}}`
	lauf := func(a *Agent, dauer time.Duration) int {
		vorher, stop, ende := len(*gesehen), make(chan struct{}), make(chan struct{})
		go func() { a.notrufWache(stop); close(ende) }()
		time.Sleep(dauer)
		close(stop)
		<-ende
		return len(*gesehen) - vorher
	}
	a := &Agent{Ordner: ordner, notrufClient: srv.Client(), notrufTest: 10 * time.Millisecond}
	if n := lauf(a, 60*time.Millisecond); n != 0 {
		t.Fatalf("ohne eingerichteten Notfallruf fragt sie %d-mal", n)
	}
	a.notrufSetzen(&Notruf{An: true, Raum: "Labor"}, time.Now())
	a.notrufHaupt = time.Now()
	if n := lauf(a, 60*time.Millisecond); n != 0 {
		t.Fatalf("der Dienst fragt selbst, die Wache trotzdem %d-mal", n)
	}
	a.notrufHaupt = time.Now().Add(-time.Second)
	if n := lauf(a, 300*time.Millisecond); n == 0 || (*gesehen)[len(*gesehen)-1]["aktion"] != "lage" || (*gesehen)[len(*gesehen)-1]["pfad"] != "/starter-notruf" {
		t.Fatalf("beschäftigter Dienst: %d Abfragen", n)
	}
	if !NotrufAnsichtBauen(ordner, time.Now()).Ton {
		t.Fatal("Notfall kam nicht an")
	}
}

// Nach einem Ausfall wartet der Dienst immer länger bis zur nächsten Abfrage; die Wache läuft mit ihm.
func TestNotrufWacheImDienst(t *testing.T) {
	ordner, srv, _, antwort, _ := notrufUmgebung(t)
	*antwort = `{"notruf":{"an":true,"raum":"Labor","rufe":[{"id":"` + nfA + `","art":"laut","raum":"Empfang","seit":1,"rest":899,"kommt":[]}]}}`
	kaputt := httptest.NewTLSServer(http.NotFoundHandler())
	defer kaputt.Close()
	a := &Agent{Ordner: ordner, Client: kaputt.Client(), Plattform: &testPlattform{ordner: t.TempDir()}, cfg: &Config{ServerAdresse: kaputt.URL}, ac: AgentConfig{Token: "x"}, notrufClient: srv.Client(), notrufTest: 10 * time.Millisecond}
	a.notrufSetzen(&Notruf{An: true}, time.Now())
	stop, ende := make(chan struct{}), make(chan error)
	go func() { ende <- a.Dienst(stop) }()
	for i := 0; i < 100 && !NotrufAnsichtBauen(ordner, time.Now()).Ton; i++ {
		time.Sleep(20 * time.Millisecond)
	}
	close(stop)
	<-ende
	if !NotrufAnsichtBauen(ordner, time.Now()).Ton {
		t.Fatal("Notfall kam während der Wartezeit des Dienstes nicht an")
	}
}
