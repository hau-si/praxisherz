//go:build linux

package main

// Von Hand hochgeladene Zuordnung: nie als unterschrieben, eigene Zustimmung, Nein wird gemerkt, höchstens ein Angebot. Nur die erfundene Zuordnung aus testdaten.

import (
	"encoding/base64"
	"encoding/json"
	"fmt"
	"net/http"
	"net/http/httptest"
	"net/url"
	"os"
	"path/filepath"
	"regexp"
	"strings"
	"testing"
	"time"
)

// handDatei: Beispiel ohne Ordner, Programm und Uhrzeiten, wie Praxisherz sie weitergibt
func handDatei(t *testing.T, fassung string) []byte {
	t.Helper()
	roh, _ := os.ReadFile("testdaten/zuordnung-demo.json")
	aus := regexp.MustCompile(`"ordner": "[^"]*", |, "werkzeug": "[^"]*", "zeiten": \[[^\]]*\]`).ReplaceAllString(strings.Replace(string(roh), "2026-12-26", fassung, 1), "")
	if strings.Contains(aus, "werkzeug") || strings.Contains(aus, `"ordner"`) {
		t.Fatal("Beispiel passt nicht")
	}
	return []byte(aus)
}

func handPaket(inhalt []byte, dazu map[string]string) []byte {
	m := map[string]string{"format": sHandFormat, "inhalt": base64.StdEncoding.EncodeToString(inhalt)}
	for k, v := range dazu {
		m[k] = v
	}
	b, _ := json.Marshal(m)
	return b
}

func TestHandNieUnterschrieben(t *testing.T) {
	k := testHersteller(t)
	datei := handDatei(t, "2026-12-26")
	p, err := paketOeffnen(handPaket(datei, nil))
	if err != nil || !p.Hand || p.Nummer != 0 || string(p.roh) != string(datei) {
		t.Fatal(p, err)
	}
	if u, err := paketOeffnen(hPaketBauen(k, datei, 3, "2026-12-26", nil)); err != nil || u.Hand {
		t.Error("unterschrieben gilt als von Hand", err)
	}
	// Was der Server dazu behauptet, zählt nicht; eine erfundene Unterschrift macht das Paket ungültig
	if p, err := paketOeffnen(handPaket(datei, map[string]string{"hand": "false", "nummer": "9", "zweck": sGeladenZweck})); err != nil || !p.Hand || p.Nummer != 0 {
		t.Error(p, err)
	}
	daten := base64.StdEncoding.EncodeToString([]byte(`{}`))
	for _, dazu := range []map[string]string{{"daten": daten}, {"signatur": base64.StdEncoding.EncodeToString(make([]byte, 64))}, {"daten": daten, "signatur": base64.StdEncoding.EncodeToString(make([]byte, 64))}, {"format": sGeladenFormat}} {
		if _, err := paketOeffnen(handPaket(datei, dazu)); err != errPaketUnterschrift {
			t.Error(dazu, err)
		}
	}
	// Nie Ordner, Programm oder Uhrzeiten; nie etwas anderes als eine Zuordnung
	demo, _ := os.ReadFile("testdaten/zuordnung-demo.json")
	mit := func(was string) []byte {
		return []byte(strings.Replace(string(datei), `"muster"`, was+`, "muster"`, 1))
	}
	for i, roh := range [][]byte{demo, mit(`"ordner": "/srv/x"`), mit(`"werkzeug": "/usr/bin/x"`), mit(`"zeiten": ["12:00"]`), []byte(`{"art":"` + sSummenArt + `"}`), []byte("x")} {
		if _, err := paketOeffnen(handPaket(roh, nil)); err != errPaketAufbau {
			t.Error(i, err)
		}
	}
}

