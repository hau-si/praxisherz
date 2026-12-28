//go:build windows

package main

import (
	"bytes"
	"os"
	"testing"
)

func TestPasswortMerkenMitWindows(t *testing.T) {
	t.Setenv("LocalAppData", t.TempDir())
	p, pw := `E:\praxisherz-release-2027.pem`, []byte("Geheim-äöü-123")
	if err := passwortMerken(p, pw); err != nil {
		t.Fatal(err)
	}
	roh, _ := os.ReadFile(merkdatei(p))
	if len(roh) == 0 || bytes.Contains(roh, []byte("Geheim")) {
		t.Fatal("Passwort steht lesbar in der Datei")
	}
	if da, err := passwortHolen(`F:\praxisherz-release-2027.pem`); err != nil || !bytes.Equal(da, pw) {
		t.Fatal("nicht zurückgelesen", err)
	}
	if !vergessen(p) {
		t.Fatal("nicht gelöscht")
	}
	if da, err := passwortHolen(p); err == nil || len(da) > 0 {
		t.Fatal("nach dem Löschen noch da")
	}
}
