//go:build windows

package main

// Windows-Teil zum Tippen in T2med (Ablauf in t2med_tippen.go): Eingaben der Person kurz aufhalten, Tasten senden, Zwischenablage.
//
// Zwei Hilfsfäden mit eigener Nachrichtenschleife, nur solange getippt wird:
//   - Haken: WH_KEYBOARD_LL und WH_MOUSE_LL. Windows ruft sie in dem Faden auf, der sie gesetzt hat; er tut sonst nichts und antwortet sofort.
//     BlockInput scheidet aus (braucht Adminrechte). Der Faden löst sie spätestens nach t2medHakenMax selbst, auch wenn sonst alles hängt;
//     stirbt das Programm, löst Windows sie. Strg+Alt+Entf und Windows+L kommen immer durch (dann ist ein anderes Fenster vorn: Abbruch).
//   - Zwischenablage: ein unsichtbares Fenster als Besitzer. Leert T2med die Ablage, schickt Windows dem Besitzer eine Nachricht und wartet auf
//     ihn; ein Faden, der gerade tippt oder schläft, hielte T2med damit an.
//
// Läuft unter Wine gegen eine nachgebaute Maske (t2med_tippen_windows_test.go). Nicht mit T2med geprüft.

import (
	"runtime"
	"strings"
	"sync/atomic"
	"syscall"
	"time"
	"unicode/utf16"
	"unsafe"
)

var (
	pPostThreadMessageW    = u32.NewProc("PostThreadMessageW")
	pPeekMessageW          = u32.NewProc("PeekMessageW")
	pGetAsyncKeyStateT2    = u32.NewProc("GetAsyncKeyState")
	pEmptyClipboard        = u32.NewProc("EmptyClipboard")
	pSetClipboardData      = u32.NewProc("SetClipboardData")
	pRegisterClipboardFmt  = u32.NewProc("RegisterClipboardFormatW")
	pGetClipboardSequence  = u32.NewProc("GetClipboardSequenceNumber")
	pDestroyWindowT2       = u32.NewProc("DestroyWindow")
	pGetGUIThreadInfo      = u32.NewProc("GetGUIThreadInfo")
	pGetClassNameW         = u32.NewProc("GetClassNameW")
	pGetWindowLongW        = u32.NewProc("GetWindowLongW")
	pGetWindowT2           = u32.NewProc("GetWindow")
	pGetCurrentThreadIdT2  = k32.NewProc("GetCurrentThreadId")
	pGlobalAlloc           = k32.NewProc("GlobalAlloc")
	pGlobalFree            = k32.NewProc("GlobalFree")
	pGlobalSize            = k32.NewProc("GlobalSize")
	pRtlMoveMemory         = k32.NewProc("RtlMoveMemory")
	t2medTastaturHakenRuf  = syscall.NewCallback(t2medTastaturHaken)
	t2medMausHakenRuf      = syscall.NewCallback(t2medMausHaken)
	t2medHakenSperre       atomic.Pointer[t2medSperre]
	t2medUmschaltMitHinten = []uint16{vkShift, vkTab}
)

const (
	t2medKennzeichen = 0x50485432 // dwExtraInfo unserer Tasten („PHT2“)
	t2medHakenMax    = 40 * time.Second
	t2medAblageMax   = 32 << 20 // längerer Text in der Zwischenablage wird nicht zurückgelegt
	wmQuit           = 0x0012
	vkEntf, vkC      = 0x2E, 0x43
)

type msllHookStruct struct {
	X, Y                   int32
	MouseData, Flags, Time uint32
	ExtraInfo              uintptr
}

func t2medTastaturHaken(code, wparam uintptr, k *kbdllHookStruct) uintptr {
	if s := t2medHakenSperre.Load(); s != nil && int32(code) == 0 && k != nil {
		vorher, _, _ := pGetAsyncKeyStateT2.Call(uintptr(k.VkCode)) // Stand vor dieser Taste
		if s.Ereignis(k.VkCode, k.Flags&0x80 != 0, k.ExtraInfo == t2medKennzeichen, vorher&0x8000 != 0, time.Now()) {
			return 1
		}
	}
	r, _, _ := pCallNextHookEx.Call(0, code, wparam, uintptr(unsafe.Pointer(k)))
	return r
}

