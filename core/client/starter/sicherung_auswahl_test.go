//go:build linux

package main

// Auswahl der Patienten für das Verzeichnis aus testdaten/auswahl.sicherung (auswahl-daten.sql).

import (
	"context"
	"errors"
	"maps"
	"os"
	"reflect"
	"strings"
	"testing"
	"time"
)

func auswahlRechnen(t *testing.T, z *sZuordnung, a *sAuswahl) (*sLieferung, error) {
	t.Helper()
	return verzeichnisRechnen(context.Background(), demoWerkzeug(t), "testdaten/auswahl.sicherung", z, demoStand, nil, a)
}

func TestPatientenAuswahl(t *testing.T) {
	schema, _ := os.ReadFile("../../t2med/verzeichnis.schema.json")
	immer := "1007 1008 1010 1016 1017 1018" // Termin, HZV, Fall im vorigen Quartal; 1016 bis 1018 im Zweifel; der HZV-Vertrag von 1009 (Vertretung) und 1014 (abgelehnt) zählt nicht
	for name, x := range map[string]struct {
		a    sAuswahl
		wer  string // außer den immer Dabeigebliebenen
		ohne float64
	}{
		"mit irgendeiner Ziffer":  {sAuswahl{An: true}, "1001 1002 1003 1004 1005 1009 1012 1013 1015", 3},
		"nur Datum, Grenztag":     {sAuswahl{An: true, Seit: "2024-01-01"}, "1003 1004 1005 1012 1013 1015", 3},
		"Tag davor":               {sAuswahl{An: true, Seit: "2023-12-31"}, "1002 1003 1004 1005 1012 1013 1015", 3},
		"Tag danach":              {sAuswahl{An: true, Seit: "2024-01-02"}, "1004 1005 1012 1013 1015", 3},
		"nur Arzt":                {sAuswahl{An: true, Aerzte: []string{"AB"}}, "1001 1002 1003 1005 1009 1013", 3},
		"beides":                  {sAuswahl{An: true, Seit: "2024-01-01", Aerzte: []string{"AB"}}, "1003 1013", 3},
		"zwei Ärzte und Datum":    {sAuswahl{An: true, Seit: "2024-01-01", Aerzte: []string{"CD", "AB"}}, "1003 1004 1005 1013", 3},
		"ohne gültiges Kürzel":    {sAuswahl{An: true, Aerzte: []string{"-"}}, "1012 1015", 3},
		"Arzt, den es nicht gibt": {sAuswahl{An: true, Aerzte: []string{"XY"}}, "", 3},
		"Datum in der Zukunft":    {sAuswahl{An: true, Seit: "2027-01-01"}, "", 3},
	} {
		l, err := auswahlRechnen(t, demoZuordnung(t), &x.a)
		s, m := lieferungText(t, l, err)
		soll, ist := map[string]any{}, feldJePatient(m, "nachname")
		for _, n := range strings.Fields(x.wer + " " + immer) {
			soll[n] = "Beispiel" + strings.TrimLeft(n[1:], "0")
		}
		if !reflect.DeepEqual(ist, soll) {
			t.Errorf("%s: %v", name, ist)
		}
		k := m["auswahl"].(map[string]any)
		if k["alle"] != 18.0 || k["weg"] != float64(18-len(soll)) || k["ohne"] != x.ohne || k["trotzdem"] != 6.0 || k["termine"] != true || k["seit"] != x.a.Seit || len(k["aerzte"].([]any)) != len(x.a.Aerzte) || m["kuerzel"] != nil {
			t.Errorf("%s: %v", name, k)
		}
		w, _ := jsonWert([]byte(s))
		if err := schemaPruefen(schema, w); err != nil {
			t.Error(name, "Schema:", err)
		}
		if name == "beides" {
			phpPruefer(t, `spl_autoload_register(static function (string $c): void { $f = "core/php/" . substr($c, strlen("Praxisherz\\Core\\")) . ".php"; if (is_file($f)) require $f; });
				$d = Praxisherz\Core\VerzeichnisLieferung::zusammen([Praxisherz\Core\VerzeichnisLieferung::lesen(stream_get_contents(STDIN))]); echo count($d["patienten"]) === 8 ? "gut" : "Zahl";`, s)
		}
	}

	// Nur die Liste: alle Patienten, Kürzel erst ab fünf Patienten, nie ein Name
	l, err := auswahlRechnen(t, demoZuordnung(t), &sAuswahl{Liste: true})
	s, m := lieferungText(t, l, err)
	if !reflect.DeepEqual(m["kuerzel"], []any{map[string]any{"a": "AB", "n": 6.0}}) || m["auswahl"] != nil || len(m["patienten"].([]any)) != 18 || strings.Contains(s, "Mustermann") {
		t.Errorf("Liste: %v %v", m["kuerzel"], m["auswahl"])
	}
	w, _ := jsonWert([]byte(s))
	if err := schemaPruefen(schema, w); err != nil {
		t.Error("Liste, Schema:", err)
	}
	// Ohne Auswahl dasselbe wie bisher
	l, err = auswahlRechnen(t, demoZuordnung(t), nil)
	if _, m = lieferungText(t, l, err); len(m["patienten"].([]any)) != 18 || m["auswahl"] != nil || m["kuerzel"] != nil {
		t.Error("ohne Auswahl")
	}
	// Reihenfolge der Ärzte ändert den Prüfwert nicht, das Datum schon
	wert := func(a sAuswahl) string {
		l, err := auswahlRechnen(t, demoZuordnung(t), &a)
		if err != nil {
			t.Fatal(err)
		}
		return l.ergebnis("2026-4")
	}
	if a := wert(sAuswahl{An: true, Aerzte: []string{"AB", "CD"}}); a != wert(sAuswahl{An: true, Aerzte: []string{"CD", "AB"}}) || a == wert(sAuswahl{An: true, Seit: "2020-01-01", Aerzte: []string{"AB", "CD"}}) {
		t.Error("Prüfwert")
	}
}