// Doppelte Namen und Übergröße: Was der Agent benutzt, ist genau das, was das Schema geprüft hat; Eingespieltes bleibt lesbar.
func TestHandNichtsUngeprueft(t *testing.T) {
	datei := string(handDatei(t, "2026-12-26"))
	doppelt := strings.Replace(datei, `"tabellen":`, `"tabellen": {"boese": {"tabelle": "--schalter=/srv/x"}}, "tabellen":`, 1)
	if doppelt == datei {
		t.Fatal("Beispiel passt nicht")
	}
	if p, err := paketOeffnen(handPaket([]byte(doppelt), nil)); err == nil && p.z.Tabellen["boese"] != nil {
		t.Error("ungeprüfte Tabelle übernommen")
	}
	if _, err := paketOeffnen(handPaket([]byte(datei+strings.Repeat(" ", zuordnungMax)), nil)); err != errPaketAufbau {
		t.Error("zu groß angenommen", err)
	}
}

// Dieselbe Datei erst hochgeladen, dann vom Hersteller geladen: gleich die unterschriebene; die hochgeladene verschwindet auch, wenn das Holen scheitert.
func TestHandDannHersteller(t *testing.T) {
	k := testHersteller(t)
	datei := handDatei(t, "2026-12-26")
	antwort, code := handPaket(datei, nil), 200
	srv := httptest.NewTLSServer(http.HandlerFunc(func(w http.ResponseWriter, _ *http.Request) { w.WriteHeader(code); _, _ = w.Write(antwort) }))
	defer srv.Close()
	u, _ := url.Parse(srv.URL)
	alterPort := AgentPort
	AgentPort = u.Port()
	defer func() { AgentPort = alterPort }()
	a := &Agent{Ordner: t.TempDir(), cfg: &Config{ServerAdresse: "https://127.0.0.1"}, mtls: srv.Client()}
	a.ac.Token, a.ac.Gebunden = "geheim", true
	jetzt, hand := time.Now(), &sZuordnungAngabe{Pfad: "/agent/zuordnung", Pruef: pruefVoll(datei), Hand: true}
	a.zuordnungAngebot(hand, jetzt)
	if b := a.geladen.bereit; b == nil || !b.Hand {
		t.Fatal("nicht geholt")
	}
	antwort = hPaketBauen(k, datei, 4, "2026-12-26", nil)
	a.zuordnungAngebot(&sZuordnungAngabe{Pfad: "/agent/zuordnung", Pruef: pruefVoll(datei), Nummer: 4}, jetzt.Add(2*time.Second))
	if b := a.geladen.bereit; b == nil || b.Hand || b.Nummer != 4 {
		t.Fatal("wartet auf die Pause", b)
	}
	antwort = handPaket(datei, nil)
	a.zuordnungAngebot(hand, jetzt.Add(2*time.Minute))
	code = 500
	a.zuordnungAngebot(&sZuordnungAngabe{Pfad: "/agent/zuordnung", Pruef: strings.Repeat("a", 64), Nummer: 5}, jetzt.Add(3*time.Minute))
	if a.geladen.bereit != nil || a.status.Zuordnung != "" {
		t.Error("überholte hochgeladene wird weiter angeboten")
	}
}

