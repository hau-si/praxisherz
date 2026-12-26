//go:build linux

package main

// Angaben zur Datensicherung je T2med-Server: Zustimmung, Prüfung, Suche. Nur erfundene Pfade und die Zuordnung aus testdaten.

import (
	"context"
	"encoding/json"
	"fmt"
	"net/http"
	"os"
	"path/filepath"
	"regexp"
	"strings"
	"testing"
	"time"
)

type serverProbe struct {
	t                                *testing.T
	ordner, werkzeug, alt, neu, demo string
	a                                *Agent
}

// neueServerProbe: Datenordner des Agents, zwei Ordner mit Sicherungen, echtes Leseprogramm
func neueServerProbe(t *testing.T) *serverProbe {
	t.Helper()
	p := &serverProbe{t: t, werkzeug: demoWerkzeug(t), ordner: t.TempDir(), alt: t.TempDir(), neu: t.TempDir()}
	if alle, _ := filepath.Glob("/usr/lib/postgresql/*/bin/pg_restore"); len(alle) > 0 { // /usr/bin/pg_restore ist nur eine Verknüpfung
		p.werkzeug = alle[len(alle)-1]
	}
	if !ohneVerknuepfung(p.werkzeug) {
		t.Skip("Leseprogramm nur als Verknüpfung")
	}
	roh, _ := os.ReadFile("testdaten/zuordnung-demo.json")
	p.demo = strings.NewReplacer("/srv/demo/sicherung", p.alt, "/usr/local/bin/demo-lesen", p.werkzeug).Replace(string(roh))
	_ = os.WriteFile(filepath.Join(p.ordner, "client.json"), []byte("{}"), 0o600)
	sBesitzer = uint32(os.Geteuid())
	t.Cleanup(func() { sBesitzer = 0 })
	p.a = &Agent{Ordner: p.ordner, mtls: http.DefaultClient}
	p.a.ac.Gebunden = true
	return p
}

func (p *serverProbe) ohne(felder ...string) string { // Datei für alle Praxen
	s := p.demo
	for _, f := range felder {
		s = regexp.MustCompile(`"`+f+`": (\[[^\]]*\]|"[^"]*")(, )?`).ReplaceAllString(s, "")
	}
	return regexp.MustCompile(`, }`).ReplaceAllString(s, "}")
}

func (p *serverProbe) soll(ordner, werkzeug string, zeiten ...string) {
	d := &sAngabenSoll{sWunsch: sWunsch{sOrt{ordner, werkzeug}, zeiten, pruef16([]byte(fmt.Sprint(ordner, werkzeug, zeiten)))}}
	p.a.angabenAngebot(d)
}

func (p *serverProbe) ruf(ein string, args ...string) (string, int) {
	var aus strings.Builder
	ende := sicherungBefehl(append([]string{"--sicherung-einrichten"}, args...), p.ordner, strings.NewReader(ein), &aus)
	return aus.String(), ende
}

func (p *serverProbe) z() *sZuordnung {
	p.t.Helper()
	z, err := zuordnungLaden(p.ordner)
	if err != nil || z == nil {
		p.t.Fatal(z, err)
	}
	return z
}

func (p *serverProbe) hand(inhalt string) string {
	d := filepath.Join(p.t.TempDir(), "z.json")
	_ = os.WriteFile(d, []byte(inhalt), 0o600)
	return d
}

