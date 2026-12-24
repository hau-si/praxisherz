//go:build windows

package main

import (
	"fmt"
	"os"
	"runtime"
	"strings"
	"sync"
	"syscall"
	"time"
	"unicode/utf16"
	"unsafe"
)

// Windows-Teil der Anmeldung in T2med mit der Karte (Logik in t2med.go). Nicht auf Windows und nicht mit T2med geprüft.
//
// Dienst (SYSTEM): lokale Pipe, nur ausgehend, nur für angemeldete Personen am PC lesbar, keine Zugriffe übers Netz. Jede Verbindung
// wird geprüft: Das andere Ende muss dieses Programm sein (gleicher Pfad unter „Programme“) und in der Sitzung am Bildschirm laufen.
// Symbol (Sitzung der Person): Anmeldefenster von T2med vorn? Dann im Hintergrund Daten holen und tippen (t2med_tippen.go, dort auch, was
// geschieht, wenn jemand dabei klickt oder tippt).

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
	pWaitNamedPipeW               = k32.NewProc("WaitNamedPipeW")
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
	pGetKeyboardLayout            = u32.NewProc("GetKeyboardLayout")
	pVkKeyScanExW                 = u32.NewProc("VkKeyScanExW")
	pMapVirtualKeyExW             = u32.NewProc("MapVirtualKeyExW")
	pGetKeyStateT2                = u32.NewProc("GetKeyState")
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
var t2medPipeOrdner string // Datenordner des Dienstes (fürs Protokoll)

func t2medPipeStarten(a *T2medAblage, ordner string, stop <-chan struct{}) {
	t2medPipeOrdner = ordner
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
	if grund := t2medPartnerGrund(h); grund == "" {
		if b, ok := a.Abgeben(time.Now()); ok {
			antwort = b
		} else if a.Bereit(time.Now()) {
			t2medPipeMelden("T2med-Anmeldung: Zugangsdaten nicht abgegeben (schon %d-mal je Auflegen oder zu kurz nacheinander)", t2medAbgabenMax)
		}
	} else if a.Bereit(time.Now()) {
		t2medPipeMelden("T2med-Anmeldung: Abfrage abgelehnt – %s", grund)
	} else {
		// Das Symbol fragt nur, wenn t2med.json eine Anmeldung ankündigt; liegt hier nichts, war die Karte schon wieder weg oder die Freigabe abgelaufen.
		t2medPipeMelden("T2med-Anmeldung: Abfrage des Symbols, aber keine Zugangsdaten bereit (Karte abgenommen oder Freigabe abgelaufen)")
	}
	var n uint32
	_ = syscall.WriteFile(syscall.Handle(h), antwort, &n, nil)
	pFlushFileBuffers.Call(h)
	for i := range antwort {
		antwort[i] = 0
	}
}

var (
	t2medPipeZuletzt string
	t2medPipeZeit    time.Time
)

// t2medPipeMelden: gleiche Meldung höchstens alle zehn Minuten (das Symbol fragt bei Fehlschlag alle paar Sekunden).
func t2medPipeMelden(format string, args ...any) {
	text := fmt.Sprintf(format, args...)
	if text == t2medPipeZuletzt && time.Since(t2medPipeZeit) < 10*time.Minute {
		return
	}
	t2medPipeZuletzt, t2medPipeZeit = text, time.Now()
	protokoll(t2medPipeOrdner, "%s", text)
}

