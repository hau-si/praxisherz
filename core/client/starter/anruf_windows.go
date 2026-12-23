//go:build windows

package main

// Fenster „Anruf“ (Windows): erscheint rechts unten über der Uhr, wenn das Telefon dieses Arbeitsplatzes klingelt und die Nummer zu
// einem bis drei Patienten passt (anruf.go, AnrufTeile). Je Patient „In T2med öffnen“ und „In Praxisherz öffnen“; das Fenster nimmt der laufenden Arbeit nicht den
// Fokus (WS_EX_NOACTIVATE; nur die Liste mit Suchfeld bekommt ihn nach dem Klick) und verschwindet von selbst, wenn der Anruf endet. Läuft im Prozess des Symbols (--tray).

import (
	"sync"
	"sync/atomic"
	"syscall"
	"time"
	"unsafe"
)

var (
	pSendMessageW   = user32.NewProc("SendMessageW")
	pDestroyWindow  = user32.NewProc("DestroyWindow")
	pGetStockObject = gdi32.NewProc("GetStockObject")
	pEnableWindow   = user32.NewProc("EnableWindow")
	comctl32        = syscall.NewLazyDLL("comctl32.dll")
	pInitCommonCtrl = comctl32.NewProc("InitCommonControls")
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
	bsOwnerDraw      = 0xB
	ssLinie          = 0x10 // SS_ETCHEDHORZ
	wmDrawItem       = 0x002B
	odsGedrueckt     = 0x0001
	wmSetCursor      = 0x0020
	zeitSchweben     = 71     // Zeitgeber am Fenster „Anruf“
	ttmAddToolW      = 0x0432 // WM_USER + 50
	ttfHwnd          = 0x0001 // TTF_IDISHWND
	ttfSubclass      = 0x0010
	ssLeft           = 0x4080 // SS_ENDELLIPSIS, SS_NOPREFIX: lange Namen kürzen, „&“ zeigen
	swShowNoActivate = 4
	anrufKnopf       = 100
	anrufFeldID      = 90
	anrufListeID     = 91
	wmAnrufNeu       = wmApp + 20 // wparam: was zu tun ist
	anrufZeichnen    = 0
	anrufOeffnen     = 1 // gewählten Patienten
	anrufLeeren      = 2
	anrufAlle        = 3
	wsRahmen         = 0x00800000
	wsVScroll        = 0x00200000
	lbsNotify        = 0x0001
	lbsFest          = 0x0100 // LBS_NOINTEGRALHEIGHT
	lbAddString      = 0x0180
	lbResetContent   = 0x0184
	lbSetCurSel      = 0x0186
	lbGetCurSel      = 0x0188
	lbnSelChange     = 1
	lbnDblClk        = 2
	emSetSel         = 0x00B1
	gwlExStyle       = ^uintptr(19) // -20
)

type anrufFenster struct {
	ordner      string
	inst        uintptr
	hwnd        uintptr
	kinder      []uintptr
	teile       []AnrufTeil // Knopf anrufKnopf+i gehört zu teile[i]
	kennung     string      // gerade angezeigt
	bild        string      // Kennung und Lage des gezeichneten Stands
	a           AnrufInhalt
	mischer     AnrufMischer // „Schließen“: dieser Anruf erscheint nicht wieder
	klapp       TonKlapp     // Tasten oder Telefone zum Verbinden (Telefon im Agent); Hintergrund-Ergebnisse unter tonMu
	tonMu       sync.Mutex
	satz        uintptr // Zeile mit der laufenden Dauer
	satzText    string
	laeuft      atomic.Bool // Annehmen, Ablehnen oder Auflegen unterwegs
	alle        bool        // Liste mit Suchfeld (mehr als drei Patienten)
	such        string
	treffer     []int // Zeilen der Liste
	wahl        int   // gewählter Patient, -1 = keiner
	feld, liste uintptr
	feldAlt     uintptr
	feldRuf     uintptr
	schrift     uintptr
	fett        uintptr
	klein       uintptr
	grau        map[uintptr]bool // Kinder mit grauer Schrift
	zeichen     map[float64]uintptr
	hinweis     uintptr // Sprechblase: was ein runder Knopf tut
	unter       uintptr // runder Knopf unter der Maus
}

