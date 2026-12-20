package main

import (
	"bytes"
	"encoding/json"
	"errors"
	"fmt"
	"io"
	"net/http"
	"net/url"
	"regexp"
	"strings"
)

// telLinks: Der Server hat ein Telefon-Modul; das Programm meldet sich dann zusätzlich für Links tel:… an (Plattform.Schemata).
var telLinks bool

var telNummerRe = regexp.MustCompile(`^\+?[0-9]{3,20}$`)

func istTelLink(arg string) bool {
	return len(arg) > 4 && strings.EqualFold(arg[:4], "tel:")
}

// telNummer liest die Nummer aus einem Link tel:… (RFC 3966): ohne Parameter hinter „;“, ohne Leerzeichen, Klammern, Striche und
// Punkte; ein „+“ nur am Anfang. Alles andere (Buchstaben, *, #) wird abgelehnt – gewählt wird nur eine gewöhnliche Rufnummer.
func telNummer(arg string) (string, error) {
	if !istTelLink(arg) {
		return "", errors.New("kein Telefon-Link")
	}
	roh := strings.TrimPrefix(arg[4:], "//")
	if i := strings.IndexAny(roh, ";?"); i >= 0 {
		roh = roh[:i]
	}
	if u, err := url.PathUnescape(roh); err == nil {
		roh = u
	}
	roh = strings.NewReplacer(" ", "", "-", "", ".", "", "(", "", ")", "", "/", "", "\u00a0", "").Replace(strings.TrimSpace(roh))
	if !telNummerRe.MatchString(roh) {
		return "", errors.New("der Link enthält keine gültige Telefonnummer")
	}
	return roh, nil
}

// telWaehlen schickt die Nummer mit der Kennung dieses PCs an das Telefon-Modul (Starter-Schlüssel, Kopf X-Praxisherz-Weg: tel).
// Das Modul lässt das Telefon des Arbeitsplatzes wählen. Hat der PC kein Telefon, antwortet es mit einem Link auf die Seite des
// Telefons (Nummer im Wählfeld); der wird zurückgegeben und im Browser geöffnet. Fehlermeldungen nennen die Nummer nie.
func telWaehlen(cfg *Config, arg string, client *http.Client) (string, error) {
	nummer, err := telNummer(arg)
	if err != nil {
		return "", err
	}
	if cfg.Tel == "" {
		return "", errors.New("Telefon-Link: auf dem Praxisherz-Server ist kein Telefon-Modul bekannt")
	}
	if client == nil {
		client = pinnedClient(cfg)
	}
	payload, _ := json.Marshal(map[string]string{"action": "waehlen", "nummer": nummer, "arbeitsplatz": cfg.Arbeitsplatz})
	anfrage, err := http.NewRequest(http.MethodPost, strings.TrimRight(cfg.ServerAdresse, "/")+cfg.Tel, bytes.NewReader(payload))
	if err != nil {
		return "", err
	}
	anfrage.Header = http.Header{"Content-Type": {"application/json"}, "Authorization": {"Bearer " + cfg.StarterSchluessel}, "X-Praxisherz-Weg": {"tel"}}
	antwort, err := client.Do(anfrage)
	if err != nil {
		return "", errors.New("Telefon-Link: der Server ist nicht erreichbar")
	}
	defer antwort.Body.Close()
	roh, _ := io.ReadAll(io.LimitReader(antwort.Body, 64<<10))
	var e struct {
		Ok     bool   `json:"ok"`
		Link   string `json:"url"`
		Fehler string `json:"error"`
	}
	_ = json.Unmarshal(roh, &e)
	if antwort.StatusCode != http.StatusOK || (!e.Ok && e.Link == "") {
		grund := e.Fehler
		if grund == "" {
			grund = fmt.Sprintf("Antwort %d", antwort.StatusCode)
		}
		return "", fmt.Errorf("Telefon-Link: der Server wählt nicht: %s", grund)
	}
	if e.Link == "" {
		return "", nil
	}
	link, err := url.Parse(e.Link)
	server, _ := url.Parse(cfg.ServerAdresse)
	if err != nil || link.Scheme != "https" || link.Host != server.Host {
		return "", errors.New("Telefon-Link: der Server hat einen unerwarteten Link geschickt")
	}
	return e.Link, nil
}
