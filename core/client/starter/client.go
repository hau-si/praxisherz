package main

import (
	"bytes"
	"context"
	"crypto/sha256"
	"crypto/tls"
	"crypto/x509"
	"encoding/hex"
	"encoding/json"
	"encoding/pem"
	"errors"
	"fmt"
	"io"
	"net"
	"net/http"
	"net/url"
	"os"
	"path/filepath"
	"regexp"
	"strings"
	"sync/atomic"
	"time"
)

// Config entspricht client.json. Aktionen ordnet jeder Aktion aus T2med (praxisherz://?aktion=…) die Adresse des Moduls zu
// (Pfad auf dem Server).
type Config struct {
	ServerAdresse     string            `json:"server_url"`
	StarterSchluessel string            `json:"launcher_key"`
	CertSHA256        string            `json:"certificate_sha256"`
	Aktionen          map[string]string `json:"aktionen"`
	// ServerIPs: IPv4-Adressen des Servers. Kennt der PC den Servernamen nicht (kein Eintrag im Router oder in der hosts-Datei),
	// verbinden Agent und Starter über diese Adressen; das Zertifikat wird weiter auf den Servernamen geprüft.
	ServerIPs []string `json:"server_ips,omitempty"`
	// CA ist die Zertifizierungsstelle von Praxisherz (ca.crt neben client.json). Mit ihr bleibt die Verbindung auch nach einem neuen
	// Serverzertifikat (z. B. anderer Servername) gültig; der Fingerabdruck oben gilt weiter für ältere Pakete.
	CA *x509.Certificate `json:"-"`
	// GDT: Auftragsdateien von T2med (<PHxx>T2MD.gdt) → Aktion, für Module auf dem GDT-Weg (Agent ab 2.10.1, gdt.go).
	GDT map[string]string `json:"gdt,omitempty"`
	// Arbeitsplatz: Kennung dieses PCs in Praxisherz (keine Zugangsdaten); damit kommt das Ergebnis an diesen PC zurück.
	Arbeitsplatz string `json:"arbeitsplatz,omitempty"`
	// Tel: Pfad des Telefon-Moduls auf dem Server für Links tel:… (leer = kein Telefon-Modul; dann nimmt der Agent solche Links nicht an).
	Tel string `json:"tel,omitempty"`
	// Fenster: Aktionen, die an diesem PC ein Fenster zeigen, statt den Browser zu öffnen (offen.go).
	Fenster []string `json:"fenster,omitempty"`
}

var (
	aktionRe = regexp.MustCompile(`^[a-z0-9-]{1,30}$`)
	pathRe   = regexp.MustCompile(`^/[A-Za-z0-9._/-]{1,80}$`)
	keyRe    = regexp.MustCompile(`^[A-Za-z0-9._~+/=-]{16,200}$`)
	platzRe  = regexp.MustCompile(`^[0-9a-f]{16}$`)
)

func nowString() string { return time.Now().Format("2006-01-02 15:04:05") }

func loadConfig(file string) (*Config, error) {
	b, err := os.ReadFile(file)
	if err != nil {
		return nil, fmt.Errorf("client.json nicht lesbar: %w", err)
	}
	var c Config
	if err := json.Unmarshal(b, &c); err != nil {
		return nil, fmt.Errorf("client.json ungültig: %w", err)
	}
	// Ohne Aktionen (z. B. client.json eines älteren Pakets) verbindet sich der Agent trotzdem und holt sie mit dem Sollzustand;
	// ein Aufruf aus T2med mit unbekannter Aktion scheitert erst in parseLaunch.
	for s, p := range c.Aktionen {
		if !aktionRe.MatchString(s) || !pathRe.MatchString(p) || strings.Contains(p, "..") {
			return nil, fmt.Errorf("client.json: ungültiger Eintrag %q", s)
		}
	}
	u, err := url.Parse(c.ServerAdresse)
	if err != nil || u.Scheme != "https" || u.Host == "" || u.User != nil || (u.Path != "" && u.Path != "/") {
		return nil, errors.New("client.json: server_url muss eine https-Adresse ohne Pfad sein")
	}
	if !keyRe.MatchString(c.StarterSchluessel) {
		return nil, errors.New("client.json: launcher_key fehlt oder ist ungültig")
	}
	if c.CertSHA256 != "" {
		if _, err := hex.DecodeString(c.CertSHA256); err != nil || len(c.CertSHA256) != 64 {
			return nil, errors.New("client.json: certificate_sha256 ist ungültig")
		}
	}
	// Ungültige GDT-Einträge (z. B. die vertauschten Namen von Agent 2.10.0) nur weglassen: sonst verbindet sich der Agent nie wieder
	// und bekommt den richtigen Sollzustand nicht.
	for datei, aktion := range c.GDT {
		if !gdtAuftragRe.MatchString(datei) || !aktionRe.MatchString(aktion) {
			delete(c.GDT, datei)
		}
	}
	if c.Arbeitsplatz != "" && !platzRe.MatchString(c.Arbeitsplatz) {
		c.Arbeitsplatz = ""
	}
	if c.Tel != "" && (!pathRe.MatchString(c.Tel) || strings.Contains(c.Tel, "..")) {
		c.Tel = ""
	}
	c.CertSHA256 = strings.ToLower(c.CertSHA256)
	c.ServerIPs = nurIPv4(c.ServerIPs)
	if pem, err := os.ReadFile(filepath.Join(filepath.Dir(file), "ca.crt")); err == nil {
		c.CA = parseCA(pem)
	}
	return &c, nil
}

