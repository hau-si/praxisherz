package main

import (
	"crypto/ecdsa"
	"crypto/elliptic"
	"crypto/rand"
	"crypto/sha256"
	"crypto/tls"
	"crypto/x509"
	"crypto/x509/pkix"
	"encoding/hex"
	"errors"
	"math/big"
	"net"
	"net/http"
	"net/http/httptest"
	"os"
	"path/filepath"
	"strings"
	"testing"
	"time"
)

// Kennt der PC den Servernamen nicht, verbindet der Agent über die IP-Adresse aus client.json; das Zertifikat gilt weiter für den Namen.
func TestVerbindungUeberIPWennNameUnbekannt(t *testing.T) {
	key, _ := ecdsa.GenerateKey(elliptic.P256(), rand.Reader)
	vorlage := &x509.Certificate{SerialNumber: big.NewInt(1), Subject: pkix.Name{CommonName: "praxisherz.invalid"}, DNSNames: []string{"praxisherz.invalid"},
		NotBefore: time.Now().Add(-time.Hour), NotAfter: time.Now().Add(time.Hour), ExtKeyUsage: []x509.ExtKeyUsage{x509.ExtKeyUsageServerAuth}}
	der, _ := x509.CreateCertificate(rand.Reader, vorlage, vorlage, &key.PublicKey, key)
	host := ""
	srv := httptest.NewUnstartedServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		host = r.Host
		w.Write([]byte(`{"id":"0123456789abcdef","token":"` + strings.Repeat("ab", 32) + `","name":"Empfang"}`))
	}))
	srv.TLS = &tls.Config{Certificates: []tls.Certificate{{Certificate: [][]byte{der}, PrivateKey: key}}}
	srv.StartTLS()
	defer srv.Close()
	_, port, _ := net.SplitHostPort(srv.Listener.Addr().String())
	sum := sha256.Sum256(der)
	cfg := &Config{ServerAdresse: "https://praxisherz.invalid:" + port, StarterSchluessel: "0123456789abcdef0123456789abcdef", CertSHA256: hex.EncodeToString(sum[:])}
	if err := anfrage(pinnedClient(cfg), http.MethodPost, cfg.ServerAdresse+"/agent/anmelden", "Bearer x", nil, nil); err == nil || !nameUnbekannt(errors.Unwrap(err)) {
		t.Fatalf("ohne Adressen muss der unbekannte Name scheitern: %v", err)
	}
	cfg.ServerIPs = []string{"127.0.0.1"}
	if err := anfrage(pinnedClient(cfg), http.MethodPost, cfg.ServerAdresse+"/agent/anmelden", "Bearer x", nil, nil); err != nil {
		t.Fatalf("über die IP-Adresse: %v", err)
	}
	if host != "praxisherz.invalid:"+port {
		t.Fatalf("Host-Kopf muss der Servername bleiben: %q", host)
	}
}

func TestNurIPv4UndBrowserAdresse(t *testing.T) {
	if got := nurIPv4([]string{"192.0.2.10", "x", "::1", " 192.0.2.11 "}); strings.Join(got, ",") != "192.0.2.10,192.0.2.11" {
		t.Fatal(got)
	}
	alt := LookupHost
	defer func() { LookupHost = alt }()
	LookupHost = func(string) ([]string, error) { return nil, &net.DNSError{Err: "no such host", IsNotFound: true} }
	cfg := &Config{ServerIPs: []string{"192.0.2.10"}}
	if got := browserAdresse("https://praxisherz.example.org/kasse/#launch=ab", cfg); got != "https://192.0.2.10/kasse/#launch=ab" {
		t.Fatal(got)
	}
	if got := browserAdresse("https://praxisherz.example.org/", &Config{}); got != "https://praxisherz.example.org/" {
		t.Fatal("ohne Adressen unverändert:", got)
	}
	// Musste die Verbindung eben schon über die IP gehen, fragt browserAdresse nicht noch einmal nach dem Namen.
	nameFehlt.Store(true)
	LookupHost = func(string) ([]string, error) { t.Fatal("zweite Namensauflösung"); return nil, nil }
	if got := browserAdresse("https://praxisherz.example.org/", cfg); got != "https://192.0.2.10/" {
		t.Fatalf("ohne zweite Auflösung: %s", got)
	}
	nameFehlt.Store(false)
	LookupHost = func(string) ([]string, error) { return []string{"192.0.2.10"}, nil }
	if got := browserAdresse("https://praxisherz.example.org/", cfg); got != "https://praxisherz.example.org/" {
		t.Fatal("bekannter Name bleibt:", got)
	}
}

