//go:build linux

package main

// Schalter auf dem T2med-Server: ab Werk aus, nur hier umzuschalten, und was trotz Schalter weiter fragt. Nur die erfundene Zuordnung aus testdaten.

import (
	"crypto/ed25519"
	"encoding/json"
	"errors"
	"os"
	"path/filepath"
	"regexp"
	"slices"
	"strings"
	"testing"
	"time"
)

func (f *agentNeuFeld) umschalten(ein string) (string, int) {
	var aus strings.Builder
	ende := automatikBefehl(f.dir, strings.NewReader(ein), &aus)
	return aus.String(), ende
}

func (f *agentNeuFeld) letzte() map[string]any {
	z, _ := f.fragen[len(f.fragen)-1]["zuordnung"].(map[string]any)
	return z
}

// eingespieltMit setzt die eingespielte Zuordnung und ihre Nummer (0 = von Hand)
func (f *agentNeuFeld) eingespieltMit(t *testing.T, inhalt string, nummer int) {
	t.Helper()
	if err := os.WriteFile(filepath.Join(f.dir, sDateiZuordnung), []byte(inhalt), 0o600); err != nil {
		t.Fatal(err)
	}
	b, _ := json.Marshal(map[string]any{"nummer": nummer, "pruef": pruefVoll([]byte(inhalt))})
	_ = os.WriteFile(filepath.Join(f.dir, sDateiNummer), b, 0o600)
}

func (f *agentNeuFeld) zuordnungDa(k ed25519.PrivateKey, inhalt string, nummer int) {
	var z struct{ Fassung string }
	_ = json.Unmarshal([]byte(inhalt), &z)
	f.paket = hPaketBauen(k, []byte(inhalt), nummer, z.Fassung, nil)
	f.zuordn = sZuordnungAngabe{Pfad: "/agent/zuordnung", Nummer: nummer, Pruef: pruefVoll([]byte(inhalt))}
}

func (f *agentNeuFeld) istEingespielt(inhalt string) bool {
	b, _ := os.ReadFile(filepath.Join(f.dir, sDateiZuordnung))
	return string(b) == inhalt
}