// Schema ist das einzige URL-Schema, über das T2med Praxisherz aufruft (ein Produkt, ein Eintrag; Vorgabe von T2med).
// Welches Modul und welche Funktion, sagt der Parameter „aktion“.
const Schema = "praxisherz"

// Launch ist der Inhalt des Aufrufs aus T2med.
type Launch struct {
	Aktion  string // leer: Aufruf ohne Aktion (Startseite von Praxisherz)
	Context string
	FHIRURL string
	Token   string
	Weiter  string // nur ohne Aktion: Pfad auf dem Server (Vorgabe „/“)
	Extra   map[string]string
}

var (
	contextRe   = regexp.MustCompile(`^[A-Za-z0-9._-]{1,128}$`)
	extraNameRe = regexp.MustCompile(`^[A-Za-z0-9_]+$`)
	// weiterRe: nur ein Pfad auf demselben Server (kein „//“, keine Leer- oder Steuerzeichen), höchstens 300 Zeichen.
	weiterRe = regexp.MustCompile(`^/[A-Za-z0-9/_.#=&%?-]{0,299}$`)
)

// parseLaunch zerlegt praxisherz://?aktion=…&kontextId=…&fhirBasisUrl=…&oAuthToken=…. Die Namen gelten ohne Rücksicht auf
// Groß- und Kleinschreibung (T2med setzt nur ${fhirBasisUrl} ein, der Integrationsleitfaden schreibt FHIRBasisUrl); context_id usw. gehen auch.
// Weitere einfache Parameter werden als Extra weitergegeben (höchstens 8). Ohne Aktion ist path leer.
func parseLaunch(raw string, cfg *Config) (*Launch, string, error) {
	u, err := url.Parse(raw)
	if err != nil || !strings.EqualFold(u.Scheme, Schema) {
		return nil, "", errors.New("unbekanntes Adressformat (erwartet praxisherz://…)")
	}
	q := map[string]string{}
	for k, v := range u.Query() {
		if n := strings.ToLower(k); len(v) > 0 && v[0] != "" && q[n] == "" {
			q[n] = v[0]
		}
	}
	pick := func(names ...string) string {
		for _, n := range names {
			if v := q[n]; v != "" {
				return v
			}
		}
		return ""
	}
	l := &Launch{Aktion: strings.ToLower(pick("aktion")), Context: pick("kontextid", "context_id"), FHIRURL: pick("fhirbasisurl", "fhir_base_url"),
		Token: pick("oauthtoken", "oauth_token"), Extra: map[string]string{}}
	if l.Aktion == "" {
		l.Weiter = "/"
		if w := pick("weiter"); weiterRe.MatchString(w) && !strings.HasPrefix(w, "//") {
			l.Weiter = w
		}
		return l, "", nil
	}
	if !aktionRe.MatchString(l.Aktion) {
		return nil, "", errors.New("die Aktion im Aufruf aus T2med ist ungültig")
	}
	path, ok := cfg.Aktionen[l.Aktion]
	if !ok {
		return nil, "", fmt.Errorf("die Funktion „%s“ ist auf dem Praxisherz-Server nicht installiert oder an diesem Arbeitsplatz noch nicht bekannt", l.Aktion)
	}
	if !contextRe.MatchString(l.Context) {
		return nil, "", errors.New("die Kontext-Kennung fehlt oder ist ungültig")
	}
	known := map[string]bool{"aktion": true, "kontextid": true, "context_id": true, "fhirbasisurl": true, "fhir_base_url": true, "oauthtoken": true, "oauth_token": true}
	for k, v := range u.Query() {
		if known[strings.ToLower(k)] || len(l.Extra) >= 8 || len(k) > 40 || len(v[0]) > 200 || !extraNameRe.MatchString(k) {
			continue
		}
		l.Extra[k] = v[0]
	}
	return l, path, nil
}

