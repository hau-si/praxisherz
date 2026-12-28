//go:build linux

package main

// Neue Fassung auf dem T2med-Server: nur nach der Zustimmung eines Administrators hier, einmal, für eine Prüfsumme, höchstens eine Stunde.

import (
	"crypto/sha256"
	"encoding/hex"
	"encoding/json"
	"errors"
	"net/http"
	"net/http/httptest"
	"net/url"
	"os"
	"path/filepath"
	"strings"
	"testing"
	"time"
)

// altesSchema: das Schema einer Fassung, die den Teil „dmp“ noch nicht kennt
func altesSchema(t *testing.T, roh []byte) []byte {
	t.Helper()
	var s any
	if err := json.Unmarshal(roh, &s); err != nil {
		t.Fatal(err)
	}
	weg := 0
	var gehen func(any)
	gehen = func(x any) {
		if m, ok := x.(map[string]any); ok {
			if _, da := m["dmp"]; da {
				delete(m, "dmp")
				weg++
			}
			for _, y := range m {
				gehen(y)
			}
		}
	}
	gehen(s)
	if weg == 0 {
		t.Fatal("dmp fehlt im Schema")
	}
	b, _ := json.Marshal(s)
	return b
}

// testBesitzer: lässt den Testordner unter /tmp zu; als root eine fremde Kennung, denn 0 hieße „strenge Regeln wie im Betrieb“
func testBesitzer() uint32 {
	if os.Geteuid() == 0 {
		return 1
	}
	return uint32(os.Geteuid())
}

func pruefVon(b []byte) string { s := sha256.Sum256(b); return hex.EncodeToString(s[:]) }

// agentNeuFeld: Dienst mit eingespielter Zuordnung und einem Praxisserver, der soll anbietet
type agentNeuFeld struct {
	a         *Agent
	dir       string
	programm  []byte // liefert der Server aus
	soll      map[string]any
	zuordn    any
	angaben   any // Feld „datensicherung“
	geladen   int
	fragen    []map[string]any
	paket     []byte
	srv       *httptest.Server
	beimHolen func() // während das Programm geladen wird
}

func neuesAgentNeuFeld(t *testing.T) *agentNeuFeld {
	t.Helper()
	f := &agentNeuFeld{dir: t.TempDir(), programm: []byte("neues Programm")}
	f.srv = httptest.NewTLSServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		switch r.URL.Path {
		case "/agent/abholen":
			var ein map[string]any
			_ = json.NewDecoder(r.Body).Decode(&ein)
			f.fragen = append(f.fragen, ein)
			b, _ := json.Marshal(f.soll)
			aus := map[string]any{"stand": pruefVon(b), "zuordnung": f.zuordn, "datensicherung": f.angaben}
			if ein["stand"] != aus["stand"] {
				aus["soll"] = f.soll
			}
			_ = json.NewEncoder(w).Encode(aus)
		case "/agent/programm/" + assetName:
			f.geladen++
			if f.beimHolen != nil {
				f.beimHolen()
			}
			_, _ = w.Write(f.programm)
		case "/agent/zuordnung":
			_, _ = w.Write(f.paket)
		default:
			w.WriteHeader(404)
		}
	}))
	t.Cleanup(f.srv.Close)
	u, _ := url.Parse(f.srv.URL)
	alterPort, alterBesitzer := AgentPort, sBesitzer
	AgentPort, sBesitzer = u.Port(), testBesitzer()
	t.Cleanup(func() { AgentPort, sBesitzer = alterPort, alterBesitzer })
	demo, _ := os.ReadFile("testdaten/zuordnung-demo.json")
	_ = os.WriteFile(filepath.Join(f.dir, sDateiZuordnung), demo, 0o600)
	_ = os.WriteFile(filepath.Join(f.dir, "praxisherz-starter"), []byte("altes Programm"), 0o755)
	f.anbieten("99.0.0", pruefVon(f.programm))
	f.neuStart()
	return f
}