func TestServerAngabenZustimmen(t *testing.T) {
	p := neueServerProbe(t)
	datei := []byte(p.demo)
	if aus, ende := p.ruf("ja\n", p.hand(p.demo)); ende != 0 || strings.Contains(aus, "DATENSICHERUNG AUF") {
		t.Fatal(ende, aus)
	}
	if _, err := os.Stat(filepath.Join(p.ordner, sDateiFreigabe)); err == nil || p.z().Kennung != p.z().Pruef {
		t.Error("ohne Angaben muss alles bleiben wie bisher")
	}
	// Uhrzeiten allein gelten sofort und fragen niemanden
	p.soll("", "", "07:30")
	if z := p.z(); z.Sicherung.Zeiten[0] != "07:30" || z.Sicherung.Ordner != p.alt || z.Kennung != z.Pruef || angabenBericht(p.ordner)["stand"] != "gilt" {
		t.Error("Uhrzeiten", z.Sicherung, angabenBericht(p.ordner))
	}
	// Dieselben Angaben wie in der Datei: nichts zu fragen
	p.soll(p.alt, p.werkzeug)
	if angabenBericht(p.ordner)["stand"] != "gilt" {
		t.Error("gleiche Angaben fragen nach Zustimmung")
	}
	// Neuer Ordner: liegt nur bereit, gelesen wird weiter mit dem alten; das Fenster zeigt alt und neu
	p.soll(p.neu, "", "07:30")
	if b := angabenBericht(p.ordner); p.z().Sicherung.Ordner != p.alt || b["stand"] != "wartet" || b["ordner"] != p.alt || b["zahl"] != 0 {
		t.Fatal("ohne Zustimmung geändert", b)
	}
	aus, ende := p.ruf("nein\n")
	if ende != 1 || p.z().Sicherung.Ordner != p.alt || !strings.Contains(aus, "bisher: "+p.alt) || !strings.Contains(aus, "neu: "+p.neu) || !strings.Contains(aus, "bleibt: "+p.werkzeug) || strings.Contains(aus, "SUMMEN") {
		t.Error(ende, aus)
	}
	if aus, ende := p.ruf("ja\n"); ende != 0 || !strings.Contains(aus, "gelten jetzt") {
		t.Fatal(ende, aus)
	}
	z := p.z()
	if jetzt, _ := os.ReadFile(filepath.Join(p.ordner, sDateiZuordnung)); z.Sicherung.Ordner != p.neu || z.Sicherung.Werkzeug != p.werkzeug || z.Pruef == z.Kennung || string(jetzt) != string(datei) {
		t.Error("nach der Zustimmung", z.Sicherung, z.Kennung)
	}
	if st, err := os.Stat(filepath.Join(p.ordner, sDateiFreigabe)); err != nil || st.Mode().Perm() != 0o600 {
		t.Error("Freigabe nicht geschützt")
	}
	b := angabenBericht(p.ordner)
	if b["stand"] != "gilt" || b["seit"].(int64) == 0 || b["ordner"] != p.neu || b["eigen"].(map[string]any)["ordner"] != p.alt {
		t.Error(b)
	}
	if aus, ende := p.ruf(""); ende != 1 || !strings.Contains(aus, "Es wartet keine neue") {
		t.Error(ende, aus)
	}
	// Feld geleert: zurück zur Angabe der Datei, auch das erst nach Zustimmung
	p.soll("", "")
	if p.z().Sicherung.Ordner != p.neu || angabenBericht(p.ordner)["stand"] != "wartet" {
		t.Error("Leeren gilt ohne Zustimmung")
	}
	// ausgeschaltet: Wartendes verfällt, Erlaubtes bleibt
	p.a.angabenAngebot(nil)
	if v, _ := vorschlagBereit(p.ordner); v != nil || p.z().Sicherung.Ordner != p.neu || len(p.a.angaben.melden(p.ordner, time.Now())) != 0 {
		t.Error("ausgeschaltet, wartet aber noch")
	}
	p.soll("", "")
	if _, ende := p.ruf("ja\n"); ende != 0 || p.z().Sicherung.Ordner != p.alt {
		t.Error("zurück zur Datei")
	}
	if _, err := os.Stat(filepath.Join(p.ordner, sDateiFreigabe)); err == nil {
		t.Error("leere Freigabe bleibt liegen")
	}
	log, _ := os.ReadFile(filepath.Join(p.ordner, "starter.log"))
	if strings.Contains(string(log), p.neu) || strings.Contains(string(log), p.alt) {
		t.Errorf("Pfad im Protokoll: %s", log)
	}
	if err := sicherungAus(p.ordner); err != nil || wunschLaden(p.ordner) != nil {
		t.Error(err)
	}
}