func TestSchalterDatei(t *testing.T) {
	f := neuesAgentNeuFeld(t)
	pfad := filepath.Join(f.dir, sDateiAuto)
	if schalterLaden(f.dir) != (sSchalter{}) {
		t.Fatal("ab Werk an")
	}
	// Jeder Schalter für sich, nur ein ausgeschriebenes „ja“ zählt, Ende der Eingabe ändert nichts
	for _, z := range []struct {
		ein  string
		soll sSchalter
	}{{"\n\n", sSchalter{}}, {"", sSchalter{}}, {"j\ny\n", sSchalter{}}, {"ja\nnein\n", sSchalter{Agent: true}}, {"nein\nja\n", sSchalter{true, true}}, {"ja\n", sSchalter{Zuordnung: true}}, {"\nja\n", sSchalter{}}} {
		aus, ende := f.umschalten(z.ein)
		if ende != 0 || schalterLaden(f.dir) != z.soll || !strings.Contains(aus, "Updates des Agents ohne Bestätigung: "+anAus(z.soll.Agent)+"\nNeue Zuordnungsdatei automatisch: "+anAus(z.soll.Zuordnung)) {
			t.Errorf("%q %v %v %s", z.ein, ende, schalterLaden(f.dir), aus)
		}
	}
	if aus, _ := f.umschalten(""); !strings.Contains(aus, "Wer den Praxisherz-Server übernimmt, könnte damit auch hier Programme ausführen") || strings.Count(aus, "Einschalten?") != 2 {
		t.Error("nicht ehrlich:", aus)
	}
	_, _ = f.umschalten("ja\nja\n")
	if st, err := os.Stat(pfad); err != nil || st.Mode().Perm() != 0o600 {
		t.Error("nicht geschützt", err)
	}
	if vorab, _ := filepath.Glob(filepath.Join(f.dir, "*vorab*")); len(vorab) != 0 {
		t.Error(vorab)
	}
	// Von anderen änderbar, kaputt, Verknüpfung, Ordner: aus
	if _ = os.Chmod(pfad, 0o666); schalterLaden(f.dir) != (sSchalter{}) {
		t.Error("gilt, obwohl jeder sie ändern darf")
	}
	_ = os.Chmod(pfad, 0o600)
	for _, kaputt := range []string{"", "ja", `{"agent":"ja"}`, `{"agent":true`, `{"agent":true,"x":"` + strings.Repeat("x", 2000) + `"}`} {
		if _ = os.WriteFile(pfad, []byte(kaputt), 0o600); schalterLaden(f.dir) != (sSchalter{}) {
			t.Error("gilt:", kuerzen(kaputt, 40))
		}
	}
	echt := filepath.Join(f.dir, "echt.json")
	_ = os.WriteFile(echt, []byte(`{"agent":true,"zuordnung":true}`), 0o600)
	_ = os.Remove(pfad)
	if _ = os.Symlink(echt, pfad); schalterLaden(f.dir) != (sSchalter{}) {
		t.Error("Verknüpfung gilt")
	}
	_ = os.Remove(pfad)
	// Mit der Zuordnung gehen auch die Schalter; ohne Zuordnung gibt es nichts umzuschalten
	_, _ = f.umschalten("ja\nja\n")
	if err := sicherungAus(f.dir); err != nil || schalterLaden(f.dir) != (sSchalter{}) {
		t.Error("nach --sicherung-aus noch an")
	}
	if aus, ende := f.umschalten("ja\nja\n"); ende != 1 || !strings.Contains(aus, "nichts umzuschalten") {
		t.Error(ende, aus)
	}
	if schalterLaden(f.dir) != (sSchalter{}) {
		t.Error("ohne Zuordnung eingeschaltet")
	}
	alter := sBesitzer
	sBesitzer = 0
	if os.Geteuid() != 0 {
		if aus, ende := f.umschalten("ja\n"); ende != 1 || !strings.Contains(aus, "sudo") {
			t.Error(aus)
		}
	}
	sBesitzer = alter
}

// Schalter 1: Eine wartende Fassung kommt nach dem Einschalten von selbst, mit Prüfsumme und Pause wie auf anderen PCs
func TestAgentVonSelbst(t *testing.T) {
	f := neuesAgentNeuFeld(t)
	if f.schritt(t) != nil || f.a.status.AgentNeu == nil || f.a.status.Automatik == nil || f.geladen != 0 {
		t.Fatal("ohne Schalter")
	}
	_, _ = f.umschalten("nein\nja\n") // nur die Zuordnung: der Agent fragt weiter
	if f.schritt(t) != nil || f.schritt(t) != nil || f.a.status.AgentNeu == nil || f.geladen != 0 {
		t.Fatal("falscher Schalter wirkt")
	}
	f.anbieten("99.0.0", strings.Repeat("0", 64)) // Prüfsumme passt nicht
	_, _ = f.umschalten("ja\nnein\n")
	if f.schritt(t) != nil || f.laeuft() != "altes Programm" || f.a.status.AgentNeu != nil || !strings.Contains(f.a.status.AktualisierungFehler, "Prüfsumme") {
		t.Fatal(f.laeuft(), f.a.status)
	}
	geladen := f.geladen
	if f.schritt(t) != nil || f.geladen != geladen {
		t.Error("ohne Pause noch einmal geladen")
	}
	if v := AnsichtBauen(f.a.status, true, time.Now()); !v.Automatik || !slices.ContainsFunc(v.Zeilen, func(z Zeile) bool { return strings.Contains(z.Wert, "neuer Versuch in 10 Minuten") }) {
		t.Error(v.Zeilen)
	}
	if aus, ende := f.befehl("ja\n"); ende != 1 || !strings.Contains(aus, "von selbst") {
		t.Error(aus)
	}
	f.anbieten("99.0.1", pruefVon(f.programm))
	if err := f.schritt(t); !errors.Is(err, errNeustart) || f.laeuft() != "neues Programm" || !strings.Contains(f.log(), "neue Version 99.0.1 von selbst eingespielt, vorher "+version) {
		t.Fatal(err, f.log())
	}
	// Wieder aus: fragt wieder
	f.neuStart()
	_, _ = f.umschalten("ja\nnein\n")
	f.anbieten("99.0.2", pruefVon([]byte("noch neuer")))
	f.programm = []byte("noch neuer")
	if f.schritt(t) != nil || f.a.status.AgentNeu == nil || f.laeuft() != "neues Programm" {
		t.Error("ausgeschaltet und trotzdem aktualisiert")
	}
	if !slices.Contains([]any{false}, f.letzte()["auto"].(map[string]any)["agent"]) || f.letzte()["auto"].(map[string]any)["zuordnung"] != true {
		t.Error(f.letzte())
	}
}

