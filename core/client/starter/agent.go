package main

// Praxisherz-Agent: derselbe Starter läuft mit --dienst dauerhaft (Windows: geplante Aufgabe mit Systemrechten beim Start des PCs).
// Er fragt Praxisherz etwa alle zwei Sekunden nach Aufträgen und hält den PC auf dem Sollzustand von Praxisherz:
//   - Starterprogramm (Selbstaktualisierung, Prüfsumme aus Praxisherz),
//   - Aufrufe aus T2med (URL-Schema praxisherz://) und client.json für den Startermodus,
//   - Zertifizierungsstelle von Praxisherz (vertrauenswürdig für alle Benutzer),
//   - virtuelle Drucker der Module.
// Aufträge gibt es nur in festen Arten: „gdt“ (Akte in T2med öffnen: Datei in den festen GDT-Ordner schreiben) und „gdt2“
// (Ergebnis eines Moduls auf dem GDT-Weg: GDT-Datei und PDF in denselben Ordner, gdt.go).
// Der Agent startet keine Befehle aus Praxisherz und schreibt nur in seine eigenen Ordner.

import (
	"bytes"
	"context"
	"crypto/sha256"
	"encoding/hex"
	"encoding/json"
	"errors"
	"fmt"
	"io"
	"net"
	"net/http"
	"net/url"
	"os"
	"path/filepath"
	"regexp"
	"runtime"
	"strconv"
	"strings"
	"sync"
	"sync/atomic"
	"time"
)

// DruckerPause: Abstand zwischen zwei Versuchen, fehlende Drucker einzurichten.
var DruckerPause = 10 * time.Minute

// UpdatePause: Nach einer gescheiterten Selbstaktualisierung wird dieselbe Fassung erst nach dieser Zeit erneut geladen.
// Vorher lud der Agent alle 2 Sekunden neu, und das Symbol stand dauerhaft auf „wird aktualisiert“ (blau).
var UpdatePause = 10 * time.Minute

// DownloadFrist: so lange darf das Laden des neuen Programms höchstens dauern. Abgebrochen wird vorher nur, wenn DownloadStille
// lang keine Daten kommen (2.8.2: vorher galten feste 3 Minuten, über VPN zu kurz – „context deadline exceeded … reading body“).
var DownloadFrist = 30 * time.Minute

// LadenTakt: so oft schreibt der Agent beim Laden den Fortschritt nach status.json (Prozentanzeige im Symbol).
var LadenTakt = 2 * time.Second

// DownloadStille: so lange darf beim Laden des Programms nichts ankommen, bevor abgebrochen wird.
var DownloadStille = 60 * time.Second

// Version des Programms (scripts/starter-bauen setzt sie nicht; der Server vergleicht die Prüfsumme der Datei).
const version = "2.40.0"

// AgentConfig steht in agent.json (nur für SYSTEM und Administratoren lesbar).
type AgentConfig struct {
	ID    string `json:"id"`
	Token string `json:"token"`
	Name  string `json:"name"`
	// Rechner: Name dieses PCs beim Anmelden. Eine Kopie (Klon) mit fremdem agent.json meldet sich deshalb selbst an.
	Rechner string `json:"rechner,omitempty"`
	// Wartet: angemeldet, aber noch nicht von einem Admin freigegeben (nur Antwort des Servers, nie gespeichert).
	Wartet bool `json:"-"`
	// Eigenes Zertifikat (zertifikat.go): Schlüssel und Zertifikat als PEM; Gebunden = beim Server eingetragen.
	Schluessel string `json:"schluessel,omitempty"`
	Zertifikat string `json:"zertifikat,omitempty"`
	Gebunden   bool   `json:"gebunden,omitempty"`
}

// Soll ist der Sollzustand aus Praxisherz.
type Soll struct {
	ServerAdresse     string    `json:"server_url"`
	ServerIPs         []string  `json:"server_ips"`
	StarterSchluessel string    `json:"launcher_key"`
	Programme         Zuordnung `json:"programme"`
	AgentVersion      string    `json:"agent_version"` // Version dieser Programme, für die Anzeige (agent_neu.go)
	Tel               string    `json:"tel"`           // Pfad des Telefon-Moduls für Links tel:… (leer = keines)
	Fenster           struct {
		Pfad     string   `json:"pfad"`     // Fenster „Offene Ziffern“: Pfad am Zertifikats-Port (leer = gibt es nicht), offen.go
		Aktionen []string `json:"aktionen"` // Aktionen aus T2med, die es zeigen
	} `json:"fenster"`
	Telefon  string    `json:"telefon"`  // Telefonieren im Agent: Pfad am Zertifikats-Port (leer = geht nicht), dienst_telefon.go
	Aktionen Zuordnung `json:"aktionen"` // Aktion aus T2med (praxisherz://?aktion=…) → Pfad auf dem Server
	Drucker  []Drucker `json:"drucker"`
	CA       string    `json:"ca"`
	GDT      struct {
		Ordner  string    `json:"ordner"`
		Geraete Zuordnung `json:"geraete"` // Auftragsdatei von T2med (<PHxx>T2MD.gdt) → Aktion (GDT-Weg, gdt.go)
	} `json:"gdt"`
	// Karte: Anmeldung mit Mitarbeiterkarte eingeschaltet (der Agent beobachtet dann den Kartenleser, karte.go).
	Karte struct {
		An bool `json:"an"`
	} `json:"karte"`
}

// Zuordnung ist ein JSON-Objekt Name → Wert. Eine leere Liste `[]` (so schickte die Basis bis beta.230 eine leere Zuordnung) gilt als leer.
type Zuordnung map[string]string

func (z *Zuordnung) UnmarshalJSON(b []byte) error {
	if t := strings.TrimSpace(string(b)); t == "[]" || t == "null" {
		*z = Zuordnung{}
		return nil
	}
	m := map[string]string{}
	if err := json.Unmarshal(b, &m); err != nil {
		return err
	}
	*z = m
	return nil
}

// Drucker ist ein virtueller Drucker der Module (IPP-Adresse auf dem Server).
type Drucker struct {
	Name   string `json:"name"`
	URL    string `json:"url"`
	Papier string `json:"papier"`
}

// Auftrag aus Praxisherz.
type Auftrag struct {
	ID    string          `json:"id"`
	Typ   string          `json:"typ"`
	Daten json.RawMessage `json:"daten"`
}

// Plattform kapselt alles, was vom Betriebssystem abhängt (Windows: plattform_windows.go; Tests: Ersatz).
type Plattform interface {
	// Schemata: nur praxisherz:// auf dieses Programm eintragen und frühere Schemata praxisherz-…:// entfernen.
	Schemata(programm string) error
	Drucker(liste []Drucker) (string, error)
	Zertifizierungsstelle(pem []byte) error
	GDTOrdner() string
	Symbol(programm string) error // Symbol in der Taskleiste beim Anmelden starten
	// AlteDrucker: Drucker von Praxisherz, die nicht mehr gebraucht werden (Warteschlange weg, Kopie unter anderem Namen, frühere Adresse).
	AlteDrucker(liste []Drucker) ([]string, error)
	// DruckerEntfernen löscht nur Drucker, die (erneut geprüft) alt sind und am PC bestätigt wurden.
	DruckerEntfernen(liste []Drucker, namen []string) (string, error)
}

