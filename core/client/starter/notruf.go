package main

// Notfallruf der Praxis an alle PCs (Notruf.php der Basis): Der Dienst bekommt bei jeder Abfrage (/agent/abholen, Feld „notruf“, alle 2 Sekunden)
// die laufenden Rufe für diesen PC und legt sie für das Symbol als notruf.json ab. Das Symbol zeigt sie auch ohne offenen Browser: Notfall =
// großes Fenster mit Ton über allem (auch über dem Sichtschutz), leiser Ruf = kleines Fenster ohne Ton, Probealarm = gelbes Fenster. Am rufenden
// PC: wer kommt und welche PCs nicht erreicht sind; beim leisen Ruf dort nur ein grüner Punkt. Knöpfe fragen den Server direkt
// (POST /starter-notruf mit dem Starter-Schlüssel); die Antwort gilt sofort, bis der Dienst den neuen Stand hat.
// Aufbau und Texte der Fenster stehen nur hier; Windows (notruf_windows.go) und die Skripte (symbol-linux.py, symbol-macos.js über „--notruf“)
// zeichnen die Teile. Ersetzt nicht den Notruf 112.

import (
	"bytes"
	"encoding/binary"
	"encoding/json"
	"errors"
	"fmt"
	"io"
	"math"
	"net/http"
	"os"
	"path/filepath"
	"strings"
	"time"
	"unicode/utf8"
)

const (
	notrufMax       = 10              // mehr Rufe zeigt kein PC
	notrufVorrang   = 5 * time.Second // so lange gilt die Antwort auf einen Klick höchstens vor dem Stand des Dienstes
	notrufNochmal   = 15 * time.Second
	notrufZurueck   = 10 * time.Second
	notrufFehler    = time.Minute // so lange steht „Der Ruf ging nicht hinaus“ höchstens da
	notrufGross     = 620.0
	notrufKlein     = 320.0
	notrufWacheTakt = 2 * time.Second // so oft sieht die Wache nach
	notrufStille    = 5 * time.Second // so lange darf der Dienst ohne Antwort sein, dann fragt sie selbst
)

// NotrufRuf: ein laufender Ruf, wie Notruf::lage der Basis ihn für diesen PC beschreibt.
type NotrufRuf struct {
	ID       string   `json:"id"`
	Art      string   `json:"art"` // laut | leise | probe
	Raum     string   `json:"raum"`
	Name     string   `json:"name"`
	Seit     int      `json:"seit"` // Sekunden
	Rest     int      `json:"rest"`
	Eigen    bool     `json:"eigen"` // hier wurde gerufen
	Kommt    []string `json:"kommt"`
	Ich      bool     `json:"ich"`   // hier wurde „Ich komme“ gedrückt
	Still    bool     `json:"still"` // Ton aus
	Erreicht int      `json:"erreicht"`
	Gesamt   int      `json:"gesamt"`
	Fehlt    []string `json:"fehlt"`
	Fertig   bool     `json:"fertig"` // Fehlt ist vollständig
}

// Notruf: Lage für diesen PC. An = Rufen ist eingeschaltet (sonst läuft höchstens ein Probealarm).
type Notruf struct {
	An   bool        `json:"an"`
	Raum string      `json:"raum"`
	Rufe []NotrufRuf `json:"rufe"`
}

// notrufDatei: Stand mit dem Augenblick, ab dem er gilt (Millisekunden).
type notrufDatei struct {
	Zeit   int64   `json:"zeit"`
	Notruf *Notruf `json:"notruf"`
}

// notrufEigen: Merkzettel des Symbols im Ordner des Benutzers – Antwort auf den letzten Klick und was hier auf- oder zugeklappt ist.
type notrufEigen struct {
	notrufDatei
	Weg         []string `json:"weg,omitempty"` // „Gesehen“ (Probealarm)
	Auf         string   `json:"auf,omitempty"` // eigener leiser Ruf: Fenster offen
	RaumFuer    string   `json:"raum_fuer,omitempty"`
	Raeume      []string `json:"raeume,omitempty"`
	Nochmal     int64    `json:"nochmal,omitempty"` // Nachfrage nach mehreren Rufen: bis dahin ruft der nächste Druck
	Zurueck     string   `json:"zurueck,omitempty"` // eben beendet, lässt sich zurücknehmen
	ZurueckRaum string   `json:"zurueck_raum,omitempty"`
	ZurueckBis  int64    `json:"zurueck_bis,omitempty"`
	Fehler      string   `json:"fehler,omitempty"`     // letzter Auftrag misslang
	FehlerArt   string   `json:"fehler_art,omitempty"` // laut | leise: „Noch einmal“
	FehlerBis   int64    `json:"fehler_bis,omitempty"`
}

