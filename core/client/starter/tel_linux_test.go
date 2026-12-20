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

func TestMimeappsTel(t *testing.T) {
	neu, anders := mimeappsTel("", true)
	if !anders || neu != "[Default Applications]\n"+telMimeZeile+"\n" {
		t.Fatalf("leere Datei: %q", neu)
	}
	if _, anders = mimeappsTel(neu, true); anders {
		t.Fatal("zweiter Lauf ändert")
	}
	if zurueck, anders := mimeappsTel(neu, false); !anders || strings.Contains(zurueck, "tel=") {
		t.Fatalf("entfernen: %q", zurueck)
	}
	vorhanden := "[Added Associations]\nx-scheme-handler/tel=anderes.desktop\n\n[Default Applications]\ntext/html=firefox.desktop\n"
	neu, anders = mimeappsTel(vorhanden, true)
	if !anders || !strings.Contains(neu, "[Default Applications]\n"+telMimeZeile+"\ntext/html=firefox.desktop\n") || !strings.HasPrefix(neu, "[Added Associations]\nx-scheme-handler/tel=anderes.desktop\n") {
		t.Fatalf("vorhandene Datei: %q", neu)
	}
	fremd := "[Default Applications]\nx-scheme-handler/tel=anderes.desktop\n"
	if neu, anders = mimeappsTel(fremd, true); anders || neu != fremd {
		t.Fatal("fremde Vorgabe überschrieben")
	}
	if neu, anders = mimeappsTel(fremd, false); anders || neu != fremd {
		t.Fatal("fremde Vorgabe entfernt")
	}
}
