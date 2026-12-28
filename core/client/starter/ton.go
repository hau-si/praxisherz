package main

// Telefonieren im Agent, Teil der Person: läuft im Programm am Symbol (tray). Die Telefonie selbst (SIP, WebRTC) macht eine unsichtbare Seite im
// Browser der Person (ton/ton.js); dieses Programm liefert ihr Dateien, Zugang und Befehle über 127.0.0.1 und reicht ihre Verbindung zur Anlage an den
// Dienst weiter (dienst_telefon.go). Die Fenster (symbol-*.py|js) fragen über einen eigenen Kanal im privaten Ordner der Person (ton_skript.go).
//
// Sicherheit: Die Adresse der Seite enthält einen Zufallsschlüssel je Start, geprüft werden dazu Host und Origin. Namen, Nummern und das Passwort der
// Nebenstelle stehen nur im Speicher; in Dateien steht nur die Lage („klingelt“) mit einer laufenden Nummer. Von selbst angenommen wird nur, was die Person an
// diesem Rechner in Praxisherz gewählt hat.

import (
	"bytes"
	"context"
	"crypto/rand"
	"crypto/subtle"
	"embed"
	"encoding/base64"
	"encoding/hex"
	"encoding/json"
	"errors"
	"fmt"
	"io"
	"log"
	"net"
	"net/http"
	"net/http/httputil"
	"net/url"
	"os"
	"os/signal"
	"path/filepath"
	"regexp"
	"strings"
	"sync"
	"syscall"
	"time"
)

//go:embed ton/index.html ton/ton.js ton/jssip.js
var tonDateien embed.FS

const (
	tonDa       = 15 * time.Second // Lebenszeichen an den Server
	tonStandAlt = 30 * time.Second // so oft wird der Server gefragt, ob dieser Rechner telefonieren kann
	tonStart    = 25 * time.Second // so lange darf der Browser zum Laden der Seite brauchen
	tonStill    = 20 * time.Second // so lange darf die Seite nichts melden
	tonRuhe     = 10 * time.Minute // nach fünf Fehlschlägen: Pause bis zum nächsten Versuch
)

// Warten nach dem ersten, zweiten … Fehlschlag.
var tonPausen = []time.Duration{2 * time.Second, 5 * time.Second, 15 * time.Second, time.Minute, tonRuhe}

// TonGespraech: das laufende Gespräch, wie es die Seite meldet.
type TonGespraech struct {
	ID        string `json:"id"`
	Richtung  string `json:"richtung"` // ein | aus
	Nummer    string `json:"nummer"`
	Name      string `json:"name"`
	Seit      int64  `json:"seit"`
	Stumm     bool   `json:"stumm"`
	Gehalten  bool   `json:"gehalten"`
	Annehmend bool   `json:"annehmend"`
	Getrennt  bool   `json:"getrennt"` // Headset abgezogen: Ton ist aus, bis jemand „Über Lautsprecher weiter“ klickt oder es wieder steckt
	Rueck     string `json:"rueckfrage"`
	RueckName string `json:"rueckfrage_name"`
}

// TonStand: Antwort an die Fenster.
type TonStand struct {
	Ok         bool          `json:"ok"`
	Moeglich   bool          `json:"moeglich"` // Symbole „Tischtelefon | dieser Rechner“ zeigen
	Aktiv      string        `json:"aktiv"`    // rechner | tisch | ''
	Lage       string        `json:"lage"`     // aus | startet | bereit | klingelt | waehlt | gespraech | gestoert
	Grund      string        `json:"grund"`
	Name       string        `json:"name"`
	Nummer     string        `json:"nummer"`
	Tisch      string        `json:"tisch"` // Tischtelefon am Platz („Empfang (201)“), leer = keines
	Text       string        `json:"text"`  // kurze Meldung („Besetzt“)
	Gespraech  *TonGespraech `json:"gespraech"`
	Uebernimmt bool          `json:"uebernehmen"` // anderswo aktiv: Klick übernimmt
	Geraete    *TonGeraete   `json:"geraete,omitempty"`
}

// TonWahl: gewählte Geräte nach Namen (leer = Standardgerät des Systems). Kennungen des Browsers wechseln mit jeder Adresse.
type TonWahl struct {
	Mik   string `json:"mik"`
	Hoer  string `json:"hoer"`
	Kling string `json:"kling"`
}

// TonGeraete: angesteckte Geräte und die Wahl, für die Fenster.
type TonGeraete struct {
	Mik  []string `json:"mik"`
	Hoer []string `json:"hoer"`
	Wahl TonWahl  `json:"wahl"`
}

