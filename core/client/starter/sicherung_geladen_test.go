//go:build linux

package main

// Zuordnung vom Hersteller: Unterschrift, Zweck, ältere Fassung, Größe, Zustimmung. Nur die erfundene Zuordnung aus testdaten.

import (
	"crypto/ed25519"
	"encoding/base64"
	"encoding/json"
	"net/http"
	"net/http/httptest"
	"net/url"
	"os"
	"path/filepath"
	"strings"
	"testing"
	"time"
)

func testHersteller(t *testing.T) ed25519.PrivateKey {
	t.Helper()
	pub, priv, _ := ed25519.GenerateKey(nil)
	alt := sHersteller
	sHersteller = []ed25519.PublicKey{pub}
	t.Cleanup(func() { sHersteller = alt })
	return priv
}

func hPaketBauen(k ed25519.PrivateKey, inhalt []byte, nummer int, fassung string, aendern map[string]any) []byte {
	d := map[string]any{"format": sGeladenFormat, "zweck": sGeladenZweck, "nummer": nummer, "fassung": fassung, "pruef": pruefVoll(inhalt), "inhalt": base64.StdEncoding.EncodeToString(inhalt)}
	for f, w := range aendern {
		d[f] = w
	}
	daten, _ := json.Marshal(d)
	roh, _ := json.Marshal(map[string]string{"daten": base64.StdEncoding.EncodeToString(daten), "signatur": base64.StdEncoding.EncodeToString(ed25519.Sign(k, daten))})
	return roh
}

func TestHerstellerSchluesselWieImInstaller(t *testing.T) {
	installer, _ := filepath.Glob("../../../installer/lizenz/keys/*.pem")
	hier, _ := filepath.Glob("schluessel/*.pem")
	if len(installer) == 0 || len(installer) != len(hier) || len(sHersteller) != len(hier) {
		t.Fatal(installer, hier, len(sHersteller))
	}
	for _, d := range installer {
		a, _ := os.ReadFile(d)
		b, err := os.ReadFile(filepath.Join("schluessel", filepath.Base(d)))
		if err != nil || string(a) != string(b) {
			t.Error("schluessel/ muss gleich installer/lizenz/keys sein:", filepath.Base(d))
		}
	}
}

func TestPaketOeffnen(t *testing.T) {
	k := testHersteller(t)
	demo, _ := os.ReadFile("testdaten/zuordnung-demo.json")
	gut := hPaketBauen(k, demo, 3, "2026-12-26", nil)
	if p, err := paketOeffnen(gut); err != nil || p.Nummer != 3 || string(p.roh) != string(demo) || !p.z.darf("rechnungen") {
		t.Fatal(err)
	}
	_, fremd, _ := ed25519.GenerateKey(nil)
	var h map[string]string
	_ = json.Unmarshal(gut, &h)
	daten, _ := base64.StdEncoding.DecodeString(h["daten"])
	vertauscht, _ := json.Marshal(map[string]string{"daten": base64.StdEncoding.EncodeToString([]byte(strings.Replace(string(daten), `"nummer":3`, `"nummer":9`, 1))), "signatur": h["signatur"]})
	for was, roh := range map[string][]byte{
		"fremder Schlüssel": hPaketBauen(fremd, demo, 3, "2026-12-26", nil), "nachträglich geändert": vertauscht, "ohne Unterschrift": []byte(`{"daten":"` + h["daten"] + `"}`), "kaputt": []byte("x"),
		"fremder Zweck": hPaketBauen(k, demo, 3, "2026-12-26", map[string]any{"zweck": "etwas-anderes"}), "andere Antwort": hPaketBauen(k, demo, 3, "2026-12-26", map[string]any{"format": "praxisherz-lizenz-1"})} {
		if _, err := paketOeffnen(roh); err != errPaketUnterschrift {
			t.Error(was, err)
		}
	}
	for was, roh := range map[string][]byte{
		"Prüfsumme": hPaketBauen(k, demo, 3, "2026-12-26", map[string]any{"pruef": strings.Repeat("0", 64)}), "andere Fassung": hPaketBauen(k, demo, 3, "2027-01-01", nil), "ohne Nummer": hPaketBauen(k, demo, 0, "2026-12-26", nil),
		"keine Zuordnung": hPaketBauen(k, []byte(`{"format":1}`), 3, "2026-12-26", nil), "übergroß": hPaketBauen(k, append([]byte(strings.Repeat(" ", zuordnungMax)), demo...), 3, "2026-12-26", nil)} {
		if _, err := paketOeffnen(roh); err != errPaketAufbau {
			t.Error(was, err)
		}
	}
	sHersteller = herstellerSchluessel() // der echte Schlüssel nimmt nichts an, was ein Test unterschrieben hat
	if _, err := paketOeffnen(gut); err != errPaketUnterschrift {
		t.Error("echter Schlüssel:", err)
	}
}