// Schalter 2: nur Unterschriebenes mit höherer Nummer, das nichts Neues erlaubt und nichts umstellt
func TestZuordnungVonSelbst(t *testing.T) {
	k := testHersteller(t)
	roh, _ := os.ReadFile("testdaten/zuordnung-demo.json")
	alt := string(roh)
	neu := strings.Replace(alt, "2026-12-26", "2027-01-15", 1)
	f := neuesAgentNeuFeld(t)
	f.anbieten(version, "")
	f.eingespieltMit(t, alt, 3)
	f.zuordnungDa(k, neu, 4)
	if _ = f.schritt(t); f.istEingespielt(neu) || f.a.status.Zuordnung == "" {
		t.Fatal("ohne Schalter eingespielt")
	}
	_, _ = f.umschalten("ja\nnein\n")
	if _ = f.schritt(t); f.istEingespielt(neu) {
		t.Fatal("falscher Schalter wirkt")
	}
	_, _ = f.umschalten("nein\nja\n")
	if _ = f.schritt(t); !f.istEingespielt(neu) || f.a.status.Zuordnung != "" {
		t.Fatal("nicht eingespielt", f.log())
	}
	if p, n := eingespielt(f.dir); p != pruefVoll([]byte(neu)) || n != 4 {
		t.Error(p, n)
	}
	if _, err := os.Stat(filepath.Join(f.dir, sDateiGeladen)); err == nil {
		t.Error("liegt noch bereit")
	}
	if !strings.Contains(f.log(), "Zuordnung Nr. 4 (Fassung 2027-01-15) von selbst eingespielt, vorher Nr. 3") {
		t.Error(f.log())
	}
	_ = f.schritt(t)
	if m := f.letzte(); m["nummer"] != 4.0 || m["fehler"] != nil || m["auto_grund"] != nil {
		t.Error(m)
	}

	ohneRechnungen := strings.Replace(alt, `, "rechnungen"`, "", 1)
	if ohneRechnungen == alt {
		ohneRechnungen = regexp.MustCompile(`,\s*"rechnungen"\s*\]`).ReplaceAllString(alt, "]")
	}
	if ohneRechnungen == alt {
		t.Fatal("Testdatei anders als gedacht")
	}
	anderer := strings.Replace(neu, "/srv/demo/sicherung", "/srv/demo/anders", 1)
	werkzeug := strings.Replace(neu, "/usr/local/bin/demo-lesen", "/usr/local/bin/demo-anders", 1)
	aelter := strings.Replace(alt, "2026-12-26", "2026-11-01", 1)
	for was, z := range map[string]struct {
		da, neu    string
		nrDa, nr   int
		grund      string
		handgesetz bool
	}{
		"gleiche Nummer":       {alt, neu, 4, 4, "aelter", false},
		"ältere Nummer":        {alt, neu, 5, 4, "aelter", false},
		"älteres Datum":        {alt, aelter, 3, 4, "aelter", false},
		"bisher von Hand":      {alt, neu, 0, 4, "handalt", false},
		"neue Lieferung":       {ohneRechnungen, neu, 3, 4, "umfang", false},
		"anderer Ordner":       {alt, anderer, 3, 4, "ort", false},
		"anderes Programm":     {alt, werkzeug, 3, 4, "ort", false},
		"bisherige unlesbar":   {"kaputt", neu, 3, 4, "unlesbar", false},
		"weniger als bisher":   {alt, strings.Replace(ohneRechnungen, "2026-12-26", "2027-01-15", 1), 3, 4, "", false},
		"von Hand geschrieben": {alt, string(handDatei(t, "2027-01-15")), 3, 0, "hand", true},
	} {
		f.neuStart()
		f.eingespieltMit(t, z.da, z.nrDa)
		f.zuordnungDa(k, z.neu, z.nr)
		if z.handgesetz {
			f.paket = handPaket([]byte(z.neu), nil)
			f.zuordn = sZuordnungAngabe{Pfad: "/agent/zuordnung", Pruef: pruefVoll([]byte(z.neu)), Hand: true}
		}
		_ = f.schritt(t)
		_ = f.schritt(t)
		m := f.letzte()
		if z.grund == "" {
			if !f.istEingespielt(z.neu) {
				t.Error(was, m)
			}
			continue
		}
		if !f.istEingespielt(z.da) || m["auto_grund"] != z.grund || f.a.status.Zuordnung == "" {
			t.Error(was, m, f.a.status.Zuordnung, f.log())
		}
		if strings.Contains(f.log(), "Fassung  ") || !strings.Contains(f.log(), autoGruende[z.grund]) {
			t.Error(was, "Grund fehlt im Protokoll")
		}
		if v, err := vorschlagBereit(f.dir); err != nil || v == nil || z.da != "kaputt" && !strings.Contains(v.text(), "Diese wartet auf Ihre Zustimmung: ") {
			t.Error(was, "Fenster nennt den Grund nicht", err)
		}
	}
	// Die erste auf diesem Rechner, falsche Unterschrift
	f.neuStart()
	_ = os.Remove(filepath.Join(f.dir, sDateiZuordnung))
	f.zuordnungDa(k, neu, 9)
	_ = f.schritt(t)
	if zuordnungDa(f.dir) || f.a.geladen.auto != "erste" {
		t.Error("die erste ohne Zustimmung", f.a.geladen.auto)
	}
	_, fremd, _ := ed25519.GenerateKey(nil)
	f.neuStart()
	f.eingespieltMit(t, alt, 3)
	f.zuordnungDa(fremd, neu, 9)
	_ = os.Remove(filepath.Join(f.dir, sDateiGeladen))
	if _ = f.schritt(t); !f.istEingespielt(alt) || f.a.geladen.fehler != "unterschrift" {
		t.Error("fremde Unterschrift", f.a.geladen.fehler)
	}
}

