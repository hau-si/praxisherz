//go:build linux

package main

import (
	"context"
	"encoding/json"
	"net/http"
	"net/http/httptest"
	"os"
	"path/filepath"
	"reflect"
	"runtime"
	"strconv"
	"strings"
	"testing"
	"time"
)

// Erfundene Tabellen: „bogen“ (dmp), „paket“ (dmp_versand) und „paket_inhalt“ (dmp_versand_dok)
const (
	d2Bogen  = "person,sorte,wann,neu,zeitraum,raus,nr,wer,takt,fertig,name,panne"
	d2Paket  = "nr,abgang,panne,antwort,lage"
	d2Inhalt = "paket,bogen"
)

type d2Daten struct{ bogen, paket, inhalt string }

func d2Werkzeug(t *testing.T, d d2Daten) string {
	t.Helper()
	dir := t.TempDir()
	skript, liste := "", ""
	for i, x := range [][3]string{{"bogen", d2Bogen, d.bogen}, {"paket", d2Paket, d.paket}, {"paket_inhalt", d2Inhalt, d.inhalt}} {
		if x[2] == "" {
			continue
		}
		b := "COPY demo." + x[0] + " (" + strings.ReplaceAll(x[1], ",", ", ") + ") FROM stdin;\n" + strings.TrimPrefix(x[2], "#") + "\\.\n"
		if err := os.WriteFile(filepath.Join(dir, x[0]), []byte(b), 0o600); err != nil {
			t.Fatal(err)
		}
		skript += "*'--table=" + x[0] + "'\\ *) exec cat " + dir + "/" + x[0] + ";;\n"
		liste += "echo '999" + string(rune('1'+i)) + "; 0 999" + string(rune('1'+i)) + " TABLE DATA demo " + x[0] + " x';"
	}
	p := filepath.Join(dir, "lesen")
	if err := os.WriteFile(p, []byte("#!/bin/sh\ncase \" $* \" in\n"+skript+"*--list*) "+liste+":;;\nesac\nexec "+demoWerkzeug(t)+" \"$@\"\n"), 0o700); err != nil {
		t.Fatal(err)
	}
	return p
}

func d2Zuordnung(t *testing.T) *sZuordnung {
	t.Helper()
	tabelle := func(name, spalten, alle string) string {
		return `{"tabelle":"` + name + `","spalten":{` + spalten + `},"aufbau":"` + hashText(alle) + `"}`
	}
	return demoZuordnung(t, `"tabelle": "programm"`, `"tabelle": "bogen"`, `"spalten": {"patient": "gast", "programm": "sorte", "zeit": "wann"}`,
		`"spalten": {"patient":"person","programm":"sorte","zeit":"wann","erst":"neu","quartal":"zeitraum","versand":"raus","id":"nr","arzt":"wer","intervall":"takt","geprueft":"fertig","unterschrift":"name","versandfehler":"panne"}`,
		`"4a25fda354963600ab0dfe411c5ecc5eb997aaecdb02e192992dd4471b99f3f8"`, `"`+hashText(d2Bogen)+`"`,
		`"tabellen": {`, `"tabellen": {"dmp_versand":`+tabelle("paket", `"id":"nr","bestaetigung":"abgang","fehler":"panne","quittung":"antwort","status":"lage"`, d2Paket)+
			`,"dmp_versand_dok":`+tabelle("paket_inhalt", `"versand":"paket","dok":"bogen"`, d2Inhalt)+`,`,
		`"werte": {`, `"werte": {"dmp.intervall":{"jedes Mal":"1","jedes 2. Mal":"2"},"dmp_versand.status":{"gut":"ok","schlecht":"nein"},`)
}

func d2Vorgaben(t *testing.T) *hVorgaben {
	t.Helper()
	v, ja := demoHinweisVorgaben(t), true
	v.Dmp2 = &ja
	return v
}

func d2Rechnen(t *testing.T, d d2Daten, z *sZuordnung) (kopf any, je map[string]string, roh string) {
	t.Helper()
	l, err := hinweiseRechnen(context.Background(), d2Werkzeug(t, d), "testdaten/demo.sicherung", z, d2Vorgaben(t), demoStand) // 20.12.2026
	if err != nil {
		t.Fatal(err)
	}
	roh = einTeil(t, l)
	var e struct {
		Dmp2      any `json:"dmp2"`
		Patienten []struct {
			Nr   string          `json:"nr"`
			Dmp2 json.RawMessage `json:"dmp2"`
		} `json:"patienten"`
	}
	if err := json.Unmarshal([]byte(roh), &e); err != nil {
		t.Fatal(err)
	}
	je = map[string]string{}
	for _, p := range e.Patienten {
		if p.Dmp2 != nil {
			je[p.Nr] = string(p.Dmp2)
		}
	}
	d2Schema(t, roh)
	return e.Dmp2, je, roh
}

// d2Schema: Die Lieferung muss zum Schema des Moduls samt Ergänzung passen. Hat das Modul das Feld schon selbst, gilt dessen Fassung.
func d2Schema(t *testing.T, roh string) {
	t.Helper()
	lesen := func(p string) map[string]any {
		b, err := os.ReadFile(p)
		if err != nil {
			t.Fatal(err)
		}
		var m map[string]any
		if err := json.Unmarshal(b, &m); err != nil {
			t.Fatal(err)
		}
		return m
	}
	s, dazu := lesen("../../../modules/auswertung/lib/hinweise.schema.json"), lesen("testdaten/dmp2.schema.json")
	defs := s["$defs"].(map[string]any)
	if kopf := s["properties"].(map[string]any); kopf["dmp2"] == nil {
		kopf["dmp2"], defs["dmp2"] = dazu["kopf"], dazu["dmp2"]
		defs["patient"].(map[string]any)["properties"].(map[string]any)["dmp2"] = dazu["patient"]
	}
	b, _ := json.Marshal(s)
	w, err := jsonWert([]byte(roh))
	if err != nil {
		t.Fatal(err)
	}
	if err := schemaPruefen(b, w); err != nil {
		t.Errorf("Schema: %v\n%.600s", err, roh)
	}
}

