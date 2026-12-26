package main

// Telefonieren im Agent, Teil des Dienstes (root): Er allein kennt Zugang und Zertifikat dieses Rechners. Dem Programm am Symbol der Person
// (ton.go) reicht er über einen lokalen Kanal genau zwei Dinge durch, beide zum Telefon-Modul am Zertifikats-Port:
//   - POST /telefon      Fragen (einschalten, Lebenszeichen, Telefone …)
//   - GET  /telefon/ws   die Verbindung zur Telefonanlage (WebSocket)
// Fragen darf nur, wer gerade am Bildschirm sitzt (kanal_*.go). Wechselt die Person, enden offene Verbindungen der vorigen sofort.
// Der Dienst schreibt dazu nichts ins Protokoll und behält nichts. Über denselben Kanal kommt das Fenster „Offene Ziffern“ (/offen, offen.go).

import (
	"context"
	"io"
	"log"
	"net"
	"net/http"
	"net/http/httputil"
	"net/url"
	"path/filepath"
	"strings"
	"sync"
	"sync/atomic"
	"time"
)

// telefonZiel: wohin der Dienst durchreicht (nil = Telefonieren im Agent geht gerade nicht).
type telefonZiel struct {
	adresse *url.URL // https://<server>:8444/agent/telefon
	token   string
	weg     http.RoundTripper
}

type uidSchluessel struct{}

// TelefonKanal nimmt die Fragen des Programms am Symbol an.
type TelefonKanal struct {
	ziel   atomic.Pointer[telefonZiel]
	person func() (uint32, bool) // wer sitzt am Bildschirm? (Tests: Ersatz)
	ziffer *OffenHalter          // Fenster „Offene Ziffern“
	mu     sync.Mutex
	offen  map[*context.CancelFunc]uint32 // offene Verbindungen zur Anlage
}

// PersonTakt: so oft prüft der Dienst bei offenen Verbindungen, ob noch dieselbe Person am Bildschirm sitzt.
var PersonTakt = 2 * time.Second

// Setzen: aktueller Zugang; leerer Pfad, kein eingetragenes Zertifikat = geht nicht.
func (k *TelefonKanal) Setzen(adresse, pfad, token string, client *http.Client) {
	u, err := url.Parse(adresse)
	if err != nil || pfad == "" || client == nil || client.Transport == nil {
		k.ziel.Store(nil)
		return
	}
	u.Path = pfad
	k.ziel.Store(&telefonZiel{adresse: u, token: token, weg: client.Transport})
}

func (k *TelefonKanal) darf(r *http.Request) (uint32, bool) {
	uid, ok := r.Context().Value(uidSchluessel{}).(uint32)
	if !ok {
		return 0, false
	}
	da, ok := k.person() // nennt nie root
	return uid, ok && da == uid
}

func (k *TelefonKanal) ServeHTTP(w http.ResponseWriter, r *http.Request) {
	uid, ok := k.darf(r)
	if !ok {
		http.Error(w, "", http.StatusForbidden)
		return
	}
	if k.ziffer != nil && strings.HasPrefix(r.URL.Path, "/offen") {
		k.ziffer.bedienen(w, r, uid)
		return
	}
	z := k.ziel.Load()
	if z == nil {
		http.Error(w, "", http.StatusServiceUnavailable)
		return
	}
	ziel := *z.adresse
	ws := false
	switch {
	case r.URL.Path == "/telefon" && r.Method == http.MethodPost:
		r.Body = http.MaxBytesReader(w, r.Body, 16<<10)
	case r.URL.Path == "/telefon/ws" && r.Method == http.MethodGet:
		ziel.Path += "/ws"
		ws = true
	default:
		http.NotFound(w, r)
		return
	}
	ctx, ende := context.WithCancel(r.Context())
	defer ende()
	if ws {
		k.mu.Lock()
		if k.offen == nil {
			k.offen = map[*context.CancelFunc]uint32{}
		}
		k.offen[&ende] = uid
		k.mu.Unlock()
		defer func() { k.mu.Lock(); delete(k.offen, &ende); k.mu.Unlock() }()
	} else {
		var zeit context.CancelFunc
		ctx, zeit = context.WithTimeout(ctx, 40*time.Second)
		defer zeit()
	}
	(&httputil.ReverseProxy{
		Transport: z.weg,
		ErrorLog:  log.New(io.Discard, "", 0),
		Rewrite: func(p *httputil.ProxyRequest) {
			p.Out.URL, p.Out.Host = &ziel, ziel.Host
			kopf := http.Header{"Authorization": {"Bearer " + z.token}, "User-Agent": {"Praxisherz"}}
			namen := []string{"Content-Type"}
			if ws {
				namen = []string{"Connection", "Upgrade", "Sec-Websocket-Key", "Sec-Websocket-Version", "Sec-Websocket-Protocol"}
			}
			for _, n := range namen {
				if v := p.In.Header.Get(n); v != "" {
					kopf.Set(n, v)
				}
			}
			p.Out.Header = kopf
		},
		ErrorHandler: func(w http.ResponseWriter, _ *http.Request, _ error) { http.Error(w, "", http.StatusBadGateway) },
	}).ServeHTTP(w, r.WithContext(ctx))
}