// saubern lässt nur gültige Rufe stehen: Ein unlesbarer darf die anderen nicht verdecken.
func (n *Notruf) saubern() *Notruf {
	if n == nil {
		return nil
	}
	kurz := func(s string) string {
		if s == "" || anzeigeText(s, 100) {
			return s
		}
		return "?"
	}
	aus := &Notruf{An: n.An, Raum: kurz(n.Raum), Rufe: []NotrufRuf{}}
	for _, r := range n.Rufe {
		if !anrufKennungRe.MatchString(r.ID) || (r.Art != "laut" && r.Art != "leise" && r.Art != "probe") || r.Rest <= 0 || r.Rest > 3600 || len(aus.Rufe) >= notrufMax {
			continue
		}
		r.Raum, r.Name = kurz(r.Raum), kurz(r.Name)
		for i := range r.Kommt {
			r.Kommt[i] = kurz(r.Kommt[i])
		}
		for i := range r.Fehlt {
			r.Fehlt[i] = kurz(r.Fehlt[i])
		}
		aus.Rufe = append(aus.Rufe, r)
	}
	return aus
}

func notrufPfad(ordner string) string { return filepath.Join(ordner, "notruf.json") }

// notrufInhalt: Vergleich ohne die laufenden Sekunden.
func notrufInhalt(n *Notruf) string {
	if n == nil {
		return ""
	}
	k := *n
	k.Rufe = append([]NotrufRuf{}, n.Rufe...)
	for i := range k.Rufe {
		k.Rufe[i].Seit, k.Rufe[i].Rest = 0, 0
	}
	data, _ := json.Marshal(k)
	return string(data)
}

// notrufSetzen (Dienst): Lage aus der Abfrage ablegen; gefragt = Beginn der Abfrage. Ohne Verbindung bleibt der letzte Stand stehen – ein
// laufender Notfall darf nicht verschwinden, nur weil das Netz kurz weg ist; er endet dann mit seiner Zeit.
func (a *Agent) notrufSetzen(n *Notruf, gefragt time.Time) {
	n = n.saubern()
	neu := notrufInhalt(n)
	a.notrufMu.Lock()
	defer a.notrufMu.Unlock()
	if gefragt.Before(a.notrufGefragt) {
		return // eine jüngere Antwort war schneller
	}
	a.notrufGefragt = gefragt
	stand := notrufDatei{Zeit: gefragt.UnixMilli(), Notruf: n}
	if a.notrufGesetzt && neu == a.notrufStand && !notrufVersetzt(a.notrufDatei, stand) {
		return
	}
	var err error
	if n == nil {
		if err = os.Remove(notrufPfad(a.Ordner)); errors.Is(err, os.ErrNotExist) {
			err = nil
		}
	} else {
		data, _ := json.Marshal(stand)
		err = schreibeAtomar(notrufPfad(a.Ordner), data, 0o644)
	}
	if err != nil {
		protokoll(a.Ordner, "Notfallruf: Stand nicht geschrieben: %v", err)
		return // nächste Abfrage versucht es wieder
	}
	a.notrufGesetzt, a.notrufStand, a.notrufDatei = true, neu, stand
}

// notrufVersetzt: Die Uhr dieses PCs wurde gestellt. Ohne neuen Stand verschwände ein laufender Notfall oder endete zu spät.
func notrufVersetzt(alt, neu notrufDatei) bool {
	if alt.Notruf == nil || neu.Notruf == nil {
		return false
	}
	for i, r := range neu.Notruf.Rufe {
		if i < len(alt.Notruf.Rufe) {
			if d := int64(r.Seit-alt.Notruf.Rufe[i].Seit) - (neu.Zeit-alt.Zeit)/1000; d > 3 || d < -3 {
				return true
			}
		}
	}
	return false
}

// notrufWache fragt selbst nach, solange der Dienst länger keine Antwort hatte: Er wartet nach einem Ausfall bis zu eine Minute, und während er
// ein neues Programm lädt oder Drucker einrichtet, fragt er gar nicht. Ein Notfall darf darauf nicht warten. Nur mit eingerichtetem Notfallruf.
func (a *Agent) notrufWache(stop <-chan struct{}) {
	takt, stille := notrufWacheTakt, notrufStille
	if a.notrufTest > 0 {
		takt, stille = a.notrufTest, 20*a.notrufTest
	}
	for {
		select {
		case <-stop:
			return
		case <-time.After(takt):
		}
		a.notrufMu.Lock()
		still := time.Since(a.notrufHaupt) > stille
		a.notrufMu.Unlock()
		if _, err := os.Stat(notrufPfad(a.Ordner)); !still || err != nil {
			continue
		}
		cfg, err := loadConfig(filepath.Join(a.Ordner, "client.json"))
		if err != nil {
			continue
		}
		gefragt := time.Now()
		antwort, err := notrufAnfrage(cfg, map[string]any{"aktion": "lage"}, a.notrufClient)
		var n *Notruf
		if err == nil && json.Unmarshal(antwort["notruf"], &n) == nil && n != nil {
			a.notrufSetzen(n, gefragt)
		}
	}
}

