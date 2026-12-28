package main

// Zuordnung vom Hersteller: Praxisherz lädt sie vom Lizenzserver und gibt das unterschriebene Paket an den Agent auf dem T2med-Server weiter (docs/LIZENZ.md).
// Der Agent prüft die Unterschrift selbst, mit dem Schlüssel des Herstellers aus diesem Programm. Ein übernommener Praxisserver kann ihm deshalb nichts
// als unterschrieben unterschieben. Das Paket liegt danach nur bereit: Eingespielt wird es erst, wenn ein Administrator an diesem Rechner zustimmt (--sicherung-einrichten).
// Bis dahin liest der Agent mit der bisherigen Zuordnung weiter.

import (
	"crypto/ed25519"
	"crypto/sha256"
	"crypto/x509"
	"embed"
	"encoding/base64"
	"encoding/hex"
	"encoding/json"
	"encoding/pem"
	"errors"
	"io"
	"net/http"
	"os"
	"path/filepath"
	"runtime"
	"strconv"
	"strings"
	"time"
)

const (
	sDateiGeladen  = "sicherung-geladen.json" // Paket, wie es der Lizenzserver unterschrieben hat
	sDateiNummer   = "sicherung-nummer.json"  // Nummer der eingespielten Zuordnung
	sGeladenFormat = "praxisherz-zuordnung-1"
	sGeladenZweck  = "t2med-zahlen"
	sGeladenMax    = 1 << 20
	sZeileTitel    = "Zuordnung"
)

// sGeladenPause: nach einem Fehlschlag frühestens dann wieder holen
var sGeladenPause = 10 * time.Minute

// Öffentliche Schlüssel des Lizenzservers, dieselben wie installer/lizenz/keys (Test)
//
//go:embed schluessel/*.pem
var sSchluesselDateien embed.FS

var sHersteller = herstellerSchluessel() // Tests setzen einen eigenen

func herstellerSchluessel() []ed25519.PublicKey {
	var out []ed25519.PublicKey
	dateien, _ := sSchluesselDateien.ReadDir("schluessel")
	for _, d := range dateien {
		roh, _ := sSchluesselDateien.ReadFile("schluessel/" + d.Name())
		if b, _ := pem.Decode(roh); b != nil {
			if k, err := x509.ParsePKIXPublicKey(b.Bytes); err == nil {
				if e, ok := k.(ed25519.PublicKey); ok {
					out = append(out, e)
				}
			}
		}
	}
	return out
}

var (
	errPaketUnterschrift = errors.New("Die Unterschrift des Herstellers passt nicht. Die geladene Zuordnung wird nicht benutzt.")
	errPaketAufbau       = errors.New("Diese Zuordnung kann der Agent nicht lesen. Meist ist er zu alt. Bitte zuerst den Agent auf diesem Rechner aktualisieren.")
)

// sHPaket ist ein geprüftes Paket: die Datei Byte für Byte und was sie erlaubt.
type sHPaket struct {
	Hand    bool // nicht unterschrieben, von Hand hochgeladen (sicherung_hand.go); setzt nur paketOeffnen
	Nummer  int
	Fassung string
	Pruef   string
	roh     []byte
	z       *sZuordnung
}

