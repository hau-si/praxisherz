//go:build linux

package main

// Pins, nächster Termin und Stand der Rechnungen aus der erfundenen Sicherung.

import (
	"context"
	"encoding/json"
	"os"
	"path/filepath"
	"reflect"
	"strings"
	"testing"
	"time"
)

func lieferungText(t *testing.T, l *sLieferung, err error) (string, map[string]any) {
	t.Helper()
	if err != nil {
		t.Fatal(err)
	}
	s := einTeil(t, l)
	var m map[string]any
	if json.Unmarshal([]byte(s), &m) != nil {
		t.Fatal("kein JSON")
	}
	return s, m
}

func feldJePatient(m map[string]any, feld string) map[string]any {
	aus := map[string]any{}
	for _, p := range m["patienten"].([]any) {
		if x := p.(map[string]any); x[feld] != nil {
			aus[x["nr"].(string)] = x[feld]
		}
	}
	return aus
}

func TestPatientenPins(t *testing.T) {
	rechnen := func(wahl *[]string) (string, map[string]any) {
		l, err := verzeichnisRechnen(context.Background(), demoWerkzeug(t), "testdaten/demo.sicherung", demoZuordnung(t), demoStand, wahl, nil)
		return lieferungText(t, l, err)
	}
	if s, _ := rechnen(nil); strings.Contains(s, "pin") || strings.Contains(s, "Stop") {
		t.Error("Pins ohne Frage der Basis")
	}
	stop, vorsorge := pruef16([]byte("STOP")), pruef16([]byte(`k, "2"`))
	s, m := rechnen(&[]string{})
	soll := []any{map[string]any{"k": stop, "name": "Stop", "n": 7.0}}
	if !reflect.DeepEqual(m["pins"], soll) || !reflect.DeepEqual(m["pinwahl"], []any{}) || len(feldJePatient(m, "pin")) != 0 {
		t.Errorf("nichts gewählt: %v %v", m["pins"], m["pinwahl"])
	}
	for _, x := range []string{"Geheim", "Tante", "Vorsorge", "STOP"} { // „Vorsorge“ tragen nur zwei
		if strings.Contains(s, x) {
			t.Errorf("„%s“ steht in der Lieferung", x)
		}
	}
	_, m = rechnen(&[]string{vorsorge, "kein Prüfwert"})
	if ist := feldJePatient(m, "pin"); !reflect.DeepEqual(ist, map[string]any{"1001": true, "1004": true}) || !reflect.DeepEqual(m["pinwahl"], []any{vorsorge}) {
		t.Errorf("gewählt: %v %v", ist, m["pinwahl"])
	}
	z := demoZuordnung(t)
	delete(z.Tabellen, "pin")
	if l, err := verzeichnisRechnen(context.Background(), demoWerkzeug(t), "testdaten/demo.sicherung", z, demoStand, &[]string{stop}, nil); err != nil || l.kopf["pinwahl"] != nil {
		t.Error("ohne Tabelle darf keine Auswahl gelten", err)
	}
	for ein, soll := range map[string]string{`{}`: "", `{a}`: "a", `{a,b}`: "a|b", `{"a,b",c}`: "a,b|c", `{"x\\"y",NULL,"NULL"}`: `x"y|NULL`, `a`: "", `{NULL}`: ""} {
		l := []string{}
		sListe([]byte(ein), func(x string) { l = append(l, x) })
		if ist := strings.Join(l, "|"); ist != soll {
			t.Errorf("%s: %q statt %q", ein, ist, soll)
		}
	}
}

func TestPatientenNaechsterTermin(t *testing.T) {
	roh, _ := os.ReadFile(modulBeispiele + "hinweise-vorgaben.json")
	mit := func(aus string) *hVorgaben {
		s := strings.Replace(string(roh), `"format": 1,`, `"format": 1, "termine": {"aus": [`+aus+`]},`, 1)
		v, err := hinweisVorgabenLesen([]byte(s))
		if err != nil {
			t.Fatal(err)
		}
		schema, _ := os.ReadFile("../../../modules/auswertung/lib/hinweise-vorgaben.schema.json")
		w, _ := jsonWert([]byte(s))
		if err := schemaPruefen(schema, w); err != nil {
			t.Error("Schema:", err)
		}
		return v
	}
	rechnen := func(v *hVorgaben) (string, map[string]any) {
		l, err := hinweiseRechnen(context.Background(), demoWerkzeug(t), "testdaten/demo.sicherung", demoZuordnung(t), v, demoStand)
		return lieferungText(t, l, err)
	}
	notiz := pruef16([]byte("an2"))
	s, m := rechnen(mit(""))
	if ist := feldJePatient(m, "naechster_termin"); !reflect.DeepEqual(ist, map[string]any{"1001": "2027-01-11", "1002": "2026-12-21", "1003": "2027-02-01"}) || m["termine"] != true {
		t.Errorf("%v", ist)
	}
	if a := m["terminarten"].([]any); len(a) != 2 || a[0].(map[string]any)["name"] != "Notiz intern" || a[0].(map[string]any)["k"] != notiz || strings.Contains(s, "Tante") {
		t.Errorf("Terminarten: %v", a)
	}
	_, m = rechnen(mit(`"` + notiz + `"`))
	if ist := feldJePatient(m, "naechster_termin"); ist["1002"] != nil || ist["1001"] != "2027-01-11" {
		t.Errorf("abgewählt: %v", ist)
	}
	if _, err := hinweisVorgabenLesen([]byte(strings.Replace(string(roh), `"format": 1,`, `"format": 1, "termine": {"aus": ["Notiz"]},`, 1))); err == nil {
		t.Error("falsche Kennung angenommen")
	}
	if s, _ = rechnen(demoHinweisVorgaben(t)); strings.Contains(s, "termine") || strings.Contains(s, "naechster") || strings.Contains(s, "Sprechstunde") {
		t.Error("Termine ohne Frage des Moduls")
	}
}