// ---- Symbol: lesen, tun ------------------------------------------------------------------------------------------------------------

func notrufEigenPfad() string {
	if d := benutzerOrdner(); d != "" {
		return filepath.Join(d, "notruf.json")
	}
	return ""
}

func jsonDatei(pfad string, ziel any) bool {
	data, err := os.ReadFile(pfad)
	return err == nil && len(data) <= 262144 && json.Unmarshal(data, ziel) == nil
}

func notrufEigenLesen() notrufEigen {
	var e notrufEigen
	if !jsonDatei(notrufEigenPfad(), &e) {
		return notrufEigen{}
	}
	return e
}

func (e notrufEigen) schreiben() {
	if pfad := notrufEigenPfad(); pfad != "" {
		data, _ := json.Marshal(e)
		_ = schreibeAtomar(pfad, data, 0o600)
	}
}

// notrufLage: Stand des Dienstes; kurz nach einem Klick gilt die Antwort darauf. Die Zeiten sind bis jetzt weitergezählt, Abgelaufenes fehlt.
func notrufLage(ordner string, e notrufEigen, jetzt time.Time) *Notruf {
	var d notrufDatei
	if !jsonDatei(notrufPfad(ordner), &d) {
		d = notrufDatei{}
	}
	if her := jetzt.UnixMilli() - e.Zeit; e.Zeit > d.Zeit && her >= 0 && her < notrufVorrang.Milliseconds() { // < 0: Uhr zurückgestellt
		d = e.notrufDatei
	}
	n := d.Notruf.saubern()
	if n == nil {
		return nil
	}
	alter := max(0, int((jetzt.UnixMilli()-d.Zeit)/1000))
	rufe := n.Rufe[:0]
	for _, r := range n.Rufe {
		if r.Seit, r.Rest = r.Seit+alter, r.Rest-alter; r.Rest > 0 {
			rufe = append(rufe, r)
		}
	}
	n.Rufe = rufe
	return n
}

// notrufAnfrage: Auftrag dieses PCs an die Basis.
func notrufAnfrage(cfg *Config, daten map[string]any, client *http.Client) (map[string]json.RawMessage, error) {
	if !platzRe.MatchString(cfg.Arbeitsplatz) {
		return nil, errors.New("Dieser PC ist noch nicht angemeldet.")
	}
	if client == nil {
		client = pinnedClient(cfg)
		client.Timeout = 6 * time.Second // wer Hilfe ruft, muss schnell wissen, dass der Ruf nicht hinausging
	}
	daten["arbeitsplatz"] = cfg.Arbeitsplatz
	payload, _ := json.Marshal(daten)
	anfrage, err := http.NewRequest(http.MethodPost, strings.TrimRight(cfg.ServerAdresse, "/")+"/starter-notruf", bytes.NewReader(payload))
	if err != nil {
		return nil, err
	}
	anfrage.Header = http.Header{"Content-Type": {"application/json"}, "Authorization": {"Bearer " + cfg.StarterSchluessel}}
	antwort, err := client.Do(anfrage)
	if err != nil {
		return nil, errors.New("Der Server antwortet nicht.")
	}
	defer antwort.Body.Close()
	roh, _ := io.ReadAll(io.LimitReader(antwort.Body, 262144))
	var e map[string]json.RawMessage
	if json.Unmarshal(roh, &e) != nil {
		return nil, fmt.Errorf("Der Server antwortet unerwartet (%d).", antwort.StatusCode)
	}
	if antwort.StatusCode != http.StatusOK {
		var text string
		_ = json.Unmarshal(e["error"], &text)
		if !anzeigeText(text, 300) {
			text = fmt.Sprintf("Der Server lehnt ab (%d).", antwort.StatusCode)
		}
		return e, errors.New(text)
	}
	return e, nil
}

