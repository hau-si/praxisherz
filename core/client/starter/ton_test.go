//go:build linux || darwin || windows

package main

import (
	"bufio"
	"encoding/json"
	"errors"
	"fmt"
	"io"
	"net/http"
	"net/http/httptest"
	"os"
	"path/filepath"
	"strings"
	"sync"
	"sync/atomic"
	"testing"
	"time"
)

type tonProbe struct {
	*Ton
	mu       sync.Mutex
	server   map[string]any // Antwort auf „stand“
	da       map[string]any
	belegt   bool
	fragenZu []string
	seite    string // Adresse des „Browsers“
	zu       int
	uhr      time.Time
}

func neueTonProbe(t *testing.T) *tonProbe {
	TonAbmelden = 0
	p := &tonProbe{uhr: time.Unix(1700000000, 0), server: map[string]any{"ok": true, "moeglich": true, "eingeschaltet": false, "name": "Büro", "nummer": ""}, da: map[string]any{"ok": true, "gilt": true, "eingeschaltet": true}}
	p.Ton = neuesTon(t.TempDir(), t.TempDir())
	p.jetzt = func() time.Time { p.mu.Lock(); defer p.mu.Unlock(); return p.uhr }
	p.fragen = func(was string, d map[string]any) (map[string]any, error) {
		p.mu.Lock()
		defer p.mu.Unlock()
		p.fragenZu = append(p.fragenZu, was)
		switch was {
		case "stand":
			return p.server, nil
		case "da":
			return p.da, nil
		case "einschalten":
			if p.belegt && d["uebernehmen"] != true {
				return map[string]any{"ok": true, "belegt": true}, nil
			}
			p.server["eingeschaltet"], p.belegt = true, false
			return map[string]any{"ok": true, "nummer": "202", "name": "Büro", "passwort": "geheim-geheim-geheim"}, nil
		case "telefone":
			return map[string]any{"ok": true, "telefone": []any{map[string]any{"nummer": "201", "name": "Empfang", "frei": true}, map[string]any{"nummer": "203", "name": "Labor", "frei": false}}}, nil
		case "nummer":
			return map[string]any{"ok": true, "nummer": "0301234567"}, nil
		}
		return map[string]any{"ok": true}, nil
	}
	p.browser = func(a string) error { p.mu.Lock(); defer p.mu.Unlock(); p.seite = a; return nil }
	p.browserZu = func() { p.mu.Lock(); defer p.mu.Unlock(); p.zu++ }
	return p
}

func (p *tonProbe) weiter(d time.Duration) {
	p.mu.Lock()
	p.uhr = p.uhr.Add(d)
	p.mu.Unlock()
	p.schritt()
}

func (p *tonProbe) ruf(t *testing.T, methode, pfad, koerper string, kopf map[string]string) (int, string) {
	t.Helper()
	r, _ := http.NewRequest(methode, p.seite+pfad, strings.NewReader(koerper))
	if methode == http.MethodPost {
		r.Header.Set("Origin", strings.TrimSuffix(p.seite[:strings.Index(p.seite[7:], "/")+7], "/"))
	}
	for k, v := range kopf {
		if k == "Host" {
			r.Host = v
		} else {
			r.Header.Set(k, v)
		}
	}
	a, err := http.DefaultTransport.RoundTrip(r)
	if err != nil {
		return 0, err.Error()
	}
	defer a.Body.Close()
	roh, _ := io.ReadAll(a.Body)
	return a.StatusCode, string(roh)
}

func (p *tonProbe) hoeren(t *testing.T) (*bufio.Scanner, func()) {
	t.Helper()
	a, err := http.Get(p.seite + "befehle")
	if err != nil || a.StatusCode != 200 {
		t.Fatal(err, a)
	}
	return bufio.NewScanner(a.Body), func() { a.Body.Close() }
}

func naechster(t *testing.T, s *bufio.Scanner) TonBefehl {
	t.Helper()
	for s.Scan() {
		if z, ok := strings.CutPrefix(s.Text(), "data: "); ok {
			var b TonBefehl
			if err := json.Unmarshal([]byte(z), &b); err != nil {
				t.Fatal(err)
			}
			return b
		}
	}
	t.Fatal("kein Befehl")
	return TonBefehl{}
}