// nurIPv4: gültige IPv4-Adressen (höchstens 5), alles andere fällt weg.
func nurIPv4(liste []string) []string {
	var out []string
	for _, s := range liste {
		if ip := net.ParseIP(strings.TrimSpace(s)); ip != nil && ip.To4() != nil && len(out) < 5 {
			out = append(out, ip.To4().String())
		}
	}
	return out
}

// nameUnbekannt: Der PC kann den Namen nicht auflösen (Fehler der Namensauflösung, nicht etwa eine abgewiesene Verbindung).
func nameUnbekannt(err error) bool {
	var dns *net.DNSError
	return errors.As(err, &dns)
}

// LookupHost ist austauschbar (Tests).
var LookupHost = net.LookupHost

// nameFehlt merkt sich, dass die Verbindung zum Server eben über eine IP-Adresse gehen musste (Name am PC unbekannt).
// browserAdresse fragt dann nicht noch einmal: unter Windows dauert eine gescheiterte Namensauflösung oft mehrere Sekunden.
var nameFehlt atomic.Bool

// browserAdresse: Kennt der PC den Servernamen nicht, öffnet der Browser die Seite über die IP-Adresse des Servers (sie steht
// im Zertifikat). Sonst bleibt die Adresse unverändert.
func browserAdresse(link string, cfg *Config) string {
	ziel, err := url.Parse(link)
	if err != nil || len(cfg.ServerIPs) == 0 || net.ParseIP(ziel.Hostname()) != nil {
		return link
	}
	if !nameFehlt.Load() {
		if _, err := LookupHost(ziel.Hostname()); err == nil {
			return link
		}
	}
	if ziel.Port() != "" {
		ziel.Host = net.JoinHostPort(cfg.ServerIPs[0], ziel.Port())
	} else {
		ziel.Host = cfg.ServerIPs[0]
	}
	return ziel.String()
}

// pinnedClient prüft das Serverzertifikat über den Fingerabdruck (und Gültigkeit und Name), nicht über Zertifizierungsstellen.
func pinnedClient(cfg *Config) *http.Client {
	host := hostOnly(cfg.ServerAdresse)
	tr := &http.Transport{
		TLSClientConfig: &tls.Config{
			MinVersion:         tls.VersionTLS12,
			InsecureSkipVerify: true, // ersetzt durch die Prüfung unten
			VerifyPeerCertificate: func(raw [][]byte, _ [][]*x509.Certificate) error {
				if len(raw) == 0 {
					return errors.New("der Server hat kein Zertifikat geschickt")
				}
				sum := sha256.Sum256(raw[0])
				cert, err := x509.ParseCertificate(raw[0])
				if err != nil {
					return err
				}
				if hex.EncodeToString(sum[:]) != cfg.CertSHA256 {
					// Sonst muss das Zertifikat von der Zertifizierungsstelle von Praxisherz stammen (und nur von ihr).
					if cfg.CA == nil {
						return errors.New("das Zertifikat des Servers stimmt nicht mit dem eingerichteten überein")
					}
					pool := x509.NewCertPool()
					pool.AddCert(cfg.CA)
					if _, err := cert.Verify(x509.VerifyOptions{Roots: pool, DNSName: host, KeyUsages: []x509.ExtKeyUsage{x509.ExtKeyUsageServerAuth}}); err != nil {
						return errors.New("das Zertifikat des Servers stammt nicht von der Zertifizierungsstelle von Praxisherz")
					}
				}
				now := time.Now()
				if now.Compare(cert.NotBefore) < 0 || now.Compare(cert.NotAfter) > 0 {
					return errors.New("das Zertifikat des Servers ist abgelaufen oder noch nicht gültig")
				}
				if err := cert.VerifyHostname(host); err != nil {
					return errors.New("das Zertifikat passt nicht zum Servernamen")
				}
				return nil
			},
		},
		DisableKeepAlives: true,
		// Servername unbekannt: dieselbe Anfrage über die IP-Adressen des Servers (Host-Kopf und Zertifikatsprüfung bleiben beim Namen).
		DialContext: func(ctx context.Context, netz, adresse string) (net.Conn, error) {
			d := &net.Dialer{Timeout: 10 * time.Second}
			conn, err := d.DialContext(ctx, netz, adresse)
			if err == nil || !nameUnbekannt(err) {
				return conn, err
			}
			_, port, _ := net.SplitHostPort(adresse)
			for _, ip := range cfg.ServerIPs {
				if c, e := d.DialContext(ctx, netz, net.JoinHostPort(ip, port)); e == nil {
					nameFehlt.Store(true)
					return c, nil
				}
			}
			return nil, err
		},
	}
	return &http.Client{Transport: tr, Timeout: 20 * time.Second, CheckRedirect: func(*http.Request, []*http.Request) error { return http.ErrUseLastResponse }}
}