// Datei für alle Praxen: Ordner, Programm und Uhrzeiten fehlen. Eine Zustimmung für beides, der Lauf liest wirklich.
func TestServerDateiFuerAlle(t *testing.T) {
	k := testHersteller(t)
	p := neueServerProbe(t)
	alle := p.ohne("ordner", "werkzeug", "zeiten")
	z, err := zuordnungLesen([]byte(alle))
	if err != nil || !z.fehlt() || z.Sicherung.Muster == "" {
		t.Fatal(err)
	}
	liegt := func(inhalt string, nr int, fassung string) {
		_ = os.WriteFile(filepath.Join(p.ordner, sDateiGeladen), hPaketBauen(k, []byte(inhalt), nr, fassung, nil), 0o600)
	}
	liegt(alle, 3, "2026-12-26")
	// Noch nichts eingetragen: einspielen geht, sagt aber, was fehlt, und liest nichts
	if aus, ende := p.ruf("ja\n"); ende != 0 || !strings.Contains(aus, "Es fehlt noch etwas") || angabenBericht(p.ordner)["stand"] != "fehlt" {
		t.Fatal(ende, aus)
	}
	if e := sLauf(context.Background(), p.ordner, sAuftrag{Datei: "testdaten/demo.sicherung", Stand: demoStand.Unix()}); e.Grund != sWerkzeug {
		t.Error("liest ohne Angaben", e.Grund)
	}
	if _, err := sicherungenFinden(p.z(), time.Now()); err != sKeine {
		t.Error(err)
	}
	if err := sicherungAus(p.ordner); err != nil {
		t.Fatal(err)
	}
	// Beides neu: ein Fenster, ein Ja
	liegt(alle, 3, "2026-12-26")
	p.soll(p.neu, p.werkzeug, "12:00")
	if b := angabenBericht(p.ordner); b["stand"] != "wartet" {
		t.Error(b)
	}
	aus, ende := p.ruf("ja\n")
	if ende != 0 || strings.Count(aus, "Zustimmen?") != 1 || !strings.Contains(aus, "neu: "+p.neu) || !strings.Contains(aus, "neu: "+p.werkzeug) || !strings.Contains(aus, "- SUMMEN") || strings.Index(aus, p.neu) > strings.Index(aus, "- SUMMEN") {
		t.Fatal(ende, aus)
	}
	if da, nr := eingespielt(p.ordner); da != pruefVoll([]byte(alle)) || nr != 3 || p.z().fehlt() || angabenBericht(p.ordner)["stand"] != "gilt" {
		t.Error(da, nr, angabenBericht(p.ordner))
	}
	if e := sLauf(context.Background(), p.ordner, sAuftrag{Datei: "testdaten/demo.sicherung", Stand: demoStand.Unix()}); e.Grund != "" || len(e.Summen) == 0 {
		t.Error("liest nicht", e.Grund)
	}
	// Neue Fassung für alle: Die Angaben dieses Servers bleiben ohne neue Frage dazu
	liegt(strings.Replace(alle, "2026-12-26", "2027-01-15", 1), 4, "2027-01-15")
	if aus, ende := p.ruf("ja\n"); ende != 0 || strings.Contains(aus, "DATENSICHERUNG AUF") || p.z().Sicherung.Ordner != p.neu {
		t.Error(ende, aus)
	}
	// Bisher eine Datei mit allen Angaben, danach die für alle: Es gilt weiter, was hier schon galt
	_ = sicherungAus(p.ordner)
	if _, ende := p.ruf("ja\n", p.hand(p.demo)); ende != 0 {
		t.Fatal("von Hand")
	}
	p.soll("", "")
	liegt(alle, 5, "2026-12-26")
	if aus, ende := p.ruf("ja\n"); ende != 0 || p.z().fehlt() || p.z().Sicherung.Ordner != p.alt || p.z().Sicherung.Zeiten[1] != "20:00" || angabenBericht(p.ordner)["stand"] != "gilt" {
		t.Error("Umstieg auf die Datei für alle hält das Lesen an", aus, p.z().Sicherung)
	}
}

