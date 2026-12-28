//go:build windows

package main

import (
	"errors"
	"fmt"
	"os"
	"path/filepath"
	"runtime"
	"strings"
	"sync"
	"syscall"
	"unicode/utf16"
	"unicode/utf8"
	"unsafe"
)

var (
	user32   = syscall.NewLazyDLL("user32.dll")
	gdi32    = syscall.NewLazyDLL("gdi32.dll")
	kernel32 = syscall.NewLazyDLL("kernel32.dll")
	comctl32 = syscall.NewLazyDLL("comctl32.dll")
	comdlg32 = syscall.NewLazyDLL("comdlg32.dll")
	shell32  = syscall.NewLazyDLL("shell32.dll")

	pRegisterClassExW = user32.NewProc("RegisterClassExW")
	pCreateWindowExW  = user32.NewProc("CreateWindowExW")
	pDefWindowProcW   = user32.NewProc("DefWindowProcW")
	pGetMessageW      = user32.NewProc("GetMessageW")
	pIsDialogMessageW = user32.NewProc("IsDialogMessageW")
	pTranslateMessage = user32.NewProc("TranslateMessage")
	pDispatchMessageW = user32.NewProc("DispatchMessageW")
	pPostQuitMessage  = user32.NewProc("PostQuitMessage")
	pPostMessageW     = user32.NewProc("PostMessageW")
	pSendMessageW     = user32.NewProc("SendMessageW")
	pShowWindow       = user32.NewProc("ShowWindow")
	pEnableWindow     = user32.NewProc("EnableWindow")
	pSetFocus         = user32.NewProc("SetFocus")
	pSetWindowTextW   = user32.NewProc("SetWindowTextW")
	pGetWindowTextW   = user32.NewProc("GetWindowTextW")
	pMessageBoxW      = user32.NewProc("MessageBoxW")
	pLoadCursorW      = user32.NewProc("LoadCursorW")
	pLoadIconW        = user32.NewProc("LoadIconW")
	pAdjustRectForDpi = user32.NewProc("AdjustWindowRectExForDpi")
	pAdjustRect       = user32.NewProc("AdjustWindowRectEx")
	pGetSystemMetrics = user32.NewProc("GetSystemMetrics")
	pGetDpiForSystem  = user32.NewProc("GetDpiForSystem")
	pSetDpiContext    = user32.NewProc("SetProcessDpiAwarenessContext")
	pSetTextColor     = gdi32.NewProc("SetTextColor")
	pSetBkMode        = gdi32.NewProc("SetBkMode")
	pGetSysColorBrush = user32.NewProc("GetSysColorBrush")
	pCreateFontW      = gdi32.NewProc("CreateFontW")
	pGetFocus         = user32.NewProc("GetFocus")
	pSystemParameters = user32.NewProc("SystemParametersInfoW")
	pGetLogicalDrives = kernel32.NewProc("GetLogicalDrives")
	pGetDriveTypeW    = kernel32.NewProc("GetDriveTypeW")
	pGetModuleHandleW = kernel32.NewProc("GetModuleHandleW")
	pCreateActCtxW    = kernel32.NewProc("CreateActCtxW")
	pActivateActCtx   = kernel32.NewProc("ActivateActCtx")
	pInitControlsEx   = comctl32.NewProc("InitCommonControlsEx")
	pGetOpenFileNameW = comdlg32.NewProc("GetOpenFileNameW")
	pShellExecuteW    = shell32.NewProc("ShellExecuteW")
)

const (
	wmDestroy     = 0x0002
	wmActivate    = 0x0006
	dmGetDefID    = 0x0400
	wmNotify      = 0x004E
	lvnGeaendert  = -101
	wmSetFont     = 0x0030
	wmCommand     = 0x0111
	wmCtlStatic   = 0x0138
	wmAufgabe     = 0x8001 // die Aufgabe im Hintergrund hat etwas zu zeigen
	wsChild       = 0x50000000
	wsTab         = 0x00010000
	wsRand        = 0x00800000
	randEx        = 0x00000200
	esAuto        = 0x0080
	esPasswort    = 0x0020
	esNurLesen    = 0x0800
	bsStandard    = 0x0001
	bsKaestchen   = 0x0003
	lvBericht     = 0x0001 | 0x0004 | 0x0008 | 0x8000 // Bericht, eine Zeile, Auswahl bleibt sichtbar, Spalten nicht klickbar
	lvmEinfuegen  = 0x1000 + 77
	lvmText       = 0x1000 + 116
	lvmSpalte     = 0x1000 + 97
	lvmLeeren     = 0x1000 + 9
	lvmStil       = 0x1000 + 54
	lvmZustand    = 0x1000 + 43
	lvmHolen      = 0x1000 + 44
	idSignieren   = 1
	idAuswaehlen  = 10
	idLaden       = 11
	idHochladen   = 12
	idListe       = 13
	idMerken      = 14
	breite, hoehe = 700, 610
)

