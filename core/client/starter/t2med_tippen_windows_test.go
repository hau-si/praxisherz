//go:build windows

package main

import (
	"math/rand"
	"os"
	"path/filepath"
	"runtime"
	"strings"
	"sync"
	"sync/atomic"
	"syscall"
	"testing"
	"time"
	"unsafe"
)

// Der Windows-Teil gegen eine nachgebaute Maske aus echten Windows-Feldern: blaues Fenster „T2med“ mit Benutzername, Passwort (Kennwortfeld) und
// Knöpfen, Tab-Reihenfolge und Leertaste wie in T2med. T2med selbst hat eine eigene Oberfläche; ob es sich genauso verhält, zeigt der Test nicht.
// Braucht einen Bildschirm (Wine: xvfb-run); lässt sich das Fenster nicht nach vorn holen, wird übersprungen.

var (
	pIsDialogMessageW   = u32.NewProc("IsDialogMessageW")
	pSetFocusT2         = u32.NewProc("SetFocus")
	pSendMessageT2      = u32.NewProc("SendMessageW")
	pGetWindowRectT2    = u32.NewProc("GetWindowRect")
	pSetCursorPosT2     = u32.NewProc("SetCursorPos")
	pEnableWindowT2     = u32.NewProc("EnableWindow")
	pInvalidateT2       = u32.NewProc("InvalidateRect")
	pUpdateWindowT2     = u32.NewProc("UpdateWindow")
	t2TestProcRuf       = syscall.NewCallback(t2TestProc)
	t2Test              *t2TestFenster
	t2TestKlasse        sync.Once
	t2TestEingabeSperre sync.Mutex
)

type t2TestFenster struct {
	hwnd                         uintptr
	name, pw, anmelden, wechseln uintptr
	mu                           sync.Mutex
	ansicht                      string
	namen                        []string // alles, was je im Feld Benutzername stand
	gedrueckt                    []string // „Anmelden“: Name|Passwort
	faden                        uint32
	lesbar                       bool
	scheitert                    bool
	klicks, buchstaben           atomic.Int32
	blau, grau                   uintptr
}

func t2TestText(h uintptr) string {
	var b [256]uint16
	n, _, _ := pSendMessageT2.Call(h, 0x000D, uintptr(len(b)), uintptr(unsafe.Pointer(&b[0]))) // WM_GETTEXT
	return syscall.UTF16ToString(b[:n])
}

func (f *t2TestFenster) zeigen(ansicht string) {
	f.mu.Lock()
	f.ansicht = ansicht
	f.mu.Unlock()
	sicht := func(h uintptr, an bool) {
		v := uintptr(swHide)
		if an {
			v = swShow
		}
		pShowWindow.Call(h, v)
	}
	sicht(f.name, ansicht == "namensmaske")
	sicht(f.pw, ansicht != "haupt")
	sicht(f.anmelden, ansicht != "haupt")
	sicht(f.wechseln, ansicht == "sperrmaske")
	pSendMessageT2.Call(f.pw, 0x000C, 0, uintptr(unsafe.Pointer(w16("")))) // WM_SETTEXT
	switch ansicht {
	case "sperrmaske":
		pSetFocusT2.Call(f.pw)
	case "namensmaske":
		pSendMessageT2.Call(f.name, 0x000C, 0, uintptr(unsafe.Pointer(w16("alter.name"))))
		pSetFocusT2.Call(f.name)
	default:
		pSetFocusT2.Call(f.hwnd)
	}
	pInvalidateT2.Call(f.hwnd, 0, 1)
	pUpdateWindowT2.Call(f.hwnd)
}

func t2TestProc(hwnd, nachricht, wparam, lparam uintptr) uintptr {
	f := t2Test
	switch nachricht {
	case wmEraseBkgnd:
		if f != nil {
			var r rect
			pGetClientRectT2.Call(hwnd, uintptr(unsafe.Pointer(&r)))
			farbe := f.blau
			if f.ansicht == "haupt" {
				farbe = f.grau
			}
			pFillRect.Call(wparam, uintptr(unsafe.Pointer(&r)), farbe)
			return 1
		}
	case 0x0111: // WM_COMMAND
		if f == nil {
			break
		}
		switch {
		case lparam == f.name && wparam>>16 == 0x0300: // EN_CHANGE
			text := t2TestText(f.name)
			f.mu.Lock()
			f.namen = append(f.namen, text)
			f.mu.Unlock()
		case lparam == f.wechseln && wparam>>16 == 0:
			f.zeigen("namensmaske")
		case lparam == f.anmelden && wparam>>16 == 0:
			name, pw := t2TestText(f.name), t2TestText(f.pw)
			if f.ansicht == "sperrmaske" {
				name = "(gezeigte Person)"
			}
			f.mu.Lock()
			f.gedrueckt = append(f.gedrueckt, name+"|"+pw)
			f.mu.Unlock()
			if f.scheitert { // falsches Passwort: Die Maske bleibt
				f.zeigen("namensmaske")
			} else {
				f.zeigen("haupt")
			}
		}
		return 0
	}
	r, _, _ := pDefWindowProcW.Call(hwnd, nachricht, wparam, lparam)
	return r
}

