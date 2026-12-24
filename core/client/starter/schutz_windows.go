//go:build windows

package main

// Fenster des Sichtschutzes (siehe schutz.go): ein randloses Fenster über alle Bildschirme, immer im Vordergrund. Es gehört zum
// Symbol-Programm (--tray) und läuft in dessen Fenster-Thread; alle Win32-Aufrufe geschehen dort. Nur die Anfrage an den Server
// (Anmeldename und Passwort prüfen) läuft im Hintergrund und meldet sich per PostMessage zurück.
//
// Solange das Fenster sichtbar ist, schluckt ein Tastatur-Haken die Windows-Tasten, Alt+Tab, Alt+Esc, Alt+F4, Alt+Leertaste und
// Strg+Esc, und jede Taste, solange das Fenster nicht im Vordergrund ist (damit nichts in ein verdecktes Programm getippt wird).
// Strg+Alt+Entf lässt Windows nicht abfangen. „Notfall“ und „Leise“ oben rechts: schutz_ruf_windows.go. Nicht unter Windows geprüft.

import (
	"errors"
	"fmt"
	"math"
	"os"
	"os/exec"
	"path/filepath"
	"sync"
	"syscall"
	"time"
	"unsafe"
)

var (
	pSetWindowsHookExW   = user32.NewProc("SetWindowsHookExW")
	pUnhookWindowsHookEx = user32.NewProc("UnhookWindowsHookEx")
	pCallNextHookEx      = user32.NewProc("CallNextHookEx")
	pGetAsyncKeyState    = user32.NewProc("GetAsyncKeyState")
	pGetForegroundWindow = user32.NewProc("GetForegroundWindow")
	pSetFocus            = user32.NewProc("SetFocus")
	pIsWindow            = user32.NewProc("IsWindow")
	pIsWindowVisibleS    = user32.NewProc("IsWindowVisible")
	pSetCursor           = user32.NewProc("SetCursor")
	pSetViewportOrgEx    = gdi32.NewProc("SetViewportOrgEx")
	pSetDIBitsToDevice   = gdi32.NewProc("SetDIBitsToDevice")
)

const (
	wmClose        = 0x0010
	wmEraseBkgnd   = 0x0014
	wmChar         = 0x0102
	wmLButtonDown  = 0x0201
	wmSchutzFertig = wmApp + 3
	wmSchutzAktion = wmApp + 4
	dtCenter       = 0x1
)

type kbdllHookStruct struct {
	VkCode, ScanCode, Flags, Time uint32
	ExtraInfo                     uintptr
}

type schutzFenster struct {
	ordner        string
	hwnd          uintptr
	haken         uintptr
	sichtbar      bool
	s             Sichtschutz
	eingabe       SchutzEingabe
	aktion        SchutzAktion // Schaltflächen: Pause, Ausstempeln, Abmelden, Herunterfahren
	zuoberst      bool         // eben aufgegangen: einmal ganz nach oben, danach nur bis unter einen Notfallruf
	uebersprungen int64        // „seit“ des Sichtschutzes, der hier mit Passwort aufgehoben wurde (bis der Agent die Datei ändert)
	gezeichnet    string
	x, y, w, h    int32  // Lage über alle Bildschirme
	mausX, mausY  int32  // Mauszeiger im Fenster
	schwebt       string // Schaltfläche unter der Maus (heller, Handzeiger)
	versuch       time.Time
	ruf           SchutzHalten // „Notfall“ oder „Leise“ wird gehalten
	finger        int          // von diesem Finger, schutzMausFinger = Maus
	fingerHier    map[int]bool // Finger, die auf einem Rufknopf liegen: Windows macht daraus keine Maus, auch nicht nach dem Ruf
	vorher        uintptr      // Fenster, das vor dem Sichtschutz vorn war (danach wieder nach vorn, z. B. T2med)

	mu       sync.Mutex
	antwort  error
	antwortS int64
	// Ergebnis einer Schaltfläche (aus dem Hintergrund)
	aktWas, aktZeit string
	aktErr          error
	aktS            int64
}

var sf *schutzFenster

