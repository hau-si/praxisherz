package main

// Datensicherung auf diesem T2med-Server: Ordner der Sicherungen, Leseprogramm und Sicherungszeiten sind in jeder Praxis anders. Ein Admin trägt sie in
// Praxisherz ein (Einrichtung → T2med → Zahlen aus T2med); sie gehen den Angaben in der Zuordnungsdatei vor, die unverändert bleibt (docs/MODUL-SCHNITTSTELLE.md).
// Ordner und Programm bestimmen, was der Agent mit Systemrechten liest und startet. Ein übernommener Praxisserver darf das nicht allein ändern: Was von dort
// kommt, liegt nur bereit (sicherung-wunsch.json) und gilt erst, wenn ein Administrator an diesem Rechner zustimmt (sicherung-server.json). Uhrzeiten gelten gleich.

import (
	"encoding/json"
	"errors"
	"os"
	"path/filepath"
	"regexp"
	"slices"
	"strconv"
	"strings"
	"sync"
	"time"
	"unicode"
	"unicode/utf8"
)

const (
	sDateiFreigabe = "sicherung-server.json" // hier zugestimmt
	sDateiWunsch   = "sicherung-wunsch.json" // zuletzt in Praxisherz eingetragen
	sSuchPause     = time.Minute
	sLeseprogramm  = "pg_restore" // liest die Sicherungen, die T2med schreibt; ein anderes Programm nur, wenn die Zuordnungsdatei es nennt
)

// sOrt: was mit Systemrechten gelesen und gestartet wird. Leer = Angabe aus der Zuordnungsdatei.
type sOrt struct {
	Ordner   string `json:"ordner"`
	Werkzeug string `json:"werkzeug"`
}

type sFreigabe struct {
	sOrt
	Zeiten []string `json:"zeiten,omitempty"` // nur als Rückfall, wenn weder Praxisherz noch die Zuordnungsdatei welche nennen
	Zeit   int64    `json:"zeit"`
	Fest   bool     `json:"fest,omitempty"` // Ordner war bei der Zustimmung keine Verknüpfung und darf auch keine werden
}

type sWunsch struct {
	sOrt
	Zeiten  []string `json:"zeiten"`
	Kennung string   `json:"kennung"` // von Praxisherz, damit die Seite sieht, dass genau dieser Stand hier ankam
}

func sJsonDatei(pfad string, ziel any) bool {
	b, err := dateiKlein(pfad, 16*1024)
	return err == nil && json.Unmarshal(b, ziel) == nil
}

func freigabeLaden(ordner string) (f sFreigabe) {
	if !sJsonDatei(filepath.Join(ordner, sDateiFreigabe), &f) {
		return sFreigabe{}
	}
	return f
}

// wunschLaden: nil = in Praxisherz nichts eingetragen (oder Praxisherz kennt das noch nicht)
func wunschLaden(ordner string) *sWunsch {
	var w sWunsch
	if !sJsonDatei(filepath.Join(ordner, sDateiWunsch), &w) || !w.ok() {
		return nil
	}
	return &w
}

func erstes(texte ...string) string {
	for _, t := range texte {
		if t != "" {
			return t
		}
	}
	return ""
}

// anwenden: Angaben dieses Servers gehen denen der Zuordnungsdatei vor. Prüfwert und Unterschrift der Datei bleiben, wie sie sind.
func (z *sZuordnung) anwenden(f sFreigabe, w *sWunsch) {
	s := &z.Sicherung
	s.Ordner, s.Werkzeug, s.Zeiten = erstes(f.Ordner, z.Eigen.Ordner), erstes(f.Werkzeug, z.Eigen.Werkzeug), z.EigenZeiten
	if len(s.Zeiten) == 0 {
		s.Zeiten = f.Zeiten
	}
	if w != nil && len(w.Zeiten) > 0 {
		s.Zeiten = w.Zeiten
	}
	z.Kennung, z.Fest = z.Pruef, f.Fest && f.Ordner != ""
	if f.sOrt != (sOrt{}) {
		z.Kennung += "+" + pruef16([]byte(f.Ordner + "\n" + f.Werkzeug))[:8]
	}
}