func t2TestStarten(t *testing.T, ansicht string, lesbar bool) *t2TestFenster {
	t.Helper()
	f := &t2TestFenster{lesbar: lesbar}
	bereit := make(chan bool)
	zu := make(chan struct{})
	go func() {
		runtime.LockOSThread()
		defer close(zu)
		id, _, _ := pGetCurrentThreadIdT2.Call()
		f.faden = uint32(id)
		inst, _, _ := pGetModuleHandleW.Call(0)
		f.blau, _, _ = pCreateSolidBrush.Call(rgb(40, 105, 155))
		f.grau, _, _ = pCreateSolidBrush.Call(rgb(240, 240, 240))
		t2TestKlasse.Do(func() {
			pfeil, _, _ := pLoadCursorW.Call(0, 32512)
			wc := wndClassEx{WndProc: t2TestProcRuf, Instance: inst, Cursor: pfeil, ClassName: w16("PraxisherzT2Test")}
			wc.Size = uint32(unsafe.Sizeof(wc))
			pRegisterClassExW.Call(uintptr(unsafe.Pointer(&wc)))
		})
		t2Test = f
		f.hwnd, _, _ = pCreateWindowExW.Call(0, uintptr(unsafe.Pointer(w16("PraxisherzT2Test"))), uintptr(unsafe.Pointer(w16("T2med"))),
			0x00CF0000|0x02000000, 40, 40, 800, 600, 0, 0, inst, 0) // WS_OVERLAPPEDWINDOW|WS_CLIPCHILDREN
		kind := func(klasse, text string, stil uintptr, y uintptr) uintptr {
			h, _, _ := pCreateWindowExW.Call(0, uintptr(unsafe.Pointer(w16(klasse))), uintptr(unsafe.Pointer(w16(text))), 0x50010000|stil, 320, y, 150, 26,
				f.hwnd, 0, inst, 0) // WS_CHILD|WS_VISIBLE|WS_TABSTOP
			return h
		}
		kennwort := uintptr(0x20)
		if lesbar {
			kennwort = 0
		}
		f.name = kind("EDIT", "", 0x00800080, 180) // WS_BORDER|ES_AUTOHSCROLL
		f.pw = kind("EDIT", "", 0x00800080|kennwort, 230)
		f.anmelden = kind("BUTTON", "Anmelden", 0, 330)
		f.wechseln = kind("BUTTON", "Benutzer wechseln", 0, 370)
		pShowWindow.Call(f.hwnd, swShow)
		fensterNachVorn(f.hwnd)
		f.zeigen(ansicht)
		bereit <- f.hwnd != 0
		var m msg
		for {
			r, _, _ := pGetMessageW.Call(uintptr(unsafe.Pointer(&m)), 0, 0, 0)
			if int32(r) <= 0 {
				break
			}
			switch m.Message {
			case 0x0100: // WM_KEYDOWN
				if m.WParam == 'K' {
					f.buchstaben.Add(1)
				}
				strg, _, _ := pGetKeyStateT2.Call(vkCtrl)
				um, _, _ := pGetKeyStateT2.Call(vkShift)
				if f.ansicht == "haupt" && m.WParam == vkQ && strg&0x8000 != 0 && um&0x8000 != 0 {
					f.zeigen("namensmaske")
					continue
				}
				if strg&0x8000 != 0 && m.WParam == vkA { // ältere Windows-Felder kennen Strg+A nicht
					pSendMessageT2.Call(m.Hwnd, 0x00B1, 0, ^uintptr(0)) // EM_SETSEL
					continue
				}
			case wmLButtonDown, 0x0203: // auch der zweite Klick eines Doppelklicks
				f.klicks.Add(1)
			}
			if d, _, _ := pIsDialogMessageW.Call(f.hwnd, uintptr(unsafe.Pointer(&m))); d == 0 {
				pTranslateMessage.Call(uintptr(unsafe.Pointer(&m)))
				pDispatchMessageW.Call(uintptr(unsafe.Pointer(&m)))
			}
		}
		pDestroyWindowT2.Call(f.hwnd)
	}()
	if !<-bereit {
		t.Fatal("Fenster")
	}
	t.Cleanup(func() { pPostThreadMessageW.Call(uintptr(f.faden), wmQuit, 0, 0); <-zu })
	for i := 0; ; i++ {
		if vorn, _, _ := pGetForegroundWindowT2.Call(); vorn == f.hwnd {
			break
		}
		if i > 40 {
			t.Skip("Fenster kommt hier nicht nach vorn (kein Bildschirm?)")
		}
		time.Sleep(50 * time.Millisecond)
	}
	time.Sleep(200 * time.Millisecond)
	return f
}