// schutzStarten legt das (unsichtbare) Fenster an; schutzTakt zeigt und versteckt es.
func schutzStarten(ordner string, inst uintptr) {
	cursor, _, _ := pLoadCursorW.Call(0, 32512)
	wc := wndClassEx{WndProc: syscall.NewCallback(schutzProc), Instance: inst, Cursor: cursor, ClassName: w16("PraxisherzSichtschutz")}
	wc.Size = uint32(unsafe.Sizeof(wc))
	pRegisterClassExW.Call(uintptr(unsafe.Pointer(&wc)))
	sf = &schutzFenster{ordner: ordner, fingerHier: map[int]bool{}}
	sf.hwnd, _, _ = pCreateWindowExW.Call(wsExToolwin|wsExTopmost, uintptr(unsafe.Pointer(wc.ClassName)), uintptr(unsafe.Pointer(w16("Praxisherz"))),
		wsPopup, 0, 0, 100, 100, 0, 0, inst, 0)
}

// schutzTakt: zweimal je Sekunde aus dem Zeitgeber des Symbol-Fensters.
func schutzTakt() {
	f := sf
	if f == nil || f.hwnd == 0 {
		return
	}
	s := SichtschutzLesen(f.ordner)
	soll := s.An && s.Seit != f.uebersprungen
	if !s.An {
		f.uebersprungen = 0
	}
	if !soll {
		if f.sichtbar {
			f.verstecken()
		}
		return
	}
	f.s = s
	if !f.sichtbar {
		f.zeigen()
	}
	f.eingabe.Ablauf(time.Now())
	f.aktion.Ablauf(time.Now())
	oben := ^uintptr(0) // HWND_TOPMOST
	if n := notrufUnterstes(); n != 0 {
		oben = n // ein Notfallruf liegt über dem Sichtschutz
	}
	pSetWindowPos.Call(f.hwnd, oben, uintptr(f.x), uintptr(f.y), uintptr(f.w), uintptr(f.h), 0x0010) // SWP_NOACTIVATE
	f.vordergrund()
	f.neuZeichnen()
}

func (f *schutzFenster) zeigen() {
	if vorn, _, _ := pGetForegroundWindow.Call(); vorn != f.hwnd && (tz == nil || vorn != tz.hwnd) {
		f.vorher = vorn
	}
	// Alle Bildschirme: SM_XVIRTUALSCREEN (76), SM_YVIRTUALSCREEN (77), SM_CXVIRTUALSCREEN (78), SM_CYVIRTUALSCREEN (79)
	x, _, _ := pGetSystemMetrics.Call(76)
	y, _, _ := pGetSystemMetrics.Call(77)
	w, _, _ := pGetSystemMetrics.Call(78)
	h, _, _ := pGetSystemMetrics.Call(79)
	f.x, f.y, f.w, f.h = int32(x), int32(y), int32(w), int32(h)
	if f.w <= 0 || f.h <= 0 {
		bw, _, _ := pGetSystemMetrics.Call(0)
		bh, _, _ := pGetSystemMetrics.Call(1)
		f.x, f.y, f.w, f.h = 0, 0, int32(bw), int32(bh)
	}
	f.eingabe.Schliessen()
	f.aktion, f.ruf = SchutzAktion{}, SchutzHalten{}
	f.gezeichnet = ""
	f.mausX, f.mausY, f.schwebt = -1<<30, -1<<30, "" // erst nach der ersten Bewegung hervorheben
	f.sichtbar = true
	if tz != nil {
		pShowWindow.Call(tz.hwnd, swHide)
	}
	f.zuoberst = true
	pSetWindowPos.Call(f.hwnd, ^uintptr(0), uintptr(f.x), uintptr(f.y), uintptr(f.w), uintptr(f.h), 0x0040) // SWP_SHOWWINDOW
	f.zuoberst = false
	notrufNachVorn() // läuft schon ein Ruf, gleich wieder darüber
	if f.haken == 0 {
		inst, _, _ := pGetModuleHandleW.Call(0)
		f.haken, _, _ = pSetWindowsHookExW.Call(13, syscall.NewCallback(schutzHaken), inst, 0) // WH_KEYBOARD_LL
	}
	f.versuch = time.Time{}
	f.vordergrund()
}

