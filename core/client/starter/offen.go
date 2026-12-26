package main

// Fenster „Offene Ziffern“ (Modul Auswertung, Aktion auswertung-offen): Klick in T2med auf das GDT-Gerät bzw. den Eintrag „Offene Ziffern“, dann
// erscheint rechts unten an genau diesem PC eine Karte mit den Fragen zu diesem Patienten, ohne Browser.
//
// Weg: Das Programm am Symbol nimmt die Auftragsdatei (gdt.go) bzw. den Aufruf praxisherz:// (main.go) und gibt ihn über den lokalen Kanal
// (dienst_telefon.go) an den Dienst. Nur der Dienst fragt den Server, am Zertifikats-Port: Dort steht fest, welcher PC fragt, und der Server
// antwortet nur, wenn an diesem PC eine Person mit dem Recht angemeldet ist. Der Starter-Schlüssel, den alle PCs haben, genügt nicht.
//
// Datenschutz: Der Inhalt steht nur im Speicher des Dienstes und nie im Protokoll. In offen.json steht nur eine zufällige Kennung („es gibt etwas“);
// den Inhalt bekommt über den Kanal allein die Person, die am Bildschirm sitzt. Er verschwindet nach 60 Sekunden, bei Sperren, Sichtschutz,
// Abmeldung in Praxisherz, einer anderen Person am Bildschirm und beim nächsten Aufruf aus T2med.

import (
	"bytes"
	"context"
	"crypto/rand"
	"encoding/base64"
	"encoding/hex"
	"encoding/json"
	"errors"
	"fmt"
	"io"
	"math"
	"net/http"
	"os"
	"path/filepath"
	"regexp"
	"strings"
	"sync"
	"time"
	"unicode/utf8"
)

// OffenDauer: so lange steht das Fenster höchstens. OffenTakt: so oft sieht der Dienst nach. OffenNoch: so oft fragt er, ob noch dieselbe Person angemeldet ist.
var OffenDauer, OffenTakt, OffenNoch = 60 * time.Second, time.Second, 4 * time.Second

// OffenAlt: Eine ältere Auftragsdatei gehört zu einem Klick von vorhin (PC gesperrt, Symbol lief nicht) und wird nur weggeräumt.
const OffenAlt = 60 * time.Second

const (
	offenWeite   = 340
	offenZeilen  = 12
	offenAntwort = 64 << 10
)

var (
	offenPfadRe    = regexp.MustCompile(`^/[a-z0-9-]{1,40}(/[a-z0-9-]{1,40}){0,3}(\?[a-z0-9=&-]{1,200})?(#[a-z0-9-]{1,40})?$`)
	offenPersonRe  = regexp.MustCompile(`^[0-9a-f]{16}$`)
	offenKennungRe = regexp.MustCompile(`^[0-9a-f]{16}$`)
)

// OffenZeile: eine Frage. Art bestimmt die Farbe der Marke.
type OffenZeile struct {
	Art    string `json:"art"` // potenzial | nachtrag | pruefen | gestrichen
	Marke  string `json:"marke"`
	Ziffer string `json:"ziffer"`
	Text   string `json:"text"`
}

type OffenAbschnitt struct {
	Titel  string       `json:"titel"`
	Zeilen []OffenZeile `json:"zeilen"`
}

// OffenFenster: Antwort des Moduls. Ohne Patient (niemand angemeldet, Nummer unbekannt …) stehen nur Titel und Hinweis darin.
type OffenFenster struct {
	Patient    bool             `json:"patient"`
	Titel      string           `json:"titel"`
	Unter      string           `json:"unter"`
	Hinweis    string           `json:"hinweis"`
	Stand      string           `json:"stand"`
	Abschnitte []OffenAbschnitt `json:"abschnitte"`
	Oeffnen    string           `json:"oeffnen"` // Pfade auf dem Server
	Aufgabe    string           `json:"aufgabe"`
	Person     string           `json:"person"` // Kennung der Anmeldung für „noch“
}