func (f *agentNeuFeld) neuStart() {
	f.a = &Agent{Ordner: f.dir, Programm: filepath.Join(f.dir, "praxisherz-starter"), Plattform: &testPlattform{ordner: f.dir}, cfg: &Config{ServerAdresse: "https://127.0.0.1"}, mtls: f.srv.Client()}
	f.a.ac.Token, f.a.ac.Gebunden = "geheim", true
}

func (f *agentNeuFeld) anbieten(v, pruef string) {
	f.soll = map[string]any{"programme": map[string]string{assetName: pruef}, "agent_version": v}
}

func (f *agentNeuFeld) schritt(t *testing.T) error {
	t.Helper()
	err := f.a.Schritt()
	if err != nil && !errors.Is(err, errNeustart) {
		t.Fatal(err)
	}
	f.a.statusSchreiben(nil)
	return err
}

func (f *agentNeuFeld) befehl(ein string) (string, int) {
	var aus strings.Builder
	ende := agentBefehl(f.dir, strings.NewReader(ein), &aus)
	return aus.String(), ende
}

func (f *agentNeuFeld) zustimmung() string { return filepath.Join(f.dir, sDateiAgent) }
func (f *agentNeuFeld) laeuft() string {
	b, _ := os.ReadFile(filepath.Join(f.dir, "praxisherz-starter"))
	return string(b)
}
func (f *agentNeuFeld) log() string {
	b, _ := os.ReadFile(filepath.Join(f.dir, "starter.log"))
	return string(b)
}

func TestVersionNeuer(t *testing.T) {
	for _, z := range []struct {
		a, b string
		neu  bool
	}{{"2.35.0", "2.34.0", true}, {"2.10.0", "2.9.9", true}, {"3.0.0", "2.99.9", true}, {"2.35.0", "2.35.0", false}, {"2.34.9", "2.35.0", false}, {"", "2.35.0", false}, {"2.36", "2.35.0", false}, {"2.36.0-beta", "2.35.0", false}} {
		if versionNeuer(z.a, z.b) != z.neu {
			t.Error(z)
		}
	}
}

// Ohne Zustimmung nur anzeigen; mit „ja“ einspielen und neu starten. Die Zustimmung ist danach weg.
func TestAgentNeuBestaetigen(t *testing.T) {
	f := neuesAgentNeuFeld(t)
	if f.schritt(t) != nil || f.schritt(t) != nil || f.geladen != 0 || f.laeuft() != "altes Programm" {
		t.Fatal("ohne Zustimmung aktualisiert")
	}
	s, _ := StatusLesen(f.dir)
	if !s.AgentNeu.ok() || s.AgentNeu.Version != "99.0.0" || s.AgentNeu.Pruef != pruefVon(f.programm) || strings.Count(f.log(), "Neue Agent-Version 99.0.0 bereit") != 1 {
		t.Fatal(s.AgentNeu, f.log())
	}
	for _, nein := range []string{"\n", "nein\n", "j\n", ""} {
		if aus, ende := f.befehl(nein); ende != 1 || !strings.Contains(aus, "Nichts geändert") {
			t.Error(ende, aus)
		}
	}
	if _, err := os.Stat(f.zustimmung()); err == nil {
		t.Fatal("Zustimmung ohne „ja“")
	}
	aus, ende := f.befehl("ja\n")
	if ende != 0 || !strings.Contains(aus, "Hier läuft: "+version) || !strings.Contains(aus, "Neu: 99.0.0") || strings.Contains(aus, "Die Zuordnung, die") {
		t.Fatal(ende, aus)
	}
	if st, err := os.Stat(f.zustimmung()); err != nil || st.Mode().Perm() != 0o600 {
		t.Fatal("Zustimmung nicht geschützt", err)
	}
	if err := f.schritt(t); !errors.Is(err, errNeustart) || f.laeuft() != "neues Programm" || f.geladen != 1 {
		t.Fatal(err, f.laeuft(), f.geladen)
	}
	if _, err := os.Stat(f.zustimmung()); err == nil {
		t.Error("Zustimmung nicht verbraucht")
	}
	if !strings.Contains(f.log(), "von einem Administrator an diesem Rechner bestätigt") {
		t.Error(f.log())
	}
	f.neuStart()
	if f.schritt(t) != nil || f.a.status.AgentNeu != nil {
		t.Error("nach dem Neustart noch angeboten")
	}
	if aus, ende := f.befehl("ja\n"); ende != 1 || !strings.Contains(aus, "Es wartet keine neue Agent-Version") {
		t.Error(aus)
	}
}

