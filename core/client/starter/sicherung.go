package main

// Angaben aus der Datensicherung von T2med, Ablauf: Der Dienst sieht nachts im Ordner der Sicherungen nach, startet für eine neue Sicherung je Lieferung (Summen,
// Patientenverzeichnis, Hinweise je Patient) einen eigenen Prozess mit niedriger Priorität und schickt dessen Ergebnis verschlüsselt an Praxisherz. Alles nur, wenn am
// T2med-Server eine Zuordnung eingespielt ist, die es erlaubt (--sicherung-einrichten), und Praxisherz diesen Rechner freigibt (Felder „auswertung“, „verzeichnis“,
// „hinweise“ in der Antwort auf /agent/abholen, je ein Schalter).
// Beschreibung: docs/MODUL-SCHNITTSTELLE.md, „Summen aus der T2med-Sicherung“.

import (
	"bytes"
	"context"
	"crypto/sha256"
	"encoding/hex"
	"encoding/json"
	"errors"
	"fmt"
	"io"
	"os"
	"os/exec"
	"path/filepath"
	"runtime/debug"
	"sort"
	"strings"
	"sync"
	"time"
)

const (
	sDateiZuordnung = "sicherung-zuordnung.json" // nur System und Administratoren
	sDateiVorgaben  = "sicherung-vorgaben.json"  // zuletzt vom Modul erhalten (für die Summen-Datei)
	sDateiStand     = "sicherung-stand.json"     // Prüfwerte des letzten Laufs
	sWerkzeugOrdner = "sicherung-werkzeug"       // geschützte Kopie des Leseprogramms (Windows, siehe sicherung_windows.go)

	sAltNach    = 7 * 24 * time.Hour
	sMindestalt = 15 * time.Minute
	sSperreVor  = 20 * time.Minute // vor und nach jeder eingetragenen Sicherungszeit wird nicht gelesen
	sSperreNach = 45 * time.Minute
	sFensterVon = 21 // Uhr
	sFensterBis = 5
	sSehen      = 15 * time.Minute
)

// ---- Dateien ----

func zuordnungDa(ordner string) bool {
	_, err := os.Lstat(filepath.Join(ordner, sDateiZuordnung))
	return err == nil
}

// zuordnungLaden: die eingespielte Zuordnung mit den Angaben dieses Servers (sicherung_server.go); nil, nil = keine eingespielt
func zuordnungLaden(ordner string) (*sZuordnung, error) {
	pfad := filepath.Join(ordner, sDateiZuordnung)
	roh, err := dateiKlein(pfad, zuordnungMax)
	if errors.Is(err, os.ErrNotExist) {
		return nil, nil
	}
	if err != nil {
		return nil, errors.New("Die Zuordnungsdatei ist nicht lesbar. Bitte als Administrator ausführen.")
	}
	z, err := zuordnungLesen(roh)
	if err == nil {
		z.anwenden(freigabeLaden(ordner), wunschLaden(ordner))
	}
	return z, err
}

func vorgabenLaden(ordner string) *sVorgaben {
	roh, err := dateiKlein(filepath.Join(ordner, sDateiVorgaben), 256*1024)
	if err != nil {
		return nil
	}
	v, err := vorgabenLesen(roh)
	if err != nil {
		return nil
	}
	return v
}

// dateiWennAnders schreibt nur bei geändertem Inhalt.
func dateiWennAnders(pfad string, neu []byte) error {
	if alt, err := os.ReadFile(pfad); err == nil && bytes.Equal(alt, neu) {
		return nil
	}
	return schreibeAtomar(pfad, neu, 0o600)
}

type sDatei struct {
	pfad    string
	zeit    time.Time
	groesse int64
}

func (d sDatei) kennung() string {
	s := sha256.Sum256([]byte(fmt.Sprintf("%s|%d|%d", d.pfad, d.groesse, d.zeit.Unix())))
	return hex.EncodeToString(s[:])
}

func (d sDatei) unveraendert() bool {
	st, err := os.Lstat(d.pfad)
	return err == nil && st.Size() == d.groesse && st.ModTime().Equal(d.zeit)
}

// sOrdnerTief: so viele Ordner unter dem eingetragenen werden durchsucht (T2med legt je Vollsicherung einen eigenen an).
const sOrdnerTief = 3

// sicherungenAlle: alle passenden Dateien, neueste zuerst, auch aus Unterordnern. Verknüpfungen werden nie verfolgt.
func sicherungenAlle(ordner, muster string) (liste []sDatei) {
	muster = strings.ToLower(muster)
	wurzel := filepath.Clean(ordner)
	if st, e := os.Stat(wurzel); ordner == "" || e != nil || !st.IsDir() {
		return nil
	}
	_ = filepath.WalkDir(wurzel+string(filepath.Separator), func(pfad string, d os.DirEntry, e error) error {
		if d == nil || e != nil && !d.IsDir() {
			return nil
		}
		if d.IsDir() {
			rest, r := filepath.Rel(wurzel, pfad)
			if e != nil || r != nil || rest != "." && strings.Count(rest, string(filepath.Separator)) >= sOrdnerTief {
				return filepath.SkipDir // nicht lesbar oder zu tief
			}
			return nil
		}
		if passt, _ := filepath.Match(muster, strings.ToLower(d.Name())); !passt || !d.Type().IsRegular() {
			return nil
		}
		if st, err := d.Info(); err == nil && st.Size() > 0 {
			liste = append(liste, sDatei{pfad, st.ModTime(), st.Size()})
		}
		return nil
	})
	sort.Slice(liste, func(a, b int) bool { return liste[a].zeit.After(liste[b].zeit) })
	return liste
}

