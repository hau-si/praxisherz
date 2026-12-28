//go:build windows

package main

// Symbol in der Taskleiste unter Windows (Fenster seit 21.12.2026 nach Entwurf A, fenster.go): Klick öffnet ein kleines Fenster über der Uhr. Läuft als
// angemeldeter Benutzer (Start über HKLM\…\Run, „praxisherz-starter --tray“), liest nur status.json des Agents und legt für
// „Drucker prüfen“ eine leere Anstoß-Datei ab. Ohne Zusatzpakete, direkt über user32/shell32/gdi32.

import (
	"os"
	"os/exec"
	"path/filepath"
	"reflect"
	"runtime"
	"strings"
	"syscall"
	"time"
	"unsafe"
)

var (
	user32   = syscall.NewLazyDLL("user32.dll")
	shell32  = syscall.NewLazyDLL("shell32.dll")
	gdi32    = syscall.NewLazyDLL("gdi32.dll")
	kernel32 = syscall.NewLazyDLL("kernel32.dll")
	dwmapi   = syscall.NewLazyDLL("dwmapi.dll")

	pPostMessageW           = user32.NewProc("PostMessageW")
	pRegisterClassExW       = user32.NewProc("RegisterClassExW")
	pCreateWindowExW        = user32.NewProc("CreateWindowExW")
	pDefWindowProcW         = user32.NewProc("DefWindowProcW")
	pGetMessageW            = user32.NewProc("GetMessageW")
	pTranslateMessage       = user32.NewProc("TranslateMessage")
	pDispatchMessageW       = user32.NewProc("DispatchMessageW")
	pShowWindow             = user32.NewProc("ShowWindow")
	pSetWindowPos           = user32.NewProc("SetWindowPos")
	pSetForegroundWindow    = user32.NewProc("SetForegroundWindow")
	pSetTimer               = user32.NewProc("SetTimer")
	pTrackMouseEvent        = user32.NewProc("TrackMouseEvent")
	pInvalidateRect         = user32.NewProc("InvalidateRect")
	pBeginPaint             = user32.NewProc("BeginPaint")
	pEndPaint               = user32.NewProc("EndPaint")
	pFillRect               = user32.NewProc("FillRect")
	pDrawTextW              = user32.NewProc("DrawTextW")
	pSystemParametersInfoW  = user32.NewProc("SystemParametersInfoW")
	pGetSystemMetrics       = user32.NewProc("GetSystemMetrics")
	pCreateIconIndirect     = user32.NewProc("CreateIconIndirect")
	pDestroyIcon            = user32.NewProc("DestroyIcon")
	pLoadCursorW            = user32.NewProc("LoadCursorW")
	pIsWindowVisible        = user32.NewProc("IsWindowVisible")
	pSetProcessDPIAware     = user32.NewProc("SetProcessDPIAware")
	pRegisterWindowMessageW = user32.NewProc("RegisterWindowMessageW")
	pMessageBoxW            = user32.NewProc("MessageBoxW")
	pGetDC                  = user32.NewProc("GetDC")
	pReleaseDC              = user32.NewProc("ReleaseDC")
	pShellNotifyIconW       = shell32.NewProc("Shell_NotifyIconW")
	pCreateSolidBrush       = gdi32.NewProc("CreateSolidBrush")
	pCreatePen              = gdi32.NewProc("CreatePen")
	pDeleteObject           = gdi32.NewProc("DeleteObject")
	pSelectObject           = gdi32.NewProc("SelectObject")
	pSetTextColor           = gdi32.NewProc("SetTextColor")
	pSetBkMode              = gdi32.NewProc("SetBkMode")
	pCreateFontW            = gdi32.NewProc("CreateFontW")
	pEllipse                = gdi32.NewProc("Ellipse")
	pRoundRect              = gdi32.NewProc("RoundRect")
	pCreateDIBSection       = gdi32.NewProc("CreateDIBSection")
	pCreateBitmap           = gdi32.NewProc("CreateBitmap")
	pGetClientRect          = user32.NewProc("GetClientRect")
	pCreateCompatibleDC     = gdi32.NewProc("CreateCompatibleDC")
	pCreateCompatibleBitmap = gdi32.NewProc("CreateCompatibleBitmap")
	pBitBlt                 = gdi32.NewProc("BitBlt")
	pDeleteDC               = gdi32.NewProc("DeleteDC")
	pGetDeviceCaps          = gdi32.NewProc("GetDeviceCaps")
	pCreateMutexW           = kernel32.NewProc("CreateMutexW")
	pCloseHandle            = kernel32.NewProc("CloseHandle")
	pGetModuleHandleW       = kernel32.NewProc("GetModuleHandleW")
	pDwmSetWindowAttribute  = dwmapi.NewProc("DwmSetWindowAttribute")
)