func TestServerAngabenPruefen(t *testing.T) {
	p := neueServerProbe(t)
	if _, ende := p.ruf("ja\n", p.hand(p.demo)); ende != 0 {
		t.Fatal("von Hand")
	}
	zeiger, dir := filepath.Join(t.TempDir(), "zeiger"), t.TempDir()
	_ = os.Symlink(p.neu, zeiger)
	lesezeiger, fremd, datei := filepath.Join(dir, "pg_restore"), filepath.Join(dir, "sh"), filepath.Join(dir, "datei")
	_ = os.Symlink(p.werkzeug, lesezeiger)
	_ = os.WriteFile(fremd, []byte("#!/bin/sh\n"), 0o700)
	_ = os.WriteFile(datei, nil, 0o600)
	offen := filepath.Join(t.TempDir(), "offen")
	_ = os.MkdirAll(offen, 0o700)
	_ = os.WriteFile(filepath.Join(offen, "pg_restore"), []byte("x"), 0o777)
	_ = os.Chmod(filepath.Join(offen, "pg_restore"), 0o777)
	for _, x := range []struct{ was, ordner, werkzeug, fehler string }{
		{"gibt es nicht", "/srv/gibt/es/nicht", "", "ordner"}, {"Datei statt Ordner", datei, "", "ordner"}, {"ganzes Laufwerk", "/.", "", "wurzel"}, {"Verknüpfung", zeiger, "", "verknuepfung"},
		{"unter einer Verknüpfung", zeiger + "/.", "", "verknuepfung"}, {"anderes Programm", "", fremd, "name"}, {"Programm fehlt", "", "/opt/demo/bin/pg_restore", "programm"}, {"Programm verlinkt", "", lesezeiger, "verknuepfung"},
		{"von allen änderbar", "", filepath.Join(offen, "pg_restore"), "rechte"},
	} {
		p.soll(x.ordner, x.werkzeug)
		b := angabenBericht(p.ordner)
		v, _ := vorschlagBereit(p.ordner)
		if b["stand"] != "fehler" || b["fehler"] != x.fehler || v != nil || p.z().Sicherung.Ordner != p.alt {
			t.Error(x.was, b, v)
		}
		if sOrtText[x.fehler] == "" {
			t.Error("ohne Worte:", x.fehler)
		}
	}
	// Unlesbare Pfade kommen gar nicht erst an: Zeilenumbruch und Richtungszeichen könnten im Fenster etwas anderes vortäuschen
	vorher, _ := os.ReadFile(filepath.Join(p.ordner, sDateiWunsch))
	for _, o := range []string{"/srv/a\nleseprogramm", "/srv/\u202eabc", "srv/relativ", `\\server\freigabe`, "//server/freigabe", `/\server\freigabe`, `/\.\GLOBALROOT\x`, `\/server/x`, "/srv/../etc", `C:\a:strom`, "/srv/*", "/" + strings.Repeat("a", 260)} {
		if p.soll(o, ""); pfadForm(o) {
			t.Error("angenommen:", o)
		}
	}
	p.soll("", "", "25:00")
	if nachher, _ := os.ReadFile(filepath.Join(p.ordner, sDateiWunsch)); string(vorher) != string(nachher) {
		t.Error("ungültige Angaben gespeichert")
	}
	for _, o := range []string{`D:\Demo Sicherung\Tag`, `C:/demo`, "/srv/Sicherung für T"} {
		if !pfadForm(o) {
			t.Error("abgelehnt:", o)
		}
	}
	// Zwischen Anzeigen und Ja geändert: gilt nicht
	weg := filepath.Join(p.neu, "gleich weg")
	_ = os.Mkdir(weg, 0o700)
	p.soll(weg, "")
	v, _ := vorschlagBereit(p.ordner)
	p.soll(p.neu, "")
	_ = os.Remove(weg)
	if _, err := v.uebernehmen(time.Now()); err == nil || p.z().Sicherung.Ordner != p.alt {
		t.Error("nicht noch einmal geprüft")
	}
	// Ordner verschwindet später, Leseprogramm hat eine Sicherung als zu neu abgelehnt
	p.soll("", "")
	st, _ := json.Marshal(sStand{Zuordnung: p.z().Kennung, Grund: sWerkzeug})
	_ = os.WriteFile(standDatei(p.ordner, "summen"), st, 0o600)
	if b := angabenBericht(p.ordner); b["programm"] != "alt" || b["stand"] != "gilt" {
		t.Error(b)
	}
	_ = os.Remove(p.alt)
	if b := angabenBericht(p.ordner); b["fehler"] != "ordner" {
		t.Error(b)
	}
}