// fehlt: Ohne Ordner, Programm und Uhrzeiten wird nichts gelesen.
func (z *sZuordnung) fehlt() bool {
	return z.Sicherung.Ordner == "" || z.Sicherung.Werkzeug == "" || len(z.Sicherung.Zeiten) == 0
}

// ordnerFest: Wer am Ordner Dateien ablegen darf, soll ihn später nicht durch eine Verknüpfung auf einen anderen ersetzen können.
func (z *sZuordnung) ordnerFest() bool { return !z.Fest || ohneVerknuepfung(z.Sicherung.Ordner) }

// ---- Prüfen ----

var (
	sPfadRe  = regexp.MustCompile(`^([A-Za-z]:[\\/]|/)[^*?"<>|:]*$`)
	sNetzRe  = regexp.MustCompile(`^[\\/]{2}`) // Windows nimmt beide Striche gemischt: „/\server\…“ ist auch eine Netzwerkadresse
	sZeitRe  = regexp.MustCompile(`^([01][0-9]|2[0-3]):[0-5][0-9]$`)
	sMarkeRe = regexp.MustCompile(`^[0-9a-z]{1,32}$`)
)

// pfadForm: fester Pfad auf diesem Rechner, auch im Fenster eindeutig lesbar (keine Steuer- oder unsichtbaren Zeichen)
func pfadForm(p string) bool {
	n := utf8.RuneCountInString(p)
	return utf8.ValidString(p) && n >= 2 && n <= 260 && sPfadRe.MatchString(p) && !strings.Contains(p, "..") && !sNetzRe.MatchString(p) && !strings.ContainsFunc(p, func(r rune) bool { return !unicode.IsPrint(r) })
}

func (w *sWunsch) ok() bool {
	for _, p := range []string{w.Ordner, w.Werkzeug} {
		if p != "" && !pfadForm(p) {
			return false
		}
	}
	return len(w.Zeiten) <= 12 && !slices.ContainsFunc(w.Zeiten, func(t string) bool { return !sZeitRe.MatchString(t) }) && sMarkeRe.MatchString(w.Kennung)
}

// ohneVerknuepfung: Weder das Ziel noch ein Ordner darüber zeigt woandershin.
func ohneVerknuepfung(p string) bool {
	for p = filepath.Clean(p); ; p = filepath.Dir(p) {
		if p == filepath.Dir(p) {
			return true
		}
		if st, err := os.Lstat(p); err != nil || st.Mode()&(os.ModeSymlink|os.ModeIrregular) != 0 {
			return false
		}
	}
}

// imNetz: liegt nachweislich nicht auf diesem Rechner (was es nicht gibt, meldet die nächste Prüfung)
func imNetz(p string) bool {
	_, err := os.Lstat(p)
	return err == nil && !localOrt(p)
}

func sProgrammName(p string) string {
	p = p[strings.LastIndexAny(p, `\/`)+1:]
	return strings.TrimSuffix(strings.ToLower(p), ".exe")
}

// Kennwörter für Praxisherz (Wörter dazu auch in core/php/T2medDatensicherung.php, Test)
var sOrtText = map[string]string{
	"pfad":         "Die Angabe ist kein vollständiger Pfad auf diesem Rechner.",
	"wurzel":       "Der Ordner der Sicherungen darf kein ganzes Laufwerk sein.",
	"ordner":       "Den Ordner der Sicherungen gibt es auf diesem Rechner nicht.",
	"verknuepfung": "Der Ordner oder das Leseprogramm ist nur eine Verknüpfung. Bitte den echten Ort eintragen.",
	"name":         "Das eingetragene Programm ist nicht das Leseprogramm von T2med (" + sLeseprogramm + ").",
	"netz":         "Das Leseprogramm liegt auf einem Netzlaufwerk. Es muss auf diesem Rechner selbst liegen.",
	"programm":     "Das Leseprogramm gibt es an diesem Ort nicht.",
	"rechte":       "Das Leseprogramm oder ein Ordner darüber gehört nicht root oder darf von anderen geändert werden. So wird es nicht benutzt.",
}

