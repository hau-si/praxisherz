//go:build linux

package main

// Patientenverzeichnis und Hinweise je Patient aus der erfundenen Sicherung (testdaten/), verglichen mit den von Hand abgeleiteten Beispielen der Empfänger.

import (
	"bytes"
	"context"
	"crypto/ecdh"
	"encoding/base64"
	"encoding/json"
	"fmt"
	"io"
	"net/http"
	"net/http/httptest"
	"os"
	"os/exec"
	"path/filepath"
	"reflect"
	"sort"
	"strings"
	"testing"
	"time"
)

func demoHinweisVorgaben(t *testing.T) *hVorgaben {
	t.Helper()
	roh, err := os.ReadFile(modulBeispiele + "hinweise-vorgaben.json")
	if err != nil {
		t.Fatal(err)
	}
	v, err := hinweisVorgabenLesen(roh)
	if err != nil {
		t.Fatal(err)
	}
	return v
}

func demoLieferung(t *testing.T, was string, z *sZuordnung) (*sLieferung, error) {
	t.Helper()
	if was == "verzeichnis" {
		return verzeichnisRechnen(context.Background(), demoWerkzeug(t), "testdaten/demo.sicherung", z, demoStand, nil, nil)
	}
	return hinweiseRechnen(context.Background(), demoWerkzeug(t), "testdaten/demo.sicherung", z, demoHinweisVorgaben(t), demoStand)
}

func einTeil(t *testing.T, l *sLieferung) string {
	t.Helper()
	je, err := l.schneiden()
	if err != nil || len(je) != 1 {
		t.Fatal(err, len(je))
	}
	b, err := l.teil(je, 1)
	if err != nil {
		t.Fatal(err)
	}
	return string(b)
}

func gleichesJson(t *testing.T, ist, datei string) {
	t.Helper()
	roh, err := os.ReadFile(datei)
	if err != nil {
		t.Fatal(err)
	}
	var a, b map[string]any
	if json.Unmarshal([]byte(ist), &a) != nil || json.Unmarshal(roh, &b) != nil {
		t.Fatal("kein JSON")
	}
	pa, _ := a["patienten"].([]any)
	pb, _ := b["patienten"].([]any)
	delete(a, "patienten")
	delete(b, "patienten")
	if !reflect.DeepEqual(a, b) {
		t.Errorf("Kopf:\n%v\nstatt\n%v", a, b)
	}
	for i := 0; i < max(len(pa), len(pb)); i++ {
		var x, y any
		if i < len(pa) {
			x = pa[i]
		}
		if i < len(pb) {
			y = pb[i]
		}
		if !reflect.DeepEqual(x, y) {
			ix, _ := json.Marshal(x)
			iy, _ := json.Marshal(y)
			t.Errorf("Patient %d:\n%s\nstatt\n%s", i+1, ix, iy)
		}
	}
}

// phpPruefer: Nimmt der Empfänger an, was der Agent liefert?
func phpPruefer(t *testing.T, code, json string) {
	t.Helper()
	php, err := exec.LookPath("php")
	if err != nil {
		t.Skip("php nicht installiert")
	}
	cmd := exec.Command(php, "-r", code)
	cmd.Dir = "../../.."
	cmd.Stdin = strings.NewReader(json)
	if aus, err := cmd.CombinedOutput(); err != nil || string(aus) != "gut" {
		t.Errorf("Empfänger: %v %.300s", err, aus)
	}
}

func TestPatientenVerzeichnis(t *testing.T) {
	l, err := demoLieferung(t, "verzeichnis", demoZuordnung(t))
	if err != nil {
		t.Fatal(err)
	}
	s := einTeil(t, l)
	gleichesJson(t, s, "../../../tests/php/t2med-verzeichnis.json")
	for _, x := range []string{"Geheim", "109900001", "Tante", "keine"} {
		if strings.Contains(s, x) {
			t.Errorf("„%s“ steht in der Lieferung", x)
		}
	}
	phpPruefer(t, `spl_autoload_register(static function (string $c): void { $f = "core/php/" . substr($c, strlen("Praxisherz\\Core\\")) . ".php"; if (is_file($f)) require $f; });
		$d = Praxisherz\Core\VerzeichnisLieferung::zusammen([Praxisherz\Core\VerzeichnisLieferung::lesen(stream_get_contents(STDIN))]); echo count($d["patienten"]) === 11 ? "gut" : "Zahl";`, s)
}

func TestPatientenHinweise(t *testing.T) {
	l, err := demoLieferung(t, "hinweise", demoZuordnung(t))
	if err != nil {
		t.Fatal(err)
	}
	s := einTeil(t, l)
	gleichesJson(t, s, modulBeispiele+"hinweise.json")
	for _, x := range []string{"Geheim", "Muster", "Erika", "1980-01-01", "1950-10-20", "2022-05-05", "10990000", "F10", `"AB"`, "IGEL\"", "09:00"} {
		if strings.Contains(s, x) {
			t.Errorf("„%s“ steht in der Lieferung", x)
		}
	}
	phpPruefer(t, `spl_autoload_register(static function (string $c): void { $f = "modules/auswertung/src/" . substr($c, strlen("PraxisherzAuswertung\\")) . ".php"; if (is_file($f)) require $f; });
		$v = json_decode(file_get_contents("modules/auswertung/tests/beispiele/sicherung/hinweise-vorgaben.json"), true);
		$d = PraxisherzAuswertung\HinweisLieferung::zusammen([PraxisherzAuswertung\HinweisLieferung::lesen(stream_get_contents(STDIN), $v["gesperrt"])]); echo count($d["patienten"]) === 8 ? "gut" : "Zahl";`, s)
}

