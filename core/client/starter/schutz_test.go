package main

import (
	"errors"
	"net/http"
	"net/http/httptest"
	"os"
	"path/filepath"
	"strings"
	"testing"
	"time"
)

func tippen(e *SchutzEingabe, text string, jetzt time.Time) bool {
	senden := false
	for _, r := range text {
		senden = e.Zeichen(r, jetzt)
	}
	return senden
}

func TestSichtschutzDatei(t *testing.T) {
	ordner := t.TempDir()
	if s := SichtschutzLesen(ordner); s.An {
		t.Fatal("ohne Datei kein Sichtschutz")
	}
	jetzt := time.Unix(1700000000, 0)
	v := &SchutzVorgabe{Aussehen: "c", Marke: strings.Repeat("ab", 16), Praxis: "Praxis Dr. med. Erika Beispiel\nzweite Zeile"}
	if err := sichtschutzSchreiben(ordner, v, "Empfang 1", jetzt); err != nil {
		t.Fatal(err)
	}
	s := SichtschutzLesen(ordner)
	if !s.An || s.Aussehen != "c" || s.Marke != v.Marke || s.Platz != "Empfang 1" || s.Seit != jetzt.Unix() || strings.ContainsAny(s.Praxis, "\r\n") {
		t.Fatalf("gelesen: %+v", s)
	}
	// unbekanntes Aussehen und kaputte Marke werden nicht übernommen
	_ = sichtschutzSchreiben(ordner, &SchutzVorgabe{Aussehen: "x", Marke: "../../etwas"}, "", jetzt)
	if s = SichtschutzLesen(ordner); !s.An || s.Aussehen != "a" || s.Marke != "" {
		t.Fatalf("Vorgaben nicht geprüft: %+v", s)
	}
	// wegnehmen
	_ = sichtschutzSchreiben(ordner, nil, "Empfang 1", jetzt)
	if s = SichtschutzLesen(ordner); s.An || s.Marke != "" {
		t.Fatalf("Sichtschutz nicht weg: %+v", s)
	}
	_ = os.WriteFile(filepath.Join(ordner, sichtschutzDatei), []byte("{kaputt"), 0o644)
	if SichtschutzLesen(ordner).An {
		t.Fatal("kaputte Datei darf nicht abdecken")
	}
}

func TestSichtschutzTexte(t *testing.T) {
	jetzt := time.Date(2026, 12, 2, 10, 42, 0, 0, time.UTC)
	a := schutzTexte(Sichtschutz{An: true, Aussehen: "a", Platz: "Empfang 1", Marke: strings.Repeat("0", 32)}, jetzt)
	if a.Uhr != "10:42" || a.Datum != "Mittwoch, 2. Dezember" || a.Kopf != "Praxisherz · Empfang 1" || a.Zeile != "Karte auf den Leser legen" || a.Hinweis == "" {
		t.Fatalf("Entwurf A: %+v", a)
	}
	c := schutzTexte(Sichtschutz{An: true, Aussehen: "c", Praxis: "Praxis Dr. med. Erika Beispiel", Platz: "Empfang 1"}, jetzt)
	if c.Kopf != "Praxis Dr. med. Erika Beispiel" || !strings.Contains(c.Zeile, "gleich für Sie da") || c.Hinweis != "" {
		t.Fatalf("Entwurf C (ohne Marke kein Hinweis auf die Tastatur): %+v", c)
	}
	// Für Patienten sichtbar: keine Namen von Mitarbeitern, kein Arbeitsplatz
	if strings.Contains(c.Kopf+c.Zeile, "Empfang") {
		t.Fatal("Entwurf C zeigt den Arbeitsplatz")
	}
}