// NotrufTun: Klick oder Kürzel. aktion: laut | leise | komme:<id> | doch-nicht:<id> | ton-aus:<id> | beendet:<id> | fehlalarm:<id> | weiter:<id> |
// raeume:<id> | raum:<id>:<Raum> | weg:<id> | auf:<id> | zu | still (Fehler gelesen). Der neue Stand steht danach im Merkzettel (notrufLage),
// ein Fehler ebenso: Die Fenster zeigen ihn als fertigen Satz.
func NotrufTun(ordner, aktion string, client *http.Client, jetzt time.Time) error {
	teile := append(strings.SplitN(aktion, ":", 3), "", "")
	was, id, raum := teile[0], teile[1], teile[2]
	e := notrufEigenLesen()
	alt := notrufLage(ordner, e, jetzt)
	switch was {
	case "weg":
		e.Weg = append(e.Weg, id)
		if len(e.Weg) > 20 {
			e.Weg = e.Weg[len(e.Weg)-20:]
		}
		e.schreiben()
		return nil
	case "still":
		e.Fehler, e.Nochmal = "", 0
		e.schreiben()
		return nil
	case "auf", "zu":
		e.Auf, e.RaumFuer = id, ""
		e.schreiben()
		return nil
	}
	daten := map[string]any{"aktion": was, "id": id}
	ruft := was == "laut" || was == "leise"
	switch was {
	case "laut", "leise":
		daten = map[string]any{"aktion": "ausloesen", "art": was, "bestaetigt": jetzt.UnixMilli() < e.Nochmal}
	case "raeume":
		daten = map[string]any{"aktion": "lage", "raeume": true}
	case "raum":
		daten["raum"] = raum
	case "komme", "doch-nicht", "ton-aus", "beendet", "fehlalarm", "weiter":
	default:
		return errors.New("Unbekannter Auftrag.")
	}
	cfg, err := loadConfig(filepath.Join(ordner, "client.json"))
	if err != nil {
		err = errors.New("Praxisherz ist auf diesem PC nicht eingerichtet.")
	}
	var antwort map[string]json.RawMessage
	if err == nil {
		antwort, err = notrufAnfrage(cfg, daten, client)
	}
	var neu *Notruf
	if json.Unmarshal(antwort["notruf"], &neu) == nil && neu != nil {
		e.Zeit, e.Notruf = time.Now().UnixMilli(), neu.saubern()
	}
	misslungen := func(text string, frist time.Duration) error {
		if e.Fehler, e.FehlerArt, e.FehlerBis = text, "", jetzt.Add(frist).UnixMilli(); ruft {
			e.FehlerArt = was
		}
		e.schreiben()
		return errors.New(text)
	}
	if err != nil {
		switch was {
		case "laut":
			return misslungen("Der Ruf ging nicht hinaus. "+err.Error()+" Bitte laut rufen, im Notfall 112 wählen.", notrufFehler)
		case "leise":
			return misslungen("Der Ruf ging nicht hinaus. Bei Gefahr 110 wählen.", notrufFehler)
		}
		return misslungen(err.Error(), notrufZurueck)
	}
	e.Zurueck, e.Fehler = "", ""
	switch {
	case ruft:
		var nachfrage bool
		_ = json.Unmarshal(antwort["nachfrage"], &nachfrage)
		if e.Nochmal = 0; nachfrage {
			e.Nochmal = jetzt.Add(notrufNochmal).UnixMilli()
			return misslungen("Hier wurde eben schon mehrmals gerufen. Wirklich noch einmal rufen?", notrufNochmal)
		}
	case was == "raeume":
		_ = json.Unmarshal(antwort["raeume"], &e.Raeume)
		e.RaumFuer = id
	case was == "raum":
		e.RaumFuer = ""
	case was == "beendet", was == "fehlalarm":
		if alt != nil {
			for _, r := range alt.Rufe {
				if r.ID == id && r.Art != "probe" {
					e.Zurueck, e.ZurueckRaum, e.ZurueckBis = id, r.Raum, jetzt.Add(notrufZurueck).UnixMilli()
				}
			}
		}
	}
	e.schreiben()
	return nil
}

// NotrufGezeigt meldet der Basis, welche Rufe hier zu sehen sind (Ergebnis des Probealarms, „erreicht“ am rufenden PC).
// gesperrt: Der Bildschirm ist gesperrt, nur der Ton kommt an.
func NotrufGezeigt(ordner string, ids []string, gesperrt bool, client *http.Client) error {
	cfg, err := loadConfig(filepath.Join(ordner, "client.json"))
	if err == nil {
		_, err = notrufAnfrage(cfg, map[string]any{"aktion": "gezeigt", "ids": ids, "gesperrt": gesperrt}, client)
	}
	return err
}

// ---- Fenster -----------------------------------------------------------------------------------------------------------------------

// NotrufFlaeche: Inhalt eines Fensters in Punkten.
type NotrufFlaeche struct {
	B, H  float64
	Teile []Teil
}