// Was die Zuordnung nicht nennt, fehlt; geänderte Tabellen halten nur die Lieferung an, die sie braucht.
func TestPatientenZuordnung(t *testing.T) {
	aufbau := func(z *sZuordnung, tabelle string) *sZuordnung {
		z.Tabellen[tabelle].Aufbau = strings.Repeat("0", 64)
		return z
	}
	for _, x := range []struct{ was, tabelle string }{{"verzeichnis", "telefon"}, {"verzeichnis", "teilnahme"}, {"hinweise", "diagnose"}, {"hinweise", "karte"}, {"hinweise", "hzvregel"}} {
		if _, err := demoLieferung(t, x.was, aufbau(demoZuordnung(t), x.tabelle)); err != sAufbau {
			t.Errorf("%s/%s: %v", x.was, x.tabelle, err)
		}
	}
	for _, x := range []struct{ was, tabelle string }{{"verzeichnis", "diagnose"}, {"verzeichnis", "leistung"}, {"hinweise", "telefon"}, {"hinweise", "goae"}} {
		if _, err := demoLieferung(t, x.was, aufbau(demoZuordnung(t), x.tabelle)); err != nil {
			t.Errorf("%s/%s: %v", x.was, x.tabelle, err)
		}
	}
	if _, _, err := demoRechnen(t, aufbau(demoZuordnung(t), "diagnose"), demoVorgaben(t)); err != nil {
		t.Error("Summen halten wegen einer fremden Tabelle an:", err)
	}
	fehlt := demoZuordnung(t)
	fehlt.Tabellen["telefon"].Tabelle = "gibtsnicht"
	if _, err := demoLieferung(t, "verzeichnis", fehlt); err != sAufbau {
		t.Error("fehlende Tabelle:", err)
	}
	z := demoZuordnung(t)
	for _, n := range []string{"karte", "termin", "videotermin", "dmp", "hzvkasse", "hzvkasse_gebiet", "hzvregel", "hzvregel_diagnose", "schein", "telefon", "patient_telefon", "email", "patient_email"} {
		delete(z.Tabellen, n)
	}
	l, err := demoLieferung(t, "hinweise", z)
	if err != nil {
		t.Fatal(err)
	}
	s := einTeil(t, l)
	for _, x := range []string{"persoenlich", "termin", "video", `"dmp"`, "kasse_hzv", "zuschlag", "schein"} {
		if strings.Contains(s, x) {
			t.Errorf("ohne Tabelle steht „%s“ da", x)
		}
	}
	if l, err = demoLieferung(t, "verzeichnis", z); err != nil {
		t.Fatal(err)
	}
	if s = einTeil(t, l); strings.Contains(s, "telefon") || strings.Contains(s, "email") {
		t.Error("Telefon oder E-Mail ohne Tabelle")
	}
}

func TestPatientenVorgaben(t *testing.T) {
	gut, _ := os.ReadFile(modulBeispiele + "hinweise-vorgaben.json")
	schema, err := os.ReadFile("../../../modules/auswertung/lib/hinweise-vorgaben.schema.json")
	if err != nil {
		t.Fatal(err)
	}
	for i, x := range []struct{ alt, neu string }{{"", ""}, {`"format": 1`, `"format": 2`}, {`"2025-4"`, `"2025-5"`}, {`"C50"`, `"c50"`}, {`"C50"`, `"C50.123"`}, {`["F10", "F11", "F12", "F13", "F14", "F15", "F16", "F18", "F19"]`, `[]`}, {`"01732"`, `"017321"`},
		{`"01732"`, `"01732"," "`}, {`"AOK_XX_HZV"`, `"AOK"`}, {`"besuch"`, `"beruf"`}, {`"goae": ["50"]`, `"goae": null`}, {`"hzv": [], `, ``}, {`"icd"`, `"name": 1, "icd"`}, {`"0001A", "0001B"`, `"0001AB"`}, {`"letzte": ["01732", "01745"]`, `"letzte": "01732"`}} {
		s := strings.Replace(string(gut), x.alt, x.neu, 1)
		if i > 0 && s == string(gut) {
			t.Fatal("nicht gefunden:", x.alt)
		}
		_, err := hinweisVorgabenLesen([]byte(s))
		w, _ := jsonWert([]byte(s))
		if (err == nil) != (i == 0) || (schemaPruefen(schema, w) == nil) != (i == 0) {
			t.Errorf("%d: %v / %v", i, err, schemaPruefen(schema, w))
		}
	}
	v := demoHinweisVorgaben(t)
	v.Ab = "2027-1" // das Modul ist im neuen Quartal, die Sicherung noch nicht
	if _, err := hinweiseRechnen(context.Background(), demoWerkzeug(t), "testdaten/demo.sicherung", demoZuordnung(t), v, demoStand); err != sAlt {
		t.Error(err)
	}
	// gesperrt gilt vor verlangt, auch im Vertragsverzeichnis
	v = demoHinweisVorgaben(t)
	v.Gesperrt = append(v.Gesperrt, "C50", "I10")
	v.Letzte = []string{"3"}
	l, err := hinweiseRechnen(context.Background(), demoWerkzeug(t), "testdaten/demo.sicherung", demoZuordnung(t), v, demoStand)
	if err != nil {
		t.Fatal(err)
	}
	if s := einTeil(t, l); strings.Contains(s, "C50") || strings.Contains(s, "I10") || !strings.Contains(s, `"I50*"`) || !strings.Contains(s, `"letzte":{"3":["2026-10"]}`) {
		t.Errorf("%.900s", s)
	}
}