type fenster struct {
	hwnd, liste, pfad, code, passwort, stand, signieren, hochladen, auswaehlen, laden, ueber, merken uintptr
	schrift, fett, titel                                                                             uintptr
	dpi                                                                                              int32
	versionen                                                                                        []Version
	ordner                                                                                           string
	fehler, beschaeftigt                                                                             bool
	zuletzt                                                                                          uintptr // Feld, das vor einem Fensterwechsel dran war
}

var f fenster

// Was die Aufgabe im Hintergrund zeigt; das Fenster holt es ab (wmAufgabe). Nur der Fenster-Thread fasst das Fenster an.
var bote struct {
	sync.Mutex
	liste []func()
}

func imFenster(tun func()) {
	bote.Lock()
	bote.liste = append(bote.liste, tun)
	bote.Unlock()
	pPostMessageW.Call(f.hwnd, wmAufgabe, 0, 0)
}

func w16(s string) *uint16 {
	p, err := syscall.UTF16PtrFromString(strings.ReplaceAll(s, "\x00", " "))
	if err != nil {
		p, _ = syscall.UTF16PtrFromString("")
	}
	return p
}
func zeiger(s string) uintptr { return uintptr(unsafe.Pointer(w16(s))) }
func px(n int32) uintptr      { return uintptr(n * f.dpi / 96) }

func frage(text string, art uintptr) uintptr {
	r, _, _ := pMessageBoxW.Call(f.hwnd, zeiger(text), zeiger("Praxisherz signieren"), art)
	return r
}

type wndClassEx struct {
	Size, Style                        uint32
	Proc                               uintptr
	ClsExtra, WndExtra                 int32
	Instance, Icon, Cursor, Background uintptr
	Menu, Name                         *uint16
	IconSm                             uintptr
}
type nachricht struct {
	Hwnd           uintptr
	Message        uint32
	WParam, LParam uintptr
	Time           uint32
	X, Y           int32
}
type rect struct{ L, T, R, B int32 }
type lvSpalte struct {
	Mask                     uint32
	Fmt, Cx                  int32
	Text                     *uint16
	TextMax, SubItem, Image  int32
	Order, Min, Default, Ide int32
}
type lvZeile struct {
	Mask                uint32
	Item, SubItem       int32
	State, StateMask    uint32
	Text                *uint16
	TextMax, Image      int32
	Param               uintptr
	Indent, GroupID     int32
	Columns             uint32
	PuColumns, PiColFmt uintptr
	Group               int32
}
type nmhdr struct {
	From, ID uintptr
	Code     int32
}
type actCtx struct {
	Size, Flags uint32
	Source      *uint16
	Arch, Lang  uint16
	Dir         *uint16
	Resource    uintptr
	App         *uint16
	Module      uintptr
}

// neueSteuerelemente: Windows zeichnet Knöpfe und Kästchen sonst wie vor 20 Jahren. Das Manifest dafür bringt shell32.dll mit.
func neueSteuerelemente() {
	dir := make([]uint16, 260)
	kernel32.NewProc("GetSystemDirectoryW").Call(uintptr(unsafe.Pointer(&dir[0])), 260)
	a := actCtx{Flags: 0x4 | 0x8 | 0x10, Source: w16("shell32.dll"), Dir: &dir[0], Resource: 124}
	a.Size = uint32(unsafe.Sizeof(a))
	if h, _, _ := pCreateActCtxW.Call(uintptr(unsafe.Pointer(&a))); h != 0 && h != ^uintptr(0) {
		var keks uintptr
		pActivateActCtx.Call(h, uintptr(unsafe.Pointer(&keks)))
	}
}

