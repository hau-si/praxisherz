//go:build windows

package main

// Suchfeld am Symbol (Wunsch des Nutzers 21.12.2026): Rechtsklick → „Namen oder Nummer suchen …“ öffnet ein kleines Fenster. Namensteile
// suchen im Patientenverzeichnis (Patienten und feste Einträge, über das Telefon-Modul: telSuche), eine Nummer lässt sich auch direkt
// eintippen. Enter, Doppelklick oder „Wählen“ lässt das Telefon dieses Arbeitsplatzes wählen (telWaehlenAmPC). Läuft im Prozess des
// Symbols (--tray); Suchen und Wählen im Hintergrund, Fenster und Liste nur im Fenster-Thread. Suchtext, Namen und Nummern nie ins Protokoll.

import (
	"path/filepath"
	"strings"
	"sync"
	"syscall"
	"unsafe"
)

var (
	pIsDialogMessageW = user32.NewProc("IsDialogMessageW")
	pKillTimer        = user32.NewProc("KillTimer")
	pSetWindowTextW   = user32.NewProc("SetWindowTextW")
)

const (
	sucheFeld      = 10
	sucheListe     = 11
	sucheHinweis   = 13
	sucheWaehlen   = 1 // IDOK: Enter im Feld (IsDialogMessage)
	sucheAbbrechen = 2 // IDCANCEL: Esc
	sucheTimer     = 7
	wmTelSuche     = wmApp + 8
	esAutoHScroll  = 0x0080
	wsBorder       = 0x00800000
	wsTabStop      = 0x00010000
	wsVScroll      = 0x00200000
	lbsNotify      = 0x0001
	lbsNoIntegral  = 0x0100
	bsDefPush      = 0x1
	enChange       = 0x0300
	lbnDblClk      = 2
	lbResetContent = 0x0184
	lbAddString    = 0x0180
	lbGetCurSel    = 0x0188
	lbSetCurSel    = 0x0186
)

type sucheFenster struct {
	ordner  string
	inst    uintptr
	hwnd    uintptr
	feld    uintptr
	liste   uintptr
	hinweis uintptr
	schrift uintptr
	treffer []Treffer // im Fenster-Thread
}

var sw *sucheFenster

// Ergebnis der Suche im Hintergrund; der Fenster-Thread holt es nach wmTelSuche ab (nur die neueste Suche zählt).
var sucheStand struct {
	sync.Mutex
	nummer  int
	treffer []Treffer
	meldung string
}