func (f *t2TestFenster) lauf(art string) T2medErgebnis {
	var pid uint32
	pGetWindowThreadProcessId.Call(f.hwnd, uintptr(unsafe.Pointer(&pid)))
	a := t2medAblauf{h: &t2medWin{pid: pid, maske: t2medMaskeVorn}, art: art, fenster: f.hwnd,
		holen: func() (string, string, string) { return tName, tPasswort, "" }}
	return a.Lauf()
}

func t2TestAblage(t *testing.T, tu func(w *t2medWin)) {
	t.Helper()
	w := &t2medWin{maske: t2medMaskeVorn}
	if !w.Beobachten() {
		t.Fatal("Haken oder Fenster der Zwischenablage nicht möglich")
	}
	defer w.Ende()
	tu(w)
}

// t2TestKlick: wie die Person (ohne unser Kennzeichen).
func t2TestKlick(h uintptr) {
	var r rect
	pGetWindowRectT2.Call(h, uintptr(unsafe.Pointer(&r)))
	pSetCursorPosT2.Call(uintptr((r.L+r.R)/2), uintptr((r.T+r.B)/2))
	for _, flags := range []uint32{0x0002, 0x0004} { // MOUSEEVENTF_LEFTDOWN, LEFTUP
		e := struct {
			Typ, _                   uint32
			X, Y                     int32
			Data, Flags, Zeit, _pad2 uint32
			Extra                    uintptr
		}{Flags: flags}
		pSendInput.Call(1, uintptr(unsafe.Pointer(&e)), unsafe.Sizeof(e))
	}
}

func TestT2medWindowsTippen(t *testing.T) {
	t2TestEingabeSperre.Lock()
	defer t2TestEingabeSperre.Unlock()
	for _, c := range []struct{ ansicht, art string }{{"sperrmaske", "maske"}, {"namensmaske", "maske"}, {"haupt", "wechseln"}} {
		t.Run(c.ansicht, func(t *testing.T) {
			f := t2TestStarten(t, c.ansicht, false)
			t2TestAblage(t, func(w *t2medWin) {
				if !w.AblageSetzen("vorher kopiert") {
					t.Fatal("Zwischenablage")
				}
			})
			beginn := time.Now()
			e := f.lauf(c.art)
			dauer := time.Since(beginn)
			time.Sleep(200 * time.Millisecond)
			f.mu.Lock()
			gedrueckt := strings.Join(f.gedrueckt, ", ")
			f.mu.Unlock()
			if !e.Fertig || gedrueckt != tName+"|"+tPasswort {
				f.mu.Lock()
				defer f.mu.Unlock()
				t.Fatalf("%+v, gedrückt %q, Benutzername nacheinander %q, Menü %v", e, gedrueckt, f.namen, t2TestMenue(f.hwnd))
			}
			t2TestAblage(t, func(w *t2medWin) {
				if got, _ := w.AblageText(); got != "vorher kopiert" {
					t.Errorf("Zwischenablage danach %q", got)
				}
			})
			if t2medHakenSperre.Load() != nil {
				t.Fatal("Haken nicht gelöst")
			}
			t.Logf("angemeldet in %v", dauer.Round(time.Millisecond))
		})
	}
}

