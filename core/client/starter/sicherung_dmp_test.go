//go:build linux

package main

import (
	"context"
	"encoding/json"
	"net/http"
	"net/http/httptest"
	"os"
	"os/exec"
	"path/filepath"
	"reflect"
	"strings"
	"testing"
)

const dmpFristen = `"dmp":{"fristen":[{"id":"frueh","monat":2,"tag":20},{"id":"puenktlich","tage":10},{"id":"korrektur","tage":52}],"zaehlt":{"erst":"korrektur","folge":"korrektur"}}`

// dmpWerkzeug: die erfundene Sicherung, dazu eine Tabelle „bogen“ mit diesen Zeilen (leer = ohne diese Tabelle)
func dmpWerkzeug(t *testing.T, zeilen string) string {
	t.Helper()
	echt, dir := demoWerkzeug(t), t.TempDir()
	skript := "#!/bin/sh\nexec " + echt + " \"$@\"\n"
	if zeilen != "" {
		inhalt := "COPY demo.bogen (person, sorte, wann, neu, zeitraum, raus) FROM stdin;\n" + zeilen + "\\.\n"
		if err := os.WriteFile(filepath.Join(dir, "bogen"), []byte(inhalt), 0o600); err != nil {
			t.Fatal(err)
		}
		skript = "#!/bin/sh\ncase \"$*\" in\n*--table=bogen*) exec cat " + dir + "/bogen;;\n*--list*) echo '9998; 0 9998 TABLE DATA demo bogen x';;\nesac\nexec " + echt + " \"$@\"\n"
	}
	p := filepath.Join(dir, "lesen")
	if err := os.WriteFile(p, []byte(skript), 0o700); err != nil {
		t.Fatal(err)
	}
	return p
}

func dmpZuordnung(t *testing.T, mehr string) *sZuordnung {
	t.Helper()
	z := demoZuordnung(t, `"tabelle": "programm"`, `"tabelle": "bogen"`, `"spalten": {"patient": "gast", "programm": "sorte", "zeit": "wann"}`,
		`"spalten": {"patient": "person", "programm": "sorte", "zeit": "wann"`+mehr+`}`, `"4a25fda354963600ab0dfe411c5ecc5eb997aaecdb02e192992dd4471b99f3f8"`,
		`"`+hashText("person,sorte,wann,neu,zeitraum,raus")+`"`)
	return z
}

func dmpVorgaben(t *testing.T, dazu string) *sVorgaben {
	t.Helper()
	v, err := vorgabenLesen([]byte(`{"format":1,"quartale":["2026-3","2026-4"],"gruppen":[]` + dazu + `}`))
	if err != nil {
		t.Fatal(err)
	}
	return v
}

func dmpRechnen(t *testing.T, zeilen string, z *sZuordnung, v *sVorgaben) (map[string]string, []byte) {
	t.Helper()
	roh, err := summenRechnen(context.Background(), dmpWerkzeug(t, zeilen), "testdaten/demo.sicherung", z, v, demoStand) // 20.12.2026
	if err != nil {
		t.Fatal(err)
	}
	var e struct {
		Quartale []struct {
			Q   string          `json:"q"`
			Dmp json.RawMessage `json:"dmp"`
		} `json:"quartale"`
	}
	if err := json.Unmarshal(roh, &e); err != nil {
		t.Fatal(err)
	}
	aus := map[string]string{}
	for _, q := range e.Quartale {
		if q.Dmp != nil {
			aus[q.Q] = string(q.Dmp)
		}
	}
	return aus, roh
}

const dmpAlle = `, "erst": "neu", "quartal": "zeitraum", "versand": "raus"`

func dmpZeile(s ...string) string { return strings.Join(s, "\t") + "\n" }