func main() {
	runtime.LockOSThread()
	// Programmbibliotheken nur von Windows selbst: Läge eine gefälschte neben dem Programm, könnte sie das Passwort mitlesen.
	if r, _, _ := kernel32.NewProc("SetDefaultDllDirectories").Call(0x800); r == 0 {
		os.Exit(1)
	}
	neueSteuerelemente()
	init := [2]uint32{8, 0x1} // Listen
	pInitControlsEx.Call(uintptr(unsafe.Pointer(&init[0])))
	f.dpi = 96
	if pSetDpiContext.Find() == nil {
		pSetDpiContext.Call(^uintptr(1)) // system aware
	}
	if pGetDpiForSystem.Find() == nil {
		if d, _, _ := pGetDpiForSystem.Call(); d >= 96 {
			f.dpi = int32(d)
		}
	}
	// Kleiner Bildschirm mit starker Vergrößerung: so weit verkleinern, dass die Knöpfe unten sichtbar bleiben
	var frei rect
	if r, _, _ := pSystemParameters.Call(0x30, 0, uintptr(unsafe.Pointer(&frei)), 0); r != 0 && frei.B > frei.T {
		f.dpi = max(72, min(f.dpi, (frei.B-frei.T)*96/(hoehe+45), (frei.R-frei.L)*96/(breite+20)))
	}
	f.schrift, f.fett, f.titel = schrift(15, 400), schrift(15, 600), schrift(24, 600)
	inst, _, _ := pGetModuleHandleW.Call(0)
	zeig, _, _ := pLoadCursorW.Call(0, 32512)
	icon, _, _ := pLoadIconW.Call(0, 32518) // Schild
	k := wndClassEx{Proc: syscall.NewCallback(verarbeiten), Instance: inst, Cursor: zeig, Icon: icon, Background: 6, Name: w16("PraxisherzSignieren")}
	k.Size = uint32(unsafe.Sizeof(k))
	pRegisterClassExW.Call(uintptr(unsafe.Pointer(&k)))
	const stil = 0x00CA0000 // Titel, Menü, Minimieren; feste Größe
	r := rect{R: int32(px(breite)), B: int32(px(hoehe))}
	if pAdjustRectForDpi.Find() == nil {
		pAdjustRectForDpi.Call(uintptr(unsafe.Pointer(&r)), stil, 0, 0, uintptr(f.dpi))
	} else {
		pAdjustRect.Call(uintptr(unsafe.Pointer(&r)), stil, 0, 0)
	}
	b, h := r.R-r.L, r.B-r.T
	sb, _, _ := pGetSystemMetrics.Call(0)
	sh, _, _ := pGetSystemMetrics.Call(1)
	f.hwnd, _, _ = pCreateWindowExW.Call(0, zeiger("PraxisherzSignieren"), zeiger("Praxisherz signieren "+version), stil,
		uintptr(max(0, (int32(sb)-b)/2)), uintptr(max(0, (int32(sh)-h)/3)), uintptr(b), uintptr(h), 0, 0, inst, 0)
	if f.hwnd == 0 {
		frage("Das Fenster lässt sich nicht öffnen.", 0x10)
		os.Exit(1)
	}
	bauen()
	pShowWindow.Call(f.hwnd, 5)
	if exe, err := os.Executable(); err == nil {
		schluesselSetzen(schluesselSuchen(append([]string{filepath.Dir(exe)}, sticks()...)...))
	}
	f.ordner = ablage()
	laden()
	var m nachricht
	for {
		if r, _, _ := pGetMessageW.Call(uintptr(unsafe.Pointer(&m)), 0, 0, 0); int32(r) <= 0 {
			return
		}
		if r, _, _ := pIsDialogMessageW.Call(f.hwnd, uintptr(unsafe.Pointer(&m))); r != 0 {
			continue
		}
		pTranslateMessage.Call(uintptr(unsafe.Pointer(&m)))
		pDispatchMessageW.Call(uintptr(unsafe.Pointer(&m)))
	}
}