// NotrufAnsicht: was das Symbol zeigt.
type NotrufAnsicht struct {
	An    bool           // Rufen ist möglich: Einträge im Menü, Kürzel
	Raum  string         // Raum dieses PCs
	Gross *NotrufFlaeche // mitten auf dem Bildschirm, über allem
	Klein *NotrufFlaeche // rechts unten
	Punkt string         // eigener leiser Ruf läuft: Aktion des grünen Punkts
	Ton   bool           // Dauerton
	Probe bool           // ein kurzer Ton je neuem Probealarm
	Zeigt []string       // diese Rufe sind zu sehen (NotrufGezeigt)
}

// Steht: Etwas ist zu sehen – immer wieder nachsehen, auch nach einem Neustart des Symbols: Ein Fehler läuft ab, und die Fenster müssen über dem
// Sichtschutz bleiben.
func (v NotrufAnsicht) Steht() bool {
	return len(v.Zeigt) > 0 || v.Gross != nil || v.Klein != nil || v.Punkt != ""
}

// NotrufAnsichtBauen: Fenster aus Stand und Merkzettel.
func NotrufAnsichtBauen(ordner string, jetzt time.Time) NotrufAnsicht {
	e := notrufEigenLesen()
	return notrufZeichnen(notrufLage(ordner, e, jetzt), e, jetzt)
}

func notrufZeichnen(n *Notruf, e notrufEigen, jetzt time.Time) NotrufAnsicht {
	v := NotrufAnsicht{Zeigt: []string{}}
	gross, klein := &notrufBau{b: notrufGross}, &notrufBau{b: notrufKlein}
	if e.Fehler != "" && jetzt.UnixMilli() < e.FehlerBis {
		if e.FehlerArt == "laut" {
			gross.fehler(e, 28, 20)
		} else {
			klein.fehler(e, 16, 14)
		}
	}
	if n == nil {
		n = &Notruf{}
	}
	v.An, v.Raum = n.An, n.Raum
	for _, r := range n.Rufe {
		if !r.Eigen {
			v.Zeigt = append(v.Zeigt, r.ID)
		}
		switch {
		case r.Eigen && r.Art == "leise":
			v.Punkt = "auf:" + r.ID
			if e.Auf == r.ID {
				klein.eigen(r, e)
			}
		case r.Eigen:
			klein.eigen(r, e)
		case r.Art == "probe":
			v.Probe = true
			if !enthaelt(e.Weg, r.ID) {
				klein.karte(r)
			}
		case r.Art == "laut" && !r.Still: // auch wer schon kommt: Ein geänderter Raum setzt Still zurück
			v.Ton = true
			gross.gross(r)
		default:
			klein.karte(r)
		}
	}
	if e.Zurueck != "" && jetzt.UnixMilli() < e.ZurueckBis {
		klein.zurueck(e)
	}
	v.Gross, v.Klein = gross.fertig(), klein.fertig()
	return v
}

func notrufDauer(s int) string { return fmt.Sprintf("%d:%02d", s/60, s%60) }

func notrufWer(r NotrufRuf) string {
	if r.Name == "" {
		return "Am PC ausgelöst"
	}
	return r.Name + " ruft"
}

const (
	nfRot    = 0xc0392b
	nfDunkel = 0x1d3b36
	nfGelb   = 0xfff0ca
	nfBraun  = 0x6b4d00
	nfRand   = 0xc9d6d2
)

// notrufBau legt die Karten eines Fensters untereinander.
type notrufBau struct {
	b, y float64
	t    []Teil
}

func (k *notrufBau) fertig() *NotrufFlaeche {
	if len(k.t) == 0 {
		return nil
	}
	return &NotrufFlaeche{B: k.b, H: k.y, Teile: k.t}
}

func (k *notrufBau) dazu(t ...Teil) { k.t = append(k.t, t...) }

// zeilenZahl: Umbruch an Leerzeichen und nach Bindestrichen bei etwa n Zeichen je Zeile. Nur die Länge zu teilen reicht nicht: Lange Wörter
// brauchen oft eine Zeile mehr, und der Text läuft dann in die nächste Zeile hinein.
func zeilenZahl(s string, n int) int {
	n = max(n, 1)
	zeilen, x := 1, 0
	for _, wort := range strings.Fields(strings.ReplaceAll(s, "-", "- ")) {
		l := utf8.RuneCountInString(wort)
		if x > 0 && x+l > n {
			zeilen, x = zeilen+1, 0
		}
		for ; l > n; l -= n { // länger als eine Zeile
			zeilen++
		}
		x += l
		if !strings.HasSuffix(wort, "-") {
			x++
		}
	}
	return zeilen
}