// Agent hält Zustand zwischen den Abfragen.
type Agent struct {
	Ordner      string // Datenordner (client.json, agent.json, ca.crt)
	Programm    string // Pfad des laufenden Programms
	Client      *http.Client
	Plattform   Plattform
	cfg         *Config
	ac          AgentConfig
	telefon     *TelefonKanal // Telefonieren im Agent (dienst_telefon.go)
	telefonPfad string
	offen       *OffenHalter // Fenster „Offene Ziffern“ (offen.go)
	offenPfad   string
	gdtLetztes  string // zuletzt protokolliertes GDT-Ergebnis (gegen Wiederholungen bei „belegt“)
	stand       string
	zustand     string
	druckerH    string
	// Nach einem Fehlschlag die Drucker höchstens alle 10 Minuten erneut versuchen (nicht bei jeder Abfrage).
	druckerFehlerH string
	druckerVersuch time.Time
	druckerText    string
	druckerServer  bool // „auf einem Server normal“ steht seit dem Start schon im Protokoll
	caH            string
	schemaH        string
	status         Status
	statusRoh      []byte
	druckerSoll    []Drucker
	altPruefung    time.Time
	// Gescheiterte Selbstaktualisierung: Prüfsumme der Fassung und Zeitpunkt des Versuchs (siehe UpdatePause).
	updateFehlerSoll string
	updateVersuch    time.Time
	updateFehler     string
	// Mitarbeiterkarte: Leser (nil = dieses System hat keinen), Wächter und Schalter aus dem Sollzustand.
	Kartenleser Kartenleser
	karten      *Kartenwaechter
	t2med       *T2medAblage // Zugangsdaten für T2med, nur im Arbeitsspeicher
	karteAn     atomic.Bool
	// Eigenes Zertifikat: Client mit Zertifikat und letzter Versuch, es einzutragen.
	mtls          *http.Client
	bindenVersuch time.Time
	// Anruf am Telefon dieses Arbeitsplatzes (anruf.go): gerade angezeigt bzw. der zuletzt beendete (für einen späten Klick).
	anruf     *Anruf
	anrufAlt  *Anruf
	anrufEnde time.Time
	// Notfallruf (notruf.go): zuletzt abgelegter Stand; auch die Wache schreibt ihn
	notrufMu      sync.Mutex
	notrufStand   string
	notrufGesetzt bool
	notrufDatei   notrufDatei
	notrufGefragt time.Time    // Beginn der jüngsten Abfrage, deren Antwort gilt
	notrufHaupt   time.Time    // letzte Antwort auf /agent/abholen
	notrufClient  *http.Client // nur für Tests, wie notrufTest (Takt der Wache)
	notrufTest    time.Duration
	// Zahlen aus der Datensicherung von T2med (sicherung.go)
	sicherung     sWachen
	geladen       sGeladen  // Zuordnung vom Hersteller (sicherung_geladen.go)
	schalter      sSchalter // was dieser T2med-Server von selbst einspielt (sicherung_schalter.go)
	schalterMarke string
	angaben       sAngaben // Ordner, Leseprogramm und Uhrzeiten der Datensicherung (sicherung_server.go)
}

// Status schreibt der Agent nach status.json im Datenordner (für alle Benutzer lesbar, ohne Geheimnisse und Patientendaten);
// das Symbol in der Taskleiste (--tray) zeigt ihn an.
type Status struct {
	Zeit       int64     `json:"zeit"`
	Verbunden  bool      `json:"verbunden"`
	Fehler     string    `json:"fehler,omitempty"`
	Wartet     bool      `json:"wartet,omitempty"` // angemeldet, wartet auf die Freigabe durch einen Admin
	Name       string    `json:"name,omitempty"`
	Server     string    `json:"server,omitempty"`
	Version    string    `json:"version"`
	DruckerOk  bool      `json:"drucker_ok"`
	Drucker    []string  `json:"drucker,omitempty"`
	DruckerTxt string    `json:"drucker_text,omitempty"`
	Aufrufe    int       `json:"aufrufe"`
	Zertifikat bool      `json:"zertifikat"`
	AkteZeit   int64     `json:"akte_zeit,omitempty"`
	AkteOk     bool      `json:"akte_ok,omitempty"`
	AltDrucker []string  `json:"alt_drucker,omitempty"` // alte Drucker dieses Servers, Entfernen nach Rückfrage im Symbol
	AltText    string    `json:"alt_text,omitempty"`
	Zuordnung  string    `json:"zuordnung,omitempty"` // Es wartet etwas auf Zustimmung: Fassung der Zuordnung oder „Angaben zur Datensicherung“
	AgentNeu   *AgentNeu `json:"agent_neu,omitempty"` // neue Fassung, die hier ein Administrator bestätigen muss (agent_neu.go)
	// Automatik: Schalter auf dem T2med-Server (sicherung_schalter.go); fehlt auf allen anderen Rechnern
	Automatik *sSchalter `json:"automatik,omitempty"`
	// WirdAktualisiert: gesetzt kurz bevor das neue Programm geladen wird (aktualisieren()); das Symbol in der
	// Taskleiste zeigt dann „wird aktualisiert“ (blau) statt „läuft nicht“ (rot), solange dieser Dienst-Prozess lädt,
	// austauscht und sich beendet. Der neue Prozess startet mit einem frischen, falschen Wert (false).
	WirdAktualisiert bool `json:"wird_aktualisiert,omitempty"`
	// AktualisierungSeit: Beginn der laufenden Aktualisierung (Unix-Zeit); das Symbol zeigt nach aktualisierenFrist einen Fehler.
	AktualisierungSeit int64 `json:"aktualisierung_seit,omitempty"`
	// Fortschritt beim Laden der neuen Fassung (2.8.2): angekommene Bytes, Größe der Datei (0 = unbekannt), Zeit der letzten Daten.
	LadenBytes  int64 `json:"laden_bytes,omitempty"`
	LadenGesamt int64 `json:"laden_gesamt,omitempty"`
	LadenZeit   int64 `json:"laden_zeit,omitempty"`
	// AktualisierungFehler: Grund der zuletzt gescheiterten Aktualisierung (ohne Zugangsdaten), leer nach Erfolg.
	AktualisierungFehler string `json:"aktualisierung_fehler,omitempty"`
}

// statusSchreiben: bei Änderung sofort, sonst höchstens jede Minute (Lebenszeichen für das Symbol).
func (a *Agent) statusSchreiben(fehler error) {
	a.status.Version = version
	a.status.Verbunden = fehler == nil
	a.status.Fehler = ""
	a.status.Wartet = errors.Is(fehler, errWartet)
	if fehler != nil {
		a.status.Fehler = kuerzen(fehler.Error(), 200)
	}
	if a.cfg != nil {
		a.status.Server = hostOnly(a.cfg.ServerAdresse)
	}
	ohneZeit := a.status
	ohneZeit.Zeit = 0
	roh, _ := json.Marshal(ohneZeit)
	if bytes.Equal(roh, a.statusRoh) && time.Now().Unix()-a.status.Zeit < 60 {
		return
	}
	a.statusRoh = roh
	a.status.Zeit = time.Now().Unix()
	data, _ := json.MarshalIndent(a.status, "", "  ")
	_ = schreibeAtomar(filepath.Join(a.Ordner, "status.json"), data, 0o644)
}

// anstoss: Datei, die das Symbol in der Taskleiste anlegt („Drucker prüfen“); nur ihr Vorhandensein zählt, nicht ihr Inhalt.
func (a *Agent) anstoss() {
	datei := filepath.Join(a.Ordner, "anstoss", "drucker-pruefen")
	if _, err := os.Lstat(datei); err != nil {
		return
	}
	_ = os.Remove(datei)
	a.druckerH, a.druckerFehlerH, a.stand = "", "", ""
	a.altPruefung = time.Time{}
}

// Meldungen des Symbols: Das Symbol läuft in der Sitzung der Person und darf in den Datenordner nicht schreiben, nur in „anstoss“.
// Dort hängt es Zeilen an symbol.log an (T2med-Anmeldung: was es gesehen hat, warum es nicht getippt hat; nie Fenstertitel,
// Benutzernamen oder Passwörter); der Dienst übernimmt sie mit „Symbol:“ davor ins Protokoll starter.log.
const (
	symbolLog       = "symbol.log"
	symbolLogMax    = 32 * 1024
	symbolLogZeilen = 50
)

// symbolMelden: eine Zeile anhängen (im Symbol); scheitert das, ins eigene Protokoll.
func symbolMelden(ordner, format string, args ...any) {
	zeile := kuerzen(einzeilig(fmt.Sprintf(format, args...)), 300)
	datei := filepath.Join(ordner, "anstoss", symbolLog)
	if st, err := os.Lstat(datei); err == nil && (!st.Mode().IsRegular() || st.Size() > symbolLogMax) {
		return
	}
	f, err := os.OpenFile(datei, os.O_APPEND|os.O_CREATE|os.O_WRONLY, 0o666)
	if err != nil {
		protokoll(ordner, "%s", zeile)
		return
	}
	_, _ = f.WriteString(nowString() + " " + zeile + "\n")
	f.Close()
}

// symbolMeldungen: Zeilen des Symbols lesen und die Datei löschen (im Dienst).
func symbolMeldungen(ordner string) []string {
	datei := filepath.Join(ordner, "anstoss", symbolLog)
	st, err := os.Lstat(datei)
	if err != nil {
		return nil
	}
	var roh []byte
	if st.Mode().IsRegular() && st.Size() <= 2*symbolLogMax {
		roh, _ = os.ReadFile(datei)
	}
	_ = os.Remove(datei)
	var out []string
	for _, z := range strings.Split(string(roh), "\n") {
		if z = kuerzen(einzeilig(z), 340); z != "" && len(out) < symbolLogZeilen {
			out = append(out, z)
		}
	}
	return out
}