// t2medPartnerGrund: "" = anderes Ende ist dieses Programm in der Sitzung am Bildschirm; sonst der Grund der Ablehnung.
func t2medPartnerGrund(h uintptr) string {
	var pid, sitzung uint32
	if r, _, _ := pGetNamedPipeClientProcessId.Call(h, uintptr(unsafe.Pointer(&pid))); r == 0 {
		return "Gegenstelle unbekannt"
	}
	if r, _, _ := pProcessIdToSessionId.Call(uintptr(pid), uintptr(unsafe.Pointer(&sitzung))); r == 0 {
		return "Sitzung der Gegenstelle unbekannt"
	}
	if aktiv, _, _ := pWTSGetActiveConsoleSessionId.Call(); uint32(aktiv) != sitzung {
		return fmt.Sprintf("Symbol läuft in Sitzung %d, am Bildschirm ist Sitzung %d (Fernzugriff wie Remotedesktop wird nicht unterstützt)", sitzung, uint32(aktiv))
	}
	eigen, err := os.Executable()
	if err != nil {
		return "eigenes Programm unbekannt"
	}
	if andere := programmPfad(pid); !strings.EqualFold(andere, eigen) {
		return fmt.Sprintf("Symbol läuft aus %q statt %q (bitte abmelden und neu anmelden)", andere, eigen)
	}
	return ""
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
	// Läuft gerade ein Versuch? Nur der Fenster-Thread liest und ändert beides; das Ergebnis kommt über den Kanal.
	t2medLaeuft bool
	t2medFertig = make(chan func(), 1)
)

// t2medTakt: aus dem Zeitgeber des Symbols (zweimal je Sekunde), nicht während der Sichtschutz liegt. Was es sieht und warum es
// nicht tippt, schreibt es je Auflegen einmal ins Protokoll (symbolMelden) – nie Fenstertitel, Benutzernamen oder Passwörter.
func t2medTakt() {
	if t2medLaeuft {
		select {
		case auswerten := <-t2medFertig:
			t2medLaeuft = false
			auswerten()
		default:
		}
		return
	}
	if !t2medTippenFrei || t2medOrdner == "" || (sf != nil && sf.sichtbar) {
		return
	}
	jetzt := time.Now()
	f := T2medFensterLesen(t2medOrdner, jetzt)
	t2medTipp.Merken(f)
	melden := func(grund, format string, args ...any) {
		if f.An && t2medTipp.Melden(f.Nr, grund) {
			symbolMelden(t2medOrdner, "T2med-Anmeldung: "+format, args...)
		}
	}
	melden("bereit", "Zugangsdaten liegen bereit, warte auf das Fenster „%s“ im Vordergrund", f.Titel)
	if t2medTipp.VornFaellig(f, jetzt) {
		if w := t2medFensterSuchen(f); w != 0 {
			t2medTipp.VornErledigt()
			if vorn, _, _ := pGetForegroundWindowT2.Call(); vorn != w {
				fensterNachVorn(w)
				symbolMelden(t2medOrdner, "T2med-Anmeldung: T2med nach vorn geholt")
			}
		} else if !t2medTipp.VornFaellig(f, jetzt.Add(t2medTaktZeit)) {
			melden("vorn", "Kein T2med-Fenster zum Nach-vorn-Holen gefunden (läuft T2med?)")
		}
	}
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
		name := pfad
		if i := strings.LastIndexAny(name, `\/`); i >= 0 {
			name = name[i+1:]
		}
		melden("programm", "Fenster „%s“ ist vorn, gehört aber zum Programm %q statt %q (Einstellung „Programmdatei“ prüfen)", f.Titel, name, f.Programm)
		return
	}
	farben, gemessen := t2medMessen(hwnd)
	maske := gemessen && t2medMaske(farben)
	if !gemessen || (!maske && t2medDialog(hwnd)) {
		// Weder Anmeldemaske noch Hauptfenster (z. B. „Anmeldung fehlgeschlagen“): sagt nichts darüber, ob jemand angemeldet ist
		if !gemessen {
			melden("messen", "T2med ist vorn, die Farben des Fensters ließen sich nicht lesen (Fenster zu klein oder minimiert?)")
		}
		return
	}
	t2medTipp.Sehen(pid, maske, jetzt)
	if !f.An {
		return
	}
	was := t2medTipp.Was(f, hwnd, titel, pfad, maske)
	if was == "" {
		switch {
		case maske:
			// schon getippt: Die Maske ist noch da (Anmeldung gescheitert oder T2med braucht länger)
			melden("maske-noch", "Anmeldemaske noch da; kein zweiter Versuch bei diesem Auflegen (sonst droht eine Sperre in T2med)")
		case t2medTipp.Wer() == "":
			melden("unbekannt", "T2med ist vorn und angemeldet, aber nicht von Praxisherz – unbekannt, wer; ohne „Auch wechseln, wenn …“ wird nicht gewechselt. "+
				"Keine Anmeldemaske erkannt (Farben: %s)", t2medFarbenText(farben))
		case t2medTipp.Wer() == f.Kennung:
			melden("schon", "In T2med ist schon diese Person angemeldet")
		}
		return
	}
	if t2medTipp.Wartet(jetzt) {
		return
	}
	feststell, _, _ := pGetKeyStateT2.Call(0x14) // VK_CAPITAL
	t2medLaeuft = true
	go t2medVersuch(f, was, hwnd, pid, feststell&1 != 0, melden)
}