// paketOeffnen entscheidet allein, was als unterschrieben gilt: Sie prüft zuerst die Unterschrift über genau diesen Text, dann Zweck, Prüfsumme und Aufbau.
func paketOeffnen(roh []byte) (*sHPaket, error) {
	var h struct{ Daten, Signatur, Format, Inhalt string }
	if json.Unmarshal(roh, &h) != nil {
		return nil, errPaketUnterschrift
	}
	if h.Format == sHandFormat && h.Daten == "" && h.Signatur == "" {
		return handOeffnen(h.Inhalt)
	}
	daten, e1 := base64.StdEncoding.DecodeString(h.Daten)
	sig, e2 := base64.StdEncoding.DecodeString(h.Signatur)
	if e1 != nil || e2 != nil || len(sig) != ed25519.SignatureSize {
		return nil, errPaketUnterschrift
	}
	gut := false
	for _, k := range sHersteller {
		gut = gut || ed25519.Verify(k, daten, sig)
	}
	var p struct {
		Format, Zweck, Fassung, Pruef, Inhalt string
		Nummer                                int
	}
	// Derselbe Schlüssel unterschreibt auch andere Antworten: Nur dieses Format und dieser Zweck zählen.
	if !gut || json.Unmarshal(daten, &p) != nil || p.Format != sGeladenFormat || p.Zweck != sGeladenZweck {
		return nil, errPaketUnterschrift
	}
	inhalt, err := base64.StdEncoding.DecodeString(p.Inhalt)
	if err != nil || p.Nummer < 1 || len(inhalt) > zuordnungMax || pruefVoll(inhalt) != p.Pruef {
		return nil, errPaketAufbau
	}
	z, err := zuordnungLesen(inhalt)
	if err != nil || z.Fassung != p.Fassung {
		return nil, errPaketAufbau
	}
	return &sHPaket{Nummer: p.Nummer, Fassung: p.Fassung, Pruef: p.Pruef, roh: inhalt, z: z}, nil
}

func pruefVoll(b []byte) string { s := sha256.Sum256(b); return hex.EncodeToString(s[:]) }

// eingespielt: Prüfsumme und Nummer der eingespielten Zuordnung; Nummer 0 = keine oder von Hand eingespielt
func eingespielt(ordner string) (string, int) {
	roh, err := dateiKlein(filepath.Join(ordner, sDateiZuordnung), zuordnungMax)
	if err != nil {
		return "", 0
	}
	pruef := pruefVoll(roh)
	var n sNummer
	if !sJsonDatei(filepath.Join(ordner, sDateiNummer), &n) {
		return pruef, 0
	}
	switch {
	case n.Pruef == pruef:
		return pruef, n.Nummer
	case n.Vorher != nil && n.Vorher.Pruef == pruef: // das Einspielen brach nach dem Merken ab: Es gilt noch die bisherige
		return pruef, n.Vorher.Nummer
	}
	return pruef, 0
}

type sNummer struct {
	Nummer int      `json:"nummer"`
	Pruef  string   `json:"pruef"`
	Vorher *sNummer `json:"vorher,omitempty"`
}

// mitNummer merkt sich die Nummer, bevor tausche die Zuordnung austauscht, und die bisherige dazu: Bricht es dazwischen ab, stimmt die Nummer trotzdem.
func mitNummer(ordner string, p *sHPaket, tausche func() error) error {
	pfad := filepath.Join(ordner, sDateiNummer)
	neu := sNummer{Nummer: p.Nummer, Pruef: p.Pruef}
	merken := neu
	if pruef, nummer := eingespielt(ordner); nummer > 0 && pruef != p.Pruef {
		merken.Vorher = &sNummer{Nummer: nummer, Pruef: pruef}
	}
	b, _ := json.Marshal(merken)
	if schreibeGeheim(pfad, b) != nil {
		return errors.New("Die Nummer der Zuordnung ließ sich nicht geschützt speichern. Bitte als Administrator ausführen.")
	}
	if err := tausche(); err != nil {
		return err
	}
	if merken.Vorher != nil { // die bisherige zählt nicht mehr, auch nicht, wenn sie später jemand von Hand zurückholt
		b, _ = json.Marshal(neu)
		_ = schreibeGeheim(pfad, b)
	}
	return nil
}

// geladenBereit: das Paket, das auf Zustimmung wartet; nil, nil = keins (oder schon eingespielt)
func geladenBereit(ordner string) (*sHPaket, error) {
	roh, err := dateiKlein(filepath.Join(ordner, sDateiGeladen), sGeladenMax)
	if errors.Is(err, os.ErrNotExist) {
		return nil, nil
	}
	if err != nil {
		return nil, errors.New("Die geladene Zuordnung ist nicht lesbar. Bitte als Administrator ausführen.")
	}
	p, err := paketOeffnen(roh)
	if err != nil {
		return nil, err
	}
	if da, _ := eingespielt(ordner); da == p.Pruef {
		return nil, nil
	}
	if p.Hand {
		if g := abgelehntLaden(ordner).grund(p.Pruef, time.Now()); g == "abgelehnt" || g == "gesperrt" { // die Pause hält schon der Dienst ein
			return nil, nil
		}
	}
	return p, nil
}