// Stand der HZV-Teilnahme: aus den gespeicherten Meldungen, nie aus dem laufenden Vertrag allein
func TestPatientenTeilnahme(t *testing.T) {
	const q = int32(2026*4 + 3) // 2026-4
	text := func(v []sVertrag, m []sMeldung) string {
		r := &sRechner{heute: 20261220, hzv: []sHzvVertrag{{stamm: "A_X"}, {stamm: "B_X"}, {stamm: ""}}, vertrag: v}
		h := &sTeilnahmen{r: r, quartal: q, meldung: map[int32][]sMeldung{0: m}, vertrage: map[int32][]int32{}}
		for i := range v {
			h.vertrage[0] = append(h.vertrage[0], int32(i))
		}
		l, ok := h.fuer(0)
		if !ok {
			return "?"
		}
		s := ""
		for _, x := range l {
			s += fmt.Sprintf("%s %s %s", x.v, x.stand, quartalText(x.quartal))
			if x.seit > 0 {
				s += " seit " + quartalText(x.seit)
			}
			s += ";"
		}
		return s
	}
	laeuft, beendet, fremd := sVertrag{hzv: 0, beginn: 20250101}, sVertrag{hzv: 0, beginn: 20250101, ende: 20260930}, sVertrag{hzv: 0, beginn: 20250101, vertretung: true}
	m := func(v string, q int32, s uint8) sMeldung { return sMeldung{v: v, q: q, stand: s} }
	for _, x := range []struct {
		was  string
		v    []sVertrag
		m    []sMeldung
		soll string
	}{
		{"nichts", nil, nil, ""},
		{"kein HZV-Verhältnis", []sVertrag{{hzv: -1}}, nil, ""},
		{"läuft ohne Meldung", []sVertrag{laeuft}, nil, "?"},
		{"beendet ohne Meldung", []sVertrag{beendet}, nil, ""},
		{"aktiv, Reihe mit Lücke", []sVertrag{laeuft}, []sMeldung{m("A_X", q-4, mAktiv), m("A_X", q-2, mAktiv), m("A_X", q-1, mAktiv), m("A_X", q, mAktiv)}, "A_X aktiv 2026-4 seit 2026-2;"},
		{"aktiv, davor Vertretung", []sVertrag{laeuft}, []sMeldung{m("A_X", q-1, mVertretung), m("A_X", q, mAktiv)}, "A_X aktiv 2026-4 seit 2026-4;"},
		{"zwei Fassungen im selben Quartal", []sVertrag{laeuft}, []sMeldung{m("A_X", q, mNicht), m("A_X", q, mAktiv)}, "A_X aktiv 2026-4 seit 2026-4;"},
		{"nur früher bestätigt", []sVertrag{laeuft}, []sMeldung{m("A_X", q-1, mAktiv)}, "A_X bestaetigt 2026-3;"},
		{"früher bestätigt, beendet", []sVertrag{beendet}, []sMeldung{m("A_X", q-1, mAktiv)}, "A_X nicht 2026-3;"},
		{"früher bestätigt, Verhältnis eines anderen Arztes", []sVertrag{fremd}, []sMeldung{m("A_X", q-1, mAktiv)}, "?"},
		{"beantragt", []sVertrag{laeuft}, []sMeldung{m("A_X", q, mOffen)}, "?"},
		{"unbekannter Vertrag gemeldet", nil, []sMeldung{m("", q, mAktiv)}, "?"},
		{"unbekannter Vertrag früher", nil, []sMeldung{m("", q-1, mAktiv)}, ""},
		{"unbekannter Vertrag läuft", []sVertrag{{hzv: 2}}, nil, "?"},
		{"abgelehnt, dann neuer Vertrag", []sVertrag{laeuft, {hzv: 1, beginn: 20261001}}, []sMeldung{m("A_X", q, mNicht), m("B_X", q, mAktiv)}, "A_X nicht 2026-4;B_X aktiv 2026-4 seit 2026-4;"},
	} {
		if ist := text(x.v, x.m); ist != x.soll {
			t.Errorf("%s: %q statt %q", x.was, ist, x.soll)
		}
	}
}

