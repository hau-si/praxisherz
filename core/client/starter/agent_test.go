package main

import (
	"bytes"
	"crypto/ecdsa"
	"crypto/elliptic"
	"crypto/rand"
	"crypto/sha256"
	"crypto/tls"
	"crypto/x509"
	"crypto/x509/pkix"
	"encoding/hex"
	"encoding/json"
	"encoding/pem"
	"errors"
	"fmt"
	"io"
	"math/big"
	"net"
	"net/http"
	"net/http/httptest"
	"net/url"
	"os"
	"path/filepath"
	"regexp"
	"strings"
	"sync"
	"sync/atomic"
	"testing"
	"time"
)

// Ersatzplattform: merkt sich die Aufrufe.
type testPlattform struct {
	symbol      int
	alt         []string
	altAbfragen int
	entfernt    []string
	mu          sync.Mutex
	ordner      string
	schemata    int
	drucker     [][]Drucker
	ca          int
	fehler      error
}

func (p *testPlattform) Schemata(string) error {
	p.mu.Lock()
	p.schemata++
	p.mu.Unlock()
	return nil
}
func (p *testPlattform) Drucker(l []Drucker) (string, error) {
	p.mu.Lock()
	p.drucker = append(p.drucker, l)
	p.mu.Unlock()
	if p.fehler != nil {
		return "", p.fehler
	}
	return "Drucker: eingerichtet", nil
}
func (p *testPlattform) AlteDrucker([]Drucker) ([]string, error) {
	p.mu.Lock()
	defer p.mu.Unlock()
	p.altAbfragen++
	return p.alt, nil
}
func (p *testPlattform) DruckerEntfernen(_ []Drucker, namen []string) (string, error) {
	p.mu.Lock()
	defer p.mu.Unlock()
	p.entfernt = append(p.entfernt, namen...)
	rest := []string{}
	for _, n := range p.alt {
		if !enthaelt(namen, n) {
			rest = append(rest, n)
		}
	}
	p.alt = rest
	return "Alte Drucker entfernt: " + strings.Join(namen, ", "), nil
}
func (p *testPlattform) Zertifizierungsstelle([]byte) error { p.ca++; return nil }
func (p *testPlattform) Symbol(string) error                { p.symbol++; return nil }
func (p *testPlattform) GDTOrdner() string                  { return filepath.Join(p.ordner, "gdt") }

// testCA erzeugt eine Zertifizierungsstelle und ein Serverzertifikat für 127.0.0.1.
func testCA(t *testing.T) (caPEM []byte, server tls.Certificate) {
	t.Helper()
	caKey, _ := ecdsa.GenerateKey(elliptic.P256(), rand.Reader)
	ca := &x509.Certificate{SerialNumber: big.NewInt(1), Subject: pkix.Name{CommonName: "Praxisherz Test-CA"}, NotBefore: time.Now().Add(-time.Hour), NotAfter: time.Now().Add(time.Hour),
		IsCA: true, BasicConstraintsValid: true, KeyUsage: x509.KeyUsageCertSign}
	caDER, _ := x509.CreateCertificate(rand.Reader, ca, ca, &caKey.PublicKey, caKey)
	caCert, _ := x509.ParseCertificate(caDER)
	key, _ := ecdsa.GenerateKey(elliptic.P256(), rand.Reader)
	leaf := &x509.Certificate{SerialNumber: big.NewInt(2), Subject: pkix.Name{CommonName: "127.0.0.1"}, NotBefore: time.Now().Add(-time.Hour), NotAfter: time.Now().Add(time.Hour),
		IPAddresses: []net.IP{net.ParseIP("127.0.0.1")}, ExtKeyUsage: []x509.ExtKeyUsage{x509.ExtKeyUsageServerAuth}, KeyUsage: x509.KeyUsageDigitalSignature}
	leafDER, _ := x509.CreateCertificate(rand.Reader, leaf, caCert, &key.PublicKey, caKey)
	return pem.EncodeToMemory(&pem.Block{Type: "CERTIFICATE", Bytes: caDER}), tls.Certificate{Certificate: [][]byte{leafDER}, PrivateKey: key}
}

func TestVerbindungUeberZertifizierungsstelle(t *testing.T) {
	caPEM, cert := testCA(t)
	srv := httptest.NewUnstartedServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		w.Write([]byte(`{"url":"https://` + r.Host + `/#launch=` + strings.Repeat("a", 64) + `"}`))
	}))
	srv.TLS = &tls.Config{Certificates: []tls.Certificate{cert}}
	srv.StartTLS()
	defer srv.Close()
	cfg := &Config{ServerAdresse: srv.URL, StarterSchluessel: "0123456789abcdef0123456789abcdef", CertSHA256: strings.Repeat("0", 64), Aktionen: map[string]string{"kasse": "/starter/kasse"}}
	if _, err := run(cfg, "praxisherz://?aktion=kasse&kontextId=a", nil); err == nil {
		t.Fatal("ohne passende CA darf keine Verbindung entstehen")
	}
	cfg.CA = parseCA(caPEM)
	if cfg.CA == nil {
		t.Fatal("CA nicht gelesen")
	}
	if _, err := run(cfg, "praxisherz://?aktion=kasse&kontextId=a", nil); err != nil {
		t.Fatalf("mit der CA Praxisherz muss die Verbindung gehen: %v", err)
	}
	fremd, _ := testCA(t)
	cfg.CA = parseCA(fremd)
	if _, err := run(cfg, "praxisherz://?aktion=kasse&kontextId=a", nil); err == nil {
		t.Fatal("fremde CA darf nicht reichen")
	}
}

// testServer bildet die Agent-Schnittstelle von Praxisherz nach.
type testServer struct {
	mu        sync.Mutex
	srv       *httptest.Server
	programm  []byte
	auftraege []map[string]any
	ergebnis  []map[string]any
	abfragen  int
	geladen   int
	senden    func(w http.ResponseWriter) // statt der ganzen Datei auf einmal (Test des Wächters beim Laden)
}