// parseCA liest eine PEM-Datei mit genau dem Zertifikat einer Zertifizierungsstelle (sonst nil).
func parseCA(data []byte) *x509.Certificate {
	b, _ := pem.Decode(data)
	if b == nil || b.Type != "CERTIFICATE" {
		return nil
	}
	c, err := x509.ParseCertificate(b.Bytes)
	if err != nil || !c.IsCA {
		return nil
	}
	return c
}

func hostOnly(serverURL string) string {
	u, _ := url.Parse(serverURL)
	h := u.Host
	if hh, _, err := net.SplitHostPort(h); err == nil {
		return hh
	}
	return h
}

// run schickt den Aufruf an das Modul und liefert den einmaligen Browserlink. client darf in Tests ersetzt werden.
func run(cfg *Config, raw string, client *http.Client) (string, error) {
	l, path, err := parseLaunch(raw, cfg)
	if err != nil {
		return "", err
	}
	if l.Aktion == "" {
		// Aufruf ohne Aktion (Eintrag „Praxisherz“ in T2med): Startseite öffnen, der Kontext geht nirgends hin.
		// Mit „weiter“ (Knopf „Diesen PC erkennen“ auf einer Seite von Praxisherz: praxisherz://?weiter=/konto%23arbeitsplatz) diese Seite;
		// browserOeffnen gibt dem Browser dabei seinen Arbeitsplatz mit.
		return strings.TrimRight(cfg.ServerAdresse, "/") + l.Weiter, nil
	}
	// aktion: welcher Einstieg aus T2med (ein Modul kann mehrere haben, z. B. Telefon: Akteneintrag und SMS).
	body := map[string]any{"action": "launch", "aktion": l.Aktion, "context_id": l.Context, "fhir_base_url": l.FHIRURL, "oauth_token": l.Token}
	if len(l.Extra) > 0 {
		body["extra"] = l.Extra
	}
	return starten(cfg, path, body, false, client)
}

// starten schickt den Aufruf an das Modul (Pfad aus client.json) und liefert den einmaligen Link. gdt: Auftrag als GDT-Datei
// (Kopf X-Praxisherz-Weg: gdt; die Basis lässt ihn nur für Module auf dem GDT-Weg durch).
func starten(cfg *Config, path string, body map[string]any, gdt bool, client *http.Client) (string, error) {
	if client == nil {
		client = pinnedClient(cfg)
	}
	payload, _ := json.Marshal(body)
	adresse := strings.TrimRight(cfg.ServerAdresse, "/") + path
	anfrageStart, err := http.NewRequest(http.MethodPost, adresse, bytes.NewReader(payload))
	if err != nil {
		return "", err
	}
	// Der Starter-Schlüssel weist den PC aus; die Basis prüft ihn vor dem Modul (nginx /_starter-pruefen).
	anfrageStart.Header = http.Header{
		"Content-Type":  {"application/json"},
		"Authorization": {"Bearer " + cfg.StarterSchluessel},
	}
	platzNennen(anfrageStart.Header, cfg)
	if gdt {
		anfrageStart.Header.Set("X-Praxisherz-Weg", "gdt")
	}
	antwort, err := client.Do(anfrageStart)
	if err != nil {
		return "", fmt.Errorf("der Server ist nicht erreichbar: %w", err)
	}
	defer antwort.Body.Close()
	roh, _ := io.ReadAll(io.LimitReader(antwort.Body, 64<<10))
	// Antwort des Moduls: {"url": …} bei Erfolg, sonst {"error": …}.
	var ergebnis struct {
		Link   string `json:"url"`
		Fehler string `json:"error"`
	}
	_ = json.Unmarshal(roh, &ergebnis)
	if antwort.StatusCode != http.StatusOK || ergebnis.Link == "" {
		grund := ergebnis.Fehler
		if grund == "" {
			grund = fmt.Sprintf("Antwort %d", antwort.StatusCode)
			if antwort.StatusCode == http.StatusForbidden {
				grund = "dieser PC ist in Praxisherz noch nicht freigegeben (Einrichtung → Arbeitsplätze) oder der Aufruf ist dort abgeschaltet (Einrichtung → T2med)"
			}
		}
		return "", fmt.Errorf("der Server lehnt den Start ab: %s", grund)
	}
	// Nur ein Link auf denselben Server wird geöffnet.
	link, err := url.Parse(ergebnis.Link)
	server, _ := url.Parse(cfg.ServerAdresse)
	if err != nil || link.Scheme != "https" || link.Host != server.Host {
		return "", errors.New("der Server hat einen unerwarteten Link geschickt")
	}
	return ergebnis.Link, nil
}