// saubern: Was nicht passt, fällt weg; ohne Titel gibt es kein Fenster.
func (f *OffenFenster) saubern() bool {
	z := func(s string, n int) string { return kuerzen(einzeilig(s), n) }
	f.Titel, f.Unter, f.Hinweis, f.Stand = z(f.Titel, 80), z(f.Unter, 80), z(f.Hinweis, 200), z(f.Stand, 200)
	for _, p := range []*string{&f.Oeffnen, &f.Aufgabe} {
		if !offenPfadRe.MatchString(*p) {
			*p = ""
		}
	}
	if !offenPersonRe.MatchString(f.Person) {
		f.Person = ""
	}
	if f.Patient && f.Person == "" { // Patientendaten nie ohne eine angemeldete Person, nach der sich fragen lässt
		return false
	}
	rest, gut := offenZeilen, []OffenAbschnitt{}
	for _, a := range f.Abschnitte {
		n := OffenAbschnitt{Titel: z(a.Titel, 40)}
		for _, y := range a.Zeilen {
			if rest > 0 && y.Text != "" {
				rest--
				n.Zeilen = append(n.Zeilen, OffenZeile{Art: z(y.Art, 20), Marke: z(y.Marke, 14), Ziffer: z(y.Ziffer, 12), Text: z(y.Text, 120)})
			}
		}
		if len(n.Zeilen) > 0 {
			gut = append(gut, n)
		}
	}
	f.Abschnitte = gut
	return f.Titel != ""
}

// ---- Teil des Dienstes ---------------------------------------------------------------------------------------------------------------

type offenZiel struct {
	adresse, token string
	client         *http.Client
}

// OffenHalter hält den Inhalt, solange er gezeigt werden darf.
type OffenHalter struct {
	ordner  string
	person  func() (uint32, bool) // wer sitzt am Bildschirm? (Tests: Ersatz)
	mu      sync.Mutex
	ziel    *offenZiel
	nr      uint64 // jeder Aufruf und jedes Schließen zählt weiter: Eine Antwort auf einen früheren Aufruf gilt nicht mehr
	inhalt  *OffenFenster
	kennung string
	uid     uint32
	bis     time.Time
	gefragt time.Time
	schon   string // zuletzt geholtes Angebot „ohne Klick“
}

func offenMarke(ordner string) string { return filepath.Join(ordner, "offen.json") }

// Setzen folgt dem Zugang; ohne Zertifikat oder ausgeschaltet = kein Fenster.
func (h *OffenHalter) Setzen(z *offenZiel) {
	h.mu.Lock()
	h.ziel = z
	h.mu.Unlock()
	if z == nil {
		h.Zu()
	}
}

// Zu schließt das Fenster und vergisst den Inhalt.
func (h *OffenHalter) Zu() {
	if h == nil {
		return
	}
	h.mu.Lock()
	defer h.mu.Unlock()
	h.nr++
	h.leeren()
}

func (h *OffenHalter) leeren() {
	if h.kennung != "" {
		_ = os.Remove(offenMarke(h.ordner))
	}
	h.inhalt, h.kennung, h.uid = nil, "", 0
}

func (h *OffenHalter) fragen(z *offenZiel, daten map[string]any, frist time.Duration, antwort any) error {
	body, _ := json.Marshal(daten)
	ctx, ende := context.WithTimeout(context.Background(), frist)
	defer ende()
	req, err := http.NewRequestWithContext(ctx, http.MethodPost, z.adresse, bytes.NewReader(body))
	if err != nil {
		return err
	}
	req.Header = http.Header{"Content-Type": {"application/json"}, "Accept": {"application/json"}, "Authorization": {"Bearer " + z.token}}
	r, err := z.client.Do(req)
	if err != nil {
		return errors.New("nicht erreichbar")
	}
	defer r.Body.Close()
	roh, err := io.ReadAll(io.LimitReader(r.Body, offenAntwort))
	if err != nil || r.StatusCode != http.StatusOK || json.Unmarshal(roh, antwort) != nil {
		return fmt.Errorf("Antwort %d", r.StatusCode)
	}
	return nil
}