func neuerTestServer(t *testing.T, programm []byte) *testServer {
	ts := &testServer{programm: programm}
	ts.srv = httptest.NewTLSServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		ts.mu.Lock()
		defer ts.mu.Unlock()
		body, _ := io.ReadAll(r.Body)
		var in map[string]any
		_ = json.Unmarshal(body, &in)
		switch r.URL.Path {
		case "/agent/anmelden":
			if r.Header.Get("Authorization") != "Bearer 0123456789abcdef0123456789abcdef" {
				w.WriteHeader(401)
				w.Write([]byte(`{"error":"Starter-Schlüssel ungültig."}`))
				return
			}
			w.Write([]byte(`{"id":"0123456789abcdef","token":"` + strings.Repeat("ab", 32) + `","name":"Empfang"}`))
		case "/agent/abholen":
			if r.Header.Get("Authorization") != "Bearer "+strings.Repeat("ab", 32) {
				w.WriteHeader(401)
				return
			}
			ts.abfragen++
			sum := sha256.Sum256(ts.programm)
			soll := map[string]any{"server_url": ts.srv.URL, "launcher_key": "neuer-schluessel-0123456789abcdef", "programme": map[string]string{assetName: hex.EncodeToString(sum[:])},
				"aktionen": map[string]string{"kasse": "/starter/kasse", "telefon": "/starter/telefon"},
				"drucker":  []map[string]string{{"name": "vFax", "url": "http://praxisherz.example.org:631/printers/vFax"}, {"name": "bös artig", "url": "http://x:631/printers/x"}, {"name": "vKasse", "url": "file:///C:/x"}},
				"ca":       ""}
			out := map[string]any{"auftraege": ts.auftraege, "stand": "s1"}
			if in["stand"] != "s1" {
				out["soll"] = soll
			}
			ts.auftraege = nil
			json.NewEncoder(w).Encode(out)
		case "/agent/ergebnis":
			ts.ergebnis = append(ts.ergebnis, in)
			w.Write([]byte(`{"ok":true}`))
		case "/agent/programm/" + assetName:
			ts.geladen++
			if ts.senden != nil {
				ts.senden(w)
				return
			}
			w.Write(ts.programm)
		default:
			w.WriteHeader(404)
		}
	}))
	t.Cleanup(ts.srv.Close)
	return ts
}

func agentOrdner(t *testing.T, ts *testServer) string {
	t.Helper()
	dir := t.TempDir()
	sum := sha256.Sum256(ts.srv.Certificate().Raw)
	cfg := map[string]any{"server_url": ts.srv.URL, "launcher_key": "0123456789abcdef0123456789abcdef", "certificate_sha256": hex.EncodeToString(sum[:]), "aktionen": map[string]string{"kasse": "/starter/kasse"}}
	data, _ := json.Marshal(cfg)
	os.WriteFile(filepath.Join(dir, "client.json"), data, 0o600)
	return dir
}

func TestAnmeldenUndAngleichen(t *testing.T) {
	ts := neuerTestServer(t, []byte("neues Programm"))
	dir := agentOrdner(t, ts)
	ac, err := Anmelden(dir, nil)
	if err != nil || ac.Name != "Empfang" {
		t.Fatalf("Anmelden: %v %+v", err, ac)
	}
	if st, _ := os.Stat(filepath.Join(dir, "agent.json")); st == nil || st.Mode().Perm() != 0o600 {
		t.Fatal("agent.json fehlt oder ist für andere lesbar")
	}
	exe := filepath.Join(dir, "praxisherz-starter")
	os.WriteFile(exe, []byte("neues Programm"), 0o755) // gleiche Prüfsumme: keine Aktualisierung
	p := &testPlattform{ordner: dir}
	a := &Agent{Ordner: dir, Programm: exe, Plattform: p}
	if err := a.Laden(); err != nil {
		t.Fatal(err)
	}
	if err := a.Schritt(); err != nil {
		t.Fatalf("Schritt: %v", err)
	}
	if p.schemata != 1 || len(p.drucker) != 1 || len(p.drucker[0]) != 1 || p.drucker[0][0].Name != "vFax" {
		t.Fatalf("Aufrufe/Drucker nicht angeglichen (ungültige Drucker müssen fehlen): %+v", p)
	}
	neu, _ := loadConfig(filepath.Join(dir, "client.json"))
	if neu == nil || neu.StarterSchluessel != "neuer-schluessel-0123456789abcdef" || neu.Aktionen["telefon"] != "/starter/telefon" {
		t.Fatalf("client.json nicht nachgeführt: %+v", neu)
	}
	if err := a.Schritt(); err != nil || p.schemata != 1 || len(p.drucker) != 1 || ts.abfragen != 2 {
		t.Fatalf("zweite Abfrage ohne Sollzustand darf nichts neu einrichten: %v %+v", err, p)
	}
	if a.zustand != "Drucker: eingerichtet" {
		t.Fatalf("Zustand: %q", a.zustand)
	}
}

func TestGDTAuftrag(t *testing.T) {
	ts := neuerTestServer(t, []byte("x"))
	dir := agentOrdner(t, ts)
	if _, err := Anmelden(dir, nil); err != nil {
		t.Fatal(err)
	}
	exe := filepath.Join(dir, "praxisherz-starter")
	os.WriteFile(exe, []byte("x"), 0o755)
	p := &testPlattform{ordner: dir}
	a := &Agent{Ordner: dir, Programm: exe, Plattform: p}
	a.Laden()
	gdt := "01380006301\r\n014300012345\r\n"
	ts.auftraege = []map[string]any{
		{"id": "a1", "typ": "gdt", "daten": map[string]string{"datei": "AUFRUFi.gdt", "inhalt": gdt}},
		{"id": "a2", "typ": "gdt", "daten": map[string]string{"datei": `..\..\Windows\x.gdt`, "inhalt": gdt}},
		{"id": "a3", "typ": "befehl", "daten": map[string]string{"cmd": "calc"}},
		{"id": "a4", "typ": "gdt", "daten": map[string]string{"datei": "B.gdt", "inhalt": "ümlaut"}},
	}
	if err := a.Schritt(); err != nil {
		t.Fatal(err)
	}
	if b, _ := os.ReadFile(filepath.Join(dir, "gdt", "AUFRUFi.gdt")); string(b) != gdt {
		t.Fatalf("GDT-Datei: %q", b)
	}
	if len(ts.ergebnis) != 4 || ts.ergebnis[0]["ok"] != true || ts.ergebnis[1]["ok"] != false || ts.ergebnis[2]["ok"] != false || ts.ergebnis[3]["ok"] != false {
		t.Fatalf("Ergebnisse: %+v", ts.ergebnis)
	}
	if _, err := os.Stat(filepath.Join(dir, "gdt", "B.gdt")); err == nil {
		t.Fatal("Datei mit Nicht-ASCII-Inhalt darf nicht entstehen")
	}
}