// „In Vertretung“ eingetragen: je Vertrag und Quartal, nur wenn das Modul danach fragt
func TestPatientenInVertretung(t *testing.T) {
	const q = int32(2026*4 + 3) // 2026-4
	r := &sRechner{heute: 20261220, hzv: []sHzvVertrag{{stamm: "A_X"}, {stamm: "B_X"}, {stamm: ""}}, vertrag: []sVertrag{
		{hzv: 0, beginn: 20250101}, // eigener Vertrag
		{hzv: 1, beginn: 20260810, ende: 20261015, vertretung: true},
		{hzv: 0, beginn: 20261101, vertretung: true},
		{hzv: 0, beginn: 20270101, vertretung: true}, // beginnt erst
		{hzv: 0, vertretung: true},                   // ohne Beginn
		{hzv: 2, beginn: 20260101, vertretung: true}, {hzv: -1, beginn: 20260101, vertretung: true},
	}}
	h := &sTeilnahmen{r: r, quartal: q, vertrage: map[int32][]int32{0: {0, 1, 2, 3, 4, 5, 6}}}
	if ist, soll := h.inVertretung(0, q-4), [][2]string{{"B_X", "2026-3"}, {"A_X", "2026-4"}, {"B_X", "2026-4"}}; !reflect.DeepEqual(ist, soll) {
		t.Errorf("%v statt %v", ist, soll)
	}
	if ist := h.inVertretung(1, q-4); ist != nil {
		t.Errorf("%v ohne Vertrag", ist)
	}
	roh, _ := os.ReadFile(modulBeispiele + "hinweise-vorgaben.json")
	schema, _ := os.ReadFile("../../../modules/auswertung/lib/hinweise-vorgaben.schema.json")
	for wert, gut := range map[string]bool{"true": true, "false": false, "1": false} {
		s := []byte(strings.Replace(string(roh), `"format": 1,`, `"format": 1, "vertretung": `+wert+`,`, 1))
		_, err := hinweisVorgabenLesen(s)
		w, _ := jsonWert(s)
		if (err == nil) != gut || (schemaPruefen(schema, w) == nil) != gut {
			t.Errorf("Vorgabe %s: %v", wert, err)
		}
	}
}

// Demo-Sicherung: Das Feld kommt nur auf Nachfrage und passt zum Schema des Moduls
func TestPatientenInVertretungDemo(t *testing.T) {
	roh, _ := os.ReadFile(modulBeispiele + "hinweise-vorgaben.json")
	for _, x := range []struct {
		dazu string
		soll map[string]any
	}{
		{"", map[string]any{}},
		{` "vertretung": true,`, map[string]any{"1006": []any{[]any{"AOK_XX_HZV", "2026-4"}}}},
	} {
		v, err := hinweisVorgabenLesen([]byte(strings.Replace(string(roh), `"format": 1,`, `"format": 1,`+x.dazu, 1)))
		if err != nil {
			t.Fatal(err)
		}
		l, err := hinweiseRechnen(context.Background(), demoWerkzeug(t), "testdaten/demo.sicherung", demoZuordnung(t), v, demoStand)
		s, m := lieferungText(t, l, err)
		schema, _ := os.ReadFile("../../../modules/auswertung/lib/hinweise.schema.json")
		w, _ := jsonWert([]byte(s))
		if err := schemaPruefen(schema, w); err != nil {
			t.Error("Schema:", err)
		}
		if ist := feldJePatient(m, "vertretung"); !reflect.DeepEqual(ist, x.soll) {
			t.Errorf("%q: %v", x.dazu, ist)
		}
	}
}

func TestPatientenKontakte(t *testing.T) {
	r := &hRechner{sRechner: &sRechner{fall: []sFall{{bereich: "ebm"}, {bereich: "hzv"}}}, h: &hVorgaben{Besuch: &hJe{Ebm: []string{"01410"}, Hzv: []string{"1410"}}, Video: &hJe{Ebm: []string{"01450"}}},
		karte: map[hPatTag]bool{{0, 1}: true, {0, 2}: true}, termin: map[hPatTag]bool{{0, 3}: true, {0, 2}: true}, video: map[hPatTag][]int32{{0, 2}: {9 * 3600}, {0, 4}: {9 * 3600}}}
	b := func(fall, tag, minute, kontakt int32, z string) *hBesuch {
		return &hBesuch{fall: fall, tag: tag, sek: minute * 60, kontakt: kontakt, ziffern: map[string]int64{z: 1}}
	}
	r.besuche = map[int32][]*hBesuch{0: {
		b(0, 1, 540, 1, "03230"), b(0, 1, 0, 0, "03220"), // Karte: auch ohne Uhrzeit
		b(0, 2, 0, 0, "03230"), b(0, 2, 560, 1, "03230"), b(1, 2, 700, 2, "0000"), // Videotermin 9:00 gehört zum Eintrag 9:20
		b(0, 3, 540, 1, "03230"), b(1, 3, 700, 2, "01410"), // Besuchsziffer in HZV-Schreibweise
		b(0, 4, 0, 0, "03230"), b(0, 4, 700, 1, "01410H"), b(1, 4, 800, 2, "0000"), b(0, 4, 900, 3, "01450X"),
	}}
	art := r.kontaktarten(0)
	for k, soll := range map[hKontakt]string{{1, 1, -1}: "persoenlich", {1, 0, 0}: "persoenlich", {2, 0, 0}: "", {2, 1, -1}: "video", {2, 2, -1}: "persoenlich", {3, 1, -1}: "termin", {3, 2, -1}: "persoenlich",
		{4, 0, 0}: "", {4, 1, -1}: "persoenlich", {4, 2, -1}: "", {4, 3, -1}: "video"} {
		if art[k] != soll {
			t.Errorf("%v: %q statt %q", k, art[k], soll)
		}
	}
	// So weit reicht die Sicherung zurück: ein einzelner alter Tag zählt nicht
	for _, x := range []struct {
		tage []int32
		soll int32
	}{{[]int32{20261220}, 202612}, {[]int32{20260930, 20261002}, 202610}, {[]int32{20260901, 20261002}, 202609}, {[]int32{20010615, 20260814, 20261001}, 202609}, {[]int32{20250305, 20250601, 20250909, 20260101, 20260505, 20260909}, 202504}, {nil, 202612}, {[]int32{20251205, 20260404, 20260808, 20261212}, 202601}} {
		r.monate, r.heute = map[int32]int32{}, 20261220
		for _, d := range x.tage {
			r.monate[d/100] = d
		}
		if ist := r.seit(); ist != x.soll {
			t.Errorf("%v: %d statt %d", x.tage, ist, x.soll)
		}
	}
}