// Angaben dieses Servers bleiben; was aus Praxisherz noch wartet, gilt danach nicht heimlich mit. Klappt das Schreiben nicht, bleibt die bisherige.
func TestZuordnungVonSelbstOrt(t *testing.T) {
	k := testHersteller(t)
	roh, _ := os.ReadFile("testdaten/zuordnung-demo.json")
	alt := string(roh)
	neu := strings.Replace(alt, "2026-12-26", "2027-01-15", 1)
	ohne := strings.Replace(neu, `"ordner": "/srv/demo/sicherung", `, "", 1) // Datei für alle Praxen nennt den Ordner nicht mehr
	if ohne == neu {
		t.Fatal("Testdatei anders als gedacht")
	}
	f := neuesAgentNeuFeld(t)
	f.anbieten(version, "")
	f.eingespieltMit(t, alt, 3)
	_, _ = f.umschalten("nein\nja\n")
	f.angaben = sWunsch{sOrt: sOrt{Ordner: "/srv/untergeschoben"}, Zeiten: []string{}, Kennung: "abc"}
	_ = f.schritt(t)
	f.zuordnungDa(k, ohne, 4)
	_ = os.Mkdir(filepath.Join(f.dir, "sicherung-zuordnung-vorab.json"), 0o700) // Schreiben scheitert
	if _ = f.schritt(t); !f.istEingespielt(alt) || f.a.geladen.auto != "fehler" || strings.Count(f.log(), "ließ sich nicht von selbst einspielen") != 1 {
		t.Fatal(f.a.geladen.auto, f.log())
	}
	_ = os.Remove(filepath.Join(f.dir, "sicherung-zuordnung-vorab.json"))
	if _ = f.schritt(t); !f.istEingespielt(alt) {
		t.Error("ohne Pause noch einmal versucht")
	}
	f.a.geladen.autoZeit = time.Now().Add(-sGeladenPause)
	if _ = f.schritt(t); !f.istEingespielt(ohne) {
		t.Fatal(f.log())
	}
	z, err := zuordnungLaden(f.dir)
	if err != nil || z.Sicherung.Ordner != "/srv/demo/sicherung" || z.Sicherung.Werkzeug != "/usr/local/bin/demo-lesen" {
		t.Error(err, z.Sicherung)
	}
	if s := ortStand(f.dir, z); !s.wartet {
		t.Error("Angabe aus Praxisherz wartet nicht mehr")
	}
}