// altNameRe: Druckernamen, wie Windows sie erlaubt und wie sie bei alten Einrichtungen vorkommen (z. B. „SumUp-Rechnung“).
var altNameRe = regexp.MustCompile(`^[\p{L}\p{N} _.,()&+-]{1,80}$`)

// alteDrucker: höchstens alle 10 Minuten (und nach „Drucker prüfen“) nach alten Druckern suchen; liegt eine Bestätigung aus dem
// Symbol vor (anstoss/drucker-entfernen, je Zeile ein Name), genau diese entfernen, sofern sie noch als alt erkannt werden.
func (a *Agent) alteDrucker() {
	if len(a.druckerSoll) == 0 {
		a.status.AltDrucker = nil
		return
	}
	datei := filepath.Join(a.Ordner, "anstoss", "drucker-entfernen")
	if st, err := os.Lstat(datei); err == nil {
		var roh []byte
		if st.Mode().IsRegular() && st.Size() <= 4096 {
			roh, _ = os.ReadFile(datei)
		}
		_ = os.Remove(datei)
		var gewuenscht []string
		for _, n := range strings.Split(strings.ReplaceAll(string(roh), "\r", ""), "\n") {
			if n = strings.TrimSpace(strings.TrimPrefix(n, "\ufeff")); altNameRe.MatchString(n) && !enthaelt(gewuenscht, n) && len(gewuenscht) < 20 {
				gewuenscht = append(gewuenscht, n)
			}
		}
		// Nach einem Neustart des Agents (z. B. nach seiner Aktualisierung) kennt er die alten Drucker noch nicht: erst neu suchen,
		// sonst ginge die Bestätigung aus dem Symbol stumm verloren.
		if len(gewuenscht) > 0 && !alleEnthalten(a.status.AltDrucker, gewuenscht) {
			if alt, err := a.Plattform.AlteDrucker(a.druckerSoll); err == nil {
				a.altSetzen(alt)
			}
		}
		var namen []string
		for _, n := range gewuenscht {
			if enthaelt(a.status.AltDrucker, n) {
				namen = append(namen, n)
			}
		}
		if len(namen) > 0 {
			protokoll(a.Ordner, "Alte Drucker entfernen (am PC bestätigt): %s", strings.Join(namen, ", "))
			text, err := a.Plattform.DruckerEntfernen(a.druckerSoll, namen)
			if err != nil {
				text = err.Error()
			}
			protokoll(a.Ordner, "%s", text)
			a.status.AltText = kuerzen(text, 280)
			a.altPruefung = time.Time{}
		} else if len(gewuenscht) > 0 {
			a.status.AltText = "Die gewählten Drucker sind nicht mehr als alt erkannt (schon entfernt oder umgestellt)."
			protokoll(a.Ordner, "Alte Drucker entfernen: %s nicht mehr als alt erkannt, nichts gelöscht", strings.Join(gewuenscht, ", "))
		}
	}
	if !a.altPruefung.IsZero() && time.Since(a.altPruefung) < DruckerPause {
		return
	}
	a.altPruefung = time.Now()
	alt, err := a.Plattform.AlteDrucker(a.druckerSoll)
	if err != nil {
		return
	}
	a.altSetzen(alt)
}

// altSetzen übernimmt die gefundenen alten Drucker (geprüfte Namen, höchstens 20) und schreibt neu Gefundene ins Protokoll.
func (a *Agent) altSetzen(alt []string) {
	vorher := append([]string(nil), a.status.AltDrucker...)
	a.status.AltDrucker = a.status.AltDrucker[:0]
	for _, n := range alt {
		if altNameRe.MatchString(n) && len(a.status.AltDrucker) < 20 {
			a.status.AltDrucker = append(a.status.AltDrucker, n)
		}
	}
	if len(a.status.AltDrucker) > 0 && !alleEnthalten(vorher, a.status.AltDrucker) {
		protokoll(a.Ordner, "Alte oder doppelte Drucker gefunden (zum Entfernen im Symbol angeboten): %s", strings.Join(a.status.AltDrucker, ", "))
	}
}

func alleEnthalten(liste, teil []string) bool {
	for _, n := range teil {
		if !enthaelt(liste, n) {
			return false
		}
	}
	return true
}

func enthaelt(liste []string, s string) bool {
	for _, x := range liste {
		if x == s {
			return true
		}
	}
	return false
}

var (
	idRe        = regexp.MustCompile(`^[0-9a-f]{16}$`)
	tokenRe     = regexp.MustCompile(`^[0-9a-f]{64}$`)
	gdtDatei    = regexp.MustCompile(`^[A-Za-z0-9_-]{1,40}\.gdt$`)
	druckerRe   = regexp.MustCompile(`^[A-Za-z0-9_-]{1,40}$`)
	assetName   = programmName(runtime.GOOS, runtime.GOARCH)
	errNeustart = errors.New("neues Programm eingespielt")
)

// programmName wie in scripts/starter-bauen (praxisherz-starter-windows-amd64.exe …).
func programmName(goos, goarch string) string {
	if goos == "windows" {
		return "praxisherz-starter-windows-" + goarch + ".exe"
	}
	return "praxisherz-starter-" + goos + "-" + goarch
}

func systemName() string {
	if runtime.GOOS == "darwin" {
		return "macos"
	}
	return runtime.GOOS
}

// errWartet: Der Server kennt diesen PC, ein Admin hat ihn aber noch nicht freigegeben (Einrichtung → Arbeitsplätze).
var errWartet = errors.New("dieser PC wartet auf die Freigabe: in Praxisherz unter Einrichtung → Arbeitsplätze „Freigeben“ wählen")

// WartetPause: So oft fragt ein wartender PC nach; nach der Freigabe läuft er von selbst weiter.
var WartetPause = 10 * time.Second

// bisherigerZugang: Das Paket läuft auf einem schon angemeldeten PC noch einmal. Gilt sein Zugang (oder wartet er schon), bleibt er – eine neue
// Anmeldung müsste ein Admin erst freigeben. Geprüft wird über den Zertifikats-Port mit dem eigenen Zertifikat.
func bisherigerZugang(ordner string, cfg *Config, client *http.Client, rechner string) (AgentConfig, bool) {
	a := &Agent{Ordner: ordner, Client: client}
	if err := a.Laden(); err != nil || a.mtls == nil || (a.ac.Rechner != "" && !strings.EqualFold(a.ac.Rechner, rechner)) {
		return AgentConfig{}, false
	}
	err := anfrage(a.mtls, http.MethodPost, mtlsAdresse(cfg.ServerAdresse, AgentPort)+"/agent/zertifikat", "Bearer "+a.ac.Token, []byte("{}"), nil)
	if err != nil && !errors.Is(err, errWartet) {
		return AgentConfig{}, false
	}
	a.ac.Gebunden, a.ac.Rechner = err == nil, rechner
	if e := a.zugangSpeichern(); e != nil {
		return AgentConfig{}, false
	}
	a.ac.Wartet = err != nil
	return a.ac, true
}

// Anmelden: einmal bei der Einrichtung (mit dem Starter-Schlüssel aus dem Paket). Schreibt agent.json. Ein neuer PC wartet danach auf die Freigabe.
func Anmelden(ordner string, client *http.Client) (AgentConfig, error) {
	cfg, err := loadConfig(filepath.Join(ordner, "client.json"))
	if err != nil {
		return AgentConfig{}, err
	}
	if client == nil {
		client = pinnedClient(cfg)
	}
	rechner, _ := os.Hostname()
	if ac, ok := bisherigerZugang(ordner, cfg, client, rechner); ok {
		return ac, nil
	}
	body, _ := json.Marshal(map[string]string{"rechner": rechner, "system": systemName()})
	var r struct {
		ID, Token, Name string
		Wartet          bool
	}
	if err := anfrage(client, http.MethodPost, cfg.ServerAdresse+"/agent/anmelden", "Bearer "+cfg.StarterSchluessel, body, &r); err != nil {
		return AgentConfig{}, err
	}
	ac := AgentConfig{ID: r.ID, Token: r.Token, Name: r.Name, Rechner: rechner, Wartet: r.Wartet}
	if !idRe.MatchString(ac.ID) || !tokenRe.MatchString(ac.Token) {
		return AgentConfig{}, errors.New("unerwartete Antwort beim Anmelden")
	}
	data, _ := json.MarshalIndent(ac, "", "  ")
	if err := schreibeGeheim(filepath.Join(ordner, "agent.json"), data); err != nil {
		return AgentConfig{}, err
	}
	return ac, nil
}