func TestZuordnungVomPraxisserver(t *testing.T) {
	k := testHersteller(t)
	demo, _ := os.ReadFile("testdaten/zuordnung-demo.json")
	neu := []byte(strings.Replace(string(demo), "2026-12-26", "2027-01-15", 1))
	antwort, code, rufe := hPaketBauen(k, demo, 3, "2026-12-26", nil), 200, 0
	srv := httptest.NewTLSServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		rufe++
		if r.Method != "POST" || r.URL.Path != "/agent/zuordnung" || r.Header.Get("Authorization") != "Bearer geheim" {
			t.Error("Anfrage", r.Method, r.URL.Path)
		}
		w.WriteHeader(code)
		_, _ = w.Write(antwort)
	}))
	defer srv.Close()
	u, _ := url.Parse(srv.URL)
	alterPort := AgentPort
	AgentPort = u.Port()
	defer func() { AgentPort = alterPort }()
	a := &Agent{Ordner: t.TempDir(), cfg: &Config{ServerAdresse: "https://127.0.0.1"}}
	a.ac.Token = "geheim"
	soll := func(inhalt []byte, nr int) *sZuordnungAngabe {
		return &sZuordnungAngabe{Pfad: "/agent/zuordnung", Nummer: nr, Pruef: pruefVoll(inhalt)}
	}
	jetzt := time.Now()
	bereit := func() int { return a.geladen.melden(a.Ordner)["bereit"].(int) }
	// Nie ohne eigenes Zertifikat, nie an eine andere Adresse
	a.zuordnungAngebot(soll(demo, 3), jetzt)
	a.ac.Gebunden, a.mtls = true, srv.Client()
	a.zuordnungAngebot(&sZuordnungAngabe{Pfad: "/agent/../x", Nummer: 3, Pruef: pruefVoll(demo)}, jetzt)
	if rufe != 0 || bereit() != 0 || a.status.Zuordnung != "" {
		t.Fatal("ohne Zertifikat geholt")
	}
	// Falsch unterschrieben: abgelehnt, gemeldet, nicht gleich wieder geholt
	_, fremd, _ := ed25519.GenerateKey(nil)
	antwort = hPaketBauen(fremd, demo, 3, "2026-12-26", nil)
	a.zuordnungAngebot(soll(demo, 3), jetzt)
	a.zuordnungAngebot(soll(demo, 3), jetzt.Add(time.Minute))
	if m := a.geladen.melden(a.Ordner); rufe != 1 || m["fehler"] != "unterschrift" || m["bereit"] != 0 {
		t.Error(rufe, m)
	}
	// Übergroß, Fehler des Servers: nichts abgelegt
	antwort = []byte(strings.Repeat("x", sGeladenMax+1))
	a.zuordnungAngebot(soll(demo, 3), jetzt.Add(11*time.Minute))
	code = 500
	a.zuordnungAngebot(soll(demo, 3), jetzt.Add(22*time.Minute))
	if rufe != 3 || bereit() != 0 {
		t.Error("übergroß angenommen", rufe)
	}
	// Richtig: liegt bereit, wird nicht noch einmal geholt, ist geschützt, und gelesen wird damit noch nichts
	antwort, code = hPaketBauen(k, demo, 3, "2026-12-26", nil), 200
	a.zuordnungAngebot(soll(demo, 3), jetzt.Add(33*time.Minute))
	a.zuordnungAngebot(soll(demo, 3), jetzt.Add(60*time.Minute))
	st, err := os.Stat(filepath.Join(a.Ordner, sDateiGeladen))
	if err != nil || st.Mode().Perm() != 0o600 || rufe != 4 || bereit() != 3 || a.status.Zuordnung != "2026-12-26" || zuordnungDa(a.Ordner) {
		t.Fatal(rufe, bereit(), a.status.Zuordnung)
	}
	if _, da := a.geladen.melden(a.Ordner)["fehler"]; da {
		t.Error("alter Fehler bleibt stehen")
	}
	// Eingespielt: nichts mehr bereit; neue Fassung liegt daneben, gelesen wird mit der alten
	_ = os.WriteFile(filepath.Join(a.Ordner, sDateiZuordnung), demo, 0o600)
	a.zuordnungAngebot(soll(demo, 3), jetzt.Add(61*time.Minute))
	a.zuordnungAngebot(soll(demo, 3), jetzt.Add(62*time.Minute))
	if m := a.geladen.melden(a.Ordner); m["pruef"] != pruefVoll(demo) || m["bereit"] != 0 || a.status.Zuordnung != "" || rufe != 4 {
		t.Error("eingespielt", m, a.status.Zuordnung)
	}
	antwort = hPaketBauen(k, neu, 4, "2027-01-15", nil)
	a.zuordnungAngebot(soll(neu, 4), jetzt.Add(63*time.Minute))
	z, _ := zuordnungLaden(a.Ordner)
	if bereit() != 4 || z.Fassung != "2026-12-26" {
		t.Error("neue Fassung", bereit(), z.Fassung)
	}
	// Zurückgezogen oder ausgeschaltet
	a.zuordnungAngebot(nil, jetzt.Add(64*time.Minute))
	if bereit() != 0 || a.status.Zuordnung != "" || !zuordnungDa(a.Ordner) {
		t.Error("zurückgezogen")
	}
	log, _ := os.ReadFile(filepath.Join(a.Ordner, "starter.log"))
	if !strings.Contains(string(log), "wartet auf die Zustimmung") || strings.Contains(string(log), "kundennr") {
		t.Errorf("%s", log)
	}
}