// ortPruefen: "" = in Ordnung, sonst ein Kennwort. web = was davon aus Praxisherz kommt; dafür gelten strengere Regeln als für die unterschriebene Datei.
func ortPruefen(ziel, web sOrt, datei string) string {
	for _, p := range []string{web.Ordner, web.Werkzeug} {
		if p != "" && (!pfadForm(p) || !filepath.IsAbs(p)) {
			return "pfad"
		}
	}
	if web.Ordner != "" && filepath.Dir(filepath.Clean(web.Ordner)) == filepath.Clean(web.Ordner) {
		return "wurzel"
	}
	if ziel.Ordner != "" {
		if st, err := os.Stat(ziel.Ordner); err != nil || !st.IsDir() {
			return "ordner"
		}
	}
	if n := sProgrammName(web.Werkzeug); web.Werkzeug != "" && n != sLeseprogramm && n != sProgrammName(datei) {
		return "name"
	}
	if web.Werkzeug != "" && imNetz(web.Werkzeug) {
		return "netz"
	}
	if ziel.Werkzeug != "" {
		if st, err := os.Stat(ziel.Werkzeug); err != nil || !st.Mode().IsRegular() {
			return "programm"
		}
	}
	if web.Ordner != "" && !ohneVerknuepfung(web.Ordner) || web.Werkzeug != "" && !ohneVerknuepfung(web.Werkzeug) {
		return "verknuepfung"
	}
	if ziel.Werkzeug != "" && !werkzeugErlaubt(ziel.Werkzeug) {
		return "rechte"
	}
	return ""
}

// ---- Was sich ändern würde ----

type sOrtStand struct {
	ist, ziel sOrt      // was jetzt gilt und was danach gälte
	web       sOrt      // was davon aus Praxisherz kommt
	datei     string    // Programm, das die unterschriebene Datei nennt oder das hier schon gilt: So darf es auch heißen
	wartet    bool      // Praxisherz möchte anderes, als hier zugestimmt ist
	fehler    string    // Kennwort: so geht es nicht
	bleibt    sFreigabe // zu speichern, wenn nur die Zuordnung eingespielt wird
	neu       sFreigabe // zu speichern, wenn auch den Angaben zugestimmt wird
}

// ortStand vergleicht für eine Zuordnung (eingespielt, geladen oder von Hand ausgewählt), was gilt und was Praxisherz eingetragen hat.
func ortStand(ordner string, z *sZuordnung) (s sOrtStand) {
	f, w := freigabeLaden(ordner), wunschLaden(ordner)
	var zeiten []string
	if da, _ := zuordnungLaden(ordner); da != nil {
		s.ist, zeiten = sOrt{da.Sicherung.Ordner, da.Sicherung.Werkzeug}, da.Sicherung.Zeiten
	}
	// Nennt eine neue Datei etwas nicht mehr, gilt weiter, was hier schon galt.
	halten := func(q sOrt, zeit int64) sFreigabe {
		n := sFreigabe{sOrt: q, Zeit: zeit}
		if z.Eigen.Ordner == "" && n.Ordner == "" {
			n.Ordner = s.ist.Ordner
		}
		if z.Eigen.Werkzeug == "" && n.Werkzeug == "" {
			n.Werkzeug = s.ist.Werkzeug
		}
		if len(z.EigenZeiten) == 0 {
			n.Zeiten = zeiten
		}
		n.Fest = n.Ordner != "" && (n.Ordner == f.Ordner && f.Fest || ohneVerknuepfung(n.Ordner))
		return n
	}
	voll := func(n sFreigabe) sOrt {
		return sOrt{erstes(n.Ordner, z.Eigen.Ordner), erstes(n.Werkzeug, z.Eigen.Werkzeug)}
	}
	s.bleibt = halten(f.sOrt, f.Zeit)
	s.neu, s.ziel = s.bleibt, voll(s.bleibt)
	if w == nil {
		return s
	}
	s.neu, s.web, s.datei = halten(w.sOrt, 0), w.sOrt, erstes(z.Eigen.Werkzeug, s.ist.Werkzeug)
	s.wartet = voll(s.neu) != s.ziel
	s.ziel = voll(s.neu)
	if s.wartet {
		s.fehler = s.pruefen()
	}
	return s
}

