package main

// Zwei Schalter für den T2med-Server, beide ab Werk aus: Updates des Agents ohne Bestätigung einspielen, neue Zuordnungsdatei automatisch einspielen.
// Umschalten kann sie nur ein Administrator an diesem Rechner (Fenster am Symbol, Linux und macOS: sudo … --automatik). Praxisherz erfährt nur, wie sie stehen:
// Es gibt keine Nachricht des Servers, die sie ändert. Die Datei gilt nur, wenn allein Administratoren und das System sie ändern dürfen; fehlt sie oder ist sie
// unlesbar, sind beide aus. Von selbst eingespielt wird eine Zuordnung nur, wenn sie nichts erlaubt und nichts ändert, dem hier nicht schon jemand zugestimmt hat (autoGrund).

import (
	"bufio"
	"encoding/json"
	"errors"
	"fmt"
	"io"
	"os"
	"path/filepath"
	"strconv"
	"strings"
	"time"
)

const (
	sDateiAuto          = "sicherung-auto.json"
	automatikBefehlName = "--automatik"
	automatikTitel      = "Von selbst einspielen"
	automatikKnopf      = "Von selbst einspielen …"
)

// sSchalter: Nullwert = beide aus
type sSchalter struct {
	Agent     bool `json:"agent"`
	Zuordnung bool `json:"zuordnung"`
}

func (s sSchalter) text() string {
	switch {
	case s.Agent && s.Zuordnung:
		return "Agent und Zuordnung"
	case s.Agent:
		return "nur der Agent"
	case s.Zuordnung:
		return "nur die Zuordnung"
	}
	return "aus"
}

// schalterLaden: fehlt, unlesbar oder nicht von einem Administrator ⇒ beide aus
func schalterLaden(ordner string) sSchalter {
	pfad := filepath.Join(ordner, sDateiAuto)
	st, err := os.Lstat(pfad)
	if err != nil || !st.Mode().IsRegular() || !nurAdminAendert(pfad) {
		return sSchalter{}
	}
	var s sSchalter
	roh, err := dateiKlein(pfad, 1024)
	if err != nil || json.Unmarshal(roh, &s) != nil {
		return sSchalter{}
	}
	return s
}

func schalterSpeichern(ordner string, s sSchalter) error {
	b, _ := json.Marshal(s)
	if schreibeBestaetigt(ordner, sDateiAuto, b) != nil {
		return errors.New("Die Einstellung ließ sich nicht geschützt speichern. Bitte als Administrator ausführen.")
	}
	return nil
}

// schreibeBestaetigt: erst mit Schutz und richtigem Besitzer an ihren Platz. Misslingt etwas, bleibt die bisherige Datei, wie sie ist.
func schreibeBestaetigt(ordner, name string, inhalt []byte) error {
	vorab := filepath.Join(ordner, strings.TrimSuffix(name, ".json")+"-vorab.json")
	err := schreibeGeheim(vorab, inhalt)
	if err == nil {
		err = besitzerAdmin(vorab)
	}
	if err == nil {
		err = os.Rename(vorab, filepath.Join(ordner, name))
	}
	if err != nil {
		_ = os.Remove(vorab)
	}
	return err
}

// agentSelbst: Aktualisiert sich der Agent auf diesem Rechner ohne Bestätigung? Ohne Zuordnung immer, mit Zuordnung nur, wenn es hier jemand eingeschaltet hat.
func agentSelbst(ordner string) bool { return !zuordnungDa(ordner) || schalterLaden(ordner).Agent }

func dateiMarken(ordner string, namen ...string) string {
	t := ""
	for _, n := range namen {
		if st, err := os.Lstat(filepath.Join(ordner, n)); err == nil {
			t += strconv.FormatInt(st.ModTime().UnixNano(), 36) + "." + strconv.FormatInt(st.Size(), 36)
		}
		t += "|"
	}
	return t
}

// ---- Dienst ----