func TestServerAngabenImDienst(t *testing.T) {
	p := neueServerProbe(t)
	p.a.ac.Gebunden = false
	p.soll(p.neu, "")
	if wunschLaden(p.ordner) != nil {
		t.Error("ohne eigenes Zertifikat angenommen")
	}
	p.a.ac.Gebunden = true
	if _, ende := p.ruf("ja\n", p.hand(p.demo)); ende != 0 {
		t.Fatal("von Hand")
	}
	laeufe := 0
	p.a.angaben.suchen = func(muster string) sFund {
		laeufe++
		if muster != "*-demo.sicherung" {
			t.Error(muster)
		}
		return sFund{Programme: []string{p.werkzeug}, Ordner: []sFundOrdner{}}
	}
	d := &sAngabenSoll{sWunsch{sOrt{Ordner: p.neu}, nil, "k1"}, "m1"}
	var m map[string]any
	for i := 0; i < 200 && (m["fund"] == nil || m["stand"] == nil); i++ {
		p.a.angabenAngebot(d)
		m = p.a.angaben.melden(p.ordner, time.Now())
		time.Sleep(5 * time.Millisecond)
	}
	if b, _ := json.Marshal(m); m["stand"] != "wartet" || m["kennung"] != "k1" || !p.a.angaben.wartet() || !strings.Contains(string(b), `"marke":"m1"`) {
		t.Errorf("%s", b)
	}
	vorher, _ := os.Stat(filepath.Join(p.ordner, sDateiWunsch))
	for i := 0; i < 5; i++ {
		p.a.angabenAngebot(d)
	}
	if nachher, _ := os.Stat(filepath.Join(p.ordner, sDateiWunsch)); !nachher.ModTime().Equal(vorher.ModTime()) || laeufe != 1 {
		t.Error("schreibt oder sucht ohne Grund noch einmal", laeufe)
	}
	d.Suchen = "" // Praxisherz hat das Ergebnis
	p.a.angabenAngebot(d)
	if m := p.a.angaben.melden(p.ordner, time.Now()); m["fund"] != nil {
		t.Error("Fund wird weiter geschickt")
	}
}

// Wache: anderer Ordner nach Zustimmung ⇒ noch einmal versuchen; ohne Angaben ⇒ „werkzeug“ statt Lesen
func TestServerAngabenWache(t *testing.T) {
	w, m, uhr, marke := testWache(t)
	w.lauf = func(context.Context, sAuftrag) (sAusgabe, error) { return sAusgabe{Grund: sWerkzeug}, nil }
	marke("m1")
	w.weiter(uhr, 5*time.Minute, 10)
	if s := m.neu(); s != "bereit,abbruch werkzeug" {
		t.Fatal(s)
	}
	z, _ := zuordnungLaden(w.ordner)
	b, _ := json.Marshal(sFreigabe{sOrt: sOrt{Ordner: z.Sicherung.Ordner, Werkzeug: "/opt/demo/pg_restore"}, Zeit: 1})
	_ = os.WriteFile(filepath.Join(w.ordner, sDateiFreigabe), b, 0o600)
	w.lauf = func(context.Context, sAuftrag) (sAusgabe, error) {
		return sAusgabe{Summen: json.RawMessage(`{"stand":"x","a":1}`)}, nil
	}
	w.weiter(uhr, 5*time.Minute, 10)
	if s := m.neu(); s != "bereit,summen" {
		t.Error("neues Programm:", s)
	}
}