// drawItem: DRAWITEMSTRUCT
type drawItem struct {
	CtlType, CtlID, ItemID, ItemAction, ItemState uint32
	HwndItem, DC                                  uintptr
	Rc                                            rect
	ItemData                                      uintptr
}

// toolInfo: TTTOOLINFOW bis lpszText (alte Größe: gilt mit jeder Fassung der Bedienelemente)
type toolInfo struct {
	Size, Flags uint32
	Hwnd, ID    uintptr
	Rc          rect
	Inst        uintptr
	Text        *uint16
}

// anrufZeichen: Zeichen aus „Segoe MDL2 Assets“ (Windows 10 und 11).
var anrufZeichen = map[string]string{"hoerer": "\uE717", "auflegen": "\uE778", "mikro": "\uE720", "pause": "\uE769", "verbinden": "\uE8AB",
	"tasten": "\uE75F", "herz": "\uEB52", "zu": "\uE711"}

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
		wsPopup|wsRahmen, 0, 0, 100, 100, 0, 0, inst, 0) // ohne Titelleiste: schmale Karte (Entwurf A)
	af.grau, af.zeichen = map[uintptr]bool{}, map[float64]uintptr{}
	if tz != nil {
		af.schrift, af.fett, af.klein = tz.font(14, false), tz.font(15, true), tz.font(12, false)
	}
	// Sprechblase für die runden Knöpfe; ohne sie (ältere Bedienelemente) bleiben die Knöpfe ohne Erklärung benutzbar
	if pInitCommonCtrl.Find() == nil {
		pInitCommonCtrl.Call()
		af.hinweis, _, _ = pCreateWindowExW.Call(wsExTopmost, uintptr(unsafe.Pointer(w16("tooltips_class32"))), 0, wsPopup|0x03, // TTS_ALWAYSTIP, TTS_NOPREFIX
			0, 0, 0, 0, af.hwnd, 0, inst, 0)
	}
}

// anrufTakt: zweimal je Sekunde aus dem Zeitgeber des Symbol-Fensters.
func anrufTakt() {
	f := af
	if f == nil || f.hwnd == 0 {
		return
	}
	var d *AnrufAnzeige
	if a, ok := AnrufLesen(f.ordner); ok {
		d = &a
	}
	var ton TonStand
	if tz != nil && tz.ton != nil {
		ton = tz.ton.Stand()
	}
	a := f.mischer.Mischen(d, ton)
	if a == nil {
		if f.kennung != "" {
			f.weg()
		}
		return
	}
	bild := a.Bild()
	if bild == f.bild {
		if s := a.Satz(time.Now()); f.satz != 0 && s != f.satzText {
			f.satzText = s
			pSetWindowTextW.Call(f.satz, uintptr(unsafe.Pointer(w16(s))))
		}
		return
	}
	f.tonMu.Lock()
	if a.Kennung != f.kennung {
		f.alle, f.such, f.wahl = false, "", -1
		f.klapp = TonKlapp{}
		if tz != nil { // das Fenster des Symbols läge sonst über den Knöpfen
			tz.schliessen()
		}
	}
	f.klapp.Meldung = ""
	f.tonMu.Unlock()
	f.a, f.bild = *a, bild
	f.zeigen()
}

// weg: Fenster ausblenden und Namen und Suchtext verwerfen.
func (f *anrufFenster) weg() {
	pShowWindow.Call(f.hwnd, swHide)
	f.feld, f.liste = 0, 0
	pPostMessageW.Call(f.hwnd, wmAnrufNeu, anrufLeeren, 0) // ein Knopf darf nicht verschwinden, während er seinen Klick meldet
	f.kennung, f.bild, f.such, f.alle, f.a, f.teile = "", "", "", false, AnrufInhalt{}, nil
	f.tonMu.Lock()
	f.klapp = TonKlapp{}
	f.tonMu.Unlock()
	f.fokus(false)
}