// text: Zeile ab x; umbrechen = so viele Zeilen, wie der Text ungefähr braucht. Liefert die Höhe.
func (k *notrufBau) text(x, w, gr float64, fett bool, farbe uint32, s string) float64 {
	je := gr * 0.53
	if fett {
		je = gr * 0.57
	}
	zeilen := float64(zeilenZahl(s, int(w/je)))
	h := math.Round(zeilen * gr * 1.45)
	k.dazu(Teil{Art: "text", X: x, Y: k.y, W: w, H: h, Text: s, Gr: gr, Fett: fett, Farbe: farbe, Umbruch: zeilen > 1})
	return h
}

// knopf: haupt = grün gefüllt, sonst weiß mit Rand.
func (k *notrufBau) knopf(x, w, h, gr float64, titel, aktion string, haupt bool) {
	art, grund, schrift := "rahmen", uint32(nfRand), uint32(fGruen)
	if haupt {
		art, grund, schrift = "kasten", fGruen, fWeiss
	}
	k.dazu(Teil{Art: art, X: x, Y: k.y, W: w, H: h, Rund: 10, Farbe: grund},
		Teil{Art: "text", X: x, Y: k.y, W: w, H: h, Text: titel, Gr: gr, Fett: true, Lage: "mitte", Farbe: schrift, Aktion: aktion})
}

// trenner: Abstand zwischen zwei Karten im selben Fenster.
func (k *notrufBau) trenner() {
	if k.y > 0 {
		k.dazu(Teil{Art: "kasten", X: 0, Y: k.y, W: k.b, H: 8, Farbe: nfDunkel})
		k.y += 8
	}
}

// gross: Notfall eines anderen PCs.
func (k *notrufBau) gross(r NotrufRuf) {
	k.trenner()
	gr := 52.0 // langer Raumname: kleinere Schrift, damit er in eine Zeile passt
	if n := float64(utf8.RuneCountInString(r.Raum)); n*gr*0.6 > notrufGross-150 {
		gr = math.Max(22, math.Floor((notrufGross-150)/(n*0.6)))
	}
	o := k.y
	k.dazu(Teil{Art: "kasten", X: 0, Y: o, W: k.b, H: 168, Farbe: nfRot},
		Teil{Art: "punkt", X: 28, Y: o + 46, W: 76, H: 76, Farbe: fWeiss},
		Teil{Art: "text", X: 28, Y: o + 46, W: 76, H: 76, Text: "!", Gr: 48, Fett: true, Lage: "mitte", Farbe: nfRot},
		Teil{Art: "text", X: 128, Y: o + 18, W: k.b - 150, H: 32, Text: "Notfall", Gr: 22, Fett: true, Farbe: fWeiss},
		Teil{Art: "text", X: 128, Y: o + 48, W: k.b - 150, H: 72, Text: r.Raum, Gr: gr, Fett: true, Farbe: fWeiss},
		Teil{Art: "text", X: 128, Y: o + 122, W: k.b - 150, H: 28, Text: notrufWer(r) + " · seit " + notrufDauer(r.Seit) + " Minuten", Gr: 17, Farbe: fWeiss})
	k.y = o + 168 + 20
	k.kommt(r, 28, 16)
	k.knopf(28, 310, 58, 20, "Ich komme", "komme:"+r.ID, true)
	k.knopf(350, 115, 58, 16, "Ton aus", "ton-aus:"+r.ID, false)
	k.knopf(477, 115, 58, 16, "Beendet", "beendet:"+r.ID, false)
	k.y += 58 + 16
	k.dazu(Teil{Art: "linie", X: 0, Y: k.y, W: k.b, H: 1, Farbe: 0xe5ebe8},
		Teil{Art: "text", X: 28, Y: k.y + 10, W: k.b - 56, H: 24, Text: "Ersetzt nicht den Notruf 112. Erreicht nur PCs, an denen Praxisherz läuft.", Gr: 14, Farbe: fGrau})
	k.y += 44
}

// kommt: wer schon unterwegs ist.
func (k *notrufBau) kommt(r NotrufRuf, x, gr float64) {
	for i, name := range r.Kommt {
		text := name + " kommt"
		if i == 4 && len(r.Kommt) > 5 {
			text = fmt.Sprintf("und %d weitere", len(r.Kommt)-4)
		}
		k.y += k.text(x, k.b-2*x, gr, true, fGruen, text) + 4
		if i == 4 {
			break
		}
	}
}