func (s *sOrtStand) pruefen() string { return ortPruefen(s.ziel, s.web, s.datei) }

// ---- Zustimmung: Zuordnung und Angaben zusammen, ein Fenster ----

// sVorschlag: was ein Administrator an diesem Rechner mit einem Ja übernimmt
type sVorschlag struct {
	ordner string
	paket  *sHPaket // vom Hersteller geladen; nil = von Hand oder nur Angaben
	roh    []byte   // Zuordnungsdatei; nil = nur Angaben
	z      *sZuordnung
	ort    sOrtStand
	mitOrt bool
	da     string // Prüfsumme der Zuordnung, die beim Anzeigen galt
}

func vorschlagMit(ordner string, roh []byte, z *sZuordnung) *sVorschlag {
	v := &sVorschlag{ordner: ordner, roh: roh, z: z, ort: ortStand(ordner, z)}
	v.da, _ = eingespielt(ordner)
	v.mitOrt = v.ort.wartet && v.ort.fehler == ""
	return v
}

// vorschlagBereit: nil, nil = es wartet nichts
func vorschlagBereit(ordner string) (*sVorschlag, error) {
	p, err := geladenBereit(ordner)
	if err != nil {
		return nil, err
	}
	if p != nil {
		v := vorschlagMit(ordner, p.roh, p.z)
		v.paket = p
		return v, nil
	}
	if z, err := zuordnungLaden(ordner); err == nil && z != nil {
		if v := vorschlagMit(ordner, nil, z); v.mitOrt {
			return v, nil
		}
	}
	return nil, nil
}

// offenText: Unter Windows darf das Leseprogramm auch dort liegen, wo Benutzer ändern dürfen; der Agent legt dann eine geschützte Kopie an. Kopiert wird, was jetzt da liegt.
func (v *sVorschlag) offenText() string {
	if v.ort.web.Werkzeug == "" || nurAdminAendert(v.ort.ziel.Werkzeug) {
		return ""
	}
	return "\nACHTUNG: Das Leseprogramm liegt an einem Ort, an dem auch Benutzer ohne Administratorrechte etwas ändern dürfen. Das ist nur in Ordnung, wenn es der Ordner von T2med ist. Der Agent benutzt danach eine geschützte Kopie.\n"
}

func (v *sVorschlag) text() string {
	t := ""
	if v.ablehnbar() {
		t = handText(v.paket)
	}
	if v.mitOrt {
		zeile := func(titel, alt, neu string) string {
			switch {
			case alt == neu:
				return titel + "\n   bleibt: " + erstes(neu, "noch nicht eingetragen") + "\n"
			case alt == "":
				return titel + "\n   neu: " + neu + "\n"
			}
			return titel + "\n   bisher: " + alt + "\n   neu: " + erstes(neu, "keine Angabe") + "\n"
		}
		t += "DATENSICHERUNG AUF DIESEM SERVER\n\nIn Praxisherz wurde eingetragen, was der Agent hier mit Systemrechten liest und startet:\n\n" +
			zeile("Ordner der Sicherungen", v.ort.ist.Ordner, v.ort.ziel.Ordner) + zeile("Leseprogramm", v.ort.ist.Werkzeug, v.ort.ziel.Werkzeug) +
			v.offenText() + "\nStimmen Sie nur zu, wenn Sie oder jemand aus Ihrer Praxis das selbst so eingetragen hat.\n"
		if v.roh != nil {
			t += "\n"
		}
	}
	switch {
	case v.paket != nil:
		return t + autoWarum(v.ordner, v.paket) + geladenText(v.ordner, v.paket)
	case v.roh != nil:
		return t + sWarnung(v.z)
	}
	return t
}