func (w *TonWahl) feld(was string) *string {
	return map[string]*string{"mik": &w.Mik, "hoer": &w.Hoer, "kling": &w.Kling}[was]
}

type tonSeite struct { // Meldung der Seite (POST stand)
	Angemeldet bool          `json:"angemeldet"`
	Lage       string        `json:"lage"`
	Fehler     string        `json:"fehler"`
	Text       string        `json:"text"`
	Gespraech  *TonGespraech `json:"gespraech"`
	Mik        []string      `json:"mik"`
	Hoer       []string      `json:"hoer"`
	Fehlt      []string      `json:"fehlt"` // gewählte Geräte, die nicht angesteckt sind
}

type tonZugang struct {
	Nummer   string  `json:"nummer"`
	Name     string  `json:"name"`
	Passwort string  `json:"passwort"`
	Geraete  TonWahl `json:"geraete"`
}

// tonLauf: ein Start des Browsers mit eigener Adresse.
type tonLauf struct {
	schluessel, fenster string
	port                int
	server              *http.Server
	zugang              *tonZugang // wird genau einmal ausgegeben
	nummer, name        string
	befehle             chan []byte
	offen               bool // Seite hört auf Befehle
	seit, gemeldet      time.Time
	letztesDa           time.Time
	ende                chan struct{}
	stand               tonSeite
}

// Ton: Telefon dieser Person an diesem Rechner.
type Ton struct {
	mu                      sync.Mutex
	ordner                  string // Datenordner des Agents (Socket des Dienstes)
	eigen                   string // privater Ordner der Person
	jetzt                   func() time.Time
	fragen                  func(aktion string, daten map[string]any) (map[string]any, error)
	browser                 func(adresse string) error // startet den unsichtbaren Browser
	browserZu               func()
	wecken                  chan struct{}
	wahl                    string // rechner | aus | '' (noch nie gewählt)
	geraete                 TonWahl
	moeglich, eingeschaltet bool
	name, nummer, tisch     string
	belegt                  bool // in einem Telefonfenster oder an anderer Stelle aktiv
	gefragt                 time.Time
	fehl                    int
	pauseBis                time.Time
	grund                   string
	melden                  func(text string) // fürs Protokoll: warum das Telefon hier gerade nicht geht (nie Namen oder Nummern)
	standFehl               int
	gemeldetWarum           string
	serverGesagt            bool // tonServerText steht seit dem Start schon im Protokoll
	lauf                    *tonLauf
	lfd                     int
	lageAlt                 string
}

func tonOrdner() string {
	d, err := os.UserCacheDir()
	if err != nil || d == "" {
		return ""
	}
	d = filepath.Join(d, "Praxisherz", "Telefon")
	if os.MkdirAll(d, 0o700) != nil || os.Chmod(d, 0o700) != nil {
		return ""
	}
	return d
}

func neuesTon(ordner, eigen string) *Ton {
	t := &Ton{ordner: ordner, eigen: eigen, jetzt: time.Now, wecken: make(chan struct{}, 1)}
	t.fragen = t.dienstFragen
	t.melden = func(text string) { symbolMelden(ordner, "Telefon an diesem Rechner: %s", text) }
	t.browser = func(adresse string) error { return tonBrowserStarten(eigen, adresse) }
	t.browserZu = func() { tonBrowserBeenden(eigen) }
	if roh, err := os.ReadFile(filepath.Join(eigen, "wahl")); err == nil {
		if w := strings.TrimSpace(string(roh)); w == "rechner" || w == "aus" {
			t.wahl = w
		}
	}
	if roh, err := os.ReadFile(filepath.Join(eigen, "geraete.json")); err == nil {
		_ = json.Unmarshal(roh, &t.geraete)
	}
	return t
}

// tonStarten: im Prozess des Symbols; nil, wenn es den Kanal auf diesem System nicht gibt.
func tonStarten(ordner string) *Ton {
	eigen := tonOrdner()
	if eigen == "" || !tonGeht {
		return nil
	}
	t := neuesTon(ordner, eigen)
	t.browserZu() // Reste eines Absturzes
	if err := t.skriptKanal(); err != nil {
		t.melden("nicht möglich (" + err.Error() + ")")
		return nil
	}
	ende := make(chan os.Signal, 1)
	signal.Notify(ende, syscall.SIGTERM, syscall.SIGHUP, syscall.SIGINT)
	go func() { // Abmelden am Rechner: auflegen und den unsichtbaren Browser mitnehmen
		<-ende
		t.Schluss()
		os.Exit(0)
	}()
	go func() {
		for {
			t.schritt()
			select {
			case <-t.wecken:
			case <-time.After(time.Second):
			}
		}
	}()
	return t
}