func TestSicherungSuchen(t *testing.T) {
	jetzt := time.Date(2026, 12, 20, 21, 0, 0, 0, time.Local)
	basis := t.TempDir()
	datei := func(ort, name, inhalt string, zeit time.Time) {
		p := filepath.Join(basis, ort, name)
		_ = os.MkdirAll(filepath.Dir(p), 0o700)
		_ = os.WriteFile(p, []byte(inhalt), 0o600)
		_ = os.Chtimes(p, zeit, zeit)
	}
	um := func(vor, h, m int) time.Time { return time.Date(2026, 12, 20-vor, h, m, 0, 0, time.Local) }
	for tag := 0; tag < 6; tag++ {
		datei("Demo Sicherung/voll-202612"+fmt.Sprintf("%02d", 20-tag), "x-demo.sicherung", "PGDMP..", um(tag, 6, 32+tag))
		datei("Demo Sicherung/kurz", fmt.Sprintf("%d-demo.sicherung", tag), "PGDMP..", um(tag, 18, 3))
	}
	datei("Demo Sicherung/kurz", "hand-demo.sicherung", "PGDMP..", um(2, 15, 0))
	datei("alt backup", "alt-demo.sicherung", "PGDMP..", um(90, 6, 0))
	datei("alt backup", "brief.txt", "Hallo Welt", um(1, 6, 0))
	datei("backup/2026/12/20", "nur-demo.sicherung", "PGDMP..", um(0, 5, 0))
	datei("backup/1/2/3/4/5", "tief-demo.sicherung", "PGDMP..", um(0, 5, 0))
	datei("backup/db", "PG_VERSION", "16", um(0, 5, 0))
	datei("backup/db", "drin-demo.sicherung", "PGDMP..", um(0, 5, 0))
	datei("Fotos", "a-demo.sicherung", "PGDMP..", um(0, 5, 0))
	_ = os.Symlink(filepath.Join(basis, "Fotos"), filepath.Join(basis, "Demo Sicherung", "zeiger"))
	_ = os.Symlink(filepath.Join(basis, "Fotos"), filepath.Join(basis, "backup zeiger"))
	lokal := func(string) bool { return true }
	orte := stichwortOrdner(basis, 1, lokal, nil)
	if len(orte) != 3 {
		t.Error(orte)
	}
	for _, muster := range []string{"*-demo.sicherung", ""} { // mit und ohne Dateinamen aus der Zuordnung
		f := fundBauen([]string{"/gibt/es/nicht", "/bin/sh", filepath.Join(basis, "backup zeiger")}, append(orte, filepath.Join(basis, "Demo Sicherung", "kurz"), basis+"/backup zeiger", "/"), muster, lokal, jetzt, nil)
		if len(f.Ordner) != 2 || f.Ordner[0].Ordner != filepath.Join(basis, "Demo Sicherung") || f.Ordner[0].Zahl != 13 || strings.Join(f.Ordner[0].Zeiten, " ") != "06:30 18:00" || f.Ordner[0].Neueste != um(0, 18, 3).Unix() {
			t.Errorf("%q: %+v", muster, f)
		}
		if f.Ordner[1].Ordner != filepath.Join(basis, "backup") || f.Ordner[1].Zahl != 1 || len(f.Programme) > 1 {
			t.Errorf("%+v", f)
		}
	}
	// Nur Altes: Der Ordner wird trotzdem genannt, damit die Seite sagen kann, wie alt es ist
	if f := fundBauen(nil, []string{filepath.Join(basis, "alt backup")}, "", lokal, jetzt, nil); len(f.Ordner) != 1 || len(f.Ordner[0].Zeiten) != 0 {
		t.Errorf("%+v", f)
	}
	if f := fundBauen(nil, orte, "", func(string) bool { return false }, jetzt, nil); len(f.Ordner) != 0 { // Netzlaufwerk
		t.Errorf("%+v", f)
	}
	if b, _ := json.Marshal(fundBauen(nil, nil, "", lokal, jetzt, nil)); string(b) != `{"marke":"","programme":[],"ordner":[]}` {
		t.Errorf("%s", b)
	}
}

func TestZeitenAusSicherungen(t *testing.T) {
	jetzt := time.Date(2026, 12, 20, 21, 0, 0, 0, time.Local)
	d := func(vor, h, m int) sDatei {
		return sDatei{zeit: time.Date(2026, 12, 20-vor, h, m, 0, 0, time.Local)}
	}
	for soll, l := range map[string][]sDatei{
		"":            nil,
		"12:00 20:00": {d(1, 12, 4), d(2, 12, 2), d(1, 20, 1), d(2, 20, 9), d(3, 9, 0)},
		"14:20":       {d(1, 14, 24)},
		"23:50":       {d(1, 23, 52), d(2, 0, 5), d(3, 23, 58)},
	} {
		if ist := strings.Join(zeitenAus(l, jetzt), " "); ist != soll {
			t.Errorf("%q statt %q", ist, soll)
		}
	}
}

