//go:build windows

package main

import (
	"errors"
	"fmt"
	"syscall"
	"unsafe"
)

// Kartenleser unter Windows: PC/SC über winscard.dll (gehört zu Windows, kein Treiberpaket von Praxisherz).
// Der Agent läuft als SYSTEM; der Smartcard-Dienst von Windows startet, sobald ein Leser angeschlossen ist.
// Nicht auf Windows geprüft.

var (
	winscard                 = syscall.NewLazyDLL("winscard.dll")
	procSCardEstablish       = winscard.NewProc("SCardEstablishContext")
	procSCardRelease         = winscard.NewProc("SCardReleaseContext")
	procSCardListReaders     = winscard.NewProc("SCardListReadersW")
	procSCardGetStatusChange = winscard.NewProc("SCardGetStatusChangeW")
	procSCardConnect         = winscard.NewProc("SCardConnectW")
	procSCardDisconnect      = winscard.NewProc("SCardDisconnect")
	procSCardTransmit        = winscard.NewProc("SCardTransmit")
)

const (
	scardScopeSystem  = 2
	scardShareShared  = 2
	scardProtocolT0   = 1
	scardProtocolT1   = 2
	scardLeaveCard    = 0
	scardStatePresent = 0x20
	scardStateMute    = 0x200
)

// scardReaderState entspricht SCARD_READERSTATEW (64 Bit: 8 + 8 + 4 + 4 + 4 + 36 = 64 Byte).
type scardReaderState struct {
	leser     *uint16
	benutzer  uintptr
	aktuell   uint32
	ereignis  uint32
	atrLaenge uint32
	atr       [36]byte
}

// scardIoRequest entspricht SCARD_IO_REQUEST.
type scardIoRequest struct {
	protokoll uint32
	laenge    uint32
}

type windowsLeser struct{ ctx uintptr }

func neuerKartenleser() Kartenleser { return &windowsLeser{} }

func scardFehler(wo string, r uintptr) error { return fmt.Errorf("%s: Fehler 0x%08X", wo, uint32(r)) }

func (w *windowsLeser) kontext() error {
	if w.ctx != 0 {
		return nil
	}
	r, _, _ := procSCardEstablish.Call(scardScopeSystem, 0, 0, uintptr(unsafe.Pointer(&w.ctx)))
	if r != 0 {
		w.ctx = 0
		return scardFehler("Kartendienst von Windows", r)
	}
	return nil
}

func (w *windowsLeser) verwerfen() {
	if w.ctx != 0 {
		procSCardRelease.Call(w.ctx)
		w.ctx = 0
	}
}

// leserNamen: Liste der angeschlossenen Leser (Mehrfach-Zeichenkette, durch 0 getrennt, mit doppelter 0 am Ende).
func (w *windowsLeser) leserNamen() ([]string, error) {
	var laenge uint32
	r, _, _ := procSCardListReaders.Call(w.ctx, 0, 0, uintptr(unsafe.Pointer(&laenge)))
	if r != 0 || laenge < 2 {
		if r != 0 {
			return nil, scardFehler("Leser auflisten", r)
		}
		return nil, nil
	}
	puffer := make([]uint16, laenge)
	r, _, _ = procSCardListReaders.Call(w.ctx, 0, uintptr(unsafe.Pointer(&puffer[0])), uintptr(unsafe.Pointer(&laenge)))
	if r != 0 {
		return nil, scardFehler("Leser auflisten", r)
	}
	var namen []string
	start := 0
	for i := 0; i < int(laenge) && i < len(puffer); i++ {
		if puffer[i] != 0 {
			continue
		}
		if i > start {
			namen = append(namen, syscall.UTF16ToString(puffer[start:i]))
		}
		start = i + 1
	}
	return namen, nil
}

