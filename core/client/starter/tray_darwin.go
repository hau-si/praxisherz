//go:build darwin

package main

// Symbol in der Menüleiste (macOS): symbol-macos.js über osascript. Das Skript fragt dieses Programm alle 5 Sekunden mit
// „--ansicht“ nach dem Zustand (dieselbe Ansicht wie das Statusfenster unter Windows) und ruft für die Knöpfe „--oeffnen“,
// „--anstoss …“ und „--protokoll“ auf. Endet es (z. B. nach einer Aktualisierung des Agents), startet launchd es neu.

import (
	_ "embed"
	"os"
	"os/exec"
)

//go:embed symbol-macos.js
var symbolSkript []byte

func tray(string) error {
	exe, err := os.Executable()
	if err != nil {
		return err
	}
	// Aufrufe aus T2med für diesen Benutzer anmelden (der Agent trägt die Adressen als root in die Hilfs-App ein).
	_ = exec.Command(lsregister, "-f", macApp).Run()
	f, err := os.CreateTemp("", "praxisherz-symbol-*.js")
	if err != nil {
		return err
	}
	defer os.Remove(f.Name())
	if _, err := f.Write(symbolSkript); err != nil {
		f.Close()
		return err
	}
	f.Close()
	cmd := exec.Command("/usr/bin/osascript", "-l", "JavaScript", f.Name())
	cmd.Env = append(os.Environ(), "PRAXISHERZ_PROGRAMM="+exe)
	return cmd.Run()
}

// protokollZeigen öffnet das Protokoll in TextEdit; ohne Protokoll ein Hinweis für das Symbol.
func protokollZeigen(ordner string) string {
	datei := protokollDatei(ordner)
	if datei == "" {
		return "Es gibt noch kein Protokoll. Der Praxisherz-Agent legt es an, sobald er läuft.\n\nLäuft er nicht, bitte das Mac-Paket von Praxisherz (Einrichtung → Arbeitsplätze) erneut installieren."
	}
	if err := exec.Command("/usr/bin/open", "-e", datei).Run(); err != nil {
		return "Protokoll: " + datei
	}
	return ""
}