func TestSichtschutzEingabe(t *testing.T) {
	jetzt := time.Unix(1000, 0)
	var e SchutzEingabe
	if e.Zeichen(27, jetzt); e.Offen {
		t.Fatal("Esc öffnet das Feld nicht")
	}
	// erste Taste öffnet und zählt als Zeichen; Eingabe wechselt zum Passwort
	if tippen(&e, "carla\r", jetzt) || !e.Offen || string(e.Name) != "carla" || e.Feld != 1 {
		t.Fatalf("Name: %+v", e)
	}
	if e.Zeichen('\r', jetzt) || e.Meldung == "" {
		t.Fatal("leeres Passwort darf nicht gesendet werden")
	}
	tippen(&e, "geheimx\b", jetzt)
	if string(e.Passwort) != "geheim" || e.Punkte() != "••••••" || e.Meldung != "" {
		t.Fatalf("Passwort: %q %q", string(e.Passwort), e.Punkte())
	}
	// Tab wechselt das Feld, Steuerzeichen werden verworfen
	e.Zeichen('\t', jetzt)
	e.Zeichen(1, jetzt)
	if e.Feld != 0 || string(e.Name) != "carla" {
		t.Fatalf("Tab/Steuerzeichen: %+v", e)
	}
	e.Zeichen('\t', jetzt)
	if !e.Zeichen('\r', jetzt) || !e.Wartet {
		t.Fatal("Eingabe im Passwortfeld sendet")
	}
	if e.Zeichen('x', jetzt) || string(e.Passwort) != "geheim" {
		t.Fatal("während der Prüfung keine Tasten")
	}
	// falsches Passwort: Meldung, Passwort gelöscht, Name bleibt
	e.Ergebnis(errors.New("Server: Anmeldename oder Passwort falsch."), jetzt)
	if e.Wartet || !e.Offen || len(e.Passwort) != 0 || string(e.Name) != "carla" || e.Meldung != "Anmeldename oder Passwort falsch." || e.Feld != 1 {
		t.Fatalf("nach Fehler: %+v", e)
	}
	// Erfolg: alles weg
	tippen(&e, "geheim\r", jetzt)
	e.Ergebnis(nil, jetzt)
	if e.Offen || len(e.Name) != 0 || len(e.Passwort) != 0 {
		t.Fatalf("nach Erfolg: %+v", e)
	}
	// Leertaste öffnet nur; nach 30 Sekunden ohne Taste zurück zur ruhigen Seite
	e.Zeichen(' ', jetzt)
	tippen(&e, "max", jetzt)
	if string(e.Name) != "max" {
		t.Fatalf("Leertaste zählt nicht als Zeichen: %q", string(e.Name))
	}
	if e.Ablauf(jetzt.Add(29*time.Second)) || !e.Ablauf(jetzt.Add(31*time.Second)) || e.Offen || len(e.Name) != 0 {
		t.Fatalf("Ablauf: %+v", e)
	}
	// Längen sind begrenzt
	tippen(&e, strings.Repeat("a", 300), jetzt)
	if len(e.Name) != schutzNameMax {
		t.Fatalf("Name nicht begrenzt: %d", len(e.Name))
	}
	e.Zeichen(27, jetzt)
	if e.Offen {
		t.Fatal("Esc schließt")
	}
}

func TestSichtschutzPruefen(t *testing.T) {
	var gesehen string
	srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		if r.URL.Path != "/agent/sichtschutz" || r.Method != http.MethodPost || r.Header.Get("Authorization") != "" {
			w.WriteHeader(http.StatusNotFound)
			return
		}
		b := make([]byte, 500)
		n, _ := r.Body.Read(b)
		gesehen = string(b[:n])
		w.Header().Set("Content-Type", "application/json")
		if strings.Contains(gesehen, `"passwort":"richtig"`) {
			_, _ = w.Write([]byte(`{"ok":true}`))
			return
		}
		w.WriteHeader(http.StatusUnauthorized)
		_, _ = w.Write([]byte(`{"error":"Anmeldename oder Passwort falsch."}`))
	}))
	defer srv.Close()
	marke := strings.Repeat("0f", 16)
	if err := schutzPruefen(srv.Client(), srv.URL, marke, "carla", "richtig"); err != nil {
		t.Fatal(err)
	}
	if !strings.Contains(gesehen, `"marke":"`+marke+`"`) || !strings.Contains(gesehen, `"login":"carla"`) {
		t.Fatalf("Anfrage: %s", gesehen)
	}
	if err := schutzPruefen(srv.Client(), srv.URL, marke, "carla", "falsch"); err == nil || !strings.Contains(err.Error(), "Passwort falsch") {
		t.Fatalf("falsches Passwort: %v", err)
	}
	gesehen = ""
	if err := schutzPruefen(srv.Client(), srv.URL, "", "carla", "richtig"); err == nil || gesehen != "" {
		t.Fatal("ohne Marke keine Anfrage")
	}
}