// Liegt die vorige Aufrufdatei noch (T2med hat sie nicht übernommen), wird sie entfernt und neu angelegt statt überschrieben.
func TestGDTAufrufHaengt(t *testing.T) {
	AufrufPause = 0
	dir := t.TempDir()
	p := &testPlattform{ordner: dir}
	a := &Agent{Ordner: dir, Plattform: p}
	ordner := p.GDTOrdner()
	os.MkdirAll(ordner, 0o775)
	alt := filepath.Join(ordner, "AUFRUFi.gdt")
	os.WriteFile(alt, []byte("alt"), 0o664)
	if ok, text := a.gdtSchreiben("AUFRUFi.gdt", "neu"); !ok {
		t.Fatal(text)
	}
	if b, _ := os.ReadFile(alt); string(b) != "neu" {
		t.Fatalf("Inhalt %q", b)
	}
	// Aufräumen: nur Aufrufdateien, nur alte
	vor := time.Now().Add(-time.Minute)
	for _, n := range []string{"AUFRUFi.gdt", "AUFRUFi.gdt.tmp", "T2MDPHDK.gdt", "PHSOT2MD.gdt"} {
		os.WriteFile(filepath.Join(ordner, n), []byte("x"), 0o664)
		os.Chtimes(filepath.Join(ordner, n), vor, vor)
	}
	os.WriteFile(filepath.Join(ordner, "AUFRUFj.gdt"), []byte("x"), 0o664) // frisch
	weg := aufrufeAufraeumen(ordner, time.Now())
	if len(weg) != 2 {
		t.Fatalf("entfernt: %v", weg)
	}
	for _, n := range []string{"T2MDPHDK.gdt", "PHSOT2MD.gdt", "AUFRUFj.gdt"} {
		if _, err := os.Stat(filepath.Join(ordner, n)); err != nil {
			t.Fatalf("%s darf bleiben", n)
		}
	}
	if aufrufeAufraeumen("", time.Now()) != nil {
		t.Fatal("ohne Ordner nichts")
	}
}

func TestSelbstaktualisierung(t *testing.T) {
	ts := neuerTestServer(t, []byte("Programm Fassung 2"))
	dir := agentOrdner(t, ts)
	Anmelden(dir, nil)
	exe := filepath.Join(dir, "praxisherz-starter")
	os.WriteFile(exe, []byte("Programm Fassung 1"), 0o755)
	a := &Agent{Ordner: dir, Programm: exe, Plattform: &testPlattform{ordner: dir}}
	a.Laden()
	if err := a.Schritt(); err != errNeustart {
		t.Fatalf("erwartet Neustart, bekam %v", err)
	}
	if b, _ := os.ReadFile(exe); string(b) != "Programm Fassung 2" {
		t.Fatalf("Programm nicht ersetzt: %q", b)
	}
	if b, _ := os.ReadFile(exe + ".alt"); string(b) != "Programm Fassung 1" {
		t.Fatal("alte Fassung fehlt")
	}
	// status.json muss „wird aktualisiert“ zeigen, bevor der Dienst-Prozess sich beendet (Symbol: blau statt rot).
	if s, ok := StatusLesen(dir); !ok || !s.WirdAktualisiert {
		t.Fatalf("WirdAktualisiert nicht gesetzt: %v %+v", ok, s)
	}
	// Falsche Prüfsumme: nichts wird ersetzt
	ts.mu.Lock()
	ts.programm = []byte("Programm Fassung 3")
	ts.mu.Unlock()
	a2 := &Agent{Ordner: dir, Programm: exe, Plattform: &testPlattform{ordner: dir}}
	a2.Laden()
	a2.aktualisieren(strings.Repeat("0", 64), false)
	if b, _ := os.ReadFile(exe); string(b) != "Programm Fassung 2" {
		t.Fatal("Programm trotz falscher Prüfsumme ersetzt")
	}
}

// TestWirdAktualisiertZurueckgesetztBeiFehler: Scheitert die Aktualisierung (z. B. falsche Prüfsumme aus Praxisherz),
// bleibt der Dienst-Prozess am Leben; WirdAktualisiert darf dann nicht hängen bleiben (sonst zeigt das Symbol dauerhaft
// „wird aktualisiert“, obwohl gar nichts mehr passiert).
func TestWirdAktualisiertZurueckgesetztBeiFehler(t *testing.T) {
	ts := neuerTestServer(t, []byte("Programm Fassung 1"))
	dir := agentOrdner(t, ts)
	if _, err := Anmelden(dir, nil); err != nil {
		t.Fatal(err)
	}
	exe := filepath.Join(dir, "praxisherz-starter")
	os.WriteFile(exe, []byte("altes Programm"), 0o755)
	a := &Agent{Ordner: dir, Programm: exe, Plattform: &testPlattform{ordner: dir}}
	if err := a.Laden(); err != nil {
		t.Fatal(err)
	}
	err := a.angleichen(&Soll{Programme: map[string]string{assetName: strings.Repeat("0", 64)}})
	if err == nil || !strings.Contains(err.Error(), "Aktualisierung") {
		t.Fatalf("erwartet Fehler wegen falscher Prüfsumme, bekam %v", err)
	}
	if a.status.WirdAktualisiert {
		t.Fatal("WirdAktualisiert muss nach gescheiterter Aktualisierung wieder false sein")
	}
	if b, _ := os.ReadFile(exe); string(b) != "altes Programm" {
		t.Fatal("Programm trotz falscher Prüfsumme ersetzt")
	}
}

func TestAnmeldenMitFalschemSchluessel(t *testing.T) {
	ts := neuerTestServer(t, nil)
	dir := agentOrdner(t, ts)
	data, _ := os.ReadFile(filepath.Join(dir, "client.json"))
	os.WriteFile(filepath.Join(dir, "client.json"), []byte(strings.Replace(string(data), "0123456789abcdef0123456789abcdef", "ffffffffffffffffffffffffffffffff", 1)), 0o600)
	if _, err := Anmelden(dir, nil); err == nil || !strings.Contains(err.Error(), "Starter-Schlüssel") {
		t.Fatalf("falscher Schlüssel: %v", err)
	}
}

func TestProgrammName(t *testing.T) {
	if programmName("windows", "amd64") != "praxisherz-starter-windows-amd64.exe" || programmName("darwin", "arm64") != "praxisherz-starter-darwin-arm64" {
		t.Fatal("Programmname passt nicht zu scripts/starter-bauen")
	}
}