// sucheOeffnen (Fenster-Thread, aus dem Menü): Fenster beim ersten Mal anlegen, leeren, zeigen und ins Feld setzen.
func sucheOeffnen(t *trayZustand) {
	if sw == nil {
		inst, _, _ := pGetModuleHandleW.Call(0)
		cursor, _, _ := pLoadCursorW.Call(0, 32512)
		weiss, _, _ := pGetStockObject.Call(0)
		wc := wndClassEx{WndProc: syscall.NewCallback(sucheProc), Instance: inst, Cursor: cursor, Background: weiss, ClassName: w16("PraxisherzSuche")}
		wc.Size = uint32(unsafe.Sizeof(wc))
		pRegisterClassExW.Call(uintptr(unsafe.Pointer(&wc)))
		f := &sucheFenster{ordner: t.ordner, inst: inst, schrift: t.font(15, false)}
		breite, hoehe := t.px(420), t.px(330)
		f.hwnd, _, _ = pCreateWindowExW.Call(wsExToolwin|wsExTopmost, uintptr(unsafe.Pointer(wc.ClassName)), uintptr(unsafe.Pointer(w16("Wählen – Praxisherz"))),
			wsPopup|wsCaption|wsSysMenu, 0, 0, uintptr(breite), uintptr(hoehe), 0, 0, inst, 0)
		if f.hwnd == 0 {
			return
		}
		rand := t.px(12)
		innen := breite - 2*rand
		kind := func(exStil uintptr, klasse, text string, stil, id uintptr, x, y, w, h int32) uintptr {
			k, _, _ := pCreateWindowExW.Call(exStil, uintptr(unsafe.Pointer(w16(klasse))), uintptr(unsafe.Pointer(w16(text))), wsChild|wsVisibleStil|stil,
				uintptr(x), uintptr(y), uintptr(w), uintptr(h), f.hwnd, id, inst, 0)
			if k != 0 && f.schrift != 0 {
				pSendMessageW.Call(k, wmSetFont, f.schrift, 1)
			}
			return k
		}
		y := rand
		kind(0, "STATIC", "Name (Teil genügt) oder Telefonnummer:", ssLeft, 0, rand, y, innen, t.px(20))
		y += t.px(22)
		f.feld = kind(0x200, "EDIT", "", wsBorder|wsTabStop|esAutoHScroll, sucheFeld, rand, y, innen, t.px(28)) // WS_EX_CLIENTEDGE
		y += t.px(36)
		f.liste = kind(0x200, "LISTBOX", "", wsBorder|wsTabStop|wsVScroll|lbsNotify|lbsNoIntegral, sucheListe, rand, y, innen, t.px(170))
		y += t.px(178)
		f.hinweis = kind(0, "STATIC", "", ssLeft, sucheHinweis, rand, y, innen-t.px(120), t.px(36))
		kind(0, "BUTTON", "Wählen", bsDefPush|wsTabStop, sucheWaehlen, breite-rand-t.px(110), y, t.px(110), t.px(30))
		sw = f
	}
	f := sw
	pSetWindowTextW.Call(f.feld, uintptr(unsafe.Pointer(w16(""))))
	pSendMessageW.Call(f.liste, lbResetContent, 0, 0)
	f.treffer = nil
	f.hinweisSetzen("Ab zwei Buchstaben suchen. Enter wählt.")
	var a rect
	pSystemParametersInfoW.Call(0x30, 0, uintptr(unsafe.Pointer(&a)), 0) // SPI_GETWORKAREA
	breite, hoehe := t.px(420), t.px(330)
	pSetWindowPos.Call(f.hwnd, ^uintptr(0), uintptr(a.R-breite-t.px(12)), uintptr(a.B-hoehe-t.px(12)), uintptr(breite), uintptr(hoehe), 0)
	pShowWindow.Call(f.hwnd, swShow)
	pSetForegroundWindow.Call(f.hwnd)
	pSetFocus.Call(f.feld)
}

func (f *sucheFenster) hinweisSetzen(text string) {
	pSetWindowTextW.Call(f.hinweis, uintptr(unsafe.Pointer(w16(text))))
}

func (f *sucheFenster) text() string {
	var puffer [128]uint16
	pGetWindowTextW.Call(f.feld, uintptr(unsafe.Pointer(&puffer[0])), uintptr(len(puffer)))
	return syscall.UTF16ToString(puffer[:])
}

// suchen (Fenster-Thread, 300 ms nach dem letzten Tastendruck): Suche im Hintergrund starten.
func (f *sucheFenster) suchen() {
	q := strings.TrimSpace(f.text())
	sucheStand.Lock()
	sucheStand.nummer++
	nr := sucheStand.nummer
	sucheStand.Unlock()
	if _, istNummer := nummerAusText(q); istNummer || !telSuchtextOk(q) {
		pSendMessageW.Call(f.liste, lbResetContent, 0, 0)
		f.treffer = nil
		if istNummer {
			f.hinweisSetzen("Enter wählt diese Nummer.")
		} else {
			f.hinweisSetzen("Ab zwei Buchstaben suchen. Enter wählt.")
		}
		return
	}
	f.hinweisSetzen("Suche …")
	ordner, hwnd := f.ordner, f.hwnd
	go func() {
		var treffer []Treffer
		meldung := ""
		cfg, err := loadConfig(filepath.Join(ordner, "client.json"))
		if err == nil {
			treffer, err = telSuche(cfg, q, nil)
		}
		if err != nil {
			meldung = kuerzen(strings.TrimPrefix(err.Error(), "Telefon: "), 120)
		} else if len(treffer) == 0 {
			meldung = "Nichts gefunden."
		}
		sucheStand.Lock()
		if nr == sucheStand.nummer {
			sucheStand.treffer, sucheStand.meldung = treffer, meldung
			sucheStand.Unlock()
			pPostMessageW.Call(hwnd, wmTelSuche, uintptr(nr), 0)
			return
		}
		sucheStand.Unlock()
	}()
}