// schalterSehen: Stand für Anzeige und Meldung an Praxisherz; gelesen nur, wenn sich die Datei ändert. Entschieden wird immer mit schalterLaden.
func (a *Agent) schalterSehen() {
	marke := dateiMarken(a.Ordner, sDateiAuto, sDateiZuordnung)
	if marke == a.schalterMarke {
		return
	}
	a.schalterMarke = marke
	alt := a.schalter
	a.schalter = schalterLaden(a.Ordner)
	a.status.Automatik = nil
	if zuordnungDa(a.Ordner) {
		s := a.schalter
		a.status.Automatik = &s
	}
	if alt.Agent != a.schalter.Agent {
		a.stand = "" // Sollzustand neu holen: Eine wartende Fassung kommt jetzt von selbst oder muss wieder bestätigt werden.
	}
}

// Kennwörter für Praxisherz (Wörter dazu auch in core/php/T2medZuordnung.php, Test) → warum eine Zuordnung trotz Schalter auf Zustimmung wartet
var autoGruende = map[string]string{
	"hand":     "sie wurde von Hand hochgeladen und ist nicht vom Hersteller unterschrieben",
	"erste":    "es ist die erste auf diesem Rechner",
	"handalt":  "die bisherige wurde von Hand eingespielt",
	"aelter":   "sie ist nicht neuer als die eingespielte",
	"umfang":   "sie erlaubt mehr als die bisherige",
	"ort":      "sie nennt einen anderen Ordner oder ein anderes Leseprogramm",
	"unlesbar": "die bisherige ist nicht lesbar",
	"fehler":   "das Einspielen ist gescheitert",
}

// autoGrund: "" = darf von selbst eingespielt werden, sonst ein Kennwort. bleibt = Angaben dieses Servers, die mitgespeichert werden müssen, damit sich nichts ändert
func autoGrund(ordner string, p *sHPaket) (grund string, bleibt sFreigabe) {
	if p.Hand {
		return "hand", bleibt
	}
	if !zuordnungDa(ordner) {
		return "erste", bleibt
	}
	alt, err := zuordnungLaden(ordner)
	if err != nil || alt == nil {
		return "unlesbar", bleibt
	}
	switch _, nummer := eingespielt(ordner); {
	case nummer < 1:
		return "handalt", bleibt
	case p.Nummer <= nummer || p.Fassung < alt.Fassung:
		return "aelter", bleibt
	}
	for _, l := range p.z.Erlaubt {
		if !alt.darf(l) {
			return "umfang", bleibt
		}
	}
	if p.z.dmp2Da() && !alt.dmp2Da() { // dafür steht im Wortlaut der Zustimmung ein eigener Satz
		return "umfang", bleibt
	}
	// Was in Praxisherz eingetragen ist und hier noch auf Zustimmung wartet, bleibt draußen und wartet weiter.
	bleibt = ortStand(ordner, p.z).bleibt
	neu := *p.z
	neu.anwenden(bleibt, nil)
	if neu.Sicherung.Ordner != alt.Sicherung.Ordner || neu.Sicherung.Werkzeug != alt.Sicherung.Werkzeug {
		return "ort", bleibt
	}
	return "", bleibt
}

// autoEinspielen schreibt nur Dateien. Das Leseprogramm bleibt, wie es ist: Eine neue Kopie davon macht der Agent nie, ohne dass hier jemand zustimmt.
func autoEinspielen(ordner string, p *sHPaket, bleibt sFreigabe) error {
	vorher, _ := json.Marshal(freigabeLaden(ordner))
	if f, _ := json.Marshal(bleibt); string(f) != string(vorher) && (bleibt.sOrt != (sOrt{}) || len(bleibt.Zeiten) > 0) {
		if schreibeBestaetigt(ordner, sDateiFreigabe, f) != nil {
			return errors.New("Angaben dieses Servers nicht gespeichert")
		}
	}
	err := mitNummer(ordner, p, func() error {
		if schreibeBestaetigt(ordner, sDateiZuordnung, p.roh) != nil {
			return errors.New("Zuordnung nicht geschützt gespeichert")
		}
		return nil
	})
	if err != nil {
		return err
	}
	_ = os.Remove(filepath.Join(ordner, sDateiGeladen))
	return nil
}