// Quartalszahl der Demo: Jahr × 10 + Quartal; Programm 1 = khk, 2 = copd, alles andere unbekannt
var dmpDaten = dmpZeile("p1", "1", "2026-02-10 09:00:00+00", "t", "20261", "2026-02-11 09:00:00+00") +
	dmpZeile("p1", "1", "2026-05-10 09:00:00+00", "f", "20262", "2026-05-11 09:00:00+00") +
	dmpZeile("p1", "1", "2026-08-10 09:00:00+00", "f", "20263", "2026-08-20 21:30:00+00") + // 20.08. deutscher Zeit: gerade noch früh
	dmpZeile("p1", "1", "2026-11-10 09:00:00+00", "f", "20264", `\N`) + // doppelt, die verschickte zählt
	dmpZeile("p1", "1", "2026-11-12 09:00:00+00", "f", "20264", "2026-11-20 23:30:00+00") + // 21.11. deutscher Zeit: nicht mehr früh
	dmpZeile("p2", "1", "2026-07-01 09:00:00+00", "f", "20263", "2026-10-10 09:00:00+00") + // letzter Tag der zehn
	dmpZeile("p2", "1", "2026-10-02 09:00:00+00", "f", "20264", "2026-10-03 09:00:00+00") +
	dmpZeile("p2", "1", "2026-10-02 09:00:00+00", "t", "20264", `\N`) + // Erstdokumentation gewinnt, auch unverschickt
	dmpZeile("p3", "1", "2026-10-05 09:00:00+00", "f", "20263", "2026-10-11 09:00:00+00") + // Quartal weicht vom Tag ab; einen Tag zu spät
	dmpZeile("p4", "1", "2025-03-01 09:00:00+00", "t", `\N`, `\N`) +
	dmpZeile("p4", "1", "2026-09-30 22:30:00+00", "f", `\N`, "2026-01-01 09:00:00+00") + // ohne Quartal: 1.10. deutscher Zeit; Export vor dem Quartal
	dmpZeile("p5", "1", "2026-11-01 09:00:00+00", `\N`, "20264", `\N`) + // Art unbekannt
	dmpZeile("p6", "1", "1899-12-30 09:00:00+00", "f", "20264", `\N`) + dmpZeile("p6", "1", "2027-02-01 09:00:00+00", "f", `\N`, `\N`) + // das Quartal gilt auch bei unmöglicher Zeit; ohne Quartal fällt die Zeile weg
	dmpZeile("p6", "1", "2026-12-01 09:00:00+00", "f", "20271", `\N`) + // künftiges Quartal
	dmpZeile("p7", "2", "2026-11-01 09:00:00+00", "f", "20264", "2026-11-20 09:00:00+00") + dmpZeile("p7", "2", "2026-05-01 09:00:00+00", "t", "20262", `\N`) +
	dmpZeile("p7", "77", "2026-11-01 09:00:00+00", "t", "20264", "2026-11-02 09:00:00+00") + dmpZeile("p7", "78", "2026-11-01 09:00:00+00", "f", "20264", "unlesbar")