// Teile: höchstens so viele und so große, alle zusammen vollständig; gleicher Inhalt = gleicher Prüfwert, auch bei neuem Stand
func TestPatientenTeile(t *testing.T) {
	l := &sLieferung{art: "hinweise", jeTeil: 400, kopf: map[string]any{"stand": "a"}, erster: map[string]any{"zuschlag": 1}}
	for i := 0; i < 1000; i++ {
		l.patienten = append(l.patienten, json.RawMessage(fmt.Sprintf(`{"nr":"%d"}`, i)))
	}
	je, err := l.schneiden()
	if err != nil || len(je) != 3 || len(je[0]) != 400 || len(je[2]) != 200 {
		t.Fatal(err, len(je))
	}
	for i := range je {
		b, _ := l.teil(je, i+1)
		var d struct {
			Nr, Von   int
			Zuschlag  int
			Patienten []struct{ Nr string }
		}
		if json.Unmarshal(b, &d) != nil || d.Nr != i+1 || d.Von != 3 || (d.Zuschlag == 1) != (i == 0) || d.Patienten[0].Nr != fmt.Sprint(i*400) {
			t.Errorf("Teil %d: %.80s", i+1, b)
		}
	}
	a := l.ergebnis("2026-4")
	if l.kopf["stand"] = "b"; l.ergebnis("2026-4") != a || l.ergebnis("2027-1") == a {
		t.Error("Prüfwert")
	}
	l.patienten[7] = json.RawMessage(`{"nr":"8 "}`)
	if l.ergebnis("2026-4") == a {
		t.Error("Änderung nicht erkannt")
	}
	gross := json.RawMessage(`"` + strings.Repeat("x", 400_000) + `"`)
	l.patienten = []json.RawMessage{gross, gross, gross, gross, gross}
	if je, err = l.schneiden(); err != nil || len(je) != 3 {
		t.Error("große Teile", err, len(je))
	}
	l.patienten = make([]json.RawMessage, 400*sTeileMax+1)
	if _, err := l.schneiden(); err != sGrenze {
		t.Error("zu viele Teile:", err)
	}
	l.patienten = nil
	if je, _ := l.schneiden(); len(je) != 1 {
		t.Error("leer")
	} else if b, _ := l.teil(je, 1); !strings.Contains(string(b), `"patienten":[]`) {
		t.Errorf("leer: %s", b)
	}
}

// Nachgestellter Empfänger für beide Lieferungen
type testEmpfang struct {
	rufe     []string
	weiter   bool
	ok       bool
	vorgaben string
	pakete   []json.RawMessage
}

func (m *testEmpfang) ServeHTTP(w http.ResponseWriter, r *http.Request) {
	var d struct {
		Action, Grund, Lieferung, Lauf string
		Nr, Von                        int
		Paket                          json.RawMessage
	}
	b, _ := io.ReadAll(r.Body)
	if json.Unmarshal(b, &d) != nil || d.Lieferung == "" || len(b) > 1_000_000 {
		w.WriteHeader(400)
		return
	}
	ruf := d.Action + " " + d.Grund
	if d.Action == "teil" {
		ruf = fmt.Sprintf("teil %d/%d", d.Nr, d.Von)
		m.pakete = append(m.pakete, d.Paket)
	}
	m.rufe = append(m.rufe, strings.TrimSpace(ruf))
	if d.Action != "bereit" {
		_, _ = fmt.Fprintf(w, `{"ok":%v}`, m.ok)
		return
	}
	g, _ := ecdh.X25519().NewPrivateKey([]byte(strings.Repeat("k", 32)))
	_ = json.NewEncoder(w).Encode(map[string]any{"weiter": m.weiter, "lauf": strings.Repeat("a", 32), "platz": "0123456789abcdef", "schluessel": base64.RawURLEncoding.EncodeToString(g.PublicKey().Bytes()), "vorgaben": m.vorgaben})
}

func (m *testEmpfang) neu() string { s := strings.Join(m.rufe, ","); m.rufe = nil; return s }

