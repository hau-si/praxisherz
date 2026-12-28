//go:build windows

package main

// Wählen am PC (Wunsch des Nutzers 20.12.2026): Rechtsklick auf das Symbol in der Taskleiste zeigt ein Menü mit der Nummer aus der
// Zwischenablage und den Favoriten des Telefon-Moduls; Strg+Alt+W wählt die in einem beliebigen Programm markierte Nummer (das Programm
// bekommt dazu Strg+C geschickt – ein eigener Eintrag im Rechtsklick-Menü fremder Programme ist unter Windows nicht möglich).
// Gewählt wird am Telefon dieses Arbeitsplatzes (telSenden). Nummern stehen nie im Protokoll.

import (
	"path/filepath"
	"runtime"
	"strings"
	"sync"
	"syscall"
	"time"
	"unsafe"
)

var (
	pCreatePopupMenu  = user32.NewProc("CreatePopupMenu")
	pAppendMenuW      = user32.NewProc("AppendMenuW")
	pTrackPopupMenu   = user32.NewProc("TrackPopupMenu")
	pDestroyMenu      = user32.NewProc("DestroyMenu")
	pGetCursorPosTel  = user32.NewProc("GetCursorPos")
	pRegisterHotKey   = user32.NewProc("RegisterHotKey")
	pUnregisterHotKey = user32.NewProc("UnregisterHotKey")
	pOpenClipboard    = user32.NewProc("OpenClipboard")
	pCloseClipboard   = user32.NewProc("CloseClipboard")
	pGetClipboardData = user32.NewProc("GetClipboardData")
	pGetAsyncKeyTel   = user32.NewProc("GetAsyncKeyState")
	pGlobalLock       = kernel32.NewProc("GlobalLock")
	pGlobalUnlock     = kernel32.NewProc("GlobalUnlock")
	pLstrcpynW        = kernel32.NewProc("lstrcpynW")
)

const (
	wmHotkey     = 0x0312
	wmTelFertig  = wmApp + 7
	telHotkeyID  = 0x5048
	telLadenAlle = 5 * time.Minute
	nifInfo      = 0x10
)

// telStand: was das Symbol über das Telefon weiß. Der Hintergrund (Laden, Wählen) schreibt nur hier hinein und meldet sich per
// PostMessage; Fenster, Menü und Sprechblase macht allein der Fenster-Thread.
var telStand struct {
	sync.Mutex
	aktiv     bool // der Server hat ein Telefon-Modul
	kurztaste bool // Strg+Alt+W gewünscht (Einstellung im Telefon-Modul)
	favoriten []Favorit
	geladen   time.Time
	laedt     bool
	meldung   string // nächste Sprechblase
	titel     string // ihre Überschrift
	warnung   bool
	hoerer    bool // dieser Rechner ist selbst das Telefon (telefonfenster.go)
	hotkey    bool // Tastenkürzel ist angemeldet (nur Fenster-Thread)
}

// telTakt (Fenster-Thread, alle 3 Sekunden): Favoriten und Einstellung gelegentlich neu holen, Tastenkürzel an- oder abmelden.
func telTakt(t *trayZustand) {
	telStand.Lock()
	holen := !telStand.laedt && time.Since(telStand.geladen) > telLadenAlle
	if holen {
		telStand.laedt = true
	}
	soll := telStand.aktiv && telStand.kurztaste
	telStand.Unlock()
	if holen {
		go telLaden(t.ordner)
	}
	if soll != telStand.hotkey {
		if soll {
			r, _, _ := pRegisterHotKey.Call(t.hwnd, telHotkeyID, 0x0002|0x0001|0x4000, 0x57) // Strg+Alt+W, ohne Wiederholung
			telStand.hotkey = r != 0
		} else {
			pUnregisterHotKey.Call(t.hwnd, telHotkeyID)
			telStand.hotkey = false
		}
	}
}

func telLaden(ordner string) {
	aktiv, taste := false, true
	var favoriten []Favorit
	if cfg, err := loadConfig(filepath.Join(ordner, "client.json")); err == nil && cfg.Tel != "" {
		aktiv = true
		if f, k, err := telFavoriten(cfg, nil); err == nil {
			favoriten, taste = f, k
		}
	}
	telStand.Lock()
	telStand.aktiv, telStand.kurztaste, telStand.favoriten, telStand.geladen, telStand.laedt = aktiv, taste, favoriten, time.Now(), false
	telStand.Unlock()
}

// telAktiv: Gibt es ein Telefon-Modul? Dann zeigt der Rechtsklick auf das Symbol das Wähl-Menü.
func telAktiv() bool {
	telStand.Lock()
	defer telStand.Unlock()
	return telStand.aktiv
}

