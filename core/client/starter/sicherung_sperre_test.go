//go:build linux

package main

// Dienst und Administrator gleichzeitig, und Abbrüche mitten im Einspielen. Nur die erfundene Zuordnung aus testdaten.

import (
	"errors"
	"os"
	"path/filepath"
	"strings"
	"testing"
	"time"
)

func demoAltNeu(t *testing.T) (string, string) {
	t.Helper()
	roh, err := os.ReadFile("testdaten/zuordnung-demo.json")
	if err != nil {
		t.Fatal(err)
	}
	return string(roh), strings.Replace(string(roh), "2026-12-26", "2027-01-15", 1)
}

// Schalter 1 während des Ladens ausgeschaltet: Das Geladene wird verworfen, danach wartet die Fassung auf Bestätigung
func TestAgentAusgeschaltetBeimLaden(t *testing.T) {
	f := neuesAgentNeuFeld(t)
	_, _ = f.umschalten("ja\nnein\n")
	f.beimHolen = func() { _, _ = f.umschalten("ja\nnein\n") }
	if f.schritt(t) != nil || f.laeuft() != "altes Programm" || f.geladen != 1 || !strings.Contains(f.a.status.AktualisierungFehler, "brauchen hier jetzt eine Bestätigung") {
		t.Fatal(f.laeuft(), f.geladen, f.a.status.AktualisierungFehler)
	}
	if neu, _ := filepath.Glob(filepath.Join(f.dir, "praxisherz-starter.*")); len(neu) != 0 {
		t.Error("liegt noch da:", neu)
	}
	f.beimHolen = nil
	if f.schritt(t) != nil || f.a.status.AgentNeu == nil || f.geladen != 1 {
		t.Error("wartet nicht auf Bestätigung", f.a.status)
	}
	// Einzeln bestätigt gilt auch ohne Schalter
	if _, ende := f.befehl("ja\n"); ende != 0 {
		t.Fatal("nicht bestätigt")
	}
	if err := f.schritt(t); !errors.Is(err, errNeustart) || f.laeuft() != "neues Programm" {
		t.Error(err, f.laeuft())
	}
}

func TestSperreDienstUndAdministrator(t *testing.T) {
	k := testHersteller(t)
	alt, neu := demoAltNeu(t)
	f := neuesAgentNeuFeld(t)
	f.anbieten(version, "")
	f.eingespieltMit(t, alt, 3)
	_, _ = f.umschalten("nein\nja\n")
	f.zuordnungDa(k, neu, 4)
	// Solange ein Befehl am Rechner läuft, fasst der Dienst nichts an und meldet auch keinen Fehler
	_ = mitSperre(f.dir, 0, func() error {
		if _ = f.schritt(t); !f.istEingespielt(alt) || f.a.geladen.auto != "" || strings.Contains(f.log(), "ließ sich nicht") {
			t.Error("trotz Sperre", f.a.geladen.auto, f.log())
		}
		if err := mitSperre(f.dir, 60*time.Millisecond, func() error { return nil }); !errors.Is(err, errSperre) {
			t.Error("zweite Sperre:", err)
		}
		return allesEntfernen(f.dir) // --sicherung-aus genau dazwischen, der Dienst hat das Paket noch im Kopf
	})
	f.a.zuordnungAutomatisch(time.Now())
	if _ = f.schritt(t); zuordnungDa(f.dir) || schalterLaden(f.dir) != (sSchalter{}) {
		t.Fatal("wieder da")
	}
	// Umgeschaltet, während jemand anderes entfernt: Die Schalter bleiben nicht liegen
	f.eingespieltMit(t, alt, 3)
	if _, err := automatikDialog(f.dir, func(string, bool) bool { _ = sicherungAus(f.dir); return true }); err == nil || schalterLaden(f.dir) != (sSchalter{}) {
		t.Error("Schalter ohne Zuordnung an", err)
	}
	// Zuordnung ausgetauscht, während das Fenster offen war: nicht mehr das, was gezeigt wurde
	f.eingespieltMit(t, alt, 3)
	_ = os.WriteFile(filepath.Join(f.dir, "client.json"), []byte("{}"), 0o600)
	roh, z, err := zuordnungOeffnen("testdaten/zuordnung-demo.json")
	if err != nil {
		t.Fatal(err)
	}
	v := vorschlagMit(f.dir, roh, z)
	f.eingespieltMit(t, neu, 4)
	if _, err := v.uebernehmen(time.Now()); err == nil || !f.istEingespielt(neu) {
		t.Error("alte Anzeige übernommen", err)
	}
}

// Die Nummer stimmt, egal an welcher Stelle das Einspielen abbricht
func TestNummerBeiAbbruch(t *testing.T) {
	k := testHersteller(t)
	alt, neu := demoAltNeu(t)
	f := neuesAgentNeuFeld(t)
	f.anbieten(version, "")
	f.eingespieltMit(t, alt, 3)
	_, _ = f.umschalten("nein\nja\n")
	f.zuordnungDa(k, neu, 4)
	stoert := filepath.Join(f.dir, sDateiNummer+".tmp")
	_ = os.MkdirAll(filepath.Join(stoert, "x"), 0o700) // Nummer lässt sich nicht schreiben
	if _ = f.schritt(t); !f.istEingespielt(alt) || f.a.geladen.auto != "fehler" {
		t.Fatal("ohne Nummer eingespielt", f.a.geladen.auto)
	}
	if _, n := eingespielt(f.dir); n != 3 {
		t.Error("bisherige Nummer weg:", n)
	}
	_ = os.Remove(filepath.Join(stoert, "x"))
	_ = os.Remove(stoert)
	p, err := geladenBereit(f.dir)
	if err != nil || p == nil {
		t.Fatal(err)
	}
	// Strom weg nach dem Merken, vor dem Tausch: die bisherige Nummer gilt weiter
	if mitNummer(f.dir, p, func() error { return errors.New("aus") }) == nil {
		t.Fatal("kein Fehler")
	}
	if _, n := eingespielt(f.dir); n != 3 {
		t.Error("nach Abbruch:", n)
	}
	// Strom weg direkt nach dem Tausch: die neue Nummer gilt schon
	_ = os.WriteFile(filepath.Join(f.dir, sDateiZuordnung), []byte(neu), 0o600)
	if _, n := eingespielt(f.dir); n != 4 {
		t.Error("nach dem Tausch:", n)
	}
	// Sauber eingespielt zählt die bisherige nicht mehr: Holt sie jemand von Hand zurück, fragt der Agent wieder
	f.eingespieltMit(t, alt, 3)
	f.a.geladen.autoZeit = time.Time{}
	if _ = f.schritt(t); !f.istEingespielt(neu) {
		t.Fatal(f.log())
	}
	_ = os.WriteFile(filepath.Join(f.dir, sDateiZuordnung), []byte(alt), 0o600)
	if _, n := eingespielt(f.dir); n != 0 {
		t.Error("von Hand zurückgeholt:", n)
	}
}