// Dieselbe, eine ältere oder eine Fassung ohne Angabe der Version: nichts anbieten, nichts einspielen
func TestAgentNeuNurNeuere(t *testing.T) {
	f := neuesAgentNeuFeld(t)
	for _, v := range []string{version, "1.0.0", "", "neu"} {
		f.anbieten(v, pruefVon(f.programm))
		if f.schritt(t) != nil || f.a.status.AgentNeu != nil || f.geladen != 0 {
			t.Error(v, f.a.status.AgentNeu)
		}
	}
}

// Rechner ohne Zuordnung aktualisieren sich weiter selbst; nach dem Entfernen der Zuordnung ebenso
func TestAgentNeuOhneZuordnungVonSelbst(t *testing.T) {
	f := neuesAgentNeuFeld(t)
	if f.schritt(t) != nil || f.a.status.AgentNeu == nil {
		t.Fatal("nicht angeboten")
	}
	if err := sicherungAus(f.dir); err != nil {
		t.Fatal(err)
	}
	_ = f.a.Schritt()
	if err := f.a.Schritt(); !errors.Is(err, errNeustart) && f.laeuft() != "neues Programm" {
		t.Fatal(err)
	}
}

func TestAgentNeuFalschePruefsumme(t *testing.T) {
	f := neuesAgentNeuFeld(t)
	f.schritt(t)
	if _, ende := f.befehl("ja\n"); ende != 0 {
		t.Fatal(ende)
	}
	f.programm = []byte("untergeschoben")
	for i := 0; i < 4; i++ {
		f.schritt(t)
	}
	s, _ := StatusLesen(f.dir)
	if f.geladen != 1 || f.laeuft() != "altes Programm" || !strings.Contains(s.AktualisierungFehler, "Prüfsumme") || s.WirdAktualisiert || !s.AgentNeu.ok() {
		t.Fatalf("%d %s %+v", f.geladen, f.laeuft(), s)
	}
	v := AnsichtBauen(s, true, time.Now())
	for _, z := range v.Zeilen {
		if z.Titel == "Aktualisierung" && (strings.Contains(z.Wert, "10 Minuten") || !strings.Contains(z.Wert, "noch einmal")) {
			t.Error(z.Wert)
		}
	}
	// Eine neue Zustimmung wirkt sofort, ohne die Pause abzuwarten
	f.programm = []byte("neues Programm")
	f.befehl("ja\n")
	if err := f.schritt(t); !errors.Is(err, errNeustart) || f.laeuft() != "neues Programm" {
		t.Fatal(err, f.laeuft())
	}
}

// Zwischen Anzeige und „ja“ bzw. zwischen „ja“ und Laden kommt eine noch neuere Fassung: nie die nicht bestätigte einspielen
func TestAgentNeuZweiteFassung(t *testing.T) {
	f := neuesAgentNeuFeld(t)
	f.schritt(t)
	gezeigt, err := agentWartet(f.dir, time.Now())
	if err != nil {
		t.Fatal(err)
	}
	f.programm = []byte("noch neueres Programm")
	f.anbieten("99.1.0", pruefVon(f.programm))
	f.schritt(t)
	if err := agentZustimmen(f.dir, gezeigt, time.Now()); err == nil || !strings.Contains(err.Error(), "99.1.0") {
		t.Fatal(err)
	}
	f.befehl("ja\n") // gilt 99.1.0
	f.programm = []byte("drittes Programm")
	f.anbieten("99.2.0", pruefVon(f.programm))
	if f.schritt(t) != nil || f.geladen != 0 || f.laeuft() != "altes Programm" || f.a.status.AgentNeu.Version != "99.2.0" {
		t.Fatal(f.geladen, f.laeuft())
	}
	if _, err := os.Stat(f.zustimmung()); err == nil || !strings.Contains(f.log(), "andere Fassung") {
		t.Error("Zustimmung bleibt liegen", f.log())
	}
}

