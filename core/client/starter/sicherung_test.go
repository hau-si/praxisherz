//go:build linux

package main

import (
	"context"
	"crypto/ecdh"
	"encoding/base64"
	"encoding/binary"
	"encoding/json"
	"errors"
	"fmt"
	"io"
	"net/http"
	"net/http/httptest"
	"os"
	"os/exec"
	"path/filepath"
	"strings"
	"sync"
	"testing"
	"time"
)

// Erfundene Sicherung: testdaten/demo.sql + demo-daten.sql in eine leere Datenbank eingespielt und mit „-Fc -Z9 --no-owner -f Datei“ gesichert.
// Ebenso testdaten/auswahl.sicherung aus demo.sql + auswahl-daten.sql.
const modulBeispiele = "../../../modules/auswertung/tests/beispiele/sicherung/"

var demoStand = time.Date(2026, 12, 20, 19, 0, 0, 0, time.UTC)

func demoWerkzeug(t *testing.T) string {
	t.Helper()
	p, err := exec.LookPath("pg_restore")
	if err != nil {
		t.Skip("Leseprogramm nicht installiert")
	}
	// Auf manchen Prüfrechnern darf jeder in /usr/share schreiben, wohin /usr/bin/pg_restore zeigt; der Agent lehnt es dann zu Recht ab.
	if !nurAdminAendert(p) {
		alle, _ := filepath.Glob("/usr/lib/postgresql/*/bin/pg_restore")
		for i := len(alle) - 1; i >= 0; i-- {
			if nurAdminAendert(alle[i]) {
				return alle[i]
			}
		}
	}
	return p
}

// demoVonHeute: die Beispielsicherung mit dem heutigen Datum im Kopf. Mit dem echten hielte der Agent sie nach 7 Tagen zu Recht für veraltet.
func demoVonHeute(t *testing.T) []byte {
	t.Helper()
	b, err := os.ReadFile("testdaten/demo.sicherung")
	if err != nil || string(b[:5]) != "PGDMP" || b[8] != 4 {
		t.Fatal("unerwarteter Kopf", err)
	}
	z := time.Now().Add(-2 * time.Hour)
	for i, w := range []int{z.Second(), z.Minute(), z.Hour(), z.Day(), int(z.Month()) - 1, z.Year() - 1900} {
		binary.LittleEndian.PutUint32(b[12+5*i+1:], uint32(w)) // je Zahl ein Byte Vorzeichen und vier Byte Wert
	}
	return b
}

func demoZuordnung(t *testing.T, aendern ...string) *sZuordnung {
	t.Helper()
	roh, err := os.ReadFile("testdaten/zuordnung-demo.json")
	if err != nil {
		t.Fatal(err)
	}
	s := string(roh)
	for i := 0; i+1 < len(aendern); i += 2 {
		if !strings.Contains(s, aendern[i]) {
			t.Fatalf("nicht gefunden: %s", aendern[i])
		}
		s = strings.Replace(s, aendern[i], aendern[i+1], 1)
	}
	z, err := zuordnungLesen([]byte(s))
	if err != nil {
		t.Fatal(err)
	}
	return z
}

func demoVorgaben(t *testing.T) *sVorgaben {
	t.Helper()
	roh, err := os.ReadFile(modulBeispiele + "vorgaben.json")
	if err != nil {
		t.Fatal(err)
	}
	v, err := vorgabenLesen(roh)
	if err != nil {
		t.Fatal(err)
	}
	return v
}

func demoRechnen(t *testing.T, z *sZuordnung, v *sVorgaben) (sErgebnis, []byte, error) {
	t.Helper()
	roh, err := summenRechnen(context.Background(), demoWerkzeug(t), "testdaten/demo.sicherung", z, v, demoStand)
	var e sErgebnis
	if err == nil {
		err = json.Unmarshal(roh, &e)
	}
	return e, roh, err
}