// kopf der kleinen Karte.
func (k *notrufBau) kopf(r NotrufRuf, zeile, titel string) {
	k.trenner()
	grund, schrift := uint32(nfRot), uint32(fWeiss)
	if r.Art == "leise" {
		grund = nfDunkel
	}
	gr := 21.0
	if r.Art == "probe" {
		grund, schrift, gr = nfGelb, nfBraun, 17
	}
	if n := float64(utf8.RuneCountInString(titel)); n*gr*0.6 > notrufKlein-32 {
		gr = math.Max(12, math.Floor((notrufKlein-32)/(n*0.6)))
	}
	k.dazu(Teil{Art: "kasten", X: 0, Y: k.y, W: k.b, H: 66, Farbe: grund},
		Teil{Art: "text", X: 16, Y: k.y + 8, W: k.b - 90, H: 20, Text: zeile, Gr: 14, Fett: true, Farbe: schrift},
		Teil{Art: "text", X: 16, Y: k.y + 28, W: k.b - 32, H: 30, Text: titel, Gr: gr, Fett: true, Farbe: schrift})
	if r.Art != "probe" {
		k.dazu(Teil{Art: "text", X: k.b - 76, Y: k.y + 8, W: 60, H: 20, Text: notrufDauer(r.Seit), Gr: 13, Fett: true, Lage: "rechts", Farbe: schrift})
	}
	k.y += 66 + 12
}

// karte: leiser Ruf, Probealarm oder ein Notfall ohne Ton („Ton aus“, „Ich komme“).
func (k *notrufBau) karte(r NotrufRuf) {
	if r.Art == "probe" {
		k.kopf(r, "Probealarm", "Es ist nichts passiert")
		k.knopf(16, k.b-32, 38, 14, "Gesehen", "weg:"+r.ID, false)
		k.y += 38 + 14
		return
	}
	titel, zusatz := "Notfall", ""
	if r.Art == "leise" {
		titel, zusatz = "Bitte leise kommen", " Bei Gefahr 110 wählen."
	}
	k.kopf(r, titel, r.Raum)
	k.y += k.text(16, k.b-32, 13, false, nfDunkel, notrufWer(r)+"."+zusatz) + 6
	k.kommt(r, 16, 13)
	if r.Ich {
		k.knopf(16, 140, 38, 14, "Doch nicht", "doch-nicht:"+r.ID, false)
	} else {
		k.knopf(16, 140, 38, 14, "Ich komme", "komme:"+r.ID, true)
	}
	k.knopf(164, 140, 38, 14, "Beendet", "beendet:"+r.ID, false)
	k.y += 38 + 14
}

// eigen: am rufenden PC – wer kommt, wer nicht erreicht ist, anderer Raum.
func (k *notrufBau) eigen(r NotrufRuf, e notrufEigen) {
	titel := "Notfall läuft"
	if r.Art == "leise" {
		titel = "Leiser Ruf läuft"
	}
	k.kopf(r, titel, r.Raum)
	if e.RaumFuer == r.ID && len(e.Raeume) > 0 {
		for i, raum := range e.Raeume {
			if i >= 24 {
				break
			}
			x := 16.0
			if i%2 == 1 {
				x = 164
			}
			k.knopf(x, 140, 36, 13, raum, "raum:"+r.ID+":"+raum, raum == r.Raum)
			if i%2 == 1 || i == len(e.Raeume)-1 || i == 23 {
				k.y += 42
			}
		}
		k.y += 8
		return
	}
	k.kommt(r, 16, 14)
	satz := fmt.Sprintf("%d von %d anderen PCs erreicht.", r.Erreicht, r.Gesamt)
	if r.Gesamt == 1 {
		satz = fmt.Sprintf("%d von 1 anderem PC erreicht.", r.Erreicht)
	}
	if r.Fertig && len(r.Fehlt) > 0 {
		satz += " Nicht erreicht: " + strings.Join(r.Fehlt, ", ") + "."
	}
	k.y += k.text(16, k.b-32, 13, false, nfDunkel, satz) + 4
	hinweis := "Ersetzt nicht den Notruf 112."
	if r.Art == "leise" {
		hinweis = "Bei Gefahr 110 wählen."
	}
	k.y += k.text(16, k.b-32, 13, true, nfDunkel, hinweis) + 8
	k.knopf(16, 140, 38, 14, "Beendet", "beendet:"+r.ID, false)
	if r.Art == "leise" {
		k.knopf(164, 140, 38, 14, "Verbergen", "zu", false)
	} else {
		k.knopf(164, 140, 38, 14, "Fehlalarm", "fehlalarm:"+r.ID, false)
	}
	k.y += 38 + 8
	k.knopf(16, k.b-32, 34, 13, "Anderer Raum", "raeume:"+r.ID, false)
	k.y += 34 + 14
}