func t2medMausHaken(code, wparam uintptr, m *msllHookStruct) uintptr {
	if s := t2medHakenSperre.Load(); s != nil && int32(code) == 0 && m != nil {
		halt := false
		nr := uint32(0)
		switch wparam {
		case 0x0201, 0x0202: // links
			nr = 1
		case 0x0204, 0x0205: // rechts
			nr = 2
		case 0x0207, 0x0208: // Mitte
			nr = 4
		case 0x020B, 0x020C: // Zusatztasten
			nr = 4 + m.MouseData>>16
		case 0x020A, 0x020E: // Rad
			halt = s.Rad(time.Now())
		}
		if nr != 0 {
			vorher, _, _ := pGetAsyncKeyStateT2.Call(uintptr(nr))
			auf := wparam == 0x0202 || wparam == 0x0205 || wparam == 0x0208 || wparam == 0x020C
			halt = s.Ereignis(t2medMausAb+nr, auf, m.ExtraInfo == t2medKennzeichen, vorher&0x8000 != 0, time.Now())
		}
		if halt {
			return 1
		}
	}
	r, _, _ := pCallNextHookEx.Call(0, code, wparam, uintptr(unsafe.Pointer(m)))
	return r
}

// t2medFaden: Faden mit Nachrichtenschleife. anfang und schluss laufen in ihm; Aufträge kommen über tun.
type t2medFaden struct {
	id      uint32
	auftrag chan func()
	zu      chan struct{} // geschlossen = Faden zu Ende
}

func t2medFadenStarten(hoechstens time.Duration, anfang func() bool, schluss func()) *t2medFaden {
	f := &t2medFaden{auftrag: make(chan func(), 8), zu: make(chan struct{})}
	bereit := make(chan bool, 1)
	go func() {
		runtime.LockOSThread() // ohne Unlock: Der Faden endet mit dieser Funktion
		defer close(f.zu)
		defer schluss()
		id, _, _ := pGetCurrentThreadIdT2.Call()
		f.id = uint32(id)
		var m msg
		pPeekMessageW.Call(uintptr(unsafe.Pointer(&m)), 0, 0, 0, 0) // Warteschlange anlegen
		pSetTimer.Call(0, 0, 200, 0)
		ok := anfang()
		bereit <- ok
		if !ok {
			return
		}
		ende := time.Now().Add(hoechstens)
		for time.Now().Before(ende) {
			r, _, _ := pGetMessageW.Call(uintptr(unsafe.Pointer(&m)), 0, 0, 0)
			if int32(r) <= 0 {
				return
			}
			for offen := true; offen; {
				select {
				case tu := <-f.auftrag:
					tu()
				default:
					offen = false
				}
			}
			pDispatchMessageW.Call(uintptr(unsafe.Pointer(&m)))
		}
	}()
	if !<-bereit {
		<-f.zu
		return nil
	}
	return f
}

// tun: im Faden ausführen und kurz auf das Ergebnis warten. geantwortet = false: hängt oder ist zu Ende; der Auftrag kann noch später laufen.
func (f *t2medFaden) tun(was func() bool) (ok, geantwortet bool) {
	fertig := make(chan bool, 1)
	select {
	case f.auftrag <- func() { fertig <- was() }:
	default:
		return false, false
	}
	pPostThreadMessageW.Call(uintptr(f.id), wmApp, 0, 0)
	select {
	case ok = <-fertig:
		return ok, true
	case <-f.zu:
	case <-time.After(700 * time.Millisecond):
	}
	return false, false
}

func (f *t2medFaden) beenden() {
	pPostThreadMessageW.Call(uintptr(f.id), wmQuit, 0, 0)
	select {
	case <-f.zu:
	case <-time.After(2 * time.Second):
	}
}

// t2medWin: der PC für t2medAblauf.
type t2medWin struct {
	pid       uint32
	feststell bool
	maske     func(uintptr) bool // Anmeldemaske vorn? (im Test ersetzt)

	sperre *t2medSperre
	haken  *t2medFaden
	ablage *t2medFaden
	besitz uintptr // unsichtbares Fenster, dem die Zwischenablage gehört
	stand0 int     // durchgekommene Eingaben beim Beginn der Sperre
	gelegt string  // zuletzt selbst hineingelegter Text
	folge  uintptr // Zählerstand der Zwischenablage danach

	alterText []uint16 // Zwischenablage vor dem Tippen
	hatteText bool
}