func TestSicherungSummen(t *testing.T) {
	e, roh, err := demoRechnen(t, demoZuordnung(t), demoVorgaben(t))
	if err != nil {
		t.Fatal(err)
	}
	for _, w := range []string{"Muster", "Erika", "Geheim", "arzt-", "1980"} {
		if strings.Contains(string(roh), w) {
			t.Errorf("%q steht in den Summen", w)
		}
	}
	soll := map[string][4]int64{ // n, Milliardstel, o, Punkte
		"3 hzv BKK_XX_HZV_S2 0000 ":   {1, 50_000000000, 0, 0},
		"4 ebm  03230 ":               {4, 65_230848000, 0, 512},
		"4 ebm  03220 ":               {1, 16_562520000, 0, 130},
		"4 ebm  03220H ":              {1, 16_562520000, 0, 130},
		"4 ebm  40100 ":               {1, 3_050000000, 0, 0},
		"4 ebm  99999 ":               {1, 0, 1, 0},
		"4 ebm  88888 ":               {1, 0, 1, 0},
		"4 ebm  77777 ":               {1, 0, 1, 0},
		"4 ebm  89111 ":               {1, 11_000000100, 0, 0},
		"4 ebm  88115 ":               {1, 0, 0, 0},
		"4 hzv AOK_XX_HZV_S15 0000 ":  {4, 245_000000000, 0, 0},
		"4 hzv AOK_XX_HZV_S15 0003 ":  {2, 41_000000000, 0, 0},
		"4 hzv AOK_XX_HZV_S15 56789 ": {1, 0, 1, 0},
		"4 goae  1 Standard (normal)": {3, 32_160000000, 0, 0},
		"4 goae  5 Standard (normal)": {1, 10_720000000, 0, 0},
		"4 goae  5 Hausregel":         {1, 16_320000000, 0, 0},
		"4 goae  IGEL9 Hausregel":     {1, 25_000000000, 0, 0},
		"4 goae  EIGENE Hausregel":    {1, 30_000000000, 0, 0},
		"4 goae  70 Hausregel":        {1, 2_330000000, 0, 0},
		"4 goae  250 Hausregel":       {1, 4_200000000, 0, 0},
		"4 goae  800 Hausregel":       {1, 0, 1, 0},
		"4 goae  1 andere":            {1, 0, 1, 0},
		"4 bg  6 ":                    {1, 12_340000000, 0, 0},
	}
	for _, q := range e.Quartale {
		for _, s := range q.Zeilen {
			k := strings.Join([]string{q.Q[5:], s.B, s.V, s.Z, s.A}, " ")
			if ist := [4]int64{s.N, s.S, s.O, s.P}; soll[k] != ist {
				t.Errorf("%s: %v statt %v", k, ist, soll[k])
			}
			delete(soll, k)
			var n int64
			for _, x := range s.Arzt {
				n += x
			}
			if n != s.N {
				t.Errorf("%s: Summe je Arzt %d", k, n)
			}
		}
	}
	if len(soll) > 0 {
		t.Errorf("fehlt: %v", soll)
	}
	q := e.Quartale[1]
	q.Zeilen = nil
	rest, _ := json.Marshal(q)
	const erwartet = `{"q":"2026-4","zeilen":null,"faelle":[{"b":"bg","v":"","faelle":1,"patienten":1,"raus":0},{"b":"ebm","v":"","faelle":3,"patienten":2,"raus":1,"hzv":1,"schein":{"eigen":1,"unklar":1,"vertretung":1}},` +
		`{"b":"goae","v":"","faelle":3,"patienten":3,"raus":0},{"b":"hzv","v":"AOK_XX_HZV","faelle":3,"patienten":3,"raus":0}],"kasse":{"nur_kv":2,"nur_hzv":3,"beide":0},` +
		`"hzv":[{"v":"AOK_XX_HZV","aktiv":3,"neu":1,"weg":0},{"v":"BKK_XX_HZV","aktiv":0,"neu":0,"weg":1}],` +
		`"gruppen":[{"id":"chronisch_kv","v":"","patienten":1,"n_hzv":0},{"id":"impfung","v":"","patienten":1,"n_hzv":1},{"id":"kontakt","v":"AOK_XX_HZV","patienten":2},` +
		`{"id":"kontakt_1","v":"AOK_XX_HZV","patienten":1},{"id":"kontakt_2","v":"AOK_XX_HZV","patienten":0},{"id":"kontakt_3","v":"AOK_XX_HZV","patienten":1},` + // am 19.10. noch 75, beide Male über 60
		`{"id":"grund","v":"AOK_XX_HZV","patienten":2},{"id":"chronisch_hzv","v":"AOK_XX_HZV","patienten":1}],"zeit":[{"arzt":"AB","tage":0}],"offen":1}`
	if string(rest) != erwartet {
		t.Errorf("Rest:\n%s\nstatt\n%s", rest, erwartet)
	}
	if e.Stand != "2026-12-20T19:00:00Z" || e.Vorgaben != demoVorgaben(t).Pruef || e.Quartale[0].Offen != 0 {
		t.Errorf("Kopf: %+v", e)
	}
	// Dieselbe Prüfung wie im Modul (Schema und Rechenregeln)
	if _, err := exec.LookPath("php"); err == nil {
		for _, ohne := range []bool{false, true} { // auch die Summen-Datei ohne Vorgaben
			if ohne {
				if _, roh, err = demoRechnen(t, demoZuordnung(t), nil); err != nil {
					t.Fatal(err)
				}
			}
			cmd := exec.Command("php", "-r", `require $argv[1] . "/src/bootstrap.php"; $e = PraxisherzAuswertung\Lieferung::lesen(stream_get_contents(STDIN)); echo "gut";`, "../../../modules/auswertung")
			cmd.Stdin = strings.NewReader(string(roh))
			if aus, err := cmd.CombinedOutput(); err != nil || !strings.HasSuffix(string(aus), "gut") {
				t.Errorf("Modul lehnt ab: %s", aus)
			}
		}
	}
}

// Schalter, Zeitgrenze und fehlende freiwillige Tabellen
func TestSicherungVorgabenUndFreiwilliges(t *testing.T) {
	v := demoVorgaben(t)
	v.Zeit.Grenze = 29 // 03230 dreimal zu 10 Minuten am selben Tag
	z := demoZuordnung(t)
	delete(z.Tabellen, "patient")
	delete(z.Tabellen, "schein")
	e, _, err := demoRechnen(t, z, v)
	if err != nil {
		t.Fatal(err)
	}
	q := e.Quartale[1]
	if (*q.Zeit)[0].Tage != 1 || q.Faelle[1].Schein != nil || len(q.Gruppen) != 5 {
		t.Errorf("%+v %+v %+v", *q.Zeit, q.Faelle[1], q.Gruppen)
	}
}

func TestSicherungFehler(t *testing.T) {
	ruf := func(datei string, z *sZuordnung) error {
		_, err := summenRechnen(context.Background(), demoWerkzeug(t), datei, z, demoVorgaben(t), demoStand)
		return err
	}
	z := demoZuordnung(t)
	z.Tabellen["leistung"].Aufbau = strings.Repeat("0", 64)
	if err := ruf("testdaten/demo.sicherung", z); err != sAufbau {
		t.Errorf("anderer Aufbau: %v", err)
	}
	z = demoZuordnung(t)
	z.Tabellen["leistung"].Tabelle = "gibtsnicht"
	if err := ruf("testdaten/demo.sicherung", z); err != sAufbau {
		t.Errorf("fehlende Tabelle: %v", err)
	}
	// Die Zuordnung verwechselt Spalten: Namen statt Ziffern oder unbekannte Klassen halten an, statt etwas hinauszugeben
	z = demoZuordnung(t)
	z = demoZuordnung(t)
	z.Tabellen["teilnahme"].Tabelle = "gibt_es_nicht"
	if err := ruf("testdaten/demo.sicherung", z); err != nil {
		t.Errorf("Tabelle einer anderen Lieferung hält die Summen an: %v", err)
	}
	z.Werte["fall.klasse"] = map[string]string{"77": "ebm"}
	if err := ruf("testdaten/demo.sicherung", z); !errors.Is(err, sWerte) || !strings.Contains(err.Error(), " × ") || strings.Contains(err.Error(), "Muster") {
		t.Errorf("unbekannte Klassen: %v", err)
	}
	ganz, _ := os.ReadFile("testdaten/demo.sicherung")
	for _, n := range []int{0, 100, len(ganz) / 2, len(ganz) - 300, len(ganz) - 20} {
		p := filepath.Join(t.TempDir(), "halb")
		_ = os.WriteFile(p, ganz[:n], 0o600)
		if err := ruf(p, demoZuordnung(t)); err != sBeschaedigt {
			t.Errorf("abgeschnitten bei %d: %v", n, err)
		}
	}
	if _, err := summenRechnen(context.Background(), "/gibt/es/nicht", "testdaten/demo.sicherung", demoZuordnung(t), nil, demoStand); err != sWerkzeug {
		t.Errorf("ohne Leseprogramm: %v", err)
	}
	ctx, stop := context.WithCancel(context.Background())
	stop()
	if _, err := summenRechnen(ctx, demoWerkzeug(t), "testdaten/demo.sicherung", demoZuordnung(t), nil, demoStand); !errors.Is(err, context.Canceled) {
		t.Errorf("abgebrochen: %v", err)
	}
	if err := ruf("testdaten/demo.sicherung", demoZuordnung(t)); err != nil {
		t.Error(err)
	}
}