func patientenWache(t *testing.T, was string) (*sWache, *testEmpfang, *time.Time, func(string), func(int)) {
	t.Helper()
	vorgaben, _ := os.ReadFile(modulBeispiele + "hinweise-vorgaben.json")
	m := &testEmpfang{weiter: true, ok: true, vorgaben: string(vorgaben)}
	srv := httptest.NewServer(m)
	t.Cleanup(srv.Close)
	w, _, uhr, _ := testWache(t)
	w.lieferung = was
	marke := func(s string) {
		if s == "" {
			w.setzen(nil)
			return
		}
		w.setzen(&sWeg{client: srv.Client(), adresse: srv.URL + "/agent/x", token: "zugang", marke: s, lieferung: was})
	}
	sicherung := func(tag int) { // am Abend dieses Tages liegt eine neue da
		z, _ := zuordnungLaden(w.ordner)
		*uhr = time.Date(2026, 12, tag, 22, 0, 0, 0, time.Local)
		p := filepath.Join(z.Sicherung.Ordner, fmt.Sprintf("n%d-demo.sicherung", tag))
		_ = os.WriteFile(p, []byte(fmt.Sprint(tag)), 0o600)
		_ = os.Chtimes(p, uhr.Add(-2*time.Hour), uhr.Add(-2*time.Hour))
	}
	return w, m, uhr, marke, sicherung
}

func TestPatientenWacheHinweise(t *testing.T) {
	w, m, uhr, marke, sicherung := patientenWache(t, "hinweise")
	soll := func(was, erwartet string) {
		t.Helper()
		if ist := m.neu(); ist != erwartet {
			t.Errorf("%s: %q statt %q", was, ist, erwartet)
		}
	}
	ergebnis := "e1"
	w.lauf = func(_ context.Context, a sAuftrag) (sAusgabe, error) {
		if a.Lieferung != "hinweise" || a.An == nil || a.An.Lauf == "" || a.Vorgaben != m.vorgaben {
			t.Errorf("Auftrag: %+v", a)
		}
		return sAusgabe{Ergebnis: ergebnis, Pakete: []*sPaket{{Ct: "1"}, {Ct: "2"}}}, nil
	}
	marke("m1")
	w.weiter(uhr, 5*time.Minute, 20)
	soll("erster Lauf", "bereit,teil 1/2,teil 2/2")
	if _, err := os.Stat(filepath.Join(w.ordner, sDateiVorgaben)); err == nil {
		t.Error("Vorgaben der Hinweise liegen bei den Summen")
	}
	sicherung(21)
	w.weiter(uhr, 5*time.Minute, 20)
	soll("neue Sicherung, gleicher Inhalt", "bereit")
	sicherung(22)
	ergebnis = "e2"
	w.weiter(uhr, 5*time.Minute, 20)
	soll("neue Sicherung, anderer Inhalt", "bereit,teil 1/2,teil 2/2")
	wann := []int{}
	for tag := 23; tag <= 30; tag++ {
		sicherung(tag)
		w.weiter(uhr, 5*time.Minute, 10)
		if m.neu() != "bereit" {
			wann = append(wann, tag)
		}
	}
	if len(wann) != 1 || wann[0] < 29 {
		t.Errorf("Gleiches nur einmal nach einer Woche, nicht am %v.", wann)
	}
	// ausgeschaltet, während die Teile gehen: aufhören
	marke("m2")
	alt := w.wegJetzt()
	m.ok = true
	n := 0
	if err := alt.teile(sAntwort{}, []*sPaket{{}, {}, {}}, func() bool { n++; return n < 2 }); err != errAus {
		t.Error(err)
	}
	soll("ausgeschaltet zwischen zwei Teilen", "teil 1/3")
	// nicht angenommen: später wieder, der alte Stand bleibt
	m.ok = false
	w.weiter(uhr, time.Minute, 4)
	soll("nicht angenommen", "bereit,teil 1/2")
	if w.stand.Marke == "m2" {
		t.Error("Stand trotz Ablehnung weitergeschrieben")
	}
	log, _ := os.ReadFile(filepath.Join(w.ordner, "starter.log"))
	if !bytes.Contains(log, []byte("Hinweise je Patient an Praxisherz geschickt")) {
		t.Errorf("Protokoll: %s", log)
	}
}

func TestPatientenWacheVerzeichnis(t *testing.T) {
	w, m, uhr, marke, sicherung := patientenWache(t, "verzeichnis")
	soll := func(was, erwartet string) {
		t.Helper()
		if ist := m.neu(); ist != erwartet {
			t.Errorf("%s: %q statt %q", was, ist, erwartet)
		}
	}
	ergebnis, laeufe := "e1", 0
	w.lauf = func(_ context.Context, a sAuftrag) (sAusgabe, error) {
		laeufe++
		e := sAusgabe{Ergebnis: ergebnis}
		if a.An != nil {
			e.Pakete = []*sPaket{{}}
		}
		return e, nil
	}
	marke("m1")
	w.weiter(uhr, 5*time.Minute, 20)
	soll("erster Lauf", "bereit,teil 1/1")
	sicherung(21)
	w.weiter(uhr, 5*time.Minute, 20)
	soll("gleicher Inhalt: gar nicht fragen, eine offene Vorschau bleibt", "")
	sicherung(22)
	ergebnis = "e2"
	w.weiter(uhr, 5*time.Minute, 20)
	soll("anderer Inhalt", "bereit,teil 1/1")
	laeufe = 0
	uhr2 := *uhr
	*uhr = uhr2.Add(24 * time.Hour)
	w.weiter(uhr, 5*time.Minute, 20)
	soll("nächster Abend ohne neue Sicherung", "")
	if laeufe != 0 {
		t.Error("dieselbe Sicherung noch einmal gelesen")
	}
	marke("m2")
	w.weiter(uhr, time.Minute, 3)
	soll("„Jetzt lesen“", "bereit,teil 1/1")
	// gestörte Leitung: nicht alle fünf Minuten neu lesen
	sicherung(24)
	ergebnis, laeufe = "e3", 0
	w.setzen(&sWeg{client: &http.Client{Timeout: time.Second}, adresse: "http://127.0.0.1:1/x", marke: "m2", lieferung: "verzeichnis"})
	w.weiter(uhr, 6*time.Minute, 20)
	if laeufe != 1 {
		t.Errorf("%d Läufe bei gestörter Leitung", laeufe)
	}
}

