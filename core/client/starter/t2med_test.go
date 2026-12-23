package main

import (
	"os"
	"path/filepath"
	"strings"
	"testing"
	"time"
)

func t2medTestVorgabe(jetzt time.Time) *T2medVorgabe {
	return &T2medVorgabe{Benutzer: "cbeispiel", Passwort: "T2-Geheim-42", Titel: "T2med Anmeldung", Programm: "javaw.exe", Bis: jetzt.Add(time.Hour).Unix()}
}

func TestT2medDateiOhneGeheimnisse(t *testing.T) {
	ordner := t.TempDir()
	jetzt := time.Now()
	if err := t2medFensterSchreiben(ordner, t2medTestVorgabe(jetzt), 7); err != nil {
		t.Fatal(err)
	}
	b, _ := os.ReadFile(filepath.Join(ordner, t2medDatei))
	if strings.Contains(string(b), "cbeispiel") || strings.Contains(string(b), "T2-Geheim") {
		t.Fatalf("Geheimnis in der Datei: %s", b)
	}
	f := T2medFensterLesen(ordner, jetzt)
	if !f.An || f.Nr != 7 || f.Titel != "T2med Anmeldung" || f.Programm != "javaw.exe" || f.Kennung != t2medKennung(t2medTestVorgabe(jetzt).Benutzer) {
		t.Fatalf("gelesen: %+v", f)
	}
	if T2medFensterLesen(ordner, jetzt.Add(2*time.Hour)).An {
		t.Fatal("abgelaufen gilt nicht")
	}
	_ = t2medFensterSchreiben(ordner, nil, 8)
	if T2medFensterLesen(ordner, jetzt).An {
		t.Fatal("weg ist weg")
	}
	_ = os.WriteFile(filepath.Join(ordner, t2medDatei), []byte("kaputt"), 0o644)
	if T2medFensterLesen(ordner, jetzt).An {
		t.Fatal("kaputte Datei = nichts")
	}
}

func TestT2medVornZiel(t *testing.T) {
	if z := t2medVornZiel(T2medFenster{}); !z.An || z.Titel != "T2med" || z.Programm != "" {
		t.Fatalf("ohne Karte gilt der übliche Titel: %+v", z)
	}
	z := t2medVornZiel(T2medFenster{An: true, Titel: "Praxis T2", Programm: "t2.exe", Kennung: "abc", Wechseln: true})
	if z.Titel != "Praxis T2" || z.Programm != "t2.exe" || z.Kennung != "" || z.Wechseln {
		t.Fatalf("eingestellter Titel und Programm, sonst nichts: %+v", z)
	}
	if !t2medPasst(t2medVornZiel(T2medFenster{}), "t2med", "") || t2medPasst(t2medVornZiel(T2medFenster{}), "T2med Hilfe", "") {
		t.Fatal("nur das Fenster mit genau diesem Titel")
	}
}

func TestT2medFensterErkennen(t *testing.T) {
	f := T2medFenster{An: true, Nr: 1, Titel: "T2med Anmeldung", Programm: "javaw.exe"}
	faelle := []struct {
		titel, pfad string
		ok          bool
	}{
		{"T2med Anmeldung", `C:\Program Files\T2med\jre\bin\javaw.exe`, true},
		{"t2med anmeldung", `C:\x\JAVAW.EXE`, true},
		{"T2med Anmeldung – Praxis", `C:\x\javaw.exe`, false},
		{"T2med – Patient Mustermann", `C:\x\javaw.exe`, false},
		{"T2med Anmeldung", `C:\Windows\notepad.exe`, false},
		{"", `C:\x\javaw.exe`, false},
	}
	for _, c := range faelle {
		if t2medPasst(f, c.titel, c.pfad) != c.ok {
			t.Errorf("%q %q: erwartet %v", c.titel, c.pfad, c.ok)
		}
	}
	f.Programm = ""
	if !t2medPasst(f, " T2med Anmeldung ", `C:\egal.exe`) {
		t.Error("ohne Programm zählt nur der Titel")
	}
	if t2medPasst(T2medFenster{Titel: "T2med Anmeldung"}, "T2med Anmeldung", "") {
		t.Error("nicht an = nie")
	}
}