// Die erweiterten Angaben zu DMP stehen im Wortlaut der Zustimmung: Kommen sie dazu, fragt der Agent
func TestAutoGrundDmp(t *testing.T) {
	k := testHersteller(t)
	roh, _ := os.ReadFile("testdaten/zuordnung-demo.json")
	f := neuesAgentNeuFeld(t)
	f.eingespieltMit(t, string(roh), 3)
	p, err := paketOeffnen(hPaketBauen(k, roh, 4, "2026-12-26", nil))
	if err != nil {
		t.Fatal(err)
	}
	if g, _ := autoGrund(f.dir, p); g != "" {
		t.Fatal(g)
	}
	da, _ := zuordnungLaden(f.dir)
	if da.dmp2Da() {
		t.Skip("die Testdatei nennt sie schon")
	}
	p.z.Tabellen["dmp"].Spalten["arzt"] = "erfunden"
	if g, _ := autoGrund(f.dir, p); g != "umfang" {
		t.Error(g)
	}
}

func TestAutomatikAnzeige(t *testing.T) {
	jetzt := time.Now()
	s := Status{Zeit: jetzt.Unix(), Verbunden: true, Version: version, Automatik: &sSchalter{}}
	v := AnsichtBauen(s, true, jetzt)
	i := slices.IndexFunc(v.Zeilen, func(z Zeile) bool { return z.Titel == automatikTitel })
	if i < 0 || v.Zeilen[i].Wert != "aus" || v.Zeilen[i].Farbe != Grau || !v.Automatik {
		t.Fatal(v.Zeilen)
	}
	knopf := func(v Ansicht) bool {
		teile, _ := (&Fenster{Ansicht: v, Details: true}).bauen()
		return slices.ContainsFunc(teile, func(t Teil) bool { return t.Aktion == "automatik" && t.Text == automatikKnopf })
	}
	if !knopf(v) {
		t.Error("Knopf fehlt")
	}
	s.Automatik = nil
	if v := AnsichtBauen(s, true, jetzt); v.Automatik || knopf(v) || slices.ContainsFunc(v.Zeilen, func(z Zeile) bool { return z.Titel == automatikTitel }) {
		t.Error("auf anderen PCs sichtbar")
	}
	for w, soll := range map[sSchalter]string{{true, false}: "nur der Agent", {false, true}: "nur die Zuordnung", {true, true}: "Agent und Zuordnung"} {
		if w.text() != soll {
			t.Error(w)
		}
	}
	if terminalBefehl("darwin", automatikBefehlName) != "sudo '/Library/Application Support/Praxisherz/praxisherz-starter' --automatik" || terminalBefehl("linux", automatikBefehlName) != "sudo /opt/praxisherz-agent/praxisherz-starter --automatik" {
		t.Error("Befehl im Terminal")
	}
	if alle, err := os.ReadFile("../../php/T2medZuordnung.php"); err == nil {
		for g := range autoGruende {
			if !strings.Contains(string(alle), "'"+g+"' =>") {
				t.Error("Grund fehlt in core/php/T2medZuordnung.php:", g)
			}
		}
	}
}
