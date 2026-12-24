//go:build windows

package main

// Notfallruf unter Windows (Aufbau, Texte und Aufträge in notruf.go): drei Fenster ohne Titelleiste, die der laufenden Arbeit die Tastatur nicht
// nehmen – groß in der Mitte, klein rechts unten und der grüne Punkt. Zweimal je Sekunde nach dem Sichtschutz wieder nach oben geholt, der sich
// unter sie legt. Der Ton läuft auch bei gesperrtem Bildschirm (dort zeigt Windows nichts von uns). Rufen: Rechtsklick auf das Symbol oder
// Strg+Alt+N (Notfall) bzw. Strg+Alt+L (leise), eine Sekunde halten; ist ein Kürzel schon vergeben, bleibt es dort und steht nicht im Menü.

import (
	"os"
	"sync"
	"sync/atomic"
	"syscall"
	"time"
	"unsafe"
)

var (
	winmm             = syscall.NewLazyDLL("winmm.dll")
	pPlaySoundW       = winmm.NewProc("PlaySoundW")
	pOpenInputDesktop = user32.NewProc("OpenInputDesktop")
	pCloseDesktop     = user32.NewProc("CloseDesktop")
)

const (
	wmMouseActivate = 0x0021
	wmNotrufNeu     = wmApp + 40
	nfHotLaut       = 0x5049
	nfHotLeise      = 0x504A
)

type nfFenster struct {
	hwnd  uintptr
	teile []Teil
	an    bool
}

type notrufSymbol struct {
	ordner   string
	punkt    nfFenster // die Reihenfolge ist auch die der Ebenen: das große zuoberst
	klein    nfFenster
	gross    nfFenster
	v        NotrufAnsicht
	roh      string
	runde    int
	nach     atomic.Int64 // bis dahin auch ohne laufenden Ruf nachsehen (Antwort, Fehler, „Rückgängig“); Millisekunden
	laeuft   atomic.Bool
	mu       sync.Mutex
	gemeldet map[string]bool
	gesperrt bool // Stand der letzten Meldung
	ton      bool
	lang     []byte // PlaySound liest sie, solange der Ton läuft
	kurz     []byte
	tasten   [2]bool // Kürzel angemeldet: Notfall, leise
}

var (
	nfs      *notrufSymbol
	nfHalten [2]TasteHalten // Notfall, leise
)

// notrufStarten: Fensterklasse und die (unsichtbaren) Fenster anlegen; aus tray().
func notrufStarten(ordner string, inst uintptr) {
	cursor, _, _ := pLoadCursorW.Call(0, 32512)
	wc := wndClassEx{WndProc: syscall.NewCallback(notrufProc), Instance: inst, Cursor: cursor, ClassName: w16("PraxisherzNotruf")}
	wc.Size = uint32(unsafe.Sizeof(wc))
	pRegisterClassExW.Call(uintptr(unsafe.Pointer(&wc)))
	nfs = &notrufSymbol{ordner: ordner, gemeldet: map[string]bool{}, lang: notrufKlang(true), kurz: notrufKlang(false)}
	for _, f := range []*nfFenster{&nfs.punkt, &nfs.klein, &nfs.gross} {
		f.hwnd, _, _ = pCreateWindowExW.Call(wsExToolwin|wsExTopmost|wsExNoActivate, uintptr(unsafe.Pointer(wc.ClassName)), uintptr(unsafe.Pointer(w16("Notfallruf – Praxisherz"))),
			wsPopup, 0, 0, 10, 10, 0, 0, inst, 0)
	}
	ecke := uint32(2) // abgerundete Ecken (Windows 11)
	for _, f := range []*nfFenster{&nfs.klein, &nfs.gross} {
		pDwmSetWindowAttribute.Call(f.hwnd, 33, uintptr(unsafe.Pointer(&ecke)), 4)
	}
	notrufTakt()
}

// notrufTakt: zweimal je Sekunde aus dem Zeitgeber des Symbol-Fensters.
func notrufTakt() {
	n := nfs
	if n == nil {
		return
	}
	data, _ := os.ReadFile(notrufPfad(n.ordner))
	roh := string(data)
	n.runde++
	if roh != n.roh || n.v.Steht() || time.Now().UnixMilli() < n.nach.Load() {
		n.roh = roh
		n.zeigen()
	}
	for i, id := range []uintptr{nfHotLaut, nfHotLeise} {
		if tz == nil || n.v.An == n.tasten[i] || n.runde%6 != 1 {
			continue
		}
		if n.v.An {
			r, _, _ := pRegisterHotKey.Call(tz.hwnd, id, 0x0002|0x0001|0x4000, []uintptr{0x4E, 0x4C}[i]) // Strg+Alt+N, Strg+Alt+L, ohne Wiederholung
			n.tasten[i] = r != 0
		} else {
			pUnregisterHotKey.Call(tz.hwnd, id)
			n.tasten[i] = false
		}
	}
}

