//go:build darwin

package main

// macOS: Der Agent läuft als LaunchDaemon „de.praxisherz.agent“ (root), das Symbol in der Menüleiste als LaunchAgent
// „de.praxisherz.symbol“ je angemeldetem Benutzer. Daten in /Library/Application Support/Praxisherz (client.json, ca.crt,
// status.json für alle lesbar wie unter Windows; agent.json nur root). Drucker über CUPS (lpadmin), Zertifikat im
// Systemschlüsselbund, Aufrufe aus T2med über die Hilfs-App /Applications/Praxisherz-Starter.app.
// Nicht auf einem Mac geprüft; die Logik der Drucker steht testbar in cups.go.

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
	"syscall"
	"time"
)

const (
	macDaten   = "/Library/Application Support/Praxisherz"
	macApp     = "/Applications/Praxisherz-Starter.app"
	macSymbol  = "/Library/LaunchAgents/de.praxisherz.symbol.plist"
	macGDT     = "/Users/Shared/Praxisherz/GDT"
	macBefehl  = 2 * time.Minute
	lsregister = "/System/Library/Frameworks/CoreServices.framework/Frameworks/LaunchServices.framework/Support/lsregister"
	plistBuddy = "/usr/libexec/PlistBuddy"
	systemBund = "/Library/Keychains/System.keychain"
)

type macPlattform struct{ ordner string }

func neuePlattform(ordner string) Plattform { return &macPlattform{ordner: ordner} }

func datenOrdner() string { return macDaten }

func setupStart() bool { return false }