func (t *Ton) wecke() {
	select {
	case t.wecken <- struct{}{}:
	default:
	}
}

func dienstClient(ordner string) *http.Client {
	return &http.Client{Timeout: 45 * time.Second, Transport: &http.Transport{DisableKeepAlives: true,
		DialContext: func(context.Context, string, string) (net.Conn, error) { return kanalVerbinden(telefonSocket(ordner)) }}}
}

var errTonFern = errors.New("Der Praxisserver ist gerade nicht erreichbar.")

// tonFern: errTonFern mit der Ursache fürs Protokoll.
type tonFern struct{ warum string }

func (f *tonFern) Error() string { return errTonFern.Error() }
func (f *tonFern) Unwrap() error { return errTonFern }

// tonServerText: Auf einem Windows Server sitzt meist niemand an einem eigenen Platz; das Nein ist dort kein Fehler.
const tonServerText = "nicht eingerichtet. Das ist auf einem Server normal (HTTP 403, zum Beispiel per Remotedesktop)"

func tonAntwortWarum(code int) string {
	switch code {
	case http.StatusForbidden:
		if aufServer() {
			return tonServerText
		}
		return "abgelehnt (HTTP 403: Zertifikat dieses Rechners nicht eingetragen, Modul gesperrt oder kein Platz am Bildschirm, z. B. Remotedesktop)"
	case http.StatusNotFound:
		return "der Server kennt das noch nicht (HTTP 404: Modul Telefon ab 0.1.0-beta.198 nötig)"
	case http.StatusBadGateway:
		return fmt.Sprintf("Server am Port %s nicht erreichbar (Firewall?) oder Modul Telefon gestoppt (HTTP 502)", AgentPort)
	case http.StatusServiceUnavailable:
		return fmt.Sprintf("dieser Rechner ist noch nicht mit Zertifikat angemeldet (Port %s am Server frei?)", AgentPort)
	}
	return fmt.Sprintf("unerwartete Antwort (HTTP %d)", code)
}

// warumMelden: jeden neuen Grund einmal ins Protokoll, einen Fehler erst beim dritten Mal hintereinander (kurz weg ist normal). warum = "" heißt: geht wieder.
func (t *Ton) warumMelden(warum string, fehler bool) {
	t.mu.Lock()
	if fehler {
		t.standFehl++
	} else {
		t.standFehl = 0
	}
	still := warum == t.gemeldetWarum || (fehler && t.standFehl < 3)
	if !still {
		if warum == "" && t.gemeldetWarum == tonServerText { // war kein Fehler, also auch kein „geht wieder“
			still = true
		}
		t.gemeldetWarum = warum
		if warum == tonServerText {
			still, t.serverGesagt = t.serverGesagt, true
		}
	}
	t.mu.Unlock()
	if still || t.melden == nil {
		return
	}
	if warum == "" {
		warum = "geht wieder"
	}
	t.melden(warum)
}

// dienstFragen: Frage an das Telefon-Modul über den Dienst. Ein „nein“ des Servers (ok = false) kommt als Fehler mit seinem Text.
func (t *Ton) dienstFragen(aktion string, daten map[string]any) (map[string]any, error) {
	if daten == nil {
		daten = map[string]any{}
	}
	daten["action"] = aktion
	roh, _ := json.Marshal(daten)
	r, err := dienstClient(t.ordner).Post("http://praxisherz/telefon", "application/json", bytes.NewReader(roh))
	if err != nil {
		var u *url.Error
		if errors.As(err, &u) {
			err = u.Err
		}
		return nil, &tonFern{"Agent-Dienst nicht erreichbar (" + err.Error() + ")"}
	}
	defer r.Body.Close()
	var a map[string]any
	if json.NewDecoder(io.LimitReader(r.Body, 256<<10)).Decode(&a) != nil || a == nil {
		return nil, &tonFern{tonAntwortWarum(r.StatusCode)}
	}
	if ok, _ := a["ok"].(bool); !ok {
		text, _ := a["text"].(string)
		if text = telText(text, 200); text == "" {
			text = "Das hat nicht geklappt."
		}
		return a, errors.New(text)
	}
	return a, nil
}

func zufall(n int) []byte {
	b := make([]byte, n)
	if _, err := rand.Read(b); err != nil {
		panic(err) // ohne Zufall kein Schlüssel
	}
	return b
}

// ---- Schleife ----

func (t *Ton) soll() bool { return t.gewaehlt() && !t.belegt }

// gewaehlt: Soll dieser Rechner das Telefon sein? Steht ein Tischtelefon am Platz, ist es die Vorgabe, bis die Person hier „dieser Rechner“ wählt.
func (t *Ton) gewaehlt() bool {
	return t.moeglich && (t.wahl == "rechner" || (t.wahl == "" && t.eingeschaltet && t.tisch == ""))
}