// uebernehmen speichert genau das, was gezeigt und bestätigt wurde.
func (v *sVorschlag) uebernehmen(jetzt time.Time) (text string, err error) {
	err = mitSperre(v.ordner, sSperreWarten, func() (err error) {
		if da, _ := eingespielt(v.ordner); da != v.da {
			return errors.New("Inzwischen hat sich die Zuordnung auf diesem Rechner geändert. Bitte noch einmal aufrufen und neu ansehen.")
		}
		text, err = v.speichern(jetzt)
		return err
	})
	return text, err
}

func (v *sVorschlag) speichern(jetzt time.Time) (string, error) {
	f := v.ort.bleibt
	if v.mitOrt {
		f = v.ort.neu
		f.Zeit = jetzt.Unix()
		if g := v.ort.pruefen(); g != "" { // noch einmal ansehen, gleich vor dem Speichern
			return "", errors.New(sOrtText[g])
		}
	}
	z := *v.z
	z.anwenden(f, wunschLaden(v.ordner))
	text, err := "", error(nil)
	switch {
	case v.paket != nil:
		p := *v.paket
		p.z = &z
		text, err = geladenEinspielen(v.ordner, &p, jetzt)
	case v.roh != nil: // hier am Rechner ausgewählt: Danach darf Praxisherz auch wieder hochgeladene anbieten
		if text, err = einspielen(v.ordner, v.roh, &z, jetzt); err == nil {
			_ = os.Remove(filepath.Join(v.ordner, sDateiAbgelehnt))
		}
	default:
		if err = werkzeugVorbereiten(v.ordner, z.Sicherung.Werkzeug); err == nil {
			text = "Die Angaben zur Datensicherung gelten jetzt." + sicherungText(&z, jetzt)
		}
	}
	if err != nil {
		return "", err
	}
	if err := freigabeSpeichern(v.ordner, f); err != nil {
		return "", err
	}
	if v.mitOrt {
		protokoll(v.ordner, "T2med-Sicherung: Ordner und Leseprogramm von einem Administrator bestätigt")
	}
	return text, nil
}

func freigabeSpeichern(ordner string, f sFreigabe) error {
	pfad := filepath.Join(ordner, sDateiFreigabe)
	if f.sOrt == (sOrt{}) && len(f.Zeiten) == 0 {
		if err := os.Remove(pfad); err != nil && !errors.Is(err, os.ErrNotExist) {
			return errors.New("Die alten Angaben zur Datensicherung ließen sich nicht entfernen. Bitte noch einmal versuchen.")
		}
		return nil
	}
	b, _ := json.Marshal(f)
	if schreibeGeheim(pfad, b) != nil || besitzerAdmin(pfad) != nil {
		_ = os.Remove(pfad)
		return errors.New("Die Angaben zur Datensicherung ließen sich nicht geschützt speichern. Bitte noch einmal versuchen.")
	}
	return nil
}

// sicherungText: was nach dem Zustimmen noch zu sagen ist
func sicherungText(z *sZuordnung, jetzt time.Time) string {
	if z.fehlt() {
		return "\n\nEs fehlt noch etwas, vorher liest der Agent nichts: In Praxisherz unter „Einrichtung → T2med → Zahlen aus T2med“ den Ordner der Sicherungen, das Leseprogramm und die Uhrzeiten eintragen."
	}
	if liste, err := sicherungenFinden(z, jetzt); err != nil {
		return "\n\nHinweis: " + err.Error()
	} else if len(liste) > 0 {
		return "\n\nDie letzte fertige Datensicherung ist vom " + liste[0].zeit.Format("02.01.2006, 15:04") + " Uhr."
	}
	return ""
}

// ---- Dienst ----

// sAngabenSoll: Feld „datensicherung“ in der Antwort auf /agent/abholen, nur für den T2med-Server
type sAngabenSoll struct {
	sWunsch
	Suchen string `json:"suchen"` // Marke: einmal suchen und das Ergebnis mit dieser Marke melden
}