// befehl führt ein Programm mit fester Frist und englischer Ausgabe aus (lpstat ist sonst übersetzt).
func befehl(name string, args ...string) (string, error) {
	ctx, abbrechen := context.WithTimeout(context.Background(), macBefehl)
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

// Schemata: Aufrufadressen praxisherz-…:// in der Hilfs-App eintragen (die App ruft dieses Programm mit --url auf).
func (m *macPlattform) Schemata(kontexte map[string]string, _ string) error {
	plist := filepath.Join(macApp, "Contents", "Info.plist")
	if _, err := os.Stat(plist); err != nil {
		return errors.New("Hilfs-App fehlt – bitte das Mac-Paket von „Arbeitsplätze“ erneut installieren")
	}
	_, _ = befehl(plistBuddy, "-c", "Delete :CFBundleURLTypes", plist)
	for _, c := range []string{"Add :CFBundleURLTypes array", "Add :CFBundleURLTypes:0 dict", "Add :CFBundleURLTypes:0:CFBundleURLSchemes array"} {
		if _, err := befehl(plistBuddy, "-c", c, plist); err != nil {
			return err
		}
	}
	i := 0
	for schema := range kontexte {
		if !strings.HasPrefix(schema, "praxisherz-") || !cupsName.MatchString(schema) {
			continue
		}
		if _, err := befehl(plistBuddy, "-c", fmt.Sprintf("Add :CFBundleURLTypes:0:CFBundleURLSchemes:%d string %s", i, schema), plist); err != nil {
			return err
		}
		i++
	}
	_, _ = befehl("/usr/bin/codesign", "--force", "--deep", "--sign", "-", macApp)
	_, _ = befehl(lsregister, "-f", macApp) // das Symbol meldet die App zusätzlich für den angemeldeten Benutzer an
	return nil
}

// Zertifizierungsstelle: im Systemschlüsselbund als vertrauenswürdig. macOS erlaubt das ohne Passwort-Rückfrage oft nicht;
// dann bleibt es bei der Eintragung durch das Installationspaket, und die Meldung sagt, was zu tun ist.
func (m *macPlattform) Zertifizierungsstelle(pem []byte) error {
	datei := filepath.Join(m.ordner, "ca.crt")
	if err := os.WriteFile(datei, pem, 0o644); err != nil {
		return err
	}
	if _, err := befehl("/usr/bin/security", "verify-cert", "-c", datei); err == nil {
		return nil // schon vertrauenswürdig
	}
	if _, err := befehl("/usr/bin/security", "add-trusted-cert", "-d", "-r", "trustRoot", "-k", systemBund, datei); err != nil {
		return errors.New("macOS verlangt dafür das Passwort – bitte das Mac-Paket von „Arbeitsplätze“ erneut installieren")
	}
	return nil
}

// druckerHost: Servername, wenn der Mac ihn auflösen kann, sonst die IP aus Praxisherz (leer = Name aus der Liste behalten).
func (m *macPlattform) druckerHost(liste []Drucker) (string, []string) {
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

func (m *macPlattform) geraete() (map[string]string, error) {
	text, err := befehl("/usr/bin/lpstat", "-v")
	if err != nil && !strings.Contains(text, "No destinations") && !strings.Contains(text, "no system default") {
		return nil, fmt.Errorf("Druckerliste nicht lesbar (%v)", err)
	}
	return lpstatGeraete(text), nil
}

// Drucker: fehlende anlegen, Drucker mit alter Adresse umstellen (IPP Everywhere, wie das Installationsskript).
func (m *macPlattform) Drucker(liste []Drucker) (string, error) {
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

func (m *macPlattform) AlteDrucker(liste []Drucker) ([]string, error) {
	ist, err := m.geraete()
	if err != nil {
		return nil, err
	}
	_, hosts := m.druckerHost(liste)
	return cupsAlt(liste, ist, hosts), nil
}

// DruckerEntfernen: nur, was jetzt (erneut geprüft) als alt gilt und am Mac bestätigt wurde.
func (m *macPlattform) DruckerEntfernen(liste []Drucker, namen []string) (string, error) {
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

func (m *macPlattform) GDTOrdner() string {
	_ = os.MkdirAll(macGDT, 0o777)
	_ = os.Chmod(macGDT, 0o777) // T2med (als Benutzer) liest und löscht die Datei
	return macGDT
}

// Symbol: Anstoß-Ordner für alle Benutzer beschreibbar (wie unter Windows) und Startdatei des Symbols für jede Anmeldung.
func (m *macPlattform) Symbol(programm string) error {
	anstoss := filepath.Join(m.ordner, "anstoss")
	if err := os.MkdirAll(anstoss, 0o755); err != nil {
		return err
	}
	if err := os.Chmod(anstoss, 0o1777); err != nil {
		return err
	}
	plist := symbolPlist(programm)
	if alt, err := os.ReadFile(macSymbol); err == nil && string(alt) == plist {
		return nil
	}
	return schreibeAtomar(macSymbol, []byte(plist), 0o644)
}

// symbolPlist: LaunchAgent für das Symbol (jede grafische Anmeldung; startet neu, wenn es endet, z. B. nach einem Update).
func symbolPlist(programm string) string {
	return `<?xml version="1.0" encoding="UTF-8"?>
<!DOCTYPE plist PUBLIC "-//Apple//DTD PLIST 1.0//EN" "http://www.apple.com/DTDs/PropertyList-1.0.dtd">
<plist version="1.0"><dict>
<key>Label</key><string>de.praxisherz.symbol</string>
<key>ProgramArguments</key><array><string>` + xmlText(programm) + `</string><string>--tray</string></array>
<key>LimitLoadToSessionType</key><string>Aqua</string>
<key>RunAtLoad</key><true/>
<key>KeepAlive</key><true/>
<key>ThrottleInterval</key><integer>30</integer>
</dict></plist>
`
}

func xmlText(s string) string {
	return strings.NewReplacer("&", "&amp;", "<", "&lt;", ">", "&gt;").Replace(s)
}

// einzigerDienst: Sperrdatei; ein zweiter Agent wartet höchstens eine Minute (nach einer Aktualisierung endet der alte gleich).
var dienstSperre *os.File

func einzigerDienst() bool {
	f, err := os.OpenFile(filepath.Join(macDaten, "dienst.lock"), os.O_CREATE|os.O_RDWR, 0o600)
	if err != nil {
		return true
	}
	ende := time.Now().Add(time.Minute)
	for {
		if syscall.Flock(int(f.Fd()), syscall.LOCK_EX|syscall.LOCK_NB) == nil {
			dienstSperre = f
			return true
		}
		if time.Now().After(ende) {
			_ = f.Close()
			return false
		}
		time.Sleep(2 * time.Second)
	}
}

// neuStarten: launchd startet den Dienst nach dem Ende selbst neu (KeepAlive).
func neuStarten(string) {}