// bogen: Zeile mit Vorgaben; „-“ = ohne Wert
func d2Zeile(s ...string) string {
	for i := range s {
		if s[i] == "-" {
			s[i] = `\N`
		}
	}
	return dmpZeile(s...)
}

func TestSicherungDmp2Stand(t *testing.T) {
	const uhr = " 09:00:00+00"
	b := func(dazu ...string) string { // eine Dokumentation im laufenden Quartal, geprüft und unterschrieben
		return d2Zeile(append([]string{"p1", "1", "2026-11-10" + uhr, "f", "20264"}, dazu...)...)
	}
	voll := func(raus, panne string) string {
		return b(raus, "b1", "arzt-1", "jedes Mal", "2026-11-10"+uhr, "2026-11-12"+uhr, panne)
	}
	const vorn = `{"p":"khk","q":"2026-4","erst":false,"tag":"2026-11-10",`
	const hinten = `"abstand":1,"arzt":"AB"}`
	inhalt := d2Zeile("k1", "b1") + d2Zeile("k2", "b1") + d2Zeile("k3", "b1") + d2Zeile("k3", "fremd")
	for name, x := range map[string]struct{ bogen, paket, soll string }{
		"angefangen":                     {b("-", "b1", "arzt-1", "jedes Mal", "-", "-", "-"), "", `"stand":"angefangen",`},
		"geprüft, nicht unterzeich":      {b("-", "b1", "arzt-1", "jedes Mal", "t", "-", "-"), "", `"stand":"angefangen",`},
		"Wahrheitswert nein":             {b("-", "b1", "arzt-1", "jedes Mal", "f", "t", "-"), "", `"stand":"angefangen",`},
		"fertig":                         {voll("-", "-"), "", `"stand":"fertig","stand_tag":"2026-11-12",`},
		"exportiert":                     {voll("2026-11-20 23:30:00+00", "-"), "", `"stand":"verschickt","stand_tag":"2026-11-21",`},
		"Export vor dem Quartal":         {voll("2026-01-01"+uhr, "-"), "", `"stand":"verschickt",`},
		"Fehler an der Dokumentation":    {voll("2026-11-20"+uhr, "2026-11-21"), "", `"stand":"verschickt","stand_tag":"2026-11-20","fehler":"2026-11-21",`},
		"nach dem Fehler neu verschickt": {voll("2026-11-25"+uhr, "2026-11-21"), "", `"stand":"verschickt","stand_tag":"2026-11-25",`},
		"Fehler ohne lesbaren Tag":       {voll("2026-11-25"+uhr, "kaputt"), "", `"stand":"verschickt","stand_tag":"2026-11-25","fehler":"unklar",`},
		"nur Fehler":                     {voll("-", "2026-11-21"), "", `"stand":"fertig","stand_tag":"2026-11-12","fehler":"2026-11-21",`},
		"gesendet":                       {voll("2026-11-20"+uhr, "-"), d2Zeile("k1", "2026-11-22"+uhr, "-", "-", "-"), `"stand":"verschickt","stand_tag":"2026-11-22",`},
		"quittiert":                      {voll("2026-11-20"+uhr, "-"), d2Zeile("k1", "2026-11-22"+uhr, "-", "2026-11-24"+uhr, " gut "), `"stand":"quittiert","stand_tag":"2026-11-24","quittung":"ok",`},
		"abgelehnt":                      {voll("2026-11-20"+uhr, "-"), d2Zeile("k1", "2026-11-22"+uhr, "-", "2026-11-24"+uhr, "schlecht"), `"stand":"quittiert","stand_tag":"2026-11-24","quittung":"nein",`},
		"unbekannter Text":               {voll("2026-11-20"+uhr, "-"), d2Zeile("k1", "2026-11-22"+uhr, "-", "2026-11-24"+uhr, "Geheimtext"), `"stand":"quittiert","stand_tag":"2026-11-24","quittung":"unklar",`},
		"unbekannter Text ohne Quittung": {voll("2026-11-20"+uhr, "-"), d2Zeile("k1", "2026-11-22"+uhr, "-", "-", "Geheimtext"), `"stand":"verschickt","stand_tag":"2026-11-22",`},
		"Status ohne Tag":                {voll("2026-11-20"+uhr, "-"), d2Zeile("k1", "2026-11-22"+uhr, "-", "-", "schlecht"), `"stand":"quittiert","quittung":"nein",`},
		// mehrmals gesendet
		"abgelehnt, dann angenommen": {voll("2026-11-20"+uhr, "-"), d2Zeile("k1", "2026-11-22"+uhr, "-", "2026-11-23"+uhr, "schlecht") + d2Zeile("k2", "2026-11-25"+uhr, "-", "2026-11-26"+uhr, "gut"), `"stand":"quittiert","stand_tag":"2026-11-26","quittung":"ok",`},
		"angenommen, danach Fehler":  {voll("2026-11-20"+uhr, "2026-12-10"), d2Zeile("k2", "2026-11-25"+uhr, "2026-12-09"+uhr, "2026-11-28"+uhr, "gut") + d2Zeile("k3", "2026-12-01"+uhr, "-", "2026-12-05"+uhr, "gut") + d2Zeile("k1", "2026-12-02"+uhr, "-", "2026-12-06"+uhr, "schlecht"), `"stand":"quittiert","stand_tag":"2026-11-28","quittung":"ok",`},
		"abgelehnt, neu unterwegs":   {voll("2026-11-20"+uhr, "-"), d2Zeile("k2", "2026-11-25"+uhr, "-", "-", "-") + d2Zeile("k1", "2026-11-22"+uhr, "-", "2026-11-23"+uhr, "schlecht"), `"stand":"verschickt","stand_tag":"2026-11-25",`},
		"zuletzt gescheitert":        {voll("2026-11-20"+uhr, "-"), d2Zeile("k1", "2026-11-22"+uhr, "-", "-", "-") + d2Zeile("k2", "-", "2026-11-25"+uhr, "-", "-"), `"stand":"verschickt","stand_tag":"2026-11-22","fehler":"2026-11-25",`},
		"gleiche Zeit":               {voll("-", "-"), d2Zeile("k1", "2026-11-22"+uhr, "2026-11-22"+uhr, "-", "-"), `"stand":"verschickt","stand_tag":"2026-11-22","fehler":"2026-11-22",`},
		// nur ein Tag, keine Uhrzeit: Am selben Tag gelten Fehler und Ablehnung als letztes
		"Fehler am Tag des Exports":         {voll("2026-11-20"+uhr, "2026-11-20"), "", `"stand":"verschickt","stand_tag":"2026-11-20","fehler":"2026-11-20",`},
		"Fehler um Mitternacht":             {voll("2026-11-20"+uhr, "2026-11-19 23:00:00+00"), "", `"stand":"verschickt","stand_tag":"2026-11-20","fehler":"2026-11-20",`},
		"Export nachts, Fehler am Folgetag": {voll("2026-11-19 23:30:00+00", "2026-11-20"), "", `"stand":"verschickt","stand_tag":"2026-11-20","fehler":"2026-11-20",`},
		"Export nur Tag, Fehler mit Zeit":   {voll("2026-11-20", "2026-11-20"+uhr), "", `"stand":"verschickt","stand_tag":"2026-11-20","fehler":"2026-11-20",`},
		"Fehler der Sendung am selben Tag":  {voll("-", "-"), d2Zeile("k1", "2026-11-22"+uhr, "2026-11-22", "-", "-"), `"stand":"verschickt","stand_tag":"2026-11-22","fehler":"2026-11-22",`},
		"Fehler der Sendung am Exporttag":   {voll("2026-11-22"+uhr, "-"), d2Zeile("k1", "-", "2026-11-22", "-", "-"), `"stand":"verschickt","stand_tag":"2026-11-22","fehler":"2026-11-22",`},
		"Fehler älter als seine Sendung":    {voll("-", "-"), d2Zeile("k1", "2026-11-22"+uhr, "2026-11-21"+uhr, "-", "-"), `"stand":"verschickt","stand_tag":"2026-11-22","fehler":"2026-11-21",`},
		"Ablehnung nur Tag":                 {voll("2026-11-22 15:00:00+00", "-"), d2Zeile("k1", "2026-11-22"+uhr, "-", "2026-11-22", "schlecht"), `"stand":"quittiert","stand_tag":"2026-11-22","quittung":"nein",`},
		"unklar verdeckt keinen Fehler":     {voll("2026-11-22 08:00:00+00", "-"), d2Zeile("k1", "2026-11-22"+uhr, "2026-11-22 10:00:00+00", "2026-11-22", "Geheimtext"), `"stand":"verschickt","stand_tag":"2026-11-22","fehler":"2026-11-22",`},
		// Ablehnung, deren Zeit fehlt: mindestens so spät wie der Export
		"nur Ablehnung":                      {voll("2026-11-20"+uhr, "-"), d2Zeile("k1", "-", "-", "-", "schlecht"), `"stand":"quittiert","quittung":"nein",`},
		"Ablehnung am Exporttag":             {voll("2026-11-20"+uhr, "-"), d2Zeile("k1", "-", "-", "2026-11-20", "schlecht"), `"stand":"quittiert","stand_tag":"2026-11-20","quittung":"nein",`},
		"unklar am Exporttag":                {voll("2026-11-20"+uhr, "-"), d2Zeile("k1", "-", "-", "2026-11-20", "Geheimtext"), `"stand":"quittiert","stand_tag":"2026-11-20","quittung":"unklar",`},
		"Ablehnung, danach neu verschickt":   {voll("2026-11-20"+uhr, "-"), d2Zeile("k1", "-", "-", "-", "schlecht") + d2Zeile("k2", "2026-11-25"+uhr, "-", "-", "-"), `"stand":"verschickt","stand_tag":"2026-11-25",`},
		"Ablehnung vor erneutem Export":      {voll("2026-11-25"+uhr, "-"), d2Zeile("k1", "-", "-", "2026-11-22", "schlecht"), `"stand":"verschickt","stand_tag":"2026-11-25",`},
		"Ablehnung ganz ohne Zeit":           {voll("-", "-"), d2Zeile("k1", "-", "-", "-", "schlecht") + d2Zeile("k2", "2026-11-25"+uhr, "-", "-", "-"), `"stand":"quittiert","quittung":"nein",`},
		"Ablehnung, Export nicht lesbar":     {voll("2026-01-01"+uhr, "-"), d2Zeile("k1", "-", "-", "-", "schlecht"), `"stand":"quittiert","quittung":"nein",`},
		"ohne Zeitzone, Fehler, dann neu":    {voll("-", "-"), d2Zeile("k1", "2026-11-22 07:00:00", "2026-11-22 08:00:00.5", "-", "-") + d2Zeile("k2", "2026-11-22 15:00:00", "-", "-", "-"), `"stand":"verschickt","stand_tag":"2026-11-22",`},
		"ohne Zeitzone, spät am Tag, Fehler": {voll("2026-11-22 23:30:00", "2026-11-22 23:40:00"), "", `"stand":"verschickt","stand_tag":"2026-11-22","fehler":"2026-11-22",`},
		"leere Sendung":                      {voll("-", "-"), d2Zeile("k1", "-", "-", "-", "-"), `"stand":"fertig","stand_tag":"2026-11-12",`},
	} {
		if x.paket == "" {
			x.paket = "#"
		}
		kopf, je, roh := d2Rechnen(t, d2Daten{x.bogen, x.paket, inhalt}, d2Zuordnung(t))
		soll := "[" + vorn + x.soll + hinten + "]"
		if je["1001"] != soll {
			t.Errorf("%s:\n%s\nstatt\n%s", name, je["1001"], soll)
		}
		if strings.Contains(roh, "Geheimtext") || strings.Contains(roh, "jedes") || strings.Contains(roh, "arzt-1") {
			t.Errorf("%s: Text aus der Sicherung verraten", name)
		}
		if x.paket != "#" && !reflect.DeepEqual(kopf, []any{"abstand", "arzt", "fehler", "pruefung", "quittung", "versand"}) {
			t.Errorf("%s: Kopf %v", name, kopf)
		}
	}
}