func (f *schutzFenster) verstecken() {
	f.sichtbar = false
	if f.ruf.ID != "" {
		f.ruf = SchutzHalten{}
		f.rufEnde()
	}
	if f.haken != 0 {
		pUnhookWindowsHookEx.Call(f.haken)
		f.haken = 0
	}
	f.eingabe.Schliessen()
	// Das vorher vordere Fenster zurück nach vorn holen, solange der Sichtschutz noch vorn ist (nur dann erlaubt Windows es);
	// sonst stünde nach dem Kartenwechsel irgendein Fenster vorn, und die Anmeldung in T2med sähe ihre Maske nicht.
	if v := f.vorher; v != 0 {
		f.vorher = 0
		if ok, _, _ := pIsWindow.Call(v); ok != 0 {
			if sichtbar, _, _ := pIsWindowVisibleS.Call(v); sichtbar != 0 {
				pSetForegroundWindow.Call(v)
			}
		}
	}
	pShowWindow.Call(f.hwnd, swHide)
}

// vordergrund holt das Fenster nach vorn. Windows verweigert das Programmen im Hintergrund manchmal; ein kurzer Druck auf Alt
// hebt die Sperre auf (höchstens alle zwei Sekunden, damit kein Menü flackert).
func (f *schutzFenster) vordergrund() {
	vorn, _, _ := pGetForegroundWindow.Call()
	if vorn == f.hwnd {
		return
	}
	strg, _, _ := pGetAsyncKeyState.Call(0x11) // nicht, solange jemand Strg+Alt+N hält: Der Druck ließe Alt los
	if time.Since(f.versuch) >= 2*time.Second && strg&0x8000 == 0 {
		f.versuch = time.Now()
		altTippen()
	}
	pSetForegroundWindow.Call(f.hwnd)
	pSetFocus.Call(f.hwnd)
}

// neuZeichnen nur, wenn sich etwas Sichtbares geändert hat (sonst flackert die Seite zweimal je Sekunde).
func (f *schutzFenster) neuZeichnen() {
	t := schutzTexte(f.s, time.Now())
	e := &f.eingabe
	bild := t.Uhr + "|" + t.Kopf + "|" + f.s.Aussehen
	if raum := rufRaum(); raum != "" {
		z, hell := f.ruf.Zeile(raum, time.Now())
		bild += fmt.Sprint("|", z, hell)
	}
	if e.Offen {
		bild += "|" + string(e.Name) + "|" + e.Punkte() + "|" + e.Meldung + "|" + string(rune('0'+e.Feld))
	} else {
		bild += "|" + f.aktion.Zeile()
		for _, k := range f.aktion.Knoepfe(f.s) {
			bild += "|" + k.ID
		}
	}
	if bild != f.gezeichnet {
		f.gezeichnet = bild
		f.schwebt = f.unterMaus()
		pInvalidateRect.Call(f.hwnd, 0, 0)
	}
}

// unterMaus: Schaltfläche unter dem Mauszeiger, "" = keine.
func (f *schutzFenster) unterMaus() string {
	if id := f.rufUnter(f.mausX, f.mausY); id != "" {
		return id
	}
	if !f.sichtbar || f.eingabe.Offen {
		return ""
	}
	return schutzTreffer(f.flaechen(), f.mausX, f.mausY)
}

// maus: Zeiger bewegt; nur die betroffenen Schaltflächen neu zeichnen.
func (f *schutzFenster) maus(x, y int32) {
	f.mausX, f.mausY = x, y
	neu, alt := f.unterMaus(), f.schwebt
	if neu == alt {
		return
	}
	f.schwebt = neu
	f.zeiger()
	rufe, _ := f.rufFlaechen()
	for _, k := range append(f.flaechen(), rufe...) {
		if k.ID == neu || k.ID == alt {
			r := rect{k.X, k.Y, k.X + k.W, k.Y + k.H}
			pInvalidateRect.Call(f.hwnd, uintptr(unsafe.Pointer(&r)), 0)
		}
	}
}

// zeiger: Hand über einer Schaltfläche, sonst Pfeil.
func (f *schutzFenster) zeiger() {
	art := uintptr(32512) // IDC_ARROW
	if f.schwebt != "" {
		art = 32649 // IDC_HAND
	}
	c, _, _ := pLoadCursorW.Call(0, art)
	pSetCursor.Call(c)
}

