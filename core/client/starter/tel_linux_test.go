//go:build linux

package main

import (
	"strings"
	"testing"
)

func TestTelDesktopEintrag(t *testing.T) {
	telLinks = false
	if strings.Contains(desktopEintrag("/opt/praxisherz-agent/praxisherz-starter"), "x-scheme-handler/tel") {
		t.Fatal("tel ohne Telefon-Modul angemeldet")
	}
	telLinks = true
	defer func() { telLinks = false }()
	if !strings.Contains(desktopEintrag("/opt/praxisherz-agent/praxisherz-starter"), "x-scheme-handler/praxisherz;x-scheme-handler/tel;") {
		t.Fatal("tel fehlt im Eintrag")
	}
}