// sicherungenFinden: höchstens drei fertige Dateien, neueste zuerst, auch aus Unterordnern. Verknüpfungen werden nie verfolgt.
func sicherungenFinden(z *sZuordnung, jetzt time.Time) (liste []sDatei, err error) {
	if !z.ordnerFest() {
		return nil, sKeine
	}
	liste = sicherungenAlle(z.Sicherung.Ordner, z.Sicherung.Muster)
	if len(liste) == 0 {
		return nil, sKeine
	}
	if jetzt.Sub(liste[0].zeit) > sAltNach {
		return nil, sAlt
	}
	fertig := liste[:0:0]
	for _, d := range liste {
		if jetzt.Sub(d.zeit) >= sMindestalt && jetzt.Sub(d.zeit) <= sAltNach && len(fertig) < 3 && dateiFrei(d.pfad) {
			fertig = append(fertig, d)
		}
	}
	return fertig, nil // leer = gleich noch einmal nachsehen
}

// ---- Wann ----

func imFenster(jetzt time.Time) bool {
	return jetzt.Hour() >= sFensterVon || jetzt.Hour() < sFensterBis
}

// gesperrt: rund um die eingetragenen Sicherungszeiten von T2med oder solange dort gerade gesichert wird
func gesperrt(z *sZuordnung, jetzt time.Time, prozesse func() []string) bool {
	for _, s := range z.Sicherung.Zeiten {
		var h, m int
		if _, err := fmt.Sscanf(s, "%d:%d", &h, &m); err != nil {
			continue
		}
		for tag := -1; tag <= 1; tag++ { // auch über Mitternacht
			t := time.Date(jetzt.Year(), jetzt.Month(), jetzt.Day()+tag, h, m, 0, 0, jetzt.Location())
			if !jetzt.Before(t.Add(-sSperreVor)) && jetzt.Before(t.Add(sSperreNach)) {
				return true
			}
		}
	}
	return sichertGerade(prozesse())
}

// sichertGerade: Programme, die eine Datenbank sichern, tragen „_dump“ oder „_basebackup“ im Namen.
func sichertGerade(prozesse []string) bool {
	for _, p := range prozesse {
		p = strings.ToLower(p)
		if strings.Contains(p, "_dump") || strings.Contains(p, "_basebackup") {
			return true
		}
	}
	return false
}

// ---- Der Lauf selbst: eigener Prozess, bekommt den Auftrag über die Standardeingabe und gibt nur Summen oder ein Kennwort aus ----

type sAuftrag struct {
	Datei     string    `json:"datei"`
	Vorgaben  string    `json:"vorgaben"`
	Stand     int64     `json:"stand"`
	Lieferung string    `json:"lieferung,omitempty"` // leer = Summen
	Pins      *[]string `json:"pins,omitempty"`      // nur Verzeichnis: gewählte Pins
	Auswahl   *sAuswahl `json:"auswahl,omitempty"`   // nur Verzeichnis: welche Patienten
	Dmp2      bool      `json:"dmp2,omitempty"`      // nur Hinweise: Beide Seiten haben dem Stand der DMP-Dokumentation zugestimmt; sonst fehlt er, auch wenn die Vorgaben danach fragen
	An        *sAntwort `json:"an,omitempty"`        // für wen verschlüsselt wird; ohne: nur der Prüfwert
}
type sAusgabe struct {
	Summen   json.RawMessage `json:"summen,omitempty"`
	Pakete   []*sPaket       `json:"pakete,omitempty"`   // Lieferungen je Patient verlassen den Leseprozess nur verschlüsselt
	Ergebnis string          `json:"ergebnis,omitempty"` // ihr Prüfwert
	Grund    sGrund          `json:"grund,omitempty"`
	Stellen  []string        `json:"stellen,omitempty"` // zu „werte“: was nicht passt, ohne Werte; bleibt auf diesem Rechner
}

// sLauf liest eine Sicherung in diesem Prozess.
func sLauf(ctx context.Context, ordner string, a sAuftrag) sAusgabe {
	prozessNiedrig()
	debug.SetGCPercent(50)
	debug.SetMemoryLimit(sSpeicherMax * 8 / 10)
	ctx, stop := context.WithTimeout(ctx, sDauerMax)
	defer stop()
	grund := func(err error) sAusgabe {
		var g sGrund
		if errors.As(err, &g) {
			var n *sNichtPassend
			if errors.As(err, &n) {
				return sAusgabe{Grund: g, Stellen: n.stellen}
			}
			return sAusgabe{Grund: g}
		}
		if errors.Is(err, context.DeadlineExceeded) {
			return sAusgabe{Grund: sGrenze}
		}
		return sAusgabe{Grund: sBeschaedigt}
	}
	z, err := zuordnungLaden(ordner)
	if err != nil || z == nil || z.fehlt() {
		return sAusgabe{Grund: sWerkzeug}
	}
	werkzeug, err := werkzeugFinden(ordner, z)
	if err != nil {
		return sAusgabe{Grund: sWerkzeug}
	}
	if a.Lieferung == sWerteLauf {
		text, err := werteRechnen(ctx, werkzeug, a.Datei, z, time.Unix(a.Stand, 0))
		if err != nil {
			return grund(err)
		}
		roh, _ := json.Marshal(text)
		return sAusgabe{Summen: roh}
	}
	if a.Lieferung != "" {
		e, err := patientenLauf(ctx, werkzeug, z, a)
		if err != nil {
			return grund(err)
		}
		return e
	}
	var v *sVorgaben
	if a.Vorgaben != "" {
		if v, err = vorgabenLesen([]byte(a.Vorgaben)); err != nil {
			return sAusgabe{Grund: sGrenze}
		}
	}
	roh, err := summenRechnen(ctx, werkzeug, a.Datei, z, v, time.Unix(a.Stand, 0))
	if err != nil {
		return grund(err)
	}
	return sAusgabe{Summen: roh}
}

