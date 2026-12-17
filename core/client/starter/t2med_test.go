package main

import (
	"os"
	"path/filepath"
	"strings"
	"testing"
	"time"
)

func t2medTestVorgabe(jetzt time.Time) *T2medVorgabe {
	return &T2medVorgabe{Benutzer: "cbeispiel", Passwort: "T2-Geheim-42", Titel: "T2med Anmeldung", Programm: "javaw.exe", Bis: jetzt.Add(time.Hour).Unix()}
}

func TestT2medDateiOhneGeheimnisse(t *testing.T) {
	ordner := t.TempDir()
	jetzt := time.Now()
	if err := t2medFensterSchreiben(ordner, t2medTestVorgabe(jetzt), 7); err != nil {
		t.Fatal(err)
	}
	b, _ := os.ReadFile(filepath.Join(ordner, t2medDatei))
	if strings.Contains(string(b), "cbeispiel") || strings.Contains(string(b), "T2-Geheim") {
		t.Fatalf("Geheimnis in der Datei: %s", b)
	}
	f := T2medFensterLesen(ordner, jetzt)
	if !f.An || f.Nr != 7 || f.Titel != "T2med Anmeldung" || f.Programm != "javaw.exe" {
		t.Fatalf("gelesen: %+v", f)
	}
	if T2medFensterLesen(ordner, jetzt.Add(2*time.Hour)).An {
		t.Fatal("abgelaufen gilt nicht")
	}
	_ = t2medFensterSchreiben(ordner, nil, 8)
	if T2medFensterLesen(ordner, jetzt).An {
		t.Fatal("weg ist weg")
	}
	_ = os.WriteFile(filepath.Join(ordner, t2medDatei), []byte("kaputt"), 0o644)
	if T2medFensterLesen(ordner, jetzt).An {
		t.Fatal("kaputte Datei = nichts")
	}
}

func TestT2medFensterErkennen(t *testing.T) {
	f := T2medFenster{An: true, Nr: 1, Titel: "T2med Anmeldung", Programm: "javaw.exe"}
	faelle := []struct {
		titel, pfad string
		ok          bool
	}{
		{"T2med Anmeldung", `C:\Program Files\T2med\jre\bin\javaw.exe`, true},
		{"t2med anmeldung – Praxis", `C:\x\JAVAW.EXE`, true},
		{"T2med – Patient Mustermann", `C:\x\javaw.exe`, false},
		{"T2med Anmeldung", `C:\Windows\notepad.exe`, false},
		{"", `C:\x\javaw.exe`, false},
	}
	for _, c := range faelle {
		if t2medPasst(f, c.titel, c.pfad) != c.ok {
			t.Errorf("%q %q: erwartet %v", c.titel, c.pfad, c.ok)
		}
	}
	f.Programm = ""
	if !t2medPasst(f, "Anmeldung bei T2med Anmeldung", `C:\egal.exe`) {
		t.Error("ohne Programm zählt nur der Titel")
	}
	if t2medPasst(T2medFenster{Titel: "T2med Anmeldung"}, "T2med Anmeldung", "") {
		t.Error("nicht an = nie")
	}
}

func TestT2medAblageGrenzen(t *testing.T) {
	jetzt := time.Now()
	var a T2medAblage
	if _, ok := a.Abgeben(jetzt); ok {
		t.Fatal("leer gibt nichts")
	}
	nr := a.Setzen(t2medTestVorgabe(jetzt), jetzt)
	b, ok := a.Abgeben(jetzt)
	be, pw, n, ok2 := t2medDaten(b)
	if !ok || !ok2 || be != "cbeispiel" || pw != "T2-Geheim-42" || n != nr || strings.Contains(string(b), "javaw") {
		t.Fatalf("Abgabe: %s", b)
	}
	if _, ok := a.Abgeben(jetzt.Add(time.Second)); ok {
		t.Fatal("Abstand nicht eingehalten")
	}
	a.Abgeben(jetzt.Add(11 * time.Second))
	a.Abgeben(jetzt.Add(22 * time.Second))
	if _, ok := a.Abgeben(jetzt.Add(33 * time.Second)); ok {
		t.Fatal("höchstens drei Abgaben je Auflegen")
	}
	// neues Auflegen: neue Nummer, wieder drei
	nr2 := a.Setzen(t2medTestVorgabe(jetzt), jetzt)
	if nr2 == nr {
		t.Fatal("neue Nummer je Auflegen")
	}
	if _, ok := a.Abgeben(jetzt.Add(40 * time.Second)); !ok {
		t.Fatal("nach neuem Auflegen wieder möglich")
	}
	a.Setzen(nil, jetzt)
	if a.Bereit(jetzt) {
		t.Fatal("Abnehmen leert")
	}
	// abgelaufen, unvollständig oder mit Steuerzeichen: nicht annehmen
	for _, v := range []*T2medVorgabe{
		{Benutzer: "a", Passwort: "b", Titel: "T2med", Bis: jetzt.Add(-time.Second).Unix()},
		{Benutzer: "a", Passwort: "b\nc", Titel: "T2med", Bis: jetzt.Add(time.Hour).Unix()},
		{Benutzer: "", Passwort: "b", Titel: "T2med", Bis: jetzt.Add(time.Hour).Unix()},
		{Benutzer: "a", Passwort: "b", Titel: "T2", Bis: jetzt.Add(time.Hour).Unix()},
	} {
		a.Setzen(v, jetzt)
		if a.Bereit(jetzt) {
			t.Errorf("angenommen: %+v", *v)
		}
	}
}