// anzeigen (Fenster-Thread): Treffer in die Liste.
func (f *sucheFenster) anzeigen() {
	sucheStand.Lock()
	treffer, meldung := sucheStand.treffer, sucheStand.meldung
	sucheStand.Unlock()
	pSendMessageW.Call(f.liste, lbResetContent, 0, 0)
	f.treffer = treffer
	for _, t := range treffer {
		zeile := t.Name + "   " + t.Nummer
		if t.Art != "" {
			zeile += "  (" + t.Art + ")"
		}
		pSendMessageW.Call(f.liste, lbAddString, 0, uintptr(unsafe.Pointer(w16(zeile))))
	}
	if len(treffer) > 0 {
		pSendMessageW.Call(f.liste, lbSetCurSel, 0, 0)
		meldung = "Pfeiltasten wählen den Eintrag, Enter wählt."
	}
	f.hinweisSetzen(meldung)
}

// waehlen (Fenster-Thread): gewählter Eintrag, sonst eine eingetippte Nummer.
func (f *sucheFenster) waehlen() {
	nummer := ""
	if i, _, _ := pSendMessageW.Call(f.liste, lbGetCurSel, 0, 0); int32(i) >= 0 && int(i) < len(f.treffer) {
		nummer = f.treffer[i].Nummer
	} else if n, ok := nummerAusText(f.text()); ok {
		nummer = n
	}
	if nummer == "" {
		f.hinweisSetzen("Bitte einen Eintrag wählen oder eine Nummer eingeben.")
		return
	}
	pShowWindow.Call(f.hwnd, swHide)
	if tz != nil {
		go telWaehlenAmPC(tz.hwnd, f.ordner, nummer)
	}
}

// sucheNachricht (aus der Nachrichtenschleife des Symbols): Tab, Enter und Esc im Suchfenster wie in einem Dialog.
func sucheNachricht(m *msg) bool {
	if sw == nil || sw.hwnd == 0 {
		return false
	}
	if sichtbar, _, _ := pIsWindowVisible.Call(sw.hwnd); sichtbar == 0 {
		return false
	}
	// Pfeil hoch/runter im Feld blättert in der Liste
	if m.Message == 0x0100 && m.Hwnd == sw.feld && (m.WParam == 0x26 || m.WParam == 0x28) && len(sw.treffer) > 0 { // WM_KEYDOWN, VK_UP/VK_DOWN
		i, _, _ := pSendMessageW.Call(sw.liste, lbGetCurSel, 0, 0)
		neu := int32(i)
		if m.WParam == 0x28 {
			neu++
		} else {
			neu--
		}
		if neu >= 0 && int(neu) < len(sw.treffer) {
			pSendMessageW.Call(sw.liste, lbSetCurSel, uintptr(neu), 0)
		}
		return true
	}
	r, _, _ := pIsDialogMessageW.Call(sw.hwnd, uintptr(unsafe.Pointer(m)))
	return r != 0
}

func sucheProc(hwnd, nachricht, wparam, lparam uintptr) uintptr {
	f := sw
	if f != nil && hwnd == f.hwnd {
		switch nachricht {
		case wmCommand:
			id, code := wparam&0xFFFF, (wparam>>16)&0xFFFF
			switch {
			case id == sucheFeld && code == enChange:
				pSetTimer.Call(hwnd, sucheTimer, 300, 0)
			case id == sucheWaehlen, id == sucheListe && code == lbnDblClk:
				f.waehlen()
			case id == sucheAbbrechen:
				pShowWindow.Call(hwnd, swHide)
			}
			return 0
		case wmTimer:
			if wparam == sucheTimer {
				pKillTimer.Call(hwnd, sucheTimer)
				f.suchen()
				return 0
			}
		case wmTelSuche:
			sucheStand.Lock()
			aktuell := int(wparam) == sucheStand.nummer
			sucheStand.Unlock()
			if aktuell {
				f.anzeigen()
			}
			return 0
		case wmCtlColorStatic:
			pSetBkMode.Call(wparam, 1)
			weiss, _, _ := pGetStockObject.Call(0)
			return weiss
		case wmClose:
			pShowWindow.Call(hwnd, swHide)
			return 0
		}
	}
	r, _, _ := pDefWindowProcW.Call(hwnd, nachricht, wparam, lparam)
	return r
}
