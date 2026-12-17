//go:build windows

package main

import (
	"os"
	"strings"
	"syscall"
	"time"
	"unsafe"
)

// Windows-Teil der Anmeldung in T2med mit der Karte (Logik in t2med.go). Nicht auf Windows und nicht mit T2med geprüft.
//
// Dienst (SYSTEM): lokale Pipe, nur ausgehend, nur für angemeldete Personen am PC lesbar, keine Zugriffe übers Netz. Jede Verbindung
// wird geprüft: Das andere Ende muss dieses Programm sein (gleicher Pfad unter „Programme“) und in der Sitzung am Bildschirm laufen.
// Symbol (Sitzung der Person): Anmeldefenster von T2med vorn? Dann Daten holen und tippen; kommt ein anderes Fenster nach vorn, Abbruch.

var (
	advapi32                      = syscall.NewLazyDLL("advapi32.dll")
	pConvertSddl                  = advapi32.NewProc("ConvertStringSecurityDescriptorToSecurityDescriptorW")
	k32                           = syscall.NewLazyDLL("kernel32.dll")
	pCreateNamedPipeW             = k32.NewProc("CreateNamedPipeW")
	pConnectNamedPipe             = k32.NewProc("ConnectNamedPipe")
	pDisconnectNamedPipe          = k32.NewProc("DisconnectNamedPipe")
	pFlushFileBuffers             = k32.NewProc("FlushFileBuffers")
	pGetNamedPipeClientProcessId  = k32.NewProc("GetNamedPipeClientProcessId")
	pProcessIdToSessionId         = k32.NewProc("ProcessIdToSessionId")
	pWTSGetActiveConsoleSessionId = k32.NewProc("WTSGetActiveConsoleSessionId")
	pOpenProcess                  = k32.NewProc("OpenProcess")
	pQueryFullProcessImageNameW   = k32.NewProc("QueryFullProcessImageNameW")
	pLocalFree                    = k32.NewProc("LocalFree")
	u32                           = syscall.NewLazyDLL("user32.dll")
	pGetWindowTextW               = u32.NewProc("GetWindowTextW")
	pGetWindowThreadProcessId     = u32.NewProc("GetWindowThreadProcessId")
	pSendInput                    = u32.NewProc("SendInput")
	pGetForegroundWindowT2        = u32.NewProc("GetForegroundWindow")
)

const (
	pipeAccessOutbound      = 0x00000002
	fileFlagFirstInstance   = 0x00080000
	pipeRejectRemoteClients = 0x00000008
	errorPipeConnected      = 535
	processQueryLimited     = 0x1000
	inputKeyboard           = 1
	keyeventfKeyup          = 0x0002
	keyeventfUnicode        = 0x0004
	vkTab, vkReturn, vkCtrl = 0x09, 0x0D, 0x11
	vkA                     = 0x41
)

type securityAttributes struct {
	Length             uint32
	SecurityDescriptor uintptr
	InheritHandle      uint32
}

// ---- Dienst ---------------------------------------------------------------------------------------------------------
func t2medPipeStarten(a *T2medAblage, ordner string, stop <-chan struct{}) {
	// Liegengebliebene Datei aus einem früheren Lauf: nichts liegt bereit.
	_ = t2medFensterSchreiben(ordner, nil, 0)
	var sd uintptr
	// SYSTEM darf alles, angemeldete Personen am PC (IU) nur lesen; geschützt gegen Vererbung.
	if r, _, _ := pConvertSddl.Call(uintptr(unsafe.Pointer(w16("D:P(A;;GA;;;SY)(A;;GR;;;IU)"))), 1, uintptr(unsafe.Pointer(&sd)), 0); r == 0 {
		protokoll(ordner, "T2med-Anmeldung: Pipe nicht möglich")
		return
	}
	go func() {
		defer pLocalFree.Call(sd)
		for {
			select {
			case <-stop:
				return
			default:
			}
			t2medPipeEinmal(a, sd)
		}
	}()
}

func t2medPipeEinmal(a *T2medAblage, sd uintptr) {
	sa := securityAttributes{SecurityDescriptor: sd}
	sa.Length = uint32(unsafe.Sizeof(sa))
	h, _, _ := pCreateNamedPipeW.Call(uintptr(unsafe.Pointer(w16(t2medPipe))), pipeAccessOutbound|fileFlagFirstInstance, pipeRejectRemoteClients,
		1, 4096, 4096, 0, uintptr(unsafe.Pointer(&sa)))
	if syscall.Handle(h) == syscall.InvalidHandle {
		time.Sleep(5 * time.Second)
		return
	}
	defer syscall.CloseHandle(syscall.Handle(h))
	if r, _, e := pConnectNamedPipe.Call(h, 0); r == 0 && e != syscall.Errno(errorPipeConnected) {
		return
	}
	defer pDisconnectNamedPipe.Call(h)
	antwort := []byte("{}")
	if t2medPartnerGeprueft(h) {
		if b, ok := a.Abgeben(time.Now()); ok {
			antwort = b
		}
	}
	var n uint32
	_ = syscall.WriteFile(syscall.Handle(h), antwort, &n, nil)
	pFlushFileBuffers.Call(h)
	for i := range antwort {
		antwort[i] = 0
	}
}

