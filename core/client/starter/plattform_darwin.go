//go:build darwin

package main

// macOS: Der Agent läuft als LaunchDaemon „de.praxisherz.agent“ (root), das Symbol in der Menüleiste als LaunchAgent
// „de.praxisherz.symbol“ je angemeldetem Benutzer. Daten in /Library/Application Support/Praxisherz (client.json, ca.crt,
// status.json für alle lesbar wie unter Windows; agent.json nur root). Drucker über CUPS (lpadmin), Zertifikat im
// Systemschlüsselbund, Aufrufe aus T2med über die Hilfs-App /Applications/Praxisherz-Starter.app.
// Nicht auf einem Mac geprüft; die Logik der Drucker steht testbar in cups.go.

import (
	"errors"
	"os"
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
	lsregister = "/System/Library/Frameworks/CoreServices.framework/Frameworks/LaunchServices.framework/Support/lsregister"
	plistBuddy = "/usr/libexec/PlistBuddy"
	systemBund = "/Library/Keychains/System.keychain"
)

type macPlattform struct{ cupsSystem }

func neuePlattform(ordner string) Plattform { return &macPlattform{cupsSystem{ordner: ordner}} }

func datenOrdner() string { return macDaten }

func setupStart() bool { return false }

// Schemata: nur die Aufrufadresse praxisherz:// in der Hilfs-App eintragen (die App ruft dieses Programm mit --url auf);
// frühere Einträge praxisherz-…:// fallen dabei weg, weil die Liste neu geschrieben wird.
func (m *macPlattform) Schemata(_ string) error {
	plist := filepath.Join(macApp, "Contents", "Info.plist")
	if _, err := os.Stat(plist); err != nil {
		return errors.New("Hilfs-App fehlt – bitte das Mac-Paket von „Arbeitsplätze“ erneut installieren")
	}
	_, _ = befehl(plistBuddy, "-c", "Delete :CFBundleURLTypes", plist)
	for _, c := range []string{"Add :CFBundleURLTypes array", "Add :CFBundleURLTypes:0 dict", "Add :CFBundleURLTypes:0:CFBundleURLSchemes array",
		"Add :CFBundleURLTypes:0:CFBundleURLSchemes:0 string " + Schema} {
		if _, err := befehl(plistBuddy, "-c", c, plist); err != nil {
			return err
		}
	}
	if telLinks { // Links tel:… (am Mac wählt man die App einmal als Standard für Anrufe: FaceTime → Einstellungen → „Standard für Anrufe“)
		if _, err := befehl(plistBuddy, "-c", "Add :CFBundleURLTypes:0:CFBundleURLSchemes:1 string tel", plist); err != nil {
			return err
		}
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