// Ausgabe des Leseprogramms: Umbrüche, Tabs, fehlende Werte, Windows-Zeilenende, sehr lange Zeilen
func TestSicherungZeilen(t *testing.T) {
	tab := &sTabelle{Tabelle: "x", Spalten: map[string]string{"a": "eins", "b": "drei"}, Nur: map[string][]string{"zwei": {"7", ""}}}
	tab.Aufbau = hashText("eins,zwei,drei")
	kopf := "-- Kommentar\nSET x;\nCOPY s.x (eins, \"zwei\", drei) FROM stdin;\n"
	lang := strings.Repeat("y", 600_000)
	lies := func(s string) (aus []string, err error) {
		l := &sLeser{ctx: context.Background()}
		err = l.zeilen(strings.NewReader(s), tab, []string{"b", "a", "c"}, false, func(z *sZeile) {
			b := "-"
			if z.b(0) != nil {
				b = z.text(0)
			}
			if z.b(2) != nil {
				t.Error("nicht angegebene Spalte hat einen Wert")
			}
			aus = append(aus, z.text(1)+"|"+b)
		})
		return
	}
	for _, ende := range []string{"\n", "\r\n"} {
		s := kopf + `a\\b` + "\t7\t" + `x\ty\nz` + "\n1\t\\N\t\\N\n2\t3\tweg\n" + lang + "\t7\t\n\\.\n\n-- fertig\n"
		aus, err := lies(strings.ReplaceAll(s, "\n", ende))
		if err != nil || strings.Join(aus, ";") != `a\b|x y z;1|-;`+lang+"|" {
			t.Errorf("%v %.60q", err, aus)
		}
	}
	for name, s := range map[string]string{"ohne Ende": kopf + "1\t7\t2\n", "ohne Kopf": "nichts\n", "Spalte fehlt": kopf + "1\t7\n\\.\n"} {
		if _, err := lies(s); err != sBeschaedigt {
			t.Errorf("%s: %v", name, err)
		}
	}
	if _, err := lies(strings.Replace(kopf, "drei", "drei, vier", 1) + "\\.\n"); err != sAufbau {
		t.Errorf("neue Spalte: %v", err)
	}
}

func hashText(s string) string { h, _ := dateiHashText(s); return h }
func dateiHashText(s string) (string, error) {
	p, err := os.CreateTemp("", "ph-test")
	if err != nil {
		return "", err
	}
	defer os.Remove(p.Name())
	_, _ = p.WriteString(s)
	_ = p.Close()
	return dateiHash(p.Name())
}

func TestSicherungWerte(t *testing.T) {
	for s, soll := range map[string]int64{"1": 1e9, "12.7404": 12740400000, "-0.5": -5e8, "0.0000000015": 2, "0.0000000014": 1, ".5": 5e8, "0": 0} {
		if n, ok := sDezimal([]byte(s)); !ok || n != soll {
			t.Errorf("%s: %d %v", s, n, ok)
		}
	}
	for _, s := range []string{"", "-", "1e3", "NaN", "1.2.3", "99999999999", "Erika"} {
		if n, ok := sDezimal([]byte(s)); ok {
			t.Errorf("%q angenommen: %d", s, n)
		}
	}
	for s, soll := range map[string]int32{ // letzte Sonntage: 29.3.2026 und 25.10.2026
		"2026-09-30 22:00:00+00": 20261001, "2026-09-30 21:59:59.5+00": 20260930, "2026-12-31 23:00:00+00": 20270101, "2026-12-31 22:59:59+00": 20261231,
		"2026-03-29 00:59:59+00": 20260329, "2026-10-24 22:30:00+00": 20261025, "2026-10-25 22:30:00+00": 20261025, "2026-10-25 23:00:00+00": 20261026, "2026-07-01 03:30:00+05:30": 20260701} {
		if tag, ok := sZeitTag([]byte(s)); !ok || tag != soll {
			t.Errorf("%s: %d %v", s, tag, ok)
		}
	}
	if quartalVon(20261001) != quartalAus("2026-4") || quartalText(quartalVon(20260331)) != "2026-1" || quartalBeginn(quartalAus("2026-3")) != 20260701 || quartalText(quartalAus("2026-1")-1) != "2025-4" {
		t.Error("Quartale")
	}
	for z, soll := range map[string]string{"03230": "03230", "IGEL9": "IGEL9", "Meier": sEigene, "Meier1": sEigene, "1.1.80": sEigene, "123456": sEigene, "Botox": sEigene, "": sEigene, "F32.1": sEigene, "1961-07-04": sEigene, "A5855": "A5855", "2.5": "2.5"} {
		if zifferForm(z) != soll {
			t.Errorf("Form von %q: %s", z, zifferForm(z))
		}
	}
	a, _ := kennungAus([]byte("0123456789abcdef0123456789abcdef0123"))
	b, _ := kennungAus([]byte("0123456789abcdef0123456789abcdef012x"))
	if a == b {
		t.Error("Kennungen gleich")
	}
}

