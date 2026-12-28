//go:build linux

package main

import (
	"encoding/base64"
	"encoding/binary"
	"encoding/pem"
	"os"
	"path/filepath"
	"strings"
	"testing"
)

// Auswertung der Leserliste des Kartendienstes (ein Platz mit Karte, einer ohne, Rest leer).
func TestPcscLeserLesen(t *testing.T) {
	liste := make([]byte, pcscLeserPlaetze*pcscLeserSatz)
	satz := func(i int, name string, zaehler, zustand uint32, atr []byte) {
		s := liste[i*pcscLeserSatz:]
		copy(s, name)
		binary.LittleEndian.PutUint32(s[128:], zaehler)
		binary.LittleEndian.PutUint32(s[132:], zustand)
		copy(s[140:], atr)
		binary.LittleEndian.PutUint32(s[176:], uint32(len(atr)))
	}
	satz(0, "Beispielleser 00 00", 7, pcscKartePraes|pcscKarteStrom|0x20, []byte{0x3B, 0x81, 0x80, 0x01, 0x80, 0x80})
	satz(2, "Beispielleser 01 00", 3, 0x0002, nil)
	l := pcscLeserLesen(liste)
	if len(l) != 2 || l[0].Name != "Beispielleser 00 00" || !l[0].Karte || l[0].Zaehler != 7 || len(l[0].ATR) != 6 || l[1].Karte || l[1].ATR != nil {
		t.Fatalf("Leserliste falsch gelesen: %+v", l)
	}
}

// Echter Kartendienst (pcscd mit nachgestelltem Leser und nachgestellter Karte): nur, wenn PRAXISHERZ_PCSC_TEST gesetzt ist.
func TestPcscEcht(t *testing.T) {
	if os.Getenv("PRAXISHERZ_PCSC_TEST") == "" {
		t.Skip("ohne PRAXISHERZ_PCSC_TEST kein Zugriff auf den Kartendienst")
	}
	l := neuerKartenleser()
	leser, err := l.Lesen()
	if err != nil {
		t.Fatal(err)
	}
	var mit *Leserstand
	for i := range leser {
		t.Logf("Leser %q Karte=%v ATR=%X Zähler=%d", leser[i].Name, leser[i].Karte, leser[i].ATR, leser[i].Zaehler)
		if leser[i].Karte && mit == nil {
			mit = &leser[i]
		}
	}
	if mit == nil {
		t.Fatal("kein Leser mit Karte")
	}
	k, err := l.Verbinden(mit.Name)
	if err != nil {
		t.Fatal(err)
	}
	for i := 0; i < 3; i++ { // mehrere Befehle über dieselbe Verbindung
		a, err := k.Senden([]byte{0x00, 0xA4, 0x00, 0x00, 0x02, 0x3F, 0x00})
		if err != nil || len(a) < 2 {
			t.Fatalf("Antwort %X, Fehler %v", a, err)
		}
		t.Logf("Antwort %X", a)
	}
	k.Schliessen()
	if _, err := l.Lesen(); err != nil { // dieselbe Leitung ist danach weiter brauchbar
		t.Fatal(err)
	}
}

// Plattform Linux: Aufruf aus T2med, Zertifikat für System und Browser; eine fremde Firefox-Richtlinie bleibt unangetastet.
func TestLinuxPlattform(t *testing.T) {
	wurzel := t.TempDir()
	alt := linuxWurzel
	linuxWurzel = wurzel
	defer func() { linuxWurzel = alt }()
	daten := filepath.Join(wurzel, "daten")
	_ = os.MkdirAll(daten, 0o755)
	_ = os.MkdirAll(filepath.Join(wurzel, "usr/local/share/ca-certificates"), 0o755)
	p := neuePlattform(daten)
	if err := p.Schemata(`/opt/praxisherz-agent/praxisherz-starter`); err != nil {
		t.Fatal(err)
	}
	eintrag, _ := os.ReadFile(filepath.Join(wurzel, "usr/share/applications/praxisherz-starter.desktop"))
	if !strings.Contains(string(eintrag), "Exec=\"/opt/praxisherz-agent/praxisherz-starter\" --url %u\n") || !strings.Contains(string(eintrag), "MimeType=x-scheme-handler/praxisherz;") {
		t.Fatalf("Eintrag falsch: %s", eintrag)
	}
	if !strings.Contains(desktopEintrag("/a b/$x%"), `Exec="/a b/\$x%%" --url %u`) {
		t.Fatal("Pfad in der Exec-Zeile nicht maskiert")
	}
	ca := pem.EncodeToMemory(&pem.Block{Type: "CERTIFICATE", Bytes: []byte("erfundenes Zertifikat")})
	if err := p.Zertifizierungsstelle(ca); err != nil {
		t.Fatal(err)
	}
	for _, f := range []string{"daten/ca.crt", "usr/local/share/ca-certificates/praxisherz-ca.crt"} {
		if b, _ := os.ReadFile(filepath.Join(wurzel, f)); string(b) != string(ca) {
			t.Fatalf("%s fehlt", f)
		}
	}
	chrome, _ := os.ReadFile(filepath.Join(wurzel, "etc/opt/chrome/policies/managed/praxisherz.json"))
	if !strings.Contains(string(chrome), `"CACertificates":["`+base64.StdEncoding.EncodeToString([]byte("erfundenes Zertifikat"))+`"]`) {
		t.Fatalf("Chrome-Richtlinie falsch: %s", chrome)
	}
	firefox := filepath.Join(wurzel, "etc/firefox/policies/policies.json")
	if b, _ := os.ReadFile(firefox); !strings.Contains(string(b), linuxDaten+"/ca.crt") {
		t.Fatalf("Firefox-Richtlinie falsch: %s", b)
	}
	_ = os.WriteFile(firefox, []byte(`{"policies":{"DisableTelemetry":true}}`), 0o644)
	if err := p.Zertifizierungsstelle(ca); err != nil {
		t.Fatal(err)
	}
	if b, _ := os.ReadFile(firefox); string(b) != `{"policies":{"DisableTelemetry":true}}` {
		t.Fatal("fremde Firefox-Richtlinie überschrieben")
	}
	if p.Zertifizierungsstelle([]byte("kein Zertifikat")) == nil {
		t.Fatal("Unlesbares angenommen")
	}
	// Symbol und Sichtschutz: Autostart für alle Benutzer
	if err := p.Symbol("/opt/praxisherz-agent/praxisherz-starter"); err != nil {
		t.Fatal(err)
	}
	auto, _ := os.ReadFile(filepath.Join(wurzel, "etc/xdg/autostart/praxisherz-symbol.desktop"))
	if !strings.Contains(string(auto), "Exec=\"/opt/praxisherz-agent/praxisherz-starter\" --tray\n") || strings.Contains(string(auto), "MimeType") {
		t.Fatalf("Autostart falsch: %s", auto)
	}
	if g := p.GDTOrdner(); g != filepath.Join(daten, "GDT") {
		t.Fatal(g)
	}
}