// sAngaben: Stand für die Abfragen des Dienstes. Gerechnet wird daneben, damit ein langsamer Datenträger den Agent nicht aufhält.
type sAngaben struct {
	mu      sync.Mutex
	gefragt bool
	aus     bool // Wunsch schon zurückgenommen
	kennung string
	marke   string
	rechnet bool
	bericht map[string]any
	fund    *sFund
	sucht   string
	gesucht time.Time                 // Ende der letzten Suche: Auch ein übernommener Praxisserver lässt nicht dauernd suchen
	suchen  func(muster string) sFund // Tests
}

func (g *sAngaben) wartet() bool {
	g.mu.Lock()
	defer g.mu.Unlock()
	return g.gefragt && g.bericht["stand"] == "wartet"
}

func (a *Agent) angabenAngebot(d *sAngabenSoll) {
	g := &a.angaben
	g.mu.Lock()
	defer g.mu.Unlock()
	if d == nil { // ausgeschaltet: Was noch auf Zustimmung wartet, verfällt; Erlaubtes und die Uhrzeiten bleiben
		if w := wunschLaden(a.Ordner); !g.aus && w != nil {
			if f := freigabeLaden(a.Ordner); w.sOrt != f.sOrt {
				w.sOrt = f.sOrt
				g.schreiben(a.Ordner, *w)
			}
		}
		g.gefragt, g.aus, g.kennung, g.fund = false, true, "", nil
		return
	}
	if !a.ac.Gebunden || a.mtls == nil { // nur mit eigenem Zertifikat dieses Rechners
		return
	}
	g.gefragt, g.aus = true, false
	if _, err := os.Lstat(filepath.Join(a.Ordner, sDateiWunsch)); (err != nil || d.Kennung != g.kennung) && d.ok() && g.schreiben(a.Ordner, d.sWunsch) {
		g.kennung = d.Kennung
	}
	if d.Suchen == "" {
		g.fund = nil // angekommen
	} else if g.sucht == "" && time.Since(g.gesucht) >= sSuchPause && (g.fund == nil || g.fund.Marke != d.Suchen) && sMarkeRe.MatchString(d.Suchen) {
		g.sucht = d.Suchen
		suchen := g.suchen
		if suchen == nil {
			suchen = sicherungSuchen
		}
		go func(marke string) {
			muster := ""
			if p, _ := geladenBereit(a.Ordner); p != nil {
				muster = p.z.Sicherung.Muster
			} else if z, _ := zuordnungLaden(a.Ordner); z != nil {
				muster = z.Sicherung.Muster
			}
			f := suchen(muster)
			f.Marke = marke
			g.mu.Lock()
			g.fund, g.sucht, g.gesucht = &f, "", time.Now()
			g.mu.Unlock()
		}(d.Suchen)
	}
}

func (g *sAngaben) schreiben(ordner string, w sWunsch) bool {
	if w.Zeiten == nil {
		w.Zeiten = []string{}
	}
	b, _ := json.Marshal(w)
	pfad := filepath.Join(ordner, sDateiWunsch)
	if alt, err := dateiKlein(pfad, 16*1024); err == nil && string(alt) == string(b) {
		return true
	}
	if err := schreibeGeheim(pfad, b); err != nil {
		logError(ordner, errors.New("T2med-Sicherung: Angaben aus Praxisherz nicht gespeichert"))
		return false
	}
	return true
}

// melden: Feld „datensicherung“ in der Anfrage. Leer heißt: Dieser Agent kennt den Weg, wurde aber noch nicht gefragt.
func (g *sAngaben) melden(ordner string, jetzt time.Time) map[string]any {
	g.mu.Lock()
	defer g.mu.Unlock()
	m := map[string]any{}
	if !g.gefragt {
		return m
	}
	marke := strconv.FormatInt(jetzt.Unix()/int64(sSehen/time.Second), 36)
	dateien := []string{sDateiZuordnung, sDateiGeladen, sDateiFreigabe, sDateiWunsch}
	for _, l := range sLieferungen {
		dateien = append(dateien, filepath.Base(standDatei(ordner, l)))
	}
	for _, d := range dateien {
		marke += "|"
		if st, err := os.Lstat(filepath.Join(ordner, d)); err == nil {
			marke += strconv.FormatInt(st.ModTime().UnixNano(), 36)
		}
	}
	if marke != g.marke && !g.rechnet {
		g.marke, g.rechnet = marke, true
		go func() {
			b := angabenBericht(ordner)
			g.mu.Lock()
			if b["stand"] == "wartet" && g.bericht["stand"] != "wartet" {
				protokoll(ordner, "T2med-Sicherung: neue Angaben aus Praxisherz warten auf die Zustimmung eines Administrators")
			}
			g.bericht, g.rechnet = b, false
			g.mu.Unlock()
		}()
	}
	for k, v := range g.bericht {
		m[k] = v
	}
	if g.fund != nil {
		m["fund"] = g.fund
	}
	return m
}