// t2medVersuch (Hintergrund): Zugangsdaten holen und tippen. Der Fenster-Thread bleibt dabei frei; er wertet das Ergebnis im nächsten Takt aus.
func t2medVersuch(f T2medFenster, was string, hwnd uintptr, pid uint32, feststell bool, melden func(grund, format string, args ...any)) {
	runtime.LockOSThread()
	defer runtime.UnlockOSThread()
	holen := func() (string, string, string) {
		b, fehler := t2medHolen()
		benutzer, passwort, nr, ok := t2medDaten(b)
		if ok {
			f.Nr = nr // inzwischen andere Karte aufgelegt: Dann gilt der Versuch für sie (sonst folgte gleich ein zweiter)
		}
		for i := range b {
			b[i] = 0
		}
		if !ok && fehler == "" {
			fehler = "der Dienst hat nichts abgegeben – den Grund nennt die Zeile „T2med-Anmeldung: …“ des Dienstes kurz davor oder danach"
		}
		return benutzer, passwort, fehler
	}
	a := t2medAblauf{h: &t2medWin{pid: pid, feststell: feststell, maske: t2medMaskeVorn}, art: was, fenster: hwnd, holen: holen}
	e := a.Lauf()
	t2medFertig <- func() { t2medAuswerten(f, was, hwnd, e, melden) }
}

// t2medAuswerten (Fenster-Thread): merken, protokollieren, bei Abbruch die Person bitten, sich selbst anzumelden.
func t2medAuswerten(f T2medFenster, was string, hwnd uintptr, e T2medErgebnis, melden func(grund, format string, args ...any)) {
	jetzt := time.Now()
	text, person := t2medGrundText(e.Grund)
	switch e.Grund {
	case t2medUnruhe:
		melden("unruhe", "%s, bis eine halbe Sekunde Ruhe ist", text)
		return
	case t2medOhneDaten:
		// Nicht als erledigt merken: kurz warten und erneut fragen (der Dienst gibt höchstens dreimal je Auflegen ab).
		t2medTipp.Pause(jetzt)
		melden("pipe", "%s: %s", text, e.Fehler)
		return
	}
	art := map[string]string{"maske": "Anmeldemaske", "wechseln": "Benutzerwechsel mit Strg+Umschalt+Q"}[was]
	if e.Neu {
		melden("neu", "(%s) Anmeldemaske ist ein neues Fenster, übernommen", art)
	}
	// Auch bei Abbruch nie zweimal bei diesem Auflegen, egal in welchem Fenster, bis das Hauptfenster zu sehen war.
	t2medTipp.Erledigt("m", f.Nr, hwnd, jetzt)
	t2medTipp.Erledigt("m", f.Nr, e.Fenster, jetzt)
	if was == "wechseln" {
		t2medTipp.Erledigt("w", f.Nr, hwnd, jetzt)
	}
	t2medTipp.Abschliessen(f.Nr)
	if e.Fertig {
		t2medTipp.Getippt(e.Kennung, jetzt)
		symbolMelden(t2medOrdner, "T2med-Anmeldung (%s): Benutzername und Passwort eingetippt, „Anmelden“ gedrückt", art)
		return
	}
	zusatz := ""
	if e.Grund == t2medKeineMaske {
		farben, _ := t2medMessen(e.Fenster)
		zusatz = " (Farben: " + t2medFarbenText(farben) + ")"
	}
	symbolMelden(t2medOrdner, "T2med-Anmeldung (%s) abgebrochen: %s%s", art, text, zusatz)
	if person != "" && tz != nil {
		symbolBlase(tz.hwnd, "Praxisherz – T2med", person, true)
	}
}