func TestSicherungDmp(t *testing.T) {
	ist, roh := dmpRechnen(t, dmpDaten, dmpZuordnung(t, dmpAlle), dmpVorgaben(t, ","+dmpFristen))
	soll := map[string]string{
		"2026-3": `[{"p":"khk","erst":0,"folge":3,"unklar":0,"abstand":{"1":1,"2":0,"3":0,"4":0,"keine":2,"mehr":0},"beide_davor":1,"abstand_versandt":{"1":1,"2":0,"3":0,"4":0,"keine":2,"mehr":0},"nicht_versandt":0,"nicht_versandt_erst":0,"versand_unklar":0,` +
			`"fristen":[{"id":"frueh","erst":0,"folge":1},{"id":"puenktlich","erst":0,"folge":2},{"id":"korrektur","erst":0,"folge":3}]}]`,
		"2026-4": `[{"p":"khk","erst":1,"folge":3,"unklar":1,"abstand":{"1":1,"2":0,"3":0,"4":0,"keine":1,"mehr":1},"beide_davor":1,"abstand_versandt":{"1":1,"2":0,"3":0,"4":0,"keine":1,"mehr":1},"nicht_versandt":2,"nicht_versandt_erst":1,"versand_unklar":1,` +
			`"fristen":[{"id":"frueh","erst":0,"folge":0},{"id":"puenktlich","erst":0,"folge":1},{"id":"korrektur","erst":0,"folge":1}]},` +
			`{"p":"copd","erst":0,"folge":1,"unklar":0,"abstand":{"1":0,"2":1,"3":0,"4":0,"keine":0,"mehr":0},"beide_davor":0,"abstand_versandt":{"1":0,"2":0,"3":1,"4":0,"keine":0,"mehr":0},"nicht_versandt":0,"nicht_versandt_erst":0,"versand_unklar":0,` +
			`"fristen":[{"id":"frueh","erst":0,"folge":1},{"id":"puenktlich","erst":0,"folge":1},{"id":"korrektur","erst":0,"folge":1}]},` +
			`{"p":"andere","erst":1,"folge":1,"unklar":0,"abstand":{"1":0,"2":0,"3":0,"4":0,"keine":1,"mehr":0},"beide_davor":0,"abstand_versandt":{"1":0,"2":0,"3":0,"4":0,"keine":1,"mehr":0},"nicht_versandt":0,"nicht_versandt_erst":0,"versand_unklar":1,` +
			`"fristen":[{"id":"frueh","erst":1,"folge":0},{"id":"puenktlich","erst":1,"folge":0},{"id":"korrektur","erst":1,"folge":0}]}]`}
	for q, s := range soll {
		if ist[q] != s {
			t.Errorf("%s:\n%s\nstatt\n%s", q, ist[q], s)
		}
	}
	if _, err := exec.LookPath("php"); err == nil { // dieselbe Prüfung wie im Modul
		cmd := exec.Command("php", "-r", `require $argv[1] . "/src/bootstrap.php"; PraxisherzAuswertung\Lieferung::lesen(stream_get_contents(STDIN)); echo "gut";`, "../../../modules/auswertung")
		cmd.Stdin = strings.NewReader(string(roh))
		if aus, err := cmd.CombinedOutput(); err != nil || !strings.HasSuffix(string(aus), "gut") {
			t.Errorf("Modul lehnt ab: %s", aus)
		}
	}
	// ohne die Spalten für Quartal und Export: das Quartal des Tages, kein Wort über den Versand
	ist, _ = dmpRechnen(t, dmpDaten, dmpZuordnung(t, `, "erst": "neu"`), dmpVorgaben(t, ","+dmpFristen))
	if !strings.HasPrefix(ist["2026-3"], `[{"p":"khk","erst":0,"folge":2,`) || !strings.Contains(ist["2026-4"], `[{"p":"khk","erst":1,"folge":4,`) || strings.Contains(ist["2026-4"], "versand") || strings.Contains(ist["2026-4"], "fristen") {
		t.Errorf("ohne Quartal und Export: %v", ist)
	}
	// keine Zeilen: gelesen und wirklich keine
	if ist, _ = dmpRechnen(t, dmpZeile("p1", "1", "2020-02-10 09:00:00+00", "t", "20201", `\N`), dmpZuordnung(t, dmpAlle), dmpVorgaben(t, `,"dmp":{"fristen":[]}`)); ist["2026-3"] != "[]" || ist["2026-4"] != "[]" {
		t.Errorf("nichts dokumentiert: %v", ist)
	}
}

