//go:build linux

package main

import (
	"os"
	"path/filepath"
	"strings"
	"testing"
	"time"
)

// Browser starten und beenden: nur der mit dem eigenen Profil; die Startdatei ist danach weg.
func TestTonBrowserStartenBeenden(t *testing.T) {
	d, eigen, fremd := t.TempDir(), t.TempDir(), t.TempDir()
	if os.WriteFile(filepath.Join(d, "google-chrome"), []byte("#!/bin/sh\nwhile :; do sleep 0.1; done\n"), 0o755) != nil {
		t.Fatal()
	}
	alt := os.Getenv("PATH")
	t.Setenv("PATH", t.TempDir())
	if err := tonBrowserStarten(eigen, "x"); err == nil || !strings.Contains(err.Error(), "Chrome") {
		t.Fatal(err)
	}
	t.Setenv("PATH", d+":"+alt)
	adresse := "http://127.0.0.1:45678/" + strings.Repeat("a", 43) + "/"
	for _, x := range []string{eigen, fremd} {
		if err := tonBrowserStarten(x, adresse); err != nil {
			t.Fatal(err)
		}
	}
	defer tonBrowserBeenden(fremd)
	time.Sleep(100 * time.Millisecond)
	profil := filepath.Join(eigen, "profil")
	if st, err := os.Stat(filepath.Join(profil, "start.html")); err != nil || st.Mode().Perm() != 0o600 || len(tonProzesse(profil)) == 0 {
		t.Fatal(err, tonProzesse(profil))
	}
	tonBrowserBeenden(eigen)
	if _, err := os.Stat(filepath.Join(profil, "start.html")); err == nil || len(tonProzesse(profil)) != 0 || len(tonProzesse(filepath.Join(fremd, "profil"))) == 0 {
		t.Fatal("nicht sauber beendet", tonProzesse(profil))
	}
}