func TestTonEinschaltenUndBedienen(t *testing.T) {
	p := neueTonProbe(t)
	p.schritt()
	if s := p.Stand(); s.Aktiv != "" || s.Lage != "aus" || !s.Moeglich || p.seite != "" {
		t.Fatalf("schaltet sich nie von selbst ein: %+v", s)
	}
	if err := p.Tun(TonBefehl{Was: "waehlen", Nummer: "0301234567"}); !errors.Is(err, errTonAus) {
		t.Fatal(err)
	}
	if err := p.Geraet("rechner"); err != nil {
		t.Fatal(err)
	}
	p.schritt()
	if !tonAdresseRe.MatchString(p.seite) || p.Stand().Lage != "startet" {
		t.Fatal(p.seite, p.Stand())
	}
	// Nur mit Schlüssel, richtigem Host und eigener Herkunft
	fremd := map[string]string{"Origin": "https://boese.example"}
	basis := p.seite
	if c, _ := p.ruf(t, "GET", "", "", map[string]string{"Host": "boese.example"}); c != 404 {
		t.Fatal("fremder Host", c)
	}
	if c, _ := p.ruf(t, "POST", "zugang", "{}", fremd); c != 404 {
		t.Fatal("fremde Herkunft", c)
	}
	if c, _ := p.ruf(t, "GET", "ws", "", fremd); c != 404 {
		t.Fatal("WebSocket von fremder Seite", c)
	}
	p.seite = basis[:len(basis)-5] + "AAAA/"
	if c, _ := p.ruf(t, "POST", "zugang", "{}", nil); c != 404 {
		t.Fatal("falscher Schlüssel", c)
	}
	p.seite = basis
	if c, b := p.ruf(t, "GET", "", "", nil); c != 200 || !strings.Contains(b, "ton.js") || strings.Contains(b, "geheim") {
		t.Fatal(c, b)
	}
	if c, b := p.ruf(t, "POST", "zugang", "{}", nil); c != 200 || !strings.Contains(b, `"passwort":"geheim-geheim-geheim"`) {
		t.Fatal(c, b)
	}
	if c, _ := p.ruf(t, "POST", "zugang", "{}", nil); c != 410 {
		t.Fatal("Zugang nur einmal", c)
	}
	horch, zu := p.hoeren(t)
	defer zu()
	if a, _ := http.Get(p.seite + "befehle"); a.StatusCode != 409 {
		t.Fatal("nur eine Seite")
	}
	p.ruf(t, "POST", "stand", `{"angemeldet":true,"lage":"bereit"}`, nil)
	if p.Stand().Lage != "bereit" {
		t.Fatal(p.Stand())
	}
	// Wählen: Nummer wie am Telefon; Rückruf holt die Nummer beim Server
	if err := p.Tun(TonBefehl{Was: "waehlen", Nummer: "+49 30 / 1234-567"}); err != nil {
		t.Fatal(err)
	}
	if b := naechster(t, horch); b.Was != "waehlen" || b.Nummer != "0301234567" {
		t.Fatal(b)
	}
	if err := p.Tun(TonBefehl{Was: "waehlen", ID: "0123456789abcdef"}); err != nil || naechster(t, horch).Nummer != "0301234567" {
		t.Fatal(err)
	}
	if p.Tun(TonBefehl{Was: "waehlen", Nummer: "abc"}) == nil || p.Tun(TonBefehl{Was: "ende"}) == nil {
		t.Fatal("Unsinn angenommen")
	}
	// Geräte: nur angesteckte, gemerkt nach Namen; ein fehlendes gewähltes nennt die unterste Zeile
	if p.Stand().Geraete != nil || p.Tun(TonBefehl{Was: "geraete", Wie: "hoer", Name: "Headset"}) == nil {
		t.Fatal("ohne gemeldete Geräte keine Auswahl")
	}
	p.ruf(t, "POST", "stand", `{"angemeldet":true,"lage":"bereit","mik":["Headset"],"hoer":["Headset","Boxen","a\nb"],"fehlt":["Altes Headset"]}`, nil)
	if s := p.Stand(); len(s.Geraete.Hoer) != 2 || !strings.HasPrefix(s.Grund, "Nicht angesteckt: Altes Headset.") || s.Lage != "bereit" {
		t.Fatalf("%+v", s)
	}
	if p.Tun(TonBefehl{Was: "geraete", Wie: "mik", Name: "Boxen"}) == nil || p.Tun(TonBefehl{Was: "geraete", Wie: "x"}) == nil {
		t.Fatal("falsches Gerät angenommen")
	}
	if err := p.Tun(TonBefehl{Was: "geraete", Wie: "hoer", Name: "Boxen"}); err != nil || naechster(t, horch).Was != "geraete" {
		t.Fatal(err)
	}
	if neuesTon(p.ordner, p.eigen).geraete.Hoer != "Boxen" || p.Stand().Geraete.Wahl.Hoer != "Boxen" {
		t.Fatal("Wahl nicht gemerkt")
	}
	// Gespräch: nur die gemeldete Kennung zählt
	p.ruf(t, "POST", "stand", `{"angemeldet":true,"lage":"klingelt","gespraech":{"id":"00112233aabbccdd","nummer":"0301234567","name":"Max Mustermann"}}`, nil)
	if s := p.Stand(); s.Lage != "klingelt" || s.Gespraech.Name != "Max Mustermann" {
		t.Fatal(s)
	}
	if p.Tun(TonBefehl{Was: "annehmen", Gespraech: "ffffffffffffffff"}) == nil {
		t.Fatal("altes Gespräch angenommen")
	}
	if p.Tun(TonBefehl{Was: "verbinden", Gespraech: "00112233aabbccdd", Wie: "direkt", Nummer: "203"}) == nil || p.Tun(TonBefehl{Was: "verbinden", Gespraech: "00112233aabbccdd", Wie: "direkt", Nummer: "0900123"}) == nil {
		t.Fatal("Verbinden zu besetztem oder fremdem Ziel")
	}
	if err := p.Tun(TonBefehl{Was: "verbinden", Gespraech: "00112233aabbccdd", Wie: "direkt", Nummer: "201"}); err != nil || naechster(t, horch).Name != "Empfang" {
		t.Fatal(err)
	}
	// Die Datei für die Fenster verrät nur die Lage
	roh, _ := os.ReadFile(filepath.Join(p.eigen, "lage"))
	if !strings.Contains(string(roh), `"lage":"klingelt"`) || strings.Contains(string(roh), "Muster") || strings.Contains(string(roh), "030") {
		t.Fatal(string(roh))
	}
	// Umschalten im Gespräch: es geht zu Ende, dann ist Schluss
	_ = p.Geraet("tisch")
	p.schritt()
	if p.lauf == nil {
		t.Fatal("Gespräch abgeschnitten")
	}
	p.ruf(t, "POST", "stand", `{"angemeldet":true,"lage":"bereit"}`, nil)
	fertig := make(chan struct{})
	go func() { p.schritt(); close(fertig) }()
	if naechster(t, horch).Was != "ende" {
		t.Fatal("Seite nicht abgemeldet")
	}
	zu()
	<-fertig
	if s := p.Stand(); s.Lage != "aus" || p.fragenZu[len(p.fragenZu)-1] != "aus" {
		t.Fatal(s, p.fragenZu)
	}
	if w, _ := os.ReadFile(filepath.Join(p.eigen, "wahl")); string(w) != "aus\n" {
		t.Fatal(string(w))
	}
}