// Aufruf fragt den Server und zeigt die Antwort. still = ohne Klick: Dann erscheint nur etwas, wenn es Fragen gibt.
func (h *OffenHalter) Aufruf(uid uint32, daten map[string]any, still bool) error {
	h.mu.Lock()
	h.nr++
	nr, z := h.nr, h.ziel
	h.leeren()
	h.mu.Unlock()
	if z == nil {
		return errors.New("„Offene Ziffern“ ist an diesem PC nicht eingeschaltet")
	}
	var a struct {
		Fenster *OffenFenster `json:"fenster"`
	}
	err := h.fragen(z, daten, 20*time.Second, &a)
	f := a.Fenster
	if err != nil || (f != nil && !f.saubern()) {
		if still {
			return err
		}
		f = &OffenFenster{Titel: "Praxisherz antwortet nicht", Hinweis: "Bitte gleich noch einmal versuchen."}
	}
	if f == nil {
		return nil
	}
	roh := make([]byte, 8)
	if _, e := rand.Read(roh); e != nil {
		return e
	}
	h.mu.Lock()
	defer h.mu.Unlock()
	da, ok := h.person()
	if nr != h.nr || !ok || da != uid || SichtschutzLesen(h.ordner).An { // inzwischen zu, anderer Patient, andere Person oder Sichtschutz
		return nil
	}
	h.kennung = hex.EncodeToString(roh)
	marke, _ := json.Marshal(map[string]string{"kennung": h.kennung})
	if e := schreibeAtomar(offenMarke(h.ordner), marke, 0o644); e != nil {
		h.kennung = ""
		return e
	}
	h.inhalt, h.uid, h.bis, h.gefragt = f, uid, time.Now().Add(OffenDauer), time.Now()
	return err
}

// Angebot aus der Abfrage /agent/abholen („ohne Klick“): jede Kennung einmal holen.
func (h *OffenHalter) Angebot(kennung string) {
	if h == nil || !offenKennungRe.MatchString(kennung) {
		return
	}
	h.mu.Lock()
	neu := kennung != h.schon && h.ziel != nil
	if neu {
		h.schon = kennung
	}
	h.mu.Unlock()
	if uid, ok := h.person(); neu && ok {
		go func() { _ = h.Aufruf(uid, map[string]any{"art": "angebot", "kennung": kennung}, true) }()
	}
}

// takt: Ist das Fenster noch erlaubt? Im Zweifel geht es zu.
func (h *OffenHalter) takt(jetzt time.Time) {
	h.mu.Lock()
	if h.inhalt == nil {
		h.mu.Unlock()
		return
	}
	da, ok := h.person()
	if jetzt.After(h.bis) || !ok || da != h.uid || SichtschutzLesen(h.ordner).An {
		h.nr++
		h.leeren()
		h.mu.Unlock()
		return
	}
	person, z, nr := h.inhalt.Person, h.ziel, h.nr
	fragen := person != "" && jetzt.Sub(h.gefragt) >= OffenNoch
	if fragen {
		h.gefragt = jetzt
	}
	h.mu.Unlock()
	if !fragen {
		return
	}
	var a struct {
		Noch bool `json:"noch"`
	}
	if z != nil && h.fragen(z, map[string]any{"art": "noch", "person": person}, 5*time.Second, &a) == nil && a.Noch {
		return
	}
	h.mu.Lock()
	defer h.mu.Unlock()
	if nr == h.nr {
		h.nr++
		h.leeren()
	}
}

func offenStarten(ordner string, stop <-chan struct{}) *OffenHalter {
	_ = os.Remove(offenMarke(ordner)) // keine Anzeige von vor dem Neustart
	h := &OffenHalter{ordner: ordner, person: personAmBildschirm}
	go h.laufen(stop)
	return h
}

