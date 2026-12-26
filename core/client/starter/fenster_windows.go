//go:build windows

package main

// Fenster am Symbol, Teil „Telefon“ (fenster.go): Eingabefeld, letzte Anrufer holen, suchen, wählen, Akte. Alles am Fenster geschieht im
// Fenster-Thread; Netzanfragen laufen im Hintergrund, legen ihr Ergebnis in telErgebnisse ab und wecken das Fenster per PostMessage.
// Geholt wird erst beim Öffnen und danach alle 15 Sekunden, solange das Fenster offen ist. Beim Schließen (Klick daneben, Esc, Sperre,
// Sichtschutz) werden Namen, Nummern und Suchtext verworfen; eine noch laufende Antwort zählt dann nicht mehr (runde).

import (
	"path/filepath"
	"strings"
	"sync"
	"syscall"
	"time"
	"unsafe"
)

var (
	pKillTimer        = user32.NewProc("KillTimer")
	pGetWindowRect    = user32.NewProc("GetWindowRect")
	pSetWindowTextW   = user32.NewProc("SetWindowTextW")
	pCallWindowProcW  = user32.NewProc("CallWindowProcW")
	pSetWindowLongPtr = user32.NewProc("SetWindowLongPtrW")
	wtsapi32Fenster   = syscall.NewLazyDLL("wtsapi32.dll")
	pWTSRegister      = wtsapi32Fenster.NewProc("WTSRegisterSessionNotification")
)

const (
	wmMouseMove    = 0x0200
	wmMouseLeave   = 0x02A3
	wmFenster      = wmApp + 8 // Ergebnis einer Netzanfrage ist da
	wmMouseWheel   = 0x020A
	wmCtlColorEdit = 0x0133
	wmSitzung      = 0x02B1 // WM_WTSSESSION_CHANGE
	wmKeyDown      = 0x0100
	wsClipKinder   = 0x02000000
	zeitAnrufer    = 3
	zeitSuche      = 4
	feldID         = 10
	enChange       = 0x0300
	esAutoHScroll  = 0x0080
	emSetLimitText = 0x00C5
	gwlpWndProc    = ^uintptr(3) // -4
)

// telErgebnisse: Ablage zwischen Hintergrund und Fenster-Thread. runde wird bei jedem Öffnen, Schließen und jeder neuen Suche erhöht.
var telErgebnisse struct {
	sync.Mutex
	runde   int // Fenster offen seit
	suche   int
	frage   int // nur die Antwort auf die jüngste Frage nach dem Stand zählt
	stand   *TelStand
	treffer []Treffer
	fertig  bool // Suche beantwortet
	meldung string
	bis     time.Time // so lange bleibt ein Fehler der Warteschlange stehen, auch wenn neu abgefragt wird
}

func (t *trayZustand) sichtbar() bool {
	v, _, _ := pIsWindowVisible.Call(t.hwnd)
	return v != 0
}

func (t *trayZustand) feldAnlegen(inst uintptr) {
	t.feld, _, _ = pCreateWindowExW.Call(0, uintptr(unsafe.Pointer(w16("EDIT"))), uintptr(unsafe.Pointer(w16(""))), wsChild|esAutoHScroll,
		0, 0, 100, 20, t.hwnd, feldID, inst, 0)
	if t.feld == 0 {
		return
	}
	t.feldFont = t.font(14, false)
	pSendMessageW.Call(t.feld, wmSetFont, t.feldFont, 1)
	pSendMessageW.Call(t.feld, emSetLimitText, 60, 0)
	t.feldAlt, _, _ = pSetWindowLongPtr.Call(t.feld, gwlpWndProc, syscall.NewCallback(feldProc))
	if pWTSRegister.Find() == nil { // Windows gesperrt: Fenster schließen
		pWTSRegister.Call(t.hwnd, 0)
	}
}

