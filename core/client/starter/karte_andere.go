//go:build !windows

package main

import (
	"os/exec"
	"runtime"
)

// Kartenleser gibt es zurzeit nur unter Windows (PC/SC über winscard.dll, ohne Zusatzpakete). Unter macOS und Linux bräuchte
// der Agent die Bibliotheken des Systems; das folgt mit einer eigenen Fassung.
func neuerKartenleser() Kartenleser { return nil }

// rechnerSperren: Bildschirm sperren (macOS: Bildschirm aus; sperrt, wenn in den Systemeinstellungen „Passwort sofort verlangen“
// gewählt ist. Linux: alle Sitzungen über systemd-logind). Wird erst mit einem Kartenleser für diese Systeme gebraucht.
func rechnerSperren() error {
	if runtime.GOOS == "darwin" {
		return exec.Command("/usr/bin/pmset", "displaysleepnow").Run()
	}
	return exec.Command("loginctl", "lock-sessions").Run()
}

// dateiSchuetzen: außerhalb von Windows genügt der Modus 0600 der Datei.
func dateiSchuetzen(pfad string) error { return nil }