func (h *OffenHalter) laufen(stop <-chan struct{}) {
	for {
		select {
		case <-stop:
			return
		case <-time.After(OffenTakt):
			h.takt(time.Now())
		}
	}
}

// OffenAnzeige: was das Symbol zeichnet.
type OffenAnzeige struct {
	Kennung string
	Flaeche *NotrufFlaeche
	Oeffnen string
	Aufgabe string
}

// bedienen: Fragen des Programms am Symbol (die Person am Bildschirm ist geprüft, dienst_telefon.go).
func (h *OffenHalter) bedienen(w http.ResponseWriter, r *http.Request, uid uint32) {
	switch {
	case r.URL.Path == "/offen" && r.Method == http.MethodGet:
		h.mu.Lock()
		var a OffenAnzeige
		if h.inhalt != nil && h.uid == uid && time.Now().Before(h.bis) {
			a = OffenAnzeige{Kennung: h.kennung, Flaeche: OffenFlaeche(*h.inhalt), Oeffnen: h.inhalt.Oeffnen, Aufgabe: h.inhalt.Aufgabe}
		}
		h.mu.Unlock()
		w.Header().Set("Content-Type", "application/json")
		_ = json.NewEncoder(w).Encode(a)
	case r.URL.Path == "/offen/zu" && r.Method == http.MethodPost:
		h.Zu()
		w.WriteHeader(http.StatusNoContent)
	case r.URL.Path == "/offen/aufruf" && r.Method == http.MethodPost:
		var d struct {
			Aktion string `json:"aktion"`
			GDT    string `json:"gdt"`
			Text   string `json:"context_id"`
			URL    string `json:"fhir_base_url"`
			Token  string `json:"oauth_token"`
		}
		roh, err := io.ReadAll(http.MaxBytesReader(w, r.Body, 48<<10))
		if err != nil || json.Unmarshal(roh, &d) != nil || !aktionRe.MatchString(d.Aktion) {
			http.Error(w, "", http.StatusBadRequest)
			return
		}
		daten := map[string]any{"art": "gdt", "aktion": d.Aktion, "gdt": d.GDT}
		if d.GDT == "" {
			daten = map[string]any{"art": "fhir", "aktion": d.Aktion, "context_id": d.Text, "fhir_base_url": d.URL, "oauth_token": d.Token}
		}
		if err := h.Aufruf(uid, daten, false); err != nil {
			http.Error(w, err.Error(), http.StatusBadGateway)
			return
		}
		w.WriteHeader(http.StatusNoContent)
	default:
		http.NotFound(w, r)
	}
}

// ---- Teil des Programms am Symbol ----------------------------------------------------------------------------------------------------

func offenRuf(ordner, methode, pfad string, daten any, antwort any) error {
	body, _ := json.Marshal(daten)
	c := dienstClient(ordner)
	c.Timeout = 25 * time.Second
	req, err := http.NewRequest(methode, "http://dienst"+pfad, bytes.NewReader(body))
	if err != nil {
		return err
	}
	r, err := c.Do(req)
	if err != nil {
		return errors.New("der Praxisherz-Agent antwortet nicht")
	}
	defer r.Body.Close()
	roh, _ := io.ReadAll(io.LimitReader(r.Body, offenAntwort))
	if r.StatusCode >= 300 {
		return fmt.Errorf("Fenster „Offene Ziffern“: %s", kuerzen(einzeilig(string(roh)+fmt.Sprintf(" (HTTP %d)", r.StatusCode)), 120))
	}
	if antwort != nil {
		return json.Unmarshal(roh, antwort)
	}
	return nil
}

// imFenster: Diese Aktion zeigt ein Fenster statt des Browsers.
func (c *Config) imFenster(aktion string) bool { return enthaelt(c.Fenster, aktion) }