// notrufUnterstes: das unterste sichtbare Fenster des Notfallrufs (der Sichtschutz legt sich darunter), 0 = keines.
func notrufUnterstes() uintptr {
	if nfs != nil {
		for _, f := range []*nfFenster{&nfs.punkt, &nfs.klein, &nfs.gross} {
			if f.an {
				return f.hwnd
			}
		}
	}
	return 0
}

// notrufNachVorn holt die sichtbaren Fenster in ihrer Reihenfolge ganz nach oben (der Sichtschutz ist eben aufgegangen).
func notrufNachVorn() {
	if nfs != nil {
		for _, f := range []*nfFenster{&nfs.punkt, &nfs.klein, &nfs.gross} {
			if f.an {
				pSetWindowPos.Call(f.hwnd, ^uintptr(0), 0, 0, 0, 0, 0x0013) // HWND_TOPMOST; SWP_NOSIZE, SWP_NOMOVE, SWP_NOACTIVATE
			}
		}
	}
}

func (n *notrufSymbol) zeigen() {
	n.v = NotrufAnsichtBauen(n.ordner, time.Now())
	var a rect
	pSystemParametersInfoW.Call(0x30, 0, uintptr(unsafe.Pointer(&a)), 0) // SPI_GETWORKAREA
	bw, _, _ := pGetSystemMetrics.Call(0)
	bh, _, _ := pGetSystemMetrics.Call(1)
	var punkt *NotrufFlaeche
	if n.v.Punkt != "" {
		punkt = &NotrufFlaeche{B: 16, H: 16, Teile: []Teil{{Art: "punkt", X: 1, Y: 1, W: 14, H: 14, Farbe: fHerzGruen, Aktion: n.v.Punkt}}}
	}
	n.setzen(&n.punkt, punkt, func(b, h int32) (int32, int32) { return a.R - b - 4, a.B - h - 4 })
	n.setzen(&n.klein, n.v.Klein, func(b, h int32) (int32, int32) {
		unten := a.B - tz.px(12)
		if af != nil && af.kennung != "" { // das Fenster „Anruf“ bleibt sichtbar
			var r rect
			pGetWindowRect.Call(af.hwnd, uintptr(unsafe.Pointer(&r)))
			unten = r.T - tz.px(8)
		}
		return a.R - b - tz.px(12), max(a.T, unten-h)
	})
	n.setzen(&n.gross, n.v.Gross, func(b, h int32) (int32, int32) { return (int32(bw) - b) / 2, max(0, (int32(bh)-h)/2) })
	if n.v.Ton != n.ton {
		if n.ton = n.v.Ton; n.ton {
			pPlaySoundW.Call(uintptr(unsafe.Pointer(&n.lang[0])), 0, 0x4|0x1|0x8|0x2) // SND_MEMORY, SND_ASYNC, SND_LOOP, SND_NODEFAULT
		} else {
			pPlaySoundW.Call(0, 0, 0)
		}
	}
	n.melden()
}

// setzen: Fenster zeigen, zeichnen und nach oben holen bzw. ausblenden.
func (n *notrufSymbol) setzen(f *nfFenster, inhalt *NotrufFlaeche, wo func(b, h int32) (int32, int32)) {
	if inhalt == nil {
		if f.an {
			pShowWindow.Call(f.hwnd, swHide)
			f.an, f.teile = false, nil
		}
		return
	}
	b, h := tz.px(inhalt.B), tz.px(inhalt.H)
	x, y := wo(b, h)
	f.teile = inhalt.Teile
	pSetWindowPos.Call(f.hwnd, ^uintptr(0), uintptr(x), uintptr(y), uintptr(b), uintptr(h), 0x0010) // HWND_TOPMOST, SWP_NOACTIVATE
	if !f.an {
		if f == &n.punkt { // nur der Punkt, ohne weiße Ecken (auf dem Sichtschutz fiele das Kästchen auf); die Form gehört danach Windows
			form, _, _ := pCreateEllipticRgn.Call(uintptr(tz.px(1)), uintptr(tz.px(1)), uintptr(tz.px(15)+1), uintptr(tz.px(15)+1))
			pSetWindowRgn.Call(f.hwnd, form, 1)
		}
		pShowWindow.Call(f.hwnd, swShowNoActivate)
		f.an = true
	}
	pInvalidateRect.Call(f.hwnd, 0, 0)
}

