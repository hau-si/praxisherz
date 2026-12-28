package main

import (
	"strings"
	"testing"
	"time"
)

// Sichtschutz für die Skripte (macOS, Linux): Ansicht aus sichtschutz.json, Eingabe des zweiten Wegs.
func TestSchutzAnsicht(t *testing.T) {
	ordner := t.TempDir()
	jetzt := time.Date(2026, 12, 19, 14, 5, 0, 0, time.Local)
	if a := schutzAnsicht(ordner, jetzt); a.An || a.Uhr != "" {
		t.Fatalf("ohne Datei kein Sichtschutz: %+v", a)
	}
	v := &SchutzVorgabe{Aussehen: "c", Marke: strings.Repeat("ab", 16), Praxis: "Praxis Dr. med. Erika Beispiel", Knoepfe: true, Stempel: true}
	if err := sichtschutzSchreiben(ordner, v, "Empfang 1", jetzt); err != nil {
		t.Fatal(err)
	}
	a := schutzAnsicht(ordner, jetzt)
	if !a.An || a.Seit != jetzt.Unix() || a.Aussehen != "c" || a.Uhr != "14:05" || a.Datum != "Samstag, 19. Dezember" || a.Kopf != "Praxis Dr. med. Erika Beispiel" ||
		!a.Anmelden || !a.Stempel || !a.Knoepfe || len(a.Kacheln) != 4 || a.Kacheln[0].ID != "pause" {
		t.Fatalf("Ansicht falsch: %+v", a)
	}
	// Ohne Marke kann der Server weder Passwort noch Stempeln annehmen.
	v.Marke = "x"
	_ = sichtschutzSchreiben(ordner, v, "Empfang 1", jetzt)
	if a := schutzAnsicht(ordner, jetzt); !a.An || a.Anmelden || a.Stempel || !a.Knoepfe || len(a.Kacheln) != 2 {
		t.Fatalf("ohne Marke: %+v", a)
	}
	_ = sichtschutzSchreiben(ordner, nil, "", jetzt)
	if schutzAnsicht(ordner, jetzt).An {
		t.Fatal("weggenommen, aber noch an")
	}
}

func TestSchutzAnmeldenLesen(t *testing.T) {
	name, pw, err := schutzAnmeldenLesen(strings.NewReader(" anna \r\nGeheim mit Leerzeichen \n"))
	if err != nil || name != "anna" || pw != "Geheim mit Leerzeichen " {
		t.Fatalf("%q %q %v", name, pw, err)
	}
	for _, falsch := range []string{"", "anna\n", "\nx\n", strings.Repeat("a", 61) + "\nx\n", "anna\n" + strings.Repeat("p", 201) + "\n"} {
		if _, _, err := schutzAnmeldenLesen(strings.NewReader(falsch)); err == nil {
			t.Fatalf("angenommen: %q", falsch)
		}
	}
	if sitzungBefehl("unsinn") == nil {
		t.Fatal("unbekannter Befehl angenommen")
	}
}