func TestDruckerSkriptLoeschtNie(t *testing.T) {
	txt := druckerSkriptText()
	einrichten := txt[strings.Index(txt, "# Erreichbarkeit vorab"):]
	entfernen := txt[strings.Index(txt, "if ($Modus -eq 'entfernen')"):strings.Index(txt, "# Erreichbarkeit vorab")]
	if strings.Count(txt, "Remove-Printer ") != 2 || !strings.Contains(entfernen, "@(Alte | Where-Object { $wunsch -contains $_ })") {
		t.Fatal("drucker-agent.ps1: entfernen nur alte und bestätigte Drucker")
	}
	// Beim Einrichten nur ersetzen (löschen und neu anlegen wie install-drucker.ps1), wenn das Umstellen scheiterte und die neue
	// Adresse antwortet (Entscheidung des Nutzers vom 30.11.2026).
	i := strings.Index(einrichten, "Remove-Printer ")
	if i < 0 || !strings.Contains(einrichten[:i], "if (!(Antwortet $d.url)) { $alt += $d.name;") || !strings.Contains(einrichten[i:], "if (Anlegen $d 4)") {
		t.Fatal("drucker-agent.ps1: Ersetzen nur nach gescheitertem Umstellen und wenn die neue Adresse antwortet")
	}
	if !strings.Contains(txt, "function FehlerText") || !strings.Contains(txt, "HRESULT 0x") {
		t.Fatal("Fehlercode von Windows fehlt in der Meldung")
	}
	if !strings.Contains(druckerSkriptText(), "Set-Printer -Name ([string]$n) -PortName ([string]$u)") || !strings.Contains(druckerSkriptText(), "Restart-Service Spooler") {
		t.Fatal("vorhandene Drucker werden umgestellt, nicht neu angelegt")
	}
	// Jeder Schritt, der beim festhängenden Druckspooler ewig warten kann, mit eigener Frist; Internetdrucken nur einmal.
	txt = druckerSkriptText()
	for _, muss := range []string{"function MitFrist", "Stop-Process -Name spoolsv", "internetdrucken.ok", "$uhr.Elapsed.TotalSeconds -gt 150"} {
		if !strings.Contains(txt, muss) {
			t.Fatalf("drucker-agent.ps1: %q fehlt", muss)
		}
	}
	for _, ohneFrist := range []string{"\n    Restart-Service Spooler -Force -ErrorAction SilentlyContinue\n    try { (Get-Service Spooler).WaitForStatus('Running', '00:00:30') } catch { }\n    Start-Sleep 3\n    Add-PrinterDriver"} {
		if strings.Contains(txt, ohneFrist) {
			t.Fatal("Einrichten startet den Spooler ohne Frist neu")
		}
	}
}

// Alte Drucker: auch Kopien eingerichteter Drucker und Drucker auf eine frühere Adresse (CUPS-Port 631, eigene Warteschlange) werden
// angeboten (Wunsch des Nutzers vom 30.11.2026), die eingerichteten Drucker selbst nie.
func TestAlteDruckerBreiter(t *testing.T) {
	txt := druckerSkriptText()
	alte := txt[strings.Index(txt, "function Alte {"):strings.Index(txt, "if ($Modus -eq 'alt')")]
	for _, muss := range []string{"if ($namen -contains $_.Name.ToLower()) { return $false }", "if ($hosts -contains $h) { return $true }", "($port -eq ':631') -and ($queues -contains $q)"} {
		if !strings.Contains(alte, muss) {
			t.Fatalf("Alte: %q fehlt", muss)
		}
	}
	if strings.Index(alte, "$namen -contains") > strings.Index(alte, "$hosts -contains $h") || !strings.Contains(txt, "$hosts += $ServerIp") {
		t.Fatal("eingerichtete Drucker müssen zuerst ausgenommen werden; Server-IP gehört zu den Adressen")
	}
}

// Lässt sich ein eigener Drucker nicht löschen (0x80070001, alter Servername), nimmt der Agent nur dessen Eintrag aus der Registrierung,
// bei angehaltener Druckwarteschlange, und legt ihn neu an (am PC des Nutzers am 11.12.2026 von Hand bewährt).
func TestDruckerRegistrierungNurEigene(t *testing.T) {
	txt := druckerSkriptText()
	f := txt[strings.Index(txt, "function RegistrierungEntfernen"):strings.Index(txt, "# Drucker anlegen wie install-drucker.ps1")]
	for _, muss := range []string{"'^[A-Za-z0-9_-]{1,40}$'", "$list | Where-Object { $_.name -eq $Name }", "Stop-Service Spooler", "Start-Service Spooler",
		"'HKLM:\\SYSTEM\\CurrentControlSet\\Control\\Print\\Printers\\' + $Name", "Remove-Item -LiteralPath $schluessel"} {
		if !strings.Contains(f, muss) {
			t.Fatalf("RegistrierungEntfernen: %q fehlt", muss)
		}
	}
	if strings.Count(txt, "Remove-Item -LiteralPath") != 1 || strings.Count(txt, "RegistrierungEntfernen ") != 1 {
		t.Fatal("Registrierung nur an genau einer Stelle löschen")
	}
	einrichten := txt[strings.Index(txt, "# Erreichbarkeit vorab"):]
	i := strings.Index(einrichten, "RegistrierungEntfernen $d.name")
	if i < 0 || i < strings.Index(einrichten, "Remove-Printer ") || !strings.Contains(einrichten[i:], "if (Anlegen $d 4)") {
		t.Fatal("Registrierung erst nach gescheitertem Remove-Printer, danach neu anlegen")
	}
}

func druckerSkriptText() string { b, _ := os.ReadFile("drucker-agent.ps1"); return string(b) }

func TestDruckerEntfernenRobust(t *testing.T) {
	txt := druckerSkriptText()
	entfernen := txt[strings.Index(txt, "if ($Modus -eq 'entfernen')"):strings.Index(txt, "# Erreichbarkeit vorab")]
	if !strings.Contains(entfernen, "Restart-Service Spooler") {
		t.Fatal("Entfernen muss den Spooler vorher neu starten (wie install-drucker.ps1, manuell bewährt)")
	}
	if !strings.Contains(entfernen, "Start-Job") || !strings.Contains(entfernen, "Wait-Job $job -Timeout") {
		t.Fatal("jeder Drucker muss einzeln mit eigener Frist entfernt werden, sonst blockiert einer alle anderen")
	}
}