// fehler: Der letzte Auftrag misslang (Server nicht erreichbar) oder braucht ein Ja (mehrere Rufe kurz nacheinander).
func (k *notrufBau) fehler(e notrufEigen, x, gr float64) {
	k.y += x
	k.y += k.text(x, k.b-2*x, gr, true, nfRot, e.Fehler) + 14
	w, h := (k.b-2*x-8)/2, gr*2.7
	if e.FehlerArt == "" {
		k.knopf(x+w+8, w, h, gr*0.95, "Schließen", "still", false)
	} else {
		k.knopf(x, w, h, gr*0.95, "Noch einmal", e.FehlerArt, true)
		k.knopf(x+w+8, w, h, gr*0.95, "Schließen", "still", false)
	}
	k.y += h + x
}

func (k *notrufBau) zurueck(e notrufEigen) {
	k.trenner()
	k.dazu(Teil{Art: "kasten", X: 0, Y: k.y, W: k.b, H: 54, Farbe: nfDunkel},
		Teil{Art: "text", X: 16, Y: k.y, W: k.b - 140, H: 54, Text: "Beendet: " + e.ZurueckRaum, Gr: 13, Farbe: fWeiss})
	k.y += 9
	k.knopf(k.b-116, 100, 36, 13, "Rückgängig", "weiter:"+e.Zurueck, false)
	k.y += 45
}

// ---- Ton ---------------------------------------------------------------------------------------------------------------------------

// notrufKlang: WAV (mono, 16 Bit) mit zwei Tönen je Sekunde; lang = zum Wiederholen (Notfall), sonst ein kurzer Ton (Probealarm).
func notrufKlang(lang bool) []byte {
	const rate = 22050
	type ton struct{ hz, von, dauer float64 }
	toene, gesamt, laut := []ton{{660, 0, 0.25}}, 0.3, 0.4
	if lang {
		toene, gesamt, laut = []ton{{880, 0, 0.32}, {660, 0.36, 0.32}}, 1.0, 0.8
	}
	n := int(gesamt * rate)
	werte := make([]int16, n)
	for _, t := range toene {
		for i := 0; i < int(t.dauer*rate); i++ {
			s := float64(i) / rate
			huelle := math.Min(1, math.Min(s, t.dauer-s)/0.01) // ohne Knacken
			werte[int(t.von*rate)+i] = int16(32767 * laut * huelle * math.Sin(2*math.Pi*t.hz*s))
		}
	}
	var b bytes.Buffer
	b.WriteString("RIFF")
	_ = binary.Write(&b, binary.LittleEndian, uint32(36+2*n))
	b.WriteString("WAVEfmt ")
	_ = binary.Write(&b, binary.LittleEndian, struct {
		Laenge        uint32
		Art, Kanaele  uint16
		Rate, Bytes   uint32
		Block, Tiefen uint16
	}{16, 1, 1, rate, 2 * rate, 2, 16})
	b.WriteString("data")
	_ = binary.Write(&b, binary.LittleEndian, uint32(2*n))
	_ = binary.Write(&b, binary.LittleEndian, werte)
	return b.Bytes()
}

// ---- Weg der Skripte (Linux, macOS): praxisherz-starter --notruf [tun <aktion> | gezeigt <gesperrt 0|1> <id>… | klang] ---------------------

func notrufBefehl(args []string, ordner string, client *http.Client, aus io.Writer) int {
	schreiben := func(v any) { data, _ := json.Marshal(v); fmt.Fprintln(aus, string(data)) }
	switch {
	case len(args) == 0:
		schreiben(NotrufAnsichtBauen(ordner, time.Now()))
	case args[0] == "tun" && len(args) == 2:
		_ = NotrufTun(ordner, args[1], client, time.Now()) // ein Fehler steht in der Ansicht
		schreiben(NotrufAnsichtBauen(ordner, time.Now()))
	case args[0] == "gezeigt" && len(args) > 2:
		if err := NotrufGezeigt(ordner, args[2:], args[1] == "1", client); err != nil {
			return 1
		}
	case args[0] == "klang" && len(args) == 1: // Dateien für die Tonausgabe des Systems
		d := benutzerOrdner()
		if d == "" {
			return 1
		}
		pfade := map[string]string{"lang": filepath.Join(d, "notruf-lang.wav"), "kurz": filepath.Join(d, "notruf-kurz.wav")}
		for name, pfad := range pfade {
			if schreibeAtomar(pfad, notrufKlang(name == "lang"), 0o600) != nil {
				return 1
			}
		}
		schreiben(pfade)
	default:
		return 2
	}
	return 0
}
