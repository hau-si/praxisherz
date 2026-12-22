package main

import (
	"os"
	"path/filepath"
	"strings"
	"testing"
	"time"
)

func testAnruf() *Anruf {
	return &Anruf{Kennung: "a1b2c3d4e5f60718", Titel: "Anruf von +4930123456", Patienten: []AnrufPatient{
		{Text: "Mustermann, Max · geb. 01.02.1960", GDT: "01380006301\r\n"}, {Text: "Mustermann, Erika", GDT: "01380006302\r\n"}}}
}

func TestAnrufGueltig(t *testing.T) {
	if !testAnruf().Gueltig() {
		t.Fatal("gültige Meldung abgelehnt")
	}
	falsch := []func(a *Anruf){
		func(a *Anruf) { a.Kennung = "xyz" },
		func(a *Anruf) { a.Patienten = nil },
		func(a *Anruf) { a.Patienten = append(a.Patienten, a.Patienten...) },
		func(a *Anruf) { a.Patienten[0].Text = "A\nB" },
		func(a *Anruf) { a.Patienten[1].GDT = "ä" },
		func(a *Anruf) { a.Titel = strings.Repeat("x", 121) },
	}
	for i, f := range falsch {
		a := testAnruf()
		f(a)
		if a.Gueltig() {
			t.Errorf("Fall %d angenommen", i)
		}
	}
	var leer *Anruf
	if leer.Gueltig() {
		t.Error("nil angenommen")
	}
}

func TestAnrufAnzeigeUndKlick(t *testing.T) {
	dir := t.TempDir()
	a := &Agent{Ordner: dir, Plattform: &testPlattform{ordner: dir}}
	a.anrufSetzen(testAnruf())
	v, ok := AnrufLesen(dir)
	if !ok || v.Kennung != "a1b2c3d4e5f60718" || len(v.Patienten) != 2 || v.Patienten[1] != "Mustermann, Erika" {
		t.Fatalf("Anzeige: %+v %v", v, ok)
	}
	roh, _ := os.ReadFile(filepath.Join(dir, "anruf.json"))
	if strings.Contains(string(roh), "6301") {
		t.Error("GDT-Satz gehört nicht in die Datei für das Symbol")
	}
	// Klick auf den zweiten Patienten: genau dessen GDT-Satz
	if err := AnrufWahlSchreiben(dir, "a1b2c3d4e5f60718", 1); err != nil {
		t.Fatal(err)
	}
	a.anrufWahl()
	gdt, err := os.ReadFile(filepath.Join(dir, "gdt", "AUFRUFi.gdt"))
	if err != nil || string(gdt) != "01380006302\r\n" || !a.status.AkteOk {
		t.Fatalf("GDT: %q %v", gdt, err)
	}
	if _, err := os.Stat(anrufWahlDatei(dir)); !os.IsNotExist(err) {
		t.Error("Anstoß nicht gelöscht")
	}
	// Anruf vorbei: Anzeige weg, ein später Klick wirkt noch kurz, ein fremder nie
	a.anrufSetzen(nil)
	if _, ok := AnrufLesen(dir); ok {
		t.Error("Anzeige nach dem Anruf nicht entfernt")
	}
	_ = os.Remove(filepath.Join(dir, "gdt", "AUFRUFi.gdt"))
	_ = AnrufWahlSchreiben(dir, "a1b2c3d4e5f60718", 0)
	a.anrufWahl()
	if gdt, _ := os.ReadFile(filepath.Join(dir, "gdt", "AUFRUFi.gdt")); string(gdt) != "01380006301\r\n" {
		t.Errorf("später Klick: %q", gdt)
	}
	_ = os.Remove(filepath.Join(dir, "gdt", "AUFRUFi.gdt"))
	a.anrufEnde = time.Now().Add(-anrufNachlauf - time.Second)
	_ = AnrufWahlSchreiben(dir, "a1b2c3d4e5f60718", 0)
	a.anrufWahl()
	_ = AnrufWahlSchreiben(dir, "ffffffffffffffff", 0)
	a.anrufWahl()
	if _, err := os.Stat(filepath.Join(dir, "gdt", "AUFRUFi.gdt")); !os.IsNotExist(err) {
		t.Error("abgelaufener oder fremder Klick öffnete eine Akte")
	}
	// Ungültige Meldung aus Praxisherz: nichts anzeigen
	b := testAnruf()
	b.Patienten = append(b.Patienten, b.Patienten...)
	a.anrufSetzen(b)
	if _, ok := AnrufLesen(dir); ok {
		t.Error("mehr als drei Patienten angezeigt")
	}
}

func TestAnrufWahlLesen(t *testing.T) {
	dir := t.TempDir()
	_ = os.MkdirAll(filepath.Join(dir, "anstoss"), 0o755)
	for _, roh := range []string{"a1b2c3d4e5f60718 3", "a1b2c3d4e5f60718 -1", "a1b2 0", "a1b2c3d4e5f60718", ""} {
		_ = os.WriteFile(anrufWahlDatei(dir), []byte(roh), 0o644)
		if _, _, ok := anrufWahlLesen(dir); ok {
			t.Errorf("angenommen: %q", roh)
		}
	}
}

// „In Praxisherz öffnen“ im Fenster „Anruf“: nur, wenn der Server es kennt; ohne Patientennummer (kein GDT-Satz) fehlt „In T2med öffnen“.
func TestAnrufTeile(t *testing.T) {
	alt := testAnruf()
	alt.Patienten[1].GDT = ""
	if alt.Gueltig() {
		t.Fatal("älterer Server ohne GDT-Satz")
	}
	knoepfe := func(a AnrufAnzeige) (s string) {
		teile, h := AnrufTeile(a)
		for i, k := range teile {
			if k.X < 0 || k.X+k.W > anrufWeite || k.Y+k.H > h {
				t.Fatalf("außerhalb: %+v", k)
			}
			for _, b := range teile[i+1:] {
				if k.X < b.X+b.W && b.X < k.X+k.W && k.Y < b.Y+b.H && b.Y < k.Y+k.H {
					t.Fatalf("überlappen: %+v %+v", k, b)
				}
			}
			if k.Art == "knopf" {
				s += k.Aktion + strings.Repeat("+", k.Nr) + " "
			}
		}
		return s
	}
	if s := knoepfe(testAnruf().anzeige()); s != "akte akte+ zu " {
		t.Fatal(s)
	}
	neu := testAnruf()
	neu.Praxisherz, neu.Patienten[1].GDT = true, ""
	if !neu.Gueltig() {
		t.Fatal("ohne Patientennummer abgelehnt")
	}
	dir := t.TempDir()
	a := &Agent{Ordner: dir, Plattform: &testPlattform{ordner: dir}}
	a.anrufSetzen(neu)
	v, ok := AnrufLesen(dir)
	if s := knoepfe(v); !ok || s != "akte praxisherz praxisherz+ zu " {
		t.Fatal(s)
	}
	_ = AnrufWahlSchreiben(dir, neu.Kennung, 1)
	a.anrufWahl()
	if _, err := os.Stat(filepath.Join(dir, "gdt", "AUFRUFi.gdt")); !os.IsNotExist(err) {
		t.Fatal("leerer GDT-Satz geschrieben")
	}
}