func TestSicherungMuster(t *testing.T) {
	var d struct{ Faelle [][]any }
	roh, err := os.ReadFile(modulBeispiele + "muster.json")
	if err != nil || json.Unmarshal(roh, &d) != nil || len(d.Faelle) < 10 {
		t.Fatal("muster.json", err)
	}
	for _, f := range d.Faelle {
		if zifferPasst(f[0].(string), f[1].(string), f[2].(string)) != f[3].(bool) {
			t.Errorf("%v", f)
		}
	}
}

func TestSicherungVorgabenPruefen(t *testing.T) {
	gut := `{"format":1,"quartale":["2026-4"],"gruppen":[{"id":"a","b":"ebm","ziffern":["89*"]}]}`
	if _, err := vorgabenLesen([]byte(gut)); err != nil {
		t.Fatal(err)
	}
	schema, _ := os.ReadFile("../../../modules/auswertung/lib/vorgaben.schema.json")
	for _, x := range [][2]string{{`"2026-4"`, `"2026-5"`}, {`"2026-4"`, `"2026-4","2026-4"`}, {`"ebm"`, `"goae"`}, {`"89*"`, `"*"`}, {`"89*"`, ``}, {`"format":1`, `"format":2`}, {`"id":"a"`, `"id":"a","name":"x"`},
		{`"id":"a"`, `"id":"a","alter":[5]`}, {`}]}`, `}],"zeit":{"grenze":1,"minuten":{}}}`}, {`}]}`, `}],"abfrage":"x"}`}} {
		s := strings.Replace(gut, x[0], x[1], 1)
		if _, err := vorgabenLesen([]byte(s)); err == nil {
			t.Errorf("angenommen: %s", s)
		}
		// Das Schema des Moduls lehnt dasselbe ab (doppelte Quartale prüft es nicht)
		if d, _ := jsonWert([]byte(s)); !strings.Contains(s, `"2026-4","2026-4"`) && schemaPruefen(schema, d) == nil {
			t.Errorf("Schema nimmt an: %s", s)
		}
	}
}

func TestSicherungZuordnungPruefen(t *testing.T) {
	roh, _ := os.ReadFile("testdaten/zuordnung-demo.json")
	if z := demoZuordnung(t); z.Pruef != pruef16(roh) || z.Quartalszahl.Mal != 10 || z.Sicherung.Zeiten[1] != "20:00" {
		t.Errorf("%+v", z)
	}
	mitBom := append([]byte("\xef\xbb\xbf"), roh...) // vom Windows-Editor gespeichert
	if z, err := zuordnungLesen(mitBom); err != nil || z.Pruef != pruef16(mitBom) {
		t.Error("mit BOM:", err)
	}
	for _, x := range [][2]string{{`"erlaubt": ["summen", "verzeichnis", "hinweise", "rechnungen"]`, `"erlaubt": []`}, {`"erlaubt": ["summen", "verzeichnis"`, `"erlaubt": ["summen", "alles"`}, {`"nummer": "kundennr",`, ``}, {`"diagnose_im_fall"`, `"diagnosen"`}, {`"schema": "demo"`, `"schema": "demo; x"`}, {`"tabelle": "mitglied"`, `"tabelle": "mitglied --file=x"`}, {`"name": "Demo"`, `"name": "Demo", "befehl": "x"`},
		{`"*-demo.sicherung"`, `"../*.x"`}, {`"kuerzel": "zeichen"`, `"kuerzel": "zeichen", "nachname": "x"`}, {`"praxisherz-sicherung-zuordnung"`, `"x"`}, {`"12:00"`, `"25:00"`}, {`"format": 1,`, ``}} {
		if !strings.Contains(string(roh), x[0]) {
			t.Fatalf("nicht gefunden: %s", x[0])
		}
		if _, err := zuordnungLesen([]byte(strings.Replace(string(roh), x[0], x[1], 1))); err == nil {
			t.Errorf("angenommen: %s", x[1])
		}
	}
}

func TestSicherungHuelle(t *testing.T) {
	var h struct {
		Platz, Lauf, Schluessel, Gepackt string
		Einmal                           string `json:"einmal_geheim"`
		Paket                            sPaket
	}
	roh, err := os.ReadFile(modulBeispiele + "huelle.json")
	if err != nil || json.Unmarshal(roh, &h) != nil {
		t.Fatal(err)
	}
	b := func(s string) []byte { x, _ := base64.RawURLEncoding.DecodeString(s); return x }
	k, err := ecdh.X25519().NewPrivateKey(b(h.Einmal))
	if err != nil {
		t.Fatal(err)
	}
	p, err := paketMit(b(h.Gepackt), sAntwort{Platz: h.Platz, Lauf: h.Lauf, Schluessel: h.Schluessel}, "", k, b(h.Paket.Iv))
	if err != nil || *p != h.Paket {
		t.Errorf("Paket weicht ab: %v", err)
	}
	for _, s := range []string{"", "xx", base64.RawURLEncoding.EncodeToString(make([]byte, 32))} { // auch der Null-Schlüssel
		if _, err := paketBauen([]byte("x"), sAntwort{Schluessel: s}, ""); err == nil {
			t.Errorf("Schlüssel %q angenommen", s)
		}
	}
}

