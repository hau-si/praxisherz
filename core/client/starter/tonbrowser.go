package main

// Unsichtbarer Browser für das Telefon im Agent (ton.go): Chrome, Edge oder Chromium der Person mit eigenem Profil, ohne Fenster. Dieses Profil öffnet nur
// die eigene Seite: Die Adresse wird streng geprüft, andere Namen als 127.0.0.1 löst dieser Browser nicht auf. Die Adresse mit dem Schlüssel steht nicht in
// der Prozessliste, sondern in start.html im privaten Ordner der Person.

import (
	"errors"
	"net/url"
	"os"
	"path/filepath"
	"regexp"
	"strings"
)

var tonAdresseRe = regexp.MustCompile(`^http://127\.0\.0\.1:[0-9]{4,5}/[A-Za-z0-9_-]{43}/$`)

var errTonBrowser = errors.New("Für das Telefon an diesem Rechner fehlt Google Chrome oder Microsoft Edge.")

// tonBrowserVorbereiten legt start.html ab und liefert die Schalter für den Browser.
func tonBrowserVorbereiten(profil, adresse string) ([]string, error) {
	if !tonAdresseRe.MatchString(adresse) {
		return nil, errors.New("unerwartete Adresse")
	}
	if err := os.MkdirAll(profil, 0o700); err != nil {
		return nil, err
	}
	start := filepath.Join(profil, "start.html")
	if err := os.WriteFile(start, []byte("<!doctype html><script>location.replace(\""+adresse+"\")</script>\n"), 0o600); err != nil {
		return nil, err
	}
	return []string{"--headless=new", "--user-data-dir=" + profil, "--no-first-run", "--no-default-browser-check", "--disable-extensions", "--disable-sync",
		"--disable-background-networking", "--disable-background-timer-throttling", "--host-resolver-rules=MAP * ~NOTFOUND , EXCLUDE 127.0.0.1",
		"--use-fake-ui-for-media-stream", "--autoplay-policy=no-user-gesture-required", dateiAdresse(start)}, nil
}

// dateiAdresse: file-Adresse eines Pfads (Windows: C:\\… → file:///C:/…).
func dateiAdresse(pfad string) string {
	p := filepath.ToSlash(pfad)
	if !strings.HasPrefix(p, "/") {
		p = "/" + p
	}
	return (&url.URL{Scheme: "file", Path: p}).String()
}

// gleichesProgramm: gleicher Pfad; nach einer Aktualisierung läuft das alte Programm noch als „….alt“ bzw. „….alt-…“ weiter.
func gleichesProgramm(eigen, andere string) bool {
	stamm := func(p string) string {
		p = strings.ToLower(p)
		if i := strings.LastIndex(p, ".exe.alt"); i > 0 {
			p = p[:i+4]
		}
		return p
	}
	return andere != "" && stamm(eigen) == stamm(andere)
}