func TestDruckerFehlerNichtBeiJederAbfrage(t *testing.T) {
	ts := neuerTestServer(t, []byte("x"))
	dir := agentOrdner(t, ts)
	Anmelden(dir, nil)
	exe := filepath.Join(dir, "praxisherz-starter")
	os.WriteFile(exe, []byte("x"), 0o755)
	p := &testPlattform{ordner: dir, fehler: errors.New("Drucker: 0 von 1 eingerichtet; fehlen: vFax. Windows meldet: Zugriff verweigert")}
	a := &Agent{Ordner: dir, Programm: exe, Plattform: p}
	a.Laden()
	for i := 0; i < 3; i++ {
		a.Schritt()
	}
	if len(p.drucker) != 1 {
		t.Fatalf("nach einem Fehlschlag darf der Agent nicht bei jeder Abfrage neu versuchen: %d Versuche", len(p.drucker))
	}
	if !strings.Contains(a.zustand, "Windows meldet: Zugriff verweigert") || strings.HasPrefix(a.zustand, "Drucker: Drucker") {
		t.Fatalf("Rückmeldung: %q", a.zustand)
	}
	alt := DruckerPause
	DruckerPause = 0
	defer func() { DruckerPause = alt }()
	p.fehler = nil
	a.Schritt()
	if len(p.drucker) != 2 || a.zustand != "Drucker: eingerichtet" {
		t.Fatalf("nach der Pause neuer Versuch: %d %q", len(p.drucker), a.zustand)
	}
}

func TestAlteDruckerNurNachBestaetigung(t *testing.T) {
	ts := neuerTestServer(t, []byte("x"))
	dir := agentOrdner(t, ts)
	Anmelden(dir, nil)
	exe := filepath.Join(dir, "praxisherz-starter")
	os.WriteFile(exe, []byte("x"), 0o755)
	p := &testPlattform{ordner: dir, alt: []string{"Terminzettel", "SumUp-Rechnung"}}
	a := &Agent{Ordner: dir, Programm: exe, Plattform: p}
	a.Laden()
	if err := a.Schritt(); err != nil {
		t.Fatal(err)
	}
	a.alteDrucker()
	a.alteDrucker()
	if p.altAbfragen != 1 || len(a.status.AltDrucker) != 2 || len(p.entfernt) != 0 {
		t.Fatalf("erkennen ohne zu löschen, höchstens alle 10 Minuten: %d %v %v", p.altAbfragen, a.status.AltDrucker, p.entfernt)
	}
	os.MkdirAll(filepath.Join(dir, "anstoss"), 0o755)
	os.WriteFile(filepath.Join(dir, "anstoss", "drucker-entfernen"), []byte("Terminzettel\nvKasse\n..\\..\\x\nTerminzettel\n"), 0o644)
	a.alteDrucker()
	if strings.Join(p.entfernt, ",") != "Terminzettel" {
		t.Fatalf("nur bestätigte und als alt erkannte Drucker entfernen: %v", p.entfernt)
	}
	// 3 Abfragen: erste Suche, erneute Suche wegen des unbekannten Namens „vKasse“ in der Bestätigung, Suche nach dem Entfernen.
	if strings.Join(a.status.AltDrucker, ",") != "SumUp-Rechnung" || !strings.Contains(a.status.AltText, "Terminzettel") || p.altAbfragen != 3 {
		t.Fatalf("nach dem Entfernen neu prüfen: %v %q", a.status.AltDrucker, a.status.AltText)
	}
	if _, err := os.Stat(filepath.Join(dir, "anstoss", "drucker-entfernen")); err == nil {
		t.Fatal("Bestätigung muss danach weg sein")
	}
}

// Der Ausdruck in Passt (drucker-agent.ps1) erkennt Drucker, die mit Servername oder IP auf dieselbe Warteschlange zeigen.
func TestDruckerSkriptPasstAusdruck(t *testing.T) {
	txt := druckerSkriptText()
	i := strings.Index(txt, "[string]$port -notmatch '")
	if i < 0 {
		t.Fatal("Passt fehlt")
	}
	roh := txt[i+len("[string]$port -notmatch '"):]
	roh = roh[:strings.Index(roh, "'")]
	re := regexp.MustCompile(roh)
	for _, f := range []struct {
		port, host, queue string
	}{
		{"http://192.0.2.5:631/printers/vKasse", "192.0.2.5", "vKasse"},
		{"HTTP://praxisherz.example.org:631/printers/vTermine/", "praxisherz.example.org", "vTermine"},
		{"http://[fe80::1]:631/printers/vFax1", "fe80::1", "vFax1"},
		{"http://praxisherz.example.org/printers/vFax2", "praxisherz.example.org", "vFax2"},
	} {
		m := re.FindStringSubmatch(f.port)
		if m == nil || m[1]+m[2] != f.host || m[4] != f.queue {
			t.Fatalf("%s: %q", f.port, m)
		}
	}
	for _, p := range []string{"IP_192.0.2.5", "http://192.0.2.5:8080/printers/vKasse", "USB001"} {
		if re.MatchString(p) {
			t.Fatalf("%s darf nicht passen", p)
		}
	}
}

func TestSkriptMitBOMUndServerIP(t *testing.T) {
	b := skriptMitBOM("Write-Output 'unverändert'")
	if len(b) < 3 || b[0] != 0xEF || b[1] != 0xBB || b[2] != 0xBF || string(b[3:]) != "Write-Output 'unverändert'" {
		t.Fatal("BOM fehlt")
	}
	if len(skriptMitBOM(string(b))) != len(b) {
		t.Fatal("BOM doppelt")
	}
	if serverIPv4("https://192.0.2.10/") != "192.0.2.10" || serverIPv4("https://localhost:8443") != "127.0.0.1" || serverIPv4("https://[2001:db8::1]/") != "" || serverIPv4("::") != "" {
		t.Fatal("Server-IP")
	}
	txt := druckerSkriptText()
	if !strings.Contains(txt, "$roh = Get-Content -Raw $Liste | ConvertFrom-Json\n$list = @($roh |") || !strings.Contains(txt, "$wunsch = @($wunschRoh)") {
		t.Fatal("JSON-Liste muss über eine Variable laufen (PowerShell 5.1 gibt Arrays sonst als ein Objekt weiter)")
	}
	if !strings.Contains(txt, "[string]$ServerIp = ''") || !strings.Contains(txt, "$perIp = $true") {
		t.Fatal("Server-IP als Ersatz für den unbekannten Namen fehlt")
	}
}