func TestTonStoerungen(t *testing.T) {
	p := neueTonProbe(t)
	p.server["eingeschaltet"] = true // war schon einmal an oder vom Admin festgelegt: startet von selbst
	p.schritt()
	erste := p.seite
	if erste == "" || !p.Uebernimmt() {
		t.Fatal("startet nicht")
	}
	_, zu := p.hoeren(t)
	zu() // Browser abgestürzt
	for i := 0; i < 50 && p.lauf != nil; i++ {
		time.Sleep(10 * time.Millisecond)
		p.weiter(0)
	}
	if p.lauf != nil {
		t.Fatal("Absturz nicht bemerkt")
	}
	if c, _ := p.ruf(t, "GET", "", "", nil); c != 0 {
		t.Fatal("alte Adresse lebt noch", c)
	}
	p.weiter(3 * time.Second)
	if p.seite == erste || p.lauf == nil {
		t.Fatal("kein neuer Start mit neuem Schlüssel")
	}
	// Seite lädt nie: nach fünf Fehlschlägen gestört, dann darf sich das Telefonfenster öffnen
	for i := 0; i < 5; i++ {
		p.weiter(26 * time.Second)
		p.weiter(61 * time.Second)
	}
	if s := p.Stand(); s.Lage != "gestoert" || p.Uebernimmt() {
		t.Fatal(s)
	}
	// Telefonfenster offen: der Agent wartet; ist es zu, übernimmt er wieder
	p = neueTonProbe(t)
	p.server["eingeschaltet"], p.belegt = true, true
	p.schritt()
	if s := p.Stand(); s.Lage != "aus" || !s.Uebernimmt || p.lauf != nil {
		t.Fatal(s)
	}
	p.belegt = false
	p.weiter(31 * time.Second)
	if p.lauf == nil {
		t.Fatal("übernimmt nicht wieder")
	}
	// Vom Admin entfernt: aus, auch nach dem nächsten Start
	p.da = map[string]any{"ok": true, "gilt": false, "eingeschaltet": false}
	p.weiter(16 * time.Second)
	p.weiter(time.Second)
	if s := p.Stand(); s.Lage != "aus" || !strings.Contains(s.Grund, "entfernt") || p.lauf != nil {
		t.Fatal(s)
	}
	// Tischtelefon am Platz: Es ist die Vorgabe, auch wenn eine andere Person diesen Rechner schon eingeschaltet hat; die Wahl schaltet um
	p = neueTonProbe(t)
	p.server = map[string]any{"ok": true, "moeglich": true, "eingeschaltet": true, "name": "Büro", "nummer": "205", "tisch": map[string]any{"nummer": "201", "name": "Empfang"}}
	p.schritt()
	if s := p.Stand(); s.Aktiv != "tisch" || s.Lage != "aus" || s.Tisch != "Empfang (201)" || p.lauf != nil {
		t.Fatal(s)
	}
	if err := p.Geraet("rechner"); err != nil {
		t.Fatal(err)
	}
	p.schritt()
	if s := p.Stand(); s.Aktiv != "rechner" || p.lauf == nil {
		t.Fatal(s)
	}
	_ = p.Geraet("tisch")
	p.schritt()
	if s := p.Stand(); s.Aktiv != "tisch" || s.Lage != "aus" || p.lauf != nil {
		t.Fatal(s)
	}
}