func TestPatientenAuswahlGrenzen(t *testing.T) {
	// Unlesbares hält an, sonst gingen mehr Patienten hinaus als gewünscht
	for _, a := range []sAuswahl{{An: true, Seit: "gestern"}, {An: true, Seit: "2024-02-30"}, {An: true, Aerzte: []string{"Erika Mustermann"}}, {An: true, Aerzte: []string{""}}} {
		if _, err := auswahlRechnen(t, demoZuordnung(t), &a); err != sGrenze {
			t.Errorf("%+v: %v", a, err)
		}
	}
	// Ohne Termine in der Zuordnung zählen sie nicht, und die Lieferung sagt es
	z := demoZuordnung(t)
	delete(z.Tabellen, "termin")
	l, err := auswahlRechnen(t, z, &sAuswahl{An: true})
	if _, m := lieferungText(t, l, err); m["auswahl"].(map[string]any)["termine"] != false || feldJePatient(m, "nachname")["1007"] != nil {
		t.Error("ohne Termine")
	}
	// Fehlt eine Tabelle der Leistungen, hält nur die Auswahl an
	z = demoZuordnung(t)
	x := *z.Tabellen["leistung"]
	x.Tabelle = "gibtesnicht"
	z.Tabellen["leistung"] = &x
	if _, err := auswahlRechnen(t, z, &sAuswahl{An: true}); err != sAufbau {
		t.Error("Aufbau:", err)
	}
	if _, err := auswahlRechnen(t, z, nil); err != nil {
		t.Error("ohne Auswahl:", err)
	}
	// Nur nach den Kürzeln gefragt: Das hält das Verzeichnis nicht auf, die Liste ist dann leer
	ohneListe := func(was string) {
		t.Helper()
		l, err := auswahlRechnen(t, z, &sAuswahl{Liste: true})
		if _, m := lieferungText(t, l, err); len(m["patienten"].([]any)) != 18 || !reflect.DeepEqual(m["kuerzel"], []any{}) {
			t.Error(was, m["kuerzel"])
		}
	}
	ohneListe("Tabelle fehlt")
	// Keine einzige Ziffer: Die Zuordnung passt nicht. Nie alle weglassen.
	z = demoZuordnung(t)
	x = *z.Tabellen["leistung"]
	x.Nur = map[string][]string{"code": {"gibtesnicht"}}
	z.Tabellen["leistung"] = &x
	if _, err := auswahlRechnen(t, z, &sAuswahl{An: true}); err == nil {
		t.Error("ohne jede Ziffer geliefert")
	}
	ohneListe("ohne jede Ziffer")
	// Zu viele Fälle ohne mögliches Quartal: Beim Zählen der Kürzel hält auch das nichts auf, eine echte Auswahl schon
	z = demoZuordnung(t)
	y := *z.Tabellen["fall"]
	y.Spalten = maps.Clone(y.Spalten)
	y.Spalten["quartal"] = y.Spalten["beginn"]
	z.Tabellen["fall"] = &y
	min := sFehlMin
	sFehlMin = 3
	defer func() { sFehlMin = min }()
	if _, err := auswahlRechnen(t, z, &sAuswahl{An: true}); !errors.Is(err, sWerte) {
		t.Error("unlesbare Quartale:", err)
	}
	ohneListe("unlesbare Quartale")
}