func TestHandVomPraxisserver(t *testing.T) {
	k := testHersteller(t)
	eins, zwei := handDatei(t, "2026-12-26"), handDatei(t, "2026-12-27")
	antwort, rufe := handPaket(zwei, nil), 0
	srv := httptest.NewTLSServer(http.HandlerFunc(func(w http.ResponseWriter, _ *http.Request) { rufe++; _, _ = w.Write(antwort) }))
	defer srv.Close()
	u, _ := url.Parse(srv.URL)
	alterPort := AgentPort
	AgentPort = u.Port()
	defer func() { AgentPort = alterPort }()
	a := &Agent{Ordner: t.TempDir(), cfg: &Config{ServerAdresse: "https://127.0.0.1"}, mtls: srv.Client()}
	a.ac.Token, a.ac.Gebunden = "geheim", true
	soll := func(inhalt []byte, hand bool, nr int) *sZuordnungAngabe {
		return &sZuordnungAngabe{Pfad: "/agent/zuordnung", Nummer: nr, Pruef: pruefVoll(inhalt), Hand: hand}
	}
	jetzt := time.Now()
	melden := func() map[string]any { return a.geladen.melden(a.Ordner) }
	if melden()["hand"] != true {
		t.Error("Praxisherz muss sehen, dass dieser Agent hochgeladene Dateien kennt")
	}
	// Praxisherz gibt eine Datei ohne Unterschrift als unterschrieben aus: nicht abgelegt
	a.zuordnungAngebot(soll(zwei, false, 5), jetzt)
	if rufe != 1 || melden()["bereit_pruef"] != nil {
		t.Fatal("ohne Ankündigung angenommen")
	}
	antwort = handPaket(eins, nil)
	a.zuordnungAngebot(soll(eins, true, 0), jetzt.Add(2*time.Minute))
	if m := melden(); m["bereit_pruef"] != pruefVoll(eins) || m["bereit"] != 0 || zuordnungDa(a.Ordner) || a.status.Zuordnung != "2026-12-26" {
		t.Fatal(m)
	}
	// Ständig andere Angebote: höchstens eins, höchstens jede Minute geholt
	vor := rufe
	antwort = handPaket(zwei, nil)
	for i := range 30 {
		a.zuordnungAngebot(soll([]byte(fmt.Sprint(i)), true, 0), jetzt.Add(2*time.Minute+time.Duration(i)*2*time.Second))
	}
	if rufe != vor {
		t.Error("zu oft geholt", rufe-vor)
	}
	a.zuordnungAngebot(soll(zwei, true, 0), jetzt.Add(4*time.Minute))
	if melden()["bereit_pruef"] != pruefVoll(zwei) {
		t.Fatal(melden())
	}
	// Abgelehnt: verschwindet, kommt nicht wieder, eine andere erst nach einer Stunde
	v, err := vorschlagBereit(a.Ordner)
	if err != nil || !v.ablehnbar() {
		t.Fatal(err)
	}
	if _, err := v.ablehnen(jetzt); err != nil {
		t.Fatal(err)
	}
	if v, err := vorschlagBereit(a.Ordner); v != nil || err != nil {
		t.Error("Fenster käme noch einmal")
	}
	vor = rufe
	grund := func(inhalt []byte, nach time.Duration) any {
		a.zuordnungAngebot(soll(inhalt, true, 0), jetzt.Add(nach))
		return melden()["fehler"]
	}
	if f := grund(zwei, 10*time.Minute); f != "abgelehnt" || a.status.Zuordnung != "" {
		t.Error(f)
	}
	if _, err := os.Stat(filepath.Join(a.Ordner, sDateiGeladen)); err == nil {
		t.Error("abgelehnte Datei liegt noch da")
	}
	if f := grund(eins, 20*time.Minute); f != "pause" {
		t.Error(f)
	}
	if f := grund(zwei, 48*time.Hour); f != "abgelehnt" || rufe != vor {
		t.Error(f, rufe-vor)
	}
	antwort = handPaket(eins, nil)
	if f := grund(eins, 2*time.Hour); f != nil || melden()["bereit_pruef"] != pruefVoll(eins) {
		t.Error("nach einer Stunde", f, melden())
	}
	// Drei Mal Nein: Schluss. Vom Hersteller Unterschriebenes geht weiter.
	n := abgelehntLaden(a.Ordner)
	n.Pruef = append(n.Pruef, "b", "c")
	b, _ := json.Marshal(n)
	_ = os.WriteFile(filepath.Join(a.Ordner, sDateiAbgelehnt), b, 0o600)
	if f := grund(eins, 100*time.Hour); f != "gesperrt" {
		t.Error(f)
	}
	antwort = hPaketBauen(k, eins, 4, "2026-12-26", nil)
	a.zuordnungAngebot(soll(eins, false, 4), jetzt.Add(101*time.Hour))
	if m := melden(); m["bereit"] != 4 || m["fehler"] != nil {
		t.Error("unterschriebene", m)
	}
}

