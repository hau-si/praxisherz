//go:build linux

package main

import (
	"os"
	"os/exec"
	"path/filepath"
	"strconv"
	"strings"
	"syscall"
	"time"
)

const tonGeht = true

const tonMikrofonHilfe = "Das Mikrofon ist gesperrt. Bitte in den Einstellungen des Systems für den Browser erlauben."

func tonBrowserFinden() string {
	for _, n := range []string{"google-chrome", "google-chrome-stable", "microsoft-edge", "microsoft-edge-stable", "chromium", "chromium-browser"} {
		if p, err := exec.LookPath(n); err == nil {
			return p
		}
	}
	return ""
}

// tonProfil: Chromium als Snap darf versteckte Ordner nicht lesen und bekommt seinen eigenen.
func tonProfil(eigen, programm string) string {
	echt, _ := filepath.EvalSymlinks(programm)
	if h, err := os.UserHomeDir(); err == nil && (strings.HasPrefix(programm, "/snap/") || strings.HasSuffix(echt, "/snap") || istSnapHuelle(echt)) {
		return filepath.Join(h, "snap", "chromium", "common", "praxisherz-telefon")
	}
	return filepath.Join(eigen, "profil")
}

func istSnapHuelle(pfad string) bool { // /usr/bin/chromium-browser ist unter Ubuntu ein kurzes Skript, das das Snap startet
	st, err := os.Stat(pfad)
	if err != nil || st.Size() > 16<<10 {
		return false
	}
	roh, _ := os.ReadFile(pfad)
	return strings.Contains(string(roh), "/snap/bin/chromium")
}

func tonBrowserStarten(eigen, adresse string) error {
	programm := tonBrowserFinden()
	if programm == "" {
		return errTonBrowser
	}
	tonBrowserBeenden(eigen)
	schalter, err := tonBrowserVorbereiten(tonProfil(eigen, programm), adresse)
	if err != nil {
		return err
	}
	cmd := exec.Command(programm, schalter...)
	cmd.SysProcAttr = &syscall.SysProcAttr{Setpgid: true}
	if err := cmd.Start(); err != nil {
		return errTonBrowser
	}
	go func() { _ = cmd.Wait() }()
	return nil
}

// tonBrowserBeenden: nur Prozesse der eigenen Person mit genau diesem Profil.
func tonBrowserBeenden(eigen string) {
	programm := tonBrowserFinden()
	if programm == "" {
		return
	}
	profil := tonProfil(eigen, programm)
	_ = os.Remove(filepath.Join(profil, "start.html"))
	for i := 0; i < 20; i++ {
		pids := tonProzesse(profil)
		if len(pids) == 0 {
			return
		}
		for _, p := range pids {
			_ = syscall.Kill(p, map[bool]syscall.Signal{true: syscall.SIGTERM, false: syscall.SIGKILL}[i < 10])
		}
		time.Sleep(100 * time.Millisecond)
	}
}

func tonProzesse(profil string) []int {
	aus := []int{}
	liste, _ := os.ReadDir("/proc")
	for _, e := range liste {
		pid, err := strconv.Atoi(e.Name())
		if err != nil {
			continue
		}
		st, err := os.Stat("/proc/" + e.Name())
		if err != nil || int(st.Sys().(*syscall.Stat_t).Uid) != os.Getuid() {
			continue
		}
		roh, _ := os.ReadFile("/proc/" + e.Name() + "/cmdline")
		for _, a := range strings.Split(string(roh), "\x00") {
			if a == "--user-data-dir="+profil {
				aus = append(aus, pid)
				break
			}
		}
	}
	return aus
}