// anfrage schickt JSON und liest JSON (höchstens 48 MB: Ergebnisse auf dem GDT-Weg tragen PDFs); Fehlermeldungen des Servers werden weitergegeben.
func anfrage(client *http.Client, method, adresse, auth string, body []byte, ziel any) error {
	req, err := http.NewRequest(method, adresse, bytes.NewReader(body))
	if err != nil {
		return err
	}
	req.Header.Set("Content-Type", "application/json")
	req.Header.Set("Accept", "application/json")
	req.Header.Set("Authorization", auth)
	resp, err := client.Do(req)
	if err != nil {
		return fmt.Errorf("der Server ist nicht erreichbar: %w", err)
	}
	defer resp.Body.Close()
	data, _ := io.ReadAll(io.LimitReader(resp.Body, 48<<20))
	if resp.StatusCode != http.StatusOK {
		var e struct {
			Error  string `json:"error"`
			Wartet bool   `json:"wartet"`
		}
		_ = json.Unmarshal(data, &e)
		if e.Wartet {
			return errWartet
		}
		if e.Error == "" {
			e.Error = fmt.Sprintf("Antwort %d", resp.StatusCode)
		}
		return fmt.Errorf("Server: %s", e.Error)
	}
	if ziel != nil {
		return json.Unmarshal(data, ziel)
	}
	return nil
}

// errKeinZugang: agent.json fehlt oder ist kaputt (z. B. Anmelden bei der Einrichtung gescheitert, Ordner von Hand geleert).
// Der Agent meldet sich dann selbst mit dem Starter-Schlüssel aus client.json an (wie die Einrichtung; derselbe PC behält auf dem
// Server seinen Eintrag, weil der Server ihn an Rechnername und Adresse wiedererkennt).
var errKeinZugang = errors.New("dieser PC ist bei Praxisherz nicht angemeldet")

// AnmeldenPause: so oft versucht der Agent höchstens, sich selbst neu anzumelden.
var AnmeldenPause = 10 * time.Minute

// Laden liest client.json und agent.json.
func (a *Agent) Laden() error {
	cfg, err := loadConfig(filepath.Join(a.Ordner, "client.json"))
	if err != nil {
		return err
	}
	data, err := os.ReadFile(filepath.Join(a.Ordner, "agent.json"))
	if err != nil {
		return fmt.Errorf("%w: agent.json fehlt", errKeinZugang)
	}
	var ac AgentConfig
	if json.Unmarshal(data, &ac) != nil || !idRe.MatchString(ac.ID) || !tokenRe.MatchString(ac.Token) {
		return fmt.Errorf("%w: agent.json ungültig", errKeinZugang)
	}
	a.cfg, a.ac = cfg, ac
	if a.ac.Rechner == "" { // angemeldet, bevor der Rechnername gespeichert wurde
		if a.ac.Rechner, _ = os.Hostname(); a.ac.Rechner != "" {
			_ = a.zugangSpeichern()
		}
	}
	if a.Client == nil {
		a.Client = pinnedClient(cfg)
	}
	a.mtls = nil
	if err := a.zertVorbereiten(); err != nil {
		// Ohne eigenes Zertifikat geht es wie bisher weiter (nur mit dem Zugang), solange der Server keines verlangt.
		protokoll(a.Ordner, "Eigenes Zertifikat: %v", err)
	}
	return nil
}

// zugangNachladen: Nach einem Fehler den Zugang neu lesen, wenn die Einrichtung ihn ersetzt hat (sonst bliebe der Agent bis zum Neustart ohne Verbindung).
func (a *Agent) zugangNachladen() bool {
	if !a.zugangNeu() {
		return false
	}
	if err := a.Laden(); err != nil {
		logError(a.Ordner, err)
		return false
	}
	a.stand, a.bindenVersuch = "", time.Time{} // der Server schickt den Sollzustand neu; Zertifikat gleich eintragen
	protokoll(a.Ordner, "Neuer Zugang aus der Einrichtung übernommen")
	return true
}

// Schritt: eine Abfrage mit allen Folgen. errNeustart, wenn ein neues Programm eingespielt wurde.
func (a *Agent) Schritt() error {
	a.agentZustimmungSehen(time.Now())
	a.schalterSehen()
	meldung := map[string]any{"version": version, "stand": a.stand, "zustand": a.zustand}
	if a.karten != nil {
		meldung["karte"] = a.karten.Liegt() // Lebenszeichen: ohne es gilt die Karte auf dem Server als abgenommen
	}
	zuordnung := a.geladen.melden(a.Ordner)
	zuordnung["auto"] = a.schalter // nur zur Anzeige: Praxisherz kann die Schalter nicht setzen
	meldung["zuordnung"] = zuordnung
	sicherung := a.angaben.melden(a.Ordner, time.Now())
	if len(sicherung) > 0 {
		a.sicherung.bericht(sicherung)
	}
	meldung["datensicherung"] = sicherung
	body, _ := json.Marshal(meldung)
	var r struct {
		Auftraege []Auftrag `json:"auftraege"`
		Stand     string    `json:"stand"`
		Name      string    `json:"name"`
		// ID: Kennung dieses PCs. Führt er nach dem Neueinrichten seinen alten Eintrag weiter, weicht sie von der beim Anmelden ab.
		ID   string `json:"id"`
		Soll *Soll  `json:"soll"`
		// SichtschutzOffen: Der Sichtschutz dieses PCs wurde mit Anmeldename und Passwort aufgehoben.
		SichtschutzOffen bool `json:"sichtschutz_offen"`
		// T2medWeg: Die Karte auf dem Leser ist gesperrt (ausgestempelt, Feierabend): Zugangsdaten für T2med vergessen.
		T2medWeg bool `json:"t2med_weg"`
		// Anruf: Das Telefon dieses Arbeitsplatzes klingelt, die Nummer passt zu Patienten bzw. am Tischtelefon gibt es Knöpfe (anruf.go).
		Anruf *Anruf `json:"anruf"`
		// Notruf: laufende Notfallrufe für diesen PC (notruf.go); fehlt, solange der Notfallruf aus ist.
		Notruf *Notruf `json:"notruf"`
		// Dieser Rechner darf aus der Datensicherung von T2med Summen, Patientenverzeichnis, Hinweise, Rechnungen schicken (sicherung.go), je ein Schalter; fehlt eins, wird es abgebrochen.
		Auswertung  *sWegAngabe `json:"auswertung"`
		Verzeichnis *sWegAngabe `json:"verzeichnis"`
		Hinweise    *sWegAngabe `json:"hinweise"`
		// Offen: Kennung eines Fensters „Offene Ziffern“ ohne Klick (offen.go); fehlt meist.
		Offen      string      `json:"offen"`
		Rechnungen *sWegAngabe `json:"rechnungen"`
		// Zuordnung: geladene Zuordnung des Herstellers, nur für den T2med-Server (sicherung_geladen.go)
		Zuordnung *sZuordnungAngabe `json:"zuordnung"`
		// Datensicherung: Angaben aus Praxisherz zu diesem T2med-Server; Ordner und Programm gelten erst nach Zustimmung hier (sicherung_server.go)
		Datensicherung *sAngabenSoll `json:"datensicherung"`
	}
	adresse, client := a.verbindung()
	gefragt := time.Now()
	if err := anfrage(client, http.MethodPost, adresse+"/agent/abholen", "Bearer "+a.ac.Token, body, &r); err != nil {
		return err
	}
	if r.Name != "" {
		a.status.Name = r.Name
	}
	if idRe.MatchString(r.ID) && r.ID != a.ac.ID {
		a.ac.ID, a.stand = r.ID, "" // client.json (Arbeitsplatz) kommt mit dem nächsten Sollzustand neu
		if err := a.zugangSpeichern(); err != nil {
			protokoll(a.Ordner, "Kennung nicht gespeichert: %v", err)
		}
	}
	if r.T2medWeg && a.karten != nil {
		a.karten.T2medVergessen()
	}
	if r.SichtschutzOffen && a.karten != nil {
		a.karten.Oeffnen()
	}
	a.anrufSetzen(r.Anruf)
	a.offen.Angebot(r.Offen)
	a.notrufMu.Lock()
	a.notrufHaupt = time.Now()
	a.notrufMu.Unlock()
	a.notrufSetzen(r.Notruf, gefragt)
	if a.sicherung != nil {
		weg := func(z *sWegAngabe, lieferung string) *sWeg { // nur mit eigenem Zertifikat dieses Rechners
			if z != nil && a.ac.Gebunden && a.mtls != nil && pathRe.MatchString(z.Pfad) && !strings.Contains(z.Pfad, "..") {
				return &sWeg{client: client, adresse: adresse + z.Pfad, token: a.ac.Token, marke: kuerzen(z.Marke, 40), lieferung: lieferung, pins: z.Pins, auswahl: z.Auswahl, dmp2: z.Dmp && lieferung == "hinweise"}
			}
			return nil
		}
		a.sicherung["summen"].setzen(weg(r.Auswertung, ""))
		a.sicherung["verzeichnis"].setzen(weg(r.Verzeichnis, "verzeichnis"))
		a.sicherung["hinweise"].setzen(weg(r.Hinweise, "hinweise"))
		a.sicherung["rechnungen"].setzen(weg(r.Rechnungen, "rechnungen"))
	}
	a.agentAngebot(r.Soll) // vor der Zuordnung: Scheitert sie an der alten Fassung, nennt das Protokoll gleich den Weg
	a.zuordnungAngebot(r.Zuordnung, time.Now())
	a.zuordnungAutomatisch(time.Now())
	a.angabenAngebot(r.Datensicherung)
	if a.status.Zuordnung == "" && a.angaben.wartet() {
		a.status.Zuordnung = "Angaben zur Datensicherung"
	}
	if n := a.status.AgentNeu; n != nil {
		zuAlt := a.geladen.fehler == "aufbau"
		if zuAlt != n.Noetig { // neu anlegen: status wird beim Laden kopiert
			a.status.AgentNeu = &AgentNeu{Version: n.Version, Pruef: n.Pruef, Noetig: zuAlt}
		}
		if zuAlt { // erst die neue Fassung, sonst stimmt jemand etwas zu, das danach gleich noch einmal kommt
			a.status.Zuordnung = ""
		}
	}
	for _, auf := range r.Auftraege {
		ok, text := a.ausfuehren(auf)
		if auf.Typ == "gdt" {
			a.status.AkteZeit, a.status.AkteOk = time.Now().Unix(), ok
			a.offen.Zu() // T2med zeigt gleich einen anderen Patienten
		}
		if auf.Typ == "gdt2" && text != a.gdtLetztes {
			// Ergebnis für T2med ins Protokoll (ohne Patientendaten); „belegt“ wiederholt sich alle 30 s, deshalb nur bei Änderung.
			a.gdtLetztes = text
			protokoll(a.Ordner, "GDT-Ergebnis für T2med: %s", text)
		}
		erg, _ := json.Marshal(map[string]any{"auftrag": auf.ID, "ok": ok, "text": text})
		_ = anfrage(client, http.MethodPost, adresse+"/agent/ergebnis", "Bearer "+a.ac.Token, erg, nil)
	}
	if r.Soll != nil {
		err := a.angleichen(r.Soll)
		if errors.Is(err, errNeustart) {
			return err
		}
		if err == nil {
			a.stand = r.Stand
		}
	}
	return nil
}