func TestSicherungDmp2Auswahl(t *testing.T) {
	z := func(wer, p, q, erst, raus, nr, arzt, takt string) string {
		tag := q[:4] + "-" + map[byte]string{'1': "02", '2': "05", '3': "08", '4': "11"}[q[4]] + "-10 09:00:00+00"
		if raus == "x" {
			raus = tag
		}
		return d2Zeile(wer, p, tag, erst, q, raus, nr, arzt, takt, "t", "t", "-")
	}
	daten := d2Daten{
		z("p1", "1", "20261", "f", "x", "a", "arzt-2", "jedes 2. Mal") + z("p1", "1", "20263", "f", "x", "b", "arzt-2", "alle Jubeljahre") + z("p1", "1", "20264", "f", "-", "c", "arzt-3", "jedes Mal") + // die letzten zwei; Name statt Kürzel und unbekannter Takt fallen weg
			z("p1", "2", "20181", "t", "x", "d", "fremd", "-") + // keine Altersgrenze
			z("p2", "1", "20241", "f", "x", "e", "-", "-") + z("p2", "1", "20253", "f", "-", "f", "-", "-") + z("p2", "1", "20254", "f", "-", "g", "-", "-") + // zwei nie verschickt, lange her: die letzte, die zählt
			z("p3", "1", "20262", "f", "x", "h", "-", "-") + z("p3", "1", "20263", "f", "-", "i", "-", "-") + z("p3", "1", "20264", "f", "-", "j", "-", "-") + // Vorquartal lässt sich noch nachreichen
			z("p4", "77", "20264", "f", "x", "k", "-", "-") + z("p4", "77", "20264", "t", "x", "l", "-", "-") + z("p4", "77", "20264", "t", "-", "m", "-", "-") + // verschickt vor offen, erst vor folge
			z("p6", "77", "20264", "f", "x", "q", "-", "-") + z("p6", "88", "20264", "f", "-", "r", "-", "-") + z("p6", "88", "20263", "f", "x", "s", "-", "-") + // zwei unbekannte Programme: Das Offene bleibt sichtbar
			z("p8", "1", "20264", "f", "-", "n", "-", "-") + z("p11", "1", "20244", "f", "x", "o", "-", "-") + z("p12", "1", "20264", "f", "x", "p", "-", "-"), // ohne Leistung; lange her und ohne Leistung; ohne Nummer
		"#", "#"}
	_, je, roh := d2Rechnen(t, daten, d2Zuordnung(t))
	kurz := map[string]string{}
	for nr, s := range je {
		var l []hDmp2
		_ = json.Unmarshal([]byte(s), &l)
		for _, x := range l {
			kurz[nr] += x.P + " " + x.Q + " " + x.Stand + " " + map[bool]string{true: "erst "}[*x.Erst] + x.Arzt + string(rune('0'+x.Abstand)) + "; "
		}
	}
	for nr, soll := range map[string]string{
		"1001": "copd 2018-1 verschickt erst 0; khk 2026-4 fertig 1; khk 2026-3 verschickt CD0; ",
		"1002": "khk 2025-4 fertig 0; khk 2024-1 verschickt 0; ",
		"1003": "khk 2026-4 fertig 0; khk 2026-3 fertig 0; ",
		"1004": "andere 2026-4 verschickt erst 0; ",
		"1006": "andere 2026-4 fertig 0; andere 2026-3 verschickt 0; ",
		"1008": "khk 2026-4 fertig 0; ",
		"1011": "",
	} {
		if kurz[nr] != soll {
			t.Errorf("%s: %q statt %q", nr, kurz[nr], soll)
		}
	}
	if strings.Contains(roh, "andere ") || strings.Contains(roh, "Mustermann") || strings.Contains(roh, "Jubel") {
		t.Error("Name oder Text verraten")
	}
	// Reihenfolge der Zeilen ändert nichts
	zeilen := strings.SplitAfter(strings.TrimSuffix(daten.bogen, "\n"), "\n")
	zeilen[len(zeilen)-1] += "\n"
	anders := ""
	for _, s := range zeilen {
		anders = s + anders
	}
	if _, je2, _ := d2Rechnen(t, d2Daten{anders, "#", "#"}, d2Zuordnung(t)); !reflect.DeepEqual(je, je2) {
		t.Errorf("Reihenfolge:\n%v\n%v", je, je2)
	}
}