// Für die Kasse fehlt, was nie verschickt wurde: Dann ist die Pause länger, als die Dokumentationen in T2med aussehen.
func TestSicherungDmpKontinuitaet(t *testing.T) {
	z := func(wer, tag, erst, q, raus string) string {
		return dmpZeile(wer, "1", tag+" 09:00:00+00", erst, q, raus)
	}
	raus := func(tag string) string { return tag + " 09:00:00+00" }
	v := func(q1, q2, q3 string) string {
		return z("p1", "2026-02-10", "t", "20261", q1) + z("p1", "2026-05-10", "f", "20262", q2) + z("p1", "2026-08-10", "f", "20263", q3) + z("p1", "2026-11-10", "f", "20264", raus("2026-11-11"))
	}
	nie := `\N`
	for name, x := range map[string]struct{ zeilen, soll string }{
		"alle verschickt":              {v(raus("2026-02-11"), raus("2026-05-11"), raus("2026-08-11")), "1"},
		"zwei nie verschickt":          {v(raus("2026-02-11"), nie, nie), "3"},
		"zwei zu spät":                 {v(raus("2026-02-11"), raus("2026-08-22"), raus("2026-11-22")), "3"},
		"am letzten Tag":               {v(raus("2026-02-11"), raus("2026-08-21"), nie), "2"},
		"keine kam an":                 {v(nie, nie, nie), "4"},
		"nur die vorige, nie raus":     {z("p1", "2026-08-10", "t", "20263", nie) + z("p1", "2026-11-10", "f", "20264", nie), "2"},
		"Tag des Exports unmöglich":    {v(raus("2026-02-11"), nie, raus("2026-01-01")), "1"},
		"erste, die es überhaupt gibt": {z("p1", "2026-11-10", "f", "20264", nie), "keine"},
	} {
		ist, _ := dmpRechnen(t, x.zeilen, dmpZuordnung(t, dmpAlle), dmpVorgaben(t, ","+dmpFristen))
		if _, rest, _ := strings.Cut(ist["2026-4"], `"abstand_versandt":`); !strings.Contains(rest[:max(0, strings.Index(rest, "}"))], `"`+x.soll+`":1`) {
			t.Errorf("%s: %s", name, ist["2026-4"])
		}
	}
	// Solange die Frist läuft, fehlt noch nichts
	lang := strings.Replace(dmpFristen, `"tage":52`, `"tage":300`, 1)
	if ist, _ := dmpRechnen(t, v(raus("2026-02-11"), nie, nie), dmpZuordnung(t, dmpAlle), dmpVorgaben(t, ","+lang)); !strings.Contains(ist["2026-4"], `"abstand_versandt":{"1":1,`) {
		t.Errorf("Frist läuft noch: %s", ist["2026-4"])
	}
}

// Nie raten und nie die übrigen Summen anhalten: Dann fehlt nur das Feld.
func TestSicherungDmpFehlt(t *testing.T) {
	v := dmpVorgaben(t, ","+dmpFristen)
	ohne := dmpZuordnung(t, dmpAlle)
	delete(ohne.Tabellen, "dmp")
	anders := dmpZuordnung(t, dmpAlle)
	anders.Tabellen["dmp"].Aufbau = strings.Repeat("0", 64)
	for name, x := range map[string]struct {
		zeilen string
		z      *sZuordnung
		v      *sVorgaben
	}{
		"älteres Modul":                 {dmpDaten, dmpZuordnung(t, dmpAlle), dmpVorgaben(t, "")},
		"Summen-Datei ohne Vorgaben":    {dmpDaten, dmpZuordnung(t, dmpAlle), nil},
		"alte Zuordnung ohne erst":      {dmpDaten, dmpZuordnung(t, ""), v},
		"alte Zuordnung ohne Tabelle":   {dmpDaten, ohne, v},
		"Tabelle hat sich geändert":     {dmpDaten, anders, v},
		"Tabelle nicht in der Datei":    {"", dmpZuordnung(t, dmpAlle), v},
		"unveränderte Demo-Zuordnung":   {"", demoZuordnung(t), v},
		"Zeile zu lang":                 {dmpZeile("p1", "1", strings.Repeat("x", 17<<20), "f", "20264", `\N`), dmpZuordnung(t, dmpAlle), v},
		"falsche Zahl der Felder":       {dmpDaten + dmpZeile("p1", "1", "2026-11-10 09:00:00+00", "f", "20264"), dmpZuordnung(t, dmpAlle), v},
		"keine Zeile lesbar":            {dmpZeile("p1", "1", "1762765200", "f", `\N`, `\N`) + dmpZeile("p2", "1", "1762765200", "t", `\N`, `\N`), dmpZuordnung(t, dmpAlle), v},
		"Quartal unlesbar":              {dmpZeile("p1", "1", "2026-11-10 09:00:00+00", "f", "x", `\N`), dmpZuordnung(t, dmpAlle), v},
		"Export ohne erst ist zu wenig": {dmpDaten, dmpZuordnung(t, `, "versand": "raus"`), v},
	} {
		if ist, roh := dmpRechnen(t, x.zeilen, x.z, x.v); len(ist) != 0 || strings.Contains(string(roh), `"dmp"`) || !strings.Contains(string(roh), `"zeilen":[{`) {
			t.Errorf("%s: %v", name, ist)
		}
	}
}