// Fehlt agent.json (Anmelden bei der Einrichtung gescheitert), meldet sich der Agent selbst an und schreibt das ins Protokoll.
func TestAgentMeldetSichSelbstAn(t *testing.T) {
	ts := neuerTestServer(t, []byte("x"))
	dir := agentOrdner(t, ts)
	exe := filepath.Join(dir, "praxisherz-starter")
	os.WriteFile(exe, []byte("x"), 0o755)
	a := &Agent{Ordner: dir, Programm: exe, Plattform: &testPlattform{ordner: dir}}
	stop := make(chan struct{})
	fertig := make(chan error)
	go func() { fertig <- a.Dienst(stop) }()
	ende := time.Now().Add(10 * time.Second)
	for time.Now().Before(ende) {
		if _, err := os.Stat(filepath.Join(dir, "agent.json")); err == nil {
			break
		}
		time.Sleep(50 * time.Millisecond)
	}
	time.Sleep(200 * time.Millisecond)
	close(stop)
	<-fertig
	log, _ := os.ReadFile(filepath.Join(dir, "starter.log"))
	if !strings.Contains(string(log), "Agent "+version+" gestartet") || !strings.Contains(string(log), "Neu bei Praxisherz angemeldet als Arbeitsplatz Empfang") {
		t.Fatalf("Protokoll: %s", log)
	}
}

// Nach einem Neustart kennt der Agent die alten Drucker noch nicht: Die Bestätigung aus dem Symbol darf nicht verloren gehen.
func TestAlteDruckerNachNeustart(t *testing.T) {
	ts := neuerTestServer(t, []byte("x"))
	dir := agentOrdner(t, ts)
	Anmelden(dir, nil)
	exe := filepath.Join(dir, "praxisherz-starter")
	os.WriteFile(exe, []byte("x"), 0o755)
	p := &testPlattform{ordner: dir, alt: []string{"Terminzettel"}}
	a := &Agent{Ordner: dir, Programm: exe, Plattform: p}
	a.Laden()
	if err := a.Schritt(); err != nil {
		t.Fatal(err)
	}
	os.MkdirAll(filepath.Join(dir, "anstoss"), 0o755)
	os.WriteFile(filepath.Join(dir, "anstoss", "drucker-entfernen"), []byte("Terminzettel\r\n"), 0o644)
	a.alteDrucker()
	if strings.Join(p.entfernt, ",") != "Terminzettel" {
		t.Fatalf("bestätigter alter Drucker nicht entfernt: %v", p.entfernt)
	}
	log, _ := os.ReadFile(filepath.Join(dir, "starter.log"))
	if !strings.Contains(string(log), "Alte Drucker entfernen (am PC bestätigt): Terminzettel") {
		t.Fatalf("Protokoll: %s", log)
	}
	os.WriteFile(filepath.Join(dir, "anstoss", "drucker-entfernen"), []byte("vKasse\n"), 0o644)
	a.alteDrucker()
	if len(p.entfernt) != 1 || !strings.Contains(a.status.AltText, "nicht mehr als alt erkannt") {
		t.Fatalf("nicht als alt erkannte Drucker bleiben, mit Rückmeldung: %v %q", p.entfernt, a.status.AltText)
	}
}

func TestProtokollRotiertUndDatei(t *testing.T) {
	dir := t.TempDir()
	if protokollDatei(dir) != "" && filepath.Dir(protokollDatei(dir)) == dir {
		t.Fatal("ohne Protokoll keine Datei im Datenordner")
	}
	os.WriteFile(filepath.Join(dir, "starter.log"), []byte(strings.Repeat("x", ProtokollGroesse+1)), 0o644)
	protokoll(dir, "Zeile %d", 1)
	b, _ := os.ReadFile(filepath.Join(dir, "starter.log"))
	if !strings.HasSuffix(string(b), " Zeile 1\n") || len(b) > 100 {
		t.Fatalf("neu begonnen: %q", b)
	}
	if st, err := os.Stat(filepath.Join(dir, "starter.log.1")); err != nil || st.Size() <= ProtokollGroesse {
		t.Fatal("vorige Fassung fehlt")
	}
	if protokollDatei(dir) != filepath.Join(dir, "starter.log") {
		t.Fatal("Protokoll des Datenordners zuerst")
	}
}