// TestGescheiterteAktualisierungNichtDauernd: Nach einem Fehlschlag lädt der Agent dieselbe Fassung erst nach UpdatePause
// erneut (vorher alle 2 Sekunden, das Symbol stand dadurch dauerhaft auf „wird aktualisiert“). Der Grund steht in status.json.
func TestGescheiterteAktualisierungNichtDauernd(t *testing.T) {
	ts := neuerTestServer(t, []byte("Programm Fassung 1"))
	dir := agentOrdner(t, ts)
	if _, err := Anmelden(dir, nil); err != nil {
		t.Fatal(err)
	}
	exe := filepath.Join(dir, "praxisherz-starter")
	os.WriteFile(exe, []byte("altes Programm"), 0o755)
	a := &Agent{Ordner: dir, Programm: exe, Plattform: &testPlattform{ordner: dir}}
	if err := a.Laden(); err != nil {
		t.Fatal(err)
	}
	soll := &Soll{Programme: map[string]string{assetName: strings.Repeat("0", 64)}}
	for i := 0; i < 3; i++ {
		if err := a.angleichen(soll); err == nil || !strings.Contains(err.Error(), "Prüfsumme") {
			t.Fatalf("Versuch %d: %v", i, err)
		}
	}
	ts.mu.Lock()
	geladen := ts.geladen
	ts.mu.Unlock()
	if geladen != 1 {
		t.Fatalf("nach einem Fehlschlag nicht sofort erneut laden, geladen: %d", geladen)
	}
	a.statusSchreiben(nil)
	s, _ := StatusLesen(dir)
	if s.WirdAktualisiert || s.AktualisierungSeit != 0 || !strings.Contains(s.AktualisierungFehler, "Prüfsumme") {
		t.Fatalf("status.json nach Fehlschlag: %+v", s)
	}
	if b, _ := os.ReadFile(filepath.Join(dir, "starter.log")); !strings.Contains(string(b), "Aktualisierung gescheitert") {
		t.Fatal("Fehlschlag fehlt in starter.log")
	}
	// Nach der Pause wieder versuchen.
	a.updateVersuch = time.Now().Add(-UpdatePause - time.Second)
	a.angleichen(soll)
	ts.mu.Lock()
	geladen = ts.geladen
	ts.mu.Unlock()
	if geladen != 2 {
		t.Fatalf("nach der Pause erneut laden, geladen: %d", geladen)
	}
}

// TestAustauschMitBelegterAltDatei: Lässt sich die .alt-Datei nicht löschen (unter Windows: läuft noch), weicht der Agent
// auf einen eigenen Namen aus. Hier nachgestellt mit einem Ordner namens .alt, den os.Remove nicht löschen kann.
func TestAustauschMitBelegterAltDatei(t *testing.T) {
	neu := []byte("Programm Fassung 2")
	ts := neuerTestServer(t, neu)
	dir := agentOrdner(t, ts)
	if _, err := Anmelden(dir, nil); err != nil {
		t.Fatal(err)
	}
	exe := filepath.Join(dir, "praxisherz-starter")
	os.WriteFile(exe, []byte("altes Programm"), 0o755)
	os.MkdirAll(filepath.Join(exe+".alt", "belegt"), 0o755)
	a := &Agent{Ordner: dir, Programm: exe, Plattform: &testPlattform{ordner: dir}}
	if err := a.Laden(); err != nil {
		t.Fatal(err)
	}
	sum := sha256.Sum256(neu)
	if err := a.aktualisieren(hex.EncodeToString(sum[:]), false); err != nil {
		t.Fatal(err)
	}
	if b, _ := os.ReadFile(exe); string(b) != string(neu) {
		t.Fatal("neues Programm nicht eingespielt")
	}
	if reste, _ := filepath.Glob(exe + ".alt-*"); len(reste) != 1 {
		t.Fatalf("Ausweichname fehlt: %v", reste)
	}
}

// Eigenes Zertifikat: erzeugen, über den Zertifikats-Port eintragen, danach nur noch mit Zertifikat abfragen; ein neuer Lauf
// behält Schlüssel und Eintrag.
func TestEigenesZertifikat(t *testing.T) {
	var mu sync.Mutex
	gebunden, ohne := "", 0
	srv := httptest.NewUnstartedServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		mu.Lock()
		defer mu.Unlock()
		abdruck := ""
		if r.TLS != nil && len(r.TLS.PeerCertificates) > 0 {
			s := sha256.Sum256(r.TLS.PeerCertificates[0].Raw)
			abdruck = hex.EncodeToString(s[:])
		}
		switch r.URL.Path {
		case "/agent/anmelden":
			w.Write([]byte(`{"id":"0123456789abcdef","token":"` + strings.Repeat("ab", 32) + `","name":"Empfang"}`))
		case "/agent/zertifikat":
			if abdruck == "" {
				w.WriteHeader(400)
				return
			}
			gebunden = abdruck
			w.Write([]byte(`{"ok":true}`))
		case "/agent/abholen":
			if gebunden != "" && abdruck != gebunden {
				ohne++
				w.WriteHeader(401)
				w.Write([]byte(`{"error":"Zertifikat fehlt"}`))
				return
			}
			w.Write([]byte(`{"auftraege":[],"stand":"s1"}`))
		}
	}))
	srv.TLS = &tls.Config{ClientAuth: tls.RequestClientCert}
	srv.StartTLS()
	defer srv.Close()
	u, _ := url.Parse(srv.URL)
	alt, altPause := AgentPort, BindenPause
	AgentPort, BindenPause = u.Port(), 0
	defer func() { AgentPort, BindenPause = alt, altPause }()

	dir := t.TempDir()
	sum := sha256.Sum256(srv.Certificate().Raw)
	data, _ := json.Marshal(map[string]any{"server_url": srv.URL, "launcher_key": "0123456789abcdef0123456789abcdef", "certificate_sha256": hex.EncodeToString(sum[:]), "aktionen": map[string]string{"kasse": "/starter/kasse"}})
	os.WriteFile(filepath.Join(dir, "client.json"), data, 0o600)
	if _, err := Anmelden(dir, nil); err != nil {
		t.Fatal(err)
	}
	a := &Agent{Ordner: dir, Plattform: &testPlattform{ordner: dir}}
	if err := a.Laden(); err != nil || a.ac.Schluessel == "" || a.ac.Gebunden {
		t.Fatalf("Zertifikat nicht erzeugt: %v %+v", err, a.ac.Gebunden)
	}
	a.zertBinden()
	if gebunden == "" || !a.ac.Gebunden {
		t.Fatal("Zertifikat nicht eingetragen")
	}
	if err := a.Schritt(); err != nil || ohne != 0 {
		t.Fatalf("Abfrage mit Zertifikat: %v (ohne: %d)", err, ohne)
	}
	// Abfrage ohne Zertifikat lehnt der Server ab (wie nach dem Eintragen auf dem echten Server).
	if err := anfrage(a.Client, http.MethodPost, srv.URL+"/agent/abholen", "Bearer x", []byte("{}"), nil); err == nil || ohne != 1 {
		t.Fatal("ohne Zertifikat angenommen")
	}
	b := &Agent{Ordner: dir, Plattform: &testPlattform{ordner: dir}}
	if err := b.Laden(); err != nil || !b.ac.Gebunden || b.ac.Schluessel != a.ac.Schluessel {
		t.Fatalf("Schlüssel nach Neustart: %v", err)
	}
	if err := b.Schritt(); err != nil {
		t.Fatalf("nach Neustart: %v", err)
	}
	if got := mtlsAdresse("https://praxisherz.example.org/x?y", "8444"); got != "https://praxisherz.example.org:8444" {
		t.Fatalf("Adresse: %s", got)
	}
}