// ---- Dienst ----

// sZuordnungAngabe: Feld „zuordnung“ in der Antwort auf /agent/abholen
type sZuordnungAngabe struct {
	Pfad   string `json:"pfad"`
	Nummer int    `json:"nummer"`
	Pruef  string `json:"pruef"`
	Hand   bool   `json:"hand"` // Praxisherz sagt: von Hand hochgeladen. Nur eine Ankündigung, entscheiden tut paketOeffnen.
}

// sGeladen merkt sich den Stand auf der Platte, damit nicht jede Abfrage Dateien liest und Unterschriften prüft.
type sGeladen struct {
	marke     string // Zeit und Größe der Dateien
	pruef     string
	nummer    int
	bereit    *sHPaket
	nein      sAbgelehnt
	fehler    string // '' | unterschrift | aufbau | abgelehnt | pause | gesperrt
	versuch   time.Time
	wollte    string
	auto      string // Schalter 2 ist an und trotzdem wartet sie: Kennwort aus autoGruende
	autoMarke string
	autoZeit  time.Time // letztes gescheitertes Einspielen
	gesagt    string    // zuletzt protokollierter Grund mit Prüfsumme: nicht alle zehn Minuten dieselbe Zeile
}

func (g *sGeladen) auffrischen(ordner string) {
	marke := dateiMarken(ordner, sDateiZuordnung, sDateiNummer, sDateiGeladen, sDateiAbgelehnt)
	if marke == g.marke {
		return
	}
	g.marke = marke
	g.pruef, g.nummer = eingespielt(ordner)
	g.nein = abgelehntLaden(ordner)
	g.bereit, _ = geladenBereit(ordner)
}

// melden: Feld „zuordnung“ in der Anfrage. Dass es da ist, sagt Praxisherz, dass dieser Agent den Weg kennt; „hand“ ebenso für hochgeladene Dateien.
func (g *sGeladen) melden(ordner string) map[string]any {
	g.auffrischen(ordner)
	m := map[string]any{"pruef": g.pruef, "nummer": g.nummer, "bereit": 0, "hand": true}
	if g.bereit != nil {
		m["bereit"], m["bereit_pruef"] = g.bereit.Nummer, g.bereit.Pruef
	}
	if g.fehler != "" {
		m["fehler"] = g.fehler
	}
	if g.auto != "" && g.bereit != nil {
		m["auto_grund"] = g.auto
	}
	return m
}