// t2medPartnerGeprueft: anderes Ende = dieses Programm in der Sitzung am Bildschirm.
func t2medPartnerGeprueft(h uintptr) bool {
	var pid, sitzung uint32
	if r, _, _ := pGetNamedPipeClientProcessId.Call(h, uintptr(unsafe.Pointer(&pid))); r == 0 {
		return false
	}
	if r, _, _ := pProcessIdToSessionId.Call(uintptr(pid), uintptr(unsafe.Pointer(&sitzung))); r == 0 {
		return false
	}
	if aktiv, _, _ := pWTSGetActiveConsoleSessionId.Call(); uint32(aktiv) != sitzung {
		return false
	}
	eigen, err := os.Executable()
	return err == nil && strings.EqualFold(programmPfad(pid), eigen)
}

func programmPfad(pid uint32) string {
	p, _, _ := pOpenProcess.Call(processQueryLimited, 0, uintptr(pid))
	if p == 0 {
		return ""
	}
	defer syscall.CloseHandle(syscall.Handle(p))
	buf := make([]uint16, 1024)
	n := uint32(len(buf))
	if r, _, _ := pQueryFullProcessImageNameW.Call(p, 0, uintptr(unsafe.Pointer(&buf[0])), uintptr(unsafe.Pointer(&n))); r == 0 {
		return ""
	}
	return syscall.UTF16ToString(buf[:n])
}

// ---- Symbol ---------------------------------------------------------------------------------------------------------
var (
	t2medTipp   T2medTipper
	t2medOrdner string
)

// t2medTakt: aus dem Zeitgeber des Symbols (zweimal je Sekunde), nicht während der Sichtschutz liegt.
func t2medTakt() {
	if !t2medTippenFrei || t2medOrdner == "" || (sf != nil && sf.sichtbar) {
		return
	}
	f := T2medFensterLesen(t2medOrdner, time.Now())
	if !f.An {
		return
	}
	hwnd, _, _ := pGetForegroundWindowT2.Call()
	titel := fensterTitel(hwnd)
	var pid uint32
	pGetWindowThreadProcessId.Call(hwnd, uintptr(unsafe.Pointer(&pid)))
	if !t2medTipp.Soll(f, hwnd, titel, programmPfad(pid)) {
		return
	}
	t2medTipp.Erledigt(f.Nr, hwnd, time.Now()) // auch bei Fehlschlag: nie zweimal ins selbe Fenster
	b := t2medHolen()
	benutzer, passwort, _, ok := t2medDaten(b)
	for i := range b {
		b[i] = 0
	}
	if !ok {
		return
	}
	for _, s := range t2medFolge(benutzer, passwort) {
		if cur, _, _ := pGetForegroundWindowT2.Call(); cur != hwnd {
			return // anderes Fenster vorn: sofort aufhören
		}
		if s.Text != "" {
			for _, z := range syscall.StringToUTF16(s.Text) {
				if z == 0 {
					break
				}
				tasteSenden(0, z, keyeventfUnicode)
				tasteSenden(0, z, keyeventfUnicode|keyeventfKeyup)
			}
			continue
		}
		switch s.Taste {
		case "alles":
			tasteSenden(vkCtrl, 0, 0)
			tasteSenden(vkA, 0, 0)
			tasteSenden(vkA, 0, keyeventfKeyup)
			tasteSenden(vkCtrl, 0, keyeventfKeyup)
		case "tab":
			tasteSenden(vkTab, 0, 0)
			tasteSenden(vkTab, 0, keyeventfKeyup)
		case "enter":
			tasteSenden(vkReturn, 0, 0)
			tasteSenden(vkReturn, 0, keyeventfKeyup)
		}
		time.Sleep(60 * time.Millisecond)
	}
}

func fensterTitel(hwnd uintptr) string {
	if hwnd == 0 {
		return ""
	}
	buf := make([]uint16, 256)
	n, _, _ := pGetWindowTextW.Call(hwnd, uintptr(unsafe.Pointer(&buf[0])), uintptr(len(buf)))
	return syscall.UTF16ToString(buf[:n])
}

// t2medHolen: Daten aus der Pipe des Dienstes (leer, wenn nichts bereitliegt oder schon zu oft abgegeben).
func t2medHolen() []byte {
	h, err := syscall.CreateFile(w16(t2medPipe), syscall.GENERIC_READ, 0, nil, syscall.OPEN_EXISTING, 0, 0)
	if err != nil {
		return nil
	}
	defer syscall.CloseHandle(h)
	buf := make([]byte, 4096)
	var n uint32
	if syscall.ReadFile(h, buf, &n, nil) != nil {
		return nil
	}
	return buf[:n]
}

type tastenEingabe struct {
	Typ   uint32
	_     uint32
	Vk    uint16
	Scan  uint16
	Flags uint32
	Zeit  uint32
	Extra uintptr
	_     [8]byte
}

func tasteSenden(vk, scan uint16, flags uint32) {
	e := tastenEingabe{Typ: inputKeyboard, Vk: vk, Scan: scan, Flags: flags}
	pSendInput.Call(1, uintptr(unsafe.Pointer(&e)), unsafe.Sizeof(e))
}