func schutzHaken(code uintptr, wparam uintptr, k *kbdllHookStruct) uintptr {
	f := sf
	if int32(code) == 0 && f != nil && f.sichtbar && k != nil {
		alt := k.Flags&0x20 != 0        // LLKHF_ALTDOWN
		kuenstlich := k.Flags&0x10 != 0 // LLKHF_INJECTED (der eigene kurze Druck auf Alt)
		strg, _, _ := pGetAsyncKeyState.Call(0x11)
		vorn, _, _ := pGetForegroundWindow.Call()
		kuerzel := [2]bool{}
		if nfs != nil {
			kuerzel = nfs.tasten
		}
		if schutzTasteWeg(k.VkCode, strg&0x8000 != 0, alt, k.Flags&0x80 != 0, kuenstlich, vorn == f.hwnd, kuerzel) { // LLKHF_UP
			return 1
		}
	}
	r, _, _ := pCallNextHookEx.Call(0, code, wparam, uintptr(unsafe.Pointer(k)))
	return r
}

func schutzProc(hwnd, nachricht, wparam, lparam uintptr) uintptr {
	f := sf
	if f == nil {
		r, _, _ := pDefWindowProcW.Call(hwnd, nachricht, wparam, lparam)
		return r
	}
	if f.rufNachricht(nachricht, wparam, lparam) {
		return 0
	}
	switch nachricht {
	case wmPaint:
		f.zeichnen()
		return 0
	case wmEraseBkgnd:
		return 1
	case wmClose:
		return 0 // schließen nur über Karte oder Passwort
	case wmMouseMove:
		f.maus(int32(int16(lparam&0xFFFF)), int32(int16((lparam>>16)&0xFFFF)))
		return 0
	case wmSetCursor:
		if lparam&0xFFFF == 1 { // HTCLIENT
			f.zeiger()
			return 1
		}
	case wmLButtonDown:
		f.versuch = time.Time{}
		f.vordergrund()
		if f.sichtbar && !f.eingabe.Offen {
			x, y := int32(int16(lparam&0xFFFF)), int32(int16((lparam>>16)&0xFFFF))
			if was := f.aktion.Klick(f.s, schutzTreffer(f.flaechen(), x, y), time.Now()); was != "" {
				f.ausfuehren(was)
			}
			f.neuZeichnen()
		}
		return 0
	case wmSchutzAktion:
		f.mu.Lock()
		was, zeit, err, seit := f.aktWas, f.aktZeit, f.aktErr, f.aktS
		f.aktWas, f.aktErr = "", nil
		f.mu.Unlock()
		if was != "" && seit == f.s.Seit {
			f.aktion.Ergebnis(was, zeit, err, time.Now())
			f.neuZeichnen()
		}
		return 0
	case wmChar:
		if !f.sichtbar || f.s.Marke == "" || wparam >= 0xD800 && wparam <= 0xDFFF {
			return 0
		}
		if !f.eingabe.Offen && f.aktion.Frage != "" {
			f.aktion.Frage = "" // jede Taste nimmt eine Rückfrage zurück, bevor das Anmeldefeld aufgeht
		}
		if f.eingabe.Zeichen(rune(wparam), time.Now()) {
			f.pruefen()
		}
		f.neuZeichnen()
		return 0
	case wmSchutzFertig:
		f.mu.Lock()
		err, seit := f.antwort, f.antwortS
		f.antwort = nil
		f.mu.Unlock()
		f.eingabe.Ergebnis(err, time.Now())
		if err == nil && seit == f.s.Seit {
			f.uebersprungen = seit
			f.verstecken()
			return 0
		}
		f.neuZeichnen()
		return 0
	}
	r, _, _ := pDefWindowProcW.Call(hwnd, nachricht, wparam, lparam)
	return r
}

// pruefen schickt Anmeldename und Passwort im Hintergrund an den Server.
func (f *schutzFenster) pruefen() {
	hwnd, ordner, marke, seit := f.hwnd, f.ordner, f.s.Marke, f.s.Seit
	name, passwort := string(f.eingabe.Name), string(f.eingabe.Passwort)
	go func() {
		cfg, err := loadConfig(filepath.Join(ordner, "client.json"))
		if err == nil {
			err = schutzPruefen(pinnedClient(cfg), cfg.ServerAdresse, marke, name, passwort)
		}
		f.mu.Lock()
		f.antwort, f.antwortS = err, seit
		f.mu.Unlock()
		pPostMessageW.Call(hwnd, wmSchutzFertig, 0, 0)
	}()
}

// hauptbildschirm: Lage des Hauptbildschirms im Fenster (das Fenster beginnt bei x, y aller Bildschirme).
func (f *schutzFenster) hauptbildschirm() (ox, oy, w, h int32) {
	bw, _, _ := pGetSystemMetrics.Call(0)
	bh, _, _ := pGetSystemMetrics.Call(1)
	return -f.x, -f.y, int32(bw), int32(bh)
}

