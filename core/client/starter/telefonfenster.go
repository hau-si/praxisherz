package main

// „Dieser Rechner ist das Telefon“: Das Programm am Symbol öffnet nach der Anmeldung am Rechner das Telefonfenster (/telefon/fenster) – einmal,
// auch wenn der Server erst später erreichbar ist – und bietet „Telefon öffnen“ im Menü an. Ob dieser Rechner ein Telefon ist, sagt das
// Telefon-Modul (Aktion „fenster“). Ist Chrome, Edge oder Chromium der Standardbrowser, erscheint es als kleines eigenes Fenster ohne
// Adressleiste; sonst als gewöhnliche Seite (immer der Standardbrowser: nur dort ist die Person in Praxisherz angemeldet).

import (
	"encoding/json"
	"errors"
	"net/http"
	"net/url"
	"os"
	"os/exec"
	"path/filepath"
	"regexp"
	"strings"
	"time"
)

const (
	telFensterWarten = 15 * time.Second // bis der Server zum ersten Mal antwortet
	telFensterTakt   = 5 * time.Minute  // danach: wurde der Rechner inzwischen zugeordnet?
	telFensterGross  = "--window-size=920,700"
	// neustartMarke: Umgebung beim Neustart des Symbols nach einer Aktualisierung – das Fenster ist dann schon offen.
	neustartMarke = "PRAXISHERZ_NEUSTART"
)

var telFensterRe = regexp.MustCompile(`^/[a-z0-9/_-]{1,80}$`)

// telFensterFragen: Adresse des Telefonfensters für diesen Rechner; leer = er ist kein Telefon (auch bei älterem Telefon-Modul).
func telFensterFragen(cfg *Config, client *http.Client) (string, error) {
	link, _, err := telFensterHolen(cfg, client)
	return link, err
}

// telFensterHolen: dazu die Adresse für einen Platz mit Tischtelefon – sie steht nur im Menü und öffnet sich nie von selbst.
func telFensterHolen(cfg *Config, client *http.Client) (fenster, tisch string, err error) {
	if cfg.Tel == "" {
		return "", "", nil
	}
	code, roh, err := telAnfrage(cfg, map[string]any{"action": "fenster"}, client)
	if err != nil {
		return "", "", err
	}
	if code == http.StatusNotFound || code == http.StatusUnprocessableEntity {
		return "", "", nil
	}
	var e struct {
		Ok      bool   `json:"ok"`
		Fenster string `json:"fenster"`
		Tisch   string `json:"tisch"`
	}
	if code != http.StatusOK || json.Unmarshal(roh, &e) != nil || !e.Ok {
		return "", "", errors.New("Telefon: unerwartete Antwort")
	}
	voll := func(pfad string) string {
		if pfad == "" || strings.HasPrefix(pfad, "//") || !telFensterRe.MatchString(pfad) {
			return ""
		}
		return strings.TrimRight(cfg.ServerAdresse, "/") + pfad
	}
	return voll(e.Fenster), voll(e.Tisch), nil
}

// telFensterMerken: Merker für das Menü der Skripte (macOS, Linux), im eigenen Ordner der Person.
func telFensterMerken(an bool) {
	datei := telFensterDatei()
	if datei == "" {
		return
	}
	if !an {
		_ = os.Remove(datei)
		return
	}
	if os.MkdirAll(filepath.Dir(datei), 0o700) == nil {
		_ = os.WriteFile(datei, []byte("an\n"), 0o600)
	}
}

func telFensterDatei() string {
	o, err := os.UserCacheDir()
	if err != nil {
		return ""
	}
	return filepath.Join(o, "praxisherz", "telefonfenster.an")
}

func telFensterDa() bool {
	d := telFensterDatei()
	if d == "" {
		return false
	}
	_, err := os.Stat(d)
	return err == nil
}

// telFensterWache läuft im Prozess des Symbols: fragt, bis der Server antwortet, danach alle fünf Minuten. Geöffnet wird beim ersten „ja“
// nach der Anmeldung am Rechner und wenn der Rechner erst später zum Telefon wird – nie ein zweites Mal von selbst.
type telFensterWache struct {
	offen bool // schon geöffnet (oder nach einer Aktualisierung des Agents noch offen)
	ton   *Ton // Telefon im Agent: solange es übernimmt, öffnet sich kein Fenster von selbst
}