const (
	wmDestroy   = 0x0002
	wmActivate  = 0x0006
	wmPaint     = 0x000F
	wmTimer     = 0x0113
	wmLButtonUp = 0x0202
	wmRButtonUp = 0x0205
	wmApp       = 0x8000
	wmTray      = wmApp + 1
	// wmKnopfFertig: eigene Nachricht, mit der ein Hintergrund-Thread (Datei schreiben, Programm starten) dem Fenster
	// das Ergebnis meldet, ohne selbst Win32-Aufrufe zu machen (die sind nur vom Fenster-Thread aus sicher).
	wmKnopfFertig = wmApp + 2
	wsPopup       = 0x80000000
	wsExToolwin   = 0x00000080
	wsExTopmost   = 0x00000008
	swHide        = 0
	swShow        = 5
	nimAdd        = 0
	nimModify     = 1
	nimDelete     = 2
	nifMessage    = 0x1
	nifIcon       = 0x2
	nifTip        = 0x4
	dtLeft        = 0x0
	dtRight       = 0x2
	dtVCenter     = 0x4
	dtSingleLine  = 0x20
	dtWordbreak   = 0x10
	dtEndEllipsis = 0x8000
	dtNoPrefix    = 0x800
)

type wndClassEx struct {
	Size, Style                        uint32
	WndProc                            uintptr
	ClsExtra, WndExtra                 int32
	Instance, Icon, Cursor, Background uintptr
	MenuName, ClassName                *uint16
	IconSm                             uintptr
}

type msg struct {
	Hwnd           uintptr
	Message        uint32
	WParam, LParam uintptr
	Time           uint32
	PtX, PtY       int32
	Private        uint32
}

type rect struct{ L, T, R, B int32 }

type paintStruct struct {
	Hdc       uintptr
	Erase     int32
	Rc        rect
	Restore   int32
	IncUpdate int32
	Reserved  [32]byte
}

type notifyIconData struct {
	Size             uint32
	Wnd              uintptr
	ID               uint32
	Flags            uint32
	CallbackMessage  uint32
	Icon             uintptr
	Tip              [128]uint16
	State, StateMask uint32
	Info             [256]uint16
	Version          uint32
	InfoTitle        [64]uint16
	InfoFlags        uint32
	GUID             [16]byte
	BalloonIcon      uintptr
}

type iconInfo struct {
	FIcon       int32
	XHot, YHot  uint32
	Mask, Color uintptr
}

type bitmapInfoHeader struct {
	Size                   uint32
	Width, Height          int32
	Planes, BitCount       uint16
	Compression, SizeImage uint32
	XPels, YPels           int32
	ClrUsed, ClrImportant  uint32
}

// trayZustand: alles, was das Fenster zum Zeichnen braucht.
type trayZustand struct {
	gdtTakt  int // zählt die Zeitgeber-Takte für das Nachsehen nach GDT-Aufträgen
	ordner   string
	hwnd     uintptr
	mutex    uintptr
	nid      notifyIconData
	ansicht  Ansicht
	farbe    int
	icon     uintptr
	skala    float64
	fenster  Fenster // Inhalt (fenster.go); Namen und Nummern darin nur, solange das Fenster offen ist
	teile    []Teil  // zuletzt gezeichnet: für Klicks
	mausX    float64 // Maus im Fenster (vor der Skalierung), -1 = nicht darin
	mausY    float64
	schwebt  int     // Knopf unter der Maus (Stelle in teile), -1 = keiner
	feld     uintptr // Eingabefeld „Name oder Nummer“
	feldAlt  uintptr // Fensterprozedur des Feldes vor dem Einhängen
	feldFont uintptr
	ton      *Ton // Telefon im Agent (ton.go); nil = geht hier nicht
	frage    bool // Rückfrage offen: Fenster beim Wechsel zur Rückfrage nicht schließen
}