// TestProgrammLadenLangsam: Über langsame Leitungen (VPN) bricht das Laden nicht nach fester Zeit ab, solange Daten kommen
// (2.8.2; vorher 3 Minuten insgesamt), wohl aber, wenn DownloadStille lang nichts ankommt. Das Lebenszeichen bleibt frisch.
func TestProgrammLadenLangsam(t *testing.T) {
	alt, altTakt := DownloadStille, LadenTakt
	DownloadStille, LadenTakt = 300*time.Millisecond, 50*time.Millisecond
	t.Cleanup(func() { DownloadStille, LadenTakt = alt, altTakt })
	programm := []byte(strings.Repeat("Programm ", 40))
	ts := neuerTestServer(t, programm)
	dir := agentOrdner(t, ts)
	if _, err := Anmelden(dir, nil); err != nil {
		t.Fatal(err)
	}
	exe := filepath.Join(dir, "praxisherz-starter")
	os.WriteFile(exe, []byte("altes Programm"), 0o755)
	a := &Agent{Ordner: dir, Programm: exe, Plattform: &testPlattform{ordner: dir}}
	if err := a.Laden(); err != nil {
		t.Fatal(err)
	}
	// Stetig, aber insgesamt länger als die Stille-Frist: muss gehen.
	ts.senden = func(w http.ResponseWriter) {
		w.Header().Set("X-Praxisherz-Groesse", fmt.Sprint(len(programm))) // wie hinter nginx mit gzip: ohne Content-Length
		for i := 0; i < len(programm); i += 36 {
			w.Write(programm[i:min(i+36, len(programm))])
			w.(http.Flusher).Flush()
			time.Sleep(100 * time.Millisecond)
		}
	}
	_ = os.Remove(filepath.Join(dir, "status.json"))
	data, err := a.programmLaden()
	if err != nil || !bytes.Equal(data, programm) {
		t.Fatalf("stetiges Laden: %v (%d Bytes)", err, len(data))
	}
	if s, ok := StatusLesen(dir); !ok || time.Now().Unix()-s.Zeit > 5 || s.LadenGesamt != int64(len(programm)) || s.LadenBytes <= 0 || s.LadenZeit == 0 {
		t.Fatalf("Lebenszeichen mit Fortschritt während des Ladens nicht geschrieben: %+v", s)
	}
	// Bleibt stehen: Abbruch mit verständlichem Grund.
	ts.senden = func(w http.ResponseWriter) {
		w.Header().Set("Content-Length", fmt.Sprint(len(programm)))
		w.Write(programm[:50])
		w.(http.Flusher).Flush()
		time.Sleep(2 * time.Second)
	}
	start := time.Now()
	if _, err := a.programmLaden(); err == nil || !strings.Contains(err.Error(), "keine Daten") {
		t.Fatalf("stehende Übertragung: %v", err)
	}
	if time.Since(start) > 1500*time.Millisecond {
		t.Fatal("Abbruch zu spät")
	}
}

// Neuer PC wartet auf die Freigabe: keine Fehlerflut, Hinweis am Symbol, danach geht es von selbst weiter – auch mit der Kennung des früheren Eintrags.
func TestWartetAufFreigabe(t *testing.T) {
	var mu sync.Mutex
	frei, anmeldungen, gebunden := false, 0, 0
	srv := httptest.NewUnstartedServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		mu.Lock()
		defer mu.Unlock()
		switch {
		case r.URL.Path == "/agent/anmelden":
			anmeldungen++
			w.Write([]byte(`{"id":"0123456789abcdef","token":"` + strings.Repeat("ab", 32) + `","name":"Empfang","wartet":true}`))
		case !frei:
			w.WriteHeader(403)
			w.Write([]byte(`{"error":"Dieser PC wartet auf die Freigabe.","wartet":true}`))
		case r.URL.Path == "/agent/zertifikat":
			gebunden++
			w.Write([]byte(`{"ok":true}`))
		default:
			w.Write([]byte(`{"auftraege":[],"stand":"s1","name":"Empfang links","id":"fedcba9876543210"}`))
		}
	}))
	srv.TLS = &tls.Config{ClientAuth: tls.RequestClientCert}
	srv.StartTLS()
	defer srv.Close()
	u, _ := url.Parse(srv.URL)
	alt, altPause := AgentPort, WartetPause
	AgentPort, WartetPause = u.Port(), 50*time.Millisecond
	defer func() { AgentPort, WartetPause = alt, altPause }()
	dir := t.TempDir()
	sum := sha256.Sum256(srv.Certificate().Raw)
	data, _ := json.Marshal(map[string]any{"server_url": srv.URL, "launcher_key": "0123456789abcdef0123456789abcdef", "certificate_sha256": hex.EncodeToString(sum[:]), "aktionen": map[string]string{"kasse": "/starter/kasse"}})
	os.WriteFile(filepath.Join(dir, "client.json"), data, 0o600)
	ac, err := Anmelden(dir, nil)
	if err != nil || !ac.Wartet || ac.Rechner == "" {
		t.Fatalf("anmelden: %v %+v", err, ac.Wartet)
	}
	// Paket noch einmal ausgeführt: derselbe Zugang wartet weiter, keine zweite Anmeldung
	if ac, err = Anmelden(dir, nil); err != nil || !ac.Wartet || anmeldungen != 1 {
		t.Fatalf("zweites Mal: %v, Anmeldungen %d", err, anmeldungen)
	}
	stop, fertig := make(chan struct{}), make(chan error, 1)
	a := &Agent{Ordner: dir, Plattform: &testPlattform{ordner: dir}}
	go func() { fertig <- a.Dienst(stop) }()
	stand := func(gut func(Status) bool) Status {
		var s Status
		for i := 0; i < 100; i++ {
			s = Status{}
			roh, _ := os.ReadFile(filepath.Join(dir, "status.json"))
			if json.Unmarshal(roh, &s) == nil && gut(s) {
				return s
			}
			time.Sleep(50 * time.Millisecond)
		}
		t.Fatalf("Stand: %+v", s)
		return s
	}
	s := stand(func(s Status) bool { return s.Wartet })
	if v := AnsichtBauen(s, true, time.Now()); v.Farbe != Gelb || v.Kopf != "wartet auf Freigabe" || !strings.Contains(v.Zeilen[0].Wert, "Einrichtung → Arbeitsplätze") {
		t.Fatalf("Ansicht: %+v", v)
	}
	time.Sleep(300 * time.Millisecond)
	mu.Lock()
	frei = true
	mu.Unlock()
	s = stand(func(s Status) bool { return s.Verbunden && s.Name == "Empfang links" })
	for i := 0; i < 100; i++ {
		mu.Lock()
		n := gebunden
		mu.Unlock()
		if n > 0 {
			break
		}
		time.Sleep(50 * time.Millisecond)
	}
	close(stop)
	<-fertig
	if s.Wartet || gebunden != 1 || a.ac.ID != "fedcba9876543210" || !a.ac.Gebunden {
		t.Fatalf("nach der Freigabe: %+v, Zertifikat %d, Kennung %s", s, gebunden, a.ac.ID)
	}
	prot, _ := os.ReadFile(filepath.Join(dir, "starter.log"))
	if strings.Count(string(prot), "wartet auf die Freigabe") != 1 || strings.Count(string(prot), "In Praxisherz freigegeben") != 1 || strings.Contains(string(prot), "Fehler:") {
		t.Fatalf("Protokoll:\n%s", prot)
	}
	// Paket auf dem freigegebenen PC: Zugang bleibt. Kopie auf einem anderen Rechner: neue Anmeldung.
	if ac, err = Anmelden(dir, nil); err != nil || ac.Wartet || ac.ID != "fedcba9876543210" || anmeldungen != 1 {
		t.Fatalf("erneut eingerichtet: %v %s, Anmeldungen %d", err, ac.ID, anmeldungen)
	}
	a.ac.Rechner = "ANDERER-PC"
	_ = a.zugangSpeichern()
	if _, err = Anmelden(dir, nil); err != nil || anmeldungen != 2 {
		t.Fatalf("Kopie: %v, Anmeldungen %d", err, anmeldungen)
	}
}