// feldLegen setzt das Eingabefeld an die Stelle, die fenster.go vorsieht (oder versteckt es).
func (t *trayZustand) feldLegen() {
	for _, k := range t.teile {
		if k.Art == "feld" {
			pSetWindowPos.Call(t.feld, 0, uintptr(t.px(k.X)), uintptr(t.px(k.Y)), uintptr(t.px(k.W)), uintptr(t.px(k.H)), 0x0014) // NOZORDER, NOACTIVATE
			pShowWindow.Call(t.feld, swShow)
			return
		}
	}
	pShowWindow.Call(t.feld, swHide)
}

// feldProc: Tasten des Eingabefelds (Enter, Esc, Pfeile) und der graue Hinweis „Name oder Nummer“, solange es leer ist.
func feldProc(hwnd, nachricht, wparam, lparam uintptr) uintptr {
	t := tz
	switch nachricht {
	case wmKeyDown:
		switch wparam {
		case 0x0D: // Enter
			t.eingabe()
			return 0
		case 0x1B: // Esc
			t.schliessen()
			return 0
		case 0x26, 0x28: // Pfeil hoch, runter
			n := len(t.fenster.Treffer)
			if wparam == 0x26 && t.fenster.Wahl > 0 {
				t.fenster.Wahl--
			} else if wparam == 0x28 && t.fenster.Wahl < n-1 {
				t.fenster.Wahl++
			}
			t.neu()
			return 0
		}
	case wmChar:
		if wparam == 0x0D || wparam == 0x1B { // sonst piept das Feld
			return 0
		}
	}
	r, _, _ := pCallWindowProcW.Call(t.feldAlt, hwnd, nachricht, wparam, lparam)
	if nachricht == wmPaint && t.fenster.Such == "" {
		if dc, _, _ := pGetDC.Call(hwnd); dc != 0 {
			var c rect
			pGetClientRect.Call(hwnd, uintptr(unsafe.Pointer(&c)))
			c.L += t.px(3)
			alt, _, _ := pSelectObject.Call(dc, t.feldFont)
			pSetBkMode.Call(dc, 1)
			t.text(dc, "Name oder Nummer", c, farbeRGB(0x8a9b96), dtLeft|dtSingleLine)
			pSelectObject.Call(dc, alt)
			pReleaseDC.Call(hwnd, dc)
		}
	}
	return r
}

// neu: Inhalt hat sich geändert – Größe anpassen und neu zeichnen.
func (t *trayZustand) neu() {
	t.groesse()
	pInvalidateRect.Call(t.hwnd, 0, 0)
}

func (t *trayZustand) oeffnen() {
	t.mausX, t.mausY, t.schwebt = -1, -1, -1
	t.fenster.Leeren()
	telErgebnisse.Lock()
	telErgebnisse.runde++
	telErgebnisse.stand, telErgebnisse.treffer, telErgebnisse.meldung = nil, nil, ""
	telErgebnisse.Unlock()
	pSetWindowTextW.Call(t.feld, uintptr(unsafe.Pointer(w16(""))))
	t.aktualisieren()
	t.groesse()
	pShowWindow.Call(t.hwnd, swShow)
	pSetForegroundWindow.Call(t.hwnd)
	if t.fenster.Telefon {
		pSetFocus.Call(t.feld)
		t.anruferHolen()
		pSetTimer.Call(t.hwnd, zeitAnrufer, uintptr(anruferTakt.Milliseconds()), 0)
	}
	pInvalidateRect.Call(t.hwnd, 0, 0)
}

func (t *trayZustand) schliessen() {
	if !t.sichtbar() {
		return
	}
	pShowWindow.Call(t.hwnd, swHide)
	pKillTimer.Call(t.hwnd, zeitAnrufer)
	pKillTimer.Call(t.hwnd, zeitSuche)
	telErgebnisse.Lock()
	telErgebnisse.runde++
	telErgebnisse.stand, telErgebnisse.treffer, telErgebnisse.meldung = nil, nil, ""
	telErgebnisse.Unlock()
	t.fenster.Leeren()
	t.teile = nil
	pSetWindowTextW.Call(t.feld, uintptr(unsafe.Pointer(w16(""))))
}