// Am T2med-Server nicht erlaubt: nicht lesen, auch wenn Praxisherz danach fragt
func TestPatientenErlaubt(t *testing.T) {
	for _, x := range []struct{ was, grund string }{{"verzeichnis", "verboten"}, {"hinweise", "verboten"}, {"rechnungen", "verboten"}} {
		w, m, uhr, marke, _ := patientenWache(t, x.was)
		p := filepath.Join(w.ordner, sDateiZuordnung)
		roh, _ := os.ReadFile(p)
		_ = os.WriteFile(p, bytes.Replace(roh, []byte(`["summen", "verzeichnis", "hinweise", "rechnungen"]`), []byte(`["summen"]`), 1), 0o600)
		w.lauf = func(context.Context, sAuftrag) (sAusgabe, error) { t.Error("gelesen"); return sAusgabe{}, nil }
		marke("m1")
		w.weiter(uhr, 5*time.Minute, 20)
		if ist := m.neu(); ist != "abbruch "+x.grund {
			t.Errorf("%s: %q", x.was, ist)
		}
		if e := sLauf(context.Background(), w.ordner, sAuftrag{Lieferung: x.was}); e.Grund != sVerboten && e.Grund != sWerkzeug || e.Ergebnis != "" {
			t.Errorf("Leseprozess: %+v", e)
		}
		z, _ := zuordnungLaden(w.ordner)
		if _, err := patientenLauf(context.Background(), "", z, sAuftrag{Lieferung: x.was}); err != sVerboten {
			t.Error("Leseprozess prüft es nicht selbst:", err)
		}
	}
	// Die Warnung nennt nur, was die Datei erlaubt
	z := demoZuordnung(t)
	for _, x := range []struct {
		erlaubt []string
		ja      []string
		nein    []string
	}{{[]string{"summen"}, []string{"- SUMMEN"}, []string{"PATIENTENVERZEICHNIS", "HINWEISE"}}, {[]string{"verzeichnis"}, []string{"PATIENTENVERZEICHNIS, mit Namen", "Anschrift"}, []string{"SUMMEN", "HINWEISE"}},
		{[]string{"summen", "hinweise"}, []string{"SUMMEN", "HINWEISE JE PATIENT, Gesundheitsdaten", "Diagnosen"}, []string{"PATIENTENVERZEICHNIS"}}} {
		z.Erlaubt = x.erlaubt
		s := sWarnung(z)
		for _, n := range x.ja {
			if !strings.Contains(s, n) {
				t.Errorf("%v: „%s“ fehlt", x.erlaubt, n)
			}
		}
		for _, n := range x.nein {
			if strings.Contains(s, n) {
				t.Errorf("%v: „%s“ steht da", x.erlaubt, n)
			}
		}
	}
}

// Der Leseprozess gibt nur Verschlüsseltes aus; der Empfänger öffnet es mit dem Platz des Teils.
func TestPatientenLeseprozess(t *testing.T) {
	werkzeug := demoWerkzeug(t)
	ordner := t.TempDir()
	roh, _ := os.ReadFile("testdaten/zuordnung-demo.json")
	_ = os.WriteFile(filepath.Join(ordner, sDateiZuordnung), []byte(strings.Replace(string(roh), "/usr/local/bin/demo-lesen", werkzeug, 1)), 0o600)
	vorgaben, _ := os.ReadFile(modulBeispiele + "hinweise-vorgaben.json")
	g, _ := ecdh.X25519().NewPrivateKey([]byte(strings.Repeat("k", 32)))
	an := &sAntwort{Lauf: strings.Repeat("a", 32), Platz: "0123456789abcdef", Schluessel: base64.RawURLEncoding.EncodeToString(g.PublicKey().Bytes())}
	for _, was := range []string{"verzeichnis", "hinweise"} {
		auftrag, _ := json.Marshal(sAuftrag{Datei: "testdaten/demo.sicherung", Vorgaben: string(vorgaben), Stand: demoStand.Unix(), Lieferung: was, An: an})
		var aus bytes.Buffer
		sicherungLaufBefehl(ordner, bytes.NewReader(auftrag), &aus)
		var e sAusgabe
		if json.Unmarshal(aus.Bytes(), &e) != nil || e.Grund != "" || len(e.Pakete) != 1 || len(e.Ergebnis) != 16 {
			t.Fatalf("%s: %.200s", was, aus.String())
		}
		if bytes.Contains(aus.Bytes(), []byte("1001")) && bytes.Contains(aus.Bytes(), []byte("patienten")) {
			t.Error("Klartext in der Ausgabe")
		}
		p, _ := json.Marshal(e.Pakete[0])
		phpPruefer(t, `require "modules/auswertung/src/Huelle.php"; $g = str_repeat("k", 32); $p = json_decode(stream_get_contents(STDIN), true); $s = ["geheim" => $g, "pk" => sodium_crypto_scalarmult_base($g)];
			$x = static fn(string $t): ?string => PraxisherzAuswertung\Huelle::oeffnen($s, $p, "0123456789abcdef", str_repeat("a", 32), $t);
			echo str_contains((string)$x("`+was+`|1|1"), "\"nr\":\"1001\"") && $x("`+was+`|1|2") === null && $x("") === null ? "gut" : "falsch";`, string(p))
	}
}

