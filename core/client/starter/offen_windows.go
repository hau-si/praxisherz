//go:build windows

package main

// Fenster „Offene Ziffern“ unter Windows (Inhalt und Wege in offen.go): Karte rechts unten über der Uhr, über dem Fenster „Anruf“, ohne der
// laufenden Arbeit die Tastatur zu nehmen. Gezeichnet wie der Notfallruf (tz.malen). Den Inhalt holt es über den Kanal vom Dienst, sobald offen.json
// eine neue Kennung nennt; fehlt die Datei, ist es weg. Läuft im Prozess des Symbols (--tray), Fensteraufrufe nur in dessen Thread.

import (
	"sync"
	"sync/atomic"
	"syscall"
	"unsafe"
)

const wmOffenNeu = wmApp + 41 // Inhalt ist da

type offenSymbol struct {
	ordner  string
	hwnd    uintptr
	kennung string // gezeigt oder gerade geholt
	teile   []Teil
	an      bool
	laeuft  atomic.Bool
	mu      sync.Mutex
	geholt  OffenAnzeige
}

var ofs *offenSymbol

func offenFensterStarten(ordner string, inst uintptr) {
	cursor, _, _ := pLoadCursorW.Call(0, 32512)
	wc := wndClassEx{WndProc: syscall.NewCallback(offenProc), Instance: inst, Cursor: cursor, ClassName: w16("PraxisherzOffen")}
	wc.Size = uint32(unsafe.Sizeof(wc))
	pRegisterClassExW.Call(uintptr(unsafe.Pointer(&wc)))
	ofs = &offenSymbol{ordner: ordner}
	ofs.hwnd, _, _ = pCreateWindowExW.Call(wsExToolwin|wsExTopmost|wsExNoActivate, uintptr(unsafe.Pointer(wc.ClassName)), uintptr(unsafe.Pointer(w16("Offene Ziffern – Praxisherz"))),
		wsPopup|wsRahmen, 0, 0, 10, 10, 0, 0, inst, 0)
	ecke := uint32(2) // abgerundete Ecken (Windows 11)
	pDwmSetWindowAttribute.Call(ofs.hwnd, 33, uintptr(unsafe.Pointer(&ecke)), 4)
}

// offenFensterTakt: zweimal je Sekunde aus dem Zeitgeber des Symbol-Fensters.
func offenFensterTakt() {
	o := ofs
	if o == nil || o.hwnd == 0 {
		return
	}
	k := offenKennung(o.ordner)
	if k == "" || (sf != nil && sf.sichtbar) {
		if o.an || o.kennung != "" {
			offenFensterWeg(k != "")
		}
		return
	}
	if k == o.kennung {
		if o.an {
			o.lage() // das Fenster „Anruf“ kam dazu oder ging
		}
		return
	}
	if o.an {
		offenFensterWeg(false) // nie den vorigen Patienten stehen lassen, während der neue geholt wird
	}
	if !o.laeuft.CompareAndSwap(false, true) {
		return
	}
	o.kennung = k
	go func() {
		defer o.laeuft.Store(false)
		a, err := offenHolen(o.ordner)
		if err != nil {
			a = OffenAnzeige{}
		}
		o.mu.Lock()
		o.geholt = a
		o.mu.Unlock()
		pPostMessageW.Call(o.hwnd, wmOffenNeu, 0, 0)
	}()
}

// offenFensterWeg blendet aus und vergisst den Inhalt; melden = auch der Dienst soll ihn vergessen (gesperrt, Sichtschutz).
func offenFensterWeg(melden bool) {
	o := ofs
	if o == nil {
		return
	}
	if o.an {
		pShowWindow.Call(o.hwnd, swHide)
	}
	o.an, o.teile = false, nil
	o.mu.Lock()
	o.geholt = OffenAnzeige{}
	o.mu.Unlock()
	if melden {
		go offenSchliessen(o.ordner)
	} else {
		o.kennung = ""
	}
}

func (o *offenSymbol) zeigen() {
	o.mu.Lock()
	a := o.geholt
	o.mu.Unlock()
	if a.Flaeche == nil || a.Kennung != o.kennung || offenKennung(o.ordner) != a.Kennung || (sf != nil && sf.sichtbar) {
		return
	}
	o.teile = a.Flaeche.Teile
	b, h := tz.px(a.Flaeche.B)+2*rahmenBreite(), tz.px(a.Flaeche.H)+2*rahmenBreite()
	pSetWindowPos.Call(o.hwnd, 0, 0, 0, uintptr(b), uintptr(h), 0x0016) // SWP_NOMOVE, SWP_NOZORDER, SWP_NOACTIVATE
	o.lage()
	pShowWindow.Call(o.hwnd, swShowNoActivate)
	pInvalidateRect.Call(o.hwnd, 0, 0)
	o.an = true
}

// lage: rechts unten; „Anruf“ und das kleine Fenster des Notfallrufs bleiben sichtbar.
func (o *offenSymbol) lage() {
	var a, r rect
	pSystemParametersInfoW.Call(0x30, 0, uintptr(unsafe.Pointer(&a)), 0) // SPI_GETWORKAREA
	pGetWindowRect.Call(o.hwnd, uintptr(unsafe.Pointer(&r)))
	unten := a.B - tz.px(12)
	ueber := func(hwnd uintptr) {
		var x rect
		pGetWindowRect.Call(hwnd, uintptr(unsafe.Pointer(&x)))
		unten = min(unten, x.T-tz.px(8))
	}
	if af != nil && af.kennung != "" {
		ueber(af.hwnd)
	}
	if nfs != nil && nfs.klein.an {
		ueber(nfs.klein.hwnd)
	}
	x, y := a.R-(r.R-r.L)-tz.px(12), max(a.T, unten-(r.B-r.T))
	if x != r.L || y != r.T {
		pSetWindowPos.Call(o.hwnd, 0, uintptr(x), uintptr(y), 0, 0, 0x0015) // SWP_NOSIZE, SWP_NOZORDER, SWP_NOACTIVATE
	}
}

func offenProc(hwnd, nachricht, wparam, lparam uintptr) uintptr {
	if o := ofs; o != nil && o.hwnd == hwnd {
		switch nachricht {
		case wmOffenNeu:
			o.zeigen()
			return 0
		case wmPaint:
			tz.malen(hwnd, o.teile)
			return 0
		case wmMouseActivate:
			return 3 // MA_NOACTIVATE
		case wmLButtonUp:
			k := TrefferAuf(o.teile, float64(int16(lparam&0xFFFF))/tz.skala, float64(int16((lparam>>16)&0xFFFF))/tz.skala)
			if k == nil || !o.an {
				return 0
			}
			kennung, aktion, ordner := o.kennung, k.Aktion, o.ordner
			offenFensterWeg(false)
			o.kennung = kennung // bis der Dienst sie wegnimmt, nicht noch einmal zeigen
			go func() {
				if err := offenTun(ordner, kennung, aktion, browserOeffnen); err != nil {
					protokoll(ordner, "Offene Ziffern: %v", err)
				}
			}()
			return 0
		case wmClose:
			offenFensterWeg(true)
			return 0
		}
	}
	r, _, _ := pDefWindowProcW.Call(hwnd, nachricht, wparam, lparam)
	return r
}