// sticks: eingesteckte Wechseldatenträger und ihre Ordner.
func sticks() (aus []string) {
	da, _, _ := pGetLogicalDrives.Call()
	for i := 0; i < 26; i++ {
		w := string(rune('A'+i)) + `:\`
		if da&(1<<i) == 0 || !aufStick(w) {
			continue
		}
		unter, _ := filepath.Glob(w + "*")
		aus = append(aus, w)
		for _, u := range unter {
			if ordnerDa(u) {
				aus = append(aus, u)
			}
		}
	}
	return aus
}

func aufStick(pfad string) bool {
	w := filepath.VolumeName(pfad)
	r, _, _ := pGetDriveTypeW.Call(zeiger(w + `\`))
	return w != "" && r == 2
}

// stickNochDa: Hochgeladen wird erst, wenn die Schlüsseldatei nicht mehr erreichbar ist. Sonst genügte ein Griff ins falsche Fenster,
// und sie stünde öffentlich bei GitHub. Liegt auch das Programm auf dem Stick, geht das nicht; dann bleibt es beim Hinweis.
func stickNochDa() bool {
	p := string(utf16.Decode(lesen(f.pfad)))
	exe, _ := os.Executable()
	_, err := os.Stat(p)
	return p != "" && err == nil && aufStick(p) && !strings.EqualFold(filepath.VolumeName(p), filepath.VolumeName(exe))
}

// dran springt in ein Feld und markiert seinen Inhalt, damit Einfügen ihn ersetzt.
func dran(h uintptr) {
	pSetFocus.Call(h)
	if h == f.code || h == f.passwort {
		pSendMessageW.Call(h, 0x00B1, 0, ^uintptr(0))
	}
}

func schrift(hoehe, dicke int32) uintptr {
	h, _, _ := pCreateFontW.Call(uintptr(-hoehe*f.dpi/96), 0, 0, 0, uintptr(dicke), 0, 0, 0, 1, 0, 0, 5, 0, zeiger("Segoe UI"))
	return h
}

func teil(klasse, text string, stil, ex uintptr, x, y, b, h int32, id, schrift uintptr) uintptr {
	w, _, _ := pCreateWindowExW.Call(ex, zeiger(klasse), zeiger(text), wsChild|stil, px(x), px(y), px(b), px(h), f.hwnd, id, 0, 0)
	pSendMessageW.Call(w, wmSetFont, schrift, 1)
	return w
}

func bauen() {
	const l, b = 24, breite - 48
	teil("STATIC", "Updates signieren", 0, 0, l, 16, b, 34, 0, f.titel)
	teil("STATIC", "1. Schlüsseldatei", 0, 0, l, 62, b, 20, 0, f.fett)
	f.pfad = teil("EDIT", "", wsTab|esAuto|esNurLesen, randEx, l, 84, b-130, 26, 0, f.schrift)
	f.auswaehlen = teil("BUTTON", "Auswählen …", wsTab, 0, l+b-120, 83, 120, 28, idAuswaehlen, f.schrift)
	f.ueber = teil("STATIC", "2. Neueste Versionen ohne Signatur", 0, 0, l, 124, b-130, 20, 0, f.fett)
	f.laden = teil("BUTTON", "Neu laden", wsTab, 0, l+b-120, 117, 120, 28, idLaden, f.schrift)
	f.liste = teil("SysListView32", "Versionen ohne Signatur", wsTab|lvBericht, randEx, l, 150, b, 176, idListe, f.schrift)
	pSendMessageW.Call(f.liste, lvmStil, 0x4|0x20, 0x4|0x20|0x10000) // Kästchen, ganze Zeile
	for i, s := range []struct {
		t string
		b int32
	}{{"Teil", 150}, {"Version", 150}, {"Vom", 100}, {"Art", 222}} {
		z := lvSpalte{Mask: 0x2 | 0x4 | 0x8, Cx: int32(px(s.b)), Text: w16(s.t), SubItem: int32(i)}
		pSendMessageW.Call(f.liste, lvmSpalte, uintptr(i), uintptr(unsafe.Pointer(&z)))
	}
	teil("STATIC", "3. Prüfcode in der Arbeitssitzung kopieren, dann hierher wechseln", 0, 0, l, 340, b, 20, 0, f.fett)
	f.code = teil("EDIT", "", wsTab|esAuto, randEx, l, 362, 300, 26, 0, f.schrift)
	teil("STATIC", "4. Passwort der Schlüsseldatei", 0, 0, l, 402, b, 20, 0, f.fett)
	f.passwort = teil("EDIT", "", wsTab|esAuto|esPasswort, randEx, l, 424, 300, 26, 0, f.schrift)
	pSendMessageW.Call(f.passwort, 0x00C5, 512, 0) // höchstens 512 Zeichen
	f.merken = teil("BUTTON", "Passwort auf diesem PC merken", wsTab|bsKaestchen, 0, l+316, 424, b-316, 26, idMerken, f.schrift)
	f.stand = teil("STATIC", "", 0x80, 0, l, 464, b, 82, 0, f.schrift)
	f.signieren = teil("BUTTON", "Signieren", wsTab|bsStandard, 0, l, 558, 150, 34, idSignieren, f.fett)
	f.hochladen = teil("BUTTON", "Hochladen …", wsTab, 0, l+162, 558, 150, 34, idHochladen, f.schrift)
}

func melden(text string, fehler bool) {
	f.fehler = fehler
	pSetWindowTextW.Call(f.stand, zeiger(text))
}

func lesen(h uintptr) []uint16 {
	b := make([]uint16, 1024)
	n, _, _ := pGetWindowTextW.Call(h, uintptr(unsafe.Pointer(&b[0])), uintptr(len(b)))
	return b[:n:len(b)]
}

func an(ein bool, hs ...uintptr) {
	w := uintptr(0)
	if ein {
		w = 1
	}
	for _, h := range hs {
		pEnableWindow.Call(h, w)
	}
}

func schluesselSetzen(p string) {
	pSetWindowTextW.Call(f.pfad, zeiger(p))
	pSendMessageW.Call(f.pfad, 0x00B1, 0xFFFF, 0xFFFF) // Ende zeigen: Dort steht der Name
	pSendMessageW.Call(f.pfad, 0x00B7, 0, 0)
	merkenZeigen()
}

func pfadJetzt() string { return string(utf16.Decode(lesen(f.pfad))) }

// merkenZeigen: Haken und Hinweis im Feld nach dem, was für diese Schlüsseldatei wirklich gespeichert ist.
func merkenZeigen() {
	haken, hinweis, text := uintptr(0), "", "Passwort auf diesem PC merken"
	if gemerkt(pfadJetzt()) {
		haken, hinweis, text = 1, "gespeichert, bitte leer lassen", "Passwort ist auf diesem PC gespeichert"
	}
	pSendMessageW.Call(f.merken, 0x00F1, haken, 0)
	pSetWindowTextW.Call(f.merken, zeiger(text))
	pSendMessageW.Call(f.passwort, 0x1501, 1, zeiger(hinweis))
}

const merkenFrage = "Windows verschlüsselt das Passwort für Ihr Windows-Konto an diesem PC. Wer hier mit Ihrem Konto arbeitet und den Stick hat, " +
	"kann dann ohne Passwort signieren. Auch Schadprogramme in Ihrem Konto könnten es lesen.\n\nTrotzdem merken? Gespeichert wird es beim nächsten Signieren."

func merkenGeklickt() {
	an, _, _ := pSendMessageW.Call(f.merken, 0x00F0, 0, 0)
	if an == 1 {
		if frage(merkenFrage, 0x4|0x30|0x100) != 6 { // „Nein“ ist vorgewählt
			pSendMessageW.Call(f.merken, 0x00F1, 0, 0)
		}
		return
	}
	if !gemerkt(pfadJetzt()) {
		return
	}
	if vergessen(pfadJetzt()) {
		melden("Das gespeicherte Passwort ist gelöscht.", false)
	} else {
		melden("Das gespeicherte Passwort ließ sich nicht löschen: "+merkdatei(pfadJetzt()), true)
	}
	merkenZeigen()
}

// codeUebernehmen setzt einen kopierten Prüfcode ein. Ob er passt, zeigt erst „Signieren“.
func codeUebernehmen() {
	if f.code == 0 || f.beschaeftigt {
		return
	}
	if c := codeAusText(zwischenablage()); c != "" && c != string(utf16.Decode(lesen(f.code))) {
		pSetWindowTextW.Call(f.code, zeiger(c))
	}
}

func arbeiten(ein bool) {
	f.beschaeftigt = ein
	an(!ein, f.signieren, f.laden, f.auswaehlen, f.liste, f.code, f.passwort, f.merken)
	da, _ := fertige(f.ordner)
	an(!ein && len(da) > 0, f.hochladen) // auch nach einem Neustart, solange fertige Signaturen im Ordner liegen
}

func laden() {
	if f.beschaeftigt {
		return
	}
	arbeiten(true)
	melden("Suche neue Versionen bei GitHub …", false)
	go func() {
		var vs []Version
		var schlecht []string
		bekannt, err := oeffentliche()
		if err == nil {
			vs, schlecht, err = offene(bekannt)
		}
		imFenster(func() {
			arbeiten(false)
			f.versionen = nil
			pSendMessageW.Call(f.liste, lvmLeeren, 0, 0)
			if err != nil {
				melden(err.Error(), true)
				return
			}
			f.versionen = vs
			for i, v := range vs {
				zeile(i, v)
			}
			zaehlen()
			_, ohne, _ := schluesselBlock(string(utf16.Decode(lesen(f.pfad))))
			switch {
			case len(schlecht) > 0:
				melden("Nicht lesbar, bitte in der Arbeitssitzung melden: "+strings.Join(schlecht, "; "), true)
			case len(vs) == 0:
				an(false, f.signieren)
				melden("Alles ist schon signiert.", false)
				return
			case ohne:
				melden("Diese Schlüsseldatei hat kein Passwort. Bitte bewahren Sie sie besonders gut auf.", true)
			default:
				melden("Der Prüfcode gilt für die angekreuzten Versionen. Was Sie eben hochgeladen haben, steht hier noch ein bis zwei Minuten.", false)
			}
			if len(lesen(f.pfad)) == 0 {
				dran(f.auswaehlen)
			} else {
				dran(f.code)
			}
			codeUebernehmen()
		})
	}()
}

func zeile(i int, v Version) {
	art := "normal"
	if v.Sicherheit != "" {
		art = "Sicherheitsupdate"
	}
	if v.Ungueltig {
		art = "Signatur ungültig"
	}
	for s, t := range []string{v.name(), v.Version, v.Datum, art} {
		z := lvZeile{Mask: 1, Item: int32(i), SubItem: int32(s), Text: w16(t)}
		art, zeile := uintptr(lvmText), uintptr(i)
		if s == 0 {
			art, zeile = lvmEinfuegen, 0
		}
		pSendMessageW.Call(f.liste, art, zeile, uintptr(unsafe.Pointer(&z)))
	}
	z := lvZeile{State: 2 << 12, StateMask: 0xF000}
	pSendMessageW.Call(f.liste, lvmZustand, uintptr(i), uintptr(unsafe.Pointer(&z)))
}

func zaehlen() {
	t := "2. Neueste Versionen ohne Signatur"
	if n := len(f.versionen); n > 0 {
		t += fmt.Sprintf(" (%d von %d angekreuzt)", len(gewaehlt()), n)
	}
	pSetWindowTextW.Call(f.ueber, zeiger(t))
}

func gewaehlt() []Version {
	var aus []Version
	for i, v := range f.versionen {
		if s, _, _ := pSendMessageW.Call(f.liste, lvmHolen, uintptr(i), 0xF000); s>>12 == 2 {
			aus = append(aus, v)
		}
	}
	return aus
}

func starten() {
	if f.beschaeftigt {
		return
	}
	vs := gewaehlt()
	pfad := string(utf16.Decode(lesen(f.pfad)))
	code := string(utf16.Decode(lesen(f.code)))
	switch {
	case pfad == "":
		melden("Bitte zuerst die Schlüsseldatei auswählen.", true)
		dran(f.auswaehlen)
		return
	case len(vs) == 0:
		melden("Bitte mindestens eine Version ankreuzen.", true)
		return
	case strings.TrimSpace(code) == "":
		melden("Bitte den Prüfcode einfügen. Sie bekommen ihn in der Arbeitssitzung zu jedem Update.", true)
		dran(f.code)
		return
	case !gleicherCode(code, pruefcode(vs)):
		melden("Der Prüfcode passt nicht zu den angekreuzten Versionen. Nichts wurde signiert. Gibt es inzwischen eine neuere Version, oder fehlt ein Haken? Sonst bitte nicht signieren und in der Arbeitssitzung melden.", true)
		dran(f.code) // markiert alles: Einfügen ersetzt den alten Code
		return
	}
	roh := lesen(f.passwort)
	pw := make([]byte, 0, 4*len(roh))
	zeichen := utf16.Decode(roh)
	for i, r := range zeichen {
		pw = utf8.AppendRune(pw, r)
		zeichen[i] = 0
	}
	for i := range roh[:cap(roh)] {
		roh[:cap(roh)][i] = 0
	}
	pSetWindowTextW.Call(f.passwort, zeiger(""))
	merken, _, _ := pSendMessageW.Call(f.merken, 0x00F0, 0, 0)
	gespeichert := false
	if len(pw) == 0 && merken == 1 && gemerkt(pfad) {
		if da, err := passwortHolen(pfad); err == nil {
			pw, gespeichert = da, true
		} else {
			vergessen(pfad)
			merkenZeigen()
			melden("Das gespeicherte Passwort ist nicht lesbar. Bitte noch einmal eintippen.", true)
			dran(f.passwort)
			return
		}
	}
	arbeiten(true)
	melden("Öffne den Schlüssel …", false)
	ordner := f.ordner
	go func() {
		k, err := schluesselOeffnen(pfad, pw)
		mehr := ""
		if gespeichert && errors.Is(err, errPasswort) {
			vergessen(pfad)
			err = errors.New("Das gespeicherte Passwort passt nicht zu dieser Schlüsseldatei. Es ist gelöscht, bitte noch einmal eintippen.")
		}
		if err == nil {
			if merken == 1 && !gespeichert && len(pw) > 0 {
				if e := passwortMerken(pfad, pw); e != nil {
					mehr = "\nDas Passwort ließ sich nicht speichern."
				}
			}
			var bekannt []Oeffentlich
			if bekannt, err = oeffentliche(); err == nil {
				err = signieren(vs, k, bekannt, ordner, func(t string) { imFenster(func() { melden(t, false) }) })
			}
			if b, ohne, e := schluesselBlock(pfad); err == nil && e == nil && !ohne && schutzRunden(b.Bytes) < wenigRunden && fragen(schutzFrage) {
				if e := staerkerSchuetzen(pfad, pw, k); e != nil {
					mehr += "\n" + e.Error()
				} else {
					mehr += "\nDie Schlüsseldatei ist jetzt stärker geschützt. Bitte ersetzen Sie auch Ihre Kopien."
				}
			}
			loeschen(k)
		}
		loeschen(pw)
		imFenster(func() {
			arbeiten(false)
			merkenZeigen()
			if err != nil {
				melden(err.Error(), true)
				dran(f.passwort)
				return
			}
			dran(f.hochladen)
			was := fmt.Sprintf("%d Signaturen liegen", len(vs))
			if len(vs) == 1 {
				was = "Eine Signatur liegt"
			}
			weiter := " bereit. Klicken Sie auf „Hochladen …“."
			if stickNochDa() {
				weiter = " bereit. Ziehen Sie jetzt den Stick mit dem Schlüssel ab und klicken Sie dann auf „Hochladen …“."
			}
			melden(was+weiter+mehr, false)
		})
	}()
}

const schutzFrage = "Ihre Schlüsseldatei ist nur einfach geschützt. Wer sie in die Hände bekommt, kann Passwörter sehr schnell durchprobieren.\n\n" +
	"Jetzt stärker schützen? Das Passwort bleibt gleich, die Datei wird ersetzt."

// fragen zeigt eine Frage im Fenster-Thread und wartet auf die Antwort.
func fragen(text string) bool {
	antwort := make(chan bool, 1)
	imFenster(func() { antwort <- frage(text, 0x4|0x20) == 6 })
	return <-antwort
}

func hochladen() {
	da, fremd := fertige(f.ordner)
	switch {
	case fremd != "":
		melden("Im Ordner "+f.ordner+" liegt noch etwas anderes ("+fremd+"). Bitte dort entfernen, damit nichts Falsches hochgeladen wird.", true)
	case len(da) == 0:
		melden("Im Ordner liegen keine Signaturen mehr. Bitte noch einmal signieren.", true)
	case stickNochDa():
		melden("Der Stick mit dem Schlüssel steckt noch. Bitte zuerst abziehen, dann noch einmal „Hochladen …“ anklicken.", true)
	case !oeffnen(hochladeSeite) || !oeffnen(f.ordner):
		melden("Bitte selbst öffnen. Ordner: "+f.ordner+"\nSeite: "+hochladeSeite, true)
	default:
		melden("Im Ordner „Praxisherz-Signaturen“ Strg+A drücken, die Dateien auf die GitHub-Seite ziehen und dort unten „Commit changes“ anklicken. Laden Sie nie die Schlüsseldatei (.pem) hoch.", false)
	}
}

func oeffnen(was string) bool {
	r, _, _ := pShellExecuteW.Call(f.hwnd, zeiger("open"), zeiger(was), 0, 0, 1)
	return r > 32
}

type openFileName struct {
	Size                       uint32
	Owner, Instance            uintptr
	Filter, CustomFilter       *uint16
	MaxCustFilter, FilterIndex uint32
	File                       *uint16
	MaxFile                    uint32
	FileTitle                  *uint16
	MaxFileTitle               uint32
	InitialDir, Title          *uint16
	Flags                      uint32
	FileOffset, FileExtension  uint16
	DefExt                     *uint16
	CustData, Hook             uintptr
	TemplateName               *uint16
	Reserved1                  uintptr
	Reserved2, FlagsEx         uint32
}

func auswaehlen() {
	filter := utf16.Encode([]rune("Schlüsseldatei (*.pem)\x00*.pem\x00Alle Dateien\x00*.*\x00\x00"))
	datei := make([]uint16, 1024)
	o := openFileName{Owner: f.hwnd, Filter: &filter[0], File: &datei[0], MaxFile: uint32(len(datei)), Title: w16("Private Schlüsseldatei auswählen"),
		Flags: 0x00001000 | 0x00000800 | 0x00000004 | 0x00000008 | 0x02000000} // Datei und Pfad müssen da sein, nichts in „Zuletzt verwendet“
	o.Size = uint32(unsafe.Sizeof(o))
	if r, _, _ := pGetOpenFileNameW.Call(uintptr(unsafe.Pointer(&o))); r == 0 {
		return
	}
	p := syscall.UTF16ToString(datei)
	_, ohne, err := schluesselBlock(p)
	if err != nil {
		melden(err.Error(), true)
		return
	}
	schluesselSetzen(p)
	if ohne {
		melden("Diese Schlüsseldatei hat kein Passwort. Bitte bewahren Sie sie besonders gut auf.", true)
		return
	}
	melden("", false)
	dran(f.code)
}

func verarbeiten(hwnd, m, w, l uintptr) uintptr {
	switch m {
	case wmAufgabe:
		bote.Lock()
		liste := bote.liste
		bote.liste = nil
		bote.Unlock()
		for _, tun := range liste {
			tun()
		}
		return 0
	case wmCommand:
		if w>>16 == 0 {
			switch w & 0xFFFF {
			case idSignieren:
				starten()
			case idAuswaehlen:
				auswaehlen()
			case idLaden:
				laden()
			case idHochladen:
				hochladen()
			case idMerken:
				merkenGeklickt()
			}
		}
		return 0
	case dmGetDefID: // Eingabetaste: der Knopf, auf dem man steht, sonst „Signieren“
		h, _, _ := pGetFocus.Call()
		for id, k := range map[uintptr]uintptr{idAuswaehlen: f.auswaehlen, idLaden: f.laden, idHochladen: f.hochladen} {
			if h == k {
				return 0x534B<<16 | id
			}
		}
		return 0x534B<<16 | idSignieren
	case wmActivate:
		if w&0xFFFF == 0 {
			f.zuletzt, _, _ = pGetFocus.Call()
		} else if f.zuletzt != 0 {
			pSetFocus.Call(f.zuletzt)
		}
		if w&0xFFFF != 0 {
			codeUebernehmen() // eben im Browser kopiert
		}
		return 0
	case wmNotify:
		if n := *(**nmhdr)(unsafe.Pointer(&l)); n.From == f.liste && n.Code == lvnGeaendert && !f.beschaeftigt {
			zaehlen()
		}
		return 0
	case wmCtlStatic:
		if l == f.stand && f.fehler {
			pSetTextColor.Call(w, 0x2B39C0) // Rot der Oberfläche
		}
		if l != f.pfad {
			pSetBkMode.Call(w, 1)
			b, _, _ := pGetSysColorBrush.Call(5)
			return b
		}
	case wmDestroy:
		pPostQuitMessage.Call(0)
		return 0
	}
	r, _, _ := pDefWindowProcW.Call(hwnd, m, w, l)
	return r
}