var (
	tz            *trayZustand
	taskleisteNeu uintptr // „TaskbarCreated“: Explorer neu gestartet, Symbol neu eintragen
)

func w16(s string) *uint16 { p, _ := syscall.UTF16PtrFromString(s); return p }

func rgb(r, g, b uint32) uintptr { return uintptr(r | g<<8 | b<<16) }

func (t *trayZustand) px(v float64) int32 { return int32(v*t.skala + 0.5) }

// tray: Symbol und Fenster; kehrt erst beim Abmelden zurück. Nur eine Instanz je Benutzersitzung.
func tray(ordner string) error {
	// Fenster, Symbol und Nachrichtenschleife gehören unter Windows zu genau einem Thread. Ohne LockOSThread kann Go diese
	// Goroutine auf einen anderen Thread verlegen (z. B. nach einem Dateizugriff); GetMessage bekommt dann keine Nachrichten
	// des Fensters mehr, und Windows meldet „Keine Rückmeldung“ (Nutzer-Meldung: Symbol hängt komplett).
	runtime.LockOSThread()
	pSetProcessDPIAware.Call()
	m, _, err := pCreateMutexW.Call(0, 0, uintptr(unsafe.Pointer(w16(`Local\PraxisherzAgentSymbol`))))
	if m != 0 && err == syscall.Errno(183) { // ERROR_ALREADY_EXISTS
		return nil
	}
	tz = &trayZustand{ordner: ordner, farbe: -1, skala: 1, mutex: m}
	if dc, _, _ := pGetDC.Call(0); dc != 0 {
		if dpi, _, _ := pGetDeviceCaps.Call(dc, 90); dpi > 0 { // LOGPIXELSY
			tz.skala = float64(dpi) / 96
		}
		pReleaseDC.Call(0, dc)
	}
	inst, _, _ := pGetModuleHandleW.Call(0)
	cursor, _, _ := pLoadCursorW.Call(0, 32512)
	wc := wndClassEx{WndProc: syscall.NewCallback(trayProc), Instance: inst, Cursor: cursor, ClassName: w16("PraxisherzAgentSymbol")}
	wc.Size = uint32(unsafe.Sizeof(wc))
	pRegisterClassExW.Call(uintptr(unsafe.Pointer(&wc)))
	tz.hwnd, _, _ = pCreateWindowExW.Call(wsExToolwin|wsExTopmost, uintptr(unsafe.Pointer(wc.ClassName)), uintptr(unsafe.Pointer(w16("Praxisherz"))),
		wsPopup|wsClipKinder, 0, 0, uintptr(tz.px(fensterWeite)), uintptr(tz.px(300)), 0, 0, inst, 0)
	ecke := uint32(2) // abgerundete Ecken (Windows 11)
	pDwmSetWindowAttribute.Call(tz.hwnd, 33, uintptr(unsafe.Pointer(&ecke)), 4)
	taskleisteNeu, _, _ = pRegisterWindowMessageW.Call(uintptr(unsafe.Pointer(w16("TaskbarCreated"))))
	tz.nid = notifyIconData{Wnd: tz.hwnd, ID: 1, Flags: nifMessage | nifIcon | nifTip, CallbackMessage: wmTray}
	tz.nid.Size = uint32(unsafe.Sizeof(tz.nid))
	tz.aktualisieren()
	pShellNotifyIconW.Call(nimAdd, uintptr(unsafe.Pointer(&tz.nid)))
	pSetTimer.Call(tz.hwnd, 1, 3000, 0)
	tz.feldAnlegen(inst)
	tz.ton = tonStarten(ordner)
	telFensterStarten(ordner, tz.ton, func(an bool) { telStand.Lock(); telStand.hoerer = an; telStand.Unlock() })
	schutzStarten(ordner, inst)
	t2medOrdner = ordner
	anrufStarten(ordner, inst)
	offenFensterStarten(ordner, inst)
	notrufStarten(ordner, inst)
	pSetTimer.Call(tz.hwnd, 2, 500, 0) // Sichtschutz: zweimal je Sekunde nachsehen
	var m2 msg
	for {
		r, _, _ := pGetMessageW.Call(uintptr(unsafe.Pointer(&m2)), 0, 0, 0)
		if int32(r) <= 0 {
			return nil
		}
		pTranslateMessage.Call(uintptr(unsafe.Pointer(&m2)))
		pDispatchMessageW.Call(uintptr(unsafe.Pointer(&m2)))
	}
}