func (w *t2medWin) Beobachten() bool {
	s := &t2medSperre{}
	var tastatur, maus uintptr
	w.haken = t2medFadenStarten(t2medHakenMax, func() bool {
		t2medHakenSperre.Store(s)
		inst, _, _ := pGetModuleHandleW.Call(0)
		tastatur, _, _ = pSetWindowsHookExW.Call(13, t2medTastaturHakenRuf, inst, 0) // WH_KEYBOARD_LL
		maus, _, _ = pSetWindowsHookExW.Call(14, t2medMausHakenRuf, inst, 0)         // WH_MOUSE_LL
		return tastatur != 0 && maus != 0
	}, func() {
		t2medHakenSperre.CompareAndSwap(s, nil)
		for _, h := range []uintptr{tastatur, maus} {
			if h != 0 {
				pUnhookWindowsHookEx.Call(h)
			}
		}
	})
	if w.haken == nil {
		return false
	}
	w.sperre = s
	w.ablage = t2medFadenStarten(t2medHakenMax, func() bool {
		inst, _, _ := pGetModuleHandleW.Call(0)
		w.besitz, _, _ = pCreateWindowExW.Call(0, uintptr(unsafe.Pointer(w16("STATIC"))), 0, 0, 0, 0, 0, 0, ^uintptr(2), 0, inst, 0) // HWND_MESSAGE
		return w.besitz != 0
	}, func() {
		if w.besitz != 0 {
			pDestroyWindowT2.Call(w.besitz)
		}
	})
	return w.ablage != nil
}

func (w *t2medWin) Sperren(d time.Duration) {
	if w.sperre == nil {
		return
	}
	w.sperre.Sperren(time.Now().Add(min(d, t2medSperreMax)))
	tasten, klicks, _, _ := w.sperre.Stand()
	w.stand0 = tasten + klicks
}

func (w *t2medWin) Freigeben() {
	if w.sperre != nil {
		w.sperre.Sperren(time.Time{})
	}
}

func (w *t2medWin) Ende() {
	w.Freigeben()
	if w.haken != nil {
		w.haken.beenden()
		w.haken = nil
	}
	if w.ablage != nil {
		w.ablage.beenden()
		w.ablage = nil
	}
	w.alterText = nil
}

func (w *t2medWin) Eingaben() (int, int) {
	if w.sperre == nil {
		return 0, 0
	}
	tasten, klicks, _, _ := w.sperre.Stand()
	return tasten, tasten + klicks
}

func (w *t2medWin) Ruhe() time.Duration {
	if w.sperre == nil {
		return time.Hour
	}
	if _, _, _, letzte := w.sperre.Stand(); !letzte.IsZero() {
		return time.Since(letzte)
	}
	return time.Hour
}

func t2medUnten(vk ...uintptr) bool {
	for _, v := range vk {
		if r, _, _ := pGetAsyncKeyStateT2.Call(v); r&0x8000 != 0 {
			return true
		}
	}
	return false
}

func t2medMausUnten() bool { return t2medUnten(1, 2, 4, 5, 6) }

func (w *t2medWin) Gedrueckt() bool {
	return t2medMausUnten() || t2medUnten(vkShift, vkCtrl, 0x12, 0x5B, 0x5C)
}

func (w *t2medWin) hakenLebt() bool {
	select {
	case <-w.haken.zu:
		return false
	default:
		return true
	}
}

// Lage: Eine gedrückte Maustaste während der Sperre heißt, dass der Maus-Haken sie nicht aufgehalten hat (Windows merkt sich aufgehaltene
// Tasten nicht) – zweiter Weg neben dem Zähler, falls Windows den Haken still entfernt hat.
func (w *t2medWin) Lage(fenster uintptr) T2medLage {
	if w.sperre == nil || w.haken == nil {
		return T2medLage{}
	}
	vorn, _, _ := pGetForegroundWindowT2.Call()
	_, n := w.Eingaben()
	return T2medLage{Vorn: vorn != 0 && vorn == fenster, Gesperrt: w.sperre.Aktiv(time.Now()) && w.hakenLebt(), Beruehrt: n != w.stand0 || t2medMausUnten()}
}

func (w *t2medWin) Maske(fenster uintptr) bool {
	if vorn, _, _ := pGetForegroundWindowT2.Call(); vorn != fenster {
		return false
	}
	return w.maske(fenster)
}

func (w *t2medWin) NeueMaske(alt uintptr) uintptr {
	cur, _, _ := pGetForegroundWindowT2.Call()
	if cur == 0 || cur == alt {
		return 0
	}
	var p uint32
	pGetWindowThreadProcessId.Call(cur, uintptr(unsafe.Pointer(&p)))
	if p != w.pid || !w.maske(cur) {
		return 0
	}
	return cur
}