// schritt: eine Runde (jede Sekunde und nach einem Klick). Fragen an den Server laufen ohne Sperre.
func (t *Ton) schritt() {
	jetzt := t.jetzt()
	t.mu.Lock()
	frage := t.gefragt.IsZero() || jetzt.Sub(t.gefragt) >= tonStandAlt
	if frage {
		t.gefragt = jetzt
	}
	t.mu.Unlock()
	if frage {
		a, err := t.fragen("stand", nil)
		t.mu.Lock()
		if err == nil {
			t.moeglich, _ = a["moeglich"].(bool)
			t.eingeschaltet, _ = a["eingeschaltet"].(bool)
			t.name, t.nummer = telText(fmt.Sprint(a["name"]), 40), telText(fmt.Sprint(a["nummer"]), 12)
			t.tisch = ""
			if m, ok := a["tisch"].(map[string]any); ok {
				t.tisch = telText(fmt.Sprintf("%v (%v)", m["name"], m["nummer"]), 60)
			}
		}
		geht := t.moeglich
		if err != nil && t.standFehl < 2 {
			t.gefragt = jetzt.Add(5*time.Second - tonStandAlt) // bald noch einmal, nicht erst nach einer halben Minute
		}
		t.mu.Unlock()
		var fern *tonFern
		switch {
		case errors.As(err, &fern):
			t.warumMelden(fern.warum, true)
		case err != nil:
			t.warumMelden(err.Error(), true)
		case !geht:
			t.warumMelden("Die Telefonanlage ist noch nicht eingerichtet.", false)
		default:
			t.warumMelden("", false)
		}
	}
	t.mu.Lock()
	l := t.lauf
	soll := t.soll()
	warten := jetzt.Before(t.pauseBis)
	t.mu.Unlock()
	switch {
	case l == nil && !warten && (soll || (frage && t.nurBelegt())): // Telefonfenster inzwischen zu? Dann übernimmt der Agent wieder
		t.einschalten(false)
	case l != nil && !soll && !t.imGespraech():
		t.beenden("")
	case l != nil:
		t.pflegen(l, jetzt)
	}
	t.lageMelden()
}

func (t *Ton) nurBelegt() bool {
	t.mu.Lock()
	defer t.mu.Unlock()
	return t.belegt && t.gewaehlt()
}

// Schluss: Das Programm am Symbol endet (Abmelden, Aktualisierung).
func (t *Ton) Schluss() {
	if t != nil {
		t.beenden("")
	}
}

func (t *Ton) imGespraech() bool {
	if t == nil {
		return false
	}
	t.mu.Lock()
	defer t.mu.Unlock()
	return t.lauf != nil && t.lauf.offen && t.lauf.stand.Gespraech != nil
}

func (t *Ton) pflegen(l *tonLauf, jetzt time.Time) {
	t.mu.Lock()
	da := jetzt.Sub(l.letztesDa) >= tonDa
	if da {
		l.letztesDa = jetzt
	}
	tot := (!l.offen && jetzt.Sub(l.seit) > tonStart) || (l.offen && jetzt.Sub(l.gemeldet) > tonStill)
	select {
	case <-l.ende:
		tot = true
	default:
	}
	t.mu.Unlock()
	if tot {
		t.beenden("Das Telefon an diesem Rechner startet neu.")
		t.fehlschlag(jetzt)
		return
	}
	if !da {
		return
	}
	a, err := t.fragen("da", map[string]any{"fenster": l.fenster})
	if err != nil {
		return // Server kurz weg: die Seite verbindet sich selbst wieder
	}
	gilt, _ := a["gilt"].(bool)
	an, _ := a["eingeschaltet"].(bool)
	if gilt {
		return
	}
	t.mu.Lock()
	t.eingeschaltet = an
	if an {
		t.belegt, t.grund = true, "Das Telefon ist gerade in einem Telefonfenster geöffnet."
	} else {
		t.wahl = "aus" // in den Telefon-Einstellungen entfernt
		t.grund = "Dieser Rechner wurde in den Telefon-Einstellungen entfernt."
	}
	t.mu.Unlock()
}

func (t *Ton) fehlschlag(jetzt time.Time) {
	t.mu.Lock()
	defer t.mu.Unlock()
	t.pauseBis = jetzt.Add(tonPausen[min(t.fehl, len(tonPausen)-1)])
	t.fehl++
}