// aktualisieren liest den Zustand, setzt Symbol und Hinweistext und zeichnet ein offenes Fenster neu. Hat sich der Agent
// (Dienst) inzwischen selbst aktualisiert, steht in status.json eine andere Programmversion als die dieses laufenden
// Symbol-Prozesses: Der startet dann (ohne jede Aktion des Benutzers) eine neue, frische Fassung von sich selbst und
// beendet sich – sonst bliebe das Symbol auf dem alten alten Stand stehen (rot, nicht mehr anklickbar).
func (t *trayZustand) aktualisieren() {
	s, ok := StatusLesen(t.ordner)
	if AgentAktualisiert(s, ok, version) && !t.ton.imGespraech() && !t2medLaeuft { // ein Gespräch und eine Anmeldung in T2med gehen erst zu Ende
		t.neustart()
		return
	}
	t.ansicht = AnsichtBauen(s, ok, time.Now())
	t.fenster.Telefon = telAktiv()
	t.tonHolen()
	if t.fenster.Telefon {
		t.ansicht.Zeilen = append(t.ansicht.Zeilen, Zeile{"Telefon", "Rechtsklick: Favoriten", Grau})
	}
	t.fenster.Ansicht = t.ansicht
	if t.ansicht.Farbe != t.farbe {
		alt := t.icon
		t.icon = symbolIcon(t.ansicht.Farbe)
		t.nid.Icon = t.icon
		t.farbe = t.ansicht.Farbe
		if alt != 0 {
			defer pDestroyIcon.Call(alt)
		}
	}
	tip, _ := syscall.UTF16FromString(kuerzen(t.ansicht.Tooltip, 120))
	t.nid.Tip = [128]uint16{}
	copy(t.nid.Tip[:127], tip)
	pShellNotifyIconW.Call(nimModify, uintptr(unsafe.Pointer(&t.nid)))
	if t.sichtbar() {
		t.neu()
	}
}

// neustart: Symbol entfernen, eigenen Mutex freigeben (sonst bekäme die neue Fassung ihn nicht), eine frische Fassung
// dieses Programms mit --tray starten und sich selbst beenden.
func (t *trayZustand) neustart() {
	t.ton.Schluss()
	pShellNotifyIconW.Call(nimDelete, uintptr(unsafe.Pointer(&t.nid)))
	if t.mutex != 0 {
		pCloseHandle.Call(t.mutex)
	}
	if exe, err := os.Executable(); err == nil {
		cmd := exec.Command(exe, "--tray")
		cmd.Env = append(os.Environ(), neustartMarke+"=1")
		_ = cmd.Start()
	}
	os.Exit(0)
}

// symbolIcon: 32-Bit-Symbol aus SymbolBild in der Größe der kleinen Symbole.
func symbolIcon(farbe int) uintptr {
	n, _, _ := pGetSystemMetrics.Call(49) // SM_CXSMICON
	if n < 16 {
		n = 16
	}
	px := SymbolBild(int(n), farbe)
	bi := bitmapInfoHeader{Width: int32(n), Height: -int32(n), Planes: 1, BitCount: 32}
	bi.Size = uint32(unsafe.Sizeof(bi))
	var bits unsafe.Pointer
	color, _, _ := pCreateDIBSection.Call(0, uintptr(unsafe.Pointer(&bi)), 0, uintptr(unsafe.Pointer(&bits)), 0, 0)
	if color == 0 || bits == nil {
		return 0
	}
	copy(unsafe.Slice((*uint32)(bits), len(px)), px)
	maske := make([]byte, int(n)*int(n)/8+int(n)*2)
	mask, _, _ := pCreateBitmap.Call(n, n, 1, 1, uintptr(unsafe.Pointer(&maske[0])))
	ii := iconInfo{FIcon: 1, Mask: mask, Color: color}
	h, _, _ := pCreateIconIndirect.Call(uintptr(unsafe.Pointer(&ii)))
	pDeleteObject.Call(color)
	pDeleteObject.Call(mask)
	return h
}