// zuordnungAutomatisch: Schalter 2. Spielt die bereitliegende Zuordnung ein oder merkt sich, warum sie doch auf Zustimmung wartet.
func (a *Agent) zuordnungAutomatisch(jetzt time.Time) {
	g := &a.geladen
	p := g.bereit
	if p == nil || !schalterLaden(a.Ordner).Zuordnung {
		g.auto, g.autoMarke = "", ""
		return
	}
	marke := g.marke + dateiMarken(a.Ordner, sDateiFreigabe) + p.Pruef
	if g.autoMarke == marke && (g.auto != "fehler" || jetzt.Sub(g.autoZeit) < sGeladenPause) {
		return
	}
	// Geprüft und geschrieben wird unter der Sperre: Was ein Administrator inzwischen entfernt, ausgeschaltet oder zugestimmt hat, zählt schon.
	grund, vorher := "", 0
	err := mitSperre(a.Ordner, 0, func() error {
		if da, _ := geladenBereit(a.Ordner); da == nil || da.Pruef != p.Pruef || !schalterLaden(a.Ordner).Zuordnung {
			return errSperre // hat sich gerade geändert: beim nächsten Mal neu ansehen
		}
		_, vorher = eingespielt(a.Ordner)
		var bleibt sFreigabe
		if grund, bleibt = autoGrund(a.Ordner, p); grund == "" {
			return autoEinspielen(a.Ordner, p, bleibt)
		}
		return nil
	})
	if errors.Is(err, errSperre) {
		return
	}
	if grund == "" {
		if err != nil {
			protokoll(a.Ordner, "T2med-Sicherung: Zuordnung Nr. %d ließ sich nicht von selbst einspielen: %s", p.Nummer, err)
			grund, g.autoZeit = "fehler", jetzt
			g.auffrischen(a.Ordner) // die Nummerndatei ist neu geschrieben; ohne das gälte der Fehlschlag als Änderung und die Pause nicht
			marke = g.marke + dateiMarken(a.Ordner, sDateiFreigabe) + p.Pruef
		} else {
			protokoll(a.Ordner, "T2med-Sicherung: Zuordnung Nr. %d (Fassung %s) von selbst eingespielt, vorher Nr. %d. So an diesem Rechner eingeschaltet.", p.Nummer, p.Fassung, vorher)
			g.auto, g.autoMarke, g.fehler, g.wollte = "", "", "", ""
			g.auffrischen(a.Ordner)
			a.status.Zuordnung = ""
			return
		}
	} else {
		protokoll(a.Ordner, "T2med-Sicherung: Zuordnung (Fassung %s) wartet auf die Zustimmung eines Administrators: %s", p.Fassung, autoGruende[grund])
	}
	g.auto, g.autoMarke = grund, marke
}

// ---- Anzeige ----

func automatikZeile(s *sSchalter) []Zeile {
	if s == nil {
		return nil
	}
	return []Zeile{{automatikTitel, s.text(), Grau}}
}

// autoWarum: im Fenster der Zustimmung, wenn der Schalter an ist und die Datei trotzdem fragt
func autoWarum(ordner string, p *sHPaket) string {
	if p == nil || !schalterLaden(ordner).Zuordnung {
		return ""
	}
	if g, _ := autoGrund(ordner, p); g != "" {
		return "Neue Zuordnungen kommen hier sonst von selbst. Diese wartet auf Ihre Zustimmung: " + strings.ToUpper(autoGruende[g][:1]) + autoGruende[g][1:] + ".\n\n"
	}
	return ""
}

// ---- Umschalten an diesem Rechner ----

type sSchalterFrage struct {
	titel, an, aus string // Überschrift, Text vor dem Einschalten, Text solange er an ist
	wert           func(*sSchalter) *bool
}