func TestZuordnungZustimmen(t *testing.T) {
	k := testHersteller(t)
	werkzeug, ordner := demoWerkzeug(t), t.TempDir()
	roh, _ := os.ReadFile("testdaten/zuordnung-demo.json")
	fassung := func(tag, erlaubt string) []byte {
		return []byte(strings.NewReplacer("/srv/demo/sicherung", ordner, "/usr/local/bin/demo-lesen", werkzeug, "2026-12-26", tag, `["summen", "verzeichnis", "hinweise", "rechnungen"]`, erlaubt).Replace(string(roh)))
	}
	alt, neu := fassung("2026-12-26", `["summen"]`), fassung("2027-01-15", `["summen", "hinweise"]`)
	liegt := func(p []byte) { _ = os.WriteFile(filepath.Join(ordner, sDateiGeladen), p, 0o600) }
	ruf := func(ein string, args ...string) (string, int) {
		var aus strings.Builder
		ende := sicherungBefehl(append([]string{"--sicherung-einrichten"}, args...), ordner, strings.NewReader(ein), &aus)
		return aus.String(), ende
	}
	sBesitzer = uint32(os.Geteuid())
	defer func() { sBesitzer = 0 }()
	_ = os.WriteFile(filepath.Join(ordner, "client.json"), []byte("{}"), 0o600)
	// Nichts geladen: Der Text sagt, welche Datei gemeint ist und woher sie kommt
	if aus, ende := ruf("ja\n"); ende != 1 || !strings.Contains(aus, "Zuordnung laden") || !strings.Contains(aus, "keine Datei aus T2med") || !strings.Contains(aus, "<Datei>") {
		t.Error(ende, aus)
	}
	// Falsch unterschrieben hingelegt: auch hier noch einmal geprüft
	_, fremd, _ := ed25519.GenerateKey(nil)
	liegt(hPaketBauen(fremd, alt, 1, "2026-12-26", nil))
	if aus, ende := ruf("ja\n"); ende != 1 || zuordnungDa(ordner) || !strings.Contains(aus, "Unterschrift") {
		t.Error(ende, aus)
	}
	liegt(hPaketBauen(k, alt, 3, "2026-12-26", nil))
	for _, nein := range []string{"\n", "nein\n", "j\n", ""} {
		if aus, ende := ruf(nein); ende != 1 || zuordnungDa(ordner) || !strings.Contains(aus, "nichts geändert") {
			t.Error(ende, aus)
		}
	}
	aus, ende := ruf("ja\n")
	if da, nr := eingespielt(ordner); ende != 0 || da != pruefVoll(alt) || nr != 3 || !strings.Contains(aus, "Fassung 26.12.2026 (Nr. 3)") || !strings.Contains(aus, "- SUMMEN") || strings.Contains(aus, "- HINWEISE") || strings.Contains(aus, "ersetzt") {
		t.Fatal(ende, da, nr, aus)
	}
	if _, err := os.Stat(filepath.Join(ordner, sDateiGeladen)); err == nil {
		t.Error("Paket liegt noch da")
	}
	if aus, ende := ruf(""); ende != 1 || !strings.Contains(aus, "Es wartet keine neue Zuordnung") {
		t.Error(ende, aus)
	}
	// Neue Fassung: sagt, was sie ersetzt und was neu erlaubt ist
	liegt(hPaketBauen(k, neu, 4, "2027-01-15", nil))
	if aus, ende := ruf("ja\n"); ende != 0 || !strings.Contains(aus, "Sie ersetzt die bisherige (Fassung 26.12.2026)") || !strings.Contains(aus, "Neu erlaubt sie: Hinweise je Patient.") || strings.Contains(aus, "ÄLTER") {
		t.Error(ende, aus)
	}
	// Ältere (vom Hersteller wieder in Kraft gesetzt, oder untergeschoben): deutliche Warnung
	liegt(hPaketBauen(k, alt, 3, "2026-12-26", nil))
	if aus, ende := ruf("nein\n"); ende != 1 || !strings.Contains(aus, "ACHTUNG: Sie ist ÄLTER") {
		t.Error(ende, aus)
	}
	liegt(hPaketBauen(k, fassung("2027-01-15", `["hinweise"]`), 2, "2027-01-15", nil)) // gleiches Datum, kleinere Nummer
	if aus, _ := ruf("nein\n"); !strings.Contains(aus, "ÄLTER") {
		t.Error(aus)
	}
	if strings.Contains(aus, "Haftung") {
		t.Error("der Haftungssatz gehört nicht in den Agent")
	}
	// Von Hand mit Datei geht weiter; entfernen räumt auch die Nummer weg
	datei := filepath.Join(t.TempDir(), "z.json")
	_ = os.WriteFile(datei, alt, 0o600)
	if aus, ende := ruf("ja\n", datei); ende != 0 {
		t.Error(aus)
	}
	if _, nr := eingespielt(ordner); nr != 0 {
		t.Error("Nummer der vorigen gilt nicht für eine Datei von Hand")
	}
	if err := sicherungAus(ordner); err != nil || zuordnungDa(ordner) {
		t.Error(err)
	}
	if _, err := os.Stat(filepath.Join(ordner, sDateiNummer)); err == nil {
		t.Error("Nummer bleibt liegen")
	}
}