func TestDienstProgramm(t *testing.T) {
	for _, x := range [][3]string{
		{`"C:\Demo Ort\db\bin\pg_ctl.exe" runservice -N "demo" -D "C:\Demo Ort\data"`, `C:\Demo Ort\db\bin`, "pg_ctl"},
		{`C:\Demo Ort\db\bin\Postgres.EXE -D x`, `C:\Demo Ort\db\bin`, "postgres"}, {"kernel", "", ""}, {"", "", ""}, {`"`, "", ""},
	} {
		if o, n := dienstProgramm(x[0]); o != x[1] || n != x[2] {
			t.Error(x, o, n)
		}
	}
	for p, soll := range map[string]string{`E:\Mein T2med\server\x`: `E:\Mein T2med`, "/opt/t2med-server/bin/a": "/opt/t2med-server", "/usr/lib/a": "", "": ""} {
		if ist := sT2medOrdner(p); ist != soll {
			t.Error(p, ist)
		}
	}
	suchOrte(neueBremse()) // läuft auf diesem Rechner durch
}

// Nach dem Ja darf der Ordner keine Verknüpfung werden: Wer dort Dateien ablegen darf, könnte den Agent sonst mit Systemrechten woanders lesen lassen.
func TestServerOrdnerBleibtEcht(t *testing.T) {
	p := neueServerProbe(t)
	oben := t.TempDir()
	ort, fremd := filepath.Join(oben, "sicherung"), filepath.Join(oben, "fremd")
	for _, d := range []string{ort, fremd} {
		_ = os.Mkdir(d, 0o700)
		_ = os.WriteFile(filepath.Join(d, "a-demo.sicherung"), []byte("PGDMP"), 0o600)
		alt := time.Now().Add(-time.Hour)
		_ = os.Chtimes(filepath.Join(d, "a-demo.sicherung"), alt, alt)
	}
	tauschen := func() {
		_ = os.Rename(ort, ort+"-weg")
		_ = os.Symlink(fremd, ort)
	}
	if _, ende := p.ruf("ja\n", p.hand(p.demo)); ende != 0 {
		t.Fatal("von Hand")
	}
	p.soll(ort, "")
	if _, ende := p.ruf("ja\n"); ende != 0 {
		t.Fatal("Zustimmung")
	}
	if l, err := sicherungenFinden(p.z(), time.Now()); err != nil || len(l) != 1 {
		t.Fatal(l, err)
	}
	tauschen()
	if l, err := sicherungenFinden(p.z(), time.Now()); err != sKeine || len(l) != 0 {
		t.Error("liest über die Verknüpfung", l, err)
	}
	if b := angabenBericht(p.ordner); b["stand"] != "fehler" || b["fehler"] != "verknuepfung" || b["zahl"] != nil {
		t.Error(b)
	}
	// Eine von Hand eingespielte Datei, die eine Verknüpfung nennt, gilt wie bisher; auch nach dem Wechsel auf die Datei für alle
	_ = sicherungAus(p.ordner)
	if _, ende := p.ruf("ja\n", p.hand(strings.ReplaceAll(p.demo, p.alt, ort))); ende != 0 {
		t.Fatal("von Hand")
	}
	for i := 0; i < 2; i++ {
		if l, err := sicherungenFinden(p.z(), time.Now()); err != nil || len(l) != 1 || angabenBericht(p.ordner)["stand"] != "gilt" {
			t.Error("von Hand eingespielt gilt nicht mehr", i, l, err)
		}
		if _, ende := p.ruf("ja\n", p.hand(p.ohne("ordner", "werkzeug", "zeiten"))); ende != 0 {
			t.Fatal("Datei für alle")
		}
	}
}