// melden: neue Rufe hier sind zu sehen (Hintergrund); ging das nicht hinaus, gleich noch einmal.
func (n *notrufSymbol) melden() {
	if len(n.v.Zeigt) == 0 && len(n.gemeldet) == 0 {
		return
	}
	gesperrt := bildschirmGesperrt()
	n.mu.Lock()
	if n.gesperrt && !gesperrt {
		n.gemeldet = map[string]bool{} // jetzt ist der Ruf auch zu sehen
	}
	n.gesperrt = gesperrt
	var neu []string
	noch := map[string]bool{}
	for _, id := range n.v.Zeigt {
		noch[id] = true
		if !n.gemeldet[id] {
			neu = append(neu, id)
		}
	}
	n.gemeldet = noch
	n.mu.Unlock()
	if len(neu) == 0 {
		return
	}
	if n.v.Probe && !n.ton {
		pPlaySoundW.Call(uintptr(unsafe.Pointer(&n.kurz[0])), 0, 0x4|0x1|0x2)
	}
	go func() {
		if NotrufGezeigt(n.ordner, neu, gesperrt, nil) != nil {
			n.mu.Lock()
			for _, id := range neu {
				delete(n.gemeldet, id)
			}
			n.mu.Unlock()
		}
	}()
}

// bildschirmGesperrt: Der sichtbare Desktop gehört dann Windows und lässt sich nicht öffnen.
func bildschirmGesperrt() bool {
	d, _, _ := pOpenInputDesktop.Call(0, 0, 0x0001) // DESKTOP_READOBJECTS
	if d == 0 {
		return true
	}
	pCloseDesktop.Call(d)
	return false
}

// notrufTun: Klick, Menü oder Kürzel; der Auftrag läuft im Hintergrund. Ein Ruf wartet nie auf einen anderen Auftrag.
func notrufTun(aktion string) {
	n := nfs
	ruft := aktion == "laut" || aktion == "leise"
	if n == nil || tz == nil || (!n.laeuft.CompareAndSwap(false, true) && !ruft) {
		return
	}
	hwnd := tz.hwnd
	go func() {
		_ = NotrufTun(n.ordner, aktion, nil, time.Now()) // ein Fehler steht im Fenster
		n.laeuft.Store(false)
		n.nach.Store(time.Now().Add(notrufFehler + 2*time.Second).UnixMilli())
		pPostMessageW.Call(hwnd, wmNotrufNeu, 0, 0)
	}()
}

// notrufMenue: Einträge für den Rechtsklick auf das Symbol; leer, solange der Notfallruf aus ist.
func notrufMenue() []string {
	if nfs == nil || !nfs.v.An {
		return nil
	}
	aus := []string{"Notfall: " + nfs.v.Raum, "Leise Hilfe rufen"}
	for i, taste := range []string{"N", "L"} {
		if nfs.tasten[i] {
			aus[i] += "\tStrg+Alt+" + taste + " halten"
		}
	}
	return aus
}

// notrufNachricht (Fenster-Thread): Kürzel und Antworten. true = Nachricht war für den Notfallruf.
func notrufNachricht(_ *trayZustand, nachricht, wparam uintptr) bool {
	switch {
	case nachricht == wmHotkey && (wparam == nfHotLaut || wparam == nfHotLeise):
		aktion, taste, halten := "laut", uintptr(0x4E), &nfHalten[0]
		if wparam == nfHotLeise {
			aktion, taste, halten = "leise", 0x4C, &nfHalten[1]
		}
		go halten.Lauf(func() bool { // eine Sekunde halten, wie der Knopf auf der Seite
			for _, vk := range []uintptr{0x11, 0x12, taste} { // Strg, Alt
				if r, _, _ := pGetAsyncKeyTel.Call(vk); r&0x8000 == 0 {
					return false
				}
			}
			return true
		}, 20*time.Millisecond, func() { notrufTun(aktion) })
		return true
	case nachricht == wmNotrufNeu:
		if nfs != nil {
			nfs.zeigen()
		}
		if sf != nil {
			sf.ruf.Fertig()
			sf.rufNeu()
		}
		return true
	}
	return false
}

func notrufProc(hwnd, nachricht, wparam, lparam uintptr) uintptr {
	if n := nfs; n != nil {
		for _, f := range []*nfFenster{&n.punkt, &n.klein, &n.gross} {
			if f.hwnd != hwnd || hwnd == 0 {
				continue
			}
			switch nachricht {
			case wmPaint:
				tz.malen(hwnd, f.teile)
				return 0
			case wmMouseActivate:
				return 3 // MA_NOACTIVATE
			case wmLButtonUp:
				if k := TrefferAuf(f.teile, float64(int16(lparam&0xFFFF))/tz.skala, float64(int16((lparam>>16)&0xFFFF))/tz.skala); k != nil {
					notrufTun(k.Aktion)
				}
				return 0
			case wmClose:
				return 0
			}
		}
	}
	r, _, _ := pDefWindowProcW.Call(hwnd, nachricht, wparam, lparam)
	return r
}