// Klartextfeld: Steht der Cursor in einem gewöhnlichen Windows-Textfeld ohne Kennwort-Eigenschaft? Programme mit eigener Oberfläche (z. B. Java)
// haben keine solchen Felder; dann false. Nur ein zusätzliches Nein, nie ein Ja.
func (w *t2medWin) Klartextfeld(fenster uintptr) bool {
	faden, _, _ := pGetWindowThreadProcessId.Call(fenster, 0)
	info := struct {
		Size, Flags                                     uint32
		Active, Focus, Capture, Menu, MoveSize, CaretFn uintptr
		Caret                                           rect
	}{}
	info.Size = uint32(unsafe.Sizeof(info))
	if r, _, _ := pGetGUIThreadInfo.Call(faden, uintptr(unsafe.Pointer(&info))); r == 0 || info.Focus == 0 {
		return false
	}
	var klasse [128]uint16
	n, _, _ := pGetClassNameW.Call(info.Focus, uintptr(unsafe.Pointer(&klasse[0])), uintptr(len(klasse)))
	if !strings.Contains(strings.ToLower(syscall.UTF16ToString(klasse[:n])), "edit") {
		return false
	}
	stil, _, _ := pGetWindowLongW.Call(info.Focus, ^uintptr(15)) // GWL_STYLE (-16)
	return stil&0x20 == 0                                        // ES_PASSWORD
}

func (w *t2medWin) Taste(name string) bool {
	switch name {
	case "alles":
		return w.senden(tastenFolge([]uint16{vkCtrl, vkA}))
	case "kopieren":
		return w.senden(tastenFolge([]uint16{vkCtrl, vkC}))
	case "entf":
		return w.senden(tastenFolge([]uint16{vkEntf}))
	case "tab":
		return w.senden(tastenFolge([]uint16{vkTab}))
	case "zurueck":
		return w.senden(tastenFolge(t2medUmschaltMitHinten))
	case "leer":
		return w.senden(tastenFolge([]uint16{vkSpace}))
	case "wechseln":
		return w.senden(tastenFolge([]uint16{vkCtrl, vkShift, vkQ}))
	}
	return false
}

// senden: eine Tastenfolge in einem Stück. Der eigene Haken muss jede davon gesehen haben; sonst hat Windows ihn entfernt (oder ein anderes
// Programm fängt unsere Tasten ab), und nichts hielte Klicks der Person mehr auf.
func (w *t2medWin) senden(e []tastenEingabe) bool {
	if w.sperre == nil || len(e) == 0 {
		return false
	}
	_, _, vorher, _ := w.sperre.Stand()
	n, _, _ := pSendInput.Call(uintptr(len(e)), uintptr(unsafe.Pointer(&e[0])), unsafe.Sizeof(e[0]))
	for i := 0; i < 150; i++ { // unter Last (PC startet gerade) antwortet der Haken auch einmal erst nach 100 ms
		if _, _, eigene, _ := w.sperre.Stand(); eigene-vorher >= len(e) {
			return int(n) == len(e)
		}
		time.Sleep(2 * time.Millisecond)
	}
	return false
}

func (w *t2medWin) Zeichen(r rune) bool {
	vorn, _, _ := pGetForegroundWindowT2.Call()
	return w.senden(zeichenFolge(vorn, r, w.feststell))
}

// Umkehren: ab jetzt alles als Unicode-Zeichen (zeichenFolge); darauf wirkt die Feststelltaste nicht.
func (w *t2medWin) Umkehren() { w.feststell = true }

func (w *t2medWin) Warten(d time.Duration) { time.Sleep(d) }
func (w *t2medWin) Jetzt() time.Time       { return time.Now() }

// ---- Zwischenablage -------------------------------------------------------------------------------------------------

// ablageTun: im Ablage-Faden mit geöffneter Zwischenablage; ist sie belegt, bis zu einer halben Sekunde lang wieder versuchen. Hängt der Faden
// (ein anderes Programm liefert seinen Inhalt nicht), nicht noch einmal: Die Aufträge stauten sich, und die Sperre liefe solange weiter.
func (w *t2medWin) ablageTun(was func() bool) bool {
	if w.ablage == nil {
		return false
	}
	for i := 0; i < 25; i++ {
		offen := false
		ok, geantwortet := w.ablage.tun(func() bool {
			if r, _, _ := pOpenClipboard.Call(w.besitz); r == 0 {
				return false
			}
			defer pCloseClipboard.Call()
			offen = true
			return was()
		})
		if !geantwortet || ok || offen {
			return ok
		}
		time.Sleep(20 * time.Millisecond)
	}
	return false
}