// einschalten holt den Zugang und startet den Browser.
func (t *Ton) einschalten(uebernehmen bool) {
	fenster := hex.EncodeToString(zufall(16))
	a, err := t.fragen("einschalten", map[string]any{"fenster": fenster, "uebernehmen": uebernehmen})
	jetzt := t.jetzt()
	if err != nil {
		t.mu.Lock()
		t.grund = err.Error()
		t.mu.Unlock()
		t.fehlschlag(jetzt)
		return
	}
	if b, _ := a["belegt"].(bool); b {
		t.mu.Lock()
		t.belegt, t.grund = true, "Das Telefon ist gerade in einem Telefonfenster geöffnet."
		t.mu.Unlock()
		return
	}
	z := &tonZugang{}
	z.Nummer, _ = a["nummer"].(string)
	z.Name, _ = a["name"].(string)
	z.Passwort, _ = a["passwort"].(string)
	l := &tonLauf{schluessel: base64.RawURLEncoding.EncodeToString(zufall(32)), fenster: fenster, zugang: z, nummer: z.Nummer, name: z.Name,
		befehle: make(chan []byte, 16), ende: make(chan struct{}), seit: jetzt, gemeldet: jetzt, letztesDa: jetzt}
	err = t.oeffnen(l)
	if err == nil {
		t.mu.Lock()
		t.lauf, t.eingeschaltet, t.belegt, t.grund = l, true, false, ""
		t.mu.Unlock()
		err = t.browser(l.adresse())
	}
	if err != nil {
		t.beenden(err.Error())
		t.fehlschlag(jetzt)
	}
}

// beenden: Seite abmelden (sie legt auf), Browser schließen, Server Bescheid geben.
func (t *Ton) beenden(grund string) {
	t.mu.Lock()
	l := t.lauf
	t.lauf = nil
	if grund != "" {
		t.grund = grund
	}
	t.mu.Unlock()
	if l == nil {
		return
	}
	if l.offen {
		select {
		case l.befehle <- []byte(`{"was":"ende"}`):
			for i := 0; i < 20; i++ { // die Seite meldet sich ab und schließt den Kanal
				select {
				case <-l.ende:
					i = 20
				case <-time.After(100 * time.Millisecond):
				}
			}
			time.Sleep(TonAbmelden)
		default:
		}
	}
	t.browserZu()
	_ = l.server.Close()
	_, _ = t.fragen("aus", map[string]any{"fenster": l.fenster})
}

// TonAbmelden: so lange bekommt die Seite noch Zeit, sich bei der Anlage abzumelden (ton.js schluss).
var TonAbmelden = 800 * time.Millisecond

// ---- Seite im Browser: nur 127.0.0.1, nur mit dem Schlüssel dieses Starts ----

func (l *tonLauf) host() string    { return fmt.Sprintf("127.0.0.1:%d", l.port) }
func (l *tonLauf) adresse() string { return "http://" + l.host() + "/" + l.schluessel + "/" }

func (l *tonLauf) erlaubt(r *http.Request) (string, bool) {
	ip, _, err := net.SplitHostPort(r.RemoteAddr)
	if err != nil || !net.ParseIP(ip).IsLoopback() || r.Host != l.host() {
		return "", false
	}
	teile := strings.SplitN(r.URL.Path, "/", 3)
	if len(teile) != 3 || subtle.ConstantTimeCompare([]byte(teile[1]), []byte(l.schluessel)) != 1 {
		return "", false
	}
	if (r.Method != http.MethodGet || teile[2] == "ws") && r.Header.Get("Origin") != "http://"+l.host() {
		return "", false
	}
	return teile[2], true
}

func (t *Ton) oeffnen(l *tonLauf) error {
	horch, err := net.Listen("tcp4", "127.0.0.1:0")
	if err != nil {
		return errors.New("Das Telefon an diesem Rechner lässt sich nicht starten.")
	}
	l.port = horch.Addr().(*net.TCPAddr).Port
	l.server = &http.Server{ReadHeaderTimeout: 5 * time.Second, ErrorLog: log.New(io.Discard, "", 0), Handler: http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) { t.seite(l, w, r) })}
	go func() { _ = l.server.Serve(horch) }()
	return nil
}