// t2medDialog: Gehört das Fenster einem anderen sichtbaren Fenster (Meldung, Rückfrage)? Dann ist es nicht das Hauptfenster.
func t2medDialog(hwnd uintptr) bool {
	besitzer, _, _ := pGetWindowT2.Call(hwnd, 4) // GW_OWNER
	if besitzer == 0 {
		return false
	}
	sichtbar, _, _ := pIsVisibleT2.Call(besitzer)
	return sichtbar != 0
}

const t2medTaktZeit = 500 * time.Millisecond

var (
	t2medSuche       T2medFenster
	t2medSucheSperre sync.Mutex
	t2medGefunden    uintptr
	t2medSucheRuf    = syscall.NewCallback(t2medSucheFenster)
	pEnumWindowsT2   = u32.NewProc("EnumWindows")
	pIsVisibleT2     = u32.NewProc("IsWindowVisible")
	pIsIconicT2      = u32.NewProc("IsIconic")
	pShowWindowT2    = u32.NewProc("ShowWindow")
	pSetFgT2         = u32.NewProc("SetForegroundWindow")
	pKeybdT2         = u32.NewProc("keybd_event")
)

// t2medSucheFenster: Rückruf für EnumWindows (nur im Fenster-Thread des Symbols).
func t2medSucheFenster(hwnd, _ uintptr) uintptr {
	if v, _, _ := pIsVisibleT2.Call(hwnd); v == 0 {
		return 1
	}
	var pid uint32
	pGetWindowThreadProcessId.Call(hwnd, uintptr(unsafe.Pointer(&pid)))
	pfad := ""
	if t2medSuche.Programm != "" {
		pfad = programmPfad(pid)
	}
	if t2medPasst(t2medSuche, fensterTitel(hwnd), pfad) {
		t2medGefunden = hwnd
		return 0
	}
	return 1
}

// t2medFensterSuchen: sichtbares Fenster von T2med (Titel und, wenn eingestellt, Programm); 0 = keins.
func t2medFensterSuchen(f T2medFenster) uintptr {
	t2medSucheSperre.Lock() // auch aus dem Hintergrund (Klick auf das rote Herz), nicht nur aus dem Fenster-Thread
	defer t2medSucheSperre.Unlock()
	t2medSuche, t2medGefunden = f, 0
	pEnumWindowsT2.Call(t2medSucheRuf, 0)
	return t2medGefunden
}

// t2medNachKlickVorn: nach einem Klick auf das rote Herz (Fenster am Symbol, Fenster „Anruf“) T2med nach vorn holen. Die Akte
// öffnet T2med kurz danach selbst; ohne das bliebe sie hinter dem Browser verborgen. Läuft T2med nicht, geschieht nichts.
func t2medNachKlickVorn(ordner string) {
	if w := t2medFensterSuchen(t2medVornZiel(T2medFensterLesen(ordner, time.Now()))); w != 0 {
		if vorn, _, _ := pGetForegroundWindowT2.Call(); vorn != w {
			fensterNachVorn(w)
		}
	}
}

// fensterNachVorn: aus der Taskleiste holen und nach vorn. Windows verweigert das Programmen im Hintergrund manchmal; ein kurzer
// Druck auf Alt hebt die Sperre auf (wie beim Sichtschutz). Ist es schon vorn, wird nichts gedrückt.
func fensterNachVorn(hwnd uintptr) {
	if vorn, _, _ := pGetForegroundWindowT2.Call(); vorn != 0 && vorn == hwnd {
		return
	}
	if klein, _, _ := pIsIconicT2.Call(hwnd); klein != 0 {
		pShowWindowT2.Call(hwnd, 9) // SW_RESTORE
	}
	altTippen()
	pSetFgT2.Call(hwnd)
}