// ablageLesen (Ablage offen): Text, höchstens max Zeichen; da = es liegt Text dort.
func ablageLesen(hoechstens int) (text []uint16, da bool) {
	h, _, _ := pGetClipboardData.Call(13) // CF_UNICODETEXT
	if h == 0 {
		return nil, false
	}
	bytes, _, _ := pGlobalSize.Call(h)
	n := int(bytes / 2)
	if n == 0 || n > hoechstens {
		return nil, false
	}
	p, _, _ := pGlobalLock.Call(h)
	if p == 0 {
		return nil, false
	}
	defer pGlobalUnlock.Call(h)
	text = make([]uint16, n)
	pRtlMoveMemory.Call(uintptr(unsafe.Pointer(&text[0])), p, uintptr(n*2))
	for i, z := range text {
		if z == 0 {
			return text[:i], true
		}
	}
	return text, true
}

// ablageLegen (Ablage offen): leeren und Text hineinlegen, ausgenommen vom Verlauf (Windows+V), von der Cloud und von Programmen, die sich an
// das übliche Kennzeichen halten.
func ablageLegen(text []uint16) bool {
	if r, _, _ := pEmptyClipboard.Call(); r == 0 {
		return false
	}
	setzen := func(format uintptr, daten unsafe.Pointer, bytes int) bool {
		h, _, _ := pGlobalAlloc.Call(0x0042, uintptr(bytes)) // GMEM_MOVEABLE, mit Nullen
		if h == 0 {
			return false
		}
		p, _, _ := pGlobalLock.Call(h)
		if p == 0 {
			pGlobalFree.Call(h)
			return false
		}
		if daten != nil {
			pRtlMoveMemory.Call(p, uintptr(daten), uintptr(bytes))
		}
		pGlobalUnlock.Call(h)
		if r, _, _ := pSetClipboardData.Call(format, h); r == 0 {
			pGlobalFree.Call(h)
			return false
		}
		return true
	}
	for _, name := range []string{"ExcludeClipboardContentFromMonitorProcessing", "CanIncludeInClipboardHistory", "CanUploadToCloudClipboard"} {
		if f, _, _ := pRegisterClipboardFmt.Call(uintptr(unsafe.Pointer(w16(name)))); f != 0 {
			setzen(f, nil, 4) // DWORD 0 = nein
		}
	}
	mitEnde := append(append(make([]uint16, 0, len(text)+1), text...), 0)
	return setzen(13, unsafe.Pointer(&mitEnde[0]), 2*len(mitEnde))
}

// AblageSichern merkt sich den Text, der dort liegt. Bilder, Dateien und Formatierungen lassen sich so nicht zurücklegen.
func (w *t2medWin) AblageSichern() bool {
	return w.ablageTun(func() bool {
		w.alterText, w.hatteText = ablageLesen(t2medAblageMax)
		return true
	})
}

func (w *t2medWin) AblageSetzen(text string) bool {
	w.folge = 0
	if !w.ablageTun(func() bool { return ablageLegen(utf16.Encode([]rune(text))) }) {
		return false
	}
	w.gelegt = text
	w.folge, _, _ = pGetClipboardSequence.Call()
	return true
}

// AblageText: Solange der Zähler von Windows steht, liegt dort noch der eigene Text. Nur wenn er steigt, die Ablage öffnen: Eine von uns
// geöffnete Ablage hielte T2med beim Kopieren auf.
func (w *t2medWin) AblageText() (string, bool) {
	folge, _, _ := pGetClipboardSequence.Call()
	if folge != 0 && folge == w.folge {
		return w.gelegt, true
	}
	antwort := make(chan []uint16, 1)
	if !w.ablageTun(func() bool {
		text, _ := ablageLesen(1 << 16)
		select {
		case antwort <- text:
		default:
		}
		return true
	}) {
		return "", false
	}
	text := string(utf16.Decode(<-antwort))
	if text == w.gelegt { // ein anderes Programm hat denselben Text neu hineingelegt
		w.folge = folge
	}
	return text, true
}

func (w *t2medWin) AblageZurueck() {
	w.ablageTun(func() bool {
		if w.hatteText {
			return ablageLegen(w.alterText)
		}
		pEmptyClipboard.Call()
		return true
	})
	w.alterText, w.hatteText = nil, false
}