// anruferHolen fragt im Hintergrund nach den letzten Anrufern.
func (t *trayZustand) anruferHolen() {
	if !t.fenster.Schaltet {
		t.standHolen(nil)
	}
}

// standHolen: erst vorher (Warteschlange umschalten), dann den Stand vom Server. Nur die Antwort auf die jüngste Frage zählt – sonst
// spränge der Schalter durch eine ältere kurz zurück.
func (t *trayZustand) standHolen(vorher func(*Config) error) {
	telErgebnisse.Lock()
	telErgebnisse.frage++
	runde, frage := telErgebnisse.runde, telErgebnisse.frage
	telErgebnisse.Unlock()
	hwnd, ordner := t.hwnd, t.ordner
	go func() {
		var s TelStand
		cfg, err := loadConfig(filepath.Join(ordner, "client.json"))
		var schaltfehler error
		if err == nil && vorher != nil {
			schaltfehler = vorher(cfg)
		}
		if err == nil {
			s, err = telAnrufer(cfg, nil)
		}
		telErgebnisse.Lock()
		if runde != telErgebnisse.runde || frage != telErgebnisse.frage {
			telErgebnisse.Unlock()
			if schaltfehler != nil { // Fenster schon zu: Der Fehler meldet sich als Sprechblase
				telMelden(hwnd, telFehlertext(schaltfehler), true)
			}
			return
		}
		if err != nil {
			telErgebnisse.meldung = "Server gerade nicht erreichbar"
			if telErgebnisse.stand == nil {
				telErgebnisse.stand = &TelStand{Alt: true}
			}
		} else {
			telErgebnisse.stand = &s
			switch {
			case schaltfehler != nil:
				telErgebnisse.meldung, telErgebnisse.bis = telFehlertext(schaltfehler), time.Now().Add(40*time.Second)
			case vorher != nil || time.Now().After(telErgebnisse.bis):
				telErgebnisse.meldung = ""
			}
		}
		telErgebnisse.Unlock()
		pPostMessageW.Call(hwnd, wmFenster, 0, 0)
	}()
}

// suchen: 300 ms nach dem letzten Tastendruck.
func (t *trayZustand) suchen() {
	q := t.fenster.Such
	if _, ok := nummerAusText(q); ok || !telSuchtextOk(q) {
		return
	}
	telErgebnisse.Lock()
	telErgebnisse.suche++
	runde, suche := telErgebnisse.runde, telErgebnisse.suche
	telErgebnisse.Unlock()
	hwnd, ordner := t.hwnd, t.ordner
	go func() {
		var treffer []Treffer
		cfg, err := loadConfig(filepath.Join(ordner, "client.json"))
		if err == nil {
			treffer, err = telSuche(cfg, q, nil)
		}
		telErgebnisse.Lock()
		if runde != telErgebnisse.runde || suche != telErgebnisse.suche {
			telErgebnisse.Unlock()
			return
		}
		telErgebnisse.treffer, telErgebnisse.fertig, telErgebnisse.meldung = treffer, true, ""
		if err != nil {
			telErgebnisse.meldung = kuerzen(strings.TrimPrefix(err.Error(), "Telefon: "), 90)
		}
		telErgebnisse.Unlock()
		pPostMessageW.Call(hwnd, wmFenster, 1, uintptr(suche))
	}()
}

// eingabe: Enter oder der Hörer neben dem Feld.
func (t *trayZustand) eingabe() {
	nummer, suchen := t.fenster.Eingabe()
	switch {
	case nummer != "":
		t.schliessen()
		go telWaehlenAmPC(t.hwnd, t.ordner, nummer)
	case suchen:
		t.imBrowserSuchen()
	case strings.TrimSpace(t.fenster.Such) == "":
		t.fenster.Meldung = "Bitte Name oder Nummer eingeben"
		t.neu()
	}
}

func (t *trayZustand) imBrowserSuchen() {
	q, hwnd, ordner := t.fenster.Such, t.hwnd, t.ordner
	t.schliessen()
	go telTun(hwnd, ordner, "", func(cfg *Config) (string, error) { return sucheLink(cfg, q), nil })
}