func (f *anrufFenster) leeren() {
	f.feld, f.liste, f.satz = 0, 0, 0
	f.grau = map[uintptr]bool{}
	for _, k := range f.kinder {
		pDestroyWindow.Call(k)
	}
	f.kinder, f.unter = nil, 0
}

// schweben: Die Maus steht auf diesem Kind (0 = auf keinem); der runde Knopf darunter färbt sich.
func (f *anrufFenster) schweben(k uintptr) {
	rund := uintptr(0)
	for i, kind := range f.kinder {
		if kind == k && k != 0 && i < len(f.teile) && f.teile[i].Art == "rund" {
			rund = k
		}
	}
	if rund == f.unter {
		return
	}
	for _, h := range []uintptr{f.unter, rund} {
		if h != 0 {
			pInvalidateRect.Call(h, 0, 0)
		}
	}
	f.unter = rund
	if rund != 0 { // Verlassen meldet Windows hier nicht: nachsehen, solange einer gefärbt ist
		pSetTimer.Call(f.hwnd, zeitSchweben, 120, 0)
	} else {
		pKillTimer.Call(f.hwnd, zeitSchweben)
	}
}

// fokus: Nur mit dem Suchfeld darf das Fenster die Tastatur bekommen; sonst stört es die laufende Arbeit nicht.
func (f *anrufFenster) fokus(an bool) {
	stil := uintptr(wsExToolwin | wsExTopmost)
	if !an {
		stil |= wsExNoActivate
	}
	pSetWindowLongPtr.Call(f.hwnd, gwlExStyle, stil)
}

func (f *anrufFenster) kind(klasse, text string, stil, id uintptr, x, y, w, h int32, schrift uintptr) {
	k, _, _ := pCreateWindowExW.Call(0, uintptr(unsafe.Pointer(w16(klasse))), uintptr(unsafe.Pointer(w16(text))), wsChild|wsVisibleStil|stil,
		uintptr(x), uintptr(y), uintptr(w), uintptr(h), f.hwnd, id, f.inst, 0)
	if k != 0 && schrift != 0 {
		pSendMessageW.Call(k, wmSetFont, schrift, 1)
	}
	f.kinder = append(f.kinder, k)
}