// Fehlt etwas, fehlt nur diese Angabe; die übrigen Hinweise gehen immer hinaus.
func TestSicherungDmp2Fehlt(t *testing.T) {
	bogen := d2Zeile("p1", "1", "2026-11-10 09:00:00+00", "t", "20264", "2026-11-20 09:00:00+00", "b1", "arzt-1", "jedes Mal", "t", "t", "-")
	paket, inhalt := d2Zeile("k1", "2026-11-22 09:00:00+00", "-", "2026-11-24 09:00:00+00", "gut"), d2Zeile("k1", "b1")
	alles := d2Daten{bogen, paket, inhalt}
	mit := func(fn func(z *sZuordnung)) *sZuordnung { z := d2Zuordnung(t); fn(z); return z }
	ohne := func(s ...string) *sZuordnung {
		return mit(func(z *sZuordnung) {
			for _, x := range s {
				delete(z.Tabellen["dmp"].Spalten, x)
			}
		})
	}
	const v = `[{"p":"khk","q":"2026-4","erst":true,"tag":"2026-11-10",`
	const raus = `"stand":"verschickt","stand_tag":"2026-11-20",`
	const ok = `"stand":"quittiert","stand_tag":"2026-11-24","quittung":"ok",`
	for name, x := range map[string]struct {
		d    d2Daten
		z    *sZuordnung
		soll string
	}{
		"alles da":                      {alles, d2Zuordnung(t), v + ok + `"abstand":1,"arzt":"AB"}]`},
		"ohne Arzt":                     {alles, ohne("arzt"), v + ok + `"abstand":1}]`},
		"Tabelle Arzt fehlt":            {alles, mit(func(z *sZuordnung) { delete(z.Tabellen, "arzt") }), v + ok + `"abstand":1}]`},
		"Tabelle Arzt geändert":         {alles, mit(func(z *sZuordnung) { z.Tabellen["arzt"].Aufbau = strings.Repeat("0", 64) }), v + ok + `"abstand":1}]`},
		"ohne Abstand":                  {alles, ohne("intervall"), v + ok + `"arzt":"AB"}]`},
		"Abstand ohne Werte":            {alles, mit(func(z *sZuordnung) { delete(z.Werte, "dmp.intervall") }), v + ok + `"arzt":"AB"}]`},
		"Kennung nicht zugeordnet":      {alles, ohne("id"), v + raus + `"abstand":1,"arzt":"AB"}]`},
		"Sendungen nicht zugeordnet":    {alles, mit(func(z *sZuordnung) { delete(z.Tabellen, "dmp_versand") }), v + raus + `"abstand":1,"arzt":"AB"}]`},
		"Inhalt nicht zugeordnet":       {alles, mit(func(z *sZuordnung) { delete(z.Tabellen, "dmp_versand_dok") }), v + raus + `"abstand":1,"arzt":"AB"}]`},
		"Sendungen nicht in der Datei":  {d2Daten{bogen, "", inhalt}, d2Zuordnung(t), v + raus + `"abstand":1,"arzt":"AB"}]`},
		"Inhalt nicht in der Datei":     {d2Daten{bogen, paket, ""}, d2Zuordnung(t), v + raus + `"abstand":1,"arzt":"AB"}]`},
		"Sendungen haben sich geändert": {alles, mit(func(z *sZuordnung) { z.Tabellen["dmp_versand"].Aufbau = strings.Repeat("0", 64) }), v + raus + `"abstand":1,"arzt":"AB"}]`},
		"Sendungen beschädigt":          {d2Daten{bogen, paket + "k2\tzu wenig\n", inhalt}, d2Zuordnung(t), v + raus + `"abstand":1,"arzt":"AB"}]`}, // auch das schon Gelesene gilt dann nicht
		"Inhalt beschädigt":             {d2Daten{bogen, paket, inhalt + "k2\n"}, d2Zuordnung(t), v + raus + `"abstand":1,"arzt":"AB"}]`},
		"ohne Status":                   {alles, mit(func(z *sZuordnung) { delete(z.Tabellen["dmp_versand"].Spalten, "status") }), v + `"stand":"quittiert","stand_tag":"2026-11-24","quittung":"unklar","abstand":1,"arzt":"AB"}]`},
		"ohne jeden Versand":            {alles, mit(func(z *sZuordnung) { delete(z.Tabellen, "dmp_versand"); delete(z.Tabellen["dmp"].Spalten, "versand") }), v + `"abstand":1,"arzt":"AB"}]`},
		"nur Arzt und Export":           {d2Daten{strings.Replace(bogen, "2026-11-20 09:00:00+00", `\N`, 1), paket, inhalt}, ohne("id", "intervall", "geprueft", "unterschrift", "versandfehler"), v + `"stand":"offen","arzt":"AB"}]`},
		"ohne erst und Quartal":         {alles, ohne("erst", "quartal"), strings.Replace(v, `"erst":true,`, "", 1) + ok + `"abstand":1,"arzt":"AB"}]`},
		// Zuordnung ohne neue Angaben: Am T2med-Server hat niemand dem neuen Wortlaut zugestimmt
		"alte Zuordnung": {alles, mit(func(z *sZuordnung) {
			delete(z.Tabellen, "dmp_versand")
			for _, s := range []string{"id", "arzt", "intervall", "geprueft", "unterschrift", "versandfehler"} {
				delete(z.Tabellen["dmp"].Spalten, s)
			}
		}), ""},
		"Quartal nie lesbar": {d2Daten{strings.ReplaceAll(bogen, "20264", "x"), paket, inhalt}, d2Zuordnung(t), ""},
	} {
		kopf, je, roh := d2Rechnen(t, x.d, x.z)
		if je["1001"] != x.soll || (kopf == nil) != (x.soll == "") {
			t.Errorf("%s: %v\n%s\nstatt\n%s", name, kopf, je["1001"], x.soll)
		}
		if !strings.Contains(roh, `"dmp":[["khk","2026-4"]]`) {
			t.Errorf("%s: das bisherige Feld fehlt", name)
		}
	}
	// nicht gefragt: kein Wort davon und niemand zusätzlich
	l, err := hinweiseRechnen(context.Background(), d2Werkzeug(t, alles), "testdaten/demo.sicherung", d2Zuordnung(t), demoHinweisVorgaben(t), demoStand)
	if err != nil || strings.Contains(einTeil(t, l), "dmp2") {
		t.Error("ungefragt geliefert", err)
	}
	hDokuMax = 0
	if kopf, je, _ := d2Rechnen(t, alles, d2Zuordnung(t)); kopf != nil || len(je) != 0 {
		t.Error("über der Grenze geliefert")
	}
	hDokuMax = 500_000
	// Die Dokumentationen selbst beschädigt: wie bisher gilt dann die nächstältere Sicherung
	if _, err := hinweiseRechnen(context.Background(), d2Werkzeug(t, d2Daten{bogen + "p1\t1\n", paket, inhalt}), "testdaten/demo.sicherung", d2Zuordnung(t), d2Vorgaben(t), demoStand); err == nil {
		t.Error("beschädigte Dokumentationen angenommen")
	}
	ctx, stop := context.WithCancel(context.Background())
	stop()
	if _, err := hinweiseRechnen(ctx, d2Werkzeug(t, alles), "testdaten/demo.sicherung", d2Zuordnung(t), d2Vorgaben(t), demoStand); err == nil {
		t.Error("Abbruch übergangen")
	}
}