// Die Abfrage sagt, was gerade gelesen wird und ob der Agent auf die Sicherung von T2med wartet; Ausgeschaltetes zählt nicht.
func TestSicherungBericht(t *testing.T) {
	w := neueWachen(t.TempDir(), "")
	m := map[string]any{}
	w["hinweise"].liestSeit(time.Unix(1700000000, 0))
	w["rechnungen"].wartet(true)
	if w.bericht(m); len(m) != 0 {
		t.Error("ausgeschaltet:", m)
	}
	w["hinweise"].setzen(&sWeg{})
	w["rechnungen"].setzen(&sWeg{})
	if w.bericht(m); m["haelt"] != true || m["liest"].(map[string]int64)["hinweise"] != 1700000000 {
		t.Error(m)
	}
	w["hinweise"].liestSeit(time.Time{})
	w["rechnungen"].wartet(false)
	m = map[string]any{}
	if w.bericht(m); len(m) != 0 {
		t.Error("fertig:", m)
	}
}

// „liest“ gilt vom ersten Lesen bis nach dem Senden, auch über zweimal Lesen; danach und nach einer beantworteten Bitte ist nichts mehr gemeldet.
func TestSicherungBerichtImLauf(t *testing.T) {
	w, _, uhr, marke, _ := patientenWache(t, "rechnungen")
	alle := sWachen{"rechnungen": w}
	seit := []int64{}
	merken := func() {
		m := map[string]any{}
		alle.bericht(m)
		l, _ := m["liest"].(map[string]int64)
		seit = append(seit, l["rechnungen"])
	}
	w.lauf = func(_ context.Context, a sAuftrag) (sAusgabe, error) {
		merken()
		*uhr = uhr.Add(30 * time.Second)
		e := sAusgabe{Ergebnis: "e1"}
		if a.An != nil {
			e.Pakete = []*sPaket{{}}
		}
		return e, nil
	}
	marke("m1")
	w.weiter(uhr, 5*time.Minute, 20)
	if len(seit) != 2 || seit[0] == 0 || seit[0] != seit[1] {
		t.Error("während des Lesens:", seit)
	}
	merken()
	if seit[len(seit)-1] != 0 {
		t.Error("nach dem Senden:", seit)
	}
	// wartet auf T2med, dann erledigt sich die Bitte ohne Lesen: „haelt“ bleibt nicht stehen
	w.wartet(true)
	w.weiter(uhr, 5*time.Minute, 1)
	m := map[string]any{}
	if alle.bericht(m); len(m) != 0 {
		t.Error("beantwortet:", m)
	}
}

// „Alles jetzt lesen“: eine Runde, die kurzen Lieferungen zuerst; scheitert eine, kommen die anderen trotzdem.
func TestSicherungAllesLesen(t *testing.T) {
	m := &testEmpfang{weiter: true, ok: true}
	srv := httptest.NewServer(m)
	defer srv.Close()
	erste, _, uhr, _ := testWache(t)
	alle := neueWachen(erste.ordner, "")
	gelesen := []string{}
	for n, w := range alle {
		w.jetzt, w.prozesse = erste.jetzt, erste.prozesse
		w.lauf = func(_ context.Context, a sAuftrag) (sAusgabe, error) {
			if a.An != nil {
				t.Error("nach dem Fehler gesendet")
			}
			gelesen = append(gelesen, n)
			return sAusgabe{Grund: sAufbau}, nil
		}
		w.setzen(&sWeg{client: srv.Client(), adresse: srv.URL, token: "zugang", marke: "m1", lieferung: n})
	}
	m.vorgaben = "unlesbar" // Hinweise und Summen: Übertragungsfehler, noch vor dem Lesen
	for range 3 {
		alle.runde()
		*uhr = uhr.Add(2 * time.Minute)
	}
	if ist := strings.Join(gelesen, ","); ist != "rechnungen,verzeichnis" {
		t.Error("gelesen:", ist)
	}
	if ist := strings.Count(m.neu(), "abbruch aufbau"); ist != 2 || !alle["hinweise"].pause.After(*uhr) || !alle["rechnungen"].pause.IsZero() {
		t.Error("jede steht für sich:", ist)
	}
	a, b := append([]string{}, sReihenfolge...), append([]string{}, sLieferungen...)
	sort.Strings(a)
	sort.Strings(b)
	if !reflect.DeepEqual(a, b) {
		t.Error("in der Reihenfolge fehlt eine Lieferung")
	}
}