// fensterAktion: Klicks auf die Teile, die mit dem Telefon zu tun haben.
func (t *trayZustand) fensterAktion(k Teil) {
	hwnd, ordner := t.hwnd, t.ordner
	switch k.Aktion {
	case "details":
		t.fenster.Details = !t.fenster.Details
		t.neu()
	case "mehr":
		t.fenster.Alle, t.fenster.Ab, t.fenster.Namen = !t.fenster.Alle, 0, ""
		t.neu()
	case "namen":
		t.fenster.NamenZeigen(k.ID)
		t.neu()
	case "schlange":
		if t.fenster.Schaltet || t.fenster.Stand == nil {
			return
		}
		_, an := t.fenster.Stand.Telefon.Schalten()
		t.fenster.Schaltet = true
		t.neu()
		t.standHolen(func(cfg *Config) error { return telSchlange(cfg, !an, nil) })
	case "start":
		t.eingabe()
	case "treffer":
		if k.Nr < len(t.fenster.Treffer) {
			nummer := t.fenster.Treffer[k.Nr].Nummer
			t.schliessen()
			go telWaehlenAmPC(hwnd, ordner, nummer)
		}
	case "zurueck":
		t.schliessen()
		go func() {
			if !tonWaehlt(hwnd, TonBefehl{ID: k.ID}) {
				telTun(hwnd, ordner, "Ihr Telefon wählt.", func(cfg *Config) (string, error) { return telAuftrag(cfg, "waehlen", k.ID, 0, "", nil) })
			}
		}()
	case "tonwahl":
		if t.fenster.Geraet == k.ID {
			k.ID = ""
		}
		t.fenster.Geraet = k.ID
		t.neu()
	case "tongeraet":
		ton := t.ton
		t.fenster.Geraet = ""
		go func() {
			if err := ton.Tun(TonBefehl{Was: "geraete", Wie: k.ID, Name: k.Pruef}); err != nil {
				telMelden(hwnd, err.Error(), true)
			}
		}()
		t.neu()
	case "geraet": // gilt ab dem nächsten Anruf
		if k.ID == "rechner" && t.fenster.Ton.Aktiv == "rechner" && t.fenster.Ton.Geraete != nil { // schon aktiv: Headset wählen
			t.fenster.Details = !t.fenster.Details
			t.neu()
			return
		}
		ton := t.ton
		go func() {
			if err := ton.Geraet(k.ID); err != nil {
				telMelden(hwnd, err.Error(), true)
			}
		}()
	case "akte":
		t.schliessen()
		go telTun(hwnd, ordner, "", func(cfg *Config) (string, error) {
			link, err := telAuftrag(cfg, "akte", k.ID, k.Nr, k.Pruef, nil)
			if err == nil {
				t2medNachKlickVorn(ordner)
			}
			return link, err
		})
	case "praxisherz":
		t.schliessen()
		go praxisherzOeffnen(hwnd, ordner, k.ID, k.Nr, k.Pruef)
	case "suchen":
		t.imBrowserSuchen()
	case "alle":
		t.schliessen()
		go telTun(hwnd, ordner, "", func(cfg *Config) (string, error) {
			return strings.TrimRight(cfg.ServerAdresse, "/") + "/telefon/anrufe#tf-anrufer", nil
		})
	}
}

// praxisherzOeffnen (Hintergrund): „In Praxisherz öffnen“ zu einem Eintrag der Liste oder zum klingelnden Anruf (pruef = "").
func praxisherzOeffnen(hwnd uintptr, ordner, kennung string, nr int, pruef string) {
	telTun(hwnd, ordner, "", func(cfg *Config) (string, error) { return telAuftrag(cfg, "praxisherz", kennung, nr, pruef, nil) })
}

// fensterZeit: Zeitgeber des Telefon-Teils. true = war einer davon.
func fensterZeit(t *trayZustand, wparam uintptr) bool {
	switch wparam {
	case zeitAnrufer:
		if t.sichtbar() {
			t.anruferHolen()
		} else {
			pKillTimer.Call(t.hwnd, zeitAnrufer)
		}
		return true
	case zeitSuche:
		pKillTimer.Call(t.hwnd, zeitSuche)
		if t.sichtbar() {
			t.suchen()
		}
		return true
	}
	return false
}

