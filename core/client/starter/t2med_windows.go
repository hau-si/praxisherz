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
	pGetClientRectT2              = u32.NewProc("GetClientRect")
	pClientToScreen               = u32.NewProc("ClientToScreen")
	pGetDCT2                      = u32.NewProc("GetDC")
	pReleaseDCT2                  = u32.NewProc("ReleaseDC")
	pSetThreadDpiAwareness        = u32.NewProc("SetThreadDpiAwarenessContext")
	gdi32T2                       = syscall.NewLazyDLL("gdi32.dll")
	pGetPixel                     = gdi32T2.NewProc("GetPixel")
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
	vkSpace, vkShift, vkQ   = 0x20, 0x10, 0x51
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
	t2medTipp.Merken(f)
	// Auch ohne Karte hinsehen: so bemerkt das Symbol Abmelden, Sperren und Anmelden von Hand (dann ist unbekannt, wer angemeldet ist).
	erkennung := t2medTipp.Erkennung(f)
	if !erkennung.An {
		return
	}
	hwnd, _, _ := pGetForegroundWindowT2.Call()
	titel := fensterTitel(hwnd)
	nurTitel := erkennung
	nurTitel.Programm = ""
	if hwnd == 0 || !t2medPasst(nurTitel, titel, "") { // erst der billige Blick auf den Titel
		return
	}
	var pid uint32
	pGetWindowThreadProcessId.Call(hwnd, uintptr(unsafe.Pointer(&pid)))
	pfad := programmPfad(pid)
	if !t2medPasst(erkennung, titel, pfad) {
		return
	}
	maske := t2medMaskeVorn(hwnd)
	t2medTipp.Sehen(pid, maske, time.Now())
	if !f.An {
		return
	}
	was := t2medTipp.Was(f, hwnd, titel, pfad, maske)
	if was == "" {
		return
	}
	// Auch bei Fehlschlag nie zweimal: Maske bis sie verschwindet, Wechsel je Auflegen.
	t2medTipp.Erledigt("m", f.Nr, hwnd, time.Now())
	if was == "wechseln" {
		t2medTipp.Erledigt("w", f.Nr, hwnd, time.Now())
	}
	b := t2medHolen()
	benutzer, passwort, _, ok := t2medDaten(b)
	for i := range b {
		b[i] = 0
	}
	if !ok {
		return
	}
	vorn := func() bool { cur, _, _ := pGetForegroundWindowT2.Call(); return cur == hwnd }
	for _, s := range t2medFolge(was, benutzer, passwort) {
		if !vorn() {
			return // anderes Fenster vorn: sofort aufhören
		}
		switch {
		case s.Text != "":
			for _, z := range syscall.StringToUTF16(s.Text) {
				if z == 0 {
					break
				}
				tasteSenden(0, z, keyeventfUnicode)
				tasteSenden(0, z, keyeventfUnicode|keyeventfKeyup)
			}
		case s.Taste == "warten":
			// Die Maske mit Benutzername und Passwort muss jetzt da sein (wieder blau, wieder vorn), sonst nichts tippen.
			for i := 0; i < 10 && !(vorn() && t2medMaskeVorn(hwnd)); i++ {
				time.Sleep(200 * time.Millisecond)
			}
			time.Sleep(400 * time.Millisecond)
			if !vorn() || !t2medMaskeVorn(hwnd) {
				return
			}
		case s.Taste == "alles":
			tasten([]uint16{vkCtrl, vkA})
		case s.Taste == "wechseln":
			tasten([]uint16{vkCtrl, vkShift, vkQ})
		case s.Taste == "tab":
			tasten([]uint16{vkTab})
		case s.Taste == "leer":
			tasten([]uint16{vkSpace})
		}
		time.Sleep(80 * time.Millisecond)
	}
	t2medTipp.Getippt(t2medKennung(benutzer), time.Now())
}

// tasten: Tasten nacheinander drücken und in umgekehrter Reihenfolge loslassen (z. B. Strg+A).
func tasten(vks []uint16) {
	for _, vk := range vks {
		tasteSenden(vk, 0, 0)
	}
	for i := len(vks) - 1; i >= 0; i-- {
		tasteSenden(vks[i], 0, keyeventfKeyup)
	}
}

// t2medMaskeVorn: Farben an den Messpunkten der Fensterfläche lesen (in echten Bildpunkten, auch bei Bildschirmskalierung).
func t2medMaskeVorn(hwnd uintptr) bool {
	alt, _, _ := pSetThreadDpiAwareness.Call(^uintptr(3)) // DPI_AWARENESS_CONTEXT_PER_MONITOR_AWARE_V2 (-4)
	if alt != 0 {
		defer pSetThreadDpiAwareness.Call(alt)
	}
	var r rect
	if ok, _, _ := pGetClientRectT2.Call(hwnd, uintptr(unsafe.Pointer(&r))); ok == 0 || r.R-r.L < 400 || r.B-r.T < 300 {
		return false
	}
	ursprung := struct{ X, Y int32 }{}
	if ok, _, _ := pClientToScreen.Call(hwnd, uintptr(unsafe.Pointer(&ursprung))); ok == 0 {
		return false
	}
	dc, _, _ := pGetDCT2.Call(0)
	if dc == 0 {
		return false
	}
	defer pReleaseDCT2.Call(0, dc)
	farben := make([][3]uint8, 0, len(t2medMesspunkte))
	for _, p := range t2medMesspunkte {
		x := ursprung.X + int32(float64(r.R-r.L)*p[0])
		y := ursprung.Y + int32(float64(r.B-r.T)*p[1])
		c, _, _ := pGetPixel.Call(dc, uintptr(x), uintptr(y))
		if uint32(c) == 0xFFFFFFFF { // CLR_INVALID
			return false
		}
		farben = append(farben, [3]uint8{uint8(c), uint8(c >> 8), uint8(c >> 16)})
	}
	return t2medMaske(farben)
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