func TestPatientenRechnungen(t *testing.T) {
	l, err := rechnungenRechnen(context.Background(), demoWerkzeug(t), "testdaten/demo.sicherung", demoZuordnung(t), demoStand)
	s, m := lieferungText(t, l, err)
	soll, err := os.ReadFile(modulBeispiele + "rechnungen.json")
	if err != nil {
		t.Fatal(err)
	}
	var x map[string]any
	if json.Unmarshal(soll, &x) != nil || !reflect.DeepEqual(m, x) {
		t.Errorf("%s", s)
	}
	for _, x := range []string{"Erika", "Geheim", "BG-1", "RG-2023", "mr1", "1001", "patient"} {
		if strings.Contains(s, x) {
			t.Errorf("„%s“ steht in der Lieferung", x)
		}
	}
	phpPruefer(t, `spl_autoload_register(static function (string $c): void { $f = "modules/auswertung/src/" . substr($c, strlen("PraxisherzAuswertung\\")) . ".php"; if (is_file($f)) require $f; });
		$d = PraxisherzAuswertung\Rechnungen::lesen(stream_get_contents(STDIN)); echo count($d["rechnungen"]) === 6 ? "gut" : "Zahl";`, s)
	z := demoZuordnung(t)
	z.Tabellen["zahlung"].Aufbau = strings.Repeat("0", 64)
	if _, err := rechnungenRechnen(context.Background(), demoWerkzeug(t), "testdaten/demo.sicherung", z, demoStand); err != sAufbau {
		t.Error("geänderte Tabelle:", err)
	}
}

// Ohne Vorgaben: erst rechnen, nur bei einer Änderung fragen; eine neue Auswahl der Pins (neue Marke) liest sofort neu.
func TestPatientenWacheRechnungen(t *testing.T) {
	w, m, uhr, marke, sicherung := patientenWache(t, "rechnungen")
	ergebnis := "e1"
	w.lauf = func(_ context.Context, a sAuftrag) (sAusgabe, error) {
		if a.Lieferung != "rechnungen" || a.Pins != nil {
			t.Errorf("Auftrag: %+v", a)
		}
		e := sAusgabe{Ergebnis: ergebnis}
		if a.An != nil {
			e.Pakete = []*sPaket{{}}
		}
		return e, nil
	}
	marke("m1")
	w.weiter(uhr, 5*time.Minute, 20)
	if ist := m.neu(); ist != "bereit,teil 1/1" {
		t.Error(ist)
	}
	sicherung(21)
	w.weiter(uhr, 5*time.Minute, 20)
	if ist := m.neu(); ist != "" {
		t.Error("Gleiches:", ist)
	}
	log, _ := os.ReadFile(filepath.Join(w.ordner, "starter.log"))
	if !strings.Contains(string(log), "Stand der Rechnungen an Praxisherz geschickt") {
		t.Errorf("Protokoll: %s", log)
	}
	w, m, uhr, marke, _ = patientenWache(t, "verzeichnis")
	pins := []string{"0123456789abcdef"}
	w.lauf = func(_ context.Context, a sAuftrag) (sAusgabe, error) {
		if a.Pins == nil || !reflect.DeepEqual(*a.Pins, pins) {
			t.Errorf("Pins: %+v", a.Pins)
		}
		return sAusgabe{Ergebnis: "e", Pakete: []*sPaket{{}}}, nil
	}
	marke("m1")
	w.weg.pins = &pins
	w.weiter(uhr, 5*time.Minute, 20)
	if ist := m.neu(); ist != "bereit,teil 1/1" {
		t.Error("Pins:", ist)
	}
	z := demoZuordnung(t)
	if s := sWarnung(z); !strings.Contains(s, "- RECHNUNGEN") || !strings.Contains(s, "Pins") {
		t.Error("Warnung")
	}
	z.Erlaubt = []string{"summen"}
	if strings.Contains(sWarnung(z), "RECHNUNGEN") {
		t.Error("Warnung nennt Unerlaubtes")
	}
}