// fensterNachricht: übrige Nachrichten des Telefon-Teils; ok = false, wenn sie nicht dazugehört.
func fensterNachricht(t *trayZustand, nachricht, wparam, lparam uintptr) (uintptr, bool) {
	switch nachricht {
	case wmFenster:
		if !t.sichtbar() {
			return 0, true
		}
		telErgebnisse.Lock()
		if wparam == 1 {
			if int(lparam) == telErgebnisse.suche {
				t.fenster.Treffer, t.fenster.Gesucht, t.fenster.Wahl = telErgebnisse.treffer, telErgebnisse.fertig, 0
			}
		} else if telErgebnisse.stand != nil {
			t.fenster.StandSetzen(telErgebnisse.stand)
			t.fenster.Schaltet = false
			t.fenster.Blaettern(0)
		}
		t.fenster.Meldung = telErgebnisse.meldung
		telErgebnisse.Unlock()
		t.neu()
		return 0, true
	case wmCommand:
		if wparam&0xFFFF == feldID && (wparam>>16)&0xFFFF == enChange {
			var puffer [128]uint16
			pGetWindowTextW.Call(t.feld, uintptr(unsafe.Pointer(&puffer[0])), uintptr(len(puffer)))
			neu := syscall.UTF16ToString(puffer[:])
			if neu == t.fenster.Such {
				return 0, true
			}
			t.fenster.Such, t.fenster.Treffer, t.fenster.Gesucht, t.fenster.Wahl, t.fenster.Meldung = neu, nil, false, 0, ""
			telErgebnisse.Lock()
			telErgebnisse.suche++ // eine laufende Suche zählt nicht mehr
			telErgebnisse.treffer, telErgebnisse.fertig = nil, false
			telErgebnisse.Unlock()
			if t.sichtbar() {
				pSetTimer.Call(t.hwnd, zeitSuche, 300, 0)
				t.neu()
			}
			return 0, true
		}
	case wmMouseMove: // steht die Maus auf einem Knopf, sagt die unterste Zeile, was er tut
		x, y := int32(int16(lparam&0xFFFF)), int32(int16((lparam>>16)&0xFFFF))
		t.mausX, t.mausY = float64(x)/t.skala, float64(y)/t.skala
		_, nr := Schwebt(t.teile, t.mausX, t.mausY)
		if titel := TitelAuf(t.teile, t.mausX, t.mausY); titel != t.fenster.Zeigt {
			t.fenster.Zeigt = titel
			t.neu()
		} else if nr != t.schwebt {
			pInvalidateRect.Call(t.hwnd, 0, 0)
		}
		t.schwebt = nr
		tme := struct {
			groesse, was uint32
			fenster      uintptr
			zeit         uint32
		}{was: 2, fenster: t.hwnd} // TME_LEAVE
		tme.groesse = uint32(unsafe.Sizeof(tme))
		pTrackMouseEvent.Call(uintptr(unsafe.Pointer(&tme)))
		return 0, true
	case wmMouseLeave:
		weg := t.fenster.Zeigt != "" || t.schwebt >= 0
		t.mausX, t.mausY, t.schwebt = -1, -1, -1
		if weg && t.sichtbar() {
			t.fenster.Zeigt = ""
			t.neu()
		}
		return 0, true
	case wmMouseWheel:
		n := 1
		if int16(wparam>>16) > 0 {
			n = -1
		}
		if t.fenster.Blaettern(n) {
			t.neu()
		}
		return 0, true
	case wmCtlColorEdit:
		weiss, _, _ := pGetStockObject.Call(0)
		return weiss, true
	case wmSitzung:
		if wparam == 7 || wparam == 2 || wparam == 4 { // gesperrt, Konsole oder Fernsitzung getrennt
			t.schliessen()
			offenFensterWeg(true)
		}
		return 0, true
	}
	return 0, false
}