// Das Leseprogramm über eine Verknüpfung, die jemand anderem gehört: Er könnte sie zwischen Prüfung und Start umhängen.
func TestLeseprogrammFremdeVerknuepfung(t *testing.T) {
	if os.Geteuid() != 0 {
		t.Skip("braucht root")
	}
	dir := filepath.Join(t.TempDir(), "x")
	_ = os.Mkdir(dir, 0o755)
	l := filepath.Join(dir, "sh")
	_ = os.Symlink("/bin/sh", l)
	sBesitzer = uint32(1) // Ordner unter /tmp zulassen, der Besitzer ist trotzdem ein anderer
	defer func() { sBesitzer = 0 }()
	if !nurAdminAendert(l) {
		t.Error("eigene Verknüpfung abgelehnt")
	}
	_ = os.Lchown(l, 12345, 12345)
	if nurAdminAendert(l) {
		t.Error("fremde Verknüpfung angenommen")
	}
}

// Die Suche bleibt klein: Sie pausiert, solange T2med sichert, arbeitet höchstens die halbe Zeit und hört nach ihrer Frist auf.
func TestSucheBremse(t *testing.T) {
	fragen := 0
	b := &sBremse{ende: time.Now().Add(time.Hour), warten: time.Millisecond, prozesse: func() []string {
		if fragen++; fragen < 4 {
			return []string{"demo_dump.exe"}
		}
		return nil
	}}
	if !b.weiter() || fragen != 4 {
		t.Error("wartet nicht auf das Ende der Sicherung", fragen)
	}
	b.los = time.Now().Add(-60 * time.Millisecond)
	vor := time.Now()
	if !b.weiter() || time.Since(vor) < 50*time.Millisecond {
		t.Error("keine Pause")
	}
	b.ende = time.Now()
	if b.weiter() || len(leseprogrammIn("/usr", "sh", func(string) bool { return true }, b)) != 0 || len(stichwortOrdner("/", 2, func(string) bool { return true }, b)) != 0 {
		t.Error("sucht nach Ablauf der Zeit weiter")
	}
}

func TestLeseprogrammSuchen(t *testing.T) {
	basis, fremd := t.TempDir(), t.TempDir()
	lokal := func(string) bool { return true }
	for _, p := range []string{"a/b/c/bin/pg_restore", "db/bin/pg_restore", "a/b/c/d/e/bin/pg_restore", "db/pg_restore", "daten/PG_VERSION", "daten/bin/pg_restore", "ordner/bin/pg_restore/x"} {
		_ = os.MkdirAll(filepath.Dir(filepath.Join(basis, p)), 0o700)
		_ = os.WriteFile(filepath.Join(basis, p), []byte("x"), 0o600)
	}
	_ = os.Mkdir(filepath.Join(fremd, "bin"), 0o700)
	_ = os.WriteFile(filepath.Join(fremd, "bin", "pg_restore"), nil, 0o600)
	_ = os.Symlink(fremd, filepath.Join(basis, "zeiger"))
	if l := leseprogrammIn(basis, "pg_restore", lokal, nil); strings.Join(l, " ") != filepath.Join(basis, "db/bin/pg_restore")+" "+filepath.Join(basis, "a/b/c/bin/pg_restore") {
		t.Error(l)
	}
	if l := leseprogrammIn(basis, "pg_restore", func(string) bool { return false }, nil); len(l) != 0 {
		t.Error("Netzlaufwerk durchsucht", l)
	}
}

// Auch mit ständig neuen Marken sucht der Agent nicht pausenlos.
func TestSucheNichtDauernd(t *testing.T) {
	p := neueServerProbe(t)
	laeufe := make(chan bool, 100)
	p.a.angaben.suchen = func(string) sFund { laeufe <- true; return sFund{} }
	for i := 0; i < 30; i++ {
		p.a.angabenAngebot(&sAngabenSoll{Suchen: fmt.Sprintf("m%d", i)})
		time.Sleep(2 * time.Millisecond)
	}
	if len(laeufe) != 1 {
		t.Error("Suchläufe:", len(laeufe))
	}
	p.a.angaben.mu.Lock()
	p.a.angaben.gesucht = time.Now().Add(-sSuchPause)
	p.a.angaben.mu.Unlock()
	p.a.angabenAngebot(&sAngabenSoll{Suchen: "neu"})
	select {
	case <-laeufe:
	case <-time.After(2 * time.Second):
		t.Error("nach der Pause keine Suche")
	}
}