// Jemand klickt und tippt ununterbrochen, ab einem zufälligen Zeitpunkt.
func TestT2medWindowsZwischenfall(t *testing.T) {
	t2TestEingabeSperre.Lock()
	defer t2TestEingabeSperre.Unlock()
	fertig, geheim := 0, strings.ReplaceAll(tPasswort, " ", "")
	for i := 0; i < 8; i++ {
		f := t2TestStarten(t, "namensmaske", false)
		warten := time.Duration(400+rand.Intn(1500)) * time.Millisecond
		stop, zu := make(chan struct{}), make(chan struct{})
		var geklickt atomic.Bool
		go func() {
			defer close(zu)
			time.Sleep(warten)
			for {
				select {
				case <-stop:
					return
				default:
				}
				geklickt.Store(true)
				t2TestKlick(f.name)
				tasten([]uint16{'K'})
				time.Sleep(7 * time.Millisecond)
			}
		}()
		e := f.lauf("maske")
		time.Sleep(300 * time.Millisecond) // danach kommen sie wieder an
		close(stop)
		<-zu
		time.Sleep(100 * time.Millisecond)
		f.mu.Lock()
		for _, text := range f.namen {
			if strings.ContainsAny(text, geheim) {
				t.Errorf("Passwort im Feld Benutzername: %q (%+v)", text, e)
			}
		}
		for _, g := range f.gedrueckt {
			if g != tName+"|"+tPasswort {
				t.Errorf("„Anmelden“ mit %q", g)
			}
		}
		f.mu.Unlock()
		if e.Fertig {
			fertig++
		}
		if geklickt.Load() && f.klicks.Load() == 0 {
			t.Error("Klicks bleiben auch danach aus")
		}
		t.Logf("ab %v: Grund %q, angemeldet %v, danach angekommen: %d Klicks, %d Tasten", warten, e.Grund, e.Fertig, f.klicks.Load(), f.buchstaben.Load())
	}
	if fertig == 0 {
		t.Error("nie angemeldet")
	}
}

func TestT2medWindowsLesbaresFeld(t *testing.T) {
	t2TestEingabeSperre.Lock()
	defer t2TestEingabeSperre.Unlock()
	f := t2TestStarten(t, "namensmaske", true)
	if e := f.lauf("maske"); e.Grund != t2medFeldPw || e.Passwort {
		f.mu.Lock()
		defer f.mu.Unlock()
		t.Fatalf("%+v, Benutzername nacheinander %q, Menü %v", e, f.namen, t2TestMenue(f.hwnd))
	}
}

// t2TestMenue: Hat das Fenster gerade sein Menü angewählt? (Dann verschluckt es die nächste Taste.)
func t2TestMenue(hwnd uintptr) bool {
	faden, _, _ := pGetWindowThreadProcessId.Call(hwnd, 0)
	info := struct {
		Size, Flags                                     uint32
		Active, Focus, Capture, Menu, MoveSize, CaretFn uintptr
		Caret                                           rect
	}{}
	info.Size = uint32(unsafe.Sizeof(info))
	pGetGUIThreadInfo.Call(faden, uintptr(unsafe.Pointer(&info)))
	return info.Flags&(0x4|0x8|0x10) != 0 // GUI_INMENUMODE, GUI_SYSTEMMENUMODE, GUI_POPUPMENUMODE
}

// Alt hebt die Vordergrund-Sperre von Windows auf; das Fenster davor darf dabei nicht sein Menü anwählen.
func TestT2medWindowsAltOhneMenue(t *testing.T) {
	t2TestEingabeSperre.Lock()
	defer t2TestEingabeSperre.Unlock()
	f := t2TestStarten(t, "namensmaske", false)
	altTippen()
	time.Sleep(300 * time.Millisecond)
	if t2TestMenue(f.hwnd) {
		t.Fatal("Menü angewählt")
	}
	tasten([]uint16{'K'})
	if !wartenBis(func() bool { return f.buchstaben.Load() == 1 }) {
		t.Fatal("die nächste Taste kam nicht an")
	}
	if e := f.lauf("maske"); !e.Fertig {
		t.Fatalf("%+v", e)
	}
}