var sSchalterFragen = []sSchalterFrage{
	{"UPDATES DES AGENTS OHNE BESTÄTIGUNG EINSPIELEN",
		"Dieser Rechner bekommt dann jede Version, die Ihr Praxisherz-Server anbietet, und startet sie mit Systemrechten. Wer den Praxisherz-Server übernimmt, könnte damit auch hier Programme ausführen.",
		"Neue Versionen vom Praxisherz-Server spielt der Agent hier selbst ein.",
		func(s *sSchalter) *bool { return &s.Agent }},
	{"NEUE ZUORDNUNGSDATEI AUTOMATISCH EINSPIELEN",
		"Der Agent übernimmt dann neue Zuordnungen, die der Hersteller von Praxisherz unterschrieben hat, ohne dass sie hier jemand ansieht. Sie bestimmen, welche Daten er aus der Datensicherung liest und an Praxisherz schickt. Wer den Schlüssel des Herstellers missbraucht, könnte das ändern. Sie werden weiter gefragt, wenn eine Datei von Hand hochgeladen wurde, mehr erlaubt als bisher oder den Ordner oder das Leseprogramm ändert.",
		"Neue Zuordnungen mit Unterschrift des Herstellers spielt der Agent hier selbst ein.",
		func(s *sSchalter) *bool { return &s.Zuordnung }},
}

// automatikDialog geht beide Schalter durch. frage liefert true, wenn umgeschaltet werden soll.
func automatikDialog(ordner string, frage func(text string, an bool) bool) (string, error) {
	if !zuordnungDa(ordner) {
		return "", errors.New("Auf diesem Rechner ist keine Zuordnung eingespielt. Der Agent aktualisiert sich hier schon von selbst, es gibt nichts umzuschalten.")
	}
	s := schalterLaden(ordner)
	vorher := s
	for _, f := range sSchalterFragen {
		w := f.wert(&s)
		text := f.titel + "\n\nJetzt: "
		if *w {
			text += "an. " + f.aus
		} else {
			text += "aus. Der Agent fragt jedes Mal hier nach.\n\n" + f.an
		}
		if frage(text, *w) {
			*w = !*w
		}
	}
	if s != vorher {
		err := mitSperre(ordner, sSperreWarten, func() error {
			if !zuordnungDa(ordner) { // sonst stünden die Schalter schon auf „an“, wenn später eine neue eingespielt wird
				return errors.New("Die Zuordnung wurde inzwischen entfernt. Es gibt nichts mehr umzuschalten.")
			}
			return schalterSpeichern(ordner, s)
		})
		if err != nil {
			return "", err
		}
		protokoll(ordner, "Von selbst einspielen: Agent %s, Zuordnung %s. Von einem Administrator an diesem Rechner eingestellt.", anAus(s.Agent), anAus(s.Zuordnung))
	}
	return "Updates des Agents ohne Bestätigung: " + anAus(s.Agent) + "\nNeue Zuordnungsdatei automatisch: " + anAus(s.Zuordnung), nil
}

func anAus(an bool) string {
	if an {
		return "an"
	}
	return "aus"
}

// automatikText: Umschalten im Terminal (Linux, macOS). Nur ein ausgeschriebenes „ja“ schaltet um.
func automatikText(ordner string, ein io.Reader, aus io.Writer) int {
	zeilen := bufio.NewReader(ein)
	text, err := automatikDialog(ordner, func(t string, an bool) bool {
		fmt.Fprintf(aus, "%s\n\n%s? Bitte „ja“ eingeben, alles andere = bleibt so: ", t, map[bool]string{true: "Ausschalten", false: "Einschalten"}[an])
		z, _ := zeilen.ReadString('\n')
		fmt.Fprintln(aus)
		return strings.EqualFold(strings.TrimSpace(z), "ja")
	})
	if err != nil {
		fmt.Fprintln(aus, err)
		return 1
	}
	fmt.Fprintln(aus, text)
	return 0
}

// terminalBefehl: so ruft man das Programm im Terminal auf
func terminalBefehl(system, befehl string) string {
	if system == "darwin" {
		return "sudo '/Library/Application Support/Praxisherz/praxisherz-starter' " + befehl
	}
	return "sudo /opt/praxisherz-agent/praxisherz-starter " + befehl
}