// groesse baut die Teile neu und setzt Größe und Lage über der Uhr (rechts unten im Arbeitsbereich).
func (t *trayZustand) groesse() (w, h int32) {
	var a rect
	pSystemParametersInfoW.Call(0x30, 0, uintptr(unsafe.Pointer(&a)), 0) // SPI_GETWORKAREA
	t.fenster.Platz = float64(a.B-a.T)/t.skala - 24
	teile, hoehe := t.fenster.Teile()
	t.teile = teile
	w, h = t.px(fensterWeite), t.px(hoehe)
	pSetWindowPos.Call(t.hwnd, ^uintptr(0), uintptr(a.R-w-t.px(12)), uintptr(a.B-h-t.px(12)), uintptr(w), uintptr(h), 0x0010) // HWND_TOPMOST, SWP_NOACTIVATE
	t.feldLegen()
	return
}

func trayProc(hwnd, nachricht, wparam, lparam uintptr) uintptr {
	t := tz
	if nachricht == taskleisteNeu && taskleisteNeu != 0 {
		pShellNotifyIconW.Call(nimAdd, uintptr(unsafe.Pointer(&t.nid)))
		return 0
	}
	if telNachricht(t, nachricht, wparam) || notrufNachricht(t, nachricht, wparam) {
		return 0
	}
	switch nachricht {
	case wmTray:
		// Rechtsklick mit Telefon-Modul: Menü zum Wählen (Zwischenablage, Favoriten); sonst wie der Linksklick das Statusfenster.
		if lparam == wmRButtonUp && telMenue(t) {
			return 0
		}
		if lparam == wmLButtonUp || lparam == wmRButtonUp {
			if v, _, _ := pIsWindowVisible.Call(hwnd); v != 0 {
				t.schliessen()
			} else {
				t.oeffnen()
			}
		}
		return 0
	case wmActivate:
		if wparam&0xFFFF == 0 && !t.frage { // inaktiv: wie ein Windows-Flyout schließen
			t.schliessen()
		}
		return 0
	case wmTimer:
		if fensterZeit(t, wparam) {
			return 0
		}
		if wparam == 2 {
			schutzTakt()
			if sf != nil && sf.sichtbar { // Sichtschutz: nichts von Anrufern stehen lassen
				t.schliessen()
			}
			t2medTakt()
			anrufTakt()
			offenFensterTakt()
			notrufTakt()
			if t.sichtbar() && t.tonHolen() {
				t.neu()
			}
			if t.gdtTakt++; t.gdtTakt%2 == 0 { // GDT-Aufträge von T2med: jede Sekunde nachsehen, Arbeit im Hintergrund
				go gdtPruefen(t.ordner, neuePlattform(t.ordner).GDTOrdner())
			}
			return 0
		}
		t.aktualisieren()
		telTakt(t)
		return 0
	case wmLButtonUp:
		x, y := int32(int16(lparam&0xFFFF)), int32(int16((lparam>>16)&0xFFFF))
		if k := TrefferAuf(t.teile, float64(x)/t.skala, float64(y)/t.skala); k != nil {
			t.knopfGedrueckt(*k)
		}
		return 0
	case wmPaint:
		t.zeichnen()
		return 0
	case wmKnopfFertig:
		if lparam == 1 && wparam == 0 { // Drucker prüfen: Anstoß ließ sich nicht schreiben
			t.fenster.Meldung = "Anstoß nicht möglich (Paket erneut ausführen)"
		}
		if lparam == 3 && wparam == 0 { // Alte Drucker entfernen: Anstoß ließ sich nicht schreiben
			t.fenster.Meldung = "Entfernen nicht möglich (Paket erneut ausführen)"
		}
		if t.sichtbar() {
			t.neu()
		}
		return 0
	case wmDestroy:
		return 0
	case wmEndSession: // Abmelden oder Herunterfahren: auflegen
		if wparam != 0 {
			t.ton.Schluss()
		}
		return 0
	}
	if r, ok := fensterNachricht(t, nachricht, wparam, lparam); ok {
		return r
	}
	r, _, _ := pDefWindowProcW.Call(hwnd, nachricht, wparam, lparam)
	return r
}

