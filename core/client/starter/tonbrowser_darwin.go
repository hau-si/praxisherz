//go:build darwin

package main

import (
	"os"
	"os/exec"
	"path/filepath"
	"regexp"
	"strconv"
	"time"
)

const tonGeht = true

const tonMikrofonHilfe = "Das Mikrofon ist gesperrt. Bitte unter Systemeinstellungen → Datenschutz & Sicherheit → Mikrofon den Browser erlauben."

func tonBrowserFinden() string {
	heim, _ := os.UserHomeDir()
	for _, n := range []string{"Google Chrome", "Microsoft Edge", "Chromium"} {
		for _, o := range []string{"/Applications", filepath.Join(heim, "Applications")} {
			if st, err := os.Stat(filepath.Join(o, n+".app")); err == nil && st.IsDir() {
				return filepath.Join(o, n+".app")
			}
		}
	}
	return ""
}

// tonBrowserStarten über „open“: So gehört die Mikrofonfreigabe zum Browser und nicht zu diesem Programm (am Mac des Nutzers geprobt 23.12.2026).
func tonBrowserStarten(eigen, adresse string) error {
	app := tonBrowserFinden()
	if app == "" {
		return errTonBrowser
	}
	tonBrowserBeenden(eigen)
	schalter, err := tonBrowserVorbereiten(filepath.Join(eigen, "profil"), adresse)
	if err != nil {
		return err
	}
	if exec.Command("/usr/bin/open", append([]string{"-gna", app, "--args"}, schalter...)...).Run() != nil {
		return errTonBrowser
	}
	return nil
}

// tonBrowserBeenden: nur Prozesse der eigenen Person mit genau diesem Profil.
func tonBrowserBeenden(eigen string) {
	profil := filepath.Join(eigen, "profil")
	_ = os.Remove(filepath.Join(profil, "start.html"))
	muster := regexp.QuoteMeta("--user-data-dir=" + profil)
	uid := strconv.Itoa(os.Getuid())
	for i := 0; i < 20; i++ {
		signal := "-TERM"
		if i >= 10 {
			signal = "-KILL"
		}
		if exec.Command("/usr/bin/pkill", signal, "-U", uid, "-f", "--", muster).Run() != nil {
			return // keiner mehr da
		}
		time.Sleep(100 * time.Millisecond)
	}
}