// ausfuehren führt einen Auftrag aus (nur bekannte Arten).
func (a *Agent) ausfuehren(auf Auftrag) (bool, string) {
	switch auf.Typ {
	case "gdt":
		var d struct {
			Datei  string `json:"datei"`
			Inhalt string `json:"inhalt"`
		}
		if json.Unmarshal(auf.Daten, &d) != nil || !gdtDatei.MatchString(d.Datei) || len(d.Inhalt) == 0 || len(d.Inhalt) > 65536 || !istASCII(d.Inhalt) {
			return false, "GDT-Auftrag ungültig"
		}
		return a.gdtSchreiben(d.Datei, d.Inhalt)
	case "gdt2":
		return a.gdtErgebnisSchreiben(auf.Daten)
	}
	return false, "unbekannte Auftragsart"
}

// AufrufAlt: So lange darf eine Aufrufdatei („Akte öffnen“) im GDT-Ordner liegen; T2med nimmt sie sonst binnen Sekunden.
// Was länger liegt, hat T2med nicht übernommen und würde später einen alten Patienten öffnen – der Agent räumt es weg.
var AufrufAlt = 30 * time.Second

// AufrufPause: nach dem Entfernen einer liegengebliebenen Aufrufdatei kurz warten, damit T2med die neue als neue Datei bemerkt.
var AufrufPause = 500 * time.Millisecond

// gdtSchreiben legt einen GDT-Satz in den GDT-Ordner (T2med öffnet dann die Akte).
// Liegt die vorige Datei noch da (schnell mehrfach geklickt, T2med hat sie nicht übernommen), wird sie zuerst entfernt: Überschrieben
// bemerkt T2med die neue nicht, und jeder weitere Aufruf hing, bis jemand die Datei von Hand löschte (Meldung des Nutzers 16.12.2026).
func (a *Agent) gdtSchreiben(datei, inhalt string) (bool, string) {
	ordner := a.Plattform.GDTOrdner()
	if ordner == "" {
		return false, "GDT-Ordner ist kein gewöhnlicher Ordner (Verknüpfung?)"
	}
	if err := os.MkdirAll(ordner, 0o775); err != nil {
		return false, "GDT-Ordner nicht anlegbar"
	}
	ziel := filepath.Join(ordner, datei)
	if _, err := os.Lstat(ziel); err == nil {
		if !dateiEntfernen(ziel) {
			protokoll(a.Ordner, "GDT: vorige Datei %s lässt sich nicht entfernen (von T2med geöffnet?)", datei)
			return false, "vorige GDT-Datei lässt sich nicht entfernen (von T2med geöffnet?)"
		}
		protokoll(a.Ordner, "GDT: vorige Datei %s lag noch (von T2med nicht übernommen), entfernt", datei)
		time.Sleep(AufrufPause)
	}
	if err := schreibeAtomar(ziel, []byte(inhalt), 0o664); err != nil {
		return false, "GDT-Datei nicht geschrieben"
	}
	return true, "geschrieben"
}

// dateiEntfernen: unter Windows kann eine Datei kurz geöffnet sein (T2med liest gerade); einige Male versuchen.
func dateiEntfernen(pfad string) bool {
	for i := 0; i < 10; i++ {
		err := os.Remove(pfad)
		if err == nil || errors.Is(err, os.ErrNotExist) {
			return true
		}
		time.Sleep(100 * time.Millisecond)
	}
	return false
}

// aufrufeAufraeumen entfernt Aufrufdateien („AUFRUF…gdt“), die länger als AufrufAlt im GDT-Ordner liegen, und übrig gebliebene
// Zwischendateien. Liefert die Namen der entfernten Dateien.
func aufrufeAufraeumen(ordner string, jetzt time.Time) []string {
	if ordner == "" {
		return nil
	}
	eintraege, err := os.ReadDir(ordner)
	if err != nil {
		return nil
	}
	var weg []string
	for _, e := range eintraege {
		name := strings.ToUpper(e.Name())
		if !e.Type().IsRegular() || !strings.HasPrefix(name, "AUFRUF") || !(strings.HasSuffix(name, ".GDT") || strings.HasSuffix(name, ".GDT.TMP")) {
			continue
		}
		info, err := e.Info()
		if err != nil || jetzt.Sub(info.ModTime()) < AufrufAlt {
			continue
		}
		if os.Remove(filepath.Join(ordner, e.Name())) == nil {
			weg = append(weg, e.Name())
		}
	}
	return weg
}

// anrufSetzen: Meldung aus der Abfrage übernehmen und anruf.json für das Symbol anlegen, ändern oder entfernen.
func (a *Agent) anrufSetzen(n *Anruf) {
	if !n.Gueltig() {
		n = nil
	}
	if n == nil {
		if a.anruf != nil {
			a.anrufAlt, a.anrufEnde, a.anruf = a.anruf, time.Now(), nil
			_ = anrufMelden(a.Ordner, nil)
		}
		return
	}
	if a.anruf != nil && hashOf(a.anruf) == hashOf(n) {
		return
	}
	if a.anruf != nil && a.anruf.Kennung != n.Kennung {
		a.anrufAlt, a.anrufEnde = a.anruf, time.Now() // Klick, der gerade unterwegs ist
	}
	a.anruf = n
	if err := anrufMelden(a.Ordner, n); err != nil {
		protokoll(a.Ordner, "Anruf: Anzeige nicht geschrieben (%v)", err)
	}
}