// schritt: eine Abfrage. Liefert die Wartezeit bis zur nächsten.
func (w *telFensterWache) schritt(ordner string, client *http.Client, oeffnen func(*Config, string) error, merken func(bool)) time.Duration {
	cfg, err := loadConfig(filepath.Join(ordner, "client.json"))
	if err != nil {
		return telFensterWarten
	}
	link, tisch, err := telFensterHolen(cfg, client)
	if err != nil {
		return telFensterWarten
	}
	merken(link != "" || tisch != "")
	if link == "" {
		w.offen = false
		return telFensterTakt
	}
	if !w.offen && w.ton.Uebernimmt() {
		return telFensterWarten // fällt es aus (kein Browser, gestört), öffnet sich das Fenster
	}
	if !w.offen {
		if oeffnen(cfg, link) != nil {
			return telFensterWarten
		}
		w.offen = true
	}
	return telFensterTakt
}

func telFensterStarten(ordner string, ton *Ton, merken func(bool)) {
	w := telFensterWache{ton: ton, offen: os.Getenv(neustartMarke) != ""}
	_ = os.Unsetenv(neustartMarke)
	go func() {
		if ton != nil {
			time.Sleep(3 * time.Second) // das Telefon im Agent zuerst fragen lassen
		}
		for {
			time.Sleep(w.schritt(ordner, nil, telFensterOeffnen, merken))
		}
	}()
}

// telFensterJetzt: „Telefon öffnen“ im Menü.
func telFensterJetzt(ordner string) error {
	cfg, err := loadConfig(filepath.Join(ordner, "client.json"))
	if err != nil {
		return errors.New("Praxisherz ist auf diesem Rechner nicht eingerichtet")
	}
	link, tisch, err := telFensterHolen(cfg, nil)
	if err != nil {
		return errors.New("Der Praxisserver ist nicht erreichbar.")
	}
	if link == "" {
		link = tisch
	}
	if link == "" {
		return errors.New("Zu diesem Rechner gehört kein Telefon (Einrichtung → Arbeitsplätze).")
	}
	return telFensterOeffnen(cfg, link)
}

func telFensterOeffnen(cfg *Config, link string) error {
	return fensterOeffnen(browserAdresse(arbeitsplatzLink(cfg, link, nil), cfg), telFensterGross)
}

// fensterOeffnen: Seite als eigenes Fenster ohne Adresszeile, wenn der Standardbrowser das kann; sonst wie jede andere Seite.
func fensterOeffnen(link, gross string) error {
	if b := appBrowser(); len(b) > 0 && exec.Command(b[0], append(append([]string{}, b[1:]...), "--app="+link, gross)...).Start() == nil {
		return nil
	}
	return openBrowser(link)
}

const dokuFensterGross = "--window-size=1280,900"

// eigenesFenster: Doku nimmt ein Gespräch auf und soll dabei nicht zwischen anderen Reitern verschwinden.
func eigenesFenster(link string) bool {
	u, err := url.Parse(link)
	return err == nil && strings.HasPrefix(u.Path, "/doku/")
}

// ---- Standardbrowser erkennen (Texte aus dem System; die Abfragen selbst stehen in plattform_*.go) ----

var progIdRe = regexp.MustCompile(`(?i)ProgId\s+REG_SZ\s+([A-Za-z0-9._-]+)`)
var browserExeRe = regexp.MustCompile(`(?i)"?([A-Z]:\\[^"]*\\(?:chrome|msedge|chromium)\.exe)"?`)

// macAppBrowser: Name der App aus der Liste der zugeordneten Programme (defaults read …launchservices.secure LSHandlers).
func macAppBrowser(liste string) string {
	for _, teil := range strings.Split(liste, "}") {
		klein := strings.ToLower(teil)
		if !strings.Contains(klein, "lshandlerurlscheme = https;") {
			continue
		}
		switch {
		case strings.Contains(klein, `"com.google.chrome"`):
			return "Google Chrome"
		case strings.Contains(klein, `"com.microsoft.edgemac"`):
			return "Microsoft Edge"
		case strings.Contains(klein, `"org.chromium.chromium"`):
			return "Chromium"
		}
	}
	return ""
}

// linuxAppBrowser: Programm zum Eintrag des Standardbrowsers (xdg-settings get default-web-browser).
func linuxAppBrowser(eintrag string) string {
	switch strings.TrimSpace(eintrag) {
	case "google-chrome.desktop", "com.google.Chrome.desktop":
		return "google-chrome"
	case "microsoft-edge.desktop", "com.microsoft.Edge.desktop":
		return "microsoft-edge"
	case "chromium.desktop", "chromium_chromium.desktop":
		return "chromium"
	case "chromium-browser.desktop":
		return "chromium-browser"
	}
	return ""
}
