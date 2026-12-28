package main

// GDT-Weg zu T2med (Agent ab 2.10.1): Ist ein Modul in Praxisherz auf „GDT“ eingestellt, schreibt T2med beim Aufruf des Geräts
// „Praxisherz …“ eine Auftragsdatei <PHxx>T2MD.gdt (Satzart 6302; GDT-Schema Empfänger + Absender) in den GDT-Ordner. Das Symbol in der Taskleiste (läuft als
// angemeldeter Benutzer) sieht nach, übernimmt die Datei, schickt sie mit der Aktion an das Modul (wie ein Aufruf praxisherz://) und
// öffnet den Link im Browser. Welche Dateien zu welcher Aktion gehören, steht in client.json („gdt“, vom Agent aus dem Sollzustand).
// Zurück schreibt der Dienst die Ergebnisse (Auftrag „gdt2“: T2MD<PHxx>.gdt mit Satzart 6310 und das PDF daneben).

import (
	"encoding/base64"
	"encoding/json"
	"errors"
	"fmt"
	"net/http"
	"os"
	"path/filepath"
	"regexp"
	"strings"
	"sync/atomic"
	"time"
)

// GDTMax: größte Auftragsdatei von T2med, die angenommen wird.
const GDTMax = 16 * 1024

// GDTAnhangMax: größtes PDF am Ergebnis.
const GDTAnhangMax = 8 * 1024 * 1024

var (
	gdtAuftragRe = regexp.MustCompile(`^[A-Z0-9]{4}T2MD\.gdt$`)
	gdtPDFRe     = regexp.MustCompile(`^[A-Za-z0-9_-]{1,60}\.pdf$`)
	gdtLaeuft    atomic.Bool
)

// gdtAuftraegeSuchen: Auftragsdateien im GDT-Ordner, die in client.json einer Aktion zugeordnet sind (Name → Aktion).
func gdtAuftraegeSuchen(cfg *Config, ordner string) map[string]string {
	out := map[string]string{}
	for datei, aktion := range cfg.GDT {
		if st, err := os.Lstat(filepath.Join(ordner, datei)); err == nil && st.Mode().IsRegular() {
			out[datei] = aktion
		}
	}
	return out
}

// gdtUebernehmen benennt die Datei um (nur einer bekommt sie, auch bei mehreren angemeldeten Benutzern) und liest sie.
func gdtUebernehmen(ordner, datei string) ([]byte, error) {
	quelle := filepath.Join(ordner, datei)
	arbeit := filepath.Join(ordner, fmt.Sprintf(".%s.%d", datei, os.Getpid()))
	if err := os.Rename(quelle, arbeit); err != nil {
		return nil, errors.New("schon übernommen")
	}
	defer os.Remove(arbeit)
	st, err := os.Lstat(arbeit)
	if err != nil || !st.Mode().IsRegular() || st.Size() == 0 || st.Size() > GDTMax {
		return nil, errors.New("Auftragsdatei von T2med leer oder zu groß")
	}
	return os.ReadFile(arbeit)
}

// gdtStarten schickt eine Auftragsdatei an das Modul der Aktion und liefert den Link für den Browser.
func gdtStarten(cfg *Config, aktion string, roh []byte, client *http.Client) (string, error) {
	path, ok := cfg.Aktionen[aktion]
	if !ok {
		return "", fmt.Errorf("die Funktion „%s“ ist an diesem Arbeitsplatz nicht bekannt", aktion)
	}
	body := map[string]any{"action": "launch", "aktion": aktion, "gdt": base64.StdEncoding.EncodeToString(roh)}
	if cfg.Arbeitsplatz != "" {
		body["arbeitsplatz"] = cfg.Arbeitsplatz
	}
	return starten(cfg, path, body, true, client)
}