func TestZuordnungAmSymbol(t *testing.T) {
	z := zuordnungZeile("2026-12-26", "windows")
	if len(z) != 1 || z[0].Titel+" "+z[0].Wert != "Zuordnung bereit – hier klicken" || z[0].Farbe != Gelb || len(zuordnungZeile("", "windows")) != 0 {
		t.Error(z)
	}
	if l := zuordnungZeile("2026-12-26", "linux")[0].Wert; !strings.Contains(l, "sudo /opt/praxisherz-agent/praxisherz-starter --sicherung-einrichten") {
		t.Error(l)
	}
	v := AnsichtBauen(Status{Zeit: time.Now().Unix(), Verbunden: true, DruckerOk: true, Drucker: []string{"x"}, Aufrufe: 1, Zertifikat: true, Zuordnung: "2026-12-26"}, true, time.Now())
	if v.Farbe != Gelb {
		t.Error("Symbol zeigt nicht, dass etwas wartet")
	}
	klick := ""
	teile, _ := (&Fenster{Ansicht: v}).Teile()
	for _, k := range teile {
		if k.Aktion == "zuordnung" {
			klick = k.Text
		}
	}
	if !strings.HasPrefix(klick, "Zuordnung bereit – ") {
		t.Errorf("Zeile nicht anklickbar: %q", klick)
	}
}