// knopfGedrueckt reagiert auf einen Klick. Jede Aktion, die eine Datei schreibt oder ein Programm startet, macht das in
// einem eigenen Hintergrund-Thread (go func): CreateProcess/WriteFile können kurz nach dem Hochfahren spürbar hängen
// (z. B. durch den Virenscanner), und das darf nie die Nachrichtenschleife des Fensters blockieren – sonst wirkt das
// ganze Fenster „komplett aufgehängt“, bis der Scan fertig ist. Win32-Aufrufe macht nur der Fenster-Thread selbst;
// der Hintergrund-Thread meldet sein Ergebnis per PostMessage (wmKnopfFertig) zurück.
func (t *trayZustand) knopfGedrueckt(k Teil) {
	switch k.Aktion {
	case "oeffnen": // Praxisherz öffnen
		ordner := t.ordner
		go func() {
			if cfg, err := loadConfig(filepath.Join(ordner, "client.json")); err == nil {
				_ = browserOeffnen(cfg, cfg.ServerAdresse+"/")
			}
		}()
		t.schliessen()
	case "pruefen": // Drucker prüfen: leere Anstoß-Datei, der Agent prüft bei der nächsten Abfrage
		t.fenster.Meldung = "Drucker werden geprüft …"
		t.neu()
		hwnd, ordner := t.hwnd, t.ordner
		go func() {
			_ = os.MkdirAll(filepath.Join(ordner, "anstoss"), 0o775)
			err := os.WriteFile(filepath.Join(ordner, "anstoss", "drucker-pruefen"), nil, 0o664)
			pPostMessageW.Call(hwnd, wmKnopfFertig, boolUintptr(err == nil), 1)
		}()
	case "protokoll": // Protokoll: das des Agents; fehlt es (Agent noch nie gelaufen), das eigene des Benutzers, sonst ein Hinweis.
		datei := protokollDatei(t.ordner)
		if datei == "" {
			pMessageBoxW.Call(t.hwnd, uintptr(unsafe.Pointer(w16("Es gibt noch kein Protokoll. Der Praxisherz-Agent legt es an, sobald er läuft.\n\n"+
				"Läuft er nicht, bitte das Paket von Praxisherz (Einrichtung → Arbeitsplätze) auf diesem PC erneut ausführen."))),
				uintptr(unsafe.Pointer(w16("Protokoll"))), 0x40|0x10000|0x40000) // MB_ICONINFORMATION, MB_SETFOREGROUND, MB_TOPMOST
			return
		}
		t.schliessen()
		go func() { _ = exec.Command("notepad.exe", datei).Start() }()
	case "zuordnung": // Zuordnung des Herstellers ansehen und zustimmen: eigenes Fenster, fragt Windows nach Administratorrechten
		t.schliessen()
		selbstStarten("--sicherung-einrichten")
	case "agent": // Neue Fassung auf dem T2med-Server ansehen und bestätigen, ebenso mit Administratorrechten
		t.schliessen()
		selbstStarten(agentBefehlName)
	case "automatik": // Was auf dem T2med-Server von selbst eingespielt wird: eigene Fenster, mit Administratorrechten
		t.schliessen()
		selbstStarten(automatikBefehlName)
	case "alte": // Alte Drucker entfernen – nur nach Rückfrage; der Agent prüft vor dem Löschen erneut, ob sie alt sind.
		// Die Rückfrage selbst (MessageBox) ist bewusst modal: Das soll hier auf eine Antwort warten.
		namen := t.ansicht.Entfernen
		if len(namen) == 0 {
			return
		}
		frage := "Diese Drucker stammen von Praxisherz, sind aber alt (frühere Adresse oder Warteschlange) oder doppelt:\n\n• " + strings.Join(namen, "\n• ") +
			"\n\nSie werden nicht mehr gebraucht. Jetzt von diesem PC entfernen?\n\nDie aktuellen Drucker von Praxisherz bleiben unverändert."
		t.frage = true
		antwort, _, _ := pMessageBoxW.Call(t.hwnd, uintptr(unsafe.Pointer(w16(frage))), uintptr(unsafe.Pointer(w16("Alte Drucker entfernen"))),
			0x4|0x20|0x100|0x10000|0x40000) // MB_YESNO, MB_ICONQUESTION, MB_DEFBUTTON2, MB_SETFOREGROUND, MB_TOPMOST
		t.frage = false
		if antwort != 6 { // IDYES
			return
		}
		t.fenster.Meldung = "Alte Drucker werden entfernt …"
		t.neu()
		hwnd, ordner := t.hwnd, t.ordner
		go func() {
			_ = os.MkdirAll(filepath.Join(ordner, "anstoss"), 0o775)
			err := os.WriteFile(filepath.Join(ordner, "anstoss", "drucker-entfernen"), []byte(strings.Join(namen, "\n")), 0o664)
			pPostMessageW.Call(hwnd, wmKnopfFertig, boolUintptr(err == nil), 3)
		}()
	default:
		t.fensterAktion(k)
	}
}