func TestT2medTipperNurEinmalJeFenster(t *testing.T) {
	var tp T2medTipper
	f := T2medFenster{An: true, Nr: 3, Titel: "T2med Anmeldung"}
	if !tp.Soll(f, 0x10, "T2med Anmeldung", "") {
		t.Fatal("soll tippen")
	}
	tp.Erledigt(3, 0x10, time.Now())
	if tp.Soll(f, 0x10, "T2med Anmeldung", "") {
		t.Fatal("dasselbe Fenster nicht zweimal")
	}
	if !tp.Soll(f, 0x11, "T2med Anmeldung", "") {
		t.Fatal("neues Fenster darf")
	}
	f.Nr = 4
	if !tp.Soll(f, 0x10, "T2med Anmeldung", "") {
		t.Fatal("nach neuem Auflegen darf es wieder")
	}
	if tp.Soll(f, 0, "T2med Anmeldung", "") {
		t.Fatal("kein Fenster")
	}
	folge := t2medFolge("u", "p")
	if len(folge) != 6 || folge[1].Text != "u" || folge[4].Text != "p" || folge[5].Taste != "enter" {
		t.Fatalf("Folge: %+v", folge)
	}
}

func TestT2medMitDerKarte(t *testing.T) {
	// Anerkannte Karte mit Daten: übergeben; abgenommen: weg; nicht anerkannt: nie. Nichts davon im Protokoll.
	l := &testLeser{antwort: map[string]string{"ffca000000": "041122334455669000"}}
	jetzt := time.Now()
	antwort := KartenAntwort{Fertig: true, Ok: true, Meldung: "Carla", T2med: t2medTestVorgabe(jetzt)}
	server := func(a KartenAnfrage) (KartenAntwort, error) {
		if a.Ereignis == "aufgelegt" {
			return KartenAntwort{Vorgang: "v1", Apdus: []string{"ffca000000"}}, nil
		}
		if a.Ereignis == "entfernt" {
			return KartenAntwort{Fertig: true, Ok: true}, nil
		}
		return antwort, nil
	}
	var gesetzt []*T2medVorgabe
	var log strings.Builder
	gesperrt := 0
	k := waechter(l, server, &gesperrt)
	k.T2med = func(v *T2medVorgabe) { gesetzt = append(gesetzt, v) }
	k.Protokoll = func(f string, args ...any) {
		log.WriteString(f)
		for _, a := range args {
			if s, ok := a.(string); ok {
				log.WriteString(s)
			}
		}
	}
	l.staende = []Leserstand{{Name: "PICC", ATR: testATR, Karte: true}}
	k.Schritt()
	if len(gesetzt) != 1 || gesetzt[0] == nil || gesetzt[0].Passwort != "T2-Geheim-42" {
		t.Fatalf("nicht übergeben: %+v", gesetzt)
	}
	l.staende = nil
	k.Schritt()
	k.Schritt()
	if gesetzt[len(gesetzt)-1] != nil {
		t.Fatal("Abnehmen muss die Daten wegnehmen")
	}
	antwort.Ok = false
	l.staende = []Leserstand{{Name: "PICC", ATR: testATR, Karte: true}}
	k.Schritt()
	if gesetzt[len(gesetzt)-1] != nil {
		t.Fatal("nicht anerkannte Karte: nie Daten")
	}
	if strings.Contains(log.String(), "T2-Geheim") || strings.Contains(log.String(), "cbeispiel") {
		t.Fatal("Geheimnis im Protokoll")
	}
}
