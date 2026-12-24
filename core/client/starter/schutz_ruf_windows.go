//go:build windows

package main

// „Notfall“ und „Leise“ am Sichtschutz unter Windows (Maße, Farben und Halten in schutz_ruf.go). Finger und Stift melden sich über eigene
// Nachrichten: Als Maus käme ein gehaltener Finger erst beim Loslassen an. Gerufen wird mit notrufTun wie im Menü des Symbols.

import (
	"time"
	"unsafe"
)

var (
	pSetCapture        = user32.NewProc("SetCapture")
	pReleaseCapture    = user32.NewProc("ReleaseCapture")
	pScreenToClient    = user32.NewProc("ScreenToClient")
	pSetWindowRgn      = user32.NewProc("SetWindowRgn")
	pCreateEllipticRgn = gdi32.NewProc("CreateEllipticRgn")
)

const (
	wmWindowPosChanging     = 0x0046
	wmCaptureChanged        = 0x0215
	wmPointerUpdate         = 0x0245
	wmPointerDown           = 0x0246
	wmPointerUp             = 0x0247
	wmPointerCaptureWeg     = 0x024C
	zeitRuf                 = 1 // Zeitgeber am Fenster des Sichtschutzes
	schutzMausFinger    int = -1
)

type windowPos struct {
	Hwnd, Nach   uintptr
	X, Y, CX, CY int32
	Flags        uint32
}

// rufRaum: Raum dieses PCs, solange hier gerufen werden kann, sonst "".
func rufRaum() string {
	if nfs == nil || !nfs.v.An {
		return ""
	}
	return nfs.v.Raum
}

func (f *schutzFenster) rufFlaechen() ([]SchutzFlaeche, SchutzFlaeche) {
	if rufRaum() == "" {
		return nil, SchutzFlaeche{}
	}
	ox, oy, w, h := f.hauptbildschirm()
	return schutzRufFlaechen(ox, oy, w, h, f.mass())
}

// rufUnter: Rufknopf an dieser Stelle, "" = keiner.
func (f *schutzFenster) rufUnter(x, y int32) string {
	if !f.sichtbar {
		return ""
	}
	fl, _ := f.rufFlaechen()
	return schutzTreffer(fl, x, y)
}

// rufDruck: Maus (finger = schutzMausFinger) oder Finger hat gedrückt. true = auf einem Rufknopf.
func (f *schutzFenster) rufDruck(x, y int32, finger int) bool {
	id := f.rufUnter(x, y)
	if id == "" {
		return false
	}
	if f.ruf.ID == "" { // ein zweiter Finger beginnt nicht von vorn
		f.finger = finger
		f.ruf.Druck(id, time.Now())
		if finger == schutzMausFinger {
			pSetCapture.Call(f.hwnd)
		}
		pSetTimer.Call(f.hwnd, zeitRuf, 30, 0)
		f.rufNeu()
	}
	return true
}

// rufWeiter: derselbe Zeiger hat sich bewegt (id = Rufknopf darunter) oder losgelassen (id = "").
func (f *schutzFenster) rufWeiter(id string, finger int) {
	if f.ruf.ID != "" && finger == f.finger && !f.ruf.Ueber(id, time.Now()) {
		f.rufEnde()
	}
}

// rufEnde: Zeitgeber und Maus freigeben, neu zeichnen.
func (f *schutzFenster) rufEnde() {
	pKillTimer.Call(f.hwnd, zeitRuf)
	if f.finger == schutzMausFinger {
		pReleaseCapture.Call()
	}
	f.rufNeu()
}

func (f *schutzFenster) rufTakt() {
	if f.ruf.ID != "" && rufRaum() == "" { // eben ausgeschaltet
		f.ruf.Ueber("", time.Now())
	}
	if was := f.ruf.Takt(time.Now()); was != "" {
		notrufTun(was)
	}
	if f.ruf.ID == "" {
		f.rufEnde()
		return
	}
	f.rufNeu()
}

// rufNeu zeichnet nur die Ecke mit den Rufknöpfen neu.
func (f *schutzFenster) rufNeu() {
	fl, z := f.rufFlaechen()
	if len(fl) == 0 {
		return
	}
	r := rect{min(z.X, fl[len(fl)-1].X), fl[0].Y, fl[0].X + fl[0].W, z.Y + z.H}
	pInvalidateRect.Call(f.hwnd, uintptr(unsafe.Pointer(&r)), 0)
}