// Die Wahl kommt mit dem Weg. Geändert liest der Agent dieselbe Sicherung mit der neuen Wahl noch einmal.
func TestPatientenWacheAuswahl(t *testing.T) {
	w, m, uhr, marke, sicherung := patientenWache(t, "verzeichnis")
	gesehen := []string{}
	w.lauf = func(_ context.Context, a sAuftrag) (sAusgabe, error) {
		gesehen = append(gesehen, a.Auswahl.text())
		e := sAusgabe{Ergebnis: "e" + a.Auswahl.text()}
		if a.An != nil {
			e.Pakete = []*sPaket{{Ct: "1"}}
		}
		return e, nil
	}
	sicherung(20)
	marke("m1")
	w.weiter(uhr, 5*time.Minute, 5)
	if m.neu(); !reflect.DeepEqual(gesehen, []string{"", ""}) {
		t.Errorf("ohne Wahl: %q", gesehen)
	}
	gesehen = nil
	marke("m2")
	w.weg.auswahl = &sAuswahl{An: true, Seit: "2024-01-01"}
	w.weiter(uhr, 5*time.Minute, 5)
	soll := `|{"an":true,"seit":"2024-01-01","aerzte":null,"liste":false}`
	if m.neu(); !reflect.DeepEqual(gesehen, []string{soll, soll}) {
		t.Errorf("mit Wahl: %q", gesehen)
	}

	// Passt die Zuordnung für die Auswahl nicht, geht es ohne sie wieder: Der alte Grund gilt nicht mehr
	gut := w.lauf
	w.lauf = func(context.Context, sAuftrag) (sAusgabe, error) { return sAusgabe{Grund: sWerte}, nil }
	marke("m3")
	w.weg.auswahl = &sAuswahl{An: true, Seit: "2025-01-01"}
	w.weiter(uhr, 5*time.Minute, 5)
	if m.neu(); w.stand.Grund != sWerte {
		t.Fatal("Grund", w.stand.Grund)
	}
	w.lauf = gut
	marke("m4")
	w.weiter(uhr, 5*time.Minute, 5)
	if s := m.neu(); !strings.Contains(s, "teil") || w.stand.Grund != "" {
		t.Errorf("wieder alle: %q %q", s, w.stand.Grund)
	}
	// Ein älterer Agent hat die Marke schon abgehakt, ohne die Wahl zu kennen. Nach seiner Aktualisierung liest er von selbst.
	w.weg.auswahl = &sAuswahl{An: true, Seit: "2024-01-01"}
	w.weiter(uhr, 5*time.Minute, 5)
	if s := m.neu(); !strings.Contains(s, "teil") {
		t.Errorf("nach der Aktualisierung: %q", s)
	}
	// Das Zählen der Kürzel ist danach erledigt und liest nicht noch einmal
	marke("m5")
	w.weg.auswahl = &sAuswahl{An: true, Seit: "2024-01-01", Liste: true}
	w.weiter(uhr, 5*time.Minute, 5)
	m.neu()
	w.weg.auswahl = &sAuswahl{An: true, Seit: "2024-01-01"}
	w.weiter(uhr, 5*time.Minute, 5)
	if s := m.neu(); s != "" {
		t.Errorf("nach dem Zählen: %q", s)
	}
}