func TestKarteSichtschutz(t *testing.T) {
	var ereignisse []string
	marke := strings.Repeat("1a", 16)
	mit := true
	server := func(a KartenAnfrage) (KartenAntwort, error) {
		ereignisse = append(ereignisse, a.Ereignis)
		r := KartenAntwort{Fertig: true, Ok: true, Sperren: true, SperrenNach: 300, Meldung: "Carla"}
		if mit {
			r.Schutz = &SchutzVorgabe{Aussehen: "c", Marke: marke, Praxis: "Praxis Beispiel"}
		}
		return r, nil
	}
	jetzt := time.Unix(1000, 0)
	kartenUhr = func() time.Time { return jetzt }
	defer func() { kartenUhr = time.Now }()
	auf := []Leserstand{{Name: "Leser PICC 0", ATR: testATR, Karte: true}}
	l := &testLeser{staende: auf}
	gesperrt := 0
	k := waechter(l, server, &gesperrt)
	var schutz []string
	k.Schutz = func(v *SchutzVorgabe) {
		if v == nil {
			schutz = append(schutz, "weg")
		} else {
			schutz = append(schutz, "auf:"+v.Aussehen)
		}
	}
	abnehmen := func() {
		l.staende = nil
		k.Schritt()
		k.Schritt()
	}
	k.Schritt() // Karte anerkannt: ein alter Sichtschutz verschwindet
	abnehmen()  // Sichtschutz sofort, gesperrt wird erst später
	if strings.Join(schutz, ",") != "weg,auf:c" || gesperrt != 0 {
		t.Fatalf("Abnehmen: %v, gesperrt=%d", schutz, gesperrt)
	}
	// nächste Karte: Sichtschutz weg, kein Sperren
	l.staende = auf
	k.Schritt()
	jetzt = jetzt.Add(10 * time.Minute)
	k.Schritt()
	if strings.Join(schutz, ",") != "weg,auf:c,weg" || gesperrt != 0 {
		t.Fatalf("Wechsel: %v, gesperrt=%d", schutz, gesperrt)
	}
	// abnehmen, dann mit Passwort aufgehoben: Sichtschutz weg und das vorgemerkte Sperren entfällt
	abnehmen()
	k.Oeffnen()
	k.Schritt()
	jetzt = jetzt.Add(10 * time.Minute)
	k.Schritt()
	if strings.Join(schutz, ",") != "weg,auf:c,weg,auf:c,weg" || gesperrt != 0 {
		t.Fatalf("Passwort: %v, gesperrt=%d", schutz, gesperrt)
	}
	// abnehmen, niemand kommt: Sichtschutz bleibt, nach der Frist zusätzlich die Windows-Sperre
	l.staende = auf
	k.Schritt()
	abnehmen()
	jetzt = jetzt.Add(301 * time.Second)
	k.Schritt()
	if schutz[len(schutz)-1] != "auf:c" || gesperrt != 1 {
		t.Fatalf("Frist: %v, gesperrt=%d", schutz, gesperrt)
	}
	// eine frühere Meldung „aufgehoben“ gilt nicht für eine später aufgelegte Karte
	k.Oeffnen()
	l.staende = auf
	k.Schritt()
	n := len(schutz)
	k.Schritt()
	if len(schutz) != n || !k.Liegt() {
		t.Fatalf("alte Meldung wirkt nach: %v", schutz)
	}
	// ausgeschaltet: Sichtschutz weg; ohne Vorgabe des Servers gar keiner
	k.Abmelden()
	if schutz[len(schutz)-1] != "weg" {
		t.Fatalf("Ausschalten: %v", schutz)
	}
	mit = false
	n = len(schutz)
	l.staende = auf
	k.Schritt()
	abnehmen()
	for _, s := range schutz[n:] {
		if s != "weg" {
			t.Fatalf("ohne Vorgabe kein Sichtschutz: %v", schutz[n:])
		}
	}
	// frisch gestarteter Wächter bei ausgeschalteter Funktion räumt eine liegengebliebene Datei genau einmal weg
	k2 := waechter(&testLeser{}, server, &gesperrt)
	weg := 0
	k2.Schutz = func(v *SchutzVorgabe) {
		if v == nil {
			weg++
		}
	}
	k2.Abmelden()
	k2.Abmelden()
	if weg != 1 {
		t.Fatalf("Aufräumen beim Start: %d", weg)
	}
}