// anrufWahl: Klick im Fenster „Anruf“ – den GDT-Satz des gewählten Patienten schreiben (nur aus der Meldung von Praxisherz).
func (a *Agent) anrufWahl() {
	kennung, nr, ok := anrufWahlLesen(a.Ordner)
	if !ok {
		return
	}
	var an *Anruf
	switch {
	case a.anruf != nil && a.anruf.Kennung == kennung:
		an = a.anruf
	case a.anrufAlt != nil && a.anrufAlt.Kennung == kennung && time.Since(a.anrufEnde) <= anrufNachlauf:
		an = a.anrufAlt
	}
	if an == nil || nr >= len(an.Patienten) || an.Patienten[nr].GDT == "" {
		protokoll(a.Ordner, "Anruf: Auswahl gehört zu keinem aktuellen Anruf")
		return
	}
	ok, text := a.gdtSchreiben("AUFRUFi.gdt", an.Patienten[nr].GDT)
	a.status.AkteZeit, a.status.AkteOk = time.Now().Unix(), ok
	protokoll(a.Ordner, "Akte aus Anruf geöffnet: %s", text) // ohne Namen und Nummern
}

func istASCII(s string) bool {
	for i := 0; i < len(s); i++ {
		if s[i] > 126 || (s[i] < 32 && s[i] != '\r' && s[i] != '\n') {
			return false
		}
	}
	return true
}

func hashOf(v any) string {
	b, _ := json.Marshal(v)
	s := sha256.Sum256(b)
	return hex.EncodeToString(s[:])
}

// angleichen bringt den PC auf den Sollzustand. Fehler einzelner Teile landen im Zustand (Seite „Arbeitsplätze“).
func (a *Agent) angleichen(s *Soll) error {
	a.karteAn.Store(s.Karte.An)
	a.telefonPfad = ""
	if pathRe.MatchString(s.Telefon) && !strings.Contains(s.Telefon, "..") {
		a.telefonPfad = s.Telefon
	}
	a.offenPfad = ""
	if pathRe.MatchString(s.Fenster.Pfad) && !strings.Contains(s.Fenster.Pfad, "..") {
		a.offenPfad = s.Fenster.Pfad
	}
	var meldungen []string
	fehler := false
	// 1. Programm: neue Fassung laden, Prüfsumme prüfen, austauschen; danach neu starten (die geplante Aufgabe startet neu).
	// Liest dieser Rechner die Datensicherung von T2med (Zuordnung eingespielt), nur mit der Zustimmung eines Administrators hier (agent_neu.go),
	// außer er hat das hier selbst abgeschaltet (sicherung_schalter.go). Prüfsumme, Pausen und Rückfall sind dann dieselben wie auf jedem anderen PC.
	if soll, ok := s.Programme[assetName]; ok && len(soll) == 64 {
		selbst := agentSelbst(a.Ordner)
		zugestimmt := a.agentZugestimmt(soll, time.Now()) && !selbst
		if ist, err := dateiHash(a.Programm); err == nil && ist != soll && !selbst && !zugestimmt {
			if soll == a.updateFehlerSoll { // Grund weiter melden; einen neuen Versuch gibt es erst mit einer neuen Zustimmung
				meldungen = append(meldungen, "Aktualisierung: "+a.updateFehler)
			} else {
				a.status.AktualisierungFehler = "" // galt einer anderen Fassung
			}
		} else if err == nil && ist != soll {
			if !zugestimmt && soll == a.updateFehlerSoll && time.Since(a.updateVersuch) < UpdatePause {
				// Diese Fassung ist eben erst gescheitert: nicht gleich wieder laden, Grund weiter melden.
				meldungen = append(meldungen, "Aktualisierung: "+a.updateFehler+" (neuer Versuch um "+a.updateVersuch.Add(UpdatePause).Format("15:04")+")")
				fehler = true
			} else if err := a.aktualisieren(soll, zugestimmt); err != nil {
				a.status.WirdAktualisiert, a.status.AktualisierungSeit = false, 0
				a.status.LadenBytes, a.status.LadenGesamt, a.status.LadenZeit = 0, 0, 0
				a.updateFehlerSoll, a.updateVersuch, a.updateFehler = soll, time.Now(), kuerzen(err.Error(), 160)
				a.status.AktualisierungFehler = a.updateFehler
				logError(a.Ordner, fmt.Errorf("Aktualisierung gescheitert: %w", err))
				meldungen = append(meldungen, "Aktualisierung: "+a.updateFehler)
				fehler = true
			} else {
				if !zugestimmt && zuordnungDa(a.Ordner) {
					protokoll(a.Ordner, "Agent-Aktualisierung: neue Version%s von selbst eingespielt, vorher %s. So an diesem Rechner eingeschaltet.", versionText(s.AgentVersion), version)
				}
				return errNeustart
			}
		}
	}
	if len(s.Programme[assetName]) != 64 { // kein Programm im Angebot: Zustimmung trotzdem verbrauchen, sonst holte er bis zum Verfall ständig den ganzen Sollzustand
		a.agentZugestimmt("", time.Now())
	}
	if ist, err := dateiHash(a.Programm); err == nil && ist == s.Programme[assetName] {
		a.status.AktualisierungFehler, a.updateFehlerSoll = "", ""
	}
	// 2. client.json (Startermodus) und Zertifizierungsstelle.
	if pemCA := []byte(s.CA); len(pemCA) > 0 && parseCA(pemCA) != nil {
		if h := hashOf(s.CA); h != a.caH {
			if err := schreibeAtomar(filepath.Join(a.Ordner, "ca.crt"), pemCA, 0o644); err != nil {
				meldungen = append(meldungen, "Zertifikat: nicht gespeichert")
				fehler = true
			} else if err := a.Plattform.Zertifizierungsstelle(pemCA); err != nil {
				meldungen = append(meldungen, "Zertifikat: "+err.Error())
				fehler = true
			} else {
				a.caH = h
				a.status.Zertifikat = true
			}
		}
	}
	if len(s.Aktionen) > 0 || s.Tel != "" {
		neu := map[string]any{"server_url": s.ServerAdresse, "launcher_key": s.StarterSchluessel, "certificate_sha256": a.cfg.CertSHA256, "aktionen": s.Aktionen}
		geraete := map[string]string{}
		for datei, aktion := range s.GDT.Geraete {
			if gdtAuftragRe.MatchString(datei) && aktionRe.MatchString(aktion) {
				geraete[datei] = aktion
			}
		}
		if len(geraete) > 0 {
			neu["gdt"] = geraete
		}
		if a.offenPfad != "" {
			var fenster []string
			for _, aktion := range s.Fenster.Aktionen {
				if aktionRe.MatchString(aktion) {
					fenster = append(fenster, aktion)
				}
			}
			if len(fenster) > 0 {
				neu["fenster"] = fenster
			}
		}
		tel := ""
		if pathRe.MatchString(s.Tel) && !strings.Contains(s.Tel, "..") {
			tel = s.Tel
			neu["tel"] = tel
		}
		if platzRe.MatchString(a.ac.ID) {
			neu["arbeitsplatz"] = a.ac.ID // keine Zugangsdaten: damit kommen Ergebnisse auf dem GDT-Weg an diesen PC zurück
		}
		if s.StarterSchluessel == "" {
			neu["launcher_key"] = a.cfg.StarterSchluessel
		}
		if s.ServerAdresse == "" {
			neu["server_url"] = a.cfg.ServerAdresse
		}
		ips := nurIPv4(s.ServerIPs)
		if len(ips) == 0 {
			ips = a.cfg.ServerIPs // ältere Server schicken keine Adressen: bisherige behalten
		}
		if len(ips) > 0 {
			neu["server_ips"] = ips
			a.cfg.ServerIPs = ips // gilt sofort für die Verbindung (pinnedClient liest sie bei jedem Verbindungsaufbau)
		}
		data, _ := json.MarshalIndent(neu, "", "  ")
		if alt, _ := os.ReadFile(filepath.Join(a.Ordner, "client.json")); !bytes.Equal(alt, data) {
			if err := schreibeAtomar(filepath.Join(a.Ordner, "client.json"), data, 0o644); err != nil {
				meldungen = append(meldungen, "client.json nicht geschrieben")
				fehler = true
			}
		}
		// Das Schema ist immer dasselbe; eingetragen wird es einmal je Start des Agents (und nach einem Fehler erneut).
		// Mit Telefon-Modul meldet sich das Programm zusätzlich für Links tel:… an (telLinks); ändert sich das, wird neu eingetragen.
		if soll := Schema + "|" + tel; a.schemaH != soll {
			telLinks = tel != ""
			if err := a.Plattform.Schemata(a.Programm); err != nil {
				meldungen = append(meldungen, "Aufrufe: "+err.Error())
				fehler = true
			} else {
				a.schemaH = soll
			}
		}
		if a.schemaH != "" {
			a.status.Aufrufe = len(s.Aktionen)
		}
	}
	// 3. Drucker (nur gültige Namen und Adressen auf dem eigenen Server).
	var drucker []Drucker
	for _, d := range s.Drucker {
		if druckerRe.MatchString(d.Name) && strings.HasPrefix(d.URL, "http://") && strings.Contains(d.URL, ":631/printers/") {
			drucker = append(drucker, d)
		}
	}
	if h := hashOf(drucker); h != a.druckerH {
		if h != a.druckerFehlerH || time.Since(a.druckerVersuch) >= DruckerPause {
			a.druckerVersuch = time.Now()
			text, err := a.Plattform.Drucker(drucker)
			if err != nil {
				a.druckerText, a.druckerFehlerH = err.Error(), h
				if strings.HasPrefix(err.Error(), "Drucker: ") {
					protokoll(a.Ordner, "%s", err.Error())
				} else {
					protokoll(a.Ordner, "Drucker: %s", err.Error())
				}
			} else {
				a.druckerText, a.druckerH, a.druckerFehlerH = text, h, ""
				if text != "" {
					if server := strings.HasPrefix(text, druckerServerText); !server || !a.druckerServer {
						protokoll(a.Ordner, "%s", text)
						a.druckerServer = server
					}
				}
			}
		}
		if h != a.druckerH {
			fehler = true
		}
	}
	if a.druckerText != "" {
		meldungen = append(meldungen, a.druckerText)
	}
	a.druckerSoll = drucker
	a.status.Drucker = a.status.Drucker[:0]
	for _, d := range drucker {
		a.status.Drucker = append(a.status.Drucker, d.Name)
	}
	a.status.DruckerOk, a.status.DruckerTxt = hashOf(drucker) == a.druckerH, a.druckerText
	a.zustand = strings.Join(meldungen, "; ")
	if len(a.zustand) > 280 {
		a.zustand = a.zustand[:280]
	}
	if fehler {
		return errors.New(a.zustand)
	}
	return nil
}