func TestSicherungDmp2Einwilligung(t *testing.T) {
	alt, neu := dmpZuordnung(t, dmpAlle), d2Zuordnung(t)
	if alt.dmp2Da() || !neu.dmp2Da() {
		t.Fatal("dmp2Da")
	}
	if s := sWarnung(alt); strings.Contains(s, "DMP-Dokumentationen je Programm Quartal") {
		t.Error("alter Umfang, neuer Text", s)
	}
	if s := sWarnung(neu); !strings.Contains(s, "das Arztkürzel und ob sie unterschrieben, verschickt") {
		t.Error("neuer Umfang ohne neuen Text", s)
	}
	neu.Erlaubt = []string{"summen"}
	if neu.dmp2Da() {
		t.Error("ohne Erlaubnis für die Hinweise")
	}
	if _, err := hinweisVorgabenLesen([]byte(`{"format":1,"dmp2":false}`)); err == nil {
		t.Error("dmp2 false angenommen")
	}
	roh, _ := os.ReadFile(modulBeispiele + "hinweise-vorgaben.json")
	if v, err := hinweisVorgabenLesen([]byte(strings.Replace(string(roh), "{", `{"dmp2":true,`, 1))); err != nil || v.Dmp2 == nil {
		t.Error("dmp2 abgelehnt", err)
	}
	// „bereit“ nennt dmp2 nur, wenn beide Seiten zugestimmt haben
	var kann any
	srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		var m map[string]any
		_ = json.NewDecoder(r.Body).Decode(&m)
		kann = m["kann"]
		_, _ = w.Write([]byte(`{"weiter":false}`))
	}))
	defer srv.Close()
	for ja, soll := range map[bool]any{false: []any{"termine", "vertretung"}, true: []any{"termine", "vertretung", "dmp2"}} {
		if _, err := (&sWeg{client: srv.Client(), adresse: srv.URL, lieferung: "hinweise", dmp2: ja}).bereit("a", "b", "c"); err != nil || !reflect.DeepEqual(kann, soll) {
			t.Error(ja, kann, err)
		}
	}
}