// flaechen: wo die Schaltflächen gerade liegen (dieselbe Rechnung für Zeichnen und Mausklick).
func (f *schutzFenster) flaechen() []SchutzFlaeche {
	ox, oy, w, h := f.hauptbildschirm()
	return schutzFlaechen(f.aktion.Knoepfe(f.s), ox, oy, w, h, f.mass())
}

// mass: Bildpunkte je Einheit der ruhigen Seite.
func (f *schutzFenster) mass() float64 {
	skala := 1.0
	if tz != nil {
		skala = tz.skala
	}
	_, _, _, h := f.hauptbildschirm()
	return schutzMass(h, skala)
}

// ausfuehren: Stempeln fragt im Hintergrund den Server; Abmelden und Herunterfahren übernimmt Windows selbst (shutdown.exe,
// ohne Zwang: Programme mit ungespeicherter Arbeit dürfen nachfragen).
func (f *schutzFenster) ausfuehren(was string) {
	hwnd, ordner, marke, seit := f.hwnd, f.ordner, f.s.Marke, f.s.Seit
	go func() {
		var zeit string
		var err error
		switch was {
		case "pause", "geht":
			var cfg *Config
			if cfg, err = loadConfig(filepath.Join(ordner, "client.json")); err == nil {
				zeit, err = schutzStempeln(pinnedClient(cfg), cfg.ServerAdresse, marke, was)
			}
		case "abmelden", "aus":
			args := []string{"/l"}
			if was == "aus" {
				args = []string{"/s", "/t", "0"}
			}
			programm := filepath.Join(os.Getenv("SystemRoot"), "System32", "shutdown.exe")
			if out, e := versteckt(exec.Command(programm, args...)).CombinedOutput(); e != nil {
				protokoll(ordner, "Sichtschutz: %s nicht möglich: %v %s", was, e, kuerzen(einzeilig(string(out)), 200))
				err = errors.New(map[string]string{"abmelden": "Abmelden", "aus": "Herunterfahren"}[was] + " war nicht möglich. Bitte über Strg+Alt+Entf versuchen.")
			}
		}
		f.mu.Lock()
		f.aktWas, f.aktZeit, f.aktErr, f.aktS = was, zeit, err, seit
		f.mu.Unlock()
		pPostMessageW.Call(hwnd, wmSchutzAktion, 0, 0)
	}()
}