func knopfIDs(k []SchutzKnopf) string {
	var ids []string
	for _, e := range k {
		ids = append(ids, e.ID)
	}
	return strings.Join(ids, ",")
}

func TestSichtschutzKnoepfeDatei(t *testing.T) {
	ordner := t.TempDir()
	jetzt := time.Unix(1700000000, 0)
	marke := strings.Repeat("ab", 16)
	_ = sichtschutzSchreiben(ordner, &SchutzVorgabe{Aussehen: "a", Marke: marke}, "Empfang 1", jetzt)
	if s := SichtschutzLesen(ordner); s.Knoepfe || s.Stempel {
		t.Fatalf("Vorgabe: keine Schaltflächen: %+v", s)
	}
	_ = sichtschutzSchreiben(ordner, &SchutzVorgabe{Aussehen: "a", Marke: marke, Knoepfe: true, Stempel: true}, "Empfang 1", jetzt)
	if s := SichtschutzLesen(ordner); !s.Knoepfe || !s.Stempel {
		t.Fatalf("Schaltflächen nicht übernommen: %+v", s)
	}
	// Stempeln braucht die Marke (der Server erkennt daran den PC)
	_ = sichtschutzSchreiben(ordner, &SchutzVorgabe{Aussehen: "a", Marke: "kaputt", Knoepfe: true, Stempel: true}, "Empfang 1", jetzt)
	if s := SichtschutzLesen(ordner); !s.Knoepfe || s.Stempel {
		t.Fatalf("ohne Marke kein Stempeln: %+v", s)
	}
}

