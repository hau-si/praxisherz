//go:build windows

package main

import (
	"io"
	"os"
	"path/filepath"
	"syscall"
	"testing"
	"time"
)

func testPerson() uint32 {
	kanalServerSitzung = eigeneSitzung // im Test läuft der „Dienst“ in derselben Sitzung
	return eigeneSitzung()
}

// Fristen, Schließen während des Lesens, große Mengen in beide Richtungen, mehrere Verbindungen; der Name gehört dem ersten Programm.
func TestKanalWindows(t *testing.T) {
	testPerson()
	pfad := filepath.Join(t.TempDir(), "telefon.sock")
	l, err := kanalOeffnen(pfad)
	if err != nil {
		t.Fatal(err)
	}
	// Wine kennt FILE_FLAG_FIRST_PIPE_INSTANCE nicht; Windows lehnt den zweiten ab
	if syscall.NewLazyDLL("ntdll.dll").NewProc("wine_get_version").Find() != nil {
		if _, err := kanalOeffnen(pfad); err == nil {
			t.Fatal("Name doppelt vergeben")
		}
	}
	go func() {
		for {
			c, err := l.Accept()
			if err != nil {
				return
			}
			go func() { _, _ = io.Copy(c, c); c.Close() }()
		}
	}()
	for i := 0; i < 3; i++ {
		c, err := kanalVerbinden(pfad)
		if err != nil {
			t.Fatal(i, err)
		}
		_ = c.SetReadDeadline(time.Now().Add(100 * time.Millisecond))
		if _, err := c.Read(make([]byte, 5)); !os.IsTimeout(err) {
			t.Fatal("Frist:", err)
		}
		_ = c.SetReadDeadline(time.Time{})
		viel := make([]byte, 300_000)
		for i := range viel {
			viel[i] = byte(i * 7)
		}
		go func() { _, _ = c.Write(viel) }()
		zurueck := make([]byte, len(viel))
		if _, err := io.ReadFull(c, zurueck); err != nil || string(zurueck) != string(viel) {
			t.Fatal("Inhalt:", err)
		}
		fertig := make(chan error)
		go func() { _, err := c.Read(make([]byte, 5)); fertig <- err }()
		time.Sleep(50 * time.Millisecond)
		c.Close()
		select {
		case err := <-fertig:
			if err == nil {
				t.Fatal("nach dem Schließen gelesen")
			}
		case <-time.After(3 * time.Second):
			t.Fatal("Schließen hängt")
		}
	}
	l.Close()
	if _, err := kanalVerbinden(pfad); err == nil {
		t.Fatal("nach dem Schließen verbunden")
	}
}