// offenAusLink: Aufruf praxisherz://?aktion=auswertung-offen (FHIR). false = kein Aufruf für das Fenster.
func offenAusLink(cfg *Config, ordner, arg string) (bool, error) {
	l, _, err := parseLaunch(arg, cfg)
	if err != nil || l.Aktion == "" || !cfg.imFenster(l.Aktion) {
		return false, nil
	}
	return true, offenRuf(ordner, http.MethodPost, "/offen/aufruf", map[string]string{"aktion": l.Aktion, "context_id": l.Context, "fhir_base_url": l.FHIRURL, "oauth_token": l.Token}, nil)
}

// offenAusDatei: Auftragsdatei des GDT-Geräts. Nur wer am Bildschirm sitzt, nimmt sie; eine alte wird nur weggeräumt.
func offenAusDatei(ordner, gdtOrdner, datei, aktion string, jetzt time.Time) (bool, error) {
	if da, ok := personAmBildschirm(); !ok || da != eigenePerson() {
		return false, nil
	}
	st, err := os.Lstat(filepath.Join(gdtOrdner, datei))
	if err != nil {
		return false, nil
	}
	roh, err := gdtUebernehmen(gdtOrdner, datei)
	if err != nil {
		return false, nil
	}
	if jetzt.Sub(st.ModTime()) > OffenAlt {
		return false, errors.New("Auftragsdatei von T2med war zu alt, nichts gezeigt")
	}
	return true, offenRuf(ordner, http.MethodPost, "/offen/aufruf", map[string]string{"aktion": aktion, "gdt": base64.StdEncoding.EncodeToString(roh)}, nil)
}

// offenSchliessen: anderer Aufruf aus T2med, Sperren … Nur wenn gerade eines offen ist.
func offenSchliessen(ordner string) {
	if offenKennung(ordner) != "" {
		_ = offenRuf(ordner, http.MethodPost, "/offen/zu", nil, nil)
	}
}

// offenKennung: Ist gerade ein Fenster zu zeigen? "" = nein.
func offenKennung(ordner string) string {
	var m struct {
		Kennung string `json:"kennung"`
	}
	b, err := os.ReadFile(offenMarke(ordner))
	if err != nil || json.Unmarshal(b, &m) != nil || !offenKennungRe.MatchString(m.Kennung) {
		return ""
	}
	return m.Kennung
}

func offenHolen(ordner string) (OffenAnzeige, error) {
	var a OffenAnzeige
	err := offenRuf(ordner, http.MethodGet, "/offen", nil, &a)
	return a, err
}

// offenTun: Klick im Fenster. Die Seite öffnet der Browser dieser Person, mit ihrer eigenen Anmeldung.
func offenTun(ordner, kennung, aktion string, oeffnen func(*Config, string) error) error {
	pfad := ""
	if aktion != "zu" {
		a, err := offenHolen(ordner)
		if err != nil || a.Kennung != kennung {
			return errors.New("Das Fenster ist abgelaufen.")
		}
		pfad = map[string]string{"oeffnen": a.Oeffnen, "aufgabe": a.Aufgabe}[aktion]
	}
	_ = offenRuf(ordner, http.MethodPost, "/offen/zu", nil, nil)
	if pfad == "" {
		return nil
	}
	cfg, err := loadConfig(filepath.Join(ordner, "client.json"))
	if err != nil {
		return err
	}
	return oeffnen(cfg, strings.TrimRight(cfg.ServerAdresse, "/")+pfad)
}

// offenBefehl (Linux, macOS): praxisherz-starter --offen [tun <kennung> <aktion> | zu]
func offenBefehl(args []string, ordner string, aus io.Writer) int {
	switch {
	case len(args) == 0:
		a, err := offenHolen(ordner)
		if err != nil {
			a = OffenAnzeige{}
		}
		data, _ := json.Marshal(a)
		fmt.Fprintln(aus, string(data))
	case len(args) == 1 && args[0] == "zu":
		offenSchliessen(ordner)
	case len(args) == 3 && args[0] == "tun" && offenKennungRe.MatchString(args[1]):
		if err := offenTun(ordner, args[1], args[2], browserOeffnen); err != nil {
			fmt.Fprint(aus, err.Error())
			return 1
		}
	default:
		return 2
	}
	return 0
}