func TestSichtschutzAktion(t *testing.T) {
	jetzt := time.Unix(1700000000, 0)
	marke := strings.Repeat("ab", 16)
	var a SchutzAktion
	if k := a.Knoepfe(Sichtschutz{An: true, Marke: marke}); len(k) != 0 {
		t.Fatalf("Vorgabe ohne Schaltflächen: %v", k)
	}
	alle := Sichtschutz{An: true, Marke: marke, Knoepfe: true, Stempel: true}
	if ids := knopfIDs(a.Knoepfe(alle)); ids != "pause,geht,abmelden,aus" {
		t.Fatalf("Schaltflächen: %s", ids)
	}
	if ids := knopfIDs(a.Knoepfe(Sichtschutz{An: true, Knoepfe: true, Stempel: true})); ids != "abmelden,aus" {
		t.Fatalf("ohne Marke kein Stempeln: %s", ids)
	}
	// Herunterfahren: erst Rückfrage, „Abbrechen“ tut nichts
	if was := a.Klick(alle, "aus", jetzt); was != "" || a.Frage != "aus" || !strings.Contains(a.Zeile(), "herunterfahren?") {
		t.Fatalf("Rückfrage fehlt: %q %+v", was, a)
	}
	if ids := knopfIDs(a.Knoepfe(alle)); ids != "ja,nein" {
		t.Fatalf("in der Rückfrage: %s", ids)
	}
	if was := a.Klick(alle, "geht", jetzt); was != "" {
		t.Fatal("in der Rückfrage gibt es nur Ja und Abbrechen")
	}
	// Doppelklick: Der zweite Klick trifft den neuen Knopf an derselben Stelle nicht
	if was := a.Klick(alle, "ja", jetzt.Add(schutzKlickruhe-time.Millisecond)); was != "" || a.Frage != "aus" {
		t.Fatalf("Doppelklick bestätigt die Rückfrage: %q %+v", was, a)
	}
	jetzt = jetzt.Add(time.Second)
	if was := a.Klick(alle, "nein", jetzt); was != "" || a.Frage != "" || a.Zeile() != "" {
		t.Fatalf("Abbrechen: %q %+v", was, a)
	}
	// Rückfrage verschwindet von selbst; ein später Klick auf „Ja“ tut nichts
	jetzt = jetzt.Add(time.Second)
	a.Klick(alle, "abmelden", jetzt)
	if a.Ablauf(jetzt.Add(schutzFrageZeit - time.Second)) {
		t.Fatal("zu früh abgelaufen")
	}
	if !a.Ablauf(jetzt.Add(schutzFrageZeit)) || a.Frage != "" {
		t.Fatal("Rückfrage läuft nicht ab")
	}
	if was := a.Klick(alle, "ja", jetzt.Add(schutzFrageZeit)); was != "" {
		t.Fatalf("Ja ohne Rückfrage: %q", was)
	}
	// Bestätigt
	jetzt = jetzt.Add(schutzFrageZeit + time.Second)
	a.Klick(alle, "abmelden", jetzt)
	if was := a.Klick(alle, "ja", jetzt.Add(time.Second)); was != "abmelden" || a.Frage != "" || !strings.Contains(a.Zeile(), "abgemeldet") {
		t.Fatalf("Abmelden bestätigt: %q %q", was, a.Zeile())
	}
	a.Ergebnis("abmelden", "", errors.New("Abmelden nicht möglich."), jetzt)
	if a.Zeile() != "Abmelden nicht möglich." {
		t.Fatalf("Fehler nicht gezeigt: %q", a.Zeile())
	}
	jetzt = jetzt.Add(3 * time.Second)
	a.Klick(alle, "aus", jetzt)
	if was := a.Klick(alle, "ja", jetzt.Add(time.Second)); was != "aus" {
		t.Fatalf("Herunterfahren bestätigt: %q", was)
	}

	// Stempeln: ohne Rückfrage, während der Anfrage kein zweiter Klick
	a = SchutzAktion{}
	if was := a.Klick(alle, "pause", jetzt); was != "pause" || !a.Wartet {
		t.Fatalf("Pause: %q %+v", was, a)
	}
	if was := a.Klick(alle, "geht", jetzt); was != "" {
		t.Fatal("während der Anfrage kein zweiter Klick")
	}
	if a.Ablauf(jetzt.Add(time.Hour)) {
		t.Fatal("Meldung bleibt, solange die Anfrage läuft")
	}
	a.Ergebnis("pause", "12:03", nil, jetzt)
	if a.Wartet || !strings.Contains(a.Zeile(), "Pause ab 12:03 Uhr") || knopfIDs(a.Knoepfe(alle)) != "geht,abmelden,aus" {
		t.Fatalf("nach der Pause: %q %s", a.Zeile(), knopfIDs(a.Knoepfe(alle)))
	}
	if was := a.Klick(alle, "geht", jetzt.Add(schutzKlickruhe/2)); was != "" {
		t.Fatal("Doppelklick trifft die nachgerückte Kachel")
	}
	jetzt = jetzt.Add(time.Second)
	if was := a.Klick(alle, "pause", jetzt); was != "" {
		t.Fatal("Pause nicht doppelt")
	}
	if !a.Ablauf(jetzt.Add(schutzMeldungZeit)) || a.Zeile() != "" {
		t.Fatal("Meldung verschwindet nicht")
	}
	// Fehler vom Server: Schaltfläche bleibt
	if was := a.Klick(alle, "geht", jetzt); was != "geht" {
		t.Fatal("eine Sekunde später zählt der Klick wieder")
	}
	a.Ergebnis("geht", "", errors.New("Server: Hier nicht möglich."), jetzt)
	if a.Wartet || a.Zeile() != "Hier nicht möglich." || knopfIDs(a.Knoepfe(alle)) != "geht,abmelden,aus" {
		t.Fatalf("nach Fehler: %q %s", a.Zeile(), knopfIDs(a.Knoepfe(alle)))
	}
	jetzt = jetzt.Add(time.Second)
	a.Klick(alle, "geht", jetzt)
	a.Ergebnis("geht", "<b>", nil, time.Date(2026, 12, 7, 17, 2, 0, 0, time.Local))
	if !strings.Contains(a.Zeile(), "Ausstempeln um 17:02 Uhr") || knopfIDs(a.Knoepfe(alle)) != "abmelden,aus" {
		t.Fatalf("nach dem Ausstempeln: %q %s", a.Zeile(), knopfIDs(a.Knoepfe(alle)))
	}
}