func TestAgentNeuZustimmungVerfaelltUndSchutz(t *testing.T) {
	f := neuesAgentNeuFeld(t)
	f.schritt(t)
	jetzt := time.Now()
	legen := func(zeit time.Time, pruef string, rechte os.FileMode) {
		b, _ := json.Marshal(agentZustimmung{Pruef: pruef, Version: "99.0.0", Zeit: zeit.Unix()})
		_ = os.Remove(f.zustimmung())
		_ = os.WriteFile(f.zustimmung(), b, 0o600)
		_ = os.Chmod(f.zustimmung(), rechte)
	}
	gut := pruefVon(f.programm)
	faelle := map[string]func(){
		"abgelaufen":          func() { legen(jetzt.Add(-time.Hour), gut, 0o600) },
		"aus der Zukunft":     func() { legen(jetzt.Add(time.Hour), gut, 0o600) },
		"andere Prüfsumme":    func() { legen(jetzt, strings.Repeat("a", 64), 0o600) },
		"für alle schreibbar": func() { legen(jetzt, gut, 0o666) },
		"unlesbar":            func() { _ = os.Remove(f.zustimmung()); _ = os.WriteFile(f.zustimmung(), []byte("ja"), 0o600) },
		"Verknüpfung": func() {
			legen(jetzt, gut, 0o600)
			_ = os.Rename(f.zustimmung(), f.zustimmung()+".x")
			_ = os.Symlink(f.zustimmung()+".x", f.zustimmung())
		},
		"nach dem Lesen zu alt": func() { legen(jetzt.Add(-61*time.Minute), gut, 0o600) },
	}
	if os.Geteuid() == 0 {
		faelle["von jemand anderem"] = func() { legen(jetzt, gut, 0o600); _ = os.Chown(f.zustimmung(), 12345, 12345) }
	}
	for was, tun := range faelle {
		tun()
		if f.schritt(t) != nil || f.geladen != 0 || f.laeuft() != "altes Programm" {
			t.Fatal(was, "eingespielt")
		}
		if _, err := os.Lstat(f.zustimmung()); err == nil {
			t.Error(was, "bleibt liegen")
		}
	}
	legen(jetzt.Add(-59*time.Minute), gut, 0o600)
	if err := f.schritt(t); !errors.Is(err, errNeustart) {
		t.Error("innerhalb der Stunde muss sie gelten", err)
	}
}

// Praxisherz kann nicht zustimmen: Was der Server auch mitschickt, ohne die Datei hier passiert nichts
func TestAgentNeuNieAusDerFerne(t *testing.T) {
	f := neuesAgentNeuFeld(t)
	f.soll["agent_aktualisieren"], f.soll["zugestimmt"], f.soll["pruef"] = true, true, pruefVon(f.programm)
	f.schritt(t)
	if ok, _ := f.a.ausfuehren(Auftrag{ID: "1", Typ: "agent-aktualisieren"}); ok {
		t.Error("Auftrag angenommen")
	}
	f.schritt(t)
	if f.geladen != 0 || f.laeuft() != "altes Programm" {
		t.Error("aus der Ferne aktualisiert")
	}
}

