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

// Die Rechte aus kanalRechteVerbinde (mehr hat die Person am Bildschirm am Kanal des Dienstes nicht) müssen zum Verbinden reichen.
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

// Die echte Lage am Praxis-PC, von scripts/windows-kanal-probe.ps1 gestartet: PRAXISHERZ_KANAL_PROBE=dienst läuft als SYSTEM, =person als gewöhnlicher
// angemeldeter Benutzer ohne Adminrechte (nur bei der Prüfung auf GitHub). Beide sind dasselbe Programm, wie am PC.
func TestKanalProbe(t *testing.T) {
	art := os.Getenv("PRAXISHERZ_KANAL_PROBE")
	pfad := filepath.Join(os.Getenv("PRAXISHERZ_KANAL_ORDNER"), "telefon.sock")
	switch art {
	case "dienst":
		l, err := kanalOeffnen(pfad)
		if err != nil {
			t.Fatal(err)
		}
		time.AfterFunc(60*time.Second, func() { l.Close() })
		for {
			c, err := l.Accept()
			if err != nil {
				return
			}
			sitzung, erkannt := gegenstelle(c)
			t.Logf("Dienst: Gegenstelle in Sitzung %d, erkannt: %v", sitzung, erkannt)
			if erkannt {
				_, _ = c.Write([]byte("ja"))
			}
			c.Close()
		}
	case "person":
		var pid, sitzung uint32
		h, err := syscall.CreateFile(w16(kanalName(pfad)), syscall.GENERIC_READ|syscall.GENERIC_WRITE, 0, nil, syscall.OPEN_EXISTING, syscall.FILE_FLAG_OVERLAPPED, 0)
		t.Log("Verbinden mit GENERIC_WRITE:", err)
		if err == nil {
			r, _, e := k32.NewProc("GetNamedPipeServerProcessId").Call(uintptr(h), uintptr(unsafe.Pointer(&pid)))
			t.Log("Prozess des Dienstes:", r != 0, e)
			r, _, e = pProcessIdToSessionId.Call(uintptr(pid), uintptr(unsafe.Pointer(&sitzung)))
			t.Log("Sitzung über den Prozess:", r != 0, sitzung, e)
			syscall.CloseHandle(h)
			time.Sleep(300 * time.Millisecond)
		}
		c, err := kanalVerbinden(pfad) // wie am PC: der Dienst muss in Sitzung 0 laufen
		if err != nil {
			t.Fatal("Verbinden wie der Agent:", err)
		}
		defer c.Close()
		_ = c.SetReadDeadline(time.Now().Add(5 * time.Second))
		b := make([]byte, 2)
		if _, err := io.ReadFull(c, b); err != nil {
			t.Fatal("Der Dienst hat das Programm am Symbol nicht erkannt:", err)
		}
	default:
		t.Skip("nur mit scripts/windows-kanal-probe.ps1")
	}
}