// aufpassen beendet Verbindungen, deren Person nicht mehr am Bildschirm sitzt.
func (k *TelefonKanal) aufpassen(stop <-chan struct{}) {
	for {
		select {
		case <-stop:
			return
		case <-time.After(PersonTakt):
		}
		k.mu.Lock()
		if len(k.offen) > 0 {
			da, ok := k.person()
			for ende, uid := range k.offen {
				if !ok || uid != da {
					(*ende)()
				}
			}
		}
		k.mu.Unlock()
	}
}

func telefonSocket(ordner string) string { return filepath.Join(ordner, "telefon.sock") }

// starten bedient den Kanal, bis stop schließt.
func (k *TelefonKanal) starten(l net.Listener, stop <-chan struct{}) {
	s := &http.Server{Handler: k, ReadHeaderTimeout: 5 * time.Second, ErrorLog: log.New(io.Discard, "", 0),
		ConnContext: func(ctx context.Context, c net.Conn) context.Context {
			if uid, ok := gegenstelle(c); ok {
				return context.WithValue(ctx, uidSchluessel{}, uid)
			}
			return ctx
		}}
	go func() { _ = s.Serve(l) }()
	go k.aufpassen(stop)
	if stop != nil {
		go func() { <-stop; _ = s.Close() }()
	}
}

// telefonPflegen (Schleife des Dienstes): Kanal einmal öffnen und dem Zugang folgen.
func (a *Agent) telefonPflegen(stop <-chan struct{}) {
	if a.telefon == nil {
		if a.telefonPfad == "" && a.offenPfad == "" {
			return
		}
		l, err := kanalOeffnen(telefonSocket(a.Ordner))
		if err != nil {
			if err != errKeinKanal {
				protokoll(a.Ordner, "Telefon im Agent: %v", err)
			}
			a.telefonPfad, a.offenPfad = "", "" // erst nach dem nächsten Sollzustand noch einmal
			return
		}
		if a.offen == nil {
			a.offen = offenStarten(a.Ordner, stop)
		}
		a.telefon = &TelefonKanal{person: personAmBildschirm, ziffer: a.offen}
		a.telefon.starten(l, stop)
	}
	if a.ac.Gebunden && a.mtls != nil {
		a.telefon.Setzen(mtlsAdresse(a.cfg.ServerAdresse, AgentPort), a.telefonPfad, a.ac.Token, a.mtls)
	} else {
		a.telefon.Setzen("", "", "", nil)
	}
	if a.ac.Gebunden && a.mtls != nil && a.offenPfad != "" {
		a.offen.Setzen(&offenZiel{adresse: mtlsAdresse(a.cfg.ServerAdresse, AgentPort) + a.offenPfad, token: a.ac.Token, client: a.mtls})
	} else {
		a.offen.Setzen(nil)
	}
}
