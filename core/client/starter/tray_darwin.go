//go:build darwin

package main

// Symbol in der Menüleiste (macOS): symbol-macos.js über osascript. Das Skript fragt dieses Programm alle 5 Sekunden mit
// „--ansicht“ nach dem Zustand (dieselbe Ansicht wie das Statusfenster unter Windows) und ruft für die Knöpfe „--oeffnen“,
// „--anstoss …“ und „--protokoll“ auf. Endet es nach einer Aktualisierung des Agents,
// startet das neue Programm; nach einem Fehler startet launchd es neu.

import (
	_ "embed"
	"os"
	"os/exec"
	"syscall"
	"time"
)

//go:embed symbol-macos.js
var symbolSkript []byte

func tray(ordner string) error {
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
	ton := tonStarten(ordner)
	cmd.Env = append(os.Environ(), "PRAXISHERZ_PROGRAMM="+exe, tonUmgebung(ton))
	telFensterStarten(ordner, ton, telFensterMerken)
	seit := time.Now()
	err = cmd.Run()
	ton.Schluss()
	if err != nil || time.Since(seit) < time.Minute {
		return err // launchd startet neu
	}
	// Der Agent hat sich aktualisiert: das neue Programm übernimmt (das Telefonfenster ist dann schon offen)
	_ = os.Remove(f.Name())
	return syscall.Exec(exe, []string{exe, "--tray"}, append(os.Environ(), neustartMarke+"=1"))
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