func TestT2medAblageGrenzen(t *testing.T) {
	jetzt := time.Now()
	var a T2medAblage
	if _, ok := a.Abgeben(jetzt); ok {
		t.Fatal("leer gibt nichts")
	}
	nr := a.Setzen(t2medTestVorgabe(jetzt), jetzt)
	b, ok := a.Abgeben(jetzt)
	be, pw, n, ok2 := t2medDaten(b)
	if !ok || !ok2 || be != "cbeispiel" || pw != "T2-Geheim-42" || n != nr || strings.Contains(string(b), "javaw") {
		t.Fatalf("Abgabe: %s", b)
	}
	if _, ok := a.Abgeben(jetzt.Add(time.Second)); ok {
		t.Fatal("Abstand nicht eingehalten")
	}
	a.Abgeben(jetzt.Add(11 * time.Second))
	a.Abgeben(jetzt.Add(22 * time.Second))
	if _, ok := a.Abgeben(jetzt.Add(33 * time.Second)); ok {
		t.Fatal("höchstens drei Abgaben je Auflegen")
	}
	// neues Auflegen: neue Nummer, wieder drei
	nr2 := a.Setzen(t2medTestVorgabe(jetzt), jetzt)
	if nr2 == nr {
		t.Fatal("neue Nummer je Auflegen")
	}
	if _, ok := a.Abgeben(jetzt.Add(40 * time.Second)); !ok {
		t.Fatal("nach neuem Auflegen wieder möglich")
	}
	a.Setzen(nil, jetzt)
	if a.Bereit(jetzt) {
		t.Fatal("Abnehmen leert")
	}
	// abgelaufen, unvollständig oder mit Steuerzeichen: nicht annehmen
	for _, v := range []*T2medVorgabe{
		{Benutzer: "a", Passwort: "b", Titel: "T2med", Bis: jetzt.Add(-time.Second).Unix()},
		{Benutzer: "a", Passwort: "b\nc", Titel: "T2med", Bis: jetzt.Add(time.Hour).Unix()},
		{Benutzer: "", Passwort: "b", Titel: "T2med", Bis: jetzt.Add(time.Hour).Unix()},
		{Benutzer: "a", Passwort: "b", Titel: "T2", Bis: jetzt.Add(time.Hour).Unix()},
	} {
		a.Setzen(v, jetzt)
		if a.Bereit(jetzt) {
			t.Errorf("angenommen: %+v", *v)
		}
	}
}

func TestT2medTipper(t *testing.T) {
	var tp T2medTipper
	jetzt := time.Now()
	f := T2medFenster{An: true, Nr: 3, Titel: "T2med"}
	if tp.Was(f, 0x10, "T2med", "", false) != "" {
		t.Fatal("Hauptfenster ohne Wechseln: nichts")
	}
	if tp.Was(f, 0x10, "T2med", "", true) != "maske" {
		t.Fatal("Maske: tippen")
	}
	tp.Erledigt("m", 3, 0x10, jetzt)
	if tp.Was(f, 0x10, "T2med", "", true) != "" {
		t.Fatal("gescheitert, Maske bleibt: kein zweiter Versuch")
	}
	if tp.Was(f, 0x10, "T2med", "", false) != "" || tp.Was(f, 0x10, "T2med", "", true) != "maske" {
		t.Fatal("angemeldet, später wieder gesperrt: erneut tippen")
	}
	if tp.Was(f, 0x10, "T2med – Google Chrome", "", true) != "" || tp.Was(f, 0, "T2med", "", true) != "" {
		t.Fatal("anderer Titel oder kein Fenster: nichts")
	}
	f.Wechseln = true
	if tp.Was(f, 0x10, "T2med", "", false) != "wechseln" {
		t.Fatal("mit Wechseln und unbekannt, wer angemeldet ist: im Hauptfenster wechseln")
	}
	tp.Erledigt("w", 3, 0x10, jetzt)
	if tp.Was(f, 0x10, "T2med", "", false) != "" {
		t.Fatal("Wechsel nur einmal je Auflegen")
	}
	f.Nr = 4
	if tp.Was(f, 0x10, "T2med", "", false) != "wechseln" {
		t.Fatal("neues Auflegen: wieder wechseln")
	}
}

