package main

import (
	"encoding/json"
	"os"
	"path/filepath"
	"strings"
	"testing"
	"time"
)

// Aufrufe für das Symbol in der Menüleiste (macOS): Zustand als JSON und Anstoß-Dateien für den Agent.
func TestAnsichtJSONUndAnstoss(t *testing.T) {
	ordner := t.TempDir()
	jetzt := time.Unix(1_800_000_000, 0)
	var v struct {
		Farbe     int
		Kopf      string
		Zeilen    []Zeile
		Entfernen []string
		Neustart  bool
	}
	if err := json.Unmarshal([]byte(ansichtJSON(ordner, jetzt)), &v); err != nil || v.Farbe != Rot || v.Kopf != "Agent läuft nicht" {
		t.Fatalf("ohne status.json: %+v %v", v, err)
	}
	s := Status{Zeit: jetzt.Unix(), Verbunden: true, Version: "0.0.1-alt", AltDrucker: []string{"vKasse_Kopie"}, Drucker: []string{"vKasse"}, DruckerOk: true}
	data, _ := json.Marshal(s)
	_ = os.WriteFile(filepath.Join(ordner, "status.json"), data, 0o644)
	_ = json.Unmarshal([]byte(ansichtJSON(ordner, jetzt)), &v)
	if v.Kopf != "verbunden" || !v.Neustart || len(v.Entfernen) != 1 || v.Entfernen[0] != "vKasse_Kopie" {
		t.Fatalf("mit status.json: %+v", v)
	}

	_ = os.MkdirAll(filepath.Join(ordner, "anstoss"), 0o777)
	if err := anstossSchreiben(ordner, []string{"drucker-pruefen", "egal"}); err != nil {
		t.Fatal(err)
	}
	if b, _ := os.ReadFile(filepath.Join(ordner, "anstoss", "drucker-pruefen")); len(b) != 0 {
		t.Fatalf("Prüfen-Anstoß nicht leer: %q", b)
	}
	if err := anstossSchreiben(ordner, []string{"drucker-entfernen", "vKasse_Kopie", "vAlt"}); err != nil {
		t.Fatal(err)
	}
	if b, _ := os.ReadFile(filepath.Join(ordner, "anstoss", "drucker-entfernen")); string(b) != "vKasse_Kopie\nvAlt" {
		t.Fatalf("Entfernen-Anstoß: %q", b)
	}
	for _, falsch := range [][]string{{}, {"beliebig"}, {"drucker-entfernen"}, {"drucker-entfernen", "a/../b"}, {"drucker-entfernen", "a\nb"}} {
		if anstossSchreiben(ordner, falsch) == nil {
			t.Fatalf("angenommen: %q", falsch)
		}
	}
	if !strings.Contains(gdtAnzeige(), "GDT") {
		t.Fatal(gdtAnzeige())
	}
}

// Zweiter Start der geplanten Aufgabe: Läuft ein Agent mit frischem Lebenszeichen, ist das kein Fehler.
func TestAndererAgentLebt(t *testing.T) {
	ordner := t.TempDir()
	jetzt := time.Unix(1_800_000_000, 0)
	if AndererAgentLebt(ordner, jetzt) {
		t.Fatal("ohne status.json")
	}
	schreib := func(s Status) {
		data, _ := json.Marshal(s)
		_ = os.WriteFile(filepath.Join(ordner, "status.json"), data, 0o644)
	}
	schreib(Status{Zeit: jetzt.Unix() - 60})
	if !AndererAgentLebt(ordner, jetzt) {
		t.Fatal("frisches Lebenszeichen")
	}
	schreib(Status{Zeit: jetzt.Unix() - 600})
	if AndererAgentLebt(ordner, jetzt) {
		t.Fatal("altes Lebenszeichen = hängt")
	}
	schreib(Status{Zeit: jetzt.Unix() - 30, WirdAktualisiert: true})
	if !AndererAgentLebt(ordner, jetzt) {
		t.Fatal("lädt gerade (frisches Lebenszeichen während der Aktualisierung)")
	}
	schreib(Status{Zeit: jetzt.Unix() - 600, WirdAktualisiert: true})
	if AndererAgentLebt(ordner, jetzt) {
		t.Fatal("hängt in der Aktualisierung")
	}
}