func TestSichtschutzFlaechen(t *testing.T) {
	var a SchutzAktion
	k := a.Knoepfe(Sichtschutz{An: true, Marke: strings.Repeat("ab", 16), Knoepfe: true, Stempel: true})
	// Hauptbildschirm 1920 × 1080 liegt im Fenster bei 1280, 0 (zweiter Bildschirm links davon)
	fl := schutzFlaechen(k, 1280, 0, 1920, 1080, 1)
	if len(fl) != 4 {
		t.Fatalf("Flächen: %d", len(fl))
	}
	for i, f := range fl {
		if f.X < 1280 || f.X+f.W > 1280+1920 || f.Y < 540 || f.Y+f.H > 1080 || f.W < 100 {
			t.Fatalf("Fläche %d außerhalb: %+v", i, f)
		}
		if i > 0 && f.X < fl[i-1].X+fl[i-1].W {
			t.Fatalf("Flächen überlappen: %+v %+v", fl[i-1], f)
		}
		if id := schutzTreffer(fl, f.X+f.W/2, f.Y+f.H/2); id != f.ID {
			t.Fatalf("Treffer %d: %q", i, id)
		}
	}
	if fl[0].X-1280 != 1280+1920-(fl[3].X+fl[3].W) {
		t.Fatalf("nicht mittig: %+v", fl)
	}
	if id := schutzTreffer(fl, fl[0].X-5, fl[0].Y+5); id != "" {
		t.Fatalf("daneben: %q", id)
	}
	if id := schutzTreffer(fl, fl[0].X+fl[0].W+3, fl[0].Y+5); id != "" {
		t.Fatalf("Lücke zwischen zwei Schaltflächen: %q", id)
	}
	// schmaler Bildschirm: alle passen hinein; großer Maßstab: größere Flächen
	for _, f := range schutzFlaechen(k, 0, 0, 640, 480, 1) {
		if f.X < 0 || f.X+f.W > 640 {
			t.Fatalf("schmal: %+v", f)
		}
	}
	if g := schutzFlaechen(k, 0, 0, 3840, 2160, 2); g[0].H != 2*fl[0].H || g[0].W != 2*fl[0].W {
		t.Fatalf("Maßstab: %+v", g[0])
	}
	// Kacheln: zwischen Arbeitszeit und PC eine größere Lücke; fehlt eine Gruppe, keine
	luecke := func(fl []SchutzFlaeche, i int) int32 { return fl[i].X - fl[i-1].X - fl[i-1].W }
	if fl[0].W != 158 || fl[0].H != 118 || luecke(fl, 1) != 14 || luecke(fl, 2) != 50 || luecke(fl, 3) != 14 {
		t.Fatalf("Kacheln: %+v", fl)
	}
	if nur := schutzFlaechen(k[2:], 0, 0, 1920, 1080, 1); luecke(nur, 1) != 14 || nur[0].X != 1920-nur[1].X-nur[1].W {
		t.Fatalf("nur eine Gruppe: %+v", nur)
	}
	// Rückfrage: zwei schlichte Knöpfe, kleiner als die Kacheln
	a.Klick(Sichtschutz{Knoepfe: true}, "aus", time.Now())
	if f := schutzFlaechen(a.Knoepfe(Sichtschutz{Knoepfe: true}), 0, 0, 1920, 1080, 1); len(f) != 2 || f[0].H != 48 || luecke(f, 1) != 14 {
		t.Fatalf("Rückfrage: %+v", f)
	}
	// Nichts überdeckt sich: Meldung (46 Einheiten über den Kacheln) unter Uhr und Text (bis 110 unter der Mitte), Kacheln über dem Hinweis (64)
	for _, b := range [][3]float64{{1920, 1080, 1}, {1920, 1080, 1.5}, {1920, 1080, 2}, {1366, 768, 1}, {1366, 768, 1.25}, {3840, 2160, 2}, {1280, 720, 1}, {1024, 600, 1}, {1080, 1920, 1.5}} {
		m := schutzMass(int32(b[1]), b[2])
		f := schutzFlaechen(k, 0, 0, int32(b[0]), int32(b[1]), m)[0]
		if m > b[2] || float64(f.Y)-46*m < b[1]/2+110*m-1 || float64(f.Y+f.H) > b[1]-64*m || f.X < 0 || kachelSchrift*f.Einheit < 12 {
			t.Fatalf("%v: Maß %v, %+v", b, m, f)
		}
	}
	if schutzFlaechen(nil, 0, 0, 1920, 1080, 1) != nil {
		t.Fatal("ohne Schaltflächen keine Flächen")
	}
}

