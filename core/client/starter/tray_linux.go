//go:build linux

package main

// Symbol in der Leiste und Sichtschutz (Linux): symbol-linux.py mit GTK 3 (python3-gi, auf den üblichen Desktops vorhanden; für das
// Symbol zusätzlich die Bibliothek AppIndicator). Das Skript fragt dieses Programm mit „--ansicht“ und „--schutz“ nach dem Zustand
// und ruft für Knöpfe „--oeffnen“, „--anstoss …“, „--protokoll“, „--schutz-…“ auf (schutz_skript.go). Gestartet wird es bei jeder
// grafischen Anmeldung über /etc/xdg/autostart. Endet es mit 3 (der Agent hat sich aktualisiert), startet das neue Programm.

import (
	_ "embed"
	"errors"
	"os"
	"os/exec"
	"syscall"
)

//go:embed symbol-linux.py
var symbolSkriptLinux []byte

// trayEnde: Ende des Skripts, bei dem das (aktualisierte) Programm neu startet.
const trayEnde = 3

func tray(ordner string) error {
	exe, err := os.Executable()
	if err != nil {
		return err
	}
	python := os.Getenv("PRAXISHERZ_PYTHON") // nur Tests
	if python == "" {
		python = "/usr/bin/python3"
	}
	if _, err := os.Stat(python); err != nil {
		return errors.New("python3 fehlt – Symbol und Sichtschutz brauchen python3-gi (GTK 3)")
	}
	f, err := os.CreateTemp("", "praxisherz-symbol-*.py")
	if err != nil {
		return err
	}
	defer os.Remove(f.Name())
	if _, err := f.Write(symbolSkriptLinux); err != nil {
		f.Close()
		return err
	}
	f.Close()
	cmd := exec.Command(python, f.Name())
	ton := tonStarten(ordner)
	cmd.Env = append(os.Environ(), "PRAXISHERZ_PROGRAMM="+exe, "PRAXISHERZ_DATEN="+ordner, tonUmgebung(ton))
	cmd.Stderr = os.Stderr
	telFensterStarten(ordner, ton, telFensterMerken)
	err = cmd.Run()
	ton.Schluss()
	var ende *exec.ExitError
	if errors.As(err, &ende) && ende.ExitCode() == trayEnde {
		_ = os.Remove(f.Name())
		return syscall.Exec(exe, []string{exe, "--tray"}, append(os.Environ(), neustartMarke+"=1"))
	}
	return err
}

// protokollZeigen öffnet das Protokoll im Programm des Desktops für Textdateien; ohne Protokoll ein Hinweis für das Symbol.
func protokollZeigen(ordner string) string {
	datei := protokollDatei(ordner)
	if datei == "" {
		return "Es gibt noch kein Protokoll. Der Praxisherz-Agent legt es an, sobald er läuft.\n\nLäuft er nicht, bitte das Linux-Paket von Praxisherz (Einrichtung → Arbeitsplätze) erneut installieren."
	}
	if err := exec.Command("xdg-open", datei).Start(); err != nil {
		return "Protokoll: " + datei
	}
	return ""
}