func (f *schutzFenster) zeichnen() {
	var ps paintStruct
	ziel, _, _ := pBeginPaint.Call(f.hwnd, uintptr(unsafe.Pointer(&ps)))
	defer pEndPaint.Call(f.hwnd, uintptr(unsafe.Pointer(&ps)))
	t := tz
	if t == nil {
		return
	}
	// Zuerst in ein Bild im Speicher, nur so groß wie der ungültige Teil (kein Flackern unter der Maus); geht das nicht, direkt.
	dc := ziel
	if b, h := ps.Rc.R-ps.Rc.L, ps.Rc.B-ps.Rc.T; b > 0 && h > 0 {
		speicher, _, _ := pCreateCompatibleDC.Call(ziel)
		bild, _, _ := pCreateCompatibleBitmap.Call(ziel, uintptr(b), uintptr(h))
		if speicher != 0 && bild != 0 {
			alt, _, _ := pSelectObject.Call(speicher, bild)
			pSetViewportOrgEx.Call(speicher, uintptr(-ps.Rc.L), uintptr(-ps.Rc.T), 0)
			dc = speicher
			defer func() {
				pSetViewportOrgEx.Call(speicher, 0, 0, 0)
				pBitBlt.Call(ziel, uintptr(ps.Rc.L), uintptr(ps.Rc.T), uintptr(b), uintptr(h), speicher, 0, 0, 0x00CC0020) // SRCCOPY
				pSelectObject.Call(speicher, alt)
				pDeleteObject.Call(bild)
				pDeleteDC.Call(speicher)
			}()
		} else {
			pDeleteObject.Call(bild)
			pDeleteDC.Call(speicher)
		}
	}
	// Maß: in der ruhigen Seite auf niedrigen Bildschirmen kleiner als die Skalierung von Windows (schutzMass)
	mass := t.skala
	if !f.eingabe.Offen {
		mass = f.mass()
	} else if fl, z := f.rufFlaechen(); len(fl) > 0 {
		_, oy, _, h := f.hauptbildschirm()
		mass = schutzAnmeldeMass(h, z.Y+z.H-oy, mass)
	}
	px := func(v float64) int32 { return int32(math.Round(v * mass)) }
	gruen := f.s.Aussehen == "c"
	grund, hell, leise, akzent := rgb(0, 0, 0), rgb(255, 255, 255), rgb(0xA9, 0xB5, 0xB1), rgb(0x7F, 0xD1, 0xC4)
	if gruen {
		grund, leise, akzent = rgb(0x0B, 0x45, 0x3D), rgb(0xC9, 0xE2, 0xDC), rgb(255, 255, 255)
	}
	fuellen := func(r rect, farbe uintptr) {
		b, _, _ := pCreateSolidBrush.Call(farbe)
		pFillRect.Call(dc, uintptr(unsafe.Pointer(&r)), b)
		pDeleteObject.Call(b)
	}
	fuellen(rect{0, 0, f.w, f.h}, grund)
	pSetBkMode.Call(dc, 1) // TRANSPARENT
	// Inhalt auf dem Hauptbildschirm (liegt im Fenster bei -x, -y)
	ox, oy, w, h := f.hauptbildschirm()
	mitte := oy + h/2
	g := uint32(0) // Grund der Seite
	if gruen {
		g = 0x0B453D
	}
	defer f.rufZeichnen(t, dc, ps.Rc, g) // zuletzt, auch neben dem Anmeldefeld
	schrift := func(groesse float64, gewicht uintptr, name string) uintptr {
		s, _, _ := pCreateFontW.Call(uintptr(-max(px(groesse), 12)), 0, 0, 0, gewicht, 0, 0, 0, 1, 0, 0, 5, 0, uintptr(unsafe.Pointer(w16(name))))
		return s
	}
	zeile := func(text string, oben, hoehe float64, groesse float64, gewicht uintptr, name string, farbe uintptr) {
		if text == "" {
			return
		}
		s := schrift(groesse, gewicht, name)
		alt, _, _ := pSelectObject.Call(dc, s)
		t.text(dc, text, rect{ox, mitte + px(oben), ox + w, mitte + px(oben+hoehe)}, farbe, dtCenter|dtVCenter|dtSingleLine|dtEndEllipsis)
		pSelectObject.Call(dc, alt)
		pDeleteObject.Call(s)
	}
	tx := schutzTexte(f.s, time.Now())
	e := &f.eingabe
	if !e.Offen {
		if gruen {
			zeile("♥", -250, 110, 84, 400, "Segoe UI Symbol", hell)
			zeile(tx.Kopf, -130, 64, 42, 600, "Segoe UI", hell)
			zeile(tx.Zeile, -56, 44, 25, 400, "Segoe UI", leise)
			zeile(tx.Uhr, 20, 90, 62, 300, "Segoe UI Light", hell)
		} else {
			s := schrift(15, 400, "Segoe UI")
			alt, _, _ := pSelectObject.Call(dc, s)
			rechts := ox + w
			if fl, _ := f.rufFlaechen(); len(fl) > 0 {
				rechts = fl[len(fl)-1].X
			}
			t.text(dc, tx.Kopf, rect{ox + px(28), oy + px(20), rechts - px(28), oy + px(48)}, leise, dtLeft|dtVCenter|dtSingleLine|dtEndEllipsis)
			pSelectObject.Call(dc, alt)
			pDeleteObject.Call(s)
			zeile(tx.Uhr, -190, 150, 118, 300, "Segoe UI Light", hell)
			zeile(tx.Datum, -44, 36, 21, 400, "Segoe UI", leise)
			zeile(tx.Zeile, 56, 44, 24, 400, "Segoe UI", akzent)
		}
		s := schrift(15, 400, "Segoe UI")
		alt, _, _ := pSelectObject.Call(dc, s)
		t.text(dc, tx.Hinweis, rect{ox, oy + h - px(64), ox + w, oy + h - px(34)}, leise, dtCenter|dtVCenter|dtSingleLine)
		// Rückfrage bzw. Meldung über den Schaltflächen
		fl, unten := f.flaechen(), oy+h-px(162)
		if len(fl) > 0 {
			unten = fl[0].Y - px(12)
		}
		if z := f.aktion.Zeile(); z != "" {
			farbe := akzent
			if f.aktion.Frage != "" {
				farbe = rgb(0xF2, 0xC1, 0x4E)
			}
			t.text(dc, z, rect{ox + px(20), unten - px(34), ox + w - px(20), unten}, farbe, dtCenter|dtVCenter|dtSingleLine|dtEndEllipsis)
		}
		// Schaltflächen (Pause, Ausstempeln, Abmelden, Herunterfahren): Kachel mit Symbol selbst gerechnet, Text von Windows
		for _, k := range fl {
			if k.X >= ps.Rc.R || k.X+k.W <= ps.Rc.L || k.Y >= ps.Rc.B || k.Y+k.H <= ps.Rc.T {
				continue // unverändert
			}
			rand, flaeche := schutzKnopfFarben(k.ID, f.aktion.Frage, g, k.ID == f.schwebt)
			schutzBildSetzen(dc, k, schutzKachelBild(k, g, rand, flaeche))
			oben, hoch, groesse := k.Y, k.H, 16.0
			if schutzKachelArt[k.ID].Gruppe > 0 {
				oben, hoch, groesse = k.Y+int32(70*k.Einheit), int32(34*k.Einheit), kachelSchrift
			}
			s := schrift(groesse*k.Einheit/mass, 400, "Segoe UI")
			alt, _, _ := pSelectObject.Call(dc, s)
			t.text(dc, k.Text, rect{k.X + int32(6*k.Einheit), oben, k.X + k.W - int32(6*k.Einheit), oben + hoch}, hell, dtCenter|dtVCenter|dtSingleLine|dtEndEllipsis)
			pSelectObject.Call(dc, alt)
			pDeleteObject.Call(s)
		}
		pSelectObject.Call(dc, alt)
		pDeleteObject.Call(s)
		return
	}
	// Anmeldefeld (zweiter Weg ohne Karte)
	kasten, feldFarbe := rgb(0x16, 0x21, 0x1F), rgb(0x0B, 0x12, 0x11)
	if gruen {
		kasten, feldFarbe = rgb(0x08, 0x36, 0x30), rgb(0x05, 0x26, 0x22)
	}
	links, breit := ox+w/2-px(280), px(560)
	fuellen(rect{links, mitte - px(190), links + breit, mitte + px(190)}, kasten)
	innen := func(text string, oben, hoehe, groesse float64, gewicht uintptr, farbe uintptr) {
		s := schrift(groesse, gewicht, "Segoe UI")
		alt, _, _ := pSelectObject.Call(dc, s)
		t.text(dc, text, rect{links + px(36), mitte + px(oben), links + breit - px(36), mitte + px(oben+hoehe)}, farbe, dtLeft|dtVCenter|dtSingleLine|dtEndEllipsis)
		pSelectObject.Call(dc, alt)
		pDeleteObject.Call(s)
	}
	feld := func(titel, wert string, oben float64, aktiv bool) {
		innen(titel, oben, 24, 14, 400, leise)
		rahmen := rgb(0x2A, 0x39, 0x36)
		if aktiv {
			rahmen = rgb(0x7F, 0xD1, 0xC4)
			wert += "|"
		}
		fuellen(rect{links + px(36), mitte + px(oben+26), links + breit - px(36), mitte + px(oben+72)}, rahmen)
		fuellen(rect{links + px(38), mitte + px(oben+28), links + breit - px(38), mitte + px(oben+70)}, feldFarbe)
		s := schrift(18, 400, "Segoe UI")
		alt, _, _ := pSelectObject.Call(dc, s)
		t.text(dc, wert, rect{links + px(50), mitte + px(oben+28), links + breit - px(50), mitte + px(oben+70)}, hell, dtLeft|dtVCenter|dtSingleLine)
		pSelectObject.Call(dc, alt)
		pDeleteObject.Call(s)
	}
	innen("Ohne Karte anmelden", -168, 40, 26, 600, hell)
	feld("Anmeldename", string(e.Name), -116, e.Feld == 0 && !e.Wartet)
	feld("Passwort", e.Punkte(), -30, e.Feld == 1 && !e.Wartet)
	innen(e.Meldung, 56, 30, 15, 400, rgb(0xF2, 0xC1, 0x4E))
	innen("Eingabe = weiter · Tab = Feld wechseln · Esc = zurück", 104, 26, 13, 400, leise)
	innen("… oder einfach die Karte auflegen", 134, 28, 15, 400, akzent)
}