func TestSicherungHaeufigkeiten(t *testing.T) {
	bogen, paket := "", ""
	dazu := func(n int, takt string) {
		for range n {
			bogen += d2Zeile("p1", "1", "2026-11-10 09:00:00+00", "t", "20264", "-", "b1", "arzt-1", takt, "t", "t", "-")
		}
	}
	dazu(12, "jedes Quartal")
	dazu(10, " alle 2. Q. ")
	dazu(9, "Erika Mustermann")
	dazu(3, "-")
	dazu(11, strings.Repeat("lang", 13))
	dazu(11, "Tel. 0123456789")
	dazu(11, "a<b\\t1")
	for range 15 {
		paket += d2Zeile("k1", "-", "-", "-", "Angenommen (0)")
	}
	text, err := werteRechnen(context.Background(), d2Werkzeug(t, d2Daten{bogen, paket, "#"}), "testdaten/demo.sicherung", d2Zuordnung(t), demoStand)
	if err != nil {
		t.Fatal(err)
	}
	soll := `
Abstand der Dokumentationen (dmp.intervall)
       12 ×  jedes Quartal
       10 ×  alle 2. Q.
        3 ×  ohne Wert
       33 ×  nicht gezeigt (zu lang, ein Datum, mehr als fünf Ziffern oder besondere Zeichen)
        9 ×  seltener als 10-mal (1 verschiedene)

Stand der Quittung (dmp_versand.status)
       15 ×  Angenommen (0)

Versand der Dokumentationen je Monat
  Monat    exportiert  in Sendung   bestätigt    quittiert   mit Fehler
  Sendungen mit einer Dokumentation: 0, mit mehreren: 0, nie exportierte Dokumentationen: 67
`
	if text != soll {
		t.Errorf("%s\nstatt\n%s", text, soll)
	}
	z := d2Zuordnung(t)
	delete(z.Tabellen["dmp"].Spalten, "intervall")
	if text, err = werteRechnen(context.Background(), d2Werkzeug(t, d2Daten{bogen, "", "#"}), "testdaten/demo.sicherung", z, demoStand); err != nil || !strings.Contains(text, "nicht in der Zuordnung") || !strings.Contains(text, "nicht lesbar") {
		t.Error(text, err)
	}
	for s, gut := range map[string]bool{"": false, "Übertragen, gut!": true, strings.Repeat("ä", 50): true, strings.Repeat("ä", 51): false, "12345": true, "123456": false, "a\nb": false, "\xff": false, "☎": false,
		"Mustermann Erika 01.02.1950": false, "Tel 0171 23456 78901": false, "am 1.2.50": false, "2026-11-20": false, "12/3/4": false, "Quartal 3/2026": true, "alle 2. Q.": true, " ok": false, "ok ": false, "[ok]": true, `a\b "c"`: true} {
		if zeigbar(s) != gut {
			t.Errorf("zeigbar(%q)", s)
		}
	}
}