func (w *windowsLeser) Lesen() ([]Leserstand, error) {
	if err := w.kontext(); err != nil {
		return nil, err
	}
	namen, err := w.leserNamen()
	if err != nil {
		w.verwerfen() // z. B. Dienst neu gestartet oder letzter Leser abgezogen: beim nächsten Mal neu verbinden
		return nil, err
	}
	if len(namen) == 0 {
		return nil, nil
	}
	if len(namen) > 8 {
		namen = namen[:8]
	}
	staende := make([]scardReaderState, len(namen))
	for i, n := range namen {
		p, e := syscall.UTF16PtrFromString(n)
		if e != nil {
			return nil, e
		}
		staende[i].leser = p
	}
	// Frist 0 und „Zustand unbekannt“: liefert sofort den jetzigen Zustand jedes Lesers.
	r, _, _ := procSCardGetStatusChange.Call(w.ctx, 0, uintptr(unsafe.Pointer(&staende[0])), uintptr(len(staende)))
	if r != 0 {
		w.verwerfen()
		return nil, scardFehler("Leser abfragen", r)
	}
	out := make([]Leserstand, 0, len(namen))
	for i, s := range staende {
		// Obere 16 Bit: Zahl der Ereignisse (Auflegen, Abnehmen) des Lesers.
		l := Leserstand{Name: namen[i], Zaehler: uint16(s.ereignis >> 16)}
		if s.ereignis&scardStatePresent != 0 && s.ereignis&scardStateMute == 0 && s.atrLaenge > 0 && s.atrLaenge <= 36 {
			l.Karte = true
			l.ATR = append([]byte(nil), s.atr[:s.atrLaenge]...)
		}
		out = append(out, l)
	}
	return out, nil
}

type windowsKarte struct {
	karte     uintptr
	protokoll uint32
}

func (w *windowsLeser) Verbinden(leser string) (Kartenverbindung, error) {
	if err := w.kontext(); err != nil {
		return nil, err
	}
	p, err := syscall.UTF16PtrFromString(leser)
	if err != nil {
		return nil, err
	}
	k := &windowsKarte{}
	r, _, _ := procSCardConnect.Call(w.ctx, uintptr(unsafe.Pointer(p)), scardShareShared, scardProtocolT0|scardProtocolT1,
		uintptr(unsafe.Pointer(&k.karte)), uintptr(unsafe.Pointer(&k.protokoll)))
	if r != 0 {
		return nil, scardFehler("Karte verbinden", r)
	}
	return k, nil
}

func (k *windowsKarte) Senden(apdu []byte) ([]byte, error) {
	if len(apdu) == 0 {
		return nil, errors.New("leerer Befehl")
	}
	sende := scardIoRequest{protokoll: k.protokoll, laenge: 8}
	antwort := make([]byte, 512)
	laenge := uint32(len(antwort))
	r, _, _ := procSCardTransmit.Call(k.karte, uintptr(unsafe.Pointer(&sende)), uintptr(unsafe.Pointer(&apdu[0])), uintptr(len(apdu)),
		0, uintptr(unsafe.Pointer(&antwort[0])), uintptr(unsafe.Pointer(&laenge)))
	if r != 0 {
		return nil, scardFehler("Karte ansprechen", r)
	}
	if laenge > uint32(len(antwort)) {
		return nil, errors.New("Antwort der Karte zu lang")
	}
	return antwort[:laenge], nil
}

func (k *windowsKarte) Schliessen() {
	if k.karte != 0 {
		procSCardDisconnect.Call(k.karte, scardLeaveCard)
		k.karte = 0
	}
}

// rechnerSperren: Der Agent läuft als SYSTEM ohne eigenen Bildschirm; er trennt die Sitzung am Bildschirm des PCs. Windows zeigt
// dann den Sperrbildschirm, die Programme der angemeldeten Person laufen weiter (wie Windows-Taste + L).
func rechnerSperren() error {
	kernel := syscall.NewLazyDLL("kernel32.dll")
	wts := syscall.NewLazyDLL("wtsapi32.dll")
	sitzung, _, _ := kernel.NewProc("WTSGetActiveConsoleSessionId").Call()
	if uint32(sitzung) == 0xFFFFFFFF {
		return nil // niemand am Bildschirm angemeldet: nichts zu sperren
	}
	r, _, err := wts.NewProc("WTSDisconnectSession").Call(0, sitzung, 0)
	if r == 0 {
		return fmt.Errorf("Bildschirm sperren: %v", err)
	}
	return nil
}