func (f *anrufFenster) zeigen() {
	f.leeren()
	px := func(v float64) int32 {
		if tz != nil {
			return tz.px(v)
		}
		return int32(v)
	}
	f.tonMu.Lock()
	teile, weite, hoch := AnrufInhaltTeile(f.a, f.alle, f.klapp, time.Now())
	f.tonMu.Unlock()
	f.teile = teile
	breite := px(weite) + 2*rahmenBreite()
	pInvalidateRect.Call(f.hwnd, 0, 1)
	var feld, liste uintptr
	for i, k := range teile { // genau ein Kind je Teil: kinder[i] gehört zu teile[i]
		x, y, w, h := px(k.X), px(k.Y), px(k.W), px(k.H)
		switch k.Art {
		case "titel":
			f.kind("STATIC", k.Text, ssLeft, 0, x, y, w, h, f.fett)
		case "text":
			f.kind("STATIC", k.Text, ssLeft, 0, x, y, w, h, f.schrift)
		case "klein":
			f.kind("STATIC", k.Text, ssLeft, 0, x, y, w, h, f.klein)
			f.grau[f.kinder[len(f.kinder)-1]] = true
		case "satz":
			f.kind("STATIC", k.Text, ssLeft, 0, x, y, w, h, f.klein)
			f.satz, f.satzText = f.kinder[len(f.kinder)-1], k.Text
			f.grau[f.satz] = true
		case "meldung": // darf umbrechen
			f.kind("STATIC", k.Text, 0x80, 0, x, y, w, h, f.klein)
		case "linie":
			f.kind("STATIC", "", ssLinie, 0, x, y, w, 1, 0)
		case "knopf":
			f.kind("BUTTON", k.Text, bsPushButton, uintptr(anrufKnopf+i), x, y, w, h, f.klein)
		case "rund": // selbst gezeichnet (wmDrawItem); was er tut, sagt die Sprechblase
			f.kind("BUTTON", k.Text, bsOwnerDraw, uintptr(anrufKnopf+i), x, y, w, h, 0)
			if kindHwnd := f.kinder[len(f.kinder)-1]; f.hinweis != 0 && kindHwnd != 0 {
				ti := toolInfo{Flags: ttfHwnd | ttfSubclass, Hwnd: f.hwnd, ID: kindHwnd, Text: w16(k.Text)}
				ti.Size = uint32(unsafe.Sizeof(ti))
				pSendMessageW.Call(f.hinweis, ttmAddToolW, 0, uintptr(unsafe.Pointer(&ti)))
			}
		case "feld":
			f.kind("EDIT", f.such, wsRahmen|esAutoHScroll, anrufFeldID, x, y, w, h, f.schrift)
			feld = f.kinder[len(f.kinder)-1]
			pSendMessageW.Call(feld, emSetLimitText, 60, 0)
			if f.feldRuf == 0 {
				f.feldRuf = syscall.NewCallback(anrufFeldProc)
			}
			f.feldAlt, _, _ = pSetWindowLongPtr.Call(feld, gwlpWndProc, f.feldRuf)
		case "liste":
			f.kind("LISTBOX", "", wsRahmen|wsVScroll|lbsNotify|lbsFest, anrufListeID, x, y, w, h, f.schrift)
			liste = f.kinder[len(f.kinder)-1]
		}
	}
	f.feld, f.liste = feld, liste
	if liste != 0 {
		f.filtern()
	}
	h := px(hoch) + 2*rahmenBreite()
	var a2 rect
	pSystemParametersInfoW.Call(0x30, 0, uintptr(unsafe.Pointer(&a2)), 0)                                                             // SPI_GETWORKAREA
	pSetWindowPos.Call(f.hwnd, ^uintptr(0), uintptr(a2.R-breite-px(12)), uintptr(a2.B-h-px(12)), uintptr(breite), uintptr(h), 0x0010) // HWND_TOPMOST, SWP_NOACTIVATE
	pShowWindow.Call(f.hwnd, swShowNoActivate)
	f.kennung = f.a.Kennung
	if vorn, _, _ := pGetForegroundWindow.Call(); feld != 0 && vorn == f.hwnd { // Liste neu gezeichnet: weiter tippen
		pSetFocus.Call(feld)
		pSendMessageW.Call(feld, emSetSel, 60, 60)
	}
}

// filtern: Liste nach dem Suchtext füllen; der gewählte Patient bleibt gewählt, sonst der erste.
func (f *anrufFenster) filtern() {
	f.treffer = AnrufTreffer(f.a.AnrufAnzeige, f.such)
	pSendMessageW.Call(f.liste, lbResetContent, 0, 0)
	zeile := 0
	for i, nr := range f.treffer {
		pSendMessageW.Call(f.liste, lbAddString, 0, uintptr(unsafe.Pointer(w16(f.a.Patienten[nr]))))
		if nr == f.wahl {
			zeile = i
		}
	}
	if len(f.treffer) == 0 {
		pSendMessageW.Call(f.liste, lbAddString, 0, uintptr(unsafe.Pointer(w16("Niemand passt."))))
	}
	f.waehlen(zeile)
}

// waehlen: Zeile markieren; die Knöpfe gelten für sie.
func (f *anrufFenster) waehlen(zeile int) {
	f.wahl = -1
	if zeile >= 0 && zeile < len(f.treffer) {
		f.wahl = f.treffer[zeile]
		pSendMessageW.Call(f.liste, lbSetCurSel, uintptr(zeile), 0)
	} else {
		pSendMessageW.Call(f.liste, lbSetCurSel, ^uintptr(0), 0)
	}
	for i, k := range f.teile {
		if k.Art == "knopf" && k.Nr == -1 && i < len(f.kinder) {
			an := uintptr(0)
			if f.wahl >= 0 && (k.Aktion != "akte" || f.t2med(f.wahl)) {
				an = 1
			}
			pEnableWindow.Call(f.kinder[i], an)
		}
	}
}