func TestAgentNeuNichtAdmin(t *testing.T) {
	f := neuesAgentNeuFeld(t)
	f.schritt(t)
	if os.Geteuid() == 0 {
		t.Skip("braucht einen gewöhnlichen Benutzer")
	}
	sBesitzer = 0
	if aus, ende := f.befehl("ja\n"); ende != 1 || !strings.Contains(aus, "sudo") {
		t.Error(ende, aus)
	}
	if _, err := os.Lstat(f.zustimmung()); err == nil {
		t.Error("Zustimmung ohne Administratorrechte")
	}
}

func TestAgentWartetText(t *testing.T) {
	f := neuesAgentNeuFeld(t)
	if _, err := agentWartet(f.dir, time.Now()); err == nil || !strings.Contains(err.Error(), "läuft gerade nicht") {
		t.Error(err)
	}
	f.schritt(t)
	if _, err := agentWartet(f.dir, time.Now().Add(10*time.Minute)); err == nil {
		t.Error("alter Stand")
	}
	_ = os.Remove(filepath.Join(f.dir, sDateiZuordnung))
	f.a.status.AgentNeu = nil
	f.a.statusSchreiben(nil)
	if _, err := agentWartet(f.dir, time.Now()); err == nil || !strings.Contains(err.Error(), "von selbst") {
		t.Error(err)
	}
}

// Zuordnung mit einem Teil, den diese Fassung nicht kennt: Das Protokoll nennt einmal den Weg, die Zeile „Neue Agent-Version“ geht vor,
// und nach dem Neustart holt die neue Fassung die Zuordnung sofort von selbst.
func TestAgentNeuDannZuordnung(t *testing.T) {
	k := testHersteller(t)
	f := neuesAgentNeuFeld(t)
	demo, _ := os.ReadFile("testdaten/zuordnung-demo.json")
	neu := []byte(strings.Replace(string(demo), "2026-12-26", "2027-01-15", 1))
	f.paket = hPaketBauen(k, neu, 4, "2027-01-15", nil)
	f.zuordn = map[string]any{"pfad": "/agent/zuordnung", "nummer": 4, "pruef": pruefVoll(neu)}
	schema := zuordnungSchema
	zuordnungSchema = altesSchema(t, schema)
	t.Cleanup(func() { zuordnungSchema = schema })
	f.schritt(t)
	f.a.geladen.versuch = time.Time{} // Pause vorbei
	f.schritt(t)
	s, _ := StatusLesen(f.dir)
	if !s.AgentNeu.ok() || !s.AgentNeu.Noetig || s.Zuordnung != "" || f.a.geladen.fehler != "aufbau" {
		t.Fatalf("%+v %q %q", s.AgentNeu, s.Zuordnung, f.a.geladen.fehler)
	}
	if strings.Count(f.log(), "Zuordnung abgelehnt: ") != 1 || !strings.Contains(f.log(), "Meist ist er zu alt. "+agentWeg()) {
		t.Error(f.log())
	}
	if aus, ende := f.befehl("ja\n"); ende != 0 || !strings.Contains(aus, "Die Zuordnung, die in Praxisherz bereitliegt") {
		t.Error(aus)
	}
	if err := f.schritt(t); !errors.Is(err, errNeustart) {
		t.Fatal(err)
	}
	zuordnungSchema = schema // die neue Fassung kann sie lesen
	f.neuStart()
	f.schritt(t)
	if f.a.status.Zuordnung != "2027-01-15" || f.a.geladen.fehler != "" {
		t.Fatalf("nicht von selbst geholt: %q %q", f.a.status.Zuordnung, f.a.geladen.fehler)
	}
}

