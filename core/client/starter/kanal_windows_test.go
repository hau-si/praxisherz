//go:build windows

package main

import (
	"io"
	"os"
	"path/filepath"
	"syscall"
	"testing"
	"time"
	"unsafe"
)

func wine() bool { return syscall.NewLazyDLL("ntdll.dll").NewProc("wine_get_version").Find() == nil }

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
	if !wine() {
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

// Wer nur die Rechte aus kanalRechteVerbinde hat (am echten PC: die Person am Bildschirm; der Kanal gehört SYSTEM), muss sich verbinden können.
// Mit GENERIC_WRITE lehnt Windows das ab.
func TestKanalNurMitVerbindeRecht(t *testing.T) {
	var sd uintptr
	if r, _, e := pConvertSddl.Call(uintptr(unsafe.Pointer(w16("D:P(A;;"+kanalRechteVerbinde+";;;WD)"))), 1, uintptr(unsafe.Pointer(&sd)), 0); r == 0 {
		t.Fatal(e)
	}
	sa := securityAttributes{SecurityDescriptor: sd}
	sa.Length = uint32(unsafe.Sizeof(sa))
	name := kanalName(filepath.Join(t.TempDir(), "recht.sock"))
	h, _, e := pCreateNamedPipeW.Call(uintptr(unsafe.Pointer(w16(name))), pipeAccessDuplex|syscall.FILE_FLAG_OVERLAPPED, 0, 1, pipePuffer, pipePuffer, 0, uintptr(unsafe.Pointer(&sa)))
	if syscall.Handle(h) == syscall.InvalidHandle {
		t.Fatal(e)
	}
	defer syscall.CloseHandle(syscall.Handle(h))
	if !wine() { // Wine prüft die Rechte an Pipes nicht
		if c, err := syscall.CreateFile(w16(name), syscall.GENERIC_READ|syscall.GENERIC_WRITE, 0, nil, syscall.OPEN_EXISTING, syscall.FILE_FLAG_OVERLAPPED, 0); err != syscall.ERROR_ACCESS_DENIED {
			syscall.CloseHandle(c)
			t.Fatal("das zu große Recht wurde nicht abgelehnt:", err)
		}
	}
	c, err := pipeOeffnen(name)
	if err != nil {
		t.Fatal(err)
	}
	defer syscall.CloseHandle(c)
	var sitzung uint32
	if r, _, e := pGetNamedPipeServerSessionId.Call(uintptr(c), uintptr(unsafe.Pointer(&sitzung))); r == 0 || sitzung != eigeneSitzung() {
		t.Fatal("Sitzung:", sitzung, e)
	}
}