// rufNachricht: Zeiger auf den Rufknöpfen, auch während das Anmeldefeld offen ist. true = erledigt.
func (f *schutzFenster) rufNachricht(nachricht, wparam, lparam uintptr) bool {
	x, y := int32(int16(lparam&0xFFFF)), int32(int16((lparam>>16)&0xFFFF))
	finger := int(wparam & 0xFFFF)
	if nachricht == wmPointerDown || nachricht == wmPointerUpdate {
		p := struct{ X, Y int32 }{x, y} // hier auf dem Bildschirm gezählt
		pScreenToClient.Call(f.hwnd, uintptr(unsafe.Pointer(&p)))
		x, y = p.X, p.Y
	}
	meiner := f.fingerHier[finger]
	switch nachricht {
	case wmLButtonDown:
		return f.rufDruck(x, y, schutzMausFinger)
	case wmMouseMove:
		f.rufWeiter(f.rufUnter(x, y), schutzMausFinger)
	case wmLButtonUp, wmCaptureChanged:
		f.rufWeiter("", schutzMausFinger)
	case wmPointerDown:
		meiner = f.rufDruck(x, y, finger)
		if meiner {
			f.fingerHier[finger] = true
		}
		return meiner
	case wmPointerUpdate:
		f.rufWeiter(f.rufUnter(x, y), finger)
		return meiner
	case wmPointerUp, wmPointerCaptureWeg:
		f.rufWeiter("", finger)
		delete(f.fingerHier, finger) // sonst käme das Loslassen noch als Klick an und höbe nach einem leisen Ruf die Zeile hervor
		return meiner
	case wmTimer:
		if wparam == zeitRuf {
			f.rufTakt()
		}
	case wmWindowPosChanging: // jedes Nach-vorn-Holen: der Sichtschutz bleibt unter einem laufenden Notfallruf
		if n := notrufUnterstes(); n != 0 && f.sichtbar && !f.zuoberst {
			p := *(**windowPos)(unsafe.Pointer(&lparam))
			p.Nach, p.Flags = n, p.Flags&^0x0004 // SWP_NOZORDER
		}
	}
	return false
}

// rufZeichnen: beide Knöpfe und die Zeile darunter (Fläche der Seite ist schon gefüllt).
func (f *schutzFenster) rufZeichnen(t *trayZustand, dc uintptr, sicht rect, grund uint32) {
	fl, z := f.rufFlaechen()
	if len(fl) == 0 || fl[0].Y >= sicht.B || z.Y+z.H <= sicht.T {
		return
	}
	schreiben := func(text string, groesse, gewicht float64, r rect, farbe uint32, lage uintptr) {
		s, _, _ := pCreateFontW.Call(uintptr(-max(int32(groesse*z.Einheit+.5), 12)), 0, 0, 0, uintptr(gewicht), 0, 0, 0, 1, 0, 0, 5, 0, uintptr(unsafe.Pointer(w16("Segoe UI"))))
		alt, _, _ := pSelectObject.Call(dc, s)
		t.text(dc, text, r, rgb(farbe>>16&0xFF, farbe>>8&0xFF, farbe&0xFF), lage|dtVCenter|dtSingleLine|dtEndEllipsis)
		pSelectObject.Call(dc, alt)
		pDeleteObject.Call(s)
	}
	px := func(v float64) int32 { return int32(v*z.Einheit + .5) }
	for i, k := range schutzRufKnoepfe(grund) {
		ort, anteil, flaeche := fl[i], 0.0, k.Grund
		if f.ruf.ID == k.ID {
			anteil = f.ruf.Anteil()
		}
		if f.schwebt == k.ID {
			flaeche = mischen(flaeche, 0xffffff, .08)
		}
		schutzBildSetzen(dc, ort, schutzKnopfBild(ort, grund, k.Rand, flaeche, k.Voll, anteil, SchutzBild{k.Striche, k.Schrift, rufSymbol, 35, (rufHoch - rufSymbol) / 2}))
		r, lage, gewicht := rect{ort.X, ort.Y, ort.X + ort.W, ort.Y + ort.H}, uintptr(dtCenter), 600.0
		if len(k.Striche) > 0 { // rechts neben der Glocke
			r.L, lage = r.L+px(35+rufSymbol+8), dtLeft
		}
		schreiben(k.Text, k.Gr, gewicht, r, k.Schrift, lage)
	}
	text, hell := f.ruf.Zeile(rufRaum(), time.Now())
	farbe, gewicht := uint32(0x9fb0ab), 400.0
	if grund != 0 {
		farbe = 0xc9e2dc
	}
	if hell {
		farbe, gewicht = 0xffffff, 600
	}
	schreiben(text, 14, gewicht, rect{z.X, z.Y, z.X + z.W, z.Y + z.H}, farbe, dtRight)
}

// schutzBildSetzen überträgt ein selbst gerechnetes Bild an seine Stelle.
func schutzBildSetzen(dc uintptr, k SchutzFlaeche, bild []uint32) {
	bi := bitmapInfoHeader{Width: k.W, Height: -k.H, Planes: 1, BitCount: 32}
	bi.Size = uint32(unsafe.Sizeof(bi))
	pSetDIBitsToDevice.Call(dc, uintptr(k.X), uintptr(k.Y), uintptr(k.W), uintptr(k.H), 0, 0, 0, uintptr(k.H), uintptr(unsafe.Pointer(&bild[0])), uintptr(unsafe.Pointer(&bi)), 0)
}