// Was die Textdatei zeigt, muss die Zuordnung auch annehmen, sonst bliebe so eine Quittung für immer „unklar“.
func TestSicherungZeigbarZuordenbar(t *testing.T) {
	var s struct {
		Properties struct {
			Werte struct {
				Properties map[string]struct {
					PropertyNames struct{ Pattern string }
				}
			}
		}
	}
	roh, err := os.ReadFile("testdaten/zuordnung.schema.json")
	if err != nil || json.Unmarshal(roh, &s) != nil {
		t.Fatal(err)
	}
	for _, x := range sWerteSpalten {
		if m := s.Properties.Werte.Properties[x[0]+"."+x[1]].PropertyNames.Pattern; m != sWertRe.String() {
			t.Errorf("%s.%s: im Schema %s, im Agent %s", x[0], x[1], m, sWertRe)
		}
	}
	alle := ""
	for c := rune(' ' + 1); c < 0x180; c++ {
		if zeigbar(string(c)) {
			alle += string(c)
		}
	}
	for _, c := range "!\"#%&'()*+,-./:;?@[\\]_{}äöüÄÖÜßaZ09" {
		if !strings.ContainsRune(alle, c) {
			t.Errorf("%c nicht zeigbar", c)
		}
	}
	werte := map[string]string{"Übertragen, gut!": "ok", "Fehler #3": "nein"}
	for _, c := range alle {
		werte[string(c)] = "nein"
	}
	for len(werte) > 60 {
		for k := range werte {
			if len(k) == 1 && (k >= "a" && k <= "z" || k >= "A" && k <= "Z") {
				delete(werte, k)
				break
			}
		}
	}
	b, _ := json.Marshal(werte)
	z := demoZuordnung(t, `"werte": {`, `"werte": {"dmp_versand.status":`+string(b)+`,`)
	if len(z.Werte["dmp_versand.status"]) != len(werte) {
		t.Error("nicht alle angenommen")
	}
}

// Fragt das Modul nach „dmp2“, ohne dass beide Seiten zugestimmt haben, bleibt es trotzdem hier.
func TestSicherungDmp2OhneZustimmung(t *testing.T) {
	w, m, uhr, _, _ := patientenWache(t, "hinweise")
	m.vorgaben = strings.Replace(m.vorgaben, "{", `{"dmp2":true,`, 1)
	alt, _ := os.ReadFile(filepath.Join(w.ordner, sDateiZuordnung))
	neu := strings.Replace(string(alt), `"zeit": "wann"}`, `"zeit": "wann", "arzt": "wer"}`, 1)
	if neu == string(alt) {
		t.Fatal("Zuordnung nicht geändert")
	}
	var weg sWeg
	{
		srv := httptest.NewServer(m)
		defer srv.Close()
		weg = sWeg{client: srv.Client(), adresse: srv.URL + "/agent/x", token: "zugang", lieferung: "hinweise"}
	}
	for i, x := range []struct {
		zuordnung string
		basis     bool
		soll      bool
	}{{neu, false, false}, {string(alt), true, false}, {neu, true, true}} {
		_ = os.WriteFile(filepath.Join(w.ordner, sDateiZuordnung), []byte(x.zuordnung), 0o600)
		gelesen, dmp2 := 0, false
		w.lauf = func(_ context.Context, a sAuftrag) (sAusgabe, error) {
			gelesen, dmp2 = gelesen+1, a.Dmp2
			return sAusgabe{Ergebnis: "e" + strconv.Itoa(i), Pakete: []*sPaket{{Ct: "1"}}}, nil
		}
		g := weg
		g.marke, g.dmp2 = "m"+strconv.Itoa(i), x.basis
		w.setzen(&g)
		w.weiter(uhr, 5*time.Minute, 4)
		if gelesen != 1 || dmp2 != x.soll || m.neu() != "bereit,teil 1/1" { // die übrigen Hinweise gehen weiter
			t.Errorf("%d: %d-mal gelesen, dmp2 %v", i, gelesen, dmp2)
		}
	}
	// der Leseprozess: ohne Zustimmung ändert der Stand einer Dokumentation das Ergebnis nicht
	roh, _ := os.ReadFile(modulBeispiele + "hinweise-vorgaben.json")
	a := sAuftrag{Lieferung: "hinweise", Datei: "testdaten/demo.sicherung", Stand: demoStand.Unix(), Vorgaben: strings.Replace(string(roh), "{", `{"dmp2":true,`, 1)}
	lauf := func(ja bool, raus string) string {
		a.Dmp2 = ja
		bogen := d2Zeile("p1", "1", "2026-11-10 09:00:00+00", "f", "20264", raus, "b1", "arzt-1", "jedes Mal", "t", "t", "-")
		e, err := patientenLauf(context.Background(), d2Werkzeug(t, d2Daten{bogen, "#", "#"}), d2Zuordnung(t), a)
		if err != nil {
			t.Fatal(err)
		}
		return e.Ergebnis
	}
	if lauf(false, "-") != lauf(false, "2026-11-20") || lauf(true, "-") == lauf(true, "2026-11-20") || lauf(false, "-") == lauf(true, "-") {
		t.Error("Leseprozess beachtet die Zustimmung nicht")
	}
}