func (t *Ton) seite(l *tonLauf, w http.ResponseWriter, r *http.Request) {
	was, ok := l.erlaubt(r)
	if !ok {
		w.WriteHeader(http.StatusNotFound)
		return
	}
	k := w.Header()
	k.Set("Cache-Control", "no-store")
	k.Set("Referrer-Policy", "no-referrer")
	k.Set("X-Content-Type-Options", "nosniff")
	k.Set("X-Frame-Options", "DENY")
	k.Set("Content-Security-Policy", "default-src 'none'; script-src 'self'; connect-src 'self' ws://"+l.host()+"; media-src 'self' blob: mediastream:; base-uri 'none'; form-action 'none'; frame-ancestors 'none'")
	datei := func(name, art string) {
		roh, _ := tonDateien.ReadFile("ton/" + name)
		k.Set("Content-Type", art)
		_, _ = w.Write(roh)
	}
	switch r.Method + " " + was {
	case "GET ":
		datei("index.html", "text/html; charset=utf-8")
	case "GET ton.js", "GET jssip.js":
		datei(was, "text/javascript; charset=utf-8")
	case "POST zugang":
		t.mu.Lock()
		z := l.zugang
		l.zugang = nil
		wahl := t.geraete
		t.mu.Unlock()
		if z == nil {
			w.WriteHeader(http.StatusGone)
			return
		}
		z.Geraete = wahl
		k.Set("Content-Type", "application/json")
		_ = json.NewEncoder(w).Encode(z)
	case "GET befehle":
		t.befehle(l, w, r)
	case "POST stand":
		var s tonSeite
		if json.NewDecoder(http.MaxBytesReader(w, r.Body, 32<<10)).Decode(&s) != nil {
			w.WriteHeader(http.StatusBadRequest)
			return
		}
		t.gemeldet(l, s)
		w.WriteHeader(http.StatusNoContent)
	case "GET ws":
		(&httputil.ReverseProxy{ErrorLog: log.New(io.Discard, "", 0), Transport: dienstClient(t.ordner).Transport,
			Rewrite: func(p *httputil.ProxyRequest) {
				p.Out.URL, p.Out.Host = &url.URL{Scheme: "http", Host: "praxisherz", Path: "/telefon/ws"}, "praxisherz"
				p.Out.Header.Del("Origin")
				p.Out.Header.Del("Cookie")
			},
			ErrorHandler: func(w http.ResponseWriter, _ *http.Request, _ error) { w.WriteHeader(http.StatusBadGateway) },
		}).ServeHTTP(w, r)
	default:
		w.WriteHeader(http.StatusNotFound)
	}
}

// befehle: Kanal zur Seite (Server-Sent Events). Nur eine Seite je Start; endet er, ist dieser Start vorbei.
func (t *Ton) befehle(l *tonLauf, w http.ResponseWriter, r *http.Request) {
	f, ok := w.(http.Flusher)
	t.mu.Lock()
	schon := l.offen
	l.offen, l.gemeldet = true, t.jetzt()
	t.mu.Unlock()
	if schon || !ok {
		w.WriteHeader(http.StatusConflict)
		return
	}
	defer func() { close(l.ende); t.wecke() }()
	w.Header().Set("Content-Type", "text/event-stream")
	fmt.Fprint(w, ": da\n\n")
	f.Flush()
	for {
		select {
		case <-r.Context().Done():
			return
		case b := <-l.befehle:
			fmt.Fprintf(w, "data: %s\n\n", b)
		case <-time.After(10 * time.Second):
			fmt.Fprint(w, ": da\n\n")
		}
		f.Flush()
	}
}

var tonIDRe = regexp.MustCompile(`^[0-9a-f]{16}$`)

func (t *Ton) gemeldet(l *tonLauf, s tonSeite) {
	if g := s.Gespraech; g != nil {
		if !tonIDRe.MatchString(g.ID) {
			return
		}
		if g.Richtung != "aus" {
			g.Richtung = "ein"
		}
		g.Name, g.Nummer, g.RueckName = telText(g.Name, 80), telText(g.Nummer, 30), telText(g.RueckName, 80)
	}
	s.Text = telText(s.Text, 120)
	s.Mik, s.Hoer, s.Fehlt = tonNamen(s.Mik), tonNamen(s.Hoer), tonNamen(s.Fehlt)
	t.mu.Lock()
	l.stand, l.gemeldet = s, t.jetzt()
	if s.Angemeldet {
		t.fehl, t.pauseBis = 0, time.Time{}
	}
	t.mu.Unlock()
	t.lageMelden()
}

// tonNamen: Namen der Geräte vom Browser; unlesbare und zu lange fallen weg.
func tonNamen(liste []string) []string {
	aus := []string{}
	for _, n := range liste {
		if anzeigeText(n, 120) && len(aus) < 20 {
			aus = append(aus, n)
		}
	}
	return aus
}

// ---- Auskunft und Befehle ----