// aktualisieren lädt das neue Programm, prüft die Prüfsumme und tauscht die Datei aus (unter Windows lässt sich ein laufendes
// Programm umbenennen, aber nicht überschreiben). zugestimmt = ein Administrator hat genau dieser Fassung hier zugestimmt.
func (a *Agent) aktualisieren(soll string, zugestimmt bool) error {
	// Vor dem (unter Umständen etwas dauernden) Laden schon vermerken: Das Symbol in der Taskleiste soll währenddessen
	// „wird aktualisiert“ zeigen, nicht „läuft nicht“, falls dieser Prozess sich beendet, bevor er wieder antwortet.
	a.status.WirdAktualisiert, a.status.AktualisierungSeit = true, time.Now().Unix()
	a.statusSchreiben(nil)
	// Abgebrochene Übertragung („unexpected EOF“, z. B. kurz gestörtes WLAN): gleich noch zweimal versuchen statt 10 Minuten zu warten.
	var data []byte
	var err error
	for versuch := 0; versuch < 3; versuch++ {
		if data, err = a.programmLaden(); err == nil {
			break
		}
	}
	if err != nil {
		return err
	}
	sum := sha256.Sum256(data)
	if hex.EncodeToString(sum[:]) != soll {
		return errors.New("Prüfsumme stimmt nicht")
	}
	neu := a.Programm + ".neu"
	if err := os.WriteFile(neu, data, 0o755); err != nil {
		return err
	}
	if zugestimmt || !zuordnungDa(a.Ordner) {
		return a.austauschen(neu)
	}
	// Das Laden kann lange dauern. Hat ein Administrator den Schalter in der Zeit ausgeschaltet, gilt das auch für diese Fassung.
	err = mitSperre(a.Ordner, sSperreWarten, func() error {
		if !agentSelbst(a.Ordner) {
			return errors.New("Neue Versionen brauchen hier jetzt eine Bestätigung. Das Geladene wurde verworfen.")
		}
		return a.austauschen(neu)
	})
	if err != nil {
		_ = os.Remove(neu)
	}
	return err
}

func (a *Agent) austauschen(neu string) error {
	alt := a.Programm + ".alt"
	if err := os.Remove(alt); err != nil && !errors.Is(err, os.ErrNotExist) {
		// Die frühere Fassung läuft noch (z. B. als Symbol in der Taskleiste) und lässt sich nicht löschen: eigener Name.
		alt = fmt.Sprintf("%s.alt-%d", a.Programm, time.Now().UnixNano())
	}
	if err := os.Rename(a.Programm, alt); err != nil {
		_ = os.Remove(neu)
		return fmt.Errorf("Programm ließ sich nicht austauschen: %w", err)
	}
	if err := os.Rename(neu, a.Programm); err != nil {
		_ = os.Rename(alt, a.Programm)
		return err
	}
	return nil
}

// programmLaden holt das neue Programm vom Server (gleiche Zertifikatsprüfung, längere Frist für die große Datei).
func (a *Agent) programmLaden() ([]byte, error) {
	adresse, client := a.verbindung()
	req, _ := http.NewRequest(http.MethodGet, adresse+"/agent/programm/"+assetName, nil)
	req.Header.Set("Authorization", "Bearer "+a.ac.Token)
	laden := *client
	laden.Timeout = DownloadFrist
	ctx, abbrechen := context.WithCancel(context.Background())
	defer abbrechen()
	req = req.WithContext(ctx)
	// Wächter: bricht ab, wenn DownloadStille lang keine Daten kamen; solange Daten fließen, hält er das Lebenszeichen frisch
	// (status.json), damit ein zweiter Start der geplanten Aufgabe den ladenden Agent nicht für hängend hält.
	stille := DownloadStille
	var zuletzt, bytesDa, gesamt atomic.Int64
	zuletzt.Store(time.Now().UnixNano())
	var still atomic.Bool
	fertig := make(chan struct{})
	defer close(fertig)
	stand := a.status
	go func() {
		takt := time.NewTicker(min(stille/4, LadenTakt))
		defer takt.Stop()
		for {
			select {
			case <-fertig:
				return
			case <-takt.C:
				if time.Since(time.Unix(0, zuletzt.Load())) > stille {
					still.Store(true)
					abbrechen()
					return
				}
				stand.LadenBytes, stand.LadenGesamt, stand.LadenZeit = bytesDa.Load(), gesamt.Load(), time.Unix(0, zuletzt.Load()).Unix()
				lebenszeichen(a.Ordner, stand)
			}
		}
	}()
	resp, err := laden.Do(req)
	if err != nil {
		if still.Load() {
			return nil, fmt.Errorf("Laden fehlgeschlagen: %s lang keine Antwort", stille)
		}
		return nil, fmt.Errorf("Laden fehlgeschlagen: %w", err)
	}
	defer resp.Body.Close()
	if resp.StatusCode != http.StatusOK {
		return nil, fmt.Errorf("Antwort %d", resp.StatusCode)
	}
	// Größe für die Prozentanzeige: Content-Length, beim gepackten Versand (nginx gzip) die Kopfzeile des Servers.
	if resp.ContentLength > 0 {
		gesamt.Store(resp.ContentLength)
	} else if n, e := strconv.ParseInt(resp.Header.Get("X-Praxisherz-Groesse"), 10, 64); e == nil && n > 0 && n <= 64<<20 {
		gesamt.Store(n)
	}
	data, err := io.ReadAll(&fortschritt{r: io.LimitReader(resp.Body, 64<<20), zuletzt: &zuletzt, bytes: &bytesDa})
	if err != nil {
		if still.Load() {
			return nil, fmt.Errorf("Übertragung abgebrochen: %s lang keine Daten (%d Bytes angekommen)", stille, len(data))
		}
		return nil, fmt.Errorf("Übertragung abgebrochen: %w", err)
	}
	if g := gesamt.Load(); g > 0 && int64(len(data)) != g {
		return nil, fmt.Errorf("Übertragung unvollständig (%d von %d Bytes)", len(data), g)
	}
	return data, nil
}

// fortschritt merkt sich den Zeitpunkt der letzten angekommenen Daten (für den Wächter in programmLaden).
type fortschritt struct {
	r       io.Reader
	zuletzt *atomic.Int64
	bytes   *atomic.Int64
}

func (f *fortschritt) Read(p []byte) (int, error) {
	n, err := f.r.Read(p)
	if n > 0 {
		f.zuletzt.Store(time.Now().UnixNano())
		f.bytes.Add(int64(n))
	}
	return n, err
}

// lebenszeichen schreibt eine Kopie des Zustands mit frischer Zeit nach status.json (während einer langen Übertragung; sonst
// schreibt das der Abruf). Eine Kopie, weil der Wächter neben dem Hauptablauf läuft.
func lebenszeichen(ordner string, s Status) {
	s.Zeit = time.Now().Unix()
	data, _ := json.MarshalIndent(s, "", "  ")
	_ = schreibeAtomar(filepath.Join(ordner, "status.json"), data, 0o644)
}