func TestHandZustimmen(t *testing.T) {
	k := testHersteller(t)
	ordner := t.TempDir()
	eins, zwei := handDatei(t, "2026-12-26"), handDatei(t, "2027-01-15")
	liegt := func(p []byte) { _ = os.WriteFile(filepath.Join(ordner, sDateiGeladen), p, 0o600) }
	ruf := func(ein string, args ...string) (string, int) {
		var aus strings.Builder
		ende := sicherungBefehl(append([]string{"--sicherung-einrichten"}, args...), ordner, strings.NewReader(ein), &aus)
		return aus.String(), ende
	}
	sBesitzer = uint32(os.Geteuid())
	defer func() { sBesitzer = 0 }()
	_ = os.WriteFile(filepath.Join(ordner, "client.json"), []byte("{}"), 0o600)
	liegt(handPaket(eins, nil))
	aus, ende := ruf("\n") // Eingabetaste, „j“: nichts geändert, wartet weiter
	if ende != 1 || zuordnungDa(ordner) || !strings.HasPrefix(aus, "ACHTUNG: Diese Zuordnung wurde VON HAND in Praxisherz hochgeladen. Sie ist NICHT vom Hersteller unterschrieben.") ||
		!strings.Contains(aus, "Fassung 26.12.2026, Prüfsumme: "+pruefKurz(pruefVoll(eins))) || !strings.Contains(aus, "- PATIENTENVERZEICHNIS") || strings.Contains(aus, "Unterschrift des Herstellers stimmt") || strings.Contains(aus, "(Nr.") || !strings.Contains(aus, "wartet weiter") {
		t.Fatal(ende, aus)
	}
	if aus, _ := ruf("j\n"); zuordnungDa(ordner) || !strings.Contains(aus, "wartet weiter") {
		t.Error(aus)
	}
	if aus, ende := ruf("ja\n"); ende != 0 || !zuordnungDa(ordner) {
		t.Fatal(ende, aus)
	}
	if da, nr := eingespielt(ordner); da != pruefVoll(eins) || nr != 0 {
		t.Error("darf nicht als Fassung des Herstellers zählen", nr)
	}
	log, _ := os.ReadFile(filepath.Join(ordner, "starter.log"))
	if !strings.Contains(string(log), "nicht vom Hersteller unterschrieben") {
		t.Errorf("%s", log)
	}
	// Ersetzt eine unterschriebene: steht dabei; danach zählt die alte Nummer nicht mehr
	liegt(hPaketBauen(k, eins, 7, "2026-12-26", nil))
	_ = os.Remove(filepath.Join(ordner, sDateiZuordnung))
	if aus, ende := ruf("ja\n"); ende != 0 {
		t.Fatal(aus)
	}
	liegt(handPaket(zwei, nil))
	if aus, ende := ruf("ja\n"); ende != 0 || !strings.Contains(aus, "Die bisherige ist vom Hersteller unterschrieben, diese hier nicht.") || strings.Contains(aus, "ÄLTER") {
		t.Error(ende, aus)
	}
	if _, nr := eingespielt(ordner); nr != 0 {
		t.Error(nr)
	}
	// Nein wird gemerkt; wer hier selbst eine Datei auswählt, hebt es auf
	liegt(handPaket(eins, nil))
	if aus, ende := ruf("nein\n"); ende != 1 || !strings.Contains(aus, "nicht noch einmal angeboten") || abgelehntLaden(ordner).grund(pruefVoll(eins), time.Now()) != "abgelehnt" {
		t.Error(ende, aus)
	}
	if aus, _ := ruf("ja\n"); !strings.Contains(aus, "Es wartet keine neue Zuordnung") {
		t.Error(aus)
	}
	if st, err := os.Stat(filepath.Join(ordner, sDateiAbgelehnt)); err != nil || st.Mode().Perm() != 0o600 {
		t.Error("nicht geschützt", err)
	}
	datei := filepath.Join(t.TempDir(), "z.json")
	_ = os.WriteFile(datei, eins, 0o600)
	if aus, ende := ruf("ja\n", datei); ende != 0 || len(abgelehntLaden(ordner).Pruef) != 0 {
		t.Error(ende, aus)
	}
	// Verwechslung mit den Summen, klein und groß
	for _, n := range []int{0, 300000} {
		_ = os.WriteFile(datei, []byte(`{"art":"`+sSummenArt+`"}`+strings.Repeat(" ", n)), 0o600)
		if aus, ende := ruf("ja\n", datei); ende != 1 || !strings.Contains(aus, "Auswertung → Einlesen") {
			t.Error(n, aus)
		}
	}
}