// selbstStarten: dieses Programm mit einem Befehl, im Hintergrund (siehe knopfGedrueckt)
func selbstStarten(befehl string) {
	go func() {
		if exe, err := os.Executable(); err == nil {
			_ = exec.Command(exe, befehl).Start()
		}
	}()
}

// tonHolen: Stand des Telefons im Agent für die unterste Zeile; true = er hat sich geändert.
func (t *trayZustand) tonHolen() bool {
	if t.ton == nil {
		return false
	}
	s := t.ton.Stand()
	s.Gespraech = nil
	neu := !reflect.DeepEqual(s, t.fenster.Ton)
	t.fenster.Ton = s
	return neu
}

const wmEndSession = 0x0016

// boolUintptr: true→1, false→0 (Ergebnis einer Hintergrundaktion als Win32-Nachrichtenparameter).
func boolUintptr(ok bool) uintptr {
	if ok {
		return 1
	}
	return 0
}

func (t *trayZustand) font(groesse float64, fett bool) uintptr {
	gewicht := uintptr(400)
	if fett {
		gewicht = 600
	}
	f, _, _ := pCreateFontW.Call(uintptr(-t.px(groesse)), 0, 0, 0, gewicht, 0, 0, 0, 1, 0, 0, 5, 0, uintptr(unsafe.Pointer(w16("Segoe UI"))))
	return f
}

func (t *trayZustand) text(dc uintptr, s string, r rect, farbe uintptr, flags uintptr) {
	pSetTextColor.Call(dc, farbe)
	p, _ := syscall.UTF16FromString(s)
	pDrawTextW.Call(dc, uintptr(unsafe.Pointer(&p[0])), uintptr(len(p)-1), uintptr(unsafe.Pointer(&r)), flags|dtNoPrefix)
}

// farbeRGB: 0xRRGGBB → Farbwert von GDI.
func farbeRGB(f uint32) uintptr { return rgb(f>>16&0xFF, f>>8&0xFF, f&0xFF) }

// zeichnen: die Teile aus fenster.go, der Knopf unter der Maus hervorgehoben.
func (t *trayZustand) zeichnen() {
	teile, _ := Schwebt(t.teile, t.mausX, t.mausY)
	t.malen(t.hwnd, teile)
}