func dateiHash(pfad string) (string, error) {
	f, err := os.Open(pfad)
	if err != nil {
		return "", err
	}
	defer f.Close()
	h := sha256.New()
	if _, err := io.Copy(h, f); err != nil {
		return "", err
	}
	return hex.EncodeToString(h.Sum(nil)), nil
}

// schreibeAtomar schreibt erst in eine Hilfsdatei und benennt sie dann um (Leser sehen nie eine halbe Datei).
func schreibeAtomar(pfad string, data []byte, mode os.FileMode) error {
	tmp := pfad + ".tmp"
	if err := os.WriteFile(tmp, data, mode); err != nil {
		return err
	}
	if err := os.Rename(tmp, pfad); err != nil {
		_ = os.Remove(tmp)
		return err
	}
	return nil
}

// schreibeGeheim: wie schreibeAtomar, aber die Datei ist schon geschützt, bevor der Inhalt darin steht (unter Windows gilt der Modus
// 0600 nicht: dort erbt eine neue Datei „Benutzer: Lesen“ vom Datenordner; dateiSchuetzen nimmt das zurück).
func schreibeGeheim(pfad string, data []byte) error {
	tmp := pfad + ".tmp"
	_ = os.Remove(tmp)
	f, err := os.OpenFile(tmp, os.O_WRONLY|os.O_CREATE|os.O_EXCL, 0o600)
	if err != nil {
		return err
	}
	if err := f.Close(); err != nil {
		_ = os.Remove(tmp)
		return err
	}
	if err := dateiSchuetzen(tmp); err != nil {
		_ = os.Remove(tmp)
		return fmt.Errorf("Zugang ließ sich nicht schützen: %w", err)
	}
	if err := os.WriteFile(tmp, data, 0o600); err != nil {
		_ = os.Remove(tmp)
		return err
	}
	if err := os.Rename(tmp, pfad); err != nil {
		_ = os.Remove(tmp)
		return err
	}
	return nil
}

// Dienst: Endlosschleife. Kehrt nur zurück, wenn ein neues Programm eingespielt wurde (dann startet die Aufgabe neu).
func (a *Agent) Dienst(stop <-chan struct{}) error {
	pause := 2 * time.Second
	protokoll(a.Ordner, "Agent %s gestartet", version)
	_ = anrufMelden(a.Ordner, nil) // keine Anzeige von vor dem Neustart
	a.offen = offenStarten(a.Ordner, stop)
	if err := a.Plattform.Symbol(a.Programm); err != nil {
		logError(a.Ordner, err)
	}
	go a.notrufWache(stop)
	a.sicherung = neueWachen(a.Ordner, a.Programm)
	go a.sicherung.laufen(stop)
	var anmeldenVersuch time.Time
	ladenFehler := ""
	wartet := false
	for {
		if a.cfg == nil {
			err := a.Laden()
			if errors.Is(err, errKeinZugang) && (anmeldenVersuch.IsZero() || time.Since(anmeldenVersuch) >= AnmeldenPause) {
				anmeldenVersuch = time.Now()
				if ac, e := Anmelden(a.Ordner, a.Client); e == nil {
					protokoll(a.Ordner, "Neu bei Praxisherz angemeldet als Arbeitsplatz %s (kein eigener Zugang vorhanden)", ac.Name)
					err = a.Laden()
				} else {
					err = fmt.Errorf("%w; selbst anmelden gescheitert: %v (Paket von Einrichtung → Arbeitsplätze erneut ausführen)", err, e)
				}
			}
			if err != nil {
				if err.Error() != ladenFehler { // gleicher Fehler nicht jede Minute erneut ins Protokoll
					ladenFehler = err.Error()
					logError(a.Ordner, err)
				}
				a.statusSchreiben(err)
				pause = 60 * time.Second
			}
		}
		protokollPflegen(a.Ordner, time.Now()) // auch wenn tagelang keine Zeile dazukommt
		if a.cfg != nil {
			a.zertBinden()
			if !wartet {
				a.kartenStarten(stop)
			}
			a.anstoss()
			for _, z := range symbolMeldungen(a.Ordner) {
				protokoll(a.Ordner, "Symbol: %s", z)
			}
			a.anrufWahl()
			for _, n := range aufrufeAufraeumen(a.Plattform.GDTOrdner(), time.Now()) {
				protokoll(a.Ordner, "GDT: Aufrufdatei %s lag länger als %v (von T2med nicht übernommen), entfernt", n, AufrufAlt)
			}
			err := a.Schritt()
			if errors.Is(err, errNeustart) {
				return err
			}
			a.telefonPflegen(stop)
			a.alteDrucker()
			a.statusSchreiben(err)
			if w := errors.Is(err, errWartet); w || (wartet && err == nil) {
				if w != wartet {
					protokoll(a.Ordner, "%s", map[bool]string{true: "Angemeldet, wartet auf die Freigabe in Praxisherz (Einrichtung → Arbeitsplätze)", false: "In Praxisherz freigegeben"}[w])
				}
				wartet, a.bindenVersuch = w, time.Time{} // gleich nach der Freigabe das eigene Zertifikat eintragen
			}
			if wartet && errors.Is(err, errWartet) {
				a.anrufSetzen(nil)
				pause = WartetPause
				a.zugangNachladen() // Paket noch einmal ausgeführt, während dieser Zugang wartet
			} else if err != nil {
				a.anrufSetzen(nil) // ohne Verbindung keine veraltete Anzeige
				logError(a.Ordner, err)
				if a.zugangNachladen() {
					pause = time.Second
				}
				if pause < 60*time.Second {
					pause *= 2
				}
			} else {
				pause = 2 * time.Second
			}
		}
		select {
		case <-stop:
			return nil
		case <-time.After(pause):
		}
	}
}

// kartenStarten: einmal je Lauf den Wächter für den Kartenleser starten (nur wo es einen Leser gibt).
func (a *Agent) kartenStarten(stop <-chan struct{}) {
	if a.karten != nil || a.Kartenleser == nil {
		return
	}
	a.t2med = &T2medAblage{}
	a.karten = &Kartenwaechter{
		Leser:     a.Kartenleser,
		Server:    kartenServer(a.verbindung, func() string { return a.ac.Token }),
		Sperren:   rechnerSperren,
		Protokoll: func(format string, args ...any) { protokoll(a.Ordner, format, args...) },
		Schutz: func(v *SchutzVorgabe) {
			if v != nil {
				a.offen.Zu()
			}
			if err := sichtschutzSchreiben(a.Ordner, v, a.status.Name, time.Now()); err != nil {
				protokoll(a.Ordner, "Sichtschutz: %v", err)
			}
		},
		T2med: func(v *T2medVorgabe) {
			nr := a.t2med.Setzen(v, time.Now())
			bereit := a.t2med.Bereit(time.Now())
			if !bereit {
				v = nil
			}
			if err := t2medFensterSchreiben(a.Ordner, v, nr); err != nil {
				protokoll(a.Ordner, "T2med-Anmeldung: %v", err)
			} else if bereit {
				protokoll(a.Ordner, "T2med-Anmeldung bereit, bis die Karte abgenommen wird")
			}
		},
	}
	t2medPipeStarten(a.t2med, a.Ordner, stop)
	go a.karten.Schleife(stop, a.karteAn.Load)
}

// skriptMitBOM: UTF-8-Kennung vor dem Skript (Windows PowerShell 5.1 liest sonst ANSI).
func skriptMitBOM(s string) []byte {
	if strings.HasPrefix(s, "\ufeff") {
		return []byte(s)
	}
	return append([]byte{0xEF, 0xBB, 0xBF}, s...)
}

// serverIPv4: IPv4-Adresse des Servers aus der Adresse in client.json (direkt oder über die Namensauflösung des PCs); "" wenn keine.
// Das Druckerskript nimmt sie, wenn der PC den Servernamen der Drucker nicht kennt.
func serverIPv4(serverURL string) string {
	u, err := url.Parse(serverURL)
	if err != nil || u.Hostname() == "" {
		return ""
	}
	if ip := net.ParseIP(u.Hostname()); ip != nil {
		if v4 := ip.To4(); v4 != nil {
			return v4.String()
		}
		return ""
	}
	adressen, err := net.LookupIP(u.Hostname())
	if err != nil {
		return ""
	}
	for _, ip := range adressen {
		if v4 := ip.To4(); v4 != nil {
			return v4.String()
		}
	}
	return ""
}