// Mit gültigem Quartal zählt die Zeile auch, wenn die Zeit nicht lesbar ist.
func TestSicherungDmpZeitUnlesbar(t *testing.T) {
	ist, _ := dmpRechnen(t, dmpZeile("p1", "1", "1762765200", "f", "20264", `\N`)+dmpZeile("p2", "1", "1762765200", "t", "20264", `\N`), dmpZuordnung(t, dmpAlle), dmpVorgaben(t, ","+dmpFristen))
	if !strings.HasPrefix(ist["2026-4"], `[{"p":"khk","erst":1,"folge":1,`) || ist["2026-3"] != "[]" {
		t.Errorf("%v", ist)
	}
}

func TestSicherungDmpVorgaben(t *testing.T) {
	schema, _ := os.ReadFile("../../../modules/auswertung/lib/vorgaben.schema.json")
	mit := func(f string) []byte {
		return []byte(`{"format":1,"quartale":["2026-4"],"gruppen":[],"dmp":{"fristen":[` + f + `]}}`)
	}
	for f, gut := range map[string]bool{`{"id":"a","tage":0}`: true, `{"id":"a","monat":4,"tag":10},{"id":"b","tage":52}`: true, `{"id":"a"}`: false, `{"id":"a","tage":1,"monat":1,"tag":1}`: false,
		`{"id":"a","monat":1}`: false, `{"id":"a","monat":1,"tag":31}`: false, `{"id":"a","tage":-1}`: false, `{"id":"A","tage":1}`: false, `{"id":"a","tage":1,"name":"x"}`: false} {
		_, err := vorgabenLesen(mit(f))
		d, _ := jsonWert(mit(f))
		if s := schemaPruefen(schema, d); (err == nil) != gut || (s == nil) != gut {
			t.Errorf("%s: Agent %v, Schema %v", f, err, s)
		}
	}
	for _, f := range []string{`{"id":"a","tage":1},{"id":"a","tage":2}`} {
		if _, err := vorgabenLesen(mit(f)); err == nil {
			t.Errorf("doppelt angenommen: %s", f)
		}
	}
	if _, err := vorgabenLesen([]byte(`{"format":1,"quartale":["2026-4"],"gruppen":[],"dmp":{}}`)); err == nil {
		t.Error("ohne fristen angenommen")
	}
	for z, gut := range map[string]bool{`{"erst":"a","folge":"a"}`: true, `{"erst":"a","folge":"b"}`: false, `{"erst":"a"}`: false} {
		if _, err := vorgabenLesen([]byte(`{"format":1,"quartale":["2026-4"],"gruppen":[],"dmp":{"fristen":[{"id":"a","tage":1}],"zaehlt":` + z + `}}`)); (err == nil) != gut {
			t.Errorf("zaehlt %s: %v", z, err)
		}
	}
	tage := func(n int) sFrist { return sFrist{Tage: &n} }
	am := func(m, n int) sFrist { return sFrist{Monat: &m, Tag: &n} }
	for _, x := range []struct {
		f    sFrist
		q    string
		soll int32
	}{{tage(0), "2026-4", 20261231}, {tage(10), "2026-4", 20270110}, {tage(52), "2026-1", 20260522}, {tage(52), "2026-4", 20270221}, {am(2, 20), "2026-1", 20260220}, {am(2, 20), "2026-4", 20261120}, {am(4, 10), "2026-4", 20270110}} {
		if ist := x.f.letzterTag(quartalAus(x.q)); ist != x.soll {
			t.Errorf("%s: %d statt %d", x.q, ist, x.soll)
		}
	}
}

// Der Agent sagt in „bereit“, dass er das Feld kennt; andere Lieferungen sagen etwas anderes.
func TestSicherungDmpKann(t *testing.T) {
	var kann any
	srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		var m map[string]any
		_ = json.NewDecoder(r.Body).Decode(&m)
		kann = m["kann"]
		_, _ = w.Write([]byte(`{"weiter":false}`))
	}))
	defer srv.Close()
	for l, soll := range map[string]any{"": []any{"dmp"}, "hinweise": []any{"termine", "vertretung"}, "verzeichnis": []any{"auswahl"}, "rechnungen": nil} {
		w := &sWeg{client: srv.Client(), adresse: srv.URL, lieferung: l}
		if _, err := w.bereit("a", "b", "c"); err != nil || !reflect.DeepEqual(kann, soll) {
			t.Errorf("%q: %v %v", l, kann, err)
		}
	}
}