func TestSicherungZeiten(t *testing.T) {
	z := demoZuordnung(t)
	ohne := func() []string { return []string{"systemd", "xy_restore", "datenbank"} }
	um := func(h, m int) time.Time { return time.Date(2026, 12, 20, h, m, 0, 0, time.Local) }
	for _, x := range []struct {
		h, m int
		zu   bool
	}{{11, 39, false}, {11, 40, true}, {12, 44, true}, {12, 45, false}, {19, 50, true}, {21, 0, false}} {
		if gesperrt(z, um(x.h, x.m), ohne) != x.zu {
			t.Errorf("%d:%d", x.h, x.m)
		}
	}
	z.Sicherung.Zeiten = []string{"23:50"}
	if !gesperrt(z, um(0, 20), ohne) || gesperrt(z, um(0, 40), ohne) {
		t.Error("über Mitternacht")
	}
	if !gesperrt(z, um(3, 0), func() []string { return []string{"AB_Dump.exe"} }) {
		t.Error("laufende Sicherung")
	}
	if !imFenster(um(21, 0)) || !imFenster(um(4, 59)) || imFenster(um(5, 0)) || imFenster(um(20, 59)) {
		t.Error("Fenster")
	}
	if len(prozessNamen()) == 0 {
		t.Error("keine Prozesse")
	}
}

func TestSicherungDateien(t *testing.T) {
	z := demoZuordnung(t)
	jetzt := time.Now()
	z.Sicherung.Ordner = t.TempDir()
	datei := func(name string, vor time.Duration) {
		p := filepath.Join(z.Sicherung.Ordner, name)
		_ = os.WriteFile(p, []byte("x"), 0o600)
		_ = os.Chtimes(p, jetzt.Add(-vor), jetzt.Add(-vor))
	}
	if _, err := sicherungenFinden(z, jetzt); err != sKeine {
		t.Error(err)
	}
	datei("anderes.txt", time.Hour)
	datei("a-demo.sicherung", 8*24*time.Hour)
	if _, err := sicherungenFinden(z, jetzt); err != sAlt {
		t.Error(err)
	}
	for i, n := range []string{"b", "c", "d", "e"} {
		datei(n+"-Demo.sicherung", time.Duration(i+1)*12*time.Hour)
	}
	datei("f-demo.sicherung", time.Minute) // noch zu frisch
	_ = os.Symlink("/etc/passwd", filepath.Join(z.Sicherung.Ordner, "g-demo.sicherung"))
	l, err := sicherungenFinden(z, jetzt)
	if err != nil || len(l) != 3 || filepath.Base(l[0].pfad) != "b-Demo.sicherung" || len(l[0].kennung()) != 64 || l[0].kennung() == l[1].kennung() {
		t.Errorf("%v %+v", err, l)
	}
	// T2med legt je Vollsicherung einen eigenen Ordner an: Unterordner zählen mit, Verknüpfungen auf Ordner und zu tiefe Ordner nie.
	fremd := t.TempDir()
	alt := z.Sicherung.Ordner
	for _, x := range []string{filepath.Join(alt, "voll 1"), filepath.Join(alt, "voll 1", "2", "3"), filepath.Join(alt, "voll 1", "2", "3", "4"), fremd} {
		_ = os.MkdirAll(x, 0o700)
	}
	z.Sicherung.Ordner = filepath.Join(alt, "voll 1")
	datei("u-demo.sicherung", 3*time.Hour)
	z.Sicherung.Ordner = filepath.Join(alt, "voll 1", "2", "3")
	datei("v-demo.sicherung", 4*time.Hour)
	z.Sicherung.Ordner = filepath.Join(alt, "voll 1", "2", "3", "4")
	datei("tief-demo.sicherung", 2*time.Hour)
	z.Sicherung.Ordner = fremd
	datei("fremd-demo.sicherung", 2*time.Hour)
	z.Sicherung.Ordner = alt
	_ = os.Symlink(fremd, filepath.Join(alt, "zeiger"))
	if l, err = sicherungenFinden(z, jetzt); err != nil || len(l) != 3 || filepath.Base(l[0].pfad) != "u-demo.sicherung" || filepath.Base(l[1].pfad) != "v-demo.sicherung" {
		t.Errorf("Unterordner: %v %+v", err, l)
	}
}

// Nachgestelltes Modul Auswertung
type testModul struct {
	mu       sync.Mutex
	weiter   bool
	rufe     []string
	vorgaben string
	klar     []string
	geheim   *ecdh.PrivateKey
}

func (m *testModul) ServeHTTP(w http.ResponseWriter, r *http.Request) {
	m.mu.Lock()
	defer m.mu.Unlock()
	var d struct {
		Action, Grund, Zuordnung, Sicherung, Stand, Marke, Lauf string
		Paket                                                   sPaket
	}
	b, _ := io.ReadAll(r.Body)
	if r.Header.Get("Authorization") != "Bearer zugang" || r.URL.Path != "/agent/auswertung" || json.Unmarshal(b, &d) != nil {
		w.WriteHeader(403)
		return
	}
	m.rufe = append(m.rufe, strings.TrimSpace(d.Action+" "+d.Grund))
	if d.Action != "bereit" {
		_, _ = w.Write([]byte(`{"ok":true}`))
		return
	}
	_ = json.NewEncoder(w).Encode(map[string]any{"weiter": m.weiter, "lauf": strings.Repeat("a", 32), "platz": "0123456789abcdef",
		"schluessel": base64.RawURLEncoding.EncodeToString(m.geheim.PublicKey().Bytes()), "vorgaben": m.vorgaben})
}

func (m *testModul) neu() string {
	m.mu.Lock()
	defer m.mu.Unlock()
	s := strings.Join(m.rufe, ",")
	m.rufe = nil
	return s
}

func testWache(t *testing.T) (*sWache, *testModul, *time.Time, func(string)) {
	t.Helper()
	vorgaben, _ := os.ReadFile(modulBeispiele + "vorgaben.json")
	g, _ := ecdh.X25519().NewPrivateKey([]byte(strings.Repeat("k", 32)))
	m := &testModul{weiter: true, vorgaben: string(vorgaben), geheim: g}
	srv := httptest.NewServer(m)
	t.Cleanup(srv.Close)
	ordner, sicher := t.TempDir(), t.TempDir()
	roh, _ := os.ReadFile("testdaten/zuordnung-demo.json")
	_ = os.WriteFile(filepath.Join(ordner, sDateiZuordnung), []byte(strings.Replace(string(roh), "/srv/demo/sicherung", sicher, 1)), 0o600)
	uhr := time.Date(2026, 12, 20, 22, 0, 0, 0, time.Local)
	w := neueWache(ordner, "", "summen")
	w.jetzt, w.prozesse, w.takt = func() time.Time { return uhr }, func() []string { return nil }, 5*time.Millisecond
	w.lauf = func(context.Context, sAuftrag) (sAusgabe, error) {
		return sAusgabe{Summen: json.RawMessage(`{"stand":"x","a":1}`)}, nil
	}
	marke := func(s string) {
		w.setzen(&sWeg{client: srv.Client(), adresse: srv.URL + "/agent/auswertung", token: "zugang", marke: s})
	}
	p := filepath.Join(sicher, "1-demo.sicherung")
	_ = os.WriteFile(p, []byte("x"), 0o600)
	_ = os.Chtimes(p, uhr.Add(-2*time.Hour), uhr.Add(-2*time.Hour))
	return w, m, &uhr, marke
}