// patientenLauf: Verzeichnis, Hinweise oder Rechnungen, nur wenn die Zuordnung an diesem Rechner es erlaubt
func patientenLauf(ctx context.Context, werkzeug string, z *sZuordnung, a sAuftrag) (e sAusgabe, err error) {
	if !z.darf(a.Lieferung) {
		return e, sVerboten
	}
	stand := time.Unix(a.Stand, 0)
	var l *sLieferung
	switch a.Lieferung {
	case "verzeichnis":
		l, err = verzeichnisRechnen(ctx, werkzeug, a.Datei, z, stand, a.Pins, a.Auswahl)
	case "rechnungen":
		l, err = rechnungenRechnen(ctx, werkzeug, a.Datei, z, stand)
	default:
		v, f := hinweisVorgabenLesen([]byte(a.Vorgaben))
		if f != nil {
			return e, sGrenze
		}
		if !a.Dmp2 {
			v.Dmp2 = nil
		}
		l, err = hinweiseRechnen(ctx, werkzeug, a.Datei, z, v, stand)
	}
	if err != nil {
		return e, err
	}
	e.Ergebnis = l.ergebnis(quartalText(quartalVon(deutscherTag(stand))))
	if a.An != nil {
		e.Pakete, err = l.pakete(*a.An)
	}
	return e, err
}