func TestT2medWerIstAngemeldet(t *testing.T) {
	var tp T2medTipper
	jetzt := time.Now()
	anna, bert := t2medKennung("anna"), t2medKennung(" Bert ")
	if anna == bert || t2medKennung("BERT") != bert || len(anna) != 24 || strings.Contains(anna, "anna") {
		t.Fatal("Kennung")
	}
	f := T2medFenster{An: true, Nr: 1, Titel: "T2med", Kennung: anna}
	// Anna legt auf, Maske vorn: tippen
	tp.Sehen(100, true, jetzt)
	if tp.Was(f, 0x10, "T2med", "", true) != "maske" {
		t.Fatal("Maske")
	}
	tp.Erledigt("m", 1, 0x10, jetzt)
	tp.Getippt(anna, jetzt)
	tp.Sehen(100, true, jetzt.Add(time.Second)) // T2med lädt noch
	tp.Sehen(100, false, jetzt.Add(2*time.Second))
	if tp.Wer() != anna {
		t.Fatal("nach dem Tippen angemeldet: Anna")
	}
	if tp.Was(f, 0x10, "T2med", "", false) != "" {
		t.Fatal("Anna ist schon angemeldet: nichts")
	}
	// Kartenwechsel am Leser: Bert legt auf (ohne Einstellung Wechseln)
	f = T2medFenster{An: true, Nr: 2, Titel: "T2med", Kennung: bert}
	if tp.Was(f, 0x10, "T2med", "", false) != "wechseln" {
		t.Fatal("andere Person angemeldet: wechseln")
	}
	tp.Erledigt("m", 2, 0x10, jetzt)
	tp.Erledigt("w", 2, 0x10, jetzt)
	tp.Getippt(bert, jetzt)
	if tp.Was(f, 0x10, "T2med", "", false) != "" {
		t.Fatal("während der Anmeldung nicht erneut")
	}
	tp.Sehen(100, false, jetzt.Add(3*time.Second))
	if tp.Wer() != bert {
		t.Fatal("nach dem Wechsel: Bert")
	}
	// Anmeldung gescheitert und erst viel später von Hand: unbekannt
	tp.Getippt(anna, jetzt)
	tp.Sehen(100, true, jetzt.Add(time.Second))
	tp.Sehen(100, false, jetzt.Add(time.Minute))
	if tp.Wer() != "" {
		t.Fatal("von Hand angemeldet: unbekannt")
	}
	f = T2medFenster{An: true, Nr: 3, Titel: "T2med", Kennung: anna}
	if tp.Was(f, 0x10, "T2med", "", false) != "" {
		t.Fatal("unbekannt ohne Einstellung Wechseln: nichts")
	}
	// Abmelden (Maske) und T2med neu gestartet: unbekannt
	tp.Getippt(anna, jetzt)
	tp.Sehen(100, false, jetzt.Add(time.Second))
	tp.Sehen(100, true, jetzt.Add(2*time.Second))
	if tp.Wer() != "" {
		t.Fatal("Maske: abgemeldet")
	}
	tp.Getippt(anna, jetzt)
	tp.Sehen(100, false, jetzt.Add(time.Second))
	tp.Sehen(200, false, jetzt.Add(2*time.Second))
	if tp.Wer() != "" {
		t.Fatal("anderer Prozess: unbekannt")
	}
	// ohne Karte bleiben die Merkmale zum Hinsehen
	tp.Merken(T2medFenster{An: true, Nr: 9, Titel: "T2med", Programm: "javaw.exe", Kennung: anna})
	e := tp.Erkennung(T2medFenster{})
	if !e.An || e.Titel != "T2med" || e.Programm != "javaw.exe" || e.Kennung != "" || e.Nr != 0 {
		t.Fatalf("Erkennung ohne Karte: %+v", e)
	}
}

func TestT2medFolgeAufbau(t *testing.T) {
	folge := t2medFolge("maske", "u", "p")
	if len(folge) != 10 || folge[0].Taste != "tab" || folge[2].Taste != "leer" || folge[3].Taste != "warten" || folge[5].Text != "u" ||
		folge[7].Text != "p" || folge[9].Taste != "leer" {
		t.Fatalf("Folge Maske: %+v", folge)
	}
	folge = t2medFolge("wechseln", "u", "p")
	if folge[0].Taste != "wechseln" || folge[1].Taste != "warten" || folge[3].Text != "u" {
		t.Fatalf("Folge Wechsel: %+v", folge)
	}
}

func TestT2medMaskeAmAussehen(t *testing.T) {
	// Farben wie auf den Bildern des Nutzers (Verlauf der Maske) und Flächen des Hauptfensters
	blau := [3]uint8{40, 105, 155}
	hellblau := [3]uint8{100, 175, 208}
	maske := [][3]uint8{blau, blau, blau, blau, hellblau, hellblau, blau, hellblau}
	if !t2medMaske(maske) {
		t.Fatal("Maske nicht erkannt")
	}
	haupt := append([][3]uint8{}, maske...)
	haupt[1] = [3]uint8{255, 255, 255}
	if t2medMaske(haupt) {
		t.Fatal("weiße Fläche = Hauptfenster")
	}
	haupt[1] = [3]uint8{240, 243, 246}
	if t2medMaske(haupt) || t2medMaske(maske[:3]) {
		t.Fatal("hellgrau oder zu wenige Punkte")
	}
}