func (w *sWache) weiter(uhr *time.Time, um time.Duration, mal int) {
	for i := 0; i < mal; i++ {
		w.schritt()
		*uhr = uhr.Add(um)
	}
}

func TestSicherungWache(t *testing.T) {
	w, m, uhr, marke := testWache(t)
	stand := filepath.Join(w.ordner, sDateiStand)
	soll := func(was, erwartet string) {
		t.Helper()
		if ist := m.neu(); ist != erwartet {
			t.Errorf("%s: %q statt %q", was, ist, erwartet)
		}
	}
	w.weiter(uhr, time.Minute, 3)
	soll("ohne Freigabe von Praxisherz", "")
	marke("m1")
	w.weiter(uhr, 30*time.Second, 1)
	soll("Datei muss erst eine Minute unverändert liegen", "")
	w.weiter(uhr, 30*time.Second, 3)
	soll("erster Lauf", "bereit,summen")
	if b, _ := os.ReadFile(filepath.Join(w.ordner, sDateiVorgaben)); string(b) != m.vorgaben {
		t.Error("Vorgaben nicht gemerkt")
	}
	vorher, _ := os.Stat(stand)
	w.weiter(uhr, 5*time.Minute, 30)
	soll("gleiche Sicherung, gleiche Nacht", "")
	// nächste Sicherung, gleiches Ergebnis: gelesen, aber nicht gesendet
	z, _ := zuordnungLaden(w.ordner)
	neueste := filepath.Join(z.Sicherung.Ordner, "2-demo.sicherung")
	*uhr = time.Date(2026, 12, 21, 22, 0, 0, 0, time.Local)
	_ = os.WriteFile(neueste, []byte("yy"), 0o600)
	_ = os.Chtimes(neueste, uhr.Add(-2*time.Hour), uhr.Add(-2*time.Hour))
	w.weiter(uhr, 5*time.Minute, 10)
	soll("neue Sicherung, gleiche Zahlen", "bereit")
	// am nächsten Abend ohne neue Sicherung: einmal fragen (Vorgaben), nichts Neues, kein Schreiben
	m.weiter = false
	*uhr = uhr.Add(24 * time.Hour)
	vorher, _ = os.Stat(stand)
	w.weiter(uhr, 5*time.Minute, 30)
	soll("nächster Abend", "bereit")
	if nachher, _ := os.Stat(stand); !nachher.ModTime().Equal(vorher.ModTime()) {
		t.Error("Stand ohne Änderung geschrieben")
	}
	// tagsüber nichts, „Jetzt lesen“ sofort und immer gesendet
	*uhr = time.Date(2026, 12, 23, 10, 0, 0, 0, time.Local)
	w.weiter(uhr, 5*time.Minute, 3)
	soll("tagsüber", "")
	m.weiter = true
	marke("m2")
	w.weiter(uhr, 0, 2)
	soll("Jetzt lesen", "bereit,summen")
	// während der Sicherung nicht, danach schon
	marke("m3")
	w.prozesse = func() []string { return []string{"xy_dump"} }
	w.weiter(uhr, time.Minute, 5)
	soll("während der Sicherung", "")
	w.prozesse = func() []string { return nil }
	// läuft beim Lesen eine Sicherung an oder wird ausgeschaltet: abbrechen, nichts senden
	normal := w.lauf
	w.lauf = func(ctx context.Context, _ sAuftrag) (sAusgabe, error) {
		w.setzen(nil)
		select {
		case <-ctx.Done():
			return sAusgabe{}, ctx.Err()
		case <-time.After(5 * time.Second):
			t.Error("nicht abgebrochen")
			return sAusgabe{}, nil
		}
	}
	w.weiter(uhr, time.Minute, 2)
	soll("ausgeschaltet beim Lesen", "bereit")
	w.lauf = normal
	marke("m3")
	w.weiter(uhr, time.Minute, 2)
	soll("wieder eingeschaltet", "bereit,summen")
	b, _ := os.ReadFile(filepath.Join(w.ordner, "starter.log"))
	if strings.Contains(string(b), z.Sicherung.Ordner) || strings.Count(string(b), "\n") > 4 {
		t.Errorf("Protokoll: %s", b)
	}
	// Neustart des Dienstes am selben Tag: nichts von vorn
	n := neueWache(w.ordner, "", "summen")
	n.jetzt, n.prozesse, n.lauf, n.weg = w.jetzt, w.prozesse, w.lauf, w.weg
	n.weiter(uhr, time.Minute, 5)
	soll("nach Neustart", "")
}