// zwischenablage: Text der Zwischenablage (höchstens 127 Zeichen – mehr ist keine Telefonnummer); leer, wenn dort kein Text liegt.
func zwischenablage() string {
	for i := 0; ; i++ {
		if r, _, _ := pOpenClipboard.Call(0); r != 0 {
			break
		}
		if i >= 5 {
			return ""
		}
		time.Sleep(20 * time.Millisecond)
	}
	defer pCloseClipboard.Call()
	h, _, _ := pGetClipboardData.Call(13) // CF_UNICODETEXT
	if h == 0 {
		return ""
	}
	p, _, _ := pGlobalLock.Call(h)
	if p == 0 {
		return ""
	}
	defer pGlobalUnlock.Call(h)
	var puffer [128]uint16
	pLstrcpynW.Call(uintptr(unsafe.Pointer(&puffer[0])), p, uintptr(len(puffer)))
	return syscall.UTF16ToString(puffer[:])
}

// telMenue (Fenster-Thread): Menü am Mauszeiger. Liefert false, wenn es kein Telefon-Modul gibt (dann öffnet der Klick das Statusfenster).
func telMenue(t *trayZustand) bool {
	telStand.Lock()
	aktiv, favoriten, taste, hoerer := telStand.aktiv, append([]Favorit(nil), telStand.favoriten...), telStand.hotkey, telStand.hoerer
	telStand.Unlock()
	hilfe := notrufMenue()
	if !aktiv && len(hilfe) == 0 {
		return false
	}
	menue, _, _ := pCreatePopupMenu.Call()
	if menue == 0 {
		return false
	}
	defer pDestroyMenu.Call(menue)
	zeile := func(id uintptr, text string, grau bool) {
		flags := uintptr(0)
		if grau {
			flags = 0x1 // MF_GRAYED
		}
		pAppendMenuW.Call(menue, flags, id, uintptr(unsafe.Pointer(w16(strings.ReplaceAll(text, "&", "&&")))))
	}
	trenner := func() { pAppendMenuW.Call(menue, 0x800, 0, 0) }
	for i, text := range hilfe { // Notfallruf: ganz oben
		zeile(uintptr(5+i), text, false)
	}
	if len(hilfe) > 0 {
		trenner()
	}
	wartet := false // was hier ein Administrator bestätigen soll, wie im Fenster
	for _, z := range t.ansicht.Zeilen {
		if z.Titel == agentZeileTitel || z.Titel == sZeileTitel {
			zeile(map[string]uintptr{agentZeileTitel: 7, sZeileTitel: 8}[z.Titel], z.Titel+" "+z.Wert, false)
			wartet = true
		}
	}
	if wartet {
		trenner()
	}
	ablage := ""
	if aktiv {
		if hoerer {
			zeile(4, "Telefon öffnen", false)
			trenner()
		}
		zeile(3, "Name oder Nummer wählen …", false)
		trenner()
		var ok bool
		if ablage, ok = nummerAusText(zwischenablage()); ok {
			zeile(2, "Aus der Zwischenablage wählen: "+ablage, false)
		} else {
			zeile(0, "Zwischenablage: keine Telefonnummer", true)
		}
		if len(favoriten) > 0 {
			trenner()
			for i, f := range favoriten {
				zeile(uintptr(100+i), f.Name+"\t"+f.Nummer, false)
			}
		}
		trenner()
	}
	if taste {
		zeile(0, "Markierte Nummer wählen: Strg+Alt+W", true)
	}
	zeile(1, "Fenster öffnen", false)
	var pt struct{ X, Y int32 }
	pGetCursorPosTel.Call(uintptr(unsafe.Pointer(&pt)))
	pSetForegroundWindow.Call(t.hwnd)                                                                           // sonst schließt sich das Menü nicht beim Klick daneben
	wahl, _, _ := pTrackPopupMenu.Call(menue, 0x0002|0x0100|0x0080, uintptr(pt.X), uintptr(pt.Y), 0, t.hwnd, 0) // TPM_RIGHTBUTTON, RETURNCMD, NONOTIFY
	pPostMessageW.Call(t.hwnd, 0, 0, 0)
	switch {
	case wahl == 1, wahl == 3: // das Feld „Name oder Nummer“ hat dort gleich den Fokus
		t.oeffnen()
	case wahl == 4:
		go func() {
			if err := telFensterJetzt(t.ordner); err != nil {
				telMelden(t.hwnd, err.Error(), true)
			}
		}()
	case wahl == 5:
		notrufTun("laut")
	case wahl == 6:
		notrufTun("leise")
	case wahl == 7:
		selbstStarten(agentBefehlName)
	case wahl == 8:
		selbstStarten("--sicherung-einrichten")
	case wahl == 2:
		go telWaehlenAmPC(t.hwnd, t.ordner, ablage)
	case wahl >= 100 && int(wahl-100) < len(favoriten):
		go telWaehlenAmPC(t.hwnd, t.ordner, favoriten[wahl-100].Nummer)
	}
	return true
}

