package main

import (
	"encoding/json"
	"testing"
)

func TestSollLeereZuordnungAlsListe(t *testing.T) {
	var s Soll
	if err := json.Unmarshal([]byte(`{"programme":[],"kontexte":{"praxisherz-kasse":"/starter/kasse"}}`), &s); err != nil {
		t.Fatal(err)
	}
	if len(s.Programme) != 0 || s.Kontexte["praxisherz-kasse"] != "/starter/kasse" {
		t.Fatalf("falsch gelesen: %#v", s)
	}
	if err := json.Unmarshal([]byte(`{"programme":{"a.exe":"x"},"kontexte":[]}`), &s); err != nil || s.Programme["a.exe"] != "x" || len(s.Kontexte) != 0 {
		t.Fatalf("falsch gelesen: %v %#v", err, s)
	}
	if err := json.Unmarshal([]byte(`{"programme":["a"]}`), &s); err == nil {
		t.Fatal("Liste mit Inhalt muss abgelehnt werden")
	}
}