// Aussehen: jede Schaltfläche hat ihre Farbe und ihr Symbol; gezeichnet mit glatten Kanten, unter der Maus heller.
func TestSichtschutzKacheln(t *testing.T) {
	alle := schutzKacheln(Sichtschutz{An: true, Marke: strings.Repeat("ab", 16), Knoepfe: true, Stempel: true})
	farben := map[uint32]bool{}
	for _, k := range alle {
		farben[k.Farbe] = true
		if k.Text == "" || len(k.Striche) == 0 || k.Gruppe == 0 {
			t.Fatalf("Kachel unvollständig: %+v", k)
		}
		for _, s := range k.Striche {
			if len(s) != 5 && len(s) != 6 {
				t.Fatalf("Strich: %v", s)
			}
		}
	}
	if len(alle) != 4 || len(farben) != 4 || len(schutzKacheln(Sichtschutz{An: true, Knoepfe: true})) != 2 {
		t.Fatalf("Kacheln: %+v", alle)
	}
	grund := uint32(0x0b453d)
	rand, flaeche := schutzKnopfFarben("aus", "", grund, false)
	_, hell := schutzKnopfFarben("aus", "", grund, true)
	summe := func(c uint32) uint32 { return c>>16 + c>>8&0xFF + c&0xFF }
	if rand != 0xef6f6c || summe(flaeche) >= summe(grund) || summe(hell) <= summe(grund) {
		t.Fatalf("Farben: %06x %06x %06x", rand, flaeche, hell)
	}
	if ja, _ := schutzKnopfFarben("ja", "aus", grund, false); ja != rand {
		t.Fatalf("Rückfrage in der Farbe der Kachel: %06x", ja)
	}
	for _, e := range []float64{1, 1.25, 2} {
		f := SchutzFlaeche{SchutzKnopf{"aus", ""}, 0, 0, int32(158 * e), int32(118 * e), e}
		b := schutzKachelBild(f, grund, rand, flaeche)
		an := func(x, y float64) uint32 { return b[int(y*e)*int(f.W)+int(x*e)] }
		// Ecke = Grund, Kante = Farbe, Fläche; Strich des Symbols „Aus“ (12, 6) und Lücke im Bogen darüber (Raster 24 = 46 Einheiten)
		if b[0] != grund || an(79, .5) != rand || an(79, 100) != flaeche || an(79, 20+6*46/24.) != rand || an(79, 20+1*46/24.) != flaeche {
			t.Fatalf("Bild %v: %06x %06x %06x %06x", e, b[0], an(79, .5), an(79, 100), an(79, 31.5))
		}
		glatt := 0
		for _, c := range b {
			if c != grund && c != rand && c != flaeche {
				glatt++
			}
		}
		if glatt < 50 {
			t.Fatalf("Kanten nicht geglättet: %d", glatt)
		}
	}
}

func TestSichtschutzStempeln(t *testing.T) {
	var gesehen string
	srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		if r.URL.Path != "/agent/stempel" || r.Method != http.MethodPost || r.Header.Get("Authorization") != "" {
			w.WriteHeader(http.StatusNotFound)
			return
		}
		b := make([]byte, 500)
		n, _ := r.Body.Read(b)
		gesehen = string(b[:n])
		w.Header().Set("Content-Type", "application/json")
		if strings.Contains(gesehen, `"art":"pause"`) {
			_, _ = w.Write([]byte(`{"ok":true,"zeit":"12:03"}`))
			return
		}
		w.WriteHeader(http.StatusConflict)
		_, _ = w.Write([]byte(`{"error":"Ausstempeln ist schon gemerkt."}`))
	}))
	defer srv.Close()
	marke := strings.Repeat("0f", 16)
	zeit, err := schutzStempeln(srv.Client(), srv.URL, marke, "pause")
	if err != nil || zeit != "12:03" || !strings.Contains(gesehen, `"marke":"`+marke+`"`) {
		t.Fatalf("Pause: %q %v %s", zeit, err, gesehen)
	}
	if _, err = schutzStempeln(srv.Client(), srv.URL, marke, "geht"); err == nil || !strings.Contains(err.Error(), "schon gemerkt") {
		t.Fatalf("Fehler des Servers: %v", err)
	}
	gesehen = ""
	if _, err = schutzStempeln(srv.Client(), srv.URL, marke, "kommt"); err == nil || gesehen != "" {
		t.Fatal("nur Pause und Ausstempeln")
	}
	if _, err = schutzStempeln(srv.Client(), srv.URL, "", "geht"); err == nil || gesehen != "" {
		t.Fatal("ohne Marke keine Anfrage")
	}
}