func TestT2medMitDerKarte(t *testing.T) {
	// Anerkannte Karte mit Daten: übergeben; abgenommen: weg; nicht anerkannt: nie. Nichts davon im Protokoll.
	l := &testLeser{antwort: map[string]string{"ffca000000": "041122334455669000"}}
	jetzt := time.Now()
	antwort := KartenAntwort{Fertig: true, Ok: true, Meldung: "Carla", T2med: t2medTestVorgabe(jetzt)}
	server := func(a KartenAnfrage) (KartenAntwort, error) {
		if a.Ereignis == "aufgelegt" {
			return KartenAntwort{Vorgang: "v1", Apdus: []string{"ffca000000"}}, nil
		}
		if a.Ereignis == "entfernt" {
			return KartenAntwort{Fertig: true, Ok: true}, nil
		}
		return antwort, nil
	}
	var gesetzt []*T2medVorgabe
	var log strings.Builder
	gesperrt := 0
	k := waechter(l, server, &gesperrt)
	k.T2med = func(v *T2medVorgabe) { gesetzt = append(gesetzt, v) }
	k.Protokoll = func(f string, args ...any) {
		log.WriteString(f)
		for _, a := range args {
			if s, ok := a.(string); ok {
				log.WriteString(s)
			}
		}
	}
	l.staende = []Leserstand{{Name: "PICC", ATR: testATR, Karte: true}}
	k.Schritt()
	if len(gesetzt) != 1 || gesetzt[0] == nil || gesetzt[0].Passwort != "T2-Geheim-42" {
		t.Fatalf("nicht übergeben: %+v", gesetzt)
	}
	l.staende = nil
	k.Schritt()
	k.Schritt()
	if gesetzt[len(gesetzt)-1] != nil {
		t.Fatal("Abnehmen muss die Daten wegnehmen")
	}
	antwort.Ok = false
	l.staende = []Leserstand{{Name: "PICC", ATR: testATR, Karte: true}}
	k.Schritt()
	if gesetzt[len(gesetzt)-1] != nil {
		t.Fatal("nicht anerkannte Karte: nie Daten")
	}
	if strings.Contains(log.String(), "T2-Geheim") || strings.Contains(log.String(), "cbeispiel") {
		t.Fatal("Geheimnis im Protokoll")
	}
}

func TestT2medMeldenJeAuflegen(t *testing.T) {
	var tp T2medTipper
	if !tp.Melden(1, "pipe") || tp.Melden(1, "pipe") || !tp.Melden(1, "maske") || !tp.Melden(2, "pipe") {
		t.Fatal("je Auflegen jeden Grund genau einmal")
	}
	jetzt := time.Now()
	tp.Pause(jetzt)
	if !tp.Wartet(jetzt.Add(time.Second)) || tp.Wartet(jetzt.Add(t2medHolenPause)) {
		t.Fatal("Pause nach gescheitertem Abholen")
	}
	if got := t2medFarbenText([][3]uint8{{0x1e, 0x4f, 0x9c}, {255, 255, 255}}); got != "#1E4F9C #FFFFFF" {
		t.Fatal(got)
	}
}

func TestSymbolMeldungen(t *testing.T) {
	ordner := t.TempDir()
	if err := os.MkdirAll(filepath.Join(ordner, "anstoss"), 0o755); err != nil {
		t.Fatal(err)
	}
	symbolMelden(ordner, "T2med-Anmeldung: %s", "erste\nZeile")
	symbolMelden(ordner, "zweite")
	z := symbolMeldungen(ordner)
	if len(z) != 2 || !strings.HasSuffix(z[0], "T2med-Anmeldung: erste Zeile") || !strings.HasSuffix(z[1], "zweite") {
		t.Fatalf("%q", z)
	}
	if _, err := os.Stat(filepath.Join(ordner, "anstoss", symbolLog)); !os.IsNotExist(err) {
		t.Fatal("Datei muss nach dem Übernehmen weg sein")
	}
	if symbolMeldungen(ordner) != nil {
		t.Fatal("nichts mehr da")
	}
}

func TestT2medVornHolen(t *testing.T) {
	var tp T2medTipper
	jetzt := time.Now()
	f := T2medFenster{An: true, Nr: 1, Titel: "T2med"}
	if tp.VornFaellig(f, jetzt) {
		t.Fatal("ohne Einstellung nie")
	}
	f.Vorn = true
	if !tp.VornFaellig(f, jetzt) || !tp.VornFaellig(f, jetzt.Add(t2medVornFrist-time.Second)) {
		t.Fatal("nach dem Auflegen suchen")
	}
	if tp.VornFaellig(f, jetzt.Add(t2medVornFrist)) {
		t.Fatal("nach der Frist nicht mehr")
	}
	f.Nr = 2
	if !tp.VornFaellig(f, jetzt.Add(time.Minute)) {
		t.Fatal("neues Auflegen = neuer Versuch")
	}
	tp.VornErledigt()
	if tp.VornFaellig(f, jetzt.Add(time.Minute)) {
		t.Fatal("je Auflegen nur einmal")
	}
	// Die Einstellung kommt vom Server bis in t2med.json
	ordner := t.TempDir()
	v := t2medTestVorgabe(jetzt)
	v.Vorn = true
	if err := t2medFensterSchreiben(ordner, v, 3); err != nil || !T2medFensterLesen(ordner, jetzt).Vorn {
		t.Fatal("Vorn fehlt in t2med.json")
	}
}