// platzNennen: Der Starter-Schlüssel gilt nur an freigegebenen PCs; die Basis erkennt den PC an seiner Kennung, sonst an der Adresse seines Agents.
func platzNennen(kopf http.Header, cfg *Config) {
	if platzRe.MatchString(cfg.Arbeitsplatz) {
		kopf.Set("X-Praxisherz-Platz", cfg.Arbeitsplatz)
	}
}

var koppelCodeRe = regexp.MustCompile(`^[0-9a-f]{32}$`)

// arbeitsplatzLink: Damit der Browser weiß, an welchem PC er läuft (für GDT-Ergebnisse und „Akte öffnen“), holt das Starterprogramm
// mit dem Starter-Schlüssel einen einmaligen Code (POST /starter-arbeitsplatz) und öffnet zuerst /arbeitsplatz/koppeln, das dann zur
// eigentlichen Seite weiterleitet. Ohne Arbeitsplatz-Kennung, bei fremdem Link oder jedem Fehler (z. B. älterer Server) bleibt der Link,
// wie er ist – der Aufruf soll daran nie scheitern.
func arbeitsplatzLink(cfg *Config, link string, client *http.Client) string {
	if !platzRe.MatchString(cfg.Arbeitsplatz) {
		return link
	}
	ziel, err := url.Parse(link)
	server, err2 := url.Parse(cfg.ServerAdresse)
	if err != nil || err2 != nil || ziel.Scheme != "https" || ziel.Host != server.Host {
		return link
	}
	if client == nil {
		client = pinnedClient(cfg)
	}
	payload, _ := json.Marshal(map[string]string{"arbeitsplatz": cfg.Arbeitsplatz})
	anfrage, err := http.NewRequest(http.MethodPost, strings.TrimRight(cfg.ServerAdresse, "/")+"/starter-arbeitsplatz", bytes.NewReader(payload))
	if err != nil {
		return link
	}
	anfrage.Header = http.Header{"Content-Type": {"application/json"}, "Authorization": {"Bearer " + cfg.StarterSchluessel}}
	antwort, err := client.Do(anfrage)
	if err != nil {
		return link
	}
	defer antwort.Body.Close()
	var e struct {
		Code string `json:"code"`
	}
	roh, _ := io.ReadAll(io.LimitReader(antwort.Body, 4096))
	if antwort.StatusCode != http.StatusOK || json.Unmarshal(roh, &e) != nil || !koppelCodeRe.MatchString(e.Code) {
		return link
	}
	weiter := ziel.EscapedPath()
	if weiter == "" {
		weiter = "/"
	}
	if ziel.RawQuery != "" {
		weiter += "?" + ziel.RawQuery
	}
	if ziel.Fragment != "" {
		weiter += "#" + ziel.EscapedFragment()
	}
	k := url.URL{Scheme: ziel.Scheme, Host: ziel.Host, Path: "/arbeitsplatz/koppeln", RawQuery: url.Values{"code": {e.Code}, "weiter": {weiter}}.Encode()}
	return k.String()
}

// browserOeffnen: Seite von Praxisherz im Browser öffnen – mit Arbeitsplatz (arbeitsplatzLink) und, wenn der PC den Servernamen
// nicht kennt, über die IP-Adresse (browserAdresse).
func browserOeffnen(cfg *Config, link string) error {
	ziel := browserAdresse(arbeitsplatzLink(cfg, link, nil), cfg)
	if eigenesFenster(link) {
		return fensterOeffnen(ziel, dokuFensterGross)
	}
	return openBrowser(ziel)
}