func (f *anrufFenster) t2med(nr int) bool { return nr >= len(f.a.T2med) || f.a.T2med[nr] }

// oeffnen: Enter oder Doppelklick in der Liste.
func (f *anrufFenster) oeffnen() {
	switch {
	case f.wahl < 0:
	case f.t2med(f.wahl):
		f.tun("akte", f.wahl)
	case f.a.Praxisherz:
		f.tun("praxisherz", f.wahl)
	}
}

// tun: Klick. Schreiben und Fragen im Hintergrund (wie im Symbol-Fenster): ein langsamer Virenscanner darf das Fenster nicht anhalten.
func (f *anrufFenster) tun(aktion string, nr int) {
	ordner, kennung := f.ordner, f.a.BeimServer
	if f.kennung == "" {
		return
	}
	if nr < 0 {
		if nr = f.wahl; nr < 0 && (aktion == "akte" || aktion == "praxisherz") {
			return
		}
	}
	switch aktion {
	case "alle":
		pPostMessageW.Call(f.hwnd, wmAnrufNeu, anrufAlle, 0)
		return
	case "annehmen", "ablehnen", "auflegen":
		if tz != nil && f.laeuft.CompareAndSwap(false, true) { // Doppelklick: ein Auftrag
			go func() {
				defer f.laeuft.Store(false)
				telTun(tz.hwnd, ordner, "", func(cfg *Config) (string, error) { return "", telLeitung(cfg, aktion, kennung, nil) })
			}()
		}
		return
	case "akte":
		if !f.a.Server {
			go func() {
				if AnrufWahlSchreiben(ordner, kennung, nr) == nil {
					t2medNachKlickVorn(ordner)
				}
			}()
		} else if tz != nil {
			go telTun(tz.hwnd, ordner, "", func(cfg *Config) (string, error) {
				link, err := telAuftrag(cfg, "akte", kennung, nr, "", nil)
				if err == nil {
					t2medNachKlickVorn(ordner)
				}
				return link, err
			})
		}
	case "praxisherz":
		if tz != nil {
			go praxisherzOeffnen(tz.hwnd, ordner, kennung, nr, "")
		}
	}
	if aktion != "zu" && (f.a.Telefon != nil || f.a.IstTon) { // „Auflegen“ wird noch gebraucht
		return
	}
	f.mischer.Weg = f.kennung
	f.weg()
}

// rahmenBreite: dünner Rand des Fensters (ohne Titelleiste).
func rahmenBreite() int32 {
	r, _, _ := pGetSystemMetrics.Call(5) // SM_CXBORDER
	return int32(r)
}

