//go:build darwin || linux

package main

// Drucker über CUPS (macOS und Linux): gemeinsamer Teil der Plattformen. Die Logik ohne Systemaufrufe steht testbar in cups.go.

import (
	"context"
	"errors"
	"fmt"
	"net"
	"net/url"
	"os"
	"os/exec"
	"path/filepath"
	"strings"
	"time"
)

const befehlFrist = 2 * time.Minute

// cupsSystem: Datenordner des Agents (client.json mit Servername und Adressen).
type cupsSystem struct{ ordner string }

// befehl führt ein Programm mit fester Frist und englischer Ausgabe aus (lpstat ist sonst übersetzt).
func befehl(name string, args ...string) (string, error) {
	ctx, abbrechen := context.WithTimeout(context.Background(), befehlFrist)
	defer abbrechen()
	cmd := exec.CommandContext(ctx, name, args...)
	cmd.Env = append(os.Environ(), "LANG=C", "LC_ALL=C")
	out, err := cmd.CombinedOutput()
	text := strings.TrimSpace(strings.ToValidUTF8(string(out), "?"))
	if ctx.Err() == context.DeadlineExceeded {
		return text, fmt.Errorf("%s antwortet nicht", filepath.Base(name))
	}
	if err != nil {
		if text == "" {
			text = err.Error()
		}
		return text, errors.New(kuerzen(text, 200))
	}
	return text, nil
}

// druckerHost: Servername, wenn der PC ihn auflösen kann, sonst die IP aus Praxisherz (leer = Name aus der Liste behalten).
func (m *cupsSystem) druckerHost(liste []Drucker) (string, []string) {
	var hosts []string
	cfg, err := loadConfig(filepath.Join(m.ordner, "client.json"))
	if err != nil {
		return "", hosts
	}
	u, _ := url.Parse(cfg.ServerAdresse)
	name := ""
	if u != nil {
		name = u.Hostname()
		hosts = append(hosts, name)
	}
	hosts = append(hosts, cfg.ServerIPs...)
	if len(liste) > 0 {
		if du, err := url.Parse(liste[0].URL); err == nil && du.Hostname() != "" {
			name = du.Hostname()
		}
	}
	if name == "" || net.ParseIP(name) != nil {
		return "", hosts
	}
	if _, err := net.LookupHost(name); err == nil {
		return "", hosts
	}
	if ip := serverIPv4(cfg.ServerAdresse); ip != "" {
		return ip, hosts
	}
	if len(cfg.ServerIPs) > 0 {
		return cfg.ServerIPs[0], hosts
	}
	return "", hosts
}

func (m *cupsSystem) geraete() (map[string]string, error) {
	text, err := befehl("/usr/bin/lpstat", "-v")
	if err != nil && !strings.Contains(text, "No destinations") && !strings.Contains(text, "no system default") {
		return nil, fmt.Errorf("Druckerliste nicht lesbar (%v)", err)
	}
	return lpstatGeraete(text), nil
}

// Drucker: fehlende anlegen, Drucker mit alter Adresse umstellen (IPP Everywhere, wie das Installationsskript).
func (m *cupsSystem) Drucker(liste []Drucker) (string, error) {
	ist, err := m.geraete()
	if err != nil {
		return "", err
	}
	host, _ := m.druckerHost(liste)
	schritte, gleich, falsch := cupsPlan(liste, ist, host)
	var neu, fehler []string
	for _, s := range schritte {
		args := []string{"-p", s.Name, "-E", "-v", s.URI, "-m", "everywhere"}
		if s.Papier != "" {
			args = append(args, "-o", "media="+s.Papier)
		}
		if _, err := befehl("/usr/sbin/lpadmin", args...); err != nil {
			fehler = append(fehler, s.Name+": "+err.Error())
			continue
		}
		neu = append(neu, s.Name)
	}
	for _, n := range falsch {
		fehler = append(fehler, n+": Angabe unbrauchbar")
	}
	if len(fehler) > 0 {
		return "", errors.New("Drucker: " + strings.Join(fehler, "; "))
	}
	switch {
	case len(neu) > 0:
		return fmt.Sprintf("%s eingerichtet, %d unverändert", strings.Join(neu, ", "), len(gleich)), nil
	default:
		return fmt.Sprintf("%d unverändert", len(gleich)), nil
	}
}

func (m *cupsSystem) AlteDrucker(liste []Drucker) ([]string, error) {
	ist, err := m.geraete()
	if err != nil {
		return nil, err
	}
	_, hosts := m.druckerHost(liste)
	return cupsAlt(liste, ist, hosts), nil
}

// DruckerEntfernen: nur, was jetzt (erneut geprüft) als alt gilt und am PC bestätigt wurde.
func (m *cupsSystem) DruckerEntfernen(liste []Drucker, namen []string) (string, error) {
	alt, err := m.AlteDrucker(liste)
	if err != nil {
		return "", err
	}
	var weg, fehler []string
	for _, n := range namen {
		if !enthaelt(alt, n) {
			continue
		}
		if _, err := befehl("/usr/sbin/lpadmin", "-x", n); err != nil {
			fehler = append(fehler, n+": "+err.Error())
			continue
		}
		weg = append(weg, n)
	}
	if len(fehler) > 0 {
		return "", errors.New("Entfernen: " + strings.Join(fehler, "; "))
	}
	if len(weg) == 0 {
		return "Nichts entfernt (die Drucker sind nicht mehr als alt erkannt).", nil
	}
	return "Entfernt: " + strings.Join(weg, ", "), nil
}