func TestSicherungWacheGruende(t *testing.T) {
	w, m, uhr, marke := testWache(t)
	soll := func(was, erwartet string) {
		t.Helper()
		if ist := m.neu(); ist != erwartet {
			t.Errorf("%s: %q statt %q", was, ist, erwartet)
		}
	}
	g := sAufbau
	laeufe := 0
	w.lauf = func(context.Context, sAuftrag) (sAusgabe, error) { laeufe++; return sAusgabe{Grund: g}, nil }
	marke("m1")
	w.weiter(uhr, 5*time.Minute, 40)
	soll("Aufbau", "bereit,abbruch aufbau")
	marke("m2")
	w.weiter(uhr, 5*time.Minute, 10)
	soll("„Jetzt lesen“ hilft nicht, sagt aber warum", "abbruch aufbau")
	if laeufe != 1 {
		t.Errorf("%d Läufe", laeufe)
	}
	// Ein neuer Agent versucht es nach „Jetzt lesen“ noch einmal, mit derselben Zuordnung
	w.stand.Agent = "2.31.0"
	roh, _ := json.Marshal(w.stand)
	_ = os.WriteFile(standDatei(w.ordner, "summen"), roh, 0o600)
	w.gelesen = false
	marke("m3")
	w.weiter(uhr, 5*time.Minute, 10)
	soll("neuer Agent", "bereit,abbruch aufbau")
	if laeufe != 2 {
		t.Errorf("%d Läufe mit neuem Agent", laeufe)
	}
	// neue Zuordnung: von vorn
	p := filepath.Join(w.ordner, sDateiZuordnung)
	b, _ := os.ReadFile(p)
	_ = os.WriteFile(p, append(b, '\n'), 0o600)
	g = sBeschaedigt
	*uhr = time.Date(2026, 12, 21, 22, 0, 0, 0, time.Local)
	w.weiter(uhr, 5*time.Minute, 10)
	soll("beschädigt", "bereit,abbruch beschaedigt")
	_ = os.Remove(p)
	w.weiter(uhr, 5*time.Minute, 10)
	soll("ohne Zuordnung", "abbruch werkzeug")
	log, _ := os.ReadFile(filepath.Join(w.ordner, "starter.log"))
	if n := strings.Count(string(log), "\n"); n != 4 { // einmal mehr für den neuen Agent
		t.Errorf("Protokoll: %s", log)
	}
}

// Ganzer Weg: eigener Prozess wie im Dienst, Einspielen, Summen-Datei, Entfernen
func TestSicherungBefehle(t *testing.T) {
	werkzeug := demoWerkzeug(t)
	ordner, sicher := t.TempDir(), t.TempDir()
	roh, _ := os.ReadFile("testdaten/zuordnung-demo.json")
	zuordnung := strings.NewReplacer("/srv/demo/sicherung", sicher, "/usr/local/bin/demo-lesen", werkzeug, `["12:00", "20:00"]`, `["`+time.Now().Add(12*time.Hour).Format("15:04")+`"]`).Replace(string(roh))
	datei := filepath.Join(t.TempDir(), "z.json")
	_ = os.WriteFile(datei, []byte(zuordnung), 0o600)
	ganz := demoVonHeute(t)
	p := filepath.Join(sicher, "1-demo.sicherung")
	_ = os.WriteFile(p, ganz, 0o600)
	_ = os.Chtimes(p, time.Now().Add(-time.Hour), time.Now().Add(-time.Hour))
	ruf := func(ein string, args ...string) (string, int) {
		var aus strings.Builder
		ende := sicherungBefehl(args, ordner, strings.NewReader(ein), &aus)
		return aus.String(), ende
	}
	sBesitzer = uint32(os.Geteuid())
	defer func() { sBesitzer = 0 }()
	if aus, ende := ruf("ja\n", "--sicherung-einrichten", datei); ende != 1 || !strings.Contains(aus, "noch nicht eingerichtet") {
		t.Error(ende, aus)
	}
	_ = os.WriteFile(filepath.Join(ordner, "client.json"), []byte("{}"), 0o600)
	if aus, ende := ruf("nein\n", "--sicherung-einrichten", datei); ende != 1 || zuordnungDa(ordner) || !strings.Contains(aus, "Namen, Geburtsdaten") {
		t.Error(ende, aus)
	}
	aus, ende := ruf("ja\n", "--sicherung-einrichten", datei)
	if ende != 0 || !zuordnungDa(ordner) || !strings.Contains(aus, "Die letzte fertige Datensicherung ist vom") {
		t.Fatal(ende, aus)
	}
	if st, _ := os.Stat(filepath.Join(ordner, sDateiZuordnung)); st.Mode().Perm() != 0o600 {
		t.Error("Zuordnung nicht geschützt")
	}
	ziel := filepath.Join(t.TempDir(), "summen.json")
	if aus, ende := ruf("", "--sicherung-datei", ziel); ende != 0 {
		t.Fatal(aus)
	}
	var e sErgebnis
	b, _ := os.ReadFile(ziel)
	if json.Unmarshal(b, &e) != nil || len(e.Quartale) != 9 || e.Vorgaben != "" || len(e.Quartale[8].Gruppen) != 0 {
		t.Errorf("%.200s", b)
	}
	ziel = filepath.Join(t.TempDir(), "werte.txt")
	if aus, ende := ruf("", "--sicherung-werte", ziel); ende != 0 || !strings.Contains(aus, "an den Hersteller geben") {
		t.Fatal(aus)
	}
	if b, _ := os.ReadFile(ziel); strings.Count(string(b), "nicht in der Zuordnung\r\n") != 3 || strings.Contains(strings.ReplaceAll(string(b), "\r\n", ""), "\n") {
		t.Errorf("%s", b)
	}
	// so ruft der Dienst den Lauf auf
	var s strings.Builder
	auftrag, _ := json.Marshal(sAuftrag{Datei: p, Stand: time.Now().Unix()})
	sicherungLaufBefehl(ordner, strings.NewReader(string(auftrag)), &s)
	if !strings.HasPrefix(s.String(), `{"summen":{"format":1`) {
		t.Errorf("%.200s", s.String())
	}
	if _, ende := ruf("", "--sicherung-aus"); ende != 0 || zuordnungDa(ordner) {
		t.Error("nicht entfernt")
	}
	// Leseprogramm, das andere ändern dürfen
	sBesitzer = 0
	unsicher := filepath.Join(t.TempDir(), "lesen")
	_ = os.WriteFile(unsicher, []byte("x"), 0o777)
	if nurAdminAendert(unsicher) {
		t.Error("änderbares Programm angenommen")
	}
	if !nurAdminAendert("/bin/sh") {
		t.Error("/bin/sh abgelehnt")
	}
}