// rundZeichnen: runder Knopf mit Zeichen (Entwurf A). Gedrückt etwas dunkler, damit der Klick zu sehen ist.
func (f *anrufFenster) rundZeichnen(d *drawItem, k AnrufTeil) {
	weiss, _, _ := pGetStockObject.Call(0)
	pFillRect.Call(d.DC, uintptr(unsafe.Pointer(&d.Rc)), weiss)
	grund, rand := k.Grund, k.Grund
	if k.Rand {
		rand = 0xcfd9d5
		if k.An {
			rand = fGruen
		}
	}
	if d.HwndItem == f.unter && f.unter != 0 {
		grund = schwebeFarbe(grund)
		if rand != fGruen {
			rand = grund
		}
	}
	if d.ItemState&odsGedrueckt != 0 {
		dunkler := func(c uint32) uint32 { return (c>>16&0xFF*7/8)<<16 | (c>>8&0xFF*7/8)<<8 | c&0xFF*7/8 }
		grund = dunkler(grund)
	}
	pinsel, _, _ := pCreateSolidBrush.Call(farbeRGB(grund))
	stift, _, _ := pCreatePen.Call(0, 1, farbeRGB(rand))
	altP, _, _ := pSelectObject.Call(d.DC, pinsel)
	altS, _, _ := pSelectObject.Call(d.DC, stift)
	pEllipse.Call(d.DC, uintptr(d.Rc.L), uintptr(d.Rc.T), uintptr(d.Rc.R), uintptr(d.Rc.B))
	pSelectObject.Call(d.DC, altP)
	pSelectObject.Call(d.DC, altS)
	pDeleteObject.Call(pinsel)
	pDeleteObject.Call(stift)
	if tz == nil {
		return
	}
	gr := k.W * 0.42
	schrift, da := f.zeichen[gr]
	if !da {
		schrift = tz.symbolFont(gr)
		f.zeichen[gr] = schrift
	}
	alt, _, _ := pSelectObject.Call(d.DC, schrift)
	pSetBkMode.Call(d.DC, 1) // TRANSPARENT
	tz.text(d.DC, anrufZeichen[k.Symbol], d.Rc, farbeRGB(k.Farbe), dtCenter|dtVCenter|dtSingleLine)
	pSelectObject.Call(d.DC, alt)
}

// tonTun: Knopf des Gesprächs an diesem Rechner; ein Fehler steht im Fenster.
func (f *anrufFenster) tonTun(b TonBefehl) {
	if tz == nil || tz.ton == nil || !f.laeuft.CompareAndSwap(false, true) {
		return
	}
	go func() {
		defer f.laeuft.Store(false)
		text := ""
		if err := tz.ton.Tun(b); err != nil {
			text = err.Error()
		}
		f.tonMu.Lock()
		neu := f.klapp.Meldung != text
		f.klapp.Meldung = text
		f.tonMu.Unlock()
		if neu {
			pPostMessageW.Call(f.hwnd, wmAnrufNeu, anrufZeichnen, 0)
		}
	}()
}

// tonKlappen: „Verbinden“, „Tasten“ auf- oder zuklappen, weitere Telefone zeigen.
func (f *anrufFenster) tonKlappen(k AnrufTeil) {
	f.tonMu.Lock()
	holen := false
	if k.Aktion == "weiter" {
		f.klapp.Weiter()
	} else {
		holen = f.klapp.Klick(k.Befehl.Was)
	}
	f.tonMu.Unlock()
	pPostMessageW.Call(f.hwnd, wmAnrufNeu, anrufZeichnen, 0) // nicht den Knopf zerstören, während er seinen Klick meldet
	if !holen || tz == nil || tz.ton == nil {
		return
	}
	go func() {
		liste, err := tz.ton.Telefone()
		f.tonMu.Lock()
		if f.klapp.Teil == "verbinden" {
			f.klapp.Ziele, f.klapp.Geholt = liste, true
			if err != nil {
				f.klapp.Meldung = err.Error()
			}
		}
		f.tonMu.Unlock()
		pPostMessageW.Call(f.hwnd, wmAnrufNeu, anrufZeichnen, 0)
	}()
}

// anrufFeldProc: Tasten im Suchfeld (Pfeile, Enter, Esc).
func anrufFeldProc(hwnd, nachricht, wparam, lparam uintptr) uintptr {
	f := af
	switch nachricht {
	case wmKeyDown:
		switch wparam {
		case 0x0D: // Enter
			f.oeffnen()
			return 0
		case 0x1B: // Esc: zurück zu den ersten dreien
			f.alle, f.such = false, ""
			f.fokus(false)
			pPostMessageW.Call(f.hwnd, wmAnrufNeu, anrufZeichnen, 0) // nicht das Feld zerstören, während es seine Taste behandelt
			return 0
		case 0x26, 0x28: // Pfeil hoch, runter
			r, _, _ := pSendMessageW.Call(f.liste, lbGetCurSel, 0, 0)
			z := int(int32(r))
			if wparam == 0x26 && z > 0 {
				z--
			} else if wparam == 0x28 && z < len(f.treffer)-1 {
				z++
			}
			f.waehlen(z)
			return 0
		}
	case wmChar:
		if wparam == 0x0D || wparam == 0x1B { // sonst piept das Feld
			return 0
		}
	}
	r, _, _ := pCallWindowProcW.Call(f.feldAlt, hwnd, nachricht, wparam, lparam)
	return r
}