// gdtPruefen: einmal nachsehen und jeden gefundenen Auftrag abarbeiten (Symbol in der Taskleiste, macOS: „--ansicht“).
// Läuft höchstens einmal gleichzeitig. Fehler stehen in starter.log (ohne Patientendaten).
func gdtPruefen(datenordner string, gdtOrdner string) {
	if gdtOrdner == "" || !gdtLaeuft.CompareAndSwap(false, true) {
		return
	}
	defer gdtLaeuft.Store(false)
	cfg, err := loadConfig(filepath.Join(datenordner, "client.json"))
	if err != nil || len(cfg.GDT) == 0 {
		return
	}
	for datei, aktion := range gdtAuftraegeSuchen(cfg, gdtOrdner) {
		if cfg.imFenster(aktion) { // Fenster an diesem PC statt Browser (offen.go)
			gezeigt, err := offenAusDatei(datenordner, gdtOrdner, datei, aktion, time.Now())
			if err != nil {
				logError(datenordner, err)
			} else if gezeigt {
				protokoll(datenordner, "GDT-Aufruf aus T2med gezeigt: %s", aktion)
			}
			continue
		}
		roh, err := gdtUebernehmen(gdtOrdner, datei)
		if err != nil {
			continue
		}
		offenSchliessen(datenordner) // womöglich ein anderer Patient
		link, err := gdtStarten(cfg, aktion, roh, nil)
		if err == nil {
			err = browserOeffnen(cfg, link)
		}
		if err != nil {
			logError(datenordner, fmt.Errorf("GDT-Aufruf %s: %w", aktion, err))
			continue
		}
		protokoll(datenordner, "GDT-Aufruf aus T2med geöffnet: %s", aktion)
	}
}

// gdtErgebnisSchreiben: Auftrag „gdt2“ – Ergebnis für T2med in den GDT-Ordner (PDF zuerst, dann die GDT-Datei, beides atomar).
// Liegt die vorige Ergebnisdatei noch da (T2med hat sie nicht übernommen), meldet er „belegt“; Praxisherz gibt den Auftrag später erneut.
func (a *Agent) gdtErgebnisSchreiben(daten json.RawMessage) (bool, string) {
	var d struct {
		Datei  string `json:"datei"`
		Inhalt string `json:"inhalt"`
		Anhang *struct {
			Datei string `json:"datei"`
			Daten string `json:"daten"`
		} `json:"anhang"`
	}
	if json.Unmarshal(daten, &d) != nil || !gdtDatei.MatchString(d.Datei) || gdtAuftragRe.MatchString(d.Datei) || strings.HasPrefix(strings.ToUpper(d.Datei), "AUFRUF") {
		return false, "GDT-Ergebnis ungültig"
	}
	inhalt, err := base64.StdEncoding.DecodeString(d.Inhalt)
	if err != nil || len(inhalt) == 0 || len(inhalt) > 256*1024 {
		return false, "GDT-Ergebnis ungültig"
	}
	var pdf []byte
	if d.Anhang != nil {
		pdf, err = base64.StdEncoding.DecodeString(d.Anhang.Daten)
		if err != nil || !gdtPDFRe.MatchString(d.Anhang.Datei) || len(pdf) > GDTAnhangMax || !strings.HasPrefix(string(pdf[:min(len(pdf), 5)]), "%PDF-") {
			return false, "GDT-Anhang ungültig"
		}
	}
	ordner := a.Plattform.GDTOrdner()
	if ordner == "" {
		return false, "GDT-Ordner ist kein gewöhnlicher Ordner (Verknüpfung?)"
	}
	if err := os.MkdirAll(ordner, 0o775); err != nil {
		return false, "GDT-Ordner nicht anlegbar"
	}
	ziel := filepath.Join(ordner, d.Datei)
	if _, err := os.Lstat(ziel); err == nil {
		return false, "belegt: T2med hat das vorige Ergebnis noch nicht übernommen"
	}
	if pdf != nil {
		if err := schreibeAtomar(filepath.Join(ordner, d.Anhang.Datei), pdf, 0o664); err != nil {
			return false, "PDF nicht geschrieben"
		}
	}
	if err := schreibeAtomar(ziel, inhalt, 0o664); err != nil {
		return false, "GDT-Datei nicht geschrieben"
	}
	return true, "geschrieben"
}