func TestSicherungWindowsRechte(t *testing.T) {
	const programme = "O:S-1-5-80-956008885-3418522649-1831038044-1853292631-2271478464G:SYD:PAI(A;;FA;;;SY)(A;;0x1200a9;;;BA)(A;;0x1200a9;;;BU)(A;OICIIO;GA;;;CO)(A;;0x1200a9;;;S-1-15-2-1)"
	const laufwerk = "O:SYG:SYD:AI(A;OICIID;FA;;;BA)(A;OICIID;FA;;;SY)(A;OICIID;0x1301bf;;;AU)(A;OICIID;0x1200a9;;;BU)" // zweites Laufwerk: Angemeldete dürfen ändern
	const programData = "O:SYG:SYD:PAI(A;OICI;FA;;;SY)(A;OICI;FA;;;BA)(A;OICIIO;GA;;;CO)(A;OICI;0x1200a9;;;BU)(A;CI;DCLCRPCR;;;BU)"
	for _, x := range []struct {
		s     string
		maske uint32
		gut   bool
	}{{programme, sddlSchreiben, true}, {laufwerk, sddlSchreiben, false}, {laufwerk, sddlUebernehmen, false}, {programData, sddlUebernehmen, true}, {programData, sddlSchreiben, false},
		{"O:BAG:BAD:(A;;FA;;;SY)(A;;FA;;;BA)", sddlSchreiben, true}, {"O:BUG:BAD:(A;;FA;;;SY)", sddlSchreiben, false}, {"O:BAG:BAD:(A;;FW;;;WD)", sddlSchreiben, false}, {"O:BA", sddlSchreiben, false},
		{"O:BAD:NO_ACCESS_CONTROL", sddlSchreiben, false}, {"", sddlSchreiben, false}, {"O:BAD:(A;;QQ;;;WD)", sddlSchreiben, false}, {"O:BAD:(A;CIOI;FA;;;WD)", sddlSchreiben, false}} {
		if sddlGeschuetzt(x.s, x.maske) != x.gut {
			t.Errorf("%s (%x)", x.s, x.maske)
		}
	}
}

// Auf dem T2med-Server kommt eine neue Fassung des Agents nur von Hand.
func TestSicherungKeineSelbstaktualisierung(t *testing.T) {
	ordner := t.TempDir()
	programm := filepath.Join(ordner, "programm")
	_ = os.WriteFile(programm, []byte("alt"), 0o700)
	a := &Agent{Ordner: ordner, Programm: programm, Plattform: &testPlattform{ordner: ordner}, cfg: &Config{ServerAdresse: "https://127.0.0.1:1"}, Client: &http.Client{Timeout: time.Second}}
	s := &Soll{Programme: map[string]string{assetName: strings.Repeat("0", 64)}}
	_ = os.WriteFile(filepath.Join(ordner, sDateiZuordnung), []byte("{}"), 0o600)
	_ = a.angleichen(s)
	if a.updateFehlerSoll != "" {
		t.Error("Aktualisierung versucht")
	}
	_ = os.Remove(filepath.Join(ordner, sDateiZuordnung))
	_ = a.angleichen(s)
	if a.updateFehlerSoll == "" {
		t.Error("ohne Zuordnung keine Aktualisierung mehr")
	}
}

func TestWertForm(t *testing.T) {
	for ein, soll := range map[string]string{"-12.50": "„-99.99“", "Erika 1950-10-20": "„AAAAA 9999-99-99“", "Käse": "„AAAA“", strings.Repeat("7", 40): "„" + strings.Repeat("9", 24) + "…“"} {
		if ist := wertForm([]byte(ein)); ist != soll {
			t.Errorf("%s: %s", ein, ist)
		}
	}
	r := &sRechner{wo: "fall", spalten: []string{"id", "faktor"}, zeile: &sZeile{roh: []byte("x1\t-3\t"), start: []int{0, 3, 6}, spalten: []int{0, 1}}}
	r.dez(r.zeile.b(1))
	r.dez(r.zeile.b(1))
	if err := r.nichtPassend(7); !errors.Is(err, sWerte) || !strings.Contains(err.Error(), "2 × fall.faktor „-9“") {
		t.Error(err)
	}
}

// Alte Fälle mit einem Platzhalter statt eines Quartals: Der Beginn gilt, und das Lesen hält nicht an,
// solange es wenige von allen Fällen sind. Steht dort überall Falsches, hält es weiter an.
func TestFallOhneGlaubwuerdigesQuartal(t *testing.T) {
	z := demoZuordnung(t)
	mal, plus := int64(z.Quartalszahl.Mal), int64(z.Quartalszahl.Plus)
	fall := func(r *sRechner, quartal int64) int32 {
		roh := fmt.Sprintf("a\t17\tb\t%d\t2012-05-03\t", quartal)
		r.wo, r.spalten = "fall", []string{"id", "klasse", "vertrag", "quartal", "beginn"}
		r.zeile = &sZeile{roh: []byte(roh), spalten: []int{0, 1, 2, 3, 4}, start: []int{0}}
		for i, c := range roh {
			if c == '\t' {
				r.zeile.start = append(r.zeile.start, i+1)
			}
		}
		return r.quartalszahl(r.zeile)
	}
	r := &sRechner{z: z}
	for i := 0; i < 5000; i++ {
		if q := fall(r, 2020*mal+3+plus); q != 2020*4+2 {
			t.Fatalf("Quartal %d", q)
		}
	}
	for i := 0; i < 50; i++ {
		if q := fall(r, 1900*mal+1+plus); q != 2012*4+1 {
			t.Fatalf("Platzhalter: Quartal %d", q)
		}
	}
	if r.fehl != 0 || r.quartalFehl != 50 || r.zuViele(r.fehl, 1000) {
		t.Fatalf("wenige Platzhalter halten an: %d %d", r.fehl, r.quartalFehl)
	}
	for i := 0; i < 100; i++ {
		fall(r, 12)
	}
	if !r.zuViele(r.fehl, 1000000) || !strings.Contains(r.nichtPassend(1).Error(), "fall.quartal") {
		t.Fatal("viele falsche Quartale halten nicht an")
	}
}