// Dasselbe mit einer von Hand hochgeladenen Datei: „zu alt“ bleibt auch in der Pause stehen und geht weiter an Praxisherz. Für eine andere Datei gilt es nicht mehr.
func TestAgentNeuZuordnungVonHand(t *testing.T) {
	f := neuesAgentNeuFeld(t)
	neu := handDatei(t, "2027-01-15")
	f.paket = handPaket(neu, nil)
	f.zuordn = map[string]any{"pfad": "/agent/zuordnung", "nummer": 0, "pruef": pruefVoll(neu), "hand": true}
	schema := zuordnungSchema
	zuordnungSchema = altesSchema(t, schema)
	t.Cleanup(func() { zuordnungSchema = schema })
	for i := 0; i < 4; i++ {
		f.schritt(t)
		if s, _ := StatusLesen(f.dir); !s.AgentNeu.ok() || !s.AgentNeu.Noetig || s.Zuordnung != "" || f.a.geladen.fehler != "aufbau" {
			t.Fatalf("Schritt %d: %+v %q %q", i, s.AgentNeu, s.Zuordnung, f.a.geladen.fehler)
		}
		if m, _ := f.fragen[len(f.fragen)-1]["zuordnung"].(map[string]any); i > 0 && m["fehler"] != "aufbau" {
			t.Fatal("nicht gemeldet", i, m)
		}
	}
	if aus, _ := f.befehl("nein\n"); !strings.Contains(aus, "Die Zuordnung, die in Praxisherz bereitliegt") {
		t.Error(aus)
	}
	f.paket = nil // Praxisherz liefert beim nächsten Versuch nichts Brauchbares: Der Grund gilt weiter
	f.zuordn = map[string]any{"pfad": "/agent/fehlt", "nummer": 0, "pruef": pruefVoll(neu), "hand": true}
	f.a.geladen.versuch = time.Time{}
	if f.schritt(t); f.a.geladen.fehler != "aufbau" {
		t.Error("nach misslungenem Holen vergessen")
	}
	f.zuordn = map[string]any{"pfad": "/agent/zuordnung", "nummer": 0, "pruef": strings.Repeat("b", 64), "hand": true}
	if f.schritt(t); f.a.geladen.fehler != "" || f.a.status.AgentNeu.Noetig {
		t.Error("Grund der alten Datei gilt für eine andere", f.a.geladen.fehler)
	}
	f.zuordn = map[string]any{"pfad": "/agent/zuordnung", "nummer": 0, "pruef": pruefVoll(neu), "hand": true}
	f.paket, zuordnungSchema = handPaket(neu, nil), schema
	f.neuStart()
	if f.schritt(t); f.a.status.Zuordnung != "2027-01-15" || f.a.geladen.fehler != "" {
		t.Fatalf("nicht von selbst geholt: %q %q", f.a.status.Zuordnung, f.a.geladen.fehler)
	}
}

// Ohne Verbindung nichts bestätigen lassen: Geladen würde nichts
func TestAgentNeuOhneVerbindung(t *testing.T) {
	f := neuesAgentNeuFeld(t)
	f.schritt(t)
	f.a.statusSchreiben(errors.New("weg"))
	if s, _ := StatusLesen(f.dir); !s.AgentNeu.ok() || s.Verbunden {
		t.Fatalf("%+v", s)
	}
	if aus, ende := f.befehl("ja\n"); ende != 1 || !strings.Contains(aus, "erreicht Praxisherz gerade nicht") {
		t.Error(ende, aus)
	}
	if _, err := os.Lstat(f.zustimmung()); err == nil {
		t.Error("Zustimmung gespeichert")
	}
}

// Praxisherz nennt nach dem „ja“ kein Programm mehr: Zustimmung verbraucht, nicht bei jeder Abfrage den ganzen Sollzustand holen
func TestAgentNeuProgrammWeg(t *testing.T) {
	f := neuesAgentNeuFeld(t)
	f.schritt(t)
	f.befehl("ja\n")
	f.soll = map[string]any{"programme": map[string]string{}, "agent_version": ""}
	f.schritt(t)
	if _, err := os.Lstat(f.zustimmung()); err == nil || f.laeuft() != "altes Programm" || !strings.Contains(f.log(), "kein Programm für diesen Rechner") {
		t.Fatal(f.log())
	}
	if f.schritt(t); f.fragen[len(f.fragen)-1]["stand"] == "" {
		t.Error("holt weiter den ganzen Sollzustand")
	}
}