func (t *Ton) Stand() TonStand {
	t.mu.Lock()
	defer t.mu.Unlock()
	s := TonStand{Ok: true, Moeglich: t.moeglich, Name: t.name, Nummer: t.nummer, Tisch: t.tisch, Lage: "aus", Grund: t.grund, Uebernimmt: t.belegt}
	an := t.soll()
	if t.tisch != "" {
		s.Aktiv = "tisch"
	}
	l := t.lauf
	if an || l != nil {
		s.Aktiv = "rechner"
		s.Lage = "startet"
		if t.fehl >= len(tonPausen) && l == nil {
			s.Lage = "gestoert"
		}
	}
	if l == nil {
		return s
	}
	s.Text = l.stand.Text
	switch l.stand.Fehler {
	case "mikrofon_fehlt":
		s.Grund = "Kein Mikrofon gefunden. Bitte das Headset einstecken."
	case "mikrofon_gesperrt":
		s.Grund = tonMikrofonHilfe
	case "verbindung", "anmeldung":
		s.Grund = "Keine Verbindung zur Telefonanlage. Es klingelt hier gerade nicht."
	}
	if s.Grund == "" && len(l.stand.Fehlt) > 0 {
		s.Grund = "Nicht angesteckt: " + strings.Join(l.stand.Fehlt, ", ") + ". Solange läuft der Ton über das System."
	}
	if len(l.stand.Mik)+len(l.stand.Hoer) > 0 {
		s.Geraete = &TonGeraete{Mik: l.stand.Mik, Hoer: l.stand.Hoer, Wahl: t.geraete}
	}
	if l.stand.Angemeldet || l.stand.Gespraech != nil {
		s.Lage = "bereit"
	}
	if g := l.stand.Gespraech; g != nil && l.offen {
		kopie := *g
		s.Gespraech, s.Lage = &kopie, l.stand.Lage
	}
	return s
}

// Uebernimmt: Telefoniert dieser Rechner im Agent (oder ist er gerade dabei)? Dann öffnet sich das Telefonfenster nicht von selbst.
func (t *Ton) Uebernimmt() bool {
	if t == nil {
		return false
	}
	s := t.Stand()
	t.mu.Lock()
	aus := t.moeglich && t.wahl == "aus"
	t.mu.Unlock()
	return aus || (s.Aktiv == "rechner" && s.Lage != "gestoert")
}

// Geraet: Klick auf „Tischtelefon“ oder „Dieser Rechner“. Gilt ab dem nächsten Anruf; ein laufendes Gespräch geht zu Ende.
func (t *Ton) Geraet(welches string) error {
	t.mu.Lock()
	if welches == "rechner" && !t.moeglich {
		t.mu.Unlock()
		return errors.New("Das Telefon an diesem Rechner geht gerade nicht. Der Praxisserver ist nicht erreichbar.")
	}
	holen := t.belegt
	t.wahl = map[bool]string{true: "rechner", false: "aus"}[welches == "rechner"]
	t.belegt, t.fehl, t.pauseBis, t.grund = false, 0, time.Time{}, ""
	wahl, l := t.wahl, t.lauf
	t.mu.Unlock()
	_ = os.WriteFile(filepath.Join(t.eigen, "wahl"), []byte(wahl+"\n"), 0o600)
	if holen && wahl == "rechner" && l == nil {
		t.einschalten(true)
	}
	t.wecke()
	return nil
}

var tonTasteRe = regexp.MustCompile(`^[0-9*#]$`)
var tonZielRe = regexp.MustCompile(`^[0-9]{2,30}$`)

// TonBefehl: Auftrag eines Fensters.
type TonBefehl struct {
	Was       string `json:"was"`
	Gespraech string `json:"gespraech,omitempty"`
	An        bool   `json:"an"`
	Taste     string `json:"taste,omitempty"`
	Nummer    string `json:"nummer,omitempty"`
	Name      string `json:"name,omitempty"`
	Wie       string `json:"wie,omitempty"`
	ID        string `json:"id,omitempty"` // Rückruf zu einem Eintrag der letzten Anrufer: Der Server nennt die Nummer
}

var errTonAus = errors.New("Dieser Rechner ist gerade nicht als Telefon eingeschaltet.")

