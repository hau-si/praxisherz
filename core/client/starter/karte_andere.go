//go:build !windows

package main

import (
	"os/exec"
	"runtime"
)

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