// malen: Teile in ein Fenster zeichnen, zuerst in ein Bild im Speicher (kein Flackern beim Nachladen); auch für den Notfallruf.
func (t *trayZustand) malen(hwnd uintptr, teile []Teil) {
	var ps paintStruct
	ziel, _, _ := pBeginPaint.Call(hwnd, uintptr(unsafe.Pointer(&ps)))
	defer pEndPaint.Call(hwnd, uintptr(unsafe.Pointer(&ps)))
	var r0 rect
	pGetClientRect.Call(hwnd, uintptr(unsafe.Pointer(&r0)))
	dc, _, _ := pCreateCompatibleDC.Call(ziel)
	bild, _, _ := pCreateCompatibleBitmap.Call(ziel, uintptr(r0.R), uintptr(r0.B))
	altBild, _, _ := pSelectObject.Call(dc, bild)
	defer func() {
		pBitBlt.Call(ziel, 0, 0, uintptr(r0.R), uintptr(r0.B), dc, 0, 0, 0x00CC0020) // SRCCOPY
		pSelectObject.Call(dc, altBild)
		pDeleteObject.Call(bild)
		pDeleteDC.Call(dc)
	}()
	fuellen := func(r rect, farbe uint32) {
		p, _, _ := pCreateSolidBrush.Call(farbeRGB(farbe))
		pFillRect.Call(dc, uintptr(unsafe.Pointer(&r)), p)
		pDeleteObject.Call(p)
	}
	fuellen(r0, 0xffffff)
	pSetBkMode.Call(dc, 1) // TRANSPARENT
	schriften := map[[2]float64]uintptr{}
	defer func() {
		for _, s := range schriften {
			pDeleteObject.Call(s)
		}
	}()
	// form: gefüllte Fläche mit runden Ecken oder Kreis, auf Wunsch nur der Rand
	form := func(k Teil, rund float64, fuellung, rand uint32, dicke float64, kreis bool) {
		pinsel, _, _ := pCreateSolidBrush.Call(farbeRGB(fuellung))
		stift, _, _ := pCreatePen.Call(0, uintptr(max(1, t.px(dicke))), farbeRGB(rand))
		altP, _, _ := pSelectObject.Call(dc, pinsel)
		altS, _, _ := pSelectObject.Call(dc, stift)
		l, o, r, u := uintptr(t.px(k.X)), uintptr(t.px(k.Y)), uintptr(t.px(k.X+k.W)), uintptr(t.px(k.Y+k.H))
		if kreis {
			pEllipse.Call(dc, l, o, r, u)
		} else {
			pRoundRect.Call(dc, l, o, r, u, uintptr(t.px(2*rund)), uintptr(t.px(2*rund)))
		}
		pSelectObject.Call(dc, altP)
		pSelectObject.Call(dc, altS)
		pDeleteObject.Call(pinsel)
		pDeleteObject.Call(stift)
	}
	for _, k := range teile {
		r := rect{t.px(k.X), t.px(k.Y), t.px(k.X + k.W), t.px(k.Y + k.H)}
		switch k.Art {
		case "linie":
			r.B = r.T + 1
			fuellen(r, k.Farbe)
		case "kasten":
			if k.Rund == 0 {
				fuellen(r, k.Farbe)
			} else {
				form(k, k.Rund, k.Farbe, k.Farbe, 1, false)
			}
		case "rahmen":
			form(k, k.Rund, 0xffffff, k.Farbe, max(1, k.Gr), k.Rund*2 == k.W)
		case "punkt":
			form(k, 0, k.Farbe, k.Farbe, 1, true)
		case "text", "symbol":
			schl := [2]float64{k.Gr, 0}
			if k.Fett {
				schl[1] = 1
			}
			if k.Art == "symbol" {
				schl[1] = 2
			}
			s, da := schriften[schl]
			if !da {
				s = t.font(k.Gr, k.Fett)
				if k.Art == "symbol" {
					s = t.symbolFont(k.Gr)
				}
				schriften[schl] = s
			}
			pSelectObject.Call(dc, s)
			flags := uintptr(dtLeft)
			switch k.Lage {
			case "rechts":
				flags = dtRight
			case "mitte":
				flags = dtCenter
			}
			text := k.Text
			if k.Art == "symbol" { // Zeichen aus „Segoe MDL2 Assets“ (Windows 10 und 11): Hörer und Herz
				flags, text = dtCenter, map[string]string{"hoerer": "\uE717", "kopfhoerer": "\uE7F6", "herz": "\uEB52"}[k.Text]
			}
			if k.Umbruch {
				flags |= dtWordbreak | dtEndEllipsis
			} else {
				flags |= dtSingleLine | dtVCenter | dtEndEllipsis
			}
			t.text(dc, text, r, farbeRGB(k.Farbe), flags)
		}
	}
}

func (t *trayZustand) symbolFont(groesse float64) uintptr {
	f, _, _ := pCreateFontW.Call(uintptr(-t.px(groesse)), 0, 0, 0, 400, 0, 0, 0, 1, 0, 0, 5, 0, uintptr(unsafe.Pointer(w16("Segoe MDL2 Assets"))))
	return f
}