// werkzeugFinden: die geschützte Kopie, sonst das Programm am eingetragenen Ort – nur, wenn es allein Administratoren ändern können.
func werkzeugFinden(ordner string, z *sZuordnung) (string, error) {
	name := filepath.Base(filepath.FromSlash(strings.ReplaceAll(z.Sicherung.Werkzeug, `\`, "/")))
	for _, p := range []string{filepath.Join(ordner, sWerkzeugOrdner, name), z.Sicherung.Werkzeug} {
		p = werkzeugOrt(p)
		if st, err := os.Stat(p); err == nil && st.Mode().IsRegular() && nurAdminAendert(p) {
			return p, nil
		}
	}
	return "", sWerkzeug
}

// sicherungLaufBefehl: --sicherung-lauf
func sicherungLaufBefehl(ordner string, ein io.Reader, aus io.Writer) {
	var a sAuftrag
	e := sAusgabe{Grund: sWerkzeug}
	if json.NewDecoder(io.LimitReader(ein, 1<<20)).Decode(&a) == nil {
		e = sLauf(context.Background(), ordner, a)
	}
	_ = json.NewEncoder(aus).Encode(e)
}

// laufStarten ruft den eigenen Prozess auf; Fehler = abgebrochen oder nicht gestartet, sonst Summen oder Kennwort.
func laufStarten(ctx context.Context, programm string, a sAuftrag) (sAusgabe, error) {
	var e sAusgabe
	ctx, stop := context.WithTimeout(ctx, sDauerMax+time.Minute)
	defer stop()
	cmd := exec.CommandContext(ctx, programm, "--sicherung-lauf")
	ein, _ := json.Marshal(a)
	cmd.Stdin = bytes.NewReader(ein)
	aus := &bytes.Buffer{}
	cmd.Stdout = &begrenzt{b: aus, rest: sPaketeMax + 1<<20}
	prozessLeise(cmd)
	cmd.WaitDelay = 5 * time.Second
	err := cmd.Run()
	if ctx.Err() != nil {
		return e, ctx.Err()
	}
	if err != nil || json.Unmarshal(aus.Bytes(), &e) != nil || (e.Summen == nil && e.Ergebnis == "") == (e.Grund == "") || a.An != nil && e.Grund == "" && len(e.Pakete) == 0 {
		return sAusgabe{Grund: sGrenze}, nil // das System hat den Prozess beendet (Speicher)
	}
	if e.Grund != "" && sTexte[e.Grund] == "" {
		return sAusgabe{Grund: sBeschaedigt}, nil
	}
	return e, nil
}

// ---- Wache im Dienst: je Lieferung eine eigene, damit ein Fehler der einen die anderen nicht aufhält ----

type sStand struct {
	Zuordnung string `json:"zuordnung"`
	Sicherung string `json:"sicherung"`
	Marke     string `json:"marke"`
	Auswahl   string `json:"auswahl,omitempty"`  // nur Verzeichnis: mit welcher Wahl gelesen
	Ergebnis  string `json:"ergebnis,omitempty"` // Prüfwert der zuletzt angenommenen Lieferung
	Gesendet  int64  `json:"gesendet,omitempty"` // nur Hinweise
	Grund     sGrund `json:"grund,omitempty"`
	Agent     string `json:"agent,omitempty"` // Fassung, die zuletzt gelesen hat
	Zeit      int64  `json:"zeit"`
}

var sLieferungen = []string{"summen", "verzeichnis", "hinweise", "rechnungen"}

var sGeschickt = map[string]string{"summen": "Summen", "verzeichnis": "Patientenverzeichnis", "hinweise": "Hinweise je Patient", "rechnungen": "Stand der Rechnungen"}

// sReihenfolge: Wer „Alles jetzt lesen“ wählt, soll bald etwas sehen. Zuerst, was nur wenige Tabellen braucht; die beiden langen kommen danach.
// Gemeinsam vorbereitet wird nichts: Inhaltsverzeichnis und Vollständigkeit prüfen dauert je Lieferung Hundertstelsekunden, und jede bleibt so ein eigener Prozess.
var sReihenfolge = []string{"rechnungen", "verzeichnis", "summen", "hinweise"}

// sWachen lesen nacheinander, nie zugleich.
type sWachen map[string]*sWache

func neueWachen(ordner, programm string) sWachen {
	w := sWachen{}
	for _, l := range sLieferungen {
		w[l] = neueWache(ordner, programm, l)
	}
	return w
}

func (w sWachen) laufen(stop <-chan struct{}) {
	for {
		select {
		case <-stop:
			return
		case <-time.After(5 * time.Second):
		}
		w.runde()
	}
}

// runde: jede Lieferung einmal; was an einer scheitert, steht nur in ihrem eigenen Stand
func (w sWachen) runde() {
	for _, l := range sReihenfolge {
		w[l].schritt()
	}
}

func standDatei(ordner, lieferung string) string {
	if lieferung == "summen" {
		return filepath.Join(ordner, sDateiStand)
	}
	return filepath.Join(ordner, "sicherung-stand-"+lieferung+".json")
}

type sWache struct {
	lieferung        string
	ordner, programm string
	mu               sync.Mutex
	weg              *sWeg // nil = Praxisherz erlaubt es (gerade) nicht
	stand            sStand
	gelesen          bool
	geschaut         time.Time            // letzter Blick in den Ordner
	gefragt          string               // Nacht, in der das Modul schon gefragt wurde (Vorgaben können sich ändern)
	pause            time.Time            // nach einem Übertragungsfehler
	erst             map[string]time.Time // Kennung einer Datei → zuerst so gesehen
	vorab            [2]string            // ohne Vorgaben: Zuordnung, Sicherung, Pins und Auswahl → Prüfwert, damit eine gestörte Leitung kein neues Lesen auslöst
	jetzt            func() time.Time
	prozesse         func() []string
	lauf             func(context.Context, sAuftrag) (sAusgabe, error)
	takt             time.Duration
	liest            time.Time // seit wann gerade gelesen wird (mu)
	haelt            bool      // wartet, weil T2med selbst sichert (mu)
}

func neueWache(ordner, programm, lieferung string) *sWache {
	return &sWache{lieferung: lieferung, ordner: ordner, programm: programm, erst: map[string]time.Time{}, jetzt: time.Now, prozesse: prozessNamen, takt: 5 * time.Second,
		lauf: func(ctx context.Context, a sAuftrag) (sAusgabe, error) { return laufStarten(ctx, programm, a) }}
}

func (w *sWache) setzen(weg *sWeg) {
	w.mu.Lock()
	w.weg = weg
	w.mu.Unlock()
}

func (w *sWache) wartet(ja bool) {
	w.mu.Lock()
	w.haelt = ja
	w.mu.Unlock()
}

func (w *sWache) liestSeit(t time.Time) {
	w.mu.Lock()
	if t.IsZero() || w.liest.IsZero() { // zweites Lesen im selben Schritt: der Beginn bleibt
		w.liest = t
	}
	w.mu.Unlock()
}

// bericht: was gerade geschieht, für die Karten in Praxisherz (Feld „datensicherung“ der Abfrage). Nur Kennwörter und Uhrzeiten.
func (w sWachen) bericht(m map[string]any) {
	liest, haelt := map[string]int64{}, false
	for n, x := range w {
		x.mu.Lock()
		if x.weg != nil && !x.liest.IsZero() {
			liest[n] = x.liest.Unix()
		}
		haelt = haelt || x.weg != nil && x.haelt
		x.mu.Unlock()
	}
	if len(liest) > 0 {
		m["liest"] = liest
	}
	if haelt {
		m["haelt"] = true
	}
}

func (w *sWache) wegJetzt() *sWeg {
	w.mu.Lock()
	defer w.mu.Unlock()
	return w.weg
}

// ohneVorgaben: Der Empfänger gibt nichts vor, also erst rechnen und nur bei einer Änderung fragen.
func (w *sWache) ohneVorgaben() bool {
	return w.lieferung == "verzeichnis" || w.lieferung == "rechnungen"
}

func nacht(t time.Time) string { return t.Add(-12 * time.Hour).Format("2006-01-02") }

// merken schreibt den Stand nur, wenn sich außer der Zeit etwas geändert hat.
func (w *sWache) merken(neu sStand) {
	alt := w.stand
	alt.Zeit = 0
	neu.Zeit = 0
	if alt == neu {
		return
	}
	if neu.Grund != "" && neu.Grund != alt.Grund {
		protokoll(w.ordner, "T2med-Sicherung, %s: %s", sGeschickt[w.lieferung], sTexte[neu.Grund])
	} else if neu.Grund == "" && (alt.Grund != "" || neu.Ergebnis != alt.Ergebnis) {
		protokoll(w.ordner, "T2med-Sicherung: gelesen, %s an Praxisherz geschickt", sGeschickt[w.lieferung])
	}
	neu.Zeit = w.jetzt().Unix()
	w.stand = neu
	b, _ := json.Marshal(neu)
	if err := schreibeAtomar(standDatei(w.ordner, w.lieferung), b, 0o600); err != nil {
		logError(w.ordner, errors.New("T2med-Sicherung: Stand nicht gespeichert"))
	}
}

// melden: Abbruch mit Kennwort; derselbe Grund geht nur einmal hinaus (bis sich Zuordnung, Sicherung oder Marke ändern).
func (w *sWache) melden(weg *sWeg, neu sStand, g sGrund) {
	neu.Grund, neu.Ergebnis, neu.Gesendet = g, w.stand.Ergebnis, w.stand.Gesendet
	alt := w.stand
	if alt.Zeit = 0; alt == neu {
		return
	}
	if err := weg.abbruch(g); err != nil {
		w.pause = w.jetzt().Add(5 * time.Minute)
		return
	}
	w.merken(neu)
}

func (w *sWache) schritt() {
	weg := w.wegJetzt()
	jetzt := w.jetzt()
	defer w.liestSeit(time.Time{})
	if weg == nil || jetzt.Before(w.pause) {
		return
	}
	if !w.gelesen {
		w.gelesen = true
		if b, err := dateiKlein(standDatei(w.ordner, w.lieferung), 4096); err == nil {
			_ = json.Unmarshal(b, &w.stand)
		}
		if w.stand.Grund != "" && w.stand.Agent != version { // ein neuer Agent liest vielleicht, woran der alte scheiterte
			// auch das Ergebnis vergessen: Praxisherz zeigt noch den Fehler und muss selbst Gleiches noch einmal bekommen
			w.stand.Grund, w.stand.Zuordnung, w.stand.Ergebnis, w.stand.Gesendet = "", "", "", 0
		}
	}
	wahl := weg.auswahl.merker()
	andereWahl := wahl != w.stand.Auswahl
	neueMarke := weg.marke != w.stand.Marke || andereWahl && weg.auswahl != nil && weg.auswahl.An // auch nach der Aktualisierung eines Agents, der die Wahl nicht kannte
	if !neueMarke && (!imFenster(jetzt) || jetzt.Sub(w.geschaut) < sSehen) {
		w.wartet(false) // die Bitte ist beantwortet, auch ohne Lesen (etwa: nicht mehr erlaubt)
		return
	}
	neu := sStand{Agent: version, Marke: weg.marke, Auswahl: wahl, Sicherung: w.stand.Sicherung, Zuordnung: w.stand.Zuordnung}
	z, err := zuordnungLaden(w.ordner)
	if err != nil || z == nil || z.fehlt() || !z.darf(w.lieferung) {
		neu.Zuordnung = ""
		g := sWerkzeug
		if err == nil && z != nil && !z.darf(w.lieferung) && w.lieferung != "summen" {
			g = sVerboten
		}
		w.melden(weg, neu, g)
		w.geschaut = jetzt
		return
	}
	neueZuordnung := z.Kennung != w.stand.Zuordnung // auch neuer Ordner oder neues Programm
	neu.Zuordnung = z.Kennung
	if !neueZuordnung && !andereWahl { // eine andere Wahl liest andere Tabellen, dann gilt der alte Grund nicht
		switch w.stand.Grund {
		case sAufbau, sWerte: // hilft nur eine neue Zuordnung; „Jetzt lesen“ zeigt den Grund noch einmal
			w.melden(weg, neu, w.stand.Grund)
			w.geschaut = jetzt
			return
		case sWerkzeug, sGrenze:
			if !neueMarke {
				w.geschaut = jetzt
				return
			}
		}
	}
	ruht := gesperrt(z, jetzt, w.prozesse)
	w.wartet(ruht && neueMarke) // nur, wenn in Praxisherz jemand darauf wartet
	if ruht {
		return // gleich wieder nachsehen
	}
	dateien, err := sicherungenFinden(z, jetzt)
	if err != nil {
		neu.Sicherung = ""
		w.melden(weg, neu, err.(sGrund))
		w.geschaut = jetzt
		return
	}
	// In den letzten 60 Sekunden unverändert? Sonst beim nächsten Blick.
	gesehen := map[string]time.Time{}
	reif := dateien[:0:0]
	for _, d := range dateien {
		k := d.kennung()
		if t, da := w.erst[k]; da {
			gesehen[k] = t
		} else {
			gesehen[k] = jetzt
		}
		if jetzt.Sub(gesehen[k]) >= time.Minute {
			reif = append(reif, d)
		}
	}
	w.erst = gesehen
	if len(reif) < len(dateien) || len(reif) == 0 {
		return
	}
	w.geschaut = jetzt
	neueste := reif[0].kennung()
	if !neueMarke && !neueZuordnung && neueste == w.stand.Sicherung && (w.ohneVorgaben() || w.gefragt == nacht(jetzt)) {
		return
	}
	neu.Sicherung = neueste
	pins, auswahl := weg.pins, weg.auswahl
	if w.ohneVorgaben() { // Es braucht keine Vorgaben: erst rechnen und bei Gleichem gar nicht fragen, sonst verwirft Praxisherz eine Vorschau, die noch offen ist.
		if k := z.Pruef + neueste + pinText(pins) + auswahl.text(); w.vorab[0] != k {
			e, _, ok := w.lesen(z, reif, sAuftrag{Lieferung: w.lieferung, Pins: pins, Auswahl: auswahl})
			if !ok {
				w.geschaut = time.Time{}
				return
			}
			if weg = w.wegJetzt(); weg == nil {
				return
			}
			if e.Grund != "" {
				w.melden(weg, neu, e.Grund)
				return
			}
			w.vorab = [2]string{k, e.Ergebnis}
		}
		if w.vorab[1] == w.stand.Ergebnis && !neueMarke && w.stand.Grund == "" {
			neu.Ergebnis = w.stand.Ergebnis
			w.merken(neu)
			return
		}
	}
	stand := func(d sDatei) string { return d.zeit.UTC().Format("2006-01-02T15:04:05Z") }
	frage := *weg
	frage.dmp2 = weg.dmp2 && z.dmp2Da()
	a, err := frage.bereit(z.Pruef, neueste, stand(reif[0]))
	if err != nil {
		w.fehler(jetzt, err)
		return
	}
	w.gefragt = nacht(jetzt)
	if !a.Weiter {
		neu.Ergebnis, neu.Gesendet, neu.Grund = w.stand.Ergebnis, w.stand.Gesendet, w.stand.Grund
		if neueMarke || neueZuordnung || neueste != w.stand.Sicherung {
			neu.Grund = ""
		}
		w.merken(neu)
		return
	}
	if err := w.vorgabenPruefen(a.Vorgaben); err != nil {
		w.fehler(jetzt, err)
		return
	}
	auftrag := sAuftrag{Vorgaben: a.Vorgaben}
	if w.lieferung != "summen" {
		auftrag.Lieferung, auftrag.An, auftrag.Pins, auftrag.Auswahl = w.lieferung, &a, pins, auswahl
		auftrag.Dmp2 = frage.dmp2
	}
	e, d, ok := w.lesen(z, reif, auftrag)
	if !ok {
		w.gefragt = "" // abgebrochen (Sicherung läuft, ausgeschaltet): später noch einmal
		w.geschaut = time.Time{}
		return
	}
	if weg = w.wegJetzt(); weg == nil {
		return // inzwischen ausgeschaltet: nichts senden
	}
	if e.Grund != "" {
		if len(e.Stellen) > 0 {
			protokoll(w.ordner, "T2med-Sicherung (%s): passt nicht zur Zuordnung: %s", w.lieferung, strings.Join(e.Stellen, "; "))
		}
		w.melden(weg, neu, e.Grund)
		return
	}
	var senden func() error
	if w.lieferung == "summen" {
		neu.Ergebnis = ergebnisWert(e.Summen, d.zeit)
		senden = func() error { return weg.summen(a, e.Summen) }
	} else {
		neu.Ergebnis = e.Ergebnis
		senden = func() error { return weg.teile(a, e.Pakete, func() bool { return w.wegJetzt() != nil }) }
	}
	gleich := neu.Ergebnis == w.stand.Ergebnis && !neueMarke
	if w.lieferung == "hinweise" { // Auch Gleiches nach einer Woche noch einmal: Das Modul löscht Hinweise nach 30 Tagen ohne Lieferung.
		neu.Gesendet = w.stand.Gesendet
		gleich = gleich && w.stand.Grund == "" && jetzt.Unix()-neu.Gesendet < 7*24*3600
	}
	if !gleich {
		if err := senden(); err != nil {
			if errors.Is(err, errAus) {
				w.gefragt, w.geschaut = "", time.Time{}
				return
			}
			var g sGrund
			if errors.As(err, &g) {
				w.melden(weg, neu, g)
				return
			}
			w.gefragt = ""
			w.fehler(jetzt, err)
			return
		}
		if w.lieferung == "hinweise" {
			neu.Gesendet = jetzt.Unix()
		}
	}
	w.merken(neu)
}

// vorgabenPruefen: lesbar? Die der Summen bleiben für die Summen-Datei liegen.
func (w *sWache) vorgabenPruefen(text string) error {
	err := error(nil)
	switch w.lieferung {
	case "summen":
		_, err = vorgabenLesen([]byte(text))
	case "hinweise":
		_, err = hinweisVorgabenLesen([]byte(text))
	}
	if err != nil {
		return errors.New("Vorgaben des Moduls Auswertung unlesbar (Agent älter als das Modul?)")
	}
	if w.lieferung == "summen" && dateiWennAnders(filepath.Join(w.ordner, sDateiVorgaben), []byte(text)) != nil {
		logError(w.ordner, errors.New("T2med-Sicherung: Vorgaben nicht gespeichert"))
	}
	return nil
}

func (w *sWache) fehler(jetzt time.Time, err error) {
	w.pause = jetzt.Add(5 * time.Minute)
	logError(w.ordner, fmt.Errorf("T2med-Sicherung: %s", kuerzen(einzeilig(err.Error()), 160)))
}

// lesen: neueste Sicherung, bei einer beschädigten die davor. ok = false: abgebrochen, ohne Ergebnis.
func (w *sWache) lesen(z *sZuordnung, dateien []sDatei, a sAuftrag) (e sAusgabe, d sDatei, ok bool) {
	w.liestSeit(w.jetzt()) // endet erst mit schritt(), also nach dem Senden
	for _, d = range dateien {
		ctx, stop := context.WithCancel(context.Background())
		ende := make(chan struct{})
		go func() { // alle paar Sekunden: noch erlaubt, und sichert T2med inzwischen selbst?
			for {
				select {
				case <-ende:
					return
				case <-time.After(w.takt):
				}
				if w.wegJetzt() == nil || gesperrt(z, w.jetzt(), w.prozesse) {
					stop()
				}
			}
		}()
		var err error
		a.Datei, a.Stand = d.pfad, d.zeit.Unix()
		e, err = w.lauf(ctx, a)
		close(ende)
		stop()
		if err != nil || !d.unveraendert() {
			return e, d, false
		}
		if e.Grund != sBeschaedigt {
			break
		}
	}
	return e, d, true
}

// ergebnisWert: Prüfwert der Summen ohne ihren Zeitpunkt (dessen Tag zählt nur für „Quartal zu Ende?“).
func ergebnisWert(summen []byte, zeit time.Time) string {
	var m map[string]json.RawMessage
	_ = json.Unmarshal(summen, &m)
	delete(m, "stand")
	m["quartal"] = json.RawMessage(`"` + quartalText(quartalVon(deutscherTag(zeit))) + `"`)
	b, _ := json.Marshal(m) // Schlüssel sortiert
	return pruef16(b)
}

// ---- Am T2med-Server von Hand ----

// sWarnung sagt, was genau diese Zuordnungsdatei erlaubt. Je Lieferung ein eigener Absatz: Summen sind anonym, die beiden anderen nicht.
func sWarnung(z *sZuordnung) string {
	t := `Lesen der T2med-Sicherung

Der Praxisherz-Agent liest künftig auf diesem Server nachts die Datei der letzten Datensicherung von T2med, nur zum Lesen. Die laufende Datenbank berührt er nicht.

Diese Zuordnungsdatei erlaubt:
`
	if z.darf("summen") {
		t += "\n- SUMMEN: An Praxisherz gehen Summen je Quartal, Ziffer, Vertrag und Arztkürzel, dazu Fallzahlen und die Zahl der DMP-Dokumentationen je Programm: erste und folgende, Abstand zur vorigen und ob rechtzeitig verschickt. Keine Angaben zu einzelnen Patienten.\n"
	}
	if z.darf("verzeichnis") {
		t += "\n- PATIENTENVERZEICHNIS, mit Namen: An Praxisherz gehen je Patient Nummer, Name, Geburtsdatum, Geschlecht, Telefon, E-Mail, Anschrift, gesetzlich oder privat, HZV-Verträge, chronisch krank, Pflegegrad und Sterbedatum. Dazu die Namen der Pins mit der Zahl der Patienten und je Patient ja oder nein, ob er einen Pin trägt, den Sie in Praxisherz ausgewählt haben. Wenn Sie es in Praxisherz so wählen, gehen nur Patienten mit einer Abrechnungsziffer mit, die übrigen bleiben hier. Der Agent liest dafür auch Leistungstage, Fälle und Termine; an Praxisherz gehen daraus nur Arztkürzel mit der Zahl der Patienten und die Zahl der Ausgelassenen.\n"
	}
	if z.darf("hinweise") {
		dmp := ""
		if z.dmp2Da() {
			dmp = ", dazu zu den letzten DMP-Dokumentationen je Programm Quartal, Tag, ob erste oder folgende, vereinbarter Abstand, das Arztkürzel und ob sie unterschrieben, verschickt, von der Datenstelle quittiert oder fehlerhaft ist"
		}
		t += "\n- HINWEISE JE PATIENT, Gesundheitsdaten: An Praxisherz gehen je Patientennummer die Leistungen mit Tag, Termine, der Tag des nächsten Termins, ausgewählte Diagnosen, HZV-Verträge und Behandlungsprogramme" + dmp + ". Namen der Terminarten gehen für die Auswahl mit. Ohne Namen, aber über die Nummer zuzuordnen. Suchtdiagnosen außer Tabak bleiben hier.\n"
	}
	if z.darf("rechnungen") {
		t += "\n- RECHNUNGEN: An Praxisherz gehen je Privatrechnung der letzten 24 Monate Rechnungsnummer, Betrag, Datum, ob bezahlt, teilweise bezahlt, offen oder storniert, und der Tag der letzten Zahlung. Keine Namen, keine Patientennummern, keine Leistungen.\n"
	}
	return t + `
Gut zu wissen:
- In der Sicherung stehen alle Patientendaten. Beim Lesen laufen auch Namen, Geburtsdaten und Freitexte kurz durch den Arbeitsspeicher dieses Servers; was oben nicht steht, wird verworfen.
- Alles geht verschlüsselt an Ihren Praxisherz-Server, an niemanden sonst.
- T2med bietet diesen Weg nicht an. Ob Ihr Vertrag mit T2med ihn erlaubt, klären Sie bitte selbst.
- Neue Versionen des Agents bestätigen Sie auf diesem Server selbst, solange Sie hier nichts anderes einschalten. Praxisherz zeigt, wenn er älter ist.

Gelesen wird jeder Teil erst, wenn er zusätzlich in Praxisherz einzeln eingeschaltet ist (Einrichtung, T2med). Einen Teil, der oben nicht steht, liest der Agent nie.`
}

// zuordnungOeffnen liest und prüft eine Zuordnungsdatei, bevor die Warnung erscheint.
func zuordnungOeffnen(datei string) ([]byte, *sZuordnung, error) {
	roh, err := dateiKlein(datei, zuordnungMax)
	if err != nil {
		if len(roh) > zuordnungMax && istSummen(roh[:4096]) {
			return nil, nil, errSummen
		}
		return nil, nil, errors.New("Die Datei ist nicht lesbar oder zu groß für eine Zuordnungsdatei.")
	}
	z, err := zuordnungLesen(roh)
	return roh, z, err
}

// einspielen speichert genau die Datei, die geprüft und bestätigt wurde, und liefert, was dem Menschen noch zu sagen ist.
func einspielen(ordner string, roh []byte, z *sZuordnung, jetzt time.Time) (string, error) {
	if _, err := os.Stat(filepath.Join(ordner, "client.json")); err != nil {
		return "", errors.New("Auf diesem Rechner ist der Praxisherz-Agent noch nicht eingerichtet. Bitte zuerst das Paket von Einrichtung → Arbeitsplätze ausführen.")
	}
	if z.Sicherung.Werkzeug != "" {
		if err := werkzeugVorbereiten(ordner, z.Sicherung.Werkzeug); err != nil {
			return "", err
		}
	}
	if err := schreibeBestaetigt(ordner, sDateiZuordnung, roh); err != nil {
		return "", errors.New("Die Zuordnung ließ sich nicht geschützt speichern. Bitte als Administrator ausführen.")
	}
	protokoll(ordner, "T2med-Sicherung: Zuordnung %s eingespielt. Neue Agent-Versionen ohne Bestätigung: %s", z.Pruef, anAus(schalterLaden(ordner).Agent))
	return "Die Zuordnung ist eingespielt (Stand " + z.Fassung + ")." + sicherungText(z, jetzt), nil
}

// sicherungAus entfernt alles auf diesem Rechner; danach aktualisiert sich der Agent wieder von selbst. Ein Nein zu einer hochgeladenen Datei (sicherung_hand.go) bleibt gemerkt.
func sicherungAus(ordner string) error {
	return mitSperre(ordner, sSperreWarten, func() error { return allesEntfernen(ordner) })
}

func allesEntfernen(ordner string) error {
	weg := []string{filepath.Join(ordner, sDateiZuordnung), filepath.Join(ordner, sDateiVorgaben), filepath.Join(ordner, sDateiNummer), filepath.Join(ordner, sDateiFreigabe), filepath.Join(ordner, sDateiWunsch), filepath.Join(ordner, sDateiAgent), filepath.Join(ordner, sDateiAuto)}
	for _, l := range sLieferungen {
		weg = append(weg, standDatei(ordner, l))
	}
	for _, d := range weg {
		if err := os.Remove(d); err != nil && !errors.Is(err, os.ErrNotExist) {
			return errors.New("Nicht entfernt. Bitte als Administrator ausführen.")
		}
	}
	kopie := filepath.Join(ordner, sWerkzeugOrdner)
	eintraege, _ := os.ReadDir(kopie)
	for _, e := range eintraege {
		_ = os.Remove(filepath.Join(kopie, e.Name()))
	}
	_ = os.Remove(kopie)
	protokoll(ordner, "T2med-Sicherung: Zuordnung entfernt")
	return nil
}

func summenDateiName(jetzt time.Time) string {
	return "praxisherz-summen-" + jetzt.Format("20060102") + ".json"
}

var errDateiZiel = errors.New("Die Datei ließ sich dort nicht speichern.")

// letzteLesen liest die letzte fertige Sicherung in diesem Prozess, für die Befehle an diesem Rechner.
func letzteLesen(ctx context.Context, ordner string, a sAuftrag, jetzt time.Time, prozesse func() []string) (e sAusgabe, err error) {
	z, err := zuordnungLaden(ordner)
	if err != nil {
		return e, err
	}
	if z == nil {
		return e, errors.New("Auf diesem Rechner ist noch keine Zuordnung eingespielt.")
	}
	if z.fehlt() {
		return e, errors.New("Es fehlen noch Angaben zur Datensicherung. Bitte in Praxisherz unter „Einrichtung → T2med → Zahlen aus T2med“ eintragen und hier zustimmen.")
	}
	if a.Lieferung == "" && !z.darf("summen") {
		return e, errors.New("Die eingespielte Zuordnung erlaubt keine Summen.")
	}
	if a.Lieferung == sWerteLauf && !z.darf("hinweise") {
		return e, errors.New("Die eingespielte Zuordnung erlaubt keine Hinweise je Patient. Nur dafür werden diese Werte gebraucht.")
	}
	if gesperrt(z, jetzt, prozesse) {
		return e, errors.New("T2med sichert gerade oder gleich. Bitte in einer Stunde noch einmal versuchen.")
	}
	dateien, err := sicherungenFinden(z, jetzt)
	if err != nil {
		return e, err
	}
	if len(dateien) == 0 {
		return e, errors.New("Die neueste Datensicherung ist noch ganz frisch. Bitte in einer Viertelstunde noch einmal versuchen.")
	}
	e.Grund = sBeschaedigt
	for _, d := range dateien {
		a.Datei, a.Stand = d.pfad, d.zeit.Unix()
		if e = sLauf(ctx, ordner, a); e.Grund != sBeschaedigt {
			break
		}
	}
	if e.Grund == "" {
		return e, nil
	}
	if len(e.Stellen) > 0 {
		return e, &sNichtPassend{e.Stellen}
	}
	return e, e.Grund
}

// summenDatei schreibt die Summen der letzten Sicherung in eine Datei (Nebenweg, zum Hineinziehen unter Auswertung → Einlesen).
func summenDatei(ctx context.Context, ordner, ziel string, jetzt time.Time, prozesse func() []string) error {
	vorgaben := ""
	if vorgabenLaden(ordner) != nil {
		b, _ := os.ReadFile(filepath.Join(ordner, sDateiVorgaben))
		vorgaben = string(b)
	}
	e, err := letzteLesen(ctx, ordner, sAuftrag{Vorgaben: vorgaben}, jetzt, prozesse)
	if err != nil {
		return err
	}
	if err := schreibeAtomar(ziel, e.Summen, 0o600); err != nil {
		return errDateiZiel
	}
	return nil
}