func anrufProc(hwnd, nachricht, wparam, lparam uintptr) uintptr {
	f := af
	if f != nil {
		switch nachricht {
		case wmCommand:
			id, art := int(wparam&0xFFFF), (wparam>>16)&0xFFFF
			switch {
			case id == anrufFeldID:
				if art == enChange && f.feld != 0 && lparam == f.feld {
					var puffer [64]uint16
					pGetWindowTextW.Call(f.feld, uintptr(unsafe.Pointer(&puffer[0])), uintptr(len(puffer)))
					f.such, f.wahl = syscall.UTF16ToString(puffer[:]), -1
					f.filtern()
				}
			case id == anrufListeID:
				if f.liste != 0 && (art == lbnSelChange || art == lbnDblClk) {
					r, _, _ := pSendMessageW.Call(f.liste, lbGetCurSel, 0, 0)
					f.waehlen(int(int32(r)))
					if art == lbnDblClk {
						pPostMessageW.Call(hwnd, wmAnrufNeu, anrufOeffnen, 0)
					}
				}
			case art == 0: // BN_CLICKED
				if i := id - anrufKnopf; i >= 0 && i < len(f.teile) && (f.teile[i].Art == "knopf" || f.teile[i].Art == "rund") {
					switch k := f.teile[i]; k.Aktion {
					case "ton":
						f.tonTun(k.Befehl)
					case "klappen", "weiter":
						f.tonKlappen(k)
					default:
						f.tun(k.Aktion, k.Nr)
					}
				}
			}
			return 0
		case wmAnrufNeu:
			switch {
			case f.kennung == "":
				f.leeren()
			case wparam == anrufOeffnen:
				f.oeffnen()
			case wparam == anrufAlle:
				f.alle = true
				f.fokus(true)
				f.zeigen()
				pSetForegroundWindow.Call(f.hwnd)
				pSetFocus.Call(f.feld)
			case wparam == anrufZeichnen:
				f.zeigen()
			}
			return 0
		case wmSetCursor: // kommt bei jeder Mausbewegung über einem Kind, wparam = dessen Fenster
			f.schweben(wparam)
		case wmTimer:
			if wparam == zeitSchweben {
				var p struct{ X, Y int32 }
				pGetCursorPosTel.Call(uintptr(unsafe.Pointer(&p)))
				var r rect
				pGetWindowRect.Call(f.unter, uintptr(unsafe.Pointer(&r)))
				if f.unter == 0 || p.X < r.L || p.X >= r.R || p.Y < r.T || p.Y >= r.B {
					f.schweben(0)
				}
				return 0
			}
		case wmDrawItem:
			d := *(**drawItem)(unsafe.Pointer(&lparam)) // Zeiger des Systems, nur während dieser Nachricht gültig
			if i := int(d.CtlID) - anrufKnopf; i >= 0 && i < len(f.teile) && f.teile[i].Art == "rund" {
				f.rundZeichnen(d, f.teile[i])
				return 1
			}
		case wmCtlColorStatic:
			pSetBkMode.Call(wparam, 1) // TRANSPARENT
			if f.grau[lparam] {
				pSetTextColor.Call(wparam, farbeRGB(fGrau))
			}
			weiss, _, _ := pGetStockObject.Call(0)
			return weiss
		case wmClose:
			if f.a.IstTon && f.a.Ton != nil {
				return 0 // läuft noch: erst auflegen
			}
			f.mischer.Weg = f.kennung
			f.weg()
			return 0
		}
	}
	r, _, _ := pDefWindowProcW.Call(hwnd, nachricht, wparam, lparam)
	return r
}