// angebot: Praxisherz nennt die geladene Zuordnung (nil = keine für diesen Rechner). Geholt wird sie nur über die an das eigene Zertifikat gebundene Verbindung.
func (a *Agent) zuordnungAngebot(z *sZuordnungAngabe, jetzt time.Time) {
	g, geladen := &a.geladen, filepath.Join(a.Ordner, sDateiGeladen)
	g.auffrischen(a.Ordner)
	defer func() {
		g.auffrischen(a.Ordner)
		a.status.Zuordnung = ""
		if g.bereit != nil {
			a.status.Zuordnung = g.bereit.Fassung
		}
	}()
	if z == nil || z.Pruef == g.pruef { // zurückgezogen, ausgeschaltet oder schon eingespielt
		g.fehler, g.wollte = "", ""
		_ = os.Remove(geladen)
		return
	}
	if z.Hand {
		if nein := g.nein.grund(z.Pruef, jetzt); nein != "" {
			g.fehler, g.wollte = nein, ""
			_ = os.Remove(geladen)
			return
		}
	}
	if g.bereit != nil && g.bereit.Pruef == z.Pruef && g.bereit.Nummer == z.Nummer && g.bereit.Hand == z.Hand {
		g.fehler = ""
		return
	}
	if g.bereit != nil && g.bereit.Hand { // gilt in Praxisherz nicht mehr: nicht weiter zur Zustimmung anbieten, auch wenn das Holen der neuen scheitert
		_ = os.Remove(geladen)
	}
	wollte := z.Pruef
	if z.Hand { // dieselbe Datei, danach vom Hersteller geladen: gleich holen, nicht erst nach der Pause
		wollte += " hand"
	}
	if g.wollte != wollte { // galt einer anderen Datei; für dieselbe bleibt der Grund auch während der Pause stehen (agent_neu.go braucht „aufbau“)
		g.fehler = ""
	}
	if !a.ac.Gebunden || a.mtls == nil || !pathRe.MatchString(z.Pfad) || strings.Contains(z.Pfad, "..") {
		return
	}
	if g.wollte == wollte && jetzt.Sub(g.versuch) < sGeladenPause || z.Hand && jetzt.Sub(g.versuch) < sHandHolen {
		return
	}
	g.wollte, g.versuch = wollte, jetzt
	adresse, client := a.verbindung()
	roh, err := paketHolen(client, adresse+z.Pfad, a.ac.Token)
	if err != nil {
		protokoll(a.Ordner, "T2med-Sicherung: Zuordnung nicht geholt: %s", kuerzen(err.Error(), 160))
		return
	}
	g.fehler = ""
	p, err := paketOeffnen(roh)
	if err == nil && (p.Pruef != z.Pruef || p.Nummer != z.Nummer || p.Hand != z.Hand) {
		return // in der Zwischenzeit eine andere geladen: beim nächsten Mal
	}
	if err != nil {
		g.fehler = map[bool]string{true: "unterschrift", false: "aufbau"}[errors.Is(err, errPaketUnterschrift)]
		text := err.Error()
		if g.fehler == "aufbau" {
			text = a.aufbauText()
		}
		if g.gesagt != text+z.Pruef {
			g.gesagt = text + z.Pruef
			protokoll(a.Ordner, "T2med-Sicherung: Zuordnung abgelehnt: %s", text)
		}
		return
	}
	if err := schreibeGeheim(geladen, roh); err != nil {
		protokoll(a.Ordner, "T2med-Sicherung: Zuordnung ließ sich nicht ablegen: %s", kuerzen(err.Error(), 160))
		return
	}
	if p.Hand {
		protokoll(a.Ordner, "T2med-Sicherung: von Hand hochgeladene Zuordnung %s geholt (Fassung %s, nicht unterschrieben), wartet auf die Zustimmung eines Administrators", p.Pruef[:16], p.Fassung)
		return
	}
	wartet := ", wartet auf die Zustimmung eines Administrators"
	if schalterLaden(a.Ordner).Zuordnung { // wie es weitergeht, schreibt gleich zuordnungAutomatisch
		wartet = ""
	}
	protokoll(a.Ordner, "T2med-Sicherung: Zuordnung geladen (Fassung %s, Nr. %d)%s", p.Fassung, p.Nummer, wartet)
}

func paketHolen(client *http.Client, adresse, token string) ([]byte, error) {
	req, err := http.NewRequest(http.MethodPost, adresse, strings.NewReader("{}"))
	if err != nil {
		return nil, err
	}
	req.Header.Set("Content-Type", "application/json")
	req.Header.Set("Authorization", "Bearer "+token)
	resp, err := client.Do(req)
	if err != nil {
		return nil, errors.New("der Server ist nicht erreichbar")
	}
	defer resp.Body.Close()
	if resp.StatusCode != http.StatusOK {
		return nil, errors.New("Antwort " + strconv.Itoa(resp.StatusCode))
	}
	roh, err := io.ReadAll(io.LimitReader(resp.Body, sGeladenMax+1))
	if err == nil && len(roh) > sGeladenMax {
		err = errors.New("Paket zu groß")
	}
	return roh, err
}

// zuordnungZeile: Zeile im Fenster am Symbol; nil = nichts zu tun
func zuordnungZeile(fassung, system string) []Zeile {
	if fassung == "" {
		return nil
	}
	if system == "windows" {
		return []Zeile{{sZeileTitel, "bereit – hier klicken", Gelb}}
	}
	return []Zeile{{sZeileTitel, "bereit – im Terminal: " + terminalBefehl(system, "--sicherung-einrichten"), Gelb}}
}