// altTippen: Alt kurz drücken, ohne dass das Programm davor sein Menü anwählt. Alt allein tut genau das; das Menü verschluckt dann die nächste
// Tastenkombination (unter echtem Windows geprüft: Strg+A und „Benutzer wechseln“ kamen nicht an). Die Taste 0xE8 dazwischen ist nirgends belegt.
func altTippen() {
	for _, t := range [][2]uintptr{{0x12, 0}, {0xE8, 0}, {0xE8, 2}, {0x12, 2}} { // 0x12 = VK_MENU, 2 = KEYEVENTF_KEYUP
		pKeybdT2.Call(t[0], 0, t[1], 0)
	}
}

// zeichenFolge: ein Zeichen. Was es auf der Tastatur gibt (Buchstaben, Ziffern, Zeichen mit Umschalt), als echter Tastendruck; alles andere
// (AltGr, tote Tasten wie ^ oder ´, Sonderzeichen) und bei Feststelltaste als Unicode-Zeichen. Manche Programme (z. B. in Java) nehmen
// Unicode-Eingaben nicht zuverlässig an.
func zeichenFolge(hwnd uintptr, r rune, feststell bool) []tastenEingabe {
	faden, _, _ := pGetWindowThreadProcessId.Call(hwnd, 0)
	layout, _, _ := pGetKeyboardLayout.Call(faden)
	einheiten := utf16.Encode([]rune{r})
	if len(einheiten) == 1 && !feststell { // Mit Feststelltaste kämen Buchstaben vertauscht an
		t, _, _ := pVkKeyScanExW.Call(uintptr(einheiten[0]), layout)
		vk, mod := uint16(t&0xFF), (t>>8)&0xFF
		if int16(t) != -1 && vk != 0 && mod&^1 == 0 {
			if zeichen, _, _ := pMapVirtualKeyExW.Call(uintptr(vk), 2, layout); zeichen&0x80000000 == 0 { // keine tote Taste
				if mod&1 != 0 {
					return tastenFolge([]uint16{vkShift, vk})
				}
				return tastenFolge([]uint16{vk})
			}
		}
	}
	var e []tastenEingabe
	for _, z := range einheiten {
		e = append(e, taste(0, z, keyeventfUnicode), taste(0, z, keyeventfUnicode|keyeventfKeyup))
	}
	return e
}

// tastenFolge: Tasten nacheinander drücken und in umgekehrter Reihenfolge loslassen (z. B. Strg+A).
func tastenFolge(vks []uint16) []tastenEingabe {
	var e []tastenEingabe
	for _, vk := range vks {
		e = append(e, taste(vk, 0, 0))
	}
	for i := len(vks) - 1; i >= 0; i-- {
		e = append(e, taste(vks[i], 0, keyeventfKeyup))
	}
	return e
}

// tasten: für andere Zwecke als die Anmeldung in T2med (ohne deren Kennzeichen; deren Sperre hielte sie auf wie jede fremde Eingabe).
func tasten(vks []uint16) {
	e := tastenFolge(vks)
	for i := range e {
		e[i].Extra = 0
	}
	pSendInput.Call(uintptr(len(e)), uintptr(unsafe.Pointer(&e[0])), unsafe.Sizeof(e[0]))
}

// t2medMaskeVorn: Anmeldemaske von T2med in diesem Fenster?
func t2medMaskeVorn(hwnd uintptr) bool {
	farben, ok := t2medMessen(hwnd)
	return ok && t2medMaske(farben)
}