// Aufrufe nennen den PC; lehnt der Server ihn ab, steht der Grund verständlich da.
func TestStarterNenntPlatz(t *testing.T) {
	platz := ""
	srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		platz = r.Header.Get("X-Praxisherz-Platz")
		w.WriteHeader(403)
		w.Write([]byte("<html>403</html>"))
	}))
	defer srv.Close()
	cfg := &Config{ServerAdresse: srv.URL, StarterSchluessel: "x", Arbeitsplatz: "0123456789abcdef", Tel: "/starter/telefon"}
	if _, err := starten(cfg, "/starter/kasse", map[string]any{}, false, srv.Client()); err == nil || !strings.Contains(err.Error(), "noch nicht freigegeben") || platz != cfg.Arbeitsplatz {
		t.Fatalf("Aufruf: %v, Platz %q", err, platz)
	}
	platz = ""
	if code, _, _ := telAnfrage(cfg, map[string]any{}, srv.Client()); code != 403 || platz != cfg.Arbeitsplatz {
		t.Fatalf("tel: %d %q", code, platz)
	}
	cfg.Arbeitsplatz = ""
	platz = "alt"
	if _, _ = starten(cfg, "/starter/kasse", map[string]any{}, true, srv.Client()); platz != "" {
		t.Fatal("ohne Kennung kein Kopf")
	}
}

// Die Einrichtung läuft noch einmal, während der Agent schon arbeitet: Er übernimmt den neuen Zugang selbst (früher blieb er bis zum
// Neustart ohne Verbindung) und überschreibt ihn nie mit seinem alten.
func TestNeuerZugangWaehrendDesBetriebs(t *testing.T) {
	alt, neu := strings.Repeat("ab", 32), strings.Repeat("cd", 32)
	var gilt atomic.Value
	gilt.Store(alt)
	srv := httptest.NewTLSServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		if r.Header.Get("Authorization") != "Bearer "+gilt.Load().(string) {
			w.WriteHeader(401)
			w.Write([]byte(`{"error":"Arbeitsplatz unbekannt oder entfernt."}`))
			return
		}
		w.Write([]byte(`{"auftraege":[],"stand":"s1"}`))
	}))
	defer srv.Close()
	dir := t.TempDir()
	sum := sha256.Sum256(srv.Certificate().Raw)
	cfg, _ := json.Marshal(map[string]any{"server_url": srv.URL, "launcher_key": strings.Repeat("0123456789abcdef", 2), "certificate_sha256": hex.EncodeToString(sum[:]), "aktionen": map[string]string{}})
	os.WriteFile(filepath.Join(dir, "client.json"), cfg, 0o600)
	zugang := func(token string) {
		os.WriteFile(filepath.Join(dir, "agent.json"), []byte(`{"id":"0123456789abcdef","token":"`+token+`","name":"Empfang"}`), 0o600)
	}
	zugang(alt)
	a := &Agent{Ordner: dir, Plattform: &testPlattform{ordner: dir}}
	if err := a.Laden(); err != nil {
		t.Fatal(err)
	}
	if err := a.Schritt(); err != nil || a.zugangNachladen() {
		t.Fatalf("erster Zugang: %v", err)
	}
	gilt.Store(neu)
	zugang(neu)
	if err := a.zugangSpeichern(); err == nil {
		t.Fatal("alter Zugang überschreibt den neuen")
	}
	if err := a.Schritt(); err == nil {
		t.Fatal("alter Zugang gilt noch")
	}
	if !a.zugangNachladen() || a.ac.Token != neu || a.stand != "" {
		t.Fatal("neuer Zugang nicht übernommen")
	}
	if err := a.Schritt(); err != nil {
		t.Fatalf("nach dem Übernehmen: %v", err)
	}
}

// Windows Server ohne „Internetdruckclient“ (Meldung des Nutzers 26.12.2026): kein Neustart des Druckdienstes, im Symbol grau statt gelb.
func TestDruckerAufWindowsServer(t *testing.T) {
	s := druckerSkriptText()
	if !strings.Contains(s, druckerServerText) || strings.Index(s, druckerServerText) > strings.LastIndex(s, "\n    SpoolerNeu") {
		t.Fatal("Prüfung auf Windows Server fehlt oder kommt nach dem Neustart des Druckdienstes")
	}
	jetzt := time.Now()
	v := AnsichtBauen(Status{Zeit: jetzt.Unix(), Verbunden: true, Aufrufe: 1, Zertifikat: true, Drucker: []string{"vFax"}, DruckerOk: true, DruckerTxt: druckerServerText + " (…)"}, true, jetzt)
	if v.Farbe != Gruen {
		t.Fatalf("Farbe %d: %+v", v.Farbe, v.Zeilen)
	}
}
