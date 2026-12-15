//go:build windows

package main

// Fenster „Anruf“ (Windows): erscheint rechts unten über der Uhr, wenn das Telefon dieses Arbeitsplatzes klingelt und die Nummer zu
// einem bis drei Patienten passt (anruf.go). Je Patient ein Knopf „Akte öffnen“; das Fenster nimmt der laufenden Arbeit nicht den
// Fokus (WS_EX_NOACTIVATE) und verschwindet von selbst, wenn der Anruf endet. Läuft im Prozess des Symbols (--tray).

import (
	"syscall"
	"unsafe"
)

var (
	pSendMessageW   = user32.NewProc("SendMessageW")
	pDestroyWindow  = user32.NewProc("DestroyWindow")
	pGetStockObject = gdi32.NewProc("GetStockObject")
)

const (
	wmCommand        = 0x0111
	wmSetFont        = 0x0030
	wmCtlColorStatic = 0x0138
	wsChild          = 0x40000000
	wsVisibleStil    = 0x10000000
	wsCaption        = 0x00C00000
	wsSysMenu        = 0x00080000
	wsExNoActivate   = 0x08000000
	bsPushButton     = 0x0
	ssLeft           = 0x0
	swShowNoActivate = 4
	anrufSchliessen  = 99
	anrufKnopf       = 100
)

type anrufFenster struct {
	ordner      string
	inst        uintptr
	hwnd        uintptr
	kinder      []uintptr
	kennung     string // gerade angezeigt
	weggeklickt string // mit „Schließen“ ausgeblendet: dieser Anruf erscheint nicht wieder
	schrift     uintptr
	fett        uintptr
}

var af *anrufFenster

// anrufStarten: Fensterklasse anmelden und das (unsichtbare) Fenster anlegen; aus tray().
func anrufStarten(ordner string, inst uintptr) {
	cursor, _, _ := pLoadCursorW.Call(0, 32512)
	weiss, _, _ := pGetStockObject.Call(0) // WHITE_BRUSH
	wc := wndClassEx{WndProc: syscall.NewCallback(anrufProc), Instance: inst, Cursor: cursor, Background: weiss, ClassName: w16("PraxisherzAnruf")}
	wc.Size = uint32(unsafe.Sizeof(wc))
	pRegisterClassExW.Call(uintptr(unsafe.Pointer(&wc)))
	af = &anrufFenster{ordner: ordner, inst: inst}
	af.hwnd, _, _ = pCreateWindowExW.Call(wsExToolwin|wsExTopmost|wsExNoActivate, uintptr(unsafe.Pointer(wc.ClassName)), uintptr(unsafe.Pointer(w16("Anruf – Praxisherz"))),
		wsPopup|wsCaption|wsSysMenu, 0, 0, 100, 100, 0, 0, inst, 0)
	if tz != nil {
		af.schrift, af.fett = tz.font(15, false), tz.font(16, true)
	}
}

// anrufTakt: zweimal je Sekunde aus dem Zeitgeber des Symbol-Fensters.
func anrufTakt() {
	f := af
	if f == nil || f.hwnd == 0 {
		return
	}
	a, ok := AnrufLesen(f.ordner)
	if !ok || a.Kennung == f.weggeklickt {
		if f.kennung != "" {
			pShowWindow.Call(f.hwnd, swHide)
			f.kennung = ""
		}
		return
	}
	if a.Kennung == f.kennung {
		return
	}
	f.zeigen(a)
}

func (f *anrufFenster) kind(klasse, text string, stil, id uintptr, x, y, w, h int32, schrift uintptr) {
	k, _, _ := pCreateWindowExW.Call(0, uintptr(unsafe.Pointer(w16(klasse))), uintptr(unsafe.Pointer(w16(text))), wsChild|wsVisibleStil|stil,
		uintptr(x), uintptr(y), uintptr(w), uintptr(h), f.hwnd, id, f.inst, 0)
	if k != 0 && schrift != 0 {
		pSendMessageW.Call(k, wmSetFont, schrift, 1)
	}
	f.kinder = append(f.kinder, k)
}

func (f *anrufFenster) zeigen(a AnrufAnzeige) {
	for _, k := range f.kinder {
		pDestroyWindow.Call(k)
	}
	f.kinder = nil
	px := func(v float64) int32 {
		if tz != nil {
			return tz.px(v)
		}
		return int32(v)
	}
	breite, rand := px(380), px(14)
	y := rand
	f.kind("STATIC", a.Titel, ssLeft, 0, rand, y, breite-2*rand, px(24), f.fett)
	y += px(30)
	for i, p := range a.Patienten {
		f.kind("BUTTON", "Akte öffnen: "+p, bsPushButton, uintptr(anrufKnopf+i), rand, y, breite-2*rand, px(34), f.schrift)
		y += px(40)
	}
	f.kind("BUTTON", "Schließen", bsPushButton, anrufSchliessen, breite-rand-px(110), y+px(4), px(110), px(30), f.schrift)
	y += px(4+30) + rand
	rahmen, _, _ := pGetSystemMetrics.Call(4) // SM_CYCAPTION
	h := y + int32(rahmen) + px(8)
	var a2 rect
	pSystemParametersInfoW.Call(0x30, 0, uintptr(unsafe.Pointer(&a2)), 0)                                                             // SPI_GETWORKAREA
	pSetWindowPos.Call(f.hwnd, ^uintptr(0), uintptr(a2.R-breite-px(12)), uintptr(a2.B-h-px(12)), uintptr(breite), uintptr(h), 0x0010) // HWND_TOPMOST, SWP_NOACTIVATE
	pShowWindow.Call(f.hwnd, swShowNoActivate)
	f.kennung = a.Kennung
}

func anrufProc(hwnd, nachricht, wparam, lparam uintptr) uintptr {
	f := af
	if f != nil {
		switch nachricht {
		case wmCommand:
			id := int(wparam & 0xFFFF)
			kennung := f.kennung
			if id >= anrufKnopf && id < anrufKnopf+AnrufMax && kennung != "" {
				ordner := f.ordner
				// Schreiben im Hintergrund (wie im Symbol-Fenster): ein langsamer Virenscanner darf das Fenster nicht anhalten.
				go func() { _ = AnrufWahlSchreiben(ordner, kennung, id-anrufKnopf) }()
			}
			if id == anrufSchliessen || id >= anrufKnopf {
				f.weggeklickt = kennung
				pShowWindow.Call(hwnd, swHide)
				f.kennung = ""
			}
			return 0
		case wmCtlColorStatic:
			pSetBkMode.Call(wparam, 1) // TRANSPARENT
			weiss, _, _ := pGetStockObject.Call(0)
			return weiss
		case wmClose:
			f.weggeklickt = f.kennung
			pShowWindow.Call(hwnd, swHide)
			f.kennung = ""
			return 0
		}
	}
	r, _, _ := pDefWindowProcW.Call(hwnd, nachricht, wparam, lparam)
	return r
}