// Messung auf Wunsch: PRAXISHERZ_MESSEN=300000 go test -run Dmp2Tempo -v
func TestSicherungDmp2Tempo(t *testing.T) {
	n := 0
	for _, c := range os.Getenv("PRAXISHERZ_MESSEN") {
		n = n*10 + int(c-'0')
	}
	if n == 0 {
		t.Skip("nur auf Wunsch")
	}
	var bogen, paket, inhalt strings.Builder
	zahl := func(i int) string { s := "00000000" + strconv.Itoa(i); return s[len(s)-8:] }
	for i := range n {
		q := i % 40
		tag := strconv.Itoa(2017+q/4) + "-" + []string{"02", "05", "08", "11"}[q%4] + "-10 09:00:00+00"
		bogen.WriteString(d2Zeile("p"+strconv.Itoa(1+i%11), strconv.Itoa(1+i%9), tag, "f", strconv.Itoa(2017+q/4)+strconv.Itoa(1+q%4), tag, zahl(i)+"-0000-4000-8000-000000000000", "arzt-1", "jedes Mal", tag, tag, "-"))
		inhalt.WriteString(d2Zeile(zahl(i/20)+"-0000-4000-8000-000000000001", zahl(i)+"-0000-4000-8000-000000000000"))
		if i%20 == 0 {
			paket.WriteString(d2Zeile(zahl(i/20)+"-0000-4000-8000-000000000001", tag, "-", tag, "gut"))
		}
	}
	w, z := d2Werkzeug(t, d2Daten{bogen.String(), paket.String(), inhalt.String()}), d2Zuordnung(t)
	bogen.Reset()
	inhalt.Reset()
	for _, v := range []*hVorgaben{demoHinweisVorgaben(t), d2Vorgaben(t)} {
		runtime.GC()
		hoch, fertig, aus := uint64(0), make(chan bool), make(chan bool)
		go func() {
			defer close(aus)
			for {
				select {
				case <-fertig:
					return
				case <-time.After(5 * time.Millisecond):
					var m runtime.MemStats
					runtime.ReadMemStats(&m)
					hoch = max(hoch, m.HeapAlloc)
				}
			}
		}()
		beginn := time.Now()
		if _, err := hinweiseRechnen(context.Background(), w, "testdaten/demo.sicherung", z, v, demoStand); err != nil {
			t.Fatal(err)
		}
		dauer := time.Since(beginn)
		close(fertig)
		<-aus
		t.Logf("%d Dokumentationen, dmp2 %v: %v, höchstens %d MB", n, v.Dmp2 != nil, dauer.Round(10*time.Millisecond), hoch>>20)
	}
}

// Bis Oktober gesammelt mit Quittung, danach einzeln ohne Sendung; der Fehler steht an der Dokumentation selbst.
func TestSicherungSendeWege(t *testing.T) {
	bogen, paket, inhalt := "", "", ""
	dok := func(nr, raus, panne string) {
		bogen += d2Zeile("p1", "1", "2026-09-10 09:00:00+00", "f", "20263", raus, nr, "arzt-1", "jedes Mal", "t", "t", panne)
	}
	for i := range 12 {
		nr := "a" + strconv.Itoa(i)
		dok(nr, "2026-10-05 09:00:00+00", "-")
		inhalt += d2Zeile("k1", nr)
	}
	paket += d2Zeile("k1", "2026-10-05 09:01:00+00", "-", "2026-10-06 09:00:00+00", "gut")
	for i := range 11 {
		dok("e"+strconv.Itoa(i), "2026-11-05 09:00:00+00", map[bool]string{true: "2026-11-05 09:01:00+00", false: "-"}[i < 3])
	}
	dok("n1", "-", "-")
	text, err := werteRechnen(context.Background(), d2Werkzeug(t, d2Daten{bogen, paket, inhalt}), "testdaten/demo.sicherung", d2Zuordnung(t), demoStand)
	if err != nil {
		t.Fatal(err)
	}
	_, text, _ = strings.Cut(text, "je Monat\n")
	if soll := `  Monat    exportiert  in Sendung   bestätigt    quittiert   mit Fehler
  11/2026          11           0           0            0     unter 10
  10/2026          12          12          12           12            0
  Sendungen mit einer Dokumentation: 0, mit mehreren: unter 10, nie exportierte Dokumentationen: unter 10
`; text != soll {
		t.Errorf("%s\nstatt\n%s", text, soll)
	}
}