func TestGleichesProgramm(t *testing.T) {
	a := `C:\Program Files\Praxisherz\praxisherz-starter.exe`
	if !gleichesProgramm(a, strings.ToLower(a)) || !gleichesProgramm(a, a+".alt-123") || gleichesProgramm(a, `C:\Temp\praxisherz-starter.exe`) || gleichesProgramm(a, "") {
		t.Fatal()
	}
}

func TestTonBrowserAdresse(t *testing.T) {
	d := t.TempDir()
	gut := "http://127.0.0.1:45678/" + strings.Repeat("a", 43) + "/"
	schalter, err := tonBrowserVorbereiten(d, gut)
	if err != nil || strings.Contains(strings.Join(schalter, " "), strings.Repeat("a", 43)) {
		t.Fatal("Schlüssel steht in der Prozessliste", err, schalter)
	}
	for _, x := range []string{"http://boese.example/", strings.Replace(gut, "127.0.0.1", "127.0.0.2", 1), gut + "\"</script>", strings.Replace(gut, "http", "https", 1)} {
		if _, err := tonBrowserVorbereiten(d, x); err == nil {
			t.Fatal(x)
		}
	}
	for _, s := range schalter {
		if strings.Contains(s, "remote-debugging") || s == "--no-sandbox" {
			t.Fatal(s)
		}
	}
}