func (t *Ton) Tun(b TonBefehl) error {
	s := t.Stand()
	if s.Aktiv != "rechner" {
		return errTonAus
	}
	switch b.Was {
	case "waehlen":
		if b.ID != "" {
			a, err := t.fragen("nummer", map[string]any{"id": b.ID})
			if err != nil {
				return err
			}
			b.Nummer, _ = a["nummer"].(string)
		}
		nr := strings.NewReplacer(" ", "", "-", "", "/", "", ".", "", "(", "", ")", "").Replace(b.Nummer)
		if strings.HasPrefix(nr, "+49") {
			nr = "0" + nr[3:]
		} else if strings.HasPrefix(nr, "+") {
			nr = "00" + nr[1:]
		}
		if !tonZielRe.MatchString(nr) {
			return errors.New("Bitte eine Telefonnummer eingeben.")
		}
		if s.Gespraech != nil {
			return errors.New("Bitte zuerst das laufende Gespräch beenden.")
		}
		if s.Lage != "bereit" {
			return errors.New("Das Telefon an diesem Rechner ist noch nicht verbunden.")
		}
		b = TonBefehl{Was: "waehlen", Nummer: nr, Name: telText(b.Name, 80)}
	case "geraete": // Wie = mik | hoer | kling, Name = Gerät ('' = Standardgerät des Systems)
		return t.geraetWaehlen(b.Wie, b.Name)
	case "annehmen", "ablehnen", "auflegen", "weiter", "stumm", "halten", "taste", "verbinden":
		if s.Gespraech == nil || b.Gespraech != s.Gespraech.ID {
			return errors.New("Dieser Anruf ist schon beendet.")
		}
		if b.Was == "taste" && !tonTasteRe.MatchString(b.Taste) {
			return errors.New("Unbekannte Taste.")
		}
		if b.Was == "verbinden" && (b.Wie == "direkt" || b.Wie == "ankuendigen") {
			liste, err := t.Telefone()
			if err != nil {
				return err
			}
			gut := false
			for _, z := range liste {
				if z.Nummer == b.Nummer {
					gut, b.Name = z.Frei || b.Wie == "ankuendigen", z.Name
				}
			}
			if !gut {
				return errors.New("Dort ist gerade besetzt oder niemand erreichbar. Der Anrufer bleibt hier.")
			}
		} else if b.Was == "verbinden" && b.Wie != "fertig" && b.Wie != "zurueck" {
			return errors.New("Unbekannter Auftrag.")
		}
	default:
		return errors.New("Unbekannter Auftrag.")
	}
	return t.schicken(b)
}

func (t *Ton) geraetWaehlen(was, name string) error {
	t.mu.Lock()
	w := t.geraete
	feld := w.feld(was)
	da := false
	if l := t.lauf; feld != nil && l != nil {
		liste := l.stand.Hoer
		if was == "mik" {
			liste = l.stand.Mik
		}
		for _, n := range liste {
			da = da || n == name
		}
	}
	if feld == nil || (name != "" && !da) {
		t.mu.Unlock()
		return errors.New("Dieses Gerät ist nicht mehr angesteckt.")
	}
	*feld = name
	t.geraete = w
	t.mu.Unlock()
	roh, _ := json.Marshal(w)
	if os.WriteFile(filepath.Join(t.eigen, "geraete.json"), roh, 0o600) != nil {
		return errors.New("Die Wahl konnte nicht gespeichert werden.")
	}
	defer t.lageMelden()
	return t.schicken(map[string]any{"was": "geraete", "wahl": w})
}

// schicken: Auftrag an die Seite im Browser.
func (t *Ton) schicken(b any) error {
	roh, _ := json.Marshal(b)
	t.mu.Lock()
	l := t.lauf
	t.mu.Unlock()
	if l == nil {
		return errTonAus
	}
	select {
	case l.befehle <- roh:
		return nil
	default:
		return errors.New("Das Telefon antwortet gerade nicht.")
	}
}

// TonZiel: Telefon zum Weiterverbinden.
type TonZiel struct {
	Nummer string `json:"nummer"`
	Name   string `json:"name"`
	Frei   bool   `json:"frei"`
}

func (t *Ton) Telefone() ([]TonZiel, error) {
	a, err := t.fragen("telefone", nil)
	if err != nil {
		return nil, err
	}
	roh, _ := json.Marshal(a["telefone"])
	var liste []TonZiel
	_ = json.Unmarshal(roh, &liste)
	aus := []TonZiel{}
	for _, z := range liste {
		if z.Name = telText(z.Name, 40); tonZielRe.MatchString(z.Nummer) && z.Name != "" {
			aus = append(aus, z)
		}
	}
	return aus, nil
}

// lageMelden: Datei „lage“ für die Skripte (sie sehen dort jede halbe Sekunde nach und fragen erst dann). Nur Zähler und Lage, nie Namen oder Nummern.
func (t *Ton) lageMelden() {
	s := t.Stand()
	roh, _ := json.Marshal(s)
	t.mu.Lock()
	defer t.mu.Unlock()
	if string(roh) == t.lageAlt {
		return
	}
	t.lageAlt = string(roh)
	t.lfd++
	datei := filepath.Join(t.eigen, "lage")
	if os.WriteFile(datei+".neu", []byte(fmt.Sprintf("{\"n\":%d,\"lage\":\"%s\"}\n", t.lfd, s.Lage)), 0o600) == nil {
		_ = os.Rename(datei+".neu", datei)
	}
}