// telMelden: Text für die Sprechblase ablegen und den Fenster-Thread wecken.
func telMelden(hwnd uintptr, text string, warnung bool) {
	symbolBlase(hwnd, "Praxisherz – Telefon", text, warnung)
}

// symbolBlase: Sprechblase des Symbols, auch für andere Meldungen als das Telefon.
func symbolBlase(hwnd uintptr, titel, text string, warnung bool) {
	telStand.Lock()
	telStand.titel, telStand.meldung, telStand.warnung = titel, text, warnung
	telStand.Unlock()
	pPostMessageW.Call(hwnd, wmTelFertig, 0, 0)
}

// telWaehlenAmPC (Hintergrund): Nummer an das Telefon-Modul schicken; ohne Telefon an diesem PC öffnet sich die Seite des Telefons.
func telWaehlenAmPC(hwnd uintptr, ordner, nummer string) {
	if tonWaehlt(hwnd, TonBefehl{Nummer: nummer}) {
		return
	}
	telTun(hwnd, ordner, "Ihr Telefon wählt.", func(cfg *Config) (string, error) { return telSenden(cfg, nummer, nil) })
}

// tonWaehlt: Telefoniert dieser Rechner im Agent, wählt er selbst; das Fenster „Anruf“ zeigt es.
func tonWaehlt(hwnd uintptr, b TonBefehl) bool {
	if tz == nil || tz.ton == nil || tz.ton.Stand().Aktiv != "rechner" {
		return false
	}
	b.Was = "waehlen"
	if err := tz.ton.Tun(b); err != nil {
		telMelden(hwnd, err.Error(), true)
	}
	return true
}

// telTun (Hintergrund): Auftrag an das Telefon-Modul; Fehler und Erfolg als Sprechblase, ein Link öffnet den Browser.
func telTun(hwnd uintptr, ordner, gut string, tun func(*Config) (string, error)) {
	cfg, err := loadConfig(filepath.Join(ordner, "client.json"))
	if err != nil {
		telMelden(hwnd, "Praxisherz ist auf diesem PC nicht eingerichtet.", true)
		return
	}
	link, err := tun(cfg)
	switch {
	case err != nil:
		telMelden(hwnd, telFehlertext(err), true)
	case link != "":
		_ = browserOeffnen(cfg, link)
	case gut != "":
		telMelden(hwnd, gut, false)
	}
}

// telMarkiert (Hintergrund, nach Strg+Alt+W): warten, bis die Tasten losgelassen sind, dem vorderen Programm Strg+C schicken und die
// Zwischenablage lesen. Ist das keine Telefonnummer, wird nichts gewählt. Die Zwischenablage enthält danach die Markierung.
func telMarkiert(hwnd uintptr, ordner string) {
	runtime.LockOSThread()
	defer runtime.UnlockOSThread()
	gedrueckt := func(vk uintptr) bool { r, _, _ := pGetAsyncKeyTel.Call(vk); return r&0x8000 != 0 }
	for i := 0; i < 100 && (gedrueckt(0x11) || gedrueckt(0x12) || gedrueckt(0x57)); i++ { // Strg, Alt, W – höchstens 2 Sekunden
		time.Sleep(20 * time.Millisecond)
	}
	tasten([]uint16{0x11, 0x43}) // Strg+C
	time.Sleep(250 * time.Millisecond)
	nummer, ok := nummerAusText(zwischenablage())
	if !ok {
		telMelden(hwnd, "Die Markierung ist keine Telefonnummer. Bitte nur die Nummer markieren.", true)
		return
	}
	telWaehlenAmPC(hwnd, ordner, nummer)
}

// telNachricht (Fenster-Thread): Tastenkürzel und Sprechblase. true = Nachricht war für das Wählen.
func telNachricht(t *trayZustand, nachricht, wparam uintptr) bool {
	switch {
	case nachricht == wmHotkey && wparam == telHotkeyID:
		go telMarkiert(t.hwnd, t.ordner)
		return true
	case nachricht == wmTelFertig:
		telStand.Lock()
		ueber, text, warnung := telStand.titel, telStand.meldung, telStand.warnung
		telStand.meldung = ""
		telStand.Unlock()
		if text == "" {
			return true
		}
		n := t.nid
		n.Flags |= nifInfo
		inhalt, _ := syscall.UTF16FromString(kuerzen(text, 250))
		copy(n.Info[:255], inhalt)
		titel, _ := syscall.UTF16FromString(ueber)
		copy(n.InfoTitle[:63], titel)
		n.InfoFlags = 1 // NIIF_INFO
		if warnung {
			n.InfoFlags = 2 // NIIF_WARNING
		}
		pShellNotifyIconW.Call(nimModify, uintptr(unsafe.Pointer(&n)))
		return true
	}
	return false
}