func zuordnungZeilen(s Status) []Zeile { return zuordnungZeile(s.Zuordnung, runtime.GOOS) }

// ---- Zustimmung am T2med-Server ----

var sErlaubtWort = map[string]string{"summen": "Summen", "verzeichnis": "Patientenverzeichnis", "hinweise": "Hinweise je Patient", "rechnungen": "Rechnungen"}

func fassungText(fassung string) string {
	if t, err := time.Parse("2006-01-02", fassung); err == nil {
		return t.Format("02.01.2006")
	}
	return fassung
}

// geladenText: was die geladene Zuordnung ist, was sie ersetzt und was sie erlaubt
func geladenText(ordner string, p *sHPaket) string {
	t := ""
	if !p.Hand { // sonst steht handText schon ganz oben
		t = "Praxisherz hat eine Zuordnung für diesen T2med-Server geladen: Fassung " + fassungText(p.Fassung) + " (Nr. " + strconv.Itoa(p.Nummer) + "). Die Unterschrift des Herstellers stimmt.\n"
	}
	pruef, nummer := eingespielt(ordner)
	if pruef != "" {
		alt, _ := zuordnungLaden(ordner)
		if alt == nil {
			t += "\nSie ersetzt die bisherige.\n"
		} else {
			if !p.Hand && p.Nummer < nummer || p.Fassung < alt.Fassung {
				t += "\nACHTUNG: Sie ist ÄLTER als die eingespielte (Fassung " + fassungText(alt.Fassung) + "). Stimmen Sie nur zu, wenn der Hersteller Ihnen das gesagt hat.\n"
			} else {
				t += "\nSie ersetzt die bisherige (Fassung " + fassungText(alt.Fassung) + ").\n"
			}
			if p.Hand && nummer > 0 {
				t += "Die bisherige ist vom Hersteller unterschrieben, diese hier nicht.\n"
			}
			var neu []string
			for _, l := range p.z.Erlaubt {
				if !alt.darf(l) {
					neu = append(neu, sErlaubtWort[l])
				}
			}
			if len(neu) > 0 {
				t += "Neu erlaubt sie: " + strings.Join(neu, ", ") + ".\n"
			}
		}
	}
	return strings.TrimPrefix(t+"\n"+sWarnung(p.z), "\n")
}

// geladenEinspielen: genau das Paket, das gezeigt und bestätigt wurde
func geladenEinspielen(ordner string, p *sHPaket, jetzt time.Time) (string, error) {
	text := ""
	tausche := func() (err error) { text, err = einspielen(ordner, p.roh, p.z, jetzt); return err }
	err := error(nil)
	if p.Hand {
		err = tausche()
	} else {
		err = mitNummer(ordner, p, tausche)
	}
	if err != nil {
		return "", err
	}
	if p.Hand { // ohne Nummer: gilt überall als von Hand eingespielt
		_ = os.Remove(filepath.Join(ordner, sDateiNummer))
		protokoll(ordner, "T2med-Sicherung: eingespielt wurde eine von Hand hochgeladene Zuordnung, nicht vom Hersteller unterschrieben")
	}
	_ = os.Remove(filepath.Join(ordner, sDateiGeladen))
	return text, nil
}

// sDateiHinweis: vor der Dateiauswahl, wenn nichts geladen ist
const sDateiHinweis = `Auf diesem Server wartet gerade keine geladene Zuordnung.

Der übliche Weg: In Praxisherz als Admin „Einrichtung → T2med → Zahlen aus T2med“ öffnen und auf „Zuordnung laden“ klicken. Der Agent holt sie in etwa einer Minute hierher. Haben Sie die Zuordnungsdatei selbst, können Sie sie dort auch hochladen. Dann rufen Sie das hier noch einmal auf.

Nur als Ersatz: Sie haben vom Hersteller von Praxisherz eine Zuordnungsdatei bekommen (Endung .json). Es ist keine Datei aus T2med.`