// Kein neuerer Agent in Praxisherz: nicht auf einen Klick verweisen, den es nicht gibt
func TestAufbauOhneNeuere(t *testing.T) {
	f := neuesAgentNeuFeld(t)
	if x := f.a.aufbauText(); strings.Contains(x, "anklicken") || strings.Contains(x, agentBefehlName) || !strings.Contains(x, "Praxisherz aktualisieren") {
		t.Error(x)
	}
	if !strings.Contains(agentWegText("windows"), "am Symbol neben der Uhr „Neue Agent-Version bereit“ anklicken") || !strings.Contains(agentWegText("linux"), "sudo ") {
		t.Error("Weg")
	}
}

func TestAgentNeuAmSymbol(t *testing.T) {
	n := &AgentNeu{Version: "2.36.0", Pruef: strings.Repeat("a", 64)}
	if z := agentZeile(n, "windows"); len(z) != 1 || z[0].Titel+" "+z[0].Wert != "Neue Agent-Version 2.36.0 bereit – hier klicken" || z[0].Farbe != Gelb {
		t.Error(z)
	}
	if z := agentZeile(n, "linux"); !strings.Contains(z[0].Wert, "sudo /opt/praxisherz-agent/praxisherz-starter --agent-aktualisieren") {
		t.Error(z)
	}
	if len(agentZeile(nil, "windows")) != 0 || len(agentZeile(&AgentNeu{Version: "<b>", Pruef: n.Pruef}, "windows")) != 0 {
		t.Error("Unlesbares gezeigt")
	}
	s := Status{Zeit: time.Now().Unix(), Verbunden: true, DruckerOk: true, Drucker: []string{"x"}, Aufrufe: 1, Zertifikat: true, AgentNeu: n, Zuordnung: "2026-12-26"}
	v := AnsichtBauen(s, true, time.Now())
	agent, zuordnung := -1, -1
	for i, z := range v.Zeilen {
		switch z.Titel {
		case agentZeileTitel:
			agent = i
		case sZeileTitel:
			zuordnung = i
		}
	}
	if v.Farbe != Gelb || agent < 0 || agent > zuordnung {
		t.Error("Reihenfolge", v.Farbe, agent, zuordnung)
	}
	klick := ""
	teile, _ := (&Fenster{Ansicht: v}).Teile()
	for _, k := range teile {
		if k.Aktion == "agent" {
			klick = k.Text
		}
	}
	if !strings.HasPrefix(klick, "Neue Agent-Version 2.36.0 bereit – ") {
		t.Errorf("Zeile nicht anklickbar: %q", klick)
	}
	s.WirdAktualisiert, s.AktualisierungSeit = true, time.Now().Unix()
	for _, z := range AnsichtBauen(s, true, time.Now()).Zeilen {
		if z.Titel == agentZeileTitel {
			t.Error("während der Aktualisierung noch anklickbar")
		}
	}
}

// Auf einem Windows Server steht „auf einem Server normal“ je Start höchstens einmal im Protokoll
func TestServerZeilenEinmal(t *testing.T) {
	if !strings.Contains(druckerSkriptText(), druckerServerText+". Das ist auf einem Server normal.") {
		t.Error("Text im Druckerskript")
	}
	alt := aufServer
	aufServer = func() bool { return true }
	defer func() { aufServer = alt }()
	if w := tonAntwortWarum(403); w != tonServerText || !strings.Contains(w, "auf einem Server normal") {
		t.Error(w)
	}
	var zeilen []string
	ton := neuesTon(t.TempDir(), t.TempDir())
	ton.melden = func(s string) { zeilen = append(zeilen, s) }
	for _, warum := range []string{tonServerText, tonServerText, "", tonServerText, "", tonServerText} {
		ton.warumMelden(warum, false)
	}
	if len(zeilen) != 1 || zeilen[0] != tonServerText {
		t.Error(zeilen)
	}
}