// ---- Aussehen ------------------------------------------------------------------------------------------------------------------------

// offenFarben: Grund und Schrift der Marke, wie in der Auswertung.
var offenFarben = map[string][2]uint32{"potenzial": {0xe6eefb, 0x1f4f82}, "nachtrag": {0xd5ebe4, 0x16503f}, "pruefen": {nfGelb, nfBraun}, "gestrichen": {0xf9e4df, 0x993d2b}}

// OffenFlaeche: das Fenster als Teile mit Lage; gezeichnet wird wie beim Notfallruf.
func OffenFlaeche(f OffenFenster) *NotrufFlaeche {
	k := &notrufBau{b: offenWeite, y: 14}
	x := 14.0
	if f.Patient {
		k.dazu(Teil{Art: "symbol", X: 12, Y: k.y + 1, W: 28, H: 28, Text: "herz", Gr: 20, Farbe: nfRot})
		x = 48
	}
	oben, w := k.y, k.b-x-46
	k.y += k.text(x, w, 15, true, nfDunkel, f.Titel)
	if f.Unter != "" {
		k.y += k.text(x, w, 13, false, fGrau, f.Unter)
	}
	k.dazu(Teil{Art: "rahmen", X: k.b - 40, Y: oben, W: 28, H: 28, Rund: 14, Farbe: nfRand}, Teil{Art: "text", X: k.b - 40, Y: oben, W: 28, H: 28, Text: "✕", Gr: 13, Lage: "mitte", Farbe: fGruen, Aktion: "zu", Titel: "Schließen"})
	k.y = math.Max(k.y, oben+30) + 8
	linie := func() { k.dazu(Teil{Art: "linie", X: 14, Y: k.y, W: k.b - 28, H: 1, Farbe: 0xe5ebe8}) }
	linie()
	k.y += 10
	for _, a := range f.Abschnitte {
		k.y += k.text(14, k.b-28, 13, true, fGrau, a.Titel) + 4
		for i, z := range a.Zeilen {
			if i > 0 {
				linie()
				k.y += 6
			}
			farbe, da := offenFarben[z.Art]
			if !da {
				farbe = offenFarben["pruefen"]
			}
			ab := k.y
			k.dazu(Teil{Art: "kasten", X: 14, Y: ab, W: 74, H: 20, Rund: 6, Farbe: farbe[0]}, Teil{Art: "text", X: 14, Y: ab, W: 74, H: 20, Text: z.Marke, Gr: 12, Fett: true, Lage: "mitte", Farbe: farbe[1]})
			links := 96.0
			if z.Ziffer != "" {
				zb := math.Max(44, float64(utf8.RuneCountInString(z.Ziffer))*8+4)
				k.dazu(Teil{Art: "text", X: links, Y: ab, W: zb, H: 20, Text: z.Ziffer, Gr: 13, Fett: true, Farbe: nfDunkel})
				links += zb + 4
			}
			k.y += math.Max(20, k.text(links, k.b-links-14, 13, false, nfDunkel, z.Text)) + 6
		}
		k.y += 6
	}
	if f.Hinweis != "" {
		k.y += k.text(14, k.b-28, 14, false, nfDunkel, f.Hinweis) + 10
	}
	if f.Oeffnen != "" {
		k.knopf(14, 162, 36, 14, knopfPraxisherz, "oeffnen", true)
		if f.Aufgabe != "" {
			k.knopf(184, 142, 36, 14, "Aufgabe für MFA", "aufgabe", false)
		}
		k.y += 36 + 8
	}
	if f.Stand != "" {
		k.y += k.text(14, k.b-28, 12, false, fGrau, f.Stand)
	}
	k.y += 10
	return k.fertig()
}