// angabenBericht: was gilt, was wartet und was am Ort zu finden ist. An Praxisherz gehen nur Ordner, Programm, Uhrzeiten, Zahl und Zeit der Dateien.
func angabenBericht(ordner string) map[string]any {
	m := map[string]any{}
	if w := wunschLaden(ordner); w != nil {
		m["kennung"] = w.Kennung
	}
	z, _ := zuordnungLaden(ordner)
	basis := z
	if p, _ := geladenBereit(ordner); p != nil {
		basis = p.z
	}
	if basis == nil {
		m["stand"] = "zuordnung"
		return m
	}
	m["eigen"] = map[string]any{"ordner": basis.Eigen.Ordner, "werkzeug": basis.Eigen.Werkzeug, "zeiten": append([]string{}, basis.EigenZeiten...)}
	s := ortStand(ordner, basis)
	fehler := s.fehler
	programm := ""
	if z != nil {
		m["ordner"], m["werkzeug"], m["zeiten"] = z.Sicherung.Ordner, z.Sicherung.Werkzeug, append([]string{}, z.Sicherung.Zeiten...)
		m["seit"] = freigabeLaden(ordner).Zeit
		m["erlaubt"] = append([]string{}, z.Erlaubt...)
	}
	if !s.wartet && z != nil && !z.fehlt() {
		if fehler = ortPruefen(sOrt{Ordner: s.ziel.Ordner}, sOrt{}, ""); fehler == "" && !z.ordnerFest() {
			fehler = "verknuepfung"
		}
		if _, err := werkzeugFinden(ordner, z); err != nil {
			programm = "fehlt"
		} else {
			for _, l := range sLieferungen { // Das Leseprogramm selbst hat die Sicherung abgelehnt
				var st sStand
				if sJsonDatei(standDatei(ordner, l), &st) && st.Grund == sWerkzeug && st.Zuordnung == z.Kennung {
					programm = "alt"
				}
			}
		}
	}
	switch {
	case fehler != "":
		m["stand"], m["fehler"] = "fehler", fehler
	case s.wartet:
		m["stand"] = "wartet"
	case z == nil:
		m["stand"] = "zuordnung"
	case z.fehlt():
		m["stand"] = "fehlt"
	default:
		m["stand"] = "gilt"
	}
	if programm != "" {
		m["programm"] = programm
	}
	if s.ziel.Ordner != "" && fehler == "" {
		var liste []sDatei
		if s.wartet { // noch ohne Zustimmung: nur Namen und Zeiten, eng begrenzt
			bremse := neueBremse()
			bremse.prozesse = func() []string { return nil } // so wenig, dass es auch während einer Sicherung geht
			liste = (&sSucher{muster: strings.ToLower(basis.Sicherung.Muster), lokal: localOrt, tief: sOrdnerTief, bremse: bremse}).dateien(filepath.Clean(s.ziel.Ordner))
			slices.SortFunc(liste, func(a, b sDatei) int { return b.zeit.Compare(a.zeit) })
		} else {
			liste = sicherungenAlle(s.ziel.Ordner, basis.Sicherung.Muster)
		}
		m["zahl"] = len(liste)
		if len(liste) > 0 {
			m["neueste"] = liste[0].zeit.Unix()
		}
	}
	return m
}