func TestT2medWindowsSperre(t *testing.T) {
	t2TestEingabeSperre.Lock()
	defer t2TestEingabeSperre.Unlock()
	f := t2TestStarten(t, "namensmaske", false)
	w := &t2medWin{maske: t2medMaskeVorn}
	if !w.Beobachten() {
		t.Fatal("Haken")
	}
	defer w.Ende()
	klick := func() (angekommen bool) {
		vorher := f.klicks.Load()
		t2TestKlick(f.pw)
		time.Sleep(100 * time.Millisecond)
		return f.klicks.Load() > vorher
	}
	if !klick() {
		t.Fatal("ohne Sperre muss der Klick ankommen")
	}
	if _, n := w.Eingaben(); n != 1 {
		t.Fatalf("gezählt %d", n)
	}
	w.Sperren(500 * time.Millisecond)
	if klick() {
		t.Fatal("Klick während der Sperre angekommen")
	}
	if l := w.Lage(f.hwnd); !l.Vorn || !l.Gesperrt || l.Beruehrt {
		t.Fatalf("%+v", l)
	}
	if !w.Taste("alles") || !w.Zeichen('Ä') || t2TestText(f.pw) != "Ä" && !wartenBis(func() bool { return t2TestText(f.pw) == "Ä" }) {
		t.Fatalf("eigene Tasten: %q", t2TestText(f.pw))
	}
	time.Sleep(500 * time.Millisecond)
	if !klick() || w.Lage(f.hwnd).Gesperrt {
		t.Fatal("nach der Obergrenze muss der Klick ankommen")
	}
	w.Ende()
	w.Ende() // mehrfach erlaubt
	if !klick() {
		t.Fatal("nach dem Ende muss der Klick ankommen")
	}
}

func wartenBis(ok func() bool) bool {
	for i := 0; i < 100; i++ {
		if ok() {
			return true
		}
		time.Sleep(10 * time.Millisecond)
	}
	return false
}

func TestT2medWindowsZwischenablage(t *testing.T) {
	t2TestEingabeSperre.Lock()
	defer t2TestEingabeSperre.Unlock()
	lang := strings.Repeat("Grüße 🙂\r\n", 5000)
	t2TestAblage(t, func(w *t2medWin) {
		if !w.AblageSetzen(lang) || !w.AblageSichern() || !w.AblageSetzen(t2medMarke) {
			t.Fatal("setzen")
		}
		if text, ok := w.AblageText(); !ok || text != t2medMarke {
			t.Fatalf("%q", text)
		}
		w.AblageZurueck()
		w.folge = 0 // wirklich lesen
		if text, ok := w.AblageText(); !ok || text != lang {
			t.Fatalf("zurück: %d statt %d Zeichen", len(text), len(lang))
		}
	})
}

// Vom Takt des Symbols über die Pipe des Dienstes bis „Anmelden“: einmal, auch wenn die Anmeldung scheitert und die Maske stehen bleibt.
func TestT2medWindowsNurEinmal(t *testing.T) {
	t2TestEingabeSperre.Lock()
	defer t2TestEingabeSperre.Unlock()
	f := t2TestStarten(t, "sperrmaske", false)
	f.scheitert = true
	ordner := t.TempDir()
	if err := os.MkdirAll(filepath.Join(ordner, "anstoss"), 0o755); err != nil {
		t.Fatal(err)
	}
	stop := make(chan struct{})
	defer close(stop)
	var ablage T2medAblage
	t2medPipeStarten(&ablage, ordner, stop)
	v := &T2medVorgabe{Benutzer: tName, Passwort: tPasswort, Titel: "T2med", Bis: time.Now().Add(time.Hour).Unix()}
	if err := t2medFensterSchreiben(ordner, v, ablage.Setzen(v, time.Now())); err != nil {
		t.Fatal(err)
	}
	t2medOrdner, t2medTipp = ordner, T2medTipper{}
	defer func() { t2medOrdner, t2medTipp = "", T2medTipper{} }()
	protokoll := ""
	for ende := time.Now().Add(18 * time.Second); time.Now().Before(ende) || t2medLaeuft; time.Sleep(200 * time.Millisecond) { // länger als der Abstand zweier Abgaben
		t2medTakt()
		for _, z := range symbolMeldungen(ordner) {
			protokoll += z + "\n"
		}
	}
	if b, err := os.ReadFile(filepath.Join(ordner, "starter.log")); err == nil {
		protokoll += string(b)
	}
	if strings.Contains(protokoll, "Abfrage abgelehnt") {
		t.Skip("keine Sitzung am Bildschirm")
	}
	f.mu.Lock()
	defer f.mu.Unlock()
	if len(f.gedrueckt) != 1 || f.gedrueckt[0] != tName+"|"+tPasswort {
		t.Fatalf("„Anmelden“ %q\n%s", f.gedrueckt, protokoll)
	}
	if strings.Contains(protokoll, tName) || strings.Contains(protokoll, tPasswort) || !strings.Contains(protokoll, "eingetippt") {
		t.Fatal(protokoll)
	}
	t.Log(protokoll)
}