// t2medMessen: Farben an den Messpunkten der Fensterfläche (in echten Bildpunkten, auch bei Bildschirmskalierung).
func t2medMessen(hwnd uintptr) ([][3]uint8, bool) {
	alt, _, _ := pSetThreadDpiAwareness.Call(^uintptr(3)) // DPI_AWARENESS_CONTEXT_PER_MONITOR_AWARE_V2 (-4)
	if alt != 0 {
		defer pSetThreadDpiAwareness.Call(alt)
	}
	var r rect
	if ok, _, _ := pGetClientRectT2.Call(hwnd, uintptr(unsafe.Pointer(&r))); ok == 0 || r.R-r.L < 400 || r.B-r.T < 300 {
		return nil, false
	}
	ursprung := struct{ X, Y int32 }{}
	if ok, _, _ := pClientToScreen.Call(hwnd, uintptr(unsafe.Pointer(&ursprung))); ok == 0 {
		return nil, false
	}
	dc, _, _ := pGetDCT2.Call(0)
	if dc == 0 {
		return nil, false
	}
	defer pReleaseDCT2.Call(0, dc)
	farben := make([][3]uint8, 0, len(t2medMesspunkte))
	for _, p := range t2medMesspunkte {
		x := ursprung.X + int32(float64(r.R-r.L)*p[0])
		y := ursprung.Y + int32(float64(r.B-r.T)*p[1])
		c, _, _ := pGetPixel.Call(dc, uintptr(x), uintptr(y))
		if uint32(c) == 0xFFFFFFFF { // CLR_INVALID
			return farben, false
		}
		farben = append(farben, [3]uint8{uint8(c), uint8(c >> 8), uint8(c >> 16)})
	}
	return farben, true
}

func fensterTitel(hwnd uintptr) string {
	if hwnd == 0 {
		return ""
	}
	buf := make([]uint16, 256)
	n, _, _ := pGetWindowTextW.Call(hwnd, uintptr(unsafe.Pointer(&buf[0])), uintptr(len(buf)))
	return syscall.UTF16ToString(buf[:n])
}

// t2medHolen: Daten aus der Pipe des Dienstes (leer, wenn nichts bereitliegt oder schon zu oft abgegeben). Der zweite Wert nennt den Grund,
// wenn die Pipe nicht zu erreichen oder nicht zu lesen war (fürs Protokoll; ohne Inhalte).
func t2medHolen() ([]byte, string) {
	const fehltDatei, belegt = syscall.Errno(2), syscall.Errno(231)
	var h syscall.Handle
	var err error
	for versuch := 0; versuch < 3; versuch++ {
		h, err = syscall.CreateFile(w16(t2medPipe), syscall.GENERIC_READ, 0, nil, syscall.OPEN_EXISTING, 0, 0)
		// Zwischen zwei Abfragen legt der Dienst die Pipe kurz neu an (eine Instanz): dann bis zu 2 s warten und noch einmal.
		if err == nil || (err != fehltDatei && err != belegt) {
			break
		}
		pWaitNamedPipeW.Call(uintptr(unsafe.Pointer(w16(t2medPipe))), 2000)
	}
	if err != nil {
		if e, ok := err.(syscall.Errno); ok {
			switch e {
			case fehltDatei:
				return nil, "Pipe des Dienstes nicht gefunden (läuft der Agent-Dienst? Aufgabe „Praxisherz-Agent“)"
			case belegt:
				return nil, "Pipe des Dienstes belegt"
			case syscall.ERROR_ACCESS_DENIED:
				return nil, "Zugriff auf die Pipe verweigert (Windows-Fehler 5)"
			}
			return nil, fmt.Sprintf("Pipe nicht erreichbar (Windows-Fehler %d)", uint32(e))
		}
		return nil, "Pipe nicht erreichbar"
	}
	defer syscall.CloseHandle(h)
	buf := make([]byte, 4096)
	var n uint32
	if err := syscall.ReadFile(h, buf, &n, nil); err != nil {
		if e, ok := err.(syscall.Errno); ok {
			return nil, fmt.Sprintf("Pipe nicht lesbar (Windows-Fehler %d)", uint32(e))
		}
		return nil, "Pipe nicht lesbar"
	}
	return buf[:n], ""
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

func taste(vk, scan uint16, flags uint32) tastenEingabe {
	return tastenEingabe{Typ: inputKeyboard, Vk: vk, Scan: scan, Flags: flags, Extra: t2medKennzeichen}
}
