package main

// Drucker über CUPS (macOS, später Linux): Plan aus der Ausgabe von „lpstat -v“ und der Druckerliste von Praxisherz.
// Hier steht nur die Logik ohne Systemaufrufe, damit sie auch unter Linux getestet werden kann; die Aufrufe von lpadmin
// stehen in plattform_darwin.go. Gleiche Regeln wie das Windows-Skript: fehlende Drucker anlegen, Drucker mit alter Adresse
// umstellen, nichts ungefragt löschen; „alt“ ist ein Drucker, dessen Adresse auf diesen Server zeigt, der aber nicht (mehr)
// in der Liste steht – auch eine Kopie unter anderem Namen.

import (
	"net"
	"net/url"
	"regexp"
	"sort"
	"strings"
)

var cupsName = regexp.MustCompile(`^[A-Za-z0-9_.-]{1,64}$`)
var cupsPapier = regexp.MustCompile(`^[A-Za-z0-9_.-]{1,40}$`)

// lpstatGeraete liest „lpstat -v“ (mit LANG=C): „device for NAME: URI“ je Zeile.
func lpstatGeraete(text string) map[string]string {
	out := map[string]string{}
	for _, z := range strings.Split(text, "\n") {
		z = strings.TrimSpace(z)
		rest, ok := strings.CutPrefix(z, "device for ")
		if !ok {
			continue
		}
		name, uri, ok := strings.Cut(rest, ": ")
		if ok && cupsName.MatchString(name) {
			out[name] = strings.TrimSpace(uri)
		}
	}
	return out
}

// cupsAdresse: ipp://<host>:631/printers/<Name> aus der Adresse von Praxisherz (http://server:631/printers/Name);
// host ersetzt den Servernamen, wenn ihn der Mac nicht kennt (dann die IP). ok=false bei unbrauchbarer Angabe.
func cupsAdresse(d Drucker, host string) (string, bool) {
	u, err := url.Parse(d.URL)
	if err != nil || (u.Scheme != "http" && u.Scheme != "ipp" && u.Scheme != "https" && u.Scheme != "ipps") || u.Hostname() == "" ||
		!cupsName.MatchString(d.Name) || !strings.HasPrefix(u.Path, "/printers/") {
		return "", false
	}
	port := u.Port()
	if port == "" {
		port = "631"
	}
	if host == "" {
		host = u.Hostname()
	}
	return "ipp://" + net.JoinHostPort(host, port) + u.Path, true
}

// CupsSchritt ist ein anzulegender oder umzustellender Drucker.
type CupsSchritt struct {
	Name, URI, Papier string
	Neu               bool
}

// cupsPlan: was zu tun ist. gleich = Namen der Drucker, die schon richtig eingerichtet sind; falsch = unbrauchbare Angaben.
func cupsPlan(soll []Drucker, ist map[string]string, host string) (schritte []CupsSchritt, gleich, falsch []string) {
	for _, d := range soll {
		uri, ok := cupsAdresse(d, host)
		if !ok {
			falsch = append(falsch, d.Name)
			continue
		}
		vorhanden, da := ist[d.Name]
		if da && vorhanden == uri {
			gleich = append(gleich, d.Name)
			continue
		}
		papier := ""
		if cupsPapier.MatchString(d.Papier) {
			papier = d.Papier
		}
		schritte = append(schritte, CupsSchritt{Name: d.Name, URI: uri, Papier: papier, Neu: !da})
	}
	return
}

// cupsAlt: Drucker, deren Adresse auf diesen Server zeigt (Name oder eine seiner Adressen, Pfad /printers/…), die aber nicht in
// der Liste von Praxisherz stehen. Sortiert, damit die Meldung im Symbol stabil bleibt.
func cupsAlt(soll []Drucker, ist map[string]string, hosts []string) []string {
	eigen := map[string]bool{}
	for _, h := range hosts {
		if h = strings.ToLower(strings.Trim(h, "[]")); h != "" {
			eigen[h] = true
		}
	}
	for _, d := range soll {
		if u, err := url.Parse(d.URL); err == nil && u.Hostname() != "" {
			eigen[strings.ToLower(u.Hostname())] = true
		}
	}
	namen := map[string]bool{}
	for _, d := range soll {
		namen[d.Name] = true
	}
	var alt []string
	for name, uri := range ist {
		u, err := url.Parse(uri)
		if err != nil || namen[name] || !strings.HasPrefix(u.Path, "/printers/") || !eigen[strings.ToLower(u.Hostname())] {
			continue
		}
		alt = append(alt, name)
	}
	sort.Strings(alt)
	return alt
}