// Der Dienst reicht nur der Person am Bildschirm durch und nur zwei Wege; wechselt sie, endet die Verbindung.
func TestTelefonKanal(t *testing.T) {
	PersonTakt = 20 * time.Millisecond
	var gesehen atomic.Value
	srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		gesehen.Store(r.Method + " " + r.URL.Path + " " + r.Header.Get("Authorization") + " " + r.Header.Get("Cookie") + r.Header.Get("Origin"))
		if r.Header.Get("Upgrade") == "" {
			fmt.Fprint(w, `{"ok":true}`)
			return
		}
		c, rw, _ := w.(http.Hijacker).Hijack()
		defer c.Close()
		fmt.Fprint(rw, "HTTP/1.1 101 Switching Protocols\r\nUpgrade: websocket\r\nConnection: Upgrade\r\n\r\n")
		rw.Flush()
		_, _ = io.Copy(c, rw)
	}))
	defer srv.Close()
	var person atomic.Uint32
	person.Store(testPerson())
	k := &TelefonKanal{person: func() (uint32, bool) { return person.Load(), true }}
	ordner := t.TempDir()
	l, err := kanalOeffnen(telefonSocket(ordner))
	if err != nil {
		t.Fatal(err)
	}
	stop := make(chan struct{})
	defer close(stop)
	k.starten(l, stop)
	c := dienstClient(ordner)
	post := func(pfad string) int {
		r, _ := http.NewRequest("POST", "http://x"+pfad, strings.NewReader("{}"))
		r.Header.Set("Cookie", "a=b")
		r.Header.Set("Authorization", "Bearer fremd")
		a, err := c.Do(r)
		if err != nil {
			t.Fatal(err)
		}
		a.Body.Close()
		return a.StatusCode
	}
	if post("/telefon") != 503 {
		t.Fatal("ohne Zugang")
	}
	k.Setzen(srv.URL, "/agent/telefon", "marke", &http.Client{Transport: &http.Transport{DisableKeepAlives: true}})
	if post("/telefon") != 200 || gesehen.Load() != "POST /agent/telefon Bearer marke " {
		t.Fatal(gesehen.Load())
	}
	if post("/agent/abholen") != 404 || post("/telefon/ws") != 404 {
		t.Fatal("fremder Weg")
	}
	conn, err := kanalVerbinden(telefonSocket(ordner))
	if err != nil {
		t.Fatal(err)
	}
	defer conn.Close()
	fmt.Fprint(conn, "GET /telefon/ws HTTP/1.1\r\nHost: x\r\nOrigin: http://boese.example\r\nUpgrade: websocket\r\nConnection: Upgrade\r\nSec-WebSocket-Key: eA==\r\nSec-WebSocket-Version: 13\r\n\r\n")
	rd := bufio.NewReader(conn)
	a, err := http.ReadResponse(rd, nil)
	if err != nil || a.StatusCode != 101 || gesehen.Load() != "GET /agent/telefon/ws Bearer marke " {
		t.Fatal(err, a, gesehen.Load())
	}
	fmt.Fprint(conn, "hallo")
	b := make([]byte, 5)
	if _, err := io.ReadFull(rd, b); err != nil || string(b) != "hallo" {
		t.Fatal(err, string(b))
	}
	person.Store(4242) // jemand anderes sitzt jetzt am Bildschirm
	_ = conn.SetReadDeadline(time.Now().Add(3 * time.Second))
	if _, err := rd.ReadByte(); err != io.EOF {
		t.Fatal("Verbindung der vorigen Person läuft weiter:", err)
	}
	if post("/telefon") != 403 {
		t.Fatal("fremde Person darf fragen")
	}
}

// Geht das Telefon hier nicht, steht der Grund im Protokoll: einmal je Grund, erst nach drei Fehlschlägen, und wenn es wieder geht.
func TestTonGrundImProtokoll(t *testing.T) {
	p := neueTonProbe(t)
	var zeilen []string
	p.melden = func(s string) { zeilen = append(zeilen, s) }
	echt, fehler := p.fragen, error(nil)
	p.fragen = func(was string, d map[string]any) (map[string]any, error) {
		if fehler != nil {
			return nil, fehler
		}
		return echt(was, d)
	}
	p.schritt()
	if len(zeilen) != 0 {
		t.Fatal(zeilen)
	}
	fehler = &tonFern{"Agent-Dienst nicht erreichbar (Access is denied.)"}
	for i := 0; i < 12; i++ {
		p.weiter(tonStandAlt)
	}
	if len(zeilen) != 1 || !strings.Contains(zeilen[0], "Access is denied") {
		t.Fatal(zeilen)
	}
	fehler = nil
	p.weiter(tonStandAlt)
	p.weiter(tonStandAlt)
	if len(zeilen) != 2 || zeilen[1] != "geht wieder" {
		t.Fatal(zeilen)
	}
	p.server["moeglich"] = false
	p.weiter(tonStandAlt)
	if len(zeilen) != 3 || !strings.Contains(zeilen[2], "nicht eingerichtet") {
		t.Fatal(zeilen)
	}
}

// Die Ursache kommt aus der Antwort des Dienstes; die Person sieht weiter nur „nicht erreichbar“.
func TestTonUrsache(t *testing.T) {
	ton := neuesTon(t.TempDir(), t.TempDir())
	_, err := ton.dienstFragen("stand", nil)
	var f *tonFern
	if !errors.As(err, &f) || !errors.Is(err, errTonFern) || err.Error() != errTonFern.Error() || !strings.HasPrefix(f.warum, "Agent-Dienst nicht erreichbar (") || strings.Contains(f.warum, "http://") {
		t.Fatalf("%v %+v", err, f)
	}
	for code, teil := range map[int]string{403: "403", 404: "beta.198", 502: "8444", 503: "Zertifikat", 500: "HTTP 500"} {
		if w := tonAntwortWarum(code); !strings.Contains(w, teil) {
			t.Error(code, w)
		}
	}
}
